<?php

namespace Modules\ControlECP\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\ControlECP\Entities\Momento;
use Modules\ControlECP\Entities\ActividadEcp;

class MomentoSeeder extends Seeder
{
    public function run(): void
    {
        // ── Momento 1: Autoconciencia ─────────────────────────
        $m1 = Momento::updateOrCreate(
            ['nombre' => 'Autoconciencia'],
            [
                'descripcion' => 'Introspección, reconocimiento de emociones, autorreflexión y construcción del proyecto de vida.',
                'icono'       => 'fa-brain',
                'color'       => '#39A900',
                'orden'       => 1,
                'estado'      => 'Activo',
            ]
        );

        $actividadesM1 = [
            ['01', 'Reconocimiento y Gestión Emocional', 'Identificar la rueda de emociones y técnicas de autorregulación emocional en el contexto formativo del aprendiz SENA.'],
            ['02', 'Taller de Autorreflexión y Autoconcepto', 'Explorar la percepción personal, fortalezas individuales y áreas de mejora desde una mirada formativa constructiva.'],
            ['03', 'Proyecto de Vida y Sueños Integrales', 'Diseñar metas personales y profesionales a corto, mediano y largo plazo alineadas con el perfil SENA.'],
            ['04', 'Identificación de Fortalezas y Oportunidades', 'Construir la Matriz DOFA personal aplicada al contexto laboral y formativo del entorno SENA.'],
            ['05', 'Expresión Asertiva de Sentimientos', 'Desarrollar la capacidad de comunicar emociones de manera clara, respetuosa y asertiva en el entorno formativo.'],
            ['06', 'Mapeo Corporal y Autocuidado', 'Reconocer somatizaciones del estrés y promover hábitos de salud mental y autocuidado integral.'],
            ['07', 'Control del Estrés e Impulsos', 'Aplicar técnicas de respiración consciente y mindfulness básico para el manejo del estrés en contextos académicos y laborales.'],
            ['08', 'Historia Personal y Raíces Culturales', 'Valorar el origen cultural, la historia familiar y su impacto en la construcción de la identidad del aprendiz.'],
            ['09', 'Principios, Valores y Ética Personal', 'Alinear los valores personales con el entorno laboral, institucional y el perfil del egresado SENA.'],
            ['10', 'Compromiso Conmigo Mismo', 'Formalizar la carta de compromiso personal y el plan de acción formativo para la ruta ECP.'],
        ];

        foreach ($actividadesM1 as $a) {
            ActividadEcp::updateOrCreate(
                ['id_momentos' => $m1->id, 'numero' => $a[0]],
                ['nombre' => $a[1], 'objetivo' => $a[2], 'estado' => 'Activo']
            );
        }

        // ── Momento 2: Convivencia ────────────────────────────
        $m2 = Momento::updateOrCreate(
            ['nombre' => 'Convivencia'],
            [
                'descripcion' => 'Fomento de la empatía, trabajo en equipo, escucha activa y construcción comunitaria.',
                'icono'       => 'fa-people-holding-hands',
                'color'       => '#0070B8',
                'orden'       => 2,
                'estado'      => 'Activo',
            ]
        );

        $actividadesM2 = [
            ['01', 'Círculos de Diálogo y Empatía', 'Desarrollar la escucha activa, la empatía y el diálogo respetuoso en la comunidad formativa del Centro.'],
            ['02', 'Dinámicas de Trabajo Colaborativo', 'Fortalecer la confianza grupal y las habilidades de trabajo en equipo en contextos de alta diversidad.'],
            ['03', 'Comunicación No Violenta (CNV)', 'Aplicar el lenguaje integrador de Rosenberg para transformar patrones comunicativos agresivos o pasivos.'],
            ['04', 'Acuerdos de Convivencia y Respeto', 'Construir colectivamente normas de convivencia grupales, pactos de respeto y protocolo de manejo de conflictos internos.'],
        ];

        foreach ($actividadesM2 as $a) {
            ActividadEcp::updateOrCreate(
                ['id_momentos' => $m2->id, 'numero' => $a[0]],
                ['nombre' => $a[1], 'objetivo' => $a[2], 'estado' => 'Activo']
            );
        }

        // ── Momento 3: Resolución ─────────────────────────────
        $m3 = Momento::updateOrCreate(
            ['nombre' => 'Resolución'],
            [
                'descripcion' => 'Estrategias, herramientas y mediación pacífica para la gestión y transformación de conflictos.',
                'icono'       => 'fa-scale-balanced',
                'color'       => '#6A1B9A',
                'orden'       => 3,
                'estado'      => 'Activo',
            ]
        );

        $actividadesM3 = [
            ['01', 'Taller de Mediación Pacífica', 'Desarrollar herramientas prácticas para intervenir como mediadores neutrales en conflictos del entorno formativo.'],
            ['02', 'Negociación y Estrategias Ganar-Ganar', 'Aplicar técnicas de negociación basada en intereses (Harvard) para llegar a acuerdos sostenibles y equitativos.'],
            ['03', 'Estudio de Casos y Juego de Roles', 'Simular situaciones reales de tensión en entornos laborales del SENA para desarrollar respuestas asertivas y pacíficas.'],
            ['04', 'Plan de Acción y Pactos de Paz', 'Cerrar el proceso formativo ECP con evaluación integral, elaboración del plan de paz personal y certificación.'],
        ];

        foreach ($actividadesM3 as $a) {
            ActividadEcp::updateOrCreate(
                ['id_momentos' => $m3->id, 'numero' => $a[0]],
                ['nombre' => $a[1], 'objetivo' => $a[2], 'estado' => 'Activo']
            );
        }
    }
}
