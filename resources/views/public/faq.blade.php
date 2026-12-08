@extends('layouts.roborace-public')

@section('title', 'RoboRace · FAQ')

@section('content')
<div class="app lavender-page faq-page">
    <x-roborace.header :page="$page" />

    <x-roborace.page-hero
        title="Pertanyaan yang sering diajukan"
        description="Jawaban cepat seputar pendaftaran, verifikasi, perlombaan, dan penilaian."
        mascot="786e4.png" />

    <main class="wide-main">
        <nav class="guide-toc reveal" aria-label="Kategori FAQ">
            @foreach ($categories as $category)
                <a href="#faq-{{ \Illuminate\Support\Str::slug($category) }}">{{ $category }}</a>
            @endforeach
        </nav>

        @foreach ($grouped as $category => $items)
            <section id="faq-{{ \Illuminate\Support\Str::slug($category) }}" class="card reveal faq-group">
                <span class="eyebrow">{{ mb_strtoupper($category) }}</span>
                <h2>{{ $items->count() }} pertanyaan seputar {{ mb_strtolower($category) }}</h2>

                @foreach ($items as $item)
                    <details class="faq-item">
                        <summary>
                            <span>{{ $item['question'] }}</span>
                            <span class="faq-toggle" aria-hidden="true">+</span>
                        </summary>
                        <p>{{ $item['answer'] }}</p>
                    </details>
                @endforeach
            </section>
        @endforeach

        <section class="card reveal faq-contact">
            <span class="eyebrow">MASIH ADA PERTANYAAN?</span>
            <h2>Hubungi panitia</h2>
            <p>
                Bila jawaban belum ditemukan, kirim pertanyaan ke panitia lewat kontak di bagian bawah halaman.
                Sertakan nama sekolah dan kategori agar kami bisa membantu lebih cepat.
            </p>
            <div class="guide-cta">
                <a class="purple-btn" href="{{ route('public.guidebook') }}">Baca guidebook</a>
                <a class="outline-btn" href="mailto:{{ config('nanorobotic.organizer.email') }}">Email panitia</a>
            </div>
        </section>
    </main>

    <x-roborace.footer />
</div>
@endsection
