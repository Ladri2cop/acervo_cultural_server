---
title: Flujo de Revisión y Semáforo de Aprobación
type: user-guide
project: Sistema de Gestión de Acervo Cultural
date: 2026-12-04
tags:
  - revision
  - semaforo
  - aprobacion
  - control-calidad
  - manual-usuario
---

# 🚦 Flujo de Revisión y Semáforo de Aprobación

El módulo **Revisión de Acervo** (`/admin/revision`) es el filtro de revisión y de control de calidad del sistema. Garantiza que ninguna pieza ingrese al inventario patrimonial definitivo sin una rigurosa validación técnica e iconográfica.

---

## 1. El Semáforo de Revisión (Estados de Validación)

El sistema clasifica el estatus de cada bien cultural mediante cuatro insignias de color:

```mermaid
stateDiagram-v2
    [*] --> Pendiente : Registro inicial por Capturista
    
    Pendiente --> Aprobado : Revisor Autoriza
    Pendiente --> CambiosSolicitados : Revisor Detecta Inconsistencias
    Pendiente --> Rechazado : Revisor Dictamina Invalidez
    
    CambiosSolicitados --> Pendiente : Capturista Corrige y Reenvía
    
    Aprobado --> [*] : Inventario Oficial Activo
    Rechazado --> [*] : Expediente Descartado
```

### Significado de los Estados:
- 🔵 **Pendiente (Badge Azul)**: La pieza ha sido capturada recientemente por un catalogador o restaurador y se encuentra a la espera de ser dictaminada por la coordinación de revisión.
- 🟢 **Aprobado (Badge Verde)**: La pieza ha superado satisfactoriamente los controles de calidad. Pasa a formar parte del catálogo patrimonial activo, habilitándose para fichas técnicas, préstamos y traslados.
- 🟡 **Cambios Solicitados (Badge Amarillo)**: El revisor detectó inconsistencias en medidas, autoría, soporte o calidad de imagen. La pieza es devuelta temporalmente a la bandeja del capturista junto con un pliego de observaciones.
- 🔴 **Rechazado (Badge Rojo)**: La pieza fue dictaminada como apócrifa, duplicada o no acreditable legalmente para el acervo estatal. Queda archivada e inactiva.

---

## 2. Guía Operativa para Revisores y Administradores

Si tienes el rol de **Administrador** o **Super Administrador**, para evaluar piezas:

1. Ingresa a **"Revisión de Acervo"** en la barra lateral.
2. Utiliza las pestañas superiores para filtrar por *Pendientes*, *En Revisión*, *Mis Registros* o *Todas las Colecciones*.
3. **Alcance y Jurisdicción (Versión 1.9.0)**:
   - **Super Administrador**: Dispone de visibilidad global y puede evaluar piezas de cualquiera de los 31 museos del Estado.
   - **Administrador**: Puede evaluar tanto las piezas registradas por él mismo como las capturadas por el personal dependiente a su cargo (`created_by`) o pertenecientes a su mismo museo de adscripción.
4. En la fila de la pieza a evaluar, despliega el menú **"Acciones"** y pulsa en **"Evaluar Pieza"** (`bx-check-shield`).
5. Se abrirá la ventana modal **"Ver Expediente"** con:
   - Fotografía ampliable y visor/descarga del **Documento de Respaldo (PDF)** cuando exista.
   - **Bloque de Solicitud de Restauración** (si la pieza fue enviada desde el módulo de Restauración o cambió su estado a *En Restauración*).
   - **Tabla Comparativa "Cambios Realizados en la Pieza"** (para toda edición de piezas existentes): muestra en rojo el *Valor Anterior* y en verde el *Valor Nuevo* únicamente de los campos modificados (excluyendo metadatos internos).
   - **Ficha Técnica Completa** con todos los campos propios de cada acervo (incluyendo *Tipo de Control*, *Lote*, *Peso*, *No. de Pieza por Lote*, *Otros Registros*, *Forma*, *Obtención*, dimensiones y descripciones), todos clicables para marcar campos específicos a corregir.
   - Observaciones completas sin truncado, datos del usuario capturista y fecha de captura.

```mermaid
graph TD
    Modal["Ventana de Evaluación de Revisión"] --> OpAprobar["Botón Verde: Autorizar Pieza"]
    Modal --> OpCambios["Botón Amarillo: Solicitar Cambios"]
    Modal --> OpRechazar["Botón Rojo: Rechazar Pieza"]

    OpAprobar --> Confirm1["Confirmación SweetAlert2 -> Estatus Aprobado"]
    OpCambios --> Prompt1["Capturar Observaciones de Corrección -> Estatus Cambios Solicitados"]
    OpRechazar --> Prompt2["Capturar Motivo de Rechazo -> Estatus Rechazado"]
```

### 2.1. Para Autorizar una Pieza:
1. Haz clic en el botón verde **"Aprobar y Publicar (Verde)"**.
2. Confirma la acción en el diálogo de SweetAlert2.
3. El sistema registrará tu firma electrónica de usuario, la fecha y hora exacta en la tabla de auditoría, y la pieza pasará al inventario oficial. Si tenía una solicitud de restauración en `pendiente_revision`, esta se promoverá automáticamente a **`En Restauración`**.

### 2.2. Para Solicitar Cambios (con Marcado Interactivo de Campos):
1. Dentro de **Ver Expediente**, puedes hacer clic directamente sobre cualquier campo de la ficha técnica (incluida la fotografía o el PDF de respaldo) para marcarlo y escribirle una nota puntual.
2. Haz clic en el botón amarillo **"Solicitar Cambios"** (también puedes agregar o quitar campos desde el selector del modal).
3. Captura las observaciones generales obligatorias y pulsa **"Enviar Observaciones"**.
4. Los campos marcados se guardan en `campos_cambios_solicitados` y obligarán al capturista a modificar cada campo señalado antes de poder reenviar la pieza.

### 2.3. Para Rechazar una Pieza:
1. Haz clic en el botón rojo **"Rechazar (Rojo)"**.
2. Justifica el motivo técnico o legal del descarte.
3. Confirma la baja del proceso de registro (si había una solicitud de restauración pendiente vinculada, se cancela automáticamente).

---

## 3. Guía para Capturistas: Corrección y Reenvío

Si eres capturista y recibes una pieza con **Cambios Solicitados**:

1. En tu catálogo o en la vista de revisión, verás el distintivo amarillo.
2. Despliega el menú **"Acciones"** y selecciona **"Editar Pieza"**.
3. Lee el recuadro superior de **Observaciones De revisión**.
4. Realiza los ajustes necesarios:
   - Si se solicitaron cambios en dimensiones, puedes alternar entre **Bidimensional (`cm`)** y **Tridimensional (`medidas`)**.
   - Si se solicitó cambio de sede, ajusta el selector de **Ubicación Física**.
   - Si se solicitó mejor fotografía, reemplaza el archivo.
5. Haz clic en **"Guardar y Reenviar a Revisión"**. La pieza volverá a aparecer como **Pendiente** en la bandeja de los revisores.

---

## 4. Referencias Cruzadas
- Conoce el registro de piezas: [[03 - Registro y Edición de Piezas Culturales]]
- Consulta el historial de auditoría de revisiones: [[04 - Sistema de Auditoría y Trazabilidad]]
- Gestión de traslados para piezas aprobadas: [[05 - Gestión de Préstamos y Transferencias]]
- Flujo integrado con restauración: [[09 - Gestión de Restauración de Acervo]]

