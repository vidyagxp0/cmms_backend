<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserActivityLog extends Model
{
    use \App\Models\Concerns\FastDateSerialization;

    protected $fillable = [
        'user_id',
        'login_time',
        'logout_time',
        'status',
    ];

    protected $casts = [
        'login_time'  => 'datetime',
        'logout_time' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}