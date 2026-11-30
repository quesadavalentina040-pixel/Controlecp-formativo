<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('certificaciones', 'actividades_ids')) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->text('actividades_ids')->nullable()->after('estado');
            });
        }

        $certificaciones = DB::table('certificaciones')->get([
            'id_certificaciones',
            'id_courses',
            'id_momentos',
        ]);

        foreach ($certificaciones as $certificacion) {
            $actividadesIds = DB::table('actividades')
                ->where('id_momentos', $certificacion->id_momentos)
                ->where('estado', '!=', 'Inactivo')
                ->orderBy('id_actividades')
                ->pluck('id_actividades')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            DB::table('certificaciones')
                ->where('id_certificaciones', $certificacion->id_certificaciones)
                ->update(['actividades_ids' => json_encode($actividadesIds)]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('certificaciones', 'actividades_ids')) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->dropColumn('actividades_ids');
            });
        }
    }
};
