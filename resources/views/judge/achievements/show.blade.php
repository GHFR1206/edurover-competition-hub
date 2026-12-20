@extends('layouts.roborace-juri')

@section('title', 'Voting Pencapaian')

@php($page = 'remote')

@section('content')
<div class="page light">
    <header class="page-hero">
        <div>
            <div class="event-row">
                <span>● {{ $event->run?->arena?->name ?? 'ARENA' }}</span>
                <b>{{ $event->run?->category?->level->publicLabel() ?? 'Kategori' }}</b>
            </div>
            <h1>{{ $event->label ?? 'Kejadian robot' }}</h1>
            <p>
                {{ $event->run?->team?->name ?? 'Tim' }} ·
                {{ $event->run?->team?->school?->name }} ·
                Diterima {{ $event->received_at?->translatedFormat('d M Y, H:i') ?? '—' }}
            </p>
        </div>
        <img class="hero-mascot" src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    </header>

    <main class="page-content remote-content">
        <section class="card achievement-card">
            <div class="achievement-detail-head">
                <code>{{ strtoupper($event->status->label()) }}</code>
                <em class="achievement-status {{ $event->status->tone() }}">{{ $event->status->label() }}</em>
            </div>

            <div class="achievement-meta">
                <span>Sensor: {{ $event->sensor }}{{ $event->value ? '.'.$event->value : '' }}</span>
                @if ($event->sequence)
                    <span>Urutan #{{ $event->sequence }}</span>
                @endif
                @if ($event->occurred_ms !== null)
                    <span>Waktu: {{ \App\Services\StandingsService::formatMs($event->occurred_ms) }}</span>
                @endif
                <span>Juri aktif: {{ $activeJudges }} · Mayoritas {{ $quorum }}</span>
            </div>

            @if ($event->scoreObject)
                <div class="achievement-target">
                    <strong>{{ $event->scoreObject->name }}</strong>
                    <span>
                        {{ $event->scoreObject->code }} ·
                        {{ $event->scoreObject->type->label() }} ·
                        {{ $event->scoreObject->points_per_unit }} poin
                    </span>
                </div>
            @endif
        </section>

        {{-- Unmapped: the server refuses to guess, the judge picks the target. --}}
        @if ($event->status->value === 'unmapped')
            <section class="card achievement-card">
                <h2>Pilih target pencapaian</h2>
                <p class="muted">
                    Atribut ini dipakai lebih dari satu objek, atau belum dipetakan. Pilih target yang
                    sesuai dengan kejadian di arena, lalu lanjutkan voting.
                </p>

                @if ($candidates->isEmpty())
                    <div class="yellow-note">
                        Tidak ada objek skor yang cocok untuk atribut ini. Chief Judge perlu menambah
                        pencapaian secara manual atau memperbaiki konfigurasi challenge.
                    </div>
                @else
                    <form method="POST" action="{{ route('judge.achievements.target', $event) }}" class="achievement-form">
                        @csrf
                        <div class="target-options">
                            @foreach ($candidates as $candidate)
                                <label class="target-option">
                                    <input type="radio" name="score_object_id" value="{{ $candidate->id }}"
                                           @checked(old('score_object_id') == $candidate->id) required>
                                    <span>
                                        <strong>{{ $candidate->name }}</strong>
                                        <small>
                                            {{ $candidate->code }} · {{ $candidate->type->label() }} ·
                                            {{ $candidate->points_per_unit }} poin
                                        </small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="chip active">Tetapkan target</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        {{-- Evidence: one photo per judge per achievement. --}}
        <section class="card achievement-card">
            <h2>Foto bukti Anda</h2>
            <p class="muted">
                Foto wajib untuk <strong>menyetujui</strong> pencapaian. Untuk menolak, foto opsional.
                Setiap juri mengunggah satu foto; foto juri lain tidak ditampilkan ke coach.
            </p>

            @if ($myEvidence)
                <div class="evidence-current">
                    <a href="{{ route('evidence.show', $myEvidence) }}" target="_blank" rel="noopener">
                        <img src="{{ route('evidence.show', $myEvidence) }}" alt="Foto bukti Anda">
                    </a>
                    <span>Foto Anda tersimpan. Unggah ulang untuk menggantinya.</span>
                </div>
            @endif

            <form method="POST" action="{{ route('judge.achievements.upload', $event) }}"
                  enctype="multipart/form-data" class="evidence-block">
                @csrf
                <div class="file-field">
                    <span>FOTO BUKTI (JPG / PNG / WEBP, MAKS 10 MB)</span>
                    <input type="file" name="evidence_file" accept="image/jpeg,image/png,image/webp" required>
                </div>
                <div class="form-actions">
                    <button type="submit" class="chip">{{ $myEvidence ? 'Ganti foto' : 'Unggah foto' }}</button>
                </div>
            </form>

            @if ($event->evidenceFiles->isNotEmpty())
                <div class="evidence-list-wrap">
                    <span class="evidence-label">Foto juri lain</span>
                    <ul class="evidence-list">
                        @foreach ($event->evidenceFiles as $evidence)
                            <li>
                                <a href="{{ route('evidence.show', $evidence) }}" target="_blank" rel="noopener">
                                    {{ $evidence->original_name ?: 'Foto bukti' }}
                                </a>
                                <small>{{ $evidence->uploaded_by === auth()->id() ? 'Anda' : 'Juri lain' }}</small>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        {{-- Voting --}}
        <section class="card achievement-card">
            <h2>Suara Anda</h2>

            @if ($myVote)
                <div class="yellow-note">
                    Anda sudah memilih <strong>{{ $myVote->decision === 'approve' ? 'setuju' : 'tolak' }}</strong>
                    pada {{ $myVote->decided_at?->translatedFormat('d M Y, H:i') }}.
                    Suara masih bisa diubah selama pencapaian belum final.
                </div>
            @endif

            @if ($event->status->isOpen() && $event->score_object_id !== null)
                <form method="POST" action="{{ route('judge.achievements.vote', $event) }}" class="achievement-form">
                    @csrf
                    <label class="vote-note">
                        <span>Catatan (opsional)</span>
                        <input type="text" name="notes" maxlength="255" value="{{ old('notes', $myVote?->notes) }}"
                               placeholder="Mis. checkpoint terlewati sesuai urutan">
                    </label>

                    <div class="form-actions">
                        <button type="submit" name="decision" value="approve" class="chip active"
                                @disabled(! $myEvidence)>
                            ✓ Setujui
                        </button>
                        <button type="submit" name="decision" value="reject" class="chip">
                            ✕ Tolak
                        </button>
                    </div>

                    @if (! $myEvidence)
                        <p class="muted">Tombol setujui aktif setelah Anda mengunggah foto bukti.</p>
                    @endif
                </form>
            @elseif ($event->status->value === 'unmapped')
                <p class="muted">Tetapkan target terlebih dahulu sebelum memberikan suara.</p>
            @else
                <div class="yellow-note">
                    Pencapaian ini sudah final: <strong>{{ $event->status->label() }}</strong>.
                    @if ($event->override_reason)
                        Alasan Chief: {{ $event->override_reason }}
                    @endif
                </div>
            @endif
        </section>

        <div class="actions">
            @if ($event->run?->arena && $event->run?->team)
                <a class="chip" href="{{ route('judge.achievements.team', [$event->run->arena, $event->run->team]) }}">← Kembali ke antrean {{ $event->run->team->name }}</a>
                <a class="chip" href="{{ route('judge.achievements.arena', $event->run->arena) }}">Tim di {{ $event->run->arena->name }}</a>
            @else
                <a class="chip" href="{{ route('judge.achievements.index') }}">← Kembali ke antrean</a>
            @endif
        </div>
    </main>
</div>
@endsection
