<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RespuestaEncuesta extends Model
{
    protected $table = 'respuestas_encuesta';
    protected $primaryKey = 'id_respuestas_encuesta';

    protected $fillable = [
        'id_preguntas_encuesta',
        'id_actividades',
        'id_programacion',
        'id_users',
        'respuesta',
    ];

    public function pregunta()
    {
        return $this->belongsTo(PreguntaEncuesta::class, 'id_preguntas_encuesta', 'id_preguntas_encuesta');
    }

    public function actividad()
    {
        return $this->belongsTo(Actividad::class, 'id_actividades', 'id_actividades');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_users');
    }
}
