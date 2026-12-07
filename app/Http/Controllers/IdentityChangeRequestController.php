<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\IdentityChangeRequest;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdentityChangeRequestController extends Controller
{
    public function update(Request $request, Customer $customer, int $identityChangeRequest, AuditService $audit): RedirectResponse
    {
        $values = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $customer, $identityChangeRequest, $audit, $values): void {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $change = $customer->identityChangeRequests()->lockForUpdate()->findOrFail($identityChangeRequest);
            abort_if($change->requested_by === $request->user()->id || $customer->user_id === $request->user()->id, 403);
            abort_unless($change->status === 'pending', 409);
            if ($values['decision'] === 'approved') {
                if ($customer->only(IdentityChangeRequest::FIELDS) != $change->original_values) {
                    throw ValidationException::withMessages(['decision' => __('identity_changes.stale')]);
                }
                $customer->update($change->proposed_values);
                $customer->user()->update($customer->only(['first_name', 'last_name']));
                $audit->record($request->user(), 'customer.identity_updated', $customer, $change->original_values, $change->proposed_values, $request);
            }
            $change->update([
                'status' => $values['decision'], 'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(), 'review_note' => $values['review_note'] ?? null,
            ]);
            $audit->record($request->user(), 'identity_change.'.$values['decision'], $change, ['status' => 'pending'], $change->only(['status', 'reviewed_by', 'reviewed_at', 'review_note']), $request);
        });

        return back()->with('status', __('identity_changes.reviewed'));
    }
}
