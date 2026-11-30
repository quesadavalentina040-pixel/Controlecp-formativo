<?php

namespace Modules\ControlECP\Entities;

class PreguntaEncuesta extends Pregunta
{
    protected $table = 'preguntas_encuesta';
    protected $primaryKey = 'id_preguntas_encuesta';
    public $timestamps = true;

    protected $fillable = [
        'texto',
        'tipo',
        'orden',
    ];

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    public function opciones()
    {
        return $this->hasMany(OpcionPregunta::class, 'id_preguntas_encuesta', 'id_preguntas_encuesta')
            ->orderBy('orden', 'asc')
            ->orderBy('id_opciones_pregunta', 'asc');
    }

}
