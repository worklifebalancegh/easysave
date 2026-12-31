<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\StaffManagementService;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class StaffController extends Controller
{
    public function home(Request $request)
    {
        abort_unless(StaffAccess::isStaff($request->user()), 403);
        return response()->view('admin.staff.home', ['links' => StaffAccess::links($request->user())])
            ->header('Cache-Control','private, no-store');
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['search' => ['nullable','string','max:120']]);
        $names = array_merge(['admin','staff','admin manager','admin editor'],array_keys(config('staff.roles')));
        $staff = User::query()->whereHas('roles',fn ($q) => $q->whereIn('name',$names))
            ->whereDoesntHave('roles',fn ($q) => $q->where('name','customer'))
            ->with(['roles','permissions'])
            ->when($filters['search'] ?? null,fn ($q,$search) => $q->where(fn ($x) =>
                $x->where('name','like','%'.$search.'%')->orWhere('email','like','%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        return response()->view('admin.staff.index',compact('staff','filters'))->header('Cache-Control','private, no-store');
    }

    public function create(StaffManagementService $service)
    {
        return $this->form($service);
    }

    public function edit(User $staff, StaffManagementService $service)
    {
        abort_unless($service->manageAllowed($staff),403);
        return $this->form($service,$staff);
    }

    private function form(StaffManagementService $service, ?User $staff = null)
    {
        $roles = $service->roles()->filter(fn ($role) => $service->roleSafe($role));
        return response()->view('admin.staff.form', [
            'staff' => $staff,'roles' => $roles,'extras' => config('staff.extra_permissions'),
        ])->header('Cache-Control','private, no-store');
    }

    public function store(Request $request, StaffManagementService $service)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required','string','max:150'],
            'email' => ['required','email','max:255',Rule::unique('users','email')],
            'phone' => ['required','string','regex:/^[0-9]{10}$/',Rule::unique('users','phone')],
            ...$this->rules(),
        ]);
        $staff = $service->create($request->user(),$data);
        $sent = $service->invite($request->user(),$staff);
        return redirect()->route('admin.staff.edit',$staff)->with($sent ? 'success' : 'error',
            $sent ? 'Staff account created. Password setup email sent.' : 'Staff account created, but email was not confirmed sent. Use Send password setup link to retry.');
    }

    public function update(Request $request, User $staff, StaffManagementService $service)
    {
        $service->update($request->user(),$staff,$request->validate($this->rules()));
        return back()->with('success','Staff access updated. The staff member must sign in again.');
    }

    public function status(Request $request, User $staff, StaffManagementService $service)
    {
        $request->validate(['active' => ['required','boolean']]);
        $service->setActive($request->user(),$staff,$request->boolean('active'));
        return back()->with('success','Staff login access updated.');
    }

    public function invite(Request $request, User $staff, StaffManagementService $service)
    {
        $sent = $service->invite($request->user(),$staff);
        return back()->with($sent ? 'success' : 'error',$sent ? 'Password setup link sent.' : 'Email not confirmed sent. Check mail configuration and retry after the reset throttle period.');
    }

    private function rules(): array
    {
        return [
            'role' => ['required','string',Rule::in(array_keys(config('staff.roles')))],
            'permissions' => ['nullable','array','max:20'],
            'permissions.*' => ['string','distinct',Rule::in(config('staff.extra_permissions'))],
        ];
    }
}
