<?php

namespace Lir\Kit\Support;

/**
 * Yang diperiksa installer di aplikasi sebelum starter bisa jalan: paket npm yang dibutuhkan komponen kit
 * (resources/js/ui, berbasis shadcn dengan Base UI), dan rute tujuan form halaman akun.
 */
final class StarterSetup
{
    /**
     * Paket npm yang diimpor komponen kit. clsx dan tailwind-merge untuk cn() di "@/lib/utils".
     *
     * @var list<string>
     */
    public const PACKAGES = ['@base-ui/react', 'class-variance-authority', 'clsx', 'lucide-react', 'react-day-picker', 'tailwind-merge'];

    /**
     * Yang menghalangi sisi React di aplikasi ini; kosong bila tidak ada. Aplikasi tanpa package.json tidak punya sisi React untuk diperiksa.
     *
     * @return list<string>
     */
    public static function frontendProblems(string $basePath): array
    {
        if (! is_file("{$basePath}/package.json")) {
            return [];
        }

        $problems = [];
        $package = json_decode((string) file_get_contents("{$basePath}/package.json"), true);
        $installed = is_array($package) ? ($package['dependencies'] ?? []) + ($package['devDependencies'] ?? []) : [];
        $missing = array_values(array_filter(self::PACKAGES, fn (string $name) => ! isset($installed[$name])));

        if ($missing !== []) {
            $problems[] = 'Paket yang dipakai komponen kit belum ada: npm install '.implode(' ', $missing);
        }

        if (! is_file("{$basePath}/resources/js/lib/utils.ts")) {
            $problems[] = 'resources/js/lib/utils.ts (fungsi cn) belum ada: jalankan npx shadcn@latest init dengan Base UI.';
        }

        return $problems;
    }

    /**
     * Tujuan form halaman akun, dinilai dari rute aplikasi. Rute Fortify yang menang; rute starter kit React Laravel
     * dipakai bila rute Fortify tidak ada.
     *
     * @param  list<string>  $routes  masing-masing sebagai "METHOD uri", mis. "PATCH settings/profile"
     * @return array{profile: array{string, string}, password: array{string, string}, avatar: ?string}
     */
    public static function accountEndpoints(array $routes): array
    {
        $has = fn (string $route) => in_array($route, $routes, true);

        return [
            'profile' => ! $has('PUT user/profile-information') && $has('PATCH settings/profile')
                ? ['patch', '/settings/profile']
                : ['put', '/user/profile-information'],
            'password' => ! $has('PUT user/password') && $has('PUT settings/password')
                ? ['put', '/settings/password']
                : ['put', '/user/password'],
            'avatar' => $has('POST profile/avatar') ? '/profile/avatar' : null,
        ];
    }

    /**
     * config/account.ts starter dengan endpoint ini; null bila bentuk berkasnya bukan seperti yang dikirim starter.
     *
     * @param  array{profile: array{string, string}, password: array{string, string}, avatar: ?string}  $endpoints
     */
    public static function applyToAccountConfig(string $contents, array $endpoints): ?string
    {
        $replacements = [
            "/^  profile: \{ method: '[a-z]+', url: '[^']*' \},/m" => "  profile: { method: '{$endpoints['profile'][0]}', url: '{$endpoints['profile'][1]}' },",
            "/^  password: \{ method: '[a-z]+', url: '[^']*' \},/m" => "  password: { method: '{$endpoints['password'][0]}', url: '{$endpoints['password'][1]}' },",
            "/^  avatar: (?:'[^']*'|null),/m" => '  avatar: '.($endpoints['avatar'] === null ? 'null' : "'{$endpoints['avatar']}'").',',
        ];

        foreach ($replacements as $pattern => $line) {
            $contents = (string) preg_replace($pattern, $line, $contents, 1, $count);

            if ($count !== 1) {
                return null;
            }
        }

        return $contents;
    }
}
