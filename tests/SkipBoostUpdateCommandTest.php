<?php

use Illuminate\Contracts\Console\Kernel;
use Lir\Kit\Console\SkipBoostUpdateCommand;
use Lir\Kit\LirKitServiceProvider;

it('lets composer update finish when Laravel Boost is not active', function (string $command) {
    $this->artisan($command)->expectsOutputToContain('boost:update dilewati')->assertSuccessful();
})->with(['as composer calls it' => 'boost:update --ansi', 'with an option of Boost' => 'boost:update --no-discover']);

it('leaves boost:update to Laravel Boost when it is active', function () {
    $this->app->bind('Laravel\Boost\BoostManager', fn () => new stdClass);

    expect(SkipBoostUpdateCommand::needed())->toBeFalse();
});

it('keeps the replacement out of the list of commands', function () {
    expect($this->app->make(Kernel::class)->all()['boost:update']->isHidden())->toBeTrue()
        ->and(LirKitServiceProvider::consoleCommands())->not->toContain(SkipBoostUpdateCommand::class);
});
