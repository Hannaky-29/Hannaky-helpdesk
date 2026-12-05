
<?php
session_start();

if (!isset($_SESSION['id_usuario']) || ($_SESSION['rol'] ?? '') !== 'Administrador') {
    http_response_code(403);
    exit('No tienes permiso para exportar estos reportes.');
}

require __DIR__ . '/vendor/autoload.php';

$conexion = require __DIR__ . '/config/database.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function escaparPDF($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

try {
    // Indicadores generales.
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

    // Estados.
    $estados = $conexion->query(
        "SELECT e.nombre, COUNT(t.id_ticket) AS cantidad
         FROM estados e
         LEFT JOIN tickets t ON e.id_estado = t.id_estado
         GROUP BY e.id_estado, e.nombre
         ORDER BY e.id_estado"
    )->fetchAll();

    // Prioridades.
    $prioridades = $conexion->query(
        "SELECT p.nombre, COUNT(t.id_ticket) AS cantidad
         FROM prioridades p
         LEFT JOIN tickets t ON p.id_prioridad = t.id_prioridad
         GROUP BY p.id_prioridad, p.nombre, p.nivel
         ORDER BY p.nivel"
    )->fetchAll();

    // Categorías.
    $categorias = $conexion->query(
        "SELECT c.nombre, COUNT(t.id_ticket) AS cantidad
         FROM categorias c
         LEFT JOIN tickets t ON c.id_categoria = t.id_categoria
         GROUP BY c.id_categoria, c.nombre
         ORDER BY cantidad DESC, c.nombre"
    )->fetchAll();

    // Técnicos.
    $tecnicos = $conexion->query(
        "SELECT u.nombre, COUNT(t.id_ticket) AS cantidad
         FROM usuarios u
         LEFT JOIN tickets t ON u.id_usuario = t.id_tecnico
         WHERE u.id_rol = 2
         GROUP BY u.id_usuario, u.nombre
         ORDER BY cantidad DESC, u.nombre"
    )->fetchAll();

    // Actividad mensual.
    $actividad = $conexion->query(
        "SELECT
            DATE_FORMAT(fecha_creacion, '%m/%Y') AS mes,
            COUNT(*) AS cantidad
         FROM tickets
         WHERE fecha_creacion >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
         GROUP BY DATE_FORMAT(fecha_creacion, '%Y-%m'),
                  DATE_FORMAT(fecha_creacion, '%m/%Y')
         ORDER BY MIN(fecha_creacion)"
    )->fetchAll();

    // Construcción del documento.
    $html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">

        <style>
            @page {
                margin: 35px 40px;
            }

            body {
                font-family: DejaVu Sans, sans-serif;
                color: #202938;
                font-size: 11px;
            }

            .encabezado {
                background-color: #172554;
                color: white;
                padding: 20px;
                text-align: center;
            }

            .encabezado h1 {
                margin: 0;
                font-size: 22px;
            }

            .encabezado p {
                margin: 6px 0 0;
                color: #dbeafe;
            }

            .fecha {
                text-align: right;
                color: #64748b;
                margin: 15px 0;
            }

            h2 {
                color: #2563eb;
                font-size: 15px;
                margin-top: 24px;
                margin-bottom: 10px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 16px;
            }

            th {
                background-color: #2563eb;
                color: white;
                text-align: left;
                padding: 9px;
            }

            td {
                border-bottom: 1px solid #e2e8f0;
                padding: 8px;
            }

            .indicadores td:first-child {
                font-weight: bold;
            }

            .total {
                font-size: 17px;
                font-weight: bold;
                color: #2563eb;
            }

            .pie {
                text-align: center;
                color: #94a3b8;
                font-size: 9px;
                margin-top: 25px;
            }
        </style>
    </head>

    <body>

        <div class="encabezado">
            <h1>Hannaky HelpDesk</h1>
            <p>Reporte general del sistema</p>
        </div>

        <div class="fecha">
            Generado el ' . date('d/m/Y H:i') . '
        </div>

        <h2>Resumen general</h2>

        <table class="indicadores">
            <thead>
                <tr>
                    <th>Indicador</th>
                    <th>Cantidad</th>
                </tr>
            </thead>
            <tbody>';

    $indicadores = [
        'Total de tickets' => (int) $resumen['total'],
        'Abiertos' => (int) $resumen['abiertos'],
        'Pendientes' => (int) $resumen['pendientes'],
        'En proceso' => (int) $resumen['en_proceso'],
        'Resueltos' => (int) $resumen['resueltos'],
        'Cerrados' => (int) $resumen['cerrados']
    ];

    foreach ($indicadores as $nombre => $cantidad) {
        $html .= '
            <tr>
                <td>' . escaparPDF($nombre) . '</td>
                <td class="total">' . $cantidad . '</td>
            </tr>';
    }

    $html .= '
            </tbody>
        </table>';

    // Función para crear tablas.
    $crearTabla = function (
        string $titulo,
        string $encabezado,
        array $registros,
        string $campo
    ): string {

        $contenido = '<h2>' . escaparPDF($titulo) . '</h2>';

        $contenido .= '
            <table>
                <thead>
                    <tr>
                        <th>' . escaparPDF($encabezado) . '</th>
                        <th>Cantidad</th>
                    </tr>
                </thead>
                <tbody>';

        if (empty($registros)) {
            $contenido .= '
                <tr>
                    <td colspan="2">No hay registros disponibles.</td>
                </tr>';
        } else {
            foreach ($registros as $registro) {
                $contenido .= '
                    <tr>
                        <td>' . escaparPDF($registro['nombre'] ?? $registro['mes']) . '</td>
                        <td>' . (int) $registro[$campo] . '</td>
                    </tr>';
            }
        }

        $contenido .= '
                </tbody>
            </table>';

        return $contenido;
    };

    $html .= $crearTabla(
        'Tickets por estado',
        'Estado',
        $estados,
        'cantidad'
    );

    $html .= $crearTabla(
        'Tickets por prioridad',
        'Prioridad',
        $prioridades,
        'cantidad'
    );

    $html .= $crearTabla(
        'Tickets por categoría',
        'Categoría',
        $categorias,
        'cantidad'
    );

    $html .= $crearTabla(
        'Tickets por técnico',
        'Técnico',
        $tecnicos,
        'cantidad'
    );

    $html .= $crearTabla(
        'Actividad de los últimos seis meses',
        'Mes',
        $actividad,
        'cantidad'
    );

    $html .= '
        <div class="pie">
            Hannaky HelpDesk - Informe generado automáticamente.
        </div>

    </body>
    </html>';

    $opciones = new Options();
    $opciones->set('isRemoteEnabled', false);
    $opciones->set('defaultFont', 'DejaVu Sans');

    $pdf = new Dompdf($opciones);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();

    $nombreArchivo = 'HannakyHelpDesk_Reportes_' . date('Y-m-d_H-i-s') . '.pdf';

    $pdf->stream($nombreArchivo, [
        'Attachment' => true
    ]);

    exit;

} catch (Throwable $e) {
    error_log('Error al exportar PDF: ' . $e->getMessage());
    http_response_code(500);
    exit('No fue posible generar el archivo PDF.');
}
