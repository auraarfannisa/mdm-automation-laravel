<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterOutletBackup extends Model
{
    protected $table = 'master_outlet_backup';

    public $timestamps = false;
    protected $guarded = ['*'];
}