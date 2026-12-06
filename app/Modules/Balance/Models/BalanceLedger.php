<?php

namespace App\Modules\Balance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BalanceLedger extends Model
{
    use HasFactory;

    public const ADMIN_ADJUSTMENT_CREDIT = 'admin_balance_adjustment_credit';
    public const ADMIN_ADJUSTMENT_DEBIT = 'admin_balance_adjustment_debit';
    public const ADMIN_ADJUSTMENT_REFERENCE = 'admin_balance_adjustment';
    public const MAX_BALANCE = '99999999999999.99';

    protected $fillable = [
        'user_id',
        'type',
        'amount',
        'before_balance',
        'after_balance',
        'admin_user_id',
        'admin_trade_type',
        'admin_trade_content',
        'admin_income_product_name',
        'biz_ref_type',
        'biz_ref_id',
        'settlement_date',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'before_balance' => 'decimal:2',
            'after_balance' => 'decimal:2',
            'settlement_date' => 'date',
            'occurred_at' => 'datetime',
        ];
    }

    public function reservationFundOrder(): BelongsTo
    {
        return $this->belongsTo(AdminReservationFundOrder::class, 'biz_ref_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
