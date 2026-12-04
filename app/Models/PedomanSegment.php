<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedomanSegment extends Model
{
    protected $table = 'pedoman_segment';

    public $timestamps = false;
    protected $guarded = ['*'];
}