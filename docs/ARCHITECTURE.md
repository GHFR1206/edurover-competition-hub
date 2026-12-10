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
| Perangkat arena | **HTTP + kunci API** (`/api/v1/arena/*`) untuk ESP32 |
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
└── php/                    Dockerfile + php.ini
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
- **Perangkat arena**: `arena_devices` (kunci API per arena) → `arenas.active_device_id`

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
7. **Perangkat arena** — kunci API terikat ke satu arena; payload tidak pernah menyebut arena,
   dan kunci yang dicabut ditolak pada permintaan berikutnya.

## Jalur data waktu (HTTP)

```
ESP32 ──HTTPS + Bearer key──▶ POST /api/v1/arena/{start|laps|finish|timing|events|telemetry}
                                     │
                                     ▼
                            EnsureArenaApiKey
                                     │  kunci → arena_devices → arena
                                     ▼
                            ArenaDeviceController
                                     │
                                     ▼
                            ArenaMessageService
                                     │
                                     ├─▶ TimingService ──▶ runs / run_laps (waktu resmi)
                                     ├─▶ AchievementIngestService ──▶ achievement_events (voting)
                                     ├─▶ telemetry_events (pendukung, feature-flagged)
                                     └─▶ RunStatusChanged ──▶ Reverb (papan live)
```

Arena ditentukan oleh kunci, bukan payload: perangkat tidak bisa menulis ke arena lain. Badan
balasan memakai dokumen `ack` (`ok`, `outcome`, `error`) dan dipetakan ke status HTTP
(`200` accepted/ignored, `422` rejected, `409` retry, `401`/`403`/`429` untuk auth/arena/throttle).

## Menjalankan

Lihat `README.md`.
