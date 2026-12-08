<?php

use App\Services\Mqtt\MqttConnection;
use App\Services\Mqtt\MqttPublisher;

/**
 * A throwaway TCP server that speaks just enough MQTT to accept a CONNECT and
 * one PUBLISH. Lets us assert the exact bytes the hub puts on the wire
 * without a real broker.
 *
 * @return array{0: resource, 1: int}
 */
function fakeBroker(): array
{
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

    expect($server)->not->toBeFalse("Gagal membuka server uji: {$errstr}");

    $name = stream_socket_get_name($server, false);
    $port = (int) substr($name, strrpos($name, ':') + 1);

    return [$server, $port];
}

/** Read one MQTT packet from a client socket. @return array{0:int, 1:string, 2:int} */
function readPacket($client): array
{
    $first = fread($client, 1);
    $multiplier = 1;
    $length = 0;

    do {
        $byte = ord(fread($client, 1));
        $length += ($byte & 0x7F) * $multiplier;
        $multiplier *= 128;
    } while (($byte & 0x80) !== 0);

    $body = '';

    while (strlen($body) < $length) {
        $body .= fread($client, $length - strlen($body));
    }

    return [ord($first), $body, ord($first)];
}

it('encodes the remaining-length field correctly', function () {
    expect(bin2hex(MqttConnection::remainingLength(0)))->toBe('00')
        ->and(bin2hex(MqttConnection::remainingLength(127)))->toBe('7f')
        ->and(bin2hex(MqttConnection::remainingLength(128)))->toBe('8001')
        ->and(bin2hex(MqttConnection::remainingLength(321)))->toBe('c102');
});

it('publishes a retained QoS 0 message to the broker', function () {
    [$server, $port] = fakeBroker();

    $captureFile = tempnam(sys_get_temp_dir(), 'mqtt-publish-');

    // The publisher blocks on CONNACK, so the fake broker must run in a child.
    $pid = pcntl_fork();

    if ($pid === 0) {
        $client = stream_socket_accept($server, 3);

        if ($client) {
            readPacket($client);                 // CONNECT
            fwrite($client, "\x20\x02\x00\x00"); // CONNACK

            [$type, $body] = readPacket($client);

            // Report the captured PUBLISH back through a temp file.
            file_put_contents($captureFile, json_encode([
                'type' => $type,
                'body' => base64_encode($body),
            ]));

            fclose($client);
        }

        exit(0);
    }

    config()->set('nanorobotic.mqtt.qos', 0);

    $publisher = new MqttPublisher('127.0.0.1', $port, 'uji-pub');
    $publisher->publish('arena/A1/current-run', ['run' => null], retain: true);

    pcntl_waitpid($pid, $status);
    fclose($server);

    $captured = json_decode((string) file_get_contents($captureFile), true);
    @unlink($captureFile);

    expect($captured['type'])->toBe(0x31); // PUBLISH, retain flag, QoS 0

    $body = base64_decode($captured['body']);
    $topicLength = unpack('n', substr($body, 0, 2))[1];
    $topic = substr($body, 2, $topicLength);
    $payload = substr($body, 2 + $topicLength);

    expect($topic)->toBe('arena/A1/current-run')
        ->and(json_decode($payload, true))->toBe(['run' => null]);
})->skip(fn () => ! function_exists('pcntl_fork'), 'pcntl tidak tersedia');

it('waits for a PUBACK when publishing with QoS 1', function () {
    [$server, $port] = fakeBroker();

    // Answer the publisher in a forked child so the blocking publish can run.
    $pid = pcntl_fork();

    if ($pid === 0) {
        $client = stream_socket_accept($server, 3);

        if ($client) {
            readPacket($client);                 // CONNECT
            fwrite($client, "\x20\x02\x00\x00"); // CONNACK
            [$type, $body] = readPacket($client);
            $packetId = unpack('n', substr($body, 2 + unpack('n', substr($body, 0, 2))[1], 2))[1];
            fwrite($client, "\x40\x02".pack('n', $packetId)); // PUBACK
            fclose($client);
        }

        exit(0);
    }

    config()->set('nanorobotic.mqtt.qos', 1);

    $publisher = new MqttPublisher('127.0.0.1', $port, 'uji-pub-qos1');
    $publisher->publish('arena/A1/finish', ['finished_ms' => 1000]);

    pcntl_waitpid($pid, $status);
    fclose($server);

    expect(pcntl_wexitstatus($status))->toBe(0);
})->skip(fn () => ! function_exists('pcntl_fork'), 'pcntl tidak tersedia');
