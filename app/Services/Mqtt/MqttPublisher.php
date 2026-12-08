<?php

namespace App\Services\Mqtt;

use Illuminate\Contracts\Support\Arrayable;
use JsonException;

/**
 * Minimal MQTT 3.1.1 publisher, just enough for the hub to talk to the broker.
 *
 * Why not a library: everything we publish is small JSON on QoS 0/1 and we
 * never need TLS or MQTT 5, so a ~120-line client avoids an extra dependency
 * and an extension requirement on the app image. The long-running subscriber
 * uses the same framing through `MqttConnection`.
 */
class MqttPublisher
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $clientId,
        private readonly string $username = '',
        private readonly string $password = '',
        private readonly int $keepalive = 30,
        private readonly float $connectTimeout = 1.0,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('nanorobotic.mqtt.host', 'mqtt'),
            (int) config('nanorobotic.mqtt.port', 1883),
            (string) config('nanorobotic.mqtt.client_id', 'nanorobotic-hub').'-pub',
            (string) config('nanorobotic.mqtt.username', ''),
            (string) config('nanorobotic.mqtt.password', ''),
            (int) config('nanorobotic.mqtt.keepalive_seconds', 30),
            (float) config('nanorobotic.mqtt.publish_timeout', 1.0),
        );
    }

    /**
     * @param  array<string, mixed>|Arrayable<string, mixed>  $message
     *
     * @throws JsonException
     */
    public function publish(string $topic, array|Arrayable $message, bool $retain = false): void
    {
        $payload = json_encode($message instanceof Arrayable ? $message->toArray() : $message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $socket = MqttConnection::open($this->host, $this->port, $this->connectTimeout);

        try {
            MqttConnection::connect($socket, $this->clientId, $this->username, $this->password, $this->keepalive);

            $qos = (int) config('nanorobotic.mqtt.qos', 0);

            if ($qos === 1) {
                $packetId = MqttConnection::nextPacketId();
                MqttConnection::write($socket, $this->publishPacket($topic, $payload, $qos, $retain, $packetId));
                MqttConnection::awaitPuback($socket, $packetId);
            } else {
                MqttConnection::write($socket, $this->publishPacket($topic, $payload, $qos, $retain));
            }

            MqttConnection::disconnect($socket);
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }

    private function publishPacket(string $topic, string $payload, int $qos, bool $retain, ?int $packetId = null): string
    {
        $variable = MqttConnection::stringField($topic);

        if ($qos > 0) {
            $variable .= pack('n', $packetId ?? 1);
        }

        $variable .= $payload;
        $header = chr(0x30 | ($qos << 1) | ($retain ? 1 : 0));

        return $header.MqttConnection::remainingLength(strlen($variable)).$variable;
    }
}
