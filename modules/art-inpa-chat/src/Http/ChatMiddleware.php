<?php

namespace Modules\ArtInpaChat\Http;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Http\Request;
use Modules\ArtInpaChat\Identity;
use Modules\ArtInpaChat\ChatError;
use Modules\ArtInpaChat\ErrorTrace;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

final class ChatMiddleware
{
    public function handle(Request $request, \Closure $next): mixed
    {
        if (! app(PluginRuntimeGate::class)->allows('art-inpa-chat')) abort(404);
        $actor = Identity::from($request);
        $request->attributes->set('chat_actor', $actor);
        try {
            $response = $next($request);
        } catch (ThrottleRequestsException $error) {
            $wait = max(1, (int) ($error->getHeaders()['Retry-After'] ?? 60));
            $failure = new ChatError('rate_limited', 'طلبات كثيرة خلال وقت قصير. انتظر انتهاء العدّاد.', 429, true, $wait);
            $this->trace($request, $failure);
            $response = $failure->render($request);
        } catch (ChatError $error) {
            $this->trace($request, $error);
            $response = $error->render($request);
        } catch (\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Auth\AuthenticationException|\Illuminate\Auth\Access\AuthorizationException $error) {
            throw $error;
        } catch (\Throwable $error) {
            $failure = new ChatError('chat_internal_error', 'تعذّر إكمال الطلب داخل خدمة المحادثة. تحقق من وصول الرد قبل إعادة المحاولة.', 500, true, 5, [
                'exception_type' => class_basename($error), 'source_file' => basename($error->getFile()), 'source_line' => $error->getLine(),
            ]);
            $this->trace($request, $failure);
            $response = $failure->render($request);
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        if ($actor->userId === null) {
            $response->headers->setCookie(cookie('art_inpa_chat_guest', $actor->id, (int) ceil($actor->ttl() / 60), '/', null, $request->isSecure(), true, false, 'lax'));
        }
        return $response;
    }

    private function trace(Request $request, ChatError $error): void
    {
        ErrorTrace::record($error->errorCode, $error->diagnostics + [
            'http_status' => $error->status, 'retry_after' => $error->retryAfter,
            'request_id' => $request->input('request_id'),
            'chat_id' => $request->input('chat_id') ?? $request->route('chat'),
        ]);
    }
}
