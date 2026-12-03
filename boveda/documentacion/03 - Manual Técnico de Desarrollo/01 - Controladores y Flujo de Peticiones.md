---
title: Controladores y Flujo de Peticiones
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-02
tags:
  - controladores
  - php
  - rutas
  - backend
---

# 🕹️ Controladores y Flujo de Peticiones

El backend del sistema opera mediante controladores especializados en `app/controllers/`. El controlador preponderante de toda la plataforma administrativa es `adminController.php`, que agrupa la lógica de negocio, validaciones y despacho de datos.

---

## 1. Arquitectura de `adminController.php`

El controlador extiende de la clase base del framework e inicializa el entorno de sesión en su constructor:

```php
class adminController extends Controller
{
  private function check_user_permission(string $permissionSlug)
  {
    if (!check_user_permission($permissionSlug)) {
      Flasher::new('No tienes permisos suficientes para acceder a esta sección.', 'danger');
      Redirect::to('admin');
      exit;
    }
  }

  function __construct()
  {
    // Verifica que el usuario cuente con sesión activa
    if (!check_session()) {
      Redirect::to('login');
      exit;
    }
  }
  // ... Métodos de acción
}
```

---

## 2. Mapa Integral de Métodos por Módulo

```mermaid
graph TD
    AC["adminController"] --> M_Dash["Dashboard (index)"]
    AC --> M_Cat["Catálogo de Acervo"]
    AC --> M_Reg["Registro de Piezas"]
    AC --> M_Rev["Revisión y Semáforo"]
    AC --> M_Mov["Préstamos y Traslados"]
    AC --> M_Exp["Exportaciones (Excel/PDF)"]
    AC --> M_Adm["Administración (Usuarios/Roles/Auditoría)"]

    M_Cat --> M_Cat1["get_acervo_general()"]
    M_Cat --> M_Cat2["get_acervo_arq()"]
    M_Cat --> M_Cat3["get_acervo_numismatica()"]
    M_Cat --> M_Cat4["acervo_*_editar()"]
    M_Cat --> M_Cat5["acervo_*_eliminar()"]
    M_Cat --> M_Cat6["ficha_tecnica()"]

    M_Reg --> M_Reg1["registrar()"]
    M_Reg --> M_Reg2["post_registro() [General]"]
    M_Reg --> M_Reg3["post_registro_arq()"]
    M_Reg --> M_Reg4["post_registro_numismatica()"]

    M_Rev --> M_Rev1["revision()"]
    M_Rev --> M_Rev2["get_revision_data()"]
    M_Rev --> M_Rev3["autorizar_pieza()"]
    M_Rev --> M_Rev4["solicitar_cambios_pieza()"]
    M_Rev --> M_Rev5["rechazar_pieza()"]

    M_Mov --> M_Mov1["prestamos_transferencias()"]
    M_Mov --> M_Mov2["get_prestamos_transferencias_data()"]
    M_Mov --> M_Mov3["buscar_piezas_para_movimiento()"]
    M_Mov --> M_Mov4["post_crear_movimiento()"]
    M_Mov --> M_Mov5["post_devolver_prestamo()"]
    M_Mov --> M_Mov6["post_cancelar_movimiento()"]
```

---

## 3. Desglose de Métodos Clave

### 3.1. Consulta y Paginación Filtrada (`get_acervo_*`)
- **Filtros Soportados**:
  - `busqueda`: Coincidencia parcial con `codigo_interno`, `no_inventario` o `nombre_titulo_pieza`.
  - `filtro_ubicacion`: Búsqueda por museo o recinto físico.
  - `filtro_anio`: Coincidencia por año o periodo de creación.
  - `filtro_autor_cultura`: Filtro por artista (General) o cultura prehispánica (Arqueológico).
- **Control de Visibilidad**: Si el usuario conectado tiene el rol `Capturista`, los métodos filtran automáticamente para mostrar solo los registros dados de alta por él mismo (`id_usuario_creador = session_user_id`), salvo en modo consulta general autorizada.

### 3.2. Registro de Piezas (`post_registro*`)
- **Procesamiento de Dimensiones en Acervo General**:
  - Conmutador frontend `tipo_dimension`: Si es `bidimensional`, se almacena en el campo `cm` y se limpia `medidas`. Si es `tridimensional`, se estructuran las cotas en `medidas` y se limpia `cm`.
- **Procesamiento de Ubicación**:
  - Evalúa si `ubicacion_fisica == 'Otro'`. De ser así, concatena `Otro: ` junto con el valor capturado en `ubicacion_fisica_otro`.
  - El campo `ubicacion_topografica` se almacena independientemente como coordenadas internas de vitrina o estante.
- **Carga de Archivo Fotográfico**:
  - Valida extensiones (`jpg`, `jpeg`, `png`, `webp`).
  - Genera un nombre único (`pieza_<hash>_<ts>.<ext>`) para evitar colisiones.
  - Almacena el archivo en `assets/uploads/` (`UPLOADS`) y persiste el nombre de archivo en la base de datos.
- **Orden Ergonómico de Campos (`obtenerCamposAcervo*`)**:
  - `get_formulario_tipo()` construye formularios agrupados con `crearEncabezadoSeccionFormulario()` homologados con los modales de edición y vista detalle (sin campo *Colección* en Arqueológico y con campo *Técnica* en Numismático).
- **Auditoría Automática**:
  - Inserta el registro inicial con `estatus_revision = 'pendiente'`.
  - Genera una entrada en la tabla `auditoria` con el payload JSON de la nueva pieza.

### 3.3. Revisión de Acervo (`revision`, `autorizar_pieza`, etc.)
- **`autorizar_pieza()`**:
  - Actualiza `estatus_revision = 'aprobado'`, fija `fecha_revision = NOW()` y asigna `id_usuario_revisor`.
  - Registra auditoría con `tipo_accion = 'REVISION_APROBADA'`.
- **`solicitar_cambios_pieza()`**:
  - Recibe el texto de retroalimentación de revisión en `observaciones`.
  - Realiza un respaldo del registro actual en la columna `datos_anteriores_edicion` para trazabilidad de la corrección.
  - Actualiza `estatus_revision = 'cambios_solicitados'`.
- **`rechazar_pieza()`**:
  - Fija `estatus_revision = 'rechazado'`, documentando la causa de no idoneidad patrimonial en `observacion_revision`.

### 3.4. Préstamos, Transferencias y Explorador de Colecciones
- **`buscar_piezas_para_movimiento()`**:
  - Endpoint AJAX JSON que devuelve piezas en estatus `aprobado` coincidentes con el término ingresado, enriquecidas con su estado de bloqueo (`movimiento_activo`) si tienen un préstamo activo o un dictamen pendiente.
- **`post_crear_movimiento()`**:
  - Genera el folio correlativo único `PRE-YYYY-XXXX` (préstamo) o `TRA-YYYY-XXXX` (transferencia).
  - Bloquea movimientos simultáneos (HTTP `409 Conflict`) si la pieza tiene un movimiento `activo` o `pendiente_aprobacion`.
  - Exige oficio digital adjunto (`assets/uploads/oficios_movimientos/`), sincroniza la `coleccion` en la ficha de la pieza y registra auditoría.
- **`post_aceptar_movimiento()` y `post_declinar_movimiento()`**:
  - Dictamen reservado a la sede receptora (`id_museo_destino`) o Super Administrador. Aceptar traslada la ubicación física; declinar exige `motivo_declinacion`.
- **`post_devolver_prestamo()` y `post_cancelar_movimiento()`**:
  - Retorno forzoso al recinto de origen (`lugar_devolucion` bloqueado) o anulación justificada con trazabilidad forense.
- **`get_resumen_colecciones_piezas()`, `get_piezas_coleccion_data()` y `get_detalle_pieza_acervo()`**:
  - Alimentan la pestaña *Colecciones y Piezas del Acervo* (protegida por `ver_colecciones_prestamos`), incluyendo búsqueda global sin colección previa (`__todas__`).

### 3.5. Fichas Técnicas, Exportaciones e Importación Masiva
- **`ficha_tecnica()`**: Genera la cédula oficial PDF (`?id=...&tipo_acervo=...&download=0|1`), libera sesión (`session_write_close()`), optimiza imágenes con `optimizarImagenParaPdf()` (GD + caché `/tmp/sipac_pdf_cache/img`) y cachea los PDFs resultantes (`/tmp/sipac_pdf_cache/fichas`).
- **`exportar_pdf()` y `exportar_excel()`**: Exportación masiva con soporte de filtros; `exportar_pdf()` usa `BeePdf::renderReporteTabular()` (`Dompdf\Cpdf` directo) en bloques de **10,000 piezas** con caché en disco (`/tmp/sipac_pdf_cache/reportes`) y consulta previa `count_only=1`.
- **`importar()`, `descargar_plantilla_importacion()` y `post_importar_acervo()`**: Orquestan la ingesta masiva atómica con `AcervoImportador` (protegida por `importar_acervo`).

### 3.6. Gestión Centralizada de Catálogos Maestros (`catalogos`, `post_guardar_catalogo`, etc.)
Protegido por el permiso RBAC `gestion_catalogos` (ID 35) mediante `$this->check_user_permission('gestion_catalogos')`:
- **`catalogos(?string $slug = null)`**:
  - Despacha la vista principal `/admin/catalogos`. Si no se pasa `$slug`, toma por defecto `museos`.
  - Carga la configuración del catálogo, estadísticas de conteo en tiempo real (`getEstadisticas()`), categorías si existen (`getCategorias()`) y registros ordenados por estatus activo y orden alfabético.
- **`get_catalogo_item()`** (GET AJAX):
  - Retorna en formato JSON los datos del registro por su ID y catálogo para poblar el modal de edición.
- **`post_guardar_catalogo()`** (POST AJAX):
  - Valida token CSRF y campos obligatorios.
  - Para nuevos registros: inserta con `status = 1` y registra auditoría `CREAR_CATALOGO`.
  - Para edición: actualiza campos y registra auditoría `ACTUALIZAR_CATALOGO` con snapshots antes/después.
- **`post_eliminar_catalogo()`** (POST AJAX):
  - **Baja Lógica Pura**: Invoca `catalogosModel::eliminar($slug, $id)` que ejecuta `UPDATE {tabla} SET status = 0, updated_at = NOW()`.
  - No ejecuta `DELETE FROM`, preservando la integridad histórica de piezas y movimientos.
  - Registra auditoría `ELIMINAR_CATALOGO`.
- **`post_restaurar_catalogo()`** (POST AJAX):
  - Conmuta el estatus de `0` a `1` (`UPDATE {tabla} SET status = 1, updated_at = NOW()`).
  - Reactiva la disponibilidad del elemento en los selectores del sistema.
  - Registra auditoría `RESTAURAR_CATALOGO`.

---

## 4. Referencias Cruzadas
- Especificación de payloads: [[04 - Endpoints AJAX y API Interna]]
- Modelos subyacentes: [[02 - Modelos y Capa de Persistencia PDO]]
- Manual de Catálogos: [[07 - Gestión de Catálogos Maestros]]
- Interfaz gráfica y scripts JS: [[05 - Componentes Frontend, Estilos CSS y JavaScript]]
- Matriz de permisos: [[03 - Sistema de Roles y Permisos (RBAC)]]

