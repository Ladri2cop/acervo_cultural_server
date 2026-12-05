<?php
require_once INCLUDES . 'admin/dashboardTop.php';

$canRegistrar = isset($d->can_registrar_restauracion) ? (bool)$d->can_registrar_restauracion : user_can_register_restauracion();
$canNotas     = isset($d->can_notas_restauracion) ? (bool)$d->can_notas_restauracion : user_can_add_notas_restauracion();
$canFinalizar = isset($d->can_finalizar_restauracion) ? (bool)$d->can_finalizar_restauracion : user_can_finish_restauracion();
$canCancelar  = isset($d->can_cancelar_restauracion) ? (bool)$d->can_cancelar_restauracion : user_can_cancel_restauracion();
$canGestionar = isset($d->can_gestionar) ? (bool)$d->can_gestionar : ($canRegistrar || $canNotas || $canFinalizar || $canCancelar);
$estadosFinalizacion = isset($d->estados_finalizacion) && is_array($d->estados_finalizacion)
  ? $d->estados_finalizacion
  : ['Bueno' => 'Bueno', 'Regular' => 'Regular', 'Malo' => 'Malo'];
$esSuperAdmin = isset($d->is_super_admin) ? (bool)$d->is_super_admin : is_super_admin();
$museoAsignadoNombre = !empty($d->user_museum_name) ? $d->user_museum_name : get_user_museum_name();
?>

<div class="container-fluid px-3 py-2">

  <style>
    .rest-piece-thumb {
      width: 44px;
      height: 44px;
      object-fit: cover;
      border-radius: 6px;
      border: 1px solid #e3e6f0;
      background-color: #f8f9fc;
    }
    .rest-piece-placeholder {
      width: 44px;
      height: 44px;
      border-radius: 6px;
      border: 1px solid #e3e6f0;
      background-color: #f8f9fc;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #b7b9cc;
      font-size: 1.25rem;
      flex-shrink: 0;
    }
    .rest-search-results {
      max-height: 260px;
      overflow-y: auto;
      border: 1px solid #d1d3e2;
      border-radius: 0.35rem;
      background: #fff;
    }
    .rest-search-item {
      cursor: pointer;
      transition: background-color 0.15s ease;
    }
    .rest-search-item:hover:not(.disabled) {
      background-color: #f0f4ff;
    }
    .rest-search-item.disabled {
      cursor: not-allowed;
      opacity: 0.65;
      background-color: #f8f9fa;
    }
    .rest-timeline {
      position: relative;
      padding-left: 1.35rem;
    }
    .rest-timeline::before {
      content: '';
      position: absolute;
      left: 0.45rem;
      top: 0.3rem;
      bottom: 0.3rem;
      width: 2px;
      background: #e3e6f0;
    }
    .rest-timeline-item {
      position: relative;
      margin-bottom: 0.85rem;
    }
    .rest-timeline-dot {
      position: absolute;
      left: -1.16rem;
      top: 0.35rem;
      width: 12px;
      height: 12px;
      border-radius: 50%;
      border: 2px solid #fff;
      box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.12);
    }
    #modalHistorialRestauracion .modal-body,
    #modalNuevaRestauracion .modal-body {
      max-height: calc(100vh - 200px);
      overflow-y: auto;
    }
  </style>

  <!-- Contexto y permisos para JS -->
  <input type="hidden" id="rest_can_gestionar" value="<?php echo $canGestionar ? '1' : '0'; ?>">
  <input type="hidden" id="rest_can_registrar" value="<?php echo $canRegistrar ? '1' : '0'; ?>">
  <input type="hidden" id="rest_can_notas" value="<?php echo $canNotas ? '1' : '0'; ?>">
  <input type="hidden" id="rest_can_finalizar" value="<?php echo $canFinalizar ? '1' : '0'; ?>">
  <input type="hidden" id="rest_can_cancelar" value="<?php echo $canCancelar ? '1' : '0'; ?>">

  <!-- Encabezado -->
  <div class="mb-3">
    <p class="text-muted small mb-2">
      Historial de piezas culturales en estado <strong>En Restauración</strong>, seguimiento de intervenciones, cambios de estado de conservación y bitácora de observaciones o notas técnicas.
    </p>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <a href="admin/descargar_formato_restauracion?tipo=interna" class="btn btn-outline-danger btn-sm shadow-sm" title="Descargar Formato de Verificación Interna (PDF)">
        <i class='bx bxs-file-pdf me-1'></i> Formato Verificación Interna
      </a>
      <a href="admin/descargar_formato_restauracion?tipo=externa" class="btn btn-outline-danger btn-sm shadow-sm" title="Descargar Formato de Verificación Externa (PDF)">
        <i class='bx bxs-file-pdf me-1'></i> Formato Verificación Externa
      </a>
      <button type="button" id="btn-rest-refresh" class="btn btn-outline-secondary btn-sm shadow-sm">
        <i class='bx bx-refresh'></i> Actualizar
      </button>
      <?php if ($canRegistrar): ?>
      <button type="button" id="btn-nueva-restauracion" class="btn btn-warning font-weight-bold btn-sm shadow-sm ms-auto" style="color: #000000 !important;">
        <i class='bx bx-wrench me-1' style="color: #000000 !important;"></i> Enviar Pieza a Restauración
      </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$esSuperAdmin && !empty($museoAsignadoNombre)): ?>
  <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-center justify-content-between shadow-sm border-start border-4 border-info">
    <div class="d-flex align-items-center">
      <i class='bx bx-building-house fs-4 text-info me-2'></i>
      <div>
        <span class="font-weight-bold text-gray-800">Sede asignada:</span>
        <span class="badge bg-primary text-white ms-1 px-2 py-1"><?php echo htmlspecialchars($museoAsignadoNombre); ?></span>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Tarjetas KPI -->
  <div class="row mb-3">
    <div class="col-xl-3 col-md-6 mb-3">
      <div class="card border-left-warning shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">En Restauración Actual</div>
              <div class="h4 mb-0 font-weight-bold text-gray-800" id="kpi-rest-activas">0</div>
              <div class="small text-info mt-1 d-none" id="kpi-rest-pendientes-wrap">
                <i class='bx bx-time-five me-1'></i><span id="kpi-rest-pendientes">0</span> pendiente(s) de revisión
              </div>
            </div>
            <div class="col-auto">
              <i class='bx bx-wrench text-warning' style="font-size: 2rem; opacity: 0.75;"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-3">
      <div class="card border-left-success shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Restauraciones Finalizadas</div>
              <div class="h4 mb-0 font-weight-bold text-gray-800" id="kpi-rest-finalizadas">0</div>
            </div>
            <div class="col-auto">
              <i class='bx bx-check-circle text-success' style="font-size: 2rem; opacity: 0.75;"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-3">
      <div class="card border-left-primary shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total en Historial</div>
              <div class="h4 mb-0 font-weight-bold text-gray-800" id="kpi-rest-total">0</div>
            </div>
            <div class="col-auto">
              <i class='bx bx-history text-primary' style="font-size: 2rem; opacity: 0.75;"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-3">
      <div class="card border-left-info shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Notas y Observaciones</div>
              <div class="h4 mb-0 font-weight-bold text-gray-800" id="kpi-rest-notas">0</div>
            </div>
            <div class="col-auto">
              <i class='bx bx-message-square-detail text-info' style="font-size: 2rem; opacity: 0.75;"></i>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filtros y Tabla de Historial -->
  <div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2 bg-white">
      <h6 class="m-0 font-weight-bold text-primary">
        <i class='bx bx-list-ul me-1'></i> Historial de Piezas en Restauración
      </h6>
      <span class="text-muted small" id="rest-resumen-conteo">Cargando registros...</span>
    </div>

    <div class="card-body">
      <div class="row g-2 mb-3 align-items-end">
        <div class="col-md-2">
          <label for="filtro-rest-acervo" class="form-label small font-weight-bold mb-1">Tipo de Acervo</label>
          <select id="filtro-rest-acervo" class="form-select form-select-sm">
            <option value="todos">Todos los acervos</option>
            <option value="general">Acervo General</option>
            <option value="arqueologico">Acervo Arqueológico</option>
            <option value="numismatica">Acervo Numismático</option>
          </select>
        </div>

        <div class="col-md-2">
          <label for="filtro-rest-estatus" class="form-label small font-weight-bold mb-1">Estatus del Proceso</label>
          <select id="filtro-rest-estatus" class="form-select form-select-sm">
            <option value="todos">Todos los estatus</option>
            <option value="en_restauracion">En Restauración (Activas)</option>
            <option value="pendiente_revision">Pendientes de Revisión</option>
            <option value="finalizada">Finalizadas</option>
            <option value="cancelada">Canceladas</option>
          </select>
        </div>

        <div class="col-md-4">
          <label for="filtro-rest-search" class="form-label small font-weight-bold mb-1">Buscar</label>
          <div class="input-group input-group-sm">
            <span class="input-group-text bg-light"><i class='bx bx-search'></i></span>
            <input type="text" id="filtro-rest-search" class="form-control" placeholder="Folio, código, título, restaurador, sede o motivo...">
          </div>
        </div>

        <div class="col-md-2">
          <label for="filtro-rest-per-page" class="form-label small font-weight-bold mb-1">Mostrar</label>
          <select id="filtro-rest-per-page" class="form-select form-select-sm">
            <option value="5">5 por página</option>
            <option value="10" selected>10 por página</option>
            <option value="15">15 por página</option>
            <option value="25">25 por página</option>
            <option value="50">50 por página</option>
          </select>
        </div>

        <div class="col-md-2 d-flex gap-1">
          <button type="button" id="btn-rest-limpiar" class="btn btn-outline-secondary btn-sm w-100">
            <i class='bx bx-eraser'></i> Limpiar
          </button>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover table-bordered align-middle mb-0" id="tabla-restauracion">
          <thead class="table-light text-uppercase small text-secondary">
            <tr>
              <th style="width: 115px;">Folio</th>
              <th>Pieza</th>
              <th>Acervo / Sede</th>
              <th>Conservación</th>
              <th>Responsable / Fechas</th>
              <th class="text-center" style="width: 130px;">Estatus</th>
              <th class="text-center" style="width: 105px;">Notas</th>
              <th class="text-center" style="width: 155px;">Acciones</th>
            </tr>
          </thead>
          <tbody id="tbody-restauracion">
            <tr>
              <td colspan="8" class="text-center py-4 text-muted">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                Cargando historial de restauración...
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Paginación -->
      <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-3 border-top gap-2">
        <div class="small text-muted" id="rest-pagination-info">Mostrando 0 registros</div>
        <nav aria-label="Paginación de restauración">
          <ul class="pagination pagination-sm mb-0" id="rest-pagination"></ul>
        </nav>
      </div>
    </div>
  </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 1: ENVIAR PIEZA A RESTAURACIÓN                                    -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalNuevaRestauracion" tabindex="-1" aria-labelledby="modalNuevaRestauracionLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-warning text-dark">
        <h5 class="modal-title font-weight-bold" id="modalNuevaRestauracionLabel">
          <i class='bx bx-wrench me-1'></i> Enviar Pieza a Restauración
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form id="formNuevaRestauracion" enctype="multipart/form-data">
        <div class="modal-body">
          <input type="hidden" id="rest-nueva-tipo-acervo" name="tipo_acervo" value="">
          <input type="hidden" id="rest-nueva-id-pieza" name="id_pieza" value="">

          <div class="mb-3">
            <label class="form-label font-weight-bold small">1. Buscar y seleccionar pieza del acervo <span class="text-danger">*</span></label>
            <div class="row g-2 mb-2">
              <div class="col-md-4">
                <select id="rest-buscar-tipo" class="form-select form-select-sm">
                  <option value="todos">Todos los acervos</option>
                  <option value="general">Acervo General</option>
                  <option value="arqueologico">Acervo Arqueológico</option>
                  <option value="numismatica">Acervo Numismático</option>
                </select>
              </div>
              <div class="col-md-8">
                <div class="input-group input-group-sm">
                  <span class="input-group-text"><i class='bx bx-search'></i></span>
                  <input type="text" id="rest-buscar-pieza-input" class="form-control" placeholder="Buscar por código interno, título, inventario o sede...">
                </div>
              </div>
            </div>

            <div id="rest-buscar-resultados" class="rest-search-results">
              <div class="p-3 text-center text-muted small">Escriba para buscar piezas o seleccione una del listado...</div>
            </div>
          </div>

          <!-- Tarjeta de pieza seleccionada -->
          <div id="rest-pieza-seleccionada-box" class="alert alert-light border border-primary d-none mb-3">
            <div class="d-flex align-items-center justify-content-between">
              <div class="d-flex align-items-center gap-2">
                <div id="rest-sel-thumb"></div>
                <div>
                  <div class="font-weight-bold text-primary" id="rest-sel-titulo"></div>
                  <div class="small text-muted" id="rest-sel-meta"></div>
                </div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-danger" id="btn-rest-quitar-pieza" title="Cambiar pieza">
                <i class='bx bx-x'></i>
              </button>
            </div>
          </div>

          <hr class="my-3">

          <div class="row g-3">
            <div class="col-md-7">
              <label for="rest-responsable" class="form-label font-weight-bold small">Responsable / Taller de Restauración</label>
              <input type="text" class="form-control form-control-sm" id="rest-responsable" name="responsable_restauracion" placeholder="Ej. Taller de Conservación y Restauración SCyT / Nombre del restaurador">
            </div>
            <div class="col-md-5">
              <label for="rest-fecha-estimada" class="form-label font-weight-bold small">Fecha estimada de conclusión</label>
              <input type="date" class="form-control form-control-sm" id="rest-fecha-estimada" name="fecha_estimada_fin" min="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="col-12">
              <label for="rest-motivo" class="form-label font-weight-bold small">Diagnóstico inicial / Motivo de ingreso y observaciones</label>
              <textarea class="form-control form-control-sm" id="rest-motivo" name="motivo_ingreso" rows="3" placeholder="Describa el deterioro detectado, intervención requerida o notas iniciales..."></textarea>
            </div>
            <div class="col-12">
              <label for="rest-documento-pdf" class="form-label font-weight-bold small">
                <i class='bx bxs-file-pdf text-danger me-1'></i>Oficio de restauración / dictamen inicial (PDF) <span class="text-danger">*</span>
              </label>
              <input type="file" class="form-control form-control-sm" id="rest-documento-pdf" name="documento_pdf" accept=".pdf,application/pdf" required>
              <div class="form-text small">Obligatorio. Solo archivos en formato PDF (.pdf), máximo 20 MB.</div>
            </div>
          </div>

          <div class="alert alert-info small mt-3 mb-0 py-2">
            <i class='bx bx-info-circle me-1'></i>
            Al confirmar, la solicitud se enviará a <strong>Revisión de Acervo</strong> para autorización. Una vez aprobada, la pieza pasará oficialmente al estado <strong>En Restauración</strong> (si se rechaza, conservará su estado original).
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-warning text-dark font-weight-bold btn-sm" id="btn-submit-nueva-rest">
            <i class='bx bx-send me-1'></i> Enviar Solicitud a Revisión
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 2: HISTORIAL Y BITÁCORA DE OBSERVACIONES / NOTAS                  -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalHistorialRestauracion" tabindex="-1" aria-labelledby="modalHistorialRestauracionLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="modalHistorialRestauracionLabel">
          <i class='bx bx-book-content me-1'></i> Expediente y Bitácora de Restauración
          <span class="badge bg-light text-primary ms-2" id="det-rest-folio"></span>
          <span class="badge bg-warning text-dark ms-1 d-none" id="det-rest-num-ingreso"></span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div id="det-rest-loading" class="text-center py-5">
          <div class="spinner-border text-primary" role="status"></div>
          <div class="mt-2 small text-muted">Cargando expediente y bitácora...</div>
        </div>

        <div id="det-rest-content" class="d-none">
          <!-- Ficha resumen de la pieza y proceso -->
          <div class="card border-0 bg-light mb-3">
            <div class="card-body py-3">
              <div class="row g-3 align-items-center">
                <div class="col-auto" id="det-rest-foto-wrap"></div>
                <div class="col">
                  <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 font-weight-bold text-gray-900" id="det-rest-titulo"></h5>
                    <span id="det-rest-estatus-badge"></span>
                    <span class="badge bg-secondary" id="det-rest-acervo-badge"></span>
                  </div>
                  <div class="small text-muted mb-2" id="det-rest-subtitulo"></div>
                  <div class="row g-2 small">
                    <div class="col-md-4"><strong>Estado anterior:</strong> <span id="det-rest-estado-ant">-</span></div>
                    <div class="col-md-4"><strong>Estado actual / posterior:</strong> <span id="det-rest-estado-post">-</span></div>
                    <div class="col-md-4"><strong>Responsable / Taller:</strong> <span id="det-rest-responsable">-</span></div>
                    <div class="col-md-4"><strong>Fecha de ingreso:</strong> <span id="det-rest-fecha-ing">-</span></div>
                    <div class="col-md-4"><strong>Estimada conclusión:</strong> <span id="det-rest-fecha-est">-</span></div>
                    <div class="col-md-4"><strong>Fecha de cierre:</strong> <span id="det-rest-fecha-fin">-</span></div>
                  </div>
                </div>
                <?php if ($canFinalizar || $canCancelar): ?>
                <div class="col-12 col-lg-auto d-flex flex-lg-column gap-2" id="det-rest-acciones-activas">
                  <?php if ($canFinalizar): ?>
                  <button type="button" class="btn btn-success btn-sm" id="btn-det-finalizar">
                    <i class='bx bx-check-circle me-1'></i> Finalizar Restauración
                  </button>
                  <?php endif; ?>
                  <?php if ($canCancelar): ?>
                  <button type="button" class="btn btn-outline-danger btn-sm" id="btn-det-cancelar">
                    <i class='bx bx-x-circle me-1'></i> Cancelar Proceso
                  </button>
                  <?php endif; ?>
                </div>
                <?php endif; ?>
              </div>

              <div class="mt-2 small d-none" id="det-rest-pendiente-alert">
                <div class="alert alert-info py-2 px-3 mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <span>
                    <i class='bx bx-time-five me-1'></i>
                    Esta solicitud está pendiente de autorización en <strong>Revisión de Acervo</strong>. Una vez aprobada pasará a <strong>En Restauración</strong>.
                  </span>
                  <a href="admin/revision" class="btn btn-info btn-sm text-white py-0 px-2">
                    <i class='bx bx-clipboard-check me-1'></i> Ir a Revisión de Acervo
                  </a>
                </div>
              </div>
              <div class="mt-2 pt-2 border-top small" id="det-rest-motivo-wrap">
                <strong>Motivo / Diagnóstico inicial:</strong> <span id="det-rest-motivo" class="text-dark"></span>
              </div>
              <div class="mt-2 small d-none" id="det-rest-pdf-wrap">
                <strong>Documento PDF adjunto:</strong>
                <a href="#" target="_blank" rel="noopener noreferrer" id="det-rest-pdf-link" class="btn btn-outline-danger btn-sm py-0 px-2 ms-1">
                  <i class='bx bxs-file-pdf me-1'></i> Ver / Descargar PDF
                </a>
              </div>
              <div class="mt-1 small d-none" id="det-rest-cierre-wrap">
                <strong>Observaciones de cierre:</strong> <span id="det-rest-cierre" class="text-dark"></span>
              </div>
            </div>
          </div>

          <!-- Paso obligatorio: Completar datos iniciales cuando ingresa desde Acervo -->
          <?php if ($canRegistrar): ?>
          <div id="det-rest-completar-datos-wrap" class="card border-warning shadow-sm mb-3 d-none">
            <div class="card-header bg-warning text-dark py-2">
              <h6 class="m-0 font-weight-bold small">
                <i class='bx bx-edit-alt me-1'></i> Paso obligatorio: Completar datos iniciales de restauración
              </h6>
            </div>
            <div class="card-body">
              <p class="small text-muted mb-3">
                Esta pieza ingresó a restauración desde el catálogo de Acervo. Antes de registrar observaciones, avances o finalizar el proceso, debe capturar el <strong>Responsable / Taller</strong>, la <strong>Fecha estimada de conclusión</strong> y el <strong>Oficio de dictamen inicial (PDF)</strong>.
              </p>
              <form id="formCompletarDatosRest" enctype="multipart/form-data">
                <input type="hidden" id="comp-id-restauracion" name="id_restauracion" value="">
                <div class="row g-3">
                  <div class="col-md-7">
                    <label for="comp-responsable" class="form-label small font-weight-bold mb-1">Responsable / Taller de Restauración <span class="text-danger">*</span></label>
                    <input type="text" id="comp-responsable" name="responsable_restauracion" class="form-control form-control-sm" required placeholder="Ej. Taller de Conservación y Restauración SCyT / Nombre del especialista">
                  </div>
                  <div class="col-md-5">
                    <label for="comp-fecha-estimada" class="form-label small font-weight-bold mb-1">Fecha estimada de conclusión <span class="text-danger">*</span></label>
                    <input type="date" id="comp-fecha-estimada" name="fecha_estimada_fin" class="form-control form-control-sm" required>
                  </div>
                  <div class="col-12">
                    <label for="comp-motivo" class="form-label small font-weight-bold mb-1">Diagnóstico inicial / Motivo de ingreso</label>
                    <textarea id="comp-motivo" name="motivo_ingreso" class="form-control form-control-sm" rows="2" placeholder="Describa el deterioro detectado o la intervención planificada..."></textarea>
                  </div>
                  <div class="col-md-8">
                    <label for="comp-documento-pdf" class="form-label small font-weight-bold mb-1">
                      <i class='bx bxs-file-pdf text-danger me-1'></i>Oficio de restauración / dictamen inicial (PDF) <span class="text-danger">*</span>
                    </label>
                    <input type="file" id="comp-documento-pdf" name="documento_pdf" class="form-control form-control-sm" accept=".pdf,application/pdf" required>
                  </div>
                  <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" id="btn-submit-completar-datos" class="btn btn-warning text-dark font-weight-bold btn-sm w-100">
                      <i class='bx bx-check-circle me-1'></i> Guardar datos y habilitar
                    </button>
                  </div>
                </div>
              </form>
            </div>
          </div>
          <?php endif; ?>

          <div class="row g-3">
            <?php if ($canNotas): ?>
            <!-- Formulario para agregar nota u observación -->
            <div class="col-lg-5" id="det-rest-form-nota-col">
              <div class="card shadow-sm h-100">
                <div class="card-header py-2 bg-white">
                  <h6 class="m-0 font-weight-bold text-primary small">
                    <i class='bx bx-message-square-add me-1'></i> Agregar Nota u Observación
                  </h6>
                </div>
                <div class="card-body">
                  <div id="det-rest-nota-bloqueada" class="alert alert-light border text-muted small text-center py-4 mb-0 d-none">
                    <i class='bx bx-lock-alt fs-2 d-block mb-2 text-info'></i>
                    <div class="font-weight-bold text-dark mb-1">Registro de notas bloqueado</div>
                    <span id="det-rest-nota-bloqueada-msg">No es posible agregar observaciones ni archivos hasta que la solicitud sea aprobada en <strong>Revisión de Acervo</strong>.</span>
                  </div>
                  <form id="formAgregarNotaRest" enctype="multipart/form-data">
                    <input type="hidden" id="nota-id-restauracion" name="id_restauracion" value="">
                    <div class="mb-2">
                      <label for="nota-tipo" class="form-label small font-weight-bold mb-1">Tipo de registro</label>
                      <select id="nota-tipo" name="tipo_nota" class="form-select form-select-sm">
                        <option value="observacion">Observación general</option>
                        <option value="avance">Avance de restauración</option>
                        <option value="diagnostico">Diagnóstico técnico</option>
                        <option value="intervencion">Intervención / tratamiento aplicado</option>
                      </select>
                    </div>
                    <div class="mb-2">
                      <label for="nota-texto" class="form-label small font-weight-bold mb-1">Detalle de la nota u observación <span class="text-danger">*</span></label>
                      <textarea id="nota-texto" name="nota" class="form-control form-control-sm" rows="4" required placeholder="Anote hallazgos, materiales utilizados, avances, recomendaciones de conservación o cualquier observación relevante..."></textarea>
                    </div>
                    <div class="mb-3">
                      <label for="nota-documento-pdf" class="form-label small font-weight-bold mb-1">
                        <i class='bx bxs-file-pdf text-danger me-1'></i>Adjuntar archivo PDF <span class="text-muted fw-normal">(Opcional)</span>
                      </label>
                      <input type="file" id="nota-documento-pdf" name="documento_pdf" class="form-control form-control-sm" accept=".pdf,application/pdf">
                      <div class="form-text small">Solo PDF (.pdf), máx. 20 MB.</div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100" id="btn-submit-nota-rest">
                      <i class='bx bx-send me-1'></i> Guardar en Bitácora
                    </button>
                  </form>
                </div>
              </div>
            </div>
            <?php endif; ?>

            <!-- Bitácora cronológica de observaciones y notas del folio actual -->
            <div class="<?php echo $canNotas ? 'col-lg-7' : 'col-12'; ?>">
              <div class="card shadow-sm h-100">
                <div class="card-header py-2 bg-white d-flex align-items-center justify-content-between">
                  <h6 class="m-0 font-weight-bold text-dark small">
                    <i class='bx bx-time-five me-1'></i> Bitácora del Folio Actual <span class="text-primary" id="det-rest-folio-bitacora"></span>
                  </h6>
                  <span class="badge bg-info text-white" id="det-rest-notas-count">0 notas</span>
                </div>
                <div class="card-body" style="max-height: 360px; overflow-y: auto;">
                  <div id="det-rest-timeline" class="rest-timeline"></div>
                </div>
              </div>
            </div>
          </div>

          <!-- Historial de restauraciones anteriores de la misma pieza (agrupado por folio) -->
          <div id="det-rest-historial-anterior-wrap" class="mt-3 d-none">
            <div class="card border-secondary shadow-sm">
              <div class="card-header py-2 bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h6 class="m-0 font-weight-bold text-secondary small">
                  <i class='bx bx-history me-1'></i> Notas de Restauraciones Anteriores de esta Pieza (por folio)
                </h6>
                <span class="badge bg-secondary text-white" id="det-rest-anterior-resumen">0 folios previos</span>
              </div>
              <div class="card-body p-3" id="det-rest-historial-anterior-body"></div>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL 3: FINALIZAR RESTAURACIÓN                                         -->
<!-- ======================================================================= -->
<div class="modal fade" id="modalFinalizarRestauracion" tabindex="-1" aria-labelledby="modalFinalizarRestauracionLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title" id="modalFinalizarRestauracionLabel">
          <i class='bx bx-check-circle me-1'></i> Finalizar Restauración
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form id="formFinalizarRestauracion" enctype="multipart/form-data">
        <div class="modal-body">
          <input type="hidden" id="fin-id-restauracion" name="id_restauracion" value="">
          <div class="alert alert-light border small mb-3">
            <div><strong>Folio:</strong> <span id="fin-folio"></span></div>
            <div><strong>Pieza:</strong> <span id="fin-pieza"></span></div>
          </div>

          <div class="mb-3">
            <label for="fin-estado-posterior" class="form-label small font-weight-bold">Estado de conservación posterior <span class="text-danger">*</span></label>
            <select id="fin-estado-posterior" name="estado_posterior" class="form-select form-select-sm" required>
              <option value="">-- Seleccionar estado final --</option>
              <?php foreach ($estadosFinalizacion as $val => $label): ?>
                <option value="<?php echo htmlspecialchars((string)$val); ?>"><?php echo htmlspecialchars((string)$label); ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text small">Este estado se aplicará automáticamente a la ficha de la pieza en el catálogo de acervo.</div>
          </div>

          <div class="mb-3">
            <label for="fin-observaciones" class="form-label small font-weight-bold">Observaciones de cierre / dictamen técnico</label>
            <textarea id="fin-observaciones" name="observaciones_cierre" class="form-control form-control-sm" rows="3" placeholder="Resumen del trabajo concluido, recomendaciones de resguardo o exhibición..."></textarea>
          </div>

          <div class="mb-0">
            <label for="fin-documento-pdf" class="form-label small font-weight-bold">
              <i class='bx bxs-file-pdf text-danger me-1'></i>Informe o dictamen final en PDF <span class="text-danger">*</span>
            </label>
            <input type="file" id="fin-documento-pdf" name="documento_pdf" class="form-control form-control-sm" accept=".pdf,application/pdf" required>
            <div class="form-text small">Obligatorio. Solo archivos PDF (.pdf), máximo 20 MB.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-success btn-sm" id="btn-submit-finalizar-rest">
            <i class='bx bx-check me-1'></i> Confirmar Finalización
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once INCLUDES . 'admin/dashboardBottom.php'; ?>
