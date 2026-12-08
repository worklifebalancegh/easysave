<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PaymentReceipt;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\Finance\PaymentReceiptService;

class PaymentReceiptController extends Controller
{
    //
    // public function show(Request $request, PaymentReceipt $receipt)
    // {
    //     $receipt->load([
    //         'payment.challenge',
    //         'payment.allocations.schedule',
    //         'payment.reconciliation.walletTransaction',
    //     ]);
    //
    //     abort_unless(
    //         $receipt->payment->user_id === $request->user()->id,
    //         404
    //     );
    //
    //     abort_unless(
    //         $receipt->payment->status === 'approved',
    //         404
    //     );
    //
    //     return view('customer.receipts.show', compact('receipt'));
    // }

    public function show(
        Request $request,
        PaymentReceipt $receipt,
        PaymentReceiptService $receiptService
    ) {
        $receipt->load([
            'payment.challenge',
            'payment.allocations.schedule',
            'payment.reconciliation.walletTransaction',
        ]);

        abort_unless(
            $receipt->payment->user_id === $request->user()->id,
            404
        );

        abort_unless(
            $receipt->payment->status === 'approved',
            404
        );

        $verificationUrl = $receiptService->verificationUrl($receipt);

        return view('customer.receipts.show', compact(
            'receipt',
            'verificationUrl'
        ));
    }

    // public function download(
    //     Request $request,
    //     PaymentReceipt $receipt
    // ) {
    //     $receipt->load([
    //         'payment.customer',
    //         'payment.challenge',
    //         'payment.allocations.schedule',
    //         'payment.reconciliation.walletTransaction',
    //     ]);
    //
    //     abort_unless(
    //         $receipt->payment->user_id === $request->user()->id,
    //         404
    //     );
    //
    //     abort_unless(
    //         $receipt->payment->status === 'approved',
    //         404
    //     );
    //
    //     $pdf = Pdf::loadView('pdf.payment-receipt', [
    //         'receipt' => $receipt,
    //     ])->setPaper('a4');
    //
    //     return $pdf->download(
    //         $receipt->receipt_number . '.pdf'
    //     );
    // }

    public function download(
        Request $request,
        PaymentReceipt $receipt,
        PaymentReceiptService $receiptService
    ) {
        $receipt->load([
            'payment.customer',
            'payment.challenge',
            'payment.allocations.schedule',
            'payment.reconciliation.walletTransaction',
        ]);

        abort_unless(
            $receipt->payment->user_id === $request->user()->id,
            404
        );

        abort_unless(
            $receipt->payment->status === 'approved',
            404
        );

        $verificationUrl = $receiptService->verificationUrl($receipt);

        $pdf = Pdf::loadView('pdf.payment-receipt', [
            'receipt' => $receipt,
            'verificationUrl' => $verificationUrl,
        ])->setPaper('a4');

        return $pdf->download(
            $receipt->receipt_number . '.pdf'
        );
    }

}
