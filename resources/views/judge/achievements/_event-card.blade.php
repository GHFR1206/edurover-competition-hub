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
                Percobaan #{{ $event->run?->attempt_no ?? '—' }} ·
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
