<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Newsletter — shell sẵn sàng dùng.
 *
 * Usage:
 *   Mail::to($email)->send(new NewsletterMail([
 *       'title'     => 'Tour hè 2026 — Giảm đến 30%',
 *       'heroImage' => 'https://...',
 *       'intro'     => 'Mùa hè rực rỡ đã đến...',
 *       'tours'     => [
 *           ['title' => 'Phú Quốc 4N3Đ', 'image' => '...', 'destination' => 'Phú Quốc',
 *            'base_price' => 5500000, 'duration' => 4, 'id' => 1],
 *           ...
 *       ],
 *       'promoCode' => 'SUMMER30',
 *       'promoDesc' => 'Áp dụng cho tour đặt từ 1/6 đến 31/8',
 *       'userEmail' => $recipient->email,
 *   ]));
 */
class NewsletterMail extends Mailable
{
    use Queueable, SerializesModels;

    public $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->data['subject'] ?? ($this->data['title'] ?? 'Newsletter TourBook'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.newsletter',
            with: [
                'title'     => $this->data['title']     ?? null,
                'heroImage' => $this->data['heroImage'] ?? null,
                'intro'     => $this->data['intro']     ?? null,
                'tours'     => $this->data['tours']     ?? [],
                'promoCode' => $this->data['promoCode'] ?? null,
                'promoDesc' => $this->data['promoDesc'] ?? null,
                'userEmail' => $this->data['userEmail'] ?? null,
            ]
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
