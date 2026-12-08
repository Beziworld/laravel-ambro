<?php

declare(strict_types=1);

namespace Beziworld\Ambro\Facades;

use Beziworld\Ambro\AmbroManager;
use Beziworld\Ambro\Testing\AmbroFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Ambro\AmbroClient connection(?string $name = null)
 * @method static \Beziworld\Ambro\AmbroClient using(\Beziworld\Ambro\AmbroConfig|array<string, mixed> $config)
 * @method static string getDefaultConnection()
 * @method static list<string> connectionNames()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\Ambro\AmbroConfig config()
 * @method static \Beziworld\Ambro\ShipmentBuilder shipment()
 * @method static \Beziworld\Ambro\Data\CreatedShipment createShipment(\Beziworld\Ambro\Data\Shipment|\Beziworld\Ambro\ShipmentBuilder $shipment)
 * @method static void cancelShipments(string|list<string> $packageNumbers)
 * @method static list<\Beziworld\Ambro\Data\Label> labels(string|list<string> $packageNumbers)
 * @method static \Beziworld\Ambro\Data\Label label(string $packageNumber)
 * @method static list<\Beziworld\Ambro\Data\Label> waybills(string|list<string> $packageNumbers)
 * @method static \Beziworld\Ambro\Data\Manifest manifest(string|list<string> $packageNumbers)
 * @method static \Beziworld\Ambro\Data\Tracking tracking(string $packageNumber)
 * @method static list<\Beziworld\Ambro\Data\ServiceInfo> services()
 * @method static list<\Beziworld\Ambro\Data\ServiceInfo> servicesInfo()
 * @method static list<\Beziworld\Ambro\Data\ServiceInfo> availableServices(\Beziworld\Ambro\Data\Shipment|\Beziworld\Ambro\ShipmentBuilder $shipment, ?\DateTimeInterface $readyAt = null)
 * @method static list<\Beziworld\Ambro\Data\PickupWindow> availablePickups(?\Beziworld\Ambro\Data\Location $location = null, list<string> $packageNumbers = [], list<\Beziworld\Ambro\Data\Parcel> $parcels = [])
 * @method static string callPickup(\Beziworld\Ambro\Data\Pickup $pickup)
 * @method static void cancelPickups(string|list<string> $pickupNumbers)
 * @method static array<array-key, mixed> call(string $operation, array<string, mixed> $parameters = [], bool $read = false)
 *
 * @see AmbroManager
 * @see \Beziworld\Ambro\AmbroClient
 */
final class Ambro extends Facade
{
    /**
     * Replaces Ambro Express HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an operation name such as "GetTracking", see AmbroFake::fake().
     */
    public static function fake(array $responses = []): AmbroFake
    {
        /** @var array<string, string|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertShipmentCancelled(?string $packageNumber = null): void
    {
        self::testDouble()->assertShipmentCancelled($packageNumber);
    }

    public static function assertPickupCalled(): void
    {
        self::testDouble()->assertPickupCalled();
    }

    /**
     * Requests sent to Ambro Express, optionally filtered by the callback.
     *
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return AmbroManager::class;
    }

    private static function testDouble(): AmbroFake
    {
        return new AmbroFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
