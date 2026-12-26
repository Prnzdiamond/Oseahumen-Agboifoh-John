<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RoutineStale extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $lastRun) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'The outreach routine has stopped running');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>No leads run since '.e($this->lastRun).' (UTC). Check the routine in Claude.</p>');
    }
}
