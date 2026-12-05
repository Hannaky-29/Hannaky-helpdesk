<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

$rol = $_SESSION['rol'] ?? '';
$nombre = $_SESSION['nombre'] ?? 'Usuario';

if ($rol !== 'Administrador') {
    header('Location: dashboard.php');
    exit;
}

$conexion = require __DIR__ . '/config/database.php';

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$totalTickets = 0;
$abiertos = 0;
$pendientes = 0;
$enProceso = 0;
$resueltos = 0;
$cerrados = 0;

$estados = [];
$prioridades = [];
$categorias = [];
$tecnicos = [];
$actividadMensual = [];
$errorReporte = '';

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

    $indicadores = $consulta->fetch();

    $totalTickets = (int) $indicadores['total'];
    $abiertos = (int) $indicadores['abiertos'];
    $pendientes = (int) $indicadores['pendientes'];
    $enProceso = (int) $indicadores['en_proceso'];
    $resueltos = (int) $indicadores['resueltos'];
    $cerrados = (int) $indicadores['cerrados'];

    // Tickets agrupados por estado.
    $consulta = $conexion->query(
        "SELECT e.nombre, COUNT(t.id_ticket) AS cantidad
         FROM estados e
         LEFT JOIN tickets t ON e.id_estado = t.id_estado
         GROUP BY e.id_estado, e.nombre
         ORDER BY e.id_estado"
    );

    $estados = $consulta->fetchAll();

    // Tickets agrupados por prioridad.
    $consulta = $conexion->query(
        "SELECT p.nombre, COUNT(t.id_ticket) AS cantidad
         FROM prioridades p
         LEFT JOIN tickets t ON p.id_prioridad = t.id_prioridad
         GROUP BY p.id_prioridad, p.nombre, p.nivel
         ORDER BY p.nivel"
    );

    $prioridades = $consulta->fetchAll();

    // Tickets agrupados por categoría.
    $consulta = $conexion->query(
        "SELECT c.nombre, COUNT(t.id_ticket) AS cantidad
         FROM categorias c
         LEFT JOIN tickets t ON c.id_categoria = t.id_categoria
         GROUP BY c.id_categoria, c.nombre
         ORDER BY cantidad DESC, c.nombre"
    );

    $categorias = $consulta->fetchAll();

    // Tickets asignados a cada técnico.
    $consulta = $conexion->query(
        "SELECT
            u.nombre,
            COUNT(t.id_ticket) AS cantidad
         FROM usuarios u
         LEFT JOIN tickets t ON u.id_usuario = t.id_tecnico
         WHERE u.id_rol = 2
         GROUP BY u.id_usuario, u.nombre
         ORDER BY cantidad DESC, u.nombre"
    );

    $tecnicos = $consulta->fetchAll();

    // Actividad de los últimos seis meses.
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

    // Preparar los seis meses para la gráfica.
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

    $actividadMensual = array_values($datosMensuales);

} catch (Throwable $e) {
    error_log('Error al cargar reportes: ' . $e->getMessage());
    $errorReporte = 'No fue posible cargar la información de los reportes.';
}

// Iniciales del usuario.
$iniciales = '';

foreach (array_slice(explode(' ', trim($nombre)), 0, 2) as $parte) {
    if ($parte !== '') {
        $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1));
    }
}

// Datos para las gráficas.
$datosEstados = [
    'labels' => array_column($estados, 'nombre'),
    'values' => array_map(
        'intval',
        array_column($estados, 'cantidad')
    )
];

$datosPrioridades = [
    'labels' => array_column($prioridades, 'nombre'),
    'values' => array_map(
        'intval',
        array_column($prioridades, 'cantidad')
    )
];

$datosMensuales = [
    'labels' => array_column($actividadMensual, 'mes'),
    'values' => array_map(
        'intval',
        array_column($actividadMensual, 'cantidad')
    )
];

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hannaky HelpDesk - Reportes</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/styles.css">

    <style>
        .report-card {
            background: var(--bs-body-bg, #fff);
            border: 1px solid rgba(128, 128, 128, 0.18);
            border-radius: 12px;
            padding: 22px;
            height: 100%;
        }

        .report-card h5 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 20px;
        }

        .report-chart {
            position: relative;
            height: 280px;
        }

        .report-number {
            font-size: 30px;
            font-weight: 800;
            margin-top: 8px;
        }

        .report-label {
            color: #858b98;
            font-size: 13px;
            font-weight: 600;
        }

        .report-table th {
            font-size: 13px;
            color: #858b98;
            font-weight: 700;
        }

        .report-table td {
            vertical-align: middle;
        }

        .report-section-title {
            font-size: 18px;
            font-weight: 800;
            margin: 28px 0 16px;
        }

        .report-empty {
            color: #858b98;
            text-align: center;
            padding: 25px;
        }

        .report-export-buttons {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 24px;
        }
    </style>
</head>

<body>

<aside class="sidebar" id="sidebar">

    <div class="sidebar-brand">
        <div class="brand-text">
            <span>Hannaky</span>
        </div>
        <div class="brand-sub">HELPDESK</div>
    </div>

    <nav class="nav flex-column">

        <a href="dashboard.php" class="nav-link">
            Dashboard
        </a>

        <a href="tickets.php" class="nav-link">
            Tickets
        </a>

        <a href="usuarios.php" class="nav-link">
            Usuarios
        </a>

        <a href="reportes.php" class="nav-link active">
            Reportes
        </a>

        <a href="configuracion.php" class="nav-link">
            Configuración
        </a>

    </nav>

    <a href="logout.php" class="logout-link">
        Cerrar sesión
    </a>

</aside>

<div
    id="sidebarOverlay"
    style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;"
></div>

<main class="main-content">

    <header class="top-header">

        <div class="d-flex align-items-center gap-3">

            <button class="hamburger" id="hamburgerBtn" type="button">
                Menú
            </button>

            <div class="page-title">
                <h1><span>Reportes</span></h1>
                <small>Estadísticas generales del sistema</small>
            </div>

        </div>

        <div class="user-info">

            <div class="avatar">
                <?= escapar($iniciales) ?>
            </div>

            <div class="user-details">
                <div class="name"><?= escapar($nombre) ?></div>
                <div class="role"><?= escapar($rol) ?></div>
            </div>

        </div>

    </header>

    <div class="content-area">

        <!-- Botones de exportación -->
        <div class="report-export-buttons">

            <a href="exportar-excel.php" class="btn btn-outline-success">
                Exportar a Excel
            </a>

            <a href="exportar-pdf.php" class="btn btn-outline-danger">
                Exportar a PDF
            </a>

        </div>

        <?php if ($errorReporte !== ''): ?>

            <div class="alert alert-danger">
                <?= escapar($errorReporte) ?>
            </div>

        <?php else: ?>

            <!-- Indicadores generales -->
            <div class="row g-4">

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-electric-blue">
                        <div class="kpi-label">Total Tickets</div>
                        <div class="report-number"><?= $totalTickets ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-raspberry-red">
                        <div class="kpi-label">Abiertos</div>
                        <div class="report-number"><?= $abiertos ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-amber-yellow">
                        <div class="kpi-label">Pendientes</div>
                        <div class="report-number"><?= $pendientes ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-electric-blue">
                        <div class="kpi-label">En proceso</div>
                        <div class="report-number"><?= $enProceso ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-emerald-green">
                        <div class="kpi-label">Resueltos</div>
                        <div class="report-number"><?= $resueltos ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <div class="kpi-card border-emerald-green">
                        <div class="kpi-label">Cerrados</div>
                        <div class="report-number"><?= $cerrados ?></div>
                    </div>
                </div>

            </div>

            <!-- Gráficas -->
            <h4 class="report-section-title">
                Estadísticas de Tickets
            </h4>

            <div class="row g-4">

                <div class="col-lg-6">

                    <div class="report-card">

                        <h5>Tickets por Estado</h5>

                        <div class="report-chart">
                            <canvas id="graficaEstados"></canvas>
                        </div>

                    </div>

                </div>

                <div class="col-lg-6">

                    <div class="report-card">

                        <h5>Tickets por Prioridad</h5>

                        <div class="report-chart">
                            <canvas id="graficaPrioridades"></canvas>
                        </div>

                    </div>

                </div>

                <div class="col-12">

                    <div class="report-card">

                        <h5>Actividad de los últimos seis meses</h5>

                        <div class="report-chart">
                            <canvas id="graficaMensual"></canvas>
                        </div>

                    </div>

                </div>

            </div>

            <!-- Tabla por categorías -->
            <h4 class="report-section-title">
                Tickets por Categoría
            </h4>

            <div class="report-card">

                <div class="table-responsive">

                    <table class="table table-hover report-table">

                        <thead>
                            <tr>
                                <th>Categoría</th>
                                <th>Total de Tickets</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($categorias)): ?>

                                <tr>
                                    <td colspan="2" class="report-empty">
                                        No hay categorías registradas.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($categorias as $categoria): ?>

                                    <tr>
                                        <td><?= escapar($categoria['nombre']) ?></td>
                                        <td>
                                            <strong>
                                                <?= (int) $categoria['cantidad'] ?>
                                            </strong>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <!-- Tabla por técnicos -->
            <h4 class="report-section-title">
                Tickets por Técnico
            </h4>

            <div class="report-card">

                <div class="table-responsive">

                    <table class="table table-hover report-table">

                        <thead>
                            <tr>
                                <th>Técnico</th>
                                <th>Tickets Asignados</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($tecnicos)): ?>

                                <tr>
                                    <td colspan="2" class="report-empty">
                                        No hay técnicos registrados.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($tecnicos as $tecnico): ?>

                                    <tr>
                                        <td><?= escapar($tecnico['nombre']) ?></td>
                                        <td>
                                            <strong>
                                                <?= (int) $tecnico['cantidad'] ?>
                                            </strong>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        <?php endif; ?>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="js/scripts.js"></script>

<script>
const datosEstados = <?= json_encode($datosEstados, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const datosPrioridades = <?= json_encode($datosPrioridades, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const datosMensuales = <?= json_encode($datosMensuales, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

// Gráfica de estados.
new Chart(document.getElementById('graficaEstados'), {
    type: 'doughnut',
    data: {
        labels: datosEstados.labels,
        datasets: [{
            data: datosEstados.values,
            backgroundColor: [
                '#3985ff',
                '#f5a623',
                '#8b5cf6',
                '#10b981',
                '#64748b'
            ],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

// Gráfica de prioridades.
new Chart(document.getElementById('graficaPrioridades'), {
    type: 'bar',
    data: {
        labels: datosPrioridades.labels,
        datasets: [{
            label: 'Tickets',
            data: datosPrioridades.values,
            backgroundColor: [
                '#10b981',
                '#3985ff',
                '#f5a623',
                '#ef4444'
            ],
            borderRadius: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0
                }
            }
        },
        plugins: {
            legend: {
                display: false
            }
        }
    }
});

// Gráfica mensual.
new Chart(document.getElementById('graficaMensual'), {
    type: 'line',
    data: {
        labels: datosMensuales.labels,
        datasets: [{
            label: 'Tickets creados',
            data: datosMensuales.values,
            borderColor: '#3985ff',
            backgroundColor: 'rgba(57, 133, 255, 0.15)',
            fill: true,
            tension: 0.35
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0
                }
            }
        }
    }
});
</script>

</body>
</html>