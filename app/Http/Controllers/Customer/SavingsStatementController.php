<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SavingsChallenge;
use App\Services\Finance\SavingsStatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;

class SavingsStatementController extends Controller
{
    //
    public function index(
       Request $request,
       SavingsChallenge $challenge,
       SavingsStatementService $service
   ) {
       $this->authorizeChallenge($request, $challenge);

       $data = $request->validate([
           'from' => ['nullable', 'date_format:Y-m-d'],
           'to' => ['nullable', 'date_format:Y-m-d'],
       ]);

       $from = CarbonImmutable::parse(
           $data['from'] ?? now()->startOfMonth()->toDateString()
       );

       $to = CarbonImmutable::parse(
           $data['to'] ?? now()->toDateString()
       );

       abort_if($from->gt($to), 422, 'Invalid date range.');

       $statement = $service->generate(
           $challenge,
           $from,
           $to
       );

       return view('customer.statements.show', compact(
           'statement',
           'challenge'
       ));
   }

   public function download(
       Request $request,
       SavingsChallenge $challenge,
       SavingsStatementService $service
   ) {
       $this->authorizeChallenge($request, $challenge);

       $data = $request->validate([
           'from' => ['required', 'date_format:Y-m-d'],
           'to' => ['required', 'date_format:Y-m-d'],
       ]);

       $from = CarbonImmutable::parse($data['from']);
       $to = CarbonImmutable::parse($data['to']);

       abort_if($from->gt($to), 422);

       $statement = $service->generate(
           $challenge,
           $from,
           $to
       );

       $pdf = Pdf::loadView('pdf.savings-statement', [
           'statement' => $statement,
       ])->setPaper('a4');

       return $pdf->download(
           'EasySaveGH-Statement-' .
           $challenge->challenge_code . '.pdf'
       );
   }

   private function authorizeChallenge(
       Request $request,
       SavingsChallenge $challenge
   ): void {
       abort_unless(
           $challenge->user_id === $request->user()->id,
           404
       );
   }

}
