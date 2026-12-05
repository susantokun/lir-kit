<?php

namespace Lir\Kit\Support;

/**
 * What the installer looks at in the application before the starter can work: the npm packages the kit's own
 * components (resources/js/ui, built on shadcn with Base UI) need, and the routes the account pages have to post to.
 */
final class StarterSetup
{
    /**
     * The npm packages the kit's components import. clsx and tailwind-merge are for cn() in "@/lib/utils".
     *
     * @var list<string>
     */
    public const PACKAGES = ['@base-ui/react', 'class-variance-authority', 'clsx', 'lucide-react', 'react-day-picker', 'tailwind-merge'];

    /**
     * What stands in the way of the React side in this application; empty when nothing was found. An application
     * without a package.json has no React side to check.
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
     * Where the account pages should post, judged by the application's routes. Fortify's routes win; the Laravel
     * React starter kit's are used when Fortify's are not there.
     *
     * @param  list<string>  $routes  each as "METHOD uri", e.g. "PATCH settings/profile"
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
     * The starter's config/account.ts with these endpoints; null when the file is not the shape the starter ships.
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
