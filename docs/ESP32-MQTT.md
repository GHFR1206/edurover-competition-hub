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
| `arena/{arena}/event` | robot → server | `{"sensor":"color","value":"purple","seq":1,"device_seq":42}` |
| `arena/{arena}/hello` | robot → server | *(payload boleh kosong)* — minta `current-run` |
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

## Pencapaian fisik (`arena/{arena}/event`)

Robot **hanya melaporkan kejadian fisik**, bukan kode skor atau poin. Server yang memetakan
pasangan `(sensor, value)` ke objek skor milik tantangan yang sedang berjalan, lalu juri
memutuskan lewat voting. Karena itu firmware tidak perlu tahu warna mana yang berapa poin,
dan panitia bisa mengubah poin di panel tanpa mem-flash ulang robot.

### Payload

| Field | Wajib | Tipe | Keterangan |
|---|---|---|---|
| `sensor` | ✅ | string ≤ 32 | Nama sensor, mis. `color`, `line`, `encoder`. |
| `value` | ⬜ | string ≤ 32 | Nilai diskrit, mis. `purple`. Kosongkan untuk sensor tanpa nilai. |
| `device_seq` | ✅ | integer | Nomor urut **monoton** dari perangkat. Server memakainya untuk menolak duplikat (QoS 1). |
| `seq` | ⬜ | integer 1–255 | Urutan instance (mis. checkpoint ke-2). Dipakai untuk batas `max_quantity`. |
| `run` | ⬜ | string | UUID run; boleh dihilangkan, server memakai run aktif di arena. |
| `at_ms` | ⬜ | integer | Milidetik sejak start run (untuk audit waktu kejadian). |
| `device` | ⬜ | string ≤ 64 | Nama perangkat untuk log. |

`device_seq` **wajib naik** setiap kejadian. Kalau perangkat reboot dan mengulang nomor lama,
server menganggapnya duplikat dan membalas `ignored` — jadi simpan penghitung di NVS, bukan RAM.

### Contoh

```json
// Objek ungu terangkat gripper
{"sensor":"color","value":"purple","seq":1,"device_seq":42}

// Garis hitam terdeteksi (sensor tanpa nilai diskrit)
{"sensor":"line","device_seq":43}

// Checkpoint kuning kedua
{"sensor":"color","value":"yellow","seq":2,"device_seq":44}
```

### Ack

| `outcome` | Arti | Tindakan robot |
|---|---|---|
| `accepted` | Tersimpan, menunggu voting juri. | Hapus dari buffer. |
| `ignored` | `device_seq` sudah pernah diterima. | Hapus dari buffer (aman). |
| `rejected` | Tidak ada run aktif atau payload tidak valid. | Hapus; **jangan** diulang. |
| `retry` | Gagal sementara (mis. database sibuk). | Ulangi nanti. |

Ack `accepted` juga membawa `event_id`, `status` (`pending` atau `unmapped`), `label`, dan
`candidates` (objek yang mungkin cocok bila `unmapped`). Robot tidak perlu membaca ini;
informasinya untuk operator yang memantau log.

### Yang perlu diketahui firmware

- **Jangan kirim poin.** Poin diatur panitia di panel; firmware hanya menyebut apa yang dilihat sensor.
- **Nama sensor harus ada di katalog.** Admin menambah/menonaktifkan atribut di
  *Panel → Kompetisi → Atribut Telemetri*. Sensor nonaktif akan ditolak sebagai `unmapped`.
- **Boleh ambigu.** Bila satu atribut dipakai dua objek, server menandai `unmapped` dan juri
  memilih target. Itu bukan error firmware.
- **Satu `device_seq` = satu kejadian.** Kirim ulang dengan nomor yang sama sampai dapat
  `accepted`/`ignored`/`rejected`; jangan pakai nomor baru untuk pengulangan.

### Contoh PubSubClient

```cpp
// Penghitung tahan reboot: simpan di NVS (Preferences), bukan variabel RAM.
#include <Preferences.h>
Preferences prefs;
uint64_t deviceSeq = 0;

void setupSeq() {
  prefs.begin("arena", false);
  deviceSeq = prefs.getULong64("seq", 0);
}

uint64_t nextSeq() {
  deviceSeq++;
  prefs.putULong64("seq", deviceSeq);
  return deviceSeq;
}

// Kirim satu kejadian fisik; QoS 1, ulangi sampai server meng-ack.
bool publishEvent(const char* sensor, const char* value, int seq) {
  String json = String("{\"sensor\":\"") + sensor + "\"";
  if (value && value[0]) json += String(",\"value\":\"") + value + "\"";
  if (seq > 0)           json += String(",\"seq\":") + seq;
  json += String(",\"device_seq\":") + String(nextSeq()) + "}";

  for (int attempt = 0; attempt < 5; attempt++) {
    if (mqtt.publish(topic("event").c_str(), json.c_str(), false)) {
      mqtt.loop();
      delay(150);
      return true;
    }
    ensureMqtt();
  }
  return false;
}

// Contoh di loop(): sensor warna mendeteksi objek ungu
if (colorSensor.sees(PURPLE)) {
  publishEvent("color", "purple", 1);
}
```

## Uji tanpa robot

```bash
# Terbitkan kredensial di /event-admin/perangkat-arena, lalu (ganti UUID arena):
docker run --rm --network <project>_nanorobotic eclipse-mosquitto:2 \
  mosquitto_pub -h mqtt -p 1883 -u arena-1 -P 'PASSWORD' -q 1 \
  -t arena/ARENA_UUID/start -m '{"started_ms":0}'

# Kejadian fisik: objek ungu terangkat
docker run --rm --network <project>_nanorobotic eclipse-mosquitto:2 \
  mosquitto_pub -h mqtt -p 1883 -u arena-1 -P 'PASSWORD' -q 1 \
  -t arena/ARENA_UUID/event -m '{"sensor":"color","value":"purple","seq":1,"device_seq":1}'
```

Pantau log subscriber:

```bash
docker logs -f nanorobotic_mqtt_subscriber
```
