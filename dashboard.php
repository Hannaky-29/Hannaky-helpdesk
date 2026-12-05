
<?php

session_start();

// Proteger el dashboard
if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

// Datos del usuario conectado
$nombre = $_SESSION['nombre'];
$correo = $_SESSION['correo'];
$rol = $_SESSION['rol'];

// Inicializar indicadores
$totalTickets = 0;
$abiertos = 0;
$enProceso = 0;
$cerrados = 0;
$tickets = [];

try {
    $conexion = require __DIR__ . '/config/database.php';

    // Consultar indicadores
    $consulta = $conexion->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN e.nombre = 'Abierto' THEN 1 ELSE 0 END) AS abiertos,
            SUM(CASE WHEN e.nombre = 'En proceso' THEN 1 ELSE 0 END) AS en_proceso,
            SUM(CASE WHEN e.nombre = 'Cerrado' THEN 1 ELSE 0 END) AS cerrados
         FROM tickets t
         INNER JOIN estados e ON t.id_estado = e.id_estado"
    );

    $indicadores = $consulta->fetch();

    $totalTickets = (int) $indicadores['total'];
    $abiertos = (int) $indicadores['abiertos'];
    $enProceso = (int) $indicadores['en_proceso'];
    $cerrados = (int) $indicadores['cerrados'];

    // Consultar tickets recientes
    $consulta = $conexion->query(
        "SELECT
            t.codigo,
            t.titulo,
            c.nombre AS categoria,
            p.nombre AS prioridad,
            e.nombre AS estado,
            t.fecha_creacion
         FROM tickets t
         INNER JOIN categorias c ON t.id_categoria = c.id_categoria
         INNER JOIN prioridades p ON t.id_prioridad = p.id_prioridad
         INNER JOIN estados e ON t.id_estado = e.id_estado
         ORDER BY t.fecha_creacion DESC
         LIMIT 5"
    );

    $tickets = $consulta->fetchAll();

} catch (Throwable $e) {
    error_log('Error al cargar dashboard: ' . $e->getMessage());
    $errorDashboard = 'No fue posible cargar toda la información.';
}

// Inicializar iniciales del usuario
$iniciales = '';

foreach (array_slice(explode(' ', trim($nombre)), 0, 2) as $parte) {
    if ($parte !== '') {
        $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1));
    }
}

// Función para proteger texto HTML
function escapar($valor) {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <title>Hannaky HelpDesk - Dashboard</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />

    <!-- Estilos -->
    <link rel="stylesheet" href="css/styles.css" />
</head>

<body>

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">

        <div class="sidebar-brand">
            <div class="brand-text"> <span>Hannaky</span></div>
            <div class="brand-sub">HelpDesk</div>
        </div>

        <nav class="nav flex-column">

            <a href="dashboard.php" class="nav-link active">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>

            <a href="tickets.php" class="nav-link">
                <i class="fas fa-ticket-alt"></i> Tickets
            </a>

            <?php if ($rol === 'Administrador'): ?>
                <a href="usuarios.php" class="nav-link">
                    <i class="fas fa-users"></i> Usuarios
                </a>

                <a href="reportes.php" class="nav-link">
                    <i class="fas fa-chart-bar"></i> Reportes
                </a>

                <a href="configuracion.php" class="nav-link">
                    <i class="fas fa-cog"></i> Configuración
                </a>
            <?php endif; ?>

        </nav>

        <a href="logout.php" class="logout-link">
            <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
        </a>

    </aside>

    <!-- OVERLAY -->
    <div id="sidebarOverlay"
         style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.4);z-index:999;">
    </div>

    <!-- CONTENIDO PRINCIPAL -->
    <main class="main-content">

        <!-- HEADER -->
        <header class="top-header">

            <div class="d-flex align-items-center gap-3">

                <button class="hamburger" id="hamburgerBtn">
                    <i class="fas fa-bars"></i>
                </button>

                <div class="page-title">
                    <h1><span>Dashboard</span></h1>
                    <small>Bienvenida, <?= escapar($nombre) ?></small>
                </div>

            </div>

            <div class="user-info">

                <a href="nuevo-ticket.php" class="btn-create-ticket">
                    <i class="fas fa-plus-circle"></i> Crear Ticket
                </a>

                <div class="avatar">
                    <?= escapar($iniciales) ?>
                </div>

                <div class="user-details">
                    <div class="name"><?= escapar($nombre) ?></div>
                    <div class="role"><?= escapar($rol) ?></div>
                </div>

            </div>

        </header>

        <!-- CONTENIDO -->
        <div class="content-area">

            <?php if (isset($errorDashboard)): ?>
                <div class="alert alert-warning" role="alert">
                    <?= escapar($errorDashboard) ?>
                </div>
            <?php endif; ?>

            <!-- INDICADORES -->
            <div class="row g-4">

                <div class="col-6 col-md-3">
                    <div class="kpi-card border-electric-blue">
                        <div class="kpi-icon"></div>
                        <div class="kpi-label">Total Tickets</div>
                        <div class="kpi-number"><?= $totalTickets ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-3">
                    <div class="kpi-card border-raspberry-red">
                        <div class="kpi-icon"></div>
                        <div class="kpi-label">Abiertos</div>
                        <div class="kpi-number"><?= $abiertos ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-3">
                    <div class="kpi-card border-amber-yellow">
                        <div class="kpi-icon"></div>
                        <div class="kpi-label">En Proceso</div>
                        <div class="kpi-number"><?= $enProceso ?></div>
                    </div>
                </div>

                <div class="col-6 col-md-3">
                    <div class="kpi-card border-emerald-green">
                        <div class="kpi-icon"></div>
                        <div class="kpi-label">Cerrados</div>
                        <div class="kpi-number"><?= $cerrados ?></div>
                    </div>
                </div>

            </div>

            <!-- TABLA DE TICKETS -->
            <div class="table-container">

                <div class="table-header">

                    <h5>
                        <i class="fas fa-ticket-alt"></i>
                        Tickets Recientes
                    </h5>

                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <a href="tickets.php" class="btn-view-all">
                            Ver todos →
                        </a>
                    </div>

                </div>

                <div class="table-responsive">

                    <table class="table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Título</th>
                                <th>Categoría</th>
                                <th>Prioridad</th>
                                <th>Estado</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($tickets)): ?>

                                <tr>
                                    <td colspan="6" class="text-center">
                                        Todavía no hay tickets registrados.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($tickets as $ticket): ?>

                                    <tr>

                                        <td>
                                            <span class="ticket-id">
                                                <?= escapar($ticket['codigo']) ?>
                                            </span>
                                        </td>

                                        <td><?= escapar($ticket['titulo']) ?></td>

                                        <td><?= escapar($ticket['categoria']) ?></td>

                                        <td>
                                            <span class="badge-priority <?= strtolower($ticket['prioridad']) ?>">
                                                <?= escapar($ticket['prioridad']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="badge-status">
                                                <?= escapar($ticket['estado']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= date('d/m/Y', strtotime($ticket['fecha_creacion'])) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </main>

    <!-- BOTÓN MÓVIL -->
    <button class="fab-mobile" id="fabBtn">
        <i class="fas fa-plus"></i>
    </button>

    <!-- SCRIPTS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/scripts.js"></script>

</body>
</html>
