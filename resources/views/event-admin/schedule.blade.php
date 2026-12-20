@extends('layouts.roborace-event-admin')

@section('title', 'Jadwal & Arena')
@php($page = 'schedule')
@section('hero-title', 'Semua punya giliran melesat.')
@section('hero-subtitle', 'Susun sesi tanpa bentrok dan jaga ritme setiap arena.')

@section('content')
@if (session('status'))
    <div class="notice">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="notice error">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

<section class="card">
    <form method="GET" action="{{ route('eventadmin.schedule.index') }}">
        <label class="field">Event
            <select name="event">
                @foreach ($events as $option)
                    <option value="{{ $option->id }}" @selected($option->is($event))>{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
        <button class="button">Tampilkan jadwal</button>
    </form>
    <h2>Tambah sesi</h2>
    <form method="POST" action="{{ route('eventadmin.schedule.store') }}">
        @csrf
            <input type="hidden" name="event" value="{{ $event?->id }}">
        <div class="form-grid two">
            <label class="field"><span>Tim</span>
                <select name="team_id" required>
                    <option value="">— Pilih tim —</option>
                    @foreach ($teams as $team)
                        <option value="{{ $team->id }}" @selected(old('team_id') == $team->id)>
                            {{ $team->name }} · {{ $team->category?->level->publicLabel() }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="field"><span>Arena</span>
                <select name="arena_id" required>
                    <option value="">— Pilih arena —</option>
                    @foreach ($arenas as $arena)
                        <option value="{{ $arena->id }}" @selected(old('arena_id') == $arena->id)>{{ $arena->name }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="form-grid three">
            <label class="field"><span>Waktu mulai</span>
                <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" required>
            </label>
            <label class="field"><span>Durasi slot (menit)</span>
                <input type="number" name="duration" value="{{ old('duration', 15) }}" min="1" max="120">
            </label>
        </div>
        <button type="submit" class="button yellow">Tambah sesi</button>
    </form>
</section>

<div class="chips">
    <a class="chip {{ ! $arenaFilter ? 'active' : '' }}" href="{{ route('eventadmin.schedule.index', ['event' => $event?->id]) }}">Semua arena</a>
    @foreach ($arenas as $arena)
        <a class="chip {{ $arenaFilter === $arena->id ? 'active' : '' }}" href="{{ route('eventadmin.schedule.index', ['event' => $event?->id, 'arena' => $arena->id]) }}">{{ $arena->name }}</a>
    @endforeach
</div>

<section class="card">
    <h2>Sesi terjadwal</h2>
    <div class="rows">
        @forelse ($runs as $run)
            <div class="row">
                <div class="row-copy">
                    <strong>{{ $run->scheduled_at?->translatedFormat('d M Y, H:i') }} WIB · {{ $run->team?->name }}</strong>
                    <span>{{ $run->arena?->name }} · {{ $run->category?->level->publicLabel() }} · {{ $run->team?->school?->name }}</span>
                </div>
                <div class="row-actions">
                    <span class="badge badge-{{ str_replace('_', '-', $run->status->value) }}">{{ $run->status->label() }}</span>
                    @if ($run->status === \App\Enums\RunStatus::Scheduled)
                        <form method="POST" action="{{ route('eventadmin.schedule.destroy', $run) }}"
                              onsubmit="return confirm('Batalkan sesi ini?')">
                            @csrf
            <input type="hidden" name="event" value="{{ $event?->id }}">
                            @method('DELETE')
                            <button class="chip" type="submit">Batalkan</button>
                        </form>
                    @endif
                </div>
                @if ($run->status === \App\Enums\RunStatus::Scheduled)
                    <details class="rr-inline-form rr-inline-panel">
                        <summary class="chip">Ubah jadwal</summary>
                        <form method="POST" action="{{ route('eventadmin.schedule.update', $run) }}">
                            @csrf
            <input type="hidden" name="event" value="{{ $event?->id }}">
                            @method('PATCH')
                            <label class="field"><span>Arena</span>
                                <select name="arena_id" required>
                                    @foreach ($arenas as $arena)
                                        <option value="{{ $arena->id }}" @selected($run->arena_id === $arena->id)>{{ $arena->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field"><span>Waktu mulai</span>
                                <input type="datetime-local" name="scheduled_at" required
                                       value="{{ $run->scheduled_at?->format('Y-m-d\TH:i') }}">
                            </label>
                            <label class="field"><span>Durasi (menit)</span>
                                <input type="number" name="duration" min="1" max="120"
                                       value="{{ $run->heatSlot ? max(1, (int) $run->heatSlot->starts_at->diffInMinutes($run->heatSlot->ends_at)) : 15 }}">
                            </label>
                            <button class="button yellow" type="submit">Simpan jadwal</button>
                        </form>
                    </details>
                @endif
            </div>
        @empty
            <p class="muted">Belum ada sesi terjadwal untuk event ini.</p>
        @endforelse
    </div>
</section>

<div class="notice warning">
    Jadwal tidak boleh bentrok per arena dan per tim. Sistem menolak sesi yang bertabrakan.
</div>
@endsection
