
<?php

session_start();

// Verificar permisos.
if (
    !isset($_SESSION['id_usuario']) ||
    ($_SESSION['rol'] ?? '') !== 'Administrador'
) {
    http_response_code(403);
    exit('No tienes permiso para exportar estos reportes.');
}

require_once __DIR__ . '/vendor/autoload.php';

$conexion = require __DIR__ . '/config/database.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {

    // =====================================
    // CONSULTAR INFORMACION
    // =====================================

    // Resumen general.
    $consulta = $conexion->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN e.nombre = 'Abierto' THEN 1 ELSE 0 END) AS abiertos,
            SUM(CASE WHEN e.nombre = 'Pendiente' THEN 1 ELSE 0 END) AS pendientes,
            SUM(CASE WHEN e.nombre = 'En proceso' THEN 1 ELSE 0 END) AS en_proceso,
            SUM(CASE WHEN e.nombre = 'Resuelto' THEN 1 ELSE 0 END) AS resueltos,
            SUM(CASE WHEN e.nombre = 'Cerrado' THEN 1 ELSE 0 END) AS cerrados
         FROM tickets t
         INNER JOIN estados e ON t.id_estado = e.id_estado"
    );

    $resumen = $consulta->fetch();

    // Tickets por estado.
    $estados = $conexion->query(
        "SELECT e.nombre, COUNT(t.id_ticket) AS cantidad
         FROM estados e
         LEFT JOIN tickets t ON e.id_estado = t.id_estado
         GROUP BY e.id_estado, e.nombre
         ORDER BY e.id_estado"
    )->fetchAll();

    // Tickets por prioridad.
    $prioridades = $conexion->query(
        "SELECT p.nombre, COUNT(t.id_ticket) AS cantidad
         FROM prioridades p
         LEFT JOIN tickets t ON p.id_prioridad = t.id_prioridad
         GROUP BY p.id_prioridad, p.nombre, p.nivel
         ORDER BY p.nivel"
    )->fetchAll();

    // Tickets por categoría.
    $categorias = $conexion->query(
        "SELECT c.nombre, COUNT(t.id_ticket) AS cantidad
         FROM categorias c
         LEFT JOIN tickets t ON c.id_categoria = t.id_categoria
         GROUP BY c.id_categoria, c.nombre
         ORDER BY cantidad DESC, c.nombre"
    )->fetchAll();

    // Tickets por técnico.
    $tecnicos = $conexion->query(
        "SELECT
            u.nombre,
            COUNT(t.id_ticket) AS cantidad
         FROM usuarios u
         LEFT JOIN tickets t ON u.id_usuario = t.id_tecnico
         WHERE u.id_rol = 2
         GROUP BY u.id_usuario, u.nombre
         ORDER BY cantidad DESC, u.nombre"
    )->fetchAll();

    // Actividad mensual.
    $consulta = $conexion->query(
        "SELECT
            DATE_FORMAT(fecha_creacion, '%Y-%m') AS periodo,
            COUNT(*) AS cantidad
         FROM tickets
         WHERE fecha_creacion >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
         GROUP BY DATE_FORMAT(fecha_creacion, '%Y-%m')
         ORDER BY periodo"
    );

    $resultadosMensuales = $consulta->fetchAll();

    // Preparar los seis meses.
    $datosMensuales = [];

    for ($i = 5; $i >= 0; $i--) {
        $fecha = new DateTime('first day of this month');
        $fecha->modify("-$i months");

        $periodo = $fecha->format('Y-m');

        $datosMensuales[$periodo] = [
            'mes' => $fecha->format('m/Y'),
            'cantidad' => 0
        ];
    }

    foreach ($resultadosMensuales as $resultado) {
        if (isset($datosMensuales[$resultado['periodo']])) {
            $datosMensuales[$resultado['periodo']]['cantidad'] =
                (int) $resultado['cantidad'];
        }
    }

    $actividad = array_values($datosMensuales);

    // =====================================
    // CREAR ARCHIVO EXCEL
    // =====================================

    $excel = new Spreadsheet();

    $excel->getProperties()
        ->setCreator('Hannaky HelpDesk')
        ->setTitle('Reporte general de tickets')
        ->setSubject('Estadísticas de soporte técnico')
        ->setDescription('Reportes generales de Hannaky HelpDesk');

    // Estilo de encabezados.
    $estiloEncabezado = [
        'font' => [
            'bold' => true,
            'color' => ['rgb' => 'FFFFFF'],
            'size' => 11
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => '172554']
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER
        ],
        'borders' => [
            'bottom' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => '2563EB']
            ]
        ]
    ];

    // Función para configurar hojas.
    $configurarHoja = function ($hoja, string $titulo) use ($estiloEncabezado) {

        $hoja->setCellValue('A1', $titulo);

        $hoja->mergeCells('A1:B1');

        $hoja->getStyle('A1:B1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => '172554']
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER
            ]
        ]);

        $hoja->setCellValue('A3', 'Concepto');
        $hoja->setCellValue('B3', 'Cantidad');

        $hoja->getStyle('A3:B3')->applyFromArray($estiloEncabezado);

        $hoja->getColumnDimension('A')->setAutoSize(true);
        $hoja->getColumnDimension('B')->setAutoSize(true);

        $hoja->freezePane('A4');
    };

    // =====================================
    // HOJA 1: RESUMEN
    // =====================================

    $hoja = $excel->getActiveSheet();
    $hoja->setTitle('Resumen');

    $configurarHoja($hoja, 'Hannaky HelpDesk - Resumen general');

    $indicadores = [
        ['Total de tickets', (int) $resumen['total']],
        ['Abiertos', (int) $resumen['abiertos']],
        ['Pendientes', (int) $resumen['pendientes']],
        ['En proceso', (int) $resumen['en_proceso']],
        ['Resueltos', (int) $resumen['resueltos']],
        ['Cerrados', (int) $resumen['cerrados']]
    ];

    $fila = 4;

    foreach ($indicadores as $indicador) {
        $hoja->setCellValue('A' . $fila, $indicador[0]);
        $hoja->setCellValue('B' . $fila, $indicador[1]);
        $fila++;
    }

    // =====================================
    // FUNCION PARA CREAR HOJAS
    // =====================================

    $crearHoja = function (
        string $nombre,
        string $titulo,
        array $registros,
        string $campo
    ) use ($excel, $configurarHoja) {

        $hoja = $excel->createSheet();
        $hoja->setTitle($nombre);

        $configurarHoja($hoja, $titulo);

        $fila = 4;

        foreach ($registros as $registro) {
            $hoja->setCellValue(
                'A' . $fila,
                $registro['nombre']
            );

            $hoja->setCellValue(
                'B' . $fila,
                (int) $registro[$campo]
            );

            $fila++;
        }

        return $hoja;
    };

    // =====================================
    // HOJA 2: ESTADOS
    // =====================================

    $crearHoja(
        'Estados',
        'Tickets por estado',
        $estados,
        'cantidad'
    );

    // =====================================
    // HOJA 3: PRIORIDADES
    // =====================================

    $crearHoja(
        'Prioridades',
        'Tickets por prioridad',
        $prioridades,
        'cantidad'
    );

    // =====================================
    // HOJA 4: CATEGORIAS
    // =====================================

    $crearHoja(
        'Categorias',
        'Tickets por categoría',
        $categorias,
        'cantidad'
    );

    // =====================================
    // HOJA 5: TECNICOS
    // =====================================

    $crearHoja(
        'Tecnicos',
        'Tickets por técnico',
        $tecnicos,
        'cantidad'
    );

    // =====================================
    // HOJA 6: ACTIVIDAD MENSUAL
    // =====================================

    $hoja = $excel->createSheet();
    $hoja->setTitle('Actividad');

    $configurarHoja($hoja, 'Actividad de los últimos seis meses');

    $fila = 4;

    foreach ($actividad as $registro) {
        $hoja->setCellValue('A' . $fila, $registro['mes']);
        $hoja->setCellValue('B' . $fila, (int) $registro['cantidad']);
        $fila++;
    }

    // =====================================
    // APLICAR ESTILOS GENERALES
    // =====================================

    foreach ($excel->getAllSheets() as $hoja) {

        $ultimaFila = $hoja->getHighestRow();

        if ($ultimaFila >= 4) {
            $hoja->getStyle('A4:B' . $ultimaFila)->applyFromArray([
                'borders' => [
                    'bottom' => [
                        'borderStyle' => Border::BORDER_HAIR,
                        'color' => ['rgb' => 'D1D5DB']
                    ]
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER
                ]
            ]);

            $hoja->getStyle('B4:B' . $ultimaFila)
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $hoja->getRowDimension(1)->setRowHeight(30);
        $hoja->getRowDimension(3)->setRowHeight(24);

        $hoja->setAutoFilter('A3:B' . max(3, $ultimaFila));
    }

    // =====================================
    // DESCARGAR ARCHIVO
    // =====================================

    $nombreArchivo = 'HannakyHelpDesk_Reportes_' .
        date('Y-m-d_H-i-s') . '.xlsx';

    if (ob_get_length()) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Cache-Control: max-age=0');
    header('X-Content-Type-Options: nosniff');

    $writer = new Xlsx($excel);
    $writer->save('php://output');

    $excel->disconnectWorksheets();
    exit;

} catch (Throwable $e) {

    error_log('Error al exportar Excel: ' . $e->getMessage());

    if (!headers_sent()) {
        http_response_code(500);
    }

    exit('No fue posible generar el archivo Excel.');
}
