<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Services\Finance\PaymentReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PaymentReceiptController extends Controller
{
    //
    public function show(
        Request $request,
        PaymentReceipt $receipt,
        PaymentReceiptService $receiptService
    ) {

        $this->authorizeReceipt($request, $receipt);

        $receipt->load([
            'payment.challenge',
            'payment.allocations.schedule',
            'payment.reconciliation.walletTransaction',
        ]);

        $verificationUrl = $receiptService
            ->verificationUrl($receipt);

        return response()
            ->view(
                'customer.receipts.show',
                compact('receipt', 'verificationUrl')
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function download(
        Request $request,
        PaymentReceipt $receipt,
        PaymentReceiptService $receiptService
    ) {

        $this->authorizeReceipt($request, $receipt);

        $receipt->load([
            'payment.customer',
            'payment.challenge',
            'payment.allocations.schedule',
            'payment.reconciliation.walletTransaction',
        ]);

        $verificationUrl = $receiptService
            ->verificationUrl($receipt);

        $pdf = Pdf::loadView(
            'pdf.payment-receipt',
            compact('receipt', 'verificationUrl')
        )->setPaper('a4');

        $response = $pdf->download(
            $receipt->receipt_number . '.pdf'
        );

        $response->headers->set(
            'Cache-Control',
            'no-store, private'
        );

        return $response;
    }

    private function authorizeReceipt(
        Request $request,
        PaymentReceipt $receipt
    ): void {

        $receipt->loadMissing('payment.challenge');

        $customerId = (int) $request->user()->id;

        abort_unless(
            $receipt->payment

            && $receipt->payment->challenge

            && (int) $receipt->payment->user_id
                === $customerId

            && (int) $receipt->payment->challenge->user_id
                === $customerId,

            404
        );

        abort_unless(
            $receipt->payment->status === 'approved'

            && $receipt->status === 'issued'

            && $receipt->voided_at === null,

            404
        );
    }
    

}
