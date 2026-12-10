# ESP32 → hub lewat HTTP + kunci API

Panduan ini menggantikan `docs/ESP32-MQTT.md` yang sudah dihapus. Perangkat arena tidak lagi
memakai broker; semua sinyal dikirim sebagai permintaan HTTPS ke `/api/v1/device/*` dengan header
`Authorization: Bearer <kunci>`.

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
