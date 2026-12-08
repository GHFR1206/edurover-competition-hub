@extends('layouts.roborace-coach')

@section('title', 'Tim Saya')

@php($page = 'team')

@section('content')
<section class="hero hero-schedule">
    <div class="content-width">
        <div class="event-row">
            <span class="live-chip">● LANGSUNG · {{ now()->translatedFormat('d M Y') }}</span>
            <span class="series-chip">Seri Pilot</span>
        </div>
        <div class="hero-row">
            <div>
                <h1>Tim saya</h1>
                <p>Semua tim sekolah Anda beserta statusnya.</p>
            </div>
            <img class="hero-mascot schedule-mascot" src="{{ asset('assets/17d7a.png') }}" alt="">
        </div>
    </div>
</section>

<main class="content-zone">
    <div class="content-width page-stack">
        <section class="card reveal">
            <span class="eyebrow">DAFTAR TIM · {{ $teams->count() }} TIM</span>
            <h2>Data tim</h2>
            <div class="data-list">
                @forelse ($teams as $team)
                    <div class="data-row">
                        <div>
                            <strong>{{ $team->name }}</strong>
                            <span>{{ $team->category?->level->publicLabel() }} · {{ $team->school?->name }} · {{ $team->runs->count() }} run</span>
                        </div>
                        <span class="status-badge {{ $team->status->value === 'verified' ? 'success' : 'warning' }}">{{ $team->status->label() }}</span>
                        <a class="button secondary" href="{{ route('coach.teams.show', $team) }}">Detail</a>
                    </div>
                @empty
                    <p>Belum ada tim. Daftarkan tim pertama sekolah Anda untuk mulai bertanding.</p>
                @endforelse
            </div>

            <div class="actions">
                @if ($canRegister)
                    <a class="button primary" href="{{ route('coach.teams.create') }}">+ Daftarkan tim</a>
                    <span class="caption">{{ $availableCount }} kategori masih terbuka untuk sekolah Anda.</span>
                @else
                    <span class="caption">
                        Semua kategori yang terbuka sudah memiliki tim dari sekolah Anda, atau pendaftaran belum dibuka.
                        Satu sekolah hanya boleh mendaftarkan satu tim per jenjang.
                    </span>
                @endif
            </div>
        </section>
    </div>
</main>
@endsection
