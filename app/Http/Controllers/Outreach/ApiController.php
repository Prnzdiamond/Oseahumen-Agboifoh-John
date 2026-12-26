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
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
        // Every run starts here, including those with nothing to add.
        $settings->update(['last_run_at' => now(), 'stale_alerted_at' => null]);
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

        $data = $request->validate(['leads' => ['present', 'array', 'max:50']]);

        // Each lead is judged alone, so one bad one does not lose the rest.
        $leads = [];
        $invalid = [];

        foreach ($data['leads'] as $lead) {
            try {
                $leads[] = $this->check((array) $lead);
            } catch (ValidationException $e) {
                $name = is_string($lead['name'] ?? null) ? $lead['name'] : 'unnamed';
                $invalid[] = ['name' => $name, 'reason' => 'invalid: '.$e->getMessage()];
            }
        }

        $result = $this->intake->add($leads);
        $settings->update(['last_run_at' => now(), 'stale_alerted_at' => null]);

        $to = config('services.outreach.notify_email');

        if ($to && $result['added'] !== []) {
            Mail::to($to)->queue(new LeadDigest(collect($result['added'])));
        }

        return response()->json([
            'added' => count($result['added']),
            'rejected' => [...$invalid, ...$result['rejected']],
        ]);
    }

    /** @throws ValidationException */
    private function check(array $lead): array
    {
        $checked = Validator::make($lead, [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(Lead::TYPES)],
            'country' => ['required', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:100'],
            'channel' => ['required', Rule::in(Lead::CHANNELS)],
            'email' => ['nullable', 'email', 'max:240', 'required_if:channel,email'],
            'phone' => ['nullable', 'string', 'max:40', 'required_if:channel,whatsapp'],
            'handle' => ['nullable', 'string', 'max:100', 'required_if:channel,instagram,tiktok,x'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
            'problem' => ['required', 'string', 'max:1000'],
            'evidence_url' => ['required', 'url:http,https', 'max:500'],
            'checks' => ['nullable', 'array', 'max:20'],
            'checks.*' => ['string', 'max:300'],
            'confirmed' => ['required', 'boolean'],
            'subject' => ['nullable', 'string', 'max:200', 'required_if:channel,email'],
            'message' => ['required', 'string', 'max:2000', $this->wordLimit($lead['channel'] ?? null)],
        ])->validate();

        $checked['country'] = strtoupper($checked['country']);

        $unusable = match ($checked['channel']) {
            'whatsapp' => ContactKey::phone($checked['phone'], $checked['country']) === null,
            'instagram', 'tiktok', 'x' => ContactKey::handle($checked['handle']) === null,
            default => false,
        };

        if ($unusable) {
            throw ValidationException::withMessages(['contact' => 'Unusable number or handle. Use +countrycode numbers.']);
        }

        return $checked;
    }

    /** DMs stay under 90 words, email bodies under 150. */
    private function wordLimit(mixed $channel): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($channel) {
            $limit = $channel === 'email' ? 150 : 90;

            if (count(preg_split('/\s+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY)) >= $limit) {
                $fail("The message must be under $limit words.");
            }
        };
    }
}
