<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $subscriptions = $request->user()->customer()->firstOrFail()->subscriptions()
            ->with([
                'plot' => fn ($plot) => $plot->withTrashed(),
                'plot.avenue.neighborhood',
                'paymentPlan' => fn ($plan) => $plan->withTrashed(),
            ])->latest()->paginate(15);

        return view('portal.subscriptions.index', compact('subscriptions'));
    }

    public function show(Request $request, int $subscription): View
    {
        $subscription = $request->user()->customer()->firstOrFail()->subscriptions()
            ->with([
                'plot' => fn ($plot) => $plot->withTrashed(),
                'plot.avenue.neighborhood',
                'paymentPlan' => fn ($plan) => $plan->withTrashed(),
                'installments',
                'contract',
            ])->findOrFail($subscription);

        return view('portal.subscriptions.show', compact('subscription'));
    }

    public function downloadContract(Request $request, int $subscription): StreamedResponse
    {
        $subscription = $request->user()->customer()->firstOrFail()->subscriptions()
            ->with('contract')->findOrFail($subscription);
        $contract = $subscription->contract;

        abort_unless(
            $contract !== null
                && $contract->status === 'signed'
                && $contract->signed_at !== null
                && $contract->document_path !== null
                && Storage::disk('local')->exists($contract->document_path),
            404,
        );

        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'portal.contract.downloaded',
            'entity_type' => $contract::class,
            'entity_id' => $contract->id,
            'new_values' => ['contract_number' => $contract->contract_number],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return Storage::disk('local')->download(
            $contract->document_path,
            $contract->contract_number.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }
}
