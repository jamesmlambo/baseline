{{-- WFM-21/23: the worker's recurring duties, each with today's task and one-tap status buttons. --}}
<x-filament::section heading="My recurring duties" icon="heroicon-o-arrow-path" collapsible>
    <ul class="divide-y divide-gray-100 dark:divide-white/10">
        @foreach ($this->recurringDuties() as $item)
            @php($task = $item['task'])
            <li class="py-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-medium">{{ $item['duty']->label() }}</p>
                        <p class="text-sm text-gray-500">{{ $item['schedule'] }}</p>
                        @if ($item['next'] !== [])
                            <p class="text-sm">Next: {{ implode(', ', $item['next']) }}</p>
                        @endif
                    </div>
                    @if ($task)
                        <x-filament::badge :color="$task->already_done ? 'gray' : $task->status->color()">
                            Today: {{ $task->already_done ? 'Found already done' : $task->status->label() }}
                        </x-filament::badge>
                    @endif
                </div>

                @if ($task && $task->status->isOpen())
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if ($task->status === \App\Enums\TaskStatus::Open)
                            {{ ($this->dutyStartAction)(['task' => $task->id]) }}
                        @endif
                        {{ ($this->dutyFinishAction)(['task' => $task->id]) }}
                        {{ ($this->dutyAlreadyDoneAction)(['task' => $task->id]) }}
                        {{ ($this->dutyStatusAction)(['task' => $task->id]) }}
                    </div>
                @elseif (! $task && $item['room_responsibility'] && in_array('Today', $item['next'], true))
                    <p class="mt-1 text-sm text-gray-500">A room you look after. Today:</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        {{ ($this->roomStartAction)(['duty' => $item['duty']->id]) }}
                        {{ ($this->roomAlreadyCleanAction)(['duty' => $item['duty']->id]) }}
                    </div>
                @elseif (! $task && $item['room_responsibility'])
                    <p class="mt-1 text-sm text-gray-500">A room you look after. Not on your list today.</p>
                @elseif (! $task && in_array('Today', $item['next'], true))
                    <p class="mt-1 text-sm text-gray-500">Today's task is not ready yet. Refresh the page in a moment.</p>
                @endif
            </li>
        @endforeach
    </ul>
    <p class="mt-2 text-xs text-gray-500">Tap Start when you begin, Finished when you are done, or Already done if it was done before you got there. Your manager sees it straight away.</p>
</x-filament::section>
