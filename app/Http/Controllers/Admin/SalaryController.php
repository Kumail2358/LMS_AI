<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** What each member of staff earns, and the rules for deductions. */
class SalaryController extends Controller
{
    private const ITEM_ROWS = 6;

    public function index()
    {
        return view('payroll.salaries', [
            'staff'    => $staff = User::forStaff(Auth::user())->staff()->where('is_active', true)->with('role', 'campus')->orderBy('name')->get(),
            'salaries' => Salary::whereIn('user_id', $staff->modelKeys())->get()->keyBy('user_id'),
            'school'   => Auth::user()->institution,
        ]);
    }

    public function edit(User $user)
    {
        $this->authorizePerson($user);

        return view('payroll.salary', [
            'person' => $user,
            'salary' => Salary::firstOrNew(['user_id' => $user->id]),
            'rows'   => self::ITEM_ROWS,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->authorizePerson($user);
        $data = $request->validate([
            'basic'          => 'required|numeric|min:1|max:99999999',
            'starts_on'      => 'nullable|date',
            'ends_on'        => 'nullable|date|after_or_equal:starts_on',
            'account'        => 'nullable|string|max:100',
            'items'          => 'nullable|array|max:' . self::ITEM_ROWS,
            'items.*.name'   => 'nullable|required_with:items.*.amount|string|max:50',
            'items.*.kind'   => ['nullable', 'required_with:items.*.amount', Rule::in(array_keys(Salary::KINDS))],
            'items.*.amount' => 'nullable|required_with:items.*.name|numeric|min:1|max:99999999',
        ], [
            'items.*.name.required_with'   => 'Give every amount a name.',
            'items.*.amount.required_with' => 'Give every allowance and deduction an amount.',
        ]);

        $data['items'] = collect($data['items'] ?? [])->whereNotNull('amount')
            ->map(fn (array $item) => ['name' => $item['name'], 'kind' => $item['kind'], 'amount' => round((float) $item['amount'], 2)])->values()->all();
        Salary::updateOrCreate(['user_id' => $user->id], $data);

        return redirect()->route('admin.salaries')->with('success', "Salary saved for {$user->name}. It is used the next time a month is prepared.");
    }

    public function destroy(User $user)
    {
        $this->authorizePerson($user);
        Salary::where('user_id', $user->id)->delete();

        return redirect()->route('admin.salaries')->with('success', "{$user->name} is no longer on the payroll. Final payslips are kept.");
    }

    public function updateRules(Request $request)
    {
        // The rules are for the whole school, so they are not for someone who sees one campus.
        abort_if(Auth::user()->campus_id, 403);
        Auth::user()->institution->update($request->validate([
            'payroll_days'          => 'required|integer|min:20|max:31',
            'payroll_lates_per_day' => 'required|integer|min:0|max:31',
        ]));

        return back()->with('success', 'Deduction rules saved. Prepare the month again to use them.');
    }

    /** Nobody sets their own salary, except an admin. */
    private function authorizePerson(User $user): void
    {
        abort_unless(User::forStaff(Auth::user())->staff()->whereKey($user->id)->exists() && (Auth::user()->isAdmin() || !$user->is(Auth::user())), 403);
    }
}
