<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreIdentityChangeRequest;
use App\Models\IdentityChangeRequest;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdentityChangeRequestController extends Controller
{
    public function store(StoreIdentityChangeRequest $request, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $customer = $request->user()->customer()->lockForUpdate()->firstOrFail();
            if ($customer->identityChangeRequests()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['reason' => __('identity_changes.already_pending')]);
            }
            $original = $customer->only(IdentityChangeRequest::FIELDS);
            $proposed = array_replace($original, $request->safe()->only(IdentityChangeRequest::FIELDS));
            if ($original === $proposed) {
                throw ValidationException::withMessages(['reason' => __('identity_changes.no_changes')]);
            }
            $change = $customer->identityChangeRequests()->create([
                'requested_by' => $request->user()->id,
                'original_values' => $original, 'proposed_values' => $proposed,
                'reason' => $request->validated('reason'), 'status' => 'pending',
            ]);
            $audit->record($request->user(), 'identity_change.requested', $change, $original, $proposed, $request);
        });

        return redirect()->route('portal.profile.edit')->with('status', __('identity_changes.submitted'));
    }
}
