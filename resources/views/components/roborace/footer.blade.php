{{--
    RoboRace public footer. Ported from apps/publik/src/components.tsx (Footer)
    and extended with organiser contact details (review point 10).
--}}
@php
    $organizer = config('nanorobotic.organizer');
@endphp
<footer class="site-footer">
    <div class="footer-main">
        <div class="footer-brand">
            <strong>RoboRace</strong>
            <span>Powered by Creativity. Driven by Technology.</span>
            <p class="footer-tagline">
                Kompetisi robotika EduRover untuk jenjang SD, SMP, dan SMA.
            </p>
        </div>

        <div class="footer-contact" aria-label="Kontak penyelenggara">
            <h2>Kontak penyelenggara</h2>
            <ul>
                <li>
                    <span class="footer-label">Penyelenggara</span>
                    <span>{{ $organizer['name'] }}</span>
                </li>
                <li>
                    <span class="footer-label">Email</span>
                    <a href="mailto:{{ $organizer['email'] }}">{{ $organizer['email'] }}</a>
                </li>
                <li>
                    <span class="footer-label">Telepon / WhatsApp</span>
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $organizer['whatsapp']) }}">{{ $organizer['phone'] }}</a>
                </li>
                <li>
                    <span class="footer-label">Sekretariat</span>
                    <span>{{ $organizer['address'] }}</span>
                </li>
                <li>
                    <span class="footer-label">Jam layanan</span>
                    <span>{{ $organizer['hours'] }}</span>
                </li>
            </ul>
        </div>

        <nav class="footer-links" aria-label="Tautan bantuan">
            <h2>Bantuan</h2>
            <a href="{{ route('public.guidebook') }}">Guidebook</a>
            <a href="{{ route('public.faq') }}">FAQ</a>
            <a href="{{ route('public.events') }}">Event &amp; kategori</a>
            <a href="{{ route('public.schedule') }}">Jadwal</a>
            <a href="{{ route('public.leaderboard') }}">Leaderboard</a>
            <a href="{{ route('register') }}">Daftar sekolah</a>
        </nav>
    </div>

    <div class="footer-bottom">
        <small>© 2026 RoboRace. All Rights Reserved.</small>
    </div>
    <div class="checker"></div>
</footer>
