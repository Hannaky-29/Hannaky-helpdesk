
<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$correo = strtolower(trim($_POST['correo'] ?? ''));
$password = $_POST['password'] ?? '';
$ip = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';

if ($correo === '' || $password === '') {
    $_SESSION['login_error'] = 'Ingresa tu correo y contraseña.';
    header('Location: index.php');
    exit;
}

try {
    $conexion = require __DIR__ . '/config/database.php';

    $identificador = hash('sha256', $ip . '|' . $correo);

    // Comprobar si existe un bloqueo vigente.
    $consulta = $conexion->prepare(
        "SELECT bloqueado_hasta
         FROM intentos_login
         WHERE identificador = ?
         AND bloqueado_hasta > NOW()
         LIMIT 1"
    );

    $consulta->execute([$identificador]);
    $bloqueo = $consulta->fetch();

    if ($bloqueo) {
        $_SESSION['login_error'] =
            'Demasiados intentos fallidos. Intenta nuevamente dentro de 15 minutos.';

        header('Location: index.php');
        exit;
    }

    $consulta = $conexion->prepare(
        'SELECT
            u.id_usuario,
            u.nombre,
            u.correo,
            u.password_hash,
            u.activo,
            r.nombre AS rol
         FROM usuarios u
         INNER JOIN roles r ON u.id_rol = r.id_rol
         WHERE u.correo = :correo
         LIMIT 1'
    );

    $consulta->execute([
        'correo' => $correo
    ]);

    $usuario = $consulta->fetch();

    if (
        !$usuario ||
        !$usuario['activo'] ||
        !password_verify($password, $usuario['password_hash'])
    ) {
        $conexion->beginTransaction();

        // Crear el registro si todavía no existe.
        $consulta = $conexion->prepare(
            "INSERT IGNORE INTO intentos_login
                (identificador, intentos, ventana_inicio, bloqueado_hasta)
             VALUES (?, 0, NOW(), NULL)"
        );

        $consulta->execute([$identificador]);

        // Bloquear el registro durante la actualización.
        $consulta = $conexion->prepare(
            "SELECT
                intentos,
                (ventana_inicio <= DATE_SUB(NOW(), INTERVAL 15 MINUTE))
                    AS ventana_expirada
             FROM intentos_login
             WHERE identificador = ?
             FOR UPDATE"
        );

        $consulta->execute([$identificador]);
        $registro = $consulta->fetch();

        $ventanaExpirada = (bool) $registro['ventana_expirada'];

        $intentos = $ventanaExpirada
            ? 1
            : (int) $registro['intentos'] + 1;

        // Actualizar contador y aplicar bloqueo al quinto intento.
        $consulta = $conexion->prepare(
            "UPDATE intentos_login
             SET intentos = ?,
                 ventana_inicio = IF(?, NOW(), ventana_inicio),
                 bloqueado_hasta = IF(
                     ? >= 5,
                     DATE_ADD(NOW(), INTERVAL 15 MINUTE),
                     NULL
                 )
             WHERE identificador = ?"
        );

        $consulta->execute([
            $intentos,
            $ventanaExpirada ? 1 : 0,
            $intentos,
            $identificador
        ]);

        $conexion->commit();

        $_SESSION['login_error'] = 'Correo o contraseña incorrectos.';
        header('Location: index.php');
        exit;
    }

    // Eliminar los intentos cuando el acceso es correcto.
    $consulta = $conexion->prepare(
        "DELETE FROM intentos_login WHERE identificador = ?"
    );

    $consulta->execute([$identificador]);

    session_regenerate_id(true);

    $_SESSION['id_usuario'] = $usuario['id_usuario'];
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['correo'] = $usuario['correo'];
    $_SESSION['rol'] = $usuario['rol'];

    switch ($usuario['rol']) {
        case 'Administrador':
        case 'Tecnico':
        case 'Empleado':
            header('Location: dashboard.php');
            break;

        default:
            session_unset();
            session_destroy();

            header('Location: index.php');
            exit;
    }

    exit;

} catch (Throwable $e) {
    if (isset($conexion) && $conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log('Error en inicio de sesión: ' . $e->getMessage());

    $_SESSION['login_error'] = 'No fue posible iniciar sesión. Intenta nuevamente.';
    header('Location: index.php');
    exit;
}
