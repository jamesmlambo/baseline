<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SendStaffMessageRequest;
use App\Http\Resources\Staff\V1\StaffMessageResource;
use App\Http\Resources\Staff\V1\StaffPersonResource;
use App\Models\StaffMessage;
use App\Models\User;
use App\Policies\StaffMessagePolicy;
use App\Services\Messaging\StaffMessageAttachments;
use App\Services\Messaging\StaffMessages;
use App\Services\Staff\StaffSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MP-02, MSG-07: private staff messages in the apps, through the same StaffMessages service as the web page.
 * Only the two people in a conversation can read it.
 */
class MessageController extends Controller
{
    public function __construct(private readonly StaffMessages $messages) {}

    public function conversations(Request $request): JsonResponse
    {
        $this->allowed($request);

        return new JsonResponse([
            'unread' => $this->messages->unreadCount($request->user()),
            'conversations' => $this->messages->conversationsFor($request->user())->map(fn (array $row): array => [
                'person' => StaffPersonResource::make($row['person'])->resolve($request),
                'last' => StaffMessageResource::make($row['last'])->resolve($request),
                'unread' => $row['unread'],
            ])->values()->all(),
        ]);
    }

    public function people(Request $request): JsonResponse
    {
        $this->allowed($request);

        return new JsonResponse(['people' => StaffPersonResource::collection($this->messages->people($request->user()))->resolve($request)]);
    }

    /**
     * Reading the conversation marks what the other person sent as read, as on the web.
     */
    public function thread(Request $request, User $person, StaffSync $sync): JsonResponse
    {
        $this->allowed($request);
        $this->reachable($request, $person);
        $since = $request->validate(['since' => ['sometimes', 'date']])['since'] ?? null;

        $this->messages->markRead($request->user(), $person);

        if ($since !== null) {
            $changes = $sync->messagesSince($request->user(), $person, CarbonImmutable::parse($since));

            return new JsonResponse([
                'person' => StaffPersonResource::make($person)->resolve($request),
                'messages' => StaffMessageResource::collection($changes['messages'])->resolve($request),
                'next_since' => $changes['next_since'],
                'more' => $changes['more'],
            ]);
        }

        $nextSince = StaffSync::stamp(CarbonImmutable::now());

        return new JsonResponse([
            'person' => StaffPersonResource::make($person)->resolve($request),
            'messages' => StaffMessageResource::collection($this->messages->thread($request->user(), $person))->resolve($request),
            'next_since' => $nextSince,
        ]);
    }

    public function send(SendStaffMessageRequest $request, User $person): JsonResponse
    {
        $this->allowed($request);
        $this->reachable($request, $person);

        $message = $this->messages->send($request->user(), $person, (string) $request->input('body', ''), array_values((array) $request->file('attachments', [])));

        return new JsonResponse(['message' => StaffMessageResource::make($message)->resolve($request)], 201);
    }

    /**
     * MSG-07: the sender deletes their message for both people; anyone else gets the web's refusal as a 403.
     */
    public function destroy(Request $request, StaffMessage $message): JsonResponse
    {
        $this->allowed($request);
        abort_unless(in_array($request->user()->id, [$message->sender_id, $message->recipient_id], true), 404);

        return new JsonResponse(['message' => StaffMessageResource::make($this->messages->delete($request->user(), $message))->resolve($request)]);
    }

    /**
     * The same rule as the website: only the message's sender and recipient may open its attachment.
     */
    public function attachment(Request $request, StaffMessage $message, Media $media, StaffMessageAttachments $attachments): StreamedResponse
    {
        $this->allowed($request);

        return $attachments->respond($request->user(), $message, $media, $request->boolean('download'));
    }

    private function allowed(Request $request): void
    {
        abort_unless(StaffMessagePolicy::canMessage($request->user()), 403);
    }

    /**
     * Someone who can be messaged now, or (to read old messages) someone who has since left. Anyone else is 404.
     */
    private function reachable(Request $request, User $person): void
    {
        $known = $this->messages->people($request->user())->contains('id', $person->id)
            || StaffMessage::query()->between((int) $request->user()->id, $person->id)->exists();

        abort_unless($known, 404);
    }
}
