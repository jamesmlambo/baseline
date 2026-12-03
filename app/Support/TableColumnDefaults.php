<?php

declare(strict_types=1);

namespace App\Support;

use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Standard list behaviour everywhere (client request, 3 Dec 2026): every text column that shows a real,
 * unencrypted database field can be sorted (names, dates, numbers, statuses), and every such text field
 * can be searched from the list's search box. Columns that are worked out (e.g. "Where"), encrypted
 * (phone numbers, ID numbers, addresses) or reached through anything other than a single "belongs to"
 * link are left alone. A screen that sets sortable() or searchable() itself keeps its own choice.
 */
final class TableColumnDefaults
{
    /** @var array<string, array<string, string>> table => [column => type] */
    private static array $columns = [];

    private const TEXT_TYPES = ['varchar', 'text', 'bpchar', 'char', 'citext', 'character varying', 'character'];

    public static function register(): void
    {
        TextColumn::configureUsing(function (TextColumn $column): void {
            $column->sortable(fn (): bool => self::field($column) !== null);
            $column->searchable(fn (): bool => in_array(self::field($column)['type'] ?? null, self::TEXT_TYPES, true));
        });
    }

    /**
     * The database field behind a column, if it is a plain or "belongs to" field that is not encrypted.
     *
     * @return array{table: string, column: string, type: string}|null
     */
    public static function field(TextColumn $column): ?array
    {
        try {
            $modelClass = $column->getTable()->getModel();

            if ($modelClass === null || ! is_subclass_of($modelClass, Model::class)) {
                return null;
            }

            /** @var Model $model */
            $model = new $modelClass;
            $name = $column->getName();

            if (str_contains($name, '.')) {
                [$relation, $attribute] = explode('.', $name, 2);

                if (str_contains($attribute, '.') || ! method_exists($model, $relation)) {
                    return null;
                }

                $link = $model->{$relation}();

                if (! $link instanceof BelongsTo) {
                    return null;
                }

                $model = $link->getRelated();
                $name = $attribute;
            }

            $cast = $model->getCasts()[$name] ?? null;

            if (is_string($cast) && str_starts_with($cast, 'encrypted')) {
                return null;
            }

            $type = self::columnsOf($model->getTable())[$name] ?? null;

            return $type === null ? null : ['table' => $model->getTable(), 'column' => $name, 'type' => $type];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    private static function columnsOf(string $table): array
    {
        return self::$columns[$table] ??= collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $column): array => [$column['name'] => strtolower((string) $column['type_name'])])
            ->all();
    }
}
