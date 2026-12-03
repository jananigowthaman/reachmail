<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function index()
    {
        $resumes = Attachment::where('file_type', 'resume')->latest()->get();
        $coverLetters = Attachment::where('file_type', 'cover_letter')->latest()->get();
        $others = Attachment::whereNotIn('file_type', ['resume', 'cover_letter'])->latest()->get();

        return view('resumes.index', compact('resumes', 'coverLetters', 'others'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,docx,doc|max:10240', // 10MB
            'display_name' => 'required|string|max:255',
            'file_type' => 'required|string',
            'description' => 'nullable|string|max:500',
            'is_default_resume' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $path = $file->store('resumes');

        $isDefault = $request->boolean('is_default_resume');

        // If setting as default resume, clear any existing default
        if ($isDefault && $validated['file_type'] === 'resume') {
            Attachment::where('is_default_resume', true)->update(['is_default_resume' => false]);
        }

        $attachment = Attachment::create([
            'display_name' => $validated['display_name'],
            'file_name' => $originalName,
            'file_path' => $path,
            'file_type' => $validated['file_type'],
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'is_default_resume' => $isDefault,
            'description' => $validated['description'] ?? null,
        ]);

        ActivityLog::log('file_uploaded', "Uploaded document {$attachment->display_name}", $attachment);

        return redirect()->route('resumes.index')->with('success', 'Document uploaded successfully.');
    }

    public function setDefaultResume(Attachment $attachment)
    {
        Attachment::where('is_default_resume', true)->update(['is_default_resume' => false]);
        $attachment->update(['is_default_resume' => true]);

        ActivityLog::log('default_resume_set', "Set {$attachment->display_name} as default resume", $attachment);

        return back()->with('success', "{$attachment->display_name} is now your default resume.");
    }

    public function download(Attachment $attachment)
    {
        $filePath = $attachment->file_path;

        if (empty($filePath)) {
            return back()->with('error', 'The requested file record does not have a valid file path.');
        }

        try {
            if (Storage::exists($filePath)) {
                return Storage::download($filePath, $attachment->file_name ?? basename($filePath));
            }

            $localAppPath = storage_path('app/' . $filePath);
            if (file_exists($localAppPath)) {
                return response()->download($localAppPath, $attachment->file_name ?? basename($filePath));
            }

            $localPrivatePath = storage_path('app/private/' . $filePath);
            if (file_exists($localPrivatePath)) {
                return response()->download($localPrivatePath, $attachment->file_name ?? basename($filePath));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('error', 'The requested file could not be found on storage.');
    }

    public function destroy(Attachment $attachment)
    {
        $filePath = $attachment->file_path;

        if (!empty($filePath)) {
            try {
                if (Storage::exists($filePath)) {
                    Storage::delete($filePath);
                } elseif (file_exists(storage_path('app/' . $filePath))) {
                    @unlink(storage_path('app/' . $filePath));
                } elseif (file_exists(storage_path('app/private/' . $filePath))) {
                    @unlink(storage_path('app/private/' . $filePath));
                }
            } catch (\Throwable $e) {
                // Report error but do not block deletion of database record
                report($e);
            }
        }

        $name = $attachment->display_name ?? 'Attachment';
        $attachment->delete();

        ActivityLog::log('file_deleted', "Deleted file {$name}");

        return redirect()->route('resumes.index')->with('success', "File {$name} removed.");
    }
}
