<?php

declare(strict_types=1);

namespace App\Filament\Staff\Pages;

use App\Models\StaffMessage;
use App\Models\User;
use App\Policies\StaffMessagePolicy;
use App\Services\Messaging\StaffMessages;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * MSG-07: private messages between anyone with a staff login — workers among themselves, with managers or
 * reception. Left: the people you have messages with (unread counts) and "New message"; right: the
 * conversation, refreshed every few seconds. Only the two people in a conversation can read it.
 */
class Messages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'phosphor-chats-circle-duotone';

    protected static ?string $navigationLabel = 'Messages';

    protected static ?string $title = 'Messages';

    protected static ?string $slug = 'messages';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.messages';

    /** The person whose conversation is open (their user id). */
    #[Url]
    public ?int $with = null;

    public string $body = '';

    public ?int $newPerson = null;

    /** @var array<int, TemporaryUploadedFile> PDF files or pictures waiting to be sent. */
    public array $attachments = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && StaffMessagePolicy::canMessage($user);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $unread = $user !== null ? app(StaffMessages::class)->unreadCount($user) : 0;

        return $unread > 0 ? (string) $unread : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /**
     * @return Collection<int, array{person: User, last: StaffMessage, unread: int}>
     */
    public function conversations(): Collection
    {
        return app(StaffMessages::class)->conversationsFor(auth()->user());
    }

    /**
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return app(StaffMessages::class)->people(auth()->user());
    }

    public function person(): ?User
    {
        if ($this->with === null) {
            return null;
        }

        // Someone who can be messaged, or (to read old messages) someone who has since left.
        return $this->people()->firstWhere('id', $this->with)
            ?? (StaffMessage::query()->between((int) auth()->id(), $this->with)->exists() ? User::query()->find($this->with) : null);
    }

    /**
     * The open conversation. Opening (or refreshing) it marks what the other person sent as read.
     *
     * @return Collection<int, StaffMessage>
     */
    public function thread(): Collection
    {
        $person = $this->person();

        if ($person === null) {
            return collect();
        }

        $messages = app(StaffMessages::class);
        $messages->markRead(auth()->user(), $person);

        return $messages->thread(auth()->user(), $person);
    }

    public function open(int $userId): void
    {
        $this->with = $userId;
        $this->body = '';
        $this->attachments = [];
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
    }

    public function updatedNewPerson(?int $userId): void
    {
        if ($userId !== null) {
            $this->open($userId);
            $this->newPerson = null;
        }
    }

    public function send(): void
    {
        $person = $this->person();

        if ($person === null) {
            Notification::make()->danger()->title('Choose who to message first.')->send();

            return;
        }

        $this->validate([
            'attachments' => ['array', 'max:'.StaffMessage::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:'.implode(',', StaffMessage::ATTACHMENT_EXTENSIONS), 'mimetypes:'.implode(',', StaffMessage::ATTACHMENT_TYPES), 'max:'.StaffMessage::MAX_ATTACHMENT_KB],
        ], [
            'attachments.max' => 'Attach at most '.StaffMessage::MAX_ATTACHMENTS.' files to one message.',
            'attachments.*.mimes' => 'Only PDF files and pictures (JPG, PNG, WebP, GIF) can be attached.',
            'attachments.*.mimetypes' => 'Only PDF files and pictures (JPG, PNG, WebP, GIF) can be attached.',
            'attachments.*.max' => 'Attachments can be up to 10 MB each.',
        ]);

        try {
            app(StaffMessages::class)->send(auth()->user(), $person, $this->body, array_values($this->attachments));
            $this->body = '';
            $this->attachments = [];
        } catch (InvalidArgumentException|AuthorizationException $exception) {
            Notification::make()->danger()->title('Not sent')->body($exception->getMessage())->send();
        }
    }

    /**
     * MSG-07: the sender deletes their message for both people (the button asks first).
     */
    public function deleteMessage(int $messageId): void
    {
        $message = StaffMessage::query()->involving((int) auth()->id())->find($messageId);

        if ($message === null) {
            return;
        }

        try {
            app(StaffMessages::class)->delete(auth()->user(), $message);
            Notification::make()->success()->title('Message deleted')->send();
        } catch (AuthorizationException $exception) {
            Notification::make()->danger()->title('Not deleted')->body($exception->getMessage())->send();
        }
    }

    public static function roleLabel(User $user): string
    {
        return StaffMessages::roleLabel($user);
    }
}
