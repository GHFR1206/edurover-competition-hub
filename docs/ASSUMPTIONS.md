# ASSUMPTIONS

Catatan asumsi & deviasi dari brief. Setiap butir yang tidak eksplisit di brief dicatat di sini
alih-alih ditebak diam-diam.

| # | Asumsi / Deviasi | Alasan |
|---|---|---|
| A1 | Database **MySQL 8.0** (bukan PostgreSQL) | Instruksi revisi pengguna. Linux case-sensitive mode (`lower_case_table_names=0`), semua nama tabel snake_case huruf kecil. |
| A2 | Auth via **Laravel Breeze** (blade stack), bukan Fortify | Breeze menyediakan form login Blade untuk juri/coach; panel Filament punya login sendiri. Lebih ringan. |
| A3 | Test runner **Pest 4** (butuh phpunit ^12.5) | Skrip Laravel 12 membawa phpunit ^11.5 yang bentrok dengan Pest; phpunit dinaikkan ke ^12.5 di `require-dev`. |
| A4 | **Redis tidak dipakai** di dev; queue/cache/session = `database` | Simpel. Bisa dipindah ke redis via env tanpa ubah kode. |
| A5 | Reverb dijalankan sebagai service terpisah (`nanorobotic_reverb`), port host 8090 → 8080 | Dev lokal. |
| A6 | Semua perintah PHP/Composer/jalan server via **Docker** | Host tidak punya PHP/Composer/Node/MySQL native. Kontainer proyek terisolasi (`nanorobotic_*`), tidak menyentuh stack lain. |
| A7 | Seeder demo: 1 event, 3 kategori, 24 tim (8/jenjang), 4 arena, 6 run, 10 user (7 peran + 3 juri tambahan), 3 skor contoh | Sesuai brief, angka 24 tim & 3–4 arena. |
| A8 | NISN dienkripsi via cast `encrypted` + kolom `nisn_hash` (HMAC-SHA256 dgn app key) untuk cek duplikat | Cek unik tanpa dekripsi; NISN di `$hidden`. |
| A9 | Fase 0 hanya **skema + model + factory + policy dasar**; logika bisnis per fase | Brief: "struktur domain" saja di Fase 0. |
| A10 | Scoring engine Fase 0 = **mesin kalkulasi pure + unit test**; integrasi run/DB di Fase 5 | Menghindari fitur dini, tapi sudah teruji unit. |
| A11 | Telemetry flag: `FEATURE_TELEMETRY` (default `false`) via `config/nanorobotic.php` | Brief: default OFF. Flag kini benar-benar dipakai: `POST /api/v1/device/telemetry` dijawab `ignored` tetapi tidak disimpan saat mati. |
| A12 | Audit log = tabel **append-only**; model `AuditLog` set `UPDATED_AT = null` dan tidak ada endpoint update/delete | Brief: append-only. |
| A13 | `auditAttributes` allowlist per model; NISN sengaja **tidak** masuk snapshot audit | Cegah PII bocor ke audit/export. |
| A14 | Koreksi skor resmi hanya atas skor **Approved** (frozen); dicatat sebagai keputusan `corrected` append-only dengan alasan wajib | Chief tak boleh mengedit bebas; hanya jalur koreksi resmi yang menghasilkan jejak audit. |
| A15 | Export CSV hanya untuk kategori **Published** (klasemen) | Mencegah kebocoran hasil draft/sepihak. Rekap partisipasi boleh seluruh tim karena bukan nilai. |
| A16 | Sertifikat dirender sebagai **halaman HTML siap cetak (print-to-PDF)**, bukan PDF biner | Menghindari dependensi PDF baru; bisa dicetak/di-PDF via browser; verifikasi publik lewat token QR (UUID) `. |
| A17 | Banding: coach mengajukan per run, Chief menyelesaikan (accept/reject/review) dengan catatan wajib | Sesuai tabel `appeals`; satu run = satu banding terbuka pada satu waktu. |
| A18 | Realtime memakai strategi **reload on event** (bukan patch DOM in-place) di kanal publik (`event.*`, `category.*`) & privat (`arena.*`) | Server-rendered standings tetap sumber kebenaran tunggal; menghindari drift. Kanal privat arena dibatasi staf yang ditugaskan. |
| A19 | Klien realtime hanya memuat websocket bila halaman menyertakan meta live (`live-event`/`live-category`/`live-arena`) | Halaman statis tidak membuka koneksi; hemat resource. |
| A20 | Registrasi mandiri (`/register`) membuat akun berperan **Coach** sekaligus `School` + `Coach` profile; sekolah yang sudah ada (nama sama) dipakai ulang | Tanpa tautan sekolah, dashboard coach kosong. Pendaftaran tim/peserta tetap dilakukan panitia/coach setelah verifikasi. |
| A21 | Peran **Publik** punya dashboard sendiri (`/publik/dasbor`) di layout RoboRace, bukan halaman Breeze lama | Menyatukan desain 8 aplikasi front-end; halaman ini jadi tujuan default akun tanpa peran kompetisi. |
| A22 | **Menu akun** bersama (`<details>` tanpa JS) dimuat di 6 layout peran lewat entry Vite terpisah `account.css` | Satu komponen untuk Dasbor/Panel panitia/Profil/Keluar; stylesheet terpisah agar tidak bentrok dengan CSS tiap role. |
| A23 | Coach mendaftarkan tim + peserta sendiri (satu transaksi: `Team` + `Participant` + `Registration` draft) | Inti Fase 3; ukuran tim divalidasi terhadap `min/max_team_members`, NISN dicek lewat blind index, tim hanya bisa diedit selama `Draft`/`Rejected`. |
| A24 | Event Admin menugaskan operator/juri lewat `/event-admin/staff` (bukan hanya Filament) | Penugasan menentukan arena yang bisa dikontrol/dinilai; role penugasan `operator` dipetakan ke peran platform `arena_operator`. |
| A25 | Pengaturan `require_email_verification` benar-benar ditegakkan middleware `verified.setting` | Sebelumnya hanya tersimpan. Baris setting yang belum ada dianggap "belum dikonfigurasi" (permissive) agar instalasi baru tetap bisa dipakai; akun demo di-seed terverifikasi. |
| A26 | Penjadwalan: sesi bisa **diubah** (arena/waktu) dan **dibatalkan** selama masih `scheduled` dan belum punya skor | Operator butuh antrean yang stabil; slot heat yang kosong ikut dihapus. Slot unik per arena (bukan per kategori). |
| A27 | Super Admin dapat **mengubah peran** akun (satu peran aktif) dan promosi ke Coach membuat `School` + profil `Coach` bila belum ada | Tanpa ini, koreksi peran hanya bisa lewat DB. Akun sendiri tidak bisa diubah/dinonaktifkan. |
| A28 | Event Admin hanya dapat mengubah status kategori sampai **Semua Run Selesai**; `Published` khusus Chief Judge | Menjaga pemisahan tugas: hasil resmi hanya terbit setelah pengesahan skor. |
| A29 | Waktu dikirim lewat **HTTP + kunci API**; kunci per **tim** disimpan di tabel `devices` (hash SHA-256) | Server berjalan di balik Cloudflare Tunnel/CGNAT, sehingga broker TCP (port 1883) tidak bisa dijangkau dari jaringan robot. HTTP lewat 443 sudah terbuka, firmware `HTTPClient` bawaan ESP32 cukup, dan tidak ada plugin/broker yang perlu dirawat. MQTT dihapus total, bukan disimpan sebagai fallback, agar hanya ada satu jalur data. SHA-256 dipakai (bukan bcrypt) karena bcrypt menambah ratusan milidetik per permintaan. |
| A30 | Waktu dikirim sebagai **milidetik sejak start** (monoton), bukan timestamp jam dinding | Menghindari hasil rusak akibat jam perangkat tidak sinkron dengan server. Bacaan pertama menang; lap di-upsert per `lap_no` (idempotent). |
| A31 | Kategori punya **mode penilaian** `jury`/`time` (`categories.scoring_mode`) | User memutuskan waktu arena bisa jadi pemecah seri *dan* nilai akhir pada sebagian lomba. Mode `time` memakai `official_time_ms` tercepat; mode `jury` tetap memakai skor juri. |
| A32 | Satu run menghasilkan **satu skor** yang dihitung server dari pencapaian `accepted`; `aggregation.judges` dihapus, `aggregation.attempt` tetap (best/total/average) | Model voting menggantikan agregasi per-juri. Nilai run = total skor tunggal itu; override Chief disimpan di `override_total` dan dipakai saat publikasi. |
| A33 | Tie-break memakai `rulebook.tie_break_order` (default `primary_achievement > penalty > time > extra_run`) | Sebelumnya tersimpan tapi tidak pernah dipakai; seri ditentukan urutan acak DB. Fallback terakhir: nama tim, supaya urutan tidak berubah antar request. |
| A34 | Mode penilaian **terkunci setelah kategori dipublikasikan** | Mengubah mode setelah publikasi akan menulis ulang podium resmi; perubahan hanya lewat jalur koreksi resmi. |
| A35 | Kunci API Bearer dipetakan ke tepat satu **tim** lewat `devices.api_key_hash`; permintaan tanpa kunci valid ditolak `401` | Isolasi dijaga di middleware: tim berasal dari kunci, bukan payload, jadi robot tidak bisa menulis ke run tim lain. Pencabutan (`revoked_at`) berlaku pada permintaan berikutnya tanpa restart apa pun. Rate limit dihitung per perangkat, bukan per IP, karena beberapa robot bisa berbagi satu hotspot. |
| A36 | Waktu resmi hanya berlaku untuk run berstatus **`finished`** | Perangkat arena bisa saja menghentikan stopwatch pada run yang kemudian didiskualifikasi. Bacaan waktu pada run `dq`/`dnf`/`no_show` diabaikan: tidak masuk klasemen mode `time`, tidak dipakai tie-break, dan tidak dianggap hasil publik (`hasApprovedScores`). Run non-`finished` tidak memblokir publikasi karena statusnya sudah final tanpa waktu. |
| A37 | **Satu tim per jenjang per sekolah** | Ditegakkan di `TeamController::assertOneTeamPerCategory()` dan difilter di `availableCategories()`, sehingga kategori yang sudah terisi tidak muncul di form. Seeder demo ikut disesuaikan (1 tim per kategori untuk sekolah coach). Alasan: dua tim dari sekolah yang sama di kategori yang sama akan saling bertanding dan menggandakan waktu arena sekolah itu. |
| A38 | Foto profil disimpan di disk `public` (`storage/app/public/avatars`) dan disajikan lewat symlink `public/storage` | Berkas avatar harus bisa ditampilkan tanpa otorisasi (dipakai di menu akun semua halaman), berbeda dengan bukti juri yang tetap di disk privat. `php artisan storage:link` dijalankan saat setup. |
| A39 | Kontak penyelenggara di footer dibaca dari `config('nanorobotic.organizer')` | Bisa dioverride per deployment lewat env `ORGANIZER_*` tanpa mengubah Blade. |

| A40 | Run yang sudah **selesai** hanya menerima pengulangan persis dari data yang tersimpan | Mencegah replay buffer perangkat membuka kembali hasil resmi yang mungkin sudah dipublikasikan. Perangkat mengirim semua `events` sebelum `finish`, jadi buffer yang tersisa setelah finish hanya berisi data yang sudah diterima. |
| A41 | Operator tidak bisa memulai run kedua di arena yang masih punya run `running` | Dua run berjalan membuat "run aktif" ambigu untuk perangkat. Operator harus menyelesaikan run pertama dulu; server menolak dengan pesan yang menyebut tim yang masih berjalan. |
| A42 | Kunci API dimiliki **tim**, bukan arena; satu kunci per tim (24 tim demo = 24 kunci) | Pengirim data adalah robot milik tim: ia membawa WiFi sendiri, membaca warna, dan memegang stopwatch misi. Arena baru diketahui setelah drawing heat, sehingga kunci per arena tidak bisa ditanam permanen dan bisa dipakai mengirim `finish` untuk tim mana pun di arena itu. Satu tim boleh membawa beberapa robot; label `device` membedakannya dan menjadi bagian kunci idempotensi. |
| A43 | Waktu dari robot adalah **usulan**; `official_time_ms` hanya ditulis setelah operator menekan *Sahkan waktu* (boleh dikoreksi) | Kunci ada di tangan tim, jadi robot tidak boleh menjadi penentu akhir podium pada kategori mode waktu. `runs.timing_confirmed_at`/`timing_confirmed_by` menandai pengesahan; `timing_source` bernilai `device` bila angka robot dipakai apa adanya dan `operator` bila dikoreksi. Publikasi mode waktu diblokir sampai semua run selesai dikonfirmasi. |
| A44 | `start` hanya diterima bila run berstatus `ready` atau `running` | Mencegah tim memulai stopwatch untuk run yang belum dipanggil. Sinyal yang ditolak dijawab `409` dan disimpan di buffer robot; karena `started_ms` relatif terhadap `t0` robot, start yang tiba terlambat tidak menggeser hasil. |
| A45 | Penanda start misi tidak memakai warna; stop misi memakai pad hijau (`COL_GREEN` → `finishRun()`) | Tujuh warna kalibrasi sudah terpakai semua (checkpoint, bonus, penalti, gripper, finish), sehingga menambah warna start berarti mengukur ulang `KAL[]` + `g_colLim`. Start sudah deterministik lewat `START_DELAY_MS`, jadi cukup `t0 = millis()`; stop memakai timestamp sampel pertama kandidat hijau agar error turun dari ~40 ms menjadi ~3 ms. |
| A46 | Dedupe `device_seq` memakai kunci `run_id + device_id + device_seq` | Satu kunci tim bisa dipakai dua robot, masing-masing dengan penghitung urut sendiri. Tanpa `device_id` pada kunci unik, robot kedua akan dianggap pengulangan dan kejadiannya hilang. |
| A47 | Sketch uji SLTA adalah file terpisah (`kode_robot/EduRover_SLTA_Test/`), bukan perubahan firmware lomba | Firmware lomba sudah dipakai di arena dan punya `finishRun()` yang berakhir `while(true)`. Mengubahnya untuk menambah transport berarti risiko regresi pada misi yang sedang berjalan. Sketch uji memuat blok `hub*()` yang sama, jadi perilaku transport yang diuji identik dengan yang nanti ditempel ke misi. |
| A48 | Seeder pemetaan SLTA (`SltaTelemetrySeeder`) hanya untuk data demo, dipisah dari `DatabaseSeeder` | `migrate:fresh --seed` harus tetap menghasilkan data contoh yang netral. Pemetaan kejadian→objek skor adalah keputusan aturan lomba, jadi dijalankan eksplisit oleh penguji dan di event sungguhan diatur lewat panel (Atribut Telemetri + Objek Skor). |

## Sudah diselesaikan (sebelumnya terbuka)

- **Ambang Publish** (butir 4 lama): prasyarat pemblokiran sudah final — semua run *settled* + semua skor `Approved` + setiap run selesai punya skor. Ditampilkan sebagai daftar alasan di halaman publikasi.
- **Evidence vault**: unggah multi-berkas oleh juri, disimpan di disk privat, disajikan lewat rute ber-otorisasi (`/bukti/{uuid}`) untuk staf arena, coach terkait, dan pengunggah.
- **Laporan insiden**: operator mencatat & memperbarui insiden pada arena yang ditugaskan.
- **Export CSV**: klasemen (published-only) & rekap partisipasi, UTF-8 BOM.
- **Realtime**: Reverb + laravel-echo/pusher-js; event `RunStatusChanged` & `StandingsUpdated`.

## Butuh keputusan pengguna (belum ditebak)

1. **2FA** untuk Super Admin/Event Admin — belum diimplementasikan. Fortify diperlukan bila wajib. (Fase 2/7)
2. **Provider S3** — config `filesystems` sudah S3-ready via env, belum ada bucket nyata. (Fase 5)
3. **Mekanisme consent orang tua** (unggah scan vs checkbox digital) — model sudah punya `consent_parent` + `consent_media` + `consent_at`, alur detail di Fase 3.
4. **UAT & load test** (Fase 7) masih manual — belum ada skrip otomatis.
