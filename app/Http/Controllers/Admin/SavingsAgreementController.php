<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsProduct;
use App\Models\SavingsProductAgreement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SavingsAgreementController extends Controller
{
    //
    public function index(SavingsProduct $product)
    {
        $agreements = $product->agreements()
            ->orderByDesc('version')
            ->get();

        return view('admin.savings-agreements.index', compact(
            'product',
            'agreements'
        ));
    }

    public function store(Request $request, SavingsProduct $product)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'min:100'],
        ]);

        DB::transaction(function () use ($product, $data) {
            SavingsProduct::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $version = (int) $product->agreements()->max('version') + 1;

            $agreement = new SavingsProductAgreement();

            $agreement->forceFill([
                'savings_product_id' => $product->id,
                'version' => $version,
                'title' => $data['title'],
                'content' => $data['content'],
                'content_hash' => hash('sha256', $data['content']),
                'status' => 'draft',
            ])->save();
        });

        return back()->with('success', 'Draft agreement created.');
    }

    public function publish(
        SavingsProduct $product,
        SavingsProductAgreement $agreement
    ) {
        DB::transaction(function () use ($product, $agreement) {
            $lockedProduct = SavingsProduct::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            $lockedAgreement = SavingsProductAgreement::query()
                ->where('savings_product_id', $lockedProduct->id)
                ->lockForUpdate()
                ->findOrFail($agreement->id);

            abort_unless(
                $lockedAgreement->status === 'draft',
                409,
                'Only draft agreements can be published.'
            );

            $lockedProduct->agreements()
                ->where('status', 'published')
                ->update(['status' => 'superseded']);

            $lockedAgreement->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => auth()->id(),
            ])->save();
        });

        return back()->with('success', 'Agreement published.');
    }
    
}
