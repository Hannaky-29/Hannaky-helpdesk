# Hannaky HelpDesk

Sistema web de gestión de solicitudes de soporte técnico, desarrollado para administrar tickets, usuarios y actividades de atención.

## Características

- Inicio de sesión con autenticación segura mediante contraseñas cifradas.
- Gestión de usuarios y roles.
- Creación, consulta y seguimiento de tickets.
- Asignación de tickets a técnicos.
- Clasificación por categorías, prioridades y estados.
- Comentarios e historial de cambios de estado.
- Adjuntar y descargar archivos en los tickets.
- Panel principal con indicadores de gestión.
- Reportes de actividad y estadísticas.
- Exportación de reportes a Excel y PDF.

## Roles del sistema

| Rol | Funciones |
|---|---|
| Administrador | Gestionar usuarios, consultar tickets, asignar técnicos y generar reportes. |
| Técnico | Consultar y gestionar los tickets asignados. |
| Empleado | Crear tickets y consultar sus propias solicitudes. |

## Tecnologías utilizadas

- PHP 8.5
- MariaDB
- HTML5
- CSS3
- JavaScript
- Bootstrap
- Composer
- PhpSpreadsheet (exportación Excel)
- Dompdf (exportación PDF)
- PDO (conexión a base de datos)

## Requisitos

- Servidor PHP 8.5 o compatible.
- MariaDB.
- Composer.
- Extensión PDO para MySQL.
- Extensiones PHP necesarias para las dependencias y la carga de archivos, como Fileinfo, GD e Iconv.

## Instalación

### 1. Obtener el proyecto

Clonar el repositorio:

```bash
git clone https://github.com/Hannaky-29/Hannaky-helpdesk.git
cd Hannaky-helpdesk
```

### 2. Instalar dependencias

```bash
composer install
```

### 3. Crear la base de datos

Crear la base de datos `hannaky_helpdesk` en MariaDB.

Importar el esquema:

```bash
mariadb -u helpdesk_app -p hannaky_helpdesk < hannaky_helpdesk_esquema.sql
```

El usuario de base de datos debe tener los permisos necesarios sobre `hannaky_helpdesk`.

### 4. Configurar la conexión

Crear el directorio privado de configuración:

```bash
mkdir -p ~/.config/hannaky-helpdesk
chmod 700 ~/.config/hannaky-helpdesk
```

Crear el archivo:

```bash
nano ~/.config/hannaky-helpdesk/database.ini
```

Agregar la configuración correspondiente:

```ini
DB_HOST=localhost
DB_NAME=hannaky_helpdesk
DB_USER=helpdesk_app
DB_PASS=TU_CONTRASEÑA
```

Reemplazar los valores por los datos de conexión del entorno.

Proteger el archivo:

```bash
chmod 600 ~/.config/hannaky-helpdesk/database.ini
```

### 5. Crear el administrador

Ejecutar el asistente desde la terminal:

```bash
php crear-admin.php
```

Seguir las instrucciones para registrar el usuario administrador.

### 6. Iniciar el servidor de desarrollo

Desde la carpeta del proyecto:

```bash
php -S 127.0.0.1:8000
```

Abrir en el navegador:

http://127.0.0.1:8000

## Almacenamiento de archivos

Los archivos adjuntos se almacenan fuera del directorio público del proyecto, en una carpeta privada denominada `hannaky-helpdesk-storage/adjuntos`.

El sistema valida los tipos de archivo permitidos y limita el tamaño de cada archivo a 10 MB.

Formatos admitidos: JPG, JPEG, PNG y PDF.

## Estructura del proyecto

```text
Hannaky-helpdesk/
├── config/
│   └── database.php
├── css/
│   └── styles.css
├── js/
│   └── scripts.js
├── vendor/
├── composer.json
├── composer.lock
├── crear-admin.php
├── dashboard.php
├── descargar-adjunto.php
├── exportar-excel.php
├── exportar-pdf.php
├── hannaky_helpdesk_esquema.sql
├── index.php
├── login.php
├── logout.php
├── nuevo-ticket.php
├── reportes.php
├── tickets.php
├── usuarios.php
└── ver-ticket.php
```

## Seguridad

- Contraseñas almacenadas mediante funciones de hash de PHP.
- Consultas preparadas mediante PDO.
- Control de acceso según el rol del usuario.
- Validación de archivos adjuntos.
- Almacenamiento privado de archivos.
- Credenciales de conexión fuera del repositorio.

## Autora

**Hannaky-29**

Proyecto desarrollado con fines formativos y de práctica en desarrollo de software.
