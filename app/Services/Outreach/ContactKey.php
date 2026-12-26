<?php

namespace App\Services\Outreach;

/**
 * THE single place that decides when two contact details are the same person.
 * Duplicate checks and opt-outs both compare the keys built here.
 */
class ContactKey
{
    /** Hosts many businesses share, so they identify nobody. */
    private const SHARED_HOSTS = [
        'instagram.com', 'facebook.com', 'tiktok.com', 'x.com', 'twitter.com', 'threads.com',
        'linkedin.com', 'linktr.ee', 'wa.me', 'api.whatsapp.com', 'forms.gle', 'share.google',
        'sites.google.com', 'youtube.com', 'finelib.com', 'jiji.ng',
    ];

    private const DIAL_CODES = ['NG' => '234', 'US' => '1', 'CA' => '1', 'GB' => '44', 'GH' => '233'];

    /** @return list<string> */
    public static function for(array $lead): array
    {
        $keys = [];

        if ($email = strtolower(trim((string) ($lead['email'] ?? '')))) {
            $keys[] = "email:$email";
        }

        if ($phone = self::phone($lead['phone'] ?? null, $lead['country'] ?? null)) {
            $keys[] = "phone:$phone";
        }

        if ($domain = self::domain($lead['website'] ?? null)) {
            $keys[] = "domain:$domain";
        }

        if ($handle = self::handle($lead['handle'] ?? null)) {
            $platform = in_array($lead['channel'] ?? null, ['tiktok', 'x'], true) ? $lead['channel'] : 'instagram';
            $keys[] = "handle:$platform:$handle";
        }

        return $keys;
    }

    /** International form (+234...), or null when there are no usable digits. */
    public static function phone(?string $phone, ?string $country): ?string
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) < 7) {
            return null;
        }

        if (str_starts_with($phone, '+')) {
            return "+$digits";
        }

        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        $code = self::DIAL_CODES[strtoupper((string) $country)] ?? null;

        if ($code === null) {
            return $digits;
        }

        if (str_starts_with($digits, '0')) {
            return '+'.$code.substr($digits, 1);
        }

        if (str_starts_with($digits, $code) && strlen($digits) > 10) {
            return "+$digits";
        }

        return "+$code$digits";
    }

    private static function domain(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $host = parse_url(str_contains($url, '://') ? $url : "https://$url", PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', strtolower((string) $host));

        return $host === '' || in_array($host, self::SHARED_HOSTS, true) ? null : $host;
    }

    private static function handle(?string $handle): ?string
    {
        $handle = strtolower(trim((string) $handle, " \t\n/@"));

        // A pasted profile link counts as its last path segment.
        if (str_contains($handle, '/')) {
            $handle = ltrim(basename((string) parse_url($handle, PHP_URL_PATH)), '@');
        }

        return $handle === '' ? null : $handle;
    }
}
