@extends('layouts.admin')
@section('title', 'Staff & Permissions')
@section('page_heading', 'Staff & Permissions')
@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold tracking-tight">Staff directory</h2>
            <p class="mt-1 text-sm text-slate-500">Create staff accounts and manage roles, permissions and login access.</p>
        </div>
        <a href="{{ route('admin.staff.create') }}" class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">
            <span aria-hidden="true" class="text-lg leading-none">+</span> Create staff account
        </a>
    </div>

    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-4 sm:px-5">
            <div>
                <h3 class="text-sm font-semibold">Staff accounts</h3>
                <p class="mt-0.5 text-xs text-slate-500">{{ $staff->total() }} {{ $staff->total() === 1 ? 'account' : 'accounts' }}{{ !empty($filters['search']) ? ' matching your search' : '' }}</p>
            </div>
            <form method="GET" action="{{ route('admin.staff.index') }}" class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search name or email" aria-label="Search staff" maxlength="120"
                       class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600 sm:w-60">
                <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50">Search</button>
                @if(!empty($filters['search']))
                    <a href="{{ route('admin.staff.index') }}" class="rounded-lg px-2 py-2 text-sm font-medium text-slate-600 hover:text-emerald-700">Clear</a>
                @endif
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                    <tr>
                        <th scope="col" class="px-5 py-3">Staff member</th>
                        <th scope="col" class="px-4 py-3">Operational role</th>
                        <th scope="col" class="px-4 py-3">Login access</th>
                        <th scope="col" class="whitespace-nowrap px-4 py-3">Last sign-in (GMT)</th>
                        <th scope="col" class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($staff as $member)
                        @php
                            $rolesText = $member->getRoleNames()->reject(fn ($name) => $name === 'staff')->map(fn ($name) => str($name)->replace('_', ' ')->title())->implode(', ');
                            $loginLabel = !$member->is_active ? 'Disabled' : (!$member->hasVerifiedEmail() ? 'Email verification pending' : ($member->must_change_password ? 'Password reset required' : 'Enabled'));
                            $loginColor = !$member->is_active ? 'bg-red-50 text-red-700' : ($loginLabel === 'Enabled' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900');
                        @endphp
                        <tr class="align-top hover:bg-slate-50/60">
                            <td class="px-5 py-4">
                                <p class="font-semibold text-slate-900">{{ $member->name }}</p>
                                <p class="mt-0.5 break-all text-xs text-slate-500">{{ $member->email }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <p class="font-medium text-slate-700">{{ $rolesText ?: 'No operational role' }}</p>
                                @if($member->hasRole('admin'))
                                    <p class="mt-1 text-xs text-amber-800">Full-access administrator</p>
                                @elseif(!$member->staff_access_version)
                                    <p class="mt-1 text-xs text-slate-500">Legacy staff account</p>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-block rounded-md px-2 py-1 text-xs font-medium {{ $loginColor }}">{{ $loginLabel }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-xs text-slate-600">{{ $member->last_login_at?->timezone('Africa/Accra')->format('d M Y, H:i') ?? 'Never' }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                @if(app(\App\Services\Admin\StaffManagementService::class)->manageAllowed($member))
                                    <a href="{{ route('admin.staff.edit', $member) }}" class="inline-block rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:border-emerald-400 hover:bg-emerald-50">Manage access</a>
                                @else
                                    <span class="text-xs text-slate-500">Protected</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-12 text-center text-sm text-slate-500">No staff accounts match your search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($staff->hasPages())
            <div class="border-t border-slate-200 px-5 py-4">{{ $staff->links() }}</div>
        @endif
    </section>
</div>
@endsection
