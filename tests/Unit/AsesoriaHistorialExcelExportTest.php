<?php

namespace Tests\Unit;

use Illuminate\Support\Collection;
use Modules\ControlECP\Services\AsesoriaHistorialExcelExport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AsesoriaHistorialExcelExportTest extends TestCase
{
    public function test_xlsx_contains_filtered_history_and_statistics_as_literal_data(): void
    {
        $response = app(AsesoriaHistorialExcelExport::class)->descargar([
            'asesorias' => [[
                'fecha' => '03/11/2026',
                'horaInicio' => '9:00 a. m.',
                'horaFin' => '10:00 a. m.',
                'aprendiz' => '=No es fórmula',
                'ficha' => 'FICHA-50',
                'categoria' => 'Psicológica',
                'instructor' => 'Instructor de prueba',
                'estado' => 'Realizada',
                'evidencia' => ['descripcion' => 'Archivo de soporte'],
                'historial' => [[
                    'anterior' => null,
                    'nuevo' => 'Solicitada',
                    'fecha' => '03/11/2026 8:00 a. m.',
                    'motivo' => 'Inicio',
                    'usuario' => 'Sistema',
                ]],
            ]],
            'estadisticas' => new Collection([[
                'etiqueta' => 'Noviembre 2026',
                'total' => 1,
                'porcentaje' => 100.0,
            ]]),
            'totalFiltrado' => 1,
            'agrupacion' => 'mes',
            'categorias' => [['id' => 7, 'nombre' => 'Psicológica']],
            'fichas' => [['id' => 50, 'codigo' => 'FICHA-50']],
            'filtros' => [
                'periodo' => 'mes',
                'fecha' => '2026-11-03',
                'ficha_id' => 50,
                'categoria_id' => 7,
                'estado' => 'Realizada',
            ],
        ], 'historial_asesorias.xlsx');

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );

        ob_start();
        $response->sendContent();
        $contenido = ob_get_clean();
        $rutaTemporal = tempnam(sys_get_temp_dir(), 'asesoria-historial-xlsx-');

        try {
            file_put_contents($rutaTemporal, $contenido);
            $libro = IOFactory::load($rutaTemporal);
            $hojaHistorial = $libro->getSheetByName('Solicitudes');
            $hojaEstadisticas = $libro->getSheetByName('Estadísticas');

            $this->assertSame('Historial de asesorías', $hojaHistorial->getCell('A1')->getValue());
            $this->assertStringContainsString('Ficha: FICHA-50', $hojaHistorial->getCell('A3')->getValue());
            $this->assertSame('=No es fórmula', $hojaHistorial->getCell('C6')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $hojaHistorial->getCell('C6')->getDataType());
            $this->assertSame('Realizada', $hojaHistorial->getCell('G6')->getValue());
            $this->assertSame('Historial de estados', $hojaHistorial->getCell('I5')->getValue());
            $this->assertSame('Noviembre 2026', $hojaEstadisticas->getCell('A6')->getValue());
            $this->assertSame(100.0, $hojaEstadisticas->getCell('C6')->getValue());
        } finally {
            unlink($rutaTemporal);
        }
    }
}
