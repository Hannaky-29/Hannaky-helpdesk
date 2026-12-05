
<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

$conexion = require __DIR__ . '/config/database.php';

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$idUsuario = (int) $_SESSION['id_usuario'];
$nombre = $_SESSION['nombre'] ?? 'Usuario';
$rol = $_SESSION['rol'] ?? 'Usuario';

$buscar = trim($_GET['buscar'] ?? '');
$tickets = [];
$error = '';

try {
    $condiciones = [];
    $parametros = [];

    // Permisos según el rol.
    if ($rol === 'Administrador') {
        // Puede consultar todos los tickets.
    } elseif ($rol === 'Tecnico') {
        $condiciones[] = 't.id_tecnico = :id_usuario';
        $parametros['id_usuario'] = $idUsuario;
    } else {
        $condiciones[] = 't.id_usuario = :id_usuario';
        $parametros['id_usuario'] = $idUsuario;
    }

    // Buscar por código o título.
    if ($buscar !== '') {
        $condiciones[] = '(t.codigo LIKE :codigo OR t.titulo LIKE :titulo)';
        $parametros['codigo'] = '%' . $buscar . '%';
        $parametros['titulo'] = '%' . $buscar . '%';
    }

    $sql = "
        SELECT
            t.id_ticket,
            t.codigo,
            t.titulo,
            t.fecha_creacion,
            c.nombre AS categoria,
            p.nombre AS prioridad,
            e.nombre AS estado,
            creador.nombre AS creador,
            tecnico.nombre AS tecnico
        FROM tickets t

        INNER JOIN categorias c
            ON t.id_categoria = c.id_categoria

        INNER JOIN prioridades p
            ON t.id_prioridad = p.id_prioridad

        INNER JOIN estados e
            ON t.id_estado = e.id_estado

        INNER JOIN usuarios creador
            ON t.id_usuario = creador.id_usuario

        LEFT JOIN usuarios tecnico
            ON t.id_tecnico = tecnico.id_usuario
    ";

    if (!empty($condiciones)) {
        $sql .= ' WHERE ' . implode(' AND ', $condiciones);
    }

    $sql .= ' ORDER BY t.fecha_creacion DESC LIMIT 100';

    $consulta = $conexion->prepare($sql);
    $consulta->execute($parametros);

    $tickets = $consulta->fetchAll();

} catch (Throwable $e) {
    error_log('Error al consultar tickets: ' . $e->getMessage());
    $error = 'No fue posible cargar los tickets.';
}

// Iniciales del usuario.
$iniciales = '';

foreach (preg_split('/\s+/', trim($nombre)) as $parte) {
    if ($parte !== '') {
        $iniciales .= mb_substr($parte, 0, 1);
    }
}

$iniciales = mb_strtoupper(mb_substr($iniciales, 0, 2));

$codigoCreado = $_GET['creado'] ?? '';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hannaky HelpDesk - Tickets</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/styles.css">
</head>

<body>

<!-- MENÚ LATERAL -->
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

        <a href="tickets.php" class="nav-link active">
            Tickets
        </a>

        <?php if ($rol === 'Administrador'): ?>

            <a href="usuarios.php" class="nav-link">
                Usuarios
            </a>

            <a href="reportes.php" class="nav-link">
                Reportes
            </a>

            <a href="configuracion.php" class="nav-link">
                Configuración
            </a>

        <?php endif; ?>

    </nav>

    <a href="logout.php" class="logout-link">
        Cerrar sesión
    </a>

</aside>

<div id="sidebarOverlay"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;">
</div>

<!-- CONTENIDO PRINCIPAL -->
<main class="main-content">

    <!-- ENCABEZADO -->
    <header class="top-header">

        <div class="d-flex align-items-center gap-3">

            <button class="hamburger"
                    id="hamburgerBtn"
                    type="button">
                Menú
            </button>

            <div class="page-title">

                <h1>
                    <span>Tickets</span>
                </h1>

                <small>
                    Consulta y seguimiento de solicitudes
                </small>

            </div>

        </div>

        <div class="user-info">

            <div class="avatar">
                <?= escapar($iniciales) ?>
            </div>

            <div class="user-details">

                <div class="name">
                    <?= escapar($nombre) ?>
                </div>

                <div class="role">
                    <?= escapar($rol) ?>
                </div>

            </div>

        </div>

    </header>

    <!-- ÁREA DE CONTENIDO -->
    <div class="content-area">

        <?php if ($codigoCreado !== ''): ?>

            <div class="alert alert-success">
                El ticket
                <strong><?= escapar($codigoCreado) ?></strong>
                se registró correctamente.
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="alert alert-danger">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <div class="form-card">

            <div class="card-header">
                Listado de Tickets
            </div>

            <div class="card-body">

                <!-- BÚSQUEDA Y NUEVO TICKET -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

                    <form method="GET"
                          action="tickets.php"
                          class="d-flex gap-2 flex-wrap">

                        <input
                            type="search"
                            name="buscar"
                            class="form-control"
                            placeholder="Buscar por código o título..."
                            value="<?= escapar($buscar) ?>"
                            style="min-width:250px;"
                        >

                        <button type="submit" class="btn btn-primary">
                            Buscar
                        </button>

                        <?php if ($buscar !== ''): ?>

                            <a href="tickets.php"
                               class="btn btn-outline-secondary">
                                Limpiar
                            </a>

                        <?php endif; ?>

                    </form>

                    <a href="nuevo-ticket.php"
                       class="btn btn-primary">
                        Nuevo Ticket
                    </a>

                </div>

                <div class="mb-3 text-secondary">

                    Resultados encontrados:
                    <strong><?= count($tickets) ?></strong>

                    <span class="small">
                        (máximo 100 registros)
                    </span>

                </div>

                <!-- TABLA -->
                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead>

                            <tr>
                                <th>Código</th>
                                <th>Título</th>
                                <th>Categoría</th>
                                <th>Prioridad</th>
                                <th>Estado</th>
                                <th>Creado por</th>
                                <th>Técnico</th>
                                <th>Fecha</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($tickets)): ?>

                                <tr>
                                    <td colspan="8"
                                        class="text-center py-4 text-secondary">

                                        No se encontraron tickets.

                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($tickets as $ticket): ?>

                                    <tr>

                                        <td>

                                            <a href="ver-ticket.php?id=<?= (int) $ticket['id_ticket'] ?>">

                                                <strong>
                                                    <?= escapar($ticket['codigo']) ?>
                                                </strong>

                                            </a>

                                        </td>

                                        <td>
                                            <?= escapar($ticket['titulo']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($ticket['categoria']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($ticket['prioridad']) ?>
                                        </td>

                                        <td>

                                            <span class="badge text-bg-secondary">
                                                <?= escapar($ticket['estado']) ?>
                                            </span>

                                        </td>

                                        <td>
                                            <?= escapar($ticket['creador']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($ticket['tecnico'] ?? 'Sin asignar') ?>
                                        </td>

                                        <td>
                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($ticket['fecha_creacion'])
                                            ) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script src="js/scripts.js"></script>

</body>
</html>
