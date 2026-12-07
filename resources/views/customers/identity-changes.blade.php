@error('decision')<p class="form-field__error">{{ $message }}</p>@enderror
@error('review_note')<p class="form-field__error">{{ $message }}</p>@enderror
@forelse($identityChanges as $change)
    <article class="detail-section">
        <h3>#{{ $change->id }} — {{ __('identity_changes.'.$change->status) }}</h3>
        <p>{{ $change->created_at->format('d/m/Y H:i') }} — {{ $change->reason }}</p>
        <dl>
            @foreach($change->proposed_values as $field => $value)
                <dt>{{ __('identity_changes.'.$field) }}</dt>
                <dd>{{ $change->original_values[$field] ?? '—' }} → {{ $value ?? '—' }}</dd>
            @endforeach
        </dl>
        @if($change->reviewed_at)<p>{{ $change->reviewed_at->format('d/m/Y H:i') }} — {{ $change->review_note }}</p>@endif
        @if($canReview && $change->status === 'pending' && $change->requested_by !== auth()->id() && $customer->user_id !== auth()->id())
            <form method="POST" action="{{ route('customers.identity-changes.update', [$customer, $change]) }}">
                @csrf
                @method('PATCH')
                <label class="form-field"><span>{{ __('identity_changes.review_note') }}</span><textarea class="form-control" name="review_note" maxlength="2000"></textarea></label>
                <button class="btn btn-primary" name="decision" value="approved">{{ __('identity_changes.approve') }}</button>
                <button class="btn btn-outline" name="decision" value="rejected">{{ __('identity_changes.reject') }}</button>
            </form>
        @endif
    </article>
@empty
    <p>{{ __('identity_changes.empty') }}</p>
@endforelse
{{ $identityChanges->links() }}
