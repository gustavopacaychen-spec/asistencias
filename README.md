# PREU Control Estudiantil

Aplicacion web en PHP, MySQL, Bootstrap 5 y JavaScript para control de estudiantes, docentes, cursos y asistencias.

## Instalacion en XAMPP

1. Copia o conserva esta carpeta dentro de `C:\xampp\htdocs\`.
2. Inicia Apache y MySQL desde el panel de XAMPP.
3. Importa `database/preu_asistencias_2026.sql` desde phpMyAdmin o con el cliente MySQL.
4. Abre `http://localhost/sistema%20de%20asistencias/`.

## Credenciales de prueba

- Administrador: `DULDE@GMAIL.COM` / `admin123`
- Docente: `danielchenxp@gmail.com` / `docente123`
- Estudiante: `david@gmail.com` / `estudiante123`

Tambien puedes entrar con el campo `usuario`:

- `dulde`
- `danielchenxp`
- `david`

## Conexion

La conexion principal esta en `config/conexion.php` y usa:

- Servidor: `localhost`
- Usuario: `root`
- Contrasena: vacia
- Base de datos: `preu_asistencias_2026`
