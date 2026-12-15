<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerProblemReportedNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ProblemReportController extends Controller
{
    public function create(Request $request): View
    {
        $this->customer($request);

        return view('portal.problem-reports.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
        ], [], [
            'subject' => __('portal.problem_report.subject'),
            'description' => __('portal.problem_report.description'),
        ]);

        $administrators = User::query()->where('status', 'active')
            ->whereHas('roles', fn ($roles) => $roles->whereIn('name', ['admin', 'super_admin']))->get();

        if ($administrators->isEmpty()) {
            throw ValidationException::withMessages(['description' => __('portal.problem_report.unavailable')]);
        }

        DB::transaction(fn () => Notification::send($administrators, new CustomerProblemReportedNotification(
            $customer,
            $validated['subject'],
            $validated['description'],
        )));

        return redirect()->route('portal.problem-reports.create')->with('status', __('portal.problem_report.sent'));
    }

    private function customer(Request $request): Customer
    {
        abort_unless($request->user()->hasRole('customer'), 403);

        return $request->user()->customer()->firstOrFail();
    }
}
