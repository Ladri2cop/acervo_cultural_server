---
title: Preguntas Frecuentes y Solución de Problemas (FAQ)
type: reference
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - faq
  - soporte
  - resolucion-problemas
  - ayuda
---

# ❓ Preguntas Frecuentes y Solución de Problemas (FAQ)

Esta sección reúne las dudas operativas más comunes de los usuarios y una guía de resolución de incidencias técnicas para administradores de sistemas.

---

## 1. Preguntas Frecuentes de Usuarios

### P1. ¿Por qué una pieza que acabo de registrar no aparece en el Catálogo General de consulta?
> **Respuesta**: Al registrar una pieza, esta ingresa automáticamente con estatus **"Pendiente"** (marcador azul). Para evitar que información incompleta se publique en el inventario oficial, las obras solo aparecen en el catálogo general una vez que un revisor o administrador las haya evaluado y autorizado mediante el botón verde del **Semáforo de Revisión**.

### P2. ¿Dónde quedaron los campos "Materia" y "Colección" en los formularios de Acervo?
> **Respuesta**: Por disposición normativa e institucional, se homologaron los formularios de **Acervo General**, **Acervo Arqueológico** y **Acervo Numismático** retirando los campos redundantes *Materia* y *Colección* de las vistas de registro, edición y detalle. La constitución física se captura en **Material** (vinculado dinámicamente con **Técnica**), mientras que la asignación oficial de colección se administra desde el módulo de Préstamos y Transferencias sin perder datos históricos.

### P3. ¿Cómo registro una obra que se encuentra en una dependencia fuera de los museos de la Secretaría?
> **Respuesta**: En el campo **Ubicación Física**, despliega la lista y selecciona la última opción: **"Otro (Especificar sede externa o dependencia)"**. Se habilitará de inmediato un campo de texto adicional para que escribas el nombre exacto de la sede (ejemplo: *Secretaría de Finanzas - Despacho Principal* o *Galería de Arte Bicentenario*).

### P4. Mi pieza fue devuelta con "Cambios Solicitados", ¿por qué no me deja guardar si ya edité un campo?
> **Respuesta**: Cuando el revisor marcó campos específicos en **Ver Expediente**, todos ellos aparecen resaltados en **ámbar** dentro del formulario de edición (y pasan a **verde** al modificarlos). El sistema exige corregir **todos los campos marcados** antes de permitir reenviar la pieza a revisión.

### P5. ¿Por qué no puedo registrar un préstamo o transferencia para una pieza específica?
> **Respuesta**: El sistema implementa candados estrictos de exclusividad patrimonial (validados tanto en interfaz como en servidor con HTTP `409 Conflict`):
> 1. Solo se pueden movilizar piezas con dictamen **Aprobado**.
> 2. Una pieza queda bloqueada mientras tenga otro movimiento vigente (**Pendiente de Aprobación** o **Préstamo Activo**).
> 3. Una pieza en **Restauración** (`pendiente_revision` o `en_restauracion`) tampoco puede prestarse ni transferirse hasta que concluya o se cancele su intervención.

### P6. ¿Por qué no puedo cancelar un préstamo que ya fue aceptado?
> **Respuesta**: Por control jurídico de custodia, las solicitudes en estatus **Pendiente de Aprobación** pueden cancelarse por roles con el permiso `cancelar_prestamo_transferencia`, pero una vez que el préstamo fue aceptado (**Activo**), **únicamente un Super Administrador** puede cancelarlo.

### P7. ¿Qué archivos PDF debo subir en Préstamos, Transferencias y Devoluciones?
> **Respuesta**: Todos los documentos deben ser estrictamente **PDF (`.pdf`)** válidos (máx. 20 MB):
> - **Préstamo**: exige dos archivos — **Formato de Salida (PDF)** y **Formato de Ingreso (PDF)** (se pueden incluir 1 o más piezas en el mismo trámite).
> - **Transferencia**: exige únicamente un archivo — **Oficio de Transferencia (PDF)**.
> - **Devolución**: exige dos archivos — **Formato de Salida — Devolución (PDF)** y **Formato de Ingreso — Devolución (PDF)**, y si el préstamo fue múltiple con los mismos formatos, permite devolver todas las piezas del lote juntas en una sola operación.

### P8. ¿Por qué la exportación masiva a PDF ahora genera solo 1 o 2 archivos?
> **Respuesta**: A partir de la versión 2.0.3, `exportar_pdf()` utiliza el motor vectorial directo `Dompdf\Cpdf` en bloques de **10,000 piezas** (~1 segundo por parte), reduciendo drásticamente el número de partes (General: 2 partes, Arqueológico: 2 partes, Numismático: 1 solo PDF completo). Además, las fichas técnicas individuales se abren en visor modal con carga única en `Blob` y descarga instantánea.

---

## 2. Resolución de Problemas Técnicos (Troubleshooting)

### Incidencia 1: Error al subir fotografías de piezas ("Fallo de carga o pantalla en blanco")
- **Causa probable**: El tamaño de la imagen excede los límites configurados en `php.ini` o el directorio no cuenta con permisos de escritura para el usuario de Apache.
- **Solución**:
  1. Verifica en `/etc/php/8.x/apache2/php.ini` que:
     ```ini
     upload_max_filesize = 32M
     post_max_size = 64M
     ```
  2. Comprueba los permisos del directorio de uploads:
     ```bash
     sudo chown -R www-data:www-data /var/www/html/ACERVO_CULTURAL/assets/uploads/
     sudo chmod -R 775 /var/www/html/ACERVO_CULTURAL/assets/uploads/
     ```

---

### Incidencia 2: Error 404 al navegar entre módulos ("Not Found /admin/...")
- **Causa probable**: El módulo de reescritura de Apache `mod_rewrite` no está activo o la directiva `AllowOverride` está en `None`.
- **Solución**:
  ```bash
  sudo a2enmod rewrite
  ```
  En la configuración del VirtualHost (`/etc/apache2/sites-available/000-default.conf`):
  ```apache
  <Directory /var/www/html/ACERVO_CULTURAL>
      AllowOverride All
      Require all granted
  </Directory>
  ```
  Reinicia Apache: `sudo systemctl restart apache2`.

---

### Incidencia 3: Desplazamiento y recorte del menú "Acciones" en tablas
- **Diagnóstico anterior**: Al abrir el menú desplegable en pantallas pequeñas o tablas anchas, la lista de opciones se cortaba con el borde inferior de la tabla o provocaba un scroll vertical interno molesto.
- **Solución aplicada**: Se configuró Popper con `strategy: "fixed"`, `data-bs-boundary="viewport"` y la regla CSS dinámica `.table-responsive:has(.dropdown-menu.show) { overflow: visible !important; }`. Si se presenta en navegadores muy antiguos, actualice el navegador o verifique que `assets/css/admin/custom-admin.css` esté cargando la versión más reciente (Ctrl + F5 para limpiar caché).

---

### Incidencia 4: Discrepancia de medidas al editar piezas devueltas
- **Diagnóstico anterior**: Al cambiar una pieza de tridimensional a bidimensional durante la atención de cambios solicitados, el valor bidimensional no se reflejaba en la revisión.
- **Causa**: Existía un identificador duplicado `#editar-cm` en el DOM de la vista.
- **Estado**: **Resuelto y parchado** en la versión actual del código.

---

### Incidencia 5: Olvido de contraseña de Super Administrador
- **Procedimiento de recuperación de emergencia vía consola**:
  1. Conéctate a la terminal del servidor en `/var/www/html/ACERVO_CULTURAL`.
  2. Genera un hash compatible (incluyendo obligatoriamente la constante `AUTH_SALT` definida en `app/core/settings.php`, ya que `loginController` valida `password_verify($password . AUTH_SALT, $hash)`):
     ```bash
     php -r "require 'app/core/settings.php'; echo password_hash('TuNuevaClave2026' . AUTH_SALT, PASSWORD_BCRYPT) . PHP_EOL;"
     ```
  3. Actualiza el usuario en MariaDB/MySQL:
     ```bash
     mysql -u srvccm -p'720./Srv.xi8' db_framework -e "UPDATE bee_users SET password = 'HASH_GENERADO' WHERE id = 1;"
     ```

---

## 3. Referencias Cruzadas
- Conoce los requisitos del servidor: [[03 - Stack Tecnológico y Dependencias]]
- Procedimiento de despliegue: [[06 - Despliegue, Servidor y Mantenimiento]]
- Diccionario de tablas: [[01 - Diccionario de Datos Completo]]

