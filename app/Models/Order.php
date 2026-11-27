<?php

/**
 * An order created when a payment succeeds.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = ['payment_intent_id', 'amount', 'currency', 'status'];
}
