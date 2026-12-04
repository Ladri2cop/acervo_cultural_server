<?php require_once INCLUDES . 'admin/dashboardTop.php'; ?>

<div class="col-12 d-flex flex-direction-column flex-wrap">

  <!-- Selector de Pestañas: Catálogo Oficial Autorizado vs Mis Registros en Revisión -->
  <div class="container-fluid mb-3">
    <ul class="nav nav-pills custom-acervo-pills bg-white p-2 rounded shadow-sm border" id="pills-acervo-tabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active font-weight-bold" id="tab-catalogo-autorizado" data-bs-toggle="pill" data-bs-target="#panel-catalogo-autorizado" type="button" role="tab" aria-controls="panel-catalogo-autorizado" aria-selected="true">
          <i class='bx bx-check-double text-success'></i> Catálogo Oficial Autorizado
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link font-weight-bold position-relative" id="tab-mis-registros" data-bs-toggle="pill" data-bs-target="#panel-mis-registros" type="button" role="tab" aria-controls="panel-mis-registros" aria-selected="false">
          <i class='bx bx-time-five text-warning'></i> Mis Registros en Revisión
          <span class="badge rounded-pill bg-warning text-dark ms-1" id="badge-mis-cambios-pendientes" style="display: none;">0</span>
        </button>
      </li>
      <?php if (user_can_access_revision()): ?>
      <li class="nav-item ms-auto" role="presentation">
        <a href="admin/revision" class="btn btn-outline-primary btn-sm my-1 font-weight-bold">
          <i class='bx bx-shield-quarter'></i> Ir a Estación de Revisión Admin
        </a>
      </li>
      <?php endif; ?>
    </ul>
  </div>

  <div class="tab-content w-100" id="acervoTabsContent">
    <!-- PANEL 1: Catálogo Oficial Autorizado -->
    <div class="tab-pane fade show active" id="panel-catalogo-autorizado" role="tabpanel" aria-labelledby="tab-catalogo-autorizado">
      <!-- Filtros de catálogo -->
      <div class="container-fluid mb-4">
        <div class="row g-2 align-items-end flex-wrap">

          <!-- Filtro: Tipo de registro -->
          <div class="col-12 col-sm-6 col-md-4 col-lg-3">
            <div class="card shadow h-100">
              <div class="card-header py-2">
                <h6 class="m-0 font-weight-bold text-primary title__card">
                  <i class='bx bx-arch'></i> Tipo de acervo
                </h6>
              </div>
              <div class="card-body">
                <select name="tipo_registro" id="tipo_registro" class="form-select">
                  <option value="" hidden>Seleccione...</option>
                  <?php if (user_can('ver_acervo_general')): ?>
                    <option value="general">Acervo General</option>
                  <?php endif; ?>
                  <?php if (user_can('ver_acervo_arqueologico')): ?>
                    <option value="arqueologico">Acervo Arqueológico</option>
                  <?php endif; ?>
                  <?php if (user_can('ver_acervo_numismatica')): ?>
                    <option value="numismatica">Acervo Numismático</option>
                  <?php endif; ?>
                </select>
              </div>
            </div>
          </div>



      <!-- Filtro: Tipo de Control (Control Interno / SICOPA) -->
      <div class="col-12 col-sm-6 col-md-4 col-lg-3">
        <div class="card shadow h-100">
          <div class="card-header py-2">
            <h6 class="m-0 font-weight-bold text-primary title__card">
              <i class='bx bx-check-shield'></i> Tipo de Control
            </h6>
          </div>
          <div class="card-body">
            <select name="es_sicopa" id="filtro_control" class="form-select">
              <option value="">Todos</option>
              <option value="0">Control Interno</option>
              <option value="1">SICOPA</option>
            </select>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Tabla de resultados -->
  <div class="col-12">
    <div class="card shadow mb-4">
      <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary title__card p-0">
          <i class='bx bx-database-alt'></i> Registros
        </h6>
        <div>
          <?php if (user_can('exportar_excel')): ?>
          <button type="button" id="btn-exportar-excel" class="btn btn-sm btn-success shadow-sm me-2">
            <i class="fas fa-file-excel fa-sm text-white-50 me-1"></i> Exportar Excel
          </button>
          <?php endif; ?>
          <?php if (user_can('exportar_pdf')): ?>
          <button type="button" id="btn-exportar-pdf" class="btn btn-sm btn-danger shadow-sm">
            <i class="fas fa-file-pdf fa-sm text-white-50 me-1"></i> Exportar PDF
          </button>
          <?php endif; ?>
        </div>
      </div>
      <div class="card-body p-0">
        <div class="d-flex flex-wrap p-2">
          <div class="col-6 p-1 d-flex align-items-center">
            <select class="form-select col-2" style="min-width: 3rem;" name="numero" id="numeroRegistros">
              <option value="5">5</option>
              <option value="10" selected>10</option>
              <option value="25">25</option>
            </select>
            <label class="col-10" for="numeroRegistros">Registros por página</label>
          </div>

          <div class="col-6 p-1">
            <input type="text" id="buscar-registro" class="form-control" placeholder="Buscar registro...">
          </div>
        </div>

        <div class="table-responsive">
          <!-- Loader para la carga de datos -->
          <div id="loader-tabla" class="text-center py-5" style="display: none;">
            <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
              <span class="visually-hidden">Cargando...</span>
            </div>
            <p class="mt-3 text-muted">Cargando registros...</p>
          </div>

          <table class="table table-hover" id="tabla-acervo">
            <thead class="thead-light">
              <tr>
                <th>Imagen</th>
                <th>Nombre</th>
                <th>Código Interno</th>
                <th>Autor</th>
                <th>Descripción</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody id="tabla-piezas">
              <!-- Filas dinámicas aquí -->
            </tbody>
          </table>
        </div>
      </div>
      <div class="card-body" id="paginacion-container">

      </div>
    </div>
  </div>
    </div>
    <!-- FIN PANEL 1 -->

    <!-- PANEL 2: Mis Registros en Revisión (Semáforo) -->
    <div class="tab-pane fade" id="panel-mis-registros" role="tabpanel" aria-labelledby="tab-mis-registros">
      <div class="container-fluid px-0 mb-4">
        <!-- Banner Informativo -->
        <div class="alert alert-light border shadow-sm mb-4">
          <div class="d-flex align-items-center">
            <div class="me-3">
              <i class='bx bx-shield-quarter text-primary' style="font-size: 2.3rem;"></i>
            </div>
            <div>
              <h6 class="font-weight-bold text-gray-800 mb-1">
                Estado de Revisión de Mis Piezas Registradas (Semáforo Institucional)
              </h6>
              <p class="text-muted small mb-0">
                Consulte el dictamen del administrador para cada una de las piezas que ha registrado. Si el administrador solicita cambios (<span class="badge bg-warning text-dark">Amarillo</span>), revise las observaciones de corrección y pulse en <strong>"Corregir y Reenviar"</strong> para reenviar la pieza a revisión.
              </p>
            </div>
          </div>
        </div>

        <!-- Tarjetas Resumen Semáforo de Mis Registros -->
        <div class="row g-3 mb-4">
          <div class="col-6 col-md-3">
            <div class="card border-left-primary shadow-sm h-100 py-2">
              <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">En Revisión</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800" id="mis-kpi-pendientes">0</div>
                <small class="text-muted">Esperando dictamen</small>
              </div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="card border-left-warning shadow-sm h-100 py-2">
              <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Requieren Cambios (Amarillo)</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800" id="mis-kpi-cambios">0</div>
                <small class="text-muted">Por corregir y reenviar</small>
              </div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="card border-left-danger shadow-sm h-100 py-2">
              <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Rechazados (Rojo)</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800" id="mis-kpi-rechazados">0</div>
                <small class="text-muted">No aprobados</small>
              </div>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="card border-left-success shadow-sm h-100 py-2">
              <div class="card-body py-2">
                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Aprobados (Verde)</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800" id="mis-kpi-aprobados">0</div>
                <small class="text-muted">Publicados en catálogo</small>
              </div>
            </div>
          </div>
        </div>

        <!-- Filtros y Búsqueda en Mis Registros -->
        <div class="card shadow-sm mb-4">
          <div class="card-body py-3">
            <div class="row g-2 align-items-center">
              <div class="col-12 col-md-5">
                <div class="input-group input-group-sm">
                  <span class="input-group-text bg-white"><i class='bx bx-search'></i></span>
                  <input type="text" id="busqueda_mis_registros" class="form-control" placeholder="Buscar por código, título o motivo...">
                </div>
              </div>
              <div class="col-6 col-md-3">
                <select id="filtro_mis_tipo" class="form-select form-select-sm">
                  <option value="todos">Todos los acervos</option>
                  <option value="general">Acervo General</option>
                  <option value="arqueologico">Acervo Arqueológico</option>
                  <option value="numismatica">Acervo Numismático</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <select id="filtro_mis_semaforo" class="form-select form-select-sm">
                  <option value="todos">Todos los semáforos</option>
                  <option value="cambios_solicitados">Amarillo - Cambios Solicitados</option>
                  <option value="pendiente">Pendientes de revisión</option>
                  <option value="rechazado">Rojo - Rechazados</option>
                  <option value="aprobado">Verde - Aprobados</option>
                </select>
              </div>
              <div class="col-12 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-primary w-100" id="btn-recargar-mis-registros" title="Actualizar">
                  <i class='bx bx-refresh'></i>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Tabla de Mis Registros -->
        <div class="card shadow mb-4">
          <div class="card-header py-3 bg-white d-flex justify-content-between align-items-center border-bottom">
            <h6 class="m-0 font-weight-bold text-primary">
              <i class='bx bx-list-check'></i> Mis Piezas Registradas
              <span class="badge bg-light text-dark ms-2 font-weight-normal" id="badge-total-mis-registros">0 piezas</span>
            </h6>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0" id="tabla-mis-registros">
                <thead class="table-light">
                  <tr>
                    <th style="width: 65px;">Foto</th>
                    <th style="width: 140px;">Código</th>
                    <th>Título / Denominación</th>
                    <th style="width: 130px;">Acervo</th>
                    <th style="width: 140px;">Fecha Registro</th>
                    <th style="width: 170px;">Semáforo</th>
                    <th style="width: 250px;">Observaciones del Administrador</th>
                    <th class="text-center" style="width: 170px;">Acciones</th>
                  </tr>
                </thead>
                <tbody id="tbody-mis-registros">
                  <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                      <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                      Cargando mis registros...
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
    <!-- FIN PANEL 2 -->
  </div>
  <!-- FIN TAB-CONTENT -->

</div>
<!-- FIN COL-12 -->

<style>
  .campo-requiere-cambio {
    background-color: #fffbeb !important;
    border: 2px solid #f59e0b !important;
    border-radius: 8px !important;
    padding: 10px 12px !important;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15) !important;
    transition: all 0.2s ease;
  }
  .campo-requiere-cambio:focus-within {
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.35) !important;
  }
  .campo-requiere-cambio.campo-cambio-completado {
    background-color: #f0fdf4 !important;
    border-color: #22c55e !important;
    box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.15) !important;
  }
  .campo-requiere-cambio.campo-cambio-faltante {
    background-color: #fef2f2 !important;
    border-color: #ef4444 !important;
    box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.25) !important;
  }
  .chip-ir-campo-cambio {
    cursor: pointer;
    transition: transform 0.12s ease;
  }
  .chip-ir-campo-cambio:hover {
    transform: translateY(-1px);
  }
</style>

<!-- Modal para editar pieza -->
<?php if (user_can_edit_acervo('general') || user_can('registrar_acervo_general')): ?>
<div class="modal fade" id="modalEditarPieza" tabindex="-1" aria-labelledby="modalEditarPiezaLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalEditarPiezaLabel">
          <i class="bx bx-edit me-2"></i>Editar Pieza de Acervo General
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form id="formEditarPieza">
        <div class="modal-body p-4">
          <input type="hidden" id="editar-id" name="id">
          <input type="hidden" id="editar-fotografia_actual" name="fotografia_actual">

          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12 container-preview-image">
              <label for="editar-fotografia" class="form-label fw-semibold">Fotografía de la Pieza</label>
              <input type="file" id="editar-fotografia" accept="image/*" class="input-file form-control mb-2" name="fotografia">
              <div class="card shadow-sm text-center p-3 border rounded preview-clickable preview-container-edit d-flex flex-column justify-content-center align-items-center bg-light" id="editar-previewContainer" style="min-height: 220px; border-style: dashed !important;">
                <i class="bx bx-image fs-1 text-muted" id="editar-previewIcon"></i>
                <p id="editar-previewText" class="mt-2 text-muted mb-0">No hay imagen seleccionada</p>
              </div>
            </div>
          </div>

          <!-- Identificación y Control -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Control
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control <span class="text-danger">*</span></label>
              <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_es_sicopa" id="editar_es_sicopa_0" value="0" checked>
                  <label class="form-check-label fw-semibold text-dark" for="editar_es_sicopa_0">
                    <i class="bx bx-clipboard me-1 text-secondary"></i> Control Interno
                  </label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_es_sicopa" id="editar_es_sicopa_1" value="1">
                  <label class="form-check-label fw-semibold text-dark" for="editar_es_sicopa_1">
                    <i class="bx bx-check-shield me-1 text-primary"></i> SICOPA
                  </label>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <label for="editar-codigo_interno" class="form-label fw-semibold">Código Interno</label>
              <input type="text" class="form-control" id="editar-codigo_interno" name="codigo_interno">
            </div>
            <div class="col-md-4">
              <label for="editar-no_inventario" class="form-label fw-semibold">No. Inventario</label>
              <input type="text" class="form-control" id="editar-no_inventario" name="no_inventario">
            </div>
            <div class="col-md-4">
              <label for="editar-nombre" class="form-label fw-semibold">Nombre / Título de la Pieza</label>
              <input type="text" class="form-control" id="editar-nombre" name="nombre_titulo_pieza" required>
            </div>
            <div class="col-md-6">
              <label for="editar-tipo" class="form-label fw-semibold">Tipo de Obra</label>
              <select class="form-select" id="editar-tipo" name="tipo">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesTiposGeneral()) ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="editar-lote" class="form-label fw-semibold">Lote</label>
              <input type="text" class="form-control" id="editar-lote" name="lote">
            </div>
          </div>

          <!-- Autoría, Datación y Origen -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-user me-1"></i>Autoría, Datación y Origen
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label for="editar-autor" class="form-label fw-semibold">Autor</label>
              <input type="text" class="form-control" id="editar-autor" name="autor">
            </div>
            <div class="col-md-3">
              <label for="editar-fecha" class="form-label fw-semibold">Año</label>
              <input type="text" class="form-control" id="editar-fecha" name="anio">
            </div>
            <div class="col-md-3">
              <label for="editar-epoca" class="form-label fw-semibold">Época</label>
              <select class="form-select" id="editar-epoca" name="epoca">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEpocas()) ?>
              </select>
            </div>
            <div class="col-md-3">
              <label for="editar-origen" class="form-label fw-semibold">Origen</label>
              <input type="text" class="form-control" id="editar-origen" name="origen">
            </div>
          </div>

          <!-- Técnica, Material y Dimensiones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-cube me-1"></i>Técnica, Material y Dimensiones
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-tecnica" class="form-label fw-semibold">Técnica</label>
              <select class="form-select" id="editar-tecnica" name="tecnica">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesTecnicasGeneral()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-material" class="form-label fw-semibold">Material</label>
              <select class="form-select" id="editar-material" name="material">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesMaterialesGeneral()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-peso" class="form-label fw-semibold">Peso</label>
              <input type="text" class="form-control" id="editar-peso" name="peso">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold d-block">Tipo de Dimensiones</label>
              <div class="d-flex align-items-center gap-3 mt-1">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_tipo_dimension" id="editar_dimension_bidimensional" value="bidimensional" checked>
                  <label class="form-check-label fw-semibold" for="editar_dimension_bidimensional">Bidimensional</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_tipo_dimension" id="editar_dimension_tridimensional" value="tridimensional">
                  <label class="form-check-label fw-semibold" for="editar_dimension_tridimensional">Tridimensional</label>
                </div>
              </div>
            </div>
            <div class="col-md-6" id="container-editar-cm">
              <label for="editar-cm" class="form-label fw-semibold">Centímetros (Bidimensional)</label>
              <input type="text" class="form-control" id="editar-cm" name="cm" placeholder="Ej. 50 x 70 cm">
            </div>
            <div class="col-md-6" id="container-editar-medidas" style="display: none;">
              <label for="editar-medidas" class="form-label fw-semibold">Medidas (Tridimensional)</label>
              <input type="text" class="form-control" id="editar-medidas" name="medidas" placeholder="Ej. 20 x 15 x 10 cm">
            </div>
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-ubicacion_fisica" class="form-label fw-semibold">Ubicación Física</label>
              <select class="form-select select-editar-ubicacion_fisica" id="editar-ubicacion_fisica" name="ubicacion_fisica">
                <option value="">Seleccione ubicación...</option>
                <?php if (!empty($d->museos)): foreach ($d->museos as $m): ?>
                  <option value="<?php echo htmlspecialchars($m); ?>"><?php echo htmlspecialchars($m); ?></option>
                <?php endforeach; endif; ?>
                <option value="Otro">Otro (Especificar sede externa o dependencia)</option>
              </select>
            </div>
            <div class="col-md-4 container-editar-ubicacion_otro" id="container-editar-ubicacion_otro" style="display: none;">
              <label for="editar-ubicacion_fisica_otro" class="form-label fw-semibold">Sede o Dependencia Externa</label>
              <input type="text" class="form-control" id="editar-ubicacion_fisica_otro" name="ubicacion_fisica_otro" placeholder="Ej. Sede Central / Dependencia">
            </div>
            <div class="col-md-4">
              <label for="editar-ubicacion_topografica" class="form-label fw-semibold">Ubicación Topográfica</label>
              <input type="text" class="form-control" id="editar-ubicacion_topografica" name="ubicacion_topografica" placeholder="Ej. Sala 3, vitrina 5">
            </div>
            <div class="col-md-4">
              <label for="editar-estado_conservacion" class="form-label fw-semibold">Estado de Conservación</label>
              <select class="form-select" id="editar-estado_conservacion" name="estado_conservacion">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEstadoConservacion()) ?>
              </select>
            </div>
          </div>

          <!-- Detalle y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Detalles y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-6">
              <label for="editar-descripcion" class="form-label fw-semibold">Descripción</label>
              <textarea class="form-control" id="editar-descripcion" name="descripcion" rows="3"></textarea>
            </div>
            <div class="col-md-6">
              <label for="editar-observaciones" class="form-label fw-semibold">Observaciones</label>
              <textarea class="form-control" id="editar-observaciones" name="observaciones" rows="3"></textarea>
            </div>
          </div>

          <!-- Documentación de Respaldo PDF (Opcional) -->
          <h6 class="text-primary fw-bold mt-4 mb-3 border-bottom pb-2">
            <i class="bx bxs-file-pdf text-danger me-1"></i>Documentación de Respaldo (Opcional)
          </h6>
          <input type="hidden" id="editar-documento_respaldo_actual" name="documento_respaldo_actual">
          <div id="editar-doc-actual-box" class="d-none mb-3 p-2 px-3 rounded border border-danger-subtle bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center text-truncate">
              <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
              <div>
                <div class="small fw-semibold text-dark">Documento PDF actual</div>
                <small class="text-muted font-monospace" id="editar-doc-actual-nombre"></small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <a href="#" target="_blank" rel="noopener" id="editar-doc-actual-ver" class="btn btn-sm btn-outline-danger fw-semibold">
                <i class="bx bx-show me-1"></i>Ver PDF
              </a>
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="editar-eliminar-documento" name="eliminar_documento_respaldo" value="1">
                <label class="form-check-label small text-danger fw-semibold" for="editar-eliminar-documento">Eliminar actual</label>
              </div>
            </div>
          </div>
          <div class="mb-2">
            <label for="editar-documento_respaldo" class="form-label fw-semibold">
              Archivo de compra, donación, comodato u otro comprobante <span class="badge bg-light text-muted border ms-1 fw-normal">Solo PDF &bull; Opcional</span>
            </label>
            <div class="input-group">
              <span class="input-group-text bg-danger-subtle text-danger"><i class="bx bxs-file-pdf"></i></span>
              <input type="file" id="editar-documento_respaldo" name="documento_respaldo" class="form-control" accept="application/pdf,.pdf">
              <button type="button" class="btn btn-outline-secondary d-none" id="editar-btn-quitar-doc" title="Quitar archivo seleccionado">
                <i class="bx bx-x"></i> Quitar
              </button>
            </div>
            <div class="form-text text-muted">Opcional. Subir un nuevo PDF reemplazará el documento actual (máximo 20 MB).</div>
            <div id="editar-doc-nuevo-preview" class="d-none mt-2 p-2 px-3 rounded border border-danger-subtle bg-light d-flex align-items-center justify-content-between">
              <div class="d-flex align-items-center text-truncate">
                <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
                <span id="editar-doc-nuevo-nombre" class="fw-semibold text-dark text-truncate"></span>
              </div>
              <span id="editar-doc-nuevo-tamano" class="badge bg-secondary ms-2"></span>
            </div>
          </div>

        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="bx bx-x me-1"></i>Cancelar
          </button>
          <button type="submit" class="btn btn-primary">
            <i class="bx bx-save me-1"></i>Guardar cambios
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Modal para editar pieza de acervo arqueológico -->
<?php if (user_can_edit_acervo('arqueologico') || user_can('registrar_acervo_arqueologico')): ?>
<div class="modal fade" id="modalEditarPiezaArq" tabindex="-1" aria-labelledby="modalEditarPiezaArqLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalEditarPiezaArqLabel">
          <i class="bx bx-edit me-2"></i>Editar Pieza Arqueológica
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form id="formEditarPiezaArq">
        <div class="modal-body p-4">
          <input type="hidden" id="editar-arq-id" name="id">
          <input type="hidden" id="editar-arq-fotografia_actual" name="fotografia_actual">

          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12 container-preview-image">
              <label for="editar-arq-fotografia" class="form-label fw-semibold">Fotografía de la Pieza Arqueológica</label>
              <input type="file" id="editar-arq-fotografia" accept="image/*" class="input-file form-control mb-2" name="fotografia">
              <div class="card shadow-sm text-center p-3 border rounded preview-clickable preview-container-edit d-flex flex-column justify-content-center align-items-center bg-light" id="editar-arq-previewContainer" style="min-height: 220px; border-style: dashed !important;">
                <i class="bx bx-image fs-1 text-muted" id="editar-arq-previewIcon"></i>
                <p id="editar-arq-previewText" class="mt-2 text-muted mb-0">No hay imagen seleccionada</p>
              </div>
            </div>
          </div>

          <!-- Identificación y Control -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Control
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control <span class="text-danger">*</span></label>
              <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_arq_es_sicopa" id="editar_arq_es_sicopa_0" value="0" checked>
                  <label class="form-check-label fw-semibold text-dark" for="editar_arq_es_sicopa_0">
                    <i class="bx bx-clipboard me-1 text-secondary"></i> Control Interno
                  </label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_arq_es_sicopa" id="editar_arq_es_sicopa_1" value="1">
                  <label class="form-check-label fw-semibold text-dark" for="editar_arq_es_sicopa_1">
                    <i class="bx bx-check-shield me-1 text-primary"></i> SICOPA
                  </label>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-codigo_interno" class="form-label fw-semibold">Código Interno</label>
              <input type="text" class="form-control" id="editar-arq-codigo_interno" name="codigo_interno">
            </div>
            <div class="col-md-4">
              <label for="editar-arq-no_inventario_scyt" class="form-label fw-semibold">No. Inventario SCYT</label>
              <input type="text" class="form-control" id="editar-arq-no_inventario_scyt" name="no_inventario_scyt">
            </div>
            <div class="col-md-4">
              <label for="editar-arq-no_registro_inah" class="form-label fw-semibold">No. Registro INAH</label>
              <input type="text" class="form-control" id="editar-arq-no_registro_inah" name="no_registro_inah">
            </div>
            <div class="col-md-6">
              <label for="editar-arq-nombre_titulo_pieza" class="form-label fw-semibold">Nombre / Título de la Pieza</label>
              <input type="text" class="form-control" id="editar-arq-nombre_titulo_pieza" name="nombre_titulo_pieza">
            </div>
            <div class="col-md-3">
              <label for="editar-arq-numero_pieza_por_lote" class="form-label fw-semibold">Pieza por Lote</label>
              <input type="text" class="form-control" id="editar-arq-numero_pieza_por_lote" name="numero_pieza_por_lote">
            </div>
            <div class="col-md-3">
              <label for="editar-arq-otros" class="form-label fw-semibold">Otros Registros</label>
              <input type="text" class="form-control" id="editar-arq-otros" name="otros">
            </div>
          </div>

          <!-- Contexto Cultural y Procedencia -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-world me-1"></i>Contexto Cultural y Procedencia
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-arq-epoca" class="form-label fw-semibold">Época</label>
              <select class="form-select" id="editar-arq-epoca" name="epoca">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEpocas()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-procedencia" class="form-label fw-semibold">Procedencia</label>
              <input type="text" class="form-control" id="editar-arq-procedencia" name="procedencia">
            </div>
            <div class="col-md-4">
              <label for="editar-arq-obtencion" class="form-label fw-semibold">Forma de Obtención</label>
              <input type="text" class="form-control" id="editar-arq-obtencion" name="obtencion">
            </div>
          </div>

          <!-- Técnica, Material y Morfología -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-cube me-1"></i>Técnica, Material y Morfología
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-arq-tecnica_manufactura" class="form-label fw-semibold">Técnica de Manufactura</label>
              <select class="form-select" id="editar-arq-tecnica_manufactura" name="tecnica_manufactura">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesTecnicasManufacturaArqueologico()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-tecnica_decorativa" class="form-label fw-semibold">Técnica Decorativa</label>
              <select class="form-select" id="editar-arq-tecnica_decorativa" name="tecnica_decorativa">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesTecnicasDecorativasArqueologico()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-material" class="form-label fw-semibold">Material</label>
              <select class="form-select" id="editar-arq-material" name="material">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesMaterialesArqueologico()) ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="editar-arq-forma" class="form-label fw-semibold">Forma</label>
              <select class="form-select" id="editar-arq-forma" name="forma">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesFormasArqueologico()) ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="editar-arq-medidas" class="form-label fw-semibold">Medidas (cm)</label>
              <input type="text" class="form-control" id="editar-arq-medidas" name="medidas">
            </div>
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-arq-ubicacion_fisica" class="form-label fw-semibold">Ubicación Física</label>
              <select class="form-select select-editar-ubicacion_fisica" id="editar-arq-ubicacion_fisica" name="ubicacion_fisica">
                <option value="">Seleccione ubicación...</option>
                <?php if (!empty($d->museos)): foreach ($d->museos as $m): ?>
                  <option value="<?php echo htmlspecialchars($m); ?>"><?php echo htmlspecialchars($m); ?></option>
                <?php endforeach; endif; ?>
                <option value="Otro">Otro (Especificar sede externa o dependencia)</option>
              </select>
            </div>
            <div class="col-md-4 container-editar-arq-ubicacion_otro" id="container-editar-arq-ubicacion_otro" style="display: none;">
              <label for="editar-arq-ubicacion_fisica_otro" class="form-label fw-semibold">Sede o Dependencia Externa</label>
              <input type="text" class="form-control" id="editar-arq-ubicacion_fisica_otro" name="ubicacion_fisica_otro" placeholder="Ej. Sede Central / Dependencia">
            </div>
            <div class="col-md-4">
              <label for="editar-arq-ubicacion_topografica" class="form-label fw-semibold">Ubicación Topográfica</label>
              <input type="text" class="form-control" id="editar-arq-ubicacion_topografica" name="ubicacion_topografica" placeholder="Ej. Sala 3, vitrina 5">
            </div>
            <div class="col-md-4">
              <label for="editar-arq-estado_conservacion" class="form-label fw-semibold">Estado de Conservación</label>
              <select class="form-select" id="editar-arq-estado_conservacion" name="estado_conservacion">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEstadoConservacion()) ?>
              </select>
            </div>
          </div>

          <!-- Detalles, Representación y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Descripción y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-4">
              <label for="editar-arq-descripcion" class="form-label fw-semibold">Descripción</label>
              <textarea class="form-control" id="editar-arq-descripcion" name="descripcion" rows="3"></textarea>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-representacion" class="form-label fw-semibold">Representación</label>
              <textarea class="form-control" id="editar-arq-representacion" name="representacion" rows="3"></textarea>
            </div>
            <div class="col-md-4">
              <label for="editar-arq-observaciones" class="form-label fw-semibold">Observaciones</label>
              <textarea class="form-control" id="editar-arq-observaciones" name="observaciones" rows="3"></textarea>
            </div>
          </div>

          <!-- Documentación de Respaldo PDF (Opcional) -->
          <h6 class="text-primary fw-bold mt-4 mb-3 border-bottom pb-2">
            <i class="bx bxs-file-pdf text-danger me-1"></i>Documentación de Respaldo (Opcional)
          </h6>
          <input type="hidden" id="editar-arq-documento_respaldo_actual" name="documento_respaldo_actual">
          <div id="editar-arq-doc-actual-box" class="d-none mb-3 p-2 px-3 rounded border border-danger-subtle bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center text-truncate">
              <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
              <div>
                <div class="small fw-semibold text-dark">Documento PDF actual</div>
                <small class="text-muted font-monospace" id="editar-arq-doc-actual-nombre"></small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <a href="#" target="_blank" rel="noopener" id="editar-arq-doc-actual-ver" class="btn btn-sm btn-outline-danger fw-semibold">
                <i class="bx bx-show me-1"></i>Ver PDF
              </a>
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="editar-arq-eliminar-documento" name="eliminar_documento_respaldo" value="1">
                <label class="form-check-label small text-danger fw-semibold" for="editar-arq-eliminar-documento">Eliminar actual</label>
              </div>
            </div>
          </div>
          <div class="mb-2">
            <label for="editar-arq-documento_respaldo" class="form-label fw-semibold">
              Archivo de compra, donación, comodato u otro comprobante <span class="badge bg-light text-muted border ms-1 fw-normal">Solo PDF &bull; Opcional</span>
            </label>
            <div class="input-group">
              <span class="input-group-text bg-danger-subtle text-danger"><i class="bx bxs-file-pdf"></i></span>
              <input type="file" id="editar-arq-documento_respaldo" name="documento_respaldo" class="form-control" accept="application/pdf,.pdf">
              <button type="button" class="btn btn-outline-secondary d-none" id="editar-arq-btn-quitar-doc" title="Quitar archivo seleccionado">
                <i class="bx bx-x"></i> Quitar
              </button>
            </div>
            <div class="form-text text-muted">Opcional. Subir un nuevo PDF reemplazará el documento actual (máximo 20 MB).</div>
            <div id="editar-arq-doc-nuevo-preview" class="d-none mt-2 p-2 px-3 rounded border border-danger-subtle bg-light d-flex align-items-center justify-content-between">
              <div class="d-flex align-items-center text-truncate">
                <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
                <span id="editar-arq-doc-nuevo-nombre" class="fw-semibold text-dark text-truncate"></span>
              </div>
              <span id="editar-arq-doc-nuevo-tamano" class="badge bg-secondary ms-2"></span>
            </div>
          </div>

        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="bx bx-x me-1"></i>Cancelar
          </button>
          <button type="submit" class="btn btn-primary">
            <i class="bx bx-save me-1"></i>Guardar cambios
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Modal para editar pieza de acervo numismático -->
<?php if (user_can_edit_acervo('numismatica') || user_can('registrar_acervo_numismatica')): ?>
<div class="modal fade" id="modalEditarPiezaNum" tabindex="-1" aria-labelledby="modalEditarPiezaNumLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="modalEditarPiezaNumLabel">
          <i class="bx bx-edit me-2"></i>Editar Pieza Numismática
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form id="formEditarPiezaNum">
        <div class="modal-body p-4">
          <input type="hidden" id="editar-num-id" name="id">
          <input type="hidden" id="editar-num-fotografia_actual" name="fotografia_actual">

          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12 container-preview-image">
              <label for="editar-num-fotografia" class="form-label fw-semibold">Fotografía de la Pieza Numismática</label>
              <input type="file" id="editar-num-fotografia" accept="image/*" class="input-file form-control mb-2" name="fotografia">
              <div class="card shadow-sm text-center p-3 border rounded preview-clickable preview-container-edit d-flex flex-column justify-content-center align-items-center bg-light" id="editar-num-previewContainer" style="min-height: 220px; border-style: dashed !important;">
                <i class="bx bx-image fs-1 text-muted" id="editar-num-previewIcon"></i>
                <p id="editar-num-previewText" class="mt-2 text-muted mb-0">No hay imagen seleccionada</p>
              </div>
            </div>
          </div>

          <!-- Identificación y Datación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Datación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control <span class="text-danger">*</span></label>
              <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_num_es_sicopa" id="editar_num_es_sicopa_0" value="0" checked>
                  <label class="form-check-label fw-semibold text-dark" for="editar_num_es_sicopa_0">
                    <i class="bx bx-clipboard me-1 text-secondary"></i> Control Interno
                  </label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_num_es_sicopa" id="editar_num_es_sicopa_1" value="1">
                  <label class="form-check-label fw-semibold text-dark" for="editar_num_es_sicopa_1">
                    <i class="bx bx-check-shield me-1 text-primary"></i> SICOPA
                  </label>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <label for="editar-num-codigo_interno" class="form-label fw-semibold">Código Interno</label>
              <input type="text" class="form-control" id="editar-num-codigo_interno" name="codigo_interno">
            </div>
            <div class="col-md-4">
              <label for="editar-num-no_inventario" class="form-label fw-semibold">Número de Inventario</label>
              <input type="text" class="form-control" id="editar-num-no_inventario" name="no_inventario">
            </div>
            <div class="col-md-4">
              <label for="editar-num-tipo_obra" class="form-label fw-semibold">Tipo de Acervo Numismático</label>
              <select class="form-select" id="editar-num-tipo_obra" name="tipo_obra">
                <option value="" hidden>Seleccione tipo...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesTiposNumismatica()) ?>
              </select>
            </div>
            <div class="col-md-4">
              <label for="editar-num-denominacion" class="form-label fw-semibold">Denominación</label>
              <input type="text" class="form-control" id="editar-num-denominacion" name="denominacion">
            </div>
            <div class="col-md-4">
              <label for="editar-num-ensayador" class="form-label fw-semibold">Ensayador</label>
              <input type="text" class="form-control" id="editar-num-ensayador" name="ensayador">
            </div>
            <div class="col-md-4">
              <label for="editar-num-fecha_epoca" class="form-label fw-semibold">Época</label>
              <select class="form-select" id="editar-num-fecha_epoca" name="fecha_epoca">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEpocas()) ?>
              </select>
            </div>
          </div>

          <!-- Técnica, Material y Dimensiones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-coin me-1"></i>Técnica, Material y Dimensiones
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="editar-num-tecnica" class="form-label fw-semibold">Técnica de Manufactura</label>
              <select class="form-select" id="editar-num-tecnica" name="tecnica">
                <?= renderizarOpcionesSelect(obtenerOpcionesTecnicasNumismatica()) ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="editar-num-material" class="form-label fw-semibold">Material</label>
              <select class="form-select" id="editar-num-material" name="material">
                <?= renderizarOpcionesSelect(obtenerOpcionesMaterialesNumismatica()) ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold d-block">Tipo de Dimensiones</label>
              <div class="d-flex align-items-center gap-3 mt-1">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_tipo_dimension_num" id="editar_num_dimension_tridimensional" value="tridimensional" checked>
                  <label class="form-check-label fw-semibold" for="editar_num_dimension_tridimensional">Tridimensional</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="editar_tipo_dimension_num" id="editar_num_dimension_bidimensional" value="bidimensional">
                  <label class="form-check-label fw-semibold" for="editar_num_dimension_bidimensional">Bidimensional</label>
                </div>
              </div>
            </div>
            <div class="col-md-6" id="container-editar-num-cm" style="display: none;">
              <label for="editar-num-cm" class="form-label fw-semibold">Centímetros (Bidimensional)</label>
              <input type="text" class="form-control" id="editar-num-cm" name="cm" placeholder="Ej. 15.5 x 6.5 cm">
            </div>
            <div class="col-md-6" id="container-editar-num-medidas">
              <label for="editar-num-medidas" class="form-label fw-semibold">Medidas (Tridimensional)</label>
              <input type="text" class="form-control" id="editar-num-medidas" name="medidas" placeholder="Ej. Diámetro: 38 mm, Grosor: 2.5 mm">
            </div>
            <input type="hidden" id="editar-num-dimensiones" name="dimensiones">
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label for="editar-num-ubicacion_fisica" class="form-label fw-semibold">Ubicación Física</label>
              <select class="form-select select-editar-ubicacion_fisica" id="editar-num-ubicacion_fisica" name="ubicacion_fisica">
                <option value="">Seleccione ubicación...</option>
                <?php if (!empty($d->museos)): foreach ($d->museos as $m): ?>
                  <option value="<?php echo htmlspecialchars($m); ?>"><?php echo htmlspecialchars($m); ?></option>
                <?php endforeach; endif; ?>
                <option value="Otro">Otro (Especificar sede externa o dependencia)</option>
              </select>
            </div>
            <div class="col-md-4 container-editar-num-ubicacion_otro" id="container-editar-num-ubicacion_otro" style="display: none;">
              <label for="editar-num-ubicacion_fisica_otro" class="form-label fw-semibold">Sede Externa / Dependencia</label>
              <input type="text" class="form-control" id="editar-num-ubicacion_fisica_otro" name="ubicacion_fisica_otro" placeholder="Ej. Sede Central / Dependencia">
            </div>
            <div class="col-md-4">
              <label for="editar-num-ubicacion_topografica" class="form-label fw-semibold">Ubicación Topográfica</label>
              <input type="text" class="form-control" id="editar-num-ubicacion_topografica" name="ubicacion_topografica" placeholder="Ej. Sala 3, vitrina 5">
            </div>
            <div class="col-md-4">
              <label for="editar-num-estado_conservacion" class="form-label fw-semibold">Estado de Conservación</label>
              <select class="form-select" id="editar-num-estado_conservacion" name="estado_conservacion">
                <option value="" hidden>Seleccione...</option>
                <?= renderizarOpcionesSelect(obtenerOpcionesEstadoConservacion()) ?>
              </select>
            </div>
          </div>

          <!-- Descripciones de Caras y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Descripciones de Caras y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-4">
              <label for="editar-num-descripcion_cara_a" class="form-label fw-semibold">Descripción Cara A</label>
              <textarea class="form-control" id="editar-num-descripcion_cara_a" name="descripcion_cara_a" rows="3"></textarea>
            </div>
            <div class="col-md-4">
              <label for="editar-num-descripcion_cara_b" class="form-label fw-semibold">Descripción Cara B</label>
              <textarea class="form-control" id="editar-num-descripcion_cara_b" name="descripcion_cara_b" rows="3"></textarea>
            </div>
            <div class="col-md-4">
              <label for="editar-num-observaciones" class="form-label fw-semibold">Observaciones</label>
              <textarea class="form-control" id="editar-num-observaciones" name="observaciones" rows="3"></textarea>
            </div>
          </div>

          <!-- Documentación de Respaldo PDF (Opcional) -->
          <h6 class="text-primary fw-bold mt-4 mb-3 border-bottom pb-2">
            <i class="bx bxs-file-pdf text-danger me-1"></i>Documentación de Respaldo (Opcional)
          </h6>
          <input type="hidden" id="editar-num-documento_respaldo_actual" name="documento_respaldo_actual">
          <div id="editar-num-doc-actual-box" class="d-none mb-3 p-2 px-3 rounded border border-danger-subtle bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center text-truncate">
              <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
              <div>
                <div class="small fw-semibold text-dark">Documento PDF actual</div>
                <small class="text-muted font-monospace" id="editar-num-doc-actual-nombre"></small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <a href="#" target="_blank" rel="noopener" id="editar-num-doc-actual-ver" class="btn btn-sm btn-outline-danger fw-semibold">
                <i class="bx bx-show me-1"></i>Ver PDF
              </a>
              <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="editar-num-eliminar-documento" name="eliminar_documento_respaldo" value="1">
                <label class="form-check-label small text-danger fw-semibold" for="editar-num-eliminar-documento">Eliminar actual</label>
              </div>
            </div>
          </div>
          <div class="mb-2">
            <label for="editar-num-documento_respaldo" class="form-label fw-semibold">
              Archivo de compra, donación, comodato u otro comprobante <span class="badge bg-light text-muted border ms-1 fw-normal">Solo PDF &bull; Opcional</span>
            </label>
            <div class="input-group">
              <span class="input-group-text bg-danger-subtle text-danger"><i class="bx bxs-file-pdf"></i></span>
              <input type="file" id="editar-num-documento_respaldo" name="documento_respaldo" class="form-control" accept="application/pdf,.pdf">
              <button type="button" class="btn btn-outline-secondary d-none" id="editar-num-btn-quitar-doc" title="Quitar archivo seleccionado">
                <i class="bx bx-x"></i> Quitar
              </button>
            </div>
            <div class="form-text text-muted">Opcional. Subir un nuevo PDF reemplazará el documento actual (máximo 20 MB).</div>
            <div id="editar-num-doc-nuevo-preview" class="d-none mt-2 p-2 px-3 rounded border border-danger-subtle bg-light d-flex align-items-center justify-content-between">
              <div class="d-flex align-items-center text-truncate">
                <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
                <span id="editar-num-doc-nuevo-nombre" class="fw-semibold text-dark text-truncate"></span>
              </div>
              <span id="editar-num-doc-nuevo-tamano" class="badge bg-secondary ms-2"></span>
            </div>
          </div>

        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="bx bx-x me-1"></i>Cancelar
          </button>
          <button type="submit" class="btn btn-primary">
            <i class="bx bx-save me-1"></i>Guardar cambios
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Modal para ver detalles de la pieza -->
<div class="modal fade" id="modalVerPieza" tabindex="-1" aria-labelledby="modalVerPiezaLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header bg-light">
        <h5 class="modal-title fw-bold text-primary" id="modalVerPiezaLabel">
          <i class="bx bx-show me-2"></i>Ver Detalles de la Pieza
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body p-4">

        <!-- VISTA: ACERVO GENERAL -->
        <div id="ver-seccion-general" style="display: none;">
          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold">Fotografía de la Pieza</label>
              <div class="card shadow-sm text-center p-3 border rounded d-flex flex-column justify-content-center align-items-center bg-light" style="min-height: 220px;">
                <img id="ver-gen-imagen" src="" alt="Fotografía" class="img-fluid rounded" style="max-height: 260px; object-fit: contain; display: none;">
                <div id="ver-gen-no-imagen" class="text-muted p-4">
                  <i class="bx bx-image fs-1 d-block mb-1"></i>
                  <span>No hay imagen seleccionada</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Identificación y Control -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Control
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control</label>
              <span id="ver-gen-es_sicopa" class="badge bg-secondary px-3 py-2">Control Interno</span>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Código Interno</label>
              <div class="form-control bg-light" id="ver-gen-codigo_interno">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">No. Inventario</label>
              <div class="form-control bg-light" id="ver-gen-no_inventario">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Nombre / Título de la Pieza</label>
              <div class="form-control bg-light" id="ver-gen-nombre">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Tipo de Obra</label>
              <div class="form-control bg-light" id="ver-gen-tipo">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Lote</label>
              <div class="form-control bg-light" id="ver-gen-lote">-</div>
            </div>
          </div>

          <!-- Autoría, Datación y Origen -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-user me-1"></i>Autoría, Datación y Origen
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-3">
              <label class="form-label fw-semibold">Autor</label>
              <div class="form-control bg-light" id="ver-gen-autor">-</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Año</label>
              <div class="form-control bg-light" id="ver-gen-anio">-</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Época</label>
              <div class="form-control bg-light" id="ver-gen-epoca">-</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Origen</label>
              <div class="form-control bg-light" id="ver-gen-origen">-</div>
            </div>
          </div>

          <!-- Técnica, Material y Dimensiones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-cube me-1"></i>Técnica, Material y Dimensiones
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Técnica</label>
              <div class="form-control bg-light" id="ver-gen-tecnica">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Material</label>
              <div class="form-control bg-light" id="ver-gen-material">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Peso</label>
              <div class="form-control bg-light" id="ver-gen-peso">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Centímetros (Bidimensional)</label>
              <div class="form-control bg-light" id="ver-gen-cm">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Medidas (Tridimensional)</label>
              <div class="form-control bg-light" id="ver-gen-medidas">-</div>
            </div>
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Ubicación Física</label>
              <div class="form-control bg-light" id="ver-gen-ubicacion_fisica">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Ubicación Topográfica</label>
              <div class="form-control bg-light" id="ver-gen-ubicacion_topografica">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Estado de Conservación</label>
              <div class="form-control bg-light" id="ver-gen-estado_conservacion">-</div>
            </div>
          </div>

          <!-- Descripción y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Descripción y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold">Descripción</label>
              <div class="form-control bg-light" id="ver-gen-descripcion" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Observaciones</label>
              <div class="form-control bg-light" id="ver-gen-observaciones" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
          </div>
        </div>


        <!-- VISTA: ACERVO ARQUEOLÓGICO -->
        <div id="ver-seccion-arq" style="display: none;">
          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold">Fotografía de la Pieza Arqueológica</label>
              <div class="card shadow-sm text-center p-3 border rounded d-flex flex-column justify-content-center align-items-center bg-light" style="min-height: 220px;">
                <img id="ver-arq-imagen" src="" alt="Fotografía Arqueológica" class="img-fluid rounded" style="max-height: 260px; object-fit: contain; display: none;">
                <div id="ver-arq-no-imagen" class="text-muted p-4">
                  <i class="bx bx-image fs-1 d-block mb-1"></i>
                  <span>No hay imagen seleccionada</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Identificación y Control -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Control
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control</label>
              <span id="ver-arq-es_sicopa" class="badge bg-secondary px-3 py-2">Control Interno</span>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Código Interno</label>
              <div class="form-control bg-light" id="ver-arq-codigo_interno">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">No. Inventario SCYT</label>
              <div class="form-control bg-light" id="ver-arq-no_inventario_scyt">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">No. Registro INAH</label>
              <div class="form-control bg-light" id="ver-arq-no_registro_inah">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Nombre / Título de la Pieza</label>
              <div class="form-control bg-light" id="ver-arq-nombre_titulo_pieza">-</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Pieza por Lote</label>
              <div class="form-control bg-light" id="ver-arq-numero_pieza_por_lote">-</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Otros Registros</label>
              <div class="form-control bg-light" id="ver-arq-otros">-</div>
            </div>
          </div>

          <!-- Contexto Cultural y Procedencia -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-world me-1"></i>Contexto Cultural y Procedencia
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Época</label>
              <div class="form-control bg-light" id="ver-arq-epoca">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Procedencia</label>
              <div class="form-control bg-light" id="ver-arq-procedencia">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Forma de Obtención</label>
              <div class="form-control bg-light" id="ver-arq-obtencion">-</div>
            </div>
          </div>

          <!-- Técnica, Material y Morfología -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-cube me-1"></i>Técnica, Material y Morfología
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Técnica de Manufactura</label>
              <div class="form-control bg-light" id="ver-arq-tecnica_manufactura">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Técnica Decorativa</label>
              <div class="form-control bg-light" id="ver-arq-tecnica_decorativa">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Material</label>
              <div class="form-control bg-light" id="ver-arq-material">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Forma</label>
              <div class="form-control bg-light" id="ver-arq-forma">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Medidas (cm)</label>
              <div class="form-control bg-light" id="ver-arq-medidas">-</div>
            </div>
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Ubicación Física</label>
              <div class="form-control bg-light" id="ver-arq-ubicacion_fisica">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Ubicación Topográfica</label>
              <div class="form-control bg-light" id="ver-arq-ubicacion_topografica">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Estado de Conservación</label>
              <div class="form-control bg-light" id="ver-arq-estado_conservacion">-</div>
            </div>
          </div>

          <!-- Descripción y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Descripción y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Descripción</label>
              <div class="form-control bg-light" id="ver-arq-descripcion" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Representación</label>
              <div class="form-control bg-light" id="ver-arq-representacion" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Observaciones</label>
              <div class="form-control bg-light" id="ver-arq-observaciones" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
          </div>
        </div>


        <!-- VISTA: ACERVO NUMISMÁTICO -->
        <div id="ver-seccion-num" style="display: none;">
          <!-- Fotografía a todo lo ancho arriba -->
          <div class="row mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold">Fotografía de la Pieza Numismática</label>
              <div class="card shadow-sm text-center p-3 border rounded d-flex flex-column justify-content-center align-items-center bg-light" style="min-height: 220px;">
                <img id="ver-num-imagen" src="" alt="Fotografía Numismática" class="img-fluid rounded" style="max-height: 260px; object-fit: contain; display: none;">
                <div id="ver-num-no-imagen" class="text-muted p-4">
                  <i class="bx bx-image fs-1 d-block mb-1"></i>
                  <span>No hay imagen seleccionada</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Identificación y Datación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-info-circle me-1"></i>Identificación y Datación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12">
              <label class="form-label fw-semibold d-block">Tipo de Control</label>
              <span id="ver-num-es_sicopa" class="badge bg-secondary px-3 py-2">Control Interno</span>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Código Interno</label>
              <div class="form-control bg-light" id="ver-num-codigo_interno">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Número de Inventario</label>
              <div class="form-control bg-light" id="ver-num-no_inventario">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Tipo de Acervo Numismático</label>
              <div class="form-control bg-light" id="ver-num-tipo_obra">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Denominación</label>
              <div class="form-control bg-light" id="ver-num-denominacion">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Ensayador</label>
              <div class="form-control bg-light" id="ver-num-ensayador">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Época</label>
              <div class="form-control bg-light" id="ver-num-fecha_epoca">-</div>
            </div>
          </div>

          <!-- Técnica, Material y Dimensiones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-coin me-1"></i>Técnica, Material y Dimensiones
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label class="form-label fw-semibold">Técnica de Manufactura</label>
              <div class="form-control bg-light" id="ver-num-tecnica">-</div>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Material</label>
              <div class="form-control bg-light" id="ver-num-material">-</div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Tipo de Dimensiones</label>
              <div class="form-control bg-light d-flex align-items-center" id="ver-num-tipo_dimension" style="height: auto; min-height: 38px;">
                <span class="badge bg-primary px-2 py-1" id="ver-num-tipo_dimension_badge">Tridimensional</span>
              </div>
            </div>
            <div class="col-12 col-md-6" id="ver-num-container-cm">
              <label class="form-label fw-semibold" id="ver-num-cm-label">Centímetros (Bidimensional)</label>
              <div class="form-control bg-light text-break" id="ver-num-cm" style="height: auto; min-height: 38px; word-break: break-word;">-</div>
            </div>
            <div class="col-12 col-md-6" id="ver-num-container-medidas">
              <label class="form-label fw-semibold" id="ver-num-medidas-label">Medidas (Tridimensional)</label>
              <div class="form-control bg-light text-break" id="ver-num-medidas" style="height: auto; min-height: 38px; word-break: break-word;">-</div>
            </div>
            <!-- Campo oculto para compatibilidad retroactiva -->
            <input type="hidden" id="ver-num-dimensiones">
          </div>

          <!-- Ubicación y Estado de Conservación -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-map-pin me-1"></i>Ubicación y Estado de Conservación
          </h6>
          <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Ubicación Física</label>
              <div class="form-control bg-light text-break" id="ver-num-ubicacion_fisica" style="height: auto; min-height: 38px; word-break: break-word;">-</div>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Ubicación Topográfica</label>
              <div class="form-control bg-light text-break" id="ver-num-ubicacion_topografica" style="height: auto; min-height: 38px; word-break: break-word;">-</div>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Estado de Conservación</label>
              <div class="form-control bg-light text-break" id="ver-num-estado_conservacion" style="height: auto; min-height: 38px; word-break: break-word;">-</div>
            </div>
          </div>

          <!-- Descripciones de Caras y Observaciones -->
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bx-detail me-1"></i>Descripciones de Caras y Observaciones
          </h6>
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label fw-semibold">Descripción Anverso (Cara A)</label>
              <div class="form-control bg-light" id="ver-num-descripcion_cara_a" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Descripción Reverso (Cara B)</label>
              <div class="form-control bg-light" id="ver-num-descripcion_cara_b" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Observaciones</label>
              <div class="form-control bg-light" id="ver-num-observaciones" style="min-height: 80px; white-space: pre-wrap;">-</div>
            </div>
          </div>
        </div>

        <!-- Documentación de Respaldo PDF (Compartido para los 3 acervos) -->
        <div id="ver-seccion-documento-respaldo" class="mt-4 pt-3 border-top">
          <h6 class="text-primary fw-bold mb-3 border-bottom pb-2">
            <i class="bx bxs-file-pdf text-danger me-1"></i>Documentación de Respaldo (Compra, Donación, etc.)
          </h6>
          <div id="ver-doc-con-archivo" class="d-none p-3 rounded border border-danger-subtle bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center text-truncate">
              <i class="bx bxs-file-pdf text-danger fs-3 me-2"></i>
              <div>
                <div class="fw-semibold text-dark">Documento probatorio adjunto (PDF)</div>
                <small class="text-muted font-monospace" id="ver-doc-nombre-archivo"></small>
              </div>
            </div>
            <div class="d-flex gap-2">
              <a href="#" target="_blank" rel="noopener" id="ver-doc-btn-ver" class="btn btn-sm btn-outline-danger fw-semibold">
                <i class="bx bx-show me-1"></i>Ver PDF
              </a>
              <a href="#" download id="ver-doc-btn-descargar" class="btn btn-sm btn-danger fw-semibold">
                <i class="bx bx-download me-1"></i>Descargar PDF
              </a>
            </div>
          </div>
          <div id="ver-doc-sin-archivo" class="text-muted small fst-italic">
            Sin documento de respaldo PDF adjunto.
          </div>
        </div>

      </div>
      <div class="modal-footer bg-light d-flex justify-content-between align-items-center">
        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="btn-ver-abrir-ficha" style="display: none;">
          <i class="bx bxs-file-pdf me-1"></i> Ver Ficha Técnica PDF
        </button>
        <button type="button" class="btn btn-secondary px-4 ms-auto" data-bs-dismiss="modal">
          <i class="bx bx-x me-1"></i>Cerrar
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Visor de Ficha Técnica Oficial (PDF sin descarga forzada) -->
<style>
  #modalVisorFichaTecnica {
    z-index: 1065 !important;
  }
  .modal-backdrop + .modal-backdrop {
    z-index: 1060 !important;
  }
</style>
<div class="modal fade" id="modalVisorFichaTecnica" tabindex="-1" aria-labelledby="modalVisorFichaTecnicaLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 92%;">
    <div class="modal-content shadow-lg border-0">
      <div class="modal-header bg-primary text-white py-2 px-3 d-flex align-items-center justify-content-between">
        <h6 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="modalVisorFichaTecnicaLabel">
          <i class="bx bxs-file-pdf fs-5"></i>
          <span id="visor-ficha-titulo">Ficha Técnica Oficial</span>
        </h6>
        <div class="d-flex align-items-center gap-2">
          <a href="#" id="btn-descargar-ficha-visor" class="btn btn-light btn-sm fw-bold shadow-sm" download>
            <i class="bx bx-download me-1 text-primary"></i> Descargar Ficha PDF
          </a>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
      </div>
      <div class="modal-body p-0 position-relative" style="min-height: 550px; max-height: 82vh; overflow: hidden; background-color: #f8f9fa;">
        <!-- Indicador de Carga (overlay sobre el iframe) -->
        <div id="visor-ficha-loading" class="position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center text-dark bg-light" style="z-index: 5;">
          <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;"></div>
          <span class="fs-6 fw-bold text-gray-800">Generando Ficha Técnica PDF...</span>
          <small class="text-muted">Preparando documento oficial en el visor</small>
        </div>

        <!-- Contenedor PDF -->
        <div id="visor-ficha-container-pdf" class="w-100 h-100" style="min-height: 550px;">
          <iframe id="visor-ficha-iframe" src="" class="w-100 border-0 bg-white d-block" style="height: 78vh; min-height: 550px;" allowfullscreen></iframe>
        </div>
      </div>
      <div class="modal-footer bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <div class="small text-muted">
          <i class="bx bx-check-shield text-success me-1"></i> Ficha técnica oficial generada por SIPAC
        </div>
        <div class="d-flex gap-2">
          <a href="#" id="btn-abrir-ficha-pestana" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">
            <i class="bx bx-link-external me-1"></i> Abrir en Pestaña Nueva
          </a>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  window.permisosAcervo = {
    general: {
      editar: <?php echo user_can('editar_acervo_general') ? 'true' : 'false'; ?>,
      eliminar: <?php echo user_can('eliminar_acervo_general') ? 'true' : 'false'; ?>
    },
    arqueologico: {
      editar: <?php echo user_can('editar_acervo_arqueologico') ? 'true' : 'false'; ?>,
      eliminar: <?php echo user_can('eliminar_acervo_arqueologico') ? 'true' : 'false'; ?>
    },
    numismatica: {
      editar: <?php echo user_can('editar_acervo_numismatica') ? 'true' : 'false'; ?>,
      eliminar: <?php echo user_can('eliminar_acervo_numismatica') ? 'true' : 'false'; ?>
    }
  };
  window.currentUser = {
    id: <?php echo (int)(get_user('id') ?: 0); ?>,
    isAdmin: <?php echo is_admin_user() ? 'true' : 'false'; ?>
  };
</script>

<?php require_once INCLUDES . 'admin/dashboardBottom.php'; ?>