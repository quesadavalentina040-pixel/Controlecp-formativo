<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcompanamientoRecurso extends Model
{
    protected $table = 'acompanamiento_recursos';
    protected $primaryKey = 'id_acompanamiento_recurso';

    protected $fillable = [
        'id_acompanamientos',
        'id_inventario',
        'cantidad',
    ];

    protected $casts = [
        'cantidad' => 'integer',
    ];

    public function acompanamiento(): BelongsTo
    {
        return $this->belongsTo(AcompanamientoPedagogico::class, 'id_acompanamientos', 'id_acompanamientos');
    }

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class, 'id_inventario', 'id_inventario');
    }
}
