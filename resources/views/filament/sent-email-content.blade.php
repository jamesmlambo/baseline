@php($email = $getRecord())
{{-- The email as the recipient saw it, shown in a sandboxed frame so its contents cannot run scripts or reach the dashboard. --}}
@if (filled($email->html_body))
    <iframe srcdoc="{{ $email->html_body }}" sandbox="" title="Email: {{ $email->subject }}"
            class="h-[36rem] w-full rounded-lg border border-gray-200 bg-white dark:border-white/10"></iframe>
@elseif (filled($email->text_body))
    <pre class="whitespace-pre-wrap rounded-lg bg-gray-50 p-4 text-sm dark:bg-white/5">{{ $email->text_body }}</pre>
@elseif ($email->kind === 'account')
    <p class="text-sm text-gray-500">Sign-in and password emails contain one-time links, so their contents are not kept.</p>
@else
    <p class="text-sm text-gray-500">The contents of this email were not kept (it was sent before the Emails section existed).</p>
@endif
