
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <title>EasySaveGH Savings Statement</title>

    <style>
        @page {
            margin: 35px 35px 45px 35px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #1e293b;
            line-height: 1.5;
        }

        .header {
            border-bottom: 3px solid #059669;
            padding-bottom: 15px;
            margin-bottom: 22px;
        }

        .brand {
            font-size: 25px;
            font-weight: bold;
            color: #047857;
        }

        .brand-subtitle {
            color: #64748b;
            font-size: 10px;
        }

        .document-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .muted {
            color: #64748b;
        }

        .section-title {
            font-size: 12px;
            font-weight: bold;
            margin-top: 22px;
            margin-bottom: 10px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        .info-table td {
            padding: 7px 5px;
            vertical-align: top;
        }

        .info-label {
            color: #64748b;
            width: 23%;
        }

        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin-top: 20px;
        }

        .summary-box {
            background: #f1f5f9;
            padding: 13px;
            border-radius: 7px;
        }

        .summary-label {
            font-size: 9px;
            color: #64748b;
        }

        .summary-value {
            font-size: 16px;
            font-weight: bold;
            margin-top: 6px;
        }

        .transaction-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .transaction-table th {
            background: #ecfdf5;
            color: #065f46;
            text-align: left;
            font-size: 9px;
            padding: 9px 7px;
            border-bottom: 2px solid #a7f3d0;
        }

        .transaction-table td {
            padding: 9px 7px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .text-right {
            text-align: right !important;
        }

        .text-center {
            text-align: center !important;
        }

        .total-row {
            background: #f8fafc;
            font-weight: bold;
        }

        .allocation-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
            font-size: 9px;
        }

        .allocation-table td {
            padding: 4px 6px;
            border-bottom: none;
        }

        .notice {
            margin-top: 22px;
            padding: 12px;
            background: #fffbeb;
            color: #92400e;
            font-size: 9px;
        }

        .footer {
            margin-top: 28px;
            padding-top: 12px;
            border-top: 1px solid #cbd5e1;
            font-size: 9px;
            color: #64748b;
        }

        tr {
            page-break-inside: avoid;
        }

        .page-number:before {
            content: counter(page);
        }
    </style>
</head>

<body>

@php
    $challenge = $statement['challenge'];

    $customer = $challenge->user;

    $from = $statement['from'];
    $to = $statement['to'];

    $rows = $statement['rows'];
@endphp

{{-- HEADER --}}
<div class="header">
    <div class="brand">EasySaveGH</div>

    <div class="brand-subtitle">
        Digital Savings Platform
    </div>
</div>

{{-- DOCUMENT TITLE --}}
<div>
    <div class="document-title">
        Verified Contribution Statement
    </div>

    <div class="muted">
        Statement generated:
        {{ $statement['generated_at']->format('d M Y, H:i') }} UTC
    </div>
</div>

{{-- CUSTOMER AND CHALLENGE INFORMATION --}}
<table class="info-table">
    <tr>
        <td class="info-label">Customer Name</td>
        <td><strong>{{ $customer->name }}</strong></td>

        <td class="info-label">Challenge Code</td>
        <td>{{ $challenge->challenge_code }}</td>
    </tr>

    <tr>
        <td class="info-label">Savings Challenge</td>
        <td>{{ $challenge->name }}</td>

        <td class="info-label">Challenge Status</td>
        <td>
            {{ ucwords(str_replace('_', ' ', $challenge->status->value)) }}
        </td>
    </tr>

    <tr>
        <td class="info-label">Statement From</td>
        <td>{{ $from->format('d M Y') }}</td>

        <td class="info-label">Statement To</td>
        <td>{{ $to->format('d M Y') }}</td>
    </tr>

    <tr>
        <td class="info-label">Currency</td>
        <td>GHS</td>

        <td class="info-label">Statement Type</td>
        <td>Verified Contributions</td>
    </tr>
</table>

{{-- FINANCIAL SUMMARY --}}
<table class="summary-table">
    <tr>
        <td width="33%">
            <div class="summary-box">
                <div class="summary-label">
                    Opening Contributions
                </div>

                <div class="summary-value">
                    GHS {{ number_format((float) $statement['opening'], 2) }}
                </div>
            </div>
        </td>

        <td width="33%">
            <div class="summary-box">
                <div class="summary-label">
                    Period Contributions
                </div>

                <div class="summary-value">
                    GHS {{ number_format((float) $statement['period_total'], 2) }}
                </div>
            </div>
        </td>

        <td width="33%">
            <div class="summary-box">
                <div class="summary-label">
                    Closing Contributions
                </div>

                <div class="summary-value">
                    GHS {{ number_format((float) $statement['closing'], 2) }}
                </div>
            </div>
        </td>
    </tr>
</table>

{{-- VERIFIED CONTRIBUTIONS --}}
<div class="section-title">
    Verified Contribution History
</div>

<table class="transaction-table">
    <thead>
        <tr>
            <th width="15%">Posting Date</th>
            <th width="22%">Payment Reference</th>
            <th width="24%">Provider Reference</th>
            <th width="23%">Receipt Number</th>
            <th width="16%" class="text-right">Amount (GHS)</th>
        </tr>
    </thead>

    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>
                    {{ $row['date']->format('d M Y') }}
                </td>

                <td>
                    {{ $row['payment_code'] }}
                </td>

                <td>
                    {{ $row['provider_reference'] ?? '—' }}
                </td>

                <td>
                    {{ $row['receipt_number'] ?? '—' }}
                </td>

                <td class="text-right">
                    {{ number_format((float) $row['amount'], 2) }}
                </td>
            </tr>

            @if($row['allocations']->isNotEmpty())
                <tr>
                    <td colspan="5">
                        <strong>Installment Allocations</strong>

                        <table class="allocation-table">
                            @foreach($row['allocations'] as $allocation)
                                <tr>
                                    <td width="25%">
                                        Period {{ $allocation->schedule->period_number }}
                                    </td>

                                    <td width="40%">
                                        Due:
                                        {{ $allocation->schedule->due_date->format('d M Y') }}
                                    </td>

                                    <td width="35%" class="text-right">
                                        GHS {{ number_format(
                                            (float) $allocation->amount,
                                            2
                                        ) }}
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>
            @endif

        @empty
            <tr>
                <td colspan="5" class="text-center muted">
                    No verified contributions were recorded
                    during this statement period.
                </td>
            </tr>
        @endforelse

        <tr class="total-row">
            <td colspan="4">
                Total Verified Contributions for Period
            </td>

            <td class="text-right">
                {{ number_format((float) $statement['period_total'], 2) }}
            </td>
        </tr>
    </tbody>
</table>

{{-- PENDING PAYMENTS --}}
@if($statement['pending_claims']->isNotEmpty())
    <div class="section-title">
        Pending Payment Claims
    </div>

    <p class="muted">
        The following payment submissions are awaiting verification
        and are not included in verified contribution totals.
    </p>

    <table class="transaction-table">
        <thead>
            <tr>
                <th>Submission Date</th>
                <th>Payment Reference</th>
                <th>Claimed Amount</th>
                <th>Status</th>
            </tr>
        </thead>

        <tbody>
            @foreach($statement['pending_claims'] as $payment)
                <tr>
                    <td>
                        {{ $payment->submitted_at?->format('d M Y') ?? '—' }}
                    </td>

                    <td>{{ $payment->payment_code }}</td>

                    <td>
                        GHS {{ number_format($payment->amount, 2) }}
                    </td>

                    <td>Pending Verification</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- NOTICE --}}
<div class="notice">
    <strong>Important:</strong>

    This document summarizes verified contributions credited to the
    selected EasySaveGH savings challenge.

    It does not represent an available withdrawal balance,
    maturity entitlement, or guarantee of payment.

    Pending payment claims are excluded from verified totals.
</div>

{{-- FOOTER --}}
<div class="footer">
    <strong>EasySaveGH — Verified Contribution Statement</strong>

    <p>
        Generated electronically on
        {{ $statement['generated_at']->format('d M Y, H:i') }} UTC.
    </p>

    <p>
        For questions regarding this statement, contact EasySaveGH
        through its official customer support channels.
    </p>
</div>

</body>
</html>
