
@extends('layouts.customer')

@section('title', 'New Support Request')
@section('page_heading', 'New Support Request')

@section('dashboard-content')

<div class="mx-auto max-w-3xl space-y-5">

    <a href="{{ route('customer.support.index') }}"
       class="text-sm font-semibold text-emerald-700">
        &larr; Help Centre
    </a>

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST"
          enctype="multipart/form-data"
          action="{{ route('customer.support.store') }}"
          class="space-y-5 rounded-2xl border bg-white p-6">

        @csrf

        <h2 class="text-xl font-bold">
            Tell us how we can help
        </h2>

        @if($challenge || $payment)

            <div class="rounded-xl bg-emerald-50 p-4 text-sm">

                <p class="font-semibold">Related transaction</p>

                @if($challenge)

                    <p>Savings challenge #{{ $challenge->id }}</p>

                    <input type="hidden"
                           name="savings_challenge_id"
                           value="{{ $challenge->id }}">

                @endif

                @if($payment)

                    <p>Payment #{{ $payment->id }}</p>

                    <input type="hidden"
                           name="payment_id"
                           value="{{ $payment->id }}">

                @endif

            </div>

        @endif

        <div>

            <label for="category" class="mb-2 block text-sm font-bold">
                Category
            </label>

            <select id="category"
                    name="category"
                    required
                    class="w-full rounded-xl border-slate-300">

                @foreach(config('support.categories') as $key => $label)

                    <option value="{{ $key }}"
                        @selected(old(
                            'category',
                            $payment ? 'payment' : request('category', 'general')
                        ) === $key)>

                        {{ $label }}

                    </option>

                @endforeach

            </select>

        </div>

        <div>

            <label for="subject" class="mb-2 block text-sm font-bold">
                Subject
            </label>

            <input id="subject"
                   name="subject"
                   value="{{ old('subject') }}"
                   maxlength="180"
                   minlength="5"
                   required
                   class="w-full rounded-xl border-slate-300"
                   placeholder="Brief description of the issue">

        </div>

        <div>

            <label for="message" class="mb-2 block text-sm font-bold">
                Describe your issue
            </label>

            <textarea id="message"
                      name="message"
                      rows="6"
                      minlength="10"
                      maxlength="5000"
                      required
                      class="w-full rounded-xl border-slate-300">{{ old('message') }}</textarea>

        </div>

        <div>

            <label for="attachments" class="mb-2 block text-sm font-bold">
                Supporting Evidence (Optional)
            </label>

            <input type="file"
                   id="attachments"
                   name="attachments[]"
                   multiple
                   accept="image/jpeg,image/png"
                   class="block w-full text-sm">

            <p class="mt-2 text-xs text-slate-500">
                Maximum 3 images, 5 MB per image.
                JPEG and PNG only.
            </p>

        </div>

        <div class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">

            Do not include passwords, Mobile Money PINs,
            verification codes or unnecessary identity documents.

        </div>

        <button type="submit"
                class="w-full rounded-xl bg-emerald-600
                       px-5 py-3 font-semibold text-white">

            Submit Support Request

        </button>

    </form>

</div>

@endsection
