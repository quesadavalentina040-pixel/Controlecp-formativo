<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('certificaciones', 'responsable_tipo')) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->string('responsable_tipo', 20)->default('admin')->after('id_users_responsable');
            });
        }

        $indexes = Schema::getIndexes('certificaciones');
        $hasCourseIndex = collect($indexes)->contains(
            fn ($index) => $index['columns'] === ['id_courses']
        );
        if (!$hasCourseIndex) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->index('id_courses');
            });
        }

        $indexes = Schema::getIndexes('certificaciones');
        $hasOriginalUnique = collect($indexes)->contains(
            fn ($index) => $index['columns'] === ['id_courses', 'id_momentos'] && $index['unique']
        );
        if ($hasOriginalUnique) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->dropUnique(['id_courses', 'id_momentos']);
            });
        }

        DB::table('certificaciones')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('role_user as ru')
                    ->join('roles as r', 'r.id', '=', 'ru.role_id')
                    ->whereColumn('ru.user_id', 'certificaciones.id_users_responsable')
                    ->where('r.slug', 'controlecp.instructor');
            })
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('role_user as ru')
                    ->join('roles as r', 'r.id', '=', 'ru.role_id')
                    ->whereColumn('ru.user_id', 'certificaciones.id_users_responsable')
                    ->where('r.slug', 'controlecp.admin');
            })
            ->update(['responsable_tipo' => 'instructor']);

        $indexes = Schema::getIndexes('certificaciones');
        $hasRoleUnique = collect($indexes)->contains(
            fn ($index) => $index['columns'] === ['id_courses', 'id_momentos', 'responsable_tipo'] && $index['unique']
        );
        if (!$hasRoleUnique) {
            Schema::table('certificaciones', function (Blueprint $table) {
                $table->unique(['id_courses', 'id_momentos', 'responsable_tipo'], 'certificaciones_role_unique');
            });
        }
    }

    public function down(): void
    {
        $hasMultipleRoleRecords = DB::table('certificaciones')
            ->select('id_courses', 'id_momentos')
            ->groupBy('id_courses', 'id_momentos')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasMultipleRoleRecords) {
            throw new RuntimeException('Cannot roll back role-separated certifications while duplicate course/moment records exist.');
        }

        Schema::table('certificaciones', function (Blueprint $table) {
            $table->dropUnique('certificaciones_role_unique');
            $table->dropColumn('responsable_tipo');
            $table->unique(['id_courses', 'id_momentos']);
        });
    }
};
