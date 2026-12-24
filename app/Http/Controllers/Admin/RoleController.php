<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The office roles a school makes for itself. Built-in roles cannot be changed. */
class RoleController extends Controller
{
    public function index()
    {
        return view('admin.roles', [
            'roles' => Role::where('institution_id', Auth::user()->institution_id)->withCount('users')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Role::create($this->validated($request) + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Role created. Give it to people on the Users page.');
    }

    public function edit(Role $role)
    {
        $this->ensureSameInstitution($role->institution_id);

        return view('admin.role-edit', compact('role'));
    }

    public function update(Request $request, Role $role)
    {
        $this->ensureSameInstitution($role->institution_id);
        $role->update($this->validated($request, $role));

        return redirect()->route('admin.roles')->with('success', 'Role updated.');
    }

    public function destroy(Role $role)
    {
        $this->ensureSameInstitution($role->institution_id);

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => "Give the people who are {$role->name} another role first."]);
        }

        $role->delete();

        return back()->with('success', 'Role deleted.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        // Built-in names are refused too, so a list of roles is never ambiguous.
        $nameTaken = Rule::unique('roles')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', Auth::user()->institution_id)))
            ->ignore($role);

        $data = $request->validate([
            'name'          => ['required', 'string', 'max:100', $nameTaken],
            'permissions'   => 'required|array',
            'permissions.*' => Rule::in(array_keys(Role::PERMISSIONS)),
        ], [
            'permissions.required' => 'Choose at least one permission.',
        ]);

        return ['name' => $data['name'], 'permissions' => Role::withRequired($data['permissions'])];
    }
}
