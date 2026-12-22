<?php

namespace Modules\Seo\Services;

use App\Platform\Core\Seo\Robots;
use App\Platform\Core\Seo\SeoData;
use App\Platform\Core\Seo\SeoManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Single SEO head writer for the whole platform.
 *
 * Core and legacy module templates may still render head fragments. This
 * manager removes duplicate SEO tags, merges structured data and writes one
 * normalized block at the very beginning of <head> based on content ID.
 */
final class UnifiedHeadManager
{
    public function __construct(
        private readonly SeoManager $seoManager,
        private readonly SeoContentTypeRegistry $types,
        private readonly ContentSeoService $contentSeo,
        private readonly SeoDefaults $defaults,
        private readonly HeaderSnippetService $headerSnippets,
    ) {
    }

    public function apply(Request $request, Response $response): void
    {
        if (! method_exists($response, 'getContent')) {
            return;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type'));

        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return;
        }

        $html = $response->getContent();

        if (! is_string($html) || stripos($html, '</head>') === false) {
            return;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $path = trim($request->path(), '/');

        if (str_starts_with($routeName, 'admin.') || preg_match('#(^|/)admin(/|$)#', $path) === 1 || preg_match('#(^|/)install(/|$)#', $path) === 1) {
            return;
        }

        $existingTitle = $this->extractTitle($html);
        $existingDescription = $this->extractMetaName($html, 'description');
        $existingRobots = $this->extractMetaName($html, 'robots');
        $existingSchemas = $this->extractJsonLd($html);
        $headerRobots = strtolower((string) $response->headers->get('X-Robots-Tag', ''));
        $resolvedContent = null;

        try {
            $this->restoreRouteContext($request);

            $shared = View::shared('seo');
            $seo = $shared instanceof SeoData ? clone $shared : $this->seoManager->forRequest($request);
            $resolved = $this->types->resolveRequest($request);
            $resolvedContent = $resolved;

            if ($resolved !== null) {
                $this->applyContentMeta($seo, $resolved['type'], $resolved['id'], app()->getLocale());
            }

            $originChange = $this->normalizeCanonical($seo, $request);

            if ($originChange !== null) {
                $existingSchemas = $this->rewriteSchemaOrigin($existingSchemas, $originChange['old'], $originChange['new']);
            }
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        $headerSnippetsHtml = '';
        try {
            $headerSnippetsHtml = trim($this->headerSnippets->renderForRequest($request, $resolvedContent));
        } catch (Throwable $exception) {
            report($exception);
        }

        $noindex = $response->getStatusCode() >= 400
            || ! $seo->robots->isIndexable()
            || str_contains(strtolower((string) $existingRobots), 'noindex')
            || str_contains($headerRobots, 'noindex');

        $replaceTitle = (bool) ($seo->extra['replace_title'] ?? false);
        $title = $this->cleanText($seo->title);

        if (($title === '' || (! $replaceTitle && $existingTitle !== '')) && $existingTitle !== '') {
            $title = $existingTitle;
        }

        $description = $this->cleanText($seo->description);

        if ($description === '' && ! $replaceTitle && $existingDescription !== '') {
            $description = $existingDescription;
        }

        $html = $this->removeManagedTags($html);

        $tags = [];

        if ($title !== '' && empty($seo->extra['disable_title'])) {
            $tags[] = '<title>'.$this->e($title).'</title>';
        }

        if ($noindex) {
            $robotsValue = trim((string) $existingRobots);

            if ($robotsValue === '' || ! str_contains(strtolower($robotsValue), 'noindex')) {
                $robotsValue = $seo->robots->toMeta();

                if (! str_contains(strtolower($robotsValue), 'noindex')) {
                    $robotsValue = 'noindex, follow';
                }
            }

            if ($description !== '' && empty($seo->extra['disable_description'])) {
                $tags[] = '<meta name="description" content="'.$this->e($description).'">';
            }

            $tags[] = '<meta name="robots" content="'.$this->e($robotsValue).'">';

            if (! $response->headers->has('X-Robots-Tag')) {
                $response->headers->set('X-Robots-Tag', $robotsValue);
            }

            if ($headerSnippetsHtml !== '') {
                $tags[] = $headerSnippetsHtml;
            }

            $html = $this->injectIntoHead($html, implode("\n", $tags));
            $response->setContent($html);

            return;
        }

        if ($description !== '' && empty($seo->extra['disable_description'])) {
            $tags[] = '<meta name="description" content="'.$this->e($description).'">';
        }

        if (empty($seo->extra['disable_robots'])) {
            $tags[] = '<meta name="robots" content="'.$this->e($seo->robots->toMeta()).'">';
        }

        foreach ($seo->meta as $name => $content) {
            $name = trim((string) $name);
            $content = trim((string) $content);

            if ($name === '' || $content === '' || $name === 'description' || $name === 'robots') {
                continue;
            }

            $tags[] = '<meta name="'.$this->e($name).'" content="'.$this->e($content).'">';
        }

        if ($seo->canonical && empty($seo->extra['disable_canonical'])) {
            $tags[] = '<link rel="canonical" href="'.$this->e((string) $seo->canonical).'">';
        }

        if ($seo->robots->isIndexable()) {
            foreach ($seo->alternates as $hreflang => $href) {
                $hreflang = trim((string) $hreflang);
                $href = trim((string) $href);

                if ($hreflang !== '' && $href !== '') {
                    $tags[] = '<link rel="alternate" hreflang="'.$this->e($hreflang).'" href="'.$this->e($href).'">';
                }
            }
        }

        foreach ($seo->links as $rel => $href) {
            $rel = trim((string) $rel);
            $href = trim((string) $href);

            if ($rel !== '' && $href !== '') {
                $tags[] = '<link rel="'.$this->e($rel).'" href="'.$this->e($href).'">';
            }
        }

        if ($seo->ogEnabled) {
            $tags[] = '<meta property="og:type" content="'.$this->e($seo->ogType).'">';

            if (filled($seo->siteName)) {
                $tags[] = '<meta property="og:site_name" content="'.$this->e((string) $seo->siteName).'">';
            }

            $ogTitle = $seo->ogTitle ?: $title;

            if ($ogTitle !== '') {
                $tags[] = '<meta property="og:title" content="'.$this->e($ogTitle).'">';
            }

            $ogDescription = $seo->ogDescription ?: $description;

            if ($ogDescription !== '') {
                $tags[] = '<meta property="og:description" content="'.$this->e($ogDescription).'">';
            }

            if ($seo->canonical) {
                $tags[] = '<meta property="og:url" content="'.$this->e((string) $seo->canonical).'">';
            }

            if (filled($seo->image)) {
                $tags[] = '<meta property="og:image" content="'.$this->e((string) $seo->image).'">';

                if (filled($seo->imageAlt)) {
                    $tags[] = '<meta property="og:image:alt" content="'.$this->e((string) $seo->imageAlt).'">';
                }
            }

            $twitterCard = $seo->twitterCard ?: ($seo->image ? 'summary_large_image' : 'summary');
            $tags[] = '<meta name="twitter:card" content="'.$this->e($twitterCard).'">';

            $twitterTitle = $seo->twitterTitle ?: $ogTitle;

            if ($twitterTitle !== '') {
                $tags[] = '<meta name="twitter:title" content="'.$this->e($twitterTitle).'">';
            }

            $twitterDescription = $seo->twitterDescription ?: $ogDescription;

            if ($twitterDescription !== '') {
                $tags[] = '<meta name="twitter:description" content="'.$this->e($twitterDescription).'">';
            }

            if (filled($seo->twitterImage ?: $seo->image)) {
                $tags[] = '<meta name="twitter:image" content="'.$this->e((string) ($seo->twitterImage ?: $seo->image)).'">';
            }
        }

        $schemas = $this->mergeSchemas($existingSchemas, $seo->schema);

        foreach ($schemas as $schema) {
            $encoded = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

            if (is_string($encoded)) {
                $tags[] = '<script type="application/ld+json">'.$encoded.'</script>';
            }
        }

        if ($headerSnippetsHtml !== '') {
            $tags[] = $headerSnippetsHtml;
        }

        $html = $this->injectIntoHead($html, implode("\n", $tags));
        $response->setContent($html);

        if (! $seo->robots->isIndexable()) {
            $response->headers->set('X-Robots-Tag', $seo->robots->toMeta());
        }
    }


    private function restoreRouteContext(Request $request): void
    {
        $route = $request->route();

        if ($route === null) {
            return;
        }

        $params = $request->attributes->get('seo_route_parameters');

        if (is_array($params)) {
            foreach ($params as $name => $value) {
                $route->setParameter($name, $value);
            }
        }

        $routeName = $request->attributes->get('seo_route_name');

        if (is_string($routeName) && $routeName !== '' && method_exists($route, 'name')) {
            $route->name($routeName);
        }
    }

    private function applyContentMeta(SeoData $seo, string $type, int $id, string $locale): void
    {
        $meta = $this->contentSeo->override($type, $id, $locale);

        if ($meta['title'] !== '') {
            $seo->title = $meta['title'];

            if ($meta['og_title'] === '') {
                $seo->ogTitle = $meta['title'];
                $seo->twitterTitle = $meta['title'];
            }
        }

        if ($meta['description'] !== '') {
            $seo->description = $meta['description'];

            if ($meta['og_description'] === '') {
                $seo->ogDescription = $meta['description'];
                $seo->twitterDescription = $meta['description'];
            }
        }

        if ($meta['canonical'] !== '') {
            $seo->canonical = str_starts_with($meta['canonical'], 'http://') || str_starts_with($meta['canonical'], 'https://')
                ? $meta['canonical']
                : url($meta['canonical']);
        }

        if ($meta['robots_index'] !== null || $meta['robots_follow'] !== null) {
            $seo->robots = $seo->robots->merge(new Robots(
                index: (bool) ($meta['robots_index'] ?? true),
                follow: (bool) ($meta['robots_follow'] ?? true),
            ));
        }

        if ($meta['og_title'] !== '') {
            $seo->ogTitle = $meta['og_title'];
            $seo->twitterTitle = $meta['og_title'];
        }

        if ($meta['og_description'] !== '') {
            $seo->ogDescription = $meta['og_description'];
            $seo->twitterDescription = $meta['og_description'];
        }

        if ($meta['og_image'] !== '') {
            $image = str_starts_with($meta['og_image'], 'http://') || str_starts_with($meta['og_image'], 'https://')
                ? $meta['og_image']
                : url($meta['og_image']);
            $seo->image = $image;
            $seo->twitterImage = $image;
        }

        if ($meta['twitter_card'] !== '') {
            $seo->twitterCard = $meta['twitter_card'];
        }

        if ($meta['og_type'] !== '') {
            $seo->ogType = $meta['og_type'];
        }

        if (is_array($meta['schema_json']) && $meta['schema_json'] !== []) {
            $seo->schema[] = $meta['schema_json'];
        }
    }


    /**
     * @return array{old:string,new:string}|null
     */
    private function normalizeCanonical(SeoData $seo, Request $request): ?array
    {
        if ($seo->canonical === null || trim((string) $seo->canonical) === '') {
            return null;
        }

        $canonical = trim((string) $seo->canonical);
        $parts = parse_url($canonical);

        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        try {
            $siteUrl = trim((string) ($this->defaults->forSite()['site_url'] ?? ''));
        } catch (Throwable) {
            $siteUrl = '';
        }

        if ($siteUrl === '') {
            $siteUrl = trim((string) config('seo.canonical.host', ''));
        }

        if ($siteUrl === '') {
            $siteUrl = $request->getSchemeAndHttpHost();
        }

        $base = parse_url($siteUrl);

        if (! is_array($base) || empty($base['host'])) {
            return null;
        }

        $oldScheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $oldHost = strtolower((string) $parts['host']);
        $oldPort = isset($parts['port']) ? (int) $parts['port'] : null;

        $newScheme = strtolower((string) ($base['scheme'] ?? 'https'));
        $newHost = strtolower((string) $base['host']);
        $newPort = isset($base['port']) ? (int) $base['port'] : null;

        if ($oldHost === $newHost && $oldScheme === $newScheme && $oldPort === $newPort) {
            return null;
        }

        $oldOrigin = $oldScheme.'://'.$oldHost.($oldPort ? ':'.$oldPort : '');
        $newOrigin = $newScheme.'://'.$newHost.($newPort ? ':'.$newPort : '');
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';
        $seo->canonical = $newOrigin.($path === '' ? '/' : $path).$query.$fragment;

        $rewrite = static function (mixed $value) use (&$rewrite, $oldOrigin, $newOrigin): mixed {
            if (is_string($value)) {
                return str_starts_with($value, $oldOrigin)
                    ? $newOrigin.substr($value, strlen($oldOrigin))
                    : $value;
            }

            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $value[$key] = $rewrite($item);
                }
            }

            return $value;
        };

        foreach ($seo->schema as $index => $schema) {
            $seo->schema[$index] = $rewrite($schema);
        }

        return ['old' => $oldOrigin, 'new' => $newOrigin];
    }

    /**
     * @param  array<int, array<string, mixed>>  $schemas
     * @return array<int, array<string, mixed>>
     */
    private function rewriteSchemaOrigin(array $schemas, string $oldOrigin, string $newOrigin): array
    {
        $rewrite = static function (mixed $value) use (&$rewrite, $oldOrigin, $newOrigin): mixed {
            if (is_string($value)) {
                return str_starts_with($value, $oldOrigin)
                    ? $newOrigin.substr($value, strlen($oldOrigin))
                    : $value;
            }

            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    $value[$key] = $rewrite($item);
                }
            }

            return $value;
        };

        foreach ($schemas as $index => $schema) {
            $schemas[$index] = $rewrite($schema);
        }

        return $schemas;
    }

    private function removeManagedTags(string $html): string
    {
        $html = preg_replace('#<title\b[^>]*>.*?</title>\s*#is', '', $html) ?? $html;
        $html = preg_replace(
            '#<meta\b[^>]*\b(?:name|property)\s*=\s*["\'](?:description|robots|keywords|og:[^"\']*|twitter:[^"\']*)["\'][^>]*>\s*#is',
            '',
            $html,
        ) ?? $html;
        $html = preg_replace(
            '#<link\b(?=[^>]*\brel\s*=\s*["\']canonical["\'])[^>]*>\s*#is',
            '',
            $html,
        ) ?? $html;
        $html = preg_replace(
            '#<link\b(?=[^>]*\bhreflang\s*=)[^>]*>\s*#is',
            '',
            $html,
        ) ?? $html;
        $html = preg_replace(
            '#<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>.*?</script>\s*#is',
            '',
            $html,
        ) ?? $html;

        return $html;
    }

    private function injectIntoHead(string $html, string $tags): string
    {
        if (trim($tags) === '') {
            return $html;
        }

        if (preg_match('#<meta\s+charset\s*=\s*["\']?[^"\'>\s]+["\']?\s*/?>#i', $html, $charset) === 1) {
            return str_replace($charset[0], $charset[0]."\n".$tags, $html);
        }

        if (preg_match('#<head[^>]*>#i', $html, $head) === 1) {
            return str_replace($head[0], $head[0]."\n".$tags, $html);
        }

        return str_replace('</head>', $tags."\n</head>", $html);
    }

    private function extractTitle(string $html): string
    {
        if (preg_match('#<title\b[^>]*>(.*?)</title>#is', $html, $match) !== 1) {
            return '';
        }

        return $this->cleanText(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function extractMetaName(string $html, string $name): string
    {
        if (preg_match('#<meta\b[^>]*\bname\s*=\s*["\']'.preg_quote($name, '#').'["\'][^>]*>#is', $html, $match) !== 1) {
            return '';
        }

        if (preg_match('#\bcontent\s*=\s*["\']([^"\']*)["\']#is', $match[0], $content) !== 1) {
            return '';
        }

        return $this->cleanText(html_entity_decode($content[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractJsonLd(string $html): array
    {
        $schemas = [];

        if (preg_match_all('#<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $matches)) {
            foreach ($matches[1] as $raw) {
                $decoded = json_decode(trim($raw), true);

                if (! is_array($decoded) || $decoded === []) {
                    continue;
                }

                if (isset($decoded['@graph']) && is_array($decoded['@graph']) && array_is_list($decoded['@graph'])) {
                    foreach ($decoded['@graph'] as $item) {
                        if (is_array($item) && $item !== []) {
                            $schemas[] = $item;
                        }
                    }

                    continue;
                }

                if (array_is_list($decoded)) {
                    foreach ($decoded as $item) {
                        if (is_array($item) && $item !== []) {
                            $schemas[] = $item;
                        }
                    }
                } else {
                    $schemas[] = $decoded;
                }
            }
        }

        return $schemas;
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<int, array<string, mixed>>  $extra
     * @return array<int, array<string, mixed>>
     */
    private function mergeSchemas(array $existing, array $extra): array
    {
        $result = [];
        $seen = [];

        foreach (array_merge($existing, $extra) as $schema) {
            if (! is_array($schema) || $schema === []) {
                continue;
            }

            $normalized = $schema;

            if (! isset($normalized['@context'])) {
                $normalized = ['@context' => 'https://schema.org'] + $normalized;
            }

            $hash = hash('sha256', json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');

            if (isset($seen[$hash])) {
                continue;
            }

            $seen[$hash] = true;
            $result[] = $normalized;
        }

        return $result;
    }

    private function cleanText(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($value ?? ''))));
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }
}
