
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>EasySaveGH Payment Receipt</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1e293b;
            font-size: 12px;
            line-height: 1.6;
        }
        .header {
            border-bottom: 3px solid #059669;
            padding-bottom: 18px;
            margin-bottom: 24px;
        }
        .brand {
            font-size: 25px;
            font-weight: bold;
            color: #047857;
        }
        .muted { color: #64748b; }
        .title { font-size: 19px; font-weight: bold; }
        .amount {
            font-size: 28px;
            font-weight: bold;
            color: #047857;
            margin: 15px 0;
        }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 10px; border-bottom: 1px solid #e2e8f0; }
        th { text-align: left; background: #f1f5f9; }
        .footer {
            margin-top: 35px;
            border-top: 1px solid #e2e8f0;
            padding-top: 15px;
            font-size: 10px;
            color: #64748b;
        }
    </style>
</head>
<body>

    <div class="header">
        <div class="brand">EasySaveGH</div>
        <div class="muted">Digital Savings Platform</div>
    </div>

    <div class="title">Verified Payment Receipt</div>

    <p>
        Receipt Number:
        <strong>{{ $receipt->receipt_number }}</strong>
    </p>

    <p>
        Issued:
        {{ $receipt->issued_at->format('d M Y, H:i') }} UTC
    </p>

    <div class="amount">
        GHS {{ number_format($receipt->payment->amount, 2) }}
    </div>

    <table>
        <tr>
            <td>Customer</td>
            <td>{{ $receipt->payment->customer->name }}</td>
        </tr>
        <tr>
            <td>Challenge</td>
            <td>{{ $receipt->payment->challenge->name }}</td>
        </tr>
        <tr>
            <td>Payment Reference</td>
            <td>{{ $receipt->payment->payment_code }}</td>
        </tr>
        <tr>
            <td>Provider Transaction</td>
            <td>
                {{ $receipt->payment->reconciliation
                    ?->walletTransaction?->provider_transaction_id ?? '—' }}
            </td>
        </tr>
        <tr>
            <td>Payment Status</td>
            <td>Approved and Posted</td>
        </tr>
        <tr>
            <td>Receipt Status</td>
            <td>{{ ucfirst($receipt->status) }}</td>
        </tr>
    </table>

    <h3>Installment Allocations</h3>

    <table>
        <thead>
            <tr>
                <th>Period</th>
                <th>Due Date</th>
                <th>Amount Allocated</th>
            </tr>
        </thead>
        <tbody>
            @foreach($receipt->payment->allocations as $allocation)
                <tr>
                    <td>{{ $allocation->schedule->period_number }}</td>
                    <td>
                        {{ $allocation->schedule->due_date->format('d M Y') }}
                    </td>
                    <td>
                        GHS {{ number_format($allocation->amount, 2) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>


    <div style="
        margin-top: 25px;
        padding: 15px;
        border: 1px solid #a7f3d0;
        background: #ecfdf5;
    ">
        <h3 style="margin: 0 0 8px; color: #065f46;">
            Verify This Receipt
        </h3>

        <p style="font-size: 11px;">
            Confirm the authenticity and current status of this receipt
            using the secure EasySaveGH verification link below.
        </p>

        <p style="font-size: 10px; word-wrap: break-word;">
            <a href="{{ $verificationUrl }}"
               style="color: #047857;">
                {{ $verificationUrl }}
            </a>
        </p>

        <p style="font-size: 9px; color: #64748b;">
            Verification confirms the current status of this receipt.
            It does not disclose the customer's full savings records.
        </p>
    </div>


    <div class="footer">
        This receipt confirms a verified contribution posted to
        the EasySaveGH savings records. It does not by itself
        represent a withdrawable account balance.

        <p>
            Receipt authenticity can be checked through the
            official EasySaveGH verification service.
        </p>
    </div>

</body>
</html>
