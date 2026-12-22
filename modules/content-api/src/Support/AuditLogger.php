<?php

namespace Modules\ContentApi\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final readonly class AuditLogger
{
    public function __construct(private Settings $settings)
    {
    }

    public function log(
        ?object $token,
        Request $request,
        int $status,
        ?string $resourceKey,
        ?string $action,
        string $requestId,
        int $durationMs,
    ): void {
        if (! $this->settings->auditEnabled() || ! Schema::hasTable('content_api_audit_logs')) {
            return;
        }

        // Successful read-only requests are intentionally not stored; writes and
        // any failed request are recorded. Never store request bodies or secrets.
        if ($request->isMethod('GET') && $status < 400) {
            return;
        }

        try {
            DB::table('content_api_audit_logs')->insert([
                'token_id' => $token?->id,
                'token_name' => $token?->name,
                'request_id' => $requestId,
                'method' => strtoupper($request->method()),
                'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 255),
                'resource_key' => $resourceKey !== null ? mb_substr($resourceKey, 0, 40) : null,
                'action' => $action !== null ? mb_substr($action, 0, 40) : null,
                'status_code' => $status,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent() !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'duration_ms' => max(0, $durationMs),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Audit logging must never break an API response.
        }
    }
}
