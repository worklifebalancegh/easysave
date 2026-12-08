
@extends('layouts.admin')

@section('title', 'Savings Agreements')
@section('page_heading', 'Savings Agreements')

@section('content')

<div class="space-y-6">

    <div class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">{{ $product->name }}</h2>
        <p class="mt-2 text-sm text-slate-500">
            Manage the legal terms presented to customers.
        </p>
    </div>

    <form
        method="POST"
        action="{{ route('admin.savings-agreements.store', $product) }}"
        class="space-y-5 rounded-2xl border bg-white p-6"
    >
        @csrf

        <h3 class="text-lg font-bold">Create Draft Agreement</h3>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Agreement Title
            </label>

            <input
                name="title"
                value="{{ old('title') }}"
                required
                class="w-full rounded-xl border border-slate-300 p-3"
            >
        </div>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Agreement Content
            </label>

            <textarea
                name="content"
                rows="12"
                required
                class="w-full rounded-xl border border-slate-300 p-3"
            >{{ old('content') }}</textarea>
        </div>

        @if($errors->any())
            <p class="text-sm text-red-600">{{ $errors->first() }}</p>
        @endif

        <button
            type="submit"
            class="rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white"
        >
            Save Draft Agreement
        </button>
    </form>

    <section class="rounded-2xl border bg-white p-6">
        <h3 class="text-lg font-bold">Agreement Versions</h3>

        <div class="mt-5 space-y-4">
            @forelse($agreements as $agreement)
                <div class="rounded-xl border border-slate-200 p-4">

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-semibold">
                                Version {{ $agreement->version }} —
                                {{ $agreement->title }}
                            </p>

                            <p class="mt-1 text-sm capitalize text-slate-500">
                                {{ $agreement->status }}
                            </p>
                        </div>

                        @if($agreement->status === 'draft')
                            <form
                                method="POST"
                                action="{{ route('admin.savings-agreements.publish', [$product, $agreement]) }}"
                                onsubmit="return confirm('Publish this agreement version?')"
                            >
                                @csrf
                                @method('PATCH')

                                <button
                                    class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white"
                                >
                                    Publish
                                </button>
                            </form>
                        @endif
                    </div>

                    <details class="mt-4">
                        <summary class="cursor-pointer text-sm font-semibold text-emerald-700">
                            View Agreement Content
                        </summary>

                        <div class="mt-3 whitespace-pre-wrap rounded-lg bg-slate-50 p-4 text-sm">{{ $agreement->content }}</div>
                    </details>

                </div>
            @empty
                <p class="text-sm text-slate-500">
                    No agreement versions have been created.
                </p>
            @endforelse
        </div>
    </section>

</div>

@endsection
