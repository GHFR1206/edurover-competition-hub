@extends('layouts.roborace-juri')

@section('title', 'Arena Saya')

@php
    $page = 'remote';
@endphp

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● LANGSUNG · {{ now()->translatedFormat('d M Y') }}</span>
                <b>Seri Pilot</b>
            </div>
            <h1>Pilih arena Anda.</h1>
            <p>
                {{ auth()->user()->name }} · Pencapaian dikelompokkan per arena yang ditugaskan
                kepada Anda, lalu per tim di dalam arena.
            </p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>

    <main class="page-content remote-content">
        <section class="card achievement-card">
            <code>ARENA ANDA · {{ $arenas->count() }} ARENA</code>
            <h2>Arena yang ditugaskan</h2>
            <p class="muted">
                Pilih arena untuk melihat daftar tim, lalu pilih tim untuk memberi suara pada
                pencapaian robotnya.
            </p>

            <div class="checkpoints">
                @forelse ($arenas as $arena)
                    @php($s = $summaries[$arena->id])
                    <article class="checkpoint">
                        <div>
                            <h3>{{ $arena->name }}</h3>
                            <span>
                                {{ $arena->location ? $arena->location.' · ' : '' }}
                                {{ $s['teams'] }} tim · {{ $s['runs'] }} run
                                @if ($s['live'] > 0)
                                    · <strong>{{ $s['live'] }} sedang berjalan</strong>
                                @endif
                            </span>
                        </div>
                        <em class="{{ $s['open'] > 0 ? 'warning' : 'success' }}">
                            {{ $s['open'] > 0 ? $s['open'].' menunggu suara' : '✓ Tidak ada antrean' }}
                        </em>
                        <div class="progress"><i style="width:{{ $s['open'] > 0 ? 100 : 0 }}%"></i></div>
                        <a class="chip active" href="{{ route('judge.achievements.arena', $arena) }}">
                            Buka arena &amp; daftar tim
                        </a>
                    </article>
                @empty
                    <article class="checkpoint">
                        <div>
                            <h3>Belum ada arena</h3>
                            <span>Anda belum ditugaskan ke arena mana pun. Hubungi Event Admin.</span>
                        </div>
                        <em class="neutral">Kosong</em>
                    </article>
                @endforelse
            </div>
        </section>

        <div class="yellow-note">
            Mayoritas suara juri aktif langsung menetapkan hasil. Bila suara habis tanpa mayoritas,
            pencapaian menjadi <strong>Seri</strong> dan Chief Judge yang memutuskan.
        </div>
    </main>
</div>
@endsection
