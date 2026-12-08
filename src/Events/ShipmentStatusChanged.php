<?php

declare(strict_types=1);

namespace Beziworld\Ambro\Events;

use Beziworld\Ambro\Data\Tracking;
use Beziworld\Ambro\Data\TrackingEvent;

/**
 * Dispatched by the tracking poller when the current status of a package differs from the last one seen.
 *
 * Status values are Ambro Express status codes such as PKL, PDD, DOR or ZWR.
 * $previousStatus is null when the package is seen for the first time.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
        public string $status,
        public Tracking $tracking,
        public string $connection = 'default',
    ) {}
}
