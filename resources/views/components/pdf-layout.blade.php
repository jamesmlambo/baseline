@props(['title', 'document', 'contact', 'vatNumber' => null, 'receptionQr' => null, 'logo' => null, 'terms' => [], 'fit' => 0])
{{--
    Shared layout for invoices, quotations, receipts and credit notes (PAY-02).
    An ink-light design (white page, thin lines, no filled areas): logo and title, the document itself, the reception QR,
    and at the very bottom of the page the safety note and the terms and conditions (their last line sits
    on the lowest printable line). "fit" (0–4) makes everything progressively smaller; DocumentPdf picks
    the first level at which the document fits on one A4 page.
--}}
<!DOCTYPE html>
<html lang="en-ZA">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $document->number }}</title>
    <style>
        @page { margin: 0; }
        /* Built-in PDF fonts only (Helvetica for text, Times for headings): nothing embedded, so files stay small. */
        * { font-family: Helvetica, Arial, sans-serif; }
        body { font-size: 8.6pt; color: #1c1917; margin: 0; }
        .serif { font-family: 'Times New Roman', Times, serif; }

        /*
         * Ink-light design (client request): white page, no filled areas, thin lines and
         * coloured text only, so a printed copy uses very little ink.
         */
        .band { padding: 22pt 30pt 12pt; }
        .band table { width: 100%; border-collapse: collapse; }
        .band td { vertical-align: middle; }
        .logo-tile { }
        .logo { width: 64pt; height: auto; display: block; }
        .brand { font-size: 17pt; font-weight: bold; color: #26352b; letter-spacing: 0.3pt; }
        .tagline { margin-top: 1.5pt; font-size: 6.4pt; letter-spacing: 2.2pt; color: #a88448; text-transform: uppercase; }
        .band-contact { margin-top: 5pt; font-size: 7.2pt; line-height: 1.45; color: #57534e; }
        .doc-title { font-size: 24pt; font-weight: bold; letter-spacing: 4pt; color: #26352b; text-align: right; text-transform: uppercase; }
        .doc-number { margin-top: 3pt; text-align: right; font-size: 10pt; font-weight: bold; color: #1c1917; letter-spacing: 0.4pt; }
        .doc-date { margin-top: 1pt; text-align: right; font-size: 7.5pt; color: #57534e; }
        .goldline { margin: 0 30pt; border-top: 0.8pt solid #c7a668; }

        .wrap { padding: 16pt 30pt 0; }
        .muted { color: #6b6259; }
        .label { font-size: 6.4pt; font-weight: bold; letter-spacing: 1.2pt; color: #a88448; text-transform: uppercase; }

        /* Who / booking / dates */
        table.cards { width: 100%; border-collapse: separate; border-spacing: 0; }
        table.cards td.card { width: 33.3%; vertical-align: top; padding: 0 10pt 0 0; }
        table.cards td.gap { width: 8pt; }
        .card-value { margin-top: 3pt; font-size: 10pt; font-weight: bold; color: #1c1917; }
        .card-sub { margin-top: 2pt; color: #6b6259; }

        /* Lines */
        table.lines { width: 100%; border-collapse: collapse; margin-top: 20pt; }
        table.lines th { text-align: left; padding: 0 6pt 5pt; font-size: 6.6pt; letter-spacing: 1pt; text-transform: uppercase; color: #6b6259; border-bottom: 0.9pt solid #26352b; }
        table.lines td { padding: 7pt 6pt; border-bottom: 0.5pt solid #e7e5e4; }
        table.lines tr.alt td { }
        table.lines th.num, .num { text-align: right; white-space: nowrap; }

        /* Totals with the status stamp beside them */
        table.summary { width: 100%; margin-top: 12pt; border-collapse: collapse; }
        table.summary td.summary-left { vertical-align: middle; padding-right: 14pt; }
        table.summary td.summary-right { width: 44%; vertical-align: top; }
        table.totals { width: 100%; border-collapse: collapse; }
        table.totals td { padding: 3.5pt 6pt; }
        table.totals tr.grand td { border-top: 0.9pt solid #26352b; border-bottom: 0.9pt solid #26352b; color: #26352b; font-size: 12pt; font-weight: bold; padding: 6pt 6pt; }
        table.totals tr.due td { font-weight: bold; font-size: 9.5pt; }
        .stamp { display: inline-block; padding: 4pt 14pt; border: 1.4pt solid; border-radius: 3pt; font-size: 17pt; font-weight: bold; letter-spacing: 4pt; }
        .stamp-paid { color: #15803d; border-color: #15803d; }
        .stamp-unpaid { color: #b91c1c; border-color: #b91c1c; }
        .stamp-void { color: #57534e; border-color: #57534e; }

        /* Notes, bank details, amount panel */
        .box { margin-top: 14pt; padding: 2pt 0 2pt 9pt; border-left: 1.2pt solid #c7a668; }
        .amount-panel { margin-top: 18pt; border-top: 0.9pt solid #26352b; border-bottom: 0.9pt solid #26352b; }
        .amount-panel td { padding: 10pt 6pt; vertical-align: middle; }
        .amount-figure { font-size: 22pt; font-weight: bold; color: #26352b; text-align: right; }

        /* Reception QR */
        .qr { width: 54pt; height: 54pt; }
        .qr-table { width: 100%; margin-top: 16pt; border-collapse: collapse; }
        .qr-table td { vertical-align: middle; }

        /* Bottom block: pinned to the lowest printable line, with an invisible copy holding its space below the content. */
        .bottom { position: fixed; left: 30pt; right: 30pt; bottom: 14pt; }
        .bottom-spacer { visibility: hidden; margin-top: 12pt; padding-bottom: 14pt; }
        .foot { margin: 0 0 5pt; font-size: 6.8pt; color: #78716c; text-align: center; }
        .incl-vat { margin-left: 4pt; font-family: Helvetica, Arial, sans-serif; font-size: 7pt; font-weight: normal; letter-spacing: 0; }
        .terms { border-top: 0.8pt solid #c7a668; padding-top: 5pt; color: #44403c; font-size: 6.4pt; line-height: 1.3; text-align: justify; }
        .terms h2 { margin: 0 0 2.5pt; font-size: 7.4pt; letter-spacing: 1.6pt; color: #26352b; text-align: center; }
        .terms p { margin: 0 0 2pt; }
        .terms p.last { margin-bottom: 0; }
        .terms strong { color: #26352b; }

        /* Fit levels: smaller terms first, then a tighter page. */
        .fit-1 .terms { font-size: 5.9pt; line-height: 1.26; }
        .fit-1 .terms h2 { font-size: 6.8pt; }
        .fit-2 .terms { font-size: 5.4pt; line-height: 1.22; }
        .fit-2 .terms h2 { font-size: 6.4pt; }
        .fit-2 .band { padding: 13pt 26pt 11pt; }
        .fit-2 .wrap { padding: 13pt 26pt 0; }
        .fit-2 .bottom { left: 26pt; right: 26pt; }
        .fit-2 .goldline { margin: 0 26pt; }
        .fit-2 .logo { width: 54pt; }
        .fit-2 .doc-title { font-size: 22pt; }
        .fit-2 table.lines td { padding: 4.5pt 8pt; }
        .fit-2 .qr { width: 50pt; height: 50pt; }
        .fit-2 .qr-table, .fit-2 .box { margin-top: 10pt; }
        .fit-3 { font-size: 7.8pt; }
        .fit-3 .terms { font-size: 5pt; line-height: 1.18; }
        .fit-3 .terms h2 { font-size: 6pt; }
        .fit-3 .terms p { margin-bottom: 1pt; }
        .fit-3 .band { padding: 10pt 22pt 9pt; }
        .fit-3 .wrap { padding: 10pt 22pt 0; }
        .fit-3 .bottom { left: 22pt; right: 22pt; bottom: 12pt; }
        .fit-3 .goldline { margin: 0 22pt; }
        .fit-3 .logo { width: 44pt; }
        .fit-3 .brand { font-size: 15pt; }
        .fit-3 .doc-title { font-size: 18pt; }
        .fit-3 table.cards td.card { padding: 5pt 8pt; }
        .fit-3 table.lines { margin-top: 10pt; }
        .fit-3 table.lines td { padding: 3pt 8pt; }
        .fit-3 table.lines th { padding: 4pt 8pt; }
        .fit-3 .qr { width: 44pt; height: 44pt; }
        .fit-3 .qr-table, .fit-3 .box, .fit-3 table.summary { margin-top: 8pt; }
        .fit-3 .stamp { font-size: 16pt; }
        .fit-3 .bottom-spacer { margin-top: 8pt; padding-bottom: 12pt; }
        .fit-4 { font-size: 7.2pt; }
        .fit-4 .terms { font-size: 4.7pt; line-height: 1.15; }
        .fit-4 .terms h2 { font-size: 5.6pt; }
        .fit-4 .terms p { margin-bottom: 0.5pt; }
        .fit-4 .foot { font-size: 6pt; margin-bottom: 3pt; }
        .fit-4 .band { padding: 8pt 20pt 7pt; }
        .fit-4 .wrap { padding: 8pt 20pt 0; }
        .fit-4 .bottom { left: 20pt; right: 20pt; bottom: 11pt; }
        .fit-4 .goldline { margin: 0 20pt; }
        .fit-4 .logo { width: 38pt; }
        .fit-4 .brand { font-size: 13pt; }
        .fit-4 .band-contact { margin-top: 3pt; }
        .fit-4 .doc-title { font-size: 15pt; letter-spacing: 3pt; }
        .fit-4 table.cards td.card { padding: 4pt 7pt; }
        .fit-4 .card-value { font-size: 8.5pt; }
        .fit-4 table.lines { margin-top: 7pt; }
        .fit-4 table.lines td { padding: 1.3pt 8pt; font-size: 6.8pt; }
        .fit-4 .tagline { display: none; }
        .fit-4 table.lines th { padding: 3pt 8pt; }
        .fit-4 table.totals td { padding: 2pt 8pt; }
        .fit-4 table.totals tr.grand td { padding: 4pt 8pt; font-size: 10pt; }
        .fit-4 .qr { width: 38pt; height: 38pt; }
        .fit-4 .qr-table, .fit-4 .box, .fit-4 table.summary { margin-top: 6pt; }
        .fit-4 .stamp { font-size: 13pt; padding: 3pt 10pt; }
        .fit-4 .bottom-spacer { margin-top: 6pt; padding-bottom: 11pt; }
    </style>
</head>
<body class="fit-{{ (int) $fit }}">
    <div class="band">
        <table>
            <tr>
                @if ($logo)
                    <td style="width:1%;padding-right:12pt;"><div class="logo-tile"><img src="{{ $logo }}" class="logo" alt="Lodge@Nyala"></div></td>
                @endif
                <td>
                    <div class="brand serif">Lodge@Nyala</div>
                    <div class="tagline">Accommodation · Spa · Venue</div>
                    <div class="band-contact">
                        @if ($contact['address']){{ $contact['address'] }}<br>@endif
                        @if ($contact['phone']){{ $contact['phone'] }}@endif
                        @if ($contact['phone'] && $contact['email']) &nbsp;·&nbsp; @endif
                        @if ($contact['email']){{ $contact['email'] }}@endif
                        @if (! empty($contact['website'])) &nbsp;·&nbsp; {{ $contact['website'] }}@endif
                        @if ($vatNumber)<br>VAT no. {{ $vatNumber }}@endif
                    </div>
                </td>
                <td style="width:34%;">
                    <div class="doc-title serif">{{ $title }}</div>
                    <div class="doc-number">No. {{ $document->number }}</div>
                    <div class="doc-date">Issued {{ $document->issued_at->setTimezone('Africa/Johannesburg')->format('j F Y') }}</div>
                </td>
            </tr>
        </table>
    </div>
    <div class="goldline"></div>

    <div class="wrap">
        {{ $slot }}

        @if ($receptionQr)
            {{-- Office QR on its own (client request): reception scans it to open this document in the system. --}}
            <table class="qr-table">
                <tr>
                    <td><img src="{{ $receptionQr }}" class="qr" alt="Reception code"></td>
                </tr>
            </table>
        @endif

        {{--
            The safety note and terms are printed twice: an invisible copy at the end of the content reserves
            exactly their height (so they can never overlap the document, and an over-long document runs onto
            a second page, which DocumentPdf then shrinks), and the visible copy is pinned to the bottom of the page.
        --}}
        @foreach (['bottom-spacer', 'bottom'] as $copy)
            <div class="{{ $copy }}" @if ($copy === 'bottom-spacer') aria-hidden="true" @endif>
                <p class="foot">
                    Lodge@Nyala will never ask for your card details by WhatsApp, SMS or chat, and will never change its banking details by message.
                    If in doubt, phone us on our published number before paying.
                </p>

                @if ($terms !== [])
                    <div class="terms">
                        <h2 class="serif">TERMS AND CONDITIONS</h2>
                        @foreach ($terms as $section)
                            <p @class(['last' => $loop->last])>@if ($section['heading'])<strong>{{ $section['heading'] }}:</strong> @endif{{ $section['text'] }}</p>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</body>
</html>
