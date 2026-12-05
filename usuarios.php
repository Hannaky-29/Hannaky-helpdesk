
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
$nombreActual = $_SESSION['nombre'] ?? 'Administrador';

if (empty($_SESSION['csrf_usuarios'])) {
    $_SESSION['csrf_usuarios'] = bin2hex(random_bytes(32));
}

$error = '';
$mensaje = $_SESSION['mensaje_usuarios'] ?? '';
unset($_SESSION['mensaje_usuarios']);

$roles = $conexion->query(
    "SELECT id_rol, nombre FROM roles ORDER BY id_rol"
)->fetchAll();

$editar = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$usuarioEditar = null;

if ($editar) {
    $consulta = $conexion->prepare(
        "SELECT id_usuario, id_rol, nombre, correo, activo
         FROM usuarios
         WHERE id_usuario = ?"
    );
    $consulta->execute([$editar]);
    $usuarioEditar = $consulta->fetch();

    if (!$usuarioEditar) {
        $error = 'El usuario seleccionado no existe.';
        $editar = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = $_POST['csrf_token'] ?? '';

        if (!hash_equals($_SESSION['csrf_usuarios'], $token)) {
            throw new RuntimeException('La sesión venció. Recarga la página.');
        }

        $accion = $_POST['accion'] ?? '';

        if ($accion === 'crear') {
            $nombre = trim($_POST['nombre'] ?? '');
            $correo = strtolower(trim($_POST['correo'] ?? ''));
            $password = $_POST['password'] ?? '';
            $idRol = filter_input(INPUT_POST, 'id_rol', FILTER_VALIDATE_INT);

            if ($nombre === '' || mb_strlen($nombre) > 100) {
                throw new RuntimeException('Ingresa un nombre válido de máximo 100 caracteres.');
            }

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
                throw new RuntimeException('Ingresa un correo electrónico válido.');
            }

            if (strlen($password) < 12) {
                throw new RuntimeException('La contraseña debe tener mínimo 12 caracteres.');
            }

            if (!$idRol) {
                throw new RuntimeException('Selecciona un rol.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_rol FROM roles WHERE id_rol = ?"
            );
            $consulta->execute([$idRol]);

            if (!$consulta->fetch()) {
                throw new RuntimeException('El rol seleccionado no es válido.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario FROM usuarios WHERE correo = ?"
            );
            $consulta->execute([$correo]);

            if ($consulta->fetch()) {
                throw new RuntimeException('Ya existe una cuenta con ese correo.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $consulta = $conexion->prepare(
                "INSERT INTO usuarios (id_rol, nombre, correo, password_hash, activo)
                 VALUES (?, ?, ?, ?, 1)"
            );

            $consulta->execute([$idRol, $nombre, $correo, $hash]);

            $_SESSION['mensaje_usuarios'] = 'Usuario creado correctamente.';
            header('Location: usuarios.php');
            exit;
        }

        if ($accion === 'editar') {
            $id = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
            $nombre = trim($_POST['nombre'] ?? '');
            $correo = strtolower(trim($_POST['correo'] ?? ''));
            $password = $_POST['password'] ?? '';
            $idRol = filter_input(INPUT_POST, 'id_rol', FILTER_VALIDATE_INT);

            if (!$id || $nombre === '' || mb_strlen($nombre) > 100) {
                throw new RuntimeException('Los datos del usuario no son válidos.');
            }

            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo) > 150) {
                throw new RuntimeException('Ingresa un correo electrónico válido.');
            }

            if (!$idRol) {
                throw new RuntimeException('Selecciona un rol.');
            }

            if ($password !== '' && strlen($password) < 12) {
                throw new RuntimeException('La nueva contraseña debe tener mínimo 12 caracteres.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario, id_rol, activo
                 FROM usuarios WHERE id_usuario = ?"
            );
            $consulta->execute([$id]);
            $existente = $consulta->fetch();

            if (!$existente) {
                throw new RuntimeException('El usuario no existe.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_rol FROM roles WHERE id_rol = ?"
            );
            $consulta->execute([$idRol]);

            if (!$consulta->fetch()) {
                throw new RuntimeException('El rol seleccionado no es válido.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario FROM usuarios
                 WHERE correo = ? AND id_usuario <> ?"
            );
            $consulta->execute([$correo, $id]);

            if ($consulta->fetch()) {
                throw new RuntimeException('Ese correo ya está registrado por otro usuario.');
            }

            // Evitar dejar el sistema sin administradores activos.
            if (
                (int) $existente['id_rol'] === 1 &&
                (int) $existente['activo'] === 1 &&
                $idRol !== 1
            ) {
                $cantidad = (int) $conexion->query(
                    "SELECT COUNT(*) FROM usuarios
                     WHERE id_rol = 1 AND activo = 1"
                )->fetchColumn();

                if ($cantidad <= 1) {
                    throw new RuntimeException('No puedes quitar el último administrador activo.');
                }
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $consulta = $conexion->prepare(
                    "UPDATE usuarios
                     SET nombre = ?, correo = ?, id_rol = ?, password_hash = ?
                     WHERE id_usuario = ?"
                );

                $consulta->execute([$nombre, $correo, $idRol, $hash, $id]);
            } else {
                $consulta = $conexion->prepare(
                    "UPDATE usuarios
                     SET nombre = ?, correo = ?, id_rol = ?
                     WHERE id_usuario = ?"
                );

                $consulta->execute([$nombre, $correo, $idRol, $id]);
            }

            // Actualizar los datos de la sesión si se editó la cuenta actual.
            if ($id === $idActual) {
                $consulta = $conexion->prepare(
                    "SELECT r.nombre
                     FROM usuarios u
                     INNER JOIN roles r ON u.id_rol = r.id_rol
                     WHERE u.id_usuario = ? AND u.activo = 1"
                );

                $consulta->execute([$id]);
                $rolActualizado = $consulta->fetchColumn();

                if (!$rolActualizado) {
                    $_SESSION = [];
                    session_regenerate_id(true);
                    header('Location: logout.php');
                    exit;
                }

                $_SESSION['nombre'] = $nombre;
                $_SESSION['correo'] = $correo;
                $_SESSION['rol'] = $rolActualizado;

                session_regenerate_id(true);

                $_SESSION['mensaje_usuarios'] = 'Usuario actualizado correctamente.';

                // Si perdió el rol de administrador, ya no puede permanecer en Usuarios.
                if ($rolActualizado !== 'Administrador') {
                    header('Location: dashboard.php');
                    exit;
                }
            }

            $_SESSION['mensaje_usuarios'] = 'Usuario actualizado correctamente.';
            header('Location: usuarios.php');
            exit;
        }

        if ($accion === 'cambiar_estado') {
            $id = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);

            if (!$id) {
                throw new RuntimeException('Usuario no válido.');
            }

            if ($id === $idActual) {
                throw new RuntimeException('No puedes desactivar tu propia cuenta.');
            }

            $consulta = $conexion->prepare(
                "SELECT id_usuario, id_rol, activo
                 FROM usuarios WHERE id_usuario = ?"
            );
            $consulta->execute([$id]);
            $usuario = $consulta->fetch();

            if (!$usuario) {
                throw new RuntimeException('El usuario no existe.');
            }

            $nuevoEstado = (int) $usuario['activo'] === 1 ? 0 : 1;

            if (
                $nuevoEstado === 0 &&
                (int) $usuario['id_rol'] === 1
            ) {
                $cantidad = (int) $conexion->query(
                    "SELECT COUNT(*) FROM usuarios
                     WHERE id_rol = 1 AND activo = 1"
                )->fetchColumn();

                if ($cantidad <= 1) {
                    throw new RuntimeException('No puedes desactivar el último administrador activo.');
                }
            }

            $consulta = $conexion->prepare(
                "UPDATE usuarios SET activo = ? WHERE id_usuario = ?"
            );
            $consulta->execute([$nuevoEstado, $id]);

            $_SESSION['mensaje_usuarios'] = $nuevoEstado === 1
                ? 'Usuario activado correctamente.'
                : 'Usuario desactivado correctamente.';

            header('Location: usuarios.php');
            exit;
        }

        throw new RuntimeException('Acción no reconocida.');

    } catch (Throwable $e) {
        error_log('Error en usuarios: ' . $e->getMessage());

        $error = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'No fue posible completar la operación.';
    }
}

$usuarios = $conexion->query(
    "SELECT u.id_usuario, u.nombre, u.correo, u.activo,
            u.fecha_creacion, r.nombre AS rol
     FROM usuarios u
     INNER JOIN roles r ON u.id_rol = r.id_rol
     ORDER BY u.fecha_creacion DESC"
)->fetchAll();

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
    <title>Hannaky HelpDesk - Usuarios</title>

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
        <a href="tickets.php" class="nav-link">Tickets</a>
        <a href="usuarios.php" class="nav-link active">Usuarios</a>
        <a href="reportes.php" class="nav-link">Reportes</a>
        <a href="configuracion.php" class="nav-link">Configuración</a>
    </nav>

    <a href="logout.php" class="logout-link">Cerrar sesión</a>
</aside>

<div id="sidebarOverlay"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:999;">
</div>

<main class="main-content">

    <header class="top-header">
        <div class="d-flex align-items-center gap-3">
            <button class="hamburger" id="hamburgerBtn" type="button">Menú</button>

            <div class="page-title">
                <h1><span>Usuarios</span></h1>
                <small>Administración de cuentas y permisos</small>
            </div>
        </div>

        <div class="user-info">
            <div class="avatar"><?= escapar($iniciales) ?></div>
            <div class="user-details">
                <div class="name"><?= escapar($nombreActual) ?></div>
                <div class="role"><?= escapar($_SESSION['rol']) ?></div>
            </div>
        </div>
    </header>

    <div class="content-area">

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-success"><?= escapar($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= escapar($error) ?></div>
        <?php endif; ?>

        <div class="form-card mb-4">
            <div class="card-header">
                <?= $usuarioEditar ? 'Editar usuario' : 'Crear usuario' ?>
            </div>

            <div class="card-body">

                <form method="POST" action="usuarios.php<?= $usuarioEditar ? '?editar=' . (int) $usuarioEditar['id_usuario'] : '' ?>">

                    <input type="hidden" name="csrf_token"
                           value="<?= escapar($_SESSION['csrf_usuarios']) ?>">

                    <input type="hidden" name="accion"
                           value="<?= $usuarioEditar ? 'editar' : 'crear' ?>">

                    <?php if ($usuarioEditar): ?>
                        <input type="hidden" name="id_usuario"
                               value="<?= (int) $usuarioEditar['id_usuario'] ?>">
                    <?php endif; ?>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label" for="nombre">Nombre completo</label>
                            <input class="form-control" type="text" id="nombre"
                                   name="nombre" maxlength="100" required
                                   value="<?= escapar($usuarioEditar['nombre'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="correo">Correo electrónico</label>
                            <input class="form-control" type="email" id="correo"
                                   name="correo" maxlength="150" required
                                   value="<?= escapar($usuarioEditar['correo'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="id_rol">Rol</label>
                            <select class="form-select" id="id_rol" name="id_rol" required>
                                <option value="">Seleccionar rol...</option>

                                <?php foreach ($roles as $rol): ?>
                                    <option value="<?= (int) $rol['id_rol'] ?>"
                                        <?= isset($usuarioEditar['id_rol']) &&
                                            (int) $usuarioEditar['id_rol'] === (int) $rol['id_rol']
                                            ? 'selected' : '' ?>>
                                        <?= escapar($rol['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="password">
                                <?= $usuarioEditar ? 'Nueva contraseña (opcional)' : 'Contraseña' ?>
                            </label>

                            <input class="form-control" type="password"
                                   id="password" name="password"
                                   minlength="12"
                                   <?= $usuarioEditar ? '' : 'required' ?>
                                   autocomplete="new-password"
                                   placeholder="<?= $usuarioEditar ? 'Dejar vacío para conservarla' : 'Mínimo 12 caracteres' ?>">
                        </div>

                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-guardar">
                            <?= $usuarioEditar ? 'Guardar cambios' : 'Crear usuario' ?>
                        </button>

                        <?php if ($usuarioEditar): ?>
                            <a href="usuarios.php" class="btn-cancelar">Cancelar</a>
                        <?php endif; ?>
                    </div>

                </form>
            </div>
        </div>

        <div class="form-card">
            <div class="card-header">Usuarios registrados</div>

            <div class="card-body">
                <div class="mb-3 text-secondary">
                    Total de usuarios: <?= count($usuarios) ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">

                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Correo</th>
                                <th>Rol</th>
                                <th>Estado</th>
                                <th>Fecha de registro</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!$usuarios): ?>
                            <tr>
                                <td colspan="6" class="text-center">
                                    No hay usuarios registrados.
                                </td>
                            </tr>
                        <?php else: ?>

                            <?php foreach ($usuarios as $usuario): ?>
                                <tr>
                                    <td><?= escapar($usuario['nombre']) ?></td>
                                    <td><?= escapar($usuario['correo']) ?></td>
                                    <td><?= escapar($usuario['rol']) ?></td>

                                    <td>
                                        <?php if ((int) $usuario['activo'] === 1): ?>
                                            <span class="badge text-bg-success">Activo</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-secondary">Inactivo</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= date('d/m/Y', strtotime($usuario['fecha_creacion'])) ?>
                                    </td>

                                    <td>
                                        <div class="d-flex gap-2 flex-wrap">

                                            <a class="btn btn-sm btn-primary"
                                               href="usuarios.php?editar=<?= (int) $usuario['id_usuario'] ?>">
                                                Editar
                                            </a>

                                            <?php if ((int) $usuario['id_usuario'] !== $idActual): ?>
                                                <form method="POST" action="usuarios.php"
                                                      onsubmit="return confirm('¿Deseas cambiar el estado de esta cuenta?');">

                                                    <input type="hidden" name="csrf_token"
                                                           value="<?= escapar($_SESSION['csrf_usuarios']) ?>">

                                                    <input type="hidden" name="accion"
                                                           value="cambiar_estado">

                                                    <input type="hidden" name="id_usuario"
                                                           value="<?= (int) $usuario['id_usuario'] ?>">

                                                    <?php if ((int) $usuario['activo'] === 1): ?>
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger">
                                                            Desactivar
                                                        </button>
                                                    <?php else: ?>
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-success">
                                                            Activar
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php endif; ?>

                                        </div>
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
