<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeature;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * MAIL-06: the AI assistant's settings, kept in the settings table (group "ai") and changed only by the
 * Administrator on Settings → AI assistant. Off by default. The API key is stored encrypted and never shown.
 */
final class AiSettings
{
    public const ENABLED = 'ai.enabled';

    public const API_KEY = 'ai.api_key';

    public const QUICK_MODEL = 'ai.quick_model';

    public const WRITING_MODEL = 'ai.writing_model';

    public const MONTHLY_CAP = 'ai.monthly_cap_usd_cents';

    public const SORT_NEW_EMAILS = 'ai.sort_new_emails';

    public function enabled(): bool
    {
        return Setting::get(self::ENABLED) === true && $this->apiKey() !== null && $this->monthlyCapUsdCents() !== null;
    }

    public function switchedOn(): bool
    {
        return Setting::get(self::ENABLED) === true;
    }

    public function apiKey(): ?string
    {
        $stored = Setting::get(self::API_KEY);

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey() !== null;
    }

    public function model(AiFeature $feature): string
    {
        $key = $feature->usesWritingModel() ? self::WRITING_MODEL : self::QUICK_MODEL;
        $default = (string) config($feature->usesWritingModel() ? 'ai.default_writing_model' : 'ai.default_quick_model');
        $chosen = Setting::get($key);

        return is_string($chosen) && array_key_exists($chosen, (array) config('ai.models')) ? $chosen : $default;
    }

    /**
     * Monthly spend cap in US cents; without one the assistant stays off.
     */
    public function monthlyCapUsdCents(): ?int
    {
        $cap = Setting::get(self::MONTHLY_CAP);

        return is_numeric($cap) && (int) $cap > 0 ? (int) $cap : null;
    }

    public function sortsNewEmails(): bool
    {
        return $this->enabled() && Setting::get(self::SORT_NEW_EMAILS) === true;
    }

    /**
     * @param  array{enabled: bool, api_key: ?string, quick_model: string, writing_model: string, monthly_cap_usd_cents: ?int, sort_new_emails: bool}  $values
     */
    public function save(array $values): void
    {
        $this->put(self::ENABLED, 'Email Centre AI assistant switched on', $values['enabled'], 'boolean');
        $this->put(self::QUICK_MODEL, 'AI model for summaries, sorting and details', $values['quick_model'], 'string');
        $this->put(self::WRITING_MODEL, 'AI model for reply drafts and wording', $values['writing_model'], 'string');
        $this->put(self::MONTHLY_CAP, 'AI monthly spend cap (US cents)', $values['monthly_cap_usd_cents'], 'integer');
        $this->put(self::SORT_NEW_EMAILS, 'AI sorts new emails as they arrive', $values['sort_new_emails'], 'boolean');

        if (filled($values['api_key'])) {
            $this->put(self::API_KEY, 'AI API key (encrypted)', Crypt::encryptString(trim((string) $values['api_key'])), 'secret');
        }
    }

    public function forgetApiKey(): void
    {
        $this->put(self::API_KEY, 'AI API key (encrypted)', null, 'secret');
    }

    private function put(string $key, string $label, mixed $value, string $type): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->fill(['group' => 'ai', 'label' => $label, 'type' => $type, 'value' => $value, 'is_pending_client_decision' => false]);

        // The key is kept out of the settings history, even encrypted; that it changed is still logged.
        if ($type === 'secret') {
            $setting->disableLogging();
            $setting->save();
            activity('settings')->performedOn($setting)->causedBy(auth()->user())->log($value === null ? 'AI API key removed' : 'AI API key changed');

            return;
        }

        $setting->save();
    }
}
