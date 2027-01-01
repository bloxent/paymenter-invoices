<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Models;

use Illuminate\Database\Eloquent\Model;
use Paymenter\Extensions\Others\BloxentInvoices\Own;

/** A design somebody has put together. What is kept is only what we know, whatever was sent. */
class Design extends Model
{
    protected $table = 'ext_bloxent_invoices_designs';

    protected $guarded = ['id'];

    protected $casts = ['parts' => 'array', 'look' => 'array'];

    protected static function booted(): void
    {
        static::saving(function (self $one): void {
            $one->name = mb_substr(trim((string) $one->name), 0, 80) ?: 'My design';
            $one->parts = Own::parts((array) $one->parts);
            $one->look = Own::look((array) $one->look);
        });
    }
}
