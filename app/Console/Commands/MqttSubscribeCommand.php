<?php

namespace App\Console\Commands;

use App\Models\Arena;
use App\Services\Mqtt\ArenaTopics;
use App\Services\Mqtt\MqttConnection;
use App\Services\Mqtt\MqttMessageHandler;
use App\Services\Mqtt\MqttTimeoutException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Long-running MQTT subscriber for arena devices.
 *
 * Runs as its own container (`mqtt-subscriber`). It connects with the hub's
 * own broker account, subscribes to every arena's inbound topics, and feeds
 * each message to `MqttMessageHandler`, which reuses `TimingService`.
 *
 * Resilience:
 * - a dropped connection is retried with a short backoff, forever;
 * - QoS 1 means the broker redelivers messages the hub did not acknowledge,
 *   and the handler is idempotent, so redelivery is harmless;
 * - one bad message never stops the loop.
 */
class MqttSubscribeCommand extends Command
{
    protected $signature = 'mqtt:subscribe
        {--arena= : Only subscribe to one arena code (debugging)}';

    protected $description = 'Subscribe ke broker MQTT dan simpan waktu resmi dari perangkat arena';

    public function handle(MqttMessageHandler $handler): int
    {
        $host = (string) config('nanorobotic.mqtt.host', 'mqtt');
        $port = (int) config('nanorobotic.mqtt.port', 1883);
        $backoff = max(1, (int) config('nanorobotic.mqtt.reconnect_seconds', 5));

        if (! config('nanorobotic.mqtt.enabled')) {
            $this->warn('MQTT nonaktif (MQTT_ENABLED=false). Tidak ada yang dijalankan.');

            return self::SUCCESS;
        }

        $this->info("Menghubungkan ke broker MQTT {$host}:{$port} …");

        while (true) {
            try {
                $this->runSession($host, $port, $handler);
            } catch (Throwable $e) {
                Log::warning('MQTT subscriber terputus', ['error' => $e->getMessage()]);
                $this->warn('Koneksi terputus: '.$e->getMessage()." — mencoba lagi dalam {$backoff} detik.");

                sleep($backoff);
            }
        }
    }

    private function runSession(string $host, int $port, MqttMessageHandler $handler): void
    {
        $socket = MqttConnection::open($host, $port, 5.0);

        try {
            MqttConnection::connect(
                $socket,
                (string) config('nanorobotic.mqtt.client_id', 'nanorobotic-hub').'-sub',
                (string) config('nanorobotic.mqtt.username', ''),
                (string) config('nanorobotic.mqtt.password', ''),
                (int) config('nanorobotic.mqtt.keepalive_seconds', 30),
            );

            $topics = $this->topics();

            if ($topics === []) {
                // Nothing to subscribe to yet: stay connected so the periodic
                // refresh below picks up the first arena without a restart.
                $this->warn('Belum ada arena aktif. Menunggu …');
            } else {
                [, $early] = MqttConnection::subscribe($socket, $topics, (int) config('nanorobotic.mqtt.qos', 1));
                $this->info(count($topics).' topik arena dipantau.');

                // Retained messages may arrive before the SUBACK.
                foreach ($early as [$body, $header]) {
                    $this->consume($socket, $body, $header, $handler);
                }
            }

            // Re-publish retained snapshots right away: after a broker restart
            // they are gone until the next run change.
            $this->republishCurrentRuns();

            // Let the broker know the hub is alive; also detects a half-open
            // connection (WiFi drop on the hub side).
            $lastPing = time();
            $lastTopicRefresh = time();
            $keepalive = max(10, (int) config('nanorobotic.mqtt.keepalive_seconds', 30));
            $refreshEvery = 60;

            while (true) {
                if (time() - $lastPing >= intdiv($keepalive, 2)) {
                    MqttConnection::ping($socket);
                    $lastPing = time();
                }

                // Self-healing: a broker restart wipes retained messages, and
                // a run may be edited outside the status-change paths. Refresh
                // the retained `current-run` snapshot so a reconnecting device
                // always sees the truth.
                if (time() - $lastTopicRefresh >= $refreshEvery) {
                    $this->republishCurrentRuns();

                    $fresh = $this->topics();

                    if ($fresh !== $topics) {
                        $newTopics = array_values(array_diff($fresh, $topics));

                        if ($newTopics !== []) {
                            [, $early] = MqttConnection::subscribe($socket, $newTopics, (int) config('nanorobotic.mqtt.qos', 1));
                            $this->info(count($newTopics).' topik arena baru dipantau.');

                            foreach ($early as [$body, $header]) {
                                $this->consume($socket, $body, $header, $handler);
                            }
                        }

                        $topics = $fresh;
                    }

                    $lastTopicRefresh = time();
                }

                try {
                    [$type, $body, $header] = MqttConnection::read($socket, 1);
                } catch (MqttTimeoutException) {
                    // Idle broker: just loop so the keepalive below can run.
                    continue;
                }

                if ($type !== MqttConnection::PUBLISH) {
                    continue;
                }

                $this->consume($socket, $body, $header, $handler);
            }
        } finally {
            if (is_resource($socket)) {
                @MqttConnection::disconnect($socket);
                fclose($socket);
            }
        }
    }

    /**
     * Decode a PUBLISH packet and hand it to the handler.
     *
     * @param  resource  $socket
     * @param  string  $body  Everything after the fixed header.
     * @param  int  $header  The fixed-header byte (carries the QoS bits).
     */
    private function consume($socket, string $body, int $header, MqttMessageHandler $handler): void
    {
        $length = unpack('n', substr($body, 0, 2))[1];
        $topic = substr($body, 2, $length);
        $offset = 2 + $length;

        $qos = ($header >> 1) & 0x03;
        $retain = ($header & 0x01) === 0x01;
        $packetId = null;

        if ($qos > 0) {
            $packetId = unpack('n', substr($body, $offset, 2))[1];
            $offset += 2;
        }

        $payload = substr($body, $offset);

        $this->line("← {$topic}");

        // Inbound topics (start/laps/finish/event/...) are never retained: a
        // stored message would be replayed on every reconnect and would look
        // like a brand-new reading. Only outbound topics (current-run, ack)
        // may carry the retain flag, and those are never subscribed here.
        if ($retain) {
            $this->warn('  diabaikan: pesan retained pada topik inbound');

            if ($packetId !== null && $qos === 1) {
                MqttConnection::puback($socket, $packetId);
            }

            return;
        }

        try {
            $result = $handler->handle($topic, $payload);
        } catch (Throwable $e) {
            // A database or decoding failure is temporary: answer `retry` so
            // the device keeps the message buffered instead of silently
            // dropping it (and never acking, which loops forever).
            Log::error('MQTT handler gagal', ['topic' => $topic, 'error' => $e->getMessage()]);

            $result = [
                'ok' => false,
                'outcome' => 'retry',
                'error' => 'Kesalahan sementara di server.',
            ];
        }

        if (($result['ok'] ?? false) === false) {
            $this->warn('  '.($result['outcome'] ?? '?').': '.($result['error'] ?? '-'));
        } else {
            $this->info('  '.(($result['outcome'] ?? 'accepted') === 'accepted' ? 'diterima' : 'diabaikan'));
        }

        // QoS 1 must be acknowledged. The handler is idempotent, so a lost
        // PUBACK only causes a harmless redelivery.
        if ($packetId !== null && $qos === 1) {
            MqttConnection::puback($socket, $packetId);
        }
    }

    /** Publish a retained `current-run` snapshot for every active arena. */
    private function republishCurrentRuns(): void
    {
        Arena::query()
            ->where('is_active', true)
            ->get()
            ->each(fn (Arena $arena) => ArenaTopics::publishQuietly(
                ArenaTopics::outbound($arena, 'current-run'),
                ArenaTopics::currentRunMessage($arena),
                retain: true,
            ));
    }

    /**
     * Explicit inbound leaves only -- never the whole `arena/{uuid}/#` tree.
     *
     * Subscribing to the tree would echo the hub's own outbound messages
     * (`current-run`, `ack`) back into the handler, which would then ack the
     * ack forever.
     *
     * @return array<int, string>
     */
    private function topics(): array
    {
        $code = $this->option('arena');
        $prefix = ArenaTopics::prefix();
        $leaves = ArenaTopics::INBOUND_LEAVES;

        $uuids = Arena::query()
            ->where('is_active', true)
            ->when($code, fn ($query) => $query->where('code', $code))
            ->pluck('uuid');

        return $uuids
            ->flatMap(fn (string $uuid) => array_map(
                fn (string $leaf) => "{$prefix}/{$uuid}/{$leaf}",
                $leaves,
            ))
            ->all();
    }
}
