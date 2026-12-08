# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.1] - 2026-12-08

### Fixed

- Removed a total weight check that could never fail, since every parcel must already weigh more than 0 kg.

## [1.1.0] - 2026-12-08

### Added

- `Ambro::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertShipmentCancelled()` and `assertPickupCalled()` for application tests.
- Status tracking by polling: `ambro:track` command, optional package number resolver and the `ShipmentStatusChanged`
  event (`ambro.tracking`).
- Optional request logging to a log channel without bodies or credentials (`ambro.log.channel`).
- `ambro:ping` alias of `ambro:services` and an Ambro Express section in `php artisan about`.

### Changed

- Read retries use `ambro.retry.attempts` (total attempts, default 3) and `ambro.retry.sleep` (default 200 ms, doubled
  for every next retry) and cover every HTTP 5xx and HTTP 429 without Retry-After. The `read_retries` key of
  previously published configuration files is still honoured.

## [1.0.0] - 2026-11-04

### Added

- Client for all 13 operations of the Ambro Express SOAP web service (api.asmx), without ext-soap.
- Typed, validating shipment builder (packages, long packages, Size20, pallets, furniture, COD, insurance, currency, additional services).
- Labels, single labels, waybills and handover manifests.
- Courier pickups: available windows, ordering and cancellation.
- Tracking with multilingual status descriptions in Europe/Warsaw time.
- Named connections and runtime credentials; `ambro:services` artisan command.
