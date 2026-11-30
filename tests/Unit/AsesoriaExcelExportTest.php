<?php

namespace Tests\Unit;

use Illuminate\Support\Collection;
use Modules\ControlECP\Services\AsesoriaExcelExport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AsesoriaExcelExportTest extends TestCase
{
    public function test_xlsx_download_contains_rows_total_and_literal_text_values(): void
    {
        $response = app(AsesoriaExcelExport::class)->descargar(
            new Collection([[7, '=1+1']]),
            'reporte_asesorias.xlsx',
            ['Estado' => 'Realizada', 'Ficha' => 'FICHA-7']
        );

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('reporte_asesorias.xlsx', $response->headers->get('Content-Disposition'));

        ob_start();
        $response->sendContent();
        $contenido = ob_get_clean();
        $rutaTemporal = tempnam(sys_get_temp_dir(), 'asesoria-xlsx-');

        try {
            file_put_contents($rutaTemporal, $contenido);
            $libro = IOFactory::load($rutaTemporal);
            $hoja = $libro->getActiveSheet();

            $this->assertSame('Reporte de asesorías', $hoja->getCell('A1')->getValue());
            $this->assertStringContainsString('Estado: Realizada', $hoja->getCell('A3')->getValue());
            $this->assertSame('ID', $hoja->getCell('A5')->getValue());
            $this->assertSame(7, $hoja->getCell('A6')->getValue());
            $this->assertSame('=1+1', $hoja->getCell('B6')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $hoja->getCell('B6')->getDataType());
            $this->assertSame('Total de asesorías', $hoja->getCell('A8')->getValue());
            $this->assertSame(1, $hoja->getCell('B8')->getValue());
            $this->assertSame('39A900', $hoja->getStyle('A5')->getFill()->getStartColor()->getRGB());
        } finally {
            unlink($rutaTemporal);
        }
    }
}
