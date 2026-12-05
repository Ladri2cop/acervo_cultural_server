---
title: Estructura de Directorios del Proyecto
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - estructura
  - directorios
  - organizacion
---

# 📂 Estructura de Directorios del Proyecto

El proyecto sigue una estructura limpia y desacoplada, separando la lógica del framework (`/app`), los recursos públicos y assets del navegador (`/assets`), las plantillas de presentación visual (`/templates`) y la base de conocimiento (`/boveda/documentacion`).

---

## 1. Árbol General del Directorio

```text
/var/www/html/ACERVO_CULTURAL/
├── .htaccess                           # Reglas de reescritura de URL para Apache
├── index.php                           # Punto de entrada Front Controller (Bee::fly())
├── README.md                           # Resumen técnico y operativo de SIPAC
├── app/                                # Núcleo del aplicativo (Backend MVC)
│   ├── classes/                        # Clases del motor (Bee, Db, BeePdf, AcervoImportador, PaginationHandler, BeeRoleManager, etc.)
│   ├── config/                         # Parámetros globales y credenciales (bee_config.php)
│   ├── core/                           # Configuración de identidad, sesión y constantes (settings.php)
│   ├── controllers/                    # Controladores de negocio (adminController.php, loginController.php, etc.)
│   ├── functions/                      # Helpers globales (bee_core_functions.php, bee_custom_functions.php, acervo_catalogos.php)
│   ├── models/                         # Modelos PDO (acervo*Model, prestamosModel, restauracionModel, catalogosModel, userModel, optionModel)
│   ├── composer.json                   # Dependencias PHP (Dompdf, PhpSpreadsheet, OpenSpout, PHPMailer, etc.)
│   └── vendor/                         # Librerías instaladas vía Composer
├── assets/                             # Archivos estáticos consumidos por el cliente
│   ├── css/admin/                      # Hojas de estilo (sb-admin-2.min.css, custom-admin.css)
│   ├── favicon/                        # Suite de favicons institucionales multirresolución
│   ├── images/                         # Logotipos de gobierno/secretaría y avatares institucionales
│   ├── js/admin/                       # Scripts cliente (admin.js, acervo.js, registrar.js, revision.js, prestamos.js, prestamos_transferencias.js, restauracion.js, catalogos.js, Chart.min.js)
│   ├── plugins/                        # Librerías de terceros (DataTables, SweetAlert2, Select2, Toastr)
│   └── uploads/                        # Fotografías, documentos_acervo/, documentos_restauracion/ y oficios_movimientos/
├── templates/                          # Capa de presentación (Vistas HTML/PHP)
│   ├── includes/admin/                 # Componentes compartidos (header.php, sidebar.php, topbar.php, footer.php, dashboardTop.php, dashboardBottom.php)
│   └── views/                          # Vistas organizadas por módulo funcional
│       ├── admin/                      # Vistas del panel de administración
│       │   ├── acervo/                 # Catálogo interactivo, modales Ver/Editar y Visor Modal de Ficha Técnica PDF
│       │   ├── auditoria/              # Visor forense de bitácora con paginación compacta
│       │   ├── catalogos/              # Administración de 8 catálogos maestros (borrado lógico)
│       │   ├── importar/               # Importador masivo por Excel (.xlsx) y CSV
│       │   ├── prestamos/              # Préstamos múltiples, transferencias, devoluciones por lote y explorador de colecciones
│       │   ├── registrar/              # Formularios de alta por bloques con Control Interno/SICOPA, PDF de respaldo y filtro Técnica↔Material
│       │   ├── restauracion/           # Módulo de Restauración de Acervo, bitácora, formatos oficiales y cierre con dictamen PDF
│       │   ├── revision/               # Bandeja de revisión con semáforo, comparativo de cambios y marcado de campos
│       │   ├── roles/                  # Matriz de 34 permisos y 8 roles
│       │   ├── usuarios/               # Gestión de cuentas de usuario con herencia de museo
│       │   ├── indexView.php           # Dashboard en tiempo real con Chart.js
│       │   └── perfilView.php          # Autoservicio de perfil y cambio de contraseña
│       ├── login/                      # Interfaz de acceso al sistema (loginView.php)
│       └── error/                      # Páginas de error HTTP (403, 404, 500)
└── boveda/                             # Documentación institucional y archivos de referencia
    ├── documentacion/                  # Bóveda Obsidian oficial (00 - MOC a 05 - Anexos)
    └── pendientes/                     # Minutas y notas de seguimiento del proyecto
```

---

## 2. Descripción de Subdirectorios Clave

### 2.1. Directorio `/app` (Lógica del Servidor)
- **`app/config/bee_config.php`**: Define constantes del sistema:
  - `IS_LOCAL`: Bandera booleana para alternar automáticamente entre credenciales locales de desarrollo y producción.
  - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`: Configuración de acceso MySQL.
  - `URL`: Raíz absoluta de las URLs públicas (`http://servidor/ACERVO_CULTURAL/`).
  - `UPLOADS`: Ruta absoluta del sistema de archivos para guardar imágenes subidas.
- **`app/controllers/adminController.php`**: Es el controlador central. Maneja:
  - Procesamiento de filtros avanzados para las tablas de acervo.
  - Validaciones de inserción y actualización de piezas.
  - Reglas de negocio para cambios de estatus en la revisión de acervo.
  - Creación, devolución y cancelación de movimientos de préstamo.
  - Exportación de listados en Excel y fichas técnicas en PDF.
- **`app/models/`**: Clases PDO encargadas de realizar consultas preparadas (`SELECT`, `INSERT`, `UPDATE`, `DELETE`) hacia las tablas de la base de datos.

### 2.2. Directorio `/assets` (Recursos Estáticos)
- **`assets/css/admin/custom-admin.css`**: Contiene reglas CSS personalizadas críticas, entre ellas:
  - Menú de acciones flotante (`.btn__actions`).
  - Corrección de desbordamiento en tablas (`.table-responsive:has(.dropdown-menu.show)`).
  - Estilos de insignias para el semáforo de revisión (`.badge-aprobado`, `.badge-pendiente`, `.badge-cambios`, `.badge-rechazado`).
  - Animaciones de carga y transiciones de modales.
- **`assets/js/admin/`**:
  - `admin.js`: Monitor global de inactividad (30 min), interceptor AJAX `401` y manejadores globales de dropdowns/modales.
  - `acervo.js`: Consulta paginada AJAX, edición con filtro dinámico Técnica↔Material, modal *Ver*, visor modal de Ficha Técnica PDF (`Blob`) y exportación masiva a PDF por partes (`fetch` + `Blob`).
  - `registrar.js`: Carga de formularios dinámicos por bloques, conmutador dimensional (2D/3D), toggle de sede externa y filtro dinámico Técnica↔Material.
  - `revision.js`: Bandeja de revisión, evaluaciones de semáforo con SweetAlert2 y seguimiento de *Mis Registros*.
  - `prestamos.js` y `prestamos_transferencias.js`: Préstamos múltiples, transferencias (oficio único PDF), devoluciones individuales o por lote con formatos PDF de salida e ingreso, bloqueo simultáneo/restauración, visor modal de PDFs y explorador de colecciones.
  - `restauracion.js`: Gestión de procesos de restauración, captura obligatoria de datos iniciales, bitácora cronológica, historial de folios anteriores, paginación y cierre con dictamen final PDF.
  - `catalogos.js`: CRUD reactivo de los 8 catálogos maestros con píldoras por disciplina, baja lógica y restauración.

### 2.3. Directorio `/templates` (Plantillas de Vista)
- Utiliza composición modular desde `templates/includes/admin/`:
  1. `templates/includes/admin/header.php` y `dashboardTop.php`: Metadatos, favicons SIPAC, fuentes, Boxicons y estilos CSS.
  2. `templates/includes/admin/sidebar.php` y `topbar.php`: Menú lateral dinámico evaluado con `user_can()` y barra superior con avatar institucional.
  3. `templates/views/admin/[modulo]/[vista]View.php`: Contenido principal de cada módulo.
  4. `templates/includes/admin/dashboardBottom.php` y `footer.php`: Scripts JS, objeto global `Bee` y cierre de documento.

---

## 3. Permisos en el Sistema de Archivos y Caché Temporal

Para garantizar el funcionamiento sin interrupciones del aplicativo en un servidor Linux:
- El directorio `assets/uploads/` (y sus subcarpetas `oficios_movimientos/`, `documentos_acervo/` y `documentos_restauracion/`) debe pertenecer al usuario del servidor web (`www-data:www-data` en Debian/Ubuntu) con permisos de escritura `775`.
- La caché temporal de imágenes optimizadas, fichas técnicas y reportes masivos se gestiona automáticamente en `/tmp/sipac_pdf_cache/` (`img/`, `fichas/`, `reportes/`) bajo propiedad de `www-data`, con autolimpieza periódica.
- Los archivos PHP deben mantener permisos de solo lectura para el usuario web (`644` o `664`) para evitar modificación no autorizada de código.

---

## 4. Referencias Cruzadas
- Conoce los controladores en: [[01 - Controladores y Flujo de Peticiones]]
- Conoce los scripts JS en: [[05 - Componentes Frontend, Estilos CSS y JavaScript]]
- Revisa las tareas de servidor en: [[06 - Despliegue, Servidor y Mantenimiento]]

