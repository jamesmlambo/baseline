<?php

declare(strict_types=1);

namespace App\Services\Website;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Copies website room content from one database to another (the laptop to the Laravel Cloud
 * staging site): amenities (by name), room types (by slug), their rooms (by code), ticked
 * amenities, and header and gallery photos with their website sizes; website pages (by key) and
 * services such as spa treatments and VIP areas (by slug) with their photos; redirects; and the public
 * contact details. Bookings, guests, payments and users are never touched. Running it again only adds
 * what is missing and updates what changed.
 */
final class CloudContentCopy
{
    private const TYPE_MODEL = 'App\\Models\\AccommodationType';

    private const TYPE_COLUMNS = ['name', 'slug', 'summary', 'description', 'base_occupancy', 'max_occupancy', 'base_nightly_rate_cents', 'extra_guest_nightly_cents', 'sort_order', 'is_active', 'is_demo'];

    private const AMENITY_COLUMNS = ['category', 'icon', 'description', 'sort_order', 'is_published', 'is_demo'];

    private const PAGE_MODEL = 'App\\Models\\Page';

    private const SERVICE_MODEL = 'App\\Models\\Service';

    private const PAGE_COLUMNS = ['slug', 'title', 'nav_label', 'summary', 'body', 'meta_title', 'meta_description', 'is_published', 'is_demo'];

    private const SERVICE_COLUMNS = [
        'name', 'category', 'description', 'duration_minutes', 'slot_interval_minutes', 'price_cents', 'pricing', 'price_tiers', 'capacity_unit', 'capacity',
        'max_party_size', 'min_notice_minutes', 'cancellation_cutoff_hours', 'opening_hours', 'resource_types', 'restrictions',
        'charge_to_room_allowed', 'bookable_by_guests', 'requires_indemnity', 'is_active', 'is_demo', 'sort_order',
    ];

    /** Only the public contact details: other settings may rightly differ between the laptop and Cloud. */
    private const SETTING_GROUP = 'contact';

    /** Other settings shown to guests on the website. */
    private const SETTING_KEYS = ['booking.check_in_time', 'booking.check_out_time', 'booking.reception_email', 'general.site_name', 'payments.document_terms', 'website.intro', 'website.tagline'];

    private const FAQ_COLUMNS = ['category', 'answer', 'sort_order', 'is_published', 'is_demo'];

    private const POST_MODEL = 'App\\Models\\Post';

    /** Who wrote or published a post is not copied: staff accounts differ between the laptop and Cloud. */
    private const POST_COLUMNS = ['type', 'status', 'title', 'excerpt', 'body', 'event_starts_at', 'event_ends_at', 'event_location', 'meta_title', 'meta_description', 'published_at', 'is_demo'];

    /** @var list<string> */
    private array $report = [];

    /** @var array{types: int, rooms: int, amenities: int, photos: int, pages: int, services: int, posts: int, faqs: int, redirects: int, settings: int} */
    private array $counts = ['types' => 0, 'rooms' => 0, 'amenities' => 0, 'photos' => 0, 'pages' => 0, 'services' => 0, 'posts' => 0, 'faqs' => 0, 'redirects' => 0, 'settings' => 0];

    /** @var list<int> target media ids whose files must be removed once the rows are saved */
    private array $removedMedia = [];

    public function __construct(
        private readonly Connection $source,
        private readonly Connection $target,
        private readonly Filesystem $sourcePhotos,
        private readonly Filesystem $targetPhotos,
    ) {}

    /**
     * @param  bool  $apply  false = dry run: report what would change, change nothing
     * @return array{report: list<string>, counts: array{types: int, rooms: int, amenities: int, photos: int, pages: int, services: int, posts: int, faqs: int, redirects: int, settings: int}}
     */
    public function run(bool $apply): array
    {
        $uploads = [];
        $work = function () use ($apply, &$uploads): void {
            $this->copyAmenities($apply);
            $targetAmenities = $this->target->table('amenities')->pluck('id', 'name');

            foreach ($this->source->table('accommodation_types')->where('is_demo', false)->orderBy('sort_order')->orderBy('id')->get() as $type) {
                $targetTypeId = $this->copyType($type, $apply);
                $this->copyRooms($type, $targetTypeId, $apply);
                $this->copyTickedAmenities($type, $targetTypeId, $targetAmenities, $apply);
                $uploads = [...$uploads, ...$this->mirrorPhotos(self::TYPE_MODEL, (int) $type->id, $targetTypeId, ['header', 'gallery'], "room type {$type->name}", $apply)];
            }

            $uploads = [...$uploads, ...$this->copyPages($apply), ...$this->copyServices($apply)];
            $uploads = [...$uploads, ...$this->copyPosts($apply)];
            $this->copyFaqs($apply);
            $this->copyRedirects($apply);
            $this->copySettings($apply);
            $this->copyMessageTemplateWording($apply);
        };

        $apply ? $this->target->transaction($work) : $work();

        foreach ($this->removedMedia as $targetId) {
            $this->targetPhotos->deleteDirectory((string) $targetId);
        }

        // Files go up once the rows are safely saved.
        foreach ($uploads as [$sourceId, $targetId]) {
            foreach ($this->sourcePhotos->allFiles((string) $sourceId) as $file) {
                $this->targetPhotos->put($targetId.substr($file, strlen((string) $sourceId)), (string) $this->sourcePhotos->get($file));
            }
        }

        return ['report' => $this->report, 'counts' => $this->counts];
    }

    private function copyAmenities(bool $apply): void
    {
        foreach ($this->source->table('amenities')->where('is_demo', false)->orderBy('sort_order')->get() as $amenity) {
            $values = collect((array) $amenity)->only(self::AMENITY_COLUMNS)->all();
            $existing = $this->target->table('amenities')->where('name', $amenity->name)->first();

            if ($existing === null) {
                $this->note("+ amenity {$amenity->name}");
                $this->counts['amenities']++;
                if ($apply) {
                    $this->target->table('amenities')->insert($values + ['name' => $amenity->name, 'created_at' => now(), 'updated_at' => now()]);
                }
            } elseif ($this->changed($existing, $values) !== []) {
                $this->note("~ amenity {$amenity->name}: ".implode(', ', $this->changed($existing, $values)));
                $this->counts['amenities']++;
                if ($apply) {
                    $this->target->table('amenities')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
                }
            }
        }
    }

    private function copyType(object $type, bool $apply): int
    {
        $values = collect((array) $type)->only(self::TYPE_COLUMNS)->all();
        $existing = $this->target->table('accommodation_types')->where('slug', $type->slug)->first();

        if ($existing === null) {
            $this->note("+ room type {$type->name} ({$type->slug})");
            $this->counts['types']++;

            return $apply ? (int) $this->target->table('accommodation_types')->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]) : 0;
        }

        $changed = $this->changed($existing, $values);
        if ($changed !== []) {
            $this->note("~ room type {$type->name} ({$type->slug}): ".implode(', ', $changed));
            $this->counts['types']++;
            if ($apply) {
                $this->target->table('accommodation_types')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
            }
        }

        return (int) $existing->id;
    }

    private function copyRooms(object $type, int $targetTypeId, bool $apply): void
    {
        foreach ($this->source->table('rooms')->where('accommodation_type_id', $type->id)->orderBy('sort_order')->get() as $room) {
            $values = ['accommodation_type_id' => $targetTypeId, 'name' => $room->name, 'internal_notes' => $room->internal_notes, 'sort_order' => $room->sort_order, 'is_active' => $room->is_active, 'is_demo' => $room->is_demo];
            $existing = $this->target->table('rooms')->where('code', $room->code)->first();

            if ($existing === null) {
                $this->note("    + room {$room->name} ({$room->code})");
                $this->counts['rooms']++;
                if ($apply) {
                    $this->target->table('rooms')->insert($values + ['code' => $room->code, 'created_at' => now(), 'updated_at' => now()]);
                }
            } elseif (($changed = $this->changed($existing, $targetTypeId === 0 ? array_diff_key($values, ['accommodation_type_id' => 0]) : $values)) !== []) {
                $this->note("    ~ room {$room->name} ({$room->code}): ".implode(', ', $changed));
                $this->counts['rooms']++;
                if ($apply) {
                    $this->target->table('rooms')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
                }
            }
        }
    }

    /**
     * @param  Collection<string, int>  $targetAmenities  name => id
     */
    private function copyTickedAmenities(object $type, int $targetTypeId, Collection $targetAmenities, bool $apply): void
    {
        $names = $this->source->table('accommodation_type_amenity')
            ->join('amenities', 'amenities.id', '=', 'accommodation_type_amenity.amenity_id')
            ->where('accommodation_type_amenity.accommodation_type_id', $type->id)
            ->pluck('amenities.name');

        $missing = $names->reject(fn (string $name): bool => $targetAmenities->has($name));
        if ($missing->isNotEmpty()) {
            $this->note('    ! not on the target (demo amenities?): '.$missing->implode(', '));
        }

        if (! $apply || $targetTypeId === 0) {
            return;
        }

        $this->target->table('accommodation_type_amenity')->where('accommodation_type_id', $targetTypeId)->delete();
        foreach ($names->map(fn (string $name): ?int => $targetAmenities->get($name))->filter() as $amenityId) {
            $this->target->table('accommodation_type_amenity')->insert(['accommodation_type_id' => $targetTypeId, 'amenity_id' => $amenityId]);
        }
    }

    /**
     * Website pages (matched by their fixed key) and their header and gallery photos.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function copyPages(bool $apply): array
    {
        $uploads = [];

        foreach ($this->source->table('pages')->whereNotNull('key')->orderBy('id')->get() as $page) {
            $values = collect((array) $page)->only(self::PAGE_COLUMNS)->all();
            $targetId = $this->upsert('pages', 'key', $page->key, $values, "page {$page->title}", 'pages', $apply);
            $uploads = [...$uploads, ...$this->mirrorPhotos(self::PAGE_MODEL, (int) $page->id, $targetId, ['hero', 'gallery'], "page {$page->title}", $apply)];
        }

        return $uploads;
    }

    /**
     * Bookable services (spa treatments, day visits, VIP areas), matched by slug, with their photos.
     * Demo services are only updated (e.g. switched off), never added.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function copyServices(bool $apply): array
    {
        $uploads = [];

        foreach ($this->source->table('services')->orderBy('sort_order')->orderBy('id')->get() as $service) {
            if ($service->is_demo && ! $this->target->table('services')->where('slug', $service->slug)->exists()) {
                continue;
            }

            $values = collect((array) $service)->only(self::SERVICE_COLUMNS)->all();
            $targetId = $this->upsert('services', 'slug', $service->slug, $values, "service {$service->name}", 'services', $apply);
            $uploads = [...$uploads, ...$this->mirrorPhotos(self::SERVICE_MODEL, (int) $service->id, $targetId, ['photo', 'gallery'], "service {$service->name}", $apply)];
        }

        return $uploads;
    }

    /**
     * News, events and promotions (matched by slug) with their cover and gallery photos. Demo posts are never copied.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function copyPosts(bool $apply): array
    {
        $uploads = [];

        foreach ($this->source->table('posts')->where('is_demo', false)->orderBy('id')->get() as $post) {
            $values = collect((array) $post)->only(self::POST_COLUMNS)->all();
            $targetId = $this->upsert('posts', 'slug', $post->slug, $values, "post {$post->title}", 'posts', $apply);
            $uploads = [...$uploads, ...$this->mirrorPhotos(self::POST_MODEL, (int) $post->id, $targetId, ['cover', 'gallery'], "post {$post->title}", $apply)];
        }

        return $uploads;
    }

    /**
     * Frequently asked questions, matched by question. Demo questions are only updated, never added.
     */
    private function copyFaqs(bool $apply): void
    {
        foreach ($this->source->table('faqs')->orderBy('sort_order')->orderBy('id')->get() as $faq) {
            if ($faq->is_demo && ! $this->target->table('faqs')->where('question', $faq->question)->exists()) {
                continue;
            }

            $values = collect((array) $faq)->only(self::FAQ_COLUMNS)->all();
            $this->upsert('faqs', 'question', $faq->question, $values, "FAQ {$faq->question}", 'faqs', $apply);
        }
    }

    /**
     * The wording of guest message templates (e.g. after the guesthouse name changed). Only templates
     * the Cloud site already has are updated, matched by key, channel and language.
     */
    private function copyMessageTemplateWording(bool $apply): void
    {
        foreach ($this->source->table('message_templates')->orderBy('id')->get() as $template) {
            $existing = $this->target->table('message_templates')
                ->where('key', $template->key)->where('channel', $template->channel)->where('language', $template->language)->first();

            if ($existing === null || $existing->body === $template->body) {
                continue;
            }

            $this->note("~ message template {$template->name} ({$template->channel})");
            $this->counts['settings']++;
            if ($apply) {
                $this->target->table('message_templates')->where('id', $existing->id)->update(['body' => $template->body, 'updated_at' => now()]);
            }
        }
    }

    private function copyRedirects(bool $apply): void
    {
        foreach ($this->source->table('redirects')->orderBy('id')->get() as $redirect) {
            $values = ['to_path' => $redirect->to_path, 'status_code' => $redirect->status_code, 'is_active' => $redirect->is_active];
            $this->upsert('redirects', 'from_path', $redirect->from_path, $values, "redirect {$redirect->from_path} → {$redirect->to_path}", 'redirects', $apply);
        }
    }

    private function copySettings(bool $apply): void
    {
        $changed = false;

        foreach ($this->source->table('settings')->where(fn ($query) => $query->where('group', self::SETTING_GROUP)->orWhereIn('key', self::SETTING_KEYS))->orderBy('id')->get() as $setting) {
            $existing = $this->target->table('settings')->where('key', $setting->key)->first();
            $values = ['value' => $setting->value, 'is_pending_client_decision' => $setting->is_pending_client_decision];

            // A setting added since Cloud was set up (e.g. the website address) is added with its label and help text.
            if ($existing === null) {
                $this->note("+ setting {$setting->key}");
                $this->counts['settings']++;
                $changed = true;
                if ($apply) {
                    $this->target->table('settings')->insert(collect((array) $setting)->except(['id', 'created_at', 'updated_at'])->all() + ['created_at' => now(), 'updated_at' => now()]);
                }

                continue;
            }

            if ($this->changed($existing, $values) === []) {
                continue;
            }

            $this->note("~ setting {$setting->key}");
            $this->counts['settings']++;
            $changed = true;
            if ($apply) {
                $this->target->table('settings')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
            }
        }

        // Settings are cached on the site: drop the cached copy so the new values show at once.
        if ($apply && $changed && $this->target->getSchemaBuilder()->hasTable('cache')) {
            $this->target->table('cache')->where('key', 'like', '%settings.all')->delete();
        }
    }

    /**
     * Inserts or updates one row matched on a unique column, and reports it.
     *
     * @param  array<string, mixed>  $values
     * @param  'pages'|'services'|'posts'|'faqs'|'redirects'  $count
     * @return int the target id, or 0 for a row that a dry run would add
     */
    private function upsert(string $table, string $matchColumn, string $matchValue, array $values, string $label, string $count, bool $apply): int
    {
        $existing = $this->target->table($table)->where($matchColumn, $matchValue)->first();

        if ($existing === null) {
            $this->note("+ {$label}");
            $this->counts[$count]++;

            return $apply ? (int) $this->target->table($table)->insertGetId($values + [$matchColumn => $matchValue, 'created_at' => now(), 'updated_at' => now()]) : 0;
        }

        $changed = $this->changed($existing, $values);
        if ($changed !== []) {
            $this->note("~ {$label}: ".implode(', ', $changed));
            $this->counts[$count]++;
            if ($apply) {
                $this->target->table($table)->where('id', $existing->id)->update($values + ['updated_at' => now()]);
            }
        }

        return (int) $existing->id;
    }

    /**
     * Makes each photo collection on the target match the laptop exactly (same files, same order):
     * when anything differs, the target's photos in that collection are replaced.
     *
     * @param  list<string>  $collections
     * @return list<array{0: int, 1: int}>
     */
    private function mirrorPhotos(string $modelType, int $sourceId, int $targetId, array $collections, string $label, bool $apply): array
    {
        $uploads = [];

        foreach ($collections as $collection) {
            $sourceRows = $this->source->table('media')->where('model_type', $modelType)->where('model_id', $sourceId)
                ->where('collection_name', $collection)->orderBy('order_column')->orderBy('id')->get();
            $targetRows = $targetId === 0 ? collect() : $this->target->table('media')->where('model_type', $modelType)->where('model_id', $targetId)
                ->where('collection_name', $collection)->orderBy('order_column')->orderBy('id')->get();

            if ($sourceRows->pluck('file_name')->all() === $targetRows->pluck('file_name')->all()) {
                continue;
            }

            $this->note("    ~ {$label}: {$collection} photos ({$sourceRows->count()})");
            $this->counts['photos'] += $sourceRows->count();

            if (! $apply) {
                continue;
            }

            $this->target->table('media')->whereIn('id', $targetRows->pluck('id'))->delete();
            $this->removedMedia = [...$this->removedMedia, ...$targetRows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()];

            foreach ($sourceRows as $media) {
                $row = collect((array) $media)->except(['id', 'uuid', 'model_id', 'created_at', 'updated_at'])->all();
                $uploads[] = [(int) $media->id, (int) $this->target->table('media')->insertGetId($row + ['uuid' => (string) Str::uuid(), 'model_id' => $targetId, 'created_at' => now(), 'updated_at' => now()])];
            }
        }

        return $uploads;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private function changed(object $existing, array $values): array
    {
        return collect($values)
            ->filter(fn (mixed $value, string $column): bool => $this->normalise($existing->{$column} ?? null) !== $this->normalise($value))
            ->keys()
            ->values()
            ->all();
    }

    private function normalise(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            $value === null => '',
            // Timestamps can come back in different time zones from the two databases.
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $value) === 1 => CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s'),
            default => (string) $value,
        };
    }

    private function note(string $line): void
    {
        $this->report[] = $line;
    }
}
