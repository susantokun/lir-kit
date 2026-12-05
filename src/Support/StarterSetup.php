<?php

namespace Lir\Kit\Support;

/**
 * What the installer looks at in the application before the starter can work: the shadcn components the kit's React
 * files are built on, and the routes the account pages have to post to.
 */
final class StarterSetup
{
    /**
     * The shadcn components the kit imports from "@/components/ui".
     *
     * @var list<string>
     */
    public const COMPONENTS = [
        'alert', 'attachment', 'avatar', 'badge', 'breadcrumb', 'button', 'calendar', 'card', 'checkbox', 'collapsible', 'dialog', 'dropdown-menu',
        'field', 'input', 'input-group', 'kbd', 'popover', 'radio-group', 'scroll-area', 'separator', 'sheet', 'sidebar',
        'skeleton', 'spinner', 'switch', 'table', 'textarea', 'tooltip',
    ];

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
        $shadcn = is_file("{$basePath}/components.json") ? json_decode((string) file_get_contents("{$basePath}/components.json"), true) : null;
        $style = is_array($shadcn) ? (string) ($shadcn['style'] ?? '') : '';
        $overwrite = '';

        if (! str_starts_with($style, 'base-')) {
            $problems[] = 'shadcn belum memakai Base UI (components.json: style "'.($style === '' ? 'tidak ada' : $style).'"). '
                .'Kit tidak bekerja dengan komponen Radix: ubah style menjadi "base-nova", lalu pasang ulang komponennya dengan --overwrite.';
            $overwrite = ' --overwrite';
        }

        $missing = array_values(array_filter(self::COMPONENTS, fn (string $name) => ! is_file("{$basePath}/resources/js/components/ui/{$name}.tsx")));

        if ($overwrite !== '') {
            $problems[] = 'Pasang komponen: npx shadcn@latest add '.implode(' ', self::COMPONENTS).$overwrite;
        } elseif ($missing !== []) {
            $problems[] = 'Komponen shadcn belum ada: npx shadcn@latest add '.implode(' ', $missing);
        }

        $package = json_decode((string) file_get_contents("{$basePath}/package.json"), true);
        $installed = is_array($package) ? ($package['dependencies'] ?? []) + ($package['devDependencies'] ?? []) : [];

        if (! isset($installed['@base-ui/react'])) {
            $problems[] = 'Paket @base-ui/react belum ada (shadcn tidak selalu memasangnya): npm install @base-ui/react';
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
