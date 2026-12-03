<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tv\PairingStatusRequest;
use App\Http\Requests\Tv\StartPairingRequest;
use App\Services\SmartTv\DevicePairing;
use Illuminate\Http\JsonResponse;

/**
 * TV-02: a new TV gets a code to show, then asks until staff have paired it and it can collect its token.
 */
class PairingController extends Controller
{
    public function __construct(private readonly DevicePairing $pairing) {}

    public function start(StartPairingRequest $request): JsonResponse
    {
        $started = $this->pairing->start($request->validated());

        return new JsonResponse([
            'pairing_id' => $started['pairing_id'],
            'code' => $started['code'],
            'secret' => $started['secret'],
            'expires_at' => $started['expires_at']->toIso8601String(),
        ], 201);
    }

    public function status(PairingStatusRequest $request): JsonResponse
    {
        $result = $this->pairing->collect((string) $request->validated('pairing_id'), (string) $request->validated('secret'));

        return new JsonResponse($result, $result['status'] === 'expired' ? 410 : 200);
    }
}
