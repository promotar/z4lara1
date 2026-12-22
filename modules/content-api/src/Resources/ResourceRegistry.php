<?php

namespace Modules\ContentApi\Resources;

use InvalidArgumentException;

final class ResourceRegistry
{
    /** @var array<string, ContentApiResource> */
    private array $resources = [];

    public function register(ContentApiResource $resource): void
    {
        $key = trim($resource->key());
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $key) !== 1) {
            throw new InvalidArgumentException('Content API resource keys must use lowercase letters, numbers and hyphens.');
        }

        $this->resources[$key] = $resource;
    }

    public function has(string $key): bool
    {
        return isset($this->resources[$key]);
    }

    public function get(string $key): ?ContentApiResource
    {
        return $this->resources[$key] ?? null;
    }

    /** @return array<string, ContentApiResource> */
    public function all(): array
    {
        return $this->resources;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->resources);
    }

    /** @return list<string> */
    public function allowedScopes(): array
    {
        $scopes = [];
        foreach ($this->resources as $key => $resource) {
            foreach ($resource->actions() as $action) {
                $action = trim((string) $action);
                if ($action !== '') {
                    $scopes[] = $key.':'.$action;
                }
            }
        }

        return array_values(array_unique($scopes));
    }

    /** @return list<string> */
    public function scopesFor(ContentApiResource $resource): array
    {
        $key = $resource->key();

        return array_values(array_map(
            static fn (string $action): string => $key.':'.$action,
            $resource->actions(),
        ));
    }
}
