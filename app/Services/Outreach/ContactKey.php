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
        'sites.google.com', 'youtube.com', 'finelib.com', 'jiji.ng', 'goo.gl', 'bit.ly',
    ];

    private const DIAL_CODES = [
        'NG' => '234', 'GH' => '233', 'KE' => '254', 'ZA' => '27', 'US' => '1', 'CA' => '1',
        'GB' => '44', 'UK' => '44', 'IE' => '353', 'DE' => '49', 'FR' => '33', 'AE' => '971',
        'IN' => '91', 'AU' => '61',
    ];

    private const SOCIAL_HOSTS = ['instagram.com' => 'instagram', 'tiktok.com' => 'tiktok', 'x.com' => 'x', 'twitter.com' => 'x'];

    /** First path segments that are pages of the site, not somebody's profile. */
    private const NOT_PROFILES = ['p', 'reel', 'reels', 'explore', 'stories', 'share', 'intent', 'i', 'hashtag', 'search', 'home', 'tag', 'video'];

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

        foreach (['handle', 'website'] as $field) {
            if ($profile = self::profile($lead[$field] ?? null)) {
                $keys[] = "handle:{$profile['platform']}:{$profile['handle']}";
            }
        }

        $typed = trim((string) ($lead['handle'] ?? ''));

        if ($typed !== '' && ! str_contains($typed, '/') && ($handle = self::handle($typed))) {
            // On an email or WhatsApp lead the platform is unknown, so block all three.
            $platforms = in_array($lead['channel'] ?? null, ['instagram', 'tiktok', 'x'], true)
                ? [$lead['channel']]
                : ['instagram', 'tiktok', 'x'];

            foreach ($platforms as $platform) {
                $keys[] = "handle:$platform:$handle";
            }
        }

        return array_values(array_unique($keys));
    }

    /** International form (+234...), or null when it cannot be worked out. */
    public static function phone(?string $phone, ?string $country): ?string
    {
        // Listings often give several numbers in one field; take the first.
        $phone = trim(preg_split('#[/,;|]|\bor\b#i', (string) $phone)[0]);
        // "+234 (0)803" means the 0 is dropped when the country code is used.
        if (str_starts_with($phone, '+') || str_starts_with($phone, '00')) {
            $phone = preg_replace('/\(\s*0\s*\)/', '', $phone);
        }

        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) < 7) {
            return null;
        }

        $code = self::DIAL_CODES[strtoupper((string) $country)] ?? null;

        $full = match (true) {
            str_starts_with($phone, '+') => $digits,
            str_starts_with($digits, '00') => substr($digits, 2),
            $code === null => '',
            str_starts_with($digits, '0') => $code.substr($digits, 1),
            str_starts_with($digits, $code) && strlen($digits) > 10 => $digits,
            default => $code.$digits,
        };

        return strlen($full) >= 8 && strlen($full) <= 15 ? "+$full" : null;
    }

    private static function domain(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $host = parse_url(str_contains($url, '://') ? $url : "https://$url", PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', strtolower((string) $host));

        foreach (self::SHARED_HOSTS as $shared) {
            if ($host === $shared || str_ends_with($host, ".$shared")) {
                return null;
            }
        }

        return $host === '' ? null : $host;
    }

    /** @return array{platform: string, handle: string}|null */
    private static function profile(?string $url): ?array
    {
        $url = strtolower(trim((string) $url));

        if (! str_contains($url, '/')) {
            return null;
        }

        $parts = parse_url(str_contains($url, '://') ? $url : "https://$url");
        $host = preg_replace('/^(www|m|mobile)\./', '', $parts['host'] ?? '');
        $platform = self::SOCIAL_HOSTS[$host] ?? null;
        $handle = ltrim(explode('/', trim($parts['path'] ?? '', '/'))[0], '@');

        return $platform && $handle !== '' && ! in_array($handle, self::NOT_PROFILES, true)
            ? ['platform' => $platform, 'handle' => $handle]
            : null;
    }

    public static function handle(?string $handle): ?string
    {
        $handle = strtolower(trim((string) $handle, " \t\n/@"));

        // A pasted link counts only if it points at a profile.
        if (str_contains($handle, '/')) {
            return self::profile($handle)['handle'] ?? null;
        }

        return $handle === '' ? null : $handle;
    }
}
