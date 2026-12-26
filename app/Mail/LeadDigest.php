<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** Tells John what the last run found, with a button for each lead. */
class LeadDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Collection $leads) {}

    public function envelope(): Envelope
    {
        $count = $this->leads->count();

        return new Envelope(subject: $count.' new '.($count === 1 ? 'lead' : 'leads').' to message');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.outreach.digest');
    }
}
