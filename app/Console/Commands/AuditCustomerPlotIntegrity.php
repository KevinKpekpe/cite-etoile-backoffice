<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\AuditService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('integrity:audit-customer-plots {--repair-plot= : Identifiant de la parcelle à corriger} {--strict : Retourner un échec si une incohérence est détectée}')]
#[Description('Détecte les incohérences entre clients, parcelles et souscriptions')]
class AuditCustomerPlotIntegrity extends Command
{
    public function handle(AuditService $audit): int
    {
        $target = $this->option('repair-plot');
        $strict = $this->option('strict');
        if ($target !== null) {
            if ($strict) {
                $this->error('Le mode strict est réservé à l’audit en lecture seule.');

                return self::INVALID;
            }

            $plotId = filter_var($target, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($plotId === false) {
                $this->error('Indiquez un identifiant de parcelle valide.');

                return self::INVALID;
            }

            return $this->repairPlot($plotId, $audit);
        }

        $this->info('Audit en lecture seule.');
        $issues = 0;

        foreach (Plot::withTrashed()->whereHas('blockingSubscriptions')->with('blockingSubscriptions')->lazyById() as $plot) {
            foreach ($plot->blockingSubscriptions as $subscription) {
                $compatible = $subscription->commercial_status === 'pending' ? ['reserved', 'subscribed'] : ['subscribed'];
                if ($plot->trashed() || ! in_array($plot->commercial_status, $compatible, true)) {
                    $issues++;
                    $this->warn("Parcelle #{$plot->id} ({$plot->commercial_status}) incompatible avec la souscription #{$subscription->id} ({$subscription->commercial_status}).");
                }
            }
        }

        foreach (Customer::onlyTrashed()->whereHas('subscriptions', fn ($query) => $query->whereIn('commercial_status', Subscription::BLOCKING_STATUSES))->lazyById() as $customer) {
            $issues++;
            $this->warn("Client #{$customer->id} en corbeille avec une souscription bloquante.");
        }

        foreach (Customer::onlyTrashed()->whereNotNull('user_id')->lazyById() as $customer) {
            $this->line("Client #{$customer->id} en corbeille lié au compte #{$customer->user_id}.");
        }

        $this->info("Incohérences à vérifier : {$issues}.");

        return $strict && $issues > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function repairPlot(int $plotId, AuditService $audit): int
    {
        $newStatus = DB::transaction(function () use ($plotId, $audit): ?string {
            $plot = Plot::query()->lockForUpdate()->find($plotId);
            if ($plot === null || $plot->commercial_status !== 'available') {
                return null;
            }

            $subscription = $plot->blockingSubscriptions()->first();
            if ($subscription === null) {
                return null;
            }

            $newStatus = $subscription->commercial_status === 'pending' ? 'reserved' : 'subscribed';
            $plot->update(['commercial_status' => $newStatus]);
            $audit->record(null, 'plot.integrity_repaired', $plot, ['commercial_status' => 'available'], [
                'commercial_status' => $newStatus,
                'subscription_id' => $subscription->id,
            ]);

            return $newStatus;
        });

        if ($newStatus === null) {
            $this->error("Parcelle #{$plotId} absente ou non admissible à la correction.");

            return self::FAILURE;
        }

        $this->info("Parcelle #{$plotId} corrigée : {$newStatus}.");

        return self::SUCCESS;
    }
}
