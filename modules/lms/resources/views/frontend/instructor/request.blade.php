<x-frontend-layout>
<main class="ui-portal" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
    <div class="ui-portal-wrap ui-settings-wrap">
        <header class="ui-page-heading"><div><a class="ui-back-link" href="{{ route('lms.front.courses') }}">← Courses</a><span>Teach with {{ $lmsBrand }}</span><h1>Instructor Access</h1><p>Request permission to publish courses, diplomas, and lessons from your existing account.</p></div></header>
        @if(session('status'))<div class="ui-portal-alert">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="ui-portal-alert is-error">{{ $errors->first() }}</div>@endif
        @if($application?->status === 'pending')
            <section class="ui-request-status"><span class="ui-status ui-status-draft">Pending review</span><h2>Your request is with the administration</h2><p>Submitted {{ $application->requested_at?->diffForHumans() }}. You will receive an LMS notification after it is reviewed.</p><dl><div><dt>Expertise</dt><dd>{{ $application->expertise }}</dd></div><div><dt>Message</dt><dd>{{ $application->message }}</dd></div></dl></section>
        @else
            @if($application?->status === 'rejected')<div class="ui-portal-alert is-error"><strong>Previous request was not approved.</strong>@if($application->decision_note)<br>{{ $application->decision_note }}@endif You may update the information and submit again.</div>@endif
            <form method="POST" action="{{ route('lms.front.instructor-request.store') }}" class="ui-settings-form">@csrf
                <section><header><span>1</span><div><h2>Teaching Profile</h2><p>Tell the administration what you plan to teach.</p></div></header><div class="ui-form-grid"><label class="ui-field-full"><span>Area of expertise *</span><input name="expertise" maxlength="255" value="{{ old('expertise', $application?->expertise) }}" required placeholder="Example: Painting, art history, sculpture"></label><label class="ui-field-full"><span>Request details *</span><textarea name="message" rows="7" minlength="20" maxlength="3000" required placeholder="Briefly describe your experience and the courses or diplomas you want to publish.">{{ old('message', $application?->message) }}</textarea></label></div></section>
                <footer><a class="ui-btn ui-btn-secondary" href="{{ route('lms.front.courses') }}">Cancel</a><button class="ui-btn ui-btn-primary">Submit Request</button></footer>
            </form>
        @endif
    </div>
</main>
</x-frontend-layout>
