<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Enums\CardType;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Services\Payments\CheckoutSession;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Exceptions\InvalidWebhookSignature;
use App\Services\Payments\GatewayEvent;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * PayFast (PAY-05), following https://developers.payfast.co.za/docs (custom integration, read 21 Dec 2026).
 *
 * The guest's browser posts a signed form to PayFast's hosted page (PAY-09: card and bank details are entered
 * only there). PayFast then posts an Instant Transaction Notification (ITN) to our webhook. An ITN counts only
 * after our merchant ID, PayFast's signature (salted with the secret passphrase) and PayFast's own server
 * confirming the data ("VALID") all pass. The amount is compared by the webhook pipeline.
 *
 * PayFast's fourth recommended check, the sender's address, is not enforced: on 21 Dec 2026 the first live ITN came
 * from 13.245.74.88 (Amazon, Cape Town), which is neither in PayFast's published ranges nor behind its hostnames.
 * The owner chose to rely on the server confirmation instead. An address outside the published ranges is logged.
 */
class PayfastGateway implements PaymentGateway
{
    /** PayFast's published ITN source ranges ("Ports and IP addresses"). Used only to log senders outside them. */
    public const SOURCE_RANGES = [
        '197.97.145.144/28',
        '41.74.179.192/27',
        '102.216.36.0/28',
        '102.216.36.128/28',
        '144.126.193.139/32',
    ];

    /** What a booking in PayFast test mode is charged: R5, PayFast's minimum. */
    public const TEST_AMOUNT_CENTS = 500;

    public function __construct()
    {
        if (! self::configured()) {
            throw new RuntimeException('PayFast is not set up: merchant ID, merchant key and passphrase are all required.');
        }

        if (self::sandbox() && app()->isProduction()) {
            throw new RuntimeException('The PayFast sandbox must never be used on the live site.');
        }
    }

    public static function configured(): bool
    {
        return filled(config('payments.gateways.payfast.merchant_id'))
            && filled(config('payments.gateways.payfast.merchant_key'))
            && filled(config('payments.gateways.payfast.passphrase'));
    }

    public static function sandbox(): bool
    {
        return config('payments.gateways.payfast.sandbox') !== false;
    }

    public function name(): string
    {
        return 'payfast';
    }

    /**
     * PayFast takes a form POST, so the guest first goes to our own page, which posts the signed form for them.
     */
    public function createCheckout(Payment $payment, string $returnUrl, string $cancelUrl, CardType $card = CardType::Credit): CheckoutSession
    {
        $reference = 'pf_'.Str::lower(Str::random(24));

        return new CheckoutSession(
            redirectUrl: URL::temporarySignedRoute('payments.payfast.redirect', now()->addHour(), [
                'reference' => $reference,
                'return' => $returnUrl,
                'cancel' => $cancelUrl,
                'card' => $card->value,
            ]),
            gatewayReference: $reference,
        );
    }

    public function processUrl(): string
    {
        return 'https://'.$this->host().'/eng/process';
    }

    /**
     * The checkout form, in PayFast's documented field order, with its signature last.
     * "payment_method" locks PayFast's page to the kind of card the guest chose, so EFT and the rest are not shown.
     * No guest name, e-mail or phone is sent: PayFast asks the payer for what it needs.
     *
     * @return array<string, string>
     */
    public function checkoutFields(Payment $payment, string $returnUrl, string $cancelUrl, CardType $card = CardType::Credit): array
    {
        $fields = [
            'merchant_id' => (string) config('payments.gateways.payfast.merchant_id'),
            'merchant_key' => (string) config('payments.gateways.payfast.merchant_key'),
            'return_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
            'notify_url' => route('webhooks.payments', 'payfast'),
            'm_payment_id' => (string) $payment->gateway_reference,
            'amount' => number_format($payment->amount_cents->cents / 100, 2, '.', ''),
            'item_name' => Str::limit('Booking '.$payment->payer_reference, 100, ''),
            'payment_method' => $card->payfastCode(),
        ];

        $fields['signature'] = md5($this->parameterString($fields, trim: true).'&passphrase='.urlencode(trim($this->passphrase())));

        return $fields;
    }

    public function parseWebhook(Request $request): GatewayEvent
    {
        $pairs = $this->postedPairs($request->getContent());

        if (($pairs['merchant_id'] ?? null) !== (string) config('payments.gateways.payfast.merchant_id')) {
            throw new InvalidWebhookSignature('PayFast ITN for another merchant.');
        }

        // As PayFast's own sample: every field received before "signature", in the order received.
        $unsigned = [];

        foreach ($pairs as $key => $value) {
            if ($key === 'signature') {
                break;
            }

            $unsigned[$key] = $value;
        }

        $parameterString = $this->parameterString($unsigned, trim: false, skipBlank: false);
        $expected = md5($parameterString.'&passphrase='.urlencode($this->passphrase()));

        if (! hash_equals($expected, (string) ($pairs['signature'] ?? ''))) {
            throw new InvalidWebhookSignature('PayFast ITN signature mismatch.');
        }

        if (! IpUtils::checkIp((string) $request->ip(), self::SOURCE_RANGES)) {
            Log::info('PayFast ITN from an address outside PayFast\'s published ranges; accepted only if PayFast confirms it.', ['ip' => $request->ip()]);
        }

        $confirmation = Http::timeout(15)
            ->withBody($parameterString, 'application/x-www-form-urlencoded')
            ->post('https://'.$this->host().'/eng/query/validate');

        if (trim($confirmation->body()) !== 'VALID') {
            throw new InvalidWebhookSignature('PayFast did not confirm the ITN.');
        }

        $status = (string) ($pairs['payment_status'] ?? '');

        return new GatewayEvent(
            eventId: 'pf_'.($pairs['pf_payment_id'] ?? '').'_'.Str::lower($status),
            type: match ($status) {
                'COMPLETE' => GatewayEvent::SUCCEEDED,
                'FAILED' => GatewayEvent::FAILED,
                'CANCELLED' => GatewayEvent::CANCELLED,
                default => 'payfast.'.Str::lower($status),
            },
            gatewayReference: (string) ($pairs['m_payment_id'] ?? ''),
            amountCents: self::toCents((string) ($pairs['amount_gross'] ?? '0')),
            occurredAt: CarbonImmutable::now(),
            payload: array_intersect_key($pairs, array_flip([
                'm_payment_id', 'pf_payment_id', 'payment_status', 'item_name', 'amount_gross', 'amount_fee', 'amount_net', 'merchant_id',
            ])),
        );
    }

    /**
     * Refund through PayFast's Refunds API, only where PayFast can send the money back to the way it was paid.
     * Where PayFast would need the payer's bank details (BANK_PAYOUT), staff refund in the PayFast dashboard.
     */
    public function refund(Payment $payment, Money $amount): string
    {
        $pfPaymentId = PaymentWebhookEvent::query()
            ->where('payment_id', $payment->id)
            ->where('gateway', 'payfast')
            ->where('event_type', GatewayEvent::SUCCEEDED)
            ->latest('id')
            ->value('payload')['pf_payment_id'] ?? null;

        if (blank($pfPaymentId)) {
            throw new RuntimeException('PayFast\'s transaction number for this payment is not known, so it cannot be refunded automatically.');
        }

        $query = $this->api('get', "refunds/query/{$pfPaymentId}");
        $option = $amount->cents === $payment->amount_cents->cents ? 'refund_full' : 'refund_partial';

        if (($query->json('status') !== 'REFUNDABLE') || $query->json("{$option}.method") !== 'PAYMENT_SOURCE') {
            throw new RuntimeException('PayFast cannot refund this payment automatically. Refund it in the PayFast dashboard, then record it here.');
        }

        $response = $this->api('post', "refunds/{$pfPaymentId}", [
            'amount' => $amount->cents,
            'reason' => 'Refund for booking '.$payment->payer_reference,
            'notify_buyer' => 1,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('PayFast refused the refund (HTTP '.$response->status().').');
        }

        return 'payfast_refund_'.$pfPaymentId.'_'.now()->format('YmdHis');
    }

    public static function toCents(string $rand): int
    {
        return (int) round(((float) $rand) * 100);
    }

    /**
     * @param  array<string, string|int>  $body
     */
    private function api(string $method, string $path, array $body = []): Response
    {
        $headers = [
            'merchant-id' => (string) config('payments.gateways.payfast.merchant_id'),
            'version' => 'v1',
            'timestamp' => now('Africa/Johannesburg')->format('Y-m-d\TH:i:sP'),
        ];

        $signed = array_merge($headers, array_map('strval', $body), ['passphrase' => $this->passphrase()]);
        ksort($signed);
        $headers['signature'] = md5($this->parameterString($signed, trim: false));

        $url = 'https://api.payfast.co.za/'.$path.(self::sandbox() ? '?testing=true' : '');
        $request = Http::withHeaders($headers)->acceptJson()->timeout(20);

        return $method === 'post' ? $request->asJson()->post($url, $body) : $request->get($url);
    }

    /**
     * name=value pairs joined by "&", values URL-encoded as PayFast requires (spaces as "+", upper-case hex).
     *
     * @param  array<string, string>  $fields
     */
    private function parameterString(array $fields, bool $trim, bool $skipBlank = true): string
    {
        $pairs = [];

        foreach ($fields as $key => $value) {
            $value = $trim ? trim($value) : $value;

            if ($skipBlank && $value === '') {
                continue;
            }

            $pairs[] = $key.'='.urlencode($value);
        }

        return implode('&', $pairs);
    }

    /**
     * The ITN fields in the order PayFast sent them; the signature is checked against that order.
     *
     * @return array<string, string>
     */
    private function postedPairs(string $body): array
    {
        $pairs = [];

        foreach (explode('&', $body) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $pairs[urldecode($key)] = urldecode($value);
        }

        return $pairs;
    }

    private function host(): string
    {
        return self::sandbox() ? 'sandbox.payfast.co.za' : 'www.payfast.co.za';
    }

    private function passphrase(): string
    {
        return (string) config('payments.gateways.payfast.passphrase');
    }
}
