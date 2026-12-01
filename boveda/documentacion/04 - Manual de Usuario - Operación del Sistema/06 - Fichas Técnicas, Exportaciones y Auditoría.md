---
title: Fichas Técnicas, Exportaciones y Auditoría
type: user-guide
project: Sistema de Gestión de Acervo Cultural
date: 2026-12-01
tags:
  - fichas-tecnicas
  - exportacion
  - excel
  - pdf
  - auditoria
  - manual-usuario
---

# 📄 Fichas Técnicas, Exportaciones y Auditoría

Esta guía describe cómo generar cédulas museográficas, exportar padrones patrimoniales y auditar los movimientos del sistema.

---

## 1. Generación de Cédulas y Fichas Técnicas

La **Ficha Técnica** es el expediente museográfico oficial de cada bien cultural.

```mermaid
graph TD
    Cat["Catálogo de Acervo"] --> BtnFicha["Acciones -> Ver Expediente Completo"]
    BtnFicha --> ModalFicha["Cédula Museográfica en Pantalla"]
    ModalFicha --> PDF["Descargar / Imprimir en PDF"]
```

### 1.1. Procedimiento de Consulta:
1. En el catálogo (`/admin/acervo`), ubica la pieza deseada.
2. En el menú **"Acciones"**, haz clic en **"Ver Expediente Completo"** (ícono de ojo `bx-eye`).
3. Se desplegará la ficha estructurada con los siguientes apartados:
   - **Encabezado Institucional**: Logotipos oficiales del Gobierno y la Secretaría.
   - **Registro Patrimonial**: Código interno, número de inventario oficial y folio INAH (si aplica).
   - **Identificación Artística**: Título de la obra, autor o filiación cultural, época histórica y año de creación.
   - **Cédula Material**: Técnica de manufactura, material de soporte y dimensiones (detallando `cm` para obras bidimensionales o `medidas completas` para tridimensionales).
   - **Resguardo y Conservación**: Ubicación física (museo o sede externa), ubicación topográfica (sala, vitrina, estante) y estado físico de conservación.
   - **Registro Visual**: Fotografía en alta resolución.
   - **Reseña Descriptiva**: Texto analítico y observaciones de revisión.

### 1.2. Visor Modal Oficial y Descarga Instantánea en PDF (v2.0.3):
- Tanto desde el botón de ficha técnica en la tabla como desde el botón **"Ver Ficha Técnica PDF"** dentro del modal *Ver Pieza*, se abre el **Visor Modal Institucional (`#modalVisorFichaTecnica`)** sin forzar descargas automáticas ni abrir pestañas en blanco.
- **Carga Única con Descarga en 0 ms**: El navegador obtiene el PDF una sola vez en memoria (`Blob` URL), lo despliega en el visor embebido y enlaza directamente los botones **"Descargar Ficha PDF"** y **"Abrir en pestaña nueva"** a ese mismo documento en memoria (sin regenerar el PDF una segunda vez en el servidor).
- **Optimización de Velocidad y Peso**:
  - El servidor redimensiona y optimiza automáticamente los logotipos institucionales y las fotografías de pieza en formato JPEG compacto con caché en disco (`/tmp/sipac_pdf_cache/img`), reduciendo el tiempo de generación de ~10 s a **~0.22 s** y el tamaño promedio del archivo de ~3.1 MB a **~84 KB**.
  - Los PDFs generados se cachean en disco (`/tmp/sipac_pdf_cache/fichas`) con invalidación automática ante cualquier edición de la pieza, cambio de fotografía o cambio de fecha, y liberan el bloqueo de sesión (`session_write_close()`) al iniciar.

---

## 2. Exportación Masiva de Inventarios

El sistema permite descargar la información consultada en pantalla para informes de auditoría o cruce con inventarios de bienes muebles:

### 2.1. Exportar a Excel (`.xlsx`)
- **Cómo hacerlo**: Haz clic en el botón verde **"Exportar a Excel"** ubicado en la esquina superior de la tabla de acervo.
- **Características**:
  - Respeta los filtros aplicados en pantalla (por ejemplo, exportará únicamente las piezas del *Museo de Bellas Artes* si ese filtro está activo).
  - Incluye columnas limpias y normalizadas aptas para análisis en tablas dinámicas.

### 2.2. Exportar a PDF (`.pdf`)
- **Cómo hacerlo**: Haz clic en el botón rojo **"Exportar a PDF"**.
- **Características y Rendimiento (Versión 2.0.3 — Motor Vectorial Directo)**:
  - **Motor Vectorial `BeePdf::renderReporteTabular` (`Dompdf\Cpdf`)**: Sustituye el renderizado HTML de tablas masivas por dibujo vectorial directo en tiempo lineal $O(N)$ con tabla precalculada de anchos WinAnsi y codificación `UTF-8` correcta para acentos y eñes.
  - **Bloques de 10,000 Piezas por Archivo (20× más capacidad)**:
    - *Acervo General* (19,240 piezas): pasa de 39 partes a solo **2 partes** (~1.26 s por parte).
    - *Acervo Arqueológico* (11,315 piezas): pasa de 23 partes a solo **2 partes** (~0.95 s por parte).
    - *Acervo Numismático* (8,967 piezas): pasa de 18 partes a **1 solo PDF completo** (~0.85 s).
  - **Descarga Directa sin Pestañas en Blanco**: El modal de exportación muestra botones directos por cada parte (`Parte 1 de 2`, `Parte 2 de 2`, etc.) descargables vía `fetch` + `Blob` con estado visual de progreso, sin necesidad de reabrir el modal ni generar pestañas vacías.
  - **Formato Oficial y Caché**: Incluye logotipos institucionales optimizados, cabeceras de tabla repetidas en cada página horizontal A4, filas cebradas, pie de página con numeración (`Página X de Y`), columna *Material* completa en General y caché en disco con invalidación automática.

---

## 3. Consulta del Historial de Auditoría

Los usuarios con privilegios de **Super Administrador** o **Administrador** pueden fiscalizar cualquier cambio ocurrido en el sistema ingresando a **"Auditoría"** (`/admin/auditoria`).

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Administrador
    participant View as /admin/auditoria
    participant Modal as Visor Forense JSON

    Admin->>View: Consulta eventos recientes
    View-->>Admin: Listado cronológico (Usuario, IP, Acción, Fecha)
    Admin->>View: Clic en "Ver Detalle Forense"
    View->>Modal: Carga datos_antes y datos_despues
    Modal-->>Admin: Comparativa diferencial de campos editados
```

### 3.1. Campos Visibles en la Bitácora:
- **Fecha y Hora**: Marca temporal exacta del evento (`YYYY-MM-DD HH:MM:SS`).
- **Usuario Responsable**: Nombre de usuario y cuenta institucional.
- **Módulo / Tabla**: Entidad afectada (`acervo_general`, `prestamos_transferencias`, `bee_users`, etc.).
- **Tipo de Acción**: Registro, Edición, Eliminación, Aprobación de Semáforo o Movimiento de Préstamo.
- **Dirección de Red**: Dirección IP y parámetros de conexión del equipo informático emisor.

### 3.2. Visor Forense de Snapshots (JSON):
Al pulsar en **"Ver Detalle"** en cualquier fila de auditoría, se desplegará una ventana comparativa:
- **Datos Anteriores (`datos_antes`)**: Valores que tenía el registro antes de la modificación.
- **Datos Posteriores (`datos_despues`)**: Nuevos valores guardados tras la operación.

> [!TIP]
> Esta herramienta permite detectar con absoluta certeza quién modificó una medida, alteró una ubicación física o autorizó un traslado patrimonial.

### 3.3. Paginación Compacta con Elipsis (`PaginationHandler`):
- Para facilitar la navegación en historiales extensos con cientos de páginas, la barra inferior de `/admin/auditoria` utiliza paginación compacta inteligente que despliega únicamente `Anterior`, la primera página, una ventana acotada alrededor de la página activa, separadores con elipsis (`…`), la última página y `Siguiente`.

---

## 4. Referencias Cruzadas
- Conoce los filtros de catálogo en: [[02 - Exploración, Búsqueda y Filtrado del Acervo]]
- Sistema técnico de auditoría: [[04 - Sistema de Auditoría y Trazabilidad]]
- Inicio de sesión y roles: [[01 - Inicio de Sesión y Perfiles de Usuario]]

