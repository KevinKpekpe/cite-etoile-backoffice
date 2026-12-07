@error('decision')<p class="form-field__error">{{ $message }}</p>@enderror
@error('review_note')<p class="form-field__error">{{ $message }}</p>@enderror
<div class="form-page__content">
    @forelse($identityChanges as $change)
        <article class="resource-table">
            <header class="resource-table__header">
                <div>
                    <h2>#{{ $change->id }}</h2>
                    <p><i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $change->created_at->format('d/m/Y H:i') }}</p>
                </div>
                <span class="status-badge status-badge--{{ ['approved' => 'active', 'rejected' => 'danger', 'pending' => 'warning'][$change->status] ?? 'neutral' }}">{{ __('identity_changes.'.$change->status) }}</span>
            </header>
            <div class="form-section__body">
                <dl class="detail-grid mb-0"><div class="form-grid__wide"><dt>{{ __('identity_changes.reason') }}</dt><dd class="text-break">{{ $change->reason }}</dd></div></dl>
            </div>
            <div class="table-responsive">
                <table class="table resource-data-table mb-0">
                    <thead><tr><th scope="col">{{ __('identity_changes.field') }}</th><th scope="col">{{ __('identity_changes.before') }}</th><th scope="col">{{ __('identity_changes.after') }}</th></tr></thead>
                    <tbody>
                        @foreach($change->proposed_values as $field => $value)
                            <tr>
                                <th scope="row">{{ __('identity_changes.'.$field) }}</th>
                                <td class="resource-data-table__secondary text-break">{{ $change->original_values[$field] ?? '—' }}</td>
                                <td class="text-break">{{ $value ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($change->reviewed_at)
                <div class="form-section__body">
                    <dl class="detail-grid mb-0">
                        <div><dt>{{ __('identity_changes.reviewed_at') }}</dt><dd>{{ $change->reviewed_at->format('d/m/Y H:i') }}</dd></div>
                        @if($change->review_note)<div><dt>{{ __('identity_changes.review_note') }}</dt><dd class="text-break">{{ $change->review_note }}</dd></div>@endif
                    </dl>
                </div>
            @endif
            @if($canReview && $change->status === 'pending' && $change->requested_by !== auth()->id() && $customer->user_id !== auth()->id())
                <div class="form-section__body">
                    <form method="POST" class="form-page__content" action="{{ route('customers.identity-changes.update', [$customer, $change]) }}">
                        @csrf
                        @method('PATCH')
                        <label class="form-field"><span class="form-field__label">{{ __('identity_changes.review_note') }}</span><textarea class="form-control" name="review_note" rows="3" maxlength="2000"></textarea></label>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline-danger" name="decision" value="rejected"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>{{ __('identity_changes.reject') }}</button>
                            <button type="submit" class="btn btn-primary" name="decision" value="approved"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>{{ __('identity_changes.approve') }}</button>
                        </div>
                    </form>
                </div>
            @endif
        </article>
    @empty
        <div class="resource-empty"><i class="bi bi-person-check" aria-hidden="true"></i><strong>{{ __('identity_changes.empty') }}</strong></div>
    @endforelse
</div>
@if($identityChanges->hasPages())<div class="resource-pagination">{{ $identityChanges->links() }}</div>@endif
