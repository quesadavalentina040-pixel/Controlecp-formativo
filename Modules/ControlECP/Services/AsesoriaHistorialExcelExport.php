<?php

namespace Modules\ControlECP\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AsesoriaHistorialExcelExport
{
    public function descargar(array $datos, string $nombreArchivo)
    {
        $spreadsheet = new Spreadsheet();
        $resumenFiltros = $this->resumenFiltros($datos);
        $asesorias = collect($datos['asesorias'])->map(function (array $asesoria) {
            $historial = collect($asesoria['historial'] ?? [])
                ->map(function (array $evento) {
                    $transicion = ($evento['anterior'] ?: 'Inicio') . ' → ' . $evento['nuevo'];
                    $detalles = array_filter([
                        $evento['fecha'] ?? null,
                        $evento['motivo'] ?? null,
                        !empty($evento['usuario']) ? 'Por ' . $evento['usuario'] : null,
                    ]);

                    return $transicion . ($detalles ? "\n" . implode(' · ', $detalles) : '');
                })
                ->implode("\n\n");
            $evidencia = $asesoria['evidencia'] ?? null;

            $horaInicio = $asesoria['horaInicio'] ?? '';
            $horaFin = $asesoria['horaFin'] ?? '';

            return [
                $asesoria['fecha'] ?? '',
                $horaInicio && $horaFin ? $horaInicio . ' – ' . $horaFin : ($horaInicio ?: $horaFin),
                $asesoria['aprendiz'] ?? '',
                $asesoria['ficha'] ?? '',
                $asesoria['categoria'] ?? '',
                $asesoria['instructor'] ?? '',
                $asesoria['estado'] ?? '',
                $evidencia
                    ? 'Disponible' . (!empty($evidencia['descripcion']) ? ': ' . $evidencia['descripcion'] : '')
                    : 'Sin evidencia',
                $historial ?: 'Sin cambios anteriores',
            ];
        })->values();

        $this->prepararHoja(
            $spreadsheet->getActiveSheet(),
            'Solicitudes',
            'Historial de asesorías',
            $resumenFiltros,
            ['Fecha', 'Horario', 'Aprendiz', 'Ficha', 'Categoría', 'Instructor responsable', 'Estado actual', 'Evidencia', 'Historial de estados'],
            $asesorias->all(),
            (int) ($datos['totalFiltrado'] ?? $asesorias->count()),
            [14, 25, 30, 16, 24, 30, 18, 38, 60],
            6
        );

        $estadisticas = collect($datos['estadisticas'])->map(fn (array $dato) => [
            $dato['etiqueta'],
            (int) $dato['total'],
            (float) $dato['porcentaje'],
        ])->values();
        $hojaEstadisticas = $spreadsheet->createSheet();
        $this->prepararHoja(
            $hojaEstadisticas,
            'Estadísticas',
            'Estadísticas de solicitudes',
            $resumenFiltros,
            ['Agrupación', 'Solicitudes', 'Porcentaje'],
            $estadisticas->all(),
            (int) ($datos['totalFiltrado'] ?? 0),
            [36, 20, 20],
            0
        );
        if ($estadisticas->isNotEmpty()) {
            $hojaEstadisticas->getStyle('C6:C' . (5 + $estadisticas->count()))
                ->getNumberFormat()->setFormatCode('0.0"%"');
        }

        $spreadsheet->setActiveSheetIndex(0);
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            static fn () => $writer->save('php://output'),
            $nombreArchivo,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function prepararHoja(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        string $nombreHoja,
        string $titulo,
        string $resumenFiltros,
        array $encabezados,
        array $filas,
        int $total,
        array $anchos,
        int $columnaEstado
    ): void {
        $columnas = count($encabezados);
        $ultimaColumna = Coordinate::stringFromColumnIndex($columnas);
        $sheet->setTitle($nombreHoja);
        $sheet->getTabColor()->setRGB('39A900');
        $sheet->mergeCells('A1:' . $ultimaColumna . '1');
        $sheet->mergeCells('A2:' . $ultimaColumna . '2');
        $sheet->mergeCells('A3:' . $ultimaColumna . '3');
        $sheet->setCellValue('A1', $titulo);
        $sheet->setCellValue('A2', 'Generado el ' . str_replace(
            ['am', 'pm'],
            ['a. m.', 'p. m.'],
            now()->format('d/m/Y g:i a')
        ));
        $sheet->setCellValueExplicit(
            'A3',
            'Filtros seleccionados en el modal: ' . $resumenFiltros,
            DataType::TYPE_STRING
        );
        $sheet->setCellValue('A4', 'Total de solicitudes: ' . $total);
        $sheet->fromArray([$encabezados], null, 'A5');

        foreach ($filas as $indiceFila => $fila) {
            $numeroFila = $indiceFila + 6;
            foreach ($fila as $indiceColumna => $valor) {
                $celda = Coordinate::stringFromColumnIndex($indiceColumna + 1) . $numeroFila;
                if (is_int($valor) || is_float($valor)) {
                    $sheet->setCellValueExplicit($celda, $valor, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
                }
            }
        }

        $ultimaFilaDatos = max(5, 5 + count($filas));
        $filaTotal = $ultimaFilaDatos + 2;
        $sheet->getStyle('A1:' . $ultimaColumna . '1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '001A29']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A2:' . $ultimaColumna . '4')->applyFromArray([
            'font' => ['color' => ['rgb' => '475569'], 'size' => 10],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('A5:' . $ultimaColumna . '5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '39A900']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        if ($filas) {
            $sheet->getStyle('A6:' . $ultimaColumna . $ultimaFilaDatos)->applyFromArray([
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders' => [
                    'bottom' => [
                        'borderStyle' => Border::BORDER_HAIR,
                        'color' => ['rgb' => 'D9E2E8'],
                    ],
                ],
            ]);
            foreach (range(6, $ultimaFilaDatos) as $fila) {
                if (($fila - 6) % 2 === 1) {
                    $sheet->getStyle('A' . $fila . ':' . $ultimaColumna . $fila)->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F4F8FA');
                }
            }
            if ($columnaEstado > 0) {
                $coloresEstado = [
                    'Solicitada' => ['FFF0E1', 'B45309'],
                    'Programada' => ['E6F0FF', '1D4ED8'],
                    'Realizada' => ['E8F5E9', '2E7D32'],
                    'Rechazada' => ['FDECEC', 'C62828'],
                    'Cancelada' => ['EFEBE9', '6D4C41'],
                ];
                foreach ($filas as $indiceFila => $fila) {
                    $estado = $fila[$columnaEstado - 1] ?? '';
                    if (isset($coloresEstado[$estado])) {
                        [$fondo, $texto] = $coloresEstado[$estado];
                        $sheet->getStyle(Coordinate::stringFromColumnIndex($columnaEstado) . ($indiceFila + 6))
                            ->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => $texto]],
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fondo]],
                            ]);
                    }
                }
            }
        }

        $sheet->setAutoFilter('A5:' . $ultimaColumna . $ultimaFilaDatos);
        $sheet->freezePane('A6');
        $sheet->setCellValue('A' . $filaTotal, 'Total de solicitudes');
        $sheet->setCellValue('B' . $filaTotal, $total);
        $sheet->getStyle('A' . $filaTotal . ':' . $ultimaColumna . $filaTotal)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '001A29']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F5E9']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->getRowDimension(3)->setRowHeight(36);
        $sheet->getRowDimension(5)->setRowHeight(34);
        $sheet->getStyle('A1:' . $ultimaColumna . $filaTotal)
            ->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        foreach ($anchos as $indice => $ancho) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($indice + 1))->setWidth($ancho);
        }
    }

    private function resumenFiltros(array $datos): string
    {
        $filtros = $datos['filtros'] ?? [];
        $categoria = collect($datos['categorias'] ?? [])
            ->firstWhere('id', $filtros['categoria_id'] ?? null)['nombre'] ?? 'Todas';
        $ficha = collect($datos['fichas'] ?? [])
            ->firstWhere('id', $filtros['ficha_id'] ?? null)['codigo'] ?? ($filtros['ficha'] ?? 'Todas');
        $periodos = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes'];
        $agrupaciones = ['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes', 'ficha' => 'Ficha'];

        return collect([
            'Período' => $periodos[$filtros['periodo'] ?? ''] ?? 'Todos',
            'Fecha de referencia' => !empty($filtros['fecha'])
                ? Carbon::parse($filtros['fecha'])->format('d/m/Y')
                : 'No especificada',
            'Ficha' => $ficha,
            'Categoría' => $categoria,
            'Estado' => $filtros['estado'] ?? 'Todos',
            'Agrupación' => $agrupaciones[$datos['agrupacion'] ?? 'mes'] ?? 'Mes',
        ])->map(fn ($valor, $etiqueta) => $etiqueta . ': ' . $valor)->implode(' | ');
    }
}
