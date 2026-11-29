<?php

declare(strict_types=1);

use App\Enums\AmenityCategory;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Enums\ServiceCategory;
use App\Models\AccommodationType;
use App\Models\Amenity;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\Website\CloudContentCopy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The "Cloud" side is an empty copy of all tables in a separate schema of the test database.
 */
beforeEach(function (): void {
    // Its own connection (outside the test's transaction), so the schema and tables are really there.
    config(['database.connections.copy_target' => array_merge(config('database.connections.pgsql'), ['search_path' => 'copy_target'])]);
    DB::purge('copy_target');
    DB::connection('copy_target')->statement('DROP SCHEMA IF EXISTS copy_target CASCADE');
    DB::connection('copy_target')->statement('CREATE SCHEMA copy_target');
    Artisan::call('migrate', ['--database' => 'copy_target', '--force' => true]);

    Storage::fake('public');
    Storage::fake('cloud_public');
});

afterEach(function (): void {
    DB::connection('copy_target')->statement('DROP SCHEMA IF EXISTS copy_target CASCADE');
    DB::connection('copy_target')->disconnect();
});

function contentCopy(): CloudContentCopy
{
    return new CloudContentCopy(DB::connection(), DB::connection('copy_target'), Storage::disk('public'), Storage::disk('cloud_public'));
}

function laptopRoomType(): AccommodationType
{
    $type = AccommodationType::factory()->create(['name' => 'Garden Room', 'slug' => 'garden-room', 'is_demo' => false, 'base_nightly_rate_cents' => 95_000, 'description' => 'Quiet, with a garden view.']);
    $type->rooms()->create(['name' => 'Room 1', 'code' => 'G1', 'sort_order' => 1, 'is_active' => true, 'is_demo' => false]);
    $amenity = Amenity::query()->create(['name' => 'Bird feeder', 'category' => AmenityCategory::Room, 'icon' => 'phosphor-bird-duotone', 'is_published' => true]);
    $type->amenities()->attach($amenity);

    // A photo on the public disk with one website size, as the media library stores them.
    $mediaId = DB::table('media')->insertGetId([
        'model_type' => AccommodationType::class, 'model_id' => $type->id, 'uuid' => (string) str()->uuid(),
        'collection_name' => 'gallery', 'name' => 'garden', 'file_name' => 'garden.jpg', 'mime_type' => 'image/jpeg',
        'disk' => 'public', 'conversions_disk' => 'public', 'size' => 4, 'manipulations' => '[]', 'custom_properties' => '[]',
        'generated_conversions' => '{"card":true}', 'responsive_images' => '[]', 'order_column' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    Storage::disk('public')->put("{$mediaId}/garden.jpg", 'JPEG');
    Storage::disk('public')->put("{$mediaId}/conversions/garden-card.webp", 'WEBP');

    return $type;
}

it('WEB-08 shows what would be copied in a dry run and changes nothing', function (): void {
    laptopRoomType();
    AccommodationType::factory()->create(['slug' => 'demo-room', 'is_demo' => true]);

    $result = contentCopy()->run(apply: false);

    expect($result['report'])->toContain('+ room type Garden Room (garden-room)', '    + room Room 1 (G1)', '+ amenity Bird feeder', '    ~ room type Garden Room: gallery photos (1)')
        ->and(implode("\n", $result['report']))->not->toContain('demo-room')
        ->and(DB::connection('copy_target')->table('accommodation_types')->count())->toBe(0)
        ->and(Storage::disk('cloud_public')->allFiles())->toBe([]);
});

it('WEB-08 copies room types, rooms, amenities and photos, and copies nothing twice', function (): void {
    $type = laptopRoomType();
    DB::connection('copy_target')->table('amenities')->insert(['name' => 'Wi-Fi', 'category' => 'room', 'sort_order' => 1, 'is_published' => true, 'is_demo' => false, 'created_at' => now(), 'updated_at' => now()]);

    $first = contentCopy()->run(apply: true);
    $target = DB::connection('copy_target');
    $cloudType = $target->table('accommodation_types')->where('slug', 'garden-room')->first();
    $cloudPhoto = $target->table('media')->where('model_id', $cloudType->id)->first();

    expect($first['counts'])->toBe(['types' => 1, 'rooms' => 1, 'amenities' => 1, 'photos' => 1, 'pages' => 0, 'services' => 0, 'posts' => 0, 'faqs' => 0, 'redirects' => 0, 'settings' => 0])
        ->and((int) $cloudType->base_nightly_rate_cents)->toBe(95_000)
        ->and($cloudType->description)->toBe('Quiet, with a garden view.')
        ->and($target->table('rooms')->where('code', 'G1')->value('accommodation_type_id'))->toBe($cloudType->id)
        ->and($target->table('accommodation_type_amenity')->where('accommodation_type_id', $cloudType->id)->count())->toBe(1)
        ->and(Storage::disk('cloud_public')->get("{$cloudPhoto->id}/garden.jpg"))->toBe('JPEG')
        ->and(Storage::disk('cloud_public')->get("{$cloudPhoto->id}/conversions/garden-card.webp"))->toBe('WEBP')
        ->and($target->table('amenities')->where('name', 'Wi-Fi')->exists())->toBeTrue();

    // A later price change on the laptop is the only thing copied next time.
    $type->update(['base_nightly_rate_cents' => 110_000]);
    $second = contentCopy()->run(apply: true);

    expect($second['report'])->toBe(['~ room type Garden Room (garden-room): base_nightly_rate_cents'])
        ->and((int) $target->table('accommodation_types')->where('slug', 'garden-room')->value('base_nightly_rate_cents'))->toBe(110_000)
        ->and($target->table('media')->count())->toBe(1);

    // A room photo removed on the laptop is removed on Cloud too.
    DB::table('media')->where('model_type', AccommodationType::class)->delete();
    contentCopy()->run(apply: true);

    expect($target->table('media')->count())->toBe(0)
        ->and(Storage::disk('cloud_public')->exists("{$cloudPhoto->id}/garden.jpg"))->toBeFalse();
});

function laptopMedia(string $modelType, int $modelId, string $collection, string $fileName, int $order = 1): int
{
    $id = DB::table('media')->insertGetId([
        'model_type' => $modelType, 'model_id' => $modelId, 'uuid' => (string) str()->uuid(),
        'collection_name' => $collection, 'name' => $fileName, 'file_name' => $fileName, 'mime_type' => 'image/jpeg',
        'disk' => 'public', 'conversions_disk' => 'public', 'size' => 4, 'manipulations' => '[]', 'custom_properties' => '[]',
        'generated_conversions' => '[]', 'responsive_images' => '[]', 'order_column' => $order, 'created_at' => now(), 'updated_at' => now(),
    ]);
    Storage::disk('public')->put("{$id}/{$fileName}", $fileName);

    return $id;
}

it('WEB-08 copies pages, services, redirects and contact details, and keeps their photos the same as the laptop', function (): void {
    $target = DB::connection('copy_target');
    $page = Page::query()->create(['key' => 'spa', 'slug' => 'spa-and-massage', 'title' => 'Spa & Massage', 'body' => '<p>Relax.</p>', 'is_published' => true, 'is_demo' => false]);
    $target->table('pages')->insert(['key' => 'spa', 'slug' => 'spa-and-massage', 'title' => 'Spa & Massage', 'body' => '<p>DEMO</p>', 'is_published' => true, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
    laptopMedia(Page::class, $page->id, 'hero', 'room.jpg');
    $massage = Service::query()->create(['name' => 'Foot massage', 'slug' => 'foot-massage', 'category' => ServiceCategory::Spa, 'duration_minutes' => 30, 'price_cents' => 18_000, 'opening_hours' => []]);
    $first = laptopMedia(Service::class, $massage->id, 'gallery', 'first.jpg', 1);
    laptopMedia(Service::class, $massage->id, 'gallery', 'second.jpg', 2);
    Service::query()->create(['name' => 'DEMO Braai', 'slug' => 'demo-braai', 'category' => ServiceCategory::Braai, 'duration_minutes' => 60, 'price_cents' => 100, 'opening_hours' => [], 'is_demo' => true]);
    Redirect::query()->create(['from_path' => '/services', 'to_path' => '/leisure-facilities']);
    Setting::query()->create(['group' => 'contact', 'key' => 'contact.phone', 'label' => 'Phone', 'value' => '057 353 1660']);
    Setting::query()->create(['group' => 'general', 'key' => 'general.local_only', 'label' => 'Local', 'value' => 'laptop']);
    Setting::query()->create(['group' => 'contact', 'key' => 'contact.website', 'label' => 'Website address', 'value' => 'www.example.co.za']);
    $target->table('settings')->insert(['group' => 'contact', 'key' => 'contact.phone', 'label' => 'Phone', 'value' => null, 'created_at' => now(), 'updated_at' => now()]);

    contentCopy()->run(apply: true);

    $cloudService = $target->table('services')->where('slug', 'foot-massage')->first();
    $cloudGallery = $target->table('media')->where('model_type', Service::class)->where('model_id', $cloudService->id)->orderBy('order_column')->get();

    expect($target->table('pages')->where('key', 'spa')->first())->body->toBe('<p>Relax.</p>')->is_demo->toBeFalse()
        ->and((int) $cloudService->price_cents)->toBe(18_000)
        ->and($cloudGallery->pluck('file_name')->all())->toBe(['first.jpg', 'second.jpg'])
        ->and(Storage::disk('cloud_public')->get("{$cloudGallery[1]->id}/second.jpg"))->toBe('second.jpg')
        ->and($target->table('media')->where('model_type', Page::class)->value('file_name'))->toBe('room.jpg')
        ->and($target->table('services')->where('slug', 'demo-braai')->exists())->toBeFalse()
        ->and($target->table('redirects')->where('from_path', '/services')->value('to_path'))->toBe('/leisure-facilities')
        ->and(json_decode((string) $target->table('settings')->where('key', 'contact.phone')->value('value')))->toBe('057 353 1660')
        ->and($target->table('settings')->where('key', 'general.local_only')->exists())->toBeFalse()
        ->and(json_decode((string) $target->table('settings')->where('key', 'contact.website')->value('value')))->toBe('www.example.co.za');

    // A photo removed on the laptop is removed on Cloud too, files included.
    DB::table('media')->where('id', $first)->delete();
    $second = contentCopy()->run(apply: true);

    expect($second['report'])->toBe(['    ~ service Foot massage: gallery photos (1)'])
        ->and($target->table('media')->where('model_type', Service::class)->pluck('file_name')->all())->toBe(['second.jpg'])
        ->and(Storage::disk('cloud_public')->exists("{$cloudGallery[0]->id}/first.jpg"))->toBeFalse()
        ->and(contentCopy()->run(apply: false)['report'])->toBe([]);
});

it('WEB-08 copies news posts with their photos, without staff names, and never demo posts', function (): void {
    $target = DB::connection('copy_target');
    $author = User::factory()->create();
    $post = Post::query()->create([
        'type' => PostType::Promotion, 'status' => PostStatus::Published, 'title' => 'Massage Package', 'slug' => 'massage-package',
        'body' => '<p>R550 per person.</p>', 'published_at' => '2026-11-29 10:00:00', 'author_id' => $author->id, 'published_by' => $author->id,
    ]);
    laptopMedia(Post::class, $post->id, 'cover', 'massage.jpg');
    laptopMedia(Post::class, $post->id, 'gallery', 'jacuzzi.jpg');
    Post::query()->create(['type' => PostType::News, 'status' => PostStatus::Published, 'title' => 'DEMO news', 'slug' => 'demo-news', 'published_at' => '2026-11-29 10:00:00', 'is_demo' => true]);

    contentCopy()->run(apply: true);

    $cloudPost = $target->table('posts')->where('slug', 'massage-package')->first();

    expect($cloudPost)->body->toBe('<p>R550 per person.</p>')->status->toBe('published')->author_id->toBeNull()->published_by->toBeNull()
        ->and($target->table('media')->where('model_type', Post::class)->orderBy('collection_name')->pluck('file_name')->all())->toBe(['massage.jpg', 'jacuzzi.jpg'])
        ->and($target->table('posts')->where('slug', 'demo-news')->exists())->toBeFalse()
        ->and(contentCopy()->run(apply: false)['report'])->toBe([]);
});

it('WEB-08 copies FAQs and check-in and check-out times, but never adds demo FAQs', function (): void {
    $target = DB::connection('copy_target');
    Faq::query()->create(['category' => 'Bookings', 'question' => 'What happens if I cancel?', 'answer' => '25% to 100% is charged.', 'sort_order' => 1, 'is_published' => true, 'is_demo' => false]);
    Faq::query()->create(['category' => 'Bookings', 'question' => 'DEMO question', 'answer' => 'DEMO', 'sort_order' => 2, 'is_published' => true, 'is_demo' => true]);
    Setting::query()->create(['group' => 'booking', 'key' => 'booking.check_in_time', 'label' => 'Check-in time', 'value' => '14:00']);
    $target->table('settings')->insert(['group' => 'booking', 'key' => 'booking.check_in_time', 'label' => 'Check-in time', 'value' => null, 'created_at' => now(), 'updated_at' => now()]);

    DB::table('message_templates')->insert(['key' => 'booking.welcome', 'channel' => 'sms', 'language' => 'en', 'name' => 'Welcome', 'body' => 'Welcome to Lodge@Nyala!', 'classification' => 'service', 'created_at' => now(), 'updated_at' => now()]);
    $target->table('message_templates')->insert(['key' => 'booking.welcome', 'channel' => 'sms', 'language' => 'en', 'name' => 'Welcome', 'body' => 'Welcome to Baseline Lodge!', 'classification' => 'service', 'created_at' => now(), 'updated_at' => now()]);

    contentCopy()->run(apply: true);

    expect($target->table('message_templates')->where('key', 'booking.welcome')->value('body'))->toBe('Welcome to Lodge@Nyala!')
        ->and($target->table('faqs')->where('question', 'What happens if I cancel?')->value('answer'))->toBe('25% to 100% is charged.')
        ->and($target->table('faqs')->where('question', 'DEMO question')->exists())->toBeFalse()
        ->and(json_decode((string) $target->table('settings')->where('key', 'booking.check_in_time')->value('value')))->toBe('14:00')
        ->and(contentCopy()->run(apply: false)['report'])->toBe([]);
});

it('WEB-08 refuses to copy from anywhere but the laptop', function (): void {
    app()['env'] = 'staging';

    $this->artisan('app:copy-content-to-cloud')->expectsOutputToContain('local environment')->assertFailed();
});
