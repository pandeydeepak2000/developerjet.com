<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['custom_text' => 'boolean'];
    }

    /** The line amount before GST, after any discount. */
    public function netMinor(): int
    {
        return (int) $this->unit_minor * (int) $this->quantity - (int) $this->discount_minor;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
