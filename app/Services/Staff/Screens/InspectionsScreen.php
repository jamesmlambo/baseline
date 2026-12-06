<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Models\Inspection;
use App\Models\User;
use App\Services\Housekeeping\Inspections;

/**
 * MP-08 / HK-05: inspections waiting to be scored, and scoring them, as on the staff website's Inspections, with the
 * same Inspections rules (an inspector never scores their own cleaning; a low score sends it back as rework).
 */
final class InspectionsScreen extends StaffAppScreen
{
    public function __construct(private readonly Inspections $inspections) {}

    public function key(): string
    {
        return 'inspections';
    }

    public function build(User $user): StaffScreen
    {
        $waiting = Inspection::query()->pending()->with(['room', 'task.completer'])->orderBy('created_at')->get();

        return (new StaffScreen('Inspections', $waiting->isEmpty() ? 'Nothing waiting' : $waiting->count().' waiting'))
            ->refreshEvery(60)
            ->list($waiting->map(fn (Inspection $inspection): array => [
                'id' => (string) $inspection->getKey(),
                'title' => $inspection->room?->name ?? $inspection->task->locationLabel(),
                'subtitle' => collect([$inspection->task->title, $inspection->task->completer?->name ? 'Cleaned by '.$inspection->task->completer->name : null])->filter()->implode(' · '),
                'meta' => $inspection->created_at->diffForHumans(short: true),
                'icon' => 'clipboard-document-check',
                'actions' => $user->can('inspect', $inspection) ? [StaffScreen::button('inspect', 'Inspect', $this->fields($inspection))] : [],
            ])->all(), empty: 'No rooms are waiting for inspection.');
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        if ($action !== 'inspect') {
            $this->refuse();
        }

        $inspection = Inspection::query()->pending()->find($item) ?? $this->refuse('This inspection is no longer waiting.');
        $scores = [];

        foreach (array_values($this->inspections->criteriaFor($inspection)) as $index => $criterion) {
            $scores[$criterion] = [
                'score' => $values["score_{$index}"] ?? null,
                'comment' => filled($values["comment_{$index}"] ?? null) ? mb_substr((string) $values["comment_{$index}"], 0, 255) : null,
            ];
        }

        $notes = filled($values['notes'] ?? null) ? mb_substr((string) $values['notes'], 0, 2000) : null;

        return $this->attempt(fn () => $this->inspections->record($inspection, $user, $scores, $notes), 'Inspection recorded');
    }

    /**
     * One score (0 to the scale's top) and an optional comment per criterion, then overall notes, as on the web.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(Inspection $inspection): array
    {
        $scale = array_combine(range(0, $inspection->scale_max), array_map('strval', range(0, $inspection->scale_max)));
        $fields = [];

        foreach (array_values($this->inspections->criteriaFor($inspection)) as $index => $criterion) {
            $fields[] = StaffScreen::field("score_{$index}", $criterion, 'select', required: true, options: $scale, help: $index === 0 ? "Below {$inspection->pass_mark} fails and goes back to the cleaner." : null);
            $fields[] = StaffScreen::field("comment_{$index}", "{$criterion}: comment", 'text');
        }

        $fields[] = StaffScreen::field('notes', 'Overall notes', 'textarea');

        return $fields;
    }
}
