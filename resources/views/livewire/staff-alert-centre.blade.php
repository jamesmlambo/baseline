{{-- NOTIF-01/02: checks every 15 seconds, also in a background tab, and says whether the page is on screen. --}}
<div
    @if ($enabled)
        x-data
        x-init="setInterval(() => $wire.check(document.visibilityState === 'visible'), 15000)"
    @endif
    aria-hidden="true"
></div>
