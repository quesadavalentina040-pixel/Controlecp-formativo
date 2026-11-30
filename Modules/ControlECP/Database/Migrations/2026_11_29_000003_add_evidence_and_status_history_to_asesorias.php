<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asesoria_historial', function (Blueprint $table) {
            $table->enum('accion', ['Reprogramo', 'Cancelo', 'Acepto', 'Rechazo'])->change();
        });

        Schema::table('asesorias', function (Blueprint $table) {
            $table->dateTime('fecha_realizacion')->nullable();
            $table->string('evidencia_ruta', 500)->nullable();
            $table->text('evidencia_descripcion')->nullable();
        });

        Schema::create('asesoria_estado_historial', function (Blueprint $table) {
            $table->id('id_asesoria_estado_historial');
            $table->foreignId('id_asesoria')
                ->constrained('asesorias', 'id_asesoria')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20);
            $table->text('motivo')->nullable();
            $table->dateTime('fecha');
            $table->timestamps();
            $table->index(['id_asesoria', 'fecha']);
        });

        DB::table('asesorias')
            ->select(['id_asesoria', 'id_usuario_registro', 'estado'])
            ->orderBy('id_asesoria')
            ->chunkById(500, function ($asesorias) {
                $ahora = now();
                $eventos = $asesorias->map(fn ($asesoria) => [
                    'id_asesoria' => $asesoria->id_asesoria,
                    'id_usuario' => $asesoria->id_usuario_registro,
                    'estado_anterior' => null,
                    'estado_nuevo' => $asesoria->estado,
                    'motivo' => 'Este es el primer estado guardado de esta asesoría. No hay cambios anteriores registrados.',
                    'fecha' => $ahora,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ])->all();

                if ($eventos) {
                    DB::table('asesoria_estado_historial')->insert($eventos);
                }
            }, 'id_asesoria');
    }

    public function down(): void
    {
        Schema::dropIfExists('asesoria_estado_historial');

        Schema::table('asesorias', function (Blueprint $table) {
            $table->dropColumn(['fecha_realizacion', 'evidencia_ruta', 'evidencia_descripcion']);
        });
    }
};
