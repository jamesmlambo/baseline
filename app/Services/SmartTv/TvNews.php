<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\PostType;
use App\Models\Post;
use App\Support\SafeHtml;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Database\Eloquent\Builder;

/**
 * TV-19: the website's News & Events, on the room TVs. The same published posts as the public News page, newest
 * first, without DEMO posts (the TV has no "demo" label). The rich text becomes plain headings, paragraphs and
 * bullet points a TV can show; links, images and formatting inside the text are left out.
 */
final class TvNews
{
    public const LIMIT = 20;

    public function hasPosts(): bool
    {
        return $this->query()->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function posts(): array
    {
        return $this->query()->with('media')->latest('published_at')->limit(self::LIMIT)->get()
            ->map(fn (Post $post): array => [
                'id' => $post->id,
                'type' => $post->type->label(),
                'title' => $post->title,
                'excerpt' => filled($post->excerpt) ? trim((string) $post->excerpt) : null,
                'date' => $this->dateLine($post),
                'location' => $post->type === PostType::Event && filled($post->event_location) ? $post->event_location : null,
                'image_url' => ($url = $post->imageUrl('cover', 'hero')) !== null ? url($url) : null,
                'blocks' => $this->blocks($post->body),
            ])
            ->values()->all();
    }

    /**
     * Rich text as a list of blocks: kind "heading", "text" or "bullet".
     *
     * @return list<array{kind: string, text: string}>
     */
    public function blocks(?string $html): array
    {
        $clean = SafeHtml::clean($html);

        if ($clean === '') {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><body>'.preg_replace('/<br\s*\/?>/i', "\n", $clean).'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $blocks = [];
        $body = $document->getElementsByTagName('body')->item(0);

        if ($body !== null) {
            $this->collect($body, $blocks);
        }

        return $blocks;
    }

    /**
     * @param  list<array{kind: string, text: string}>  $blocks
     */
    private function collect(DOMNode $parent, array &$blocks): void
    {
        $loose = '';

        foreach ($parent->childNodes as $node) {
            $tag = $node instanceof DOMElement ? strtolower($node->tagName) : null;

            if ($tag === null || in_array($tag, ['a', 'strong', 'b', 'em', 'i', 'u', 'span', 'small', 'sub', 'sup', 'code', 'mark'], true)) {
                $loose .= $node->textContent;

                continue;
            }

            $this->add($blocks, 'text', $loose);
            $loose = '';

            match (true) {
                in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) => $this->add($blocks, 'heading', $node->textContent),
                in_array($tag, ['ul', 'ol'], true) => $this->listItems($node, $blocks),
                in_array($tag, ['div', 'section', 'article', 'blockquote', 'figure'], true) => $this->collect($node, $blocks),
                in_array($tag, ['img', 'hr', 'table', 'video', 'audio'], true) => null,
                default => $this->add($blocks, 'text', $node->textContent),
            };
        }

        $this->add($blocks, 'text', $loose);
    }

    /**
     * @param  list<array{kind: string, text: string}>  $blocks
     */
    private function listItems(DOMNode $list, array &$blocks): void
    {
        foreach ($list->childNodes as $item) {
            if ($item instanceof DOMElement && strtolower($item->tagName) === 'li') {
                $this->add($blocks, 'bullet', $item->textContent);
            }
        }
    }

    /**
     * @param  list<array{kind: string, text: string}>  $blocks
     */
    private function add(array &$blocks, string $kind, string $text): void
    {
        // Keep line breaks the editor made, but not the spacing of the HTML source.
        $lines = array_map(fn (string $line): string => trim((string) preg_replace('/[^\S\n]+/u', ' ', $line)), explode("\n", html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $text = trim(implode("\n", array_filter($lines, fn (string $line): bool => $line !== '')));

        if ($text !== '') {
            $blocks[] = ['kind' => $kind, 'text' => $text];
        }
    }

    private function dateLine(Post $post): string
    {
        $timezone = 'Africa/Johannesburg';

        if ($post->event_starts_at !== null) {
            $start = $post->event_starts_at->timezone($timezone);
            $end = $post->event_ends_at?->timezone($timezone);
            $line = $start->format('D j M Y, H:i');

            if ($end !== null) {
                $line .= ' – '.$end->format($end->isSameDay($start) ? 'H:i' : 'D j M Y, H:i');
            }

            return $line;
        }

        return $post->published_at?->timezone($timezone)->format('j M Y') ?? '';
    }

    /**
     * @return Builder<Post>
     */
    private function query(): Builder
    {
        return Post::query()->visible()->where('is_demo', false);
    }
}
