<?php

declare(strict_types=1);

namespace App\Filament\Resources\Quotations\Pages;

use App\Actions\Bookings\Data\GuestDetails;
use App\Filament\Concerns\StartsFromEmail;
use App\Filament\Forms\DiscountFields;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Models\Quotation;
use App\Services\Finance\DocumentIssuer;
use App\Services\Finance\QuotationDelivery;
use App\Support\BillTo;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CreateQuotation extends CreateRecord
{
    use StartsFromEmail;

    protected static string $resource = QuotationResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            $quotation = app(DocumentIssuer::class)->quotationForCustomer(
                ['name' => (string) $data['recipient_name'], 'email' => $data['recipient_email'] ?? null, 'phone' => $data['recipient_phone'] ?? null],
                QuotationResource::buildLines($data),
                (int) $data['valid_days'],
                $data['notes'] ?? null,
                auth()->user(),
                QuotationResource::items($data),
                DiscountFields::fromData($data),
                BillTo::fromDetails(GuestDetails::fromArray($data), $data['recipient_email'] ?? null, $data['recipient_phone'] ?? null),
            );
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Quotation not created')->body($exception->getMessage())->danger()->send();

            throw new Halt;
        }

        $quotation->forceFill(['include_bank_details' => (bool) ($data['add_bank_details'] ?? false)])->save();

        if ($data['send_email'] ?? false) {
            $this->emailToCustomer($quotation, $data['message'] ?? null);
        }

        return $quotation;
    }

    private function emailToCustomer(Quotation $quotation, ?string $message): void
    {
        if (blank($quotation->recipient_email)) {
            Notification::make()->title('Not emailed')->body('No email address was given. Use Email on the quotation to send it.')->warning()->send();

            return;
        }

        try {
            app(QuotationDelivery::class)->email($quotation, $quotation->recipient_email, auth()->user(), $message);
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title('Not emailed')->body($exception->getMessage())->warning()->send();
        }
    }

    public function mount(): void
    {
        parent::mount();

        if (($conversation = $this->startingConversation()) !== null) {
            $guest = $this->guestFromEmail($conversation);
            $this->prefillFromEmail(['recipient_name' => trim($guest['first_name'].' '.$guest['last_name']), 'recipient_email' => $guest['email'], ...array_intersect_key($this->detailsFromEmail($conversation), ['arrival' => true, 'departure' => true])]);
        }
    }

    /**
     * MAIL-03: a quotation made from an email is linked to that conversation.
     */
    protected function afterCreate(): void
    {
        /** @var Quotation $quotation */
        $quotation = $this->getRecord();
        $this->linkToEmail($quotation);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Quotation created';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
