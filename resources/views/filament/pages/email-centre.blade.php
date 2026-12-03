{{-- MAIL-01: Email Centre — folders, conversations, the open conversation. One panel at a time on a phone.
     Kept plain on purpose: the main menu is hidden on wide screens (menu button brings it back), extra tools
     sit behind "More", older messages in a conversation are folded to one line. --}}
@php
    $mailboxes = $this->mailboxes();
    $current = $this->currentMailbox();
    $counts = $this->unreadCounts();
    $list = $this->conversations();
    $open = $this->openConversation();
    $tz = 'Africa/Johannesburg';
    $filtersOn = collect($filters)->filter(fn ($value) => filled($value) && $value !== false)->isNotEmpty();
@endphp
<x-filament-panels::page>
    <div wire:poll.30s class="space-y-3" x-data x-on:keydown.escape.window="document.body.classList.remove('lodge-focus-menu-open')">
        {{-- Title bar --}}
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::icon-button class="hidden lg:inline-flex" icon="heroicon-o-bars-3" color="gray" label="Show or hide the main menu" tooltip="Main menu"
                x-on:click="document.body.classList.toggle('lodge-focus-menu-open')" />
            <h1 class="fi-header-heading text-xl font-semibold text-gray-950 dark:text-white">Email Centre</h1>

            @if ($current !== null)
                @if ($mailboxes->count() > 1)
                    <x-filament::input.wrapper class="w-56">
                        <x-filament::input.select wire:change="selectMailbox($event.target.value)" aria-label="Mailbox">
                            @foreach ($mailboxes as $box)
                                <option value="{{ $box->id }}" @selected($box->id === $current->id)>{{ $box->name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @else
                    <span class="text-sm text-gray-500" title="{{ $current->address }}">{{ $current->name }}</span>
                @endif

                <div class="ms-auto flex items-center gap-1">
                    <span class="me-1 hidden text-xs text-gray-500 sm:inline">
                        @if ($current->last_sync_error)
                            <span class="text-danger-600" title="{{ $current->last_sync_error }}">Last check failed</span>
                        @elseif ($current->last_synced_at)
                            Checked {{ $current->last_synced_at->setTimezone($tz)->format($current->last_synced_at->isToday() ? 'H:i' : 'j M H:i') }}
                        @else
                            Not checked yet
                        @endif
                        @unless ($current->is_active) · <span class="text-warning-600">switched off</span> @endunless
                    </span>
                    <x-filament::icon-button icon="heroicon-o-arrow-path" color="gray" label="Check now" tooltip="Check for new email now" wire:click="checkNow" wire:target="checkNow" />
                    <x-filament::icon-button icon="heroicon-o-magnifying-glass" :color="$showSearch || $filtersOn ? 'primary' : 'gray'" label="Search" tooltip="Search and filter" wire:click="$toggle('showSearch')" />
                    {{ $this->composeAction }}
                </div>
            @endif
        </div>

        @if ($current === null)
            <x-filament::section>
                <p class="text-sm text-gray-500">No mailbox has been set up for you yet. An administrator adds mailboxes in Mailbox settings and gives receptionists access.</p>
            </x-filament::section>
        @else
            @if ($current->last_sync_error)
                <p class="text-xs text-danger-600 sm:hidden">Last check failed: {{ \Illuminate\Support\Str::limit($current->last_sync_error, 80) }}</p>
            @endif

            @if ($showSearch)
                <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                        <label class="text-xs text-gray-500">Subject
                            <x-filament::input.wrapper><x-filament::input type="text" wire:model.live.debounce.500ms="filters.subject" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">Sender's email address
                            <x-filament::input.wrapper><x-filament::input type="email" wire:model.live.debounce.500ms="filters.sender" placeholder="Full address" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">Guest name
                            <x-filament::input.wrapper><x-filament::input type="text" wire:model.live.debounce.500ms="filters.guest" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">Booking reference
                            <x-filament::input.wrapper><x-filament::input type="text" wire:model.live.debounce.500ms="filters.reference" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">Handled by
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="filters.assigned">
                                    <option value="">Anyone</option>
                                    <option value="me">Me</option>
                                    <option value="nobody">Nobody yet</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">From date
                            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="filters.from" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">To date
                            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="filters.until" /></x-filament::input.wrapper>
                        </label>
                        <label class="text-xs text-gray-500">Status
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="filters.status">
                                    <option value="">Any</option>
                                    <option value="open">Open</option>
                                    <option value="waiting">Waiting for guest</option>
                                    <option value="done">Done</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <label class="flex items-center gap-2 self-end pb-2 text-sm">
                            <x-filament::input.checkbox wire:model.live="filters.unread" /> Unread only
                        </label>
                        <div class="flex items-end gap-2 pb-1">
                            <x-filament::button size="sm" color="gray" wire:click="clearFilters">Clear</x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="$set('showSearch', false)">Close</x-filament::button>
                        </div>
                    </div>
                </div>
            @endif

            <div class="grid gap-4 lg:grid-cols-[11rem_minmax(0,22rem)_minmax(0,1fr)] 2xl:grid-cols-[12rem_minmax(0,26rem)_minmax(0,1fr)]">
                {{-- Folders --}}
                <nav @class(['hidden lg:block' => $open !== null]) aria-label="Folders">
                    <div class="lg:hidden">
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:change="selectFolder($event.target.value)" aria-label="Folder">
                                @foreach (\App\Services\MailCentre\Inbox::folders() as $folderKey)
                                    <option value="{{ $folderKey }}" @selected($folderKey === $folder)>{{ \App\Services\MailCentre\Inbox::folderLabel($folderKey) }}{{ ($counts[$folderKey] ?? 0) > 0 ? ' ('.$counts[$folderKey].')' : '' }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                    <ul class="hidden space-y-0.5 lg:block">
                        @foreach (\App\Services\MailCentre\Inbox::folders() as $folderKey)
                            <li>
                                <button type="button" wire:click="selectFolder('{{ $folderKey }}')"
                                    @class(['flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-left text-sm', 'bg-primary-50 font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400' => $folderKey === $folder, 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5' => $folderKey !== $folder])>
                                    <span class="flex items-center gap-2">
                                        <x-filament::icon :icon="$folderKey === 'starred' ? 'heroicon-o-star' : \App\Enums\MailFolderRole::from($folderKey)->icon()" class="h-4 w-4" />
                                        {{ \App\Services\MailCentre\Inbox::folderLabel($folderKey) }}
                                    </span>
                                    @if (($counts[$folderKey] ?? 0) > 0 && $folderKey !== 'starred')
                                        <span @class(['text-xs font-semibold', 'text-danger-600' => $folderKey === 'inbox', 'text-gray-500' => $folderKey !== 'inbox'])>{{ $counts[$folderKey] }}</span>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                {{-- Conversation list --}}
                <section @class(['min-w-0', 'hidden lg:block' => $open !== null]) aria-label="Conversations">
                    @php($drafts = $this->drafts())
                    @if ($drafts->isNotEmpty())
                        <details class="mb-3 overflow-hidden rounded-xl border border-warning-200 bg-white dark:border-warning-500/20 dark:bg-gray-900">
                            <summary class="cursor-pointer bg-warning-50 px-3 py-1.5 text-xs font-semibold text-warning-700 dark:bg-warning-500/10">Your drafts (not sent) · {{ $drafts->count() }}</summary>
                            <ul class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($drafts as $draft)
                                    <li wire:key="draft-{{ $draft->id }}" class="flex items-center gap-2 px-3 py-2">
                                        <button type="button" class="min-w-0 flex-1 text-left" wire:click="mountAction('compose', { draft: {{ $draft->id }} })">
                                            <span class="block truncate text-sm font-medium">{{ $draft->subject ?: '(no subject)' }}</span>
                                            <span class="block truncate text-xs text-gray-500">To: {{ implode(', ', $draft->to_addresses ?? []) ?: '—' }} · {{ $draft->updated_at?->setTimezone($tz)->format('j M H:i') }}</span>
                                        </button>
                                        <x-filament::icon-button icon="heroicon-o-trash" color="gray" size="sm" label="Delete draft" wire:click="deleteDraft({{ $draft->id }})" wire:confirm="Delete this draft?" />
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                    @php($ticked = collect($selected)->map(fn ($id) => (int) $id))
                    @php($pageIds = collect($list?->items() ?? [])->pluck('id'))
                    @php($allTicked = $pageIds->isNotEmpty() && $pageIds->diff($ticked)->isEmpty())
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
                        {{-- MAIL-02: tick conversations, then do one thing to all of them --}}
                        @if ($pageIds->isNotEmpty())
                            <div @class(['flex min-h-11 items-center gap-1 border-b border-gray-100 px-3 py-1 dark:border-white/10', 'bg-primary-50/60 dark:bg-primary-500/10' => $ticked->isNotEmpty()])>
                                <input type="checkbox" class="me-1 rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-900" aria-label="Tick all on this page" title="Tick all on this page"
                                    wire:click="toggleSelectPage" @checked($allTicked) />
                                @if ($ticked->isEmpty())
                                    <span class="text-xs text-gray-500">Tick emails to archive, delete or mark several at once</span>
                                @else
                                    <span class="me-auto text-sm font-medium">{{ $ticked->count() }} ticked</span>
                                    @if ($folder === 'inbox' || $folder === 'starred')
                                        <x-filament::icon-button icon="heroicon-o-archive-box" color="gray" label="Archive ticked" tooltip="Archive" wire:click="moveSelected('archive')" />
                                    @endif
                                    @if (in_array($folder, ['archive', 'trash', 'spam'], true))
                                        <x-filament::icon-button icon="heroicon-o-inbox-arrow-down" color="gray" :label="$folder === 'spam' ? 'Not spam' : 'Move to Inbox'" :tooltip="$folder === 'spam' ? 'Not spam' : 'Move to Inbox'" wire:click="moveSelected('inbox')" />
                                    @endif
                                    @unless ($folder === 'trash')
                                        <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Delete ticked" tooltip="Delete (to Trash)" wire:click="moveSelected('trash')" />
                                    @endunless
                                    <x-filament::icon-button icon="heroicon-o-envelope-open" color="gray" label="Mark ticked read" tooltip="Mark read" wire:click="markSelected(true)" />
                                    <x-filament::icon-button icon="heroicon-o-envelope" color="gray" label="Mark ticked unread" tooltip="Mark unread" wire:click="markSelected(false)" />
                                    <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="Untick all" tooltip="Untick all" wire:click="clearSelection" />
                                @endif
                            </div>
                        @endif
                        <ul class="divide-y divide-gray-100 dark:divide-white/10">
                            @forelse ($list as $item)
                                @php($latest = $item->latestMessage)
                                @php($unread = $item->unread_count > 0)
                                @php($isTicked = $ticked->contains($item->id))
                                <li wire:key="conversation-{{ $item->id }}" @class(['flex items-stretch border-s-4', 'border-primary-500 bg-primary-50/70 dark:bg-primary-500/10' => $open?->id === $item->id, 'border-transparent bg-primary-50/40 dark:bg-primary-500/5' => $open?->id !== $item->id && $isTicked, 'border-transparent hover:bg-gray-50 dark:hover:bg-white/5' => $open?->id !== $item->id && ! $isTicked])>
                                    <label class="flex cursor-pointer items-start ps-2 pt-3">
                                        <input type="checkbox" value="{{ $item->id }}" wire:model.live="selected" class="rounded border-gray-300 text-primary-600 dark:border-white/20 dark:bg-gray-900" aria-label="Tick {{ $item->subject ?: '(no subject)' }}" />
                                    </label>
                                    <button type="button" wire:click="open({{ $item->id }})"
                                        class="block min-w-0 flex-1 py-2.5 pe-3 ps-2 text-left">
                                        <span class="flex items-center justify-between gap-2">
                                            <span @class(['flex min-w-0 items-center gap-1.5 text-sm', 'font-semibold text-gray-950 dark:text-white' => $unread, 'text-gray-700 dark:text-gray-300' => ! $unread])>
                                                @if ($unread)
                                                    <span class="h-2 w-2 shrink-0 rounded-full bg-primary-500" aria-label="Unread"></span>
                                                @endif
                                                <span class="truncate">{{ $latest?->is_outgoing ? 'To: '.(($latest->to_addresses[0]['name'] ?? null) ?: ($latest->to_addresses[0]['email'] ?? '')) : $latest?->senderLabel() }}</span>
                                            </span>
                                            <span class="shrink-0 text-xs text-gray-500">{{ $item->last_message_at?->setTimezone($tz)->format($item->last_message_at?->isToday() ? 'H:i' : 'j M') }}</span>
                                        </span>
                                        <span @class(['mt-0.5 block truncate text-sm', 'font-semibold' => $unread, 'text-gray-700 dark:text-gray-300' => ! $unread])>{{ $item->subject ?: '(no subject)' }}</span>
                                        <span class="mt-0.5 flex items-center gap-1.5">
                                            <span class="min-w-0 flex-1 truncate text-xs text-gray-500">{{ $latest?->snippet }}</span>
                                            @if ($item->ai_urgent)
                                                <x-filament::badge size="sm" color="danger" class="shrink-0">Urgent</x-filament::badge>
                                            @endif
                                            @if ($item->status)
                                                <x-filament::badge size="sm" :color="$item->status->color()" class="shrink-0">{{ $item->status->label() }}</x-filament::badge>
                                            @endif
                                            @if ($item->assignee)
                                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-200 text-[10px] font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200" title="Handled by {{ $item->assignee->name }}">{{ \Illuminate\Support\Str::of($item->assignee->name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') }}</span>
                                            @endif
                                        </span>
                                    </button>
                                </li>
                            @empty
                                <li class="px-3 py-8 text-center text-sm text-gray-500">No conversations here.</li>
                            @endforelse
                        </ul>
                    </div>
                    @if ($list && $list->hasPages())
                        <div class="mt-2">{{ $list->links() }}</div>
                    @endif
                </section>

                {{-- Open conversation --}}
                <section @class(['min-w-0', 'hidden lg:block' => $open === null]) aria-label="Conversation">
                    @if ($open)
                        @php($received = $open->messages->where('is_outgoing', false))
                        @php($inTrash = $open->messages->every(fn ($m) => in_array($m->location, [\App\Enums\MailFolderRole::Trash, \App\Enums\MailFolderRole::Spam], true)))
                        @php($panel = $this->guestPanel())
                        @php($others = $this->othersReplying())

                        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
                            {{-- Header: subject, the few everyday buttons, everything else under "More" --}}
                            <div class="border-b border-gray-100 px-4 py-3 dark:border-white/10">
                                <div class="flex items-start gap-2">
                                    <x-filament::icon-button class="lg:hidden" icon="heroicon-o-arrow-left" color="gray" label="Back" wire:click="closeConversation" />
                                    <h2 class="min-w-0 flex-1 text-lg font-semibold leading-snug text-gray-950 dark:text-white">{{ $open->subject ?: '(no subject)' }}</h2>
                                    <div class="flex shrink-0 items-center">
                                        @if ($open->messages->contains(fn ($m) => $m->location === \App\Enums\MailFolderRole::Inbox))
                                            <x-filament::icon-button icon="heroicon-o-archive-box" color="gray" label="Archive" tooltip="Archive" wire:click="moveTo('archive')" />
                                        @endif
                                        @if (($inTrash || $open->messages->every(fn ($m) => $m->location === \App\Enums\MailFolderRole::Archive)) && $received->isNotEmpty())
                                            @php($restoreLabel = $open->messages->contains(fn ($m) => $m->location === \App\Enums\MailFolderRole::Spam) ? 'Not spam' : 'Move to Inbox')
                                            <x-filament::icon-button icon="heroicon-o-inbox-arrow-down" color="gray" :label="$restoreLabel" :tooltip="$restoreLabel" wire:click="moveTo('inbox')" />
                                        @endif
                                        @unless ($inTrash)
                                            <x-filament::icon-button icon="heroicon-o-trash" color="gray" label="Delete" tooltip="Delete" wire:click="moveTo('trash')" />
                                        @endunless
                                        <x-filament::icon-button icon="heroicon-o-envelope" color="gray" label="Mark unread" tooltip="Mark unread" wire:click="markUnread" />
                                        <x-filament-actions::group
                                            :actions="[$this->assignAction, $this->addNoteAction, $this->createTaskAction, $this->linkGuestAction, $this->createGuestAction, $this->linkBookingAction]"
                                            icon="heroicon-m-ellipsis-vertical" color="gray" label="More" tooltip="More" dropdown-placement="bottom-end" />
                                    </div>
                                </div>

                                {{-- MAIL-04: who handles it and its status, on one quiet line --}}
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                    <span class="text-gray-500">Handled by <span class="font-medium text-gray-900 dark:text-white">{{ $open->assignee?->name ?? 'nobody yet' }}</span>
                                        @if ($open->assigned_to !== auth()->id())
                                            <button type="button" class="ms-1 text-xs font-medium text-primary-600 underline" wire:click="assignToMe">Take it</button>
                                        @endif
                                    </span>
                                    <select wire:change="setStatus($event.target.value)" aria-label="Status"
                                        class="rounded-md border-gray-200 py-0.5 pe-8 ps-2 text-sm dark:border-white/10 dark:bg-gray-900">
                                        <option value="" @selected($open->status === null)>Open</option>
                                        <option value="waiting" @selected($open->status === \App\Enums\ConversationStatus::Waiting)>Waiting for guest</option>
                                        <option value="done" @selected($open->status === \App\Enums\ConversationStatus::Done)>Done</option>
                                    </select>
                                    @if ($open->ai_urgent)
                                        <x-filament::badge size="sm" color="danger">Urgent</x-filament::badge>
                                    @endif
                                    @if ($open->ai_category)
                                        <x-filament::badge size="sm" :color="$open->ai_category->color()">{{ $open->ai_category->label() }}</x-filament::badge>
                                    @endif
                                </div>
                            </div>

                            @if ($others !== [])
                                <div class="bg-warning-50 px-4 py-2 text-sm font-medium text-warning-800 dark:bg-warning-500/10 dark:text-warning-300" role="status">
                                    {{ implode(' and ', $others) }} {{ count($others) === 1 ? 'is' : 'are' }} writing a reply to this conversation right now.
                                </div>
                            @endif

                            {{-- MAIL-03: guest, on one line; bookings, quotations and invoices folded away --}}
                            <div class="border-b border-gray-100 bg-gray-50/60 px-4 py-2 text-sm dark:border-white/10 dark:bg-white/[0.02]">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <x-filament::icon icon="heroicon-o-user" class="h-4 w-4 text-gray-400" />
                                    @if ($open->guest)
                                        <span class="font-medium">
                                            @can('view', $open->guest)
                                                <a class="text-primary-600 hover:underline" href="{{ \App\Filament\Resources\Guests\GuestResource::getUrl('edit', ['record' => $open->guest]) }}">{{ $open->guest->fullName() }}</a>
                                            @else
                                                {{ $open->guest->fullName() }}
                                            @endcan
                                        </span>
                                        <button type="button" class="text-xs text-gray-400 hover:underline" wire:click="unlinkGuest">remove link</button>
                                    @else
                                        <span><span class="font-medium">{{ $panel['sender']['name'] ?? 'Unknown sender' }}</span> <span class="text-gray-500">{{ $panel['sender']['email'] }}</span></span>
                                        <span class="text-xs text-gray-400">not linked to a guest</span>
                                    @endif
                                    @if ($open->booking)
                                        <span class="text-gray-300 dark:text-gray-600">|</span>
                                        <a class="text-primary-600 hover:underline" href="{{ \App\Filament\Resources\Bookings\BookingResource::getUrl('view', ['record' => $open->booking]) }}">{{ $this->bookingLabel($open->booking) }}</a>
                                        <button type="button" class="text-xs text-gray-400 hover:underline" wire:click="unlinkBooking">remove link</button>
                                    @endif

                                    @php($canBook = auth()->user()->can('create', \App\Models\Booking::class))
                                    @php($canQuote = auth()->user()->can('create', \App\Models\Quotation::class))
                                    @if ($canBook || $canQuote)
                                        <x-filament::dropdown placement="bottom-end" class="ms-auto">
                                            <x-slot name="trigger">
                                                <x-filament::button size="xs" color="gray" icon="heroicon-m-plus">New…</x-filament::button>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                @if ($canBook)
                                                    <x-filament::dropdown.list.item tag="a" icon="heroicon-o-calendar-days" :href="\App\Filament\Resources\Bookings\BookingResource::getUrl('create', ['email_conversation' => $open->id])">New booking</x-filament::dropdown.list.item>
                                                @endif
                                                @if ($canQuote)
                                                    <x-filament::dropdown.list.item tag="a" icon="heroicon-o-document-text" :href="\App\Filament\Resources\Quotations\QuotationResource::getUrl('create', ['email_conversation' => $open->id])">New quotation</x-filament::dropdown.list.item>
                                                @endif
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                    @endif
                                </div>

                                @if ($panel['bookings']->isNotEmpty() || $panel['quotations']->isNotEmpty() || $panel['invoices']->isNotEmpty())
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-xs text-gray-500">Bookings {{ $panel['bookings']->count() }} · Quotations {{ $panel['quotations']->count() }} · Invoices {{ $panel['invoices']->count() }}</summary>
                                        <div class="mt-2 grid gap-3 sm:grid-cols-3">
                                            <div>
                                                <p class="text-xs font-semibold uppercase text-gray-500">Bookings</p>
                                                @forelse ($panel['bookings'] as $booking)
                                                    <a class="block truncate text-primary-600 hover:underline" href="{{ \App\Filament\Resources\Bookings\BookingResource::getUrl('view', ['record' => $booking]) }}">{{ $this->bookingLabel($booking) }}</a>
                                                @empty
                                                    <p class="text-xs text-gray-500">None</p>
                                                @endforelse
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold uppercase text-gray-500">Quotations</p>
                                                @forelse ($panel['quotations'] as $quotation)
                                                    <a class="block truncate text-primary-600 hover:underline" href="{{ \App\Filament\Resources\Quotations\QuotationResource::getUrl('view', ['record' => $quotation]) }}">{{ $quotation->number }} · {{ $quotation->total_cents->format() }}</a>
                                                @empty
                                                    <p class="text-xs text-gray-500">None</p>
                                                @endforelse
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold uppercase text-gray-500">Invoices</p>
                                                @forelse ($panel['invoices'] as $invoice)
                                                    <a class="block truncate text-primary-600 hover:underline" href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl('view', ['record' => $invoice]) }}">{{ $invoice->number }} · {{ $invoice->statusLabel() }}</a>
                                                @empty
                                                    <p class="text-xs text-gray-500">None</p>
                                                @endforelse
                                            </div>
                                        </div>
                                        <p class="mt-2 text-xs text-gray-500">To send an invoice or quotation, use Reply and tick it under "Attach documents".</p>
                                    </details>
                                @endif
                            </div>

                            {{-- MAIL-06: AI assistant (only when switched on): two buttons, results only once there are some --}}
                            @if ($this->aiAvailable())
                                <div class="border-b border-gray-100 px-4 py-2 text-sm dark:border-white/10" aria-label="AI assistant">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-filament::button size="xs" icon="heroicon-o-pencil" wire:click="aiDraftReply" wire:loading.attr="disabled">Draft a reply</x-filament::button>
                                        <x-filament::dropdown placement="bottom-start">
                                            <x-slot name="trigger">
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-sparkles">AI tools</x-filament::button>
                                            </x-slot>
                                            <x-filament::dropdown.list>
                                                <x-filament::dropdown.list.item icon="heroicon-o-sparkles" wire:click="aiSummarise">Summarise</x-filament::dropdown.list.item>
                                                <x-filament::dropdown.list.item icon="heroicon-o-tag" wire:click="aiSort">Sort</x-filament::dropdown.list.item>
                                                <x-filament::dropdown.list.item icon="heroicon-o-list-bullet" wire:click="aiPickDetails">Pick out details</x-filament::dropdown.list.item>
                                            </x-filament::dropdown.list>
                                        </x-filament::dropdown>
                                        <x-filament::loading-indicator class="h-4 w-4" wire:loading wire:target="aiSummarise,aiSort,aiPickDetails,aiDraftReply" />
                                        <span class="ms-auto text-xs text-gray-400" title="The AI never sends email; drafts open in the editor for you to read and change.">Suggestions only: check before using</span>
                                    </div>

                                    @if ($open->ai_category || filled($open->ai_summary) || filled($open->ai_details))
                                        <div class="mt-2 space-y-2 rounded-lg bg-primary-50/40 p-3 dark:bg-primary-500/5">
                                            @if (filled($open->ai_summary))
                                                <p class="whitespace-pre-line">{{ $open->ai_summary }}</p>
                                            @endif
                                            @if ($open->ai_category)
                                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                                    <span class="text-gray-500">Label</span>
                                                    <select wire:change="setCategory($event.target.value)" aria-label="Label" class="rounded-md border-gray-200 py-0.5 pe-8 ps-2 text-xs dark:border-white/10 dark:bg-gray-900">
                                                        @foreach (\App\Enums\EmailCategory::cases() as $category)
                                                            <option value="{{ $category->value }}" @selected($open->ai_category === $category)>{{ $category->label() }}</option>
                                                        @endforeach
                                                    </select>
                                                    <label class="flex items-center gap-1"><input type="checkbox" wire:click="toggleUrgent" @checked($open->ai_urgent) class="rounded"> Urgent</label>
                                                    @if ($open->ai_template)
                                                        <span class="text-gray-500">Suggested template: <span class="font-medium text-gray-900 dark:text-white">{{ $open->ai_template }}</span></span>
                                                    @endif
                                                </div>
                                            @endif
                                            @if (filled($open->ai_details))
                                                @php($details = $open->ai_details)
                                                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
                                                    @foreach (['arrival' => 'Arrive', 'departure' => 'Depart', 'adults' => 'Adults', 'children' => 'Children', 'room_wishes' => 'Room wishes', 'booking_reference' => 'Booking ref', 'invoice_number' => 'Invoice no.'] as $field => $label)
                                                        @if (filled($details[$field] ?? null))
                                                            <div><dt class="text-xs text-gray-500">{{ $label }}</dt><dd>{{ $details[$field] }}</dd></div>
                                                        @endif
                                                    @endforeach
                                                </dl>
                                                @if (filled($details['arrival'] ?? null))
                                                    <div class="flex flex-wrap gap-2">
                                                        @can('create', \App\Models\Booking::class)
                                                            <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Resources\Bookings\BookingResource::getUrl('create', ['email_conversation' => $open->id, 'email_details' => 1])">New booking with these details</x-filament::button>
                                                        @endcan
                                                        @can('create', \App\Models\Quotation::class)
                                                            <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Resources\Quotations\QuotationResource::getUrl('create', ['email_conversation' => $open->id, 'email_details' => 1])">New quotation with these details</x-filament::button>
                                                        @endcan
                                                    </div>
                                                @endif
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- Messages: the latest open, older ones folded to one line (click to open) --}}
                            <div class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($open->messages as $message)
                                    <article wire:key="message-{{ $message->id }}" x-data="{ expanded: @js($loop->last) }"
                                        @class(['px-4 py-3', 'bg-primary-50/30 dark:bg-primary-500/5' => $message->is_outgoing])>
                                        <header class="flex cursor-pointer items-start justify-between gap-3 text-sm" x-on:click="expanded = ! expanded">
                                            <div class="min-w-0">
                                                <p class="truncate">
                                                    <span class="font-semibold">{{ $message->senderLabel() }}</span>
                                                    @if ($message->from_name)<span class="text-gray-500" x-show="expanded">&lt;{{ $message->from_address }}&gt;</span>@endif
                                                </p>
                                                <p class="truncate text-xs text-gray-500" x-show="! expanded">{{ $message->snippet }}</p>
                                                <p class="truncate text-xs text-gray-500" x-show="expanded" x-cloak>To: {{ collect($message->to_addresses ?? [])->map(fn ($to) => $to['email'])->implode(', ') }}@if (! empty($message->cc_addresses)) · Cc: {{ collect($message->cc_addresses)->map(fn ($cc) => $cc['email'])->implode(', ') }}@endif</p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2 text-xs text-gray-500">
                                                @if ($message->attachments->contains(fn ($file) => ! $file->is_inline))
                                                    <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4" />
                                                @endif
                                                @if ($message->location !== \App\Enums\MailFolderRole::Inbox)
                                                    <x-filament::badge size="sm" color="gray">{{ $message->location->label() }}</x-filament::badge>
                                                @endif
                                                <span>{{ $message->sent_at?->setTimezone($tz)->format($message->sent_at?->isToday() ? 'H:i' : 'j M H:i') }}</span>
                                                <button type="button" wire:click="toggleStar({{ $message->id }})" x-on:click.stop title="{{ $message->is_starred ? 'Remove star' : 'Star' }}" aria-label="{{ $message->is_starred ? 'Remove star' : 'Star' }}">
                                                    <x-filament::icon :icon="$message->is_starred ? 'heroicon-s-star' : 'heroicon-o-star'" @class(['h-4 w-4', 'text-warning-500' => $message->is_starred]) />
                                                </button>
                                            </div>
                                        </header>

                                        <div x-show="expanded" @unless ($loop->last) x-cloak @endunless>
                                            <div class="mt-3">
                                                @if (filled($message->html_body))
                                                    @if ($message->has_remote_images && ! ($imagesFor[$message->id] ?? false))
                                                        <p class="mb-2 flex flex-wrap items-center gap-2 rounded bg-gray-50 px-2 py-1 text-xs text-gray-600 dark:bg-white/5">
                                                            Pictures from the internet are blocked to protect your privacy.
                                                            <button type="button" class="font-semibold text-primary-600 underline" wire:click="showImages({{ $message->id }})">Show images</button>
                                                        </p>
                                                    @endif
                                                    <iframe title="Email from {{ $message->senderLabel() }}" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy"
                                                        src="{{ route('email-centre.body', ['message' => $message, 'images' => ($imagesFor[$message->id] ?? false) ? 1 : null]) }}"
                                                        class="h-[28rem] w-full resize-y rounded border border-gray-100 bg-white dark:border-white/10"></iframe>
                                                @else
                                                    <div class="whitespace-pre-wrap break-words text-sm">{{ $message->text_body }}</div>
                                                @endif
                                            </div>

                                            @php($files = $message->attachments->reject(fn ($file) => $file->is_inline))
                                            @if ($files->isNotEmpty())
                                                <ul class="mt-3 flex flex-wrap gap-2">
                                                    @foreach ($files as $file)
                                                        <li>
                                                            <a href="{{ route('email-centre.attachment', $file) }}" target="_blank" rel="noopener" class="flex items-center gap-2 rounded border border-gray-200 bg-white px-2 py-1 text-sm hover:bg-gray-50 dark:border-white/10 dark:bg-white/5">
                                                                <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4 text-gray-500" />
                                                                <span class="max-w-[14rem] truncate">{{ $file->filename }}</span>
                                                                <span class="text-xs text-gray-500">{{ \Illuminate\Support\Number::fileSize($file->size) }}</span>
                                                            </a>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif

                                            <div class="mt-3 flex flex-wrap gap-2">
                                                <x-filament::button size="sm" icon="heroicon-o-arrow-uturn-left" wire:click="mountAction('compose', { mode: 'reply', message: {{ $message->id }} })">Reply</x-filament::button>
                                                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-uturn-left" wire:click="mountAction('compose', { mode: 'reply_all', message: {{ $message->id }} })">Reply all</x-filament::button>
                                                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-uturn-right" wire:click="mountAction('compose', { mode: 'forward', message: {{ $message->id }} })">Forward</x-filament::button>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>

                            @php($timeline = $this->timeline())
                            @if ($open->tasks->isNotEmpty() || $timeline->isNotEmpty())
                                <div class="space-y-2 border-t border-gray-100 px-4 py-3 text-sm dark:border-white/10">
                                    @if ($open->tasks->isNotEmpty())
                                        <details>
                                            <summary class="cursor-pointer text-xs font-semibold uppercase text-gray-500">Tasks from this email · {{ $open->tasks->count() }}</summary>
                                            <div class="mt-2 space-y-1">
                                                @foreach ($open->tasks as $task)
                                                    <p>{{ $task->title }} · <span class="text-gray-500">{{ $task->status->label() }}</span></p>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif

                                    @if ($timeline->isNotEmpty())
                                        <details @if ($timeline->contains('note', true)) open @endif>
                                            <summary class="cursor-pointer text-xs font-semibold uppercase text-gray-500">Notes and history · {{ $timeline->count() }}</summary>
                                            <ul class="mt-2 space-y-2">
                                                @foreach ($timeline as $entry)
                                                    <li @class(['rounded p-2', 'bg-warning-50 dark:bg-warning-500/10' => $entry['note'], 'text-gray-600 dark:text-gray-400' => ! $entry['note']])>
                                                        <span class="text-xs text-gray-500">{{ $entry['at']->setTimezone($tz)->format('D j M H:i') }} · {{ $entry['by'] ?? 'System' }}{{ $entry['note'] ? ' · note' : '' }}</span>
                                                        <span class="block whitespace-pre-wrap">{{ $entry['text'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="flex h-64 items-center justify-center rounded-xl border border-dashed border-gray-300 text-sm text-gray-500 dark:border-white/10">Choose a conversation to read it.</div>
                    @endif
                </section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
