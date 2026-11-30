<?php

namespace Modules\ControlECP\Services;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AsesoriaExcelExport
{
    public function descargar(Collection $filas, string $nombreArchivo, array $filtros = [])
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Asesorias');
        $sheet->getTabColor()->setRGB('39A900');
        $sheet->mergeCells('A1:Q1');
        $sheet->setCellValue('A1', 'Reporte de asesorías');
        $sheet->mergeCells('A2:Q2');
        $sheet->setCellValue('A2', 'Generado el ' . now()->format('d/m/Y g:i a'));
        $sheet->mergeCells('A3:Q3');
        $resumenFiltros = collect($filtros)
            ->map(fn ($valor, $etiqueta) => $etiqueta . ': ' . $valor)
            ->implode('  |  ');
        $sheet->setCellValue('A3', 'Filtros seleccionados en el reporte: ' . ($resumenFiltros ?: 'Todos'));
        $sheet->fromArray([
            [
                'ID', 'Aprendiz', 'Documento', 'Correo', 'Ficha', 'Categoría',
                'Instructor', 'Fecha', 'Hora inicio', 'Hora fin', 'Estado',
                'Motivo', 'Fecha de solicitud', 'Fecha de realización',
                'Descripción de evidencia', 'Cancelado por', 'Motivo de cancelación',
            ],
        ], null, 'A5');

        foreach ($filas->values() as $indice => $fila) {
            $numeroFila = $indice + 6;
            foreach ($fila as $indiceColumna => $valor) {
                $celda = Coordinate::stringFromColumnIndex($indiceColumna + 1) . $numeroFila;
                if (is_int($valor) || is_float($valor)) {
                    $sheet->setCellValueExplicit($celda, $valor, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
                }
            }
        }

        $ultimaFilaDatos = $filas->count() + 5;
        $filaTotal = $ultimaFilaDatos + 2;
        $sheet->getStyle('A1:Q1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '001A29']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A2:Q3')->applyFromArray([
            'font' => ['color' => ['rgb' => '475569'], 'size' => 10],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('A5:Q5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '39A900']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        $sheet->getStyle('A5:Q' . max($ultimaFilaDatos, 5))->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_HAIR)
            ->getColor()->setRGB('D9E2E8');
        if ($filas->isNotEmpty()) {
            $sheet->getStyle('A6:Q' . $ultimaFilaDatos)->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);
            foreach (range(6, $ultimaFilaDatos) as $fila) {
                if (($fila - 6) % 2 === 1) {
                    $sheet->getStyle('A' . $fila . ':Q' . $fila)->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F4F8FA');
                }
            }

            $coloresEstado = [
                'Solicitada' => ['FFF0E1', 'B45309'],
                'Programada' => ['E6F0FF', '1D4ED8'],
                'Realizada' => ['E8F5E9', '2E7D32'],
                'Rechazada' => ['FDECEC', 'C62828'],
                'Cancelada' => ['EFEBE9', '6D4C41'],
            ];
            foreach ($filas->values() as $indice => $fila) {
                $estado = $fila[10] ?? '';
                if (isset($coloresEstado[$estado])) {
                    $numeroFila = $indice + 6;
                    [$fondo, $texto] = $coloresEstado[$estado];
                    $sheet->getStyle('K' . $numeroFila)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => $texto]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fondo]],
                    ]);
                }
            }
        }

        $sheet->setAutoFilter('A5:Q' . max($ultimaFilaDatos, 5));
        $sheet->freezePane('A6');
        $sheet->setCellValue('A' . $filaTotal, 'Total de asesorías');
        $sheet->setCellValue('B' . $filaTotal, $filas->count());
        $sheet->getStyle('A' . $filaTotal . ':Q' . $filaTotal)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '001A29']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F5E9']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(32);
        $sheet->getRowDimension(5)->setRowHeight(34);
        $sheet->getStyle('A1:Q' . $filaTotal)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $anchos = [10, 28, 18, 32, 14, 22, 28, 14, 16, 16, 16, 36, 22, 22, 38, 24, 36];
        foreach ($anchos as $indice => $ancho) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($indice + 1))->setWidth($ancho);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            static fn () => $writer->save('php://output'),
            $nombreArchivo,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
