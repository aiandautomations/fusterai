<?php

use App\Domains\Commerce\Services\CommerceFacts;
use App\Domains\Conversation\Jobs\SendReplyJob;
use App\Domains\Conversation\Models\Thread;

test('marketing parameters are removed from links shown to customers', function (string $url, string $clean) {
    expect(CommerceFacts::cleanUrl($url))->toBe($clean);
})->with([
    ['https://shop.test/apps/track123?nums=4PX1&utm_source=track123&utm_medium=link&utm_campaign=page', 'https://shop.test/apps/track123?nums=4PX1'],
    ['https://shop.test/t?utm_source=a&nums=4PX1', 'https://shop.test/t?nums=4PX1'],
    ['https://shop.test/t?utm_source=a', 'https://shop.test/t'],
    ['https://shop.test/t?nums=4PX1#utm_x', 'https://shop.test/t?nums=4PX1#utm_x'],
    ['https://carrier.test/track/ABC', 'https://carrier.test/track/ABC'],
]);

test('tracking facts carry the cleaned link', function () {
    $facts = (new CommerceFacts)->trackingFacts(['tracking_url' => 'https://shop.test/t?nums=1&utm_source=x']);

    expect(collect($facts)->firstWhere('key', 'tracking.tracking_url')['value'])->toBe('https://shop.test/t?nums=1');
});

test('a reply that already ends with the sign-off is not signed twice', function () {
    $build = new ReflectionMethod(SendReplyJob::class, 'buildHtmlBody');
    $job = (new ReflectionClass(SendReplyJob::class))->newInstanceWithoutConstructor();
    $mailbox = (object) ['signature' => 'Kind Regards,
Natalie White
shop.test'];

    $signed = new Thread(['body' => '<p>Hi Alex, it has shipped.</p><p>Kind Regards,<br>Craig White<br>shop.test</p>']);
    $unsigned = new Thread(['body' => '<p>Hi Alex, it has shipped.</p>']);

    expect($build->invoke($job, $signed, $mailbox))->not->toContain('Natalie White')
        ->and($build->invoke($job, $unsigned, $mailbox))->toContain('Natalie White');
});
