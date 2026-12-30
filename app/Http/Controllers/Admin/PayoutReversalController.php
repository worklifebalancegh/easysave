<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsPayoutRequest;
use App\Services\Savings\PayoutReversalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class PayoutReversalController extends Controller
{
    public function reverse(Request $request,SavingsPayoutRequest $payout,PayoutReversalService $service)
    {
        $data=$request->validate(['reference'=>['required','string','max:191'],'notes'=>['required','string','min:20','max:1000'],
            'proof'=>['required','file','mimes:pdf,jpg,jpeg,png','max:10240'],'confirm_no_transfer'=>['required','accepted'],
            'confirm_simulation'=>['required','accepted']]);
        $service->reverse($request->user(),$payout,$data['reference'],$data['notes'],$request->file('proof'));
        return redirect()->route('admin.savings-payouts.show',$payout)->with('success','Test reservation reversed. Customer savings liability restored; no external money movement.');
    }

    public function evidence(Request $request,SavingsPayoutRequest $payout)
    {
        $actor=$request->user();
        abort_unless(app()->environment('local','testing') && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view')
            && ($actor->hasPermissionTo('savings-payouts.settle') || $actor->hasPermissionTo('savings-payouts.process')),403);
        $m=$payout->reservationReversalPosting()->firstOrFail()->ledgerTransaction->metadata ?? [];
        $path=$m['proof_path']??null;$hash=$m['proof_sha256']??null;
        abort_unless(is_string($path) && str_starts_with($path,'payout-reversal-evidence/'.$payout->id.'/') && !str_contains($path,'..')
            && is_string($hash) && Storage::disk('local')->exists($path),404);
        $contents=Storage::disk('local')->get($path);
        abort_unless(is_string($contents) && hash_equals($hash,hash('sha256',$contents)),409,'Evidence integrity failure.');
        return response($contents,200,['Content-Type'=>'application/octet-stream',
            'Content-Disposition'=>'attachment; filename="reversal-evidence.'.pathinfo($path,PATHINFO_EXTENSION).'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
