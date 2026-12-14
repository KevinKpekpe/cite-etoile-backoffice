<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSubscriptionRequest;
use App\Models\AncillaryFeeType;
use App\Models\Customer;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\AncillaryFeeService;
use App\Services\AuditService;
use App\Services\InstallmentScheduleService;
use App\Services\PaymentService;
use App\Services\SettingService;
use App\Services\SubscriptionAllocation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionController extends Controller
{
    public function index(InstallmentScheduleService $scheduleService): View
    {
        $scheduleService->syncOverdueStatuses();

        $statusFilter = request()->string('status', 'all')->toString();

        $query = Subscription::query()->with([
            'customer',
            'plot.avenue.neighborhood',
            'paymentPlan',
            'installments' => fn ($q) => $q->orderBy('installment_number'),
        ]);

        if ($statusFilter === 'overdue') {
            $query->whereHas('installments', fn ($q) => $q->where('status', 'overdue'));
        } elseif ($statusFilter === 'active') {
            $query->where('commercial_status', 'active')
                ->whereDoesntHave('installments', fn ($q) => $q->where('status', 'overdue'));
        } elseif ($statusFilter === 'paid') {
            $query->where('financial_status', 'paid');
        } elseif ($statusFilter === 'cancelled') {
            $query->whereIn('commercial_status', ['cancelled', 'terminated']);
        }

        $subscriptions = $query->latest()->paginate(10)->withQueryString();

        $counts = [
            'all' => Subscription::query()->count(),
            'overdue' => Subscription::query()->whereHas('installments', fn ($q) => $q->where('status', 'overdue'))->count(),
            'active' => Subscription::query()->where('commercial_status', 'active')->whereDoesntHave('installments', fn ($q) => $q->where('status', 'overdue'))->count(),
            'paid' => Subscription::query()->where('financial_status', 'paid')->count(),
            'cancelled' => Subscription::query()->whereIn('commercial_status', ['cancelled', 'terminated'])->count(),
        ];

        return view('subscriptions.index', compact('subscriptions', 'statusFilter', 'counts'));
    }

    public function create(): View
    {
        $today = now()->toDateString();
        $preselectedCustomer = request()->integer('customer_id') > 0
            ? Customer::query()->find(request()->integer('customer_id'))
            : null;
        $preselectedPlot = request()->integer('plot_id') > 0
            ? Plot::query()->assignable(includeReserved: true)->with('avenue.neighborhood')->find(request()->integer('plot_id'))
            : null;

        return view('subscriptions.create', [
            'customers' => Customer::query()->whereNot('status', 'archived')->orderBy('last_name')->get(),
            'plots' => Plot::query()->assignable(includeReserved: true)->with('avenue.neighborhood')->orderBy('reference')->get(),
            'paymentPlans' => PaymentPlan::query()->where('active', true)->where(fn ($query) => $query->whereNull('valid_from')->orWhere('valid_from', '<=', $today))->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->orderBy('total_price')->get(),
            'preselectedCustomer' => $preselectedCustomer,
            'preselectedPlot' => $preselectedPlot,
            'developmentPricingOptions' => AncillaryFeeType::query()->where('code', 'development')->value('pricing_options') ?? [],
        ]);
    }

    public function store(
        StoreSubscriptionRequest $request,
        InstallmentScheduleService $scheduleService,
        AuditService $auditService,
        PaymentService $paymentService,
        SettingService $settings,
        SubscriptionAllocation $allocation,
    ): RedirectResponse {
        $subscription = DB::transaction(function () use ($request, $scheduleService, $auditService, $paymentService, $settings, $allocation): Subscription {
            $customer = Customer::query()->lockForUpdate()->find($request->integer('customer_id'));
            if ($customer === null || $customer->status === 'archived') {
                throw ValidationException::withMessages(['customer_id' => __('Ce client ne peut pas recevoir de nouvelle souscription.')]);
            }

            $plot = Plot::query()->lockForUpdate()->find($request->integer('plot_id'));
            if ($plot === null || ! Plot::query()->assignable(includeReserved: true)->whereKey($plot->id)->exists()) {
                throw ValidationException::withMessages(['plot_id' => __('Cette parcelle n\'est plus disponible.')]);
            }
            $plan = PaymentPlan::query()->lockForUpdate()->findOrFail($request->integer('payment_plan_id'));
            $subscriptionDate = CarbonImmutable::parse($request->date('subscription_date'));

            abort_unless($plan->active
                && ($plan->valid_from === null || CarbonImmutable::parse($plan->valid_from)->lte($subscriptionDate))
                && ($plan->valid_until === null || CarbonImmutable::parse($plan->valid_until)->gte($subscriptionDate)), 422, __('Cette formule n\'est pas valide à la date choisie.'));

            $startDate = CarbonImmutable::parse($request->date('start_date'));
            $subscription = $allocation->create([
                ...$request->safe()->only(['customer_id', 'plot_id', 'payment_plan_id', 'subscription_date', 'start_date', 'development_payment_mode']),
                'commercial_status' => 'pending',
                'subscription_number' => 'SUB-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                'expected_end_date' => $plan->duration_months > 0 ? $startDate->addMonths($plan->duration_months)->toDateString() : $startDate->toDateString(),
                'contract_total' => $plan->total_price, 'monthly_amount' => $plan->monthly_amount,
                'includes_construction' => $plan->includes_construction,
                'duration_months' => $plan->duration_months, 'created_by' => $request->user()->id,
            ]);

            // Parcelle → reserved (devient subscribed automatiquement au premier paiement).
            $plot->update(['commercial_status' => 'reserved']);

            $scheduleService->generate($subscription);
            $auditService->record($request->user(), 'subscription.created', $subscription, null, $subscription->getAttributes(), $request);

            // Acompte optionnel — si renseigné, enregistrement immédiat du premier paiement.
            if ($request->filled('deposit') && (float) $request->input('deposit') > 0) {
                $paymentService->record($subscription, $request->user(), [
                    'idempotency_key' => (string) Str::uuid(),
                    'payment_date' => now(),
                    'amount' => $request->input('deposit'),
                    'currency' => $settings->value('finance', 'currency', 'USD'),
                    'payment_method' => $request->input('deposit_method', 'cash'),
                    'notes' => 'Acompte initial à la souscription.',
                ]);
            }

            return $subscription;
        });

        return redirect()->route('subscriptions.show', $subscription)->with('status', __('Souscription créée.'));
    }

    public function show(Request $request, Subscription $subscription, AncillaryFeeService $fees): View
    {
        $fees->syncOverdueStatuses();
        $subscription->load(['customer', 'plot.avenue.neighborhood', 'paymentPlan', 'contract', 'installments', 'payments.ancillaryFee', 'payments.receipt', 'receipts', 'ancillaryFees' => fn ($query) => $query->with('payments.receipt')->orderBy('due_date')->orderBy('id')]);

        $nextInstallment = $subscription->installments
            ->whereIn('status', ['overdue', 'due', 'upcoming'])
            ->sortBy('due_date')
            ->first();

        $canRecordRefund = $request->user()->can('payments.cancel')
            && in_array($subscription->commercial_status, ['cancelled', 'terminated'], true);
        $refundableAmounts = $canRecordRefund ? $subscription->refundableAmounts() : [];
        if ($canRecordRefund) {
            $subscription->load(['refunds' => fn ($query) => $query->latest('refunded_on')->latest('id')]);
        }

        $settlement = $this->settlementSummary($subscription);

        $previewDate = null;
        $contractPreview = [];
        $contractPreviewError = null;
        $hasRecordedContractFees = $subscription->ancillaryFees->whereIn('fee_type', AncillaryFeeType::CONTRACT_CODES)->isNotEmpty();
        if ($request->user()->can('subscriptions.update')
            && ! in_array($subscription->commercial_status, ['cancelled', 'terminated'], true)
            && $subscription->contract?->status !== 'signed' && ! $hasRecordedContractFees) {
            $validated = $request->validate(['preview_date' => ['nullable', 'date_format:Y-m-d']]);
            $draftDate = $subscription->contract?->signed_at;
            $previewDate = $validated['preview_date'] ?? CarbonImmutable::parse($draftDate ?? 'today')->toDateString();

            try {
                $contractPreview = $fees->contractFeeSchedule($subscription, CarbonImmutable::parse($previewDate));
            } catch (ValidationException $exception) {
                $contractPreviewError = $exception->errors()['contract_fees'][0];
            }
        }

        $canEditReservation = $request->user()->can('subscriptions.update') && $subscription->canEditReservation();

        return view('subscriptions.show', compact('subscription', 'nextInstallment', 'canRecordRefund', 'refundableAmounts', 'previewDate', 'contractPreview', 'contractPreviewError', 'settlement', 'canEditReservation'));
    }

    /** @return array{plot_balance: float, ancillary_balance: float, fee_groups: list<array{label: string, balance: float, missing: bool}>, financially_settled: bool, construction_status: string|null}|null */
    private function settlementSummary(Subscription $subscription): ?array
    {
        if (in_array($subscription->commercial_status, ['cancelled', 'terminated'], true)) {
            return null;
        }

        $fees = $subscription->ancillaryFees;
        $cadastral = $fees->whereIn('fee_type', AncillaryFeeType::CADASTRAL_CODES);
        $development = $fees->where('fee_type', 'development');
        $survey = $fees->where('fee_type', 'survey');
        $other = $fees->whereNotIn('fee_type', [...AncillaryFeeType::CONTRACT_CODES, 'survey']);

        $rows = [
            ['label' => __('Frais cadastraux'), 'balance' => (float) $cadastral->sum('balance'), 'missing' => $cadastral->pluck('fee_type')->unique()->count() < count(AncillaryFeeType::CADASTRAL_CODES)],
            ['label' => __('Aménagement'), 'balance' => (float) $development->sum('balance'), 'missing' => $development->count() < ($subscription->development_payment_mode === 'monthly' ? 36 : 1)],
            ['label' => __('Bornage'), 'balance' => (float) $survey->sum('balance'), 'missing' => $survey->isEmpty()],
        ];
        if ($other->isNotEmpty()) {
            $rows[] = ['label' => __('Autres frais'), 'balance' => (float) $other->sum('balance'), 'missing' => false];
        }

        $plotBalance = (float) $subscription->balance;
        $ancillaryBalance = (float) $fees->sum('balance');
        $constructionStatus = $subscription->includes_construction
            ? $subscription->constructionUpdates()->whereNotNull('published_at')->orderByDesc('publication_order')->orderByDesc('id')->value('status')
            : null;

        return [
            'plot_balance' => $plotBalance, 'ancillary_balance' => $ancillaryBalance, 'fee_groups' => $rows,
            'financially_settled' => $plotBalance <= 0 && $ancillaryBalance <= 0 && ! in_array(true, array_column($rows, 'missing'), true),
            'construction_status' => $constructionStatus,
        ];
    }
}
