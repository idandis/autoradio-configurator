<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = ['number', 'request_id', 'client_name', 'issued_on', 'order_reference', 'total_cents', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'total_cents' => 'integer'];
    }
}
