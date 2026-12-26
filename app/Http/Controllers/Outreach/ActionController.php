<?php

namespace App\Http\Controllers\Outreach;

use App\Http\Controllers\Controller;
use App\Jobs\SendOutreachEmail;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The pages behind the digest's buttons. Every route here is signed. */
class ActionController extends Controller
{
    public function show(Lead $lead): View
    {
        return view('outreach.lead', ['lead' => $lead]);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:save,approve,sent,skip'],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($lead->isOpen()) {
            $lead->fill(array_filter($request->only('subject', 'message'), 'filled'));
            $email = $lead->channel === 'email';

            match (true) {
                $data['action'] === 'skip' => $lead->status = 'skipped',
                $data['action'] === 'approve' && $email => $lead->fill(['status' => 'approved', 'claimed_at' => null]),
                $data['action'] === 'sent' && ! $email => $lead->fill(['status' => 'sent', 'sent_at' => now()]),
                default => null,
            };

            $lead->save();

            if ($data['action'] === 'approve' && $email) {
                SendOutreachEmail::dispatch($lead->id);
            }
        }

        return redirect()->to($request->fullUrl());
    }

    public function confirmUnsubscribe(Lead $lead): View
    {
        return view('outreach.unsubscribe', ['done' => false]);
    }

    public function unsubscribe(Lead $lead): View
    {
        $lead->optOut('unsubscribed');

        return view('outreach.unsubscribe', ['done' => true]);
    }
}
