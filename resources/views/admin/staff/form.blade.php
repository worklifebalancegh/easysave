@extends('layouts.admin')
@section('title', $staff ? 'Manage staff access' : 'Create staff account')
@section('page_heading', $staff ? 'Manage staff access' : 'Create staff account')
@section('content')
@php
    $selectedRole = old('role', $staff?->getRoleNames()->first(fn ($name) => $name !== 'staff') ?? '');
    $selectedExtras = old('role') !== null ? old('permissions', []) : ($staff?->getDirectPermissions()->pluck('name')->all() ?? []);
    $roleLabels = [
        'sms_reminder_officer' => 'SMS reminder officer',
        'customer_onboarding_officer' => 'Customer onboarding officer',
        'customer_service_officer' => 'Customer service officer',
        'savings_officer' => 'Savings officer',
        'payment_recording_officer' => 'Payment recording officer',
        'payment_review_officer' => 'Payment review officer',
        'operations_viewer' => 'Operations viewer',
        'support_officer' => 'Support officer',
        'support_manager' => 'Support manager',
        'payout_review_officer' => 'Payout review officer',
        'payout_approval_officer' => 'Payout approval officer',
        'payout_manager' => 'Payout manager',
        'payout_processing_officer' => 'Payout processing officer',
        'payout_settlement_officer' => 'Payout settlement officer',
    ];
    $roleGroups = $roles->groupBy(fn ($role) => match (true) {
        str_starts_with($role->name, 'payout_') => 'Payout operations',
        str_starts_with($role->name, 'support_') => 'Customer support',
        in_array($role->name, ['Finance Recorder', 'Finance Verifier', 'Reconciliation Officer', 'Finance Approver'], true) => 'Finance',
        default => 'Customer & savings operations',
    });
    $extraGroups = collect($extras)->groupBy(fn ($permission) => match (true) {
        str_starts_with($permission, 'finance.') => 'Finance',
        str_starts_with($permission, 'customers.') => 'Customers',
        str_starts_with($permission, 'admin.') => 'Dashboard',
        default => 'Savings & payments',
    });
    $extraLabels = [
        'admin.dashboard.view' => 'View management dashboard',
        'customers.view' => 'View customers',
        'customers.history.view' => 'View customer history',
        'savings-challenges.view' => 'View savings challenges',
        'payments.view' => 'View customer payments',
        'finance.dashboard.view' => 'View finance dashboard',
        'finance.ledger.view' => 'View ledger',
        'finance.customer-balances.view' => 'View customer balances',
        'finance.reconciliation.view' => 'View financial reconciliation',
    ];
@endphp
<div class="space-y-5">
    <a href="{{ route('admin.staff.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-emerald-800 hover:underline">&larr; Staff directory</a>
    <div>
        <h2 class="text-2xl font-bold tracking-tight">{{ $staff ? $staff->name : 'New staff member' }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $staff ? $staff->email : 'Enter the staff details, then choose the appropriate access.' }}</p>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-semibold">Please review the following:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_300px]">
        <form method="POST" action="{{ $staff ? route('admin.staff.update', $staff) : route('admin.staff.store') }}"
              x-data="{ selectedRole: @js($selectedRole) }" class="min-w-0 space-y-5">
            @csrf
            @if($staff)
                @method('PATCH')
            @endif

            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h3 class="font-semibold">Staff details</h3>
                </div>
                <div class="p-5">
                    @if($staff)
                        <dl class="grid gap-4 sm:grid-cols-2">
                            <div><dt class="text-xs font-medium text-slate-500">Full name</dt><dd class="mt-1 text-sm font-medium">{{ $staff->name }}</dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Work email</dt><dd class="mt-1 break-all text-sm font-medium">{{ $staff->email }}</dd></div>
                            <div><dt class="text-xs font-medium text-slate-500">Phone</dt><dd class="mt-1 text-sm font-medium">{{ $staff->phone ?? 'Not recorded' }}</dd></div>
                        </dl>
                        @if(!$staff->staff_access_version)
                            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Saving adopts this legacy account into managed staff. Its existing roles and direct permissions will be replaced by your selection.</p>
                        @endif
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="block text-sm font-medium">Full name
                                <input name="name" required maxlength="150" autocomplete="name" value="{{ old('name') }}" class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                            </label>
                            <label class="block text-sm font-medium">Work email
                                <input name="email" type="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}" class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                            </label>
                            <label class="block text-sm font-medium">Phone (10 digits)
                                <input name="phone" type="tel" required pattern="[0-9]{10}" maxlength="10" inputmode="numeric" autocomplete="tel-national" value="{{ old('phone') }}" class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                            </label>
                        </div>
                    @endif
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h3 class="font-semibold">Operational role</h3>
                    <p class="mt-1 text-sm text-slate-500">Assign one role. Financial review, approval, processing and settlement remain separate.</p>
                </div>
                <div class="space-y-4 p-5">
                    @if($roles->isEmpty())
                        <p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-800">No permitted roles are configured. Run StaffPermissionSeeder and review role grants.</p>
                    @else
                        <label for="staff-role" class="block text-sm font-medium">Role</label>
                        <select id="staff-role" name="role" x-model="selectedRole" required class="block w-full rounded-lg border-slate-300 bg-white text-sm focus:border-emerald-600 focus:ring-emerald-600">
                            <option value="" @selected(!$roles->contains('name', $selectedRole)) disabled>Select an operational role</option>
                            @foreach($roleGroups as $group => $groupRoles)
                                <optgroup label="{{ $group }}">
                                    @foreach($groupRoles as $role)
                                        <option value="{{ $role->name }}" @selected($selectedRole === $role->name)>{{ $roleLabels[$role->name] ?? $role->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div x-cloak x-show="selectedRole === ''" class="rounded-lg bg-slate-50 p-3 text-sm text-slate-500">Choose a role to see its included permissions.</div>
                        @foreach($roles as $role)
                            <div x-cloak x-show="selectedRole === @js($role->name)" class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                                <h4 class="text-sm font-semibold">Included permissions ({{ $role->permissions->count() }})</h4>
                                <ul class="mt-3 grid gap-x-4 gap-y-2 sm:grid-cols-2">
                                    @forelse($role->permissions->sortBy('name') as $permission)
                                        <li class="flex min-w-0 gap-2 text-xs text-slate-700">
                                            <span aria-hidden="true" class="shrink-0 font-bold text-emerald-700">✓</span>
                                            <span class="break-all">{{ $permission->name }}</span>
                                        </li>
                                    @empty
                                        <li class="text-xs text-slate-500">No included permissions.</li>
                                    @endforelse
                                </ul>
                            </div>
                        @endforeach
                        <noscript><p class="text-xs text-slate-500">Enable JavaScript to preview included permissions. The role selector still works without the preview.</p></noscript>
                    @endif
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h3 class="font-semibold">Additional read permissions</h3>
                    <p class="mt-1 text-sm text-slate-500">Optional view-only access beyond the selected role.</p>
                </div>
                <div class="grid gap-x-5 gap-y-5 p-5 sm:grid-cols-2">
                    @foreach($extraGroups as $group => $permissions)
                        <fieldset class="min-w-0">
                            <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $group }}</legend>
                            <div class="space-y-1">
                                @foreach($permissions as $permission)
                                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg px-2 py-2 hover:bg-slate-50">
                                        <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, (array) $selectedExtras, true)) class="mt-0.5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                                        <span class="min-w-0 text-sm text-slate-700">{{ $extraLabels[$permission] ?? $permission }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <a href="{{ route('admin.staff.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Cancel</a>
                <button type="submit" @disabled($roles->isEmpty()) class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">{{ $staff ? 'Save staff access' : 'Create & send password setup link' }}</button>
            </div>
        </form>

        <aside class="space-y-4">
            @if($staff && $staff->staff_access_version)
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-4 py-4"><h3 class="font-semibold">Account access</h3></div>
                    <div class="space-y-4 p-4">
                        <dl class="space-y-3 text-sm">
                            <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Login</dt><dd class="font-semibold {{ $staff->is_active ? 'text-emerald-800' : 'text-red-700' }}">{{ $staff->is_active ? 'Enabled' : 'Disabled' }}</dd></div>
                            <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Email</dt><dd class="font-semibold {{ $staff->hasVerifiedEmail() ? 'text-emerald-800' : 'text-amber-800' }}">{{ $staff->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</dd></div>
                            <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">Last sign-in</dt><dd class="font-medium text-slate-700">{{ $staff->last_login_at?->timezone('Africa/Accra')->format('d M Y, H:i') ?? 'Never' }}</dd></div>
                        </dl>
                        @if($staff->is_active)
                            <form method="POST" action="{{ route('admin.staff.invite', $staff) }}">
                                @csrf
                                <button type="submit" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-semibold hover:bg-slate-50">Send password setup link</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('admin.staff.status', $staff) }}"
                              @submit="if (!window.confirm(@js($staff->is_active ? 'Disable login for this staff member?' : 'Enable login for this staff member?'))) $event.preventDefault()">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="active" value="{{ $staff->is_active ? 0 : 1 }}">
                            <button type="submit" class="w-full rounded-lg border px-3 py-2.5 text-sm font-semibold {{ $staff->is_active ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-emerald-200 text-emerald-800 hover:bg-emerald-50' }}">{{ $staff->is_active ? 'Disable staff login' : 'Enable staff login' }}</button>
                        </form>
                        <p class="text-xs leading-relaxed text-slate-500">Changing roles or login access invalidates managed staff sessions. Existing financial and audit records are retained.</p>
                    </div>
                </section>
            @elseif(!$staff)
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 class="font-semibold">Account activation</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">The staff member receives a secure email link to set their own password and must verify their email before entering the workspace.</p>
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
