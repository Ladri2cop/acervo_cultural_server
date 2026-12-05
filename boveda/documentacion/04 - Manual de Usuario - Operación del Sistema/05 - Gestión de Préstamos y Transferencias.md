---
title: Gestión de Préstamos y Transferencias
type: user-guide
project: Sistema de Gestión de Acervo Cultural
date: 2026-12-04
tags:
  - prestamos
  - transferencias
  - movilidad
  - manual-usuario
  - dictamen
---

# 🚚 Gestión de Préstamos y Transferencias

El módulo **Préstamos y Transferencias** (`/admin/prestamos_transferencias`) administra la trazabilidad jurídica y física de las obras de arte y bienes culturales que se trasladan entre museos de la red estatal o hacia instituciones externas.

---

## 1. Asignación Institucional y Alcance Territorial por Museo

A partir de la actualización de seguridad y control territorial:
- **Administradores Regulares (`id_role = 2`)**: Están asignados a un museo específico de la Secretaría de Cultura y Turismo. 
  - **Alcance de Visualización**: Únicamente pueden visualizar y consultar en la tabla los préstamos y transferencias donde su recinto figure como **origen** o como **destino**.
  - **Indicadores Clave (KPIs)**: Las métricas numéricas del panel superior se calculan en tiempo real exclusivamente con base en los movimientos de su recinto.
  - **Facultad de Dictamen**: Acotada exclusivamente a aquellos movimientos donde su recinto sea la **sede de destino** (o Super Administrador).
  - **Seguridad perimetral**: Si un administrador intenta consultar detalles o cancelar un movimiento de otra sede, el servidor deniega la petición con código de protección `403 Prohibido`.
- **Super Administradores (`id_role = 1`)**: No tienen restricción por recinto y cuentan con atribuciones y alcance global para supervisar, registrar, aceptar, declinar o cancelar cualquier movimiento en toda la red de 31 museos y dependencias.

---

## 2. Registro de un Nuevo Movimiento (Paso a Paso)

Para registrar una salida de obra:

1. Haz clic en el botón superior derecho **"Registrar Movimiento"**.
2. Completa las secciones del formulario:

```mermaid
flowchart TD
    M1["1. Elegir Tipo (Préstamo o Transferencia)"] --> M2["2. Seleccionar 1 o más Piezas Aprobadas"]
    M2 --> M3["3. Sede de Origen (Recinto y Custodio)"]
    M3 --> M4["4. Sede de Destino (Museo Receptor y Responsable)"]
    M4 --> M5["5. Fechas, Motivo y Condiciones"]
    M5 --> M6{"6. Documentación PDF Obligatoria"}
    M6 -- Préstamo --> P2["Formato de Salida (PDF) + Formato de Ingreso (PDF)"]
    M6 -- Transferencia --> T1["Oficio de Transferencia (PDF)"]
    P2 --> Fin["Guardar -> Folios Correlativos + Estatus: Pendiente"]
    T1 --> Fin
```

### Campos Obligatorios y Documentación:
- **Tipo de Movimiento**: *Préstamo Temporal* (requiere fecha estimada de retorno) o *Transferencia Definitiva*.
- **Selección Múltiple de Piezas**: El buscador interactivo permite agregar **1 o más piezas aprobadas simultáneamente** en una sola solicitud (bloqueando automáticamente piezas con movimiento activo/pendiente o en proceso de restauración). Cada pieza recibe su propio folio correlativo (`PRE-YYYY-XXXX` / `TRA-YYYY-XXXX`), quedando vinculadas bajo el mismo `lote_movimiento`.
- **Colección a la que pertenece la pieza (Combo Box Dinámico Organizado por Secciones)**:
  - Se despliega un **combo box estructurado en secciones (`<optgroup>`)** sincronizado desde la tabla `colecciones` vía `PrestamosModel::getColeccionesDisponibles()`:
    - **`Colecciones`**: 28 colecciones patrimoniales ordenadas alfabéticamente (*Alfarería* a *Virreinal*), con los siglos clasificados en riguroso orden cronológico ascendente (*Siglo XV* $\rightarrow$ *Siglo XVI* $\rightarrow$ *Siglo XVII* $\rightarrow$ *Siglo XVIII* $\rightarrow$ *Siglo XIX* $\rightarrow$ *Siglo XX*).
    - **`Historia Natural`**: Sección dedicada que despliega la colección general de *Historia Natural* junto con sus áreas de especialidad (*Osteología*, *Rocas y minerales* y *Taxidermia*).
    - Se eliminó cualquier etiqueta de módulo como *"Acervo General"*.
  - **Recuperación Automática**: Al seleccionar una pieza en el buscador, el sistema detecta y selecciona automáticamente la colección que la obra ya tenía asignada en su acervo de origen, mostrando la insignia azul *Colección recuperada*.
  - **Flexibilidad de Registro**: El usuario puede mantener la colección recuperada, elegir cualquier otra opción del catálogo oficial, o seleccionar `-- Otra colección (especificar) --` para escribir una colección no catalogada en el campo emergente `#input_otra_coleccion`.
  - **Sincronización Automática en Base de Datos**: Al registrar o autorizar el movimiento con la colección seleccionada del combo box, el sistema actualiza de inmediato la columna `coleccion` en la ficha de la pieza (`acervo_general`, `acervo_arqueologico` o `acervo_numismatica`), asegurando su clasificación definitiva en el catálogo patrimonial.
- **Sede de Origen**: Recinto actual y funcionario que entrega. Se autocompleta con el recinto de la pieza.
- **Sede de Destino**: Museo o recinto que recibirá la obra. Al elegir un museo registrado, el sistema asocia automáticamente la entidad receptora.
- **Fechas**: Fecha de salida y fecha estimada de devolución (para préstamos, validada `>= fecha_salida`).
- **Documentación Digital Obligatoria (Estrictamente PDF `.pdf`, máx. 20 MB)**:
  - **En Préstamo Temporal**: exige dos archivos obligatorios — **Formato de Salida (PDF)** y **Formato de Ingreso (PDF)**.
  - **En Transferencia Definitiva**: oculta el campo de ingreso y exige únicamente un archivo — **Oficio de Transferencia (PDF)**.
- **Motivo y Condiciones**: Justificación del traslado y dictamen de estado de conservación al embalar.

3. Al presionar **"Confirmar y Registrar Movimiento"**, el sistema genera el folio (`PRE-2026-XXXX` o `TRA-2026-XXXX`) y asigna el estatus **"Pendiente de Aprobación"** (badge amarillo).
   > [!IMPORTANT]
   > La pieza **NO se reubica físicamente** de manera inmediata. Permanecerá resguardada en su sede de origen hasta que el administrador de destino la acepte formalmente.

---

## 3. Dictamen de Movimientos por la Sede Receptora

Cuando el museo receptor recibe la notificación de un movimiento pendiente:

### 3.1. Desde la Tabla de Movimientos
1. Localiza el registro en estatus **"Pendiente"**.
2. Si eres el administrador asignado al museo de destino o Super Administrador, el menú desplegable de **"Acciones"** mostrará dos opciones prioritarias:
   - **Aceptar Movimiento** (`bx-check-circle` en verde): Despliega un cuadro de diálogo donde puedes ingresar observaciones de recepción opcionales. Al confirmar:
     - El estatus pasa a **Activo** (préstamo) o **Completada** (transferencia).
     - La ubicación física de la pieza se actualiza a la sede de destino.
   - **Declinar Movimiento** (`bx-x-circle` en rojo): Abre un cuadro obligatorio donde debes escribir la **justificación o motivo del rechazo** (ej. *Capacidad de sala agotada, condiciones climáticas inadecuadas o inconsistencia en fundamentación legal*). Al confirmar:
     - El estatus pasa a **Declinado**.
     - La obra no se traslada y permanece en su recinto original.

### 3.2. Desde el Modal "Ver Expediente"
1. Al abrir el expediente del movimiento, encontrarás el botón para **"Ver Oficio en Pantalla"** (que despliega el visor integrado sin descarga automática) y el botón directo de **"Descargar Archivo"**.
2. En el pie del modal se disponen los botones directos **"Aceptar Movimiento"** y **"Declinar Movimiento"** para evaluar el expediente tras revisar el documento oficial.

---

## 4. Retorno e Inspección de Piezas (Registrar Devolución Individual o por Lote)

Para préstamos temporales activos que regresan a su sede original (**acción exclusiva de la sede de destino o Super Administrador**):

1. En la tabla de movimientos, despliega el menú de acciones y selecciona **"Registrar Devolución"**.
2. **Devolución Múltiple por Lote**: Si la pieza pertenece a un préstamo de 2 o más piezas que compartieron los mismos formatos de salida e ingreso, el modal despliega automáticamente la lista de todas las piezas activas del grupo **marcadas por defecto** (con botones rápidos **"Seleccionar todas"** y **"Solo esta pieza"** para devoluciones parciales).
3. Captura los datos obligatorios de retorno:
   - **Fecha Real de Devolución**: Validada para que **nunca sea anterior a la fecha de salida** del préstamo (o a la fecha de salida más reciente entre las piezas marcadas).
   - **Formato de Salida — Devolución (PDF) \*** y **Formato de Ingreso — Devolución (PDF) \***: ambos archivos estrictamente `.pdf` (máx. 20 MB), que se asociarán a todas las piezas devueltas.
   - **Condiciones Físicas de Entrega \***: Descripción del estado físico de entrega de la(s) pieza(s).
   > [!IMPORTANT]
   > El **Lugar de Reincorporación** permanece **bloqueado de forma fija e inmutable** con la sede de origen de cada pieza (`readonly`), garantizando normativamente que cada obra retorne a su recinto de custodia original.
4. Al confirmar, el estatus de todas las piezas seleccionadas pasa a **"Devuelto"** (badge verde) y se reincorporan físicamente a su recinto de origen en una sola transacción.

### Política de Cancelación de Movimientos
- **Solicitudes pendientes (`pendiente_aprobacion`)**: Pueden cancelarse por usuarios con el permiso `cancelar_prestamo_transferencia`.
- **Préstamos ya aceptados (`activo`)**: No pueden ser cancelados por administradores regulares; **únicamente un Super Administrador** puede cancelar un préstamo activo.

---

## 5. Visualización e Impresión de Expedientes

Pulsando **"Ver Expediente"** (`bx-eye-alt`):
- Ficha técnica completa de la pieza y fotografía.
- Diagrama del trayecto (Origen ➔ Destino).
- Botón para **visualizar el Oficio Adjunto en visor modal** o descargarlo.
- Ficha de dictamen institucional con nombre del funcionario evaluador, fecha y motivo en caso de haber sido declinado.
- Botón **"Imprimir"** para generar la carátula oficial de entrega-recepción con líneas de firma y sellos institucionales.

---

## 6. Visor Modal de Oficios Adjuntos (Sin Descarga Forzada)

Al pulsar **"Ver Oficio Adjunto"** desde el menú de acciones de cualquier fila o desde el expediente:
- **No se descarga automáticamente el archivo**: Se abre de inmediato el **Visor Modal Institucional** (`modalVisorOficio`).
- **Previsualización de Documentos PDF**: Se renderiza en un contenedor interactivo de alta definición dentro de la plataforma, permitiendo lectura, zoom y navegación de páginas.
- **Previsualización de Imágenes**: Archivos `.jpg`, `.png`, `.jpeg` o `.webp` se despliegan ajustados a escala con opción de pantalla completa.
- **Archivos Ofimáticos (.doc, .docx)**: Muestra tarjeta descriptiva del archivo con botón para descarga voluntaria.
- **Acciones Disponibles en el Visor**:
  - Botón **"Descargar Oficio"** (`btn-descargar-oficio-visor`): Descarga explícita del documento original.
  - Botón **"Abrir en Pestaña Nueva"**: Permite consultar el archivo en un visor externo del navegador.
  - Botón **"Cerrar"**: Retorna al módulo o al expediente sin recargar la página.

---

## 7. Semáforo de Plazos y Alertas de Préstamos en Riesgo

Para garantizar la integridad y oportuna restitución del patrimonio cultural en préstamos temporales, SIPAC incorpora un **sistema de semáforo preventivo y reactivo en tiempo real**:

### 6.1. Estados del Semáforo Institucional

| Estado | Criterio Temporal | Indicador Visual | Acción Administrativa Sugerida |
| :--- | :--- | :--- | :--- |
| 🔴 **Vencido** | `fecha_estimada < hoy` | Badge rojo pulsante (`pulse-danger`) con días de demora (`Vencido +Xd`) | Notificación urgente a la sede prestataria y requerimiento de restitución inmediata o prórroga con nuevo oficio. |
| 🟡 **Por Vencer** | `fecha_estimada <= hoy + 7 días` | Badge ámbar pulsante (`pulse-warning`) con cuenta regresiva (`Vence en Xd`, `Vence mañana` o `Vence hoy`) | Notificación preventiva al museo prestatario para coordinar el embalaje y transporte de regreso. |
| 🟢 **En Tiempo** | `fecha_estimada > hoy + 7 días` | Badge azul/verde (`Activo (Xd)`) | Seguimiento normal de custodia temporal. |
| 🔵 **Devuelto** | Préstamo concluido | Badge verde (`Devuelto`) con fecha real | Bien cultural reincorporado a sala o bodega de custodia. |

### 6.2. Banner Dinámico de Alerta y Filtro Rápido en 1 Clic

- Cuando el sistema detecta préstamos vencidos o por vencer dentro de la jurisdicción del usuario (sede o global para Super Administrador), se despliega un **banner destacado de alerta** en la parte superior del módulo.
- El banner cuenta con el botón **"Filtrar en Riesgo"**, el cual aísla de inmediato todos los préstamos que requieren intervención preventiva o correctiva.

### 6.3. Filtros Rápidos (Píldoras)

Encima de la tabla histórica se encuentran las píldoras de acceso rápido sincronizadas con los selectores y tarjetas KPI:
- `Todos`
- `Pendientes`
- `Activos`
- `Por Vencer (≤7d)`
- `Vencidos`
- `En Riesgo (Ambos)`
- `Devueltos`
- `Transferencias`

---

## 8. Explorador de Colecciones y Piezas del Acervo (Pestaña Interactiva)

Dentro del módulo `/admin/prestamos_transferencias`, la plataforma incorpora una pestaña interactiva para explorar directamente el catálogo patrimonial:

```mermaid
flowchart LR
    Tabs["Pestañas del Módulo"] --> T1["Movimientos de Préstamos y Transferencias"]
    Tabs --> T2["Colecciones y Piezas del Acervo"]
    T2 --> Master["Panel Izquierdo: Directorio de Colecciones"]
    T2 --> Detail["Panel Derecho: Grilla de Piezas Culturales"]
    Detail --> Act1["Prestar / Transferir -> Abre Modal con Pieza Precargada"]
    Detail --> Act2["Ver Ficha -> Abre Modal de Ficha Técnica e Historial"]
```

### 8.1. Navegación por Pestañas del Módulo y Permiso RBAC
- **Pestaña 1 - Movimientos de Préstamos y Transferencias**: Contiene los indicadores KPI, semáforo de vencimientos, filtros rápidos y la tabla histórica de movimientos institucionales (controlada por `ver_prestamos_transferencias`).
- **Pestaña 2 - Colecciones y Piezas del Acervo**: Integra un explorador maestro-detalle que permite consultar en vivo las **39,522 piezas** registradas en el acervo institucional agrupadas por su colección asignada (controlada de manera granular por el permiso `ver_colecciones_prestamos`). Dispone de un contador en tiempo real en la propia pestaña (`badge-total-piezas-tab`).

### 8.2. Estadísticas Globales de Colecciones
En la parte superior del explorador se visualizan cuatro tarjetas de métricas analíticas:
1. **Total Piezas Patrimoniales**: Volumen total de piezas culturales disponibles en la base de datos (39,522).
2. **Acervo General**: Recuento de piezas de arte, historia, mobiliario, libros, textiles, etc. (19,240).
3. **Arqueología**: Recuento individual de bienes del acervo arqueológico (11,315).
4. **Numismática**: Recuento individual de piezas del acervo numismático (8,967).

### 8.3. Directorio de Colecciones (Panel Izquierdo)
- **Búsqueda Dinámica**: Campo de texto para filtrar colecciones en tiempo real sin recargar la página.
- **Píldoras de Categoría**:
  - `Todas`: Muestra el catálogo consolidado completo.
  - `Colecciones`: Las 28 colecciones patrimoniales oficiales (ordenadas alfabéticamente y con siglos en secuencia cronológica ascendente XV a XX).
  - `Historia Natural`: Agrupa en bloque independiente *Historia Natural*, *Osteología*, *Rocas y minerales* y *Taxidermia*.
  - `Otras Colecciones`: Colecciones adicionales registradas en los catálogos del acervo (*Charrería*, *Antigüedades*, *Siglo XXI*, *Utensilios Domésticos*, etc.).
- **Insignias y Desglose**: Cada colección muestra su volumen total de piezas y el desglose rápido por catálogo (`Gen`, `Arq`, `Num`).
- **Selección Interactiva**: Al pulsar sobre cualquier colección, se activa visualmente con borde primario y carga inmediatamente sus piezas en el panel derecho.

### 8.4. Catálogo y Grilla de Piezas (Panel Derecho)
- **Búsqueda Global Sin Seleccionar Colección**: No es obligatorio elegir primero una colección en el panel izquierdo. El usuario puede escribir directamente en el buscador de piezas o elegir un catálogo (*General*, *Arqueológico* o *Numismática*) para buscar en todo el acervo institucional (`__todas__`) en tiempo real.
- **Cabecera de la Colección**: Muestra el nombre de la colección activa (o el modo *Búsqueda global en todo el acervo*), su categoría oficial, el número total de obras y el desglose analítico.
- **Filtros Especializados**:
  - **Selector de Catálogo**: Permite limitar la vista a *Todos los catálogos*, *Acervo General*, *Acervo Arqueológico* o *Acervo Numismática*.
  - **Buscador de Piezas**: Entrada con *debounce* para localizar piezas por título, código interno o ubicación física actual, con botón para limpiar la búsqueda.
- **Tarjetas de Bienes Culturales**:
  - **Fotografía**: Vista previa de la pieza con respaldo automático de marcador visual en caso de no contar con foto.
  - **Etiquetas**: Catálogo de origen (*General*, *Arqueológico*, *Numismático*) y estado de conservación (*Buen estado*, *Regular*, etc.).
  - **Metadatos**: Código interno destacado, número de inventario oficial, título completo de la obra y ubicación física actual.
  - **Botón "Ficha"**: Abre el modal interactivo de ficha técnica completa.
  - **Botón "Prestar / Transferir"**: Conmuta automáticamente a la pestaña de movimientos, despliega el modal de registro y preselecciona la pieza con su origen, fotografía y colección correspondiente.
- **Paginación Inteligente**: Barra de navegación inferior que pagina las obras (12 por página) con indicadores de avance y botones numéricos.

### 8.5. Expediente y Ficha Técnica de la Pieza (`modalDetallePiezaColeccion`)
Al pulsar sobre el botón **"Ficha"** en cualquier tarjeta:
1. **Fotografía en Alta Resolución**: Despliega la fotografía ampliada con botón para descarga directa.
2. **Ficha Técnica Oficial**:
   - Título y denominación formal.
   - Código interno institucional y número de inventario oficial.
   - Colección asignada y estado de conservación.
   - Ubicación física actual y sede de resguardo.
   - Autor o creador (cuando aplique).
   - Cultura o época histórica (cuando aplique).
   - Materia, soporte o técnica empleada.
   - Medidas o dimensiones registradas.
   - Descripción y observaciones institucionales.
3. **Historial de Movimientos de la Pieza**:
   - Tabla cronológica con los últimos movimientos registrados para esa pieza en particular (folios, tipo de movimiento, origen ➔ destino, fechas de salida y estatus).
4. **Acción Directa de Préstamo**:
   - Incluye el botón **"Prestar / Transferir esta Pieza"**, permitiendo iniciar de inmediato el trámite de traslado desde el propio expediente técnico.

> [!IMPORTANT]
> **Exclusividad de Préstamo y Bloqueo de Movimientos Simultáneos:** Una pieza cultural únicamente puede prestarse o encontrarse en trámite hacia **un solo recinto a la vez**. Si la obra tiene un movimiento en estado **Pendiente de Aprobación (en dictamen)** o un **Préstamo Activo** vigente, el sistema bloqueará automáticamente nuevos movimientos tanto en el servidor (HTTP `409`) como en la interfaz (buscador del modal, tarjetas de colecciones y ficha técnica), mostrando el folio y recinto actual hasta que la obra sea devuelta, declinada o cancelada.
