<?php

namespace Modules\Seo\Http\Controllers;

use App\Platform\Core\Seo\SeoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Seo\Services\SeoContentTypeRegistry;
use Modules\Seo\Services\SeoDefaults;
use Modules\Seo\Services\SeoSiteResolver;

/**
 * Dynamic machine-readable discovery endpoints:
 * /llms.txt, /llms-full.txt, /feed.xml and /feed.json.
 */
final class DiscoveryController extends Controller
{
    public function __construct(
        private readonly SeoContentTypeRegistry $types,
        private readonly SeoDefaults $defaults,
        private readonly SeoSiteResolver $sites,
    ) {
    }

    public function llms(bool $full = false): Response
    {
        $settings = $this->settings();
        $siteName = $this->siteName($settings);
        $description = trim((string) ($settings['default_description'] ?? ''));
        $lines = ['# '.$siteName];

        if ($description !== '') {
            $lines[] = '';
            $lines[] = '> '.$description;
        }

        $lines[] = '';
        $lines[] = '## '.__('seo::discovery.sections');
        $lines[] = '';

        foreach ($this->types->labels() as $type => $label) {
            $entries = $this->entriesFor($type, $full ? 200 : 50);

            if ($entries === []) {
                continue;
            }

            $lines[] = '### '.$label;
            $lines[] = '';

            foreach ($entries as $entry) {
                $line = '- ['.$entry['title'].']('.$entry['url'].')';

                if ($full && $entry['description'] !== '') {
                    $line .= ': '.$entry['description'];
                }

                $lines[] = $line;
            }

            $lines[] = '';
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.(int) config('seo.sitemap.cache_ttl', 300),
        ]);
    }

    public function llmsFull(): Response
    {
        return $this->llms(true);
    }

    public function feedXml(): Response
    {
        $settings = $this->settings();
        $siteName = $this->siteName($settings);
        $description = trim((string) ($settings['default_description'] ?? ''));
        $home = url('/');
        $items = $this->allEntries(100);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<rss version="2.0"><channel>';
        $xml .= '<title>'.$this->e($siteName).'</title>';
        $xml .= '<link>'.$this->e($home).'</link>';
        $xml .= '<description>'.$this->e($description).'</description>';

        foreach ($items as $item) {
            $xml .= '<item>';
            $xml .= '<title>'.$this->e($item['title']).'</title>';
            $xml .= '<link>'.$this->e($item['url']).'</link>';
            $xml .= '<guid isPermaLink="true">'.$this->e($item['url']).'</guid>';

            if ($item['description'] !== '') {
                $xml .= '<description>'.$this->e($item['description']).'</description>';
            }

            if ($item['updated_at'] !== '') {
                $timestamp = strtotime($item['updated_at']);

                if ($timestamp !== false) {
                    $xml .= '<pubDate>'.gmdate('D, d M Y H:i:s', $timestamp).' GMT</pubDate>';
                }
            }

            $xml .= '</item>';
        }

        $xml .= '</channel></rss>';

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.(int) config('seo.sitemap.cache_ttl', 300),
        ]);
    }

    public function feedJson(): JsonResponse
    {
        $settings = $this->settings();
        $items = array_map(static function (array $item): array {
            return array_filter([
                'id' => $item['url'],
                'url' => $item['url'],
                'title' => $item['title'],
                'summary' => $item['description'] !== '' ? $item['description'] : null,
                'date_modified' => $item['updated_at'] !== '' ? $item['updated_at'] : null,
                'content_type' => $item['type'],
                '_type' => $item['type'],
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
        }, $this->allEntries(100));

        return response()->json([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $this->siteName($settings),
            'home_page_url' => url('/'),
            'feed_url' => route('seo.discovery.feed-json'),
            'description' => trim((string) ($settings['default_description'] ?? '')),
            'items' => $items,
        ], 200, [
            'Cache-Control' => 'public, max-age='.(int) config('seo.sitemap.cache_ttl', 300),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return $this->defaults->forSite($this->sites->id());
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function siteName(array $settings): string
    {
        $name = trim((string) ($settings['site_name'] ?? ''));

        return $name !== '' ? $name : (string) config('app.name');
    }

    /**
     * @return array<int, array{title:string,url:string,description:string,updated_at:string,type:string}>
     */
    private function entriesFor(string $type, int $limit): array
    {
        $query = $this->types->records($type);

        if ($query === null) {
            return [];
        }

        try {
            $rows = $query->limit(max(1, $limit))->get();
        } catch (\Throwable $exception) {
            report($exception);

            return [];
        }

        $entries = [];

        foreach ($rows as $record) {
            $url = $this->types->publicUrl($type, $record);

            if ($url === null) {
                continue;
            }

            $title = $this->types->customTitle($type, $record);

            if ($title === '') {
                $title = trim((string) ($record->title ?? $record->name ?? $record->slug ?? ''));
            }

            $description = $this->types->customDescription($type, $record);
            $updated = trim((string) ($record->updated_at ?? $record->published_at ?? ''));

            $entries[] = [
                'title' => $title,
                'url' => $url,
                'description' => $description,
                'updated_at' => $updated,
                'type' => $type,
            ];
        }

        return $entries;
    }

    /**
     * @return array<int, array{title:string,url:string,description:string,updated_at:string,type:string}>
     */
    private function allEntries(int $limit): array
    {
        $entries = [];

        foreach (array_keys($this->types->all()) as $type) {
            foreach ($this->entriesFor($type, $limit) as $entry) {
                $entries[] = $entry;
            }
        }

        usort($entries, static fn (array $a, array $b): int => strcmp($b['updated_at'], $a['updated_at']));

        return array_slice($entries, 0, max(1, $limit));
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8', false);
    }
}
