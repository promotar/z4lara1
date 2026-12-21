@php
    $requiredFields = (array) config('art-assistant.required', []);
    $options = (array) config('art-assistant.options', []);
    $fieldOptions = (array) ($options[$field] ?? []);
    $raw = $answers[$field] ?? '';
    $value = is_array($raw) ? implode('، ', $raw) : (string) $raw;
    $isRequired = in_array($field, $requiredFields, true);
    $label = __('art-assistant::fields.'.$field);
@endphp

@if (in_array($field, ['short_description', 'detailed_description', 'artwork_story', 'inspiration_source', 'care_instructions', 'shipping_notes', 'inspiration_disclosure', 'digital_tools_disclosure', 'current_physical_location'], true))
    <label class="aa-field is-wide">
        <span>{{ $label }} @if ($isRequired)<b>*</b>@endif</span>
        <textarea name="{{ $field }}" rows="4" @required($isRequired)>{{ $value }}</textarea>
        <span class="aa-field__actions">
            <button type="button" class="aa-mini" data-suggest="{{ $field }}">{{ __('art-assistant::chat.suggest') }}</button>
            <button type="button" class="aa-mini" data-voice="{{ $field }}">{{ __('art-assistant::chat.voice') }}</button>
        </span>
    </label>
@elseif ($field === 'evidence_file')
    <label class="aa-field is-wide">
        <span>{{ $label }}</span>
        <input type="file" name="evidence_file" accept=".pdf,image/jpeg,image/png,image/webp">
        <small>{{ __('art-assistant::chat.evidence_hint') }}</small>
    </label>
@elseif (in_array($field, ['is_framed', 'ready_to_hang'], true))
    <label class="aa-check">
        <input type="checkbox" name="{{ $field }}" value="1" @checked((bool) ($answers[$field] ?? false))>
        <span>{{ $label }}</span>
    </label>
@elseif ($fieldOptions !== [])
    <label class="aa-field">
        <span>{{ $label }} @if ($isRequired)<b>*</b>@endif</span>
        <select name="{{ $field }}" @required($isRequired)>
            <option value="">{{ __('art-assistant::chat.choose') }}</option>
            @foreach ($fieldOptions as $option)
                <option value="{{ $option }}" @selected($value === $option)>{{ __('art-assistant::options.'.$field.'.'.$option) }}</option>
            @endforeach
        </select>
    </label>
@elseif (in_array($field, ['width', 'height', 'depth', 'weight', 'requested_price', 'edition_number', 'edition_total', 'preparation_days'], true))
    <label class="aa-field">
        <span>{{ $label }} @if ($isRequired)<b>*</b>@endif</span>
        <input type="number" step="0.01" min="0" name="{{ $field }}" value="{{ $value }}" @required($isRequired)>
    </label>
@elseif ($field === 'completion_year')
    <label class="aa-field">
        <span>{{ $label }} @if ($isRequired)<b>*</b>@endif</span>
        <input type="number" min="1800" max="2100" name="{{ $field }}" value="{{ $value }}" @required($isRequired)>
    </label>
@elseif ($field === 'currency')
    <label class="aa-field">
        <span>{{ $label }}</span>
        <select name="{{ $field }}">
            <option value="JOD" @selected($value === 'JOD')>JOD</option>
            <option value="USD" @selected($value === 'USD')>USD</option>
        </select>
    </label>
@elseif (in_array($field, ['keywords', 'primary_colors'], true))
    <label class="aa-field">
        <span>{{ $label }}</span>
        <input type="text" name="{{ $field }}" value="{{ $value }}" placeholder="{{ __('art-assistant::chat.list_hint') }}">
        <button type="button" class="aa-mini" data-suggest="{{ $field }}">{{ __('art-assistant::chat.suggest') }}</button>
    </label>
@else
    <label class="aa-field">
        <span>{{ $label }} @if ($isRequired)<b>*</b>@endif</span>
        <input type="text" name="{{ $field }}" value="{{ $value }}" maxlength="{{ $field === 'seo_title' ? 70 : ($field === 'meta_description' ? 160 : ($field === 'image_alt_text' || $field === 'title' ? 180 : 255)) }}" @required($isRequired)>
        <span class="aa-field__actions">
            <button type="button" class="aa-mini" data-suggest="{{ $field }}">{{ __('art-assistant::chat.suggest') }}</button>
            <button type="button" class="aa-mini" data-voice="{{ $field }}">{{ __('art-assistant::chat.voice') }}</button>
        </span>
    </label>
@endif
