
<?php
session_start();

if (!isset($_SESSION['id_usuario'])) {
    http_response_code(401);
    exit('Debes iniciar sesión.');
}

$conexion = require __DIR__ . '/config/database.php';

$idUsuario = (int) $_SESSION['id_usuario'];
$rol = $_SESSION['rol'] ?? '';

$idAdjunto = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idAdjunto) {
    http_response_code(400);
    exit('Identificador de archivo no válido.');
}

try {
    // Consultar el archivo y los datos de su ticket.
    $consulta = $conexion->prepare(
        "SELECT
            a.id_adjunto,
            a.nombre_archivo,
            a.ruta_archivo,
            a.tipo_mime,
            a.tamano_bytes,
            t.id_usuario,
            t.id_tecnico
        FROM adjuntos a
        INNER JOIN tickets t ON a.id_ticket = t.id_ticket
        WHERE a.id_adjunto = ?"
    );

    $consulta->execute([$idAdjunto]);
    $archivo = $consulta->fetch();

    if (!$archivo) {
        http_response_code(404);
        exit('El archivo solicitado no existe.');
    }

    // Comprobar permisos según el rol.
    $tieneAcceso = false;

    if ($rol === 'Administrador') {
        $tieneAcceso = true;
    } elseif ($rol === 'Tecnico') {
        $tieneAcceso = (int) $archivo['id_tecnico'] === $idUsuario;
    } else {
        $tieneAcceso = (int) $archivo['id_usuario'] === $idUsuario;
    }

    if (!$tieneAcceso) {
        http_response_code(403);
        exit('No tienes permiso para descargar este archivo.');
    }

    // Comprobar que el archivo esté dentro del almacenamiento permitido.
    $directorioPermitido = realpath(
        dirname(__DIR__) . '/hannaky-helpdesk-storage/adjuntos'
    );

    $rutaArchivo = realpath($archivo['ruta_archivo']);

    if (
        $directorioPermitido === false ||
        $rutaArchivo === false ||
        !is_file($rutaArchivo) ||
        !str_starts_with(
            $rutaArchivo,
            $directorioPermitido . DIRECTORY_SEPARATOR
        )
    ) {
        http_response_code(404);
        exit('El archivo no está disponible.');
    }

    // Verificar nuevamente el tipo real del archivo.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($rutaArchivo);

    $tiposPermitidos = [
        'image/jpeg',
        'image/png',
        'application/pdf'
    ];

    if (!in_array($mime, $tiposPermitidos, true)) {
        http_response_code(415);
        exit('El formato del archivo no está permitido.');
    }

    // Preparar el nombre original para la descarga.
    $nombre = basename($archivo['nombre_archivo']);

    $nombreAscii = preg_replace(
        '/[^A-Za-z0-9._-]/',
        '_',
        $nombre
    );

    if ($nombreAscii === '' || $nombreAscii === false) {
        $nombreAscii = 'adjunto';
    }

    // Enviar el archivo como descarga.
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($rutaArchivo));
    header('Content-Disposition: attachment; filename="' .
        $nombreAscii . '"; filename*=UTF-8\'\'' .
        rawurlencode($nombre));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');

    readfile($rutaArchivo);
    exit;

} catch (Throwable $e) {
    error_log('Error al descargar adjunto: ' . $e->getMessage());

    http_response_code(500);
    exit('No fue posible descargar el archivo.');
}
