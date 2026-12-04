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
use App\Support\Money;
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
    public function index(Request $request, MyTasks $tasks): JsonResponse
    {
        $tab = $request->validate(['list' => ['sometimes', Rule::in(MyTasks::TABS)]])['list'] ?? 'today';

        if ($tab === 'today') {
            $tasks->prepareToday($request->user());
        }

        $query = $tasks->query($request->user(), $tab)->with('room');
        $list = $tab === 'done' ? $query->limit(50)->get() : $query->orderByRaw('due_at asc nulls last')->orderBy('id')->get();

        return new JsonResponse(['list' => $tab, 'tasks' => TaskResource::collection($list)->resolve($request)]);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        return $this->task($request, $task);
    }

    public function start(Request $request, Task $task, TaskManager $manager): JsonResponse
    {
        return $this->task($request, $manager->start($task, $request->user()));
    }

    public function progress(TaskProgressRequest $request, Task $task, TaskManager $manager): JsonResponse
    {
        return $this->task($request, $manager->setProgress($task, TaskStatus::from($request->input('status')), $request->user(), $request->input('note')));
    }

    public function alreadyDone(Request $request, Task $task, TaskManager $manager): JsonResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;

        return $this->task($request, $manager->markAlreadyDone($task, $request->user(), $note));
    }

    public function complete(CompleteTaskRequest $request, Task $task, TaskManager $manager): JsonResponse
    {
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

    private function task(Request $request, Task $task): JsonResponse
    {
        return new JsonResponse(['task' => TaskResource::make($task->load('room'))->resolve($request)]);
    }
}
