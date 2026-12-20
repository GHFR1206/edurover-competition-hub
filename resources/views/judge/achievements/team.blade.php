@extends('layouts.roborace-juri')

@section('title', $team->name.' · '.$arena->name)

@php
    $page = 'remote';
@endphp

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● {{ $arena->name }}</span>
                <b>{{ $team->name }}</b>
            </div>
            <h1>{{ $team->name }}</h1>
            <p>
                {{ $team->school?->name }} · Konfirmasi setiap kejadian fisik yang dilaporkan robot tim ini.
                Foto bukti wajib sebelum menyetujui.
            </p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>

    <main class="page-content remote-content">
        <section class="card achievement-card">
            <a class="chip" href="{{ route('judge.achievements.arena', $arena) }}">← Tim di {{ $arena->name }}</a>
            <code>ANTREAN {{ strtoupper($team->name) }} · {{ $events->count() }} MENUNGGU</code>
            <h2>Perlu suara Anda</h2>
            <p class="muted">
                Kejadian baru otomatis muncul di sini. Halaman akan menyegarkan diri saat robot
                mengirim kejadian baru atau saat status berubah.
            </p>

            <div class="achievement-queue">
                @forelse ($events as $event)
                    @include('judge.achievements._event-card', ['event' => $event])
                @empty
                    <article class="achievement-card-item empty">
                        <h3>Belum ada pencapaian menunggu</h3>
                        <p class="muted">Kejadian baru dari robot tim ini akan muncul di sini secara otomatis.</p>
                    </article>
                @endforelse
            </div>
        </section>

        @if ($recent->isNotEmpty())
            <section class="card achievement-card">
                <code>RIWAYAT TERBARU · {{ strtoupper($team->name) }}</code>
                <h2>Sudah diputuskan</h2>
                <div class="achievement-queue">
                    @foreach ($recent as $event)
                        <article class="achievement-card-item status-{{ $event->status->tone() }}">
                            <header class="achievement-card-head">
                                <div>
                                    <h3>{{ $event->label ?? 'Kejadian robot' }}</h3>
                                    <span>Percobaan #{{ $event->run?->attempt_no }} · {{ $event->decided_at?->diffForHumans() }}</span>
                                </div>
                                <em class="achievement-status {{ $event->status->tone() }}">
                                    {{ $event->status->label() }}
                                </em>
                            </header>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="yellow-note">
            Mayoritas suara juri aktif langsung menetapkan hasil. Bila suara habis tanpa mayoritas,
            pencapaian menjadi <strong>Seri</strong> dan Chief Judge yang memutuskan.
        </div>
    </main>
</div>
@endsection
