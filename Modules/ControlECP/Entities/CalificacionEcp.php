<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\SICA\Entities\Course;
use App\Models\User;

class CalificacionEcp extends Model
{
    protected $table = 'calificaciones';
    protected $primaryKey = 'id_calificaciones';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_actividades',
        'id_courses',
        'id_users',
        'estrellas',
        'comentario',
    ];

    protected $casts = [
        'estrellas' => 'integer',
    ];

    public function actividad()
    {
        return $this->belongsTo(ActividadEcp::class, 'id_actividades');
    }

    public function ficha()
    {
        return $this->belongsTo(Course::class, 'id_courses');
    }

    public function aprendiz()
    {
        return $this->belongsTo(User::class, 'id_users');
    }
}
