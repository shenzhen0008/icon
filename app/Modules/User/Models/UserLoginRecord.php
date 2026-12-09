<?php

namespace App\Modules\User\Models;

use Illuminate\Database\Eloquent\Model;

class UserLoginRecord extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'logged_in_at'];

    protected $casts = ['logged_in_at' => 'datetime'];
}
