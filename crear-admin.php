
<?php

// Este archivo solo debe ejecutarse desde la terminal.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acceso no permitido.');
}

try {
    $conexion = require __DIR__ . '/config/database.php';

    echo "=== CREAR ADMINISTRADOR ===\n\n";

    echo "Nombre completo: ";
    $nombre = trim(fgets(STDIN));

    echo "Correo electrónico: ";
    $correo = trim(fgets(STDIN));

    echo "Contraseña: ";
    $password = trim(fgets(STDIN));

    if ($nombre === '' || $correo === '' || $password === '') {
        exit("\nTodos los campos son obligatorios.\n");
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        exit("\nEl correo electrónico no es válido.\n");
    }

    if (strlen($password) < 12) {
        exit("\nLa contraseña debe tener al menos 12 caracteres.\n");
    }

    $consulta = $conexion->prepare(
        'SELECT id_usuario FROM usuarios WHERE correo = :correo LIMIT 1'
    );

    $consulta->execute(['correo' => $correo]);

    if ($consulta->fetch()) {
        exit("\nYa existe un usuario con ese correo.\n");
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $consulta = $conexion->prepare(
        'INSERT INTO usuarios
            (id_rol, nombre, correo, password_hash, activo)
         VALUES
            (1, :nombre, :correo, :password_hash, 1)'
    );

    $consulta->execute([
        'nombre' => $nombre,
        'correo' => $correo,
        'password_hash' => $passwordHash
    ]);

    echo "\nAdministrador creado correctamente.\n";
    echo "ID: " . $conexion->lastInsertId() . "\n";
    echo "Correo: " . $correo . "\n";

} catch (Throwable $e) {
    error_log('Error al crear administrador: ' . $e->getMessage());
    exit("\nNo fue posible crear el administrador.\n");
}
