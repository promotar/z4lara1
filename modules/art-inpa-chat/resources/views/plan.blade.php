<form method="POST" action="{{ $plan ? route('admin.plugins.art-inpa-chat.plans.update', $plan->id) : route('admin.plugins.art-inpa-chat.plans.store') }}" class="admin-access-form">
    @csrf @if($plan) @method('PUT') @endif
    <div class="admin-access-form-grid">
        <label class="admin-field"><span class="admin-field-label">اسم البكج</span><input name="name" class="admin-input" value="{{ $plan->name ?? '' }}" maxlength="100" required></label>
        <label class="admin-field"><span class="admin-field-label">الحالة</span><select name="enabled" class="admin-input"><option value="1" @selected($plan->enabled ?? true)>مفعّل</option><option value="0" @selected($plan && !$plan->enabled)>متوقف</option></select></label>
        @foreach(['daily' => 'اليومي', 'weekly' => 'الأسبوعي', 'monthly' => 'الشهري'] as $key => $label)
            <label class="admin-field"><span class="admin-field-label">عدد الأسئلة {{ $label }}</span><input name="{{ $key }}_messages" type="number" min="0" max="10000000" class="admin-input" value="{{ $plan->{$key.'_messages'} ?? '' }}" placeholder="بلا حد"></label>
            <label class="admin-field"><span class="admin-field-label">توكنات الإدخال {{ $label }}</span><input name="{{ $key }}_tokens" type="number" min="0" max="1000000000" class="admin-input" value="{{ $plan->{$key.'_tokens'} ?? '' }}" placeholder="بلا حد"></label>
        @endforeach
        <label class="admin-field"><span class="admin-field-label">المنطقة الزمنية</span><input name="timezone" class="admin-input" value="{{ $plan->timezone ?? 'Asia/Amman' }}" required></label>
        <label class="admin-field"><span class="admin-field-label">ساعة التجديد (0–23)</span><input name="reset_hour" type="number" min="0" max="23" class="admin-input" value="{{ $plan->reset_hour ?? 0 }}" required></label>
        <label class="admin-field"><span class="admin-field-label">بداية الأسبوع</span><select name="week_start" class="admin-input">@foreach(['الأحد','الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت'] as $day => $name)<option value="{{ $day }}" @selected(($plan->week_start ?? 1) == $day)>{{ $name }}</option>@endforeach</select></label>
        <label class="admin-field"><span class="admin-field-label">يوم التجديد الشهري (1–28)</span><input name="month_day" type="number" min="1" max="28" class="admin-input" value="{{ $plan->month_day ?? 1 }}" required></label>
    </div>
    <button class="ainpa-button ainpa-button-primary" type="submit">{{ $plan ? 'حفظ البكج' : 'إضافة البكج' }}</button>
</form>
