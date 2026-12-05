---
title: Diccionario de Datos Completo
type: reference
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - diccionario-datos
  - base-de-datos
  - sql
  - referencia
---

# 📖 Diccionario de Datos Completo

Este documento compila el catálogo técnico exhaustivo de tablas, columnas, tipos de datos, llaves primarias y restricciones que componen la base de datos `db_framework` del Sistema de Gestión de Acervo Cultural.

---

## 1. Tabla `acervo_general`
Almacena el inventario de artes plásticas, visuales y bienes artísticos muebles.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_acervo_general` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario de la pieza. |
| `id_modulo` | `int` | NO | `5` | MUL | Código de módulo (`5` = Acervo General). |
| `codigo_interno` | `varchar(255)` | SÍ | `NULL` | | Clave única institucional de la pieza. |
| `no_inventario` | `varchar(255)` | SÍ | `NULL` | | Número oficial de inventario de bienes muebles. |
| `nombre_titulo_pieza`| `text` | SÍ | `NULL` | | Título oficial de la obra o nombre descriptivo. |
| `cm` | `varchar(255)` | SÍ | `NULL` | | Dimensiones bidimensionales (Alto $\times$ Ancho cm). |
| `medidas` | `varchar(1000)`| SÍ | `NULL` | | Medidas tridimensionales (Alto, Ancho, Profundidad, Peso). |
| `materia` | `varchar(255)` | SÍ | `NULL` | | *(En desuso)* Reemplazado por campo `material`. |
| `fotografia` | `varchar(255)` | SÍ | `NULL` | | Ruta de almacenamiento de la imagen en servidor. |
| `documento_respaldo` | `varchar(255)` | SÍ | `NULL` | | Ruta relativa del documento de respaldo en PDF (`documentos_acervo/...`). |
| `es_sicopa` | `tinyint(1)` | NO | `0` | | Control patrimonial: `0` = Control Interno, `1` = SICOPA. |
| `autor` | `varchar(255)` | SÍ | `NULL` | | Autor, pintor, escultor o taller asignado. |
| `anio` | `varchar(50)` | SÍ | `NULL` | | Año de manufactura o siglo estimado. |
| `epoca` | `varchar(255)` | SÍ | `NULL` | | Periodo histórico o corriente estilística. |
| `tecnica` | `varchar(255)` | SÍ | `NULL` | | Técnica empleada (Óleo, temple, grabado, fundición). |
| `material` | `varchar(255)` | SÍ | `NULL` | | Soporte y materias primas constitutivas. |
| `origen` | `varchar(255)` | SÍ | `NULL` | | País, estado o región de origen. |
| `lote` | `varchar(255)` | SÍ | `NULL` | | Identificador de lote de adquisición masiva. |
| `peso` | `varchar(255)` | SÍ | `NULL` | | Peso físico en gramos o kilogramos. |
| `coleccion` | `varchar(255)` | SÍ | `NULL` | | *(En desuso)* Colección específica. |
| `tipo` | `varchar(255)` | SÍ | `NULL` | | Tipología formal de la obra. |
| `ubicacion_fisica` | `varchar(255)` | SÍ | `NULL` | | Museo institucional o sede externa donde reside. |
| `ubicacion_topografica`| `varchar(255)`| SÍ | `NULL` | | Ubicación micro (Sala, Vitrina, Bóveda, Estante). |
| `estado_conservacion` | `varchar(255)` | SÍ | `NULL` | | Estado: Excelente, Bueno, Regular, Malo, En Restauración. |
| `observaciones` | `text` | SÍ | `NULL` | | Notas de revisión, marcas, sellos y particularidades. |
| `descripcion` | `text` | SÍ | `NULL` | | Análisis formal e iconográfico de la pieza. |
| `status` | `tinyint(1)` | SÍ | `1` | | Estatus lógico: `1` Activa, `0` Eliminada/Baja. |
| `estatus_revision` | `enum(...)` | NO | `'aprobado'` | | `'aprobado'`, `'pendiente'`, `'cambios_solicitados'`, `'rechazado'`. |
| `observacion_revision` | `text` | SÍ | `NULL` | | Retroalimentación del revisor si solicitó cambios o rechazó. |
| `campos_cambios_solicitados` | `text` | SÍ | `NULL` | | JSON con los campos marcados para corrección y sus notas. |
| `id_usuario_revisor` | `int` | SÍ | `NULL` | | ID del usuario administrador que evaluó la pieza. |
| `fecha_revision` | `datetime` | SÍ | `NULL` | | Fecha y hora en que se dictaminó la revisión. |
| `id_usuario_creador` | `int` | SÍ | `NULL` | | ID del usuario capturista que dio de alta la pieza. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha y hora de creación del registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Marca de última actualización (`ON UPDATE CURRENT_TIMESTAMP`). |
| `datos_anteriores_edicion`| `longtext` | SÍ | `NULL` | | Snapshot JSON previo a la solicitud de cambios. |

---

## 2. Tabla `acervo_arqueologico`
Inventario de bienes culturales de carácter mesoamericano e histórico registrado ante INAH.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_acervo_arq` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario de la pieza arqueológica. |
| `id_modulo` | `int` | NO | `3` | MUL | Código de módulo (`3` = Arqueológico). |
| `codigo_interno` | `varchar(255)` | SÍ | `NULL` | | Clave de control institucional. |
| `no_inventario_scyt`| `varchar(255)` | SÍ | `NULL` | | Folio de inventario Secretaría de Cultura y Turismo. |
| `no_registro_inah` | `varchar(255)` | SÍ | `NULL` | | Número de registro oficial ante el INAH. |
| `otros` | `varchar(255)` | SÍ | `NULL` | | Registros o claves accesorias. |
| `nombre_titulo_pieza`| `varchar(255)`| SÍ | `NULL` | | Nombre o tipología (ej. Cajete trípode policromado). |
| `fotografia` | `varchar(255)` | SÍ | `NULL` | | Nombre de archivo de imagen en `/assets/uploads/`. |
| `documento_respaldo` | `varchar(255)` | SÍ | `NULL` | | Ruta relativa del documento de respaldo en PDF (`documentos_acervo/...`). |
| `es_sicopa` | `tinyint(1)` | NO | `0` | | Control patrimonial: `0` = Control Interno, `1` = SICOPA. |
| `numero_pieza_por_lote`| `varchar(255)`| SÍ | `NULL` | | Consecutivo de pieza si pertenece a ofrenda. |
| `epoca` | `varchar(255)` | SÍ | `NULL` | | Horizonte cultural (Preclásico, Clásico, Posclásico). |
| `procedencia` | `varchar(255)` | SÍ | `NULL` | | Sitio arqueológico, municipio o yacimiento de origen. |
| `material` | `varchar(255)` | SÍ | `NULL` | | Arcilla, obsidiana, basalto, jadeíta, concha, hueso. |
| `medidas` | `varchar(255)` | SÍ | `NULL` | | Dimensiones físicas y peso. |
| `forma` | `varchar(255)` | SÍ | `NULL` | | Forma estructural o morfológica de la vasija/objeto. |
| `tecnica_manufactura`| `varchar(255)` | SÍ | `NULL` | | Modelado, vaciado, molde, lasqueado, pulido. |
| `tecnica_decorativa`| `varchar(255)` | SÍ | `NULL` | | Incisión, pastillaje, pintura al fresco, esgrafiado. |
| `coleccion` | `varchar(255)` | SÍ | `NULL` | | *(Retirado de formularios de captura/edición/ver; preservado para historial y sincronización desde Préstamos).* |
| `obtencion` | `varchar(255)` | SÍ | `NULL` | | Excavación arqueológica, donación, aseguramiento. |
| `ubicacion_fisica` | `varchar(255)` | SÍ | `NULL` | | Museo donde se resguarda físicamente. |
| `ubicacion_topografica`| `varchar(255)`| SÍ | `NULL` | | Vitrina, estante, sala o bóveda. |
| `estado_conservacion` | `varchar(255)` | SÍ | `NULL` | | Estado: Excelente, Bueno, Regular, Malo, En Restauración. |
| `observaciones` | `varchar(255)` | SÍ | `NULL` | | Notas adicionales del arqueólogo/revisor. |
| `descripcion` | `varchar(500)` | SÍ | `NULL` | | Descripción contextual e iconográfica. |
| `representacion` | `varchar(255)` | SÍ | `NULL` | | Figura zoomorfa, antropomorfa, fitomorfa, geométrica. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activa, `0` Baja lógica. |
| `estatus_revision` | `enum(...)` | NO | `'aprobado'` | | `'aprobado'`, `'pendiente'`, `'cambios_solicitados'`, `'rechazado'`. |
| `observacion_revision` | `text` | SÍ | `NULL` | | Observaciones del revisor. |
| `id_usuario_revisor` | `int` | SÍ | `NULL` | | ID del usuario que dictaminó la revisión. |
| `fecha_revision` | `datetime` | SÍ | `NULL` | | Fecha y hora de revisión. |
| `id_usuario_creador` | `int` | SÍ | `NULL` | | ID del capturista. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de alta. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de actualización. |
| `datos_anteriores_edicion`| `longtext` | SÍ | `NULL` | | Snapshot JSON previo a edición solicitada. |

---

## 3. Tabla `acervo_numismatica`
Inventario de monedas coloniales, conmemorativas, fichas y medallas.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_acervo_numismatica`| `int` | NO | *Auto Inc* | **PRI** | Identificador primario de la pieza numismática. |
| `id_modulo` | `int` | NO | `4` | MUL | Código de módulo (`4` = Numismática). |
| `codigo_interno` | `varchar(255)` | SÍ | `NULL` | | Clave de control institucional. |
| `no_inventario` | `varchar(255)` | SÍ | `NULL` | | Folio oficial de inventario de bienes muebles. |
| `fotografia` | `varchar(255)` | SÍ | `NULL` | | Nombre de archivo de fotografía en `/assets/uploads/`. |
| `documento_respaldo` | `varchar(255)` | SÍ | `NULL` | | Ruta relativa del documento de respaldo en PDF (`documentos_acervo/...`). |
| `es_sicopa` | `tinyint(1)` | NO | `0` | | Control patrimonial: `0` = Control Interno, `1` = SICOPA. |
| `tipo_obra` | `varchar(255)` | SÍ | `NULL` | | Moneda, medalla conmemorativa, ficha, billete. |
| `ensayador` | `varchar(50)` | SÍ | `NULL` | | Siglas o nombre del ensayador oficial de la ceca. |
| `denominacion` | `varchar(255)` | SÍ | `NULL` | | Valor nominal histórico (ej. 8 Reales, 1 Escudo, 1 Peso). |
| `tecnica` | `varchar(255)` | SÍ | `NULL` | | Técnica de manufactura (*Acuñación y Metalurgia* / *Impresión y Papel*), sincronizada dinámicamente con `material`. |
| `material` | `varchar(255)` | SÍ | `NULL` | | Oro, plata, cobre, vellón, bronce, papel moneda. |
| `fecha_epoca` | `varchar(255)` | SÍ | `NULL` | | Año de acuñación o periodo virreinal/republicano. |
| `cm` | `varchar(255)` | SÍ | `NULL` | | Dimensiones bidimensionales (billetes, documentos fiduciarios). |
| `medidas` | `varchar(1000)` | SÍ | `NULL` | | Medidas tridimensionales (diámetro, grosor, peso). |
| `dimensiones` | `varchar(255)` | SÍ | `NULL` | | Campo histórico sincronizado con la dimensión activa. |
| `coleccion` | `varchar(255)` | SÍ | `NULL` | | Colección asignada (sincronizable desde Préstamos y Transferencias). |
| `ubicacion_fisica` | `varchar(255)` | SÍ | `NULL` | | Museo o sede custodio. |
| `ubicacion_topografica`| `varchar(255)`| SÍ | `NULL` | | Vitrina, caja numismática, gaveta, nivel. |
| `estado_conservacion` | `varchar(255)` | SÍ | `NULL` | | Estado: Excelente, Bueno, Regular, Malo, En Restauración. |
| `observaciones` | `varchar(255)` | SÍ | `NULL` | | Pátina, desgaste, marcas de ceca, variantes. |
| `descripcion_cara_a` | `varchar(255)` | SÍ | `NULL` | | **Anverso**: Escudo real, busto, leyenda circundante. |
| `descripcion_cara_b` | `varchar(255)` | SÍ | `NULL` | | **Reverso**: Columnas, cruz, águila sobre nopal, valor. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activa, `0` Baja lógica. |
| `estatus_revision` | `enum(...)` | NO | `'aprobado'` | | `'aprobado'`, `'pendiente'`, `'cambios_solicitados'`, `'rechazado'`. |
| `observacion_revision` | `text` | SÍ | `NULL` | | Observaciones del revisor. |
| `id_usuario_revisor` | `int` | SÍ | `NULL` | | ID del usuario revisor. |
| `fecha_revision` | `datetime` | SÍ | `NULL` | | Fecha de dictamen de revisión. |
| `id_usuario_creador` | `int` | SÍ | `NULL` | | ID del usuario capturista. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de modificación. |
| `datos_anteriores_edicion`| `longtext` | SÍ | `NULL` | | Snapshot JSON anterior a cambios. |

---

## 4. Tabla `prestamos_transferencias`
Registro jurídico y de movilidad física de obras del patrimonio.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_movimiento` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario del movimiento. |
| `folio` | `varchar(50)` | NO | *(Ninguno)* | **UNI** | Folio único institucional (`PRE-YYYY-XXXX` o `TRA-YYYY-XXXX`). |
| `lote_movimiento` | `varchar(60)` | SÍ | `NULL` | MUL | Identificador compartido entre piezas registradas en un mismo movimiento múltiple (`LOTE-YYYYMMDDHHMMSS-XXXXXX`). |
| `tipo_movimiento` | `enum(...)` | NO | *(Ninguno)* | | `'prestamo'`, `'transferencia'`. |
| `tipo_acervo` | `varchar(50)` | NO | *(Ninguno)* | MUL | Discriminador: `'general'`, `'arqueologico'`, `'numismatica'`. |
| `id_pieza` | `int` | NO | *(Ninguno)* | MUL | ID de la pieza en su respectiva tabla de acervo. |
| `codigo_interno_pieza`| `varchar(100)`| SÍ | `NULL` | | Código patrimonial al momento del movimiento. |
| `titulo_pieza` | `varchar(255)` | SÍ | `NULL` | | Título o denominación de la pieza al momento del movimiento. |
| `coleccion` | `varchar(255)` | SÍ | `NULL` | | Colección patrimonial asignada (sincronizada con la ficha de la pieza). |
| `tipo_origen` | `varchar(100)` | NO | *(Ninguno)* | | `'institucional'`, `'externo'`. |
| `lugar_origen` | `varchar(255)` | NO | *(Ninguno)* | | Recinto o museo emisor. |
| `id_museo_origen` | `int` | SÍ | `NULL` | | ID del museo emisor (si aplica). |
| `responsable_origen`| `varchar(255)` | SÍ | `NULL` | | Funcionario que entrega la custodia. |
| `tipo_destino` | `varchar(100)` | NO | *(Ninguno)* | | `'institucional'`, `'externo'`. |
| `lugar_destino` | `varchar(255)` | NO | *(Ninguno)* | | Recinto, museo o sede receptora. |
| `id_museo_destino` | `int` | SÍ | `NULL` | MUL | ID del museo receptor facultado para dictaminar. |
| `responsable_destino`| `varchar(255)` | SÍ | `NULL` | | Funcionario que asume la custodia receptora. |
| `fecha_salida` | `date` | NO | *(Ninguno)* | MUL | Fecha oficial en que la pieza abandona el recinto. |
| `fecha_devolucion_estimada`| `date` | SÍ | `NULL` | | Fecha programada de retorno (en préstamos temporales). |
| `fecha_devolucion_real`| `datetime` | SÍ | `NULL` | | Fecha y hora en que se consuma el retorno físico. |
| `motivo` | `text` | NO | *(Ninguno)* | | Causa de la movilidad (Exposición, restauración, etc.). |
| `no_oficio_autorizacion`| `varchar(150)`| SÍ | `NULL` | | Número de oficio de autorización de la Secretaría. |
| `archivo_oficio` | `varchar(255)` | SÍ | `NULL` | | PDF de **Formato de Salida** (préstamo) u **Oficio de Transferencia** (transferencia) en `assets/uploads/oficios_movimientos/`. |
| `archivo_oficio_ingreso` | `varchar(255)` | SÍ | `NULL` | | PDF de **Formato de Ingreso** (obligatorio en préstamo; `NULL` en transferencia). |
| `no_oficio_devolucion` | `varchar(150)` | SÍ | `NULL` | | Número de oficio de devolución (opcional). |
| `archivo_oficio_devolucion` | `varchar(255)` | SÍ | `NULL` | | PDF de **Formato de Salida — Devolución** (obligatorio al devolver). |
| `archivo_oficio_devolucion_ingreso` | `varchar(255)` | SÍ | `NULL` | | PDF de **Formato de Ingreso — Devolución** (obligatorio al devolver). |
| `condiciones_entrega`| `text` | SÍ | `NULL` | | Dictamen de estado físico de la obra al salir. |
| `condiciones_devolucion`| `text` | SÍ | `NULL` | | Dictamen de estado físico de la obra al reingresar. |
| `lugar_devolucion` | `varchar(255)` | SÍ | `NULL` | | Sede de reincorporación fija (bloqueada al origen de la pieza). |
| `observaciones` | `text` | SÍ | `NULL` | | Notas adicionales o justificación de cancelación. |
| `estatus` | `enum(...)` | NO | `'pendiente_aprobacion'` | MUL | `'pendiente_aprobacion'`, `'activo'`, `'devuelto'`, `'completada'`, `'declinado'`, `'cancelado'`. |
| `id_usuario_registro`| `int` | NO | *(Ninguno)* | | ID del usuario que dio de alta el movimiento. |
| `id_usuario_devolucion`| `int` | SÍ | `NULL` | | ID del usuario que registró la devolución física. |
| `id_usuario_dictamen` | `int` | SÍ | `NULL` | | ID del administrador receptor o Super Admin que aceptó o declinó. |
| `fecha_dictamen` | `datetime` | SÍ | `NULL` | | Fecha y hora del dictamen de aceptación o rechazo. |
| `motivo_declinacion` | `text` | SÍ | `NULL` | | Justificación obligatoria cuando el estatus pasa a `'declinado'`. |
| `observaciones_dictamen` | `text` | SÍ | `NULL` | | Observaciones registradas durante la recepción. |
| `created_at` | `timestamp` | SÍ | `CURRENT_TIMESTAMP` | | Fecha de creación del registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Marca de última actualización. |

---

## 4.1. Tablas de Restauración (`restauracion_historial` y `restauracion_notas`)

### `restauracion_historial`
| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_restauracion` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario del expediente de restauración. |
| `folio` | `varchar(50)` | NO | *(Ninguno)* | **UNI** | Folio institucional correlativo (`RES-YYYY-XXXX`). |
| `tipo_acervo` | `enum(...)` | NO | *(Ninguno)* | MUL | `'general'`, `'arqueologico'`, `'numismatica'`. |
| `id_pieza` | `int` | NO | *(Ninguno)* | | ID primario de la pieza en su catálogo correspondiente. |
| `codigo_interno` | `varchar(255)` | SÍ | `NULL` | | Snapshot del código interno al ingresar a restauración. |
| `titulo_pieza` | `varchar(255)` | SÍ | `NULL` | | Snapshot del título o denominación de la pieza. |
| `ubicacion_fisica` | `varchar(255)` | SÍ | `NULL` | | Sede o museo custodio. |
| `estado_anterior` | `varchar(100)` | SÍ | `NULL` | | Estado de conservación previo antes de `En Restauración`. |
| `estado_posterior` | `varchar(100)` | SÍ | `NULL` | | Estado de conservación final asignado al concluir. |
| `estatus` | `enum(...)` | NO | `'pendiente_revision'` | MUL | `'pendiente_revision'`, `'en_restauracion'`, `'finalizada'`, `'cancelada'`. |
| `fecha_ingreso` | `datetime` | NO | `CURRENT_TIMESTAMP` | MUL | Fecha y hora de ingreso a restauración. |
| `fecha_estimada_fin` | `date` | SÍ | `NULL` | | Fecha estimada de conclusión (`>= fecha_ingreso`). |
| `fecha_finalizacion` | `datetime` | SÍ | `NULL` | | Fecha y hora de cierre definitivo. |
| `responsable_restauracion` | `varchar(255)` | SÍ | `NULL` | | Especialista o taller responsable. |
| `motivo_ingreso` | `text` | SÍ | `NULL` | | Diagnóstico inicial / motivo de intervención. |
| `documento_pdf` | `varchar(255)` | SÍ | `NULL` | | Ruta relativa del oficio / dictamen inicial en PDF (`documentos_restauracion/...`). |
| `observaciones_cierre` | `text` | SÍ | `NULL` | | Notas finales al concluir o cancelar. |
| `id_usuario_registro` | `int` | SÍ | `NULL` | | Usuario que registró el proceso. |
| `id_usuario_cierre` | `int` | SÍ | `NULL` | | Usuario que finalizó o canceló el proceso. |

### `restauracion_notas`
| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_nota` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario de la nota de bitácora. |
| `id_restauracion` | `int` | NO | *(Ninguno)* | MUL | Llave foránea hacia `restauracion_historial.id_restauracion`. |
| `tipo_nota` | `enum(...)` | NO | `'observacion'` | | `'observacion'`, `'avance'`, `'diagnostico'`, `'intervencion'`, `'cierre'`. |
| `nota` | `text` | NO | *(Ninguno)* | | Contenido técnico de la nota u observación. |
| `documento_pdf` | `varchar(255)` | SÍ | `NULL` | | Evidencia documental PDF (obligatoria en tipo `cierre` como dictamen final). |
| `id_usuario` | `int` | SÍ | `NULL` | | ID del usuario que redactó la nota. |
| `username` | `varchar(150)` | SÍ | `NULL` | | Nombre de usuario capturado como respaldo histórico. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Marca temporal de registro. |

---

## 5. Tabla `auditoria`
Bitácora forense e inmutable de eventos en la plataforma.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_auditoria` | `int` | NO | *Auto Inc* | **PRI** | Identificador primario de la entrada forense. |
| `id_usuario` | `int` | SÍ | `NULL` | MUL | ID del usuario que realizó la acción. |
| `username` | `varchar(255)` | SÍ | `NULL` | | Nombre de usuario al momento del evento. |
| `id_modulo` | `int` | SÍ | `NULL` | MUL | Identificador de módulo. |
| `nombre_tabla` | `varchar(100)` | NO | *(Ninguno)* | | Nombre de la tabla modificada. |
| `id_pieza` | `int` | SÍ | `NULL` | | ID del registro afectado. |
| `tipo_accion` | `varchar(50)` | NO | *(Ninguno)* | | Acción ejecutada (INSERT, UPDATE, DELETE, REVISION, etc.). |
| `fecha_accion` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Marca temporal con precisión de segundos. |
| `observaciones` | `text` | SÍ | `NULL` | | Notas adicionales del evento o motivo de cambio. |
| `datos_antes` | `longtext` | SÍ | `NULL` | | Snapshot JSON de los valores antes de la operación. |
| `datos_despues` | `longtext` | SÍ | `NULL` | | Snapshot JSON de los valores resultantes. |
| `ip_address` | `varchar(50)` | SÍ | `NULL` | | Dirección IP del cliente emisor. |
| `mac_address` | `varchar(50)` | SÍ | `NULL` | | Identificador de red / hardware si está disponible. |

---

## 6. Tablas de Seguridad y Administración (`bee_*`)

### 6.1. `bee_roles`
- `id` (`int`, PK, Auto Inc)
- `nombre` (`varchar(100)`): Nombre oficial (8 roles actuales: *Super Administrador*, *Administrador*, *Capturista/Lector Acervo General*, *Capturista/Lector Acervo Arqueológico*, *Capturista/Lector Acervo Numismático*).
- `slug` (`varchar(100)`): Identificador clave (`super-administrador`, `administrador`, `capturista-acervo-general`, `lector-acervo-general`, `capturista-acervo-arqueologico`, `lector-acervo-arqueologico`, `capturista-acervo-numismatico`, `lector-acervo-numismatico`).
- `creado` (`datetime`): Fecha de creación del rol.
- `created_by` (`int`, MUL, SÍ): ID del usuario creador del rol.
- `id_museo` (`int`, MUL, SÍ): Recinto asociado si aplica.

### 6.2. `bee_permisos`
- `id` (`int`, PK, Auto Inc): 34 permisos oficiales (IDs `1` y `10`–`42`, incluyendo los 5 permisos granulares de Restauración).
- `nombre` (`varchar(100)`): Nombre descriptivo de la acción.
- `slug` (`varchar(100)`): Identificador programático (`ver_acervo_general`, `ver_colecciones_prestamos`, `ver_restauracion`, `registrar_restauracion`, `notas_restauracion`, `finalizar_restauracion`, `cancelar_restauracion`, `importar_acervo`, etc.).
- `descripcion` (`varchar(255)`): Explicación del privilegio.
- `creado` (`datetime`): Fecha de alta del permiso.

### 6.3. `bee_roles_permisos`
- `id` (`int`, PK, Auto Inc)
- `id_role` (`int`, FK a `bee_roles.id`)
- `id_permiso` (`int`, FK a `bee_permisos.id`)

### 6.4. `bee_users`
- `id` (`int`, PK, Auto Inc)
- `id_role` (`int`, FK a `bee_roles.id`): Rol asignado.
- `id_museo` (`int`, FK a `museos.id_museo`, SÍ): Museo de adscripción del funcionario (heredado automáticamente para usuarios creados por un Administrador).
- `auth_token` (`varchar(255)`, SÍ): Token de sesión/autenticación.
- `username` (`varchar(255)`, SÍ): Nombre de usuario único para inicio de sesión.
- `password` (`varchar(255)`, SÍ): Hash `PASSWORD_BCRYPT` generado sobre `$password . AUTH_SALT`.
- `email` (`varchar(255)`, SÍ): Correo institucional.
- `created_at` (`datetime`, SÍ): Fecha de alta.
- `created_by` (`int`, SÍ): ID del usuario administrador que creó la cuenta.

---

## 7. Tabla `museos`
Catálogo de recintos museográficos oficiales del estado.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_museo` | `int` | NO | *Auto Inc* | **PRI** | Identificador del museo. |
| `nombre_museo` | `varchar(255)` | SÍ | `NULL` | | Nombre oficial del recinto museográfico. |
| `ubicacion` | `text` | SÍ | `NULL` | | Domicilio físico, municipio y código postal. |
| `telefono` | `varchar(15)` | SÍ | `NULL` | | Teléfono de contacto institucional. |
| `responsable_museo` | `varchar(255)` | SÍ | `NULL` | | Nombre del director o custodio general. |
| `status` | `tinyint(1)` | NO | `1` | | `1` Activo para selección, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de alta en el sistema. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de última edición. |

---

## 8. Tabla `materiales`
Catálogo oficial de materias primas con clasificación por disciplinas.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_material` | `int` | NO | *Auto Inc* | **PRI** | Identificador de la materia prima. |
| `nombre_material` | `varchar(255)` | SÍ | `NULL` | | Nombre estandarizado del material. |
| `categoria` | `varchar(100)` | SÍ | `NULL` | | Disciplina: *Pictóricos, Culturas Populares, Ciencias Naturales, Arqueológico, Numismática*. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo para captura, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de modificación. |

---

## 9. Tabla `tecnicas`
Catálogo de técnicas de manufactura, artísticas y arqueológicas.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_tecnica` | `int` | NO | *Auto Inc* | **PRI** | Identificador de la técnica. |
| `nombre_tecnica` | `varchar(50)` | NO | `NULL` | | Denominación técnica de la técnica. |
| `categoria` | `varchar(100)` | SÍ | `NULL` | | Disciplina: *Técnicas Pictóricas, Culturas Populares, Ciencias Naturales, Manufactura Arqueológica, Decorativas Arqueológicas*. |
| `status` | `tinyint(1)` | NO | `1` | | `1` Activo para captura, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de creación. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de modificación. |

---

## 10. Tabla `tipo_obras`
Catálogo de tipologías que determina el tipo de dimensión (bidimensional vs tridimensional).

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_tipo_obra` | `int` | NO | *Auto Inc* | **PRI** | Identificador del tipo de obra. |
| `nombre_tipo_obra` | `varchar(255)` | SÍ | `NULL` | | Nombre de la tipología (ej. Pintura, Escultura, Moneda). |
| `categoria` | `varchar(100)` | SÍ | `NULL` | | Formato de dimensión: *Bidimensional*, *Tridimensional*, *Numismática*. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo para captura, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de modificación. |

---

## 11. Tabla `epocas_periodos`
Catálogo de periodizaciones históricas del Estado de México y Mesoamérica.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_epoca_periodo` | `int` | NO | *Auto Inc* | **PRI** | Identificador de la época o periodo. |
| `nombre_epoca_periodo` | `varchar(255)` | SÍ | `NULL` | | Denominación histórica (ej. Posclásico Tardío, Porfiriato). |
| `siglo` | `varchar(30)` | SÍ | `NULL` | | Siglo o cronología asociada (opcional). |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo para captura, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de registro. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de modificación. |

---

## 12. Tabla `estado_conservacion`
Catálogo oficial de los 3 estados de integridad física de los bienes patrimoniales.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_estado_conservacion` | `int` | NO | *Auto Inc* | **PRI** | Identificador del estado. |
| `nombre_estado_conservacion` | `varchar(255)` | NO | `NULL` | | Estado oficial: *Bueno*, *Regular*, *Malo*. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de alta. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de actualización. |

---

## 13. Tabla `colecciones`
Fondos y colecciones temáticas patrimoniales asociadas a movimientos y exposiciones.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_coleccion` | `int` | NO | *Auto Inc* | **PRI** | Identificador de la colección. |
| `nombre_coleccion` | `varchar(255)` | SÍ | `NULL` | | Nombre del fondo o colección temático. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de alta. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de actualización. |

---

## 14. Tabla `autor_cultura`
Catálogo de artistas, creadores plásticos y pueblos o culturas originarias.

| Nombre de Campo | Tipo de Dato | Nulo | Default | Clave | Descripción |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `id_autor_cultura` | `int` | NO | *Auto Inc* | **PRI** | Identificador del creador o pueblo. |
| `nombre_autor_cultura` | `varchar(255)` | SÍ | `NULL` | | Nombre del artista o cultura mesoamericana. |
| `status` | `tinyint(1)` | SÍ | `1` | | `1` Activo, `0` Baja lógica. |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | | Fecha de alta. |
| `updated_at` | `timestamp` | SÍ | `NULL` | | Fecha de actualización. |

---

## 15. Referencias Cruzadas
- Consulta el diagrama visual en: [[01 - Diagrama Entidad-Relación (ERD)]]
- Tablas de acervo: [[02 - Tablas de Acervo (General, Arqueológico, Numismático)]]
- Trazabilidad y movimientos: [[03 - Módulo de Préstamos y Transferencias]]
- Documentación detallada de catálogos: [[05 - Catálogos y Tablas Auxiliares]]
- Manual de usuario: [[07 - Gestión de Catálogos Maestros]]

