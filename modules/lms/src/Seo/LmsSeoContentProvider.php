<?php

namespace Modules\Lms\Seo;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LmsSeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'lms_course' => [
                'type' => 'lms_course',
                'sitemap_file' => 'course',
                'module' => 'lms',
                'label_key' => 'seo::ui.content_type_lms_course',
                'table' => 'lms_courses',
                'extra_key' => 'lms_course_id',
                'custom_title' => ['meta_title'],
                'custom_description' => ['meta_description'],
                'robots_index' => ['robots_index'],
                'public_route' => 'lms.front.courses.show',
                'public_parameter' => 'course',
                'public_prefix' => 'courses',
                'admin_route' => 'admin.plugins.lms.courses.index',
                'url_pattern' => '#^/courses/[^/]+$#',
                'records' => fn (): Builder => DB::table('lms_courses')
                    ->select([
                        'id', 'title', 'slug', 'meta_title', 'meta_description', 'short_description',
                        'description', 'robots_index', 'robots_follow', 'updated_at',
                    ])
                    ->when(Schema::hasColumn('lms_courses', 'deleted_at'), fn (Builder $query) => $query->whereNull('deleted_at'))
                    ->where('status', 'published')
                    ->where(function (Builder $query): void {
                        $query->whereNull('visibility')->orWhere('visibility', 'public');
                    }),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('lms_courses')->where('slug', $segments[1] ?? '')->value('id');

                    return $id ? (int) $id : null;
                },
                'images' => function (string $path, array $segments, bool $includeFeatured): array {
                    if (! $includeFeatured || preg_match('#^/courses/[^/]+$#', $path) !== 1 || count($segments) !== 2) {
                        return [];
                    }

                    $course = DB::table('lms_courses')
                        ->where('slug', $segments[1])
                        ->select(['featured_image_path', 'featured_image_meta'])
                        ->first();

                    if ($course === null) {
                        return [];
                    }

                    $meta = json_decode((string) $course->featured_image_meta, true);
                    $images = [is_array($meta) ? ($meta['url'] ?? null) : null, $course->featured_image_path];

                    return array_values(array_filter(array_map(static function (mixed $value): ?string {
                        $value = trim((string) $value);

                        if ($value === '') {
                            return null;
                        }

                        return str_starts_with($value, 'http://') || str_starts_with($value, 'https://') ? $value : url($value);
                    }, $images)));
                },
            ],
        ];
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveContent(Request $request): ?array
    {
        if ((string) ($request->route()?->getName() ?? '') !== 'lms.front.courses.show') {
            return null;
        }

        $course = $request->route('course');
        $slug = is_object($course) ? (string) ($course->slug ?? '') : trim((string) ($course ?: $request->segment(2)));

        if ($slug === '') {
            return null;
        }

        $id = DB::table('lms_courses')->where('slug', $slug)->where('status', 'published')->value('id');

        return $id ? ['type' => 'lms_course', 'id' => (int) $id] : null;
    }
}
