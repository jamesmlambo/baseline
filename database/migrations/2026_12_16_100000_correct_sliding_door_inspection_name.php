<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client correction (3 Dec 2026): the maintenance check is "Inspect Family Luxury Room and Vista sliding
 * door alignment", not "Family Lux and ULT". Renames the check, its item in the combined room inspection,
 * and open tasks that still carry the old wording. Finished tasks keep what was recorded.
 */
return new class extends Migration
{
    private const OLD = 'Inspect Family Lux and ULT sliding door alignment';

    private const NEW = 'Inspect Family Luxury Room and Vista sliding door alignment';

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD);
    }

    private function rename(string $from, string $to): void
    {
        DB::table('task_definitions')->where('name', $from)->update(['name' => $to]);

        DB::table('task_definitions')->whereNotNull('checklist')->whereRaw('checklist::text like ?', ['%'.$from.'%'])->orderBy('id')
            ->each(fn (object $row) => DB::table('task_definitions')->where('id', $row->id)
                ->update(['checklist' => str_replace(json_encode($from), json_encode($to), $row->checklist)]));

        DB::table('tasks')->whereNotIn('status', ['done', 'cancelled'])->where('title', 'like', $from.'%')->orderBy('id')
            ->each(fn (object $row) => DB::table('tasks')->where('id', $row->id)
                ->update(['title' => $to.substr($row->title, strlen($from))]));

        DB::table('tasks')->whereNotIn('status', ['done', 'cancelled'])->whereNotNull('checklist')->whereRaw('checklist::text like ?', ['%'.$from.'%'])->orderBy('id')
            ->each(fn (object $row) => DB::table('tasks')->where('id', $row->id)
                ->update(['checklist' => str_replace(json_encode($from), json_encode($to), $row->checklist)]));
    }
};
