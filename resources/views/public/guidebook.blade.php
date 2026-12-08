@extends('layouts.roborace-public')

@section('title', 'RoboRace · Guidebook')

@section('content')
<div class="app lavender-page guidebook-page">
    <x-roborace.header :page="$page" />

    <x-roborace.page-hero
        title="Guidebook kompetisi"
        description="Semua yang perlu kamu tahu sebelum robotmu melesat di arena EduRover."
        mascot="dc500.png" />

    <main class="wide-main">
        <nav class="guide-toc reveal" aria-label="Daftar isi guidebook">
            <a href="#tentang">Tentang lomba</a>
            <a href="#jenis">Jenis perlombaan</a>
            <a href="#alur">Alur kompetisi</a>
            <a href="#aturan">Aturan</a>
            <a href="#jadwal">Durasi &amp; jadwal</a>
            <a href="#penilaian">Penilaian</a>
        </nav>

        <section id="tentang" class="card reveal guide-section">
            <span class="eyebrow">TENTANG KOMPETISI</span>
            <h2>Kenali EduRover</h2>
            <p class="lead">{{ \App\Support\CompetitionGuide::TAGLINE }}</p>
            <div class="guide-about">
                @foreach ($about as $item)
                    <div class="guide-about-item">
                        <h3>{{ $item['title'] }}</h3>
                        <p>{{ $item['body'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section id="jenis" class="card reveal guide-section">
            <span class="eyebrow">JENIS PERLOMBAAN</span>
            <h2>Tiga jenjang, tiga misi</h2>
            <div class="guide-levels">
                @foreach ($levels as $level)
                    <article class="guide-level">
                        <span class="yellow-pill">{{ $level['level'] }} · {{ $level['persona'] }}</span>
                        <h3>{{ $level['name'] }}</h3>
                        <p>{{ $level['mission'] }}</p>
                        <small>Fokus: {{ $level['focus'] }}</small>
                    </article>
                @endforeach
            </div>
            <figure class="guide-figure">
                <img src="{{ asset('assets/doc-arena.svg') }}" alt="Ilustrasi arena kompetisi dengan lintasan dan robot" loading="lazy">
                <figcaption>Arena EduRover: lintasan berkelok dengan checkpoint dan area start–finish.</figcaption>
            </figure>
        </section>

        <section id="alur" class="card reveal guide-section">
            <span class="eyebrow">ALUR KOMPETISI</span>
            <h2>Dari pendaftaran sampai podium</h2>
            <ol class="guide-steps">
                @foreach ($steps as $step)
                    <li>
                        <span class="guide-step-no">{{ $step['step'] }}</span>
                        <div>
                            <strong>{{ $step['title'] }}</strong>
                            <p>{{ $step['body'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <section id="aturan" class="card reveal guide-section">
            <span class="eyebrow">ATURAN WAJIB</span>
            <h2>Yang harus dipatuhi setiap tim</h2>
            <ul class="guide-rules">
                @foreach ($rules as $rule)
                    <li>{{ $rule }}</li>
                @endforeach
            </ul>
            <div class="mascot-note">
                <x-roborace.mascot src="17d7a.png" />
                Aturan teknis per kategori (ukuran robot, sensor, dan misi) dijelaskan di rulebook masing-masing kategori.
            </div>
        </section>

        <section id="jadwal" class="card reveal guide-section">
            <span class="eyebrow">DURASI &amp; JADWAL</span>
            <h2>Perkiraan waktu pelaksanaan</h2>
            <div class="guide-logistics">
                @foreach ($logistics as $row)
                    <div class="guide-logistics-row">
                        <span>{{ $row['label'] }}</span>
                        <strong>{{ $row['value'] }}</strong>
                    </div>
                @endforeach
            </div>
            <figure class="guide-figure">
                <img src="{{ asset('assets/doc-line-follower.svg') }}" alt="Ilustrasi lintasan line follower dengan robot dan checkpoint" loading="lazy">
                <figcaption>Lintasan line follower: robot mengikuti garis hitam melewati beberapa checkpoint.</figcaption>
            </figure>
        </section>

        <section id="penilaian" class="card reveal guide-section">
            <span class="eyebrow">PENILAIAN</span>
            <h2>Bagaimana pemenang ditentukan</h2>
            <p>
                Setiap kategori memakai salah satu dari dua mode penilaian. Mode <strong>poin</strong> menjumlahkan
                pencapaian misi dari juri. Mode <strong>waktu</strong> memakai waktu arena tercepat dari run yang
                selesai. Bila terjadi seri, panitia memakai urutan pemecah seri resmi: pencapaian utama, penalti,
                waktu, lalu percobaan tambahan.
            </p>
            <figure class="guide-figure">
                <img src="{{ asset('assets/doc-cube-mission.svg') }}" alt="Ilustrasi robot memindahkan kubus ke zona target" loading="lazy">
                <figcaption>Misi pemindahan cube: robot mengangkat kubus dan menempatkannya di zona target.</figcaption>
            </figure>
            <div class="guide-cta">
                <a class="purple-btn" href="{{ route('register') }}">Daftarkan timmu</a>
                <a class="outline-btn" href="{{ route('public.faq') }}">Baca FAQ</a>
            </div>
        </section>
    </main>

    <x-roborace.footer />
</div>
@endsection
