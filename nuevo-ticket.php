
<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

// Cargar la conexión una sola vez.
$conexion = require __DIR__ . '/config/database.php';

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$categorias = [];
$prioridades = [];
$error = '';
$exito = '';

$nombre = $_SESSION['nombre'] ?? 'Usuario';
$rol = $_SESSION['rol'] ?? 'Usuario';
$idUsuario = (int) $_SESSION['id_usuario'];

if (empty($_SESSION['csrf_ticket'])) {
    $_SESSION['csrf_ticket'] = bin2hex(random_bytes(32));
}

try {
    $consulta = $conexion->query(
        "SELECT id_categoria, nombre
         FROM categorias
         WHERE activo = 1
         ORDER BY nombre"
    );
    $categorias = $consulta->fetchAll();

    $consulta = $conexion->query(
        "SELECT id_prioridad, nombre
         FROM prioridades
         ORDER BY nivel DESC"
    );
    $prioridades = $consulta->fetchAll();

} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No fue posible cargar las opciones del formulario.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $titulo = trim($_POST['titulo'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $idCategoria = filter_input(INPUT_POST, 'categoria', FILTER_VALIDATE_INT);
    $idPrioridad = filter_input(INPUT_POST, 'prioridad', FILTER_VALIDATE_INT);
    $token = $_POST['csrf_token'] ?? '';

    $archivosMovidos = [];

    try {
        if (!hash_equals($_SESSION['csrf_ticket'], $token)) {
            throw new RuntimeException('La sesión del formulario venció. Recarga la página.');
        }

        if ($titulo === '' || mb_strlen($titulo) > 150) {
            throw new RuntimeException('El título es obligatorio y no puede superar 150 caracteres.');
        }

        if ($descripcion === '') {
            throw new RuntimeException('Debes escribir una descripción del incidente.');
        }

        if (!$idCategoria || !$idPrioridad) {
            throw new RuntimeException('Selecciona una categoría y una prioridad.');
        }

        $consulta = $conexion->prepare(
            "SELECT id_categoria FROM categorias
             WHERE id_categoria = ? AND activo = 1"
        );
        $consulta->execute([$idCategoria]);

        if (!$consulta->fetch()) {
            throw new RuntimeException('La categoría seleccionada no es válida.');
        }

        $consulta = $conexion->prepare(
            "SELECT id_prioridad FROM prioridades WHERE id_prioridad = ?"
        );
        $consulta->execute([$idPrioridad]);

        if (!$consulta->fetch()) {
            throw new RuntimeException('La prioridad seleccionada no es válida.');
        }

        // Validar los archivos antes de iniciar el registro.
        $archivos = [];
        $limiteArchivo = 10 * 1024 * 1024;
        $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'pdf'];
        $tiposPermitidos = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'pdf' => ['application/pdf']
        ];

        if (isset($_FILES['adjuntos'])) {
            $entrada = $_FILES['adjuntos'];

            foreach ($entrada['name'] as $i => $nombreOriginal) {
                if ($entrada['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ($entrada['error'][$i] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Uno de los archivos no se pudo recibir correctamente.');
                }

                if ($entrada['size'][$i] > $limiteArchivo) {
                    throw new RuntimeException('Cada archivo debe pesar máximo 10 MB.');
                }

                if (!is_uploaded_file($entrada['tmp_name'][$i])) {
                    throw new RuntimeException('Se detectó un archivo no válido.');
                }

                $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));

                if (!in_array($extension, $extensionesPermitidas, true)) {
                    throw new RuntimeException('Solo se permiten archivos JPG, JPEG, PNG y PDF.');
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($entrada['tmp_name'][$i]);

                if (!in_array($mime, $tiposPermitidos[$extension], true)) {
                    throw new RuntimeException('El contenido de uno de los archivos no coincide con su formato.');
                }

                $archivos[] = [
                    'temporal' => $entrada['tmp_name'][$i],
                    'nombre' => basename($nombreOriginal),
                    'extension' => $extension,
                    'mime' => $mime,
                    'tamano' => (int) $entrada['size'][$i]
                ];
            }
        }

        // Almacenamiento fuera de la carpeta pública.
        $directorio = dirname(__DIR__) . '/hannaky-helpdesk-storage/adjuntos';

        if (
            !is_dir($directorio) &&
            !mkdir($directorio, 0700, true) &&
            !is_dir($directorio)
        ) {
            throw new RuntimeException('No fue posible preparar el almacenamiento de archivos.');
        }

        $consulta = $conexion->prepare(
            "SELECT id_estado FROM estados WHERE nombre = 'Abierto'"
        );
        $consulta->execute();
        $estado = $consulta->fetch();

        if (!$estado) {
            throw new RuntimeException('No se encontró el estado inicial del ticket.');
        }

        $idEstado = (int) $estado['id_estado'];

        $codigo = 'HD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $conexion->beginTransaction();

        $consulta = $conexion->prepare(
            "INSERT INTO tickets
            (codigo, titulo, descripcion, id_usuario, id_tecnico,
             id_categoria, id_prioridad, id_estado)
            VALUES (?, ?, ?, ?, NULL, ?, ?, ?)"
        );

        $consulta->execute([
            $codigo,
            $titulo,
            $descripcion,
            $idUsuario,
            $idCategoria,
            $idPrioridad,
            $idEstado
        ]);

        $idTicket = (int) $conexion->lastInsertId();

        // Registrar el estado inicial.
        $consulta = $conexion->prepare(
            "INSERT INTO historial_estados
            (id_ticket, id_estado_anterior, id_estado_nuevo, id_usuario, comentario)
            VALUES (?, NULL, ?, ?, ?)"
        );

        $consulta->execute([
            $idTicket,
            $idEstado,
            $idUsuario,
            'Creación del ticket'
        ]);

        // Guardar archivos y registrar sus datos.
        $consultaAdjunto = $conexion->prepare(
            "INSERT INTO adjuntos
            (id_ticket, id_usuario, nombre_archivo, ruta_archivo,
             tipo_mime, tamano_bytes)
            VALUES (?, ?, ?, ?, ?, ?)"
        );

        foreach ($archivos as $archivo) {
            $nombreGuardado = bin2hex(random_bytes(20)) . '.' . $archivo['extension'];
            $rutaCompleta = $directorio . '/' . $nombreGuardado;

            if (!move_uploaded_file($archivo['temporal'], $rutaCompleta)) {
                throw new RuntimeException('No fue posible guardar uno de los archivos adjuntos.');
            }

            $archivosMovidos[] = $rutaCompleta;

            $consultaAdjunto->execute([
                $idTicket,
                $idUsuario,
                $archivo['nombre'],
                $rutaCompleta,
                $archivo['mime'],
                $archivo['tamano']
            ]);
        }

        $conexion->commit();

        $_SESSION['csrf_ticket'] = bin2hex(random_bytes(32));

        header('Location: tickets.php?creado=' . urlencode($codigo));
        exit;

    } catch (Throwable $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }

        foreach ($archivosMovidos as $ruta) {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }

        error_log('Error al crear ticket: ' . $e->getMessage());

        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Ocurrió un error al registrar el ticket. Intenta nuevamente.';
    }
}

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
    <title>Hannaky HelpDesk - Nuevo Ticket</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/styles.css">
</head>

<body>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-text"><span>Hannaky</span></div>
        <div class="brand-sub">HelpDesk</div>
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

<div id="sidebarOverlay"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;">
</div>

<main class="main-content">

    <header class="top-header">
        <div class="d-flex align-items-center gap-3">
            <button class="hamburger" id="hamburgerBtn" type="button"
                    aria-label="Abrir menú">☰</button>

            <div class="page-title">
                <h1><span>Nuevo Ticket</span></h1>
                <small>Registra un nuevo incidente o solicitud</small>
            </div>
        </div>

        <div class="user-info">
            <a href="dashboard.php" class="btn-back">Volver</a>

            <div class="avatar"><?= escapar($iniciales) ?></div>

            <div class="user-details">
                <div class="name"><?= escapar($nombre) ?></div>
                <div class="role"><?= escapar($rol) ?></div>
            </div>
        </div>
    </header>

    <div class="content-area">

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <?= escapar($error) ?>
            </div>
        <?php endif; ?>

        <div class="row g-4">

            <div class="col-lg-8">
                <div class="form-card">

                    <div class="card-header">
                        Registrar Nuevo Ticket
                    </div>

                    <div class="card-body">

                        <form id="ticketForm" method="POST"
                              action="nuevo-ticket.php"
                              enctype="multipart/form-data">

                            <input type="hidden" name="csrf_token"
                                   value="<?= escapar($_SESSION['csrf_ticket']) ?>">

                            <div class="mb-3">
                                <label for="titulo" class="form-label">
                                    Título del incidente
                                    <span class="text-danger">*</span>
                                </label>

                                <input type="text" class="form-control"
                                       id="titulo" name="titulo"
                                       maxlength="150" required
                                       placeholder="Ej: Fallo en conexión a internet"
                                       value="<?= escapar($_POST['titulo'] ?? '') ?>">
                            </div>

                            <div class="row g-3 mb-3">

                                <div class="col-md-6">
                                    <label for="categoria" class="form-label">
                                        Categoría
                                        <span class="text-danger">*</span>
                                    </label>

                                    <select class="form-select" id="categoria"
                                            name="categoria" required>
                                        <option value="">Seleccionar...</option>

                                        <?php foreach ($categorias as $categoria): ?>
                                            <option value="<?= (int) $categoria['id_categoria'] ?>"
                                                <?= (($_POST['categoria'] ?? '') == $categoria['id_categoria']) ? 'selected' : '' ?>>
                                                <?= escapar($categoria['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label for="prioridad" class="form-label">
                                        Prioridad
                                        <span class="text-danger">*</span>
                                    </label>

                                    <select class="form-select" id="prioridad"
                                            name="prioridad" required>
                                        <option value="">Seleccionar...</option>

                                        <?php foreach ($prioridades as $prioridad): ?>
                                            <option value="<?= (int) $prioridad['id_prioridad'] ?>"
                                                <?= (($_POST['prioridad'] ?? '') == $prioridad['id_prioridad']) ? 'selected' : '' ?>>
                                                <?= escapar($prioridad['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                            </div>

                            <div class="mb-3">
                                <label for="descripcion" class="form-label">
                                    Descripción detallada
                                    <span class="text-danger">*</span>
                                </label>

                                <textarea class="form-control"
                                          id="descripcion"
                                          name="descripcion"
                                          rows="4"
                                          required
                                          placeholder="Describe el problema técnico con el mayor detalle posible..."><?= escapar($_POST['descripcion'] ?? '') ?></textarea>
                            </div>

                            <div class="mb-4">
                                <label class="form-label" for="fileInput">
                                    Adjuntar evidencia
                                </label>

                                <div class="drop-zone" id="dropZone">
                                    <div class="drop-text">
                                        <strong>Arrastra tus archivos aquí</strong>
                                        o haz clic para seleccionar
                                    </div>

                                    <div class="drop-hint">
                                        JPG, JPEG, PNG y PDF. Máximo 10 MB por archivo.
                                    </div>

                                    <input type="file"
                                           id="fileInput"
                                           name="adjuntos[]"
                                           class="form-control mt-3"
                                           multiple
                                           accept=".jpg,.jpeg,.png,.pdf">
                                </div>

                                <div id="fileList" class="mt-2"></div>
                            </div>

                            <div class="d-flex gap-3 flex-wrap">
                                <button type="submit" class="btn-guardar">
                                    Guardar Ticket
                                </button>

                                <a href="dashboard.php" class="btn-cancelar">
                                    Cancelar
                                </a>
                            </div>

                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">

                <div class="resumen-card">
                    <h6>Resumen del Ticket</h6>

                    <div class="resumen-item">
                        <span class="label">Estado</span>
                        <span class="value">Abierto</span>
                    </div>

                    <div class="resumen-item">
                        <span class="label">Creado por</span>
                        <span class="value"><?= escapar($nombre) ?></span>
                    </div>

                    <div class="resumen-item">
                        <span class="label">Fecha</span>
                        <span class="value"><?= date('d/m/Y') ?></span>
                    </div>

                    <div class="resumen-item">
                        <span class="label">Categoría</span>
                        <span class="value" id="resumenCategoria">Sin seleccionar</span>
                    </div>

                    <div class="resumen-item">
                        <span class="label">Prioridad</span>
                        <span class="value" id="resumenPrioridad">Sin seleccionar</span>
                    </div>
                </div>

                <div class="tips-card">
                    <h6>Consejos</h6>
                    <ul>
                        <li>Sé específico en el título.</li>
                        <li>Adjunta capturas de pantalla si las tienes.</li>
                        <li>Indica el impacto en las operaciones.</li>
                    </ul>
                </div>

            </div>

        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/scripts.js"></script>

<script>
const categoria = document.getElementById('categoria');
const prioridad = document.getElementById('prioridad');
const resumenCategoria = document.getElementById('resumenCategoria');
const resumenPrioridad = document.getElementById('resumenPrioridad');
const fileInput = document.getElementById('fileInput');
const fileList = document.getElementById('fileList');
const dropZone = document.getElementById('dropZone');

function actualizarResumen() {
    resumenCategoria.textContent =
        categoria.options[categoria.selectedIndex]?.text || 'Sin seleccionar';

    resumenPrioridad.textContent =
        prioridad.options[prioridad.selectedIndex]?.text || 'Sin seleccionar';
}

categoria.addEventListener('change', actualizarResumen);
prioridad.addEventListener('change', actualizarResumen);

fileInput.addEventListener('change', () => {
    fileList.innerHTML = '';

    for (const archivo of fileInput.files) {
        const elemento = document.createElement('div');
        elemento.className = 'small text-secondary';
        elemento.textContent = archivo.name + ' (' +
            (archivo.size / 1024 / 1024).toFixed(2) + ' MB)';
        fileList.appendChild(elemento);
    }
});

dropZone.addEventListener('dragover', (evento) => {
    evento.preventDefault();
    dropZone.classList.add('drag-over');
});

dropZone.addEventListener('dragleave', () => {
    dropZone.classList.remove('drag-over');
});

dropZone.addEventListener('drop', (evento) => {
    evento.preventDefault();
    dropZone.classList.remove('drag-over');

    if (evento.dataTransfer.files.length > 0) {
        fileInput.files = evento.dataTransfer.files;
        fileInput.dispatchEvent(new Event('change'));
    }
});

actualizarResumen();
</script>

</body>
</html>
