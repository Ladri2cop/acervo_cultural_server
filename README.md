# SIPAC — Sistema de Inventario Para el Acervo Cultural

Plataforma web institucional de la **Secretaría de Cultura y Turismo del Gobierno del Estado de México** para el registro, catalogación, revisión de calidad, resguardo, movilidad (préstamos y transferencias) y auditoría forense del patrimonio cultural estatal.

---

## Características Principales (v2.0.3)

- **Gestión Integral de Tres Fondos Patrimoniales** (39,522 piezas aprobadas):
  - **Acervo General** (`acervo_general`, módulo 5): 19,240 piezas de artes plásticas, mobiliario, textiles, gráfica y objetos históricos.
  - **Acervo Arqueológico** (`acervo_arqueologico`, módulo 3): 11,315 bienes prehispánicos con control de registro INAH e inventario SCyT.
  - **Acervo Numismático** (`acervo_numismatica`, módulo 4): 8,967 monedas, billetes y medallas con técnica de manufactura, ceca/ensayador y descripciones de anverso/reverso.
- **Formularios Homologados y Filtrado Dinámico**: Orden ergonómico por bloques en Alta, Edición, Detalle (*Ver*) y Ficha Técnica PDF, conmutador dimensional (bidimensional/tridimensional) y filtrado dependiente **Técnica ↔ Material**.
- **Semáforo de Revisión y Tenencia Territorial**: Flujo de validación (`Pendiente`, `Aprobado`, `Cambios Solicitados`, `Rechazado`) con aislamiento multimuseo (`id_museo` / `created_by`).
- **Préstamos y Transferencias**: Trazabilidad jurídica con folios institucionales (`PRE-YYYY-XXXX` / `TRA-YYYY-XXXX`), carga obligatoria de oficio con visor modal integrado, dictamen por sede receptora, semáforo de plazos, bloqueo de movimientos simultáneos (HTTP `409`) y explorador interactivo de colecciones y piezas con búsqueda global.
- **Fichas Técnicas y Exportaciones de Alto Rendimiento**:
  - **Visor Modal de Ficha Técnica PDF** con carga única en `Blob` (descarga instantánea en 0 ms), optimización automática de imágenes GD y caché en disco.
  - **Exportación Masiva a PDF** mediante motor vectorial directo (`Dompdf\Cpdf`) en bloques de **10,000 piezas** (~1 s por archivo) y **Exportación a Excel** (`.xlsx`).
- **Catálogos Maestros e Importador Masivo**: Administración de 8 vocabularios oficiales bajo política de borrado lógico puro (`status = 0/1`) e ingesta masiva por plantillas `.xlsx` (con listas desplegables nativas) y `.csv`.
- **Seguridad RBAC y Auditoría Forense**: 8 roles oficiales, 29 permisos granulares (`bee_permisos`), expiración de sesión a los 30 minutos de inactividad y bitácora inmutable con snapshots JSON (`datos_antes` / `datos_despues`) y paginación compacta.

---

## Stack Tecnológico

- **Backend**: PHP 8.3+ sobre **Bee Framework MVC (v1.5.8)**, Apache 2.4 (`mod_rewrite`), MySQL 8.0+ / MariaDB (`PDO`, `utf8mb4`).
- **Dependencias Composer (`app/composer.json`)**: `dompdf/dompdf` (incl. `Dompdf\Cpdf`), `phpoffice/phpspreadsheet`, `openspout/openspout`, `verot/class.upload.php`, `phpmailer/phpmailer`, `endroid/qr-code`, `twig/twig`, `vlucas/phpdotenv`, `cocur/slugify`.
- **Frontend**: Bootstrap 5, SB Admin 2, jQuery, Boxicons, FontAwesome, Select2, SweetAlert2, Chart.js, Toastr.

---

## Documentación Completa

La documentación técnica y los manuales de usuario (formato Obsidian Vault) se encuentran en [`boveda/documentacion/`](boveda/documentacion/00%20-%20MOC%20e%20%C3%8Dndices/00%20-%20%C3%8Dndice%20Principal.md):

- **Índices y Navegación**: `boveda/documentacion/00 - MOC e Índices/`
- **Arquitectura y Stack**: `boveda/documentacion/01 - Generalidades y Arquitectura/`
- **Base de Datos y ERD**: `boveda/documentacion/02 - Base de Datos y Modelo de Datos/`
- **Manual Técnico de Desarrollo**: `boveda/documentacion/03 - Manual Técnico de Desarrollo/`
- **Manual de Usuario**: `boveda/documentacion/04 - Manual de Usuario - Operación del Sistema/`
- **Diccionario de Datos, FAQ y Changelog**: `boveda/documentacion/05 - Anexos y Referencias/`
