{{--
    Realtime meta tags. A page opts into live updates by passing $liveEvent,
    $liveCategory, $liveArena and/or $liveArenas (array). Without them no
    websocket is opened.
--}}
<meta name="reverb-key" content="{{ config('realtime.key') }}">
<meta name="reverb-host" content="{{ config('realtime.host') }}">
<meta name="reverb-port" content="{{ config('realtime.port') }}">
<meta name="reverb-scheme" content="{{ config('realtime.scheme') }}">
@isset($liveEvent)
    <meta name="live-event" content="{{ $liveEvent }}">
@endisset
@isset($liveCategory)
    <meta name="live-category" content="{{ $liveCategory }}">
@endisset
@isset($liveArena)
    <meta name="live-arena" content="{{ $liveArena }}">
@endisset
@isset($liveArenas)
    <meta name="live-arenas" content="{{ collect($liveArenas)->implode(',') }}">
@endisset
@isset($liveTeam)
    <meta name="live-team" content="{{ $liveTeam }}">
@endisset
