
@extends('layouts.admin')

@section('title', 'Financial Exception #' . $exception->id)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">

    <div>
        <a href="{{ route('admin.finance.exceptions.index') }}"
           class="text-sm font-medium text-emerald-700">
            Back to Exceptions
        </a>

        <h1 class="mt-3 text-2xl font-bold">
            Exception #{{ $exception->id }}
        </h1>

        <p class="mt-1 text-sm text-slate-500">
            {{ $exception->exception_code }}
        </p>
    </div>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 p-4 text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-red-700">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="rounded-2xl border bg-white p-6">
        <h2 class="text-lg font-bold">Exception Details</h2>

        <dl class="mt-5 grid gap-5 md:grid-cols-2">
            <div>
                <dt class="text-xs text-slate-500">Status</dt>
                <dd class="mt-1 font-semibold capitalize">
                    {{ str_replace('_', ' ', $exception->status) }}
                </dd>
            </div>

            <div>
                <dt class="text-xs text-slate-500">Severity</dt>
                <dd class="mt-1 font-semibold uppercase">
                    {{ $exception->severity }}
                </dd>
            </div>

            <div>
                <dt class="text-xs text-slate-500">Reference</dt>
                <dd class="mt-1 font-mono text-sm">
                    {{ $exception->reference_type }}
                    #{{ $exception->reference_id }}
                </dd>
            </div>

            <div>
                <dt class="text-xs text-slate-500">Reconciliation Date</dt>
                <dd class="mt-1 font-semibold">
                    {{ $exception->run->as_of_date->format('d M Y') }}
                </dd>
            </div>

            <div>
                <dt class="text-xs text-slate-500">Expected Amount</dt>
                <dd class="mt-1 font-semibold">
                    {{ $exception->expected_amount === null
                        ? 'Not applicable'
                        : 'GHS ' . number_format(
                            (float) $exception->expected_amount, 2
                        ) }}
                </dd>
            </div>

            <div>
                <dt class="text-xs text-slate-500">Actual Amount</dt>
                <dd class="mt-1 font-semibold">
                    {{ $exception->actual_amount === null
                        ? 'Not applicable'
                        : 'GHS ' . number_format(
                            (float) $exception->actual_amount, 2
                        ) }}
                </dd>
            </div>
        </dl>

        <div class="mt-5 border-t pt-5">
            <h3 class="font-semibold">Description</h3>
            <p class="mt-2 whitespace-pre-line text-sm text-slate-600">
                {{ $exception->description }}
            </p>
        </div>
    </div>


    @include(
        'admin.finance.exceptions.partials.financial-records'
    )


    @can('finance.exceptions.investigate')
        @if($exception->status === 'open')
            <form method="POST"
                  action="{{ route(
                      'admin.finance.exceptions.investigate',
                      $exception
                  ) }}">
                @csrf
                <button class="rounded-xl bg-emerald-700
                               px-5 py-3 font-semibold text-white">
                    Begin Investigation
                </button>
            </form>
        @endif

        @if($exception->status === 'investigating'
            && (int) $exception->investigated_by === (int) auth()->id())
            <form method="POST"
                  action="{{ route(
                      'admin.finance.exceptions.submit',
                      $exception
                  ) }}"
                  class="space-y-4 rounded-2xl border bg-white p-6">
                @csrf

                <h2 class="text-lg font-bold">
                    Submit Investigation Findings
                </h2>

                <div>
                    <label class="block text-sm font-semibold">
                        Investigation Notes
                    </label>
                    <textarea name="investigation_notes"
                              required minlength="20" maxlength="10000"
                              rows="5"
                              class="mt-2 w-full rounded-xl border p-3">{{ old('investigation_notes') }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold">
                        Evidence and Verification
                    </label>
                    <textarea name="resolution_evidence"
                              required minlength="20" maxlength="10000"
                              rows="5"
                              class="mt-2 w-full rounded-xl border p-3">{{ old('resolution_evidence') }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold">
                        Corrective Journal or Case Reference
                    </label>
                    <input name="corrective_reference"
                           value="{{ old('corrective_reference') }}"
                           maxlength="120"
                           class="mt-2 w-full rounded-xl border p-3">
                </div>

                <button class="rounded-xl bg-emerald-700
                               px-5 py-3 font-semibold text-white">
                    Submit for Approval
                </button>
            </form>
        @endif
    @endcan

    @can('finance.exceptions.resolve')
        @if($exception->status === 'pending_approval'
            && (int) $exception->resolution_requested_by !== (int) auth()->id()
            && (int) $exception->investigated_by !== (int) auth()->id())

            <div class="rounded-2xl border bg-white p-6">
                <h2 class="text-lg font-bold">
                    Independent Resolution Review
                </h2>

                <p class="mt-3 whitespace-pre-line text-sm">
                    {{ $exception->investigation_notes }}
                </p>

                <p class="mt-3 whitespace-pre-line text-sm text-slate-600">
                    {{ $exception->resolution_evidence }}
                </p>

                <form method="POST"
                      action="{{ route(
                          'admin.finance.exceptions.reject',
                          $exception
                      ) }}"
                      class="mt-5 space-y-3">
                    @csrf
                    <textarea name="reason" required minlength="20"
                              maxlength="5000" rows="3"
                              placeholder="Reason for returning this case"
                              class="w-full rounded-xl border p-3"></textarea>
                    <button class="rounded-xl bg-amber-700
                                   px-5 py-3 font-semibold text-white">
                        Return for Further Investigation
                    </button>
                </form>


              @if(config('finance.exception_resolution_enabled', false)
                  && $exception->originalCheck)

                  <form method="POST"
                        action="{{ route(
                            'admin.finance.exceptions.approve',
                            $exception
                        ) }}"
                        class="mt-6 space-y-4 border-t pt-6">

                      @csrf

                      <h3 class="font-bold">
                          Approve Verified Resolution
                      </h3>

                      <div>
                          <label class="block text-sm font-semibold">
                              Confirming Reconciliation Run ID
                          </label>

                          <input type="number"
                                 name="confirming_run_id"
                                 min="1"
                                 required
                                 value="{{ old('confirming_run_id') }}"
                                 class="mt-2 w-full rounded-xl border p-3">

                          <p class="mt-1 text-xs text-slate-500">
                              The selected run must contain a matching passed check.
                          </p>
                      </div>

                      <div>
                          <label class="block text-sm font-semibold">
                              Independent Approval Notes
                          </label>

                          <textarea name="approval_note"
                                    rows="4"
                                    minlength="20"
                                    maxlength="5000"
                                    required
                                    class="mt-2 w-full rounded-xl border p-3">{{ old('approval_note') }}</textarea>
                      </div>

                      <button class="rounded-xl bg-emerald-700
                                     px-5 py-3 font-semibold text-white">
                          Approve Resolution
                      </button>
                  </form>

              @else

                  <p class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
                      Resolution approval is unavailable until the required
                      financial verification controls are satisfied.
                  </p>

              @endif


                {{-- Approval intentionally disabled until
                     per-check reconciliation confirmation is implemented. --}}
            </div>
        @endif
    @endcan

    <div class="rounded-2xl border bg-white p-6">
        <h2 class="text-lg font-bold">Audit Activity</h2>

        <div class="mt-5 divide-y">
            @forelse($exception->activities as $activity)
                <div class="py-4">
                    <div class="flex flex-wrap justify-between gap-2">
                        <p class="font-semibold capitalize">
                            {{ str_replace('_', ' ', $activity->action) }}
                        </p>
                        <span class="text-xs text-slate-500">
                            {{ $activity->created_at?->format('d M Y H:i') }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        By {{ $activity->actor?->name ?? 'Unknown' }}
                    </p>
                    @if($activity->note)
                        <p class="mt-2 whitespace-pre-line text-sm">
                            {{ $activity->note }}
                        </p>
                    @endif
                </div>
            @empty
                <p class="py-5 text-sm text-slate-500">
                    No investigation activity recorded yet.
                </p>
            @endforelse
        </div>
    </div>
</div>
@endsection
