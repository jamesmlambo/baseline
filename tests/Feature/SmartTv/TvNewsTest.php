<?php

declare(strict_types=1);

use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Models\Post;
use App\Models\Room;
use App\Models\TvDevice;
use App\Services\SmartTv\TvNews;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
});

function newsTv(): string
{
    $token = '';
    TvDevice::factory()->for(Room::factory())->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return $token;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function newsPost(string $title, array $attributes = []): Post
{
    return Post::query()->create($attributes + [
        'type' => PostType::News,
        'status' => PostStatus::Published,
        'title' => $title,
        'slug' => str($title)->slug()->value(),
        'body' => '<p>'.$title.'</p>',
        'published_at' => now()->subDay(),
        'is_demo' => false,
    ]);
}

/**
 * @return array<string, mixed>
 */
function newsFor(string $token): array
{
    return test()->getJson(route('api.tv.news'), ['Authorization' => 'Bearer '.$token])->assertOk()->json();
}

it('TV-19 shows the posts the website shows, newest first, without drafts, future posts or DEMO posts', function (): void {
    $token = newsTv();
    newsPost('Older story', ['published_at' => now()->subDays(5)]);
    newsPost('Newer story', ['published_at' => now()->subDay()]);
    newsPost('Draft story', ['status' => PostStatus::Draft]);
    newsPost('Tomorrow story', ['published_at' => now()->addDay()]);
    newsPost('Demo story', ['is_demo' => true]);

    expect(collect(newsFor($token)['posts'])->pluck('title')->all())->toBe(['Newer story', 'Older story']);

    $this->getJson(route('api.tv.news'))->assertUnauthorized();
});

it('TV-19 gives an event its time and place', function (): void {
    $token = newsTv();
    newsPost('Wine evening', [
        'type' => PostType::Event,
        'event_starts_at' => CarbonImmutable::parse('2027-06-12 18:00', 'Africa/Johannesburg'),
        'event_ends_at' => CarbonImmutable::parse('2027-06-12 21:30', 'Africa/Johannesburg'),
        'event_location' => 'The deck',
    ]);

    expect(newsFor($token)['posts'][0])
        ->type->toBe(PostType::Event->label())
        ->date->toBe('Sat 12 Jun 2027, 18:00 – 21:30')
        ->location->toBe('The deck');
});

it('TV-19 turns the article text into headings, paragraphs and bullets, dropping scripts, links and images', function (): void {
    $blocks = app(TvNews::class)->blocks(
        '<h2>What&rsquo;s on</h2><p>Join us <strong>on the deck</strong> at <a href="https://example.test">sunset</a>.<br>Bring a jacket.</p>'
        .'<ul><li>Live music</li><li>Snacks</li></ul><img src="https://example.test/a.jpg"><script>alert(1)</script><div><p>Last line</p></div>'
    );

    expect($blocks)->toBe([
        ['kind' => 'heading', 'text' => 'What’s on'],
        ['kind' => 'text', 'text' => "Join us on the deck at sunset.\nBring a jacket."],
        ['kind' => 'bullet', 'text' => 'Live music'],
        ['kind' => 'bullet', 'text' => 'Snacks'],
        ['kind' => 'text', 'text' => 'Last line'],
    ]);
});

it('TV-19 shows the News tile only while there is something to read', function (): void {
    $token = newsTv();
    $tiles = fn (): array => collect(test()->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->json('tiles'))->pluck('key')->all();

    expect($tiles())->not->toContain('news');

    newsPost('Opening hours over the holidays');

    expect($tiles())->toContain('news');
});
