<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How far one of our addresses has been read on its chain. */
class UsdtScan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['read_until' => 'datetime', 'last_ok_at' => 'datetime'];
    }
}
