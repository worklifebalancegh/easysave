<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\PreventsFinancialMutation;

class ExternalTransactionMatch extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'matched_amount' => 'decimal:2',
            'matched_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }
}
