# Panduan prompt: menghubungkan firmware robot ke web

Dokumen ini dipakai untuk **mengarahkan** tim coding robot (atau AI yang mengedit firmware)
supaya firmware mengirim data ke hub kompetisi. Isinya bukan tutorial ESP32 umum, melainkan
kontrak yang harus dipatuhi agar data diterima, tidak dobel, dan tidak merusak hasil resmi.

Cara pakai:

1. Baca bagian **Fakta keras** dan **Kontrak API** (jangan diubah).
2. Isi bagian **Pemetaan kejadian** sesuai aturan lomba yang berlaku.
3. Tempel blok **Prompt siap pakai** ke sesi coding, sertakan file `.ino` yang mau diedit.
4. Uji dengan **Checklist** sebelum dibawa ke arena.

Referensi implementasi yang sudah teruji kompilasi: `kode_robot/EduRover_SLTA_Test/`.
Dokumen protokol lengkap: [`docs/ESP32-HTTP.md`](ESP32-HTTP.md).

---

## 1. Fakta keras (tidak boleh dinegosiasikan)

| Hal | Nilai |
|---|---|
| Transport | HTTP/HTTPS + header `Authorization: Bearer <kunci>` |
| Base URL | `http://<host>:<port>/api/v1/device` (lab) atau `https://<domain>/api/v1/device` (publik) |
| Identitas | Ditentukan oleh **kunci**, bukan payload. Robot tidak pernah menyebut tim/arena. |
| Kunci | Satu kunci per **tim**, format `nrb_` + 48 karakter |
| Satuan waktu | **milidetik sejak start misi** (monoton), bukan jam dinding |
| Waktu resmi | Angka robot hanya **usulan**; operator menekan *Sahkan waktu* |
| `device_seq` | Naik monoton, **disimpan di NVS**, bagian kunci idempotensi |
| Urutan kirim | Semua `events` **sebelum** `finish` |
| Rate limit | 120 permintaan/menit **per perangkat** |

Larangan:

- Jangan memakai `localhost` sebagai host (di ESP32 itu menunjuk ke robot sendiri).
- Jangan mengirim nama tim, arena, atau poin di payload.
- Jangan `setInsecure()` di lomba; kunci API bisa disadap.
- Jangan menulis `device_seq` dari loop misi (menulis flash NVS bisa menahan PID).
- Jangan mengulang `422`; payload itu tidak akan pernah valid.
- Jangan menganggap `200` berarti waktu resmi; `official_time_ms` masih kosong.

---

## 2. Kontrak API

Semua permintaan membawa:

```
Authorization: Bearer nrb_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Content-Type: application/json
```

### Endpoint

| Method | Path | Payload |
|---|---|---|
| `GET` | `/current-run` | — |
| `POST` | `/start` | `{"run":"<uuid>","started_ms":0}` |
| `POST` | `/laps` | `{"run":"<uuid>","laps":[{"lap_no":1,"lap_ms":18450}]}` |
| `POST` | `/finish` | `{"run":"<uuid>","finished_ms":55210}` |
| `POST` | `/timing` | gabungan start + laps + finish dalam satu kiriman |
| `POST` | `/events` | `{"run":"<uuid>","sensor":"color","value":"yellow","device_seq":7,"seq":1,"at_ms":12340,"device":"robot-a"}` |
| `POST` | `/telemetry` | `{"event":"heartbeat","metrics":{"rssi":-61}}` (diabaikan bila `FEATURE_TELEMETRY=false`) |

`run` boleh dihilangkan bila tim hanya punya satu run aktif; server memilih run berjalan
berikutnya. Menyertakan UUID lebih aman saat satu tim punya beberapa run.

### Batas field

| Field | Aturan |
|---|---|
| `sensor` | wajib, string ≤ 32 |
| `value` | opsional, string ≤ 32 |
| `device_seq` | wajib, integer ≥ 0 |
| `seq` | opsional, 1–255 (nomor instance per jenis kejadian) |
| `at_ms` | opsional, integer ≥ 0 |
| `device` | opsional, string ≤ 64 (label robot) |
| `started_ms` | opsional, ≥ 0, default 0 |
| `finished_ms` | wajib di `/finish`, ≥ 1 |
| `laps[].lap_no` | 1–200 |
| `laps[].lap_ms` | wajib, ≥ 1 |

### Contoh `GET /current-run`

```json
{
  "ok": true,
  "outcome": "accepted",
  "team": {"id": "…", "name": "Bravo SD 2", "short_name": "BRA", "category": "SD"},
  "run": {
    "id": "c0f13b87-503f-453a-b652-9d2f0bc12ae1",
    "status": "scheduled",
    "arena": "ARENA-1",
    "started_ms": null,
    "finished_ms": null,
    "official_time_ms": null,
    "timing_confirmed": false,
    "laps": []
  },
  "accepts_start": false,
  "sent_at": "2026-12-10T19:35:00+07:00"
}
```

`run.id` adalah UUID yang harus dipakai di payload berikutnya. `accepts_start` bernilai `true`
hanya setelah operator menandai run **Siap**.

---

## 3. Arti kode balasan (semantik buffer)

Badan balasan selalu memuat `ok`, `outcome`, dan `error` bila ada. Firmware cukup memeriksa
kode HTTP:

| HTTP | `outcome` | Tindakan firmware |
|---|---|---|
| `200` | `accepted` / `ignored` | **Hapus** dari buffer |
| `409` | `retry` | **Simpan**, ulangi dengan backoff (run belum dipanggil / belum ada run) |
| `429` | `retry` | **Simpan**, tunggu ±1 menit |
| `5xx` / error jaringan | — | **Simpan**, ulangi dengan backoff |
| `422` | `rejected` | **Buang** — payload salah atau run sudah selesai |
| `401` | `rejected` | **Berhenti** dan cetak: kunci salah/dicabut |
| `403` | `rejected` | **Berhenti** dan cetak: kunci tidak terhubung ke tim |

Backoff yang disarankan: 1 s → 2 s → 4 s → 8 s, maksimum 30 s. Buffer FIFO, jadi `start` yang
menunggu `409` tidak boleh dilewati oleh event di belakangnya.

---

## 4. Aturan waktu dan idempotensi

- `t0` diambil di robot saat misi mulai (`millis()`), **bukan** saat server menjawab.
- `started_ms` dikirim `0`; `at_ms` tiap kejadian = `millis() - t0`; `finished_ms` = total.
- Start hanya diterima bila run berstatus `ready` atau `running`. Selain itu `409` dan pesan
  disimpan sampai operator memanggil tim.
- Bacaan pertama menang: `start`/`finish` yang sudah tercatat tidak ditimpa.
- `lap` di-upsert per `lap_no`, jadi kiriman ulang aman.
- Run yang sudah selesai hanya menerima **pengulangan persis** dari data tersimpan; kejadian
  baru ditolak `422`.
- Idempotensi event = `run_id + device_id + device_seq`. Karena itu `device_seq` harus
  dipulihkan dari NVS setelah reboot; kalau kembali ke 0, semua event lama bisa dianggap baru
  (atau sebaliknya hilang).

---

## 5. Pemetaan kejadian misi → `sensor`/`value`

Firmware **tidak mengirim poin**. Poin ditentukan objek skor di web. Firmware hanya melaporkan
apa yang benar-benar terjadi.

Pemetaan warna yang dipakai untuk pengujian arena (dipasang oleh
`ArenaColorTestSeeder`, jenjang SMA, tantangan *Disaster Response*):

| Warna | Kejadian | Endpoint | `sensor` | `value` | `seq` | Poin |
|---|---|---|---|---|---|---|
| **Hitam** | start | `/start` | — | — | — | — |
| **Hijau** | finish | `/finish` | — | — | — | — |
| **Kuning** | checkpoint | `/events` | `color` | `yellow` | 1, 2 | +10 (maks 2) |
| **Biru** | bonus | `/events` | `color` | `blue` | bebas | +10 |
| **Merah** | penalti | `/events` | `color` | `red` | bebas | −10 |
| **Ungu** | gripper jepit | `/events` | `color` | `purple` | 1 | +10 (maks 1) |
| **Pink** | gripper lepas | `/events` | `color` | `pink` | 1 | +10 (maks 1) |

Hitam dan hijau **tidak** boleh dikirim ke `/events`: keduanya sudah punya endpoint waktu
sendiri. Kalau tetap dikirim, server menyimpannya sebagai `unmapped` (bukan poin) dan juri harus
memutuskan manual.

**`seq` adalah penghitung per jenis kejadian, bukan nomor urut global.** Checkpoint kuning pertama
`seq=1`, kedua `seq=2`; gripper ungu selalu `seq=1`. Bila `seq` melebihi `max_quantity` objek
skornya, event disimpan `unmapped` — tidak jadi poin otomatis. Bila `seq` tidak dikirim sama sekali,
batas `max_quantity` tidak berlaku.

Penalti disimpan sebagai angka **positif** (10) di panel; mesin skor mengurangkannya. Menulis `-10`
di `points_per_unit` akan membuat penalti bertambah, bukan berkurang.

Hal yang wajib disepakati sebelum coding:

1. Pasangan `sensor`/`value` untuk tiap kejadian. `sensor`/`value` hanya boleh ≤ 32 karakter.
2. Untuk tiap pasangan, **satu** objek skor di tantangan harus memakai atribut itu.
   Jika dua objek memakai atribut yang sama, server menolak menebak dan menyimpan event
   sebagai `unmapped` (juri memilih manual) — tidak hilang, tapi tidak otomatis jadi poin.
3. Kejadian yang bukan skor (mis. `stop` darurat) **jangan** dikirim ke `/events`. Cukup
   telemetri opsional atau biarkan operator menandai DNF/stop di web.

Cek pemetaan di panel: *Atribut Telemetri* + *Objek Skor* (field `telemetry_attribute_id`).
Untuk pengujian warna, jalankan:

```bash
docker compose exec -T app php artisan db:seed --class=ArenaColorTestSeeder
```

---

## 6. Arsitektur yang diwajibkan di firmware

Loop misi tidak boleh menunggu jaringan. Pola yang dipakai:

```
loop misi (core 1)                     task jaringan (core 0)
──────────────────                     ──────────────────────
misi mulai  → t0 = millis()            ambil current-run berkala
kejadian    → susun JSON ke RAM  ───▶  kirim FIFO, beri device_seq dari NVS
selesai     → masukkan /finish   ───▶  kirim setelah event sebelumnya
```

Ketentuan:

- Satu task FreeRTOS di core 0 untuk jaringan. Stack ≥ 12 KB bila memakai TLS.
- Buffer RAM FIFO (mis. 16–32 pesan). Ukuran pesan ≤ 240 byte.
- `device_seq` diberikan **di task pengirim**, bukan di loop misi.
- `start` masuk buffer paling depan; `finish` paling belakang.
- Jika buffer penuh: cetak peringatan, jangan diam-diam membuang event skor.
- Simpan `run.id` di memori; jangan menukar run di tengah misi walau `current-run` berubah.
  Pengecualian: misi mulai tanpa run, lalu run pertama yang muncul dipakai.

---

## 7. Prompt siap pakai

Salin blok di bawah, ganti bagian `[ISI]`, lalu sertakan file `.ino` yang mau diedit.

```
Kamu mengedit firmware ESP32 untuk lomba robot. Tugasmu HANYA menambah lapisan transport
HTTP ke hub kompetisi. Jangan mengubah logika misi, PID, sensor, atau urutan gerakan.

KONTEKS
- Firmware: [nama file .ino], board ESP32-S3, core arduino-esp32 4.x.
- WiFi sudah ditangani firmware (SSID/password ada di file).
- Misi punya t0 = millis() saat mulai, dan fungsi logEvent() yang mencatat kejadian ke buffer.

KONTRAK SERVER (jangan diubah)
- Base URL: [ISI, mis. http://192.168.1.10:8010/api/v1/device]
- Header: Authorization: Bearer [ISI KUNCI TIM] dan Content-Type: application/json
- GET  /current-run  -> { run: { id, status }, accepts_start }
- POST /start        -> { "run": "<uuid>", "started_ms": 0 }
- POST /events       -> { "run": "<uuid>", "sensor": "...", "value": "...",
                          "device_seq": <naik, dari NVS>, "seq": <1..255>,
                          "at_ms": <millis()-t0>, "device": "<label robot>" }
- POST /finish       -> { "run": "<uuid>", "finished_ms": <total> }
- Kode: 200 hapus buffer; 409/429/5xx/jaringan simpan+backoff (1,2,4,8..30 dtk);
  422 buang; 401/403 berhenti dan cetak pesan kunci.

PEMETAAN KEJADIAN (sudah disepakati)
- hitam (start)  -> POST /start   { "started_ms": 0 }
- hijau (finish) -> POST /finish  { "finished_ms": <total> }  (setelah semua event masuk buffer)
- kuning (checkpoint)   -> POST /events  sensor="color" value="yellow" seq=1,2 (maks 2)
- biru (bonus)          -> POST /events  sensor="color" value="blue"   seq bebas
- merah (penalti)       -> POST /events  sensor="color" value="red"    seq bebas
- ungu (gripper jepit)  -> POST /events  sensor="color" value="purple" seq=1 (maks 1)
- pink (gripper lepas)  -> POST /events  sensor="color" value="pink"   seq=1 (maks 1)
- hitam/hijau JANGAN dikirim ke /events (akan jadi unmapped, bukan poin)
- seq adalah penghitung PER JENIS kejadian, bukan nomor urut global
- stop darurat -> JANGAN kirim ke /events

YANG HARUS DIBUAT
1. Task FreeRTOS core 0, stack minimal 12 KB, koneksi HTTP(S) tetap (setReuse).
2. Buffer FIFO RAM minimal 16 pesan, aman dipanggil dari core 1.
3. device_seq disimpan di NVS (Preferences), dinaikkan di task, bukan di loop misi.
4. Ambil current-run saat boot dan berkala; simpan UUID run + accepts_start.
5. start dikirim lewat buffer saat misi mulai; jangan menunggu jawaban di loop.
6. finish dimasukkan ke buffer paling akhir; FIFO menjamin event terkirim lebih dulu.
7. Cetak hasil tiap kiriman ke Serial: kode HTTP, outcome, error.
8. Jangan mengubah perilaku misi. Jangan menambah delay di loop PID.
9. Kode harus tetap bisa dikompilasi untuk HTTP dan HTTPS (satu makro HUB_USE_TLS).

SERAHKAN
- Diff ringkas per bagian.
- Cara mengisi host/port/kunci.
- Daftar kejadian yang dikirim dan yang sengaja tidak.
- Risiko yang tersisa (mis. buffer penuh, TLS tanpa verifikasi).
```

---

## 8. Checklist sebelum dibawa ke arena

- [ ] `HUB_HOST` bukan `localhost`; port benar (lab `8010`, publik `443`).
- [ ] Kunci tim dari `/event-admin/perangkat-tim` sudah ditempel.
- [ ] `device_seq` terbaca dari NVS setelah reboot (cetak nilainya saat boot).
- [ ] `t0` diambil saat misi mulai, bukan saat `start` dijawab server.
- [ ] `start` masuk buffer sebelum event pertama.
- [ ] `finish` dikirim setelah semua event; buffer tidak penuh.
- [ ] `422` dibuang, `409` diulang, `401` berhenti.
- [ ] HTTPS memakai root CA, bukan `setInsecure()`.
- [ ] Loop misi tidak punya `delay` jaringan.
- [ ] Kompilasi bersih untuk `HUB_USE_TLS 0` dan `1`.

---

## 9. Uji end-to-end tanpa robot

Ganti `KEY` dan `RUN` dengan nilai nyata. Di instance demo, kunci bisa dicetak dengan
`php artisan db:seed --class=DemoDeviceSeeder`.

```bash
KEY="nrb_demo_..."
BASE="http://localhost:8010/api/v1/device"

# 1. Lihat run dan apakah start diterima
curl -s -H "Authorization: Bearer $KEY" "$BASE/current-run"

# 2. Start (409 bila operator belum menandai Siap)
curl -s -o /dev/null -w "%{http_code}\n" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"run":"<uuid>","started_ms":0}' "$BASE/start"

# 3. Kejadian
curl -s -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"run":"<uuid>","sensor":"color","value":"yellow","device_seq":1,"seq":1,"at_ms":12000,"device":"robot-a"}' \
  "$BASE/events"

# 4. Finish
curl -s -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"run":"<uuid>","finished_ms":61230}' "$BASE/finish"

# 5. Kunci salah harus 401
curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer nrb_salah" "$BASE/current-run"
```

Setelah itu buka web: operator menekan **Sahkan waktu**, juri memutuskan pencapaian `pending`.
Sebelum disahkan, `official_time_ms` masih kosong.

---

## 10. Kesalahan yang sering terjadi

| Gejala | Penyebab |
|---|---|
| `401` | Kunci salah, diputar, atau dicabut |
| `403` | Kunci tidak terhubung ke tim |
| `409` terus | Run belum **Siap**, atau belum ada run aktif |
| `422` "Tidak ada run aktif" | UUID menunjuk run tim lain, atau run sudah selesai |
| `422` "Waktu finish harus lebih besar dari waktu start" | Urutan start/finish tertukar atau t0 di-reset |
| `429` | Lebih dari 120 permintaan/menit dari perangkat ini |
| Semua event jadi poin baru | `device_seq` tidak disimpan di NVS |
| Event jadi `unmapped` | Tidak ada / lebih dari satu objek skor memakai atribut itu |
| Event hilang setelah finish | Dikirim setelah `finish`, ditolak `422` |
| Robot berhenti saat kirim | I/O jaringan dilakukan di loop misi, bukan task core 0 |

---

## 11. Yang perlu diputuskan bersama panitia

1. Daftar pasangan `sensor`/`value` final dan objek skor yang memakainya.
2. Apakah `stop` darurat perlu dicatat sebagai kejadian non-skor (telemetri) atau cukup di web.
3. Label `device` bila satu tim membawa lebih dari satu robot.
4. Host publik final (domain Cloudflare Tunnel) dan root CA yang dipakai.
