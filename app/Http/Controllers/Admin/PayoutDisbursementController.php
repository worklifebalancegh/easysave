<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsPayoutRequest;
use App\Services\Savings\PayoutDisbursementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class PayoutDisbursementController extends Controller
{
    public function prepare(Request $request, SavingsPayoutRequest $payout, PayoutDisbursementService $service)
    {
        $data = $request->validate(['source_account_id'=>['required','integer','min:1'],'confirm'=>['required','accepted']]);
        $service->prepare($request->user(), $payout, (int) $data['source_account_id']);
        return $this->backTo($payout,'Test disbursement prepared. No money transferred.');
    }

    public function start(Request $request, SavingsPayoutRequest $payout, PayoutDisbursementService $service)
    {
        $request->validate(['confirm'=>['required','accepted']]);
        $service->start($request->user(), $payout);
        return $this->backTo($payout,'Test transfer marked in progress. No provider call was made.');
    }

    public function record(Request $request, SavingsPayoutRequest $payout, PayoutDisbursementService $service)
    {
        $data = $request->validate(['external_reference'=>['required','string','min:3','max:191'],
            'evidence'=>['required','file','mimes:pdf,jpg,jpeg,png','max:10240'],'confirm'=>['required','accepted']]);
        $service->record($request->user(), $payout, $data['external_reference'], $request->file('evidence'));
        return $this->backTo($payout,'Test transfer recorded, awaiting settlement verification.');
    }

    public function hold(Request $request, SavingsPayoutRequest $payout, PayoutDisbursementService $service)
    {
        $data = $request->validate(['notes'=>['required','string','min:10','max:1000']]);
        $service->hold($request->user(), $payout, $data['notes']);
        return $this->backTo($payout,'Instruction held. Do not retry or make another transfer.');
    }

    public function evidence(Request $request, SavingsPayoutRequest $payout)
    {
        $actor = $request->user();
        abort_unless(app()->environment('local','testing') && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view')
            && ($actor->hasPermissionTo('savings-payouts.process') || $actor->hasPermissionTo('savings-payouts.settle')), 403);
        $d = $payout->disbursements()->where('active_slot',1)->firstOrFail();
        $path = $d->evidence_path;
        abort_unless(is_string($path) && str_starts_with($path,'payout-evidence/'.$d->reference.'/') && !str_contains($path,'..')
            && $d->evidence_sha256 && Storage::disk('local')->exists($path), 404);
        $contents = Storage::disk('local')->get($path);
        abort_unless(is_string($contents) && hash_equals($d->evidence_sha256,hash('sha256',$contents)), 409,'Evidence integrity verification failed.');
        return response($contents,200,['Content-Type'=>'application/octet-stream',
            'Content-Disposition'=>'attachment; filename="payout-evidence.'.pathinfo($path,PATHINFO_EXTENSION).'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    private function backTo(SavingsPayoutRequest $payout, string $message)
    {
        return redirect()->route('admin.savings-payouts.show',$payout)->with('success',$message);
    }
}
