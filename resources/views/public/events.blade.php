@extends('layouts.roborace-public')

@section('title', 'RoboRace · Event')

@section('content')
<div class="app lavender-page">
    <x-roborace.header :page="$page" />

    <x-roborace.page-hero
        title="Arena untuk ide besarmu"
        description="Temukan tantangan yang pas untuk tim sekolahmu."
        mascot="dc500.png" />

    <main class="wide-main">
        @if ($event)
            <article class="card event-summary reveal">
                <span class="eyebrow">EVENT BERJALAN</span>
                <h2>{{ $event->name }}</h2>
                <p>{{ $event->description ?? 'Kompetisi robotika EduRover untuk jenjang SD, SMP, dan SMA.' }}</p>
                <div class="event-meta">
                    <div>
                        <small>Tanggal</small>
                        <strong>
                            {{ $event->starts_at?->translatedFormat('d M Y') ?? 'TBA' }}
                            @if ($event->ends_at && $event->ends_at->ne($event->starts_at))
                                – {{ $event->ends_at->translatedFormat('d M Y') }}
                            @endif
                        </strong>
                    </div>
                    <div>
                        <small>Lokasi</small>
                        <strong>{{ $event->venue ?? 'Akan diumumkan' }}</strong>
                    </div>
                    <div>
                        <small>Estimasi durasi</small>
                        <strong>{{ \App\Support\CompetitionGuide::logistics()[0]['value'] }}</strong>
                    </div>
                    <div>
                        <small>Penyelenggara</small>
                        <strong>{{ \App\Support\CompetitionGuide::ORGANIZER }}</strong>
                    </div>
                </div>
            </article>
        @endif

        <div class="event-grid">
            @forelse ($categories as $category)
                <article class="card reveal">
                    <small>{{ strtoupper($category->level->publicLabel()) }} · {{ strtoupper($category->persona ?? '') }}</small>
                    <h3>{{ $category->level->challengeName() }}</h3>
                    <span class="yellow-pill">{{ $category->status->label() }}</span>
                    <p>{{ $category->description }}</p>
                    <p class="muted">{{ $teamCounts->get($category->id, 0) }} tim terdaftar</p>
                    <a class="purple-btn" href="{{ route('public.schedule', ['level' => $category->level->value]) }}">Lihat jadwal</a>
                </article>
            @empty
                <article class="card reveal">
                    <h3>Belum ada event</h3>
                    <p class="muted">Panitia belum mempublikasikan event.</p>
                </article>
            @endforelse
        </div>

        <article class="card levels-card reveal">
            <h2>Tiga level. Tiga petualangan.</h2>
            @foreach ($categories as $category)
                <div class="level-line">
                    <div>
                        <strong>{{ $category->level->publicLabel() }} · {{ $category->level->challengeName() }}</strong>
                        <p>{{ $category->description }}</p>
                    </div>
                    <b>{{ $teamCounts->get($category->id, 0) }}</b>
                </div>
            @endforeach
        </article>

        <article class="card reveal event-logistics-card">
            <span class="eyebrow">DURASI &amp; PELAKSANAAN</span>
            <h2>Estimasi waktu perlombaan</h2>
            <div class="guide-logistics">
                @foreach (\App\Support\CompetitionGuide::logistics() as $row)
                    <div class="guide-logistics-row">
                        <span>{{ $row['label'] }}</span>
                        <strong>{{ $row['value'] }}</strong>
                    </div>
                @endforeach
            </div>
        </article>

        <article class="card reveal event-guide-card">
            <span class="eyebrow">PANDUAN PELAKSANAAN</span>
            <h2>Alur singkat hari lomba</h2>
            <ol class="guide-steps">
                @foreach (\App\Support\CompetitionGuide::steps() as $step)
                    <li>
                        <span class="guide-step-no">{{ $step['step'] }}</span>
                        <div>
                            <strong>{{ $step['title'] }}</strong>
                            <p>{{ $step['body'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="guide-cta">
                <a class="purple-btn" href="{{ route('public.guidebook') }}">Guidebook lengkap</a>
                <a class="outline-btn" href="{{ route('public.faq') }}">Lihat FAQ</a>
            </div>
        </article>

        <div class="mascot-note">
            <x-roborace.mascot src="17d7a.png" />
            Pilih level sesuai jenjang sekolah. Tim terverifikasi akan mendapat robot_code dan API key.
        </div>
    </main>

    <x-roborace.footer />
</div>
@endsection
