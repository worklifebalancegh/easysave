<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsProduct;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavingsProductController extends Controller
{
    //
    public function index()
    {
        $products = SavingsProduct::query()
            ->withCount('challenges')
            ->withExists('publishedAgreement')
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.savings-products.index', compact('products'));
    }

    public function edit(SavingsProduct $product)
    {
        return view('admin.savings-products.edit', compact('product'));
    }

    public function update(Request $request, SavingsProduct $product)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'minimum_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'maximum_amount' => ['nullable', 'numeric', 'gte:minimum_amount', 'decimal:0,2'],
        ]);

        abort_if(
            $product->challenges()->exists(),
            409,
            'This product already has customer challenges. Create a new version to change its terms.'
        );

        $product->update($data);

        return redirect()
            ->route('admin.savings-products.index')
            ->with('success', 'Savings product updated.');
    }

    public function changeStatus(
        Request $request,
        SavingsProduct $product
    ) {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in(['draft', 'active', 'paused', 'retired']),
            ],
        ]);

        $allowed = [
            'draft' => ['active', 'retired'],
            'active' => ['paused', 'retired'],
            'paused' => ['active', 'retired'],
            'retired' => [],
        ];

        abort_unless(
            in_array(
                $data['status'],
                $allowed[$product->status] ?? [],
                true
            ),
            409,
            'Invalid product status transition.'
        );

        $product->update(['status' => $data['status']]);

        return back()->with(
            'success',
            'Product status updated successfully.'
        );
    }
    
}
