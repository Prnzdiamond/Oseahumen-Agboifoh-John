<?php

namespace App\Mail;

use App\Models\Lead;
use App\Models\OutreachSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A plain-text message to one lead, always with a way out. */
class OutreachEmail extends Mailable
{
    public function __construct(public Lead $lead, public OutreachSetting $settings) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->lead->subject,
            replyTo: $this->settings->reply_email ? [new Address($this->settings->reply_email)] : [],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->lead->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.outreach.message');
    }
}
