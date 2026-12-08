<?php

declare(strict_types=1);

use Beziworld\Ambro\Events\ShipmentStatusChanged;
use Beziworld\Ambro\Facades\Ambro;
use Beziworld\Ambro\Tests\TestCase;
use Beziworld\Ambro\Tracking\TrackingPoller;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * GetTracking result with a single current status.
 */
function ambroTracking(string $code): string
{
    return TestCase::asmx('GetTracking', '<Status><OrderStatus><Code>' . $code . '</Code><Description>Status ' . $code . '</Description>'
        . '<EventTimestamp>2026-11-04T15:10:00</EventTimestamp></OrderStatus></Status>');
}

final class AmbroUndeliveredPackages
{
    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return ['AMB1', 'AMB2'];
    }
}

beforeEach(function (): void {
    config()->set('ambro.retry.attempts', 1);
});

it('dispatches an event on the first sighting and on every change only', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::SANDBOX => Http::sequence()->push(ambroTracking('PKL'))->push(ambroTracking('PKL'))->push(ambroTracking('DOR'))]);

    $this->artisan('ambro:track', ['numbers' => ['AMB1']])->expectsOutputToContain('1 status change(s) dispatched')->assertSuccessful();
    $this->artisan('ambro:track', ['numbers' => ['AMB1']])->expectsOutputToContain('0 status change(s) dispatched')->assertSuccessful();
    $this->artisan('ambro:track', ['numbers' => ['AMB1']])->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'AMB1'
        && $event->previousStatus === null && $event->status === 'PKL' && $event->event->description === 'Status PKL'
        && $event->tracking->packageNumber === 'AMB1' && $event->connection === 'default');
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === 'PKL' && $event->status === 'DOR');

    expect(app(TrackingPoller::class)->lastStatus('AMB1'))->toBe('DOR');
});

it('tracks the numbers returned by the resolver', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    config()->set('ambro.tracking.resolver', AmbroUndeliveredPackages::class);
    Ambro::fake();

    $this->artisan('ambro:track')->expectsOutputToContain('2 package(s) checked, 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Ambro::assertSentCount(2);
    Ambro::assertSent(fn(Request $request): bool => str_contains($request->body(), 'AMB2'));
});

it('reports a failing number without stopping the others', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake(fn(Request $request) => str_contains($request->body(), 'NOPE')
        ? Http::response(TestCase::asmx('GetTracking', '', 1109, 'Tracking data is not available'))
        : Http::response(ambroTracking('PKL')));

    $this->artisan('ambro:track', ['numbers' => ['NOPE', 'AMB1']])
        ->expectsOutputToContain('NOPE')
        ->expectsOutputToContain('1 failed')
        ->assertFailed();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 1);
});

it('dispatches the event again when a listener failed', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response(ambroTracking('PKL'))]);
    $calls = 0;
    Event::listen(ShipmentStatusChanged::class, function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RuntimeException('listener failed');
        }
    });

    $first = app(TrackingPoller::class)->poll(['AMB1']);
    $second = app(TrackingPoller::class)->poll(['AMB1', ' ', 'AMB1']);

    expect($first->failures)->toBe(['AMB1' => 'listener failed'])
        ->and($second->changed)->toBe(['AMB1'])
        ->and($second->checked)->toBe(1)
        ->and($calls)->toBe(2);

    app(TrackingPoller::class)->forget('AMB1');

    expect(app(TrackingPoller::class)->lastStatus('AMB1'))->toBeNull();
});

it('skips packages without a status', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    Http::fake([TestCase::SANDBOX => Http::response(TestCase::asmx('GetTracking', '<Status />'))]);

    expect(app(TrackingPoller::class)->poll(['AMB1'])->changed)->toBe([]);

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('fails without numbers and without a resolver', function (): void {
    $this->artisan('ambro:track')->expectsOutputToContain('no tracking resolver configured')->assertFailed();
});

it('rejects a resolver that is not invokable', function (): void {
    config()->set('ambro.tracking.resolver', stdClass::class);

    $this->artisan('ambro:track')->expectsOutputToContain('must be invokable')->assertFailed();
});
