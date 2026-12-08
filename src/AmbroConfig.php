<?php

declare(strict_types=1);

namespace Beziworld\Ambro;

use Beziworld\Ambro\Data\Location;
use Beziworld\Ambro\Enums\LabelFormat;
use Beziworld\Ambro\Exceptions\InvalidConfiguration;
use Beziworld\Ambro\Support\RetryPolicy;

/**
 * Validated, immutable configuration of one Ambro Express account.
 *
 * The test environment (dev.api.ambro.opennet.pl) and the production
 * environment (api.ambro.opennet.pl) are separate; the documentation lists
 * plain HTTP addresses for both.
 */
final readonly class AmbroConfig
{
    public const string NAMESPACE = 'http://tempuri.org/';

    public const string PRODUCTION_ENDPOINT = 'http://api.ambro.opennet.pl/api.asmx';

    public const string SANDBOX_ENDPOINT = 'http://dev.api.ambro.opennet.pl/api.asmx';

    /**
     * @param int $readRetries Additional attempts of read operations (retry.attempts minus one).
     * @param int $retrySleep Delay before the first retry in milliseconds, doubled for every next one.
     */
    public function __construct(
        public string $username,
        #[\SensitiveParameter]
        public string $password,
        public bool $sandbox = false,
        public int $timeout = 30,
        public int $service = 38,
        public LabelFormat $labelFormat = LabelFormat::Pdf,
        public ?string $currency = null,
        public ?Location $sender = null,
        public int $readRetries = 2,
        public ?string $endpoint = null,
        public int $retrySleep = 200,
    ) {}

    /**
     * @param array<array-key, mixed> $config
     *
     * @throws InvalidConfiguration When the username or password is missing.
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(string $key): ?string => is_scalar($config[$key] ?? null) && trim((string) $config[$key]) !== '' ? trim((string) $config[$key]) : null;
        $sender = is_array($config['sender'] ?? null) ? Location::fromArray($config['sender']) : null;
        $format = $string('label_format');
        $retry = is_array($config['retry'] ?? null) ? $config['retry'] : [];

        // The flat "read_retries" key only exists in configuration files published by earlier releases.
        $attempts = is_numeric($config['read_retries'] ?? null) ? (int) $config['read_retries'] + 1 : (is_numeric($retry['attempts'] ?? null) ? (int) $retry['attempts'] : 3);

        return new self(
            username: $string('username') ?? throw InvalidConfiguration::missing('username', 'AMBRO_USERNAME'),
            password: $string('password') ?? throw InvalidConfiguration::missing('password', 'AMBRO_PASSWORD'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            service: is_numeric($config['service'] ?? null) ? (int) $config['service'] : 38,
            labelFormat: $format !== null ? (LabelFormat::tryFrom(strtoupper($format)) ?? LabelFormat::Pdf) : LabelFormat::Pdf,
            currency: ($currency = $string('currency')) !== null ? strtoupper($currency) : null,
            sender: $sender !== null && $sender->name !== '' ? $sender : null,
            readRetries: max(0, $attempts - 1),
            endpoint: $string('endpoint'),
            retrySleep: is_numeric($retry['sleep'] ?? null) ? max(0, (int) $retry['sleep']) : 200,
        );
    }

    /**
     * Retry rules for read operations.
     */
    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->readRetries + 1, $this->retrySleep);
    }

    public function endpoint(): string
    {
        return $this->endpoint ?? ($this->sandbox ? self::SANDBOX_ENDPOINT : self::PRODUCTION_ENDPOINT);
    }
}
