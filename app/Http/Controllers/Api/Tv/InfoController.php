<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Services\SmartTv\TvInfo;
use Illuminate\Http\JsonResponse;

/**
 * TV Step 7: the Wi-Fi details (with a QR code per network) and the lodge information, for any paired TV. Nothing
 * about the guest is included, so it works in an empty room too.
 */
class InfoController extends Controller
{
    public function __invoke(TvInfo $info): JsonResponse
    {
        return new JsonResponse($info->payload(), 200, ['Cache-Control' => 'no-store']);
    }
}
