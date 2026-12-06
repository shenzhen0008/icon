<?php

namespace App\Modules\Position\Models;

use Illuminate\Database\Eloquent\Model;

class PositionFreezeLog extends Model
{
    public const FREEZE = 'freeze';
    public const UNFREEZE = 'unfreeze';
    public const EDIT = 'edit';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['admin_user_id', 'action', 'status_label', 'detail_status_label', 'reason', 'action_at', 'effective_expires_at'];

    protected function casts(): array
    {
        return ['action_at' => 'immutable_datetime', 'effective_expires_at' => 'immutable_datetime'];
    }
}
