{{-- EMP-01: every change an employee asked for, next to what is on file now, photos included. --}}
@php($changes = $getState() ?? [])
@if ($changes === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">No changes: this is a new profile to approve.</p>
@else
    <div class="space-y-4">
        @foreach ($changes as $change)
            @if ($change['field'] === 'photo')
                <div>
                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $change['label'] }}</p>
                    <div class="mt-2 grid grid-cols-2 gap-4">
                        <figure class="text-center">
                            @if ($change['current'])
                                <img src="{{ $change['current'] }}" alt="Photo on file now" class="mx-auto size-32 rounded-full object-cover ring-1 ring-gray-950/10 dark:ring-white/10">
                            @else
                                <div class="mx-auto flex size-32 items-center justify-center rounded-full bg-gray-100 text-xs text-gray-500 dark:bg-white/5 dark:text-gray-400">No photo yet</div>
                            @endif
                            <figcaption class="mt-2 text-xs text-gray-500 dark:text-gray-400">Now</figcaption>
                        </figure>
                        <figure class="text-center">
                            @if ($change['new'])
                                <a href="{{ $change['new'] }}" target="_blank" rel="noopener">
                                    <img src="{{ $change['new'] }}" alt="New photo sent for approval" class="mx-auto size-32 rounded-full object-cover ring-2 ring-warning-500">
                                </a>
                            @else
                                <div class="mx-auto flex size-32 items-center justify-center rounded-full bg-gray-100 text-xs text-gray-500 dark:bg-white/5">Photo missing</div>
                            @endif
                            <figcaption class="mt-2 text-xs font-medium text-warning-600 dark:text-warning-400">New (tap to see it big)</figcaption>
                        </figure>
                    </div>
                </div>
            @endif
        @endforeach

        @php($fields = array_values(array_filter($changes, fn (array $change): bool => $change['field'] !== 'photo')))
        @if ($fields !== [])
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        <th class="py-1 pe-3 font-medium">Detail</th>
                        <th class="py-1 pe-3 font-medium">Now</th>
                        <th class="py-1 font-medium">Asked for</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-950/5 dark:divide-white/10">
                    @foreach ($fields as $change)
                        <tr class="align-top">
                            <td class="py-2 pe-3 font-medium text-gray-950 dark:text-white">{{ $change['label'] }}</td>
                            <td class="py-2 pe-3 text-gray-500 dark:text-gray-400">{{ $change['current'] ?? '—' }}</td>
                            <td class="py-2 font-medium text-warning-700 dark:text-warning-400">{{ $change['new'] ?? '(remove)' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endif
