<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\ManualPaymentVerificationService;
use Illuminate\Http\Request;


class PaymentController extends Controller
{
    //
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => [
                'nullable',
                'in:pending,approved,rejected',
            ],
        ]);

        $payments = Payment::query()
            ->with([
                'customer:id,name,email',
                'challenge:id,name,challenge_code',
                'destination',
                'recordedByStaff:id,name',
            ])
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.payments.index', compact('payments'));
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'customer',
            'challenge',
            'destination',
            'reviews',
            'allocations',
            'recordedByStaff:id,name',
            'reconciliation.walletTransaction',
        ]);

        return view('admin.payments.show', compact('payment'));
    }

    // public function approve(
    //     Request $request,
    //     Payment $payment,
    //     ManualPaymentVerificationService $service
    // ) {
    //     $data = $request->validate([
    //         'verification_reference' => [
    //             'required', 'string', 'max:120',
    //         ],
    //         'verification_source' => [
    //             'required', 'string', 'max:100',
    //         ],
    //         'confirmed_received' => ['accepted'],
    //     ]);
    //
    //     $service->approve(
    //         $payment,
    //         $request->user(),
    //         $data['verification_reference'],
    //         $data['verification_source']
    //     );
    //
    //     return back()->with(
    //         'success',
    //         'Payment approved and contribution posted.'
    //     );
    // }

    public function approve(
        Request $request,
        Payment $payment,
        ManualPaymentVerificationService $service
    ) {
        $request->validate([
            'confirmed_received' => ['accepted'],
        ]);

        $service->approve($payment, $request->user());

        return back()->with(
            'success',
            'Payment approved and contribution posted.'
        );
    }


    public function reject(
        Request $request,
        Payment $payment,
        ManualPaymentVerificationService $service
    ) {
        $data = $request->validate([
            'reason' => [
                'required', 'string', 'min:10', 'max:1000',
            ],
        ]);

        $service->reject(
            $payment,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Payment rejected successfully.'
        );
    }

}
