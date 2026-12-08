import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/*
 * RoboRace realtime bootstrap (Laravel Reverb via the Pusher protocol).
 *
 * The layout meta tags decide whether this page wants live updates and on
 * which channels. Pages without the meta tag get no websocket connection.
 */

window.Pusher = Pusher;

export function initRealtime() {
    const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content;

    if (!meta('reverb-key')) {
        return null;
    }

    const echo = new Echo({
        broadcaster: 'reverb',
        key: meta('reverb-key'),
        wsHost: meta('reverb-host') || window.location.hostname,
        wsPort: Number(meta('reverb-port') || 8090),
        wssPort: Number(meta('reverb-port') || 8090),
        forceTLS: (meta('reverb-scheme') || 'http') === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    window.Echo = echo;

    return echo;
}

/**
 * Subscribe to the public event board and/or a category board, and reload the
 * page when a relevant update arrives. Reload is deliberate: it keeps the
 * server-rendered standings as the single source of truth (no drift).
 */
export function watchStandings() {
    const echo = window.Echo;
    const categoryId = document.querySelector('meta[name="live-category"]')?.content;
    const eventId = document.querySelector('meta[name="live-event"]')?.content;

    if (!echo) {
        return;
    }

    if (categoryId) {
        echo.channel(`category.${categoryId}`).listen('.standings.updated', () => window.location.reload());
    }

    if (eventId) {
        echo.channel(`event.${eventId}`).listen('.standings.updated', () => window.location.reload());
        echo.channel(`event.${eventId}`).listen('.run.status', () => window.location.reload());
    }
}

/**
 * Subscribe to a private arena channel (staff only) for run-status changes.
 */
export function watchArena() {
    const echo = window.Echo;
    const arenaId = document.querySelector('meta[name="live-arena"]')?.content;

    if (!echo || !arenaId) {
        return;
    }

    echo.private(`arena.${arenaId}`).listen('.run.status', () => window.location.reload());
}

/**
 * Subscribe to every arena the current user staffs.
 *
 * Judges use this for the voting queue: a new physical event or a status
 * change reloads the page, so the server-rendered queue stays authoritative
 * (no client-side state to drift). No sound, per the product decision.
 */
export function watchArenas() {
    const echo = window.Echo;
    const raw = document.querySelector('meta[name="live-arenas"]')?.content;

    if (!echo || !raw) {
        return;
    }

    for (const arenaId of raw.split(',').map((id) => id.trim()).filter(Boolean)) {
        const channel = echo.private(`arena.${arenaId}`);

        channel.listen('.achievement.proposed', () => window.location.reload());
        channel.listen('.achievement.decided', () => window.location.reload());
        channel.listen('.run.status', () => window.location.reload());
        channel.listen('.score.provisional', () => window.location.reload());
    }
}

/**
 * Subscribe to a private team channel.
 *
 * A coach follows their own team's provisional score here; it is never shown
 * on the public board. The server-rendered page is the source of truth, so a
 * new total simply reloads it.
 */
export function watchTeam() {
    const echo = window.Echo;
    const teamId = document.querySelector('meta[name="live-team"]')?.content;

    if (!echo || !teamId) {
        return;
    }

    echo.private(`team.${teamId}`).listen('.score.provisional', () => window.location.reload());
}

document.addEventListener('DOMContentLoaded', () => {
    initRealtime();
    watchStandings();
    watchArena();
    watchArenas();
    watchTeam();
});
