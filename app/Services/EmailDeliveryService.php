<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\EmailAccount;
use App\Models\EmailReply;
use App\Models\ActivityLog;
use App\Models\EmailEvent;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmailDeliveryService
{
    public ?string $lastError = null;

    /**
     * Deliver an individual recipient's email using Gmail API or local SMTP/mail driver.
     */
    public function sendRecipient(CampaignRecipient $recipient): bool
    {
        $this->lastError = null;
        $campaign = $recipient->campaign;
        $contact = $recipient->contact;
        $isPersisted = $recipient->exists;

        // Verify Do Not Contact suppression
        if ($contact && $contact->do_not_contact) {
            if ($isPersisted) {
                $recipient->update([
                    'status' => 'skipped',
                    'error_message' => 'Suppressed: Contact is marked as Do Not Contact.'
                ]);
            }
            return false;
        }

        try {
            $senderName = config('mail.from.name', 'ReachMail User');
            $senderEmail = config('mail.from.address', 'me@reachmail.local');

            $subject = $recipient->rendered_subject;
            $body = $recipient->rendered_body;
            $attachment = $campaign->attachment;

            // Generate unique tracking token if not present (only persist for real recipients)
            if (!$recipient->tracking_token) {
                $recipient->tracking_token = Str::random(32);
                if ($isPersisted) {
                    $recipient->save();
                }
            }

            // Append tracking pixel safely only for persisted recipients
            $bodyWithTracking = $body;
            if ($isPersisted) {
                $trackingPixel = '<img src="' . route('track.open', $recipient->tracking_token) . '" width="1" height="1" style="display:none;" alt="" />';
                $bodyWithTracking .= $trackingPixel;
            }

            // Check if active Gmail OAuth exists
            $account = EmailAccount::where('is_active', true)->where('connection_status', 'connected')->first();

            $host = app()->runningInConsole() ? 'reachmail.local' : request()->getHost();
            $messageId = 'reachmail_' . uniqid() . '@' . $host;
            $threadId = null;

            if ($account && $account->provider === 'gmail' && !empty($account->access_token)) {
                // Official Gmail API sending
                $gmailResult = $this->sendViaGmailApi($account, $recipient->email, $subject, $bodyWithTracking, $attachment);
                $messageId = $gmailResult['id'];
                $threadId = $gmailResult['thread_id'];
            } else {
                // Laravel Mail delivery (fallback or configured SMTP)
                Mail::html($bodyWithTracking, function ($msg) use ($recipient, $subject, $attachment, $senderName, $senderEmail) {
                    $msg->to($recipient->email)
                        ->from($senderEmail, $senderName)
                        ->subject($subject);

                    $attachPath = $this->getAttachmentPath($attachment);
                    if ($attachPath) {
                        $msg->attach($attachPath, [
                            'as' => $attachment->file_name,
                            'mime' => $attachment->mime_type,
                        ]);
                    }
                });
            }

            if ($isPersisted) {
                // Update recipient status idempotently
                $recipient->update([
                    'status' => 'sent',
                    'provider_message_id' => $messageId,
                    'provider_thread_id' => $threadId,
                    'sent_at' => now(),
                ]);

                // Update contact last contacted state
                if ($contact && $contact->exists) {
                    $contact->update([
                        'status' => 'Contacted',
                        'last_contacted_at' => now(),
                        'last_campaign_name' => $campaign->name,
                    ]);
                }

                // Update campaign counters
                $campaign->increment('sent_count');
            }

            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::error('EmailDeliveryService failed', [
                'recipient_id' => $recipient->id,
                'email' => $recipient->email,
                'error' => $e->getMessage(),
            ]);

            if ($isPersisted) {
                $recipient->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);

                $campaign->increment('failed_count');
            }
            return false;
        }
    }

    /**
     * Build an authenticated Google\Client with automatic token refresh.
     */
    protected function createGmailClient(EmailAccount $account): \Google\Client
    {
        $clientId = \App\Models\Setting::get('google_client_id') ?: config('services.google.client_id');
        $clientSecret = \App\Models\Setting::get('google_client_secret') ?: config('services.google.client_secret');

        $client = new \Google\Client();
        $client->setHttpClient(new \GuzzleHttp\Client([
            'timeout' => 60,
            'connect_timeout' => 30,
        ]));
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);

        $tokenPayload = [
            'access_token' => $account->access_token,
            'refresh_token' => $account->refresh_token,
        ];

        if ($account->token_expires_at) {
            $expiresIn = now()->diffInSeconds($account->token_expires_at, false);
            $tokenPayload['created'] = time();
            $tokenPayload['expires_in'] = $expiresIn;
        }

        $client->setAccessToken($tokenPayload);

        if ($client->isAccessTokenExpired() && $account->refresh_token) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($account->refresh_token);
            if (!empty($newToken['error']) || empty($newToken['access_token'])) {
                $errDesc = $newToken['error_description'] ?? $newToken['error'] ?? 'Unknown OAuth token refresh error';
                throw new \RuntimeException("Gmail OAuth refresh failed: {$errDesc}");
            }

            $account->update([
                'access_token' => $newToken['access_token'],
                'token_expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
            ]);
        }

        return $client;
    }

    /**
     * Send email via official Google Client library using RFC 2822 payload.
     *
     * @return array{id: string, thread_id: ?string}
     */
    protected function sendViaGmailApi(EmailAccount $account, string $toEmail, string $subject, string $bodyHtml, $attachment = null): array
    {
        $client = $this->createGmailClient($account);
        $service = new \Google\Service\Gmail($client);

        $boundary = uniqid('reachmail_boundary_');
        $rawMessageString = "To: {$toEmail}\r\n";
        $rawMessageString .= "Subject: =?utf-8?B?" . base64_encode($subject) . "?=\r\n";
        $rawMessageString .= "MIME-Version: 1.0\r\n";
        $rawMessageString .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";

        // Body section
        $rawMessageString .= "--{$boundary}\r\n";
        $rawMessageString .= "Content-Type: text/html; charset=utf-8\r\n";
        $rawMessageString .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
        $rawMessageString .= $bodyHtml . "\r\n\r\n";

        // Attachment if applicable
        $attachPath = $this->getAttachmentPath($attachment);
        if ($attachPath) {
            $fileData = file_get_contents($attachPath);
            $base64File = chunk_split(base64_encode($fileData));

            $rawMessageString .= "--{$boundary}\r\n";
            $rawMessageString .= "Content-Type: {$attachment->mime_type}; name=\"{$attachment->file_name}\"\r\n";
            $rawMessageString .= "Content-Disposition: attachment; filename=\"{$attachment->file_name}\"\r\n";
            $rawMessageString .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $rawMessageString .= $base64File . "\r\n\r\n";
        }

        $rawMessageString .= "--{$boundary}--";

        $rawMessage = rtrim(strtr(base64_encode($rawMessageString), '+/', '-_'), '=');

        $msg = new \Google\Service\Gmail\Message();
        $msg->setRaw($rawMessage);

        $sentMsg = $service->users_messages->send('me', $msg);
        return [
            'id' => $sentMsg->getId() ?? ('gmail_' . uniqid()),
            'thread_id' => $sentMsg->getThreadId(),
        ];
    }

    /**
     * Check Gmail inbox for Delivery Status Notification (bounce/blocked) emails
     * and mark affected sent recipients in the campaign as failed.
     */
    public function syncCampaignBounces(Campaign $campaign): int
    {
        $sentRecipients = $campaign->recipients()->where('status', 'sent')->get();
        if ($sentRecipients->isEmpty()) {
            return 0;
        }

        $account = EmailAccount::where('is_active', true)->where('connection_status', 'connected')->first();
        if (!$account || $account->provider !== 'gmail' || empty($account->access_token)) {
            return 0;
        }

        $bouncedCount = 0;

        try {
            $client = $this->createGmailClient($account);
            $service = new \Google\Service\Gmail($client);

            $response = $service->users_messages->listUsersMessages('me', [
                'maxResults' => 40,
                'q' => 'from:mailer-daemon OR from:postmaster OR subject:"Delivery Status Notification" OR subject:"Undeliverable" OR subject:"Mail delivery failed"',
            ]);

            $messages = $response->getMessages() ?? [];
            foreach ($messages as $msgMeta) {
                $msg = $service->users_messages->get('me', $msgMeta->getId(), ['format' => 'full']);
                $payload = $msg->getPayload();
                if (!$payload) {
                    continue;
                }

                $headers = $payload->getHeaders() ?? [];
                $from = '';
                $subject = '';
                $failedHeader = '';
                foreach ($headers as $h) {
                    $name = strtolower($h->getName());
                    if ($name === 'from') $from = $h->getValue();
                    if ($name === 'subject') $subject = $h->getValue();
                    if ($name === 'x-failed-recipients') $failedHeader = $h->getValue();
                }

                $snippet = $msg->getSnippet() ?? '';
                $bodyText = $this->extractGmailPlainText($payload);
                $fullText = $subject . "\n" . $failedHeader . "\n" . $snippet . "\n" . $bodyText;

                if (!$this->isBounceNotification($from, $subject, $fullText)) {
                    continue;
                }

                $reason = $this->extractBounceReason($fullText, $snippet);
                $msgThreadId = $msg->getThreadId();
                $msgTimestamp = $msg->getInternalDate() ? (int) floor($msg->getInternalDate() / 1000) : time();
                $fullTextLower = strtolower($fullText);
                $failedHeaderLower = strtolower($failedHeader);

                foreach ($sentRecipients as $rec) {
                    if ($rec->status !== 'sent') {
                        continue;
                    }

                    $threadMatch = !empty($rec->provider_thread_id) && $rec->provider_thread_id === $msgThreadId;
                    $emailLower = strtolower($rec->email);
                    $emailMatch = str_contains($failedHeaderLower, $emailLower) || str_contains($fullTextLower, $emailLower);
                    $sentTs = $rec->sent_at ? $rec->sent_at->timestamp : $campaign->created_at->timestamp;

                    if ($threadMatch || ($emailMatch && $msgTimestamp >= ($sentTs - 120))) {
                        $rec->update([
                            'status' => 'failed',
                            'error_message' => $reason,
                        ]);
                        $bouncedCount++;
                    }
                }
            }

            if ($bouncedCount > 0) {
                $sentTotal = $campaign->recipients()->where('status', 'sent')->count();
                $failedTotal = $campaign->recipients()->where('status', 'failed')->count();
                $updates = [
                    'sent_count' => $sentTotal,
                    'failed_count' => $failedTotal,
                ];
                if ($campaign->status === 'completed' && $failedTotal > 0) {
                    $updates['status'] = 'completed_with_errors';
                }
                $campaign->update($updates);
            }
        } catch (\Throwable $e) {
            \Log::warning('Gmail bounce sync failed', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $bouncedCount;
    }

    /**
     * Check Gmail inbox for replies to this campaign's sent recipients
     * and update CampaignRecipient::replied_at, Campaign::replied_count, and Contact status.
     */
    public function syncCampaignReplies(Campaign $campaign): int
    {
        $sentRecipients = $campaign->recipients()
            ->with('contact')
            ->where('status', 'sent')
            ->get();

        if ($sentRecipients->isEmpty()) {
            return 0;
        }

        $account = EmailAccount::where('is_active', true)->where('connection_status', 'connected')->first();
        if (!$account || $account->provider !== 'gmail' || empty($account->access_token)) {
            return 0;
        }

        $repliedCount = 0;

        try {
            $client = $this->createGmailClient($account);
            $service = new \Google\Service\Gmail($client);

            $response = $service->users_messages->listUsersMessages('me', [
                'maxResults' => 40,
                'q' => 'in:inbox -from:mailer-daemon -from:postmaster',
            ]);

            $messages = $response->getMessages() ?? [];
            $ownEmail = strtolower($account->email_address ?? '');

            foreach ($messages as $msgMeta) {
                $msgId = $msgMeta->getId();
                $msg = $service->users_messages->get('me', $msgId, ['format' => 'metadata', 'metadataHeaders' => ['From', 'Subject', 'Date']]);
                $payload = $msg->getPayload();
                if (!$payload) {
                    continue;
                }

                $headers = $payload->getHeaders() ?? [];
                $from = '';
                $subject = '';
                foreach ($headers as $h) {
                    $name = strtolower($h->getName());
                    if ($name === 'from') $from = $h->getValue();
                    if ($name === 'subject') $subject = $h->getValue();
                }

                preg_match('/<([^>]+)>/', $from, $matches);
                $senderEmail = trim($matches[1] ?? $from);
                $senderLower = strtolower($senderEmail);

                if ($senderLower === '' || $senderLower === $ownEmail) {
                    continue;
                }

                $snippet = $msg->getSnippet() ?? '';
                if ($this->isBounceNotification($from, $subject, $snippet)) {
                    continue;
                }

                $msgThreadId = $msg->getThreadId();
                $msgTimestamp = $msg->getInternalDate() ? (int) floor($msg->getInternalDate() / 1000) : time();
                $receivedAt = \Carbon\Carbon::createFromTimestamp($msgTimestamp);

                foreach ($sentRecipients as $rec) {
                    $threadMatch = !empty($rec->provider_thread_id) && $rec->provider_thread_id === $msgThreadId;
                    $emailMatch = strtolower($rec->email) === $senderLower;
                    $sentTs = $rec->sent_at ? $rec->sent_at->timestamp : $campaign->created_at->timestamp;

                    if ($threadMatch || ($emailMatch && $msgTimestamp >= ($sentTs - 120))) {
                        if (!EmailReply::where('provider_message_id', $msgId)->exists()) {
                            EmailReply::create([
                                'contact_id' => $rec->contact_id,
                                'campaign_id' => $campaign->id,
                                'campaign_recipient_id' => $rec->id,
                                'sender_email' => $senderEmail,
                                'sender_name' => trim(str_replace("<{$senderEmail}>", '', $from)),
                                'subject' => $subject,
                                'snippet' => $snippet,
                                'provider_message_id' => $msgId,
                                'provider_thread_id' => $msgThreadId,
                                'received_at' => $receivedAt,
                                'status' => 'unread',
                            ]);
                        }

                        if (!$rec->replied_at) {
                            $rec->update(['replied_at' => $receivedAt]);
                            $repliedCount++;
                        }

                        if ($rec->contact) {
                            $rec->contact->update([
                                'status' => 'Replied',
                                'reply_status' => 'Replied',
                            ]);
                        }
                    }
                }
            }

            $totalReplies = $campaign->recipients()->whereNotNull('replied_at')->count();
            if ($campaign->replied_count !== $totalReplies) {
                $campaign->update(['replied_count' => $totalReplies]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Gmail reply sync failed', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $repliedCount;
    }

    protected function isBounceNotification(string $from, string $subject, string $fullText): bool
    {
        $haystack = strtolower($from . ' ' . $subject . ' ' . $fullText);
        $indicators = [
            'mailer-daemon',
            'mail delivery subsystem',
            'delivery status notification (failure)',
            'address not found',
            'message blocked',
            'undeliverable',
            'mail delivery failed',
            '550 5.1.1',
            '550 5.7.1',
            'does not exist',
            'delivery incomplete',
        ];

        foreach ($indicators as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function extractBounceReason(string $fullText, string $snippet): string
    {
        $lower = strtolower($fullText);
        if (str_contains($lower, 'address not found') || str_contains($lower, '5.1.1') || str_contains($lower, 'does not exist')) {
            return 'Address not found — recipient email does not exist.';
        }
        if (str_contains($lower, 'message blocked') || str_contains($lower, '5.7.1') || str_contains($lower, 'blocked')) {
            return 'Message blocked by recipient mail server.';
        }
        if (str_contains($lower, 'quota') || str_contains($lower, 'mailbox full') || str_contains($lower, '5.2.2')) {
            return 'Recipient mailbox full / over quota.';
        }

        $clean = trim(preg_replace('/\s+/', ' ', $snippet));
        return $clean !== '' ? Str::limit($clean, 180) : 'Bounced / Undeliverable (Delivery Status Notification).';
    }

    protected function extractGmailPlainText($part): string
    {
        $text = '';
        $body = $part->getBody();
        if ($body && $body->getData()) {
            $decoded = base64_decode(strtr($body->getData(), '-_', '+/'));
            if ($decoded !== false) {
                $text .= strip_tags($decoded) . "\n";
            }
        }

        $parts = $part->getParts() ?? [];
        foreach ($parts as $subPart) {
            $text .= $this->extractGmailPlainText($subPart);
        }

        return $text;
    }

    /**
     * Resolve the absolute path of an attachment file across storage disks.
     */
    protected function getAttachmentPath($attachment): ?string
    {
        if (!$attachment || empty($attachment->file_path)) {
            return null;
        }

        $path = Storage::path($attachment->file_path);
        if (file_exists($path)) {
            return $path;
        }

        $fallback = storage_path('app/' . $attachment->file_path);
        if (file_exists($fallback)) {
            return $fallback;
        }

        $privateFallback = storage_path('app/private/' . $attachment->file_path);
        if (file_exists($privateFallback)) {
            return $privateFallback;
        }

        return null;
    }
}
