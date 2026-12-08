@extends('layouts.roborace-juri')

@section('title', 'Antrean Pencapaian')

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
            <h1>Pencapaian dari robot.</h1>
            <p>
                {{ auth()->user()->name }} · Konfirmasi setiap kejadian fisik yang dilaporkan robot
                di arena Anda. Foto bukti wajib sebelum menyetujui.
            </p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>

    <main class="page-content remote-content">
        <section class="card achievement-card">
            <code>ANTREAN PENCAPAIAN · {{ $events->count() }} MENUNGGU</code>
            <h2>Perlu suara Anda</h2>
            <p class="muted">
                Kejadian baru otomatis muncul di sini. Halaman akan menyegarkan diri saat robot
                mengirim kejadian baru atau saat status berubah.
            </p>

            <div class="achievement-queue">
                @forelse ($events as $event)
                    @php
                        $approve = $event->votes->where('decision', 'approve')->count();
                        $reject = $event->votes->where('decision', 'reject')->count();
                        $mine = $event->votes->firstWhere('judge_id', auth()->id());
                        $isNew = $event->received_at && $event->received_at->gt(now()->subMinutes(2));
                    @endphp
                    <article class="achievement-card-item status-{{ $event->status->tone() }}">
                        <header class="achievement-card-head">
                            <div>
                                <h3>
                                    {{ $event->label ?? 'Kejadian robot' }}
                                    @if ($isNew)
                                        <span class="new-badge">BARU</span>
                                    @endif
                                </h3>
                                <span>
                                    {{ $event->run?->team?->name ?? 'Tim' }} ·
                                    {{ $event->run?->arena?->name ?? 'Arena' }} ·
                                    {{ $event->received_at?->diffForHumans() ?? '—' }}
                                </span>
                            </div>
                            <em class="achievement-status {{ $event->status->tone() }}">
                                {{ $event->status->label() }}
                            </em>
                        </header>

                        <div class="achievement-meta">
                            <span>Sensor: {{ $event->sensor }}{{ $event->value ? '.'.$event->value : '' }}</span>
                            @if ($event->sequence)
                                <span>Urutan #{{ $event->sequence }}</span>
                            @endif
                            <span>Objek: {{ $event->scoreObject?->name ?? 'belum dipetakan' }}</span>
                            @if ($event->scoreObject)
                                <span>{{ $event->scoreObject->points_per_unit }} poin</span>
                            @endif
                        </div>

                        <div class="vote-bar">
                            <span class="vote-count approve">{{ $approve }} setuju</span>
                            <span class="vote-count reject">{{ $reject }} tolak</span>
                            <span class="vote-count pending">Suara Anda: {{ $mine?->decision === 'approve' ? 'setuju' : ($mine?->decision === 'reject' ? 'tolak' : 'belum') }}</span>
                        </div>

                        <a class="chip active" href="{{ route('judge.achievements.show', $event) }}">
                            {{ $event->status->value === 'unmapped' ? 'Pilih target & beri suara' : 'Buka detail & voting' }}
                        </a>
                    </article>
                @empty
                    <article class="achievement-card-item empty">
                        <h3>Belum ada pencapaian menunggu</h3>
                        <p class="muted">Kejadian baru dari robot akan muncul di sini secara otomatis.</p>
                    </article>
                @endforelse
            </div>
        </section>

        @if ($recent->isNotEmpty())
            <section class="card achievement-card">
                <code>RIWAYAT TERBARU</code>
                <h2>Sudah diputuskan</h2>
                <div class="achievement-queue">
                    @foreach ($recent as $event)
                        <article class="achievement-card-item status-{{ $event->status->tone() }}">
                            <header class="achievement-card-head">
                                <div>
                                    <h3>{{ $event->label ?? 'Kejadian robot' }}</h3>
                                    <span>{{ $event->run?->team?->name }} · {{ $event->decided_at?->diffForHumans() }}</span>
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
