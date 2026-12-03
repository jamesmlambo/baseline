<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Services\Notifications\PushAlerts;
use App\Services\Notifications\StaffAlerts;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * NOTIF-01: on every admin and staff page, checks every 15 seconds (also in a background tab) for things that
 * need someone and shows a pop-up with a sound. Guest requests and messages sound again every minute until
 * someone opens them. Which sounds play, and how loud, is set per device with the speaker button.
 */
class StaffAlertCentre extends Component
{
    /** @var array<string, list<string>> */
    public array $seen = [];

    public string $panel = 'admin';

    public int $guestChimedAt = 0;

    public function mount(StaffAlerts $alerts): void
    {
        $user = auth()->user();
        $this->panel = Filament::getCurrentPanel()?->getId() === 'staff' ? 'staff' : 'admin';
        $this->guestChimedAt = now()->getTimestamp();

        if ($user instanceof User) {
            $this->seen = $alerts->snapshot($user);
            PushAlerts::sawOnScreen($user, $this->seen);
        }
    }

    /**
     * @param  bool  $visible  whether the page is on screen (a phone app in the background keeps checking for a while)
     */
    public function check(StaffAlerts $alerts, bool $visible = true): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $now = $alerts->snapshot($user);
        $new = $alerts->newAlerts($this->seen, $now, $user, $this->panel);

        foreach ($new as $alert) {
            $notification = Notification::make()
                ->title($alert['title'])
                ->body($alert['body'])
                ->icon($alert['urgent'] ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-bell-alert');

            if ($alert['urgent']) {
                $notification->danger()->persistent();
            } else {
                $notification->warning();
            }

            if ($alert['url'] !== null) {
                $notification->actions([Action::make('open')->label('Open')->url($alert['url'])]);
            }

            $notification->send();
        }

        if ($new !== []) {
            if (in_array($new[0]['sound'], ['guest', 'urgent'], true)) {
                $this->guestChimedAt = now()->getTimestamp();
            }

            // The same key in every open tab, so the sound plays once even with several tabs open.
            $this->dispatch('lodge-alert', sound: $new[0]['sound'], key: md5(json_encode(array_map(fn (string $kind): array => $now[$kind] ?? [], array_column($new, 'kind')))), repeat: false);
        } elseif ($alerts->guestsWaiting($now) && now()->getTimestamp() - $this->guestChimedAt >= StaffAlerts::REPEAT_SECONDS) {
            $this->guestChimedAt = now()->getTimestamp();
            $this->dispatch('lodge-alert', sound: 'guest', key: 'repeat-'.intdiv(now()->getTimestamp(), StaffAlerts::REPEAT_SECONDS), repeat: true);
        }

        $this->seen = $now;

        // On screen, this person has now seen these alerts, so the phone gets no push for them (NOTIF-02).
        if ($visible) {
            PushAlerts::sawOnScreen($user, $now);
        }
    }

    public function render(): View
    {
        return view('livewire.staff-alert-centre', ['enabled' => auth()->check()]);
    }
}
