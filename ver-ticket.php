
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
$rol = $_SESSION['rol'] ?? '';
$nombre = $_SESSION['nombre'] ?? 'Usuario';

$idTicket = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idTicket) {
    header('Location: tickets.php');
    exit;
}

if (empty($_SESSION['csrf_ticket_detalle'])) {
    $_SESSION['csrf_ticket_detalle'] = bin2hex(random_bytes(32));
}

$error = '';

function obtenerTicket(PDO $conexion, int $idTicket): array|false
{
    $consulta = $conexion->prepare(
        "SELECT
            t.*,
            c.nombre AS categoria,
            p.nombre AS prioridad,
            e.nombre AS estado,
            creador.nombre AS creador,
            creador.correo AS correo_creador,
            tecnico.nombre AS tecnico
        FROM tickets t
        INNER JOIN categorias c ON t.id_categoria = c.id_categoria
        INNER JOIN prioridades p ON t.id_prioridad = p.id_prioridad
        INNER JOIN estados e ON t.id_estado = e.id_estado
        INNER JOIN usuarios creador ON t.id_usuario = creador.id_usuario
        LEFT JOIN usuarios tecnico ON t.id_tecnico = tecnico.id_usuario
        WHERE t.id_ticket = ?"
    );

    $consulta->execute([$idTicket]);

    return $consulta->fetch();
}

try {
    $ticket = obtenerTicket($conexion, $idTicket);

    if (!$ticket) {
        http_response_code(404);
        exit('El ticket solicitado no existe.');
    }

    // Verificar permisos de consulta.
    $tieneAcceso = false;

    if ($rol === 'Administrador') {
        $tieneAcceso = true;
    } elseif ($rol === 'Tecnico') {
        $tieneAcceso = (int) $ticket['id_tecnico'] === $idUsuario;
    } else {
        $tieneAcceso = (int) $ticket['id_usuario'] === $idUsuario;
    }

    if (!$tieneAcceso) {
        http_response_code(403);
        exit('No tienes permiso para consultar este ticket.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';

        if (!hash_equals($_SESSION['csrf_ticket_detalle'], $token)) {
            throw new RuntimeException('La sesión venció. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';

        $conexion->beginTransaction();

        if ($accion === 'comentario') {
            $contenido = trim($_POST['contenido'] ?? '');

            if ($contenido === '') {
                throw new RuntimeException('Escribe un comentario antes de enviarlo.');
            }

            $consulta = $conexion->prepare(
                "INSERT INTO comentarios (id_ticket, id_usuario, contenido)
                 VALUES (?, ?, ?)"
            );

            $consulta->execute([$idTicket, $idUsuario, $contenido]);
        }

        elseif ($accion === 'asignar' && $rol === 'Administrador') {
            $idTecnico = filter_input(INPUT_POST, 'id_tecnico', FILTER_VALIDATE_INT);

            if (!$idTecnico) {
                throw new RuntimeException('Selecciona un técnico.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario FROM usuarios
                 WHERE id_usuario = ? AND id_rol = 2 AND activo = 1"
            );

            $consulta->execute([$idTecnico]);

            if (!$consulta->fetch()) {
                throw new RuntimeException('El técnico seleccionado no está disponible.');
            }

            $consulta = $conexion->prepare(
                "UPDATE tickets SET id_tecnico = ? WHERE id_ticket = ?"
            );

            $consulta->execute([$idTecnico, $idTicket]);

            $consulta = $conexion->prepare(
                "SELECT id_estado FROM estados WHERE nombre = 'En proceso'"
            );

            $consulta->execute();
            $estadoProceso = $consulta->fetchColumn();

            if ($estadoProceso && $ticket['estado'] === 'Abierto') {
                $estadoAnterior = (int) $ticket['id_estado'];

                $consulta = $conexion->prepare(
                    "UPDATE tickets SET id_estado = ? WHERE id_ticket = ?"
                );

                $consulta->execute([$estadoProceso, $idTicket]);

                $consulta = $conexion->prepare(
                    "INSERT INTO historial_estados
                     (id_ticket, id_estado_anterior, id_estado_nuevo,
                      id_usuario, comentario)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $consulta->execute([
                    $idTicket,
                    $estadoAnterior,
                    $estadoProceso,
                    $idUsuario,
                    'Ticket asignado a un técnico'
                ]);
            }
        }

        elseif (
            $accion === 'estado' &&
            in_array($rol, ['Administrador', 'Tecnico'], true)
        ) {
            // Un técnico solo puede modificar sus tickets asignados.
            if (
                $rol === 'Tecnico' &&
                (int) $ticket['id_tecnico'] !== $idUsuario
            ) {
                throw new RuntimeException('No puedes modificar un ticket que no tienes asignado.');
            }

            $idEstado = filter_input(INPUT_POST, 'id_estado', FILTER_VALIDATE_INT);

            $consulta = $conexion->prepare(
                "SELECT id_estado, nombre FROM estados WHERE id_estado = ?"
            );

            $consulta->execute([$idEstado]);
            $nuevoEstado = $consulta->fetch();

            if (!$nuevoEstado) {
                throw new RuntimeException('El estado seleccionado no es válido.');
            }

            $estadoAnterior = (int) $ticket['id_estado'];
            $nombreEstadoAnterior = $ticket['estado'];
            $nombreEstadoNuevo = $nuevoEstado['nombre'];

            // Flujo permitido de estados del ticket.
            $transicionesPermitidas = [
                'Abierto' => ['En proceso'],
                'En proceso' => ['Pendiente', 'Resuelto'],
                'Pendiente' => ['En proceso', 'Resuelto'],
                'Resuelto' => ['En proceso', 'Cerrado'],
                'Cerrado' => []
            ];

            $estadosPermitidos = $transicionesPermitidas[$nombreEstadoAnterior] ?? [];

            if (
                $nombreEstadoAnterior !== $nombreEstadoNuevo &&
                !in_array($nombreEstadoNuevo, $estadosPermitidos, true)
            ) {
                throw new RuntimeException(
                    'No se permite cambiar el estado de '
                    . $nombreEstadoAnterior . ' a ' . $nombreEstadoNuevo . '.'
                );
            }

            if ($estadoAnterior !== (int) $nuevoEstado['id_estado']) {
                $consulta = $conexion->prepare(
                    "UPDATE tickets SET id_estado = ? WHERE id_ticket = ?"
                );

                $consulta->execute([$idEstado, $idTicket]);

                $consulta = $conexion->prepare(
                    "INSERT INTO historial_estados
                     (id_ticket, id_estado_anterior, id_estado_nuevo,
                      id_usuario, comentario)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $consulta->execute([
                    $idTicket,
                    $estadoAnterior,
                    $idEstado,
                    $idUsuario,
                    'Cambio de estado a ' . $nuevoEstado['nombre']
                ]);
            }
        }

        else {
            throw new RuntimeException('No tienes permiso para realizar esta acción.');
        }

        $conexion->commit();

        $_SESSION['csrf_ticket_detalle'] = bin2hex(random_bytes(32));

        header('Location: ver-ticket.php?id=' . $idTicket . '&actualizado=1');
        exit;
    }

} catch (Throwable $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log('Error en detalle de ticket: ' . $e->getMessage());

    $error = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'No fue posible completar la operación.';
}

$ticket = obtenerTicket($conexion, $idTicket);

// Consultar comentarios.
$consulta = $conexion->prepare(
    "SELECT c.contenido, c.fecha_creacion, u.nombre, r.nombre AS rol
     FROM comentarios c
     INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
     INNER JOIN roles r ON u.id_rol = r.id_rol
     WHERE c.id_ticket = ?
     ORDER BY c.fecha_creacion ASC"
);

$consulta->execute([$idTicket]);
$comentarios = $consulta->fetchAll();

// Consultar historial de estados.
$consulta = $conexion->prepare(
    "SELECT h.fecha_cambio, h.comentario,
            anterior.nombre AS estado_anterior,
            nuevo.nombre AS estado_nuevo,
            u.nombre AS usuario
     FROM historial_estados h
     LEFT JOIN estados anterior ON h.id_estado_anterior = anterior.id_estado
     INNER JOIN estados nuevo ON h.id_estado_nuevo = nuevo.id_estado
     INNER JOIN usuarios u ON h.id_usuario = u.id_usuario
     WHERE h.id_ticket = ?
     ORDER BY h.fecha_cambio DESC"
);

$consulta->execute([$idTicket]);
$historial = $consulta->fetchAll();

// Consultar archivos adjuntos del ticket.
$consulta = $conexion->prepare(
    "SELECT
        id_adjunto,
        nombre_archivo,
        tipo_mime,
        tamano_bytes,
        fecha_creacion
     FROM adjuntos
     WHERE id_ticket = ?
     ORDER BY fecha_creacion DESC"
);

$consulta->execute([$idTicket]);
$adjuntos = $consulta->fetchAll();

// Consultar estados disponibles.
$estados = $conexion->query(
    "SELECT id_estado, nombre FROM estados ORDER BY id_estado"
)->fetchAll();

// Consultar técnicos disponibles.
$tecnicos = $conexion->query(
    "SELECT id_usuario, nombre, correo
     FROM usuarios
     WHERE id_rol = 2 AND activo = 1
     ORDER BY nombre"
)->fetchAll();

$iniciales = '';

foreach (preg_split('/\s+/', trim($nombre)) as $parte) {
    if ($parte !== '') {
        $iniciales .= mb_substr($parte, 0, 1);
    }
}

$iniciales = mb_strtoupper(mb_substr($iniciales, 0, 2));
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hannaky HelpDesk - Detalle del Ticket</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/styles.css">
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
        <a href="dashboard.php" class="nav-link">Dashboard</a>
        <a href="tickets.php" class="nav-link active">Tickets</a>

        <?php if ($rol === 'Administrador'): ?>
            <a href="usuarios.php" class="nav-link">Usuarios</a>
            <a href="reportes.php" class="nav-link">Reportes</a>
            <a href="configuracion.php" class="nav-link">Configuración</a>
        <?php endif; ?>
    </nav>

    <a href="logout.php" class="logout-link">Cerrar sesión</a>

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
                <h1><span>Detalle del Ticket</span></h1>
                <small><?= escapar($ticket['codigo']) ?></small>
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

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger">
                <?= escapar($error) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['actualizado'])): ?>
            <div class="alert alert-success">
                Los cambios se guardaron correctamente.
            </div>
        <?php endif; ?>

        <!-- Información del ticket -->
        <div class="form-card mb-4">

            <div class="card-header">
                Información del Ticket
            </div>

            <div class="card-body">

                <h4><?= escapar($ticket['titulo']) ?></h4>

                <p class="text-secondary">
                    <?= nl2br(escapar($ticket['descripcion'])) ?>
                </p>

                <hr>

                <div class="row g-3">

                    <div class="col-md-4">
                        <strong>Categoría</strong>
                        <div><?= escapar($ticket['categoria']) ?></div>
                    </div>

                    <div class="col-md-4">
                        <strong>Prioridad</strong>
                        <div><?= escapar($ticket['prioridad']) ?></div>
                    </div>

                    <div class="col-md-4">
                        <strong>Estado</strong>
                        <div><?= escapar($ticket['estado']) ?></div>
                    </div>

                    <div class="col-md-4">
                        <strong>Creado por</strong>
                        <div><?= escapar($ticket['creador']) ?></div>
                    </div>

                    <div class="col-md-4">
                        <strong>Técnico asignado</strong>
                        <div><?= escapar($ticket['tecnico'] ?? 'Sin asignar') ?></div>
                    </div>

                    <div class="col-md-4">
                        <strong>Fecha de creación</strong>
                        <div>
                            <?= date('d/m/Y H:i', strtotime($ticket['fecha_creacion'])) ?>
                        </div>
                    </div>

                </div>

            </div>
        </div>

        <!-- Archivos adjuntos -->
        <div class="form-card mb-4">

            <div class="card-header">
                Archivos Adjuntos
            </div>

            <div class="card-body">

                <?php if (empty($adjuntos)): ?>

                    <p class="text-secondary mb-0">
                        Este ticket no tiene archivos adjuntos.
                    </p>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover">

                            <thead>
                                <tr>
                                    <th>Archivo</th>
                                    <th>Tipo</th>
                                    <th>Tamaño</th>
                                    <th>Fecha</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($adjuntos as $adjunto): ?>

                                    <tr>

                                        <td>
                                            <?= escapar($adjunto['nombre_archivo']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($adjunto['tipo_mime']) ?>
                                        </td>

                                        <td>
                                            <?= number_format(
                                                (int) $adjunto['tamano_bytes'] / 1048576,
                                                2
                                            ) ?> MB
                                        </td>

                                        <td>
                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($adjunto['fecha_creacion'])
                                            ) ?>
                                        </td>

                                        <td>
                                            <a
                                                href="descargar-adjunto.php?id=<?= (int) $adjunto['id_adjunto'] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                            >
                                                Descargar
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>
        </div>

        <!-- Asignación de técnico -->
        <?php if ($rol === 'Administrador'): ?>

            <div class="form-card mb-4">

                <div class="card-header">
                    Asignación de Técnico
                </div>

                <div class="card-body">

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapar($_SESSION['csrf_ticket_detalle']) ?>"
                        >

                        <input type="hidden" name="accion" value="asignar">

                        <label class="form-label" for="id_tecnico">
                            Seleccionar técnico
                        </label>

                        <select
                            class="form-select mb-3"
                            name="id_tecnico"
                            id="id_tecnico"
                            required
                        >

                            <option value="">Seleccionar técnico...</option>

                            <?php foreach ($tecnicos as $tecnico): ?>

                                <option
                                    value="<?= (int) $tecnico['id_usuario'] ?>"
                                    <?= (int) $ticket['id_tecnico'] === (int) $tecnico['id_usuario'] ? 'selected' : '' ?>
                                >
                                    <?= escapar($tecnico['nombre']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button class="btn-guardar" type="submit">
                            Asignar técnico
                        </button>

                    </form>

                </div>
            </div>

        <?php endif; ?>

        <!-- Actualizar estado -->
        <?php if (in_array($rol, ['Administrador', 'Tecnico'], true)): ?>

            <div class="form-card mb-4">

                <div class="card-header">
                    Actualizar Estado
                </div>

                <div class="card-body">

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapar($_SESSION['csrf_ticket_detalle']) ?>"
                        >

                        <input type="hidden" name="accion" value="estado">

                        <label class="form-label" for="id_estado">
                            Nuevo estado
                        </label>

                        <select
                            class="form-select mb-3"
                            name="id_estado"
                            id="id_estado"
                            required
                        >

                            <?php foreach ($estados as $estado): ?>

                                <option
                                    value="<?= (int) $estado['id_estado'] ?>"
                                    <?= (int) $ticket['id_estado'] === (int) $estado['id_estado'] ? 'selected' : '' ?>
                                >
                                    <?= escapar($estado['nombre']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button class="btn-guardar" type="submit">
                            Guardar estado
                        </button>

                    </form>

                </div>
            </div>

        <?php endif; ?>

        <!-- Comentarios -->
        <div class="form-card mb-4">

            <div class="card-header">
                Comentarios
            </div>

            <div class="card-body">

                <?php if (empty($comentarios)): ?>

                    <p class="text-secondary">
                        Todavía no hay comentarios.
                    </p>

                <?php else: ?>

                    <?php foreach ($comentarios as $comentario): ?>

                        <div class="border-bottom py-3">

                            <strong>
                                <?= escapar($comentario['nombre']) ?>
                            </strong>

                            <span class="text-secondary small">
                                · <?= escapar($comentario['rol']) ?>
                                · <?= date(
                                    'd/m/Y H:i',
                                    strtotime($comentario['fecha_creacion'])
                                ) ?>
                            </span>

                            <p class="mb-0 mt-2">
                                <?= nl2br(escapar($comentario['contenido'])) ?>
                            </p>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

                <form method="POST" class="mt-4">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escapar($_SESSION['csrf_ticket_detalle']) ?>"
                    >

                    <input type="hidden" name="accion" value="comentario">

                    <label for="contenido" class="form-label">
                        Agregar comentario
                    </label>

                    <textarea
                        class="form-control mb-3"
                        id="contenido"
                        name="contenido"
                        rows="3"
                        required
                        placeholder="Escribe una actualización o respuesta..."
                    ></textarea>

                    <button type="submit" class="btn-guardar">
                        Enviar comentario
                    </button>

                </form>

            </div>
        </div>

        <!-- Historial de estados -->
        <div class="form-card">

            <div class="card-header">
                Historial de Estados
            </div>

            <div class="card-body">

                <?php if (empty($historial)): ?>

                    <p class="text-secondary">
                        No hay movimientos registrados.
                    </p>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="table table-hover">

                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Estado anterior</th>
                                    <th>Estado nuevo</th>
                                    <th>Usuario</th>
                                    <th>Comentario</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($historial as $movimiento): ?>

                                    <tr>

                                        <td>
                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($movimiento['fecha_cambio'])
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= escapar($movimiento['estado_anterior'] ?? 'Inicial') ?>
                                        </td>

                                        <td>
                                            <?= escapar($movimiento['estado_nuevo']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($movimiento['usuario']) ?>
                                        </td>

                                        <td>
                                            <?= escapar($movimiento['comentario'] ?? '') ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>
        </div>

        <div class="mt-4">

            <a href="tickets.php" class="btn btn-outline-secondary">
                Volver a Tickets
            </a>

        </div>

    </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/scripts.js"></script>

</body>
</html>
