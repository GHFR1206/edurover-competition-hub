<?php

namespace App\Services\Mqtt;

use RuntimeException;

/**
 * MQTT 3.1.1 packet framing shared by the publisher and the subscriber.
 *
 * Only the handful of packets the hub needs is implemented: CONNECT,
 * SUBSCRIBE, PUBLISH (in/out), PUBACK, PINGREQ/PINGRESP and DISCONNECT.
 */
final class MqttConnection
{
    public const CONNACK = 0x20;

    public const PUBLISH = 0x30;

    public const PUBACK = 0x40;

    private const PUBACK_CHR = "\x40\x02";

    public const SUBACK = 0x90;

    public const PINGRESP = 0xD0;

    private static int $packetId = 0;

    /** @return resource */
    public static function open(string $host, int $port, float $timeout = 5.0)
    {
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);

        if ($socket === false) {
            throw new RuntimeException("Tidak dapat terhubung ke broker MQTT {$host}:{$port} ({$errstr}).");
        }

        stream_set_timeout($socket, (int) ceil($timeout));

        return $socket;
    }

    /**
     * @param  resource  $socket
     */
    public static function connect($socket, string $clientId, string $username = '', string $password = '', int $keepalive = 30, bool $cleanSession = true): void
    {
        $flags = 0x02; // protocol level 4 (MQTT 3.1.1)

        if ($cleanSession) {
            $flags |= 0x02;
        }

        $payload = self::stringField($clientId);

        if ($username !== '') {
            $flags |= 0x80;
            $payload .= self::stringField($username);
        }

        if ($password !== '') {
            $flags |= 0x40;
            $payload .= self::stringField($password);
        }

        $variable = self::stringField('MQTT').chr(4).chr($flags).pack('n', $keepalive);

        self::write($socket, "\x10".self::remainingLength(strlen($variable) + strlen($payload)).$variable.$payload);

        [$type, $body] = self::read($socket);

        if ($type !== self::CONNACK) {
            throw new RuntimeException('Broker tidak mengirim CONNACK.');
        }

        $returnCode = ord($body[1] ?? "\x01");

        if ($returnCode !== 0) {
            throw new RuntimeException('Broker menolak koneksi MQTT (kode '.$returnCode.').');
        }
    }

    /**
     * Subscribe to a batch of topics and wait for the SUBACK.
     *
     * The broker may deliver a PUBLISH before the SUBACK (for example a
     * retained message on a newly added topic), so anything that arrives
     * before the acknowledgement is returned to the caller instead of being
     * dropped.
     *
     * @param  resource  $socket
     * @param  array<int, string>  $topics
     * @return array{0:int, 1:array<int, array{0:string, 1:int}>} packet id and any early PUBLISH packets
     */
    public static function subscribe($socket, array $topics, int $qos = 1): array
    {
        $id = self::nextPacketId();
        $payload = pack('n', $id);

        foreach ($topics as $topic) {
            $payload .= self::stringField($topic).chr($qos);
        }

        self::write($socket, "\x82".self::remainingLength(strlen($payload)).$payload);

        $early = [];

        while (true) {
            [$type, $body, $header] = self::read($socket);

            if ($type === self::PUBLISH) {
                $early[] = [$body, $header];

                continue;
            }

            if ($type !== self::SUBACK) {
                continue;
            }

            // One return code per topic; 0x80 means "not authorised".
            $codes = substr($body, 2);

            if ($codes !== '' && max(array_map('ord', str_split($codes))) === 0x80) {
                throw new RuntimeException('Broker menolak subscription MQTT.');
            }

            return [$id, $early];
        }
    }

    /**
     * @param  resource  $socket
     * @param  array<string, mixed>  $message
     */
    public static function publish($socket, string $topic, array $message, int $qos = 1, bool $retain = true): void
    {
        $payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $variable = self::stringField($topic);
        $packetId = null;

        if ($qos > 0) {
            $packetId = self::nextPacketId();
            $variable .= pack('n', $packetId);
        }

        $variable .= $payload;
        $header = chr(0x30 | ($qos << 1) | ($retain ? 1 : 0));

        self::write($socket, $header.self::remainingLength(strlen($variable)).$variable);

        if ($packetId !== null) {
            self::awaitPuback($socket, $packetId);
        }
    }

    /**
     * @param  resource  $socket
     */
    public static function puback($socket, int $packetId): void
    {
        self::write($socket, self::PUBACK_CHR.pack('n', $packetId));
    }

    /**
     * @param  resource  $socket
     */
    public static function awaitPuback($socket, int $packetId): void
    {
        while (true) {
            [$type, $body] = self::read($socket);

            if ($type === self::PUBACK && unpack('n', $body)[1] === $packetId) {
                return;
            }
        }
    }

    /**
     * Read one packet. Returns [type (high nibble), body, header byte].
     *
     * @param  resource  $socket
     * @return array{0:int, 1:string, 2:int}
     */
    public static function read($socket, ?int $timeout = null): array
    {
        if ($timeout !== null) {
            stream_set_timeout($socket, $timeout);
        }

        $first = self::readBytes($socket, 1);

        if ($first === '') {
            throw new RuntimeException('Koneksi broker MQTT terputus.');
        }

        $multiplier = 1;
        $length = 0;

        do {
            $byte = ord(self::readBytes($socket, 1));
            $length += ($byte & 0x7F) * $multiplier;
            $multiplier *= 128;
        } while (($byte & 0x80) !== 0 && $multiplier <= 128 * 128 * 128);

        $body = $length > 0 ? self::readBytes($socket, $length) : '';

        return [ord($first) & 0xF0, $body, ord($first)];
    }

    /**
     * @param  resource  $socket
     */
    public static function write($socket, string $bytes): void
    {
        $written = 0;
        $total = strlen($bytes);

        while ($written < $total) {
            $chunk = @fwrite($socket, substr($bytes, $written));

            if ($chunk === false || $chunk === 0) {
                throw new RuntimeException('Gagal mengirim data ke broker MQTT.');
            }

            $written += $chunk;
        }
    }

    /**
     * @param  resource  $socket
     */
    public static function ping($socket): void
    {
        self::write($socket, "\xC0\x00");
    }

    /**
     * @param  resource  $socket
     */
    public static function disconnect($socket): void
    {
        self::write($socket, "\xE0\x00");
    }

    public static function stringField(string $value): string
    {
        return pack('n', strlen($value)).$value;
    }

    public static function remainingLength(int $length): string
    {
        $out = '';

        do {
            $byte = $length % 128;
            $length = intdiv($length, 128);

            if ($length > 0) {
                $byte |= 0x80;
            }

            $out .= chr($byte);
        } while ($length > 0);

        return $out;
    }

    public static function nextPacketId(): int
    {
        self::$packetId = self::$packetId >= 65535 ? 1 : self::$packetId + 1;

        return self::$packetId;
    }

    /**
     * @param  resource  $socket
     */
    private static function readBytes($socket, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length) {
            $chunk = fread($socket, $length - strlen($buffer));

            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);

                if ($meta['timed_out'] ?? false) {
                    throw new MqttTimeoutException('Tidak ada paket MQTT dalam batas waktu.');
                }

                throw new RuntimeException('Koneksi broker MQTT terputus.');
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }
}
