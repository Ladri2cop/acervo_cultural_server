---
title: Diagrama Entidad-Relación (ERD)
type: database
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - base-de-datos
  - erd
  - sql
  - esquema
---

# 🗄️ Diagrama Entidad-Relación (ERD)

Este documento presenta el modelo conceptual y relacional de la base de datos `db_framework`, detallando las entidades principales, llaves primarias, foráneas, índices y la cardinalidad de sus interacciones.

---

## 1. Diagrama Global de Entidades

```mermaid
erDiagram
    BEE_ROLES ||--o{ BEE_USERS : "posee"
    BEE_ROLES ||--o{ BEE_ROLES_PERMISOS : "agrupa"
    BEE_PERMISOS ||--o{ BEE_ROLES_PERMISOS : "concede"
    
    BEE_USERS ||--o{ ACERVO_GENERAL : "registra / revisa"
    BEE_USERS ||--o{ ACERVO_ARQUEOLOGICO : "registra / revisa"
    BEE_USERS ||--o{ ACERVO_NUMISMATICA : "registra / revisa"
    BEE_USERS ||--o{ PRESTAMOS_TRANSFERENCIAS : "crea / recibe"
    BEE_USERS ||--o{ RESTAURACION_HISTORIAL : "solicita / cierra"
    RESTAURACION_HISTORIAL ||--o{ RESTAURACION_NOTAS : "registra bitácora"
    BEE_USERS ||--o{ AUDITORIA : "dispara evento"

    MUSEOS ||--o{ ACERVO_GENERAL : "alberga fisicamente"
    MUSEOS ||--o{ ACERVO_ARQUEOLOGICO : "alberga fisicamente"
    MUSEOS ||--o{ ACERVO_NUMISMATICA : "alberga fisicamente"

    BEE_ROLES {
        int id PK
        varchar nombre
        varchar slug
        datetime creado
        int created_by FK
        int id_museo FK
    }

    BEE_PERMISOS {
        int id PK
        varchar nombre
        varchar slug
        varchar descripcion
        datetime creado
    }

    BEE_ROLES_PERMISOS {
        int id PK
        int id_role FK
        int id_permiso FK
    }

    BEE_USERS {
        int id PK
        int id_role FK
        int id_museo FK
        varchar auth_token
        varchar username
        varchar password
        varchar email
        datetime created_at
        int created_by FK
    }

    MUSEOS {
        int id_museo PK
        varchar nombre_museo
        text ubicacion
        varchar telefono
        varchar responsable_museo
        tinyint status
    }

    ACERVO_GENERAL {
        int id_acervo_general PK
        varchar codigo_interno
        varchar no_inventario
        text nombre_titulo_pieza
        varchar cm "Bidimensional (cm)"
        varchar medidas "Tridimensional (medidas)"
        varchar autor
        varchar anio
        varchar epoca
        varchar tecnica
        varchar material
        varchar ubicacion_fisica
        varchar ubicacion_topografica
        varchar estado_conservacion
        enum estatus_revision "aprobado, pendiente, cambios_solicitados, rechazado"
        tinyint es_sicopa "0=Control Interno, 1=SICOPA"
        varchar documento_respaldo "PDF respaldo"
        text observacion_revision
        text campos_cambios_solicitados "JSON campos marcados"
        longtext datos_anteriores_edicion "Snapshot JSON"
        int id_usuario_revisor FK
        int id_usuario_creador FK
    }

    ACERVO_ARQUEOLOGICO {
        int id_acervo_arq PK
        varchar codigo_interno
        varchar no_inventario_scyt
        varchar no_registro_inah
        varchar nombre_titulo_pieza
        varchar epoca
        varchar procedencia
        varchar material
        varchar medidas
        varchar tecnica_manufactura
        varchar ubicacion_fisica
        varchar ubicacion_topografica
        enum estatus_revision
        int id_usuario_creador FK
        int id_usuario_revisor FK
    }

    ACERVO_NUMISMATICA {
        int id_acervo_numismatica PK
        varchar codigo_interno
        varchar no_inventario
        varchar tipo_obra
        varchar ensayador
        varchar denominacion
        varchar tecnica
        varchar material
        varchar fecha_epoca
        varchar cm "Bidimensional"
        varchar medidas "Tridimensional"
        varchar dimensiones
        varchar coleccion
        varchar ubicacion_fisica
        varchar ubicacion_topografica
        text descripcion_cara_a
        text descripcion_cara_b
        enum estatus_revision
        int id_usuario_creador FK
        int id_usuario_revisor FK
    }

    PRESTAMOS_TRANSFERENCIAS {
        int id_movimiento PK
        varchar folio UK "PRE-YYYY-XXXX / TRA-YYYY-XXXX"
        varchar lote_movimiento "Lote de préstamo múltiple"
        enum tipo_movimiento "prestamo, transferencia"
        varchar tipo_acervo
        int id_pieza
        varchar codigo_interno_pieza
        varchar titulo_pieza
        varchar coleccion
        varchar tipo_origen
        varchar lugar_origen
        int id_museo_origen FK
        varchar tipo_destino
        varchar lugar_destino
        int id_museo_destino FK
        date fecha_salida
        date fecha_devolucion_estimada
        datetime fecha_devolucion_real
        varchar archivo_oficio "PDF Salida / Oficio Transferencia"
        varchar archivo_oficio_ingreso "PDF Ingreso (Préstamo)"
        varchar archivo_oficio_devolucion "PDF Salida Devolución"
        varchar archivo_oficio_devolucion_ingreso "PDF Ingreso Devolución"
        enum estatus "pendiente_aprobacion, activo, devuelto, completada, declinado, cancelado"
        int id_usuario_registro FK
        int id_usuario_dictamen FK
        int id_usuario_devolucion FK
    }

    RESTAURACION_HISTORIAL {
        int id_restauracion PK
        varchar folio UK "RES-YYYY-XXXX"
        enum tipo_acervo "general, arqueologico, numismatica"
        int id_pieza
        varchar estado_anterior
        varchar estado_posterior
        enum estatus "pendiente_revision, en_restauracion, finalizada, cancelada"
        datetime fecha_ingreso
        date fecha_estimada_fin
        datetime fecha_finalizacion
        varchar responsable_restauracion
        varchar documento_pdf "PDF Dictamen Inicial"
        int id_usuario_registro FK
        int id_usuario_cierre FK
    }

    RESTAURACION_NOTAS {
        int id_nota PK
        int id_restauracion FK
        enum tipo_nota "observacion, avance, diagnostico, intervencion, cierre"
        text nota
        varchar documento_pdf "PDF Evidencia / Dictamen Final"
        int id_usuario FK
        timestamp created_at
    }

    AUDITORIA {
        int id_auditoria PK
        int id_usuario FK
        varchar username
        varchar nombre_tabla
        int id_pieza
        varchar tipo_accion
        timestamp fecha_accion
        longtext datos_antes
        longtext datos_despues
        varchar ip_address
        varchar mac_address
    }
```

---

## 2. Relaciones Fundamentales y Restricciones de Integridad

### 2.1. Seguridad y Acceso (RBAC)
- **`bee_roles` $\rightarrow$ `bee_users`**: Relación 1 a N. Cada usuario tiene asignado exactamente un rol funcional (`id_role`), el cual determina su conjunto de permisos.
- **`bee_roles` $\leftrightarrow$ `bee_permisos`**: Relación N a M resuelta a través de la tabla intermedia `bee_roles_permisos`. Permite granularidad total en las operaciones autorizadas.

### 2.2. Custodia del Acervo y Trazabilidad Institucional
- Cada tabla de acervo (`acervo_general`, `acervo_arqueologico`, `acervo_numismatica`) contiene dos llaves foráneas lógicas hacia `bee_users`:
  - `id_usuario_creador`: Identifica al capturista responsable del registro inicial.
  - `id_usuario_revisor`: Identifica al revisor o administrador que autorizó, solicitó cambios o rechazó la pieza.

### 2.3. Trazabilidad de Movilidad y Restauración
- `prestamos_transferencias` utiliza polimorfismo estructurado (`tipo_acervo`, `id_pieza`) con folios únicos (`PRE-YYYY-XXXX` / `TRA-YYYY-XXXX`), agrupación por lote (`lote_movimiento`) y soporte para PDFs de salida/ingreso en préstamo y devolución (o PDF único de oficio en transferencia).
- `restauracion_historial` y `restauracion_notas` registran mediante folios `RES-YYYY-XXXX` el ciclo de restauración vinculado con **Revisión de Acervo** y con bloqueos cruzados de custodia frente a préstamos/transferencias (ver [[06 - Módulo de Restauración de Acervo]]).

### 2.4. Integridad Forense (Auditoría)
- La tabla `auditoria` no tiene llaves foráneas restrictivas de tipo `CASCADE` o `RESTRICT` para evitar bloqueos transaccionales o fallos si un usuario fuera suspendido; captura instantáneas de datos en campos de texto enriquecido (`longtext`) serializados en formato JSON.

---

## 3. Notas Relacionadas
- Estructura detallada de piezas: [[02 - Tablas de Acervo (General, Arqueológico, Numismático)]]
- Detalle del ciclo de préstamos: [[03 - Módulo de Préstamos y Transferencias]]
- Mecanismo de auditoría: [[04 - Sistema de Auditoría y Trazabilidad]]
- Tablas maestras y catálogos: [[05 - Catálogos y Tablas Auxiliares]]

