<?php

namespace Modules\Seo\Services;

use App\Platform\Core\Seo\Robots;
use App\Platform\Core\Seo\SeoContributor;
use App\Platform\Core\Seo\SeoData;
use Illuminate\Http\Request;
use Throwable;

/**
 * Applies content-level SEO overrides after module and global defaults.
 */
final class ContentSeoContributor implements SeoContributor
{
    public function __construct(
        private readonly ContentSeoService $contentSeo,
        private readonly SeoModuleSettings $moduleSettings,
        private readonly SeoKeywordExtractor $keywords,
        private readonly SeoDefaults $defaults,
        private readonly SeoContentTypeRegistry $types,
    ) {
    }

    public function module(): string
    {
        return 'seo-content';
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function contribute(SeoData $seo, Request $request): void
    {
        try {
            $type = trim((string) ($seo->extra['seo_content_type'] ?? ''));
            $id = (int) ($seo->extra['seo_content_id'] ?? 0);

            if ($type === '' || $id <= 0) {
                foreach ($this->types->extraKeys() as $extraKey => $contentType) {
                    if (isset($seo->extra[$extraKey]) && (int) $seo->extra[$extraKey] > 0) {
                        $type = $contentType;
                        $id = (int) $seo->extra[$extraKey];
                        break;
                    }
                }
            }

            if ($type === '' || $id <= 0 || ! $this->types->has($type)) {
                return;
            }

            $locale = app()->getLocale();
            $module = $this->moduleSettings->moduleForContentType($type);
            $flags = $module !== null
                ? $this->moduleSettings->forModule($module, $locale)
                : $this->moduleSettings->defaults();
            $override = $this->contentSeo->override($type, $id, $locale);

            if ($override['title'] !== '') {
                $seo->title = $override['title'];

                if ($override['og_title'] === '') {
                    $seo->ogTitle = $override['title'];
                    $seo->twitterTitle = $override['title'];
                }
            }

            if ($override['description'] !== '') {
                $seo->description = $override['description'];

                if ($override['og_description'] === '') {
                    $seo->ogDescription = $override['description'];
                    $seo->twitterDescription = $override['description'];
                }
            }

            if ($override['canonical'] !== '') {
                $seo->canonical = str_starts_with($override['canonical'], 'http://') || str_starts_with($override['canonical'], 'https://')
                    ? $override['canonical']
                    : url($override['canonical']);
            }

            if ($override['robots_index'] !== null || $override['robots_follow'] !== null) {
                $seo->robots = $seo->robots->merge(new Robots(
                    index: (bool) ($override['robots_index'] ?? true),
                    follow: (bool) ($override['robots_follow'] ?? true),
                ));
            } elseif ($override['robots'] !== '') {
                if (str_contains($override['robots'], 'noindex')) {
                    $seo->robots->index = false;
                } elseif (str_contains($override['robots'], 'index')) {
                    $seo->robots->index = true;
                }

                if (str_contains($override['robots'], 'nofollow')) {
                    $seo->robots->follow = false;
                } elseif (str_contains($override['robots'], 'follow')) {
                    $seo->robots->follow = true;
                }
            }

            if ($override['og_title'] !== '') {
                $seo->ogTitle = $override['og_title'];
                $seo->twitterTitle = $override['og_title'];
            }

            if ($override['og_description'] !== '') {
                $seo->ogDescription = $override['og_description'];
                $seo->twitterDescription = $override['og_description'];
            }

            if ($override['og_image'] !== '') {
                $image = str_starts_with($override['og_image'], 'http://') || str_starts_with($override['og_image'], 'https://')
                    ? $override['og_image']
                    : url($override['og_image']);
                $seo->image = $image;
                $seo->twitterImage = $image;
            }

            if ($override['twitter_card'] !== '') {
                $seo->twitterCard = $override['twitter_card'];
            }

            if ($override['og_type'] !== '') {
                $seo->ogType = $override['og_type'];
            }

            if (is_array($override['schema_json']) && $override['schema_json'] !== []) {
                $seo->schema[] = $override['schema_json'];
            }

            $baseTitle = trim((string) $seo->title);
            $baseDescription = trim((string) $seo->description);
            $baseCanonical = trim((string) $seo->canonical);
            $baseRobots = $seo->robots->toMeta();
            $baseImage = trim((string) $seo->image);
            $baseImageAlt = trim((string) ($seo->imageAlt ?? ''));
            $focusKeywords = [];

            if ($override['focus_keyword'] !== '') {
                $focusKeywords = [$override['focus_keyword']];
            } elseif ($flags['focus_keyword'] !== '') {
                $keywordText = trim((string) ($seo->extra['content_text'] ?? ''));

                if ($keywordText === '') {
                    $keywordText = $baseTitle.' '.$baseDescription;
                    $defaults = $this->defaults->forSite();

                    foreach ([
                        (string) ($seo->siteName ?? ''),
                        (string) ($defaults['site_name'] ?? ''),
                        (string) ($defaults['default_description'] ?? ''),
                    ] as $remove) {
                        if (trim($remove) !== '') {
                            $keywordText = str_ireplace($remove, ' ', $keywordText);
                        }
                    }
                }

                $focusKeywords = $this->keywords->extract($keywordText, 3);
            }

            $tokens = [
                '{seo_title}' => $baseTitle,
                '{meta_description}' => $baseDescription,
                '{content_title}' => trim((string) ($seo->extra['content_title'] ?? $baseTitle)),
                '{content_description}' => trim((string) ($seo->extra['content_description'] ?? $baseDescription)),
                '{site_name}' => (string) ($seo->siteName ?? ''),
                '{focus_keyword}' => implode(', ', $focusKeywords),
                '{robots}' => $baseRobots,
                '{canonical_url}' => $baseCanonical,
                '{seo_image}' => $baseImage,
                '{seo_image_alt}' => $baseImageAlt,
                '{google_preview}' => $baseTitle,
                '{social_preview}' => $baseTitle,
            ];

            $render = static fn (string $template, array $values = []): string => trim(strtr($template, array_merge($tokens, $values)));

            if ($flags['seo_title'] === '') {
                $seo->title = null;
                $seo->ogTitle = null;
                $seo->twitterTitle = null;
                $seo->extra['disable_title'] = true;
            } else {
                $renderedTitle = $render($flags['seo_title']);
                $seo->title = $renderedTitle !== '' ? $renderedTitle : null;

                if ($renderedTitle === '') {
                    $seo->extra['disable_title'] = true;
                }
            }

            if ($flags['meta_description'] === '') {
                $seo->description = null;
                $seo->ogDescription = null;
                $seo->twitterDescription = null;
                $seo->extra['disable_description'] = true;
            } else {
                $renderedDescription = $render($flags['meta_description']);
                $seo->description = $renderedDescription !== '' ? $renderedDescription : null;

                if ($renderedDescription === '') {
                    $seo->extra['disable_description'] = true;
                }
            }

            $finalTitle = trim((string) $seo->title);
            $finalDescription = trim((string) $seo->description);

            if ($flags['canonical'] === '') {
                $seo->canonical = null;
                $seo->extra['disable_canonical'] = true;
            } else {
                $renderedCanonical = $render($flags['canonical']);
                $seo->canonical = $renderedCanonical !== '' ? $renderedCanonical : null;

                if ($renderedCanonical === '') {
                    $seo->extra['disable_canonical'] = true;
                }
            }

            if ($flags['robots'] === '') {
                $seo->extra['disable_robots'] = true;
            } else {
                $renderedRobots = $render($flags['robots']);

                if ($renderedRobots === '') {
                    $seo->extra['disable_robots'] = true;
                } elseif ($renderedRobots !== $baseRobots) {
                    $seo->extra['robots_meta_override'] = $renderedRobots;
                }
            }

            unset($seo->meta['keywords']);

            if ($flags['focus_keyword'] === '') {
                $seo->extra['disable_keywords'] = true;
            } else {
                $renderedKeywords = $render($flags['focus_keyword']);

                if ($renderedKeywords !== '') {
                    $seo->meta['keywords'] = $renderedKeywords;
                    $seo->extra['focus_keywords'] = $focusKeywords;
                } else {
                    $seo->extra['disable_keywords'] = true;
                }
            }

            if ($flags['social_preview'] === '') {
                $seo->ogEnabled = false;
            } else {
                $renderedSocialTitle = $render($flags['social_preview'], [
                    '{seo_title}' => $finalTitle,
                    '{meta_description}' => $finalDescription,
                ]);
                $seo->ogTitle = $seo->ogTitle ?: ($renderedSocialTitle !== '' ? $renderedSocialTitle : null);
                $seo->ogDescription = $seo->ogDescription ?: ($finalDescription !== '' ? $finalDescription : null);
                $seo->twitterTitle = $seo->ogTitle;
                $seo->twitterDescription = $seo->ogDescription;
            }

            $renderedImageTitle = $flags['image_seo_title'] !== ''
                ? $render($flags['image_seo_title'], ['{seo_title}' => $baseTitle, '{meta_description}' => $baseDescription])
                : '';
            $renderedImageDescription = $flags['image_seo_description'] !== ''
                ? $render($flags['image_seo_description'], ['{seo_title}' => $baseTitle, '{meta_description}' => $baseDescription])
                : '';

            $seo->imageAlt = $renderedImageTitle !== '' ? $renderedImageTitle : null;
            $seo->extra['image_seo_title'] = $renderedImageTitle;
            $seo->extra['image_seo_description'] = $renderedImageDescription;

            if ($flags['google_preview'] === '') {
                $seo->extra['disable_google_preview'] = true;
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
