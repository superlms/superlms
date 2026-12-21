<?php

/*
|--------------------------------------------------------------------------
| Calls in Messages (voice, video, screen)
|--------------------------------------------------------------------------
|
| The voice, picture and screen go straight from one browser to the other
| (WebRTC); this server only introduces the two. STUN tells each browser its
| own public address. A TURN server carries the call for the few networks that
| allow no direct line (some mobile data and office firewalls): none is set by
| default, and such a call then says it could not connect.
|
| CALLS_TURN_URLS     comma separated, e.g. turn:turn.example.in:3478?transport=udp
| CALLS_TURN_SECRET   coturn's static-auth-secret: each call gets a login of
|                     its own that lapses by itself
|
*/

return [

    'stun' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'CALLS_STUN_URLS',
        'stun:stun.l.google.com:19302,stun:stun.cloudflare.com:3478'
    ))))),

    'turn' => [
        'urls'   => array_values(array_filter(array_map('trim', explode(',', (string) env('CALLS_TURN_URLS', ''))))),
        'secret' => env('CALLS_TURN_SECRET'),
        'ttl'    => 6 * 3600,
    ],

    // How long a call rings before it is a missed one.
    'ring_seconds' => 45,

    // A side not heard from for this long has gone (its page asks every 1–4 s;
    // a page in the background can be held back by the browser to once a minute).
    'ring_gone_seconds' => 20,
    'gone_seconds'      => 90,

];
