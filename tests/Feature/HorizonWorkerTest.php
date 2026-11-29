<?php

use Illuminate\Support\Facades\Artisan;

// horizon:work replaces queue:work's option list but runs its handle(), which reads every
// queue:work option. If the framework adds an option Horizon does not define (as Laravel
// 12.74 did with --stop-when-empty-for on Horizon 5.45), every worker crashes on boot and
// no queued job or broadcast runs. Tests use the sync queue, so only this catches it.
test('horizon workers accept every option queue:work reads', function () {
    $commands = Artisan::all();

    $frameworkOptions = array_keys($commands['queue:work']->getDefinition()->getOptions());
    $horizonOptions = array_keys($commands['horizon:work']->getDefinition()->getOptions());

    expect(array_values(array_diff($frameworkOptions, $horizonOptions)))->toBe([]);
});
