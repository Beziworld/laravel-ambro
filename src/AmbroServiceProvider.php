<?php

declare(strict_types=1);

namespace Beziworld\Ambro;

use Beziworld\Ambro\Console\ServicesCommand;
use Beziworld\Ambro\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the Ambro Express manager, the client of the default connection, the artisan commands
 * and the "about" section.
 */
final class AmbroServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ambro.php', 'ambro');

        $this->app->singleton(AmbroManager::class, static function (Application $app): AmbroManager {
            $channel = $app->make(Config::class)->get('ambro.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new AmbroManager(
                $app->make(HttpFactory::class),
                $app->make(Config::class),
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(AmbroClient::class, static fn(Application $app): AmbroClient => $app->make(AmbroManager::class)->connection());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ambro.php' => $this->app->configPath('ambro.php')], 'ambro-config');

            $this->commands([ServicesCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds an "Ambro Express" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Ambro Express', function (): array {
            $config = $this->app->make(Config::class);
            $default = $config->get('ambro.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connections = $config->get('ambro.connections');
            $connections = is_array($connections) ? $connections : [];
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $value = static fn(string $key): mixed => $connection[$key] ?? $config->get('ambro.' . $key);
            $configured = static fn(string $key): bool => is_scalar($value($key)) && trim((string) $value($key)) !== '';
            $resolver = $config->get('ambro.tracking.resolver');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-ambro')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-ambro')
                    : 'unknown',
                'Environment' => filter_var($value('sandbox') ?? false, FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'Credentials' => $configured('username') && $configured('password')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Connections' => max(1, count($connections)),
                'Tracking resolver' => is_string($resolver) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('ambro.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
