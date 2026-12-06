<?php

namespace Modules\ArtInpaChat\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\ArtInpaChat\{AgentCatalog, ErrorTrace, Quota, Settings};
use Spatie\Permission\Models\Role;

final class AdminController
{
    public function index(Request $request): mixed
    {
        $settings = app(Settings::class)->all();
        $settings['has_token'] = $settings['webhook_token'] !== '';
        unset($settings['webhook_token']);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $users = User::query()->select(['id', 'name', 'email'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderBy('id')->paginate(20)->withQueryString();
        $profiles = DB::table('art_chat_profiles')->whereIn('user_id', $users->pluck('id'))->pluck('plan_id', 'user_id');
        return view('art-inpa-chat::admin', [
            'settings' => $settings, 'plans' => DB::table('art_chat_plans')->orderBy('id')->get(),
            'agents' => AgentCatalog::definitions(), 'roles' => Role::query()->where('guard_name', 'web')->orderBy('name')->pluck('name'),
            'users' => $users, 'profiles' => $profiles, 'search' => $search,
            'errorTrace' => ErrorTrace::lines(),
        ]);
    }

    public function settings(Request $request): mixed
    {
        $validator = Validator::make($request->all(), [
            'enabled' => ['required', 'boolean'], 'webhook_url' => ['required', 'url:https', 'max:2048'],
            'webhook_token' => ['nullable', 'string', 'max:2048', 'not_regex:/[\r\n]/'],
            'remove_token' => ['sometimes', 'boolean'],
            'default_plan_id' => ['required', 'integer', Rule::exists('art_chat_plans', 'id')],
            'timeout' => ['required', 'integer', 'min:30', 'max:600'],
            'guest_timezone' => ['required', 'timezone:all'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except(['webhook_token', '_token']));
        }
        $v = $validator->validated();
        $url = parse_url($v['webhook_url']);
        if (isset($url['user']) || isset($url['pass']) || isset($url['fragment'])) {
            return back()->withErrors(['webhook_url' => 'استخدم رابط HTTPS بدون بيانات دخول أو fragment.']);
        }
        if (empty($v['webhook_token'])) unset($v['webhook_token']);
        if ($v['remove_token'] ?? false) $v['webhook_token'] = '';
        unset($v['remove_token']);
        app(Settings::class)->save($v);
        return back()->with('status', 'تم حفظ إعدادات المحادثة.');
    }

    public function agents(Request $request): mixed
    {
        $allowedRoles = array_merge(['*', '@guest'], Role::query()->where('guard_name', 'web')->pluck('name')->all());
        $v = $request->validate(['agent_roles' => ['sometimes', 'array'], 'agent_roles.*' => ['array'], 'agent_roles.*.*' => ['string', Rule::in($allowedRoles)]]);
        $roles = [];
        foreach (AgentCatalog::definitions() as $agent) {
            $roles[$agent['id']] = $agent['id'] === 'general' ? ['*'] : array_values(array_unique($v['agent_roles'][$agent['id']] ?? []));
        }
        app(Settings::class)->save(['agent_roles' => $roles]);
        return back()->with('status', 'تم حفظ صلاحيات ظهور الوكلاء واستخدامهم.');
    }

    public function plan(Request $request, ?int $plan = null): mixed
    {
        if ($plan !== null) abort_unless(DB::table('art_chat_plans')->where('id', $plan)->exists(), 404);
        $rules = [
            'name' => ['required', 'string', 'max:100'], 'enabled' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone:all'], 'reset_hour' => ['required', 'integer', 'between:0,23'],
            'week_start' => ['required', 'integer', 'between:0,6'], 'month_day' => ['required', 'integer', 'between:1,28'],
        ];
        foreach (['daily', 'weekly', 'monthly'] as $period) {
            $rules[$period.'_messages'] = ['nullable', 'integer', 'min:0', 'max:10000000'];
            $rules[$period.'_tokens'] = ['nullable', 'integer', 'min:0', 'max:1000000000'];
        }
        $v = $request->validate($rules);
        $v['updated_at'] = now();
        if ($plan === null) DB::table('art_chat_plans')->insert($v + ['created_at' => now()]);
        else DB::table('art_chat_plans')->where('id', $plan)->update($v);
        return back()->with('status', 'تم حفظ البكج.');
    }

    public function assign(Request $request, int $user): mixed
    {
        User::query()->findOrFail($user);
        $v = $request->validate(['plan_id' => ['nullable', 'integer', Rule::exists('art_chat_plans', 'id')]]);
        app(Quota::class)->profile($user);
        DB::table('art_chat_profiles')->where('user_id', $user)->update(['plan_id' => $v['plan_id'] ?? null, 'updated_at' => now()]);
        return back()->with('status', 'تم تحديث بكج المستخدم.');
    }
}
