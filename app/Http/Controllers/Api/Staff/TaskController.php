<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CompleteTaskRequest;
use App\Http\Requests\Staff\TaskProgressRequest;
use App\Http\Resources\Staff\V1\TaskResource;
use App\Models\Task;
use App\Services\Housekeeping\MyTasks;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\StaffSync;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * MP-02: a worker's own tasks in the staff apps: the same lists as the staff web page and the same TaskManager
 * rules (checklist, notes, photos, inspection) for starting, updating and finishing them.
 */
class TaskController extends Controller
{
    /**
     * MP-05: with `?since=` (the `next_since` from the last sync) the answer is every task of theirs changed since
     * then, whatever its list, plus the ids that left their list. Without it, one list in full.
     */
    public function index(Request $request, MyTasks $tasks, StaffSync $sync): JsonResponse
    {
        $input = $request->validate([
            'list' => ['sometimes', Rule::in(MyTasks::TABS)],
            'since' => ['sometimes', 'date'],
        ]);

        if (isset($input['since'])) {
            $tasks->prepareToday($request->user());
            $changes = $sync->tasksSince($request->user(), CarbonImmutable::parse($input['since']));

            return new JsonResponse([
                'tasks' => TaskResource::collection($changes['tasks'])->resolve($request),
                'removed' => $changes['removed'],
                'next_since' => $changes['next_since'],
                'more' => $changes['more'],
            ]);
        }

        $tab = $input['list'] ?? 'today';

        if ($tab === 'today') {
            $tasks->prepareToday($request->user());
        }

        $query = $tasks->query($request->user(), $tab)->with(['room', 'asset']);
        $nextSince = StaffSync::stamp(CarbonImmutable::now());
        $list = $tab === 'done' ? $query->limit(50)->get() : $query->orderByRaw('due_at asc nulls last')->orderBy('id')->get();

        return new JsonResponse([
            'list' => $tab,
            'tasks' => TaskResource::collection($list)->resolve($request),
            'planned' => $tab === 'upcoming' ? $tasks->planned($request->user()) : [],
            'next_since' => $nextSince,
        ]);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        return $this->task($request, $task);
    }

    public function start(Request $request, Task $task, TaskManager $manager): JsonResponse
    {
        if ($conflict = $this->conflict($request, $task)) {
            return $conflict;
        }

        return $this->task($request, $manager->start($task, $request->user()));
    }

    public function progress(TaskProgressRequest $request, Task $task, TaskManager $manager): JsonResponse
    {
        if ($conflict = $this->conflict($request, $task)) {
            return $conflict;
        }

        return $this->task($request, $manager->setProgress($task, TaskStatus::from($request->input('status')), $request->user(), $request->input('note')));
    }

    public function alreadyDone(Request $request, Task $task, TaskManager $manager): JsonResponse
    {
        if ($conflict = $this->conflict($request, $task)) {
            return $conflict;
        }

        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        return $this->task($request, $manager->markAlreadyDone($task, $request->user(), $note));
    }

    public function complete(CompleteTaskRequest $request, Task $task, TaskManager $manager): JsonResponse
    {
        if ($conflict = $this->conflict($request, $task)) {
            return $conflict;
        }

        $cost = $request->filled('cost_cents') ? Money::cents((int) $request->input('cost_cents')) : null;

        return $this->task($request, $manager->complete(
            $task,
            $request->user(),
            array_values((array) $request->input('ticked', [])),
            $request->input('notes'),
            array_values((array) $request->file('photos', [])),
            $cost,
            $request->input('supplier'),
            array_values((array) $request->input('problems', [])),
        ));
    }

    /**
     * MP-05: an app that sends If-Match with the task's `version` is told when the task changed since it loaded it
     * (for example reassigned or already finished elsewhere), with the current copy, instead of acting on old data.
     */
    private function conflict(Request $request, Task $task): ?JsonResponse
    {
        $expected = $request->header('If-Match');

        if ($expected === null || trim($expected, ' "') === StaffSync::version($task)) {
            return null;
        }

        Gate::authorize('view', $task);

        return new JsonResponse([
            'error' => 'conflict',
            'message' => 'This task changed since you loaded it. Check it and try again.',
            'task' => TaskResource::make($task->load('room'))->resolve($request),
        ], 409);
    }

    private function task(Request $request, Task $task): JsonResponse
    {
        return new JsonResponse(['task' => TaskResource::make($task->load('room'))->resolve($request)]);
    }
}
