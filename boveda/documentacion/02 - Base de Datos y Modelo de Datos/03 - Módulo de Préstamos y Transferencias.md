---
title: Módulo de Préstamos y Transferencias
type: database
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - prestamos
  - transferencias
  - movilidad
  - trazabilidad
  - dictamen
---

# 🚚 Módulo de Préstamos y Transferencias

El módulo de movilidad patrimonial fiscaliza la salida física temporal o el traslado definitivo de bienes culturales entre sedes de la Secretaría de Cultura y Turismo, dependencias gubernamentales externas o instituciones museísticas colaboradoras.

---

## 1. Esquema de la Tabla `prestamos_transferencias`

```sql
CREATE TABLE `prestamos_transferencias` (
  `id_movimiento` int NOT NULL AUTO_INCREMENT,
  `folio` varchar(50) NOT NULL UNIQUE,
  `lote_movimiento` varchar(60) DEFAULT NULL,
  `tipo_movimiento` enum('prestamo','transferencia') NOT NULL,
  `tipo_acervo` varchar(50) NOT NULL,
  `id_pieza` int NOT NULL,
  `codigo_interno_pieza` varchar(100) DEFAULT NULL,
  `titulo_pieza` varchar(255) DEFAULT NULL,
  `coleccion` varchar(255) DEFAULT NULL,
  `tipo_origen` varchar(100) NOT NULL,
  `lugar_origen` varchar(255) NOT NULL,
  `id_museo_origen` int DEFAULT NULL,
  `responsable_origen` varchar(255) DEFAULT NULL,
  `tipo_destino` varchar(100) NOT NULL,
  `lugar_destino` varchar(255) NOT NULL,
  `id_museo_destino` int DEFAULT NULL,
  `responsable_destino` varchar(255) DEFAULT NULL,
  `fecha_salida` date NOT NULL,
  `fecha_devolucion_estimada` date DEFAULT NULL,
  `fecha_devolucion_real` datetime DEFAULT NULL,
  `motivo` text NOT NULL,
  `no_oficio_autorizacion` varchar(150) DEFAULT NULL,
  `archivo_oficio` varchar(255) DEFAULT NULL,
  `archivo_oficio_ingreso` varchar(255) DEFAULT NULL,
  `no_oficio_devolucion` varchar(150) DEFAULT NULL,
  `archivo_oficio_devolucion` varchar(255) DEFAULT NULL,
  `archivo_oficio_devolucion_ingreso` varchar(255) DEFAULT NULL,
  `condiciones_entrega` text,
  `condiciones_devolucion` text,
  `lugar_devolucion` varchar(255) DEFAULT NULL,
  `observaciones` text,
  `estatus` enum('pendiente_aprobacion','activo','devuelto','completada','declinado','cancelado') NOT NULL DEFAULT 'pendiente_aprobacion',
  `id_usuario_registro` int NOT NULL,
  `id_usuario_devolucion` int DEFAULT NULL,
  `id_usuario_dictamen` int DEFAULT NULL,
  `fecha_dictamen` datetime DEFAULT NULL,
  `motivo_declinacion` text DEFAULT NULL,
  `observaciones_dictamen` text DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_movimiento`),
  KEY `idx_lote_movimiento` (`lote_movimiento`),
  KEY `idx_tipo_acervo_pieza` (`tipo_acervo`, `id_pieza`),
  KEY `idx_fecha_salida` (`fecha_salida`),
  KEY `idx_estatus` (`estatus`),
  KEY `idx_museo_destino` (`id_museo_destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

---

## 2. Tipos de Movimiento y Ciclo de Vida del Dictamen

```mermaid
stateDiagram-v2
    [*] --> PendienteAprobacion : Registrar Movimiento + Carga Obligatoria de Oficio

    state PendienteAprobacion {
        [*] --> EsperandoDictamen : La pieza física permanece en su sede de origen
    }

    PendienteAprobacion --> Activo : Aceptado por Museo Destino (Tipo: Préstamo)
    PendienteAprobacion --> Completada : Aceptado por Museo Destino (Tipo: Transferencia)
    PendienteAprobacion --> Declinado : Declinado por Museo Destino (Requiere Motivo)

    Activo --> Devuelto : Registrar Devolución Individual o por Lote (PDF Salida + Ingreso)
    Activo --> Cancelado : Cancelación (Exclusiva de Super Administrador)
    PendienteAprobacion --> Cancelado : Cancelar antes de dictamen (Roles autorizados)

    Declinado --> [*]
    Devuelto --> [*]
    Completada --> [*]
    Cancelado --> [*]
```

### 2.1. Estatus Inicial: `pendiente_aprobacion`
- Todo nuevo movimiento nace en este estatus.
- **Principio de inmovilidad provisional**: La ubicación física de la pieza en el catálogo no sufre alteración hasta que el administrador de la sede receptora (o el Super Administrador) autorice formalmente el movimiento.

### 2.2. Aceptación de Movimiento
- Solo puede ser efectuada por el usuario **Administrador asignado al museo receptor** (`id_museo_destino` / `bee_users.id_museo`) o por un **Super Administrador** (`id_role = 1`).
- **Préstamo temporal**: Cambia el estatus a `activo`. La ubicación física de la pieza se actualiza a formato dinámico: `En préstamo en: [Lugar Destino] (Folio: [Folio])`.
- **Transferencia definitiva**: Cambia el estatus a `completada`. La ubicación física pasa a ser de manera permanente el nuevo recinto.
- Se registra `id_usuario_dictamen`, `fecha_dictamen` y bitácora de auditoría.

### 2.3. Declinación de Movimiento (`declinado`)
- Permite a la sede receptora rechazar el movimiento si las condiciones de seguridad, climatización, embalaje o fundamentación legal no son idóneas.
- **Obligatoriedad del motivo**: Exige la captura detallada de `motivo_declinacion`.
- La pieza no sufre traslados y permanece íntegramente en su sede de origen.

### 2.4. Préstamos Múltiples, Documentación PDF y Devolución por Lote (`devuelto`)
- **Selección múltiple de piezas**: Un movimiento puede incluir **1 o más piezas simultáneamente**; cada pieza recibe su propio folio secuencial dentro de una sola transacción PDO y se agrupa bajo el mismo `lote_movimiento`.
- **Documentación obligatoria estrictamente PDF** (`.pdf`, MIME `application/pdf`, firma binaria `%PDF-`, máx. 20 MB):
  - **Préstamo**: exige **Formato de Salida (PDF)** (`archivo_oficio`) y **Formato de Ingreso (PDF)** (`archivo_oficio_ingreso`).
  - **Transferencia**: exige únicamente **Oficio de Transferencia (PDF)** (`archivo_oficio`), guardando `archivo_oficio_ingreso = NULL`.
  - **Devolución**: exige **Formato de Salida — Devolución (PDF)** (`archivo_oficio_devolucion`) y **Formato de Ingreso — Devolución (PDF)** (`archivo_oficio_devolucion_ingreso`), además de validar `fecha_devolucion_real >= fecha_salida` y las **Condiciones Físicas de Entrega**.
- **Devolución exclusiva por sede destino y por lote**:
  - Solo la sede de destino (o Super Administrador) puede registrar la devolución (`user_can_return_movement()`).
  - Si 2 o más piezas activas comparten el mismo `lote_movimiento` (o los mismos archivos de salida e ingreso), `PrestamosModel::getPrestamosMismoLoteActivos()` las agrupa para devolverlas de forma conjunta en una sola transacción aplicando los nuevos formatos PDF de devolución.
- **Cancelación restringida**:
  - Solicitudes en `pendiente_aprobacion`: cancelables por roles con `cancelar_prestamo_transferencia`.
  - Préstamos ya aceptados (`activo`): cancelables **únicamente por un Super Administrador** (`PrestamosModel::usuarioPuedeCancelarMovimiento()`).

---

## 3. Generación del Folio Institucional

El folio sigue una estructura única institucional autogenerada:
- Préstamos: `PRE-YYYY-XXXX` (ej. `PRE-2026-0001`)
- Transferencias: `TRA-YYYY-XXXX` (ej. `TRA-2026-0001`)

---

## 4. Actualización Automática de Colección en la Ficha Técnica de la Pieza

Cuando se registra o acepta un movimiento (préstamo o transferencia) y se selecciona una colección del combo box:
- El sistema ejecuta `PrestamosModel::actualizarColeccionPieza($tipoAcervo, $idPieza, $coleccion)`.
- Se actualiza directamente la columna `coleccion` en la tabla física de la pieza (`acervo_general`, `acervo_arqueologico` o `acervo_numismatica`).
- Como resultado, la pieza queda clasificada bajo su nueva colección en la base de datos y en todas las consultas futuras del acervo cultural.

---

## 5. Métodos de Agregación y Exploración de Colecciones y Piezas

Para alimentar el nuevo apartado de exploración de colecciones dentro del módulo de Préstamos y Transferencias, el modelo `PrestamosModel` implementa:

1. `PrestamosModel::getResumenColeccionesConPiezas()`:
   - Ejecuta una consulta agregada (`UNION ALL` consolidado con `GROUP BY col_nombre`) sobre las tablas `acervo_general`, `acervo_arqueologico` y `acervo_numismatica`.
   - Mapea de forma dinámica y semántica las etiquetas textuales a las colecciones oficiales del catálogo en base de datos (`colecciones`).
   - Devuelve las métricas consolidadas (`total_piezas`, `total_general`, `total_arqueologico`, `total_numismatica`, `total_colecciones`) y las colecciones organizadas por secciones: `Colecciones`, `Historia Natural` y `Otras Colecciones`.

2. `PrestamosModel::getCondicionesColeccionSql($coleccion)`:
   - Provee las condiciones SQL personalizadas por catálogo para resolver con fidelidad las piezas asociadas a cada colección (considerando coincidencias exactas, prefijos cronológicos como `Siglo XX`, `s. XX`, disciplinas de historia natural, etc.).

3. `PrestamosModel::getPiezasPorColeccion($coleccion, $tipoAcervo, $search, $page, $perPage)`:
   - Construye la consulta unificada con paginación (`LIMIT`/`OFFSET`), filtrado por catálogo específico y búsqueda en tiempo real por código interno, número de inventario, título o ubicación física. Cuando `$coleccion` es `'__todas__'` o vacío, permite **búsqueda global en todo el acervo** sin requerir colección previa.
   - Enriquecimiento automático de cada registro con su URL de fotografía (`fotografia_url`), origen institucional resuelto (`origen_detectado`) y estado de bloqueo simultáneo (`movimiento_activo`) mediante `getMovimientosEnCursoMapa()`.

4. **Control de Exclusividad y Bloqueo Cruzado con Restauración (`getMovimientoEnCursoPieza`, `getRestauracionEnCursoPieza`)**:
   - Verifica antes de crear o aceptar un traslado que la pieza no tenga un movimiento vigente (`pendiente_aprobacion` o `activo`) ni se encuentre en proceso de restauración (`pendiente_revision` o `en_restauracion`), bloqueando conflictos con HTTP `409 Conflict`.
