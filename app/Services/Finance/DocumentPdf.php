<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Actions\Reception\ResolveReceptionCode;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Support\DocumentTerms;
use App\Support\QrCode;
use App\Support\SiteContent;
use Barryvdh\DomPDF\Facade\Pdf;
use LogicException;

/**
 * Renders financial documents as PDF (PAY-02). Banking details and VAT number appear only when configured.
 */
class DocumentPdf
{
    public function __construct(
        private readonly FinanceSettings $finance,
        private readonly SiteContent $site,
    ) {}

    /** Fit levels in pdf-layout: 0 is normal size, each level after it is smaller and tighter. */
    public const MAX_FIT = 4;

    public function render(Invoice|Quotation|Receipt|CreditNote $document): string
    {
        return $this->renderFitted($document)['pdf'];
    }

    /**
     * Renders at the largest size at which the document fits on one A4 page, so the terms and
     * conditions always fit (client requirement). A document too long even at the smallest size
     * is rendered at that size and runs onto a second page rather than becoming unreadable.
     *
     * @return array{pdf: string, fit: int, pages: int}
     */
    public function renderFitted(Invoice|Quotation|Receipt|CreditNote $document): array
    {
        for ($fit = 0; $fit <= self::MAX_FIT; $fit++) {
            $pdf = Pdf::loadHTML($this->html($document, $fit))->setPaper('a4');
            $pdf->render();
            $pages = $pdf->getDomPDF()->getCanvas()->get_page_count();

            if ($pages <= 1 || $fit === self::MAX_FIT) {
                return ['pdf' => $pdf->output(), 'fit' => $fit, 'pages' => $pages];
            }
        }

        throw new LogicException('Unreachable.');
    }

    /**
     * The document as HTML, before it is turned into a PDF.
     *
     * @param  int  $fit  size level, 0 (normal) to MAX_FIT (smallest)
     */
    public function html(Invoice|Quotation|Receipt|CreditNote $document, int $fit = 0): string
    {
        [$title, $view] = match (true) {
            $document instanceof Invoice => ['Invoice', 'pdf.document'],
            $document instanceof Quotation => ['Quotation', 'pdf.document'],
            $document instanceof CreditNote => ['Credit note', 'pdf.document'],
            $document instanceof Receipt => ['Receipt', 'pdf.receipt'],
        };

        return view($view, [
            'title' => $title,
            'document' => $document,
            'lines' => method_exists($document, 'lines') ? $document->lines()->get() : collect(),
            'bank' => $document instanceof Invoice || $document instanceof Quotation ? $this->finance->bankDetails() : null,
            'vatNumber' => $this->finance->vatNumber(),
            'logo' => self::logoDataUri(),
            'terms' => DocumentTerms::sections(),
            'fit' => max(0, min(self::MAX_FIT, $fit)),
            'contact' => $this->site->contact(),
            // Client decision (30 Nov 2026): no "verify this document" QR; only the reception QR is printed.
            'stamp' => $document instanceof Invoice ? $document->statusLabel() : null,
            // Office QR (client requirement): opens this exact document in the staff system when scanned at reception.
            'receptionQr' => QrCode::pngDataUri(ResolveReceptionCode::urlForDocument($document)),
        ])->render();
    }

    /**
     * The Lodge@Nyala logo, embedded in the PDF (the PDF engine does not fetch files by URL).
     */
    public static function logoDataUri(): ?string
    {
        static $uri = false;

        if ($uri === false) {
            $path = public_path('images/logo-document.png');
            $uri = is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
        }

        return $uri;
    }

    public function filename(Invoice|Quotation|Receipt|CreditNote $document): string
    {
        return $document->number.'.pdf';
    }
}
