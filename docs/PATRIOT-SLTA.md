# Latihan SLTA di Patriot

Web dan API memakai https://patriot.ghfr.my.id. Connector Cloudflare pada host meneruskan hostname ke Apache di port loopback 8000. Apache meneruskan WebSocket di bawah `/app/` ke Reverb pada jaringan Docker.

## Menjalankan satu percobaan

1. Di panel operator, pilih tim **Simulator SLTA Patriot** pada arena **SIM-SLTA** dan siapkan satu run berstatus **Siap**. Salin UUID run.
2. Untuk simulasi dari laptop, jalankan `python3 scripts/slta-scenario.py UUID_RUN`. Masukkan bearer key tim ketika diminta. Simulator mengirim start, sampel baterai, tiga kejadian, satu lap dan finish. Setelah finish, siapkan attempt baru untuk percobaan berikutnya.
3. Untuk percobaan ESP32-S3, gunakan sketch `kode_robot/EduRover_SLTA_Test/EduRover_SLTA_Test.ino`. Isikan Wi-Fi dan kunci tim pada `hub_secrets.h` sesuai contoh di direktori sketch. Firmware memakai HTTPS port 443 dan perlu akses jaringan ke NTP. Buka Serial Monitor pada 115200 baud. Kirim `r` untuk memeriksa UUID dan izin start, lalu `a` untuk menjalankan simulasi dari board.
4. Di panel juri, periksa checkpoint, hazard terdeteksi, dan kembali ke base. Ketiganya menunggu pemungutan suara. Operator dapat memeriksa waktu sebelum mengonfirmasinya.

## Deploy ulang

Instalasi yang berjalan memakai Compose di `~/Project/edurover-competition-hub` pada homelab dengan port host 8000 dan 8081. Pertahankan file environment, konfigurasi port lokal dan volume MySQL ketika memperbarui kode. Jalankan build Vite dari lockfile, migrasi dengan `php artisan migrate --force`, lalu `php artisan optimize` dan restart worker queue serta Reverb. Jika Dockerfile berubah, build image sebelum membuat ulang service aplikasi.

Untuk instalasi baru, gabungkan `docker-compose.yml` dan `docker-compose.homelab.yml` dengan opsi `-f` pada Docker Compose. Siapkan APP_KEY, kredensial database dan Reverb unik di .env, dependensi Composer serta aset Vite. Set APP_HTTP_PORT=8000 dan REVERB_HTTP_PORT=8081 agar sesuai dengan port homelab. Untuk dataset contoh yang sudah memiliki objek SMA, `php artisan db:seed --class=SltaTelemetrySeeder --force` menghubungkan delapan atribut dengan objek skor. Pada database lomba yang sudah disesuaikan, kelola pemetaan lewat panel.

## Manuver merah EDUROVER V28.23

Kirim ke `POST /api/v1/device/events` dengan kunci tim. Setiap pertemuan memakai dua pesan dengan `device_seq` berbeda. ID pertemuan mengikuti nomor pesan awal, bukan nomor titik fisik arena.

```json
{"sensor":"color","value":"red","device":"rover","device_seq":4,"encounter_id":4,"action":"check"}
{"sensor":"color","value":"red","device":"rover","device_seq":5,"encounter_id":4,"action":"avoided"}
```

Untuk satu objek penalti merah, `check` dan `avoided` yang berpasangan bernilai nol. Hasil `violation` dan `review` serta `avoided` tanpa cek awal menunggu keputusan juri. Setujui hanya bila robot menerobos. Hasil pertama per run, perangkat dan pertemuan dipakai. Pengulangan hasil diabaikan. Jika komunikasi putus saat baru ada cek, periksa rekaman dan gunakan keputusan manual juri bila diperlukan.

Firmware lama tanpa kedua kolom tambahan tetap memakai aturan satu cek gratis per run. Pasang firmware baru sebelum menguji dua titik. ESP32-S3 memakai pulsa encoder tanpa arah. Firmware memperkirakan arah dari perintah motor. Maju pada kedua roda setidaknya 2 cm hingga warna netral menandai dugaan pelanggaran. Mundur rata-rata minimal 4,5 cm, menemukan simpang lalu mengunci garis setelah berbelok menandai penghindaran. Waktu habis 10 detik atau berhenti saat manuver memicu pemeriksaan. Verifikasi ambang dengan robot dan arena sebenarnya.

## Build firmware

Salin `EDUROVER/Arduino/EDUROVER_V28_23/secrets.h.example` menjadi `secrets.h` dan isi konfigurasi privat. Gunakan ESP32 Arduino core 3.3.12, pustaka Adafruit BusIO, MCP23017 dan TCS34725, serta profil di `sketch.yaml`. Untuk Mind+ jalankan ulang instalasi integrasi lewat `Sistem/setup.py` pada komputer Mind+ agar runtime baru digunakan. Gunakan proyek `EDUROVER-Auto-28.23.mpcode`. File BIN dan hasil kompilasi memuat kredensial dan harus tetap privat. Jalankan `python3 tests/firmware/red_motion.py` untuk simulasi klasifikasi tanpa perangkat.
