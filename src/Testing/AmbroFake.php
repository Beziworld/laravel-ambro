<?php

declare(strict_types=1);

namespace Beziworld\Ambro\Testing;

use Beziworld\Ambro\AmbroConfig;
use Closure;
use DOMDocument;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Ambro Express client.
 *
 * It works at the HTTP layer: it answers SOAP calls to the test and
 * production endpoints with canned ASMX envelopes, selected by the
 * SOAPAction header, so the real client, its builders and its data objects
 * run unchanged while no request leaves the test. Assertions inspect only
 * the requests sent to the Ambro Express endpoints.
 */
final class AmbroFake
{
    /** @var list<string> */
    public const array ENDPOINTS = [AmbroConfig::SANDBOX_ENDPOINT, AmbroConfig::PRODUCTION_ENDPOINT];

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, string|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by an operation name such as "GetTracking". A string is the inner XML of the
     *        {Operation}Result element and is returned with responseCode 0.
     */
    public function fake(array $responses = []): self
    {
        $responses += self::defaults();
        $handler = static function (Request $request) use ($responses): mixed {
            $operation = self::operation($request);
            $response = $responses[$operation] ?? '';

            return match (true) {
                is_string($response) => HttpFactory::response(self::envelope($operation, $response), 200, ['Content-Type' => 'text/xml; charset=utf-8']),
                $response instanceof Closure => $response($request),
                default => $response,
            };
        };

        $stubs = [];

        foreach (self::ENDPOINTS as $endpoint) {
            $stubs[$endpoint] = $handler;
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Ambro Express request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Ambro Express request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Ambro Express request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Ambro Express requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a shipment was created, optionally matching the SOAP request.
     *
     * @param (Closure(Request): bool)|null $callback Receives the request; use operationValue() to read its fields.
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'CreateShipment'
            && ($callback === null || $callback($request)));
    }

    /**
     * Asserts that shipments were cancelled, optionally including the given package number.
     */
    public function assertShipmentCancelled(?string $packageNumber = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'CancelShipment'
            && ($packageNumber === null || in_array($packageNumber, self::values($request, 'string'), true)));
    }

    /**
     * Asserts that a courier pickup was ordered.
     */
    public function assertPickupCalled(): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'CallPickup');
    }

    /**
     * Requests sent to Ambro Express, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(strtok($request->url(), '?'), self::ENDPOINTS, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Name of the SOAP operation of a request, taken from the SOAPAction header.
     */
    public static function operation(Request $request): string
    {
        $action = trim($request->header('SOAPAction')[0] ?? '', '"');

        return str_starts_with($action, AmbroConfig::NAMESPACE) ? substr($action, strlen(AmbroConfig::NAMESPACE)) : $action;
    }

    /**
     * Text values of every element with the given local name in the request body.
     *
     * @return list<string>
     */
    public static function values(Request $request, string $element): array
    {
        $document = new DOMDocument();

        if ($request->body() === '' || ! @$document->loadXML($request->body())) {
            return [];
        }

        $values = [];

        foreach ($document->getElementsByTagNameNS('*', $element) as $node) {
            $values[] = trim($node->textContent);
        }

        return $values;
    }

    /**
     * Wraps the inner XML of a result in an ASMX response envelope with responseCode 0.
     */
    public static function envelope(string $operation, string $content = ''): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<soap:Body><' . $operation . 'Response xmlns="' . AmbroConfig::NAMESPACE . '"><' . $operation . 'Result><responseCode>0</responseCode>'
            . $content . '</' . $operation . 'Result></' . $operation . 'Response></soap:Body></soap:Envelope>';
    }

    /**
     * Inner XML of the results returned by the Ambro Express web service.
     *
     * @return array<string, string>
     */
    private static function defaults(): array
    {
        $label = base64_encode('%PDF-1.7 label');

        return [
            'CreateShipment' => '<PackageNo>AMB0001234567</PackageNo><ParcelData><Waybill><ParcelID>AMB0001234567001</ParcelID><MimeFormat>PDF</MimeFormat><MimeData>' . $label . '</MimeData></Waybill></ParcelData>',
            'CancelShipment' => '',
            'GetLabel' => '<LabelData><Label><ParcelID>AMB0001234567001</ParcelID><MimeFormat>PDF</MimeFormat><MimeData>' . $label . '</MimeData></Label></LabelData>',
            'GetStrictLabel' => '<LabelData><Label><ParcelID>AMB0001234567001</ParcelID><MimeFormat>PDF</MimeFormat><MimeData>' . $label . '</MimeData></Label></LabelData>',
            'GetWaybill' => '<WaybillData><Waybill><ParcelID>AMB0001234567001</ParcelID><MimeFormat>PDF</MimeFormat><MimeData>' . $label . '</MimeData></Waybill></WaybillData>',
            'GetManifest' => '<ManifestNo>M-1</ManifestNo><MimeFormat>PDF</MimeFormat><MimeData>' . base64_encode('%PDF-1.7 manifest') . '</MimeData>',
            'GetTracking' => '<Status><OrderStatus><PackageNo>AMB0001234567</PackageNo><Code>PKL</Code><Description>Przyjęta od Klienta przez Kuriera</Description>'
                . '<DescriptionEN>Picked up from the customer</DescriptionEN><EventTimestamp>2026-11-04T15:10:00</EventTimestamp></OrderStatus></Status>'
                . '<DatePicked>2026-11-04T15:10:00</DatePicked><DateDelivered xsi:nil="true" />',
            'GetServices' => '<Services><Service><ID>38</ID><Name>Standard</Name></Service></Services>',
            'GetServicesInfo' => '<Services><ServiceInfo><ID>38</ID><Name>Standard</Name><AdditionalServicesInfo><AdditionalServiceInfo><Code>SMS</Code><Description>SMS</Description></AdditionalServiceInfo></AdditionalServicesInfo></ServiceInfo></Services>',
            'GetAvailableServices' => '<AvailableServices><Service><ID>38</ID><Name>Standard</Name></Service></AvailableServices>',
            'GetAvailablePickups' => '<AvailablePickupDays><AvailablePickupDay><Date>2026-11-05T00:00:00</Date><MinReadyDate>2026-11-05T09:00:00</MinReadyDate>'
                . '<MaxPickupDate>2026-11-05T17:00:00</MaxPickupDate><MinimumInterval>120</MinimumInterval></AvailablePickupDay></AvailablePickupDays>',
            'CallPickup' => '<PickupNo>PU-1</PickupNo>',
            'CancelPickup' => '',
        ];
    }
}
