<?php

namespace App\Http\Controllers\Outreach;

use App\Http\Controllers\Controller;
use App\Mail\LeadDigest;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Services\Outreach\ContactKey;
use App\Services\Outreach\LeadIntake;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * What the Claude routine can do: read its brief and add leads. It cannot
 * list contacts, approve or send.
 */
class ApiController extends Controller
{
    public function __construct(private LeadIntake $intake) {}

    public function brief(): JsonResponse
    {
        $settings = OutreachSetting::current();
        $keys = DB::table('lead_keys')->pluck('key')->merge(Suppression::pluck('key'))->unique();

        return response()->json([
            'paused' => $settings->paused,
            'want_dm' => $settings->paused ? 0 : $this->intake->remaining($settings, 'instagram'),
            'want_email' => $settings->paused ? 0 : $this->intake->remaining($settings, 'email'),
            'targets' => $settings->targets,
            'places' => $settings->places,
            'sender' => [
                'name' => $settings->sender_name,
                'portfolio_url' => $settings->portfolio_url,
                'reply_email' => $settings->reply_email,
                'whatsapp' => $settings->whatsapp,
                'postal_address' => $settings->postal_address,
            ],
            'skip' => [
                'domains' => $keys->filter(fn ($k) => str_starts_with($k, 'domain:'))
                    ->map(fn ($k) => substr($k, 7))->values(),
                'key_hashes' => $keys->map(fn ($k) => hash('sha256', $k))->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $settings = OutreachSetting::current();
        abort_if($settings->paused, 409, 'Outreach is paused.');

        $data = $request->validate([
            'leads' => ['required', 'array', 'max:50'],
            'leads.*.name' => ['required', 'string', 'max:150'],
            'leads.*.type' => ['required', Rule::in(Lead::TYPES)],
            'leads.*.country' => ['required', 'string', 'size:2'],
            'leads.*.city' => ['nullable', 'string', 'max:100'],
            'leads.*.channel' => ['required', Rule::in(Lead::CHANNELS)],
            'leads.*.email' => ['nullable', 'email', 'max:255', 'required_if:leads.*.channel,email'],
            'leads.*.phone' => ['nullable', 'string', 'max:40', 'required_if:leads.*.channel,whatsapp'],
            'leads.*.handle' => ['nullable', 'string', 'max:100', 'required_if:leads.*.channel,instagram,tiktok,x'],
            'leads.*.website' => ['nullable', 'url:http,https', 'max:500'],
            'leads.*.problem' => ['required', 'string', 'max:1000'],
            'leads.*.evidence_url' => ['required', 'url:http,https', 'max:500'],
            'leads.*.checks' => ['nullable', 'array', 'max:20'],
            'leads.*.checks.*' => ['string', 'max:300'],
            'leads.*.confirmed' => ['required', 'boolean'],
            'leads.*.subject' => ['nullable', 'string', 'max:200', 'required_if:leads.*.channel,email'],
            'leads.*.message' => ['required', 'string', 'max:2000', $this->wordLimit($request)],
        ]);

        $leads = array_map(function (array $lead) {
            $lead['country'] = strtoupper($lead['country']);

            if ($lead['channel'] === 'whatsapp') {
                abort_if(ContactKey::phone($lead['phone'], $lead['country']) === null, 422, 'Unusable WhatsApp number.');
            }

            return $lead;
        }, $data['leads']);

        $result = $this->intake->add($leads);
        $settings->update(['last_run_at' => now(), 'stale_alerted_at' => null]);

        $to = config('services.outreach.notify_email');

        if ($to && $result['added'] !== []) {
            Mail::to($to)->queue(new LeadDigest(collect($result['added'])));
        }

        return response()->json([
            'added' => count($result['added']),
            'rejected' => $result['rejected'],
        ]);
    }

    /** DMs stay under 90 words, email bodies under 150. */
    private function wordLimit(Request $request): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request) {
            $channel = $request->input(str_replace('.message', '.channel', $attribute));
            $limit = $channel === 'email' ? 150 : 90;

            if (count(preg_split('/\s+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY)) >= $limit) {
                $fail("The message must be under $limit words.");
            }
        };
    }
}
