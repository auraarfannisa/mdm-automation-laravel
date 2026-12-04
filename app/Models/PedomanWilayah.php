<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedomanWilayah extends Model
{
    protected $table = 'pedoman_wilayah';

    public $timestamps = false;
    protected $guarded = ['*'];
}