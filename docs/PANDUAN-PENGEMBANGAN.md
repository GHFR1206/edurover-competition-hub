# Panduan Pengembangan — NanoRobotic Competition Hub

Dokumen ini menjelaskan **cara kerja dan cara mengembangkan** aplikasi ini: arsitektur, peta
kode, alur domain, konvensi, dan jebakan yang sudah ditemukan. Tujuannya agar kontributor baru
(manusia atau agen AI) bisa menambah fitur tanpa merusak perilaku yang sudah ada.

> Bukan panduan uji coba. Untuk menjalankan skenario robot → juri → publikasi, baca
> [`docs/UJI-COBA-END-TO-END.md`](UJI-COBA-END-TO-END.md). Untuk kontrak firmware, baca
> [`docs/PROMPT-FIRMWARE-ROBOT.md`](PROMPT-FIRMWARE-ROBOT.md) dan [`docs/ESP32-HTTP.md`](ESP32-HTTP.md).
> Untuk skema tabel, baca [`docs/ERD.md`](ERD.md).

Terakhir diverifikasi terhadap kode: **12 Des 2026**, Laravel `12.70.2`, 269 tes hijau.

---

## 1. Stack dan versi

| Lapis | Teknologi | Catatan |
|---|---|---|
| Framework | Laravel 12.70.2, PHP 8.3 | `composer.json` minta `php ^8.2` |
| Database | MySQL 8.0 | Tes memakai SQLite `:memory:` |
| Auth web | Laravel Breeze (session) + `spatie/laravel-permission` ^6 | 7 peran, 31 permission |
| Panel staff | Filament v3 | Hanya untuk `Role::staff()` |
| Halaman peran | Blade murni + CSS per peran | **Bukan** Livewire, **bukan** Tailwind utility |
| Realtime | Laravel Reverb + Echo/Pusher protocol | Event mengimplementasikan `ShouldBroadcast` (diantrekan) |
| API perangkat | HTTP + bearer API key | `/api/v1/device/*`, tanpa MQTT |
| Tes | Pest 4 | `tests/Feature`, `tests/Unit` |
| Gaya kode | Pint (`preset: laravel`) | `pint.json` |
| Aset | Vite 7 + Tailwind 3 (hanya `app.css` legacy) | Build lewat kontainer Node |

**Tidak ada** `php`, `composer`, `node`, `npm`, atau `gh` di host. Semua perintah lewat Docker.

---

## 2. Peta direktori

```
app/
├── Domain/Scoring/         Kalkulasi murni tanpa DB (ScoringEngine, ScoreLineInput, ScoreResult)
├── Enums/                  8 enum domain; sumber label & aturan status
├── Events/                 5 event broadcast (ShouldBroadcast)
├── Filament/Resources/     9 resource panel staff
├── Http/
│   ├── Controllers/
│   │   ├── Api/            DeviceController (satu-satunya API)
│   │   ├── Auth/           Breeze
│   │   ├── Chief/          Pencapaian, publikasi, banding, dasbor
│   │   ├── Coach/          Tim, anggota, perangkat, hasil, banding
│   │   ├── EventAdmin/     Event, setup, staf, jadwal, perangkat, laporan
│   │   ├── Judge/          Antrean voting + daftar run
│   │   ├── Operator/       Arena + insiden
│   │   ├── Public/         Landing, event, jadwal, hasil, leaderboard, arsip, panduan, FAQ
│   │   └── SuperAdmin/     Verifikasi, pengguna, audit, pengaturan
│   └── Middleware/         role, active, verified.setting, device.key
├── Models/                 31 model + Concerns (HasUuid, Auditable)
├── Policies/               9 policy (dipakai Filament & sebagian controller)
├── Services/               Inti logika bisnis (lihat §5)
├── Support/CompetitionGuide.php   Teks publik terpusat (landing/panduan/FAQ)
└── View/Components/        AppLayout, GuestLayout (warisan Breeze, tak dipakai view aktif)

resources/
├── views/layouts/          roborace-{auth,public,coach,juri,operator,chief,event-admin,super-admin}
├── views/components/roborace/  flash, page-hero, account-menu, role-footer, level-chips, dll
├── css/roborace/           Satu stylesheet per layout + account.css + juri-voting.css
└── js/                     app.js (Alpine), realtime.js (Echo), bootstrap.js

routes/
├── web.php                 Route publik + grup per peran (prefix & name per peran)
├── role/*.php              Isi route per peran (coach, judge, operator, chief, event-admin, super-admin)
├── api.php                 Device API
└── channels.php            Otorisasi channel Reverb

database/
├── migrations/             47 migrasi
├── factories/              27 factory
└── seeders/                RolesAndPermissions, Demo, DemoDevice, TelemetryAttribute,
                            SltaTelemetry, ArenaColorTest, ExampleChallengeData

tests/Feature (29 file, termasuk 6 di subfolder Auth) · tests/Unit (2 file) · docs/ · docker/php/Dockerfile
```

Ukuran kode saat ini: ±12.500 baris PHP di `app/`, ±5.000 baris tes, ±6.800 baris Blade,
±10.000 baris CSS.

**Tidak boleh di-commit:** `kode_robot/` dan `Misi_Arena_Lomba_V24/` (untracked, firmware
lomba). `frontend/` berisi desain sumber Figma dan **sudah** ter-track — jangan hapus.

---

## 3. Alur kerja harian (Docker)

```bash
# Tes + gaya kode
docker compose exec -T app php artisan test
docker compose exec -T app ./vendor/bin/pint --test      # cek
docker compose exec -T app ./vendor/bin/pint             # perbaiki

# Build aset WAJIB setelah mengubah CSS/JS (public/build di-gitignore)
docker run --rm -v "$PWD":/app -w /app node:24-alpine sh -c "npm install && npm run build"

# Setelah mengubah .env
docker compose exec -T app php artisan config:clear
docker compose restart app queue reverb

# Migrasi & data demo
docker compose exec -T app php artisan migrate:fresh --seed
```

Kontainer: `nanorobotic_app` (:8010), `nanorobotic_db` (:3310), `nanorobotic_reverb` (:8090),
`nanorobotic_queue`. Network: `edurover-competition-hub_nanorobotic`.

**Baseline yang harus tetap hijau:** 269 tes, 1028 assertion, Pint bersih. Jangan menurunkan
angka ini; tambah tes untuk setiap perilaku baru.

---

## 4. Arsitektur berlapis

Alur satu request web:

```
Route (routes/role/*.php)
  → middleware: auth, active, verified.setting, role:<peran>
  → Controller (validasi input, otorisasi, panggil service)
  → Service (transaksi, aturan bisnis, tulis audit)
  → Domain (kalkulasi murni, tanpa DB)
  → Model (Eloquent, relasi, cast enum)
  → Event broadcast (Reverb) + redirect dengan flash
```

Aturan penempatan kode:

| Jenis logika | Tempat |
|---|---|
| Validasi bentuk input, pesan error Indonesia | Controller (`$request->validate([...], [...pesan...])`) |
| Aturan bisnis, transaksi, idempotensi, gerbang status | `app/Services/*` |
| Aritmetika skor murni (tanpa DB) | `app/Domain/Scoring/ScoringEngine` |
| Label status, aturan transisi status | `app/Enums/*` |
| Relasi & cast | Model |
| Teks halaman publik (tentang, FAQ, logistik) | `app/Support/CompetitionGuide` |

**Jangan** menaruh aturan bisnis di Blade atau di controller bila service sudah ada. Contoh
nyata: gerbang "jangan putar kunci saat tim di arena" sengaja ada di
`TeamDeviceKeyService::guardAgainstLiveRun()` supaya halaman coach **dan** Event Admin tidak bisa
melewatinya.

### Middleware

| Alias | Kelas | Fungsi |
|---|---|---|
| `role:a,b` | `EnsureUserHasRole` | Batasi peran; **Super Admin selalu lolos** |
| `active` | `EnsureUserIsActive` | Akun nonaktif dipaksa logout |
| `verified.setting` | `EnsureEmailIsVerifiedWhenRequired` | Verifikasi email hanya bila setting `require_email_verification` aktif |
| `device.key` | `EnsureDeviceApiKey` | Bearer key → `Device` → `Team`; set `device` & `team` di request attributes |

`EnsureUserIsActive` juga ditambahkan global ke grup `web` di `bootstrap/app.php`.

---

## 5. Service inti

| Service | Tanggung jawab | File |
|---|---|---|
| `RegistrationService` | Transisi status pendaftaran + blokir verifikasi (consent, anggota) | `app/Services/RegistrationService.php` |
| `TimingService` | Simpan waktu **mentah** dari robot; `confirm()` menulis waktu **resmi** | `app/Services/TimingService.php` |
| `TeamCurrentRun` | Run mana yang sedang/berikutnya untuk sebuah tim; `acceptsStart()` | `app/Services/TeamCurrentRun.php` |
| `ScoringService` | Hitung ulang satu skor run dari pencapaian `accepted`; override Chief | `app/Services/ScoringService.php` |
| `StandingsService` | Klasemen per kategori (mode `jury`/`time`, agregasi, tie-break) | `app/Services/StandingsService.php` |
| `PublicationService` | `blockingReasons()` + publikasi kategori | `app/Services/PublicationService.php` |
| `CertificateService` | Terbitkan sertifikat partisipasi/juara untuk kategori terbit | `app/Services/CertificateService.php` |
| `ResultExportService` | Ekspor CSV klasemen & partisipasi | `app/Services/ResultExportService.php` |
| `AchievementIngestService` | Petakan `sensor`+`value` → objek skor; simpan event; idempotensi | `app/Services/Achievement/AchievementIngestService.php` |
| `AchievementVotingService` | Suara juri, kuorum, `tied`, keputusan Chief, hitung ulang skor | `app/Services/Achievement/AchievementVotingService.php` |
| `DeviceMessageService` | Bentuk pesan/ack perangkat + validasi payload | `app/Services/Device/DeviceMessageService.php` |
| `TeamDeviceKeyService` | Terbitkan/cabut kunci API per tim | `app/Services/Device/TeamDeviceKeyService.php` |

---

## 6. Peran, route, dan hak akses

### 7 peran (`app/Enums/Role.php`)

`super_admin`, `event_admin`, `arena_operator`, `judge`, `chief_judge`, `coach`, `public`.

- `Role::staff()` = Super Admin, Event Admin, Operator, Chief Judge → boleh masuk `/admin`.
- Juri dan coach **tidak** memakai Filament; mereka punya layout Blade sendiri.

### Peta route

| Peran | Prefix | Nama route | Sumber |
|---|---|---|---|
| Publik | `/` | `public.*`, `home` | `routes/web.php` |
| Coach | `/coach` | `coach.*` | `routes/role/coach.php` |
| Juri | `/juri` | `judge.*` | `routes/role/judge.php` |
| Operator | `/operator` | `operator.*` | `routes/role/operator.php` |
| Chief Judge | `/chief` | `chief.*` | `routes/role/chief.php` |
| Event Admin | `/event-admin` | `eventadmin.*` | `routes/role/event-admin.php` |
| Super Admin | `/super-admin` | `superadmin.*` | `routes/role/super-admin.php` |
| Publik (login) | `/publik` | `public.dashboard` | `routes/web.php` |
| API robot | `/api/v1/device` | tanpa nama | `routes/api.php` |
| Panel staff | `/admin` | `filament.*` | `AdminPanelProvider` |

Total ±156 route. Setelah login, `RoleDashboardController` mengarahkan tiap peran ke dasbornya.

### Matriks permission

Sumber tunggal: `database/seeders/RolesAndPermissionsSeeder.php` (31 permission, 7 role).
Ringkasnya:

| Permission | Super Admin | Event Admin | Operator | Juri | Chief | Coach | Publik |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `event.manage`, `arena.manage`, `schedule.manage`, `challenge.manage`, `rulebook.*` | ✓ | ✓ | | | | | |
| `run.control` | | | ✓ | | | | |
| `run.assign` | ✓ | ✓ | | | | | |
| `score.input`, `score.submit` | | | | ✓ | | | |
| `score.review/approve/reject/reopen` | | | | | ✓ | | |
| `category.publish` | | | | | ✓ | | |
| `registration.manage/verify` | ✓ | ✓ | | | | | |
| `evidence.upload` | | | ✓ | ✓ | | | |
| `evidence.view` | ✓ | ✓ | | | ✓ | | |
| `audit.view` | ✓ | ✓ | | | ✓ | | |
| `results.view.all` | ✓ | ✓ | | | ✓ | | |
| `results.view.arena` | | | ✓ | | | | |
| `results.view.own_team` | | | | ✓ | | ✓ | |
| `results.view.published` | | | | | | | ✓ |
| `appeal.submit` | | | | | | ✓ | |
| `appeal.manage`, `rerun.manage` | | | | | ✓ | | |
| `export.results`, `export.curation` | ✓ | ✓ | | | ✓ | | |
| `export.certificates` | ✓ | ✓ | | | ✓ | ✓ | |
| `telemetry.ingest` | | | | | | | |

**Penting:** sebagian besar controller memakai `abort_unless`/cek peran langsung, bukan
`Gate`. Policy (`app/Policies`) terutama dipakai Filament dan beberapa cek eksplisit
(mis. `$user->can('appeal.manage')`). Bila menambah otorisasi baru, ikuti pola yang sudah ada
di controller terkait agar konsisten.

---

## 7. Alur domain end-to-end

```
Event (draft→scheduled→running→finished)
  └── Category (satu per jenjang: SD/SMP/SMA)
        ├── Rulebook (versioned, aggregation & tie_break_order)
        └── Challenge → ScoreObject (objek/checkpoint/pencapaian/penalti)
                          └── TelemetryAttribute (sensor+value → objek skor)

Coach → Team → Participant
  └── Registration (draft→submitted→under_review→verified/rejected/revision)
        └── Event Admin menjadwalkan Run (arena + waktu, cek bentrok)
              └── Operator: scheduled→called→ready→running→finished|dnf|dq|no_show
                    ├── Robot (HTTP + kunci) mengirim waktu & kejadian
                    │     ├── TimingService → runs (mentah) → operator Sahkan waktu
                    │     └── AchievementIngestService → achievement_events
                    ├── Juri: unggah foto + voting per pencapaian
                    │     └── AchievementVotingService → status → ScoringService
                    └── Chief: putuskan seri/unmapped/override → publikasi
                          └── StandingsService → hasil publik → CertificateService
```

### 7.1 Registrasi & verifikasi

- Coach membuat tim + anggota (`Coach\TeamController`). Aturan: satu tim per kategori per
  sekolah, ukuran tim mengikuti `categories.min/max_team_members`, NISN unik (disimpan
  terenkripsi + `nisn_hash` sebagai blind index).
- Ajukan → `submitted`. Verifikator (Super Admin/Event Admin) memakai `RegistrationService`.
- `verify()` diblokir bila `consent_parent` belum ada atau tim tanpa anggota.
- Status tim (`teams.status`) dicerminkan dari status registrasi. Saat ini penjadwalan **tidak**
  memfilter `verified` (Event Admin bisa menjadwalkan tim apa pun di event); status tim dipakai
  laporan partisipasi/ekspor.

### 7.2 Penjadwalan

`EventAdmin\ScheduleController` membuat `Run` + `HeatSlot`, menolak bentrok arena **atau**
tim pada waktu yang sama, dan menghitung `attempt_no` berikutnya. Hanya run `scheduled` yang
boleh dipindah/dibatalkan.

### 7.3 Status run

`RunStatus`: `scheduled`, `called`, `ready`, `running`, `finished`, `dnf`, `dq`, `no_show`,
`re_run`. `isSettled()` = finished/DNF/DQ/no-show. `isActive()` = called/ready/running.

Operator (`Operator\ArenaController::updateRunStatus`) hanya boleh menyentuh arena miliknya.
Aturan penting yang dijaga di sana:

- Satu arena hanya boleh punya **satu** run `running`.
- `re_run` menghapus lap, waktu mentah, waktu resmi, dan konfirmasi agar attempt baru bersih.

### 7.4 Waktu: mentah vs resmi

- `TimingService::record()` menyimpan `started_ms`, `finished_ms`, lap. **Bacaan pertama menang**
  (replay tidak menimpa).
- `official_time_ms` **hanya** ditulis `TimingService::confirm()` setelah operator menekan
  **Sahkan waktu**; `timing_source` = `device` bila sama dengan kiriman robot, `operator` bila
  dikoreksi. Klasemen & publikasi mode waktu hanya melihat `official_time_ms`.
- Run DNF/DQ/no-show menolak waktu resmi.

### 7.5 Pencapaian & voting

- Robot mengirim `sensor` + `value` + `device_seq` (+ `seq` opsional). Server memetakan ke
  `TelemetryAttribute` lalu ke `ScoreObject`.
- 0 kandidat / >1 kandidat / atribut tak dikenal → status `unmapped` (juri/Chief memilih target).
- `max_quantity` hanya berlaku bila `seq` dikirim.
- Idempotensi: unik `(run_id, device_id, device_seq)`.
- Juri: satu suara per event, **foto wajib untuk approve**, opsional untuk reject. Kuorum =
  `intdiv(jumlah_juri_aktif, 2) + 1`. Semua suara masuk tanpa mayoritas → `tied`, diputuskan
  Chief Judge dengan alasan wajib.
- Setiap **perubahan status** event (bukan setiap suara) memicu `ScoringService::recalculate()`
  lewat `recount()`. Event tanpa `score_object_id` tidak pernah dihitung.
- `assignTarget()` (menetapkan target pada event `unmapped`) **tidak** memicu hitung ulang;
  hitung ulang terjadi saat suara berikutnya atau keputusan Chief masuk.

### 7.6 Publikasi & sertifikat

`PublicationService::blockingReasons()` menolak publikasi bila: sudah terbit, belum ada run,
masih ada run belum selesai, masih ada pencapaian `unmapped`/`pending`/`tied`, atau (mode jury)
ada run settled tanpa skor. Mode `time` hanya mewajibkan `official_time_ms` untuk run `finished`.

Sertifikat hanya untuk kategori terbit; satu per `(category, team, type)`; halaman cetak
print-to-PDF dan verifikasi publik lewat `qr_token`.

---

## 8. Sistem skor

### 8.1 Engine murni

`App\Domain\Scoring\ScoringEngine::calculate(iterable $lines): ScoreResult`

```
subtotal = Σ(points_per_unit × quantity) untuk objek non-penalti
penalti  = Σ|points_per_unit × quantity| untuk objek penalti   // disimpan positif
total    = subtotal − penalti
```

- Tanpa cap persentase, tanpa bobot.
- `achieved = true` dengan `quantity = 0` dianggap **1** (berlaku juga untuk penalti).
- `quantity > max_quantity` melempar `InvalidArgumentException` (lapisan ingest sudah mencegah).

### 8.2 Skor per run

`ScoringService::recalculate(Run)`:

- Satu baris `scores` per run (`version = 1`, `source = voting`, `judge_id = null`).
- Quantity per objek = jumlah event `accepted` **dan** `overridden`.
- Idempoten; hanya menulis audit bila total berubah.
- `override_total` disimpan **di samping** total hitungan, tidak menimpa; `effectiveTotal()`
  mengembalikan override bila ada.
- Snapshot baris disimpan di `score_lines` (hanya quantity > 0) + `ruleset_snapshot`.

### 8.3 Klasemen

`StandingsService::forCategory(Category)`:

- Mode `jury` (default): nilai resmi = `effectiveTotal()` skor run; agregasi attempt dari
  rulebook (`best` default, bisa `total`/`average`).
- Mode `time`: nilai resmi = `official_time_ms` terbaik; **hanya run `finished`** yang rankable.
- Tim tanpa hasil resmi selalu di bawah tim yang punya hasil.
- Tie-break default: `primary_achievement → penalty → time → extra_run`, fallback nama tim.
- Tim tanpa run tidak diberi peringkat.

---

## 9. Kontrak Device API

Sumber: `routes/api.php`, `Api\DeviceController`, `Device\DeviceMessageService`.

- Base: `{DEVICE_API_URL}/api/v1/device`
- Header: `Authorization: Bearer nrb_...` + `Content-Type: application/json`
- Tim ditentukan **oleh kunci**, bukan payload. Payload tidak pernah menyebut tim/arena.
- Rate limit per **device** (`DEVICE_API_RATE_LIMIT`, default 120/menit), bukan per IP.
- Kunci disimpan sebagai SHA-256; plaintext hanya tampil sekali saat diterbitkan.

| Method | Path | Inti payload |
|---|---|---|
| GET | `/current-run` | — (mengembalikan `accepts_start`) |
| POST | `/start` | `started_ms` (default 0) |
| POST | `/laps` | `laps[{lap_no?, lap_ms}]` |
| POST | `/finish` | `finished_ms`, `laps?` |
| POST | `/timing` | gabungan start+laps+finish |
| POST | `/events` | `sensor`, `value?`, `device_seq`, `seq?`, `run?`, `at_ms?`, `device?` |
| POST | `/telemetry` | `event?`, `run?`, `metrics?` (diabaikan bila flag mati) |

`outcome` → HTTP: `accepted`/`ignored` = 200, `rejected` = 422, `retry` = 409, throttle = 429,
kunci salah/dicabut = 401/403.

Gerbang penting di `DeviceMessageService::timing()`:

- `start` hanya diterima saat run `ready`/`running`, selain itu `409 retry`.
- Satu stopwatch hidup per arena.
- Run settled hanya menerima replay persis.
- Kiriman event untuk run settled ditolak (buffer robot harus dikuras **sebelum** `finish`).
- `device_seq` adalah kunci idempotensi. Firmware **wajib** mengirimnya; tanpa itu `/events`
  ditolak validasi (422).

---

## 10. Pola UI (Blade + CSS per peran)

### 10.1 Layout

Setiap peran punya satu layout dan **satu** stylesheet utama:

| Layout | CSS | Dipakai oleh |
|---|---|---|
| `roborace-public` | `public.css` | landing, event, jadwal, hasil, leaderboard, arsip, panduan, FAQ, dasbor publik, verifikasi sertifikat |
| `roborace-auth` | `auth.css` | login, register, reset, verifikasi |
| `roborace-coach` | `coach.css` | 7 view coach |
| `roborace-juri` | `juri.css` + `juri-voting.css` | 4 view juri |
| `roborace-operator` | `operator.css` | 4 view operator |
| `roborace-chief` | `chief.css` | 5 view chief |
| `roborace-event-admin` | `event-admin.css` | 7 view event admin |
| `roborace-super-admin` | `super-admin.css` | 6 view super admin |

`account.css` dimuat di enam layout peran staff/coach/juri (coach, juri, operator, chief,
event-admin, super-admin) untuk menu akun + flash; layout `public` dan `auth` tidak
memuatnya. Layout chief, event-admin, dan super-admin memakai section tambahan: `hero-title`,
`hero-subtitle`, `hero-actions`, `hero-note`. Coach/juri/operator hanya `title` + `content`.

**Tidak semua layout memasang `x-roborace.flash` atau realtime-meta.** Kondisi aktual:

| Layout | `x-roborace.flash` | `partials.realtime-meta` |
|---|:-:|:-:|
| public | — | ✓ |
| auth | — | — |
| coach, juri, operator | ✓ | ✓ |
| chief | ✓ | — |
| event-admin, super-admin | — (view menampilkan `.notice` sendiri) | — |

### 10.2 Konvensi

- **Class semantik** (`.card`, `.hero`, `.status-badge`, `.data-list`, `.page-stack`), bukan
  utility Tailwind. Setiap `resources/css/roborace/*.css` memang diawali `@tailwind base/components/utilities`,
  tetapi utility class-nya praktis tidak dipakai; yang ikut terkompilasi adalah preflight Tailwind.
- `resources/js/app.js` (Alpine) **tidak** dimuat layout roborace — hanya layout legacy Breeze.
  Jadi jangan mengandalkan `x-data`/Alpine di halaman peran tanpa menambah entry Vite sendiri.
- Nama class per peran boleh sama karena CSS dimuat terpisah per layout.
- Pesan `->with('status')` dan `$errors` harus tampil. Layout coach/juri/operator/chief sudah
  memasang `<x-roborace.flash />`. Event-admin dan super-admin **tidak** memilikinya; sebagian
  view menulis `<div class="notice">` sendiri (mis. `event-admin/setup`, `staff`,
  `team-devices`, `super-admin/users`), sedangkan beberapa lainnya
  (`event-admin/events`, `super-admin/settings`, `super-admin/verification`) belum menampilkan
  flash sama sekali — ini inkonsistensi yang diketahui. Saat menambah halaman di dua peran itu,
  salin pola `.notice` dari view yang sudah benar.
- Komponen bersama: `x-roborace.{flash,page-hero,account-menu,role-footer,level-chips,live-badge,mascot,result-value}`.
- Ikon/gambar dari `public/assets/` lewat `asset()`.
- **Bahasa Indonesia** untuk semua teks UI, label, dan pesan validasi. Validasi bahasa ada di
  `lang/id/validation.php`; pesan khusus ditulis di controller.

### 10.3 Realtime

`resources/js/realtime.js` hanya membuka WebSocket bila ada `<meta name="reverb-key">`
(dari `partials.realtime-meta`). Halaman memilih channel dengan mengirim `$liveEvent`,
`$liveCategory`, `$liveArena`, `$liveArenas`, `$liveTeam` ke view.

| Event | Channel | Nama broadcast |
|---|---|---|
| `StandingsUpdated` | `category.{id}`, `event.{id}` (publik) | `standings.updated` |
| `RunStatusChanged` | `event.{id}`, `arena.{id}` (privat) | `run.status` |
| `ScoreProvisionalUpdated` | `team.{id}`, `arena.{id}` (privat) | `score.provisional` |
| `AchievementProposed` | `arena.{id}` (privat) | `achievement.proposed` |
| `AchievementDecided` | `arena.{id}` (privat) | `achievement.decided` |

Klien **me-reload halaman** saat event masuk; server-rendered standings tetap sumber kebenaran.
Otorisasi channel ada di `routes/channels.php` (staff dengan `audit.view`/`evidence.view` boleh
memantau arena mana pun; coach hanya tim sekolahnya).

Karena event `ShouldBroadcast` (bukan `ShouldBroadcastNow`) dan `QUEUE_CONNECTION=database`,
**worker antrean harus hidup** agar siaran keluar.

### 10.4 Filament vs Blade

| Kebutuhan | Tempat |
|---|---|
| CRUD master data (event, kategori, challenge, score object, atribut telemetri, rulebook, arena, capability tag, registrasi) | Filament `/admin` |
| Alur operasional yang butuh tampilan khusus (voting juri, kontrol arena, publikasi, verifikasi, perangkat) | Blade per peran |
| Halaman publik | Blade |

Panel memakai `discoverResources`; akses dibatasi `User::canAccessPanel()` =
`is_active && isStaff()`. Jangan menambah peran ke `staff()` tanpa keputusan produk.

---

## 11. Model data & relasi kunci

Detail kolom ada di `docs/ERD.md`. Yang perlu dihafal saat menulis kode:

- Hampir semua model domain memakai `HasUuid` → route model binding memakai `{model:uuid}`.
- `Auditable` menulis ke `audit_logs` (append-only) berdasarkan `$auditAttributes`.
- Soft delete: event, category, challenge, score_object, school, coach, team, participant,
  registration, arena, run, evidence_file.
- `Score` unik per `(run_id, version)`; `ScoreLine` menyimpan snapshot poin.
- `AchievementEvent` unik per `(run_id, device_id, device_seq)` dan
  `(run_id, score_object_id, sequence)`.
- `AchievementVote` unik per `(achievement_event_id, judge_id)`.
- `EvidenceFile` unik per `(achievement_event_id, uploaded_by)` → satu foto per juri per event.
- `Device` milik `Team` (bukan arena), `api_key_hash` hidden.
- `Run` menyimpan `started_ms`/`finished_ms` (mentah) **dan** `official_time_ms` (resmi).
- `Category.activeRulebook()` = versi tertinggi; `Category.publication()` = satu baris.

**Batasan yang mudah terlewat:** `AchievementIngestService` dan `ScoringService` mengambil
`category->challenges()->first()` — hanya challenge **pertama** yang objek skornya dipakai.
Selama satu kategori masih satu challenge (kondisi sekarang) ini aman; bila nanti satu kategori
punya banyak challenge, logika ini harus diubah eksplisit.

---

## 12. Konfigurasi & lingkungan

`config/nanorobotic.php`:

| Key | Env | Arti |
|---|---|---|
| `device_rate_limit` | `DEVICE_API_RATE_LIMIT` | Batas permintaan per perangkat per menit |
| `device_api_url` | `DEVICE_API_URL` | Base URL yang dicetak di halaman perangkat; fallback `APP_URL` |
| `telemetry_enabled` | `FEATURE_TELEMETRY` | Bila false, `/telemetry` di-ack tapi tidak disimpan |
| `public_results_require_publication` | — | Bernilai `true`, tetapi **belum dibaca kode mana pun**; visibilitas publik saat ini ditegakkan langsung lewat `Category::isPublished()` di controller publik |

`config/realtime.php` membaca `VITE_REVERB_*` untuk sisi browser (host/port/scheme), terpisah
dari koneksi server `REVERB_*`.

Setting runtime di tabel `settings` (diubah Super Admin): `require_email_verification`,
`scoring_method`, `robot_service_name`. Dibaca lewat `Setting::get()` / `Setting::flag()`.

Untuk uji LAN, dua variabel ini wajib menunjuk IP server (bukan `localhost`):
`DEVICE_API_URL` dan `VITE_REVERB_HOST`, lalu `config:clear` + restart.

---

## 13. Tes

- Pest 4, `RefreshDatabase` otomatis untuk `tests/Feature` (`tests/Pest.php`).
- Lingkungan tes: SQLite `:memory:`, cache array, queue sync, broadcast null (`phpunit.xml`).
- Factory tersedia untuk 27 model; seeder yang sering dipakai di tes:
  `RolesAndPermissionsSeeder`, `DemoSeeder`, `TelemetryAttributeSeeder`.
- Pola umum: `beforeEach` menyeed peran + data, lalu `actingAs($user)->get(...)` atau memanggil
  service langsung.
- Untuk Device API, lihat `tests/Feature/DeviceApiTest.php` (43 tes) sebagai contoh lengkap
  pembuatan event/kategori/arena/tim/run/kunci.
- Tambahkan tes regresi untuk **setiap** bug yang diperbaiki, terutama yang menyentuh skor,
  status run, publikasi, dan otorisasi bukti.

Jalankan satu file:

```bash
docker compose exec -T app php artisan test tests/Feature/DeviceApiTest.php
```

---

## 14. Resep pengembangan

### Menambah halaman baru untuk satu peran

1. Tambah route di `routes/role/<peran>.php` dengan nama `peran.sesuatu`.
2. Buat controller di `app/Http/Controllers/<Peran>/`.
3. Buat view di `resources/views/<peran>/...` yang `@extends('layouts.roborace-<peran>')`.
4. Tambah entri nav di array nav pada layout peran terkait (`$coachNav`, `$juriNav`,
   `$chiefNav`, `$adminNav`, `$superNav`). Layout operator & publik tidak memakai array nav
   yang sama; sesuaikan markup nav-nya langsung bila perlu.
5. Bila butuh class baru, tambahkan ke `resources/css/roborace/<peran>.css` lalu build ulang.

### Menambah field ke master data

1. Migrasi baru (jangan edit migrasi lama).
2. `$fillable` + `$auditAttributes` + cast di model.
3. Field di resource Filament terkait (`app/Filament/Resources/...`).
4. Bila tampil di Blade, sesuaikan view + CSS.
5. Tes: factory state + feature test yang membaca field.

### Menambah permission

1. Tambah string di array `$permissions` seeder.
2. Berikan ke peran di `$matrix`.
3. Pakai di controller/policy (`abort_unless($user->can('...'))`).
4. Jalankan `db:seed --class=RolesAndPermissionsSeeder` (idempoten) atau `migrate:fresh --seed`.

### Menambah endpoint robot

1. Route di `routes/api.php` (di dalam grup `device.key`).
2. Method di `DeviceController` yang memanggil `DeviceMessageService`.
3. Validasi payload + kembalikan `ack` (`ok`, `outcome`, `error`) agar pemetaan HTTP konsisten.
4. Tes di `DeviceApiTest`: sukses, payload salah, idempotensi, status run salah.

### Menambah jenis kejadian skor

Tidak perlu ubah kode bila cukup data: buat `TelemetryAttribute` (sensor+value) dan
`ScoreObject` yang menunjuk atribut itu, lalu hubungkan ke challenge. Ingest akan memetakan
otomatis. Ubah kode hanya bila butuh bentuk payload baru.

---

## 15. Jebakan yang sudah ditemukan

| Gejala | Sebab | Tindakan |
|---|---|---|
| Semua warna jadi `unmapped` setelah reset | `TelemetryAttributeSeeder`, `SltaTelemetrySeeder`, `ArenaColorTestSeeder` **tidak** dipanggil `DatabaseSeeder` | Seed manual setelah `migrate:fresh --seed` |
| Publikasi terkunci "Ada N run selesai tanpa skor" | Run `dnf`/`dq`/`no_show` tidak membuat baris skor, tetapi `isSettled()` menghitungnya | Bug terkonfirmasi; perbaiki di `PublicationService` (kecualikan non-finished atau buat skor 0) + tulis tes |
| Waktu robot tidak jadi resmi | `official_time_ms` hanya diisi operator | Operator harus menekan **Sahkan waktu** |
| Robot dapat 409 terus | Tim belum dijadwalkan atau run belum `ready` | Jadwalkan + operator tandai `ready` |
| Kunci berubah tiap reset | Kunci demo diturunkan dari UUID tim yang acak | Cetak ulang lewat `DemoDeviceSeeder` |
| Foto bukti 403 untuk coach | Memang disengaja | Hanya staff/`evidence.view`, pengunggah, atau staff arena |
| Skor live tidak muncul di HP | `VITE_REVERB_HOST=localhost` | Set IP LAN, `config:clear`, restart |
| Siaran realtime tidak keluar | Worker antrean mati (event diantrekan) | Jalankan `nanorobotic_queue` |
| `/admin/login` POST 405 | Form Filament Livewire | Login lewat `/login` lalu buka `/admin` |
| Perubahan CSS tidak terlihat | `public/build` di-gitignore | Build ulang lewat kontainer Node |
| Data demo tampak "resmi" padahal kosong | `DemoSeeder` menulis skor 120 tanpa `ScoreLine`/voting | Jangan jadikan acuan validasi skor |

---

## 16. Utang teknis & prioritas berikutnya

1. **Bug publikasi DNF/DQ/no-show** (lihat §15) — perbaiki sebelum uji publikasi nyata.
2. **Transport firmware lomba** — `kode_robot/Misi_Arena_Lomba_V23.ino` masih memakai payload
   lama; hanya lapisan transport yang boleh diubah (lihat `docs/PROMPT-FIRMWARE-ROBOT.md`).
   (Folder `Misi_Arena_Lomba_V24/` juga untracked.)
3. **Challenge pertama** — ingest/skoring hanya memakai challenge pertama per kategori.
4. **Layout warisan Breeze** — `layouts/app`, `layouts/guest`, `layouts/public`, dan
   `layouts/navigation` tidak dipakai view aktif (hanya `layouts.navigation` dirujuk
   `layouts.app` yang sendirinya tak dipakai); komponen `x-*` Breeze juga tak terpakai.
   Kandidat pembersihan hati-hati.
5. **Dokumentasi `docs/ARCHITECTURE.md`** masih menyebut Livewire untuk halaman juri; kode
   aktual memakai Blade murni. Perbarui bila menyentuh bagian itu.
6. **`APP_DEBUG=true`** di `.env` lokal — wajib `false` untuk produksi.

---

## 17. Checklist sebelum commit

- [ ] `docker compose exec -T app php artisan test` hijau (≥269 tes).
- [ ] `docker compose exec -T app ./vendor/bin/pint --test` bersih.
- [ ] CSS/JS berubah → `npm run build` lewat kontainer Node.
- [ ] Teks UI & pesan validasi bahasa Indonesia.
- [ ] Tidak menambah utilitas Tailwind di Blade peran; pakai class CSS semantik.
- [ ] Tidak meng-commit `kode_robot/` atau `Misi_Arena_Lomba_V24/`.
- [ ] Tidak menulis kredensial/token ke file atau commit.
- [ ] Migrasi baru, bukan mengedit migrasi lama.
- [ ] Tes regresi untuk bug yang diperbaiki.
- [ ] Pesan commit deskriptif (lihat riwayat `git log` untuk gaya yang dipakai).
