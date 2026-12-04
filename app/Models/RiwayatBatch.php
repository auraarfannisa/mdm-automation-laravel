<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiwayatBatch extends Model
{
    protected $table = 'riwayat_batch';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $guarded = ['*'];
}