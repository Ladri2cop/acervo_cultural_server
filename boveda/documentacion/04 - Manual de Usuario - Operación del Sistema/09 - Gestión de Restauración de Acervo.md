---
title: Gestión de Restauración de Acervo
type: user-manual
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
version: 2.1.0
date: 2026-12-04
tags:
  - manual-usuario
  - restauracion
  - conservacion
  - bitacora
  - pdf
---

# 🛠️ Guía de Operación: Gestión de Restauración de Acervo

El módulo de **Restauración** (`/admin/restauracion`) centraliza el control, seguimiento documental y bitácora técnica de todas las piezas culturales que requieren intervención de conservación o restauración, integrándose con el flujo de autorización de **Revisión de Acervo**.

---

## 1. Panel Principal, KPIs y Formatos de Verificación

Al ingresar al módulo desde el menú lateral (**Tareas ➔ Restauración**), se presentan:

1. **Botones de Descarga de Formatos Oficiales**:
   - **Formato Verificación Interna** (`FORMATO_VERIFICACION_INTERNA.pdf`).
   - **Formato Verificación Externa** (`FORMATO_VERIFICACION_EXTERNA.pdf`).
   - Botón **Actualizar** para recargar la tabla y KPIs.
   - Botón **Enviar Pieza a Restauración** (ubicado en el extremo derecho, visible para roles con permiso `registrar_restauracion`).
2. **Tarjetas KPI**:
   - **En Restauración** (procesos activos).
   - **Pendientes de Revisión** (solicitudes en espera de autorización en Revisión de Acervo).
   - **Finalizadas** (procesos concluidos históricamente).
   - **Total de Registros** en el ámbito del recinto del usuario (o global para Super Administrador).
3. **Filtros y Paginación**:
   - Filtros por **Catálogo** (*General*, *Arqueológico*, *Numismático*), **Estatus** (*Todos*, *Pendiente de revisión*, *En restauración*, *Finalizada*, *Cancelada*), búsqueda rápida por folio/código/título/responsable y selector **Mostrar** (10, 15, 25, 50 o 100 registros por página).

---

## 2. Cómo Enviar una Pieza a Restauración

Existen dos vías integradas con el flujo institucional:

### Vía A: Desde el módulo de Restauración (Recomendada)
1. Haz clic en el botón **Enviar Pieza a Restauración**.
2. Busca y selecciona la pieza cultural (el buscador bloquea automáticamente piezas que ya están en restauración o que tienen un préstamo activo/pendiente).
3. Captura los datos obligatorios:
   - **Responsable / Taller de Restauración**.
   - **Fecha estimada de conclusión** (no puede ser anterior a la fecha de ingreso).
   - **Diagnóstico inicial / Motivo de ingreso**.
   - **Oficio de restauración / dictamen inicial (PDF)** *(obligatorio, formato `.pdf`, máx. 20 MB)*.
4. Confirma el envío. El sistema genera un folio correlativo (`RES-YYYY-XXXX`) en estado **Pendiente de Revisión** y turna automáticamente la pieza a **Revisión de Acervo**.
5. Una vez que el dictaminador aprueba la pieza en **Revisión de Acervo**, el folio pasa automáticamente a **En Restauración** y se habilita la bitácora de seguimiento.

### Vía B: Desde la edición de la pieza en Acervo
1. Si se edita una pieza cambiando su **Estado de Conservación** a `En Restauración`, se turna a **Revisión de Acervo**.
2. Al aprobarse, el sistema genera automáticamente su folio de restauración marcado con el indicador **Faltan datos**.
3. En la tabla de Restauración, haz clic en **Completar datos** para capturar el Responsable/Taller, la Fecha estimada de conclusión y adjuntar obligatoriamente el **Oficio / Dictamen inicial (PDF)**. Solo al completar este paso se habilitan las notas y el cierre del proceso.

---

## 3. Bitácora de Notas, Avances e Historial de Ingresos Previos

Al pulsar **Notas** en un folio activo (`En Restauración`), se abre el expediente completo de la intervención:

- **Agregar Nota u Observación** *(requiere permiso `notas_restauracion`)*:
  - Permite seleccionar el tipo de registro (**Observación general**, **Avance de restauración**, **Diagnóstico técnico** o **Intervención / tratamiento aplicado**), redactar el detalle y adjuntar opcionalmente un archivo PDF de soporte.
  - Si el folio aún está en `Pendiente de Revisión` o faltan sus datos iniciales, el formulario permanece bloqueado indicando el paso previo requerido.
- **Bitácora del Folio Actual**: Línea de tiempo cronológica con usuario, fecha/hora, tipo de nota y enlace directo a cualquier PDF adjunto.
- **Historial de Restauraciones Anteriores**: Cuando la pieza ha tenido ingresos previos (`Ingreso #2`, `Ingreso #3`, etc.), se despliega automáticamente una sección agrupada por folio con todas las notas, fechas y documentos de intervenciones pasadas.

---

## 4. Finalizar o Cancelar una Restauración

### Finalizar Restauración *(requiere permiso `finalizar_restauracion`)*
1. Haz clic en el botón **Finalizar Restauración** (en la tabla o dentro del expediente del folio).
2. Selecciona el **Nuevo Estado de Conservación** al que regresará la pieza (se excluye *En Restauración*).
3. Redacta las **Observaciones de cierre**.
4. Adjunta obligatoriamente el **Informe / Dictamen Final en PDF (`.pdf`)**.
5. Al confirmar:
   - El folio cambia a estatus **Finalizada**, se registra la nota de cierre con su PDF en la bitácora y la pieza actualiza automáticamente su `estado_conservacion` en el catálogo oficial, quedando liberada nuevamente para préstamos o transferencias.

### Cancelar Proceso *(requiere permiso `cancelar_restauracion`)*
- Permite cancelar una solicitud en `pendiente_revision` o un proceso activo `en_restauracion`, indicando el motivo de cancelación y restituyendo automáticamente el `estado_anterior` de conservación de la pieza.

> [!IMPORTANT]
> Mientras una pieza se encuentra en **Pendiente de Revisión (Restauración)** o **En Restauración**, el sistema bloquea su selección en **Préstamos y Transferencias** para proteger la integridad física del bien cultural.

---

## Referencias Relacionadas
- [[06 - Módulo de Restauración de Acervo]]
- [[04 - Flujo de Revisión y Semáforo de Aprobación]]
- [[03 - Sistema de Roles y Permisos (RBAC)]]
