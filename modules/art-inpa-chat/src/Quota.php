<?php

namespace Modules\ArtInpaChat;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class Quota
{
    public function __construct(private readonly Settings $settings) {}

    public function profile(int $userId): object
    {
        DB::table('art_chat_profiles')->insertOrIgnore([
            'user_id' => $userId, 'custom_instructions' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return DB::table('art_chat_profiles')->where('user_id', $userId)->first();
    }

    public function plan(int $userId): ?object
    {
        $profile = $this->profile($userId);
        $planId = $profile->plan_id ?? $this->settings->all()['default_plan_id'];
        return $planId ? DB::table('art_chat_plans')->find($planId) : DB::table('art_chat_plans')->orderBy('id')->first();
    }

    public function windows(object $plan): array
    {
        $now = CarbonImmutable::now($plan->timezone);
        $day = $now->startOfDay()->addHours($plan->reset_hour);
        if ($now->lessThan($day)) $day = $day->subDay();
        $week = $day->subDays(($day->dayOfWeek - (int) $plan->week_start + 7) % 7);
        $month = $now->startOfMonth()->addDays($plan->month_day - 1)->addHours($plan->reset_hour);
        if ($now->lessThan($month)) $month = $month->subMonthNoOverflow();
        return [
            'daily' => [$day->utc(), $day->addDay()->utc()],
            'weekly' => [$week->utc(), $week->addWeek()->utc()],
            'monthly' => [$month->utc(), $month->addMonthNoOverflow()->utc()],
        ];
    }

    public function summary(int $userId): array
    {
        $plan = $this->plan($userId);
        if (! $plan || ! $plan->enabled) return ['enabled' => false, 'name' => $plan?->name, 'periods' => []];
        $periods = [];
        foreach ($this->windows($plan) as $period => [$start, $end]) {
            $usage = DB::table('art_chat_usage')->where('user_id', $userId)->whereIn('status', ['reserved', 'done'])
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->selectRaw('COUNT(*) AS messages, COALESCE(SUM(input_tokens), 0) AS tokens')->first();
            $periods[$period] = ['messages' => (int) $usage->messages, 'tokens' => (int) $usage->tokens,
                'message_limit' => $plan->{$period.'_messages'}, 'token_limit' => $plan->{$period.'_tokens'},
                'resets_at' => $end->toIso8601String()];
        }
        return ['enabled' => true, 'name' => $plan->name, 'periods' => $periods];
    }

    public function reserve(Identity $actor, array $request, int $tokens, string $fingerprint): void
    {
        DB::transaction(function () use ($actor, $request, $tokens, $fingerprint): void {
            $this->profile($actor->userId);
            DB::table('art_chat_profiles')->where('user_id', $actor->userId)->lockForUpdate()->first();
            $summary = $this->summary($actor->userId);
            if (! $summary['enabled']) throw new ChatError('plan_disabled', 'بكج المحادثة غير مفعّل لحسابك.', 403);
            foreach ($summary['periods'] as $period => $usage) {
                if (($usage['message_limit'] !== null && $usage['messages'] + 1 > $usage['message_limit'])
                    || ($usage['token_limit'] !== null && $usage['tokens'] + $tokens > $usage['token_limit'])) {
                    $name = ['daily' => 'اليومي', 'weekly' => 'الأسبوعي', 'monthly' => 'الشهري'][$period];
                    throw new ChatError('quota_exhausted', 'وصلت إلى حد البكج '.$name.'. موعد التجديد: '.$usage['resets_at'], 429);
                }
            }
            DB::table('art_chat_usage')->insert([
                'request_id' => $request['request_id'], 'user_id' => $actor->userId,
                'chat_id' => $request['chat_id'], 'input_tokens' => $tokens,
                'fingerprint' => $fingerprint, 'status' => 'reserved', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        });
    }
}
