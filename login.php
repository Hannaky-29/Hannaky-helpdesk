
<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$correo = trim($_POST['correo'] ?? '');
$password = $_POST['password'] ?? '';

if ($correo === '' || $password === '') {
    $_SESSION['login_error'] = 'Ingresa tu correo y contraseña.';
    header('Location: index.php');
    exit;
}

try {
    $conexion = require __DIR__ . '/config/database.php';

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
        $_SESSION['login_error'] = 'Correo o contraseña incorrectos.';
        header('Location: index.php');
        exit;
    }

    session_regenerate_id(true);

    $_SESSION['id_usuario'] = $usuario['id_usuario'];
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['correo'] = $usuario['correo'];
    $_SESSION['rol'] = $usuario['rol'];

    switch ($usuario['rol']) {
        case 'Administrador':
            header('Location: dashboard.php');
            break;

        case 'Tecnico':
            header('Location: dashboard.php');
            break;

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
    error_log('Error en inicio de sesión: ' . $e->getMessage());

    $_SESSION['login_error'] = 'No fue posible iniciar sesión. Intenta nuevamente.';
    header('Location: index.php');
    exit;
}
