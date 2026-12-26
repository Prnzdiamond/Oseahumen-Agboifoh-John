<?php

namespace App\Services\Outreach;

use Illuminate\Support\Collection;

class LeadCsv
{
    private const COLUMNS = ['name', 'type', 'country', 'city', 'channel', 'email', 'phone', 'handle', 'website', 'problem', 'status', 'message'];

    public static function build(Collection $leads): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::COLUMNS, escape: '');

        foreach ($leads as $lead) {
            fputcsv($out, array_map(function (string $column) use ($lead) {
                // A message is multi-line; one lead stays on one line.
                $value = preg_replace('/\s*[\r\n]+\s*/', ' ', (string) $lead->{$column});

                // Scraped text must never run as a spreadsheet formula.
                return preg_match('/^[=+\-@\t]/', $value) ? "'$value" : $value;
            }, self::COLUMNS), escape: '');
        }

        rewind($out);

        return stream_get_contents($out);
    }
}
