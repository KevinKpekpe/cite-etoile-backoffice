<?php

namespace App\Services;

use App\Models\AncillaryFee;
use App\Models\AncillaryFeeType;
use App\Models\Contract;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AncillaryFeeService
{
    public function __construct(private AuditService $auditService) {}

    public function createForSignedContract(Contract $contract): void
    {
        DB::transaction(function () use ($contract): void {
            if ($contract->status !== 'signed' || $contract->signed_at === null) {
                return;
            }

            $subscription = Subscription::query()->lockForUpdate()->findOrFail($contract->subscription_id);
            $signatureDate = CarbonImmutable::parse($contract->signed_at);
            foreach ($this->contractFeeSchedule($subscription, $signatureDate) as $line) {
                for ($number = 1; $number <= $line['count']; $number++) {
                    $dueDate = $line['count'] > 1 ? $signatureDate->addMonthsNoOverflow($number) : $line['first_due'];
                    $this->createFeeOnce($subscription, $line['type'], $number, $dueDate, $line['amount']);
                }
            }
        });
    }

    /** @return list<array{type: AncillaryFeeType, count: int, first_due: CarbonImmutable, last_due: CarbonImmutable, amount: string, total_cents: int}> */
    public function contractFeeSchedule(Subscription $subscription, CarbonImmutable $signatureDate): array
    {
        $types = AncillaryFeeType::query()->whereIn('code', AncillaryFeeType::CONTRACT_CODES)->get()->keyBy('code');
        $developmentType = $types->get('development');
        if ($developmentType === null) {
            throw ValidationException::withMessages(['contract_fees' => __('Configurez le type de frais d’aménagement avant de signer le contrat.')]);
        }

        $development = $this->developmentTerms($subscription, $developmentType->pricing_options ?? []);
        $cadastralDueDate = $this->cadastralDueDate($subscription, $development['cadastral_months_before_end'] ?? null);
        $schedule = [];

        foreach (AncillaryFeeType::CADASTRAL_CODES as $code) {
            $type = $types->get($code);
            if ($type === null || $type->default_amount === null) {
                throw ValidationException::withMessages(['contract_fees' => __('Configurez les montants des frais cadastraux avant de signer le contrat.')]);
            }

            $schedule[] = [
                'type' => $type, 'count' => 1, 'first_due' => $cadastralDueDate, 'last_due' => $cadastralDueDate,
                'amount' => $type->default_amount, 'total_cents' => $this->toCents($type->default_amount),
            ];
        }

        $monthly = $subscription->development_payment_mode === 'monthly';
        $count = $monthly ? 36 : 1;
        $amount = $development[$monthly ? 'monthly' : 'total'];
        $schedule[] = [
            'type' => $developmentType, 'count' => $count,
            'first_due' => $signatureDate->addMonthsNoOverflow(1), 'last_due' => $signatureDate->addMonthsNoOverflow($count),
            'amount' => $amount, 'total_cents' => $this->toCents($amount) * $count,
        ];

        return $schedule;
    }

    public function realizeSurvey(Subscription $subscription, User $user): AncillaryFee
    {
        return DB::transaction(function () use ($subscription, $user): AncillaryFee {
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $existing = $subscription->ancillaryFees()->where('fee_type', 'survey')->first();

            if ($existing !== null) {
                return $existing;
            }

            $realizedAt = now();
            $type = AncillaryFeeType::query()->where('code', 'survey')->firstOrFail();
            $fee = $subscription->ancillaryFees()->create([
                'fee_type' => $type->code,
                'fee_label' => $type->name,
                'installment_number' => 1,
                'due_date' => $realizedAt->toDateString(),
                'amount_due' => $type->default_amount,
                'amount_paid' => '0.00',
                'realized_at' => $realizedAt,
                'status' => 'due',
            ]);

            $this->auditService->record($user, 'ancillary_fee.survey_realized', $fee, null, [
                'subscription_id' => $subscription->id,
                'realized_at' => $realizedAt->toDateTimeString(),
            ]);

            return $fee;
        }, 3);
    }

    public function refreshStatus(AncillaryFee $fee): void
    {
        $fee->refresh();
        $today = CarbonImmutable::today();
        $dueDate = CarbonImmutable::parse($fee->due_date);
        $status = match (true) {
            $this->toCents($fee->balance) === 0 => 'paid',
            $this->toCents($fee->amount_paid) > 0 => 'partially_paid',
            $dueDate->lt($today) => 'overdue',
            $dueDate->isSameDay($today) => 'due',
            default => 'upcoming',
        };

        if ($fee->status !== $status || ($status === 'paid' && $fee->paid_at === null)) {
            $fee->update([
                'status' => $status,
                'paid_at' => $status === 'paid' ? ($fee->paid_at ?? now()) : null,
            ]);
        }
    }

    public function syncOverdueStatuses(?CarbonImmutable $today = null): int
    {
        $todayDate = ($today ?? CarbonImmutable::today())->toDateString();

        return AncillaryFee::query()
            ->whereDate('due_date', '<', $todayDate)
            ->whereColumn('amount_paid', '<', 'amount_due')
            ->where('amount_paid', 0)
            ->whereNot('status', 'overdue')
            ->update(['status' => 'overdue']);
    }

    /**
     * @param  array<string, mixed>  $pricing
     * @return array{total: string, monthly: string, cadastral_months_before_end?: int}
     */
    private function developmentTerms(Subscription $subscription, array $pricing): array
    {
        $option = AncillaryFeeType::DEVELOPMENT_OPTIONS[$subscription->duration_months] ?? null;
        $terms = $option === null ? null : ($pricing[$option] ?? null);

        if (! is_array($terms) || ! isset($terms['total'], $terms['monthly'])) {
            throw ValidationException::withMessages(['contract_fees' => __('Configurez les tarifs d’aménagement de cette formule avant de signer le contrat.')]);
        }

        $result = ['total' => (string) $terms['total'], 'monthly' => (string) $terms['monthly']];
        if (isset($terms['cadastral_months_before_end'])) {
            $result['cadastral_months_before_end'] = (int) $terms['cadastral_months_before_end'];
        }

        return $result;
    }

    private function cadastralDueDate(Subscription $subscription, ?int $configuredLead): CarbonImmutable
    {
        if ($subscription->duration_months === 0) {
            return CarbonImmutable::parse($subscription->subscription_date);
        }

        if ($subscription->expected_end_date === null) {
            throw ValidationException::withMessages(['contract_fees' => __('La souscription doit définir une date de fin pour les échéances cadastrales.')]);
        }

        $monthsBeforeEnd = match ($subscription->duration_months) {
            12 => 3,
            36 => 6,
            60 => 12,
            120 => 24,
            180, 240 => $configuredLead ?? throw ValidationException::withMessages(['contract_fees' => __('Configurez l’échéance cadastrale de cette formule avant de signer le contrat.')]),
            default => throw ValidationException::withMessages(['contract_fees' => __('Cette formule ne définit pas d’échéance cadastrale.')]),
        };

        return CarbonImmutable::parse($subscription->expected_end_date)->subMonthsNoOverflow($monthsBeforeEnd);
    }

    private function createFeeOnce(Subscription $subscription, AncillaryFeeType $type, int $number, CarbonImmutable $dueDate, string $amount): AncillaryFee
    {
        return $subscription->ancillaryFees()->firstOrCreate(
            ['fee_type' => $type->code, 'installment_number' => $number],
            [
                'fee_label' => $type->name,
                'due_date' => $dueDate->toDateString(),
                'amount_due' => $amount,
                'amount_paid' => '0.00',
                'status' => match (true) {
                    $dueDate->lt(CarbonImmutable::today()) => 'overdue',
                    $dueDate->isSameDay(CarbonImmutable::today()) => 'due',
                    default => 'upcoming',
                },
            ],
        );
    }

    private function toCents(string|float|int $amount): int
    {
        $amount = number_format((float) $amount, 2, '.', '');
        [$units, $decimals] = explode('.', $amount);

        return ((int) $units * 100) + (int) $decimals;
    }
}
