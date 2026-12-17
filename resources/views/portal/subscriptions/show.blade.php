<x-layouts.app :title="$subscription->subscription_number">
    <div class="customer-record portal-page">
        <header class="record-heading">
            <div><p class="app-kicker">{{ __('portal.contract_file') }}</p><h1>{{ $subscription->subscription_number }}</h1><p>{{ $subscription->plot->reference }} · {{ $subscription->plot->avenue->neighborhood->name }}</p></div>
            <div class="resource-heading__actions"><a href="{{ route('portal.subscriptions.index') }}" class="btn btn-outline"><i class="bi bi-arrow-left" aria-hidden="true"></i>{{ __('portal.my_subscriptions') }}</a><span class="status-badge status-badge--{{ $subscription->commercial_status === 'active' ? 'active' : 'neutral' }}">{{ __('statuses.'.$subscription->commercial_status) }}</span></div>
        </header>
        @if(($subscription->contract?->status === 'signed' && $subscription->contract->signed_at && $subscription->contract->document_path) || $subscription->includes_construction)
            <div class="resource-heading__actions">
                @if($subscription->contract?->status === 'signed' && $subscription->contract->signed_at && $subscription->contract->document_path)
                    <a class="btn btn-outline" href="{{ route('portal.subscriptions.contract.download', $subscription) }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>{{ __('portal.download_signed_contract') }}</a>
                @endif
                @if($subscription->includes_construction)
                    <a class="btn btn-outline" href="{{ route('portal.construction.index', $subscription) }}"><i class="bi bi-building" aria-hidden="true"></i>{{ __('construction.title') }}</a>
                @endif
            </div>
        @endif

        <section class="detail-sheet">
            <div class="detail-section">
                <div class="detail-section__heading">
                    <h2>{{ __('portal.contract_information') }}</h2>
                </div>
                <dl class="detail-grid">
            <div><dt>{{ __('portal.plot') }}</dt><dd>{{ $subscription->plot->reference }}</dd></div><div><dt>{{ __('portal.location') }}</dt><dd>{{ $subscription->plot->avenue->name }}, {{ $subscription->plot->avenue->neighborhood->name }}</dd></div><div><dt>{{ __('portal.plan') }}</dt><dd>{{ $subscription->paymentPlan->name }} @if($subscription->includes_construction)<span class="status-badge status-badge--active"><i class="bi bi-building me-1" aria-hidden="true"></i>{{ __('construction.included') }}</span>@endif</dd></div><div><dt>{{ __('portal.contract_total') }}</dt><dd class="record-money">{{ number_format((float) $subscription->contract_total, 2, ',', ' ') }} USD</dd></div><div><dt>{{ __('portal.amount_paid') }}</dt><dd class="record-money text-success">{{ number_format((float) $subscription->amount_paid, 2, ',', ' ') }} USD</dd></div>@unless($subscription->isClosed())<div><dt>{{ __('portal.remaining_balance') }}</dt><dd class="record-money">{{ number_format((float) $subscription->balance, 2, ',', ' ') }} USD</dd></div>@endunless
                </dl>
            </div>
        </section>

        <section class="resource-table"><div class="resource-table__header"><div><h2>{{ __($subscription->isClosed() ? 'portal.historical_schedule' : 'portal.installment_schedule') }}</h2><p>{{ trans_choice('portal.installment_count', $subscription->installments->count()) }}</p></div></div><div class="table-responsive"><table class="table resource-data-table portal-data-table"><thead><tr><th>{{ __('portal.number') }}</th><th>{{ __('portal.date') }}</th><th class="text-end">{{ __('portal.amount_due') }}</th><th class="text-end">{{ __('portal.paid') }}</th><th class="text-end">{{ __('portal.balance') }}</th><th>{{ __('portal.subscription_status') }}</th></tr></thead><tbody>
            @forelse($subscription->installments as $installment)<tr class="{{ ! $subscription->isClosed() && $installment->status === 'overdue' ? 'resource-data-table__row--attention' : '' }}"><td>{{ $installment->installment_number }}</td><td>{{ $installment->due_date->format('d/m/Y') }}</td><td class="record-money text-end">{{ number_format((float) $installment->amount_due, 2, ',', ' ') }} USD</td><td class="record-money text-end">{{ number_format((float) $installment->amount_paid, 2, ',', ' ') }} USD</td><td class="record-money text-end">{{ number_format((float) $installment->balance, 2, ',', ' ') }} USD</td><td><span class="status-badge status-badge--{{ in_array($installment->status, ['paid', 'settled']) ? 'active' : (! $subscription->isClosed() && $installment->status === 'overdue' ? 'danger' : 'neutral') }}">{{ __('statuses.'.$installment->status) }}</span></td></tr>
            @empty<tr><td colspan="6"><div class="resource-empty resource-empty--compact"><strong>{{ __('portal.no_installments') }}</strong><span>{{ __('portal.schedule_not_generated') }}</span></div></td></tr>@endforelse
        </tbody></table></div></section>
    </div>
</x-layouts.app>
