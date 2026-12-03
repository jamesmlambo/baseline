<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * APP-01: where the installed Lodge@Nyala staff app opens. Signed-out people go to the sign-in page (and come
 * back here afterwards); people who may use the admin app open it, everyone else opens the staff app.
 */
class AppStartController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(Filament::getPanel('staff')->getLoginUrl());
        }

        return redirect(Filament::getPanel($user->canAccessPanel(Filament::getPanel('admin')) ? 'admin' : 'staff')->getUrl());
    }
}
