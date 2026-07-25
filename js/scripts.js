/**
 * Hannaky HelpDesk - Scripts Globales
 * EV04 - Maquetación de la interfaz gráfica en HTML
 */

// ============================================
// 1. SIDEBAR TOGGLE (Móvil)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const hamburgerBtn = document.getElementById('hamburgerBtn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (hamburgerBtn && sidebar && overlay) {
        function toggleSidebar() {
            sidebar.classList.toggle('open');
            overlay.style.display = sidebar.classList.contains('open') ? 'block' : 'none';
        }

        hamburgerBtn.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);
    }
});

// ============================================
// 2. DROP ZONE (Formulario)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('fileInput');

    if (dropZone && fileInput) {
        dropZone.addEventListener('click', () => fileInput.click());

        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.style.borderColor = '#0066FF';
            dropZone.style.background = '#E6F0FF';
        });

        dropZone.addEventListener('dragleave', () => {
            dropZone.style.borderColor = '#D1D5DB';
            dropZone.style.background = '#F9FAFB';
        });

        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.style.borderColor = '#D1D5DB';
            dropZone.style.background = '#F9FAFB';
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                alert('📎 ' + e.dataTransfer.files.length + ' archivo(s) seleccionado(s)');
            }
        });

        fileInput.addEventListener('change', function() {
            if (this.files.length) {
                alert('📎 ' + this.files.length + ' archivo(s) seleccionado(s)');
            }
        });
    }
});

// ============================================
// 3. RESUMEN EN VIVO (Formulario)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const categoria = document.getElementById('categoria');
    const prioridad = document.getElementById('prioridad');
    const resumenCategoria = document.getElementById('resumenCategoria');
    const resumenPrioridad = document.getElementById('resumenPrioridad');

    if (categoria && resumenCategoria) {
        categoria.addEventListener('change', function() {
            resumenCategoria.textContent = this.value || '—';
        });
    }

    if (prioridad && resumenPrioridad) {
        prioridad.addEventListener('change', function() {
            resumenPrioridad.textContent = this.value || '—';
        });
    }
});

// ============================================
// 4. TOGGLE PASSWORD (Login)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const togglePassword = document.getElementById('togglePassword');

    if (togglePassword) {
        togglePassword.addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
    }
});

// ============================================
// 5. FAB BUTTON (Móvil)
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const fabBtn = document.getElementById('fabBtn');

    if (fabBtn) {
        fabBtn.addEventListener('click', function() {
            window.location.href = 'nuevo-ticket.html';
        });
    }
});

// ============================================
// 6. CREATE TICKET BUTTON
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const createTicketBtn = document.querySelector('.btn-create-ticket');

    if (createTicketBtn) {
        createTicketBtn.addEventListener('click', function() {
            window.location.href = 'nuevo-ticket.html';
        });
    }
});

// ============================================
// 7. FORMULARIO SUBMIT & RESET
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const ticketForm = document.getElementById('ticketForm');

    if (ticketForm) {
        // Submit
        ticketForm.addEventListener('submit', function(e) {
            e.preventDefault();
            alert('✅ Ticket registrado exitosamente!\n🚀 Redirigiendo al Dashboard...');
            window.location.href = 'dashboard.html';
        });

        // Reset
        const resetBtn = ticketForm.querySelector('button[type="reset"]');
        if (resetBtn) {
            resetBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (confirm('¿Estás seguro de cancelar? Los datos no serán guardados.')) {
                    ticketForm.reset();
                    // Resetear resumen
                    const resumenCategoria = document.getElementById('resumenCategoria');
                    const resumenPrioridad = document.getElementById('resumenPrioridad');
                    if (resumenCategoria) resumenCategoria.textContent = '💻 Software';
                    if (resumenPrioridad) resumenPrioridad.textContent = '🟠 Alta';
                    alert('🧹 Formulario limpiado.');
                }
            });
        }
    }
});

// ============================================
// 8. LOGIN SUBMIT
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const loginForm = document.querySelector('.login-card form');

    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            e.preventDefault();
            // Validación simple
            const email = document.getElementById('email');
            const password = document.getElementById('password');
            if (email && password) {
                if (email.value.trim() === '' || password.value.trim() === '') {
                    alert('⚠️ Por favor, complete todos los campos.');
                    return;
                }
                alert('✅ Inicio de sesión exitoso!\n🚀 Redirigiendo al Dashboard...');
                window.location.href = 'dashboard.html';
            }
        });
    }
});

console.log('🚀 Hannaky HelpDesk - Maquetación EV04 cargada correctamente.');
console.log('👤 Administradora: Maria Maluche');