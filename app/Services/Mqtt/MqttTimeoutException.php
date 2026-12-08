<?php

namespace App\Services\Mqtt;

use RuntimeException;

/**
 * No packet arrived within the read timeout. This is normal on an idle
 * broker, so the subscriber loop treats it as "nothing to do" instead of a
 * broken connection.
 */
class MqttTimeoutException extends RuntimeException {}
