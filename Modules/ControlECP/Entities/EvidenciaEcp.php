<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\SICA\Entities\Course;
use App\Models\User;

class EvidenciaEcp extends Model
{
    use SoftDeletes;

    protected $table = 'evidencias';
    protected $primaryKey = 'id_evidencias';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_actividades',
        'id_courses',
        'id_users',
        'tipo',
        'origen',
        'archivo',
        'enlace',
        'descripcion',
        'fecha_registro',
    ];

    protected $casts = [
        'fecha_registro' => 'datetime',
    ];

    public function actividad()
    {
        return $this->belongsTo(ActividadEcp::class, 'id_actividades');
    }

    public function ficha()
    {
        return $this->belongsTo(Course::class, 'id_courses');
    }

    public function registradoPor()
    {
        return $this->belongsTo(User::class, 'id_users');
    }

    // Devuelve la URL pública del archivo o el enlace
    public function getUrlAttribute(): ?string
    {
        if ($this->tipo === 'foto' && $this->archivo) {
            return asset('storage/' . $this->archivo);
        }
        return $this->enlace;
    }
}
