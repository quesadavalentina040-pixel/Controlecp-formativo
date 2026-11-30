<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;

class OpcionPregunta extends Model
{
    protected $table = 'opciones_pregunta';
    protected $primaryKey = 'id_opciones_pregunta';
    public $timestamps = false;
    protected $appends = ['id'];

    protected $fillable = [
        'id_pregunta',
        'texto',
        'orden',
    ];

    protected $casts = [
        'orden' => 'integer',
    ];

    public function getIdAttribute(): ?int
    {
        return isset($this->attributes[$this->primaryKey]) ? (int) $this->attributes[$this->primaryKey] : null;
    }

    public function pregunta()
    {
        return $this->belongsTo(Pregunta::class, 'id_pregunta', 'id_pregunta');
    }
}
