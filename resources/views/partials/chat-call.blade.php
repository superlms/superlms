{{-- Voice and video calls in Messages, with the screen shared in them
     (public/js/chat-call.js): on every page of the panels that chat, so a call
     rings wherever the person is. Messages' phone and camera buttons start one.
     Drop the @include in components.layouts.app to take calls off. --}}
@php
    $lmsCallPanel = null;
    foreach (\App\Http\Controllers\Chat\CallController::PANELS as $guard => $roles) {
        if (in_array(Auth::user()?->role, $roles, true)) {
            $lmsCallPanel = $guard;
        }
    }
@endphp
@if ($lmsCallPanel)
    <link rel="stylesheet" href="{{ asset('css/chat-call.css') }}?v={{ @filemtime(public_path('css/chat-call.css')) }}">
    <script>
        window.__lmsCallCfg = {
            as: @json($lmsCallPanel),
            base: @json(url('/chat/calls')),
            mount: @json(\App\Support\AppWindow::mount()),
            csrf: @json(csrf_token()),
        };
    </script>
    <script src="{{ asset('js/chat-call.js') }}?v={{ @filemtime(public_path('js/chat-call.js')) }}" defer></script>
@endif
