@extends('layouts.roborace-event-admin')

@section('title', 'Perangkat Arena')
@php $page = 'devices'; @endphp
@section('hero-title', 'Waktu resmi lewat API perangkat.')
@section('hero-subtitle', 'Kelola kunci API perangkat arena dan pantau kapan terakhir mengirim data.')
@section('hero-mascot', 'd8b40.png')

@section('content')
@if ($errors->any())
    <div class="notice warning">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

@if ($plainKey)
    <section class="card token-once">
        <h2>Salin kunci API sekarang</h2>
        <p class="muted">
            Kunci untuk <strong>{{ $plainArena }}</strong> hanya ditampilkan sekali.
            Simpan di perangkat ESP32; bila hilang, terbitkan kunci baru (kunci lama otomatis ditolak server).
        </p>
        <div class="credential-grid">
            <div>
                <span class="credential-label">Base URL</span>
                <pre class="token-value"><code>{{ $apiBase }}/api/v1/arena</code></pre>
            </div>
            <div>
                <span class="credential-label">Nama perangkat</span>
                <pre class="token-value"><code>{{ $plainUsername }}</code></pre>
            </div>
            <div>
                <span class="credential-label">Header</span>
                <pre class="token-value"><code>Authorization: Bearer &lt;kunci&gt;</code></pre>
            </div>
            <div>
                <span class="credential-label">Kunci API</span>
                <pre class="token-value"><code>{{ $plainKey }}</code></pre>
            </div>
        </div>
        <div class="actions">
            <button class="button primary" type="button" data-copy-credential>Salin kredensial</button>
            <span class="muted">Tempel ke <code>http.addHeader("Authorization", ...)</code> pada sketch ESP32.</span>
        </div>
    </section>
@endif

<section class="card">
    <h2>Perangkat per arena</h2>
    <p class="muted">
        Setiap arena memakai satu kunci API. Server mengenali arena dari kunci tersebut,
        jadi perangkat tidak pernah menyebutkan arena di dalam payload. Kunci yang dicabut
        langsung ditolak pada permintaan berikutnya.
    </p>

    <div class="rows">
        @forelse ($arenas as $arena)
            @php($device = $arena->activeDevice)
            <div class="row">
                <div class="row-copy">
                    <strong>{{ $arena->name }} · {{ $arena->code ?: 'TANPA KODE' }}</strong>
                    <span>
                        @if ($device)
                            Perangkat <code>{{ $device->username }}</code>
                            · Terbit {{ $device->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}
                        @else
                            Belum ada kunci aktif
                        @endif
                    </span>
                    <span>
                        Status arena: {{ $arena->is_active ? 'Aktif' : 'Nonaktif' }}
                        @if ($device)
                            · Terakhir mengirim {{ $device->last_seen_at?->diffForHumans() ?? 'belum pernah' }}
                        @endif
                    </span>
                    @if ($device)
                        <span>
                            Kunci: <code>{{ $device->api_key_prefix }}</code> · hanya hash yang disimpan
                        </span>
                    @endif
                </div>
                <div class="row-actions">
                    <span class="badge {{ $device ? 'badge-aktif' : 'badge-selesai' }}">
                        {{ $device ? 'Kunci aktif' : 'Tanpa kunci' }}
                    </span>
                    <form method="POST" action="{{ route('eventadmin.devices.store', $arena) }}"
                          onsubmit="return confirm('{{ $device ? 'Terbitkan kunci baru? Kunci lama langsung ditolak.' : 'Terbitkan kunci untuk arena ini?' }}')">
                        @csrf
                        <button class="button yellow" type="submit">{{ $device ? 'Putar kunci' : 'Terbitkan kunci' }}</button>
                    </form>
                    @if ($device)
                        <form method="POST" action="{{ route('eventadmin.devices.destroy', $arena) }}"
                              onsubmit="return confirm('Cabut kunci arena ini? Perangkat tidak bisa mengirim waktu lagi.')">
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
        Perangkat memakai <strong>HTTP + kunci API</strong>. Semua waktu dalam
        <strong>milidetik sejak start run</strong> (monoton), bukan jam dinding — jadi selisih jam
        perangkat dan server tidak merusak hasil. Pengiriman ulang aman: bacaan pertama yang disimpan,
        dan lap di-upsert berdasarkan nomor lap.
    </p>
    <p class="muted">
        Setiap permintaan membawa header <code>Authorization: Bearer &lt;kunci&gt;</code>. Server
        menentukan arena dari kunci itu, bukan dari isi payload.
    </p>

    <h3>Endpoint</h3>
    <div class="endpoint-table">
        <div class="endpoint-row">
            <code>GET {{ $apiBase }}/api/v1/arena/current-run</code>
            <span>Run yang harus diwaktu sekarang beserta lap yang sudah tercatat.</span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/start</code>
            <span>Mulai stopwatch. Payload: <code>{"run":"UUID","started_ms":0}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/laps</code>
            <span>Split lap. Payload: <code>{"laps":[{"lap_no":1,"lap_ms":18450}]}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/finish</code>
            <span>Selesai. Payload: <code>{"finished_ms":55210}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/timing</code>
            <span>Start + lap + finish sekaligus dalam satu permintaan.</span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/events</code>
            <span>Kejadian fisik robot. Payload: <code>{"sensor":"color","value":"purple","device_seq":1}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/arena/telemetry</code>
            <span>Data pendukung (baterai, sensor). Tidak masuk skor.</span>
        </div>
    </div>

    <h3>Balasan</h3>
    <div class="endpoint-table">
        <div class="endpoint-row"><code>200</code><span><code>outcome</code> <strong>accepted</strong> atau <strong>ignored</strong> — hapus pesan dari buffer.</span></div>
        <div class="endpoint-row"><code>422</code><span><strong>rejected</strong> — jangan diulang; payload salah atau run sudah selesai.</span></div>
        <div class="endpoint-row"><code>409</code><span><strong>retry</strong> — belum ada run aktif; simpan dan coba lagi nanti.</span></div>
        <div class="endpoint-row"><code>401 / 403</code><span>Kunci salah atau dicabut / arena nonaktif — periksa halaman ini.</span></div>
        <div class="endpoint-row"><code>429</code><span>Terlalu banyak permintaan — tunggu sebentar lalu ulangi.</span></div>
    </div>

    <h3>Alur singkat</h3>
    <pre class="token-value"><code>// 1. Siapkan klien (sekali)
http.begin(client, "{{ $apiBase }}/api/v1/arena/current-run");
http.addHeader("Authorization", "Bearer {{ $plainKey ?? 'KUNCI_API' }}");

// 2. Baca run yang harus diwaktu
int code = http.GET();

// 3. Kirim sinyal — ulangi bila 409 atau timeout
http.POST("{\"started_ms\":0}");
http.POST("{\"laps\":[{\"lap_no\":1,\"lap_ms\":18450}]}");
http.POST("{\"finished_ms\":55210}");</code></pre>

    <div class="notice warning">
        Waktu dari arena dipakai untuk pemecah seri, dan menjadi nilai resmi pada kategori
        dengan mode penilaian <strong>Waktu</strong>. Kategori mode <strong>Juri</strong> tetap
        memakai skor juri; waktu hanya menjadi pemecah seri.
    </div>
</section>

<div class="mascot-note">
    <img src="{{ asset('assets/17d7a.png') }}" alt="">
    <strong>Setiap penerbitan dan pencabutan kunci tercatat di audit log. Jangan bagikan kunci perangkat di grup publik.</strong>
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
