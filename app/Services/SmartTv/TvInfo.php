<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Models\Amenity;
use App\Models\Setting;
use App\Models\User;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Carbon;

/**
 * TV Step 7: the Wi-Fi and Lodge Info screens. They read the same settings as the guest portal, so the TV and the
 * phone always agree and staff change them in one place. Nothing is invented: what is not set is left out.
 */
final class TvInfo
{
    /** One or more network names, separated by commas (the owner has several "Nyala …" networks). */
    public const WIFI_NAME = 'portal.wifi_name';

    public const WIFI_PASSWORD = 'portal.wifi_password';

    /**
     * @return list<string>
     */
    public function wifiNetworks(): array
    {
        $names = preg_split('/[,\n]+/', (string) Setting::get(self::WIFI_NAME)) ?: [];

        return array_values(array_unique(array_filter(array_map(fn (string $name): string => trim($name), $names))));
    }

    public function wifiPassword(): ?string
    {
        $password = Setting::get(self::WIFI_PASSWORD);

        return is_string($password) && $password !== '' ? $password : null;
    }

    public function hasWifi(): bool
    {
        return $this->wifiNetworks() !== [];
    }

    /**
     * The network names are kept with their history; the password is not written to the settings history (it is shown
     * to guests, but the history should not become a list of old passwords). The log only says who changed it.
     *
     * @param  list<string>  $networks
     */
    public function saveWifi(array $networks, ?string $newPassword, User $by): void
    {
        $names = array_values(array_unique(array_filter(array_map(fn (string $name): string => mb_substr(trim(str_replace(',', ' ', $name)), 0, 32), $networks))));

        $setting = Setting::query()->firstOrNew(['key' => self::WIFI_NAME]);
        $setting->fill(['group' => 'portal', 'label' => 'Guest portal: Wi-Fi network name', 'type' => 'string', 'value' => $names === [] ? null : implode(', ', $names), 'is_pending_client_decision' => false]);
        $setting->save();

        if ($newPassword !== null && $newPassword !== '') {
            $password = Setting::query()->firstOrNew(['key' => self::WIFI_PASSWORD]);
            $password->fill(['group' => 'portal', 'label' => 'Guest portal: Wi-Fi password', 'type' => 'string', 'value' => mb_substr($newPassword, 0, 63), 'is_pending_client_decision' => false]);
            $password->disableLogging()->save();

            activity('smart_tv')->causedBy($by)->log('Guest Wi-Fi password changed');
        }
    }

    /**
     * A QR code phones scan to join the network, as rows of "1" (dark) and "0" (light); the TV draws it.
     *
     * @return list<string>
     */
    public function wifiQr(string $network, ?string $password): array
    {
        $escape = fn (string $value): string => preg_replace('/([\\\\;,:"])/', '\\\\$1', $value) ?? $value;
        $content = $password === null
            ? 'WIFI:T:nopass;S:'.$escape($network).';;'
            : 'WIFI:T:WPA;S:'.$escape($network).';P:'.$escape($password).';;';

        return self::qrRows($content);
    }

    /**
     * Any text as a QR code, in rows of "1" (dark) and "0" (light), for the TV to draw.
     *
     * @return list<string>
     */
    public static function qrRows(string $content): array
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M(), 'UTF-8', null, false)->getMatrix();
        $rows = [];

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = '';
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row .= $matrix->get($x, $y) === 1 ? '1' : '0';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array{wifi: array{networks: list<array{name: string, qr: list<string>}>, password: ?string}, info: array<string, mixed>}
     */
    public function payload(): array
    {
        $password = $this->wifiPassword();

        return [
            'wifi' => [
                'networks' => array_map(fn (string $name): array => ['name' => $name, 'qr' => $this->wifiQr($name, $password)], $this->wifiNetworks()),
                'password' => $password,
            ],
            'info' => [
                'welcome' => $this->text('portal.welcome'),
                'check_in' => $this->time('booking.check_in_time'),
                'check_out' => $this->time('booking.check_out_time'),
                'facility_hours' => $this->text('portal.facility_hours'),
                'emergency' => $this->text('portal.emergency_contacts'),
                'phone' => $this->text('contact.phone'),
                'email' => $this->text('contact.email'),
                'website' => $this->text('contact.website'),
                // DEMO amenities are left out: the TV only shows what the lodge really offers.
                'amenities' => Amenity::query()->published()->where('is_demo', false)->get()
                    ->map(fn (Amenity $amenity): array => ['name' => $amenity->name, 'category' => $amenity->category->label()])
                    ->values()->all(),
            ],
        ];
    }

    private function text(string $key): ?string
    {
        $value = Setting::get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function time(string $key): ?string
    {
        $value = $this->text($key);

        if ($value === null) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable) {
            return $value;
        }
    }
}
