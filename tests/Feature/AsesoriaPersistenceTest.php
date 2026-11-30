<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ControlECP\Entities\Asesoria;
use Modules\ControlECP\Entities\AsesoriaEstadoHistorial;
use Modules\ControlECP\Services\AsesoriaEstadoService;
use Tests\TestCase;

class AsesoriaPersistenceTest extends TestCase
{
    public function test_migration_adds_evidence_fields_and_backfills_current_state(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('asesorias', function (Blueprint $table) {
            $table->id('id_asesoria');
            $table->unsignedBigInteger('id_usuario_registro');
            $table->enum('estado', ['Solicitada', 'Programada', 'Realizada', 'Cancelada'])->default('Solicitada');
            $table->dateTime('fecha_solicitud');
        });
        Schema::create('asesoria_historial', function (Blueprint $table) {
            $table->id('id_asesoria_historial');
            $table->enum('accion', ['Reprogramo', 'Cancelo']);
        });

        DB::table('users')->insert(['id' => 3]);
        DB::table('asesorias')->insert([
            'id_asesoria' => 11,
            'id_usuario_registro' => 3,
            'estado' => 'Realizada',
            'fecha_solicitud' => '2026-01-01 10:00:00',
        ]);

        $migration = require base_path('Modules/ControlECP/Database/Migrations/2026_11_29_000003_add_evidence_and_status_history_to_asesorias.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumns('asesorias', [
            'fecha_realizacion',
            'evidencia_ruta',
            'evidencia_descripcion',
        ]));
        $this->assertDatabaseHas('asesoria_estado_historial', [
            'id_asesoria' => 11,
            'estado_anterior' => null,
            'estado_nuevo' => 'Realizada',
            'motivo' => 'Este es el primer estado guardado de esta asesoría. No hay cambios anteriores registrados.',
        ]);

        $asesoria = new Asesoria();
        $asesoria->id_asesoria = 11;
        app(AsesoriaEstadoService::class)->registrar(
            $asesoria,
            'Programada',
            'Realizada',
            3,
            'Finalizada por el instructor.'
        );

        $this->assertDatabaseHas('asesoria_estado_historial', [
            'id_asesoria' => 11,
            'id_usuario' => 3,
            'estado_anterior' => 'Programada',
            'estado_nuevo' => 'Realizada',
            'motivo' => 'Finalizada por el instructor.',
        ]);
    }

    public function test_legacy_migration_message_is_simplified_for_display(): void
    {
        $evento = new AsesoriaEstadoHistorial([
            'motivo' => 'Estado actual al migrar; no hay trazabilidad previa disponible.',
        ]);

        $this->assertSame(
            'Este es el primer estado guardado de esta asesoría. No hay cambios anteriores registrados.',
            $evento->motivoParaMostrar()
        );

        $evento->motivo = 'Reprogramada por solicitud del aprendiz.';
        $this->assertSame('Reprogramada por solicitud del aprendiz.', $evento->motivoParaMostrar());
    }
}
