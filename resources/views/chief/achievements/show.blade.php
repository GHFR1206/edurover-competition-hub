@extends('layouts.roborace-chief')

@section('title', 'Putuskan Pencapaian')

@php
    $page = 'achievements';
@endphp

@section('hero')@endsection
@section('hero-title', $event->label ?? 'Kejadian robot')
@section('hero-subtitle', ($event->run?->team?->name ?? 'Tim') . ' · ' . ($event->run?->arena?->name ?? 'Arena') . ' · ' . $event->status->label())
@section('hero-mascot', 'd8b40.png')

@section('content')
<div class="actions">
    <a class="button" href="{{ route('chief.achievements.index') }}">← Kembali ke antrean</a>
    <span class="badge {{ $event->status->value === 'accepted' || $event->status->value === 'overridden' ? 'green' : ($event->status->value === 'rejected' ? 'red' : 'yellow') }}">
        {{ $event->status->label() }}
    </span>
    <span class="badge">{{ $event->source === 'manual' ? 'Manual' : 'Robot' }}</span>
</div>

<section class="card">
    <span class="eyebrow purple">KEJADIAN</span>
    <h2>{{ $event->label ?? 'Kejadian robot' }}</h2>
    <div class="stats">
        <div class="card">
            <span class="eyebrow">SENSOR</span>
            <b style="font-size:32px">{{ $event->sensor }}{{ $event->value ? '.'.$event->value : '' }}</b>
            <p>Nilai mentah dari robot</p>
        </div>
        <div class="card">
            <span class="eyebrow">OBJEK SKOR</span>
            <b style="font-size:24px">{{ $event->scoreObject?->name ?? 'Belum dipetakan' }}</b>
            <p>
                @if ($event->scoreObject)
                    {{ $event->scoreObject->code }} · {{ $event->scoreObject->points_per_unit }} poin
                    {{ $event->scoreObject->type->isPenalty() ? '(penalti)' : '' }}
                @else
                    Pilih target sebelum memutuskan
                @endif
            </p>
        </div>
        <div class="card">
            <span class="eyebrow">DITERIMA</span>
            <b style="font-size:24px">{{ $event->received_at?->translatedFormat('d M H:i') ?? '—' }}</b>
            <p>{{ $event->received_at?->diffForHumans() ?? '—' }} · urutan #{{ $event->sequence ?? '—' }}</p>
        </div>
    </div>
</section>

<section class="card">
    <span class="eyebrow purple">SUARA JURI</span>
    <h2>Rekap voting</h2>
    @php
        $approve = $event->votes->where('decision', 'approve')->count();
        $reject = $event->votes->where('decision', 'reject')->count();
    @endphp
    <p class="muted">{{ $approve }} setuju · {{ $reject }} tolak · {{ $event->votes->count() }} suara tercatat</p>
    <div class="rows">
        @forelse ($event->votes as $vote)
            <div class="data-row">
                <div>
                    <strong>{{ $vote->judge?->name ?? 'Juri' }}</strong>
                    <span>
                        {{ $vote->isApproval() ? '✓ Setuju' : '✕ Tolak' }} ·
                        {{ $vote->decided_at?->translatedFormat('d M Y, H:i') ?? '—' }} WIB
                        @if ($vote->notes) · {{ $vote->notes }} @endif
                    </span>
                </div>
                <span class="badge {{ $vote->isApproval() ? 'green' : 'red' }}">
                    {{ $vote->isApproval() ? 'Setuju' : 'Tolak' }}
                </span>
            </div>
        @empty
            <p class="muted">Belum ada suara juri.</p>
        @endforelse
    </div>
</section>

<section class="card">
    <span class="eyebrow purple">FOTO BUKTI</span>
    <h2>Bukti dari juri</h2>
    @if ($event->evidenceFiles->isEmpty())
        <p class="muted">Belum ada foto bukti yang diunggah.</p>
    @else
        <div class="evidence">
            @foreach ($event->evidenceFiles as $evidence)
                <a href="{{ route('evidence.show', $evidence) }}" target="_blank" rel="noopener">
                    {{ $evidence->original_name ?: 'Foto bukti' }}
                    · {{ $evidence->uploaded_by === auth()->id() ? 'Anda' : 'Juri' }}
                </a>
            @endforeach
        </div>
    @endif
</section>

@if ($event->status->isOpen())
    <div class="correction-grid">
        <section class="card decision-card">
            <span class="eyebrow purple">KEPUTUSAN CHIEF</span>
            <h2>Putuskan pencapaian</h2>
            <p class="muted">
                Terima menambahkan poin objek ke total run. Tolak menyimpan kejadian dengan 0 poin.
                Alasan wajib dan tersimpan di audit.
            </p>

            <form method="POST" action="{{ route('chief.achievements.decide', $event) }}">
                @csrf

                @if ($event->score_object_id === null)
                    <label for="decide-target">Target pencapaian *</label>
                    <select id="decide-target" name="score_object_id" required>
                        <option value="">— Pilih objek —</option>
                        @foreach ($targets as $target)
                            <option value="{{ $target->id }}" @selected(old('score_object_id') == $target->id)>
                                {{ $target->name }} · {{ $target->code }} ·
                                {{ $target->points_per_unit }} poin
                                {{ $target->type->isPenalty() ? '(penalti)' : '' }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <label for="decide-reason">Alasan keputusan *</label>
                <input id="decide-reason" type="text" name="reason" required minlength="10" maxlength="255"
                       value="{{ old('reason') }}"
                       placeholder="Dua juri melihat objek ungu terangkat; satu suara tidak terbaca">

                <div class="actions">
                    <button class="button primary" type="submit" name="decision" value="accepted">Terima pencapaian</button>
                    <button class="button danger" type="submit" name="decision" value="rejected">Tolak pencapaian</button>
                </div>
            </form>
        </section>

        <section class="card">
            <span class="eyebrow purple">RINGKASAN</span>
            <h2>Konteks run</h2>
            <div class="rows">
                <div class="data-row">
                    <div>
                        <strong>{{ $event->run?->team?->name }}</strong>
                        <span>{{ $event->run?->team?->school?->name }}</span>
                    </div>
                </div>
                <div class="data-row">
                    <div>
                        <strong>{{ $event->run?->category?->level->publicLabel() }} — {{ $event->run?->category?->name }}</strong>
                        <span>{{ $event->run?->arena?->name }} · {{ $event->run?->status->label() }}</span>
                    </div>
                </div>
                <div class="data-row">
                    <div>
                        <strong>Total sistem saat ini</strong>
                        <span>Dihitung dari pencapaian yang diterima</span>
                    </div>
                    <div class="score">{{ $event->run?->scores->first()?->total ?? 0 }}</div>
                </div>
            </div>
        </section>
    </div>
@else
    <section class="card">
        <span class="eyebrow purple">SUDAH FINAL</span>
        <h2>{{ $event->status->label() }}</h2>
        <p>
            Diputuskan oleh <strong>{{ $event->decidedBy?->name ?? 'sistem' }}</strong>
            pada {{ $event->decided_at?->translatedFormat('d M Y, H:i') ?? '—' }} WIB.
        </p>
        @if ($event->override_reason)
            <p class="muted">Alasan: {{ $event->override_reason }}</p>
        @endif
    </section>
@endif
@endsection
