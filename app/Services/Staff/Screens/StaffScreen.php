<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

/**
 * MP-08: one staff app screen, described in a few building blocks that every app can draw the same way: summary
 * figures ("stats"), lists of rows, notices and plain text, plus actions (buttons, with an optional form). A new
 * staff feature only needs a server class that fills one of these; the apps need no update to show it.
 *
 * Tones are "good", "warn", "urgent", "info" or null. Field types are text, textarea, date, time, number, phone,
 * email, select and toggle; an app shows a type it does not know as a text box.
 */
final class StaffScreen
{
    /** @var list<array<string, mixed>> */
    private array $blocks = [];

    /** @var list<array<string, mixed>> */
    private array $actions = [];

    private ?int $refresh = null;

    public function __construct(private readonly string $title, private readonly ?string $subtitle = null) {}

    /**
     * @param  list<array{label: string, value: string, tone?: string|null}>  $items
     */
    public function stats(array $items): self
    {
        $this->blocks[] = ['type' => 'stats', 'items' => array_values($items)];

        return $this;
    }

    /**
     * Rows: title, and optionally id, subtitle, meta (small text on the right), badge {label, tone}, icon (a Heroicon
     * name), warning (red text, e.g. allergens), highlight (bool), muted
     * (bool) and actions (each like {@see action()}, run for that row's id).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function list(array $items, ?string $title = null, string $empty = 'Nothing here yet.'): self
    {
        $this->blocks[] = ['type' => 'list', 'title' => $title, 'empty' => $empty, 'items' => array_values($items)];

        return $this;
    }

    /** Asks the app to reload the screen every so many seconds while it is open, like a polling web table. */
    public function refreshEvery(int $seconds): self
    {
        $this->refresh = max(10, $seconds);

        return $this;
    }

    public function notice(string $text, string $tone = 'info'): self
    {
        $this->blocks[] = ['type' => 'notice', 'tone' => $tone, 'text' => $text];

        return $this;
    }

    public function text(string $text, ?string $title = null): self
    {
        $this->blocks[] = ['type' => 'text', 'title' => $title, 'text' => $text];

        return $this;
    }

    /**
     * A button for the whole screen. With fields, the app shows them as a form first.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public function action(string $key, string $label, array $fields = [], string $style = 'primary', ?string $confirm = null): self
    {
        $this->actions[] = self::button($key, $label, $fields, $style, $confirm);

        return $this;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array{key: string, label: string, style: string, confirm: string|null, fields: list<array<string, mixed>>}
     */
    public static function button(string $key, string $label, array $fields = [], string $style = 'primary', ?string $confirm = null): array
    {
        return ['key' => $key, 'label' => $label, 'style' => $style, 'confirm' => $confirm, 'fields' => array_values($fields)];
    }

    /**
     * @param  array<string, string>  $options  value => label, for type "select"
     * @return array<string, mixed>
     */
    public static function field(string $name, string $label, string $type = 'text', bool $required = false, array $options = [], mixed $value = null, ?string $help = null): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'type' => $type,
            'required' => $required,
            'options' => collect($options)->map(fn (string $text, string|int $option): array => ['value' => (string) $option, 'label' => $text])->values()->all(),
            'value' => $value,
            'help' => $help,
        ];
    }

    /**
     * @return array{title: string, subtitle: string|null, refresh: int|null, blocks: list<array<string, mixed>>, actions: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'subtitle' => $this->subtitle, 'refresh' => $this->refresh, 'blocks' => $this->blocks, 'actions' => $this->actions];
    }
}
