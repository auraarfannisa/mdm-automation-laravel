<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterOutlet extends Model
{
    protected $table = 'master_outlet';

    // ID_STR_OUTLET dipakai sebagai key aplikasi,
    // bukan primary key database yang terverifikasi.
    protected $primaryKey = 'ID_STR_OUTLET';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = ['*'];
}
