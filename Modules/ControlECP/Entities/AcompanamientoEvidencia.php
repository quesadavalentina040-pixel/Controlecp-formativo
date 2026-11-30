<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\SICA\Entities\Course;

class AcompanamientoEvidencia extends Model
{
    protected $table = 'acompanamiento_evidencias';
    protected $primaryKey = 'id_acompanamiento_evidencias';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_acompanamiento_sesiones',
        'id_courses',
        'id_users',
        'tipo',
        'archivo',
        'enlace',
        'descripcion',
        'fecha_registro',
    ];

    protected $casts = [
        'fecha_registro' => 'datetime',
    ];

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(AcompanamientoSesion::class, 'id_acompanamiento_sesiones', 'id_acompanamiento_sesiones');
    }

    public function ficha(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'id_courses');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->tipo === 'foto' && $this->archivo
            ? asset('storage/' . $this->archivo)
            : $this->enlace;
    }
}
