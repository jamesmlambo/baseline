<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\RunFeatureActionRequest;
use App\Models\User;
use App\Services\Staff\Screens\StaffAppScreen;
use App\Services\Staff\Screens\StaffAppScreens;
use App\Services\Staff\StaffAppFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MP-08: staff screens described for the apps to draw. Only screens this person may open in the staff panel are
 * served (MP-07), so the panel's roles and policies stay the one place that decides access.
 */
class FeatureController extends Controller
{
    public function __construct(private readonly StaffAppFeatures $features, private readonly StaffAppScreens $screens) {}

    public function show(Request $request, string $feature): JsonResponse
    {
        $screen = $this->screenFor($request->user(), $feature);

        return new JsonResponse(['screen' => $screen->build($request->user())->toArray()]);
    }

    /**
     * Runs one button of the screen and returns its sentence with the refreshed screen. A refusal is a 422 with the
     * reason, like every other staff API write.
     */
    public function run(RunFeatureActionRequest $request, string $feature, string $action): JsonResponse
    {
        $screen = $this->screenFor($request->user(), $feature);
        $message = $screen->handle($request->user(), $action, $request->validated('item'), $request->validated('values') ?? []);

        return new JsonResponse(['message' => $message, 'screen' => $screen->build($request->user())->toArray()]);
    }

    private function screenFor(User $user, string $feature): StaffAppScreen
    {
        $allowed = collect($this->features->for($user))->contains('key', $feature);
        $screen = $allowed ? $this->screens->find($feature) : null;

        abort_if($screen === null, 404);

        return $screen;
    }
}
