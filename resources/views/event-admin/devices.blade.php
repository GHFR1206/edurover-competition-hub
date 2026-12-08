@extends('layouts.roborace-event-admin')

@section('title', 'Perangkat Arena')
@php $page = 'devices'; @endphp
@section('hero-title', 'Waktu resmi lewat MQTT.')
@section('hero-subtitle', 'Kelola kredensial perangkat arena dan pantau kapan terakhir terhubung ke broker.')
@section('hero-mascot', 'd8b40.png')

@section('content')
@if ($errors->any())
    <div class="notice warning">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

@if ($plainPassword)
    <section class="card token-once">
        <h2>Salin kredensial sekarang</h2>
        <p class="muted">
            Kredensial untuk <strong>{{ $plainArena }}</strong> hanya ditampilkan sekali.
            Simpan di perangkat ESP32; bila hilang, terbitkan kredensial baru (kredensial lama otomatis ditolak broker).
        </p>
        <div class="credential-grid">
            <div>
                <span class="credential-label">Host broker</span>
                <pre class="token-value"><code>{{ $brokerHost }}</code></pre>
            </div>
            <div>
                <span class="credential-label">Port</span>
                <pre class="token-value"><code>{{ $brokerPort }}</code></pre>
            </div>
            <div>
                <span class="credential-label">Username</span>
                <pre class="token-value"><code>{{ $plainUsername }}</code></pre>
            </div>
            <div>
                <span class="credential-label">Password</span>
                <pre class="token-value"><code>{{ $plainPassword }}</code></pre>
            </div>
        </div>
        <div class="actions">
            <button class="button primary" type="button" data-copy-credential>Salin kredensial</button>
            <span class="muted">Tempel ke <code>mqttClient.setCredentials()</code> pada sketch ESP32.</span>
        </div>
    </section>
@endif

<section class="card">
    <h2>Perangkat per arena</h2>
    <p class="muted">
        Setiap arena memakai satu kredensial MQTT. Broker menanyakan username dan password ke aplikasi,
        jadi kredensial yang dicabut langsung ditolak tanpa menyalakan ulang broker.
    </p>

    <div class="rows">
        @forelse ($arenas as $arena)
            @php($device = $arena->activeDevice)
            <div class="row">
                <div class="row-copy">
                    <strong>{{ $arena->name }} · {{ $arena->code ?: 'TANPA KODE' }}</strong>
                    <span>
                        @if ($device)
                            Username <code>{{ $device->username }}</code>
                            · Terbit {{ $device->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}
                        @else
                            Belum ada kredensial aktif
                        @endif
                    </span>
                    <span>
                        Status arena: {{ $arena->is_active ? 'Aktif' : 'Nonaktif' }}
                        @if ($device)
                            · Terakhir terhubung {{ $device->last_seen_at?->diffForHumans() ?? 'belum pernah' }}
                        @endif
                    </span>
                    <span>
                        Topik perangkat: <code>{{ $topicPrefix }}/{{ $arena->uuid }}/…</code>
                    </span>
                </div>
                <div class="row-actions">
                    <span class="badge {{ $device ? 'badge-aktif' : 'badge-selesai' }}">
                        {{ $device ? 'Kredensial aktif' : 'Tanpa kredensial' }}
                    </span>
                    <form method="POST" action="{{ route('eventadmin.devices.store', $arena) }}"
                          onsubmit="return confirm('{{ $device ? 'Terbitkan kredensial baru? Kredensial lama langsung ditolak.' : 'Terbitkan kredensial untuk arena ini?' }}')">
                        @csrf
                        <button class="button yellow" type="submit">{{ $device ? 'Putar kredensial' : 'Terbitkan kredensial' }}</button>
                    </form>
                    @if ($device)
                        <form method="POST" action="{{ route('eventadmin.devices.destroy', $arena) }}"
                              onsubmit="return confirm('Cabut kredensial arena ini? Perangkat tidak bisa mengirim waktu lagi.')">
                            @csrf
                            @method('DELETE')
                            <button class="chip" type="submit">Cabut</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="muted">Belum ada arena pada event ini. Tambahkan arena di menu Jadwal &amp; Arena.</p>
        @endforelse
    </div>
</section>

<section class="card">
    <h2>Cara perangkat mengirim waktu</h2>
    <p class="muted">
        Perangkat <strong>hanya memakai MQTT</strong>. Semua waktu dalam
        <strong>milidetik sejak start run</strong> (monoton), bukan jam dinding — jadi selisih jam
        perangkat dan server tidak merusak hasil. Pengiriman ulang aman: bacaan pertama yang disimpan,
        dan lap di-upsert berdasarkan nomor lap.
    </p>
    <p class="muted">
        Segmen <code>{arena}</code> adalah <strong>UUID arena</strong>, bukan kode arena: kode hanya unik
        di dalam satu event, sedangkan topik MQTT berlaku global. UUID tiap arena tertera pada barisnya
        di atas.
    </p>

    <h3>Topik</h3>
    <div class="topic-table">
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/start</code><span>Mulai stopwatch. Payload: <code>{"run":"UUID","started_ms":0}</code></span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/laps</code><span>Split lap. Payload: <code>{"laps":[{"lap_no":1,"lap_ms":18450}]}</code></span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/finish</code><span>Selesai. Payload: <code>{"finished_ms":55210}</code></span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/timing</code><span>Start + lap + finish sekaligus dalam satu pesan.</span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/telemetry</code><span>Data pendukung (baterai, sensor). Tidak masuk skor.</span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/current-run</code><span><strong>Dari server.</strong> Run yang harus diwaktu sekarang (retained).</span></div>
        <div class="topic-row"><code>{{ $topicPrefix }}/{arena}/ack</code><span><strong>Dari server.</strong> Balasan tiap pesan: <code>ok</code>, <code>outcome</code>, <code>error</code>.</span></div>
    </div>

    <h3>Alur singkat</h3>
    <pre class="token-value"><code>// 1. Sambung ke broker
mqtt.connect("{{ $brokerHost }}", {{ $brokerPort }}, "{{ $plainUsername ?? 'arena-KODE' }}", "PASSWORD");

// 2. Baca run yang harus diwaktu (retained, langsung terkirim saat connect)
//    {arena} = UUID arena, tertera di baris arena di atas.
mqtt.subscribe("{{ $topicPrefix }}/ARENA_UUID/current-run");

// 3. Kirim sinyal — QoS 1, retry sampai dapat ack
mqtt.publish("{{ $topicPrefix }}/ARENA_UUID/start",  "{\"run\":\"RUN_UUID\",\"started_ms\":0}");
mqtt.publish("{{ $topicPrefix }}/ARENA_UUID/laps",   "{\"laps\":[{\"lap_no\":1,\"lap_ms\":18450}]}");
mqtt.publish("{{ $topicPrefix }}/ARENA_UUID/finish", "{\"finished_ms\":55210}");</code></pre>

    <div class="notice warning">
        Waktu dari arena dipakai untuk pemecah seri, dan menjadi nilai resmi pada kategori
        dengan mode penilaian <strong>Waktu</strong>. Kategori mode <strong>Juri</strong> tetap
        memakai skor juri; waktu hanya menjadi pemecah seri.
    </div>
</section>

<div class="mascot-note">
    <img src="{{ asset('assets/17d7a.png') }}" alt="">
    <strong>Setiap penerbitan dan pencabutan kredensial tercatat di audit log. Jangan bagikan password perangkat di grup publik.</strong>
</div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-copy-credential]')?.addEventListener('click', async (event) => {
        const values = [...document.querySelectorAll('.credential-grid .token-value code')]
            .map((node) => node.textContent.trim());
        if (!values.length) return;
        try {
            await navigator.clipboard.writeText(values.join('\n'));
            event.currentTarget.textContent = 'Tersalin!';
        } catch {
            event.currentTarget.textContent = 'Salin manual';
        }
    });
</script>
@endpush
