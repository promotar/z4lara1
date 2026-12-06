<?php

namespace Modules\ArtInpaChat;

final class AgentCatalog
{
    public static function definitions(): array
    {
        $names = [
            'general' => 'General — جينيرال',
            'image_analysis' => 'محلل الصور',
            'image_generation' => 'منشئ صور',
            'video_generation' => 'منشئ فيديو',
            'store_assistant' => 'مساعد المتجر',
            'psychological_support' => 'مساعد التحليل النفسي',
            'art_therapy' => 'مساعد العلاج بالفن',
            'autism_support' => 'مساعد اضطرابات التوحد',
            'content_writer' => 'كاتب محتوى',
            'admin_supervisor' => 'مشرف إداري',
            'teaching_assistant' => 'أستاذ مدرس مساعد',
            'store_guide' => 'دليل المتجر',
            'platform_guide' => 'دليل المنصة',
        ];

        return array_map(fn ($id, $name) => ['id' => $id, 'name' => $name, 'enabled' => $id === 'general'], array_keys($names), array_values($names));
    }

    public static function roles(string $id): array
    {
        if ($id === 'general') return ['*'];
        $configured = app(Settings::class)->all()['agent_roles'];
        return $configured[$id] ?? (in_array($id, ['admin_supervisor', 'content_writer'], true) ? ['admin', 'super-admin'] : ['*']);
    }

    private static function visible(string $id, Identity $actor): bool
    {
        $roles = self::roles($id);
        return in_array('*', $roles, true) || ($actor->userId === null
            ? in_array('@guest', $roles, true)
            : count(array_intersect($roles, $actor->roles)) > 0);
    }

    public static function all(Identity $actor): array
    {
        return array_values(array_filter(self::definitions(), fn ($agent) => self::visible($agent['id'], $actor)));
    }

    public static function authorize(string $id, Identity $actor): void
    {
        if (! in_array($id, array_column(self::definitions(), 'id'), true)) {
            throw new ChatError('unknown_agent', 'الوكيل غير معروف.', 400);
        }
        if (! self::visible($id, $actor)) {
            throw new ChatError('agent_forbidden', 'لا تملك صلاحية استخدام هذا الوكيل.', 403);
        }
        if ($id !== 'general') {
            throw new ChatError('agent_not_ready', 'سيأتي قريبًا.', 503);
        }
    }
}
