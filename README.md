# NanoRobotic Competition Hub

Sistem manajemen kompetisi robot **EduRover** untuk jenjang **SD, SMP, SMA** — multi-arena paralel,
penilaian juri berbasis poin, verifikasi/approval/publikasi oleh Chief Judge, evidence vault,
audit trail, dan export untuk kurasi.

> Status: **Fase 0–7 selesai** (fungsional). Fitur inti lengkap: scoring, evidence vault, approval &
> publikasi, koreksi resmi, banding, laporan insiden, sertifikat, export CSV, dan realtime. Lihat
> `docs/ASSUMPTIONS.md` dan peta fase di bawah.

## Stack

Laravel 12 · PHP 8.3 · MySQL 8.0 · Filament v3 · Livewire 3 · Laravel Reverb · spatie/laravel-permission ·
Pest 4 · Pint · Tailwind CSS 4

## Prasyarat

- Docker + Docker Compose (host tidak perlu PHP/Node/MySQL).
- Port default: app `8010`, MySQL `3310`, Reverb `8090`.

## Setup (Docker)

```bash
# 1. Siapkan env
cp .env.example .env

# 2. Build image & jalankan service
docker compose up -d --build

# 3. Generate app key (sekali)
docker compose exec app php artisan key:generate

# 4. Migrasi + seed demo
docker compose exec app php artisan migrate:fresh --seed

# 5. Symlink penyimpanan publik (dipakai foto profil)
docker compose exec app php artisan storage:link

# 6. Build aset front-end (dijalankan lewat kontainer node)
docker run --rm -v "$PWD":/app -w /app node:24-alpine sh -c "npm install && npm run build"
```

Akses:

- App/publik: http://localhost:8010
- Panel staff (Filament): http://localhost:8010/admin
- Reverb WebSocket: ws://localhost:8090
- API perangkat tim (ESP32): `http://localhost:8010/api/v1/device`

Robot tim memakai **HTTP + kunci API**, jadi tidak ada broker atau port tambahan yang perlu
dibuka. Bila aplikasi diakses dari jaringan lain, isi `DEVICE_API_URL` di `.env` dengan alamat
publik agar halaman *Perangkat Tim* menampilkan base URL yang benar.

### Akun demo (password semua: `password`)

| Peran | Email |
|---|---|
| Super Admin | admin@nanorobotic.test |
| Event Admin | eventadmin@nanorobotic.test |
| Operator Arena | operator@nanorobotic.test |
| Juri | juri@nanorobotic.test |
| Chief Judge | chief@nanorobotic.test |
| Coach / Sekolah | coach@nanorobotic.test |
| Publik | publik@nanorobotic.test |

> Pendaftaran mandiri lewat `/register` membuat akun **Coach** beserta profil sekolahnya, lalu
> diarahkan ke dasbor coach. Coach dapat membuat tim + anggota sendiri di `/coach/tim/baru`,
> mengajukan verifikasi, dan memantau statusnya. Akun **Publik** (penonton) mendapat dasbor sendiri
> di `/publik/dasbor`.

### Kunci API robot saat demo

`migrate:fresh --seed` juga menjalankan `DemoDeviceSeeder`, yang menerbitkan **satu kunci per tim**
(24 tim) dengan format `nrb_demo_<tim>_<hash>`. Kunci dicetak di akhir proses seed dan dapat
dipakai langsung untuk `curl` atau ditanam ke firmware. Kunci demo ini **jangan** dipakai di event
sungguhan — terbitkan ulang dari `/event-admin/perangkat-tim`.
>
> **Satu sekolah = satu tim per jenjang.** Sekolah boleh mengirim tim di SD, SMP, dan SMA sekaligus,
> tetapi maksimal satu tim di tiap jenjang. Kategori yang sudah punya tim dari sekolah tersebut tidak
> muncul lagi di form pendaftaran, dan server menolak tim kedua di kategori yang sama. Aturan ini
> juga tertulis di `/panduan` dan `/faq`.

## Perintah harian

Semua perintah PHP dijalankan di dalam kontainer:

```bash
docker compose exec app php artisan <cmd>
docker compose exec app ./vendor/bin/pint          # format
docker compose exec app php artisan test           # Pest
docker compose exec app ./vendor/bin/pest -p      # test paralel (opsional)
```

Tanpa `docker compose exec` (kontainer sekali pakai):

```bash
docker run --rm --entrypoint sh -v "$PWD":/var/www/html -w /var/www/html \
  --network nanorobotic-competition-hub_nanorobotic nanorobotic-app:latest \
  -c 'php artisan test'
```

## Data demo

`DemoSeeder` mengisi: 1 event, 3 kategori (SD/SMP/SMA), 24 tim (8/jenjang), 4 arena, 6 run contoh,
user tiap peran + 3 juri tambahan. **Score object yang diseed adalah CONTOH, bukan final rulebook.**

Untuk menguji level SLTA dari robot, jalankan sekali lagi:

```bash
docker compose exec app php artisan db:seed --class=SltaTelemetrySeeder
```

Seeder itu memetakan kejadian `route`, `pid`, `encoder`, `hazard`, `target`, `supply`, dan `base`
ke objek skor `SMA-*`, sehingga `/api/v1/device/events` menghasilkan pencapaian `pending` alih-alih
`unmapped`. Sketch uji bench test ada di `kode_robot/EduRover_SLTA_Test/` (tidak di-commit, hanya
untuk pengujian lokal) dan dijelaskan di [`docs/ESP32-HTTP.md`](docs/ESP32-HTTP.md).

## Struktur dokumentasi

- `docs/ARCHITECTURE.md` — arsitektur & domain model.
- `docs/ASSUMPTIONS.md` — asumsi & deviasi dari brief.
- `docs/ux/` — user journey, storyboard, prototype (Fase 1).

## Peta fase

| Fase | Isi | Status |
|---|---|---|
| 0 | Fondasi teknis (deps, struktur domain, README, CI) | ✅ selesai |
| 1 | UX: user journey, storyboard, prototype Blade diklik (data dummy) | ✅ selesai |
| 2 | Auth, 7 peran, event, kategori, tantangan dinamis, rulebook config | ✅ selesai |
| 3 | Sekolah, tim, peserta, registrasi, verifikasi, consent | ✅ selesai |
| 4 | Multi-arena, jadwal, antrean, run lifecycle, penugasan operator/juri | ✅ selesai |
| 5 | Scoring engine, judge entry, evidence upload, approve/reopen, audit | ✅ selesai |
| 6 | Realtime privat, visibilitas guest, Publish, leaderboard, export | ✅ selesai |
| 7 | Hardening: security, visibilitas, offline/retry, load test, UAT | ⏳ sebagian (UAT/load test manual) |

### Halaman per peran

| Peran | Dasbor | Area |
|---|---|---|
| Super Admin | `/super-admin/dashboard` | `/super-admin/*`, panel `/admin` |
| Event Admin | `/event-admin/dashboard` | `/event-admin/*` |
| Operator Arena | `/operator/dashboard` | `/operator/*` |
| Juri | `/juri/dashboard` | `/juri/*` |
| Chief Judge | `/chief/dashboard` | `/chief/*` |
| Coach / Sekolah | `/coach/dashboard` | `/coach/*` |
| Publik | `/publik/dasbor` | halaman publik (`/event`, `/jadwal`, `/leaderboard`, `/hasil`, `/arsip`) |

`/dashboard` adalah pintu masuk tunggal setelah login dan mengarahkan tiap peran ke dasbornya.
Semua layout peran punya menu akun bersama (Dasbor / Panel panitia untuk staf / Profil & keamanan /
Keluar) di kanan navbar.

### Operasional yang bisa dilakukan langsung dari aplikasi

| Peran | Aksi |
|---|---|
| Coach | Daftarkan tim + anggota (`/coach/tim/baru`), tambah/hapus anggota, ajukan verifikasi dengan consent, **terbitkan/putar/cabut kunci robot tim sendiri** (`/coach/tim/{uuid}`), ajukan banding |
| Event Admin | Buat event & maju tahap, atur status kategori (sampai *semua run selesai*), pilih mode penilaian kategori (juri/waktu), tugaskan/nonaktifkan operator & juri per arena, terbitkan/putar/cabut kunci API perangkat tim, jadwalkan/ubah/batalkan sesi run |
| Operator Arena | Panggil/siapkan/mulai/selesaikan run di arena yang ditugaskan, catat insiden, **sahkan (dan koreksi) waktu resmi** yang dikirim robot |
| Super Admin | Verifikasi registrasi, undang pengguna, ubah peran (termasuk promosi ke Coach + sekolah), aktif/nonaktifkan akun, pengaturan platform |
| Chief Judge | Tinjau/approve/reject/reopen skor, koreksi resmi skor beku, selesaikan banding, publikasi per kategori, terbitkan sertifikat |

Publishing kategori sengaja hanya bisa dilakukan Chief Judge; Event Admin dibatasi sampai status
*Semua Run Selesai* agar hasil tidak terbit sebelum disahkan.

## API waktu tim

Robot (**ESP32**) milik tiap tim mengirim **start, lap, finish, kejadian fisik, dan telemetri**
lewat **HTTP** dengan kunci API. Tidak ada broker dan tidak ada port tambahan: server yang
memverifikasi kunci dan menyimpan waktu.

### Komponen

| Komponen | Peran |
|---|---|
| `DeviceController` (`/api/v1/device/*`) | Menerima sinyal dari robot tim |
| `EnsureDeviceApiKey` | Memetakan kunci Bearer ke satu tim |
| `DeviceMessageService` | Memvalidasi payload dan memanggil `TimingService` / `AchievementIngestService` |
| Halaman *Perangkat Tim* | Event Admin menerbitkan, memutar, dan mencabut kunci (per tim atau sekaligus) |
| Kartu *Perangkat Robot* di `/coach/tim/{uuid}` | Coach menerbitkan, memutar, dan mencabut kunci tim sendiri |

Kunci per tim bisa diterbitkan dari dua tempat dengan aturan yang sama (`TeamDeviceKeyService`):
Event Admin di `/event-admin/perangkat-tim`, atau coach sendiri di kartu **Perangkat Robot** pada
halaman timnya. Satu tim punya satu kunci aktif; memutar kunci langsung menolak yang lama, dan
mencabutnya menghentikan robot pada permintaan berikutnya. Hanya **hash SHA-256** kunci yang
disimpan, dan kunci plaintext hanya tampil sekali saat diterbitkan.

Coach **tidak** bisa memutar/mencabut kunci selama timnya punya run `ready`/`running`, supaya
robot tidak terputus di tengah misi karena salah klik dari jauh. Aturan yang sama berlaku di panel
Event Admin; saat menerbitkan kunci untuk semua tim sekaligus, tim yang sedang bertanding dilewati
dan disebutkan namanya, bukan menggagalkan seluruh batch.

Waktu yang dikirim robot adalah **usulan**: operator arena menekan *Sahkan waktu* (boleh dikoreksi)
sebelum `official_time_ms` dipakai klasemen dan publikasi.

### Endpoint

Semua permintaan membawa header `Authorization: Bearer <kunci>`. Server menentukan tim dari
kunci tersebut, bukan dari isi payload.

| Method | Path | Payload |
|---|---|---|
| `GET` | `/api/v1/device/current-run` | — (run tim yang harus diwaktu sekarang) |
| `POST` | `/api/v1/device/start` | `{"run":"UUID","started_ms":0}` |
| `POST` | `/api/v1/device/laps` | `{"laps":[{"lap_no":1,"lap_ms":18450}]}` |
| `POST` | `/api/v1/device/finish` | `{"finished_ms":55210}` |
| `POST` | `/api/v1/device/timing` | gabungan start + lap + finish |
| `POST` | `/api/v1/device/events` | `{"sensor":"color","value":"purple","device_seq":1}` |
| `POST` | `/api/v1/device/telemetry` | `{"event":"battery","metrics":{...}}` (di balik `FEATURE_TELEMETRY`) |

`run` boleh dihilangkan bila tim hanya punya satu run aktif; server memakai run berjalan
berikutnya. Sinyal `start` baru diterima setelah operator menandai run **Siap**.

### Balasan

Badan balasan selalu memuat `ok`, `outcome`, dan `error` (bila ada). Status HTTP mengikuti
`outcome`, sehingga firmware cukup memeriksa kode status:

| Status | `outcome` | Arti |
|---|---|---|
| `200` | `accepted` / `ignored` | Tersimpan atau sudah pernah diterima — hapus dari buffer |
| `422` | `rejected` | Payload salah atau run sudah selesai — jangan diulang |
| `409` | `retry` | Belum ada run aktif — simpan dan coba lagi nanti |
| `401` | — | Kunci salah atau dicabut |
| `403` | — | Kunci tidak terhubung ke tim mana pun |
| `429` | `retry` | Terlalu banyak permintaan per perangkat |

### Aturan yang berlaku

- **Autentikasi**: kunci Bearer per **tim**. Kunci memetakan ke satu tim, sehingga robot hanya
  bisa menulis ke run timnya sendiri; arena dibaca dari run, bukan dari perangkat. Pencabutan
  berlaku pada permintaan berikutnya.
- **Satuan**: semua waktu **milidetik sejak start run** (monoton), bukan jam dinding. Selisih jam
  perangkat vs server tidak mempengaruhi hasil.
- **Idempotent**: bacaan pertama yang disimpan; lap di-upsert berdasarkan `lap_no`, jadi perangkat
  yang mengulang kiriman setelah putus jaringan tidak merusak hasil. Run yang sudah selesai hanya
  menerima pengulangan persis dari data yang tersimpan.
- **Satu run berjalan per arena**: operator tidak bisa memulai run kedua selama run pertama masih
  `running`, sehingga perangkat tidak pernah ambigu soal run mana yang diwaktu.
- **Efek**: `started_ms`, `finished_ms`, `lap_count`, `duration_seconds` terisi; run otomatis
  menjadi `running` saat start dan `finished` saat finish. `official_time_ms` baru terisi setelah
  operator menekan *Sahkan waktu*. Status `dq`/`no_show` tidak pernah ditimpa.
- **Telemetri** tidak pernah masuk skor dan hanya disimpan bila `FEATURE_TELEMETRY=true`.

Contoh sketch ESP32 (HTTPClient + TLS, buffer + retry) ada di
[`docs/ESP32-HTTP.md`](docs/ESP32-HTTP.md). Untuk mengarahkan tim coding robot yang membawa
firmware sendiri, pakai [`docs/PROMPT-FIRMWARE-ROBOT.md`](docs/PROMPT-FIRMWARE-ROBOT.md).

### Mode penilaian kategori

| Mode | Nilai resmi | Tie-break |
|---|---|---|
| `jury` (default) | Skor juri yang `Approved`, agregasi sesuai `aggregation.judges` (average/best/total) lalu `aggregation.attempt` | `tie_break_order` rulebook (default achievement → penalti → waktu → run tambahan) |
| `time` | `official_time_ms` tercepat dari run yang *settled* | Waktu tercepat |

Mode dipilih Event Admin di `/event-admin/setup` dan **terkunci setelah kategori dipublikasikan**,
karena mengubahnya akan menulis ulang podium resmi.

## CI

`.github/workflows/ci.yml` menjalankan **Pint** (style) dan **Pest** (test) pada setiap push/PR.
