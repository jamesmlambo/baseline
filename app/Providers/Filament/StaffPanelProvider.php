<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Pages\RoomInspectionChecklist;
use App\Filament\Resources\RoomInspections\RoomInspectionResource;
use App\Filament\Resources\RoomProblems\RoomProblemResource;
use App\Livewire\StaffAlertCentre;
use App\Support\PanelTheme;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;

class StaffPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('staff')
            ->path('staff')
            ->brandName('Lodge@Nyala · Staff')
            ->favicon(asset('images/favicon-32.png'))
            ->brandLogo(fn (): View => view('filament.brand-logo', ['tag' => 'Staff']))
            ->brandLogoHeight('2.5rem')
            ->font('Manrope')
            ->serifFont('Newsreader')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()])
            ->colors([
                'primary' => PanelTheme::primary(),
                'gray' => Color::Stone,
            ])
            ->discoverResources(in: app_path('Filament/Staff/Resources'), for: 'App\Filament\Staff\Resources')
            ->discoverPages(in: app_path('Filament/Staff/Pages'), for: 'App\Filament\Staff\Pages')
            // Shared with the admin panel: an inspector only has this site.
            ->resources([
                RoomInspectionResource::class,
                RoomProblemResource::class,
            ])
            ->pages([
                Dashboard::class,
                RoomInspectionChecklist::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Staff/Widgets'), for: 'App\Filament\Staff\Widgets')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.partials.app-head')->render())
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.partials.alert-sounds')->render())
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => view('filament.partials.install-app', ['variant' => 'login'])->render())
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.partials.install-app', ['variant' => 'banner'])->render())
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.partials.sound-switch')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => Blade::render('@livewire($component)', ['component' => StaffAlertCentre::class]))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
