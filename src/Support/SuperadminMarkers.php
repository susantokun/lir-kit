<?php

namespace Lir\Kit\Support;

/**
 * Penanda bagian dokumentasi yang hanya untuk superadmin. Di berkas markdown penandanya komentar HTML, jadi tidak terlihat
 * di GitHub:
 *   - blok: baris `<!-- superadmin:begin -->` sampai `<!-- superadmin:end -->`
 *   - satu baris (mis. baris tabel): `<!-- superadmin -->` di mana saja dalam baris itu
 */
final class SuperadminMarkers
{
    private const BLOCK = '/^[ \t]*<!-- superadmin:begin -->[ \t]*\n.*?^[ \t]*<!-- superadmin:end -->[ \t]*(\n|\z)/ms';

    private const LINE = '/^[^\n]*<!-- superadmin -->[^\n]*(\n|\z)/m';

    /**
     * Membuang bagian khusus superadmin beserta penandanya, untuk pembaca lain.
     */
    public static function hide(string $markdown): string
    {
        $markdown = str_replace("\r\n", "\n", $markdown);

        return (string) preg_replace([self::BLOCK, self::LINE], '', $markdown);
    }

    /**
     * Membuang penandanya saja; isinya tetap (untuk superadmin dan untuk terminal).
     */
    public static function strip(string $markdown): string
    {
        $markdown = str_replace("\r\n", "\n", $markdown);
        $markdown = (string) preg_replace('/^[ \t]*<!-- superadmin:(begin|end) -->[ \t]*(\n|\z)/m', '', $markdown);

        return (string) preg_replace('/[ \t]*<!-- superadmin -->/', '', $markdown);
    }
}
