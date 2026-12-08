@extends('layouts.roborace-chief')

@section('title', 'Antrean Pencapaian')

@php
    $page = 'achievements';
@endphp

@section('hero')@endsection
@section('hero-title', 'Putuskan yang menggantung.')
@section('hero-subtitle', 'Pencapaian yang seri, belum dipetakan, atau belum diputuskan juri menunggu keputusan Anda. Setiap keputusan wajib beralasan.')
@section('hero-mascot', 'd8b40.png')

@section('content')
<div class="warning">
    <strong>Keputusan Chief Judge:</strong> alasan minimal 10 karakter, tersimpan di jejak audit.
    Anda juga dapat menambah pencapaian manual bila sensor tidak menangkap kejadian, dan menimpa total
    satu run tanpa menghapus nilai hitung sistem.
</div>

<div class="stats">
    <section class="card">
        <span class="eyebrow">BELUM DIPUTUSKAN</span>
        <b>{{ str_pad($open->count(), 2, '0', STR_PAD_LEFT) }}</b>
        <p>Pencapaian menunggu suara atau keputusan Anda</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
    <section class="card">
        <span class="eyebrow">SUDAH FINAL</span>
        <b>{{ str_pad($decided->count(), 2, '0', STR_PAD_LEFT) }}</b>
        <p>Keputusan terbaru pada event ini</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
    <section class="card">
        <span class="eyebrow">RUN DIPANTAU</span>
        <b>{{ str_pad($runs->count(), 2, '0', STR_PAD_LEFT) }}</b>
        <p>Run terbaru untuk override total</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
</div>

<section class="card">
    <span class="eyebrow purple">ANTREAN PENCAPAIAN</span>
    <h2>Perlu keputusan Anda</h2>
    <div class="rows">
        @forelse ($open as $event)
            @php
                $approve = $event->votes->where('decision', 'approve')->count();
                $reject = $event->votes->where('decision', 'reject')->count();
            @endphp
            <div class="data-row">
                <div>
                    <strong>
                        {{ $event->label ?? 'Kejadian robot' }}
                        <span class="badge {{ $event->status->value === 'tied' ? 'yellow' : '' }}">{{ $event->status->label() }}</span>
                    </strong>
                    <span>
                        {{ $event->run?->team?->name ?? 'Tim' }} ·
                        {{ $event->run?->arena?->name ?? 'Arena' }} ·
                        {{ $event->run?->category?->level->publicLabel() ?? 'Kategori' }} ·
                        {{ $approve }} setuju / {{ $reject }} tolak
                    </span>
                    <span>
                        Sensor {{ $event->sensor }}{{ $event->value ? '.'.$event->value : '' }}
                        · Objek: {{ $event->scoreObject?->name ?? 'belum dipetakan' }}
                        · Diterima {{ $event->received_at?->diffForHumans() ?? '—' }}
                    </span>
                </div>
                <a class="button primary" href="{{ route('chief.achievements.show', $event) }}">Putuskan</a>
            </div>
        @empty
            <p class="muted">Tidak ada pencapaian yang menunggu keputusan.</p>
        @endforelse
    </div>
</section>

<div class="correction-grid">
    <section class="card">
        <span class="eyebrow purple">TAMBAH MANUAL</span>
        <h2>Sensor melewatkan kejadian</h2>
        <p class="muted">
            Gunakan bila robot sebenarnya menyelesaikan pencapaian tetapi tidak mengirim kejadian.
            Pencapaian langsung diterima dan total run dihitung ulang.
        </p>

        @if ($runs->isEmpty())
            <p class="muted">Belum ada run pada event ini.</p>
        @else
            <form method="POST" action="{{ route('chief.achievements.manual') }}">
                @csrf
                <label for="manual-run">Run</label>
                <select id="manual-run" name="run_id" required>
                    @foreach ($runs as $run)
                        <option value="{{ $run->id }}">
                            {{ $run->team?->name }} · {{ $run->arena?->name }} · {{ $run->category?->level->publicLabel() }}
                            · {{ $run->status->label() }}
                        </option>
                    @endforeach
                </select>

                <label for="manual-object">Objek skor</label>
                <select id="manual-object" name="score_object_id" required>
                    @foreach ($manualTargets as $categoryId => $objects)
                        <optgroup label="{{ $runs->firstWhere('category_id', $categoryId)?->category?->level->publicLabel() ?? 'Kategori' }}">
                            @foreach ($objects as $object)
                                <option value="{{ $object->id }}">
                                    {{ $object->name }} · {{ $object->code }} ·
                                    {{ $object->points_per_unit }} poin
                                    {{ $object->type->isPenalty() ? '(penalti)' : '' }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>

                <label for="manual-reason">Alasan *</label>
                <input id="manual-reason" type="text" name="reason" required minlength="10" maxlength="255"
                       placeholder="Sensor warna tidak mendeteksi objek ungu">

                <div class="actions">
                    <button class="button primary" type="submit">Tambah pencapaian</button>
                </div>
            </form>
        @endif
    </section>

    <section class="card">
        <span class="eyebrow purple">OVERRIDE TOTAL RUN</span>
        <h2>Timpa total satu run</h2>
        <p class="muted">
            Nilai hitung sistem tetap disimpan. Total override dipakai saat publikasi dan
            tercatat di audit bersama alasan.
        </p>

        @if ($runs->isEmpty())
            <p class="muted">Belum ada run pada event ini.</p>
        @else
            <form method="POST" action="{{ route('chief.runs.override') }}">
                @csrf
                <label for="override-run">Run</label>
                <select id="override-run" name="run_id" required>
                    @foreach ($runs as $run)
                        <option value="{{ $run->id }}">
                            {{ $run->team?->name }} · {{ $run->arena?->name }} ·
                            total sistem {{ $run->scores->first()?->total ?? 0 }}
                        </option>
                    @endforeach
                </select>

                <label for="override-total">Total override *</label>
                <input id="override-total" type="number" name="override_total" required
                       value="{{ $runs->first()?->scores->first()?->override_total ?? $runs->first()?->scores->first()?->total ?? 0 }}">

                <label for="override-reason">Alasan *</label>
                <input id="override-reason" type="text" name="reason" required minlength="10" maxlength="255"
                       placeholder="Penalti objek hilang belum terhitung">

                <div class="actions">
                    <button class="button yellow" type="submit">Simpan override</button>
                </div>
            </form>
        @endif
    </section>
</div>

<section class="card">
    <span class="eyebrow purple">LOG KEPUTUSAN</span>
    <h2>Pencapaian yang sudah final</h2>
    <div class="rows">
        @forelse ($decided as $event)
            <div class="data-row">
                <div>
                    <strong>
                        {{ $event->label ?? 'Kejadian robot' }}
                        <span class="badge {{ $event->status->value === 'accepted' || $event->status->value === 'overridden' ? 'green' : 'red' }}">
                            {{ $event->status->label() }}
                        </span>
                    </strong>
                    <span>
                        {{ $event->run?->team?->name ?? 'Tim' }} ·
                        {{ $event->scoreObject?->name ?? 'tanpa objek' }} ·
                        {{ $event->decided_at?->translatedFormat('d M Y, H:i') ?? '—' }} WIB
                    </span>
                    @if ($event->override_reason)
                        <span>Alasan: {{ $event->override_reason }}</span>
                    @endif
                </div>
                <a class="button" href="{{ route('chief.achievements.show', $event) }}">Detail</a>
            </div>
        @empty
            <p class="muted">Belum ada pencapaian yang diputuskan.</p>
        @endforelse
    </div>
</section>

<div class="mascot-note">
    <img src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    <strong>Penolakan tetap tercatat di log ini dengan 0 poin. Publikasi baru bisa dilakukan setelah tidak ada pencapaian menggantung.</strong>
</div>
@endsection
