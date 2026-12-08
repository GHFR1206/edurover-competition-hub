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
            <p class="muted">Hanya run pada arena tempat Anda ditugaskan dan aktif yang muncul di sini.</p>
            <div class="checkpoints">
                @forelse ($runs as $run)
                    @php
                        $open = $run->achievementEvents
                            ->whereIn('status', [
                                \App\Enums\AchievementStatus::Unmapped,
                                \App\Enums\AchievementStatus::Pending,
                                \App\Enums\AchievementStatus::Tied,
                            ])
                            ->count();
                    @endphp
                    <article class="checkpoint">
                        <div>
                            <h3>{{ $run->team?->name }} · {{ $run->arena?->name }}</h3>
                            <span>
                                {{ $run->team?->school?->name }} ·
                                {{ $run->category?->level->publicLabel() }} ·
                                Status run: {{ $run->status->label() }}
                            </span>
                        </div>
                        <em class="{{ $open > 0 ? 'warning' : 'success' }}">
                            {{ $open > 0 ? $open.' menunggu suara' : '✓ Tidak ada antrean' }}
                        </em>
                        <div class="progress"><i style="width:{{ $open > 0 ? 100 : 0 }}%"></i></div>
                        <a class="chip active" href="{{ route('judge.achievements.index') }}">
                            Buka antrean pencapaian
                        </a>
                    </article>
                @empty
                    <article class="checkpoint">
                        <div>
                            <h3>Belum ada run</h3>
                            <span>Belum ada run di arena Anda saat ini.</span>
                        </div>
                        <em class="neutral">Kosong</em>
                    </article>
                @endforelse
            </div>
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
