
@extends('layouts.admin')

@section('title', 'Configure Savings Product')
@section('page_heading', 'Configure Savings Product')

@section('content')

<div class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-6">
    <h2 class="text-xl font-bold">{{ $product->name }}</h2>

    <p class="mt-2 text-sm text-slate-500">
        {{ $product->code }} ·
        {{ $product->periods }} {{ $product->frequency }} periods ·
        {{ $product->amount_rule }}
    </p>

    @if($product->challenges()->exists())
        <p class="mt-5 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">
            This product has customer challenges. Its financial terms
            are locked and require a new product version to change.
        </p>
    @else
        <form
            method="POST"
            action="{{ route('admin.savings-products.update', $product) }}"
            class="mt-6 space-y-5"
        >
            @csrf
            @method('PUT')

            <div>
                <label class="mb-2 block text-sm font-semibold">Product Name</label>
                <input
                    name="name"
                    value="{{ old('name', $product->name) }}"
                    required
                    class="w-full rounded-xl border border-slate-300 p-3"
                >
            </div>

            <div>
                <label class="mb-2 block text-sm font-semibold">Description</label>
                <textarea
                    name="description"
                    rows="4"
                    class="w-full rounded-xl border border-slate-300 p-3"
                >{{ old('description', $product->description) }}</textarea>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-2 block text-sm font-semibold">
                        Minimum Amount (GHS)
                    </label>
                    <input
                        type="number"
                        name="minimum_amount"
                        min="0.01"
                        step="0.01"
                        value="{{ old('minimum_amount', $product->minimum_amount) }}"
                        required
                        class="w-full rounded-xl border border-slate-300 p-3"
                    >
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold">
                        Maximum Amount (GHS)
                    </label>
                    <input
                        type="number"
                        name="maximum_amount"
                        min="0.01"
                        step="0.01"
                        value="{{ old('maximum_amount', $product->maximum_amount) }}"
                        class="w-full rounded-xl border border-slate-300 p-3"
                    >
                </div>
            </div>

            @if($errors->any())
                <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            <button
                type="submit"
                class="rounded-xl bg-emerald-600 px-6 py-3 font-semibold text-white"
            >
                Save Product
            </button>
        </form>
    @endif
</div>

@endsection
