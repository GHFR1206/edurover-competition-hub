# ARSITEKTUR — NanoRobotic Competition Hub

Sistem manajemen kompetisi robot EduRover (SD/SMP/SMA) dengan multi-arena paralel,
voting pencapaian oleh juri, keputusan/publikasi Chief Judge, evidence vault,
audit trail, dan export kurasi.

## Stack

| Lapis | Teknologi |
|---|---|
| Framework | Laravel 12, PHP 8.3 |
| Database | MySQL 8.0 |
| Auth | Laravel Breeze (session) + spatie/laravel-permission |
| Panel staff | Filament v3 (Event Admin, Operator Arena, Chief Judge, Reporting) |
| Halaman juri | Livewire 3, tablet-first (terpisah dari Filament) |
| Publik & tim | Blade + Livewire 3 + Tailwind |
| Realtime | Laravel Reverb + Echo (PRIVATE channel `team.{id}`) |
| Perangkat arena | **MQTT** (Mosquitto + mosquitto-go-auth) untuk ESP32 |
| Queue | database (redis-ready) |
| Storage | filesystem disk (S3-ready) |
| Test | Pest 4 |
| Style | Pint |

## Struktur folder

```
app/
├── Domain/
│   └── Scoring/            ScoringEngine (pure), ScoreLineInput, ScoreResult
├── Enums/                  Role, Level, RunStatus, ScoreStatus, CategoryStatus,
│                           RegistrationStatus, ScoreObjectType
├── Models/                 Seluruh Eloquent model + Concerns (HasUuid, Auditable)
├── Policies/               ScorePolicy, RunPolicy, EventPolicy
├── Providers/Filament/     AdminPanelProvider
database/
├── migrations/             Skema domain lengkap
├── factories/              Factory tiap model
└── seeders/                RolesAndPermissionsSeeder, DemoSeeder, ExampleChallengeData
docs/
├── ASSUMPTIONS.md
├── ARCHITECTURE.md
└── ux/                     (Fase 1)
docker/
├── php/                    Dockerfile + php.ini
└── mqtt/                   Mosquitto + go-auth (kredensial via API)
```

## Domain model

- **Competition**: `events` → `categories` (1 per jenjang) → `rulebooks` (versioned, `locked_at`)
  - `challenges` (per kategori) → `score_objects` (objek/checkpoint/pencapaian/penalti)
  - `capability_tags` (kemampuan dasar per jenjang)
- **Registration**: `schools` → `coaches`, `teams` → `participants` (NISN encrypted), `registrations`
- **Operations**: `arenas` → `arena_assignments`, `heat_slots`, `runs`
- **Scoring**: `scores` (versioned, `ruleset_snapshot`) → `score_lines`
- **Approvals**: `result_approvals`, `appeals`, `category_publications`
- **Evidence & audit**: `evidence_files`, `incident_reports`, `audit_logs` (append-only), `certificates`
- **Telemetry**: `telemetry_events` (data pendukung, tidak masuk skor)
- **Perangkat arena**: `arena_devices` (kredensial MQTT per arena) → `arenas.active_device_id`

## Status

| Entitas | Alur |
|---|---|
| Run | Scheduled → Called → Ready → Running → Finished (+ DNF / DQ / no-show / re-run) |
| Score | satu skor per run, dihitung server dari pencapaian `accepted`; override Chief disimpan terpisah |
| Category | Registration → Scheduled → Running → AllRunsFinished → Published |

## Prinsip keamanan

1. **Least privilege** — permission granular, Policies per model.
2. **Voting mayoritas** — 2/3 suara juri aktif menentukan satu pencapaian; seri diputuskan Chief Judge.
3. **Jejak audit** — setiap keputusan Chief (terima/tolak/override) wajib beralasan dan tercatat.
4. **PII** — NISN encrypted + hidden, tidak muncul di audit/export publik.
5. **Visibilitas hasil** — diterapkan di Fase 6 (private channel, guest hanya pasca-Publish).
6. **Telemetry** — di balik flag `FEATURE_TELEMETRY` (default OFF), tidak mempengaruhi nilai resmi.
7. **Perangkat arena** — hanya bisa menulis ke `arena/{uuid}/start|laps|finish|timing|telemetry`
   miliknya sendiri; broker menolak topik lain dan kredensial yang dicabut.

## Jalur data waktu (MQTT)

```
ESP32 ──publish QoS 1──▶ Mosquitto ──plugin──▶ POST /api/mqtt/auth, /acl
                             │                        │
                             │                        └─ arena_devices + arenas
                             ▼
                 mqtt:subscribe (subscriber)
                             │
                             ▼
                 MqttMessageHandler → TimingService
                             │
                             ├─▶ runs / run_laps (waktu resmi)
                             ├─▶ telemetry_events (pendukung, feature-flagged)
                             └─▶ RunStatusChanged ──▶ Reverb (papan live)
                                                  └─▶ arena/{uuid}/current-run (retained)
```

Subscriber hanya berlangganan **leaf masuk** (`start`, `laps`, `finish`, `timing`, `telemetry`,
`hello`), tidak pernah `arena/{uuid}/#`, agar pesan keluar milik hub tidak masuk kembali ke
handler.

## Menjalankan

Lihat `README.md`.
