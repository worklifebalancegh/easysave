
@extends('layouts.admin')

@section('title', 'Savings Products')
@section('page_heading', 'Savings Products')

@section('content')

<div class="rounded-2xl border border-slate-200 bg-white p-6">
    <h2 class="text-xl font-bold">Savings Product Catalogue</h2>
    <p class="mt-2 text-sm text-slate-500">
        Manage the availability of EasySaveGH savings products.
    </p>
</div>

<div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
    <table class="min-w-full text-left text-sm">
        <thead class="bg-slate-50 text-slate-500">
            <tr>
                <th class="px-5 py-4">Product</th>
                <th class="px-5 py-4">Schedule</th>
                <th class="px-5 py-4">Rule</th>
                <th class="px-5 py-4">Challenges</th>
                <th class="px-5 py-4">Status</th>
                <th class="px-5 py-4">Enrollment availability</th>
                <th class="px-5 py-4">Actions</th>
            </tr>
        </thead>

        <tbody class="divide-y divide-slate-100">
            @forelse($products as $product)
                <tr>
                    <td class="px-5 py-4">
                        <p class="font-semibold">{{ $product->name }}</p>
                        <p class="text-xs text-slate-500">{{ $product->code }}</p>
                    </td>

                    <td class="px-5 py-4">
                        {{ $product->periods }}
                        {{ ucfirst($product->frequency) }} periods
                    </td>

                    <td class="px-5 py-4 capitalize">
                        {{ $product->amount_rule }}
                    </td>

                    <td class="px-5 py-4">
                        {{ $product->challenges_count }}
                    </td>

                    <td class="px-5 py-4 capitalize">
                        {{ $product->status }}
                    </td>

                    <td class="px-5 py-4">
                        @if($product->status !== 'active')
                            <span class="text-slate-500">Unavailable — {{ $product->status }}</span>
                        @elseif(!$product->published_agreement_exists)
                            <span class="font-semibold text-amber-700">Unavailable — publish an agreement</span>
                        @else
                            <span class="font-semibold text-emerald-700">Available</span>
                        @endif
                    </td>

                    <td class="px-5 py-4">
                        <div class="flex flex-wrap gap-3">
                            <a
                                href="{{ route('admin.savings-products.edit', $product) }}"
                                class="font-semibold text-emerald-700"
                            >
                                Configure
                            </a>

                            @can('savings-agreements.manage')
                                <a href="{{ route('admin.savings-agreements.index', $product) }}" class="font-semibold text-emerald-700">
                                    Manage Agreements
                                </a>
                            @endcan
                            @can('savings-challenges.view')
                                <a href="{{ route('admin.savings-challenges.index', ['product_id' => $product->id]) }}" class="font-semibold text-emerald-700">
                                    View Challenges
                                </a>
                            @endcan

                            @if($product->status === 'draft')
                                <form method="POST"
                                      action="{{ route('admin.savings-products.status', $product) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="active">
                                    <button class="font-semibold text-blue-700">
                                        Activate
                                    </button>
                                </form>
                            @elseif($product->status === 'active')
                                <form method="POST"
                                      action="{{ route('admin.savings-products.status', $product) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="paused">
                                    <button class="font-semibold text-amber-700">
                                        Pause
                                    </button>
                                </form>
                            @elseif($product->status === 'paused')
                                <form method="POST"
                                      action="{{ route('admin.savings-products.status', $product) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="active">
                                    <button class="font-semibold text-emerald-700">
                                        Resume
                                    </button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-8 text-center text-slate-500">No savings products found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

{{ $products->links() }}

@endsection
