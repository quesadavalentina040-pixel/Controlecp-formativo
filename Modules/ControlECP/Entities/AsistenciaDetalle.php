<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\SICA\Entities\Apprentice;

class AsistenciaDetalle extends Model
{
    protected $table = 'asistencia_detalles';
    protected $primaryKey = 'id_asistencia_detalles';
    protected $fillable = ['id_asistencias_control', 'id_apprentices', 'presente', 'justificada', 'observacion', 'excusa_imagen'];

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }
    protected $casts = [
        'presente' => 'boolean',
        'justificada' => 'boolean',
    ];

    public function aprendiz()
    {
        return $this->belongsTo(Apprentice::class, 'id_apprentices');
    }
}
