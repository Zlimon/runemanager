<?php

namespace App\Services\Instance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MongoDB\Client;
use Throwable;

/**
 * Whether every process the instance needs is alive, for the control plane's
 * deep health check (`/internal/health`). `/up` only proves Laravel boots; an
 * upgrade can pass it with a dead queue worker, scheduler or Reverb.
 *
 * The scheduler and the queue worker prove themselves through heartbeats:
 * routes/console.php writes {@see SCHEDULER_KEY} every minute and dispatches
 * RecordQueueHeartbeat, which writes {@see QUEUE_KEY} once a worker runs it.
 */
class RuntimeHealth
{
    public const SCHEDULER_KEY = 'health:heartbeat:scheduler';

    public const QUEUE_KEY = 'health:heartbeat:queue';

    /** A heartbeat older than this counts as dead: two missed beats plus slack. */
    public const HEARTBEAT_MAX_AGE_SECONDS = 180;

    private const MONGO_TIMEOUT_MS = 2000;

    /**
     * @return array{ok: bool, checks: array<string, array{ok: bool, detail?: string}>}
     */
    public function report(): array
    {
        $checks = [
            'database' => $this->check(fn () => DB::connection()->select('select 1')),
            'mongodb' => $this->check(fn () => $this->pingMongo('mongodb')),
            'mongodb_static' => $this->check(fn () => $this->pingMongo('mongodb-static')),
            'scheduler' => $this->heartbeat(self::SCHEDULER_KEY),
            'queue' => $this->heartbeat(self::QUEUE_KEY),
            'reverb' => $this->reverb(),
        ];

        return [
            'ok' => collect($checks)->every(fn (array $check) => $check['ok']),
            'checks' => $checks,
        ];
    }

    /**
     * @return array{ok: bool, detail?: string}
     */
    private function check(callable $probe): array
    {
        try {
            $probe();

            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }
    }

    /**
     * Ping a Mongo connection through a short-lived client with a 2-second
     * server-selection timeout. The app's own connections wait the driver's
     * default 30 seconds, which would outlast the control plane's probe.
     */
    private function pingMongo(string $connection): void
    {
        $config = config("database.connections.{$connection}");

        (new Client((string) $config['dsn'], ['serverSelectionTimeoutMS' => self::MONGO_TIMEOUT_MS]))
            ->selectDatabase((string) $config['database'])
            ->command(['ping' => 1]);
    }

    /**
     * @return array{ok: bool, detail?: string}
     */
    private function heartbeat(string $key): array
    {
        try {
            $beat = Cache::get($key);
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => $e->getMessage()];
        }

        if (! is_int($beat)) {
            return ['ok' => false, 'detail' => 'no heartbeat yet'];
        }

        $age = now()->timestamp - $beat;

        return $age <= self::HEARTBEAT_MAX_AGE_SECONDS
            ? ['ok' => true, 'detail' => "{$age}s ago"]
            : ['ok' => false, 'detail' => "last heartbeat {$age}s ago"];
    }

    /**
     * Reverb is reachable when its port accepts a connection on the address
     * Laravel broadcasts to (REVERB_HOST/REVERB_PORT, 127.0.0.1:8080 in the image).
     *
     * @return array{ok: bool, detail?: string}
     */
    protected function reverb(): array
    {
        $host = (string) config('broadcasting.connections.reverb.options.host');
        $port = (int) config('broadcasting.connections.reverb.options.port');

        if ($host === '' || $port === 0) {
            return ['ok' => false, 'detail' => 'REVERB_HOST/REVERB_PORT not set'];
        }

        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, 2.0);

        if ($socket === false) {
            return ['ok' => false, 'detail' => "{$host}:{$port} unreachable: {$errorMessage}"];
        }

        fclose($socket);

        return ['ok' => true];
    }
}
