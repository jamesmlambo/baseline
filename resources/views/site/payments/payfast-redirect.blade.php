<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Taking you to PayFast</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-100 p-4 font-sans">
    <main class="w-full max-w-md rounded-2xl bg-white p-8 text-center shadow-xl">
        <h1 class="text-xl font-bold text-slate-900">Taking you to PayFast…</h1>
        <p class="mt-2 text-slate-600">You will pay {{ $payment->amount_cents->format() }} on PayFast's secure page.</p>
        <form id="payfast" method="POST" action="{{ $action }}" class="mt-6">
            @foreach ($fields as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <button type="submit" class="rounded-lg bg-emerald-600 px-6 py-3 font-semibold text-white hover:bg-emerald-700">Continue to PayFast</button>
        </form>
    </main>
    <script>document.getElementById('payfast').submit();</script>
</body>
</html>
