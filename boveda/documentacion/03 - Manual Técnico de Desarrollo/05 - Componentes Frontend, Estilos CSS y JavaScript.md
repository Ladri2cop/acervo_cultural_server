---
title: Componentes Frontend, Estilos CSS y JavaScript
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - frontend
  - css
  - javascript
  - popper
  - ui
---

# 🎨 Componentes Frontend, Estilos CSS y JavaScript

La capa visual del aplicativo combina estilos adaptativos basados en **Bootstrap 5**, hojas de estilo personalizadas en `assets/css/admin/custom-admin.css` y controladores de eventos modulares en `assets/js/admin/`.

---

## 1. Arquitectura de Módulos JavaScript

Cada módulo de vista cuenta con su propio controlador de cliente:

```text
assets/js/admin/
├── admin.js                    # Monitor de inactividad (30 min), interceptor AJAX 401, dropdowns/modales
├── acervo.js                   # Catálogo AJAX, filtro Técnica↔Material en edición, Visor Modal PDF (Blob) y exportación PDF por partes
├── registrar.js                # Formularios dinámicos por bloques, conmutador 2D/3D, toggle sede externa y filtro Técnica↔Material
├── revision.js                 # Bandeja de revisión, comparativo de cambios, marcado interactivo de campos y Mis Registros
├── prestamos.js                # Préstamos múltiples, transferencias (oficio PDF), devolución por lote, visor PDF y explorador de colecciones
├── prestamos_transferencias.js # Copia sincronizada del controlador completo de Préstamos, Transferencias y Explorador de Colecciones
├── restauracion.js             # Módulo de Restauración: alta con dictamen PDF, datos obligatorios, bitácora, historial previo y cierre con PDF
├── catalogos.js                # Administración de los 8 catálogos maestros, píldoras por disciplina y baja/restauración lógica
└── Chart.min.js                # Gráficas analíticas del Dashboard
```

---

## 2. Solución de Desbordamiento y Posicionamiento de Dropdowns

### 2.1. Problema Histórico
En tablas interactivas envueltas en contenedores con desplazamiento horizontal (`.table-responsive`), al abrir el menú de acciones (`.dropdown-menu`), las opciones se recortaban por la propiedad `overflow-x: auto`, o bien la tabla generaba una barra de desplazamiento vertical interna no deseada que ocultaba los botones.

```mermaid
graph LR
    subgraph Defecto ["Comportamiento Anterior"]
        TR1[".table-responsive"] -->|overflow: hidden / auto| CLIP["Dropdown Recortado / Scroll Molesto"]
    end

    subgraph Solucion ["Solución Implementada"]
        POP["Popper: strategy fixed"] --> OUT["Render Fuera del Flujo Local"]
        CSS_HAS[":has(.dropdown-menu.show)"] --> VIS["overflow: visible Temporal"]
    end
```

### 2.2. Implementación de la Solución Técnica

#### A. Estrategia Fija de Popper en Marcado HTML:
Los botones de acción en las tablas (`acervoView.php`, `revisionView.php`, `prestamosView.php`) se configuraron con:
```html
<button class="btn btn-sm btn-outline-secondary dropdown-toggle btn__actions" 
        type="button" 
        data-bs-toggle="dropdown" 
        data-bs-boundary="viewport"
        data-bs-popper-config='{"strategy":"fixed"}' 
        aria-expanded="false">
  <i class="bx bx-dots-vertical-rounded"></i> Acciones
</button>
```

#### B. Manejo Dinámico en `custom-admin.css`:
Se implementó el selector moderno `:has()` para levantar la restricción de desbordamiento de la tabla exclusivamente durante el tiempo que el menú desplegable permanezca abierto:
```css
/* Permite que el menú flotante sobresalga sin generar scroll interno */
.table-responsive:has(.dropdown-menu.show) {
  overflow: visible !important;
}

.btn__actions {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-weight: 500;
  border-radius: 0.375rem;
}

.dropdown-menu {
  z-index: 1060 !important;
  box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
  border: 1px solid rgba(0, 0, 0, 0.08);
}
```

#### C. Escuchadores de Eventos en `admin.js`:
Para garantizar compatibilidad universal en navegadores que no soporten `:has()`:
```javascript
$(document).on('show.bs.dropdown', '.table-responsive', function () {
  $(this).css('overflow', 'visible');
});

$(document).on('hidden.bs.dropdown', '.table-responsive', function () {
  $(this).css('overflow', 'auto');
});
```

---

## 3. Desplazamiento Vertical en Ventanas Modales (Scroll Fix)

Para evitar que los formularios extensos (como el registro de préstamos o la ficha completa de edición) obligaran al usuario a utilizar la tecla `Tabulador` para ver los campos inferiores:
1. Se añadió la clase nativa de Bootstrap 5 `.modal-dialog-scrollable`.
2. Se estableció un límite de altura máxima dinámico sobre el cuerpo del modal:
```css
.modal-dialog-scrollable .modal-body {
  max-height: calc(100vh - 210px);
  overflow-y: auto;
  scrollbar-width: thin;
}
```

---

## 4. Conmutador Bidimensional vs. Tridimensional (`registrar.js`)

En el registro de piezas de **Acervo General**:
- Un grupo de botones de opción (`radio buttons`) permite al usuario elegir:
  - **Bidimensional**: Muestra el campo `#grupo-cm` y oculta `#grupo-medidas`.
  - **Tridimensional**: Muestra el campo `#grupo-medidas` y oculta `#grupo-cm`.

```javascript
$('input[name="tipo_dimension"]').on('change', function () {
  const val = $(this).val();
  if (val === 'bidimensional') {
    $('#grupo-cm').slideDown(200);
    $('#grupo-medidas').slideUp(200);
    $('#cm').prop('required', true);
    $('#medidas').val('').prop('required', false);
  } else {
    $('#grupo-cm').slideUp(200);
    $('#grupo-medidas').slideDown(200);
    $('#cm').val('').prop('required', false);
    $('#medidas').prop('required', true);
  }
});
```

> [!CAUTION]
> **Resolución de Conflicto en el DOM**:
> Anteriormente existía un identificador duplicado `#editar-cm` en el marcado de `acervoView.php`. Cuando una pieza tridimensional era devuelta con cambios y se modificaba a bidimensional, el selector jQuery seleccionaba el elemento erróneo, impidiendo que los cambios bidimensionales se reflejaran en la bandeja de revisión. La eliminación del duplicado resolvió la sincronización bidireccional.

---

## 5. Selector Dinámico de Museos y Sedes Externas

Cuando el usuario selecciona `"Otro"` en el menú de ubicación física:
```javascript
$('#ubicacion_fisica').on('change', function () {
  if ($(this).val() === 'Otro') {
    $('#contenedor_ubicacion_otro').removeClass('d-none').hide().slideDown(200);
    $('#ubicacion_fisica_otro').prop('required', true).focus();
  } else {
    $('#contenedor_ubicacion_otro').slideUp(200, function () {
      $(this).addClass('d-none');
    });
    $('#ubicacion_fisica_otro').val('').prop('required', false);
  }
});
```

---

## 6. Monitor Global de Inactividad de Sesión (`admin.js`)

Para implementar la directriz de seguridad de 30 minutos de inactividad, `admin.js` opera un monitor en tiempo de ejecución:

```mermaid
flowchart TD
    EV["Eventos: mousemove, keydown, scroll, touchstart"] --> ACT["Actualizar timestamp local y localStorage"]
    ACT --> PING{"¿Hubo actividad en los últimos 5 min?"}
    PING -- Sí --> CALL_PING["$.get('admin/ping_session') -> Renueva sesión PHP"]
    PING -- No --> WAIT["Sin llamadas al servidor (Permite caducidad natural)"]

    TIMER["Verificador cada 5 seg"] --> CHK{"Tiempo inactivo transcurrido"}
    CHK -- ">= 28 min" --> WARN["Modal SweetAlert2: Cuenta regresiva de 120 seg"]
    WARN --> EXT{"¿Usuario confirma?"}
    EXT -- "Mantener sesión" --> CALL_PING
    EXT -- "Salir" --> LOGOUT["Redirigir a /logout"]
    CHK -- ">= 30 min" --> TIMEOUT["Cierre automático -> Redirigir a login?timeout=1"]
```

### Características Técnicas:
1. **Sincronización multi-pestaña**: Registra `Date.now()` en `localStorage['sipac_last_active_time']` para que la actividad en una pestaña mantenga activas las demás.
2. **Heartbeat pasivo**: Solo envía peticiones cada 5 minutos si el usuario interactuó (`hasPendingActivity = true`); si el usuario se retira de la estación de trabajo, el cliente no envía pings, permitiendo la caducidad certera en el servidor.
3. **Interceptor AJAX Global**: Captura códigos `401 Unauthorized` en cualquier petición asíncrona redirigiendo al inicio de sesión inmediatamente.

---

## 7. Combo Box Dinámico de Colecciones (`prestamos_transferencias.js`)

Sustituye la captura de texto manual por un combo box inteligente con recuperación automática:

1. **Catálogo Consolidado**: Carga las colecciones del acervo provistas por `PrestamosModel::getColeccionesDisponibles()`.
2. **Recuperación Automática**: Al invocar `seleccionarPieza(p)`:
   - Extrae `p.coleccion` (o determina el valor por defecto institucional del catálogo).
   - Busca la opción coincidente en `#select_coleccion` y la selecciona.
   - Si la obra contenía una colección histórica no registrada, la inyecta dinámicamente como opción del combo box y la selecciona.
   - Despliega el badge visual `#badge-coleccion-recuperada` confirmando la detección.
3. **Opción `-- Otra colección (especificar) --`**: Si el usuario requiere una colección personalizada, conmuta el campo de texto `#input_otra_coleccion`.

---

## 8. Visor Modal de Ficha Técnica PDF, Descarga en `Blob` y Filtro Técnica ↔ Material (`acervo.js`, `registrar.js`)

1. **Visor Modal de Ficha Técnica (`abrirVisorFichaTecnica` en `acervo.js`)**:
   - Usa `fetch` con `AbortController` para descargar `admin/ficha_tecnica` una sola vez como `Blob` (`URL.createObjectURL(blob)`).
   - Asigna el mismo `Blob` URL al visor `#visor-ficha-iframe` y a los botones `#btn-descargar-ficha-visor` y `#btn-abrir-ficha-pestana`, logrando descargas en **0 ms** sin doble renderizado y revocando el objeto en memoria al cerrar `#modalVisorFichaTecnica`.
2. **Exportación Masiva a PDF por Partes (`acervo.js`)**:
   - Consulta `admin/exportar_pdf?count_only=1` (bloques de 10,000 registros), despliega botones directos por parte dentro de SweetAlert2 y ejecuta descargas limpias vía `fetch` + `Blob` sin abrir pestañas en blanco.
3. **Filtrado Dinámico Técnica ↔ Material**:
   - `inicializarFiltroTecnicaMaterial()` (`registrar.js`) e `inicializarFiltrosTecnicaMaterialEdicion()` (`acervo.js`) sincronizan los `<optgroup>` de técnica y material en los tres acervos preservando los valores históricos en la carga inicial.

---

## 9. Nuevos Componentes Interactivos (v2.1.0)

1. **Marcado Interactivo de Campos en Revisión (`revision.js`, `acervo.js`)**:
   - Dentro de *Ver Expediente*, cada campo de la ficha técnica (`renderCampoRevisable`, incluyendo *Lote*, *Peso*, *No. de Pieza por Lote*, *Otros Registros*, *Forma*, *Obtención*, *Fotografía* y *PDF de Respaldo*) puede marcarse con un clic para solicitar cambios con nota individual.
   - Al editar una pieza en estatus `cambios_solicitados`, los 3 modales de edición resaltan los campos marcados en **ámbar** y cambian a **verde** al detectarse modificación, bloqueando el guardado hasta atender todos los campos solicitados.
2. **Préstamos Múltiples, Transferencias y Devolución por Lote (`prestamos_transferencias.js` / `prestamos.js`)**:
   - `estado.piezasSeleccionadas` permite agregar múltiples piezas en una misma solicitud y alternar automáticamente entre **2 PDFs** (*Formato de Salida* + *Formato de Ingreso*) en préstamos y **1 PDF** (*Oficio de Transferencia*) en transferencias.
   - En `#modalDevolucionPrestamo`, si existen 2+ piezas activas del mismo lote/formatos, se despliega una lista con checkboxes seleccionados por defecto (y botones *Seleccionar todas* / *Solo esta pieza*) para devolverlas conjuntamente con los 2 nuevos PDFs de devolución.
3. **Interfaz Granular de Restauración (`restauracion.js`)**:
   - Controla visibilidad y acciones mediante flags granulares (`#rest_can_registrar`, `#rest_can_notas`, `#rest_can_finalizar`, `#rest_can_cancelar`), paginación con selector *Mostrar*, validación estricta de PDFs obligatorios (dictamen inicial y dictamen final) y línea de tiempo con historial de folios anteriores.

---

## 9. Referencias Cruzadas
- Consulta los endpoints que alimentan estos scripts: [[04 - Endpoints AJAX y API Interna]]
- Conoce la operación de usuario del formulario: [[03 - Registro y Edición de Piezas Culturales]]
- Guía de navegación general: [[01 - Mapa de Navegación del Sistema]]

