<x-app-layout>
    <x-slot name="header"><h2 class="ainpa-page-title">Art INPA Chat</h2></x-slot>
    <div class="ainpa-admin-page" dir="rtl">
        <div class="ainpa-page-container admin-access-page">
            @if(session('status'))<div class="ainpa-alert ainpa-alert-success">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="ainpa-alert ainpa-alert-danger">{{ $errors->first() }}</div>@endif
            <section class="admin-access-card">
                <div class="admin-access-card-header"><h3 class="admin-access-card-title">الاتصال</h3></div>
                <form method="POST" action="{{ route('admin.plugins.art-inpa-chat.settings') }}" class="admin-access-form">
                    @csrf @method('PUT')
                    <div class="admin-access-form-grid">
                        <label class="admin-field"><span class="admin-field-label">حالة الشات</span><select name="enabled" class="admin-input"><option value="0" @selected(!$settings['enabled'])>متوقف</option><option value="1" @selected($settings['enabled'])>مفعّل</option></select></label>
                        <label class="admin-field"><span class="admin-field-label">رابط n8n</span><input name="webhook_url" class="admin-input" type="url" dir="ltr" value="{{ old('webhook_url', $settings['webhook_url']) }}" required></label>
                        <label class="admin-field">
                            <span class="admin-field-label">رمز Webhook</span>
                            <input name="webhook_token" class="admin-input" type="password" dir="ltr" autocomplete="new-password" value="" placeholder="{{ $settings['has_token'] ? '••••••••••••' : 'أدخل رمز Webhook' }}" aria-describedby="art-chat-token-status">
                            <small id="art-chat-token-status">{{ $settings['has_token'] ? 'رمز محفوظ ومشفّر — اترك الحقل دون كتابة للاحتفاظ به، أو أدخل رمزًا جديدًا لاستبداله.' : 'لم يُضف رمز بعد' }}</small>
                        </label>
                        <label class="admin-field"><span class="admin-field-label">بكج جميع المستخدمين الافتراضي</span><select name="default_plan_id" class="admin-input">@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected((int) $settings['default_plan_id'] === (int) $plan->id)>{{ $plan->name }}</option>@endforeach</select></label>
                        <label class="admin-field"><span class="admin-field-label">مهلة انتظار الرد بالثواني</span><input name="timeout" type="number" min="30" max="600" class="admin-input" value="{{ $settings['timeout'] }}"></label>
                        <label class="admin-field"><span class="admin-field-label">توقيت انتهاء محادثات الزائر عند 00:00</span><input name="guest_timezone" class="admin-input" value="{{ $settings['guest_timezone'] }}" required></label>
                    </div>
                    <label><input type="checkbox" name="remove_token" value="1"> حذف الرمز المحفوظ</label>
                    <button class="ainpa-button ainpa-button-primary" type="submit">حفظ الاتصال</button>
                </form>
            </section>
            <section class="admin-access-card">
                <details class="admin-access-accordion-item">
                    <summary class="admin-access-accordion-button">سجل الأخطاء — آخر 100 سطر</summary>
                    <div class="admin-access-panel">
                        @forelse($errorTrace as $traceLine)
                            <p dir="ltr"><code>{{ $traceLine }}</code></p>
                        @empty
                            <p>لا توجد أخطاء مسجلة.</p>
                        @endforelse
                    </div>
                </details>
            </section>
            <section class="admin-access-card">
                <div class="admin-access-card-header"><h3 class="admin-access-card-title">الوكلاء والرولات</h3></div>
                <form method="POST" action="{{ route('admin.plugins.art-inpa-chat.agents') }}" class="admin-access-form">
                    @csrf @method('PUT')
                    <p>General متاح للجميع ضمن البكجات. بقية الوكلاء تظهر للمسموح لهم برسالة «سيأتي قريبًا». إلغاء كل الخيارات يخفي الوكيل عن الجميع.</p>
                    @foreach($agents as $agent)
                        <details class="admin-access-accordion-item">
                            <summary class="admin-access-accordion-button">{{ $agent['name'] }} — {{ $agent['enabled'] ? 'فعال' : 'سيأتي قريبًا' }}</summary>
                            <div class="admin-access-panel">
                                @if($agent['id'] === 'general')<p>جميع المستخدمين والزوار.</p>@else
                                    @foreach(collect(['*' => 'الجميع', '@guest' => 'الزوار فقط'])->merge($roles->mapWithKeys(fn($role) => [$role => $role])) as $key => $label)
                                        <label class="admin-field"><input type="checkbox" name="agent_roles[{{ $agent['id'] }}][]" value="{{ $key }}" @checked(in_array($key, \Modules\ArtInpaChat\AgentCatalog::roles($agent['id']), true))> {{ $label }}</label>
                                    @endforeach
                                @endif
                            </div>
                        </details>
                    @endforeach
                    <button class="ainpa-button ainpa-button-primary" type="submit">حفظ صلاحيات الوكلاء</button>
                </form>
            </section>
            <section class="admin-access-card">
                <div class="admin-access-card-header"><h3 class="admin-access-card-title">البكجات وحدود الاستخدام</h3></div>
                <p>تُطبّق الحدود الثلاثة معًا. الحقل الفارغ يعني بلا حد، والصفر يمنع الاستخدام. تغيير البكج لا يمسح الاستهلاك السابق.</p>
                @foreach($plans as $plan)
                    <details class="admin-access-accordion-item"><summary class="admin-access-accordion-button">{{ $plan->name }}</summary>
                        @include('art-inpa-chat::plan', ['plan' => $plan])
                    </details>
                @endforeach
                <details class="admin-access-accordion-item"><summary class="admin-access-accordion-button">إضافة بكج</summary>@include('art-inpa-chat::plan', ['plan' => null])</details>
            </section>
            <section class="admin-access-card">
                <div class="admin-access-card-header"><h3 class="admin-access-card-title">بكجات المستخدمين</h3></div>
                <form method="GET" class="admin-user-search"><input class="admin-input" name="q" value="{{ $search }}" placeholder="بحث بالاسم أو الإيميل"><button class="ainpa-button">بحث</button></form>
                @foreach($users as $managedUser)
                    <form method="POST" action="{{ route('admin.plugins.art-inpa-chat.users.assign', $managedUser->id) }}" class="admin-access-form">
                        @csrf @method('PUT')
                        <label class="admin-field"><span>{{ $managedUser->name }} — {{ $managedUser->email }}</span>
                            <select name="plan_id" class="admin-input"><option value="">البكج الافتراضي</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected((int) ($profiles[$managedUser->id] ?? 0) === (int) $plan->id)>{{ $plan->name }}</option>@endforeach</select>
                        </label>
                        <button class="ainpa-button" type="submit">حفظ البكج</button>
                    </form>
                @endforeach
                {{ $users->links() }}
            </section>
        </div>
    </div>
</x-app-layout>
