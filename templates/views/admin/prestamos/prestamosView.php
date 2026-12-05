<?php 
require_once INCLUDES . 'admin/dashboardTop.php'; 

// Catálogo oficial de museos disponible en vista
$listaMuseos = !empty($d->museos) ? $d->museos : (!empty($data['museos']) ? $data['museos'] : []);
if (empty($listaMuseos)) {
  $db = Db::connect();
  $stmt = $db->query("SELECT id_museo, nombre_museo, ubicacion, responsable_museo FROM museos WHERE status = 1 ORDER BY nombre_museo ASC");
  $listaMuseos = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

// Catálogo de colecciones disponibles
$listaColecciones = !empty($d->colecciones) ? $d->colecciones : (!empty($data['colecciones']) ? $data['colecciones'] : []);
if (empty($listaColecciones) && class_exists('PrestamosModel')) {
  $listaColecciones = PrestamosModel::getColeccionesDisponibles();
}

// Permisos granulares del usuario en el módulo de Préstamos y Transferencias
$canVerMovimientos     = isset($d->can_ver_movimientos) ? (bool)$d->can_ver_movimientos : (function_exists('user_can_view_movimientos_prestamos') ? user_can_view_movimientos_prestamos() : true);
$canVerColecciones     = isset($d->can_ver_colecciones) ? (bool)$d->can_ver_colecciones : (function_exists('user_can_view_colecciones_prestamos') ? user_can_view_colecciones_prestamos() : true);
$canRegistrarPrestamos = isset($d->can_registrar_prestamos) ? (bool)$d->can_registrar_prestamos : (function_exists('user_can_register_prestamos') ? user_can_register_prestamos() : false);
$canDictaminarPrestamos= isset($d->can_dictaminar_prestamos) ? (bool)$d->can_dictaminar_prestamos : (function_exists('user_can_dictate_prestamos') ? user_can_dictate_prestamos() : false);
$canDevolverPrestamos  = isset($d->can_devolver_prestamos) ? (bool)$d->can_devolver_prestamos : (function_exists('user_can_return_prestamos') ? user_can_return_prestamos() : false);
$canCancelarPrestamos  = isset($d->can_cancelar_prestamos) ? (bool)$d->can_cancelar_prestamos : (function_exists('user_can_cancel_prestamos') ? user_can_cancel_prestamos() : false);
?>

<!-- Contenedor Principal: Préstamos y Transferencias -->
<div class="container-fluid px-3 py-2">

  <style>
    #modalNuevoMovimiento .modal-body,
    #modalDevolucionPrestamo .modal-body,
    #modalDetalleMovimiento .modal-body {
      overflow-y: auto !important;
      max-height: calc(100vh - 210px) !important;
      scrollbar-width: thin;
      scrollbar-color: #adb5bd #f8f9fa;
    }

    #modalNuevoMovimiento .modal-body::-webkit-scrollbar,
    #modalDevolucionPrestamo .modal-body::-webkit-scrollbar,
    #modalDetalleMovimiento .modal-body::-webkit-scrollbar {
      width: 7px;
    }

    #modalNuevoMovimiento .modal-body::-webkit-scrollbar-track,
    #modalDevolucionPrestamo .modal-body::-webkit-scrollbar-track,
    #modalDetalleMovimiento .modal-body::-webkit-scrollbar-track {
      background: #f8f9fa;
    }

    #modalNuevoMovimiento .modal-body::-webkit-scrollbar-thumb,
    #modalDevolucionPrestamo .modal-body::-webkit-scrollbar-thumb,
    #modalDetalleMovimiento .modal-body::-webkit-scrollbar-thumb {
      background-color: #adb5bd;
      border-radius: 4px;
    }

    #modalNuevoMovimiento .modal-body::-webkit-scrollbar-thumb:hover,
    #modalDevolucionPrestamo .modal-body::-webkit-scrollbar-thumb:hover,
    #modalDetalleMovimiento .modal-body::-webkit-scrollbar-thumb:hover {
      background-color: #6c757d;
    }
  </style>

  <!-- Encabezado Institucional -->
  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <p class="text-muted small mb-0">
        Control y seguimiento institucional de movimientos de bienes culturales entre museos, unidades administrativas, áreas de la Secretaría de Cultura y Turismo y dependencias de gobierno.
      </p>
    </div>
    <div class="mt-3 mt-sm-0 d-flex gap-2">
      <button type="button" id="btn-refresh-prestamos" class="btn btn-outline-secondary btn-sm shadow-sm">
        <i class='bx bx-refresh'></i> Actualizar
      </button>
      <?php if ($canRegistrarPrestamos): ?>
      <button type="button" id="btn-nuevo-movimiento" class="btn btn-primary btn-sm shadow-sm">
        <i class='bx bx-plus-circle'></i> Registrar Movimiento
      </button>
      <?php endif; ?>
    </div>
  </div>

  <?php 
    $esSuperAdmin = isset($d->is_super_admin) ? (bool)$d->is_super_admin : (!empty($data['is_super_admin']) || (function_exists('is_super_admin') ? is_super_admin() : false));
    $museoAsignadoNombre = !empty($d->user_museum_name) ? $d->user_museum_name : (!empty($data['user_museum_name']) ? $data['user_museum_name'] : (function_exists('get_user_museum_name') ? get_user_museum_name() : null));
    $museoAsignadoId = !empty($d->user_museum_id) ? $d->user_museum_id : (!empty($data['user_museum_id']) ? $data['user_museum_id'] : (function_exists('get_user_museum_id') ? get_user_museum_id() : null));
  ?>

  <!-- Variables de contexto y permisos de usuario para JavaScript -->
  <input type="hidden" id="auth_user_is_super_admin" value="<?php echo $esSuperAdmin ? '1' : '0'; ?>">
  <input type="hidden" id="auth_user_museum_id" value="<?php echo htmlspecialchars((string)($museoAsignadoId ?? '')); ?>">
  <input type="hidden" id="auth_user_museum_name" value="<?php echo htmlspecialchars((string)($museoAsignadoNombre ?? '')); ?>">
  <input type="hidden" id="perm_ver_movimientos" value="<?php echo $canVerMovimientos ? '1' : '0'; ?>">
  <input type="hidden" id="perm_ver_colecciones" value="<?php echo $canVerColecciones ? '1' : '0'; ?>">
  <input type="hidden" id="perm_registrar_prestamos" value="<?php echo $canRegistrarPrestamos ? '1' : '0'; ?>">
  <input type="hidden" id="perm_dictaminar_prestamos" value="<?php echo $canDictaminarPrestamos ? '1' : '0'; ?>">
  <input type="hidden" id="perm_devolver_prestamos" value="<?php echo $canDevolverPrestamos ? '1' : '0'; ?>">
  <input type="hidden" id="perm_cancelar_prestamos" value="<?php echo $canCancelarPrestamos ? '1' : '0'; ?>">

  <!-- Banner de Jurisdicción y Alcance Territorial -->
  <?php if (!$esSuperAdmin && !empty($museoAsignadoNombre)): ?>
    <div class="alert alert-info py-2 px-3 mb-3 d-flex align-items-center justify-content-between shadow-sm border-start border-4 border-info">
      <div class="d-flex align-items-center">
        <i class='bx bx-building-house fs-4 text-info me-2'></i>
        <div>
          <span class="font-weight-bold text-gray-800">Sede asignada:</span>
          <span class="badge bg-primary text-white ms-1 px-2 py-1" style="font-size: 0.85rem;">
            <?php echo htmlspecialchars($museoAsignadoNombre); ?>
          </span>
          <span class="text-muted small ms-2 d-none d-md-inline">
            (Mostrando únicamente préstamos y transferencias donde este museo figura como origen o destino)
          </span>
        </div>
      </div>
      <span class="badge bg-light text-info border border-info px-2 py-1">
        <i class='bx bx-user-check me-1'></i> Administrador de Sede
      </span>
    </div>
  <?php elseif (!$esSuperAdmin && empty($museoAsignadoNombre)): ?>
    <div class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center justify-content-between shadow-sm border-start border-4 border-warning">
      <div class="d-flex align-items-center">
        <i class='bx bx-error-circle fs-4 text-warning me-2'></i>
        <div>
          <span class="font-weight-bold text-gray-800">Sin sede asignada:</span>
          <span class="text-muted small ms-2">
            Tu cuenta de administrador no tiene un museo asignado actualmente. Comunícate con el Super Administrador para vincularte a una sede y poder visualizar o gestionar movimientos.
          </span>
        </div>
      </div>
      <span class="badge bg-warning text-dark px-2 py-1">
        <i class='bx bx-lock-alt me-1'></i> Sin Asignación
      </span>
    </div>
  <?php elseif ($esSuperAdmin): ?>
    <div class="alert alert-dark py-2 px-3 mb-3 d-flex align-items-center justify-content-between shadow-sm border-start border-4 border-dark" style="background-color: #f8f9fc;">
      <div class="d-flex align-items-center">
        <i class='bx bx-globe fs-4 text-dark me-2'></i>
        <div>
          <span class="font-weight-bold text-gray-800">Alcance Global:</span>
          <span class="text-muted small ms-2">Visualización y gestión completa sobre la red de 31 museos y sedes culturales.</span>
        </div>
      </div>
      <span class="badge bg-dark text-white px-2 py-1">
        <i class='bx bx-crown me-1'></i> Super Administrador
      </span>
    </div>
  <?php endif; ?>

  <style>
    @keyframes pulseDanger {
      0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.6); }
      70% { box-shadow: 0 0 0 8px rgba(220, 53, 69, 0); }
      100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
    }
    .pulse-danger {
      animation: pulseDanger 2s infinite;
    }
    @keyframes pulseWarning {
      0% { box-shadow: 0 0 0 0 rgba(253, 126, 20, 0.6); }
      70% { box-shadow: 0 0 0 8px rgba(253, 126, 20, 0); }
      100% { box-shadow: 0 0 0 0 rgba(253, 126, 20, 0); }
    }
    .pulse-warning {
      animation: pulseWarning 2s infinite;
    }
    .btn-xs {
      padding: 0.2rem 0.55rem;
      font-size: 0.75rem;
      line-height: 1.25;
      border-radius: 0.25rem;
    }
    .border-left-orange {
      border-left: 0.25rem solid #fd7e14 !important;
    }
    #modalVisorOficio {
      z-index: 1065 !important;
    }
    .modal-backdrop + .modal-backdrop {
      z-index: 1060 !important;
    }
  </style>

  <!-- Banner Dinámico de Alerta de Vencimientos y Préstamos en Riesgo -->
  <div id="banner-alerta-vencimientos" class="alert alert-danger py-2 px-3 mb-3 d-none align-items-center justify-content-between shadow-sm border-start border-4 border-danger">
    <div class="d-flex align-items-center">
      <div class="pulse-danger me-3 d-flex align-items-center justify-content-center rounded-circle bg-danger text-white flex-shrink-0" style="width: 38px; height: 38px;">
        <i class='bx bx-alarm-exclamation fs-4'></i>
      </div>
      <div>
        <div class="font-weight-bold text-danger fs-6 mb-0" id="banner-titulo-alerta">
          ¡Atención! Préstamos en riesgo detectados
        </div>
        <div class="text-gray-800 small" id="banner-texto-vencidos">
          Hay <span class="badge bg-danger text-white font-weight-bold" id="banner-conteo-vencidos">0</span> préstamo(s) con fecha límite vencida y <span class="badge bg-warning text-dark font-weight-bold" id="banner-conteo-por-vencer">0</span> por vencer en los próximos 7 días.
        </div>
      </div>
    </div>
    <div class="d-flex gap-2 ms-auto mt-2 mt-md-0">
      <button type="button" class="btn btn-sm btn-danger shadow-sm font-weight-bold" id="btn-filtrar-vencidos-banner">
        <i class='bx bx-filter-alt me-1'></i> Filtrar en Riesgo
      </button>
    </div>
  </div>

  <!-- Navegación por Pestañas del Módulo -->
  <ul class="nav nav-pills mb-4 gap-2 bg-white p-2 rounded shadow-sm border" id="pills-prestamos-tabs" role="tablist">
    <?php if ($canVerMovimientos): ?>
    <li class="nav-item" role="presentation">
      <button class="nav-link active font-weight-bold px-3 py-2 d-flex align-items-center" id="tab-btn-movimientos" data-bs-toggle="pill" data-bs-target="#panel-movimientos" type="button" role="tab" aria-controls="panel-movimientos" aria-selected="true">
        <i class='bx bx-transfer-alt fs-5 me-2'></i> Movimientos de Préstamos y Transferencias
      </button>
    </li>
    <?php endif; ?>
    <?php if ($canVerColecciones): ?>
    <li class="nav-item" role="presentation">
      <button class="nav-link <?php echo !$canVerMovimientos ? 'active' : ''; ?> font-weight-bold px-3 py-2 d-flex align-items-center" id="tab-btn-colecciones" data-bs-toggle="pill" data-bs-target="#panel-colecciones-piezas" type="button" role="tab" aria-controls="panel-colecciones-piezas" aria-selected="<?php echo !$canVerMovimientos ? 'true' : 'false'; ?>">
        <i class='bx bx-collection fs-5 me-2'></i> Colecciones y Piezas del Acervo
        <span class="badge bg-primary text-white rounded-pill ms-2" id="badge-total-piezas-tab">...</span>
      </button>
    </li>
    <?php endif; ?>
  </ul>

  <div class="tab-content" id="prestamosTabContent">
    <?php if ($canVerMovimientos): ?>
    <!-- ========================================================================= -->
    <!-- PANEL 1: MOVIMIENTOS DE PRÉSTAMOS Y TRANSFERENCIAS                       -->
    <!-- ========================================================================= -->
    <div class="tab-pane fade show active" id="panel-movimientos" role="tabpanel" aria-labelledby="tab-btn-movimientos">

  <!-- Indicadores Clave (KPIs) con Semáforo Institucional -->
  <div class="row g-2 mb-4">
    <!-- KPI 1: Total Movimientos -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-secondary shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="todos" data-filter-estatus="todos" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Total Movimientos</div>
          <div class="h4 mb-0 font-weight-bold text-gray-800" id="kpi-total">0</div>
          <small class="text-muted">Historial completo</small>
        </div>
      </div>
    </div>

    <!-- KPI 2: Pendientes de Aprobación -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-warning shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="todos" data-filter-estatus="pendiente_aprobacion" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pendientes</div>
              <div class="h4 mb-0 font-weight-bold text-warning" id="kpi-pendientes">0</div>
              <small class="text-muted">Por dictaminar</small>
            </div>
            <i class='bx bx-time text-warning' style="font-size: 2rem; opacity: 0.7;"></i>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 3: Préstamos Activos -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-info shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="prestamo" data-filter-estatus="activo" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Activos</div>
              <div class="h4 mb-0 font-weight-bold text-info" id="kpi-activos">0</div>
              <small class="text-muted">En préstamo</small>
            </div>
            <i class='bx bx-time-five text-info' style="font-size: 2rem; opacity: 0.7;"></i>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 4: Próximos a Vencer (<= 7 días) -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-orange shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="prestamo" data-filter-estatus="por_vencer" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <div class="text-xs font-weight-bold text-uppercase mb-1" style="color: #fd7e14;">Por Vencer (≤7d)</div>
              <div class="h4 mb-0 font-weight-bold" style="color: #fd7e14;" id="kpi-por-vencer">0</div>
              <small class="text-muted">Próxima entrega</small>
            </div>
            <i class='bx bx-alarm text-warning' style="font-size: 2rem; opacity: 0.8; color: #fd7e14 !important;"></i>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 5: Préstamos Vencidos -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-danger shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="prestamo" data-filter-estatus="vencido" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Vencidos</div>
              <div class="h4 mb-0 font-weight-bold text-danger" id="kpi-vencidos">0</div>
              <small class="text-muted">Plazo superado</small>
            </div>
            <i class='bx bx-alarm-exclamation text-danger' style="font-size: 2rem; opacity: 0.8;"></i>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 6: Préstamos Devueltos -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-success shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="prestamo" data-filter-estatus="devuelto" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Devueltos</div>
          <div class="h4 mb-0 font-weight-bold text-success" id="kpi-devueltos">0</div>
          <small class="text-muted">Reincorporadas</small>
        </div>
      </div>
    </div>

    <!-- KPI 7: Transferencias -->
    <div class="col-xl col-md-4 col-sm-6">
      <div class="card border-left-primary shadow h-100 py-2 kpi-card cursor-pointer" data-filter-tipo="transferencia" data-filter-estatus="completada" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-3px)'" onmouseout="this.style.transform='translateY(0)'">
        <div class="card-body py-2 px-3">
          <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Transferencias</div>
          <div class="h4 mb-0 font-weight-bold text-primary" id="kpi-transferencias">0</div>
          <small class="text-muted">Completadas</small>
        </div>
      </div>
    </div>
  </div>

  <!-- Barra de Filtros y Búsqueda -->
  <div class="card shadow-sm mb-4 border-0">
    <div class="card-body p-3 bg-light rounded">
      <div class="row g-2 align-items-center">
        <!-- Filtro: Tipo de Movimiento -->
        <div class="col-lg-2 col-md-4 col-sm-6">
          <label class="form-label small font-weight-bold text-muted mb-1">Tipo de Movimiento</label>
          <select id="filter-tipo-movimiento" class="form-select form-select-sm">
            <option value="todos">Todos los movimientos</option>
            <option value="prestamo">Préstamos temporales</option>
            <option value="transferencia">Transferencias definitivas</option>
          </select>
        </div>

        <!-- Filtro: Estatus -->
        <div class="col-lg-2 col-md-4 col-sm-6">
          <label class="form-label small font-weight-bold text-muted mb-1">Estatus del Movimiento</label>
          <select id="filter-estatus" class="form-select form-select-sm">
            <option value="todos">Todos los estatus</option>
            <option value="pendiente_aprobacion">Pendientes de aprobación</option>
            <option value="activo">Activos (en curso)</option>
            <option value="por_vencer">Por vencer (≤7 días)</option>
            <option value="vencido">Vencidos (plazo agotado)</option>
            <option value="en_riesgo">En riesgo (vencidos o por vencer)</option>
            <option value="en_tiempo">En tiempo (sin riesgo inmediato)</option>
            <option value="devuelto">Devueltos</option>
            <option value="completada">Completadas (transferencias)</option>
            <option value="declinado">Declinados (rechazados)</option>
            <option value="cancelado">Cancelados</option>
          </select>
        </div>

        <!-- Filtro: Catálogo de Acervo -->
        <div class="col-lg-2 col-md-4 col-sm-6">
          <label class="form-label small font-weight-bold text-muted mb-1">Catálogo</label>
          <select id="filter-tipo-acervo" class="form-select form-select-sm">
            <option value="todos">Todos los catálogos</option>
            <option value="general">Acervo General</option>
            <option value="arqueologico">Acervo Arqueológico</option>
            <option value="numismatica">Acervo Numismático</option>
          </select>
        </div>

        <!-- Búsqueda en tiempo real -->
        <div class="col-lg-4 col-md-8 col-sm-12">
          <label class="form-label small font-weight-bold text-muted mb-1">Búsqueda rápida</label>
          <div class="input-group input-group-sm">
            <span class="input-group-text bg-white border-end-0">
              <i class='bx bx-search text-muted'></i>
            </span>
            <input type="text" id="filter-search" class="form-control border-start-0" placeholder="Buscar por folio, código de pieza, sede, responsable, oficio...">
            <button class="btn btn-outline-secondary" type="button" id="btn-limpiar-busqueda" title="Limpiar búsqueda">
              <i class='bx bx-x'></i>
            </button>
          </div>
        </div>

        <!-- Botón Reset Filtros -->
        <div class="col-lg-2 col-md-4 col-sm-12 text-end">
          <label class="form-label small d-none d-lg-block mb-1">&nbsp;</label>
          <button type="button" id="btn-reset-filtros" class="btn btn-outline-secondary btn-sm w-100">
            <i class='bx bx-reset'></i> Limpiar Filtros
          </button>
        </div>
      </div>

      <!-- Accesos Rápidos / Píldoras de Filtro -->
      <div class="row mt-2 pt-2 border-top">
        <div class="col-12 d-flex flex-wrap align-items-center gap-1">
          <span class="text-xs text-muted font-weight-bold me-2 text-uppercase"><i class='bx bx-filter me-1'></i>Filtros rápidos:</span>
          <button type="button" class="btn btn-xs btn-outline-secondary btn-filtro-rapido active" data-tipo="todos" data-estatus="todos">
            Todos
          </button>
          <button type="button" class="btn btn-xs btn-outline-warning btn-filtro-rapido" data-tipo="todos" data-estatus="pendiente_aprobacion">
            Pendientes
          </button>
          <button type="button" class="btn btn-xs btn-outline-info btn-filtro-rapido" data-tipo="prestamo" data-estatus="activo">
            Activos
          </button>
          <button type="button" class="btn btn-xs btn-outline-warning btn-filtro-rapido" data-tipo="prestamo" data-estatus="por_vencer" style="border-color: #fd7e14; color: #fd7e14;">
            <i class='bx bx-time me-1'></i>Por Vencer (≤7d)
          </button>
          <button type="button" class="btn btn-xs btn-outline-danger btn-filtro-rapido" data-tipo="prestamo" data-estatus="vencido">
            <i class='bx bx-alarm-exclamation me-1'></i>Vencidos
          </button>
          <button type="button" class="btn btn-xs btn-outline-danger btn-filtro-rapido" data-tipo="prestamo" data-estatus="en_riesgo">
            <i class='bx bx-error me-1'></i>En Riesgo (Ambos)
          </button>
          <button type="button" class="btn btn-xs btn-outline-success btn-filtro-rapido" data-tipo="prestamo" data-estatus="devuelto">
            Devueltos
          </button>
          <button type="button" class="btn btn-xs btn-outline-primary btn-filtro-rapido" data-tipo="transferencia" data-estatus="completada">
            Transferencias
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Tabla de Movimientos -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex align-items-center justify-content-between">
      <h6 class="m-0 font-weight-bold text-gray-800">
        <i class='bx bx-list-ul text-primary me-1'></i> Registro Histórico de Préstamos y Transferencias
      </h6>
      <span class="badge bg-light text-dark border px-2 py-1" id="lbl-total-registros">0 registros</span>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 text-gray-800" id="tabla-prestamos">
          <thead class="table-light text-uppercase text-secondary font-weight-bold" style="font-size: 0.75rem;">
            <tr>
              <th scope="col" class="ps-3" style="width: 140px;">Folio y Tipo</th>
              <th scope="col">Pieza Cultural</th>
              <th scope="col">Origen ➔ Destino</th>
              <th scope="col" style="width: 150px;">Fechas</th>
              <th scope="col" class="text-center" style="width: 110px;">Estatus</th>
              <th scope="col" class="text-center pe-3" style="width: 100px;">Acciones</th>
            </tr>
          </thead>
          <tbody id="tbody-prestamos" style="font-size: 0.88rem;">
            <!-- Se carga dinámicamente mediante AJAX -->
          </tbody>
        </table>
      </div>

      <!-- Estado Vacío -->
      <div id="empty-state-prestamos" class="text-center py-5 d-none">
        <div class="text-muted mb-2">
          <i class='bx bx-folder-open' style="font-size: 3.5rem; opacity: 0.5;"></i>
        </div>
        <h6 class="font-weight-bold text-gray-700">No se encontraron movimientos registrados</h6>
        <p class="text-muted small mb-3">No hay préstamos o transferencias que coincidan con los criterios de búsqueda.</p>
        <?php if ($canRegistrarPrestamos): ?>
        <button type="button" class="btn btn-primary btn-sm" id="btn-empty-nuevo">
          <i class='bx bx-plus-circle'></i> Registrar Primer Movimiento
        </button>
        <?php endif; ?>
      </div>

      <!-- Spinner de Carga -->
      <div id="loading-state-prestamos" class="text-center py-5">
        <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;">
          <span class="visually-hidden">Cargando...</span>
        </div>
        <p class="text-muted small mt-2">Cargando registros institucionales...</p>
      </div>
    </div>

    <!-- Paginador -->
    <div class="card-footer bg-white border-top d-flex flex-column flex-sm-row justify-content-between align-items-center py-2 px-3">
      <div class="small text-muted mb-2 mb-sm-0" id="info-paginacion">
        Mostrando 0 a 0 de 0 movimientos
      </div>
      <nav aria-label="Navegación de páginas">
        <ul class="pagination pagination-sm mb-0 justify-content-center" id="paginacion-prestamos">
          <!-- Botones de página dinámicos -->
        </ul>
      </nav>
    </div>
  </div>

    </div> <!-- Fin #panel-movimientos -->
    <?php endif; ?>

    <?php if ($canVerColecciones): ?>
    <!-- ========================================================================= -->
    <!-- PANEL 2: EXPLORADOR DE COLECCIONES Y PIEZAS REGISTRADAS                   -->
    <!-- ========================================================================= -->
    <div class="tab-pane fade <?php echo !$canVerMovimientos ? 'show active' : ''; ?>" id="panel-colecciones-piezas" role="tabpanel" aria-labelledby="tab-btn-colecciones">
      
      <!-- Tarjeta de Estadísticas Globales de Colecciones -->
      <div class="row g-2 mb-3" id="banner-stats-colecciones">
        <div class="col-xl-3 col-sm-6">
          <div class="card border-0 shadow-sm bg-white p-3 h-100 kpi-col-acervo" data-acervo-kpi="todos" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div class="d-flex align-items-center">
              <div class="rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background-color: #e8f5e9;">
                <i class='bx bx-cube-alt fs-4 text-success'></i>
              </div>
              <div>
                <div class="text-xs text-uppercase font-weight-bold text-muted">Total Piezas Patrimoniales</div>
                <div class="h4 mb-0 font-weight-bold text-success" id="stat-col-piezas-total">0</div>
                <small class="text-muted">En todo el repositorio</small>
              </div>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-sm-6">
          <div class="card border-0 shadow-sm bg-white p-3 h-100 kpi-col-acervo" data-acervo-kpi="general" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div class="d-flex align-items-center">
              <div class="rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background-color: #ede7f6;">
                <i class='bx bx-book-bookmark fs-4' style="color: #673ab7;"></i>
              </div>
              <div>
                <div class="text-xs text-uppercase font-weight-bold text-muted">Acervo General</div>
                <div class="h4 mb-0 font-weight-bold" style="color: #673ab7;" id="stat-col-piezas-gen">0</div>
                <small class="text-muted">Arte, historia, libros, etc.</small>
              </div>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-sm-6">
          <div class="card border-0 shadow-sm bg-white p-3 h-100 kpi-col-acervo" data-acervo-kpi="arqueologico" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div class="d-flex align-items-center">
              <div class="rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background-color: #fff3e0;">
                <i class='bx bx-landmark fs-4' style="color: #e65100;"></i>
              </div>
              <div>
                <div class="text-xs text-uppercase font-weight-bold text-muted">Arqueología</div>
                <div class="h4 mb-0 font-weight-bold" style="color: #e65100;" id="stat-col-piezas-arq">0</div>
                <small class="text-muted">Acervo arqueológico</small>
              </div>
            </div>
          </div>
        </div>
        <div class="col-xl-3 col-sm-6">
          <div class="card border-0 shadow-sm bg-white p-3 h-100 kpi-col-acervo" data-acervo-kpi="numismatica" style="cursor: pointer; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div class="d-flex align-items-center">
              <div class="rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background-color: #e0f7fa;">
                <i class='bx bx-coin-stack fs-4' style="color: #00838f;"></i>
              </div>
              <div>
                <div class="text-xs text-uppercase font-weight-bold text-muted">Numismática</div>
                <div class="h4 mb-0 font-weight-bold" style="color: #00838f;" id="stat-col-piezas-num">0</div>
                <small class="text-muted">Acervo numismático</small>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="row g-3">
        <!-- PANEL IZQUIERDO: Directorio de Colecciones -->
        <div class="col-xl-4 col-lg-5">
          <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white py-3 border-bottom">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <h6 class="m-0 font-weight-bold text-gray-800">
                  <i class='bx bx-library text-primary me-1'></i> Catálogo de Colecciones
                </h6>
                <span class="badge bg-secondary rounded-pill" id="badge-total-colecciones-lista">0</span>
              </div>
              <!-- Búsqueda rápida de colección -->
              <div class="input-group input-group-sm mb-2">
                <span class="input-group-text bg-light border-end-0"><i class='bx bx-search text-muted'></i></span>
                <input type="text" id="input-buscar-colecciones" class="form-control bg-light border-start-0" placeholder="Buscar colección...">
              </div>
              <!-- Filtros de categoría rápida -->
              <div class="d-flex gap-1 flex-wrap" id="filtros-categoria-colecciones">
                <button type="button" class="btn btn-xs btn-primary active btn-cat-coleccion" data-categoria="todas">
                  Todas
                </button>
                <button type="button" class="btn btn-xs btn-outline-primary btn-cat-coleccion" data-categoria="Colecciones">
                  Colecciones
                </button>
                <button type="button" class="btn btn-xs btn-outline-success btn-cat-coleccion" data-categoria="Historia Natural">
                  Historia Natural
                </button>
                <button type="button" class="btn btn-xs btn-outline-secondary btn-cat-coleccion" data-categoria="Otras Colecciones">
                  Otras
                </button>
              </div>
            </div>
            <div class="card-body p-0">
              <!-- Spinner colecciones -->
              <div id="loading-colecciones-master" class="text-center py-5">
                <div class="spinner-border text-primary spinner-border-sm" role="status"></div>
                <div class="text-muted small mt-2">Cargando catálogo de colecciones...</div>
              </div>
              <!-- Lista interactiva de colecciones -->
              <div id="lista-colecciones-master" class="list-group list-group-flush" style="max-height: 640px; overflow-y: auto;">
                <!-- Se puebla dinámicamente -->
              </div>
            </div>
          </div>
        </div>

        <!-- PANEL DERECHO: Detalle de la Colección y Catálogo de Piezas -->
        <div class="col-xl-8 col-lg-7">
          <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white py-3 border-bottom">
              <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2">
                <div>
                  <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h5 class="mb-0 font-weight-bold text-gray-800" id="vista-col-nombre">Todas las colecciones</h5>
                    <span class="badge bg-dark" id="vista-col-badge-cat">Búsqueda Global</span>
                    <button type="button" class="btn btn-outline-secondary btn-xs d-none" id="btn-ver-todas-colecciones" title="Quitar filtro de colección para buscar en todo el acervo">
                      <i class='bx bx-globe me-1'></i> Ver todas las colecciones
                    </button>
                  </div>
                  <div class="small text-muted mt-1" id="vista-col-descripcion">
                    Busque cualquier pieza del repositorio o seleccione una colección específica del listado izquierdo.
                  </div>
                </div>
                <div class="d-flex align-items-center gap-2" id="vista-col-conteo-contenedor">
                  <span class="badge bg-success-subtle text-success border border-success px-3 py-2 fs-6 font-weight-bold rounded-pill" id="vista-col-badge-total">
                    0 piezas
                  </span>
                </div>
              </div>

              <!-- Filtros de la Colección (Tipo de Acervo + Búsqueda) -->
              <div class="row g-2 mt-3 pt-2 border-top align-items-center">
                <div class="col-sm-5">
                  <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class='bx bx-filter'></i> Catálogo:</span>
                    <select id="select-filtro-acervo-coleccion" class="form-select">
                      <option value="todos">Todos los catálogos</option>
                      <option value="general">Acervo General</option>
                      <option value="arqueologico">Acervo Arqueológico</option>
                      <option value="numismatica">Acervo Numismática</option>
                    </select>
                  </div>
                </div>
                <div class="col-sm-7">
                  <div class="input-group input-group-sm">
                    <input type="text" id="input-buscar-piezas-coleccion" class="form-control" placeholder="Buscar cualquier pieza por título, código, inventario o ubicación...">
                    <button type="button" class="btn btn-outline-secondary" id="btn-limpiar-busqueda-piezas" title="Limpiar búsqueda">
                      <i class='bx bx-x'></i>
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div class="card-body p-3 bg-light" style="min-height: 480px;">
              <!-- Spinner cargando piezas -->
              <div id="loading-piezas-coleccion" class="text-center py-5 d-none">
                <div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem;"></div>
                <div class="text-muted small mt-2">Cargando piezas de la colección...</div>
              </div>

              <!-- Estado sin piezas / no encontradas -->
              <div id="empty-piezas-coleccion" class="text-center py-5 d-none">
                <i class='bx bx-layer-minus text-muted' style="font-size: 3.5rem; opacity: 0.5;"></i>
                <h6 class="font-weight-bold text-gray-700 mt-2">No se encontraron piezas registradas</h6>
                <p class="text-muted small mb-0">Esta colección no tiene piezas que coincidan con los filtros seleccionados.</p>
              </div>

              <!-- Grilla interactiva de piezas -->
              <div class="row g-3" id="grid-piezas-coleccion">
                <!-- Se pueblan las tarjetas dinámicamente -->
              </div>
            </div>

            <!-- Paginador de piezas -->
            <div class="card-footer bg-white border-top d-flex flex-column flex-sm-row justify-content-between align-items-center py-2 px-3">
              <div class="small text-muted mb-2 mb-sm-0" id="info-paginacion-piezas">
                Mostrando 0 a 0 de 0 piezas
              </div>
              <nav aria-label="Paginación de piezas">
                <ul class="pagination pagination-sm mb-0 justify-content-center" id="paginacion-piezas-coleccion">
                  <!-- Botones dinámicos de paginación -->
                </ul>
              </nav>
            </div>
          </div>
        </div>
      </div>

    </div> <!-- Fin #panel-colecciones-piezas -->
    <?php endif; ?>
  </div> <!-- Fin #prestamosTabContent -->

</div>

<!-- ========================================================================= -->
<!-- MODAL: REGISTRAR NUEVO PRÉSTAMO O TRANSFERENCIA                           -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalNuevoMovimiento" tabindex="-1" aria-labelledby="modalNuevoMovimientoLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <form id="formNuevoMovimiento" class="modal-content border-0 shadow-lg" novalidate>
      <div class="modal-header bg-primary text-white py-3">
        <h5 class="modal-title font-weight-bold d-flex align-items-center" id="modalNuevoMovimientoLabel">
          <i class='bx bx-swap-horizontal me-2' style="font-size: 1.4rem;"></i>
          Registrar Préstamo o Transferencia de Pieza
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>

      <div class="modal-body p-4" style="overflow-y: auto; max-height: calc(100vh - 210px);">
          <!-- Alerta explicativa -->
          <div class="alert alert-info border-0 shadow-sm d-flex align-items-center mb-4 py-2 px-3">
            <i class='bx bx-info-circle fs-4 me-2 text-info'></i>
            <span class="small">
              Seleccione la pieza aprobada del catálogo, especifique la sede de origen y la sede de destino, y adjunte obligatoriamente el <strong>oficio oficial</strong> de autorización. Todo movimiento se registra en estado <strong>Pendiente de aprobación</strong>; el administrador asignado al museo de destino deberá aceptarlo para concretar el traslado.
            </span>
          </div>

          <!-- SECCIÓN 1: TIPO DE MOVIMIENTO -->
          <div class="mb-4">
            <label class="form-label font-weight-bold text-gray-800 d-block">
              1. Seleccione el Tipo de Movimiento <span class="text-danger">*</span>
            </label>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="card h-100 p-3 border cursor-pointer tipo-movimiento-card" style="cursor: pointer; transition: all 0.2s;">
                  <div class="form-check d-flex align-items-start">
                    <input class="form-check-input me-3 mt-1" type="radio" name="tipo_movimiento" id="tipo_prestamo" value="prestamo" checked>
                    <div>
                      <span class="font-weight-bold text-gray-800 d-block mb-1">
                        <i class='bx bx-time-five text-info me-1'></i> Préstamo Temporal
                      </span>
                      <small class="text-muted">
                        Salida temporal para exposiciones, préstamo interinstitucional, mantenimiento o comodato. Requiere fecha estimada de devolución y permite registrar el reingreso posterior de la pieza.
                      </small>
                    </div>
                  </div>
                </label>
              </div>

              <div class="col-md-6">
                <label class="card h-100 p-3 border cursor-pointer tipo-movimiento-card" style="cursor: pointer; transition: all 0.2s;">
                  <div class="form-check d-flex align-items-start">
                    <input class="form-check-input me-3 mt-1" type="radio" name="tipo_movimiento" id="tipo_transferencia" value="transferencia">
                    <div>
                      <span class="font-weight-bold text-gray-800 d-block mb-1">
                        <i class='bx bx-right-arrow-alt text-primary me-1'></i> Transferencia Definitiva
                      </span>
                      <small class="text-muted">
                        Cambio permanente de adscripción, acervo o sede entre museos, unidades administrativas u dependencias de gobierno. La nueva ubicación pasa a ser la sede oficial de la pieza.
                      </small>
                    </div>
                  </div>
                </label>
              </div>
            </div>
          </div>

          <!-- SECCIÓN 2: SELECCIÓN DE LA PIEZA -->
          <div class="card bg-light border mb-4">
            <div class="card-body p-3">
              <label class="form-label font-weight-bold text-gray-800 mb-2">
                2. Selección de la Pieza Cultural <span class="text-danger">*</span>
              </label>

              <!-- Buscador interactivo de piezas -->
              <div class="row g-2 mb-2">
                <div class="col-md-4">
                  <select id="modal-select-catalogo" class="form-select form-select-sm">
                    <option value="todos">Todos los catálogos aprobados</option>
                    <option value="general">Acervo General</option>
                    <option value="arqueologico">Acervo Arqueológico</option>
                    <option value="numismatica">Acervo Numismático</option>
                  </select>
                </div>
                <div class="col-md-8">
                  <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class='bx bx-search'></i></span>
                    <input type="text" id="modal-search-pieza" class="form-control" placeholder="Escriba código interno, número de inventario o título de la pieza..." autocomplete="off">
                  </div>
                </div>
              </div>

              <!-- Lista desplegable de resultados de búsqueda -->
              <div id="modal-piezas-resultados" class="list-group mb-2 shadow-sm d-none" style="max-height: 220px; overflow-y: auto;">
                <!-- Resultados renderizados por JS -->
              </div>

              <!-- Lista de piezas seleccionadas (soporta 1 o más piezas) -->
              <div id="modal-pieza-seleccionada" class="card border-primary d-none mt-2">
                <div class="card-header bg-light py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <span class="small font-weight-bold text-primary">
                    <i class='bx bx-layer me-1'></i> Piezas seleccionadas
                    <span class="badge bg-primary text-white ms-1" id="badge-count-piezas-sel">0</span>
                  </span>
                  <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted d-none d-md-inline" id="hint-agregar-mas-piezas">Puede seguir buscando arriba para agregar más piezas</span>
                    <button type="button" id="btn-cambiar-pieza" class="btn btn-outline-danger btn-sm py-0 px-2">
                      <i class='bx bx-trash me-1'></i> Limpiar lista
                    </button>
                  </div>
                </div>
                <div class="card-body p-2" id="lista-piezas-seleccionadas" style="max-height: 230px; overflow-y: auto;"></div>
              </div>

              <!-- Input oculto JSON con todas las piezas seleccionadas -->
              <input type="hidden" name="piezas" id="input_piezas_json" value="[]">

              <!-- Campo Colección de la pieza (Combo Box con recuperación automática) -->
              <div class="mt-3" id="wrapper-coleccion-pieza">
                <label class="form-label small font-weight-bold text-gray-800 d-flex justify-content-between align-items-center mb-1">
                  <span><i class='bx bx-collection text-secondary me-1'></i> Colección a la que pertenece la pieza <span class="text-danger">*</span></span>
                  <span id="badge-coleccion-recuperada" class="badge bg-light text-primary border border-primary font-weight-normal py-1 px-2 d-none" style="font-size: 0.72rem;">
                    <i class='bx bx-check-circle me-1'></i> Colección recuperada
                  </span>
                </label>
                <select class="form-select form-select-sm" name="coleccion" id="select_coleccion" required>
                  <option value="">-- Seleccionar colección --</option>
                  <?php if (!empty($listaColecciones)): ?>
                    <?php foreach ($listaColecciones as $grupo => $items): ?>
                      <?php if (is_array($items)): ?>
                        <optgroup label="<?php echo htmlspecialchars($grupo); ?>">
                          <?php foreach ($items as $col): ?>
                            <option value="<?php echo htmlspecialchars($col); ?>">
                              <?php echo htmlspecialchars($col); ?>
                            </option>
                          <?php endforeach; ?>
                        </optgroup>
                      <?php else: ?>
                        <option value="<?php echo htmlspecialchars($items); ?>">
                          <?php echo htmlspecialchars($items); ?>
                        </option>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  <?php endif; ?>
                  <option value="__otra__">-- Otra colección (especificar) --</option>
                </select>
                <div class="mt-2 d-none" id="wrapper-otra-coleccion">
                  <input type="text" class="form-control form-control-sm" id="input_otra_coleccion" placeholder="Escriba el nombre de la colección personalizada...">
                  <small class="text-muted" style="font-size: 0.72rem;">Indique el nombre exacto de la colección.</small>
                </div>
                <small class="text-muted d-block mt-1" style="font-size: 0.75rem;">
                  Se recupera automáticamente la colección que ya tenía la pieza seleccionada o puede seleccionar otra opción del catálogo.
                </small>
              </div>

              <!-- Inputs ocultos para enviar la pieza seleccionada -->
              <input type="hidden" name="tipo_acervo" id="input_tipo_acervo" value="" required>
              <input type="hidden" name="id_pieza" id="input_id_pieza" value="" required>
            </div>
          </div>

          <!-- SECCIÓN 3: ORIGEN Y DESTINO -->
          <div class="row g-3 mb-4">
            <!-- Columna: ORIGEN -->
            <div class="col-lg-6">
              <div class="card h-100 border-start border-4 border-info shadow-sm">
                <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                  <h6 class="font-weight-bold text-info mb-0">
                    <i class='bx bx-log-out-circle me-1'></i> 3. Origen del Movimiento
                  </h6>
                  <span id="badge-origen-autodetectado" class="badge bg-light text-info border border-info font-weight-normal py-1 px-2 d-none" style="font-size: 0.72rem;">
                    <i class='bx bx-check-circle me-1'></i> Recuperado automáticamente
                  </span>
                </div>
                <div class="card-body p-3">
                  <div class="mb-3">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Tipo de Dependencia / Entidad de Origen <span class="text-danger">*</span>
                    </label>
                    <select class="form-select form-select-sm" name="tipo_origen" id="select_tipo_origen" required>
                      <option value="museo">Museo Institucional</option>
                      <option value="unidad">Unidad Administrativa SCyT</option>
                      <option value="area_scyt">Área / Dirección de la SCyT</option>
                      <option value="otra_dependencia">Otra Dependencia de Gobierno</option>
                    </select>
                  </div>

                  <!-- Selector si es museo institucional -->
                  <div class="mb-3" id="wrapper-museo-origen">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Seleccionar Museo de Origen <span class="text-danger">*</span>
                    </label>
                    <select class="form-select form-select-sm" id="select_museo_origen_catalogo">
                      <option value="" data-id="">-- Seleccionar museo registrado --</option>
                      <?php if (!empty($listaMuseos)): ?>
                        <?php foreach ($listaMuseos as $m): ?>
                          <?php
                            $mId = is_object($m) ? $m->id_museo : $m['id_museo'];
                            $mNombre = is_object($m) ? $m->nombre_museo : $m['nombre_museo'];
                            $mResp = is_object($m) ? ($m->responsable_museo ?? '') : ($m['responsable_museo'] ?? '');
                          ?>
                          <option value="<?php echo htmlspecialchars($mNombre); ?>" 
                                  data-id="<?php echo (int)$mId; ?>"
                                  data-resp="<?php echo htmlspecialchars($mResp); ?>">
                            <?php echo htmlspecialchars($mNombre); ?>
                          </option>
                        <?php endforeach; ?>
                      <?php endif; ?>
                    </select>
                  </div>

                  <input type="hidden" name="id_museo_origen" id="input_id_museo_origen" value="">

                  <!-- Campo de texto si es otra opción distinta a museo -->
                  <div class="mb-3 d-none" id="wrapper-lugar-origen">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Nombre del Lugar / Sede de Origen <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control form-control-sm" name="lugar_origen" id="input_lugar_origen" placeholder="Ej. Bóveda Central / Dirección de Patrimonio">
                    <small class="text-muted" style="font-size: 0.75rem;">Sede donde se encuentra actualmente la pieza.</small>
                  </div>

                  <div>
                    <label class="form-label small font-weight-bold text-gray-800">
                      Responsable / Funcionario que Entrega
                    </label>
                    <input type="text" class="form-control form-control-sm" name="responsable_origen" id="input_responsable_origen" placeholder="Nombre completo del titular o custodio de origen">
                  </div>
                </div>
              </div>
            </div>

            <!-- Columna: DESTINO -->
            <div class="col-lg-6">
              <div class="card h-100 border-start border-4 border-primary shadow-sm">
                <div class="card-header bg-white py-2">
                  <h6 class="font-weight-bold text-primary mb-0">
                    <i class='bx bx-log-in-circle me-1'></i> 4. Destino del Movimiento
                  </h6>
                </div>
                <div class="card-body p-3">
                  <div class="mb-3">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Tipo de Dependencia / Entidad de Destino <span class="text-danger">*</span>
                    </label>
                    <select class="form-select form-select-sm" name="tipo_destino" id="select_tipo_destino" required>
                      <option value="museo">Museo Institucional</option>
                      <option value="unidad">Unidad Administrativa SCyT</option>
                      <option value="area_scyt">Área / Dirección de la SCyT</option>
                      <option value="otra_dependencia">Otra Dependencia de Gobierno</option>
                    </select>
                  </div>

                  <!-- Selector si es museo institucional -->
                  <div class="mb-3" id="wrapper-museo-destino">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Seleccionar Museo de Destino <span class="text-danger">*</span>
                    </label>
                    <select class="form-select form-select-sm" id="select_museo_destino_catalogo">
                      <option value="" data-id="">-- Seleccionar museo registrado --</option>
                      <?php if (!empty($listaMuseos)): ?>
                        <?php foreach ($listaMuseos as $m): ?>
                          <?php
                            $mId = is_object($m) ? $m->id_museo : $m['id_museo'];
                            $mNombre = is_object($m) ? $m->nombre_museo : $m['nombre_museo'];
                            $mResp = is_object($m) ? ($m->responsable_museo ?? '') : ($m['responsable_museo'] ?? '');
                          ?>
                          <option value="<?php echo htmlspecialchars($mNombre); ?>"
                                  data-id="<?php echo (int)$mId; ?>"
                                  data-resp="<?php echo htmlspecialchars($mResp); ?>">
                            <?php echo htmlspecialchars($mNombre); ?>
                          </option>
                        <?php endforeach; ?>
                      <?php endif; ?>
                    </select>
                  </div>

                  <input type="hidden" name="id_museo_destino" id="input_id_museo_destino" value="">

                  <!-- Campo de texto si es otra opción distinta a museo -->
                  <div class="mb-3 d-none" id="wrapper-lugar-destino">
                    <label class="form-label small font-weight-bold text-gray-800">
                      Nombre del Lugar / Sede de Destino <span class="text-danger">*</span>
                    </label>
                    <input type="text" class="form-control form-control-sm" name="lugar_destino" id="input_lugar_destino" placeholder="Ej. Galería Universitaria / Palacio de Gobierno">
                    <small class="text-muted" style="font-size: 0.75rem;">Sede donde se exhibirá, resguardará o transferirá.</small>
                  </div>

                  <div>
                    <label class="form-label small font-weight-bold text-gray-800">
                      Responsable / Funcionario que Recibe
                    </label>
                    <input type="text" class="form-control form-control-sm" name="responsable_destino" id="input_responsable_destino" placeholder="Nombre completo del titular o receptor en destino">
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- SECCIÓN 4: FECHAS, OFICIO Y CONDICIONES -->
          <div class="card border mb-3">
            <div class="card-header bg-white py-2">
              <h6 class="font-weight-bold text-gray-800 mb-0">
                <i class='bx bx-calendar-event me-1'></i> 5. Fechas, Justificación y Oficio de Autorización
              </h6>
            </div>
            <div class="card-body p-3">
              <div class="row g-3">
                <!-- Fecha Salida -->
                <div class="col-md-6 col-lg-3">
                  <label class="form-label small font-weight-bold text-gray-800">
                    Fecha de Salida <span class="text-danger">*</span>
                  </label>
                  <input type="date" class="form-control form-control-sm" name="fecha_salida" id="input_fecha_salida" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <!-- Fecha Devolución Estimada (solo si préstamo) -->
                <div class="col-md-6 col-lg-3" id="wrapper-fecha-devolucion">
                  <label class="form-label small font-weight-bold text-gray-800">
                    Fecha Estimada Retorno <span class="text-danger">*</span>
                  </label>
                  <input type="date" class="form-control form-control-sm" name="fecha_devolucion_estimada" id="input_fecha_devolucion_estimada">
                  <small class="text-muted" style="font-size: 0.72rem;">Plazo pactado para retornar la pieza.</small>
                </div>

                <!-- No. Oficio Autorización -->
                <div class="col-md-6 col-lg-4">
                  <label class="form-label small font-weight-bold text-gray-800">
                    No. de Oficio / Memorándum
                  </label>
                  <input type="text" class="form-control form-control-sm" name="no_oficio_autorizacion" id="input_no_oficio" placeholder="Ej. SCyT/DPCVT/2026-0158">
                </div>

                <!-- Formato de Salida (Préstamo) / Oficio de Transferencia (Transferencia) -->
                <div class="col-md-6 col-lg-4" id="wrapper-archivo-oficio-salida">
                  <label class="form-label small font-weight-bold text-gray-800">
                    <i class='bx bxs-file-pdf text-danger me-1'></i><span id="lbl-archivo-oficio-salida">Formato de Salida (PDF)</span> <span class="text-danger">*</span>
                  </label>
                  <input type="file" class="form-control form-control-sm" name="archivo_oficio" id="input_archivo_oficio" accept=".pdf,application/pdf" required>
                  <small class="text-muted" style="font-size: 0.72rem;">Solo PDF (.pdf), máx. 20 MB.</small>
                </div>

                <!-- Formato de Ingreso (Obligatorio solo para Préstamo, solo PDF) -->
                <div class="col-md-6 col-lg-4" id="wrapper-archivo-oficio-ingreso">
                  <label class="form-label small font-weight-bold text-gray-800">
                    <i class='bx bxs-file-pdf text-danger me-1'></i>Formato de Ingreso (PDF) <span class="text-danger">*</span>
                  </label>
                  <input type="file" class="form-control form-control-sm" name="archivo_oficio_ingreso" id="input_archivo_oficio_ingreso" accept=".pdf,application/pdf" required>
                  <small class="text-muted" style="font-size: 0.72rem;">Solo PDF (.pdf), máx. 20 MB.</small>
                </div>

                <!-- Motivo del Movimiento -->
                <div class="col-12">
                  <label class="form-label small font-weight-bold text-gray-800">
                    Motivo o Justificación del Movimiento <span class="text-danger">*</span>
                  </label>
                  <textarea class="form-control form-control-sm" name="motivo" id="input_motivo" rows="2" placeholder="Describa el propósito: Exposición temporal conmemorativa, convenio de colaboración, comodato interinstitucional, reasignación patrimonial definitiva..." required></textarea>
                </div>

                <!-- Condiciones de Entrega -->
                <div class="col-md-6">
                  <label class="form-label small font-weight-bold text-gray-800">
                    Condiciones Físicas de Entrega
                  </label>
                  <textarea class="form-control form-control-sm" name="condiciones_entrega" id="input_condiciones_entrega" rows="2" placeholder="Estado de conservación al salir, embalaje utilizado, observaciones de seguridad..."></textarea>
                </div>

                <!-- Observaciones -->
                <div class="col-md-6">
                  <label class="form-label small font-weight-bold text-gray-800">
                    Observaciones Adicionales
                  </label>
                  <textarea class="form-control form-control-sm" name="observaciones" id="input_observaciones" rows="2" placeholder="Notas de transporte, seguro contratado o precisiones del movimiento..."></textarea>
                </div>
              </div>
            </div>
          </div>

        </div>

        <div class="modal-footer bg-light py-2 px-3">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-sm font-weight-bold px-4" id="btn-guardar-movimiento">
            <i class='bx bx-check-circle me-1'></i> Confirmar y Registrar Movimiento
          </button>
        </div>
      </form>
    </div>
  </div>

<!-- ========================================================================= -->
<!-- MODAL: REGISTRAR DEVOLUCIÓN DE PRÉSTAMO                                   -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalDevolucionPrestamo" tabindex="-1" aria-labelledby="modalDevolucionPrestamoLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form id="formDevolverPrestamo" class="modal-content border-0 shadow-lg" enctype="multipart/form-data" novalidate>
      <div class="modal-header bg-success text-white py-3">
        <h5 class="modal-title font-weight-bold d-flex align-items-center" id="modalDevolucionPrestamoLabel">
          <i class='bx bx-clipboard-check me-2' style="font-size: 1.4rem;"></i>
          Registrar Devolución de Préstamo
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>

      <div class="modal-body p-4" style="overflow-y: auto; max-height: calc(100vh - 210px);">
          <input type="hidden" name="id_movimiento" id="dev_id_movimiento" value="">
          <input type="hidden" name="ids_movimientos" id="dev_ids_movimientos" value="">

          <!-- Tarjeta de Resumen del Préstamo (Individual) -->
          <div id="dev-resumen-individual" class="card bg-light border mb-4">
            <div class="card-body p-3">
              <div class="row align-items-center">
                <div class="col-auto">
                  <img id="dev_pieza_foto" src="assets/img/placeholder.png" alt="Foto" class="rounded border" style="width: 65px; height: 65px; object-fit: cover;">
                </div>
                <div class="col">
                  <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge bg-secondary font-monospace" id="dev_folio">PRE-2026-0001</span>
                    <span class="badge bg-info" id="dev_pieza_codigo">CI-001</span>
                  </div>
                  <h6 class="font-weight-bold text-gray-900 mb-1" id="dev_pieza_titulo">Título de la pieza</h6>
                  <div class="small text-muted">
                    <span><strong>Prestado a:</strong> <span id="dev_lugar_destino" class="text-primary font-weight-bold">Museo</span></span>
                    <span class="ms-3"><strong>Fecha salida:</strong> <span id="dev_fecha_salida">--</span></span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Lista de Piezas del Mismo Préstamo Múltiple (mismos formatos de salida e ingreso) -->
          <div id="dev-lote-container" class="card border-success mb-4 d-none">
            <div class="card-header bg-success bg-opacity-10 py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
              <div>
                <span class="font-weight-bold text-success small">
                  <i class='bx bx-layer me-1'></i>Préstamo múltiple (mismos formatos de salida e ingreso)
                </span>
                <span class="badge bg-success ms-2" id="dev-lote-badge-count">0 de 0 seleccionadas</span>
              </div>
              <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-success py-0 px-2" id="btn-dev-lote-todas" style="font-size: 0.75rem;">
                  <i class='bx bx-check-square me-1'></i>Seleccionar todas
                </button>
                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btn-dev-lote-solo-actual" style="font-size: 0.75rem;">
                  Solo esta pieza
                </button>
              </div>
            </div>
            <div class="card-body p-2">
              <div id="dev-lista-lote" class="list-group list-group-flush" style="max-height: 220px; overflow-y: auto;"></div>
            </div>
            <div class="card-footer bg-light py-1 px-3 small text-muted">
              <i class='bx bx-file me-1 text-success'></i>Los nuevos formatos de <strong>Salida</strong> e <strong>Ingreso</strong> (PDF) que adjunte abajo se aplicarán a todas las piezas seleccionadas.
            </div>
          </div>

          <div class="alert alert-success border-0 small py-2 px-3 mb-3">
            <i class='bx bx-info-circle me-1'></i> Al confirmar la devolución, el estatus pasará a <strong>Devuelto</strong> y la ubicación física de cada pieza devuelta se actualizará a su sede de reincorporación original.
          </div>

          <div class="row g-3">
            <!-- Fecha de devolución real -->
            <div class="col-md-6">
              <label class="form-label small font-weight-bold text-gray-800">
                Fecha Real de Devolución <span class="text-danger">*</span>
              </label>
              <input type="date" class="form-control form-control-sm" name="fecha_devolucion_real" id="dev_fecha_real" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <!-- Lugar de Reincorporación / Retorno -->
            <div class="col-md-6">
              <label class="form-label small font-weight-bold text-gray-800 d-flex justify-content-between align-items-center mb-1">
                <span><i class='bx bx-lock-alt text-secondary me-1'></i> Lugar de Reincorporación <span class="text-danger">*</span></span>
                <span class="badge bg-light text-secondary border py-1 px-2 font-weight-normal" style="font-size: 0.7rem;">
                  <i class='bx bx-pin me-1 text-primary'></i>Sede fija de origen
                </span>
              </label>
              <div class="input-group input-group-sm">
                <span class="input-group-text bg-light text-muted border-end-0"><i class='bx bx-building-house'></i></span>
                <input type="text" class="form-control form-control-sm bg-light text-dark font-weight-bold border-start-0" name="lugar_devolucion" id="dev_lugar_reinstalacion" placeholder="Sede de origen" readonly required style="cursor: not-allowed;" title="Lugar bloqueado: la pieza debe regresar a su sede de origen">
              </div>
              <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">
                <i class='bx bx-info-circle me-1 text-info'></i>La pieza se reincorpora automáticamente a su recinto de custodia original.
              </small>
            </div>

            <!-- No. de Oficio de Devolución (Opcional) -->
            <div class="col-12">
              <label class="form-label small font-weight-bold text-gray-800">
                No. de Oficio de Devolución
              </label>
              <input type="text" class="form-control form-control-sm" name="no_oficio_devolucion" id="dev_no_oficio" placeholder="Ej. SCyT/DPCVT/DEV-2026-0042">
            </div>

            <!-- Formato de Salida de Devolución (Obligatorio, solo PDF) -->
            <div class="col-md-6">
              <label class="form-label small font-weight-bold text-gray-800">
                <i class='bx bxs-file-pdf text-danger me-1'></i>Formato de Salida — Devolución (PDF) <span class="text-danger">*</span>
              </label>
              <input type="file" class="form-control form-control-sm" name="archivo_oficio_devolucion" id="dev_archivo_oficio" accept=".pdf,application/pdf" required>
              <small class="text-muted" style="font-size: 0.72rem;">Únicamente formato PDF (.pdf), máx. 20 MB.</small>
            </div>

            <!-- Formato de Ingreso de Devolución (Obligatorio, solo PDF) -->
            <div class="col-md-6">
              <label class="form-label small font-weight-bold text-gray-800">
                <i class='bx bxs-file-pdf text-danger me-1'></i>Formato de Ingreso — Devolución (PDF) <span class="text-danger">*</span>
              </label>
              <input type="file" class="form-control form-control-sm" name="archivo_oficio_devolucion_ingreso" id="dev_archivo_oficio_ingreso" accept=".pdf,application/pdf" required>
              <small class="text-muted" style="font-size: 0.72rem;">Únicamente formato PDF (.pdf), máx. 20 MB.</small>
            </div>

            <!-- Condiciones físicas de entrega en devolución -->
            <div class="col-12">
              <label class="form-label small font-weight-bold text-gray-800">
                Condiciones Físicas de Entrega <span class="text-danger">*</span>
              </label>
              <textarea class="form-control form-control-sm" name="condiciones_devolucion" id="dev_condiciones" rows="2" placeholder="Describa el estado de conservación y condiciones físicas al entregar la pieza en devolución (íntegro, sin alteraciones, empaque sellado...)" required></textarea>
            </div>

            <!-- Observaciones de Devolución -->
            <div class="col-12">
              <label class="form-label small font-weight-bold text-gray-800">
                Observaciones de Devolución
              </label>
              <textarea class="form-control form-control-sm" name="observaciones_devolucion" id="dev_observaciones" rows="2" placeholder="Notas sobre el acta de entrega-recepción de retorno o detalles del personal que entregó..."></textarea>
            </div>
          </div>

        </div>

        <div class="modal-footer bg-light py-2 px-3">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-success btn-sm font-weight-bold px-4" id="btn-confirmar-devolucion">
            <i class='bx bx-check-double me-1'></i> Registrar Devolución Concluida
          </button>
        </div>
      </form>
    </div>
  </div>

<!-- ========================================================================= -->
<!-- MODAL: DETALLE / EXPEDIENTE DEL MOVIMIENTO                                -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalDetalleMovimiento" tabindex="-1" aria-labelledby="modalDetalleMovimientoLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-dark text-white py-3">
        <div class="d-flex align-items-center">
          <i class='bx bx-file-blank me-2' style="font-size: 1.5rem;"></i>
          <div>
            <h5 class="modal-title font-weight-bold mb-0" id="modalDetalleMovimientoLabel">
              Expediente Institucional de Movimiento
            </h5>
            <small class="text-muted text-light opacity-75" id="det-folio-sub">Folio: ---</small>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <button type="button" id="btn-imprimir-expediente" class="btn btn-outline-light btn-sm">
            <i class='bx bx-printer'></i> Imprimir
          </button>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
      </div>

      <div class="modal-body p-4" id="printable-expediente-body" style="overflow-y: auto; max-height: calc(100vh - 210px);">
        <!-- Encabezado del Expediente -->
        <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
          <div>
            <span class="badge bg-primary px-2 py-1 fs-6 font-monospace" id="det-folio">FOLIO</span>
            <span class="badge ms-2" id="det-tipo-badge">Tipo</span>
            <span class="badge ms-2" id="det-estatus-badge">Estatus</span>
          </div>
          <div class="text-end text-muted small">
            <div><strong>Fecha de Salida:</strong> <span id="det-fecha-salida">--</span></div>
            <div id="det-wrapper-estimada"><strong>Fecha Retorno Estimada:</strong> <span id="det-fecha-estimada">--</span></div>
            <div id="det-wrapper-real" class="d-none text-success"><strong>Fecha Devolución Real:</strong> <span id="det-fecha-real">--</span></div>
          </div>
        </div>

        <!-- Ficha de la Pieza -->
        <div class="card border mb-3">
          <div class="card-header bg-light py-2 font-weight-bold text-gray-800 small">
            <i class='bx bx-cube me-1'></i> Bien Cultural Objeto del Movimiento
          </div>
          <div class="card-body p-3">
            <div class="row align-items-center">
              <div class="col-auto">
                <img id="det-pieza-foto" src="assets/img/placeholder.png" alt="Pieza" class="rounded border shadow-sm" style="width: 80px; height: 80px; object-fit: cover;">
              </div>
              <div class="col">
                <h6 class="font-weight-bold text-gray-900 mb-1" id="det-pieza-titulo">Título de la Pieza</h6>
                <div class="small text-muted mb-1">
                  <span><strong>Código interno:</strong> <span id="det-pieza-codigo">--</span></span>
                  <span class="ms-3"><strong>Catálogo:</strong> <span id="det-pieza-catalogo">--</span></span>
                  <span class="ms-3"><strong>Colección:</strong> <span id="det-pieza-coleccion">--</span></span>
                </div>
                <div class="small text-muted">
                  <i class='bx bx-map-pin text-danger'></i> <strong>Ubicación actual registrada:</strong> <span id="det-pieza-ubicacion" class="text-primary font-weight-bold">--</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Flujo Visual Origen -> Destino -->
        <div class="card border mb-3">
          <div class="card-header bg-light py-2 font-weight-bold text-gray-800 small">
            <i class='bx bx-trip me-1'></i> Trayecto del Movimiento
          </div>
          <div class="card-body p-3">
            <div class="row g-3 align-items-center text-center text-sm-start">
              <div class="col-sm-5">
                <div class="p-2 border rounded bg-light">
                  <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                    <i class='bx bx-log-out-circle'></i> Sede de Origen
                  </div>
                  <div class="font-weight-bold text-gray-900" id="det-lugar-origen">--</div>
                  <div class="small text-muted" id="det-tipo-origen">--</div>
                  <div class="small text-secondary mt-1"><strong>Entrega:</strong> <span id="det-responsable-origen">--</span></div>
                </div>
              </div>
              <div class="col-sm-2 text-center my-2 my-sm-0">
                <i class='bx bx-right-arrow-alt text-primary d-none d-sm-inline' style="font-size: 2.2rem;"></i>
                <i class='bx bx-down-arrow-alt text-primary d-sm-none' style="font-size: 2.2rem;"></i>
              </div>
              <div class="col-sm-5">
                <div class="p-2 border rounded bg-light">
                  <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                    <i class='bx bx-log-in-circle'></i> Sede de Destino
                  </div>
                  <div class="font-weight-bold text-gray-900" id="det-lugar-destino">--</div>
                  <div class="small text-muted" id="det-tipo-destino">--</div>
                  <div class="small text-secondary mt-1"><strong>Recibe:</strong> <span id="det-responsable-destino">--</span></div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Justificación y Datos Administrativos -->
        <div class="card border mb-3">
          <div class="card-header bg-light py-2 font-weight-bold text-gray-800 small">
            <i class='bx bx-detail me-1'></i> Datos Administrativos y Justificación
          </div>
          <div class="card-body p-3 small">
            <div class="row g-2 mb-2">
              <div class="col-md-6">
                <strong>No. de Oficio / Autorización:</strong>
                <div id="det-no-oficio" class="text-gray-900 font-monospace">--</div>
              </div>
              <div class="col-md-6">
                <strong>Registrado por:</strong>
                <div id="det-usuario-registro" class="text-gray-900">--</div>
              </div>
            </div>

            <!-- Oficio Digital Adjunto -->
            <div class="mb-2 p-2 bg-white rounded border">
              <strong class="d-block mb-1"><i class='bx bx-file-blank text-primary'></i> Documento de Oficio Adjunto:</strong>
              <div id="det-oficio-container">
                <span class="text-muted small">Sin archivo digital adjunto</span>
              </div>
            </div>

            <div class="mb-2">
              <strong>Motivo del Movimiento:</strong>
              <div id="det-motivo" class="text-gray-800 p-2 bg-light rounded mt-1">--</div>
            </div>

            <div class="row g-2 mb-2">
              <div class="col-md-6">
                <strong>Condiciones Físicas de Entrega:</strong>
                <div id="det-condiciones-entrega" class="text-gray-800 p-2 bg-light rounded mt-1">--</div>
              </div>
              <div class="col-md-6">
                <strong>Condiciones Físicas de Devolución:</strong>
                <div id="det-condiciones-devolucion" class="text-gray-800 p-2 bg-light rounded mt-1">--</div>
              </div>
            </div>

            <div class="mb-0">
              <strong>Observaciones Registradas:</strong>
              <div id="det-observaciones" class="text-muted p-2 bg-light rounded mt-1 font-monospace" style="white-space: pre-line;">--</div>
            </div>
          </div>
        </div>

        <!-- Dictamen Institucional de la Sede Receptora -->
        <div class="card border mb-3 d-none" id="det-card-dictamen">
          <div class="card-header bg-light py-2 font-weight-bold text-gray-800 small d-flex justify-content-between align-items-center">
            <span><i class='bx bx-clipboard-check me-1'></i> Dictamen de la Sede Receptora</span>
            <span class="badge" id="det-dictamen-badge">Dictamen</span>
          </div>
          <div class="card-body p-3 small">
            <div class="row g-2 mb-2">
              <div class="col-md-6">
                <strong>Dictaminado por:</strong>
                <div id="det-dictamen-usuario" class="text-gray-900 font-weight-bold">--</div>
              </div>
              <div class="col-md-6">
                <strong>Fecha de Dictamen:</strong>
                <div id="det-dictamen-fecha" class="text-gray-900">--</div>
              </div>
            </div>

            <div id="det-wrapper-motivo-declinacion" class="mb-2 d-none">
              <strong class="text-danger"><i class='bx bx-x-circle me-1'></i> Motivo de Declinación / Rechazo:</strong>
              <div id="det-motivo-declinacion" class="text-danger p-2 bg-danger-subtle rounded mt-1 border border-danger">--</div>
            </div>

            <div id="det-wrapper-obs-dictamen" class="mb-0 d-none">
              <strong>Observaciones del Dictamen:</strong>
              <div id="det-observaciones-dictamen" class="text-muted p-2 bg-light rounded mt-1">--</div>
            </div>
          </div>
        </div>

      </div>

      <div class="modal-footer bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <div id="det-acciones-dictamen" class="d-none gap-2">
          <button type="button" class="btn btn-outline-danger btn-sm" id="btn-detalle-declinar">
            <i class='bx bx-x-circle me-1'></i> Declinar Movimiento
          </button>
          <button type="button" class="btn btn-success btn-sm font-weight-bold" id="btn-detalle-aceptar">
            <i class='bx bx-check-circle me-1'></i> Aceptar Movimiento
          </button>
        </div>
        <button type="button" class="btn btn-secondary btn-sm ms-auto" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Visor de Oficio Adjunto -->
<div class="modal fade" id="modalVisorOficio" tabindex="-1" aria-labelledby="modalVisorOficioLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 92%;">
    <div class="modal-content shadow-lg border-0">
      <div class="modal-header bg-primary text-white py-2 px-3 d-flex align-items-center justify-content-between">
        <h6 class="modal-title font-weight-bold d-flex align-items-center gap-2 mb-0" id="modalVisorOficioLabel">
          <i class='bx bx-file-blank fs-5'></i>
          <span id="visor-oficio-titulo">Visor de Oficio Oficial Adjunto</span>
        </h6>
        <div class="d-flex align-items-center gap-2">
          <a href="#" id="btn-descargar-oficio-visor" class="btn btn-light btn-sm font-weight-bold shadow-sm" download>
            <i class='bx bx-download me-1 text-primary'></i> Descargar Oficio
          </a>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
      </div>
      <div class="modal-body p-0 position-relative" style="min-height: 550px; max-height: 82vh; overflow-y: auto; background-color: #f8f9fa;">
        <!-- Indicador de Carga -->
        <div id="visor-oficio-loading" class="d-flex flex-column align-items-center justify-content-center text-dark py-5" style="min-height: 400px;">
          <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;"></div>
          <span class="fs-6 font-weight-bold text-gray-800">Cargando documento...</span>
          <small class="text-muted">Preparando vista previa en el visor</small>
        </div>

        <!-- Contenedor PDF -->
        <div id="visor-container-pdf" class="d-none w-100 h-100" style="min-height: 550px;">
          <iframe id="visor-iframe-pdf" src="" class="w-100 border-0 bg-white" style="height: 78vh; min-height: 550px;" allowfullscreen></iframe>
        </div>

        <!-- Contenedor Imagen -->
        <div id="visor-container-img" class="d-none w-100 text-center p-3">
          <img id="visor-img-preview" src="" alt="Oficio Adjunto" class="img-fluid rounded shadow-sm border bg-white" style="max-height: 78vh; object-fit: contain;">
        </div>

        <!-- Contenedor Otros Formatos (Word, Excel, etc.) -->
        <div id="visor-container-no-preview" class="d-none text-center text-dark py-5 px-3">
          <i class='bx bxs-file-doc text-warning' style="font-size: 5rem;"></i>
          <h5 class="mt-3 font-weight-bold text-gray-800" id="visor-no-preview-filename">documento.docx</h5>
          <p class="text-muted small mx-auto" style="max-width: 500px;">
            Este formato de archivo no cuenta con visualizador nativo en el navegador web. Puedes descargarlo de manera segura en tu equipo para abrirlo con la aplicación correspondiente.
          </p>
          <a href="#" id="btn-descargar-oficio-alt" class="btn btn-warning btn-sm font-weight-bold mt-2 shadow" download>
            <i class='bx bx-download me-1'></i> Descargar Documento
          </a>
        </div>
      </div>
      <div class="modal-footer bg-light py-2 px-3 d-flex justify-content-between align-items-center">
        <div class="small text-muted" id="visor-oficio-meta">
          <i class='bx bx-check-shield text-success me-1'></i> Documento oficial resguardado en el repositorio institucional
        </div>
        <div class="d-flex gap-2">
          <a href="#" id="btn-abrir-nueva-pestana" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm">
            <i class='bx bx-link-external me-1'></i> Abrir en Pestaña Nueva
          </a>
          <button type="button" class="btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL: FICHA TÉCNICA Y ANTECEDENTES DE LA PIEZA CULTURAL                  -->
<!-- ========================================================================= -->
<div class="modal fade" id="modalDetallePiezaColeccion" tabindex="-1" aria-labelledby="modalDetallePiezaColeccionLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 90%;">
    <div class="modal-content shadow-lg border-0">
      <div class="modal-header bg-dark text-white py-3 px-4 d-flex align-items-center justify-content-between">
        <h5 class="modal-title font-weight-bold d-flex align-items-center gap-2 mb-0" id="modalDetallePiezaColeccionLabel">
          <i class='bx bx-info-circle text-info fs-4'></i>
          <span>Ficha Técnica y Expediente de Pieza Cultural</span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-4 bg-light" style="max-height: calc(100vh - 180px); overflow-y: auto;">
        <!-- Indicador de Carga -->
        <div id="modal-detalle-pieza-loading" class="text-center py-5">
          <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>
          <div class="text-gray-800 font-weight-bold mt-2">Cargando expediente técnico...</div>
        </div>

        <div id="modal-detalle-pieza-content" class="d-none">
          <div class="row g-4 mb-4">
            <!-- Columna Izquierda: Fotografía -->
            <div class="col-lg-5 col-md-6 text-center">
              <div class="card border-0 shadow-sm p-2 bg-white">
                <div class="position-relative d-inline-block w-100" style="min-height: 280px; max-height: 380px; background-color: #f8f9fa; border-radius: 6px; overflow: hidden; display: flex; align-items: center; justify-content: center;">
                  <img id="ficha-pieza-img" src="" alt="Fotografía de la pieza" class="img-fluid rounded" style="max-height: 370px; object-fit: contain;">
                  <div id="ficha-pieza-img-fallback" class="d-none text-muted py-5">
                    <i class='bx bx-image' style="font-size: 5rem; opacity: 0.4;"></i>
                    <div class="small mt-1">Sin fotografía registrada</div>
                  </div>
                </div>
                <div class="mt-2 d-flex justify-content-center gap-2">
                  <a href="#" id="btn-ficha-descargar-img" target="_blank" class="btn btn-outline-secondary btn-sm" download>
                    <i class='bx bx-download me-1'></i> Descargar Imagen
                  </a>
                </div>
              </div>
            </div>

            <!-- Columna Derecha: Metadatos Oficiales -->
            <div class="col-lg-7 col-md-6">
              <div class="card border-0 shadow-sm p-3 bg-white h-100">
                <div class="d-flex align-items-start justify-content-between mb-2">
                  <span class="badge bg-primary px-2 py-1" id="ficha-pieza-badge-catalogo">Acervo General</span>
                  <span class="badge bg-secondary px-2 py-1" id="ficha-pieza-badge-estado">Buen estado</span>
                </div>
                <h4 class="font-weight-bold text-gray-900 mb-2" id="ficha-pieza-titulo">-</h4>

                <div class="table-responsive">
                  <table class="table table-sm table-striped align-middle mb-0" style="font-size: 0.9rem;">
                    <tbody>
                      <tr>
                        <th class="text-muted" style="width: 38%;">Código Interno:</th>
                        <td class="font-weight-bold text-primary" id="ficha-pieza-codigo">-</td>
                      </tr>
                      <tr>
                        <th class="text-muted">No. de Inventario:</th>
                        <td class="font-weight-bold" id="ficha-pieza-inventario">-</td>
                      </tr>
                      <tr>
                        <th class="text-muted">Colección:</th>
                        <td><span class="badge bg-info text-dark" id="ficha-pieza-coleccion">-</span></td>
                      </tr>
                      <tr>
                        <th class="text-muted">Ubicación Física Actual:</th>
                        <td class="font-weight-bold" id="ficha-pieza-ubicacion">-</td>
                      </tr>
                      <tr id="ficha-row-autor">
                        <th class="text-muted">Autor / Creador:</th>
                        <td id="ficha-pieza-autor">-</td>
                      </tr>
                      <tr id="ficha-row-cultura">
                        <th class="text-muted">Cultura / Época:</th>
                        <td id="ficha-pieza-cultura">-</td>
                      </tr>
                      <tr id="ficha-row-materia">
                        <th class="text-muted">Materia / Técnica:</th>
                        <td id="ficha-pieza-materia">-</td>
                      </tr>
                      <tr id="ficha-row-medidas">
                        <th class="text-muted">Medidas / Dimensiones:</th>
                        <td id="ficha-pieza-medidas">-</td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <div class="mt-3">
                  <div class="text-xs font-weight-bold text-muted text-uppercase mb-1">Descripción / Observaciones:</div>
                  <div class="p-2 bg-light rounded text-muted small" style="max-height: 110px; overflow-y: auto;" id="ficha-pieza-descripcion">
                    Sin observaciones adicionales registradas.
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Historial de Movimientos de la Pieza -->
          <div class="card border-0 shadow-sm bg-white">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex align-items-center justify-content-between">
              <h6 class="m-0 font-weight-bold text-gray-800">
                <i class='bx bx-history text-primary me-1'></i> Historial de Préstamos y Transferencias de esta Pieza
              </h6>
              <span class="badge bg-light text-dark border" id="ficha-historial-conteo">0 movimientos</span>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0" style="font-size: 0.85rem;">
                  <thead class="table-light text-muted">
                    <tr>
                      <th class="ps-3">Folio</th>
                      <th>Tipo</th>
                      <th>Origen ➔ Destino</th>
                      <th>Fechas</th>
                      <th class="text-center">Estatus</th>
                    </tr>
                  </thead>
                  <tbody id="ficha-historial-tbody">
                    <!-- Dinámico -->
                  </tbody>
                </table>
              </div>
              <div id="ficha-historial-empty" class="text-center py-4 d-none text-muted small">
                <i class='bx bx-file-blank fs-3 opacity-50 mb-1'></i>
                <div>Esta pieza no tiene antecedentes de préstamos o transferencias registrados en el sistema.</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer bg-white py-3 px-4 d-flex justify-content-between align-items-center">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
          Cerrar
        </button>
        <?php if ($canRegistrarPrestamos): ?>
        <button type="button" class="btn btn-primary btn-sm font-weight-bold shadow-sm" id="btn-ficha-iniciar-movimiento">
          <i class='bx bx-transfer-alt me-1'></i> Prestar / Transferir esta Pieza
        </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once INCLUDES . 'admin/dashboardBottom.php'; ?>
