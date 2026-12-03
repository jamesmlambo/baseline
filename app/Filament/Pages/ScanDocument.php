<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Reception\ResolveReceptionCode;
use App\Enums\StaffRole;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Models\Booking;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\Receipt;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Reception document scanner (REC-06). Works with the device camera, a USB/Bluetooth scanner
 * (which types the QR content and presses Enter), or a typed code. The office QR printed on every
 * invoice, quotation, receipt and credit note opens this page directly with ?code=… and goes on to that document.
 */
class ScanDocument extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Front desk';

    protected static ?string $navigationLabel = 'Scan document';

    protected static ?string $title = 'Scan a document';

    protected static ?string $slug = 'scan';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.scan-document';

    public string $scanned = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Receptionist->value,
        ]) ?? false;
    }

    public function mount(): void
    {
        $code = request()->query('code');

        if (is_string($code) && $code !== '') {
            $this->lookup($code);
        }
    }

    public function lookup(?string $value = null): void
    {
        $value ??= $this->scanned;
        $found = app(ResolveReceptionCode::class)->handle($value, auth()->user());

        if ($found === null) {
            $this->scanned = '';
            Notification::make()
                ->title('No document found')
                ->body('That code is not recognised. It may be old (revoked) or not from Lodge@Nyala.')
                ->danger()
                ->send();

            return;
        }

        $this->redirect($this->urlFor($found));
    }

    /**
     * Where a scanned code leads: the document's own page in the admin. Receipts and credit notes have no
     * page of their own, so a receipt opens the original receipt PDF and a credit note its invoice.
     */
    private function urlFor(Booking|Invoice|Quotation|Receipt|CreditNote $found): string
    {
        return match (true) {
            $found instanceof Invoice => InvoiceResource::getUrl('view', ['record' => $found]),
            $found instanceof Quotation => QuotationResource::getUrl('view', ['record' => $found]),
            $found instanceof Receipt => route('documents.show', ['receipt', $found->public_token]),
            $found instanceof CreditNote => $found->invoice_id !== null
                ? InvoiceResource::getUrl('view', ['record' => $found->invoice_id])
                : BookingResource::getUrl('view', ['record' => $found->booking_id]),
            default => BookingResource::getUrl('view', ['record' => $found]),
        };
    }
}
