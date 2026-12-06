<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * WFM-01/22: employee photos are private. Only the employee themselves and people who manage staff
 * (owner, manager, administrator) may see one; nothing is served from a public folder. With ?waiting=1 it is the new
 * photo the employee sent for approval (EMP-01), so whoever approves it sees it first.
 */
class EmployeePhotoController extends Controller
{
    public function __invoke(Request $request, Employee $employee): StreamedResponse
    {
        $user = $request->user();

        abort_if($user === null || ! $user->is_active, 403);
        abort_unless($employee->user_id === $user->id || $user->can('view', $employee), 403);

        $photo = $employee->getFirstMedia($request->boolean('waiting') ? 'pending_photo' : 'photo');

        abort_if($photo === null, 404);

        return Storage::disk($photo->disk)->response($photo->getPathRelativeToRoot(), null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
