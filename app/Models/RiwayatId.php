<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiwayatId extends Model
{
    protected $table = 'riwayat_id';
    protected $primaryKey = 'id';

    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;
    protected $guarded = ['*'];
}