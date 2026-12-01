# 🚚 Préstamos y Transferencias - Estado del Módulo

## Indicadores y KPIs Implementados:
- Total de movimientos
- **Pendientes de aprobación** (requieren dictamen de sede receptora)
- Préstamos activos
- Préstamos vencidos
- Préstamos devueltos
- Transferencias completadas

---

## ✅ Funcionalidades Implementadas (Noviembre 2026):

1. **Asignación Obligatoria de Museo para Administradores**:
   - Cada usuario con rol *Administrador* (`id_role = 2`) debe estar asignado obligatoriamente a algún museo de la red oficial de la Secretaría de Cultura y Turismo.
   - El *Super Administrador* (`id_role = 1`) no aplica restricción geográfica, teniendo jurisdicción y alcance global sobre todos los museos.
   - La gestión de usuarios valida dinámicamente este requisito tanto al crear como al editar usuarios.

2. **Carga Obligatoria de Oficio de Autorización**:
   - Todo registro de préstamo o transferencia requiere obligatoriamente adjuntar el archivo digital escaneado del oficio o memorándum de autorización (.pdf, .doc, .docx, .jpg, .png).
   - Los archivos se almacenan de forma segura en `assets/uploads/oficios_movimientos/` y se pueden descargar o visualizar desde la tabla y el expediente institucional.

3. **Flujo de Dictamen por la Sede Receptora (Aceptar / Declinar)**:
   - Todo nuevo movimiento nace en estatus `pendiente_aprobacion`.
   - **La pieza física no cambia de ubicación** en el catálogo oficial hasta que el movimiento sea formalmente aceptado.
   - El usuario Administrador asignado al museo de destino (o el Super Administrador) cuenta con las acciones para:
     - **Aceptar Movimiento**: Aprueba el traslado, cambia el estatus a `activo` (préstamo) o `completada` (transferencia), y reubica físicamente la pieza a la sede receptora.
     - **Declinar Movimiento**: Requiere captura obligatoria del motivo o justificación institucional del rechazo. El estatus cambia a `declinado` y la pieza permanece resguardada en su sede de origen.
   - Acciones disponibles tanto desde el dropdown de la tabla como en el footer del modal de expediente completo.


4. **Recuperación Automática de Origen y Alternancia Dinámica (Museo vs Otras Dependencias)**:
   - **Recuperación Automática de Origen**: Al seleccionar cualquier pieza del catálogo en el modal de nuevo movimiento, el sistema resuelve y autocompleta de inmediato su origen (cotejando con los 31 museos institucionales, sus acrónimos históricos como MAHEM, CCMB, etc., o movimientos previos), precargando el museo, el responsable y activando la insignia visual de origen recuperado.
   - **Alternancia Dinámica de Controles de Sede**:
     - Si se selecciona *"Museo Institucional"*, se muestra el combobox de museos registrados y se oculta el campo de texto libre.
     - Si se selecciona cualquier otra dependencia (*Unidad Administrativa SCyT*, *Área / Dirección*, *Otra Dependencia de Gobierno*), se oculta el combobox y se muestra el campo de texto libre para captura manual.
     - Esta alternancia opera tanto en la sección de Origen como en la de Destino con validaciones en tiempo real que impiden registrar un movimiento con origen y destino idénticos.

5. **Alcance Territorial y Filtrado de Visualización por Museo Asignado**:
   - **Administradores (`id_role = 2`)**: Únicamente pueden visualizar, consultar y gestionar los préstamos y transferencias donde el museo que tienen asignado participe como **origen** o como **destino**. Tanto la tabla de movimientos como los indicadores KPIs se filtran en tiempo real para reflejar exclusivamente la estadística de su recinto. Intentos de acceso directo a expedientes de otros recintos son bloqueados con código de seguridad 403.
   - **Super Administradores (`id_role = 1`)**: Mantienen jurisdicción global, pudiendo auditar y gestionar el 100% de los movimientos y KPIs de toda la red estatal de museos.

6. **Combo Box de Colecciones con Catálogo Oficial y Recuperación Automática en Modal de Movimiento**:
   - El campo de colección en el modal de registro de movimiento opera mediante un **combo box estructurado en secciones (`<optgroup>`)** vía `PrestamosModel::getColeccionesDisponibles()`:
     - **Sección `Colecciones`**: 28 colecciones patrimoniales ordenadas alfabéticamente con siglos en orden cronológico ascendente (*Siglo XV* a *Siglo XX*).
     - **Sección `Historia Natural`**: Agrupa en bloque independiente *Historia Natural*, *Osteología*, *Rocas y minerales* y *Taxidermia*.
     - Se eliminó del desplegable la opción *"Acervo General"*.
   - Al seleccionar la pieza del catálogo a prestar o transferir, el sistema recupera y selecciona automáticamente la colección que ya tenía la obra en su ficha técnica, visualizándose con el badge *Colección recuperada*.
   - Si la pieza cuenta con una colección histórica no listada, el frontend la agrega dinámicamente como opción `[Nombre] (de la pieza)`.
   - Permite al usuario cambiarla libremente o seleccionar `-- Otra colección (especificar) --` para capturar una denominación personalizada en `#input_otra_coleccion`.

7. **Bloqueo Inmutable del Lugar de Reincorporación en Devolución**:
   - En el modal de devolución (`modalDevolucionPrestamo`), el campo de lugar de reincorporación (`lugar_devolucion`, `#dev_lugar_reinstalacion`) permanece bloqueado en modo solo lectura (`readonly`, `cursor: not-allowed`), precargando automáticamente la sede de origen de la pieza para asegurar normativamente que la obra retorne con exactitud a su recinto de custodia original.

8. **Actualización Automática de Colección en Ficha de la Pieza**:
   - Al registrar o aceptar un préstamo o transferencia donde se elige una colección del combo box, el sistema invoca de forma automática `PrestamosModel::actualizarColeccionPieza()`, actualizando en tiempo real la columna `coleccion` en la tabla física de la pieza (`acervo_general`, `acervo_arqueologico` o `acervo_numismatica`).

9. **Explorador Maestro-Detalle de Colecciones y Piezas Registradas**:
   - Navegación por pestañas en el módulo: **Movimientos de Préstamos y Transferencias** y **Colecciones y Piezas del Acervo** (con contador en vivo de 39,520 piezas registradas).
   - **Indicadores Globales**: Total de piezas patrimoniales (39,520), desglose independiente de Acervo General, Arqueología y Numismática.
   - **Panel Izquierdo (Directorio de Colecciones)**: Buscador en tiempo real, filtros por categoría (*Todas*, *Colecciones*, *Historia Natural*, *Otras Colecciones*), insignias con recuento de piezas y desglose analítico (`Gen`, `Arq`, `Num`).
   - **Panel Derecho (Detalle y Grilla de Piezas)**: Detalle de la colección activa, filtro por catálogo (*Todos*, *General*, *Arqueológico*, *Numismática*), buscador por título/código/ubicación con debounce y grilla de tarjetas con fotografías, códigos internos, números de inventario, ubicación física actual y estado de conservación.
   - **Acción "Prestar / Transferir" en Pieza**: Cambia automáticamente a la pestaña de movimientos, abre el modal de registro y precarga con exactitud la pieza, su fotografía, origen detectado y colección.
   - **Acción "Ver Ficha" en Pieza**: Abre el modal interactivo `#modalDetallePiezaColeccion` con fotografía ampliada, ficha técnica completa y tabla de trazabilidad histórica de préstamos y transferencias.

10. **Exclusividad de Préstamo / Bloqueo de Movimientos Simultáneos**:
   - Una pieza cultural únicamente puede estar en trámite de dictamen (`pendiente_aprobacion`) o en préstamo activo (`activo`) hacia **un solo recinto a la vez**.
   - **Validación estricta en servidor**: `PrestamosModel::getMovimientoEnCursoPieza()` bloquea con código `409 Conflict` cualquier intento de registrar un movimiento nuevo (en `post_crear_movimiento`) o aceptar un traslado conflictivo (en `post_aceptar_movimiento`) mientras la pieza no sea devuelta, declinada o cancelada.
   - **Indicadores y bloqueo en interfaz**: Tanto en el buscador del modal de registro, como en las tarjetas del explorador de colecciones y en el modal de ficha técnica, las piezas con movimiento en curso muestran un distintivo visual (*En dictamen* o *En préstamo activo* con folio y destino) y deshabilitan el botón de selección/préstamo hasta que se libere la obra.
