<?php

namespace App\Modules\Position\Models;

use App\Models\User;
use App\Modules\Product\Models\Product;
use App\Modules\Redemption\Models\PositionRedemptionRequest;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Position extends Model
{
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'order_no',
        'user_id',
        'product_id',
        'principal',
        'status',
        'opened_at',
        'closed_at',
        'current_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'frozen_at' => 'datetime',
            'current_expires_at' => 'datetime',
        ];
    }

    public function freezeLogs(): HasMany
    {
        return $this->hasMany(PositionFreezeLog::class);
    }

    public function latestFreezeOperation(): HasOne
    {
        return $this->hasOne(PositionFreezeLog::class)->latestOfMany();
    }

    public function effectiveExpiresAt(): ?\Illuminate\Support\Carbon
    {
        if ($this->current_expires_at !== null) {
            return $this->current_expires_at;
        }

        $days = (int) $this->product?->cycle_days;

        return $days > 0 ? $this->opened_at?->copy()->addDays($days) : null;
    }

    public function remainingSeconds(): ?int
    {
        $expiresAt = $this->effectiveExpiresAt();

        return $expiresAt === null
            ? null
            : max(0, (int) ($this->frozen_at ?? now())->diffInSeconds($expiresAt, false));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function redemptionRequests(): HasMany
    {
        return $this->hasMany(PositionRedemptionRequest::class);
    }
}
