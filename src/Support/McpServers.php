<?php

namespace Lir\Kit\Support;

use Illuminate\Filesystem\Filesystem;
use stdClass;

/**
 * Server MCP yang dipakai asisten AI di proyek kit (`.mcp.json` di root proyek, dibaca Claude Code). Laravel Boost hanya
 * menulis servernya sendiri dan mempertahankan server lain, jadi kit menambahkan miliknya di berkas yang sama.
 */
final class McpServers
{
    /**
     * Nama server => konfigurasinya. `shadcn` dipakai skill `shadcn` yang ikut lewat Boost.
     *
     * @var array<string, array{command: string, args: list<string>}>
     */
    public const SERVERS = [
        'shadcn' => ['command' => 'npx', 'args' => ['shadcn@latest', 'mcp']],
    ];

    /**
     * @param  string|null  $path  berkas `.mcp.json`; bawaannya di root proyek
     */
    public function __construct(private Filesystem $files, private ?string $path = null) {}

    public function path(): string
    {
        return $this->path ?? base_path('.mcp.json');
    }

    /**
     * Server kit yang belum ada di berkas. Server yang sudah ada, termasuk yang diubah proyek, tidak disentuh.
     *
     * @return list<string>|null null bila berkasnya ada tetapi bukan JSON objek
     */
    public function missing(): ?array
    {
        $config = $this->read();

        return $config === null ? null : $this->missingIn($config);
    }

    /**
     * Menambahkan server kit yang belum ada. Isi lain berkas dibiarkan apa adanya.
     *
     * @return list<string>|null server yang ditambahkan, atau null bila berkasnya tidak bisa dibaca sebagai JSON objek
     */
    public function ensure(): ?array
    {
        $config = $this->read();

        if ($config === null) {
            return null;
        }

        $missing = $this->missingIn($config);

        if ($missing === []) {
            return [];
        }

        if (! ($config->mcpServers ?? null) instanceof stdClass) {
            $config->mcpServers = new stdClass;
        }

        foreach ($missing as $name) {
            $config->mcpServers->{$name} = self::SERVERS[$name];
        }

        $this->files->put($this->path(), json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        return $missing;
    }

    /**
     * @return list<string>
     */
    private function missingIn(stdClass $config): array
    {
        $servers = $config->mcpServers ?? null;

        return array_values(array_filter(
            array_keys(self::SERVERS),
            fn (string $name): bool => ! ($servers instanceof stdClass && property_exists($servers, $name)),
        ));
    }

    private function read(): ?stdClass
    {
        if (! $this->files->exists($this->path())) {
            return new stdClass;
        }

        $config = json_decode($this->files->get($this->path()));

        return $config instanceof stdClass ? $config : null;
    }
}
