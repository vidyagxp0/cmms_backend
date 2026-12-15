<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stage extends Model
{
    use \App\Models\Concerns\FastDateSerialization;

    protected $fillable = [
        'process_id',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function process()
    {
        return $this->belongsTo(Process::class);
    }
}