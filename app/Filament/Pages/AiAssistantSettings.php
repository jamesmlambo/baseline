<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\AiFeature;
use App\Models\AiCall;
use App\Models\Setting;
use App\Services\Ai\AiSettings;
use App\Services\MailCentre\MailboxAccess;
use App\Services\Messaging\SpendGuard;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * MAIL-06: the Administrator switches the Email Centre's AI assistant on or off, enters the API key (stored
 * encrypted, never shown again), chooses the models and sets the monthly spending limit. Off by default.
 */
class AiAssistantSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'AI assistant';

    protected static ?string $title = 'AI assistant for the Email Centre';

    protected static ?string $slug = 'ai-assistant';

    protected string $view = 'filament.pages.ai-assistant-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && MailboxAccess::managesSettings($user);
    }

    public function mount(): void
    {
        $settings = app(AiSettings::class);

        $this->form->fill([
            'enabled' => $settings->switchedOn(),
            'api_key' => null,
            'quick_model' => $settings->model(AiFeature::Summarise),
            'writing_model' => $settings->model(AiFeature::DraftReply),
            'monthly_cap_usd_cents' => $settings->monthlyCapUsdCents(),
            'sort_new_emails' => Setting::get(AiSettings::SORT_NEW_EMAILS) === true,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $models = collect((array) config('ai.models'))->map(fn (array $model): string => $model['label'])->all();
        $hasKey = app(AiSettings::class)->hasApiKey();

        return $schema->statePath('data')->components([
            Section::make('Switch')->schema([
                Toggle::make('enabled')->label('AI assistant switched on')
                    ->helperText('Staff see Summarise, Sort, Pick out details, Draft a reply and Improve wording in the Email Centre. The AI never sends anything; staff read and edit every draft.'),
                Toggle::make('sort_new_emails')->label('Sort new emails as they arrive')
                    ->helperText('Each new conversation is labelled (enquiry, booking change, payment, complaint, other; urgent or not) without anyone pressing a button. This makes a paid call for every new conversation.'),
            ]),
            Section::make('Provider')->schema([
                TextInput::make('api_key')->label('Anthropic API key')->password()->autocomplete('new-password')
                    ->placeholder($hasKey ? 'A key is saved. Leave empty to keep it.' : 'Paste the key')
                    ->helperText('Stored encrypted and never shown again.'),
                Select::make('quick_model')->label('Model for summaries, sorting and details')->options($models)->required()->selectablePlaceholder(false),
                Select::make('writing_model')->label('Model for reply drafts and wording')->options($models)->required()->selectablePlaceholder(false),
                TextInput::make('monthly_cap_usd_cents')->label('Monthly spending limit (US cents)')->integer()->minValue(1)->maxValue(100_000)
                    ->required(fn ($get): bool => (bool) $get('enabled'))
                    ->helperText('The provider bills in US dollars; 1000 = US$10. The owner gets an email at 80%. At 100% the assistant stops until next month.'),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        if ($data['enabled'] && ! app(AiSettings::class)->hasApiKey() && blank($data['api_key'])) {
            Notification::make()->warning()->title('Enter the API key to switch the assistant on')->send();

            return;
        }

        app(AiSettings::class)->save([
            'enabled' => (bool) $data['enabled'],
            'api_key' => filled($data['api_key']) ? (string) $data['api_key'] : null,
            'quick_model' => (string) $data['quick_model'],
            'writing_model' => (string) $data['writing_model'],
            'monthly_cap_usd_cents' => filled($data['monthly_cap_usd_cents']) ? (int) $data['monthly_cap_usd_cents'] : null,
            'sort_new_emails' => (bool) $data['sort_new_emails'],
        ]);

        $this->data['api_key'] = null;
        Notification::make()->success()->title('AI assistant settings saved')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('forgetKey')->label('Remove API key')->color('danger')->requiresConfirmation()
                ->modalDescription('The assistant stops working until a new key is entered.')
                ->visible(fn (): bool => app(AiSettings::class)->hasApiKey())
                ->action(function (): void {
                    app(AiSettings::class)->forgetApiKey();
                    Notification::make()->success()->title('API key removed')->send();
                }),
        ];
    }

    /**
     * @return array{spent: string, cap: ?string, percent: ?int, calls: int, failed: int}
     */
    public function usage(): array
    {
        $spend = app(SpendGuard::class);
        $dollars = fn (int $micro): string => 'US$'.number_format($micro / 1_000_000, 2);
        $calls = AiCall::query()->where('created_at', '>=', now()->startOfMonth());

        return [
            'spent' => $dollars($spend->aiSpentThisMonthMicroUsd()),
            'cap' => ($cap = $spend->aiCapMicroUsd()) === null ? null : $dollars($cap),
            'percent' => $spend->aiPercentUsed(),
            'calls' => (clone $calls)->where('status', AiCall::STATUS_OK)->count(),
            'failed' => (clone $calls)->where('status', AiCall::STATUS_FAILED)->count(),
        ];
    }
}
