<x-pdf-layout :title="$title" :document="$document" :contact="$contact" :vat-number="$vatNumber" :reception-qr="$receptionQr" :logo="$logo" :terms="$terms" :fit="$fit">
    <table class="cards">
        <tr>
            <td class="card">
                <div class="label">Received from</div>
                @include('pdf.partials.bill-to', ['billTo' => $document->invoice?->billTo(), 'name' => $document->recipient_name])
            </td>
            <td class="gap"></td>
            <td class="card">
                <div class="label">Booking reference</div>
                <div class="card-value">{{ $document->booking?->reference ?? '—' }}</div>
                @if ($document->booking)
                    <div class="card-sub">{{ $document->booking->arrival_date->format('j M') }} – {{ $document->booking->departure_date->format('j M Y') }}</div>
                @endif
            </td>
            <td class="gap"></td>
            <td class="card">
                <div class="label">For invoice</div>
                <div class="card-value">{{ $document->invoice?->number ?? '—' }}</div>
            </td>
        </tr>
    </table>

    <table class="amount-panel" style="width:100%;border-collapse:collapse;">
        <tr>
            <td>
                <div class="label">Payment method</div>
                <div class="card-value">{{ $document->payment->method->label() }}</div>
                <div class="label" style="margin-top:6pt;">Date received</div>
                <div class="card-value">{{ ($document->payment->received_at ?? $document->issued_at)->setTimezone('Africa/Johannesburg')->format('j F Y, H:i') }}</div>
            </td>
            <td style="text-align:right;">
                <div class="label">Amount received</div>
                <div class="amount-figure serif">{{ $document->amount_cents->format() }}</div>
                @if ($vatNumber)<div class="incl-vat" style="margin-left:0;">includes VAT</div>@endif
                <div class="stamp stamp-paid" style="margin-top:4pt;font-size:13pt;padding:3pt 12pt;">RECEIVED</div>
            </td>
        </tr>
    </table>

    <div class="box">Thank you. This receipt confirms money received by Lodge@Nyala.</div>
</x-pdf-layout>
