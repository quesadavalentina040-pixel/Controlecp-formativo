<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;

class Actividad extends Model
{
    protected $table = 'actividades';
    protected $primaryKey = 'id_actividades';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_momentos',
        'numero',
        'nombre',
        'objetivo',
        'estado',
        'tiene_asistencia',
        'id_encuesta',
        'tiene_evidencia',
    ];

    /**
     * Relación: Una actividad puede tener asignada una encuesta institucional.
     */
    public function encuesta()
    {
        return $this->belongsTo(Encuesta::class, 'id_encuesta', 'id_encuesta');
    }
}
