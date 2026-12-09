<?php

use Lir\Kit\Support\Changelog;

const CHANGELOG_SAMPLE = <<<'MD'
# Changelog

## [0.3.0] - 2026-01-03: tiga

### Backend
- Sesuatu.

### Upgrade
- Langkah tiga.

## [0.2.0] - 2026-01-02

### Upgrade
- Tidak ada langkah khusus.

## [0.1.1] - 2026-01-01

### Upgrade
- Langkah satu.
  Masih langkah satu.

### Tooling
- Bukan langkah.

## [0.1.0] - 2026-01-01

### Upgrade
- Langkah awal.
MD;

it('returns the upgrade steps after the given version, oldest first, without empty ones', function () {
    expect(Changelog::upgradeSteps(CHANGELOG_SAMPLE, '0.1.0'))->toBe([
        '0.1.1' => "- Langkah satu.\n  Masih langkah satu.",
        '0.3.0' => '- Langkah tiga.',
    ]);
});

it('stops at the given upper version', function () {
    expect(Changelog::upgradeSteps(CHANGELOG_SAMPLE, '0.1.0', '0.2.0'))->toBe(['0.1.1' => "- Langkah satu.\n  Masih langkah satu."]);
});

it('reads a changelog with CRLF line endings the same way', function () {
    expect(Changelog::upgradeSteps(str_replace("\n", "\r\n", CHANGELOG_SAMPLE), '0.2.0'))->toBe(['0.3.0' => '- Langkah tiga.']);
});

it('ships the changelog the update command reads', function () {
    expect(Changelog::upgradeSteps((string) file_get_contents(Changelog::path()), '0.34.5', '1.0.0'))->toHaveKey('1.0.0');
});
