<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DraftKerja extends Model
{
    protected $table = 'draft_kerja';
    protected $primaryKey = 'token';

    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $guarded = ['*'];
}