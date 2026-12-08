<?php

declare(strict_types=1);

use Beziworld\Ambro\AmbroConfig;
use Beziworld\Ambro\AmbroManager;
use Beziworld\Ambro\Data\Pickup;
use Beziworld\Ambro\Exceptions\ApiException;
use Beziworld\Ambro\Exceptions\ConnectionFailed;
use Beziworld\Ambro\Facades\Ambro;
use Beziworld\Ambro\Support\HttpLogger;
use Beziworld\Ambro\Support\RetryPolicy;
use Beziworld\Ambro\Testing\AmbroFake;
use Beziworld\Ambro\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

it('retries reads on HTTP 500 and 429 without Retry-After up to the configured attempts', function (): void {
    config()->set('ambro.retry.attempts', 3);
    Http::fake([TestCase::SANDBOX => Http::sequence()->push('', 500)->push('', 429)->push('', 500)]);

    expect(fn() => Ambro::tracking('AMB1'))->toThrow(ApiException::class);

    Http::assertSentCount(3);
});

it('does not retry a 429 that names its waiting time', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response('', 429, ['Retry-After' => '60'])]);

    expect(fn() => Ambro::tracking('AMB1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('never retries a cancellation', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response('', 503)]);

    expect(fn() => Ambro::cancelShipments('AMB1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('can disable retrying', function (): void {
    config()->set('ambro.retry.attempts', 1);
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('down');
    });

    expect(fn() => Ambro::services())->toThrow(ConnectionFailed::class)
        ->and($attempts)->toBe(1);
});

it('reads the retry options, including the key of earlier releases', function (): void {
    $config = AmbroConfig::fromArray(['username' => 'a', 'password' => 'b', 'retry' => ['attempts' => 5, 'sleep' => 50]]);
    $legacy = AmbroConfig::fromArray(['username' => 'a', 'password' => 'b', 'read_retries' => 1]);

    expect($config->retryPolicy())->toEqual(new RetryPolicy(5, 50))
        ->and($legacy->retryPolicy())->toEqual(new RetryPolicy(2, 200))
        ->and($config->retryPolicy()->delay(3))->toBe(200);
});

it('applies the retry policy to pending requests', function (): void {
    Http::fake(['https://other.test/*' => Http::sequence()->push([], 503)->push(['ok' => true])]);

    $response = (new RetryPolicy(2, 1))->apply(Http::createPendingRequest())->get('https://other.test/x');

    expect($response->json('ok'))->toBeTrue()
        ->and((new RetryPolicy(1))->apply($request = new PendingRequest()))->toBe($request);
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429))))->toBeTrue()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429, ['Retry-After' => '3600']))))->toBeFalse()
        ->and(RetryPolicy::isTransientStatus(503))->toBeTrue()
        ->and(RetryPolicy::isTransientStatus(404))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('ambro.log.channel', 'ambro-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Ambro API request'
        && $context['method'] === 'POST'
        && $context['url'] === TestCase::SANDBOX
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'demo'));
    Log::shouldReceive('channel')->with('ambro-test')->andReturn($logger);
    Ambro::fake();

    app()->forgetInstance(AmbroManager::class);
    Ambro::clearResolvedInstances();

    expect(Ambro::services())->toHaveCount(1);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'ambro_express', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['ambro_express'])->toMatchArray(['environment' => 'sandbox', 'connections' => 1, 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('"demo"');
});

it('pings the API', function (): void {
    Ambro::fake();

    $this->artisan('ambro:ping')->expectsOutputToContain('Standard')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Ambro::fake(['GetServicesInfo' => Http::response(TestCase::asmx('GetServicesInfo', '', 3, 'Invalid credentials'))]);

    $this->artisan('ambro:ping')->assertFailed();
});

it('fakes the whole shipment flow', function (): void {
    Ambro::fake();

    $created = Ambro::shipment()
        ->to(recipient())
        ->package(4)
        ->reference('ORDER-7')
        ->send();

    $labels = Ambro::labels($created->packageNumber);
    $tracking = Ambro::tracking($created->packageNumber);
    Ambro::cancelShipments($created->packageNumber);

    expect($created->packageNumber)->toBe('AMB0001234567')
        ->and($created->labels)->toHaveCount(1)
        ->and($labels[0]->content)->toBe('%PDF-1.7 label')
        ->and($tracking->current?->code)->toBe('PKL')
        ->and(Ambro::label('AMB0001234567')->parcelId)->toBe('AMB0001234567001')
        ->and(Ambro::waybills('AMB0001234567'))->toHaveCount(1)
        ->and(Ambro::manifest('AMB0001234567')->number)->toBe('M-1')
        ->and(Ambro::availablePickups())->toHaveCount(1);

    Ambro::assertShipmentCreated(fn(Request $request): bool => AmbroFake::values($request, 'ReferenceNumber') === ['ORDER-7']);
    Ambro::assertShipmentCancelled('AMB0001234567');
    Ambro::assertSent(fn(Request $request): bool => AmbroFake::operation($request) === 'GetTracking');
    Ambro::assertSentCount(8);
});

it('fakes pickups', function (): void {
    Ambro::fake();

    $pickup = new Pickup(
        location: Ambro::config()->sender ?? throw new LogicException(),
        readyAt: CarbonImmutable::parse('2026-11-05 10:00', 'Europe/Warsaw'),
        maxPickupAt: CarbonImmutable::parse('2026-11-05 15:00', 'Europe/Warsaw'),
        packageNumbers: ['AMB1'],
    );

    expect(Ambro::callPickup($pickup))->toBe('PU-1');

    Ambro::cancelPickups('PU-1');
    Ambro::assertPickupCalled();
});

it('accepts response overrides', function (): void {
    Ambro::fake([
        'GetTracking' => '<Status><OrderStatus><Code>DOR</Code></OrderStatus></Status>',
        'GetServices' => fn(Request $request) => Http::response(TestCase::asmx('GetServices', '<Services />')),
    ]);

    expect(Ambro::tracking('AMB1')->isDelivered())->toBeTrue()
        ->and(Ambro::services())->toBe([]);
});

it('fails assertions when nothing matches', function (): void {
    Ambro::fake();
    Ambro::assertNothingSent();
    Ambro::assertNotSent();

    expect(fn() => Ambro::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Ambro::assertShipmentCancelled('1'))->toThrow(AssertionFailedError::class)
        ->and(fn() => Ambro::assertPickupCalled())->toThrow(AssertionFailedError::class)
        ->and(Ambro::recorded())->toBeEmpty()
        ->and(AmbroFake::values(new Request(new GuzzleHttp\Psr7\Request('POST', TestCase::SANDBOX)), 'string'))->toBe([]);
});

it('ignores requests to other services in assertions', function (): void {
    Ambro::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Ambro::assertNothingSent();
});
