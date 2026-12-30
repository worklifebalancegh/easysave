<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsPayoutRequest;
use App\Services\Savings\PayoutSettlementService;
use Illuminate\Http\Request;

final class PayoutSettlementController extends Controller
{
    public function settle(Request $request, SavingsPayoutRequest $payout, PayoutSettlementService $service)
    {
        $data = $request->validate([
            'reference'=>['required','string','max:191'],
            'amount'=>['required','string','regex:/^\d{1,13}\.\d{2}$/D'],
            'notes'=>['required','string','min:20','max:1000'],
            'confirm_evidence'=>['required','accepted'],
            'confirm_simulation'=>['required','accepted'],
        ]);
        $service->settle($request->user(),$payout,$data['reference'],$data['amount'],$data['notes']);
        return redirect()->route('admin.savings-payouts.show',$payout)->with('success','Test payout settled in the ledger. No funds were transferred by EasySaveGH.');
    }
}
