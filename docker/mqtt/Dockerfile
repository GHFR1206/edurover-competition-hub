# The go-auth plugin is a glibc build (Debian bullseye), so the broker image
# must use the same libc. This image already ships Mosquitto 2 + the plugin.
FROM iegomez/mosquitto-go-auth:latest

COPY docker/mqtt/mosquitto.conf /etc/mosquitto/mosquitto.conf

# 1883 = MQTT (ESP32).
EXPOSE 1883
