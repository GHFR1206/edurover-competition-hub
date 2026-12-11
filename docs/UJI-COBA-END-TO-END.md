# Uji Coba End-to-End: Robot → Juri → Publikasi

Dokumen serah-terima untuk melanjutkan pengujian di sesi/agent lain.
Tulis tanggal & temuan baru di bagian **Catatan Sesi** paling bawah.

Terakhir diverifikasi: **12 Des 2026**, di mesin `192.168.1.47`.

---

## 0. Ringkasan satu paragraf

Aplikasi Laravel + Filament berjalan penuh di Docker. Alur yang akan diuji: **robot ESP32
mengirim kejadian warna ke hub lewat HTTP + API key → juri memutuskan lewat voting → server
menghitung skor → Chief Judge mempublikasikan kategori → sertifikat**. Semua alur web sudah
terbukti jalan. Yang belum: firmware lomba belum bicara protokol hub, dan beberapa setelan
masih `localhost` sehingga robot/HP di LAN tidak bisa menjangkaunya.

---

## 1. Batasan kerja (jangan dilanggar)

| Aturan | Alasan |
|---|---|
| **Hanya lewat Docker** | Tidak ada `php`, `composer`, `node`, atau `gh` di host. Semua perintah lewat `docker compose exec -T app ...` |
| **Teks UI & pesan validasi bahasa Indonesia** | Kebutuhan klien |
| **Blade + class CSS semantik**, bukan utilitas Tailwind | Pola proyek (`resources/css/roborace/*.css`) |
| **Konten kompetisi dinamis** | Challenge, atribut telemetri, objek skor, poin semuanya dari DB — jangan hardcode |
| **Firmware lomba tidak diubah logikanya** | Hanya lapisan transport yang boleh disentuh |
| **`kode_robot/` sengaja untracked** | Jangan pernah `git add kode_robot/` |
| **Satu kunci API per tim** | Bukan per arena, bukan per robot |

---

## 2. Lingkungan

### Container

| Nama | Port host | Isi |
|---|---|---|
| `nanorobotic_app` | `8010` | PHP-FPM/Apache, aplikasi utama |
| `nanorobotic_db` | `3310` | MySQL 8 |
| `nanorobotic_reverb` | `8090` | WebSocket (skor live) |
| `nanorobotic_queue` | — | Worker antrean |

Network Docker: `edurover-competition-hub_nanorobotic` (bukan `nanorobotic_default`).

### Alamat

- Lokal: `http://localhost:8010`
- **LAN: `http://192.168.1.47:8010`** ← dipakai robot & HP saat uji
- Reverb LAN: `ws://192.168.1.47:8090`

### `.env` saat ini (lokal)

```
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8010
DEVICE_API_URL=http://localhost:8010
FEATURE_TELEMETRY=false
DEVICE_API_RATE_LIMIT=120
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
BROADCAST_CONNECTION=reverb
FILESYSTEM_DISK=local
MAIL_MAILER=log
VITE_REVERB_HOST=localhost
VITE_REVERB_PORT=8090
```

> `MAIL_MAILER=log` → tautan verifikasi email ditulis ke `storage/logs/laravel.log`, bukan dikirim.

### Akun demo (semua `is_active`, semua terverifikasi)

| Peran | Email | Password |
|---|---|---|
| Super Admin | `admin@nanorobotic.test` | `aghifari` |
| Event Admin | `eventadmin@nanorobotic.test` | `password` |
| Operator Arena | `operator@nanorobotic.test` | `password` |
| Juri | `juri@nanorobotic.test` | `password` |
| Juri tambahan | `juri1@`–`juri3@nanorobotic.test` | `password` |
| Chief Judge | `chief@nanorobotic.test` | `password` |
| Coach | `coach@nanorobotic.test` | `password` |
| Publik | `publik@nanorobotic.test` | `password` |

Panel `/admin` (Filament) hanya untuk staff: Super Admin, Event Admin, Operator, Chief Judge.
Juri & coach memakai halaman Blade sendiri (`/juri`, `/coach`).

**Login Filament:** masuk dulu lewat `/login`, baru buka `/admin`. POST langsung ke
`/admin/login` menjawab `405` karena form Filament memakai Livewire — itu normal, bukan bug.

---

## 3. WAJIB: perbaiki dua setelan sebelum uji LAN

Tanpa ini, robot dan HP akan gagal menyambung meski aplikasi sehat.

### 3a. `DEVICE_API_URL`

```dotenv
DEVICE_API_URL=http://192.168.1.47:8010
```

Dipakai kartu **Perangkat Robot** di `/coach/tim/{uuid}` dan panel Event Admin.
Kalau tetap `localhost`, robot ESP32 akan mencoba menghubungi dirinya sendiri.

### 3b. `VITE_REVERB_HOST`

```dotenv
VITE_REVERB_HOST=192.168.1.47
```

Dibaca `config/realtime.php` → `<meta name="reverb-host">`. Kalau tetap `localhost`, skor live
hanya jalan di laptop server; HP/juri di LAN akan membuka WebSocket ke perangkatnya sendiri.

Setelah mengubah `.env`:

```bash
docker compose exec -T app php artisan config:clear
docker compose restart app reverb queue
```

> Tidak perlu `npm run build` untuk dua variabel ini: keduanya dibaca saat request, bukan
> di-bundle Vite.

### Verifikasi cepat

```bash
# 1. Kartu coach menampilkan IP LAN
curl -s http://192.168.1.47:8010/login > /dev/null && echo "web LAN OK"

# 2. Meta reverb ikut IP LAN (setelah login)
curl -s -b <cookie> http://192.168.1.47:8010/operator/arena | grep reverb-host
# harus: <meta name="reverb-host" content="192.168.1.47">
```

---

## 4. Kondisi data saat ini (sebelum reset)

```
Event      1  "NanoRobotic Competition 2026 (Demo)"  status=scheduled
Kategori   3  SD/SMP/SMA — semuanya mode=jury, status=scheduled, belum published
Arena      4  ARENA-1..4, masing-masing 1 operator + 1 juri
Tim       24  8 per kategori, semua registrasi verified
Run        6  finished 3 · scheduled 2 · ready 1
Achievement 0 · ScoreLine 0 · Bukti 0
Telemetri   7  (sisa uji lama)
Atribut    15  (termasuk 7 warna)
Objek skor 30  (termasuk 5 kode UJI-*)
Kunci aktif 24
```

### Dua masalah data yang harus diketahui

**1. Skor demo 120 tidak bisa dipertanggungjawabkan.**
`DemoSeeder` membuat baris `Score` dengan `subtotal=120, total=120` untuk tiap run `finished`,
tetapi **tanpa** `ScoreLine`, tanpa `AchievementEvent`, tanpa bukti. Itu angka pajangan.
Saat uji publikasi, angka ini akan muncul sebagai hasil resmi padahal tidak berasal dari voting.

**2. 18 dari 24 tim tidak punya run.**
Hanya 2 tim per kategori yang dijadwalkan seeder. Publikasi terkunci oleh
*"Masih ada 1 run yang belum selesai"* per kategori.

### BUG TERKONFIRMASI: run DNF/DQ/no-show memblokir publikasi selamanya

Sudah dibuktikan langsung di database (dalam transaksi, lalu di-rollback):

```
Skenario: semua run kategori punya skor, lalu satu run dijadikan DNF dan skornya dihapus.
Hasil   : blockingReasons() = ["Ada 1 run selesai tanpa skor."]
```

Penyebabnya dua hal yang bertemu:

1. `ScoringService::recalculate()` **hanya** dipanggil dari `AchievementVotingService` saat
   pencapaian diputuskan. Operator menandai `dnf`/`dq`/`no_show` lewat
   `Operator\ArenaController::updateRunStatus()` — jalur itu **tidak** membuat baris skor.
2. `PublicationService::blockingReasons()` menghitung
   `$runs->filter(fn ($run) => $run->status->isSettled() && $run->scores->isEmpty())`
   dan `isSettled()` mengembalikan `true` untuk `Finished`, `Dnf`, `Dq`, `NoShow`.

Jadi tim yang tidak hadir (`no_show`) atau didiskualifikasi akan **mengunci publikasi kategori
itu selamanya**, kecuali Chief Judge membuat skor manual untuk run tersebut.

Catatan: mode `time` tidak terkena masalah ini — cabang time-mode `return` lebih awal dan hanya
mewajibkan `official_time_ms` untuk run `finished`.

Tidak ada tes yang mengunci perilaku ini, jadi aman diperbaiki.

**Pilihan perbaikan** (pilih satu, lalu tulis tes):

- **A. Buat skor 0 saat run menjadi settled.** Di `updateRunStatus()`, panggil
  `ScoringService::recalculate($run)` untuk status `dnf`/`dq`/`no_show`. Konsisten dengan
  "setiap run punya satu skor", dan klasemen mendapat baris total 0. Perlu dicek agar run DQ
  tidak ikut berperingkat (lihat `StandingsService`).
- **B. Kecualikan DNF/DQ/no-show dari cek.** Ubah filter menjadi hanya `RunStatus::Finished`.
  Lebih kecil risikonya, tapi run tanpa skor tetap tanpa jejak angka.

Rekomendasi: **B** untuk uji coba ini (minimal, aman), lalu pertimbangkan **A** bila ingin
klasemen menampilkan baris DNF dengan total 0.

---

## 5. Reset bersih (opsional tapi disarankan)

> **Menghapus seluruh data.** Kunci demo akan berubah karena UUID tim acak per seed.

```bash
docker compose exec -T app php artisan migrate:fresh --seed
```

`DatabaseSeeder` hanya menjalankan: `RolesAndPermissionsSeeder`, `DemoSeeder`, `DemoDeviceSeeder`.

### PENTING: seed warna tidak ikut otomatis

`TelemetryAttributeSeeder`, `SltaTelemetrySeeder`, dan `ArenaColorTestSeeder` **tidak** dipanggil
`DatabaseSeeder`. Setelah `migrate:fresh --seed`:

- `telemetry_attributes` = **0 baris**
- objek skor `UJI-*` = **tidak ada**

Akibatnya semua kiriman `color/*` dari robot akan tersimpan `unmapped` dan tidak menghasilkan poin.
Jalankan ini setelah reset:

```bash
docker compose exec -T app php artisan db:seed --class=TelemetryAttributeSeeder
docker compose exec -T app php artisan db:seed --class=SltaTelemetrySeeder
docker compose exec -T app php artisan db:seed --class=ArenaColorTestSeeder
```

`SltaTelemetrySeeder` akan mencetak peringatan bila kode objek (`SMA-ROUTE` dst.) tidak ditemukan.
Baca outputnya; kalau banyak "tidak ditemukan", cukup pakai `ArenaColorTestSeeder` saja untuk uji
warna.

### Cetak kunci demo per tim

```bash
docker compose exec -T app php artisan db:seed --class=DemoDeviceSeeder
```

Seeder ini mencetak tabel `Tim | Nama perangkat | Kunci API`. Aman diulang (idempoten).
Format kunci: `nrb_demo_<slug>_<hash>`. **Jangan dipakai di event sungguhan.**

### Ambil kunci satu tim lewat kode

```bash
docker compose exec -T app php artisan tinker --execute="
\$t = App\Models\Team::where('name','Bravo SMA 2')->first();
echo \$t->activeDevice()?->username.PHP_EOL;
"
```

Kunci plaintext tidak bisa dibaca ulang (hanya hash). Untuk mendapat plaintext, terbitkan ulang:
login coach → `/coach/tim/{uuid}` → **Putar kunci**, atau jalankan `DemoDeviceSeeder`.

---

## 6. Kontrak API robot (akurat, sesuai kode)

Sumber: `routes/api.php`, `app/Http/Controllers/Api/DeviceController.php`,
`app/Services/Device/DeviceMessageService.php`.

- Base URL: `{DEVICE_API_URL}/api/v1/device`
- Header: `Authorization: Bearer nrb_...` + `Content-Type: application/json`
- Tim ditentukan **oleh kunci**, bukan payload. Payload tidak menyebut tim/arena.
- Rate limit: `DEVICE_API_RATE_LIMIT` (120) permintaan/menit **per perangkat**.

| Method | Path | Payload |
|---|---|---|
| GET | `/current-run` | — |
| POST | `/start` | `{started_ms}` (default 0) |
| POST | `/laps` | `{started_ms?, laps:[{lap_no?, lap_ms}]}` |
| POST | `/finish` | `{finished_ms, started_ms?, laps?}` |
| POST | `/timing` | gabungan start+laps+finish dalam satu kiriman |
| POST | `/events` | `{sensor, value?, device_seq, seq?, run?, at_ms?, device?}` |
| POST | `/telemetry` | `{event?, run?, metrics?}` — **diabaikan** saat `FEATURE_TELEMETRY=false` |

### Validasi `/events`

| Field | Aturan |
|---|---|
| `sensor` | wajib, string ≤32 |
| `value` | opsional, string ≤32 |
| `device_seq` | **wajib**, integer ≥0 — kunci idempotensi |
| `seq` | opsional, 1..255 — penghitung **per jenis kejadian**, bukan global |
| `run` | opsional, UUID run |
| `at_ms` | opsional, ms sejak start |
| `device` | opsional, label robot (`robot-a`) bila satu tim membawa >1 robot |

### `outcome` → HTTP

| outcome | HTTP | Arti untuk firmware |
|---|---|---|
| `accepted` | 200 | hapus dari buffer |
| `ignored` | 200 | duplikat / fitur mati — hapus dari buffer |
| `rejected` | 422 | payload salah / run selesai — **jangan** diulang |
| `retry` | 409 | belum waktunya / gagal simpan — simpan, ulangi backoff |
| — | 429 | throttle — ulangi nanti |
| — | 401/403 | kunci salah/dicabut/tak terhubung tim — berhenti, cetak pesan |

### Gerbang waktu (penting)

- `start` **hanya** diterima bila run berstatus `ready` atau `running`; selain itu `409 retry`.
- `current-run` mengembalikan `accepts_start` (boolean) supaya robot tahu boleh mulai.
- Satu arena hanya boleh punya satu stopwatch hidup; start kedua ditolak `422`.
- Run yang sudah settled (`finished`/`dnf`/`dq`/`no_show`) hanya menerima **replay persis**.
- Idempotensi: `run_id + device_id + device_seq`.
- `official_time_ms` **tidak** diisi robot. Operator harus menekan **Sahkan waktu**; angka robot
  hanya usulan. `timing_source` = `device` bila dipakai apa adanya, `operator` bila dikoreksi.

---

## 7. Pemetaan warna (final, sesuai `ArenaColorTestSeeder`)

| Pad | Endpoint | sensor / value | seq | Poin | Batas |
|---|---|---|---|---|---|
| **Hitam** | `POST /start` | — | — | — | — |
| **Hijau** | `POST /finish` | — | — | — | — |
| **Kuning** | `POST /events` | `color` / `yellow` | 1, 2 | +10 | maks 2 |
| **Biru** | `POST /events` | `color` / `blue` | bebas | +10 | tak terbatas |
| **Merah** | `POST /events` | `color` / `red` | bebas | −10 (disimpan positif) | tak terbatas |
| **Ungu** | `POST /events` | `color` / `purple` | 1 | +10 | maks 1 |
| **Pink** | `POST /events` | `color` / `pink` | 1 | +10 | maks 1 |

Aturan penting:

- Hitam & hijau **jangan** dikirim ke `/events` — akan jadi `unmapped`, bukan poin.
- `max_quantity` hanya berlaku bila firmware mengirim `seq`. Tanpa `seq`, batas dilewati.
- Penalti disimpan **positif**; engine yang mengurangkan (`total = subtotal − penalti`).
- Kalau dua objek skor memakai atribut yang sama, server menolak menebak → `unmapped`,
  juri memilih target.

Semua objek `UJI-*` menempel di challenge **SMA** (Disaster Response) dan `requires_evidence=true`
(kosmetik — voting selalu wajib bukti).

---

## 8. Skenario uji: Robot → Juri → Publikasi

Siapkan variabel:

```bash
BASE=http://192.168.1.47:8010
KEY=<kunci tim yang diuji>        # mis. dari DemoDeviceSeeder
```

### Langkah 1 — Pastikan tim punya run

Login Event Admin → `/event-admin/jadwal` → pilih tim + arena + waktu → **Jadwalkan**.
Atau lewat Filament `/admin`. Tanpa run, semua kiriman robot dijawab `409`.

Cek:

```bash
curl -s -H "Authorization: Bearer $KEY" $BASE/api/v1/device/current-run
```

Harapan: `ok:true`, `run.status` = `scheduled`/`ready`, ada `accepts_start`.

### Langkah 2 — Operator memanggil tim

Login `operator@` → `/operator/arena/{uuid}` → ubah status `scheduled` → `called` → `ready`.

Harapan: `current-run` → `accepts_start: true`.

### Langkah 3 — Uji gerbang: start sebelum `ready`

Sengaja kirim start saat run masih `scheduled`:

```bash
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"started_ms":0}' $BASE/api/v1/device/start
```

Harapan: HTTP **409**, `outcome: retry`, pesan *"Run belum dipanggil operator..."*.
**Ini perilaku benar**, bukan bug.

### Langkah 4 — Start yang sah

Setelah `ready`:

```bash
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"started_ms":0}' $BASE/api/v1/device/start
```

Harapan: HTTP **200**, `outcome: accepted`, `run.status` = `running`.

### Langkah 5 — Kirim kejadian warna

```bash
# kuning checkpoint #1
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"sensor":"color","value":"yellow","seq":1,"device_seq":101}' $BASE/api/v1/device/events

# biru bonus
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"sensor":"color","value":"blue","device_seq":102}' $BASE/api/v1/device/events

# merah penalti
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"sensor":"color","value":"red","device_seq":103}' $BASE/api/v1/device/events

# ungu jepit
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"sensor":"color","value":"purple","seq":1,"device_seq":104}' $BASE/api/v1/device/events

# pink lepas
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"sensor":"color","value":"pink","seq":1,"device_seq":105}' $BASE/api/v1/device/events
```

Harapan tiap kiriman: HTTP **200**, `status: pending`, `label` menyebut warna, `candidates`
berisi satu objek `UJI-*`.

Uji batas: kirim kuning `seq:3` → harus `unmapped` dengan alasan *"Urutan 3 melebihi batas 2"*.
Uji idempotensi: ulangi `device_seq` yang sama → `outcome: ignored`.

### Langkah 6 — Finish

```bash
curl -s -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
  -d '{"finished_ms":61230}' $BASE/api/v1/device/finish
```

Harapan: HTTP 200, run → `finished`, **`official_time_ms` tetap `null`**.
Itu benar: angka robot masih usulan.

### Langkah 7 — Juri memutuskan

Login `juri@` → `/juri/pencapaian`.

Per pencapaian:
1. Unggah **foto bukti** (JPG/PNG/WEBP ≤10 MB) — wajib sebelum approve.
2. Klik **Setuju** atau **Tolak**.

Karena 1 juri per arena, `quorum = intdiv(1,2)+1 = 1` → satu suara langsung memutuskan.
Status berubah `pending` → `accepted`/`rejected`, dan skor run dihitung ulang otomatis.

Cek skor:

```bash
docker compose exec -T app php artisan tinker --execute="
\$s = App\Models\Score::where('run_id', <ID>)->first();
echo 'subtotal='.\$s?->subtotal.' penalti='.\$s?->penalty_total.' total='.\$s?->total.PHP_EOL;
"
```

Dengan kiriman di langkah 5 (1 kuning, 1 biru, 1 ungu, 1 pink, 1 merah):
`subtotal = 10+10+10+10 = 40`, `penalti = 10`, `total = 30`.

**Uji mayoritas 2/3** (butuh ≥2 juri): tugaskan `juri1@` dan `juri2@` ke arena yang sama
(lewat `/admin/arenas` atau tinker). Dengan 2 juri, `quorum = 2`. Satu approve → masih `pending`;
dua approve → `accepted`; 1 approve + 1 reject → `tied` (diputuskan Chief Judge).

### Langkah 8 — Operator mengesahkan waktu

`/operator/arena/{uuid}` → isi **waktu resmi** (boleh dikoreksi) → **Sahkan waktu**.

Harapan: `official_time_ms` terisi, `timing_source` = `operator` bila dikoreksi.
Tanpa langkah ini, publikasi mode waktu akan terblokir.

### Langkah 9 — Chief Judge mempublikasikan

Login `chief@` → `/chief/publikasi`.

Cek alasan blokir yang muncul. Yang wajar saat data demo:
- *"Masih ada N run yang belum selesai."* → selesaikan/tandai run sisa.
- *"Ada N run selesai tanpa skor."* → **bug §4**, terjadi bila ada run DNF/DQ/no-show.
  Run `finished` dari alur voting normal selalu punya skor, jadi pesan ini praktis hanya
  muncul karena DNF/DQ/no-show. Perbaiki dulu (opsi A/B di §4) sebelum uji publikasi.

Saat semua bersih: klik **Terbitkan** → kategori jadi `published`, halaman publik
(`/hasil`, `/leaderboard`) langsung menampilkan peringkat.

### Langkah 10 — Sertifikat

`/chief/publikasi` → tombol **sertifikat** pada kategori terbit.
Harapan: baris `Certificate` dibuat dan bisa diunduh.

### Langkah 11 — Bukti tidak bocor ke coach

Login `coach@` → buka `/bukti/{uuid}` dengan UUID bukti milik timnya.
Harapan: **403**. Bukti hanya untuk Chief Judge, juri pengunggah, staff arena, Super Admin.

---

## 9. Firmware: kondisi & pekerjaan tersisa

### Yang sudah teruji

`kode_robot/EduRover_SLTA_Test/EduRover_SLTA_Test.ino` — **referensi transport**.
Sudah memakai `HUB_PREFIX "/api/v1/device"`, `Authorization: Bearer`, `device_seq` di NVS,
`setReuse`, dan berhasil dikompilasi HTTP (77%) maupun HTTPS (83%).

Toolchain: `arduino-cli` 1.6.0, core `esp32:esp32@4.0.0`, cache di `/home/ghfr/.cache/ac`.
Library: `Adafruit MCP23017 Arduino Library@2.3.2`, `Adafruit BusIO@1.17.4`,
`Adafruit TCS34725@1.4.4`.

### Yang belum: firmware lomba

`kode_robot/Misi_Arena_Lomba_V23.ino` **belum** bicara protokol hub. Saat ini:

```c
#define EDU_REPORT_URL ""   // kosong = tidak melapor
```

dan `evJson()` mengirim payload lama:

```json
{"id":1,"robot":"...","type":"checkpoint","t_ms":1200,"checkpoint":1,
 "odo_cm":34.5,"points":10,"score":10}
```

Itu **bukan** kontrak hub. Perlu lapisan transport baru yang memetakan:

| Event V23 | Endpoint hub | Payload |
|---|---|---|
| `start` | `/start` | `{"started_ms":0}` |
| `checkpoint` | `/events` | `{"sensor":"color","value":"yellow","seq":<1..2>,"device_seq":N}` |
| `bonus` | `/events` | `{"sensor":"color","value":"blue","device_seq":N}` |
| `penalty` | `/events` | `{"sensor":"color","value":"red","device_seq":N}` |
| `pick` | `/events` | `{"sensor":"color","value":"purple","seq":1,"device_seq":N}` |
| `place` | `/events` | `{"sensor":"color","value":"pink","seq":1,"device_seq":N}` |
| `finish` | `/finish` | `{"finished_ms":<total>}` |
| `stop` (darurat) | — | **jangan dikirim** |

Ketentuan:

- `device_seq` dari NVS (`Preferences`), naik monoton, **per boot**.
- `seq` penghitung **per jenis** kejadian (kuning 1,2; ungu 1; pink 1).
- Buffer FIFO RAM ≥16 pesan, aman dari core 1, dikirim di task core 0.
- `finish` masuk buffer **paling akhir** agar event terkirim lebih dulu.
- Backoff 1,2,4,8,…,30 dtk untuk `409`/`429`/5xx/jaringan; `422` buang; `401/403` berhenti.
- **Jangan ubah logika misi, PID, atau timing internal.** Hanya transport.
- Harus tetap bisa dikompilasi HTTP dan HTTPS (`HUB_USE_TLS`).

Panduan prompt siap pakai: `docs/PROMPT-FIRMWARE-ROBOT.md` (328 baris, sudah memuat
fakta keras, kontrak, pemetaan, dan checklist).

### Setelan robot

- WiFi SSID `Suratman`, password `11223344`
- OTA/web `admin` / `edurover123`
- Host hub: `192.168.1.47`, port `8010`, prefix `/api/v1/device`

---

## 10. Perintah harian

```bash
# Tes
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test

# Build aset (wajib setelah ubah CSS/JS)
docker run --rm -v "$PWD":/app -w /app node:24-alpine sh -c "npm install && npm run build"

# Log
tail -f storage/logs/laravel.log
docker compose logs -f reverb

# Antrean
docker compose exec -T app php artisan queue:monitor default
docker compose exec -T app php artisan tinker --execute="echo DB::table('failed_jobs')->count();"

# Bersihkan cache setelah ubah .env
docker compose exec -T app php artisan config:clear
```

Baseline terakhir: **269 tes hijau (1028 assertion)**, Pint bersih 320 file.

---

## 11. Jebakan yang sudah ditemukan

| Gejala | Sebab | Solusi |
|---|---|---|
| `curl` ke `:8090` menjawab 500 | Bukan bug — handshake butuh header WebSocket | Uji pakai klien WS (`ws://.../app/<key>?...`) |
| `/admin/login` POST → 405 | Form Filament Livewire | Login lewat `/login` dulu |
| Semua warna jadi `unmapped` | `migrate:fresh --seed` tidak menyeed atribut | Jalankan `TelemetryAttributeSeeder` + `ArenaColorTestSeeder` |
| Robot dapat 409 terus | Tim belum dijadwalkan / belum `ready` | Event Admin jadwalkan, operator tandai `ready` |
| Robot 401 padahal kunci benar | Kunci dicabut/diputar, atau DB berbeda | Terbitkan ulang, cocokkan `DEVICE_API_URL` |
| Skor live tak muncul di HP | `VITE_REVERB_HOST=localhost` | Set ke IP LAN, `config:clear`, restart |
| Publikasi terkunci "run tanpa skor" | **Bug terkonfirmasi**: DNF/DQ/no-show tidak membuat baris skor, tapi `isSettled()` menghitungnya | Perbaiki §4 opsi A/B + tulis tes |
| Kunci berubah tiap reset | `demoKey()` memakai UUID tim yang acak | Normal; cetak ulang lewat `DemoDeviceSeeder` |

---

## 12. Status repo & risiko keamanan

- `origin/main` == lokal. Commit terakhir: `702cf9a`, `f26648f`, `59a3f46`.
- `kode_robot/` untracked — **jangan di-commit**.
- **PAT GitHub lama pernah bocor di riwayat sesi dan BELUM di-revoke.**
  Revoke sekarang di GitHub → Settings → Developer settings → Tokens, lalu pakai kredensial baru.
  Jangan pernah menulis token ke dalam dokumen atau commit.
- `APP_DEBUG=true` — wajib `false` sebelum produksi.
- Di server patriot: bug redirect `http://` (butuh `trustProxies` + `forceScheme('https')` +
  `SESSION_SECURE_COOKIE=true`), dan `DEVICE_API_URL` harus diisi domain HTTPS.
- Tidak ada akses SSH ke patriot; perubahan server dilakukan manual oleh pemilik.

---

## 13. Urutan kerja yang disarankan untuk agent berikutnya

1. Set `DEVICE_API_URL` dan `VITE_REVERB_HOST` ke `192.168.1.47`, `config:clear`, restart.
2. Reset bersih + seed warna (§5). Verifikasi `telemetry_attributes` > 0 dan `UJI-*` ada.
3. **Perbaiki bug publikasi DNF/DQ/no-show (§4)** + tulis tes regresi. Lakukan sebelum uji
   publikasi, kalau tidak kategori akan terkunci.
4. Jalankan skenario §8 langkah 1–7 dengan `curl` untuk satu tim.
5. Uji mayoritas 2/3 dengan menambah juri kedua di satu arena.
6. Uji langkah 9 (publikasi) dan langkah 10 (sertifikat).
7. Baru setelah server terbukti benar, kerjakan transport firmware V23 memakai
   `docs/PROMPT-FIRMWARE-ROBOT.md`.
8. Uji robot sungguhan di arena: hitam → start, hijau → finish, 5 warna lain → poin.
9. Set `APP_DEBUG=false`, revoke PAT, perbarui dokumentasi.

---

## Catatan Sesi

Tambahkan temuan baru di sini agar sesi berikutnya tidak mengulang.

| Tanggal | Temuan / perubahan |
|---|---|
| 12 Des 2026 | Dokumen ini dibuat. Semua alur web diverifikasi jalan. Firmware V23 belum bicara hub. **Bug terkonfirmasi**: run DNF/DQ/no-show memblokir publikasi (§4). |
