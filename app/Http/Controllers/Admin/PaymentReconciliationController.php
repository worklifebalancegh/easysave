<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Services\PaymentReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentReconciliationController extends Controller
{
    //
    public function index()
    {
        $payments = Payment::query()
            ->where('status', 'pending')
            ->whereDoesntHave('reconciliation')
            ->with(['customer', 'destination', 'challenge'])
            ->latest()
            ->paginate(20);

        $credits = WalletTransaction::query()
            ->where('status', 'verified')
            ->whereDoesntHave('reconciliation')
            ->with('destination')
            ->orderByDesc('transacted_at')
            ->limit(100)
            ->get();

        return view('admin.payment-reconciliation.index', compact(
            'payments',
            'credits'
        ));
    }

    public function store(
        Request $request,
        PaymentReconciliationService $service
    ) {
        $data = $request->validate([
            'payment_id' => [
                'required', 'integer', 'exists:payments,id',
            ],
            'wallet_transaction_id' => [
                'required', 'integer', 'exists:wallet_transactions,id',
            ],
        ]);

        $payment = Payment::findOrFail($data['payment_id']);

        $wallet = WalletTransaction::findOrFail(
            $data['wallet_transaction_id']
        );

        $service->match(
            $payment,
            $wallet,
            $request->user()
        );

        return redirect()
            ->route('admin.payment-reconciliation.index')
            ->with(
                'success',
                'Payment matched to verified wallet credit.'
            );
    }
    
}
