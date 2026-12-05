
/**
 * Hannaky HelpDesk
 * Scripts globales de la aplicación
 */

document.addEventListener('DOMContentLoaded', function () {

    // ============================================
    // 1. SIDEBAR TOGGLE (Móvil)
    // ============================================

    const hamburgerBtn = document.getElementById('hamburgerBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (hamburgerBtn && sidebar && overlay) {

        function toggleSidebar() {
            sidebar.classList.toggle('open');

            overlay.style.display = sidebar.classList.contains('open')
                ? 'block'
                : 'none';
        }

        hamburgerBtn.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);
    }


    // ============================================
    // 2. DROP ZONE (Formulario de tickets)
    // ============================================

    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('fileInput');

    if (dropZone && fileInput) {

        dropZone.addEventListener('click', function () {
            fileInput.click();
        });

        dropZone.addEventListener('dragover', function (e) {
            e.preventDefault();

            dropZone.style.borderColor = '#0066FF';
            dropZone.style.background = '#E6F0FF';
        });

        dropZone.addEventListener('dragleave', function () {
            dropZone.style.borderColor = '#D1D5DB';
            dropZone.style.background = '#F9FAFB';
        });

        dropZone.addEventListener('drop', function (e) {
            e.preventDefault();

            dropZone.style.borderColor = '#D1D5DB';
            dropZone.style.background = '#F9FAFB';

            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;

                alert(
                    e.dataTransfer.files.length +
                    ' archivo(s) seleccionado(s)'
                );
            }
        });

        fileInput.addEventListener('change', function () {

            if (this.files.length) {
                alert(
                    this.files.length +
                    ' archivo(s) seleccionado(s)'
                );
            }

        });
    }


    // ============================================
    // 3. RESUMEN EN VIVO (Formulario de tickets)
    // ============================================

    const categoria = document.getElementById('categoria');
    const prioridad = document.getElementById('prioridad');

    const resumenCategoria = document.getElementById('resumenCategoria');
    const resumenPrioridad = document.getElementById('resumenPrioridad');

    if (categoria && resumenCategoria) {

        categoria.addEventListener('change', function () {
            resumenCategoria.textContent = this.value || '—';
        });

    }

    if (prioridad && resumenPrioridad) {

        prioridad.addEventListener('change', function () {
            resumenPrioridad.textContent = this.value || '—';
        });

    }


    // ============================================
    // 4. MOSTRAR / OCULTAR CONTRASEÑA
    // ============================================

    const togglePassword = document.getElementById('togglePassword');

    if (togglePassword) {

        function cambiarVisibilidad() {

            const passwordInput = document.getElementById('password');

            if (!passwordInput) {
                return;
            }

            const icon = togglePassword.querySelector('i');

            if (passwordInput.type === 'password') {

                passwordInput.type = 'text';

                if (icon) {
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }

            } else {

                passwordInput.type = 'password';

                if (icon) {
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }

            }
        }

        togglePassword.addEventListener('click', cambiarVisibilidad);

        togglePassword.addEventListener('keydown', function (e) {

            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                cambiarVisibilidad();
            }

        });

    }


    // ============================================
    // 5. BOTÓN FLOTANTE MÓVIL
    // ============================================

    const fabBtn = document.getElementById('fabBtn');

    if (fabBtn) {

        fabBtn.addEventListener('click', function () {
            window.location.href = 'nuevo-ticket.php';
        });

    }


    // ============================================
    // 6. BOTÓN CREAR TICKET
    // ============================================

    const createTicketBtn = document.querySelector('.btn-create-ticket');

    if (createTicketBtn) {

        createTicketBtn.addEventListener('click', function (e) {

            // Si es un enlace, permitir su navegación normal.
            if (createTicketBtn.tagName !== 'A') {
                window.location.href = 'nuevo-ticket.php';
            }

        });

    }


    // ============================================
    // 7. CANCELAR FORMULARIO DE TICKETS
    // ============================================

    const ticketForm = document.getElementById('ticketForm');

    if (ticketForm) {

        const resetBtn = ticketForm.querySelector('button[type="reset"]');

        if (resetBtn) {

            resetBtn.addEventListener('click', function (e) {

                e.preventDefault();

                if (confirm('¿Estás seguro de cancelar? Los datos no serán guardados.')) {

                    ticketForm.reset();

                    const resumenCategoria =
                        document.getElementById('resumenCategoria');

                    const resumenPrioridad =
                        document.getElementById('resumenPrioridad');

                    if (resumenCategoria) {
                        resumenCategoria.textContent = '—';
                    }

                    if (resumenPrioridad) {
                        resumenPrioridad.textContent = '—';
                    }

                }

            });

        }

    }


    // ============================================
    // 8. INICIO DE SESIÓN
    // ============================================

    /*
     * IMPORTANTE:
     * No interceptamos el formulario de login.
     * El navegador lo envía directamente mediante POST
     * a login.php para que PHP valide las credenciales.
     *
     * La autenticación se realiza en el servidor.
     */


    console.log('Hannaky HelpDesk cargado correctamente.');

});
