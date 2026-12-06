<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\MailCentre\Data\OutgoingEmail;
use App\Actions\MailCentre\EmailNotSent;
use App\Actions\MailCentre\SendEmail;
use App\Enums\ComposeMode;
use App\Enums\ConversationStatus;
use App\Enums\EmailCategory;
use App\Enums\MailFolderRole;
use App\Enums\TaskType;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Invoice;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Ai\AiFailed;
use App\Services\MailCentre\Composer;
use App\Services\MailCentre\ConversationLinks;
use App\Services\MailCentre\Inbox;
use App\Services\MailCentre\MailAssistant;
use App\Services\MailCentre\MailboxAccess;
use App\Services\MailCentre\MailboxChanges;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\Teamwork;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * MAIL-01: the shared inbox. Folders on the left, conversations in the middle (unread in bold, 25 a page),
 * the open conversation on the right; on a phone one panel at a time. Refreshes itself every 30 seconds.
 * MAIL-02: write, reply, reply all, forward, drafts, templates; archive, delete (to Trash), restore, star,
 * read/unread. Everything is checked against the mailbox the user may open.
 * MAIL-06: AI assistant buttons (summarise, sort, pick out details, draft a reply, improve wording) when the
 * Administrator has switched it on; the AI never sends anything.
 */
class EmailCentre extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-envelope-simple-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Front desk';

    protected static ?string $navigationLabel = 'Email Centre';

    protected static ?string $title = 'Email Centre';

    protected static ?string $slug = 'email-centre';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.email-centre';

    /** The page draws its own compact title bar, so Filament's large heading is left out. */
    protected ?string $heading = '';

    /** Uses the whole screen width: three panels side by side need the room. */
    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * The main menu on the left is hidden on this page on wide screens (the theme's `lodge-focus-page` rule);
     * the menu button in the page's title bar shows it again.
     *
     * @var array<string, string>
     */
    protected array $extraBodyAttributes = ['class' => 'lodge-focus-page'];

    #[Url]
    public ?int $mailbox = null;

    #[Url]
    public string $folder = 'inbox';

    #[Url]
    public ?int $conversation = null;

    /** @var array{sender: string, subject: string, from: string, until: string, unread: bool, guest: string, reference: string, assigned: string, status: string} */
    public array $filters = self::NO_FILTERS;

    private const NO_FILTERS = ['sender' => '', 'subject' => '', 'from' => '', 'until' => '', 'unread' => false, 'guest' => '', 'reference' => '', 'assigned' => '', 'status' => ''];

    public bool $showSearch = false;

    /** @var array<int, int|string> conversations ticked in the list, for doing one thing to all of them */
    public array $selected = [];

    /** @var array<int, bool> messages whose pictures from the internet are shown */
    public array $imagesFor = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && MailboxAccess::usesEmailCentre($user);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $unread = $user !== null ? app(Inbox::class)->unreadInboxTotal($user) : 0;

        return $unread > 0 ? (string) $unread : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /**
     * MAIL-05: with Reverb on, a "new mail" signal for the open mailbox refreshes the page at once.
     *
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        if (config('broadcasting.default') !== 'reverb' || $this->mailbox === null) {
            return [];
        }

        return ['echo-private:mail-centre.mailbox.'.$this->mailbox.',.mail.new' => 'newMailArrived'];
    }

    /**
     * @param  array{mailbox?: int, new?: int}  $payload
     */
    public function newMailArrived(array $payload = []): void
    {
        // Re-rendering shows the new mail; nothing else to do.
    }

    public function mount(): void
    {
        if (! in_array($this->folder, Inbox::folders(), true)) {
            $this->folder = 'inbox';
        }

        if ($this->currentMailbox() === null) {
            $this->mailbox = $this->mailboxes()->first()?->id;
        }

        if ($this->conversation !== null && $this->openConversation() === null) {
            $this->conversation = null;
        }
    }

    /**
     * @return Collection<int, Mailbox>
     */
    public function mailboxes(): Collection
    {
        return MailboxAccess::mailboxesFor(auth()->user())->get();
    }

    public function currentMailbox(): ?Mailbox
    {
        if ($this->mailbox === null) {
            return null;
        }

        $mailbox = Mailbox::query()->find($this->mailbox);

        return $mailbox !== null && auth()->user()->can('open', $mailbox) ? $mailbox : null;
    }

    /**
     * @return LengthAwarePaginator<int, MailConversation>|null
     */
    public function conversations(): ?LengthAwarePaginator
    {
        $mailbox = $this->currentMailbox();

        if ($mailbox === null) {
            return null;
        }

        return app(Inbox::class)->conversations($mailbox, $this->folder, $this->filters, auth()->user())->paginate(25, pageName: 'mailPage');
    }

    /**
     * The user's own unsent drafts (shown in Drafts).
     *
     * @return Collection<int, MailDraft>
     */
    public function drafts(): Collection
    {
        $mailbox = $this->currentMailbox();

        if ($mailbox === null || $this->folder !== MailFolderRole::Drafts->value) {
            return collect();
        }

        return MailDraft::query()->where('mailbox_id', $mailbox->id)->where('user_id', auth()->id())->latest('updated_at')->get();
    }

    /**
     * @return array<string, int>
     */
    public function unreadCounts(): array
    {
        $mailbox = $this->currentMailbox();

        return $mailbox !== null ? app(Inbox::class)->unreadCounts($mailbox) : [];
    }

    public function openConversation(): ?MailConversation
    {
        if ($this->conversation === null) {
            return null;
        }

        $conversation = MailConversation::query()
            ->with(['messages' => fn ($query) => $query->orderBy('sent_at')->orderBy('id'), 'messages.attachments', 'guest', 'booking', 'assignee:id,name', 'tasks:id,mail_conversation_id,title,status'])
            ->find($this->conversation);

        if ($conversation === null || $conversation->mailbox_id !== $this->currentMailbox()?->id || ! auth()->user()->can('view', $conversation)) {
            return null;
        }

        return $conversation;
    }

    public function selectMailbox(int $mailboxId): void
    {
        $this->mailbox = $mailboxId;
        $this->conversation = null;
        $this->selected = [];
        $this->resetPage('mailPage');

        if ($this->currentMailbox() === null) {
            $this->mailbox = $this->mailboxes()->first()?->id;
        }
    }

    public function selectFolder(string $folder): void
    {
        $this->folder = in_array($folder, Inbox::folders(), true) ? $folder : 'inbox';
        $this->conversation = null;
        $this->selected = [];
        $this->resetPage('mailPage');
    }

    /**
     * Ticks every conversation on the page shown, or unticks them all when they are already ticked.
     */
    public function toggleSelectPage(): void
    {
        $onPage = collect($this->conversations()?->items() ?? [])->map(fn (MailConversation $item): int => $item->id);
        $ticked = collect($this->selected)->map(fn (int|string $id): int => (int) $id);

        $this->selected = $onPage->isNotEmpty() && $onPage->diff($ticked)->isEmpty() ? [] : $onPage->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /**
     * MAIL-02: archive, delete (to Trash) or move back to the Inbox every ticked conversation the user may change.
     */
    public function moveSelected(string $role): void
    {
        $target = MailFolderRole::tryFrom($role);

        if (! in_array($target, [MailFolderRole::Trash, MailFolderRole::Archive, MailFolderRole::Inbox], true)) {
            return;
        }

        $conversations = $this->selectedConversations();
        $changes = app(MailboxChanges::class);
        $moved = $conversations->filter(fn (MailConversation $conversation): bool => $changes->move($conversation, $target, auth()->user()) > 0)->count();

        $this->afterBulkChange($conversations);

        Notification::make()->success()->title(match ($target) {
            MailFolderRole::Trash => 'Moved to Trash',
            MailFolderRole::Archive => 'Archived',
            default => 'Moved to the Inbox',
        }.': '.$moved.' '.str('conversation')->plural($moved))->send();
    }

    /**
     * MAIL-02: mark every ticked conversation the user may change as read or unread.
     */
    public function markSelected(bool $read): void
    {
        $conversations = $this->selectedConversations();
        $changes = app(MailboxChanges::class);
        $conversations->each(fn (MailConversation $conversation): int => $changes->markRead($conversation, $read));

        $this->afterBulkChange($conversations);

        Notification::make()->success()->title(($read ? 'Marked read' : 'Marked unread').': '.$conversations->count().' '.str('conversation')->plural($conversations->count()))->send();
    }

    /**
     * The ticked conversations, limited to the open mailbox and to what the user may change.
     *
     * @return Collection<int, MailConversation>
     */
    private function selectedConversations(): Collection
    {
        $mailbox = $this->currentMailbox();
        $ids = collect($this->selected)->map(fn (int|string $id): int => (int) $id)->filter()->unique()->take(100);

        if ($mailbox === null || $ids->isEmpty()) {
            return collect();
        }

        return MailConversation::query()->with('mailbox')->where('mailbox_id', $mailbox->id)->whereKey($ids->all())->get()
            ->filter(fn (MailConversation $conversation): bool => auth()->user()->can('update', $conversation))
            ->values();
    }

    /**
     * @param  Collection<int, MailConversation>  $changed
     */
    private function afterBulkChange(Collection $changed): void
    {
        if ($this->conversation !== null && $changed->contains('id', $this->conversation)) {
            $this->conversation = null;
        }

        $this->selected = [];
    }

    public function open(int $conversationId): void
    {
        $this->conversation = $conversationId;
        $this->imagesFor = [];
        $conversation = $this->openConversation();

        if ($conversation === null) {
            $this->conversation = null;

            return;
        }

        app(MailboxChanges::class)->markRead($conversation, true);
    }

    public function closeConversation(): void
    {
        $this->conversation = null;
    }

    public function showImages(int $messageId): void
    {
        $this->imagesFor[$messageId] = true;
    }

    public function updatedFilters(): void
    {
        $this->selected = [];
        $this->resetPage('mailPage');
    }

    public function clearFilters(): void
    {
        $this->filters = self::NO_FILTERS;
        $this->resetPage('mailPage');
    }

    public function checkNow(): void
    {
        $mailbox = $this->currentMailbox();

        if ($mailbox === null) {
            return;
        }

        if (! $mailbox->is_active) {
            Notification::make()->warning()->title('This mailbox is switched off')->body('An administrator can switch it on in Mailbox settings.')->send();

            return;
        }

        $run = app(MailboxSync::class)->run($mailbox, MailboxSync::TRIGGER_MANUAL);

        $run->status === 'ok'
            ? Notification::make()->success()->title($run->new_messages === 0 ? 'No new email' : $run->new_messages.' new '.str('email')->plural($run->new_messages))->send()
            : Notification::make()->danger()->title('Could not check the mailbox')->body((string) $run->error)->send();
    }

    public function markUnread(): void
    {
        $conversation = $this->openConversation();

        if ($conversation !== null && auth()->user()->can('update', $conversation)) {
            app(MailboxChanges::class)->markRead($conversation, false);
            $this->conversation = null;
        }
    }

    public function toggleStar(int $messageId): void
    {
        $message = $this->openConversation()?->messages->firstWhere('id', $messageId);

        if ($message !== null && auth()->user()->can('update', $message)) {
            app(MailboxChanges::class)->star($message, ! $message->is_starred);
        }
    }

    public function moveTo(string $role): void
    {
        $conversation = $this->openConversation();
        $target = MailFolderRole::tryFrom($role);

        if ($conversation === null || ! in_array($target, [MailFolderRole::Trash, MailFolderRole::Archive, MailFolderRole::Inbox], true) || ! auth()->user()->can('update', $conversation)) {
            return;
        }

        $moved = app(MailboxChanges::class)->move($conversation, $target, auth()->user());
        $this->conversation = null;

        Notification::make()->success()->title(match ($target) {
            MailFolderRole::Trash => 'Moved to Trash',
            MailFolderRole::Archive => 'Archived',
            default => 'Moved to the Inbox',
        })->body($moved === 0 ? 'Nothing to move.' : null)->send();
    }

    public function deleteDraft(int $draftId): void
    {
        $draft = MailDraft::query()->whereKey($draftId)->where('user_id', auth()->id())->first();

        if ($draft === null) {
            return;
        }

        $disk = Storage::disk((string) config('mail_centre.disk'));

        foreach ($draft->attachments ?? [] as $file) {
            $disk->delete($file['path']);
        }

        $draft->delete();
        Notification::make()->success()->title('Draft deleted')->send();
    }

    /**
     * MAIL-03: the guest panel for the open conversation.
     *
     * @return array{sender: array{email: ?string, name: ?string, first_name: string, last_name: string}, bookings: Collection<int, Booking>, quotations: Collection<int, Quotation>, invoices: Collection<int, Invoice>}|null
     */
    public function guestPanel(): ?array
    {
        $conversation = $this->openConversation();

        if ($conversation === null) {
            return null;
        }

        $links = app(ConversationLinks::class);

        return [
            'sender' => $links->sender($conversation),
            'bookings' => auth()->user()->can('viewAny', Booking::class) ? $links->bookings($conversation) : collect(),
            'quotations' => auth()->user()->can('viewAny', Quotation::class) ? $links->quotations($conversation) : collect(),
            'invoices' => auth()->user()->can('viewAny', Invoice::class) ? $links->invoices($conversation) : collect(),
        ];
    }

    public function unlinkGuest(): void
    {
        $conversation = $this->openConversation();

        if ($conversation !== null && auth()->user()->can('update', $conversation)) {
            app(ConversationLinks::class)->linkGuest($conversation, null, auth()->user());
        }
    }

    public function unlinkBooking(): void
    {
        $conversation = $this->openConversation();

        if ($conversation !== null && auth()->user()->can('update', $conversation)) {
            app(ConversationLinks::class)->linkBooking($conversation, null, auth()->user());
        }
    }

    public function linkGuestAction(): Action
    {
        return Action::make('linkGuest')
            ->label('Link to a guest')
            ->icon(Heroicon::OutlinedLink)
            ->color('gray')
            ->size('sm')
            ->visible(fn (): bool => $this->openConversation() !== null && auth()->user()->can('viewAny', Guest::class))
            ->schema([
                Select::make('guest_id')->label('Guest')->required()->searchable()
                    ->helperText('Type part of the name, or the full email address.')
                    ->getSearchResultsUsing(fn (string $search): array => $this->searchGuests($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => Guest::query()->find($value)?->fullName()),
            ])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();
                $guest = Guest::query()->find($data['guest_id']);

                if ($conversation === null || $guest === null || ! auth()->user()->can('update', $conversation) || ! auth()->user()->can('view', $guest)) {
                    return;
                }

                app(ConversationLinks::class)->linkGuest($conversation, $guest, auth()->user());
                Notification::make()->success()->title('Linked to '.$guest->fullName())->send();
            });
    }

    public function createGuestAction(): Action
    {
        return Action::make('createGuest')
            ->label('New guest from this email')
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->size('sm')
            ->visible(fn (): bool => $this->openConversation() !== null && auth()->user()->can('create', Guest::class))
            ->fillForm(function (): array {
                $conversation = $this->openConversation();
                $sender = $conversation !== null ? app(ConversationLinks::class)->sender($conversation) : [];

                return ['first_name' => $sender['first_name'] ?? '', 'last_name' => $sender['last_name'] ?? '', 'email' => $sender['email'] ?? null];
            })
            ->schema([
                TextInput::make('first_name')->required()->maxLength(80),
                TextInput::make('last_name')->label('Surname')->required()->maxLength(80),
                TextInput::make('email')->email()->maxLength(190)
                    ->helperText('If exactly one guest already has this address, that guest is linked instead.'),
            ])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();

                if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
                    return;
                }

                $guest = app(ConversationLinks::class)->createGuest($conversation, (string) $data['first_name'], (string) $data['last_name'], $data['email'] ?? null, auth()->user());
                Notification::make()->success()->title('Linked to '.$guest->fullName())->send();
            });
    }

    public function linkBookingAction(): Action
    {
        return Action::make('linkBooking')
            ->label('Link to a booking')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->size('sm')
            ->visible(fn (): bool => $this->openConversation() !== null && auth()->user()->can('viewAny', Booking::class))
            ->schema([
                Select::make('booking_id')->label('Booking')->required()->searchable()
                    ->helperText('The guest\'s bookings are listed; type a reference to find another.')
                    ->options(fn (): array => $this->bookingOptions(Booking::query()->where('guest_id', $this->openConversation()?->guest_id ?? 0)->orderByDesc('arrival_date')->limit(20)->get()))
                    ->getSearchResultsUsing(fn (string $search): array => $this->bookingOptions(Booking::query()->where('reference', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%')->limit(20)->get()))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => ($booking = Booking::query()->find($value)) !== null ? $this->bookingLabel($booking) : null),
            ])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();
                $booking = Booking::query()->find($data['booking_id']);

                if ($conversation === null || $booking === null || ! auth()->user()->can('update', $conversation) || ! auth()->user()->can('view', $booking)) {
                    return;
                }

                app(ConversationLinks::class)->linkBooking($conversation, $booking, auth()->user());
                Notification::make()->success()->title('Linked to booking '.$booking->reference)->send();
            });
    }

    public function bookingLabel(Booking $booking): string
    {
        return $booking->reference.' · '.$booking->arrival_date?->format('j M').'–'.$booking->departure_date?->format('j M Y').' · '.$booking->status->label();
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, string>
     */
    private function bookingOptions(Collection $bookings): array
    {
        return $bookings->mapWithKeys(fn (Booking $booking): array => [$booking->id => $this->bookingLabel($booking)])->all();
    }

    /**
     * @return array<int, string>
     */
    private function searchGuests(string $search): array
    {
        $search = trim($search);

        if (str_contains($search, '@')) {
            $hash = Guest::lookupHash('email', $search);

            return Guest::query()->where('email_hash', $hash)->limit(20)->get()
                ->mapWithKeys(fn (Guest $guest): array => [$guest->id => $guest->fullName()])->all();
        }

        $query = Guest::query();

        foreach (preg_split('/\s+/', $search) ?: [] as $word) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word).'%';
            $query->where(fn ($where) => $where->where('first_name', 'ilike', $like)->orWhere('last_name', 'ilike', $like)->orWhere('company_name', 'ilike', $like));
        }

        return $query->orderBy('last_name')->limit(20)->get()
            ->mapWithKeys(fn (Guest $guest): array => [$guest->id => $guest->fullName().($guest->is_company && $guest->company_name ? ' ('.$guest->company_name.')' : '')])->all();
    }

    /**
     * MAIL-04: who else is writing a reply to the open conversation. While this user's own write window is open,
     * it also tells the others (the page refreshes every 30 seconds).
     *
     * @return list<string>
     */
    public function othersReplying(): array
    {
        $conversation = $this->openConversation();

        if ($conversation === null) {
            return [];
        }

        $teamwork = app(Teamwork::class);
        $composing = collect($this->mountedActions ?? [])->firstWhere('name', 'compose');

        if ($composing !== null && (int) ($composing['arguments']['message'] ?? 0) !== 0
            && $conversation->messages->contains('id', (int) $composing['arguments']['message'])) {
            $teamwork->startReplying($conversation, auth()->user());
        }

        return $teamwork->othersReplying($conversation, auth()->user());
    }

    public function setStatus(string $status): void
    {
        $conversation = $this->openConversation();

        if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
            return;
        }

        app(Teamwork::class)->setStatus($conversation, ConversationStatus::tryFrom($status), auth()->user());
    }

    public function assignToMe(): void
    {
        $conversation = $this->openConversation();

        if ($conversation !== null && auth()->user()->can('update', $conversation)) {
            app(Teamwork::class)->assign($conversation, auth()->user(), auth()->user());
        }
    }

    public function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Give to…')
            ->icon(Heroicon::OutlinedUserCircle)
            ->color('gray')
            ->size('sm')
            ->visible(fn (): bool => $this->openConversation() !== null)
            ->fillForm(fn (): array => ['assigned_to' => $this->openConversation()?->assigned_to])
            ->schema([
                Select::make('assigned_to')->label('Who handles this conversation')->placeholder('Nobody')
                    ->options(fn (): array => $this->teamOptions()),
            ])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();

                if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
                    return;
                }

                $assignee = filled($data['assigned_to'] ?? null) ? User::query()->find($data['assigned_to']) : null;

                try {
                    app(Teamwork::class)->assign($conversation, $assignee, auth()->user());
                } catch (InvalidArgumentException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                }
            });
    }

    public function addNoteAction(): Action
    {
        return Action::make('addNote')
            ->label('Add note')
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->color('gray')
            ->size('sm')
            ->modalDescription('Notes are for staff only and are never emailed.')
            ->visible(fn (): bool => $this->openConversation() !== null)
            ->schema([Textarea::make('body')->label('Note')->required()->rows(4)->maxLength(5000)])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();

                if ($conversation !== null && auth()->user()->can('update', $conversation)) {
                    app(Teamwork::class)->addNote($conversation, (string) $data['body'], auth()->user());
                }
            });
    }

    public function createTaskAction(): Action
    {
        return Action::make('createTask')
            ->label('Make a task')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->size('sm')
            ->visible(fn (): bool => $this->openConversation() !== null)
            ->fillForm(fn (): array => [
                'type' => TaskType::General->value,
                'title' => mb_substr((string) $this->openConversation()?->subject, 0, 120),
                'notes' => $this->openConversation()?->latestMessage?->snippet,
            ])
            ->schema([
                Select::make('type')->options(TaskType::options())->required()->native(false),
                TextInput::make('title')->required()->maxLength(255),
                DateTimePicker::make('due_at')->label('Due')->native(false)->seconds(false)->timezone('Africa/Johannesburg'),
                Textarea::make('notes')->rows(3)->maxLength(2000),
            ])
            ->action(function (array $data): void {
                $conversation = $this->openConversation();

                if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
                    return;
                }

                try {
                    $task = app(Teamwork::class)->createTask($conversation, $data, auth()->user());
                    Notification::make()->success()->title('Task created')->body($task->title)->send();
                } catch (AuthorizationException|InvalidArgumentException $exception) {
                    Notification::make()->danger()->title('Task not created')->body($exception->getMessage())->send();
                }
            });
    }

    /**
     * MAIL-04: notes and history of the open conversation.
     *
     * @return Collection<int, array{at: CarbonImmutable, by: ?string, text: string, note: bool}>
     */
    public function timeline(): Collection
    {
        $conversation = $this->openConversation();

        return $conversation !== null ? app(Teamwork::class)->timeline($conversation) : collect();
    }

    /**
     * Everyone who may open the current mailbox.
     *
     * @return array<int, string>
     */
    private function teamOptions(): array
    {
        $mailbox = $this->currentMailbox();

        if ($mailbox === null) {
            return [];
        }

        return User::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $user): bool => MailboxAccess::canOpen($user, $mailbox))
            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name])->all();
    }

    /**
     * MAIL-06: is the AI assistant on, and may this person use it on the open mailbox?
     */
    public function aiAvailable(): bool
    {
        $mailbox = $this->currentMailbox();

        return $mailbox !== null && app(MailAssistant::class)->availableTo(auth()->user(), $mailbox);
    }

    public function aiSummarise(): void
    {
        $this->withAi(fn (MailConversation $conversation) => app(MailAssistant::class)->summarise($conversation, auth()->user()));
    }

    public function aiSort(): void
    {
        $this->withAi(fn (MailConversation $conversation) => app(MailAssistant::class)->sort($conversation, auth()->user()));
    }

    public function aiPickDetails(): void
    {
        $this->withAi(fn (MailConversation $conversation) => app(MailAssistant::class)->pickDetails($conversation, auth()->user()));
    }

    /**
     * MAIL-06: the AI writes a reply that opens in the normal editor. Staff read, edit and press Send themselves.
     */
    public function aiDraftReply(): void
    {
        $this->withAi(function (MailConversation $conversation): void {
            $html = app(MailAssistant::class)->draftReply($conversation, auth()->user());
            $replyTo = $conversation->messages->where('is_outgoing', false)->last() ?? $conversation->messages->last();
            Cache::put($this->aiDraftKey($conversation->id), $html, now()->addMinutes(15));

            $this->mountAction('compose', ['mode' => ComposeMode::Reply->value, 'message' => $replyTo?->id, 'aiDraft' => true]);
        });
    }

    /**
     * MAIL-06: staff can change the label the AI suggested.
     */
    public function setCategory(string $category): void
    {
        $conversation = $this->openConversation();

        if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
            return;
        }

        $conversation->forceFill(['ai_category' => EmailCategory::tryFrom($category)])->save();
    }

    public function toggleUrgent(): void
    {
        $conversation = $this->openConversation();

        if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
            return;
        }

        $conversation->forceFill(['ai_urgent' => ! $conversation->ai_urgent])->save();
    }

    /**
     * @param  callable(MailConversation): mixed  $work
     */
    private function withAi(callable $work): void
    {
        $conversation = $this->openConversation();

        if ($conversation === null) {
            return;
        }

        try {
            $work($conversation);
        } catch (AiFailed $exception) {
            Notification::make()->warning()->title('AI assistant')->body($exception->getMessage())->send();
        }
    }

    private function aiDraftKey(int $conversationId): string
    {
        return 'mail-centre:ai-draft:'.auth()->id().':'.$conversationId;
    }

    public function composeAction(): Action
    {
        return Action::make('compose')
            ->label('New email')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (array $arguments): string => $this->composeMode($arguments)->label())
            ->modalWidth(Width::FourExtraLarge)
            ->visible(fn (): bool => $this->currentMailbox() !== null)
            ->fillForm(function (array $arguments): array {
                [$original, $draft] = [$this->composeOriginal($arguments), $this->composeDraft($arguments)];

                if (($writing = $original?->conversation ?? $draft?->conversation) !== null) {
                    app(Teamwork::class)->startReplying($writing, auth()->user());
                }

                $start = app(Composer::class)->start($this->currentMailbox(), $this->composeMode($arguments), $original, $draft);

                // MAIL-06: an AI draft goes above the signature and quoted email, for staff to edit.
                if (($arguments['aiDraft'] ?? false) && $original !== null && is_string($aiDraft = Cache::pull($this->aiDraftKey($original->mail_conversation_id)))) {
                    $start['body'] = $aiDraft.$start['body'];
                }

                return $start;
            })
            ->schema(fn (array $arguments): array => $this->composeSchema($this->composeOriginal($arguments)))
            ->modalSubmitActionLabel('Send')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('saveDraft', arguments: ['saveDraft' => true])->label('Save draft')->color('gray'),
            ])
            ->action(function (array $data, array $arguments, Action $action): void {
                $mailbox = $this->currentMailbox();
                $original = $this->composeOriginal($arguments);
                $draft = $this->composeDraft($arguments);
                $conversation = $original?->conversation ?? $draft?->conversation;

                if ($mailbox === null) {
                    return;
                }

                if ($arguments['saveDraft'] ?? false) {
                    app(Composer::class)->saveDraft($mailbox, auth()->user(), $data, $conversation, $original, $draft);
                    Notification::make()->success()->title('Draft saved')->body('Find it in Drafts.')->send();

                    return;
                }

                try {
                    $message = app(SendEmail::class)->handle(new OutgoingEmail(
                        mailbox: $mailbox,
                        sender: auth()->user(),
                        mode: ComposeMode::tryFrom((string) ($data['mode'] ?? '')) ?? ComposeMode::New,
                        to: array_values((array) ($data['to'] ?? [])),
                        cc: array_values((array) ($data['cc'] ?? [])),
                        bcc: array_values((array) ($data['bcc'] ?? [])),
                        subject: (string) ($data['subject'] ?? ''),
                        html: (string) ($data['body'] ?? ''),
                        uploads: Composer::uploads($data),
                        forwardedAttachmentIds: array_values(array_map('intval', (array) ($data['forwarded'] ?? []))),
                        replyTo: $original,
                        conversation: $conversation,
                        draft: $draft,
                        documents: array_values(array_map('strval', (array) ($data['documents'] ?? []))),
                    ));
                } catch (EmailNotSent $exception) {
                    Notification::make()->danger()->title('Not sent')->body($exception->getMessage())->persistent()->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Email sent')->send();
                app(Teamwork::class)->stopReplying($message->conversation, auth()->user());
                $this->conversation = $message->mail_conversation_id;
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function composeMode(array $arguments): ComposeMode
    {
        return ComposeMode::tryFrom((string) ($arguments['mode'] ?? '')) ?? $this->composeDraft($arguments)?->mode ?? ComposeMode::New;
    }

    /**
     * The message being replied to or forwarded, only from the open mailbox.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function composeOriginal(array $arguments): ?MailMessage
    {
        $id = $arguments['message'] ?? $this->composeDraft($arguments)?->reply_to_message_id;
        $message = $id !== null ? MailMessage::query()->with('attachments', 'conversation.guest', 'conversation.booking')->find((int) $id) : null;

        return $message !== null && $message->mailbox_id === $this->currentMailbox()?->id && auth()->user()->can('view', $message) ? $message : null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function composeDraft(array $arguments): ?MailDraft
    {
        if (! isset($arguments['draft'])) {
            return null;
        }

        return MailDraft::query()->whereKey((int) $arguments['draft'])->where('user_id', auth()->id())
            ->where('mailbox_id', $this->currentMailbox()?->id)->first();
    }

    /**
     * @return array<int, mixed>
     */
    private function composeSchema(?MailMessage $original): array
    {
        $composer = app(Composer::class);
        $templates = $composer->templates();
        $conversation = $original?->conversation ?? $this->openConversation();
        $links = app(ConversationLinks::class);
        $documents = $conversation === null ? [] : [
            ...$links->invoices($conversation)->filter(fn (Invoice $invoice): bool => auth()->user()->can('view', $invoice))
                ->mapWithKeys(fn (Invoice $invoice): array => ['invoice:'.$invoice->id => 'Invoice '.$invoice->number])->all(),
            ...$links->quotations($conversation)->filter(fn (Quotation $quotation): bool => auth()->user()->can('view', $quotation))
                ->mapWithKeys(fn (Quotation $quotation): array => ['quotation:'.$quotation->id => 'Quotation '.$quotation->number])->all(),
        ];
        $forwardable = $original?->attachments->where('is_inline', false)->mapWithKeys(fn ($file): array => [$file->id => (string) $file->filename])->all() ?? [];
        $addresses = fn (string $name, string $label): TagsInput => TagsInput::make($name)->label($label)
            ->placeholder('name@example.com')->splitKeys([',', ';', ' ', 'Tab'])
            ->nestedRecursiveRules(['email:rfc', 'max:254']);

        return [
            Hidden::make('mode'),
            Hidden::make('attachment_names'),
            $addresses('to', 'To')->required(),
            $addresses('cc', 'Cc'),
            $addresses('bcc', 'Bcc'),
            TextInput::make('subject')->maxLength(900),
            Select::make('template')->label('Insert a template')->options($templates)->dehydrated(false)->live()
                ->visible($templates !== [])
                ->afterStateUpdated(function (mixed $state, Set $set, Get $get) use ($composer, $original): void {
                    if (blank($state)) {
                        return;
                    }

                    try {
                        $text = $composer->renderTemplate((int) $state, $original?->conversation, auth()->user());
                        $set('body', $text.(string) $get('body'));
                    } catch (InvalidArgumentException) {
                        Notification::make()->warning()->title('This template needs a guest or booking linked to the conversation')->send();
                    }

                    $set('template', null);
                }),
            RichEditor::make('body')->label('Message')->required()
                ->toolbarButtons(['bold', 'italic', 'underline', 'strike', 'link', 'bulletList', 'orderedList', 'blockquote', 'undo', 'redo'])
                ->hintAction(Action::make('improveWording')->label('Improve wording (AI)')->icon(Heroicon::OutlinedSparkles)
                    ->visible(fn (): bool => $this->aiAvailable())
                    ->action(function (Get $get, Set $set) use ($conversation): void {
                        $state = $get('body');

                        try {
                            $set('body', app(MailAssistant::class)->improveWording($this->currentMailbox(), auth()->user(), is_string($state) ? $state : RichContentRenderer::make($state)->toHtml(), $conversation));
                        } catch (AiFailed $exception) {
                            Notification::make()->warning()->title('AI assistant')->body($exception->getMessage())->send();
                        }
                    })),
            CheckboxList::make('documents')->label('Attach documents (PDF)')->options($documents)->columns(2)
                ->visible($documents !== []),
            CheckboxList::make('forwarded')->label('Attachments of the original email')->options($forwardable)
                ->visible($forwardable !== []),
            FileUpload::make('attachments')->label('Attach files')->multiple()->maxFiles(10)
                ->disk((string) config('mail_centre.disk'))->directory('mail-centre/outgoing')->visibility('private')
                ->storeFileNamesIn('attachment_names')
                ->maxSize((int) config('mail_centre.max_attachment_kb'))
                ->helperText('Up to '.intdiv((int) config('mail_centre.max_attachment_kb'), 1024).' MB a file, '.intdiv((int) config('mail_centre.max_attachments_total_kb'), 1024).' MB together.'),
        ];
    }
}
