@extends('layouts.roborace-juri')

@section('title', $arena->name)

@php
    $page = 'remote';
@endphp

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● {{ $arena->name }}</span>
                <b>{{ $teams->count() }} tim</b>
            </div>
            <h1>Tim di {{ $arena->name }}.</h1>
            <p>{{ auth()->user()->name }} · Pilih tim untuk melihat antrean pencapaian robotnya.</p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>

    <main class="page-content remote-content">
        <section class="card achievement-card">
            <a class="chip" href="{{ route('judge.achievements.index') }}">← Semua arena</a>
            <code>DAFTAR TIM · {{ $arena->name }}</code>
            <h2>Pilih tim</h2>

            <div class="checkpoints">
                @forelse ($teams as $row)
                    <article class="checkpoint">
                        <div>
                            <h3>{{ $row['team']?->name }}</h3>
                            <span>
                                {{ $row['team']?->school?->name }} ·
                                {{ $row['category']?->level?->publicLabel() }} ·
                                {{ $row['runs'] }} run · Terakhir: {{ $row['latest']->status->label() }}
                                (percobaan #{{ $row['latest']->attempt_no }})
                            </span>
                        </div>
                        <em class="{{ $row['open'] > 0 ? 'warning' : 'success' }}">
                            {{ $row['open'] > 0 ? $row['open'].' menunggu suara' : '✓ Tidak ada antrean' }}
                        </em>
                        <div class="progress"><i style="width:{{ $row['open'] > 0 ? 100 : 0 }}%"></i></div>
                        <a class="chip active" href="{{ route('judge.achievements.team', [$arena, $row['team']]) }}">
                            Buka antrean tim
                        </a>
                    </article>
                @empty
                    <article class="checkpoint">
                        <div>
                            <h3>Belum ada tim</h3>
                            <span>Belum ada run yang dijadwalkan di arena ini.</span>
                        </div>
                        <em class="neutral">Kosong</em>
                    </article>
                @endforelse
            </div>
        </section>
    </main>
</div>
@endsection
