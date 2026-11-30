<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Momento extends Model
{
    use SoftDeletes;

    protected $table = 'momentos';
    protected $primaryKey = 'id_momentos';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'nombre',
        'descripcion',
        'icono',
        'color',
        'orden',
        'estado',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    // ── Relaciones ────────────────────────────────────────────
    /**
     * Actividades pedagógicas de este momento.
     */
    public function actividades()
    {
        return $this->hasMany(ActividadEcp::class, 'id_momentos')
                    ->orderBy('numero');
    }

    /**
     * Solo las actividades activas.
     */
    public function actividadesActivas()
    {
        return $this->hasMany(ActividadEcp::class, 'id_momentos')
                    ->where('estado', 'Activo')
                    ->orderBy('numero');
    }

    // ── Scopes ────────────────────────────────────────────────
    public function scopeActivos($query)
    {
        return $query->where('estado', 'Activo');
    }
}
