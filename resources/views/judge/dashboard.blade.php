@extends('layouts.roborace-juri')

@section('title', 'Suara Remote')

@php($page = 'remote')

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● LANGSUNG · {{ now()->translatedFormat('d M Y') }}</span>
                <b>Seri Pilot</b>
            </div>
            <h1>Satu suara, untuk lomba adil.</h1>
            <p>{{ auth()->user()->name }} · Siap menilai pencapaian robot di arena Anda.</p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>
    <main class="page-content remote-content">
        <section class="card achievement-card">
            <code>RINGKASAN TUGAS ANDA</code>
            <h2>Pencapaian dari robot</h2>
            <p class="muted">
                Robot mengirim kejadian fisik (warna checkpoint, garis, objek) dan server memetakannya
                ke objek skor. Tugas Anda: memeriksa bukti dan memberi suara setuju atau tolak.
            </p>
            <div class="checkpoints">
                <article class="checkpoint">
                    <div>
                        <h3>Menunggu Suara · {{ $pending }}</h3>
                        <span>Pencapaian di arena Anda yang belum diputuskan</span>
                    </div>
                    <em class="{{ $pending > 0 ? 'warning' : 'success' }}">{{ $pending > 0 ? 'Perlu dinilai' : '✓ Tuntas' }}</em>
                    <div class="progress"><i style="width:{{ $pending > 0 ? 100 : 0 }}%"></i></div>
                </article>
                <article class="checkpoint">
                    <div>
                        <h3>Run di Arena Anda · {{ $assigned }}</h3>
                        <span>Total run yang ditugaskan kepada Anda</span>
                    </div>
                    <em class="neutral">{{ $assigned }} run</em>
                    <div class="progress"><i style="width:100%"></i></div>
                </article>
                <article class="checkpoint">
                    <div>
                        <h3>Suara Tercatat · {{ $submitted }}</h3>
                        <span>Total suara yang sudah Anda berikan</span>
                    </div>
                    <em class="success">✓ Tercatat</em>
                    <div class="progress"><i style="width:100%"></i></div>
                </article>
            </div>
        </section>

        <div class="yellow-note">
            Foto bukti wajib sebelum menyetujui pencapaian; menolak boleh tanpa foto. Poin baru masuk
            total sementara setelah mayoritas juri aktif sepakat.
        </div>

        <section class="card vote-record">
            <h2>Mulai memberi suara</h2>
            <p>Buka antrean pencapaian untuk melihat kejadian terbaru dari robot di arena Anda.</p>
            <small>Setiap suara menyimpan pelaku, waktu, objek pencapaian, dan foto bukti untuk audit.</small>
            <a class="chip active" href="{{ route('judge.achievements.index') }}">Buka Antrean Pencapaian</a>
        </section>

        <div class="mascot-message">
            <img src="{{ asset('assets/d8b40.png') }}" alt="">
            <b>Mayoritas langsung menetapkan hasil. Seri tanpa mayoritas diputuskan Chief Judge.</b>
        </div>
    </main>
</div>
@endsection
