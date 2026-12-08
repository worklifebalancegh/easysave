<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SavingsProduct;
use App\Models\SavingsProductAgreement;
use App\Services\SavingsChallengeService;
use App\Services\SavingsScheduleFingerprint;
use App\Services\SavingsScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavingsEnrollmentController extends Controller
{
    //
    public function preview(
        Request $request,
        SavingsProduct $product,
        SavingsScheduleService $calculator,
        SavingsScheduleFingerprint $fingerprint
    ) {

        $data = $request->validate([
            'name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'amount' => [
                'required',
                'string',
                'regex:/^\d{1,13}(?:\.\d{1,2})?$/D',
            ],

            'start_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . now('Africa/Accra')->toDateString(),
            ],
        ]);

        $data['amount'] = bcadd(
            $data['amount'],
            '0',
            2
        );

        $product = SavingsProduct::query()
            ->availableForEnrollment()
            ->with('publishedAgreement')
            ->findOrFail($product->id);

        $agreement = $product->publishedAgreement;


        if (!$agreement) {
            throw ValidationException::withMessages([
                'agreement' => 'This product is not yet available for enrollment.',
            ]);
        }

        $schedule = $calculator->generate(
            $product,
            $data['amount'],
            $data['start_date']
        );

        $token = (string) Str::uuid();

        $request->session()->put("savings_preview.{$token}", [
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
            'product_version' => $product->version,
            'agreement_id' => $agreement->id,
            'amount' => $data['amount'],
            'start_date' => $data['start_date'],
            'name' => $data['name'] ?? null,
            'agreement_hash' => $agreement->content_hash,
            'schedule_hash' => $fingerprint->fromGenerated(
                $schedule['schedules']
            ),
            'created_at' => now()->timestamp,
        ]);

        return view('customer.savings-challenges.preview', compact(
            'product',
            'agreement',
            'schedule',
            'token'
        ));
    }


    public function confirm(
        Request $request,
        SavingsProduct $product,
        SavingsChallengeService $service
    ) {
        $data = $request->validate([
            'preview_token' => [
                'required',
                'uuid',
            ],

            'accept_terms' => [
                'required',
                'accepted',
            ],
        ]);

        $key = "savings_preview.{$data['preview_token']}";

        $preview = $request->session()->get($key);

        if (
            !$preview
            || (int) $preview['user_id']
                !== (int) $request->user()->id
            || (int) $preview['product_id']
                !== (int) $product->id
            || now()->timestamp - $preview['created_at'] > 1800
            || empty($preview['agreement_hash'])
        ) {

            return redirect()
                ->route('customer.savings.create', $product)
                ->withErrors([
                    'preview' =>
                        'Your savings preview has expired. '
                        . 'Please generate a new savings plan.',
                ]);
        }

        if (
            $preview['start_date']
                < now('Africa/Accra')->toDateString()
        ) {

            $request->session()->forget($key);

            return redirect()
                ->route('customer.savings.create', $product)
                ->withErrors([
                    'start_date' =>
                        'Your selected start date has passed. '
                        . 'Please choose a new start date.',
                ]);
        }

        $challenge = $service->createWithAcceptance(
            $request->user(),
            $product,
            $preview,
            $request->ip(),
            $request->userAgent()
        );

        $request->session()->forget($key);

        return redirect()
            ->route('customer.savings.show', $challenge)
            ->with(
                'success',
                'Your savings enrollment has been submitted '
                . 'successfully and is awaiting administrative approval. '
                . 'You will be able to make your first contribution '
                . 'once your enrollment is approved.'
            );
    }


}
