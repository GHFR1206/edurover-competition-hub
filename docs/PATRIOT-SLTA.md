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

## Cek merah EDUROVER V28.23

Firmware Arduino dan Mind+ mengirim `EVT_RED_CHECK` dan `EVT_PENALTY` sebagai `color/red` tanpa penanda manuver. Jika merah dipetakan ke satu objek penalti, web mencatat merah pertama yang diterima per run sebagai `red_check` dengan 0 poin dan tanpa voting. Pengiriman ulang dengan identitas perangkat dan `device_seq` yang sama diabaikan. Merah berikutnya perlu persetujuan juri sebelum mengurangi skor. Untuk mulai dari nol, buat run baru. Memulai ulang robot pada run yang sama tidak memberi kesempatan tambahan.
