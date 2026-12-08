# ESP32 → MQTT

Perangkat arena (ESP32) mengirim waktu balapan lewat **MQTT**, bukan HTTP. Dokumen ini
merangkum kontrak topik dan memberi sketch yang siap dipakai.

## Ringkasan

| Hal | Nilai |
|---|---|
| Broker | host & port yang tampil di `/event-admin/perangkat-arena` (default `1883`) |
| Auth | username + password per arena (diterbitkan Event Admin) |
| Topik | `arena/{uuid_arena}/…` |
| QoS sinyal waktu | **1** (broker mengulang sampai di-ack) |
| Satuan waktu | **milidetik sejak start run** (monoton) |

## Topik

| Topik | Arah | Contoh payload |
|---|---|---|
| `arena/{arena}/current-run` | server → robot (**retained**) | `{"run":{"id":"…","status":"called","team":"…"},"arena":{"topic":"<uuid>",…}}` |
| `arena/{arena}/start` | robot → server | `{"run":"<uuid>","started_ms":0}` |
| `arena/{arena}/laps` | robot → server | `{"run":"<uuid>","laps":[{"lap_no":1,"lap_ms":18450}]}` |
| `arena/{arena}/finish` | robot → server | `{"run":"<uuid>","finished_ms":55210}` |
| `arena/{arena}/timing` | robot → server | `{"started_ms":0,"laps":[…],"finished_ms":55210}` |
| `arena/{arena}/telemetry` | robot → server | `{"event":"battery","metrics":{"volt":7.4}}` |
| `arena/{arena}/ack` | server → robot | `{"ok":true,"outcome":"accepted","run_id":"…"}` |

`{arena}` adalah **UUID arena**, bukan kode arena. Kode hanya unik di dalam satu event,
sedangkan topik MQTT berlaku global; UUID mencegah dua event dengan kode `ARENA-1` saling
menimpa. UUID tampil di baris arena pada halaman *Perangkat Arena*, dan juga dikirim pada
field `arena.topic` di `current-run`.

- `run` boleh dihilangkan; server memakai run aktif di arena itu.
- `outcome` di ack:
  - `accepted` — tersimpan, aman dihapus dari buffer;
  - `rejected` — tidak akan pernah diterima (mis. DQ), **jangan** diulang;
  - `retry` — belum ada run aktif / gagal sementara, ulangi nanti;
  - `ignored` — topik tak dikenal atau fitur telemetri mati.

## Perilaku server yang bisa diandalkan

- **Bacaan pertama menang.** Mengirim ulang `finish` dengan nilai berbeda tidak mengubah hasil resmi.
- **Lap unik per nomor.** `lap_no` yang sama tidak menambah lap baru.
- **`dq` / `no_show` tidak pernah ditimpa** oleh data waktu.
- **`current-run` retained**, jadi robot yang baru connect langsung tahu harus mewaktu run mana.
- **Idempotent**, jadi strategi aman di robot: kirim QoS 1, ulangi sampai dapat ack `accepted`.

## Sketch ESP32 (Arduino, PubSubClient)

```cpp
#include <WiFi.h>
#include <PubSubClient.h>

// Isi dari halaman /event-admin/perangkat-arena
const char* WIFI_SSID  = "arena-wifi";
const char* WIFI_PASS  = "rahasia-wifi";
const char* MQTT_HOST  = "192.168.1.10";   // host broker
const uint16_t MQTT_PORT = 1883;
const char* MQTT_USER  = "arena-a1";
const char* MQTT_PASS  = "password-perangkat";
// UUID arena dari halaman /event-admin/perangkat-arena
const char* ARENA_TOPIC = "d099ce4a-a26b-4e42-b636-0043b66f0c9b";

WiFiClient net;
PubSubClient mqtt(net);

String currentRun;          // UUID dari current-run
unsigned long startedAt = 0; // millis() saat start

String topic(const char* leaf) {
  return String("arena/") + ARENA_TOPIC + "/" + leaf;
}

void onMessage(char* t, byte* payload, unsigned int len) {
  String body;
  for (unsigned int i = 0; i < len; i++) body += (char)payload[i];
  Serial.printf("<- %s %s\n", t, body.c_str());

  if (String(t) == topic("current-run")) {
    int at = body.indexOf("\"id\":\"");
    if (at >= 0) currentRun = body.substring(at + 6, body.indexOf('"', at + 6));
  }
}

void ensureWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  while (WiFi.status() != WL_CONNECTED) delay(300);
}

void ensureMqtt() {
  while (!mqtt.connected()) {
    ensureWifi();
    if (!mqtt.connect("esp32-arena", MQTT_USER, MQTT_PASS)) {
      delay(2000);   // broker belum siap / kredensial ditolak
      continue;
    }
    mqtt.subscribe(topic("current-run").c_str(), 1);
    mqtt.subscribe(topic("ack").c_str(), 1);
  }
}

// Kirim QoS 1 dan tunggu ack; ulangi bila belum diterima.
bool publishTiming(const char* leaf, const String& json) {
  for (int attempt = 0; attempt < 5; attempt++) {
    if (mqtt.publish(topic(leaf).c_str(), json.c_str(), false)) {
      mqtt.loop();
      delay(150);        // beri waktu ack masuk (onMessage mencatatnya)
      return true;
    }
    ensureMqtt();
  }
  return false;
}

void setup() {
  Serial.begin(115200);
  mqtt.setServer(MQTT_HOST, MQTT_PORT);
  mqtt.setCallback(onMessage);
  mqtt.setBufferSize(1024);
  ensureMqtt();
}

void loop() {
  ensureMqtt();
  mqtt.loop();

  // Contoh: tombol start / lap / finish di GPIO
  if (digitalRead(0) == LOW) {                 // START
    startedAt = millis();
    publishTiming("start", "{\"run\":\"" + currentRun + "\",\"started_ms\":0}");
    delay(400);
  }

  if (digitalRead(35) == LOW) {                // LAP
    unsigned long now = millis() - startedAt;
    static unsigned long lastLap = 0;
    unsigned long lapMs = now - lastLap;
    lastLap = now;
    publishTiming("laps", "{\"run\":\"" + currentRun + "\",\"laps\":[{\"lap_ms\":" + String(lapMs) + "}]}");
    delay(400);
  }

  if (digitalRead(34) == LOW) {                // FINISH
    unsigned long total = millis() - startedAt;
    publishTiming("finish", "{\"run\":\"" + currentRun + "\",\"finished_ms\":" + String(total) + "}");
    delay(400);
  }
}
```

### Buffer saat jaringan putus

`PubSubClient` tidak punya antrean offline. Pola yang aman untuk lomba:

1. Saat start/lap/finish, simpan `{leaf, json}` ke array kecil di RAM (atau NVS untuk tahan reboot).
2. Di `loop()`, selama buffer tidak kosong, coba `publishTiming` untuk entri tertua.
3. Hapus entri hanya setelah ack `outcome` = `accepted` atau `rejected` (jangan ulangi `rejected`).

Karena server idempotent, mengirim ulang entri yang sebenarnya sudah tersimpan tidak berbahaya.

## Uji tanpa robot

```bash
# Terbitkan kredensial di /event-admin/perangkat-arena, lalu (ganti UUID arena):
docker run --rm --network <project>_nanorobotic eclipse-mosquitto:2 \
  mosquitto_pub -h mqtt -p 1883 -u arena-1 -P 'PASSWORD' -q 1 \
  -t arena/ARENA_UUID/start -m '{"started_ms":0}'
```

Pantau log subscriber:

```bash
docker logs -f nanorobotic_mqtt_subscriber
```
