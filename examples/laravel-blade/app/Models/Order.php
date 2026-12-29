<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use RazorpayKit\HasRazorpayPayments;

class Order extends Model
{
    use HasRazorpayPayments;

    protected $fillable = ['name', 'email', 'seats', 'total'];

    protected $casts = ['confirmed_at' => 'datetime'];
}
