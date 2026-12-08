<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PaymentReceipt;
use App\Services\Finance\PaymentReceiptService;

class ReceiptVerificationController extends Controller
{
    //
    public function show(
        Request $request,
        string $number,
        PaymentReceiptService $service
    ) {
        $token = $request->query('token', '');

        $receipt = PaymentReceipt::query()
            ->where('receipt_number', $number)
            ->with('payment:id,amount,status')
            ->first();

        $valid = $receipt !== null
            && is_string($token)
            && $service->verify($receipt, $token);

        if (!$valid) {
            return response()
                ->view('receipts.verification', [
                    'verified' => false,
                    'receipt' => null,
                ]);
        }

        return response()->view('receipts.verification', [
            'verified' => true,
            'receipt' => $receipt,
        ]);
    }

    // public function show(
    //     Request $request,
    //     string $number,
    //     PaymentReceiptService $service
    // ): Response {
    //     $token = $request->query('token', '');
    //
    //     $receipt = PaymentReceipt::query()
    //         ->where('receipt_number', $number)
    //         ->with('payment:id,amount,status')
    //         ->first();
    //
    //     $valid = $receipt !== null
    //         && is_string($token)
    //         && $service->verify($receipt, $token);
    //
    //     if (!$valid) {
    //         return response()
    //             ->view('receipts.verification', [
    //                 'verified' => false,
    //                 'receipt' => null,
    //             ], 404)
    //             ->header('Referrer-Policy', 'no-referrer')
    //             ->header('Cache-Control', 'no-store, private');
    //     }
    //
    //     return response()
    //         ->view('receipts.verification', [
    //             'verified' => true,
    //             'receipt' => $receipt,
    //         ])
    //         ->header('Referrer-Policy', 'no-referrer')
    //         ->header('Cache-Control', 'no-store, private');
    // }

}
