---
title: Endpoints AJAX y API Interna
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - ajax
  - api
  - endpoints
  - json
  - backend
---

# 📡 Endpoints AJAX y API Interna

El sistema opera mediante una API asíncrona interna consumida por los scripts JavaScript de la interfaz administrativa. Todas las peticiones `POST` implementan validación contra ataques CSRF mediante tokens de sesión.

---

## 1. Convenciones y Estructura de Respuestas

Las respuestas de la API utilizan el tipo MIME `application/json; charset=UTF-8` y se apegan a la siguiente estructura base:

```json
{
  "status": 200,
  "msg": "Mensaje descriptivo del resultado de la operación.",
  "data": []
}
```

### Códigos de Estado Empleados:
- `200 OK`: Operación completada satisfactoriamente.
- `400 Bad Request`: Parámetros obligatorios faltantes o tipos de datos inválidos.
- `401 Unauthorized`: Sesión expirada o no autenticada.
- `403 Forbidden`: Permisos insuficientes (RBAC) para el recurso solicitado.
- `404 Not Found`: Registro patrimonial o movimiento inexistente.
- `409 Conflict`: Conflicto de exclusividad de custodia (intentar prestar/transferir una pieza con movimiento vigente o en restauración, o enviar a restauración una pieza con préstamo activo/pendiente).
- `500 Internal Error`: Excepción de base de datos o fallo de servidor.

---

## 2. Endpoints del Catálogo de Acervo

### 2.1. Listado Filtrado de Acervo General
- **Ruta**: `GET /admin/get_acervo_general`
- **Parámetros Query**:
  - `search` / `busqueda` *(string, opcional)*: Término de texto en código, título, autor o descripción.
  - `ubicacion` / `filtro_ubicacion` *(string, opcional)*: Museo, sede física o ID de ubicación.
  - `anio` / `filtro_anio` *(string, opcional)*: Año o temporalidad.
  - `page` *(int, opcional, por defecto 1)*: Número de página solicitada.
  - `per_page` *(int, opcional, por defecto 10)*: Cantidad de registros por página (optimizado a nivel SQL).
- **Respuesta (200 OK)**:
```json
{
  "data": [
    {
      "id_acervo_general": 12,
      "codigo_interno": "SCYT-AG-0012",
      "no_inventario": "INV-7842",
      "nombre_titulo_pieza": "Retrato de Sor Juana Inés de la Cruz",
      "cm": "65 x 50 cm",
      "medidas": null,
      "fotografia": "pieza_ejemplo.jpg",
      "autor": "Miguel Cabrera (Círculo de)",
      "anio": "1750",
      "ubicacion_fisica": "Museo Virreinal de Zinacantepec",
      "ubicacion_topografica": "Sala Capitular, Muro Sur",
      "estado_conservacion": "Bueno",
      "estatus_revision": "aprobado",
      "acciones": "<div class='dropdown'>...</div>"
    }
  ]
}
```

### 2.2. Obtención de Pieza por ID (Modal de Edición)
- **Ruta**: `POST /admin/acervo_general_get_by_id`
- **Payload**: `id=12&csrf=...`
- **Respuesta**: Objeto completo de la pieza con campos dimensionales y de ubicación listos para precargar en el formulario.

### 2.3. Edición de Pieza
- **Ruta**: `POST /admin/acervo_general_editar`
- **Encabezado**: `multipart/form-data`
- **Payload**: Campos actualizados de la pieza + archivo de fotografía (opcional).

### 2.4. Ficha Técnica Oficial en PDF (Visor Modal y Descarga)
- **Ruta**: `GET /admin/ficha_tecnica`
- **Parámetros Query**:
  - `id` *(int, obligatorio)*: Identificador de la pieza.
  - `tipo_acervo` *(string, obligatorio)*: `general` | `arqueologico` | `numismatica`.
  - `download` *(0|1, opcional, default `0`)*: `0` devuelve `Content-Disposition: inline`; `1` fuerza `attachment`.
- **Optimización (v2.0.3)**: Libera sesión (`session_write_close()`), redimensiona logotipos y fotos vía GD (`optimizarImagenParaPdf` + caché `/tmp/sipac_pdf_cache/img`), cachea el PDF en `/tmp/sipac_pdf_cache/fichas` con invalidación automática y el frontend lo carga una sola vez en un `Blob` URL (descarga en 0 ms).

### 2.5. Exportación Masiva de Acervo a PDF (Motor Vectorial 10,000 Piezas)
- **Ruta**: `GET /admin/exportar_pdf`
- **Permiso**: `exportar_pdf` (ID 23).
- **Parámetros Query**:
  - `tipo_registro`: `general` | `arqueologico` | `numismatica`.
  - `search`, `ubicacion`, `anio`, `cultura` *(opcionales)*: Filtros activos de la vista.
  - `count_only=1` *(opcional)*: Devuelve JSON rápido (`total`, `limit: 10000`, `total_partes`) para construir el modal de descarga.
  - `parte` *(int, default `1`)*: Número de bloque de 10,000 registros a exportar.
- **Arquitectura de Rendimiento (v2.0.3)**:
  - Utiliza `BeePdf::renderReporteTabular()` sobre `Dompdf\Cpdf` directo en tiempo lineal $O(N)$ con soporte completo de acentos UTF-8/WinAnsi.
  - Genera bloques de hasta **10,000 piezas** en ~0.85–1.26 s (24–28 MB RAM), libera sesión (`session_write_close()`), cachea en `/tmp/sipac_pdf_cache/reportes` y envía `Content-Type: application/pdf` con `Content-Length`.

### 2.6. Exportación Masiva a Excel
- **Ruta**: `GET /admin/exportar_excel`
- **Permiso**: `exportar_excel` (ID 22). Respeta los mismos filtros (`tipo_registro`, `search`, `ubicacion`, `anio`, `cultura`) y entrega archivo `.xlsx` vía PhpSpreadsheet.

---

## 3. Endpoints del Módulo de Revisión y Semáforo

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Revisor / Admin
    participant JS as revision.js
    participant API as adminController

    Admin->>JS: Clic en "Aprobar Pieza"
    JS->>API: POST /admin/autorizar_pieza { id: 12, tipo_acervo: "general" }
    API->>API: Valida permiso 'dictaminar_acervo' y check_museo_tenancy()
    API->>API: UPDATE ... SET estatus_revision = 'aprobado'
    API->>API: Registra entrada en tabla auditoria
    API-->>JS: { status: 200, msg: "Pieza aprobada correctamente" }
    JS-->>Admin: Alerta SweetAlert2 y recarga tabla
```

### 3.1. Listado de Revisión de Acervo
- **Ruta**: `GET /admin/get_revision_data`
- **Parámetros Query**:
  - `tipo` *(string, opcional)*: `todos`, `general`, `arqueologico`, `numismatica`.
  - `semaforo` *(string, opcional)*: `todos`, `pendiente`, `cambios_solicitados`, `aprobado`, `rechazado`.
  - `search` *(string, opcional)*: Búsqueda textual en código interno, título o autor.
  - `page` *(int, por defecto 1)*: Paginación.
  - `per_page` *(int, por defecto 10)*: Registros por página.
- **Optimización de Rendimiento (Versión 1.9.0)**:
  - Implementa **Subquery Pushdown** en MariaDB/MySQL unificando los tres tipos de acervo mediante `UNION ALL` con pre-filtrado de límites, reduciendo el tiempo de respuesta de **26 segundos a menos de 100 milisegundos**.
  - **Alcance Tenancy**: El Super Administrador visualiza todo el inventario estatal. Los Administradores visualizan piezas registradas por ellos mismos, por sus usuarios dependientes (`created_by`), o asignadas a su mismo museo.
- **Respuesta (200 OK)**:
```json
{
  "status": 200,
  "data": [
    {
      "id": 12,
      "codigo_interno": "SCYT-AG-0012",
      "nombre_titulo_pieza": "Retrato de Sor Juana Inés de la Cruz",
      "tipo_acervo": "general",
      "estatus_revision": "pendiente",
      "creador": "Lic. Ana Gómez",
      "museo": "Museo Virreinal de Zinacantepec",
      "fecha_registro": "2026-11-20 14:30:00"
    }
  ],
  "pagination": { "page": 1, "per_page": 10, "total_records": 45, "total_pages": 5 }
}
```

### 3.2. Listado de "Mis Registros en Revisión"
- **Ruta**: `GET /admin/get_mis_registros`
- **Función**: Permite a capturistas dar seguimiento al estatus de sus piezas enviadas, y a administradores consultar de forma directa tanto sus propias piezas como las enviadas por sus capturistas dependientes (`created_by = session_user_id`).
- **Respuesta**: Estructura paginada idéntica a `get_revision_data` filtrada por autoría directa o supervisión jerárquica.

### 3.3. Autorizar Pieza
- **Ruta**: `POST /admin/autorizar_pieza`
- **Payload**: `id=12&tipo_acervo=general&csrf=...`
- **Seguridad**: Valida `check_museo_tenancy()` para evitar IDOR; ejecuta transacción atómica con `Db::query()` y registra auditoría.

### 3.4. Solicitar Cambios (Devolución a Capturista con Campos Marcados)
- **Ruta**: `POST /admin/solicitar_cambios_pieza`
- **Payload**:
  - `id`: `12`
  - `tipo_acervo`: `general`
  - `observaciones`: `"Corregir las medidas de profundidad y verificar la técnica."`
  - `campos_marcados` *(JSON opcional)*: Arreglo de `{ campo, etiqueta, nota }` con los campos específicos señalados desde *Ver Expediente* o el selector del modal.
- **Efecto**: Guarda snapshot en `datos_anteriores_edicion`, persiste `campos_cambios_solicitados` (bloqueando el reenvío en edición hasta que todos los campos marcados sean efectivamente modificados), pasa el estatus a `cambios_solicitados` y valida `check_museo_tenancy()`.

### 3.4.1. Detalle de Expediente y Comparativo de Cambios
- **Ruta**: `GET /admin/get_pieza_detalle_revision`
- **Parámetros Query**: `tipo` (`general` | `arqueologico` | `numismatica`), `id`.
- **Respuesta**: Ficha completa de la pieza (incluyendo `documento_respaldo_url`, `es_sicopa`, `campos_cambios_lista`, `solicitud_restauracion_pendiente`, `ya_en_restauracion`) y el arreglo `cambios_realizados` calculado mediante `calcularCambiosEdicion()` excluyendo metadatos internos (`creador_email`, etc.).

### 3.5. Rechazar Pieza
- **Ruta**: `POST /admin/rechazar_pieza`
- **Payload**: `id=12&tipo_acervo=general&observaciones="Pieza apócrifa o duplicada en inventario"`
- **Seguridad**: Dictamina descarte definitivo previa comprobación de tenencia territorial y registro forense en auditoría.

---

## 4. Endpoints de Préstamos y Transferencias

### 4.1. Búsqueda de Piezas para Asignación
- **Ruta**: `POST /admin/buscar_piezas_para_movimiento`
- **Payload**: `tipo_acervo=general&q=Velasco`
- **Respuesta**: Lista de coincidencias con ID, código interno, título y ubicación actual para alimentar el combo Select2.

### 4.2. Registro de Nuevo Movimiento (Individual o Múltiple)
- **Ruta**: `POST /admin/post_crear_movimiento` (`multipart/form-data`)
- **Permiso**: `registrar_prestamo_transferencia` (ID 28).
- **Payload Form**:
  - `tipo_movimiento`: `prestamo` | `transferencia`
  - `piezas` *(JSON array)*: Lista de 1 o más objetos `[{ "tipo_acervo": "general", "id_pieza": 12 }, ...]` (con compatibilidad hacia atrás para `tipo_acervo` + `id_pieza`).
  - `coleccion`: Nombre oficial de colección (sincronizado automáticamente en cada pieza)
  - `lugar_origen`, `responsable_origen`, `lugar_destino`, `responsable_destino`
  - `fecha_salida`, `fecha_devolucion_estimada` (requerida si es préstamo; `>= fecha_salida`)
  - `motivo`, `no_oficio_autorizacion`, `condiciones_entrega`
  - **Archivos estrictamente PDF** (`.pdf`, MIME `application/pdf`, firma `%PDF-`, máx. 20 MB):
    - Si es **Préstamo**: `archivo_oficio` (**Formato de Salida PDF**, obligatorio) y `archivo_oficio_ingreso` (**Formato de Ingreso PDF**, obligatorio).
    - Si es **Transferencia**: únicamente `archivo_oficio` (**Oficio de Transferencia PDF**, obligatorio).
- **Respuesta `201 Created`**: Devuelve `folios[]`, `ids[]` y `lote` (`lote_movimiento` cuando son 2+ piezas).
- **Respuesta `409 Conflict`**: Si alguna pieza tiene un movimiento `pendiente_aprobacion`/`activo` o se encuentra `En Restauración`.

### 4.2.1. Dictamen de Movimiento (Aceptar / Declinar)
- **Rutas**: `POST /admin/post_aceptar_movimiento` y `POST /admin/post_declinar_movimiento`
- **Permiso**: `dictaminar_prestamo_transferencia` (ID 29) + validación de sede receptora (`id_museo_destino`) o Super Administrador.
- **Efectos**: Aceptar actualiza el estatus a `activo` o `completada` y traslada la ubicación física; declinar exige `motivo_declinacion` y marca estatus `declinado`.

### 4.3. Registro de Retorno (Devolución Individual o por Lote)
- **Ruta**: `POST /admin/post_devolver_prestamo` (`multipart/form-data`)
- **Permiso**: `devolver_prestamo` (ID 30) + `user_can_return_movement()` (exclusivo de la sede destino o Super Administrador).
- **Payload**:
  - `id_movimiento`: ID base del préstamo.
  - `ids_movimientos` *(JSON array opcional)*: Lista de IDs de préstamos activos pertenecientes al mismo lote/formatos de salida e ingreso para devolución conjunta en una sola transacción.
  - `fecha_devolucion_real`: Validada `>= fecha_salida` de todas las piezas seleccionadas.
  - `condiciones_devolucion`: **Condiciones Físicas de Entrega** (obligatorio).
  - `no_oficio_devolucion`, `observaciones_devolucion` (opcionales).
  - `archivo_oficio_devolucion`: **Formato de Salida — Devolución (PDF)** (obligatorio).
  - `archivo_oficio_devolucion_ingreso`: **Formato de Ingreso — Devolución (PDF)** (obligatorio).

### 4.4. Cancelación de Movimiento
- **Ruta**: `POST /admin/post_cancelar_movimiento`
- **Permiso**: `cancelar_prestamo_transferencia` (ID 31) para movimientos en `pendiente_aprobacion`. Para movimientos ya aceptados (`activo`), restringido exclusivamente a **Super Administrador** (`HTTP 403` para otros roles).
- **Payload**: `id_movimiento=45&motivo_cancelacion="Suspensión del evento por remodelación del recinto destino"`

### 4.5. Búsqueda de Piezas Disponibles para Movimiento
- **Ruta**: `GET /admin/buscar_piezas_para_movimiento`
- **Parámetros Query**: `q` (búsqueda de texto), `tipo_acervo` (`general`, `arqueologico`, `numismatica`, `todos`), `limit` (entero).
- **Respuesta**: Lista de piezas en estatus `aprobado` con `id_pieza`, `codigo_interno`, `titulo`, `coleccion`, `ubicacion_fisica`, `fotografia` y resolución de origen.

### 4.6. Detección Inteligente de Origen de Pieza
- **Ruta**: `GET /admin/obtener_origen_pieza`
- **Parámetros Query**: `tipo_acervo`, `id_pieza`.
- **Respuesta**: Resuelve el museo institucional o dependencia donde se encuentra físicamente la obra basándose en su catálogo y movimientos históricos.

### 4.7. Resumen Consolidado de Colecciones y Recuento de Piezas
- **Ruta**: `GET /admin/get_resumen_colecciones_piezas`
- **Permisos Requeridos**: `ver_colecciones_prestamos` (`user_can_view_colecciones_prestamos()`).
- **Respuesta 200 JSON**:
  - `totales`: `total_piezas`, `total_general`, `total_arqueologico`, `total_numismatica`, `total_colecciones`.
  - `secciones`: Listados estructurados en `Colecciones`, `Historia Natural` y `Otras Colecciones`, con desglose por acervo (`total`, `general`, `arqueologico`, `numismatica`).

### 4.8. Exploración Paginada de Piezas por Colección (y Búsqueda Global)
- **Ruta**: `GET /admin/get_piezas_coleccion_data`
- **Permisos Requeridos**: `ver_colecciones_prestamos` (`user_can_view_colecciones_prestamos()`).
- **Parámetros Query**:
  - `coleccion`: Nombre de la colección, o `__todas__` / vacío para **búsqueda global en todo el acervo** sin seleccionar colección previa.
  - `tipo_acervo`: `todos`, `general`, `arqueologico` o `numismatica`.
  - `search`: Término de búsqueda por título, código interno o ubicación.
  - `page`: Número de página (entero, default: 1).
  - `per_page`: Registros por página (entero, default: 12).
- **Respuesta 200 JSON**:
  - `total`, `page`, `per_page`, `total_pages`.
  - `piezas`: Array de registros con `id_pieza`, `tipo_acervo`, `codigo_interno`, `no_inventario`, `titulo`, `coleccion`, `ubicacion_fisica`, `estado_conservacion`, `fotografia_url`, `origen_detectado` y `movimiento_activo`.

### 4.9. Consulta de Ficha Técnica Extendida y Trazabilidad Histórica
- **Ruta**: `GET /admin/get_detalle_pieza_acervo`
- **Parámetros Query**:
  - `tipo_acervo`: `general`, `arqueologico` o `numismatica`.
  - `id_pieza`: Identificador numérico de la pieza.
- **Respuesta 200 JSON**:
  - `data`: Ficha técnica completa de la pieza según su catálogo físico.
  - `historial`: Lista de los últimos movimientos de la obra en `prestamos_transferencias` (folio, tipo, fechas, origen, destino y estatus).

---

## 5. Endpoints de Sesión y Seguridad

### 5.1. Heartbeat y Renovación de Sesión Activa
- **Ruta**: `GET /admin/ping_session`
- **Función**: Verifica la vigencia de la sesión en servidor y actualiza `$_SESSION['user_session']['last_activity'] = time()`.
- **Respuesta 200 OK**:
  ```json
  {
    "status": 200,
    "msg": "Sesión activa renovada",
    "time": 1795479550,
    "last_activity": 1795479550,
    "timeout_seconds": 1800
  }
  ```
- **Respuesta 401 Unauthorized**: Si transcurrieron más de 1,800 segundos de inactividad, devuelve estado 401 ordenando redirección a `login?timeout=1`.

### 5.2. Cambio de Contraseña por el Propio Usuario (Autoservicio)
- **Ruta**: `POST /admin/post_cambiar_password`
- **Payload**:
  - `password_actual`: Contraseña vigente del usuario.
  - `password_nuevo`: Nueva clave (mínimo 8 caracteres).
  - `password_confirmar`: Confirmación idéntica.
  - `csrf`: Token de validación CSRF.
- **Validaciones**:
  1. Comprobación de sesión activa y token CSRF.
  2. Validación de `password_verify($password_actual . AUTH_SALT, $user['password'])`.
  3. Rechazo de contraseñas idénticas a la actual.
  4. Cifrado mediante `password_hash($password_nuevo . AUTH_SALT, PASSWORD_BCRYPT)`.
  5. Registro automático en la tabla `auditoria`.

### 5.3. Actualización de Correo de Perfil
- **Ruta**: `POST /admin/post_actualizar_perfil`
- **Payload**: `email` (string con formato válido) + `csrf`.
- **Comprobación**: Valida unicidad en `bee_users` (`WHERE email = :email AND id != :id`) y sincroniza `$_SESSION['user_session']['email']`.

---

## 6. Endpoints de Importación Masiva de Acervo

### 6.1. Descarga Dinámica de Plantillas Oficiales
- **Ruta**: `GET /admin/descargar_plantilla_importacion`
- **Permiso**: `importar_acervo` (ID 36).
- **Parámetros Query**:
  - `tipo`: `general`, `arqueologico`, `numismatica` (default `general`).
  - `formato`: `xlsx` (Excel OpenXML) o `csv` (Valores separados por comas con UTF-8 BOM).
- **Respuesta**: Stream binario del archivo generado al vuelo por `AcervoImportador::generarPlantilla()`, con encabezados estilizados, claves técnicas de ingesta, guías de llenado y 3 filas de ejemplos representativos del patrimonio mexiquense.

### 6.2. Procesamiento de Ingesta Masiva Atómica
- **Ruta**: `POST /admin/post_importar_acervo`
- **Permiso**: `importar_acervo` (ID 36).
- **Content-Type**: `multipart/form-data`.
- **Payload**:
  - `archivo_acervo`: Archivo binario `.xlsx`, `.xls` o `.csv` (hasta 20 MB).
  - `tipo_acervo`: `general`, `arqueologico` o `numismatica`.
  - `manejo_duplicados`: `skip` (omitir), `update` (sobrescribir) o `error` (rechazar fila).
  - `auto_aprobar`: `0` (derivación a Mesa de Revisión) o `1` (aprobación directa para Super Admin/Revisor).
  - `csrf`: Token de validación CSRF.
- **Respuesta 200 JSON**:
  ```json
  {
    "status": true,
    "tipo_acervo": "general",
    "nombre_acervo": "Acervo General (Plástica, Utilitaria, Mobiliario)",
    "resumen": {
      "total_leidas": 45,
      "procesadas": 44,
      "insertadas": 42,
      "actualizadas": 0,
      "omitidas": 2,
      "errores": 1,
      "advertencias": 2
    },
    "detalle_errores": [
      { "fila": 12, "codigo": "INV-MBART-099", "error": "El campo obligatorio 'Nombre o Título' está vacío." }
    ],
    "detalle_advertencias": [
      { "fila": 18, "codigo": "INV-MBART-044", "msg": "Registro omitido: Ya existe una pieza en el sistema con la misma clave." }
    ],
    "msg": "Proceso completado: 42 piezas importadas exitosamente, 2 omitidas por duplicidad y 1 filas con inconsistencias."
  }
  ```

---

## 7. Endpoints del Módulo de Restauración de Acervo

| Ruta | Método | Permiso Requerido | Descripción |
| :--- | :---: | :--- | :--- |
| `/admin/get_restauracion_data` | `GET` | `user_can_access_restauracion()` | Listado paginado (`page`, `per_page`), filtros (`tipo_acervo`, `estatus`, `search`) y KPIs de restauración. |
| `/admin/get_restauracion_detalle` | `GET` | `user_can_access_restauracion()` | Detalle del folio, notas actuales e historial de folios previos de la misma pieza. |
| `/admin/buscar_piezas_para_restauracion` | `GET` | `registrar_restauracion` | Buscador de piezas elegibles (bloquea piezas ya en restauración o con préstamo vigente). |
| `/admin/post_crear_restauracion` | `POST` | `registrar_restauracion` | Crea solicitud en `pendiente_revision` con **Oficio / Dictamen inicial PDF obligatorio** y la turna a Revisión de Acervo. |
| `/admin/post_completar_datos_restauracion` | `POST` | `registrar_restauracion` | Completa Responsable/Taller, Fecha estimada (`>= fecha_ingreso`) y Dictamen inicial PDF obligatorio cuando ingresó desde Acervo. |
| `/admin/post_agregar_nota_restauracion` | `POST` | `notas_restauracion` | Registra una nota técnica/avance en `restauracion_notas` (PDF opcional; bloqueado si está `pendiente_revision` o faltan datos iniciales). |
| `/admin/post_finalizar_restauracion` | `POST` | `finalizar_restauracion` | Concluye el proceso, actualiza `estado_conservacion` y exige **Dictamen Final en PDF obligatorio**. |
| `/admin/post_cancelar_restauracion` | `POST` | `cancelar_restauracion` | Cancela un proceso activo o pendiente y restituye el `estado_anterior` de la pieza. |
| `/admin/descargar_formato_restauracion` | `GET` | `user_can_access_restauracion()` | Descarga autenticada de `FORMATO_VERIFICACION_INTERNA.pdf` (`tipo=interna`) o `FORMATO_VERIFICACION_EXTERNA.pdf` (`tipo=externa`). |

---

## 8. Referencias Cruzadas
- Manual operativo de restauración: [[09 - Gestión de Restauración de Acervo]]
- Manual operativo de importación: [[08 - Importador Masivo de Acervo por Excel y CSV]]
- Conoce los scripts que invocan estos servicios: [[05 - Componentes Frontend, Estilos CSS y JavaScript]]
- Revisa el controlador backend en: [[01 - Controladores y Flujo de Peticiones]]
- Modelo de auditoría que registra estas llamadas: [[04 - Sistema de Auditoría y Trazabilidad]]

