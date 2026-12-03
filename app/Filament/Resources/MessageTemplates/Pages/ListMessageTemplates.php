<?php

declare(strict_types=1);

namespace App\Filament\Resources\MessageTemplates\Pages;

use App\Enums\MessageChannel;
use App\Enums\MessageClassification;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Models\MessageTemplate;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;

class ListMessageTemplates extends ListRecords
{
    protected static string $resource = MessageTemplateResource::class;

    /**
     * MAIL-02: email templates for the Email Centre. Placeholders: {{ guest_first_name }}, {{ guest_name }},
     * {{ staff_name }}, {{ booking_reference }}.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New email template')
                ->modalHeading('New email template')
                ->schema([
                    TextInput::make('name')->required()->maxLength(120),
                    Textarea::make('body')->label('Text')->required()->rows(8)->maxLength(5000)
                        ->helperText('Placeholders you can use: {{ guest_first_name }}, {{ guest_name }}, {{ staff_name }}, {{ booking_reference }}. Staff can still change the text before sending.'),
                ])
                ->mutateDataUsing(fn (array $data): array => [
                    ...$data,
                    'key' => $this->uniqueKey((string) $data['name']),
                    'channel' => MessageChannel::Email,
                    'language' => 'en',
                    'classification' => MessageClassification::Operational,
                    'is_critical' => false,
                    'is_active' => true,
                    'cost_estimate_cents' => 0,
                ]),
        ];
    }

    private function uniqueKey(string $name): string
    {
        $base = 'email.'.Str::limit(Str::slug($name, '_'), 50, '');
        $key = $base;
        $n = 2;

        while (MessageTemplate::query()->where('key', $key)->where('channel', MessageChannel::Email)->exists()) {
            $key = $base.'_'.$n++;
        }

        return $key;
    }
}
