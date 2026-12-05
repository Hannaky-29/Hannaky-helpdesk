
<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

if (($_SESSION['rol'] ?? '') !== 'Administrador') {
    header('Location: dashboard.php');
    exit;
}

$conexion = require __DIR__ . '/config/database.php';

function escapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

$idActual = (int) $_SESSION['id_usuario'];
$nombreActual = $_SESSION['nombre'] ?? '';
$correoActual = $_SESSION['correo'] ?? '';

if (empty($_SESSION['csrf_configuracion'])) {
    $_SESSION['csrf_configuracion'] = bin2hex(random_bytes(32));
}

$token = $_SESSION['csrf_configuracion'];
$error = '';
$mensaje = $_SESSION['mensaje_configuracion'] ?? '';
unset($_SESSION['mensaje_configuracion']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $tokenRecibido = $_POST['csrf_token'] ?? '';

        if (!hash_equals($token, $tokenRecibido)) {
            throw new RuntimeException('La sesión venció. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';

        if ($accion === 'general') {
            $nombreSistema = trim($_POST['nombre_sistema'] ?? '');
            $correoSoporte = strtolower(trim($_POST['correo_soporte'] ?? ''));

            if ($nombreSistema === '' || mb_strlen($nombreSistema) > 100) {
                throw new RuntimeException('Ingresa un nombre válido de máximo 100 caracteres.');
            }

            if (
                $correoSoporte !== '' &&
                (!filter_var($correoSoporte, FILTER_VALIDATE_EMAIL) ||
                mb_strlen($correoSoporte) > 150)
            ) {
                throw new RuntimeException('El correo de soporte no es válido.');
            }

            $consulta = $conexion->prepare(
                "UPDATE configuracion_sistema
                 SET nombre_sistema = ?, correo_soporte = ?
                 WHERE id_configuracion = 1"
            );

            $consulta->execute([
                $nombreSistema,
                $correoSoporte !== '' ? $correoSoporte : null
            ]);

            $_SESSION['mensaje_configuracion'] = 'Configuración general actualizada correctamente.';
        } elseif ($accion === 'perfil') {
            $nombre = trim($_POST['nombre'] ?? '');
            $correo = strtolower(trim($_POST['correo'] ?? ''));

            if ($nombre === '' || mb_strlen($nombre) > 100) {
                throw new RuntimeException('Ingresa un nombre válido de máximo 100 caracteres.');
            }

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
                throw new RuntimeException('Ingresa un correo electrónico válido.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario FROM usuarios
                 WHERE correo = ? AND id_usuario <> ?"
            );
            $consulta->execute([$correo, $idActual]);

            if ($consulta->fetch()) {
                throw new RuntimeException('Ese correo ya está registrado.');
            }

            $consulta = $conexion->prepare(
                "UPDATE usuarios
                 SET nombre = ?, correo = ?
                 WHERE id_usuario = ?"
            );
            $consulta->execute([$nombre, $correo, $idActual]);

            $_SESSION['nombre'] = $nombre;
            $_SESSION['correo'] = $correo;

            $_SESSION['mensaje_configuracion'] = 'Perfil actualizado correctamente.';
        } elseif ($accion === 'password') {
            $actual = $_POST['password_actual'] ?? '';
            $nueva = $_POST['password_nueva'] ?? '';
            $confirmacion = $_POST['password_confirmacion'] ?? '';

            if ($actual === '' || $nueva === '' || $confirmacion === '') {
                throw new RuntimeException('Completa todos los campos de contraseña.');
            }

            if (strlen($nueva) < 12) {
                throw new RuntimeException('La nueva contraseña debe tener mínimo 12 caracteres.');
            }

            if ($nueva !== $confirmacion) {
                throw new RuntimeException('Las contraseñas nuevas no coinciden.');
            }

            $consulta = $conexion->prepare(
                "SELECT password_hash FROM usuarios
                 WHERE id_usuario = ? AND activo = 1"
            );
            $consulta->execute([$idActual]);
            $usuario = $consulta->fetch();

            if (!$usuario || !password_verify($actual, $usuario['password_hash'])) {
                throw new RuntimeException('La contraseña actual es incorrecta.');
            }

            if (password_verify($nueva, $usuario['password_hash'])) {
                throw new RuntimeException('La nueva contraseña debe ser diferente.');
            }

            $hash = password_hash($nueva, PASSWORD_DEFAULT);

            $consulta = $conexion->prepare(
                "UPDATE usuarios SET password_hash = ?
                 WHERE id_usuario = ?"
            );
            $consulta->execute([$hash, $idActual]);

            session_regenerate_id(true);

            $_SESSION['mensaje_configuracion'] = 'Contraseña actualizada correctamente.';
        } else {
            throw new RuntimeException('Acción no reconocida.');
        }

        header('Location: configuracion.php');
        exit;

    } catch (Throwable $e) {
        error_log('Error en configuración: ' . $e->getMessage());

        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'No fue posible completar la operación.';
    }
}

$consulta = $conexion->prepare(
    "SELECT nombre, correo FROM usuarios WHERE id_usuario = ?"
);
$consulta->execute([$idActual]);
$perfil = $consulta->fetch();

if (!$perfil) {
    header('Location: logout.php');
    exit;
}

$consulta = $conexion->query(
    "SELECT nombre_sistema, correo_soporte
     FROM configuracion_sistema
     WHERE id_configuracion = 1"
);
$general = $consulta->fetch();

if (!$general) {
    $general = [
        'nombre_sistema' => 'Hannaky HelpDesk',
        'correo_soporte' => ''
    ];
}

$nombreActual = $perfil['nombre'];
$correoActual = $perfil['correo'];

$iniciales = '';
foreach (preg_split('/\s+/', trim($nombreActual)) as $parte) {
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

    <title>Hannaky HelpDesk - Configuración</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/styles.css">
</head>

<body>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-text"><span>Hannaky</span></div>
        <div class="brand-sub">HELPDESK</div>
    </div>

    <nav class="nav flex-column">
        <a href="dashboard.php" class="nav-link">
            <i class="fas fa-chart-pie"></i> Dashboard
        </a>

        <a href="tickets.php" class="nav-link">
            <i class="fas fa-ticket-alt"></i> Tickets
        </a>

        <a href="usuarios.php" class="nav-link">
            <i class="fas fa-users"></i> Usuarios
        </a>

        <a href="reportes.php" class="nav-link">
            <i class="fas fa-chart-bar"></i> Reportes
        </a>

        <a href="configuracion.php" class="nav-link active">
            <i class="fas fa-cog"></i> Configuración
        </a>
    </nav>

    <a href="logout.php" class="logout-link">
        <i class="fas fa-sign-out-alt"></i> Cerrar sesión
    </a>
</aside>

<div id="sidebarOverlay"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;">
</div>

<main class="main-content">

    <header class="top-header">
        <div class="d-flex align-items-center gap-3">
            <button class="hamburger" id="hamburgerBtn" type="button">
                <i class="fas fa-bars"></i>
            </button>

            <div class="page-title">
                <h1><span>Configuración</span></h1>
                <small>Administración del sistema y de tu cuenta</small>
            </div>
        </div>

        <div class="user-info">
            <div class="avatar"><?= escapar($iniciales) ?></div>
            <div class="user-details">
                <div class="name"><?= escapar($nombreActual) ?></div>
                <div class="role">Administrador</div>
            </div>
        </div>
    </header>

    <div class="content-area">

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-success">
                <?= escapar($mensaje) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger">
                <?= escapar($error) ?>
            </div>
        <?php endif; ?>

        <div class="form-card mb-4">
            <div class="card-header">
                <i class="fas fa-sliders-h"></i>
                Configuración general
            </div>

            <div class="card-body">
                <form method="POST" action="configuracion.php">
                    <input type="hidden" name="csrf_token" value="<?= escapar($token) ?>">
                    <input type="hidden" name="accion" value="general">

                    <div class="mb-3">
                        <label class="form-label" for="nombre_sistema">
                            Nombre del sistema
                        </label>

                        <input class="form-control"
                               type="text"
                               id="nombre_sistema"
                               name="nombre_sistema"
                               maxlength="100"
                               required
                               value="<?= escapar($general['nombre_sistema']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="correo_soporte">
                            Correo de soporte
                        </label>

                        <input class="form-control"
                               type="email"
                               id="correo_soporte"
                               name="correo_soporte"
                               maxlength="150"
                               value="<?= escapar($general['correo_soporte']) ?>"
                               placeholder="soporte@empresa.com">
                    </div>

                    <button class="btn-guardar" type="submit">
                        <i class="fas fa-save"></i> Guardar configuración
                    </button>
                </form>
            </div>
        </div>

        <div class="form-card mb-4">
            <div class="card-header">
                <i class="fas fa-user"></i>
                Mi perfil
            </div>

            <div class="card-body">
                <form method="POST" action="configuracion.php">
                    <input type="hidden" name="csrf_token" value="<?= escapar($token) ?>">
                    <input type="hidden" name="accion" value="perfil">

                    <div class="mb-3">
                        <label class="form-label" for="nombre">
                            Nombre completo
                        </label>

                        <input class="form-control"
                               type="text"
                               id="nombre"
                               name="nombre"
                               maxlength="100"
                               required
                               value="<?= escapar($perfil['nombre']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="correo">
                            Correo electrónico
                        </label>

                        <input class="form-control"
                               type="email"
                               id="correo"
                               name="correo"
                               maxlength="150"
                               required
                               value="<?= escapar($perfil['correo']) ?>">
                    </div>

                    <button class="btn-guardar" type="submit">
                        <i class="fas fa-save"></i> Actualizar perfil
                    </button>
                </form>
            </div>
        </div>

        <div class="form-card mb-4">
            <div class="card-header">
                <i class="fas fa-lock"></i>
                Seguridad y contraseña
            </div>

            <div class="card-body">
                <form method="POST" action="configuracion.php">
                    <input type="hidden" name="csrf_token" value="<?= escapar($token) ?>">
                    <input type="hidden" name="accion" value="password">

                    <div class="mb-3">
                        <label class="form-label" for="password_actual">
                            Contraseña actual
                        </label>

                        <input class="form-control"
                               type="password"
                               id="password_actual"
                               name="password_actual"
                               autocomplete="current-password"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password_nueva">
                            Nueva contraseña
                        </label>

                        <input class="form-control"
                               type="password"
                               id="password_nueva"
                               name="password_nueva"
                               minlength="12"
                               autocomplete="new-password"
                               required>

                        <small class="text-muted">
                            Debe tener al menos 12 caracteres.
                        </small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="password_confirmacion">
                            Confirmar nueva contraseña
                        </label>

                        <input class="form-control"
                               type="password"
                               id="password_confirmacion"
                               name="password_confirmacion"
                               minlength="12"
                               autocomplete="new-password"
                               required>
                    </div>

                    <button class="btn-guardar" type="submit">
                        <i class="fas fa-key"></i> Cambiar contraseña
                    </button>
                </form>
            </div>
        </div>

    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/scripts.js"></script>

</body>
</html>
