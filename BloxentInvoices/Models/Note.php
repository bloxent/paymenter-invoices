<?php

namespace Paymenter\Extensions\Others\BloxentInvoices\Models;

use Illuminate\Database\Eloquent\Model;

/** Words on one invoice: for the customer, and for ourselves. */
class Note extends Model
{
    protected $table = 'ext_bloxent_invoices_notes';

    protected $guarded = ['id'];
}
