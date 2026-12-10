@extends('layouts.roborace-event-admin')

@section('title', 'Perangkat Tim')
@php $page = 'devices'; @endphp
@section('hero-title', 'Kunci API untuk robot tiap tim.')
@section('hero-subtitle', 'Satu kunci per tim, berlaku sepanjang event. Terbitkan, salin, lalu tanam ke firmware robot.')
@section('hero-mascot', 'd8b40.png')

@section('content')
@if ($errors->any())
    <div class="notice warning">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

@if (session('status'))
    <div class="notice">{{ session('status') }}</div>
@endif

@if (! empty($issued))
    <section class="card token-once">
        <h2>Salin kunci sekarang</h2>
        <p class="muted">
            {{ count($issued) }} kunci hanya ditampilkan sekali. Simpan di robot masing-masing;
            bila hilang, terbitkan kunci baru untuk tim tersebut (kunci lama otomatis ditolak server).
        </p>
        <div class="credential-grid">
            <div>
                <span class="credential-label">Base URL</span>
                <pre class="token-value"><code>{{ $apiBase }}/api/v1/device</code></pre>
            </div>
            <div>
                <span class="credential-label">Header</span>
                <pre class="token-value"><code>Authorization: Bearer &lt;kunci&gt;</code></pre>
            </div>
        </div>

        <div class="key-list" data-issued-keys>
            @foreach ($issued as $item)
                <div class="key-row">
                    <div class="key-row-copy">
                        <strong>{{ $item['team'] }}</strong>
                        <span>Nama perangkat: <code>{{ $item['username'] }}</code></span>
                    </div>
                    <pre class="token-value"><code>{{ $item['key'] }}</code></pre>
                </div>
            @endforeach
        </div>

        <div class="actions">
            <button class="button primary" type="button" data-copy-credential>Salin semua kunci</button>
            <span class="muted">Tempel ke <code>http.addHeader("Authorization", ...)</code> pada sketch ESP32.</span>
        </div>
    </section>
@endif

<section class="card">
    <h2>Kunci per tim</h2>
    <p class="muted">
        Server mengenali tim dari kunci, bukan dari payload. Arena tidak perlu disebut: run yang
        sedang berjalan untuk tim itulah yang diwaktu. Satu tim boleh membawa beberapa robot —
        bedakan dengan label <code>device</code> di payload. Kunci yang dicabut langsung ditolak
        pada permintaan berikutnya.
    </p>

    <div class="actions">
        <form method="POST" action="{{ route('eventadmin.devices.store-all') }}"
              onsubmit="return confirm('Terbitkan kunci baru untuk SEMUA tim? Kunci lama tiap tim langsung ditolak.')">
            @csrf
            <button class="button yellow" type="submit">Terbitkan semua kunci ({{ $teams->count() }} tim)</button>
        </form>
    </div>

    <div class="rows">
        @forelse ($teams as $team)
            @php($device = $team->devices->firstWhere('revoked_at', null))
            <div class="row">
                <div class="row-copy">
                    <strong>{{ $team->name }}</strong>
                    <span>
                        {{ $team->category?->level->publicLabel() }} · {{ $team->school?->name ?? 'Sekolah belum diisi' }}
                    </span>
                    <span>
                        @if ($device)
                            Perangkat <code>{{ $device->username }}</code>
                            · Terbit {{ $device->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}
                        @else
                            Belum ada kunci aktif
                        @endif
                    </span>
                    @if ($device)
                        <span>
                            Kunci: <code>{{ $device->api_key_prefix }}</code> · hanya hash yang disimpan
                            · Terakhir mengirim {{ $device->last_seen_at?->diffForHumans() ?? 'belum pernah' }}
                        </span>
                    @endif
                </div>
                <div class="row-actions">
                    <span class="badge {{ $device ? 'badge-aktif' : '' }}">
                        {{ $device ? 'Kunci aktif' : 'Tanpa kunci' }}
                    </span>
                    <form method="POST" action="{{ route('eventadmin.devices.store', $team) }}"
                          onsubmit="return confirm('{{ $device ? 'Terbitkan kunci baru? Kunci lama langsung ditolak.' : 'Terbitkan kunci untuk tim ini?' }}')">
                        @csrf
                        <button class="button yellow" type="submit">{{ $device ? 'Putar kunci' : 'Terbitkan kunci' }}</button>
                    </form>
                    @if ($device)
                        <form method="POST" action="{{ route('eventadmin.devices.destroy', $team) }}"
                              onsubmit="return confirm('Cabut kunci tim ini? Robot tidak bisa mengirim data lagi.')">
                            @csrf
                            @method('DELETE')
                            <button class="chip" type="submit">Cabut</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="muted">Belum ada tim pada event ini. Tambahkan tim lewat pendaftaran atau seeder demo.</p>
        @endforelse
    </div>
</section>

<section class="card">
    <h2>Cara robot mengirim data</h2>
    <p class="muted">
        Robot memakai <strong>HTTP + kunci API</strong>. Semua waktu dalam
        <strong>milidetik sejak start run</strong> (monoton), bukan jam dinding — jadi selisih jam
        perangkat dan server tidak merusak hasil. Pengiriman ulang aman: bacaan pertama yang disimpan,
        dan lap di-upsert berdasarkan nomor lap.
    </p>
    <p class="muted">
        Waktu dari robot adalah <strong>usulan</strong>. Operator arena tetap menekan
        <strong>Sahkan waktu</strong> sebelum angka itu dipakai klasemen dan publikasi.
    </p>

    <h3>Endpoint</h3>
    <div class="endpoint-table">
        <div class="endpoint-row">
            <code>GET {{ $apiBase }}/api/v1/device/current-run</code>
            <span>Run tim yang harus diwaktu sekarang, lap yang sudah tercatat, dan <code>accepts_start</code>.</span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/start</code>
            <span>Mulai stopwatch. Payload: <code>{"run":"UUID","started_ms":0}</code>. Diterima hanya bila operator sudah menandai run Siap.</span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/laps</code>
            <span>Split lap. Payload: <code>{"laps":[{"lap_no":1,"lap_ms":18450}]}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/finish</code>
            <span>Selesai. Payload: <code>{"finished_ms":55210}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/timing</code>
            <span>Start + lap + finish sekaligus dalam satu permintaan.</span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/events</code>
            <span>Kejadian fisik robot. Payload: <code>{"sensor":"color","value":"purple","device_seq":1}</code></span>
        </div>
        <div class="endpoint-row">
            <code>POST {{ $apiBase }}/api/v1/device/telemetry</code>
            <span>Data pendukung (baterai, sensor). Tidak masuk skor.</span>
        </div>
    </div>

    <h3>Balasan</h3>
    <div class="endpoint-table">
        <div class="endpoint-row"><code>200</code><span><code>outcome</code> <strong>accepted</strong> atau <strong>ignored</strong> — hapus pesan dari buffer.</span></div>
        <div class="endpoint-row"><code>422</code><span><strong>rejected</strong> — jangan diulang; payload salah, run milik tim lain, atau run sudah selesai.</span></div>
        <div class="endpoint-row"><code>409</code><span><strong>retry</strong> — belum ada run aktif atau run belum dipanggil operator; simpan dan coba lagi nanti.</span></div>
        <div class="endpoint-row"><code>401 / 403</code><span>Kunci salah atau dicabut — periksa halaman ini.</span></div>
        <div class="endpoint-row"><code>429</code><span>Terlalu banyak permintaan — tunggu sebentar lalu ulangi.</span></div>
    </div>

    <h3>Alur singkat</h3>
    <pre class="token-value"><code>// 1. Siapkan klien (sekali)
http.begin(client, "{{ $apiBase }}/api/v1/device/current-run");
http.addHeader("Authorization", "Bearer {{ ! empty($issued) ? $issued[0]['key'] : 'KUNCI_API' }}");

// 2. Baca run yang harus diwaktu (tunggu accepts_start = true)
int code = http.GET();

// 3. Kirim sinyal — ulangi bila 409 atau timeout
http.POST("{\"started_ms\":0}");
http.POST("{\"laps\":[{\"lap_no\":1,\"lap_ms\":18450}]}");
http.POST("{\"finished_ms\":55210}");</code></pre>

    <div class="notice warning">
        Waktu resmi pada kategori mode <strong>Waktu</strong> baru terpakai setelah operator
        mengonfirmasi. Kategori mode <strong>Juri</strong> tetap memakai skor juri; waktu hanya
        menjadi pemecah seri.
    </div>
</section>

<div class="mascot-note">
    <img src="{{ asset('assets/17d7a.png') }}" alt="">
    <strong>Setiap penerbitan dan pencabutan kunci tercatat di audit log. Jangan bagikan kunci tim di grup publik.</strong>
</div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-copy-credential]')?.addEventListener('click', async (event) => {
        const base = [...document.querySelectorAll('.credential-grid .token-value code')]
            .map((node) => node.textContent.trim());
        const keys = [...document.querySelectorAll('[data-issued-keys] .token-value code')]
            .map((node) => node.textContent.trim());
        if (!keys.length) return;
        try {
            await navigator.clipboard.writeText([...base, ...keys].join('\n'));
            event.currentTarget.textContent = 'Tersalin!';
        } catch {
            event.currentTarget.textContent = 'Salin manual';
        }
    });
</script>
@endpush
