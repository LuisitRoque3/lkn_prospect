<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProspectoMaster extends Model
{
    protected $table = 'prospectos_master';
    protected $guarded = [];

    public function relaciones()
    {
        return $this->hasMany(Prospecto::class, 'prospecto_id');
    }
}
