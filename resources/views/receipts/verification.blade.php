
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>EasySaveGH Receipt Verification</title>
    @vite(['resources/css/app.css'])
</head>

<body class="min-h-screen bg-slate-50 p-6">
    <main class="mx-auto mt-16 max-w-lg rounded-2xl
                 border bg-white p-8 shadow-sm">

        <h1 class="text-2xl font-bold text-emerald-700">
            EasySaveGH
        </h1>

        <h2 class="mt-5 text-xl font-bold">
            Receipt Verification
        </h2>

        @if(!$verified)
            <div class="mt-6 rounded-xl bg-red-50 p-5 text-red-700">
                Receipt could not be verified.
            </div>
        @else
            @php
                $current = $receipt->status === 'issued'
                    && $receipt->payment->status === 'approved';
            @endphp

            <div class="mt-6 rounded-xl p-5
                        {{ $current
                            ? 'bg-emerald-50 text-emerald-800'
                            : 'bg-amber-50 text-amber-800' }}">
                {{ $current
                    ? 'Verified — Receipt is valid'
                    : 'Receipt found — No longer valid' }}
            </div>

            <dl class="mt-6 space-y-4 text-sm">
                <div>
                    <dt class="text-slate-500">Receipt Number</dt>
                    <dd class="font-semibold">
                        {{ $receipt->receipt_number }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Amount</dt>
                    <dd class="font-semibold">
                        GHS {{ number_format($receipt->payment->amount, 2) }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Issued</dt>
                    <dd class="font-semibold">
                        {{ $receipt->issued_at->format('d M Y') }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Current Status</dt>
                    <dd class="font-semibold capitalize">
                        {{ $receipt->status }}
                    </dd>
                </div>
            </dl>
        @endif
    </main>
</body>
</html>
