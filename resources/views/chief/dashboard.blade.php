@extends('layouts.roborace-chief')

@section('title', 'Review & Publikasi')

@php($page = 'review')

@section('hero')@endsection
@section('hero-title', 'Valid bukan berarti sudah resmi.')
@section('hero-subtitle', 'Putuskan pencapaian yang menggantung, lalu publikasikan hasil setiap level.')
@section('hero-mascot', '786e4.png')

@section('content')
<div class="stats">
    <section class="card">
        <span class="eyebrow">BELUM DIPUTUSKAN</span>
        <b>{{ str_pad($open, 2, '0', STR_PAD_LEFT) }}</b>
        <p>Pencapaian menunggu suara atau keputusan Anda</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
    <section class="card">
        <span class="eyebrow">SERI / TANPA MAYORITAS</span>
        <b>{{ str_pad($tied, 2, '0', STR_PAD_LEFT) }}</b>
        <p>Diputuskan langsung oleh Chief Judge</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
    <section class="card">
        <span class="eyebrow">KATEGORI TERPUBLIKASI</span>
        <b>{{ str_pad($published, 2, '0', STR_PAD_LEFT) }}</b>
        <p>Hasil resmi sudah tampil untuk publik</p>
        <i><img src="{{ asset('assets/33664.svg') }}" alt=""></i>
    </section>
</div>

<section class="card">
    <span class="eyebrow purple">ALUR KEPUTUSAN</span>
    <h2>Keputusan Anda</h2>
    <p>
        Skor tiap run dihitung otomatis dari pencapaian yang disetujui mayoritas juri.
        Anda tidak menyetujui skor per juri; Anda memutuskan pencapaian yang seri atau belum
        dipetakan, boleh menimpa total dengan alasan, lalu mempublikasikan hasil per kategori.
    </p>
    <div class="actions">
        <a class="button primary" href="{{ route('chief.achievements.index') }}">Antrean pencapaian</a>
        <a class="button" href="{{ route('chief.publication.index') }}">Publikasi hasil</a>
    </div>
</section>

<div class="mascot-note">
    <img src="{{ asset('assets/d8b40.png') }}" alt="Maskot RoboRace">
    <strong>Valid bukan berarti sudah Resmi. Tanda ✓ Resmi muncul hanya setelah level dipublikasikan.</strong>
</div>
@endsection
