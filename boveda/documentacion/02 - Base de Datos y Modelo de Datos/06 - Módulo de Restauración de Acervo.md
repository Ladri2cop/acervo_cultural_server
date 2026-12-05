---
title: Módulo de Restauración de Acervo (Base de Datos)
type: database
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
version: 2.1.0
date: 2026-12-04
tags:
  - base-de-datos
  - restauracion
  - bitacora
  - historial
  - sql
---

# 🛠️ Módulo de Restauración de Acervo

El módulo de **Restauración de Acervo** gestiona el ciclo de vida completo de las intervenciones de conservación y restauración sobre bienes culturales de los tres fondos (**General**, **Arqueológico** y **Numismático**), vinculado de manera atómica con **Revisión de Acervo** y con bloqueos cruzados respecto a **Préstamos y Transferencias**.

---

## 1. Modelo Relacional del Módulo

```mermaid
erDiagram
    RESTAURACION_HISTORIAL ||--o{ RESTAURACION_NOTAS : "registra bitácora"
    BEE_USERS ||--o{ RESTAURACION_HISTORIAL : "registra / cierra"
    BEE_USERS ||--o{ RESTAURACION_NOTAS : "redacta"

    RESTAURACION_HISTORIAL {
        int id_restauracion PK
        varchar folio UK
        enum tipo_acervo
        int id_pieza
        varchar codigo_interno
        varchar titulo_pieza
        varchar ubicacion_fisica
        varchar estado_anterior
        varchar estado_posterior
        enum estatus
        datetime fecha_ingreso
        date fecha_estimada_fin
        datetime fecha_finalizacion
        varchar responsable_restauracion
        text motivo_ingreso
        varchar documento_pdf
        text observaciones_cierre
        int id_usuario_registro FK
        int id_usuario_cierre FK
    }

    RESTAURACION_NOTAS {
        int id_nota PK
        int id_restauracion FK
        enum tipo_nota
        text nota
        varchar documento_pdf
        int id_usuario FK
        varchar username
        timestamp created_at
    }
```

---

## 2. Tabla `restauracion_historial`

Almacena cada proceso o solicitud de restauración con un folio único correlativo (`RES-YYYY-XXXX`), preservando el historial completo de múltiples ingresos históricos de una misma pieza.

| Columna | Tipo SQL | Nulo | Clave / Default | Descripción Funcional |
| :--- | :--- | :---: | :--- | :--- |
| `id_restauracion` | `int` | NO | `PK`, `AUTO_INCREMENT` | Identificador único del proceso de restauración. |
| `folio` | `varchar(50)` | NO | `UNIQUE` | Folio institucional único (`RES-2026-0001`, etc.). |
| `tipo_acervo` | `enum('general','arqueologico','numismatica')` | NO | `MUL` | Fondo patrimonial al que pertenece la pieza. |
| `id_pieza` | `int` | NO | — | ID primario en `acervo_general`, `acervo_arqueologico` o `acervo_numismatica`. |
| `codigo_interno` | `varchar(255)` | SÍ | `NULL` | Snapshot del código interno de la pieza al momento del ingreso. |
| `titulo_pieza` | `varchar(255)` | SÍ | `NULL` | Snapshot del título o denominación de la pieza. |
| `ubicacion_fisica` | `varchar(255)` | SÍ | `NULL` | Sede o museo custodio al iniciar el proceso. |
| `estado_anterior` | `varchar(100)` | SÍ | `NULL` | Estado de conservación previo antes de pasar a `En Restauración`. |
| `estado_posterior` | `varchar(100)` | SÍ | `NULL` | Nuevo estado de conservación asignado al concluir la intervención. |
| `estatus` | `enum('pendiente_revision','en_restauracion','finalizada','cancelada')` | NO | `MUL`, `'pendiente_revision'` | Estado del ciclo de vida del expediente de restauración. |
| `fecha_ingreso` | `datetime` | NO | `MUL`, `CURRENT_TIMESTAMP` | Fecha y hora de ingreso o apertura del proceso. |
| `fecha_estimada_fin` | `date` | SÍ | `NULL` | Fecha estimada de conclusión (validada `>= fecha_ingreso`). |
| `fecha_finalizacion` | `datetime` | SÍ | `NULL` | Fecha y hora real en que se cerró la restauración. |
| `responsable_restauracion` | `varchar(255)` | SÍ | `NULL` | Especialista, taller o institución responsable de la intervención. |
| `motivo_ingreso` | `text` | SÍ | `NULL` | Diagnóstico inicial y justificación de la intervención. |
| `documento_pdf` | `varchar(255)` | SÍ | `NULL` | Ruta relativa del oficio / dictamen inicial en PDF (`documentos_restauracion/...`, obligatorio). |
| `observaciones_cierre` | `text` | SÍ | `NULL` | Resumen final de la intervención al concluir el proceso. |
| `id_usuario_registro` | `int` | SÍ | `NULL` | Usuario que inició la solicitud o proceso. |
| `id_usuario_cierre` | `int` | SÍ | `NULL` | Usuario que finalizó o canceló el proceso. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | Fecha de creación del registro. |
| `updated_at` | `timestamp` | SÍ | `ON UPDATE CURRENT_TIMESTAMP` | Última actualización del registro. |

---

## 3. Tabla `restauracion_notas`

Almacena la bitácora cronológica de observaciones, avances técnicos, diagnósticos, tratamientos aplicados y cierre (incluyendo el dictamen final obligatorio en PDF).

| Columna | Tipo SQL | Nulo | Clave / Default | Descripción Funcional |
| :--- | :--- | :---: | :--- | :--- |
| `id_nota` | `int` | NO | `PK`, `AUTO_INCREMENT` | Identificador único de la nota de bitácora. |
| `id_restauracion` | `int` | NO | `MUL` (`FK`) | Referencia al folio en `restauracion_historial`. |
| `tipo_nota` | `enum('observacion','avance','diagnostico','intervencion','cierre')` | NO | `'observacion'` | Clasificación de la entrada en bitácora. |
| `nota` | `text` | NO | — | Contenido detallado de la observación o intervención. |
| `documento_pdf` | `varchar(255)` | SÍ | `NULL` | Evidencia documental PDF adjunta (obligatoria en notas de tipo `cierre` por dictamen final). |
| `id_usuario` | `int` | SÍ | `NULL` | Usuario que registró la nota. |
| `username` | `varchar(150)` | SÍ | `NULL` | Nombre de usuario capturado como referencia histórica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | Marca temporal de registro en bitácora. |

---

## 4. Ciclo de Vida e Integridad Cruzada

```mermaid
stateDiagram-v2
    [*] --> pendiente_revision : Solicitud desde Restauración o edición de Acervo
    pendiente_revision --> en_restauracion : Aprobación en Revisión de Acervo
    pendiente_revision --> cancelada : Rechazo en Revisión o cancelación manual
    en_restauracion --> finalizada : Cierre con nuevo estado + dictamen final PDF
    en_restauracion --> cancelada : Cancelación (restituye estado_anterior)
    finalizada --> [*]
    cancelada --> [*]
```

### Reglas de Negocio Clave
1. **Autorización Obligatoria en Revisión de Acervo**: Toda solicitud creada desde **Restauración** nace en `pendiente_revision` y envía la pieza a **Revisión de Acervo**. Mientras está en `pendiente_revision`, no permite agregar notas ni finalizarse.
2. **Paso Obligatorio de Datos Iniciales (`requiereDatosIngreso`)**: Cuando una pieza pasa a `En Restauración` editándola directamente en el catálogo de **Acervo**, al aprobarse se crea el folio en `en_restauracion` exigiendo completar **Responsable / Taller**, **Fecha estimada de conclusión** y **Oficio / Dictamen inicial (PDF)** antes de registrar notas o finalizar.
3. **Dictamen Inicial y Dictamen Final Obligatorios en PDF**: Tanto el alta/completado inicial como la finalización exigen un archivo estrictamente `.pdf` validado por MIME y firma binaria `%PDF-`, almacenado en `assets/uploads/documentos_restauracion/`.
4. **Bloqueos Cruzados de Custodia**:
   - Una pieza con registro `pendiente_revision` o `en_restauracion` **no puede prestarse ni transferirse**.
   - Una pieza con préstamo `pendiente_aprobacion` o `activo` **no puede enviarse a restauración** hasta concluir su devolución.
5. **Trazabilidad Multi-Ingreso**: Si una pieza ingresa nuevamente a restauración en el futuro, la interfaz muestra el contador de ingresos previos y el historial de notas de folios anteriores agrupado por folio.

> [!TIP]
> Consulta la guía operativa paso a paso en [[09 - Gestión de Restauración de Acervo]] y los permisos granulares en [[03 - Sistema de Roles y Permisos (RBAC)]].
