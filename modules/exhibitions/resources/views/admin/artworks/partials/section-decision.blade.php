@php
    $sectionRow = $sectionRow ?? null;
    $sectionKey = $sectionKey ?? '';
    $availableDecisions = $decisions ?? [];
    $blockApproval = false;
    $blockMessage = null;
    $blockLink = null;

    if ($sectionKey === 'authenticity') {
        $ready = $authenticity && $authenticity->state === 'documentation_accepted';
        if (! $ready) {
            $blockApproval = true;
            $blockMessage = 'Approval is blocked until the ownership documentation is accepted.';
            $blockLink = route('admin.plugins.exhibitions.artworks.authenticity.show', $artwork->public_id);
        }
    }

    if ($sectionKey === 'pricing') {
        $ready = isset($pricing) && $pricing && $pricing->state === 'approved';
        if (! $ready) {
            $blockApproval = true;
            $blockMessage = 'Approval is blocked until the price is approved with a snapshot.';
            $blockLink = route('admin.plugins.exhibitions.artworks.pricing.show', $artwork->public_id);
        }
    }
@endphp

@if($reviewIsActive && $sectionRow)
    <div class="z4-review-section-decision" style="margin-top:18px;padding-top:14px;border-top:1px solid rgba(0,0,0,.12);">
        <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;">
            <strong>{{ ucwords(str_replace('_', ' ', $sectionKey)) }} decision</strong>
            <span class="z4-exhibitions-pill">{{ ucwords(str_replace('_', ' ', $sectionRow->state)) }}</span>
        </div>

        @if($sectionRow->reason)
            <p style="margin:6px 0 0;font-size:13px;opacity:.8;">{{ $sectionRow->reason }}</p>
        @endif

        @if($sectionRow->adjustment_summary)
            <p style="margin:4px 0 0;font-size:13px;opacity:.8;">{{ $sectionRow->adjustment_summary }}</p>
        @endif

        @if($blockApproval)
            <p style="margin:10px 0;font-size:13px;color:#8a1c1c;">
                {{ $blockMessage }}
                <a href="{{ $blockLink }}">Open review</a>
            </p>
        @endif

        <form method="post" action="{{ route('admin.plugins.exhibitions.artworks.review.decide', [$artwork->public_id, $currentRound->public_id, $sectionKey]) }}" class="z4-exhibitions-form" style="margin-top:10px;display:grid;gap:8px;">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $sectionRow->lock_version }}">

            <label>
                <span>Decision</span>
                <select name="decision" required>
                    <option value="">Choose a decision</option>
                    @foreach($availableDecisions as $decision)
                        @continue($blockApproval && in_array($decision, ['approved', 'approved_with_adjustments'], true))
                        <option value="{{ $decision }}" @selected(old('decision') === $decision)>{{ ucwords(str_replace('_', ' ', $decision)) }}</option>
                    @endforeach
                </select>
            </label>

            <label>
                <span>Reason</span>
                <textarea name="reason" required maxlength="8000">{{ old('reason') }}</textarea>
            </label>

            <label>
                <span>Adjustment summary (for approved with adjustments)</span>
                <textarea name="adjustment_summary" maxlength="8000">{{ old('adjustment_summary') }}</textarea>
            </label>

            <button class="is-primary">Record section decision</button>
        </form>
    </div>
@endif
