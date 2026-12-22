<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Enums\CardType;
use App\Enums\PaymentRecordStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\Gateways\PayfastGateway;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The short stop between our booking page and PayFast (PAY-05): it posts the signed PayFast form for the guest.
 * Reached only through a signed link made when the payment started, and only while that payment is still open.
 */
class PayfastRedirectController extends Controller
{
    public function __invoke(Request $request, string $reference, PaymentGatewayManager $gateways): View
    {
        try {
            $gateway = $gateways->driver('payfast');
        } catch (InvalidArgumentException) {
            abort(404);
        }

        abort_unless($gateway instanceof PayfastGateway, 404);

        $payment = Payment::query()
            ->where('gateway', 'payfast')
            ->where('gateway_reference', $reference)
            ->where('status', PaymentRecordStatus::Initiated)
            ->firstOrFail();

        $returnUrl = (string) $request->query('return');
        $cancelUrl = (string) $request->query('cancel');

        $card = CardType::tryFrom((string) $request->query('card')) ?? CardType::Credit;

        abort_unless(Str::startsWith($returnUrl, url('/')) && Str::startsWith($cancelUrl, url('/')), 404);

        return view('site.payments.payfast-redirect', [
            'action' => $gateway->processUrl(),
            'fields' => $gateway->checkoutFields($payment, $returnUrl, $cancelUrl, $card),
            'payment' => $payment,
        ]);
    }
}
