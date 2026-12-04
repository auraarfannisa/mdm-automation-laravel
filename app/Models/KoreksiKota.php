<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KoreksiKota extends Model
{
    protected $table = 'koreksi_kota';
    protected $primaryKey = 'id';

    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;
    protected $guarded = ['*'];
}