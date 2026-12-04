<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Services\SmartTv\TvNews;
use Illuminate\Http\JsonResponse;

/**
 * TV-19: the website's News & Events for any paired TV. Public content only, so no stay is needed.
 */
class NewsController extends Controller
{
    public function __invoke(TvNews $news): JsonResponse
    {
        return new JsonResponse(['posts' => $news->posts()], 200, ['Cache-Control' => 'no-store']);
    }
}
