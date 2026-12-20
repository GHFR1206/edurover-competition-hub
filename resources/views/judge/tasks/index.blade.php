@extends('layouts.roborace-juri')

@section('title', 'Daftar Run')

@php
    $page = 'tugas';
@endphp

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● LANGSUNG · {{ now()->translatedFormat('d M Y') }}</span>
                <b>Seri Pilot</b>
            </div>
            <h1>Pencapaian dari robot.</h1>
            <p>{{ auth()->user()->name }} · Run pada arena tempat Anda ditugaskan. Suara diberikan di antrean pencapaian.</p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>
    <main class="page-content remote-content">
        <section class="card achievement-card">
            <code>DAFTAR RUN · {{ $runs->count() }} RUN</code>
            <h2>Tugas Anda</h2>
            <p class="muted">Run dikelompokkan per arena, lalu per tim. Hanya arena tempat Anda ditugaskan dan aktif yang muncul di sini.</p>
            @forelse ($runs->groupBy('arena_id') as $arenaRuns)
                @php
                    $arena = $arenaRuns->first()->arena;
                @endphp
                <h3 style="margin:1.2rem 0 .4rem">
                    <a href="{{ route('judge.achievements.arena', $arena) }}">{{ $arena?->name }}</a>
                    <small class="muted">· {{ $arenaRuns->pluck('team_id')->unique()->count() }} tim</small>
                </h3>
                <div class="checkpoints">
                @foreach ($arenaRuns->groupBy('team_id') as $teamRuns)
                    @php
                        $team = $teamRuns->first()->team;
                        $open = $teamRuns->flatMap->achievementEvents
                            ->whereIn('status', [
                                \App\Enums\AchievementStatus::Unmapped,
                                \App\Enums\AchievementStatus::Pending,
                                \App\Enums\AchievementStatus::Tied,
                            ])
                            ->count();
                        $latest = $teamRuns->sortByDesc('attempt_no')->first();
                    @endphp
                    <article class="checkpoint">
                        <div>
                            <h3>{{ $team?->name }}</h3>
                            <span>
                                {{ $team?->school?->name }} ·
                                {{ $latest->category?->level?->publicLabel() }} ·
                                {{ $teamRuns->count() }} run · Status terakhir: {{ $latest->status->label() }}
                            </span>
                        </div>
                        <em class="{{ $open > 0 ? 'warning' : 'success' }}">
                            {{ $open > 0 ? $open.' menunggu suara' : '✓ Tidak ada antrean' }}
                        </em>
                        <div class="progress"><i style="width:{{ $open > 0 ? 100 : 0 }}%"></i></div>
                        @if ($arena && $team)
                            <a class="chip active" href="{{ route('judge.achievements.team', [$arena, $team]) }}">
                                Buka antrean tim
                            </a>
                        @endif
                    </article>
                @endforeach
                </div>
            @empty
                <div class="checkpoints">
                    <article class="checkpoint">
                        <div>
                            <h3>Belum ada run</h3>
                            <span>Belum ada run di arena Anda saat ini.</span>
                        </div>
                        <em class="neutral">Kosong</em>
                    </article>
                </div>
            @endforelse
        </section>

        <div class="yellow-note">
            Foto bukti wajib sebelum menyetujui pencapaian; menolak boleh tanpa foto.
            Poin baru masuk total sementara setelah mayoritas juri aktif sepakat.
        </div>

        <div class="mascot-message">
            <img src="{{ asset('assets/d8b40.png') }}" alt="">
            <b>Mayoritas bukan keputusan akhir. Seri tanpa mayoritas diputuskan Chief Judge.</b>
        </div>
    </main>
</div>
@endsection
