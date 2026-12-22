<?php

namespace Modules\ContentApi\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\ContentApi\Resources\ContentApiResource;
use Modules\ContentApi\Resources\ResourceRegistry;
use Modules\ContentApi\Support\ApiException;
use Modules\ContentApi\Support\ApiResult;
use Modules\ContentApi\Support\AuditLogger;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\TokenService;
use Modules\Store\Domain\Shared\Exceptions\ConcurrencyConflict;
use Modules\Store\Domain\Shared\Exceptions\DuplicateSku;
use Modules\Store\Domain\Shared\Exceptions\PriceConflict;
use Modules\Store\Domain\Shared\Exceptions\ProductNotFound;
use Modules\Store\Domain\Shared\Exceptions\ProductNotPublishable;
use Modules\Store\Domain\Shared\Exceptions\StoreDomainException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ResourceController extends Controller
{
    public function __construct(
        private readonly ResourceRegistry $resources,
        private readonly TokenService $tokens,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
    ) {
    }

    public function meta(Request $request): Response
    {
        return $this->run($request, null, 'meta', function () use ($request): ApiResult {
            try {
                $baseUrl = rtrim((string) route('api.content-api.meta', [], true), '/');
            } catch (\Throwable) {
                $baseUrl = rtrim((string) url('/api/v1/content'), '/');
            }
            $resourceList = [];
            foreach ($this->resources->all() as $key => $resource) {
                $resourceList[$key] = [
                    'key' => $key,
                    'label' => $resource->label(),
                    'description' => $resource->description(),
                    'enabled' => $resource->enabled(),
                    'scopes' => $this->resources->scopesFor($resource),
                    'endpoints' => [
                        'list' => 'GET '.$baseUrl.'/'.$key,
                        'create' => 'POST '.$baseUrl.'/'.$key,
                        'show' => 'GET '.$baseUrl.'/'.$key.'/{id}',
                        'update' => 'PATCH '.$baseUrl.'/'.$key.'/{id}',
                        'delete' => 'DELETE '.$baseUrl.'/'.$key.'/{id}',
                        'restore' => 'POST '.$baseUrl.'/'.$key.'/{id}/restore',
                        'export' => 'GET '.$baseUrl.'/'.$key.'/export?format=json|csv',
                        'media_upload' => 'POST '.$baseUrl.'/'.$key.'/{id}/media',
                        'media_delete' => 'DELETE '.$baseUrl.'/'.$key.'/{id}/media/{mediaId}',
                    ],
                ];
            }

            $token = $this->token($request);

            return ApiResult::ok([
                'name' => 'Content API',
                'version' => (string) config('content-api.version', '1.0.0'),
                'base_url' => $baseUrl,
                'openapi' => $baseUrl.'/openapi.json',
                'authentication' => 'Authorization: Bearer <token>',
                'request_id' => (string) $request->attributes->get('content_api_request_id'),
                'token' => [
                    'id' => (int) ($token?->id ?? 0),
                    'name' => $token?->name,
                    'scopes' => $token ? $this->tokens->scopesOf($token) : [],
                ],
                'resources' => $resourceList,
                'limits' => [
                    'max_upload_kb' => (int) ($this->settings->current()['max_upload_kb'] ?? 10240),
                    'rate_limit_per_minute' => (int) ($this->settings->current()['rate_limit_per_minute'] ?? 120),
                ],
            ]);
        });
    }

    public function openapi(Request $request): Response
    {
        return $this->run($request, null, 'openapi', function (): Response {
            $path = dirname(__DIR__, 4).'/docs/openapi.json';
            if (! is_file($path)) {
                throw new ApiException('not_found', 'OpenAPI specification is not available.', 404);
            }
            $contents = (string) file_get_contents($path);

            return response($contents, 200, ['Content-Type' => 'application/json; charset=UTF-8']);
        });
    }

    public function index(Request $request, string $resource): Response
    {
        return $this->run($request, $resource, 'index', function () use ($request, $resource): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'read');

            return $this->resultResponse($request, $handler->index($request));
        });
    }

    public function show(Request $request, string $resource, string $id): Response
    {
        return $this->run($request, $resource, 'show', function () use ($request, $resource, $id): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'read');

            return $this->resultResponse($request, $handler->show($request, $id));
        });
    }

    public function store(Request $request, string $resource): Response
    {
        return $this->run($request, $resource, 'store', function () use ($request, $resource): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'write');

            return $this->resultResponse($request, $handler->store($request));
        });
    }

    public function update(Request $request, string $resource, string $id): Response
    {
        return $this->run($request, $resource, 'update', function () use ($request, $resource, $id): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'write');

            return $this->resultResponse($request, $handler->update($request, $id));
        });
    }

    public function destroy(Request $request, string $resource, string $id): Response
    {
        return $this->run($request, $resource, 'destroy', function () use ($request, $resource, $id): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'write');

            return $this->resultResponse($request, $handler->destroy($request, $id));
        });
    }

    public function restore(Request $request, string $resource, string $id): Response
    {
        return $this->run($request, $resource, 'restore', function () use ($request, $resource, $id): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'write');

            return $this->resultResponse($request, $handler->restore($request, $id));
        });
    }

    public function export(Request $request, string $resource): Response
    {
        return $this->run($request, $resource, 'export', function () use ($request, $resource): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'read');

            return $this->resultResponse($request, $handler->export($request));
        });
    }

    public function uploadMedia(Request $request, string $resource, string $id): Response
    {
        return $this->run($request, $resource, 'media.store', function () use ($request, $resource, $id): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'media');

            return $this->resultResponse($request, $handler->uploadMedia($request, $id));
        });
    }

    public function deleteMedia(Request $request, string $resource, string $id, string $mediaId): Response
    {
        return $this->run($request, $resource, 'media.destroy', function () use ($request, $resource, $id, $mediaId): Response {
            $handler = $this->resource($resource);
            $this->requireScope($request, $handler, 'media');

            return $this->resultResponse($request, $handler->deleteMedia($request, $id, $mediaId));
        });
    }

    private function run(Request $request, ?string $resourceKey, string $action, callable $callback): Response
    {
        $requestId = (string) $request->attributes->get('content_api_request_id', '');
        if ($requestId === '') {
            $requestId = (string) \Illuminate\Support\Str::ulid();
            $request->attributes->set('content_api_request_id', $requestId);
        }

        try {
            $result = $callback();
            $response = $result instanceof Response ? $result : $this->resultResponse($request, $result);
        } catch (ApiException $exception) {
            $response = $this->errorResponse($exception->errorCode, $exception->getMessage(), $exception->status, $exception->details, $requestId, $exception->headers);
        } catch (ValidationException $exception) {
            $response = $this->errorResponse('validation_failed', 'The submitted data is invalid.', 422, $exception->errors(), $requestId);
        } catch (ProductNotFound|ModelNotFoundException $exception) {
            $response = $this->errorResponse('not_found', 'The requested resource was not found.', 404, [], $requestId);
        } catch (ConcurrencyConflict $exception) {
            $response = $this->errorResponse('version_conflict', $exception->getMessage(), 409, [], $requestId);
        } catch (ProductNotPublishable $exception) {
            $response = $this->errorResponse('product_not_publishable', $exception->getMessage(), 422, ['violations' => $exception->violations], $requestId);
        } catch (DuplicateSku $exception) {
            $response = $this->errorResponse('duplicate_sku', $exception->getMessage(), 422, [], $requestId);
        } catch (PriceConflict $exception) {
            $response = $this->errorResponse('price_conflict', $exception->getMessage(), 422, [], $requestId);
        } catch (StoreDomainException $exception) {
            $response = $this->errorResponse('domain_error', $exception->getMessage(), 422, [], $requestId);
        } catch (UniqueConstraintViolationException $exception) {
            $response = $this->errorResponse('conflict', 'A unique value is already in use.', 409, [], $requestId);
        } catch (AuthorizationException $exception) {
            $response = $this->errorResponse('forbidden', 'You are not allowed to perform this action.', 403, [], $requestId);
        } catch (HttpExceptionInterface $exception) {
            $status = $exception->getStatusCode();
            $response = $this->errorResponse($status === 404 ? 'not_found' : 'http_error', $exception->getMessage() ?: 'Request failed.', $status, [], $requestId);
        } catch (\InvalidArgumentException $exception) {
            $response = $this->errorResponse('validation_failed', $exception->getMessage(), 422, [], $requestId);
        } catch (Throwable $exception) {
            Log::error('Content API internal error', [
                'request_id' => $requestId,
                'resource' => $resourceKey,
                'action' => $action,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $details = config('app.debug') ? ['debug' => $exception->getMessage()] : [];
            $response = $this->errorResponse('internal_error', 'An unexpected error occurred while processing the API request.', 500, $details, $requestId);
        }

        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! $response->headers->has('Cache-Control')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        $startedAt = (float) $request->attributes->get('content_api_started_at', microtime(true));
        $duration = (int) round((microtime(true) - $startedAt) * 1000);
        $this->audit->log(
            $this->token($request),
            $request,
            $response->getStatusCode(),
            $resourceKey,
            $action,
            $requestId,
            $duration,
        );

        return $response;
    }

    private function resource(string $key): ContentApiResource
    {
        $resource = $this->resources->get($key);
        if ($resource === null) {
            throw new ApiException('not_found', 'API resource was not found.', 404);
        }
        if (! $resource->enabled()) {
            throw new ApiException('resource_disabled', "The {$key} API resource is disabled.", 403);
        }

        return $resource;
    }

    private function requireScope(Request $request, ContentApiResource $resource, string $action): void
    {
        $token = $this->token($request);
        if ($token === null) {
            throw new ApiException('authentication_required', 'A valid API token is required.', 401);
        }
        $scope = $resource->key().':'.$action;
        if (! $this->tokens->allows($token, $scope)) {
            throw new ApiException('forbidden', 'This API token does not have the required scope: '.$scope, 403, [
                'required_scope' => $scope,
                'token_scopes' => $this->tokens->scopesOf($token),
            ]);
        }
    }

    private function token(Request $request): ?object
    {
        $token = $request->attributes->get('content_api_token');

        return is_object($token) ? $token : null;
    }

    private function resultResponse(Request $request, mixed $result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        $meta = [
            'request_id' => (string) $request->attributes->get('content_api_request_id'),
            'api_version' => (string) config('content-api.version', '1.0.0'),
        ];

        if ($result instanceof ApiResult) {
            $meta = array_merge($meta, $result->meta);

            return response()->json([
                'data' => $result->data,
                'meta' => $meta,
            ], $result->status);
        }

        return response()->json([
            'data' => $result,
            'meta' => $meta,
        ], 200);
    }

    /** @param array<string, mixed> $details @param array<string, string> $headers */
    private function errorResponse(
        string $code,
        string $message,
        int $status,
        array $details,
        string $requestId,
        array $headers = [],
    ): JsonResponse {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details === [] ? new \stdClass() : $details,
            ],
            'meta' => [
                'request_id' => $requestId,
            ],
        ], $status, $headers);
    }
}
