<x-pdf-layout :title="$title" :document="$document" :contact="$contact" :vat-number="$vatNumber" :reception-qr="$receptionQr" :logo="$logo" :terms="$terms" :fit="$fit">
    @php
        $isInvoice = $document instanceof \App\Models\Invoice;
        $isQuotation = $document instanceof \App\Models\Quotation;
        $isCreditNote = $document instanceof \App\Models\CreditNote;
        $stampClass = ['PAID' => 'stamp-paid', 'UNPAID' => 'stamp-unpaid', 'VOID' => 'stamp-void'][$stamp ?? ''] ?? null;
    @endphp

    <table class="cards">
        <tr>
            @php($billTo = method_exists($document, 'billTo') ? $document->billTo() : null)
            <td class="card">
                <div class="label">{{ $isQuotation ? 'Prepared for' : 'Billed to' }}</div>
                @include('pdf.partials.bill-to', [
                    'billTo' => $billTo,
                    'name' => $document->recipient_name,
                    'email' => $isQuotation ? $document->recipient_email : null,
                    'phone' => $isQuotation ? $document->recipient_phone : null,
                ])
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
                @if ($isInvoice && $document->due_on)
                    <div class="label">Due date</div>
                    <div class="card-value">{{ $document->due_on->format('j F Y') }}</div>
                @elseif ($isQuotation && $document->valid_until)
                    <div class="label">Valid until</div>
                    <div class="card-value">{{ $document->valid_until->format('j F Y') }}</div>
                @elseif ($isCreditNote && $document->invoice)
                    <div class="label">Against invoice</div>
                    <div class="card-value">{{ $document->invoice->number }}</div>
                @else
                    <div class="label">Date issued</div>
                    <div class="card-value">{{ $document->issued_at->setTimezone('Africa/Johannesburg')->format('j F Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    @if ($isCreditNote)
        <div class="box"><span class="label">Reason</span><br>{{ $document->reason }}</div>
        <table class="summary">
            <tr>
                <td class="summary-left"></td>
                <td class="summary-right">
                    <table class="totals">
                        <tr class="grand"><td class="serif">Credit @if ($vatNumber)<span class="incl-vat">includes VAT</span>@endif</td><td class="num">{{ $document->total_cents->format() }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    @else
        <table class="lines">
            <thead>
                <tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr @class(['alt' => $loop->even])>
                        <td>{{ $line->description }}</td>
                        <td class="num">{{ rtrim(rtrim((string) $line->quantity, '0'), '.') }}</td>
                        <td class="num">{{ $line->unit_price_cents->format() }}</td>
                        <td class="num">{{ $line->total_cents->format() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="summary">
            <tr>
                <td class="summary-left">
                    @if ($stampClass)
                        <div class="stamp {{ $stampClass }}">{{ $stamp }}</div>
                    @endif
                    @if ($isQuotation)
                        <div class="muted" style="font-size:7.4pt;line-height:1.4;">
                            This is a quotation, not a booking: rooms and services are only reserved once you book and pay.
                            Prices are valid until the date shown above, subject to availability.
                        </div>
                    @endif
                </td>
                <td class="summary-right">
                    <table class="totals">
                        <tr><td>Subtotal</td><td class="num">{{ $document->subtotal_cents->format() }}</td></tr>
                        @if (method_exists($document, 'hasDiscount') && $document->hasDiscount())
                            <tr><td>{{ $document->discountLabel() }}</td><td class="num">&minus; {{ $document->discount_cents->format() }}</td></tr>
                        @endif
                        @if (! $document->tax_cents->isZero())
                            <tr><td>VAT</td><td class="num">{{ $document->tax_cents->format() }}</td></tr>
                        @endif
                        <tr class="grand"><td class="serif">Total @if ($vatNumber)<span class="incl-vat">includes VAT</span>@endif</td><td class="num">{{ $document->total_cents->format() }}</td></tr>
                        @if ($isInvoice)
                            <tr><td>Paid</td><td class="num">{{ $document->amountPaid()->format() }}</td></tr>
                            @if (! $document->creditedAmount()->isZero())
                                <tr><td>Credited</td><td class="num">{{ $document->creditedAmount()->format() }}</td></tr>
                            @endif
                            <tr class="due"><td>Balance due</td><td class="num">{{ \App\Support\Money::cents(max(0, $document->balanceDue()->cents))->format() }}</td></tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>

        @if ($isQuotation && $document->notes)
            <div class="box">{!! nl2br(e($document->notes)) !!}</div>
        @endif

        @if ($bank && $document->include_bank_details && ($stamp ?? null) !== 'PAID')
            {{-- "Add Banking Details": printed last, so it sits just above the terms and conditions. --}}
            <div class="box">
                <span class="label">Banking details</span><br>
                Account name: <strong>{{ $bank['account_name'] }}</strong><br>
                Bank: {{ $bank['bank'] }} · Account number: {{ $bank['account_number'] }} · Branch code: {{ $bank['branch_code'] }}@if ($bank['swift_code']) · Swift code: {{ $bank['swift_code'] }}@endif<br>
                Reference: <strong>{{ $document->booking?->reference ?? $document->number }}</strong><br>
                <span class="muted">Your booking is confirmed once the money reaches our account. Proof of payment alone does not confirm a booking.</span>
            </div>
        @endif
    @endif
</x-pdf-layout>
