<?php

namespace Modules\ArtInpaChat;

use Illuminate\Support\Facades\Http;

final class Gateway
{
    public function __construct(private readonly Settings $settings) {}

    public function call(array $payload): array
    {
        $started = hrtime(true);
        try {
            return $this->exchange($payload);
        } catch (ChatError $error) {
            throw new ChatError($error->errorCode, $error->getMessage(), $error->status, $error->retryable, $error->retryAfter, $error->diagnostics + [
                'elapsed_ms' => (int) ((hrtime(true) - $started) / 1000000),
                'operation' => $payload['operation'] ?? '',
                'request_id' => $payload['request_id'] ?? '', 'chat_id' => $payload['chat_id'] ?? '',
            ]);
        }
    }

    private function exchange(array $payload): array
    {
        $v = $this->settings->all();
        if (! $this->settings->ready()) throw new ChatError('not_configured', 'المساعد غير جاهز حاليًا.', 503);
        try {
            $response = Http::asJson()->acceptJson()->withOptions(['allow_redirects' => false])
                ->withHeaders(['X-Art-INPA-Token' => $v['webhook_token']])
                ->connectTimeout(10)->timeout((int) $v['timeout'])->post($v['webhook_url'], $payload);
        } catch (\Throwable $error) {
            $context = [];
            for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof \GuzzleHttp\Exception\RequestException || $cause instanceof \GuzzleHttp\Exception\ConnectException) {
                    $context = $cause->getHandlerContext();
                    if ($context !== []) break;
                }
            }
            $errno = (int) ($context['errno'] ?? 0);
            $code = match ($errno) {
                6 => 'upstream_dns_error', 7 => 'upstream_connect_error', 28 => 'upstream_timeout',
                35, 51, 58, 60, 77, 83, 90, 91 => 'upstream_tls_error',
                default => $error instanceof \Illuminate\Http\Client\ConnectionException ? 'upstream_connection_error' : 'upstream_client_error',
            };
            $message = match ($code) {
                'upstream_timeout' => 'انتهت مهلة انتظار خدمة الذكاء. قد يكون الرد قيد التجهيز؛ سنحاول التحقق من وصوله.',
                'upstream_dns_error', 'upstream_connect_error' => 'تعذّر الوصول إلى خدمة الذكاء حاليًا. انتظر ثم أعد المحاولة.',
                'upstream_tls_error' => 'تعذّر إنشاء اتصال آمن بخدمة الذكاء. يرجى إبلاغ الإدارة.',
                default => 'تعذّر إكمال الاتصال بخدمة الذكاء. سنتحقق من وصول الرد قبل إعادة السؤال.',
            };
            throw new ChatError($code, $message, $code === 'upstream_timeout' ? 504 : 502, true, 5, [
                'curl_errno' => $errno, 'timeout_seconds' => (int) $v['timeout'],
                'connect_ms' => (int) (($context['connect_time'] ?? 0) * 1000),
                'exception_type' => class_basename($error),
            ]);
        }
        $data = $response->json();
        if (! $response->successful()) {
            $code = is_array($data) && is_string($data['error'] ?? null) ? $data['error'] : '';
            if ($code === 'agent_not_ready') {
                throw new ChatError('agent_not_ready', 'سيأتي قريبًا.', 503);
            }
            $retry = $response->serverError() || $response->status() === 429;
            $status = $response->status();
            $message = match (true) {
                in_array($status, [401, 403], true) => 'رفضت خدمة الدردشة اعتماد الطلب أو صلاحية المحادثة. يرجى إبلاغ الإدارة للتحقق من رمز Webhook والصلاحيات.',
                $status === 404 => 'رابط Webhook غير متاح. يرجى إبلاغ الإدارة للتحقق من الرابط وتفعيل الفلو.',
                $status === 429 => 'خدمة الدردشة مشغولة حاليًا. انتظر ثم أعد المحاولة لنفس السؤال.',
                $response->serverError() => 'حدث خطأ في خدمة الدردشة الخارجية. أعد المحاولة لنفس السؤال لاحقًا.',
                $status >= 300 && $status < 400 => 'رابط Webhook يعيد توجيه الطلب. يرجى إبلاغ الإدارة لضبط الرابط النهائي.',
                default => 'رفضت خدمة الدردشة بيانات الطلب. يرجى إبلاغ إدارة الموقع.',
            };
            $header = $response->header('Retry-After');
            $wait = ctype_digit((string) $header) ? (int) $header : max(0, (int) strtotime((string) $header) - time());
            throw new ChatError('upstream_error', $message.' (HTTP '.$status.')', $retry ? 503 : 422, $retry, $retry ? max(5, min(86400, $wait)) : 0, ['upstream_status' => $status]);
        }
        if (! is_array($data) || array_is_list($data)) {
            throw new ChatError('invalid_response', 'وصل رد HTTP ناجح، لكن خدمة الدردشة لم تُرجع كائن JSON المطلوب. يرجى إبلاغ الإدارة للتحقق من نود الرد في n8n؛ احتفظ بالطلب المعلّق.', 502, true);
        }
        if (($data['agent_id'] ?? null) !== $payload['agent_id'] || ($data['chat_id'] ?? null) !== $payload['chat_id']) {
            throw new ChatError('invalid_response', 'وصل JSON لكن حقول agent_id أو chat_id مفقودة أو لا تطابق المحادثة. يرجى إبلاغ الإدارة للتحقق من نود الرد في n8n؛ احتفظ بالطلب المعلّق.', 502, true);
        }
        if ($payload['operation'] === 'art_inpa.chat.v1') {
            if (($data['request_id'] ?? null) !== $payload['request_id'] || ! is_string($data['answer'] ?? null)) {
                throw new ChatError('invalid_response', 'رد خدمة الدردشة لا يحتوي نص answer ومعرّف request_id المطابقين للمواصفة. يرجى إبلاغ الإدارة؛ احتفظ بالطلب المعلّق.', 502, true);
            }
        } else {
            if (($data['operation'] ?? null) !== 'art_inpa.history.v1'
                || ($data['page'] ?? null) !== $payload['page']
                || ! is_array($data['messages'] ?? null) || count($data['messages']) > 300
                || ! is_bool($data['has_more'] ?? null)
                || ! is_string($data['snapshot_max_message_id'] ?? null)
                || ! ctype_digit($data['snapshot_max_message_id'])
                || (isset($payload['snapshot_max_message_id']) && $data['snapshot_max_message_id'] !== $payload['snapshot_max_message_id'])) {
                throw new ChatError('invalid_history', 'تعذّر التحقق من سجل المحادثة.', 502, true);
            }
            foreach ($data['messages'] as $message) {
                if (! is_string($message['id'] ?? null) || ! ctype_digit($message['id'])
                    || ! in_array($message['sender'] ?? null, ['user', 'assistant'], true)
                    || ! is_string($message['content'] ?? null)) {
                    throw new ChatError('invalid_history', 'تعذّر التحقق من سجل المحادثة.', 502, true);
                }
            }
        }

        return $data;
    }
}
