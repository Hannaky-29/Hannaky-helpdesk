
<?php
session_start();

// Si ya inició sesión, enviarlo al dashboard
if (isset($_SESSION['id_usuario'])) {
    header('Location: dashboard.php');
    exit;
}

// Mensaje de error del inicio de sesión
$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <title>Hannaky HelpDesk - Login</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />

    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet" />

    <!-- Estilos Globales -->
    <link rel="stylesheet" href="css/styles.css" />
</head>

<body class="login-page">

    <div class="login-card">

        <!-- Logo -->
        <div class="logo">
            <span class="logo-icon">🚀</span>
            <span class="logo-text">Hannaky Helpdesk</span>
        </div>

        <div class="logo-sub">TI</div>

        <h2>Iniciar <span>Sesión</span></h2>

        <!-- Mensaje de error -->
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- Formulario de inicio de sesión -->
        <form method="POST" action="login.php">

            <!-- Correo -->
            <div class="mb-3">
                <label for="email" class="form-label">
                    <i class="fas fa-envelope"></i>
                    Correo electrónico
                </label>

                <input
                    type="email"
                    class="form-control"
                    id="email"
                    name="correo"
                    placeholder="Ingresa tu correo electrónico"
                    autocomplete="username"
                    required
                />
            </div>

            <!-- Contraseña -->
            <div class="mb-3">
                <label for="password" class="form-label">
                    <i class="fas fa-lock"></i>
                    Contraseña
                </label>

                <div class="input-group">
                    <input
                        type="password"
                        class="form-control"
                        id="password"
                        name="password"
                        placeholder="Ingresa tu contraseña"
                        autocomplete="current-password"
                        required
                    />

                    <span
                        class="input-group-text"
                        id="togglePassword"
                        role="button"
                        tabindex="0"
                        aria-label="Mostrar u ocultar contraseña"
                    >
                        <i class="fas fa-eye"></i>
                    </span>
                </div>
            </div>

            <!-- Recordarme y recuperar contraseña -->
            <div class="d-flex justify-content-between align-items-center mb-4">

                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="remember"
                        name="remember"
                        value="1"
                    />

                    <label class="form-check-label" for="remember">
                        Recordarme
                    </label>
                </div>

                <a href="#" class="forgot-link">
                    🔑 ¿Olvidaste tu clave?
                </a>

            </div>

            <!-- Botón ingresar -->
            <button type="submit" class="btn-primary-custom">
                🚀 INGRESAR AL SISTEMA
            </button>

        </form>

        <!-- Footer -->
        <div class="footer-legal">
            &copy; 2026 Hannaky Helpdesk. Todos los derechos reservados.
        </div>

    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Scripts Globales -->
    <script src="js/scripts.js"></script>

</body>
</html>
