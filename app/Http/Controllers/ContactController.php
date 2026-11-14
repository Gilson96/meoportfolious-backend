<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'min:2', 'max:5000'],
            'website' => ['nullable', 'string'],
        ]);

        if (filled($validated['website'] ?? null)) {
            return response()->noContent();
        }

        $recipient = config('mail.contact_to');

        abort_unless(filled($recipient), 503, 'Contact email is not configured.');

        Mail::to($recipient)->send(new ContactMessage(
            senderName: $validated['name'],
            senderEmail: $validated['email'],
            body: $validated['message'],
        ));

        return response()->noContent();
    }
}
