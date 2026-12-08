<?php

namespace App\Support;

use App\Enums\Level;

/**
 * Single source of truth for the public competition copy: the competition
 * description, the per-level guide, the FAQ and the event logistics.
 *
 * Keeping it in one place means the landing page, the event page, the
 * guidebook and the FAQ never drift apart, and the committee can edit the
 * wording without touching four Blade files.
 */
class CompetitionGuide
{
    /** One-line identity of the competition. */
    public const NAME = 'EduRover';

    public const TAGLINE = 'Dari ruang kelas ke garis finis.';

    public const ORGANIZER = 'NanoRobotic Indonesia';

    /**
     * What the competition is, who runs it and what is being contested.
     *
     * @return array<int, array{title:string, body:string}>
     */
    public static function about(): array
    {
        return [
            [
                'title' => 'Apa itu EduRover?',
                'body' => 'EduRover adalah kompetisi robotika antar sekolah untuk jenjang SD, SMP, dan SMA. '
                    .'Setiap tim merancang, merakit, dan memprogram robot untuk menyelesaikan misi di arena, '
                    .'lalu dinilai oleh juri berdasarkan pencapaian misi, ketepatan waktu, dan kerja sama tim.',
            ],
            [
                'title' => 'Siapa penyelenggaranya?',
                'body' => 'Kompetisi diselenggarakan oleh '.self::ORGANIZER.', bekerja sama dengan sekolah '
                    .'peserta dan dewan juri independen. Panitia bertanggung jawab atas verifikasi tim, '
                    .'penjadwalan arena, dan pengesahan hasil oleh Chief Judge.',
            ],
            [
                'title' => 'Jenis perlombaan',
                'body' => 'Ada tiga jenis perlombaan yang mewakili tiap jenjang: Color Delivery Adventure '
                    .'(SD) untuk robot pemindah warna, Smart Warehouse (SMP) untuk robot penata barang, dan '
                    .'Disaster Response (SMA) untuk robot penyelamat pada misi bencana.',
            ],
            [
                'title' => 'Bagaimana penilaiannya?',
                'body' => 'Sebagian kategori dinilai dari poin misi oleh juri, sebagian dari waktu tercepat di '
                    .'arena. Waktu resmi hanya dihitung untuk run yang benar-benar selesai, dan skor baru '
                    .'menjadi resmi setelah disahkan Chief Judge.',
            ],
        ];
    }

    /**
     * The three competition levels, each with its mission summary.
     *
     * @return array<int, array{level:string, name:string, persona:string, mission:string, focus:string}>
     */
    public static function levels(): array
    {
        return array_map(fn (Level $level) => [
            'level' => $level->publicLabel(),
            'name' => $level->challengeName(),
            'persona' => $level->persona(),
            'mission' => match ($level) {
                Level::Sd => 'Robot mengikuti garis, mengenali warna, dan mengantar kubus ke zona warna yang benar.',
                Level::Smp => 'Robot menyusun dan memindahkan barang ke rak penyimpanan sesuai urutan yang diminta.',
                Level::Sma => 'Robot menavigasi arena bencana, mengambil korban, dan menempatkannya di zona aman.',
            },
            'focus' => match ($level) {
                Level::Sd => 'Sensor warna & gerak dasar',
                Level::Smp => 'Logika urutan & gripper',
                Level::Sma => 'Navigasi otonom & strategi',
            },
        ], Level::cases());
    }

    /**
     * The competition flow from sign-up to results.
     *
     * @return array<int, array{step:int, title:string, body:string}>
     */
    public static function steps(): array
    {
        return [
            ['step' => 1, 'title' => 'Daftar sekolah', 'body' => 'Buat akun coach dengan email sekolah. Satu sekolah boleh mendaftarkan satu tim per jenjang.'],
            ['step' => 2, 'title' => 'Lengkapi data tim', 'body' => 'Isi identitas tim dan anggota, lalu ajukan verifikasi kepada panitia.'],
            ['step' => 3, 'title' => 'Verifikasi panitia', 'body' => 'Panitia memeriksa data sekolah, anggota, dan persetujuan orang tua sebelum memberi akses arena.'],
            ['step' => 4, 'title' => 'Persiapan & jadwal', 'body' => 'Tim menerima jadwal arena. Siapkan robot, sensor, dan daya cadangan sebelum hari lomba.'],
            ['step' => 5, 'title' => 'Bertanding', 'body' => 'Tim tampil sesuai jadwal. Operator mencatat waktu, juri menilai pencapaian misi di arena.'],
            ['step' => 6, 'title' => 'Hasil resmi', 'body' => 'Chief Judge mengesahkan skor. Hasil resmi dan sertifikat terbit setelah publikasi kategori.'],
        ];
    }

    /**
     * Rules every participant must follow.
     *
     * @return array<int, string>
     */
    public static function rules(): array
    {
        return [
            'Satu sekolah hanya boleh mendaftarkan satu tim per jenjang (SD, SMP, atau SMA).',
            'Jumlah anggota mengikuti aturan kategori: 1–3 siswa per tim, dengan satu ketua.',
            'NISN setiap anggota harus unik dan belum terdaftar pada tim lain.',
            'Persetujuan orang tua/wali wajib dicatat sebelum tim diajukan untuk verifikasi.',
            'Robot harus dirakit dan diprogram oleh siswa; coach hanya mendampingi.',
            'Tim wajib hadir 15 menit sebelum jadwal arena. Keterlambatan dapat mengurangi kesempatan tampil.',
            'Keputusan juri dan Chief Judge bersifat final, kecuali melalui jalur banding resmi.',
        ];
    }

    /**
     * Event logistics shown on the event page.
     *
     * @return array<int, array{label:string, value:string}>
     */
    public static function logistics(): array
    {
        return [
            ['label' => 'Estimasi durasi lomba', 'value' => '1 hari, 08.00–16.00 WIB'],
            ['label' => 'Durasi per tim di arena', 'value' => '10–15 menit per percobaan'],
            ['label' => 'Jumlah percobaan', 'value' => 'Maksimal 2 percobaan per tim'],
            ['label' => 'Waktu persiapan robot', 'value' => '5 menit sebelum tampil'],
            ['label' => 'Pengumuman hasil', 'value' => 'Maksimal 30 menit setelah sesi terakhir'],
        ];
    }

    /**
     * Frequently asked questions.
     *
     * @return array<int, array{question:string, answer:string, category:string}>
     */
    public static function faq(): array
    {
        return [
            [
                'category' => 'Pendaftaran',
                'question' => 'Berapa banyak tim yang boleh didaftarkan satu sekolah?',
                'answer' => 'Satu sekolah boleh mendaftarkan maksimal satu tim di setiap jenjang (SD, SMP, SMA). '
                    .'Jadi total maksimal tiga tim per sekolah, satu per jenjang.',
            ],
            [
                'category' => 'Pendaftaran',
                'question' => 'Siapa yang boleh menjadi coach?',
                'answer' => 'Guru atau pendamping resmi sekolah. Akun coach dibuat lewat halaman Daftar Sekolah '
                    .'dan terhubung otomatis dengan profil sekolah.',
            ],
            [
                'category' => 'Pendaftaran',
                'question' => 'Berapa anggota minimal dan maksimal satu tim?',
                'answer' => 'Setiap kategori menetapkan 1–3 siswa per tim, dengan satu orang bertindak sebagai ketua. '
                    .'Jumlah pastinya tertera di halaman kategori saat mendaftar.',
            ],
            [
                'category' => 'Pendaftaran',
                'question' => 'Apakah satu siswa boleh ikut dua tim?',
                'answer' => 'Tidak. NISN setiap siswa harus unik dan tidak boleh terdaftar pada tim lain, '
                    .'bahkan di sekolah yang sama.',
            ],
            [
                'category' => 'Verifikasi',
                'question' => 'Berapa lama proses verifikasi tim?',
                'answer' => 'Panitia biasanya memeriksa dalam 1–2 hari kerja. Jika ada data yang kurang, '
                    .'panitia mengirim catatan revisi dan coach dapat memperbaiki lalu mengajukan ulang.',
            ],
            [
                'category' => 'Verifikasi',
                'question' => 'Apa bedanya "Ditolak" dan "Perlu Revisi"?',
                'answer' => '"Perlu Revisi" berarti tim masih bisa diperbaiki dan diajukan ulang. '
                    .'"Ditolak" menutup pengajuan tersebut; hubungi panitia bila ingin mendaftar ulang.',
            ],
            [
                'category' => 'Lomba',
                'question' => 'Apakah robot boleh dirakit di lokasi lomba?',
                'answer' => 'Boleh. Tim mendapat waktu persiapan singkat sebelum tampil, tetapi perakitan dan '
                    .'pemrograman utama sebaiknya sudah selesai sebelum hari lomba.',
            ],
            [
                'category' => 'Lomba',
                'question' => 'Bagaimana jika robot gagal di tengah lintasan?',
                'answer' => 'Tim dapat menggunakan percobaan kedua bila masih tersedia. Run yang gagal tetap dicatat '
                    .'sesuai aturan kategori, dan waktu hanya dihitung bila run benar-benar selesai.',
            ],
            [
                'category' => 'Penilaian',
                'question' => 'Kapan skor dianggap resmi?',
                'answer' => 'Skor menjadi resmi setelah disahkan Chief Judge dan kategori dipublikasikan. '
                    .'Sebelum itu, leaderboard menampilkan status "Sementara".',
            ],
            [
                'category' => 'Penilaian',
                'question' => 'Bagaimana jika terjadi seri?',
                'answer' => 'Seri dipecah berurutan lewat pencapaian utama, penalti, waktu tercepat, lalu '
                    .'percobaan tambahan sesuai rulebook kategori.',
            ],
            [
                'category' => 'Penilaian',
                'question' => 'Kapan leaderboard diperbarui?',
                'answer' => 'Leaderboard diperbarui setiap kali ada skor yang disahkan atau waktu arena tercatat. '
                    .'Waktu pembaruan terakhir tertera di halaman leaderboard.',
            ],
            [
                'category' => 'Hasil',
                'question' => 'Apakah peserta mendapat sertifikat?',
                'answer' => 'Ya. Sertifikat diterbitkan setelah hasil resmi dipublikasikan dan dapat diverifikasi '
                    .'keasliannya lewat tautan di halaman sertifikat.',
            ],
        ];
    }
}
