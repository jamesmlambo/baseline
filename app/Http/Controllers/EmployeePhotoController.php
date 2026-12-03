<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * WFM-01/22: employee photos are private. Only the employee themselves and people who manage staff
 * (owner, manager, administrator) may see one; nothing is served from a public folder.
 */
class EmployeePhotoController extends Controller
{
    public function __invoke(Employee $employee): BinaryFileResponse
    {
        $user = auth()->user();

        abort_if($user === null || ! $user->is_active, 403);
        abort_unless($employee->user_id === $user->id || $user->can('view', $employee), 403);

        $photo = $employee->getFirstMedia('photo');

        abort_if($photo === null, 404);

        return response()->file($photo->getPath(), [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
