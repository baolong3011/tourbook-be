<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactMail extends Mailable
{
    use Queueable, SerializesModels;

    public $contactData;

    public function __construct($contactData)
    {
        $this->contactData = $contactData;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Liên hệ mới từ ' . ($this->contactData['name'] ?? 'khách'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.contact',
            with: [
                'name'       => $this->contactData['name'] ?? null,
                'email'      => $this->contactData['email'] ?? null,
                'phone'      => $this->contactData['phone'] ?? null,
                'subject'    => $this->contactData['subject'] ?? null,
                'contactMessage' => $this->contactData['message'] ?? null,
                'created_at' => now()->format('d/m/Y H:i'),
            ]
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
