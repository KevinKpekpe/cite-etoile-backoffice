<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContractRequest;
use App\Models\AncillaryFeeType;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Subscription;
use App\Services\AncillaryFeeService;
use App\Services\ReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ContractController extends Controller
{
    public function store(StoreContractRequest $request, Subscription $subscription, ReferenceGenerator $references, AncillaryFeeService $fees): RedirectResponse
    {
        $attributes = $request->safe()->only(['signed_at', 'status']);

        if ($request->hasFile('document')) {
            $attributes['document_path'] = $request->file('document')->store("subscriptions/{$subscription->id}/contracts", 'local');
        }

        try {
            $contract = DB::transaction(function () use ($subscription, $attributes, $references, $fees): Contract {
                $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
                $existing = $subscription->contract()->first();
                $hasRecordedFees = $existing?->signed_at !== null
                    && $subscription->ancillaryFees()->whereIn('fee_type', AncillaryFeeType::CONTRACT_CODES)->exists();

                if ($hasRecordedFees) {
                    if (isset($attributes['signed_at']) && ! CarbonImmutable::parse($attributes['signed_at'])->isSameDay($existing->signed_at)) {
                        throw ValidationException::withMessages(['signed_at' => __('La date de signature est figée depuis la génération des frais.')]);
                    }
                    $attributes['signed_at'] = $existing->signed_at;
                }

                $contract = Contract::query()->updateOrCreate(
                    ['subscription_id' => $subscription->id],
                    [...$attributes, 'contract_number' => $existing->contract_number ?? $references->generate(Contract::class, 'contract_number', 'contract', 'CTR')],
                );
                if (! $hasRecordedFees) {
                    $fees->createForSignedContract($contract);
                }

                return $contract;
            });
        } catch (Throwable $exception) {
            if (is_string($attributes['document_path'] ?? null)) {
                Storage::disk('local')->delete($attributes['document_path']);
            }
            throw $exception;
        }
        AuditLog::query()->create(['user_id' => $request->user()->id, 'action' => 'contract.saved', 'entity_type' => Contract::class, 'entity_id' => $contract->id, 'new_values' => ['subscription_id' => $subscription->id, 'status' => $contract->status], 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);

        return back()->with('status', __('Dossier contrat enregistré.'));
    }

    public function download(Request $request, Subscription $subscription, Contract $contract): StreamedResponse
    {
        abort_unless($request->user()?->can('documents.download'), 403);
        abort_unless($contract->subscription_id === $subscription->id && $contract->document_path !== null && Storage::disk('local')->exists($contract->document_path), 404);

        return Storage::disk('local')->download($contract->document_path, $contract->contract_number.'.pdf');
    }
}
