<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;

class AcompanamientoCategoria extends Model
{
    protected $table = 'acompanamiento_categorias';
    protected $primaryKey = 'id_acompanamiento_categorias';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_users_instructor',
        'nombre',
    ];
}
