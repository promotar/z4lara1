<?php

namespace Modules\Seo\Services;

use App\Platform\Core\Models\Plugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Discovers SEO content definitions from active plugins.
 *
 * A plugin opts in from its own module.json:
 *
 *   "seo": { "content_provider": "Modules\\Blog\\Seo\\BlogSeoContentProvider" }
 *
 * The provider class exposes definitions(): array and optionally
 * resolveContent(Request $request): ?array. Nothing in the SEO plugin
 * hardcodes another plugin slug; installing, activating, deactivating or
 * removing a plugin changes the registry automatically.
 */
final class SeoContentRegistry
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $definitions = null;

    /** @var array<int, object> */
    private array $providers = [];

    /** @var array<string, string> */
    private array $moduleLabels = [];

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = [];

        foreach ($this->activePlugins() as $plugin) {
            foreach ($this->providerInstances($plugin) as $provider) {
                if (! method_exists($provider, 'definitions')) {
                    continue;
                }

                try {
                    $items = $provider->definitions();
                } catch (Throwable $exception) {
                    report($exception);

                    continue;
                }

                if (! is_array($items)) {
                    continue;
                }

                foreach ($items as $key => $definition) {
                    if (! is_array($definition)) {
                        continue;
                    }

                    $type = trim((string) ($definition['type'] ?? (is_string($key) ? $key : '')));

                    if ($type === '') {
                        continue;
                    }

                    $definition['type'] = $type;
                    $definition['module'] = (string) ($definition['module'] ?? $plugin['slug']);
                    $definitions[$type] = $definition;
                }
            }
        }

        return $this->definitions = $definitions;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->definitions());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $type): ?array
    {
        return $this->definitions()[$type] ?? null;
    }

    public function moduleFor(string $type): ?string
    {
        $definition = $this->get($type);

        if ($definition === null) {
            return null;
        }

        $module = trim((string) ($definition['module'] ?? ''));

        return $module !== '' ? $module : null;
    }

    /**
     * Map of SeoData extra keys to content type names.
     *
     * @return array<string, string>
     */
    public function extraKeys(): array
    {
        $map = [];

        foreach ($this->definitions() as $type => $definition) {
            $extraKey = trim((string) ($definition['extra_key'] ?? ''));

            if ($extraKey !== '') {
                $map[$extraKey] = $type;
            }
        }

        return $map;
    }

    /**
     * Resolve the content record targeted by a request using active providers.
     *
     * @return array{type:string,id:int}|null
     */
    public function resolveRequest(Request $request): ?array
    {
        foreach ($this->activePlugins() as $plugin) {
            foreach ($this->providerInstances($plugin) as $provider) {
                if (! method_exists($provider, 'resolveContent')) {
                    continue;
                }

                try {
                    $resolved = $provider->resolveContent($request);
                } catch (Throwable $exception) {
                    report($exception);

                    continue;
                }

                if (! is_array($resolved)) {
                    continue;
                }

                $type = trim((string) ($resolved['type'] ?? ''));
                $id = (int) ($resolved['id'] ?? 0);

                if ($type !== '' && $id > 0 && $this->has($type)) {
                    return ['type' => $type, 'id' => $id];
                }
            }
        }

        return null;
    }

    public function moduleLabel(string $module): string
    {
        $this->ensureModuleLabels();

        if (isset($this->moduleLabels[$module]) && $this->moduleLabels[$module] !== '') {
            return $this->moduleLabels[$module];
        }

        return ucfirst(str_replace(['-', '_'], ' ', $module));
    }

    /**
     * @return array<int, array{slug:string,label:string}>
     */
    public function activeModules(): array
    {
        $this->ensureModuleLabels();

        $modules = [];

        foreach (array_keys($this->moduleLabels) as $slug) {
            $modules[] = ['slug' => $slug, 'label' => $this->moduleLabel($slug)];
        }

        return $modules;
    }

    public function flush(): void
    {
        $this->definitions = null;
        $this->providers = [];
        $this->moduleLabels = [];
    }

    /**
     * @return array<int, array{slug:string,name:string,manifest:array<string,mixed>,path:string}>
     */
    private function activePlugins(): array
    {
        try {
            if (! Schema::hasTable('plugins')) {
                return [];
            }

            $query = Plugin::query()->where('status', Plugin::STATUS_ACTIVE)->orderBy('id');
            $plugins = [];

            foreach ($query->get() as $plugin) {
                $slug = trim((string) $plugin->slug);
                $path = base_path('modules'.DIRECTORY_SEPARATOR.$slug);
                $manifest = is_array($plugin->manifest) ? $plugin->manifest : [];

                $manifestFile = $path.DIRECTORY_SEPARATOR.'module.json';

                if (File::isFile($manifestFile)) {
                    $decoded = json_decode((string) File::get($manifestFile), true);

                    if (is_array($decoded)) {
                        $manifest = array_replace_recursive($manifest, $decoded);
                    }
                }

                if ($slug === '') {
                    continue;
                }

                $plugins[] = [
                    'slug' => $slug,
                    'name' => trim((string) ($manifest['name'] ?? $plugin->name ?? '')),
                    'manifest' => $manifest,
                    'path' => $path,
                ];
            }

            return $plugins;
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @param  array{slug:string,name:string,manifest:array<string,mixed>,path:string}  $plugin
     * @return array<int, object>
     */
    private function providerInstances(array $plugin): array
    {
        if (isset($this->providers[$plugin['slug']])) {
            return $this->providers[$plugin['slug']];
        }

        $providers = [];
        $candidates = [];

        $configured = data_get($plugin['manifest'], 'seo.content_provider');

        if (is_string($configured) && trim($configured) !== '') {
            $candidates[] = trim($configured);
        }

        $manifestProviders = data_get($plugin['manifest'], 'seo.content_providers', []);

        if (is_array($manifestProviders)) {
            foreach ($manifestProviders as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    $candidates[] = trim($candidate);
                }
            }
        }

        foreach (array_unique($candidates) as $class) {
            try {
                if (! class_exists($class)) {
                    $file = $plugin['path'].DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.str_replace('\\', DIRECTORY_SEPARATOR, $this->relativeClassName($class, $plugin['manifest'])).'.php';

                    if (is_file($file)) {
                        require_once $file;
                    }
                }

                if (class_exists($class)) {
                    $instance = app($class);

                    if (is_object($instance)) {
                        $providers[] = $instance;
                    }
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $this->providers[$plugin['slug']] = $providers;
    }

    /**
     * Best-effort PSR-4 path for provider classes when a plugin namespace was
     * not registered yet (for example during console discovery).
     *
     * @param  array<string, mixed>  $manifest
     */
    private function relativeClassName(string $class, array $manifest): string
    {
        $provider = (string) ($manifest['provider'] ?? '');
        $namespace = '';

        if ($provider !== '' && str_contains($provider, '\\')) {
            $namespace = substr($provider, 0, strrpos($provider, '\\') + 1);
        }

        if ($namespace !== '' && str_starts_with($class, $namespace)) {
            $relative = substr($class, strlen($namespace));

            if ($relative !== false) {
                return $relative;
            }
        }

        $parts = explode('\\', ltrim($class, '\\'));
        $index = array_search('Seo', $parts, true);

        if ($index !== false) {
            return implode('\\', array_slice($parts, $index));
        }

        return basename(str_replace('\\', '/', $class));
    }

    private function ensureModuleLabels(): void
    {
        if ($this->moduleLabels !== []) {
            return;
        }

        foreach ($this->activePlugins() as $plugin) {
            $name = trim((string) ($plugin['name'] ?? ''));

            if ($name !== '') {
                $this->moduleLabels[$plugin['slug']] = $name;
            }
        }

        foreach ($this->definitions() as $definition) {
            $module = (string) ($definition['module'] ?? '');
            $label = trim((string) ($definition['module_label'] ?? ''));

            if ($module !== '' && $label !== '' && ! isset($this->moduleLabels[$module])) {
                $this->moduleLabels[$module] = $label;
            }
        }
    }
}
