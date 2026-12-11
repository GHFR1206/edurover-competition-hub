# ESP32 → hub lewat HTTP + kunci API

Panduan ini menggantikan `docs/ESP32-MQTT.md` yang sudah dihapus. Perangkat arena tidak lagi
memakai broker; semua sinyal dikirim sebagai permintaan HTTPS ke `/api/v1/device/*` dengan header
`Authorization: Bearer <kunci>`.

> Menyambungkan firmware lomba yang sudah ada? Mulai dari
> [`docs/PROMPT-FIRMWARE-ROBOT.md`](PROMPT-FIRMWARE-ROBOT.md): ringkasan kontrak, pemetaan
> kejadian, prompt siap pakai, dan checklist sebelum dibawa ke arena.

## Ringkasan

| Kebutuhan | Nilai |
|---|---|
| Base URL | `https://<domain>/api/v1/device` (tertera di halaman *Perangkat Tim*) |
| Header wajib | `Authorization: Bearer nrb_…` dan `Content-Type: application/json` |
| Satuan waktu | milidetik sejak start run (monoton) |
| Sukses | HTTP `200`, `outcome` `accepted` atau `ignored` → hapus dari buffer |
| Ulangi nanti | HTTP `409` atau `429` → simpan, coba lagi dengan backoff |
| Jangan diulang | HTTP `422` → payload salah / run selesai |
| Periksa kunci | HTTP `401`/`403` → kunci dicabut atau tidak terhubung ke tim |

Kunci menentukan tim. Payload **tidak** pernah menyebut tim maupun arena, dan robot tidak bisa
menulis ke run tim lain. Satu tim boleh membawa beberapa robot: bedakan dengan label `device`
(mis. `"device":"robot-a"`), yang juga menjadi bagian kunci idempotensi `device_seq`.

Waktu yang dikirim robot adalah **usulan**, bukan hasil resmi. Operator arena tetap menekan
*Sahkan waktu* sebelum angka dipakai klasemen dan publikasi. Karena itu `accepts_start` pada
`current-run` penting: sinyal `start` hanya diterima setelah operator menandai run `ready`.

## Mendapatkan kunci

Kunci diterbitkan per **tim**, bukan per arena maupun per robot. Ada dua pintu yang memakai
aturan yang sama (`TeamDeviceKeyService`):

| Aktor | Halaman | Kegunaan |
|---|---|---|
| Coach | `/coach/tim/{uuid}` → kartu **Perangkat Robot** | Terbitkan/putar/cabut kunci tim sendiri |
| Event Admin | `/event-admin/perangkat-tim` | Terbitkan satu tim atau semua tim sekaligus |

Coach cukup mendaftar akun, membuat tim, dan mengisi anggota; kartu *Perangkat Robot* di halaman
tim langsung menampilkan **Base URL**, format header, dan tombol **Terbitkan kunci**. Kunci
plaintext hanya tampil **sekali** setelah diterbitkan — salin ke program robot saat itu juga.
Server hanya menyimpan hash SHA-256, jadi tidak ada tombol "lihat kunci lama"; bila kunci hilang,
putar kunci baru dan isi ulang robot.

**Putar/cabut ditolak saat tim punya run `ready` atau `running`**, di halaman coach maupun panel
Event Admin. Robot akan ditolak `401` di tengah misi dan data run itu hilang, jadi selesaikan run
lewat operator dulu. Saat Event Admin menerbitkan kunci untuk semua tim sekaligus, tim yang sedang
bertanding dilewati dan disebutkan namanya; tim lain tetap mendapat kunci.

Kunci yang sudah dicabut langsung ditolak pada permintaan berikutnya (`401`), tanpa masa tenggang.

## Alur yang disarankan

```
boot
 ├─ muat kunci + device_seq terakhir dari NVS
 ├─ GET current-run  ──▶ simpan run UUID, lap, dan accepts_start
 ├─ robot mulai      ──▶ POST start        {started_ms: 0}
 ├─ tiap lap         ──▶ POST laps         {laps:[{lap_no, lap_ms}]}
 ├─ tiap kejadian    ──▶ POST events       {sensor, value, device_seq}
 └─ robot finis      ──▶ POST finish       {finished_ms, laps?}
```

Kirim `events` **sebelum** `finish`. Setelah run `finished`, server hanya menerima pengulangan
persis dari data yang sudah tersimpan; kejadian baru ditolak `422`.

`device_seq` harus naik monoton per boot dan disimpan di NVS. Server memakainya untuk idempotensi:
pengiriman ulang dengan `device_seq` yang sama dijawab `ignored`, bukan menjadi poin kedua.

## Sketch minimal

```cpp
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>

static const char *HUB_BASE   = "https://contoh.id/api/v1/device";
static const char *API_KEY    = "nrb_GANTI_DENGAN_KUNCI_ANDA";
static const char *ROOT_CA    = R"EOF(
-----BEGIN CERTIFICATE-----
... sertifikat root CA penerbit (ISRG Root X1 untuk Let's Encrypt) ...
-----END CERTIFICATE-----
)EOF";

static uint64_t deviceSeq = 0;      // pulihkan dari NVS saat boot

// Satu fungsi untuk semua endpoint. Mengembalikan kode HTTP (negatif = error lokal).
int postJson(const char *path, const String &body, String &response) {
    WiFiClientSecure client;
    client.setCACert(ROOT_CA);      // jangan setInsecure(): kunci bisa disadap

    HTTPClient http;
    http.setReuse(true);            // pakai koneksi TLS yang sama untuk permintaan berikutnya
    http.setTimeout(4000);

    if (!http.begin(client, String(HUB_BASE) + path)) return -1;

    http.addHeader("Content-Type", "application/json");
    http.addHeader("Authorization", String("Bearer ") + API_KEY);

    int code = http.POST(body);
    response = http.getString();
    http.end();

    return code;
}

// GET current-run (tunggu accepts_start = true)
int fetchCurrentRun(String &response) {
    WiFiClientSecure client;
    client.setCACert(ROOT_CA);

    HTTPClient http;
    http.setReuse(true);
    http.setTimeout(4000);

    if (!http.begin(client, String(HUB_BASE) + "/current-run")) return -1;

    http.addHeader("Authorization", String("Bearer ") + API_KEY);
    int code = http.GET();
    response = http.getString();
    http.end();

    return code;
}
```

### Mengirim satu kejadian

```cpp
void sendEvent(const char *sensor, const char *value) {
    char body[160];
    snprintf(body, sizeof(body),
             R"({"sensor":"%s","value":"%s","device_seq":%llu})",
             sensor, value, (unsigned long long)++deviceSeq);

    String response;
    int code = postJson("/events", body, response);

    if (code == 200) {
        deviceSeqPersist();          // aman dihapus dari buffer
    } else if (code == 409 || code == 429 || code < 0) {
        queueRetry(body);            // simpan ke NVS, kirim ulang nanti
    } else {
        dropFromQueue(body);         // 422: payload tidak akan pernah valid
    }
}
```

### Mengirim waktu

```cpp
void sendStart(uint64_t startedMs) {
    char body[80];
    snprintf(body, sizeof(body), R"({"started_ms":%llu})", (unsigned long long)startedMs);
    String response;
    postJson("/start", body, response);   // 200 = stopwatch mulai; 409 = belum dipanggil operator
}

void sendLap(int lapNo, uint32_t lapMs) {
    char body[96];
    snprintf(body, sizeof(body), R"({"laps":[{"lap_no":%d,"lap_ms":%u}]})", lapNo, lapMs);
    String response;
    postJson("/laps", body, response);
}

void sendFinish(uint32_t finishedMs) {
    char body[64];
    snprintf(body, sizeof(body), R"({"finished_ms":%u})", finishedMs);
    String response;
    postJson("/finish", body, response);
}
```

## Buffer dan retry

- Simpan pesan yang gagal ke NVS (atau SPIFFS) bersama `device_seq`-nya.
- Hapus hanya setelah `200` dengan `outcome` `accepted`/`ignored`.
- Backoff: 1 s → 2 s → 4 s → 8 s, maksimum 30 s. Jangan kirim beruntun saat jaringan putus.
- Kirim ulang buffer **sebelum** `finish` agar semua kejadian masuk ke run yang benar.
- `http.setReuse(true)` menghindari handshake TLS baru untuk setiap permintaan; satu run biasanya
  hanya butuh satu handshake.

## Sketch uji SLTA (bench test tanpa arena)

`kode_robot/EduRover_SLTA_Test/EduRover_SLTA_Test.ino` adalah sketch **terpisah** untuk menguji
jalur data level SLTA di meja, tanpa motor dan tanpa sensor. Firmware lomba tidak diubah.

Isi lima nilai berikut di bagian atas sketch:

| Makro | Nilai untuk uji lab | Nilai untuk server publik |
|---|---|---|
| `HUB_WIFI_SSID`, `HUB_WIFI_PASS` | WiFi lab | WiFi venue |
| `HUB_HOST` | IP LAN komputer, mis. `192.168.1.10` | domain tanpa `https://` |
| `HUB_PORT` | `8010` | `443` |
| `HUB_USE_TLS` | `0` | `1` |
| `HUB_API_KEY` | kunci tim dari *Perangkat Tim* | sama |

`HUB_HOST` **tidak boleh** `localhost`: di ESP32 nama itu menunjuk ke robot itu sendiri.
Ambil kunci tim di `/event-admin/perangkat-tim`, atau pakai kunci demo hasil
`php artisan db:seed --class=DemoDeviceSeeder` (hanya untuk pengujian).

### Menyiapkan data demo SLTA

```bash
docker compose exec -T app php artisan migrate:fresh --seed
docker compose exec -T app php artisan db:seed --class=SltaTelemetrySeeder
```

`SltaTelemetrySeeder` memetakan pasangan yang dikirim sketch ke objek skor `SMA-*`:

| Kejadian | `sensor` / `value` | Objek skor |
|---|---|---|
| Checkpoint rute | `route` / `checkpoint` | `SMA-ROUTE` |
| PID stabil | `pid` / `stable` | `SMA-PID` |
| Encoder tepat | `encoder` / `ok` | `SMA-ENCODER` |
| Hazard terdeteksi | `hazard` / `detected` | `SMA-HAZARD` |
| Hazard tersentuh | `hazard` / `touched` | `SMA-PENALTY-HAZARD` |
| Target teridentifikasi | `target` / `identified` | `SMA-TARGET` |
| Supply dikirim | `supply` / `dropped` | `SMA-SUPPLY` |
| Kembali ke base | `base` / `reached` | `SMA-RETURN` |

Tanpa seeder ini setiap kejadian tersimpan `unmapped` dan juri harus memilih target manual.
Di event sungguhan, petakan lewat panel (Atribut Telemetri + Objek Skor), bukan lewat seeder.

### Perintah Serial Monitor (115200)

| Tombol | Aksi |
|---|---|
| `r` | baca ulang `current-run` (tim, run, `accepts_start`) |
| `u` | tempel UUID run manual bila `current-run` kosong |
| `s` | kirim `start`; stopwatch lokal mulai hanya bila server menjawab `200` |
| `S` | start mode misi: stopwatch lokal langsung jalan, `start` dikirim lewat buffer |
| `l` | kirim satu lap (`lap_ms` dihitung dari t0) |
| `f` | kirim `finish` (menunggu buffer kosong dulu, maks 8 dtk) |
| `t` | kirim telemetri contoh (heartbeat) |
| `1`–`8` | kirim kejadian sesuai tabel di atas |
| `a` | simulasi satu run penuh: start → lap → 3 kejadian → finish |
| `q` / `o` / `x` | lihat isi buffer / paksa kirim / kosongkan buffer |

Urutan uji yang disarankan:

1. Operator memanggil tim dan menandai run **Siap** (tanpa itu `start` dijawab `409`).
2. Tekan `r`, pastikan `accepts_start=ya`.
3. Tekan `s`, lalu `1`–`8` untuk kejadian, `l` untuk lap, `f` untuk finish.
4. Di web operator, tekan **Sahkan waktu**. Sebelum itu `official_time_ms` masih kosong.
5. Juri memutuskan pencapaian `pending`; setelah semua diputuskan, publikasi terbuka.

### Menempel ke sketch misi

Salin blok `1. KONFIGURASI` sampai `22. LOOP` ke sketch misi, lalu panggil:

```cpp
setup()          : hubBegin();                 // setelah WiFi tersambung
mulai misi       : hubStartAsync();            // stopwatch lokal jalan, `start` dikirim lewat buffer
checkpoint       : hubEvent(HUB_EV_ROUTE, odoMs());
hazard           : hubEvent(HUB_EV_HAZARD, odoMs());
supply dikirim   : hubEvent(HUB_EV_SUPPLY, odoMs());
finishRun()      : hubFinish();                // SEBELUM while(true)
loop()           : hubLoop();                  // tidak memblokir
```

`hubFinish()` mengembalikan `true` bila waktu sudah terkirim. Karena `finishRun()` di firmware lomba
berakhir dengan `while(true)`, beri kesempatan mengulang lebih dulu:

```cpp
void finishRun() {
  edurover.stopMotors();
  playSound(SND_FINISH);
  for (uint8_t i = 0; i < 20 && !hubFinish(); i++) delay(1000);   // maks 20 dtk
  while (true) delay(1000);
}
```

`hubEvent()` hanya menyusun JSON dan memasukkannya ke buffer RAM; pengiriman berjalan di task
FreeRTOS core 0. Loop misi 5 ms tidak pernah menunggu jaringan. Nomor `device_seq` diberikan di
task pengirim, bukan di loop misi, supaya loop tidak menulis flash NVS.

`hubStartAsync()` mengambil `t0` di robot lebih dulu, lalu mengirim `start` lewat buffer. Dengan
begitu start yang telat sampai server (mis. operator baru menandai run Siap) tetap membawa
`started_ms` relatif ke awal misi, bukan ke saat pengiriman berhasil.

`hubFinish()` menunggu buffer kosong (maks `HUB_DRAIN_MS`, bawaan 8 dtk) sebelum mengirim
`finish`. Bila jaringan masih putus, finish **ditahan** dan stopwatch lokal tetap berjalan; panggil
`hubFinish()` lagi setelah jaringan pulih. Ini mencegah kejadian yang belum terkirim ditolak `422`
karena run sudah `finished`.

### Memverifikasi kompilasi tanpa papan

```bash
arduino-cli core install esp32:esp32 \
  --additional-urls https://espressif.github.io/arduino-esp32/package_esp32_index.json
arduino-cli compile --fqbn esp32:esp32:esp32 kode_robot/EduRover_SLTA_Test
```

Sketch sudah diuji kompilasi untuk `HUB_USE_TLS 0` (HTTP) dan `HUB_USE_TLS 1` (HTTPS) pada
core ESP32 4.0.0.

## Kesalahan yang sering terjadi

| Gejala | Penyebab |
|---|---|
| `401` | Kunci salah, sudah diputar, atau dicabut. Terbitkan kunci baru di *Perangkat Tim*. |
| `403` | Kunci tidak terhubung ke tim mana pun. Terbitkan ulang di *Perangkat Tim*. |
| `409` | Belum ada run aktif, atau run belum ditandai **Siap** oleh operator. Perangkat menyimpan buffer dan mengulang. |
| `422` + "Tidak ada run aktif untuk tim ini." | `run` di payload menunjuk run tim lain, atau run sudah selesai. |
| `422` + "Waktu finish harus lebih besar dari waktu start." | Urutan start/finish tertukar atau stopwatch di-reset. |
| `429` | Lebih dari `DEVICE_API_RATE_LIMIT` permintaan/menit dari perangkat ini. |
| Semua kejadian jadi poin baru | `device_seq` tidak disimpan di NVS, sehingga kembali ke 0 setelah reboot. |
