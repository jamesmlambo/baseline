{{-- MSG-07: private staff messages. --}}
@php
    $conversations = $this->conversations();
    $person = $this->person();
    $people = $this->people();
@endphp
<x-filament-panels::page>
    <div class="grid gap-4 lg:grid-cols-3">
        <x-filament::section heading="Conversations" class="lg:col-span-1">
            <label class="block text-sm font-medium" for="new-person">New message to</label>
            <x-filament::input.wrapper class="mt-1">
                <x-filament::input.select id="new-person" wire:model.live="newPerson">
                    <option value="">Choose a person…</option>
                    @foreach ($people as $candidate)
                        <option value="{{ $candidate->id }}">{{ $candidate->name }} — {{ \App\Filament\Staff\Pages\Messages::roleLabel($candidate) }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>

            <ul class="mt-4 divide-y divide-gray-100 dark:divide-white/10" wire:poll.15s>
                @forelse ($conversations as $conversation)
                    <li>
                        <button type="button" wire:click="open({{ $conversation['person']->id }})"
                            @class(['w-full py-2 text-left', 'font-semibold' => $conversation['unread'] > 0, 'text-primary-600' => $person?->is($conversation['person'])])>
                            <span class="flex items-center justify-between gap-2">
                                <span>{{ $conversation['person']->name }}</span>
                                @if ($conversation['unread'] > 0)
                                    <x-filament::badge color="danger" size="sm">{{ $conversation['unread'] }} new</x-filament::badge>
                                @endif
                            </span>
                            <span class="block truncate text-sm font-normal text-gray-500">
                                {{ $conversation['last']->sender_id === auth()->id() ? 'You: ' : '' }}{{ $conversation['last']->isRemoved() ? 'Message deleted' : (filled($conversation['last']->body) ? \Illuminate\Support\Str::limit($conversation['last']->body, 60) : 'Attachment') }}
                            </span>
                            <span class="block text-xs font-normal text-gray-400">{{ $conversation['last']->created_at->setTimezone('Africa/Johannesburg')->format('D j M H:i') }}</span>
                        </button>
                    </li>
                @empty
                    <li class="py-2 text-sm text-gray-400">No messages yet. Choose a person above to start.</li>
                @endforelse
            </ul>
        </x-filament::section>

        <x-filament::section class="lg:col-span-2" :heading="$person ? $person->name : 'Messages'" :description="$person ? \App\Filament\Staff\Pages\Messages::roleLabel($person).' · private: only the two of you can read this' : null">
            @if ($person)
                <div class="flex max-h-[28rem] flex-col gap-2 overflow-y-auto" wire:poll.5s>
                    @forelse ($this->thread() as $message)
                        @php($mine = $message->sender_id === auth()->id())
                        <div @class(['max-w-[80%] min-w-0 break-words rounded-lg px-3 py-2', 'self-end bg-primary-50 dark:bg-primary-500/10' => $mine, 'self-start bg-gray-100 dark:bg-white/5' => ! $mine])>
                            @if ($message->isRemoved())
                                <p class="text-sm italic text-gray-500">Message deleted</p>
                            @elseif (filled($message->body))
                                <p class="whitespace-pre-line text-sm">{{ $message->body }}</p>
                            @endif
                            @foreach ($message->getMedia('attachments') as $file)
                                @php($url = route('staff-messages.attachment', ['message' => $message, 'media' => $file]))
                                @if (str_starts_with($file->mime_type, 'image/'))
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="mt-1 block">
                                        <img src="{{ $url }}" alt="{{ $file->name }}" class="max-h-48 rounded border border-gray-200 dark:border-white/10" loading="lazy">
                                    </a>
                                @else
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="mt-1 flex items-center gap-2 rounded border border-gray-200 bg-white px-2 py-1 text-sm dark:border-white/10 dark:bg-white/5">
                                        <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5 text-danger-600" />
                                        <span class="truncate">{{ $file->name }}.pdf</span>
                                        <span class="text-xs text-gray-500">{{ $file->human_readable_size }}</span>
                                    </a>
                                @endif
                            @endforeach
                            <p class="mt-1 text-xs text-gray-500">
                                {{ $message->created_at->setTimezone('Africa/Johannesburg')->format('D j M H:i') }}
                                @if ($mine && ! $message->isRemoved()) · {{ $message->read_at ? 'Read' : 'Sent' }} @endif
                            </p>
                            @can('delete', $message)
                                <button type="button"
                                    class="mt-1 inline-flex items-center gap-1 rounded-md border border-danger-200 bg-white px-2 py-0.5 text-xs font-medium text-danger-600 hover:bg-danger-50 dark:border-danger-500/30 dark:bg-transparent dark:text-danger-400 dark:hover:bg-danger-500/10"
                                    wire:click="deleteMessage({{ $message->id }})"
                                    wire:confirm="Delete this message for you and {{ $person->name }}? This cannot be undone."
                                    aria-label="Delete this message">
                                    <x-filament::icon icon="heroicon-o-trash" class="h-4 w-4" />
                                    Delete
                                </button>
                            @endcan
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">No messages with {{ $person->name }} yet. Say hello below.</p>
                    @endforelse
                </div>

                @if ($people->contains('id', $person->id))
                    <form wire:submit="send" class="mt-4 flex flex-col gap-2">
                        <label class="sr-only" for="message-body">Message</label>
                        <x-filament::input.wrapper>
                            <textarea id="message-body" wire:model="body" rows="3" maxlength="{{ \App\Services\Messaging\StaffMessages::MAX_LENGTH }}"
                                class="block w-full border-none bg-transparent px-3 py-2 text-sm focus:ring-0" placeholder="Write a message to {{ $person->name }}…"></textarea>
                        </x-filament::input.wrapper>
                        @if ($attachments !== [])
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($attachments as $index => $upload)
                                    <li class="flex items-center gap-1 rounded bg-gray-100 px-2 py-1 text-xs dark:bg-white/5">
                                        <span class="max-w-[12rem] truncate">{{ $upload->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removeAttachment({{ $index }})" class="text-gray-500 hover:text-danger-600" aria-label="Remove {{ $upload->getClientOriginalName() }}">✕</button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @error('attachments') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        @error('attachments.*') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled" wire:target="send,attachments">Send</x-filament::button>
                            <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium hover:bg-gray-50 dark:border-white/10 dark:hover:bg-white/5">
                                <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
                                Attach PDF or picture
                                <input type="file" class="sr-only" wire:model="attachments" multiple accept=".pdf,application/pdf,image/jpeg,image/png,image/webp,image/gif">
                            </label>
                            <span class="text-xs text-gray-500" wire:loading wire:target="attachments">Uploading…</span>
                            <span class="text-xs text-gray-500">Up to {{ \App\Models\StaffMessage::MAX_ATTACHMENTS }} files, 10 MB each.</span>
                        </div>
                    </form>
                @else
                    <p class="mt-4 text-sm text-gray-500">{{ $person->name }} no longer has an active login, so new messages cannot be sent.</p>
                @endif
            @else
                <p class="text-sm text-gray-400">Choose a conversation, or start a new message.</p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
