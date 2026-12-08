@extends('layouts.roborace-coach')

@section('title', 'Hasil ' . $team->name)

@php($page = 'results')

@section('content')
<section class="hero hero-schedule">
    <div class="content-width">
        <div class="event-row">
            <span class="live-chip">● LANGSUNG · {{ now()->translatedFormat('d M Y') }}</span>
            <span class="series-chip">Seri Pilot</span>
        </div>
        <div class="hero-row">
            <div>
                <h1>Hasil {{ $team->name }}</h1>
                <p>{{ $team->school?->name }} · {{ $team->category?->level->publicLabel() }}</p>
            </div>
            <img class="hero-mascot schedule-mascot" src="{{ asset('assets/786e4.png') }}" alt="">
        </div>
    </div>
</section>

<main class="content-zone">
    <div class="content-width page-stack">
        @php($published = $team->category?->isPublished() ?? false)

        <div class="notice {{ $published ? 'success' : 'warning' }}">
            @if ($published)
                Kategori ini sudah <strong>dipublikasikan</strong>. Nilai di bawah adalah hasil resmi.
            @else
                Nilai di bawah bersifat <strong>sementara</strong> dan hanya terlihat oleh Anda.
                Papan peringkat publik baru tampil setelah Chief Judge mempublikasikan kategori ini.
            @endif
        </div>

        @if ($team->certificates->isNotEmpty())
            <section class="card reveal">
                <span class="eyebrow">SERTIFIKAT</span>
                <h2>Sertifikat tim</h2>
                <div class="data-list">
                    @foreach ($team->certificates as $certificate)
                        <div class="data-row">
                            <div>
                                <strong>{{ $certificate->type === 'achievement' ? ($certificate->award ?? 'Pencapaian') : 'Sertifikat Partisipasi' }}</strong>
                                <span>Diterbitkan {{ $certificate->issued_at?->translatedFormat('d M Y') }}</span>
                            </div>
                            <a class="button secondary" href="{{ route('certificates.show', $certificate) }}">Buka sertifikat</a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @forelse ($runs as $run)
            <section class="card reveal">
                <span class="eyebrow">{{ strtoupper($run->arena?->name ?? 'ARENA') }}</span>
                <h2>{{ $run->arena?->name ?? 'Run' }}</h2>
                <span class="status-badge purple">{{ $run->status->label() }}</span>

                @forelse ($run->scores as $score)
                    <div class="score-row">
                        <div>
                            <strong>Skor sementara</strong>
                            <span>
                                Total {{ $score->effectiveTotal() }}
                                (subtotal {{ $score->subtotal }} − penalti {{ $score->penalty_total }})
                                @if ($score->isOverridden())
                                    · ditetapkan Chief Judge
                                @endif
                            </span>
                        </div>
                        <div>
                            <b>{{ $score->effectiveTotal() }}</b>
                            <span class="status-badge {{ $published ? 'success' : 'warning' }}">
                                {{ $published ? 'Resmi' : 'Sementara' }}
                            </span>
                        </div>
                    </div>

                    @if ($score->isOverridden() && $score->override_reason)
                        <p class="muted">Catatan Chief Judge: {{ $score->override_reason }}</p>
                    @endif

                    @if ($score->lines->isNotEmpty())
                        <div class="data-list">
                            @foreach ($score->lines as $line)
                                <div class="data-row">
                                    <div>
                                        <strong>{{ $line->scoreObject?->name ?? 'Kriteria' }}</strong>
                                        <span>×{{ $line->quantity }}</span>
                                    </div>
                                    <span class="status-badge purple">{{ $line->computed_points }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @empty
                    <p class="muted">Belum ada pencapaian yang diterima pada run ini.</p>
                @endforelse
            </section>
        @empty
            <section class="card reveal"><p>Belum ada run.</p></section>
        @endforelse

        <div class="actions">
            <a class="button secondary" href="{{ route('coach.results.index') }}">← Kembali</a>
        </div>

        <div class="mascot-message">
            <img src="{{ asset('assets/e638f.png') }}" alt="">
            <strong>Bukan hanya medali. Setiap eksperimen, perbaikan, dan kerja sama tim adalah pencapaianmu.</strong>
        </div>
    </div>
</main>
@endsection
