@extends('layouts.admin')
@section('title', 'Record Customer Payment')
@section('page_heading', 'Record Customer Payment')
@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('admin.payments.index') }}" class="text-sm font-semibold text-emerald-800 hover:underline">&larr; Customer payments</a>
    <div>
        <h2 class="text-2xl font-bold tracking-tight">Find the customer's savings challenge</h2>
        <p class="mt-1 text-sm text-slate-500">Record a contribution already sent to an EasySaveGH receiving account.</p>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.payments.record.index') }}" class="space-y-2">
            <label for="search" class="block text-sm font-semibold">Customer name, registered phone, email or challenge code</label>
            <div class="flex flex-wrap gap-2">
                <input id="search" name="search" value="{{ $search }}" minlength="2" maxlength="120" required type="search"
                       placeholder="Search customers or challenges" class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                <button class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Search</button>
            </div>
        </form>
    </section>
    @if($challenges !== null)
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h3 class="font-semibold">Eligible savings challenges</h3>
                <p class="mt-1 text-xs text-slate-500">{{ $challenges->total() }} matching challenges</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs text-slate-600">
                        <tr><th scope="col" class="p-4">Customer</th><th scope="col" class="p-4">Challenge</th><th scope="col" class="p-4">Status</th><th scope="col" class="p-4">Action</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($challenges as $challenge)
                            <tr>
                                <td class="p-4"><p class="font-semibold">{{ $challenge->user->name }}</p><p class="text-xs text-slate-500">{{ $challenge->user->phone }}</p><p class="break-all text-xs text-slate-500">{{ $challenge->user->email }}</p></td>
                                <td class="p-4"><p class="font-medium">{{ $challenge->name }}</p><p class="text-xs text-slate-500">{{ $challenge->challenge_code }}</p></td>
                                <td class="p-4">{{ str($challenge->status->value)->replace('_',' ')->title() }}</td>
                                <td class="whitespace-nowrap p-4"><a href="{{ route('admin.payments.record.create', $challenge) }}" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Select challenge</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-8 text-center text-slate-500">No eligible challenges found. Check the search or customer account status.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($challenges->hasPages())<div class="border-t p-4">{{ $challenges->links() }}</div>@endif
        </section>
    @endif
</div>
@endsection
