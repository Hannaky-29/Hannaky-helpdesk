
<?php

$configPath = getenv('HOME') . '/.config/hannaky-helpdesk/database.ini';

if (!is_file($configPath)) {
    throw new RuntimeException('No se encontró el archivo de configuración.');
}

$config = parse_ini_file($configPath);

if ($config === false) {
    throw new RuntimeException('No se pudo leer la configuración.');
}

try {
    $conexion = new PDO(
        "mysql:host={$config['DB_HOST']};dbname={$config['DB_NAME']};charset=utf8mb4",
        $config['DB_USER'],
        $config['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    return $conexion;

} catch (PDOException $e) {
    error_log('Error de conexión con la base de datos: ' . $e->getMessage());
    throw new RuntimeException('No fue posible conectar con la base de datos.');
}
