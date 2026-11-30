<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CalificacionAsesoria extends Model
{
    protected $table = 'calificaciones_asesoria';
    protected $primaryKey = 'id_calificaciones_asesoria';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_asesoria',
        'id_users',
        'estrellas',
        'comentario',
    ];

    protected $casts = [
        'estrellas' => 'integer',
    ];

    public function asesoria()
    {
        return $this->belongsTo(Asesoria::class, 'id_asesoria', 'id_asesoria');
    }

    public function aprendiz()
    {
        return $this->belongsTo(User::class, 'id_users');
    }
}
