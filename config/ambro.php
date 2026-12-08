<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | Connection used by the facade and by the injected client. Define more
    | accounts under "connections"; their options override the shared ones
    | below.
    |
    */

    'default' => env('AMBRO_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Credentials and environment
    |--------------------------------------------------------------------------
    |
    | API login and password issued by Ambro Express. The sandbox uses the
    | test web service (dev.api.ambro.opennet.pl), which has its own
    | accounts; the documentation publishes the test login "demo" / "demo".
    |
    | Read operations (tracking, labels, waybills, manifests, service lists)
    | are retried on connection errors, HTTP 5xx and HTTP 429 without
    | Retry-After, with an exponential delay: "attempts" is the total number
    | of tries (1 disables retrying), "sleep" the first delay in
    | milliseconds. Shipments, pickups and cancellations are never retried.
    | Set a log channel to record the operation URL, status and duration of
    | every request; bodies, headers and credentials are never logged.
    |
    */

    'username' => env('AMBRO_USERNAME'),

    'password' => env('AMBRO_PASSWORD'),

    'sandbox' => (bool) env('AMBRO_SANDBOX', false),

    'timeout' => (int) env('AMBRO_TIMEOUT', 30),

    'retry' => [
        'attempts' => (int) env('AMBRO_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('AMBRO_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('AMBRO_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Shipment defaults
    |--------------------------------------------------------------------------
    |
    | Service id (38 Standard, 200 MEBEL; list the enabled ones with
    | `php artisan ambro:services`), label format (PDF for a label printer,
    | PDFA4 for an A4 sheet) and the currency of COD and insurance.
    |
    */

    'service' => (int) env('AMBRO_SERVICE', 38),

    'label_format' => env('AMBRO_LABEL_FORMAT', 'PDF'),

    'currency' => env('AMBRO_CURRENCY'),

    /*
    |--------------------------------------------------------------------------
    | Sender
    |--------------------------------------------------------------------------
    |
    | Default sender and pickup location. Every field except point_id is
    | required by the API.
    |
    */

    'sender' => [
        'name' => env('AMBRO_SENDER_NAME'),
        'address' => env('AMBRO_SENDER_ADDRESS'),
        'city' => env('AMBRO_SENDER_CITY'),
        'post_code' => env('AMBRO_SENDER_POST_CODE'),
        'country_code' => env('AMBRO_SENDER_COUNTRY', 'PL'),
        'person' => env('AMBRO_SENDER_PERSON'),
        'phone' => env('AMBRO_SENDER_PHONE'),
        'email' => env('AMBRO_SENDER_EMAIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Status tracking
    |--------------------------------------------------------------------------
    |
    | "php artisan ambro:track" reads the tracking of the given package
    | numbers, or of the numbers returned by the resolver when none are
    | given, and dispatches ShipmentStatusChanged when the current status
    | code differs from the last one seen. The resolver is an invokable class
    | resolved from the container that returns an iterable of package
    | numbers, for example the shipments of undelivered orders. The last
    | status of every number is kept in the given cache store for "ttl"
    | seconds (30 days by default).
    |
    */

    'tracking' => [
        'resolver' => env('AMBRO_TRACKING_RESOLVER'),
        'cache_store' => env('AMBRO_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('AMBRO_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Additional accounts, for example one per company or warehouse:
    |
    | 'warehouse' => [
    |     'username' => env('AMBRO_WAREHOUSE_USERNAME'),
    |     'password' => env('AMBRO_WAREHOUSE_PASSWORD'),
    |     'sender' => ['name' => 'Warehouse', 'city' => 'Poznań', ...],
    | ],
    |
    */

    'connections' => [
        'default' => [],
    ],

];
