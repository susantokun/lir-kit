<?php

/**
 * Laravel Boost melewati skill tanpa name dan description di front matter, tanpa memberi tahu proyek.
 */
it('ships every Boost skill with a name that matches its folder and a description', function (string $folder) {
    $content = (string) file_get_contents("{$folder}/SKILL.md");

    expect($content)->toMatch('/\A---\R[\s\S]*?\R---\R/')
        ->and($content)->toMatch('/^name: '.preg_quote(basename($folder), '/').'\R/m')
        ->and($content)->toMatch('/^description: \S/m');
})->with(fn () => collect(glob(dirname(__DIR__).'/resources/boost/skills/*', GLOB_ONLYDIR))->mapWithKeys(fn (string $folder) => [basename($folder) => [$folder]])->all());
