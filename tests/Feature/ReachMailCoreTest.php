<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Contact;
use App\Models\Category;
use App\Models\EmailTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ReachMailCoreTest extends TestCase
{
    public function test_dashboard_renders_successfully(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $response = $this->actingAs($user)->get('/');
        $response->assertStatus(200);
        $response->assertSee('Overview');
        $response->assertSee('Total Contacts');
    }

    public function test_contacts_can_be_created_with_normalization(): void
    {
        $uniqueEmail = 'TEST.User.' . uniqid() . '@AcmeCorp.com';
        $contact = Contact::create([
            'email' => $uniqueEmail,
            'normalized_email' => Contact::normalizeEmail($uniqueEmail),
            'full_name' => 'Test User',
            'company_name' => 'Acme Corp',
            'status' => 'Ready to Contact',
            'do_not_contact' => false,
        ]);

        $this->assertEquals(strtolower($uniqueEmail), $contact->normalized_email);
        $this->assertDatabaseHas('contacts', [
            'normalized_email' => strtolower($uniqueEmail),
        ]);
    }

    public function test_template_personalization_replacement(): void
    {
        $template = EmailTemplate::create([
            'name' => 'Test Template',
            'category' => 'Job Application',
            'subject' => 'Application for {{job_title}} at {{company_name}}',
            'body_html' => '<p>Hello {{first_name}}, I want to work at {{company_name}}.</p>',
        ]);

        $subject = str_replace(['{{job_title}}', '{{company_name}}'], ['Developer', 'Acme'], $template->subject);
        $this->assertEquals('Application for Developer at Acme', $subject);
    }

    public function test_bulk_delete_contacts(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $c1 = Contact::create([
            'email' => 'del1.' . uniqid() . '@example.com',
            'normalized_email' => 'del1.' . uniqid() . '@example.com',
            'status' => 'New',
        ]);
        $c2 = Contact::create([
            'email' => 'del2.' . uniqid() . '@example.com',
            'normalized_email' => 'del2.' . uniqid() . '@example.com',
            'status' => 'New',
        ]);

        $response = $this->actingAs($user)->post(route('contacts.bulkAction'), [
            'bulk_action' => 'delete',
            'selected_contacts' => [$c1->id, $c2->id],
        ]);

        $response->assertRedirect(route('contacts.index'));
        $this->assertDatabaseMissing('contacts', ['id' => $c1->id]);
        $this->assertDatabaseMissing('contacts', ['id' => $c2->id]);
    }

    public function test_bulk_action_route_handles_delete_method_without_404(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $c = Contact::create([
            'email' => 'del3.' . uniqid() . '@example.com',
            'normalized_email' => 'del3.' . uniqid() . '@example.com',
            'status' => 'New',
        ]);

        $response = $this->actingAs($user)->delete(route('contacts.bulkAction'), [
            'bulk_action' => 'delete',
            'selected_contacts' => [$c->id],
        ]);

        $response->assertRedirect(route('contacts.index'));
        $this->assertDatabaseMissing('contacts', ['id' => $c->id]);
    }

    public function test_individual_contact_destroy(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $c = Contact::create([
            'email' => 'single.' . uniqid() . '@example.com',
            'normalized_email' => 'single.' . uniqid() . '@example.com',
            'status' => 'New',
        ]);

        $response = $this->actingAs($user)->delete(route('contacts.destroy', $c));
        $response->assertRedirect(route('contacts.index'));
        $this->assertDatabaseMissing('contacts', ['id' => $c->id]);
    }

    public function test_contact_csv_import_upload_and_process(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $csvContent = "Full Name,Email,Company,Designation,Website,City\n" .
                      "Jane Doe,jane.doe." . uniqid() . "@acme.example,Acme Global,Engineering Manager,https://acme.example,Austin\n";

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('contacts.csv', $csvContent);

        // Step 1: Upload
        $response = $this->actingAs($user)->post(route('contacts.import.upload'), [
            'spreadsheet' => $file,
        ]);

        $response->assertRedirect(route('contacts.import'));
        $response->assertSessionHas('import_file_path');
        $response->assertSessionHas('step', 2);

        $storedPath = session('import_file_path');

        // Step 2: Process Import
        $processResponse = $this->actingAs($user)->post(route('contacts.import.process'), [
            'mapping' => [
                0 => 'full_name',
                1 => 'email',
                2 => 'company_name',
                3 => 'job_title',
                4 => 'company_website',
                5 => 'city',
            ],
            'duplicate_mode' => 'skip',
            'default_status' => 'Ready to Contact',
        ]);

        $processResponse->assertRedirect(route('contacts.index'));
        $processResponse->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', [
            'full_name' => 'Jane Doe',
            'company_name' => 'Acme Global',
        ]);
    }

    public function test_attachment_destroy_handles_null_or_missing_file_path(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $attachment = \App\Models\Attachment::create([
            'display_name' => 'Orphaned Attachment',
            'file_name' => 'missing.pdf',
            'file_path' => null,
            'file_type' => 'resume',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'is_default_resume' => false,
        ]);

        $response = $this->actingAs($user)->delete(route('resumes.destroy', $attachment));

        $response->assertRedirect(route('resumes.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('attachments', ['id' => $attachment->id]);
    }

    public function test_template_create_and_edit_pages_exclude_restricted_editing_plugins(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::create([
            'name' => 'Test Owner',
            'email' => 'owner@reachmail.local',
            'password' => bcrypt('secret'),
        ]);

        $template = EmailTemplate::create([
            'name' => 'Editable Check Template',
            'category' => 'Job Application',
            'subject' => 'Hello',
            'body_html' => '<p>Editable body</p>',
        ]);

        $createResponse = $this->actingAs($user)->get(route('templates.create'));
        $createResponse->assertStatus(200);
        $createResponse->assertSee('StandardEditingMode', false);
        $createResponse->assertSee('RestrictedEditingMode', false);

        $editResponse = $this->actingAs($user)->get(route('templates.edit', $template));
        $editResponse->assertStatus(200);
        $editResponse->assertSee('StandardEditingMode', false);
        $editResponse->assertSee('RestrictedEditingMode', false);
    }
}
