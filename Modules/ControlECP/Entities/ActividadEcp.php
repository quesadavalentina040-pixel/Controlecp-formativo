<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;

class ActividadEcp extends Model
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

    protected $casts = [
        'tiene_asistencia'=> 'boolean',
        'tiene_evidencia' => 'boolean',
    ];

    // ── Relaciones ────────────────────────────────────────────
    public function momento()
    {
        return $this->belongsTo(Momento::class, 'id_momentos', 'id_momentos');
    }

    public function encuesta()
    {
        return $this->belongsTo(Encuesta::class, 'id_encuesta', 'id_encuesta');
    }

    public function evidencias()
    {
        return $this->hasMany(EvidenciaEcp::class, 'id_actividades');
    }

    public function calificaciones()
    {
        return $this->hasMany(CalificacionEcp::class, 'id_actividades');
    }

    // ── Scopes ────────────────────────────────────────────────
    public function scopeActivos($query)
    {
        return $query->where('estado', 'Activo');
    }

    public function scopeFinalizados($query)
    {
        return $query->where('estado', 'Finalizado');
    }

    // ── Accessors ─────────────────────────────────────────────
    public function getPromedioEstrellaAttribute(): float
    {
        return round($this->calificaciones()->avg('estrellas') ?? 0, 1);
    }
}
