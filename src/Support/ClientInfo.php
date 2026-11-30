<?php

namespace Lir\Kit\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * What can be told about a visitor: the device from the user agent, and the place from the IP address.
 */
final class ClientInfo
{
    /**
     * "Firefox 126 · Windows 10/11 · Komputer". Browsers do not reveal the computer's own name; phones and tablets do
     * reveal their model, which is shown when present.
     */
    public static function device(?string $agent): string
    {
        if (blank($agent)) {
            return __('Tidak diketahui');
        }

        [$browser, $pattern] = match (true) {
            str_contains($agent, 'Edg/') => ['Edge', '/Edg\/(\d+)/'],
            str_contains($agent, 'OPR/') => ['Opera', '/OPR\/(\d+)/'],
            str_contains($agent, 'Firefox/') => ['Firefox', '/Firefox\/(\d+)/'],
            str_contains($agent, 'Chrome/') => ['Chrome', '/Chrome\/(\d+)/'],
            str_contains($agent, 'Safari/') => ['Safari', '/Version\/(\d+)/'],
            default => [__('Peramban lain'), null],
        };
        $version = $pattern !== null && preg_match($pattern, $agent, $found) ? ' '.$found[1] : '';

        $system = match (true) {
            str_contains($agent, 'Windows NT 10.0') => 'Windows 10/11',
            str_contains($agent, 'Windows') => 'Windows',
            preg_match('/Android ([\d.]+)/', $agent, $android) === 1 => 'Android '.$android[1],
            preg_match('/OS (\d+)[_.](\d+)[\w_.]* like Mac OS X/', $agent, $ios) === 1 => "iOS {$ios[1]}.{$ios[2]}",
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => __('Sistem lain'),
        };

        $type = match (true) {
            str_contains($agent, 'iPad'), str_contains($agent, 'Tablet'), str_contains($agent, 'Android') && ! str_contains($agent, 'Mobile') => __('Tablet'),
            str_contains($agent, 'Mobile'), str_contains($agent, 'iPhone') => __('Ponsel'),
            default => __('Komputer'),
        };

        $model = match (true) {
            preg_match('/Android [\d.]+; ([^;)]+?)(?: Build|[;)])/', $agent, $phone) === 1 && trim($phone[1]) !== 'K' => trim($phone[1]),
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            default => null,
        };

        return mb_substr("{$browser}{$version} · {$system} · ".($model === null ? $type : "{$model} ({$type})"), 0, 120);
    }

    /**
     * "Jakarta, Indonesia". Private addresses are "the local network". Public ones are only looked up when the
     * application set `sessions.geoip_url`, because that sends the visitor's address to that service.
     */
    public static function location(?string $ip): ?string
    {
        if (blank($ip)) {
            return null;
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return __('Jaringan lokal');
        }

        $url = (string) config('lir-kit.sessions.geoip_url');

        if ($url === '') {
            return null;
        }

        $label = Cache::get("lir-kit:geoip:{$ip}");

        if ($label === null) {
            try {
                $found = (array) Http::timeout(2)->acceptJson()->get(str_replace('{ip}', rawurlencode($ip), $url))->json();
                $label = implode(', ', array_unique(array_filter([$found['city'] ?? null, $found['regionName'] ?? $found['region'] ?? null, $found['country'] ?? $found['country_name'] ?? null], 'is_string')));
            } catch (Throwable) {
                $label = '';
            }

            Cache::put("lir-kit:geoip:{$ip}", $label, $label === '' ? now()->addHour() : now()->addDays(30));
        }

        return $label === '' ? null : mb_substr($label, 0, 150);
    }
}
