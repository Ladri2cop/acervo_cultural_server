/**
 * JavaScript para el módulo de Préstamos y Transferencias de Acervo
 * Secretaría de Cultura y Turismo
 */

$(document).ready(function () {
  'use strict';

  // =========================================================================
  // ESTADO DE LA VISTA
  // =========================================================================
  let estado = {
    page: 1,
    perPage: 10,
    tipoMovimiento: 'todos',
    estatus: 'todos',
    tipoAcervo: 'todos',
    search: '',
    searchTimer: null,
    piezaSearchTimer: null,
    piezaSeleccionada: null
  };

  const estadoColecciones = {
    cargado: false,
    cargando: false,
    resumen: null,
    categoriaFiltro: 'todas',
    terminoColeccion: '',
    coleccionSeleccionada: null,
    tipoAcervoFiltro: 'todos',
    terminoPiezas: '',
    paginaActual: 1,
    limitePorPagina: 12,
    piezasTimer: null
  };

  const permisosUsuario = {
    verMovimientos: $('#perm_ver_movimientos').val() === '1',
    verColecciones: $('#perm_ver_colecciones').val() === '1',
    registrar: $('#perm_registrar_prestamos').val() === '1',
    dictaminar: $('#perm_dictaminar_prestamos').val() === '1',
    devolver: $('#perm_devolver_prestamos').val() === '1',
    cancelar: $('#perm_cancelar_prestamos').val() === '1'
  };

  // =========================================================================
  // INICIALIZACIÓN
  // =========================================================================
  configurarEventos();
  if (permisosUsuario.verMovimientos) {
    cargarMovimientos();
  }
  if (permisosUsuario.verColecciones) {
    cargarResumenColecciones(); // Carga previa en segundo plano para poblar indicadores globales
  }

  // =========================================================================
  // CONFIGURACIÓN DE EVENTOS
  // =========================================================================
  function configurarEventos() {
    // Filtros de tabla
    $('#filter-tipo-movimiento').on('change', function () {
      estado.tipoMovimiento = $(this).val();
      estado.page = 1;
      sincronizarBotonesRapidos(estado.tipoMovimiento, estado.estatus);
      cargarMovimientos();
    });

    $('#filter-estatus').on('change', function () {
      estado.estatus = $(this).val();
      estado.page = 1;
      sincronizarBotonesRapidos(estado.tipoMovimiento, estado.estatus);
      cargarMovimientos();
    });

    $('#filter-tipo-acervo').on('change', function () {
      estado.tipoAcervo = $(this).val();
      estado.page = 1;
      cargarMovimientos();
    });

    // Búsqueda en tiempo real con debounce
    $('#filter-search').on('input', function () {
      clearTimeout(estado.searchTimer);
      const val = $(this).val().trim();
      estado.searchTimer = setTimeout(function () {
        estado.search = val;
        estado.page = 1;
        cargarMovimientos();
      }, 350);
    });

    $('#btn-limpiar-busqueda').on('click', function () {
      $('#filter-search').val('');
      estado.search = '';
      estado.page = 1;
      cargarMovimientos();
    });

    $('#btn-reset-filtros').on('click', function () {
      resetearFiltros();
    });

    $('#btn-refresh-prestamos').on('click', function () {
      if (permisosUsuario.verMovimientos) {
        cargarMovimientos();
      }
      if (permisosUsuario.verColecciones) {
        cargarResumenColecciones(true);
      }
    });

    // Click en botón del banner de alerta de vencimientos
    $('#btn-filtrar-vencidos-banner').on('click', function () {
      $('#filter-tipo-movimiento').val('prestamo');
      $('#filter-estatus').val('en_riesgo');
      estado.tipoMovimiento = 'prestamo';
      estado.estatus = 'en_riesgo';
      estado.page = 1;
      sincronizarBotonesRapidos('prestamo', 'en_riesgo');
      cargarMovimientos();
    });

    // Click en botones de filtro rápido (píldoras)
    $('.btn-filtro-rapido').on('click', function () {
      const tipo = $(this).data('tipo') || 'todos';
      const estatus = $(this).data('estatus') || 'todos';

      $('.btn-filtro-rapido').removeClass('active');
      $(this).addClass('active');

      $('#filter-tipo-movimiento').val(tipo);
      $('#filter-estatus').val(estatus);
      estado.tipoMovimiento = tipo;
      estado.estatus = estatus;
      estado.page = 1;
      cargarMovimientos();
    });

    // Click en tarjetas KPI para filtrar rápido
    $('.kpi-card').on('click', function () {
      const tipo = $(this).data('filter-tipo');
      const estatus = $(this).data('filter-estatus');

      if (tipo !== undefined) {
        $('#filter-tipo-movimiento').val(tipo);
        estado.tipoMovimiento = tipo;
      }
      if (estatus !== undefined) {
        $('#filter-estatus').val(estatus);
        estado.estatus = estatus;
      }

      sincronizarBotonesRapidos(estado.tipoMovimiento, estado.estatus);
      estado.page = 1;
      cargarMovimientos();
    });

    // Abrir modal nuevo movimiento
    $('#btn-nuevo-movimiento, #btn-empty-nuevo').on('click', function () {
      abrirModalNuevoMovimiento();
    });

    // Cambio de tipo de movimiento en modal (Radio buttons)
    $('input[name="tipo_movimiento"]').on('change', function () {
      actualizarCamposTipoMovimiento($(this).val());
    });

    // Búsqueda de piezas en modal con debounce
    $('#modal-search-pieza').on('input', function () {
      clearTimeout(estado.piezaSearchTimer);
      const query = $(this).val().trim();
      const catalogo = $('#modal-select-catalogo').val();

      if (query.length < 2) {
        $('#modal-piezas-resultados').addClass('d-none').empty();
        return;
      }

      estado.piezaSearchTimer = setTimeout(function () {
        buscarPiezasDisponibles(query, catalogo);
      }, 300);
    });

    $('#modal-select-catalogo').on('change', function () {
      const query = $('#modal-search-pieza').val().trim();
      if (query.length >= 2) {
        buscarPiezasDisponibles(query, $(this).val());
      }
    });

    // Botón para cambiar pieza seleccionada
    $('#btn-cambiar-pieza').on('click', function () {
      deseleccionarPieza();
    });

    // Alternar visibilidad de campos origen y destino según tipo de dependencia
    $('#select_tipo_origen').on('change', function () {
      alternarCamposEntidad($(this).val(), 'origen');
    });

    $('#select_tipo_destino').on('change', function () {
      alternarCamposEntidad($(this).val(), 'destino');
    });

    // Autocompletar origen si se selecciona museo registrado
    $('#select_museo_origen_catalogo').on('change', function () {
      const opt = $(this).find('option:selected');
      const val = $(this).val();
      const idMuseo = opt.data('id') || '';
      $('#input_id_museo_origen').val(idMuseo);
      $('#input_lugar_origen').val(val || '');
      if (val) {
        const resp = opt.data('resp') || '';
        if (resp) {
          $('#input_responsable_origen').val(resp);
        }
      }
    });

    // Autocompletar destino si se selecciona museo registrado
    $('#select_museo_destino_catalogo').on('change', function () {
      const opt = $(this).find('option:selected');
      const val = $(this).val();
      const idMuseo = opt.data('id') || '';
      $('#input_id_museo_destino').val(idMuseo);
      $('#input_lugar_destino').val(val || '');
      if (val) {
        const resp = opt.data('resp') || '';
        if (resp) {
          $('#input_responsable_destino').val(resp);
        }
      }
    });

    // Manejo de cambio en el combo box de Colección
    $('#select_coleccion').on('change', function () {
      const val = $(this).val();
      if (val === '__otra__') {
        $('#wrapper-otra-coleccion').removeClass('d-none');
        $('#input_otra_coleccion').prop('required', true).focus();
        const otraVal = $('#input_otra_coleccion').val().trim();
        $('#sel-pieza-coleccion').text(otraVal || '-');
      } else {
        $('#wrapper-otra-coleccion').addClass('d-none');
        $('#input_otra_coleccion').prop('required', false).val('');
        $('#sel-pieza-coleccion').text(val || '-');
      }
    });

    // Sincronizar texto de colección personalizada con la vista previa
    $('#input_otra_coleccion').on('input', function () {
      if ($('#select_coleccion').val() === '__otra__') {
        const otraVal = $(this).val().trim();
        $('#sel-pieza-coleccion').text(otraVal || '-');
      }
    });

    // Enviar formulario de nuevo movimiento
    $('#formNuevoMovimiento').on('submit', function (e) {
      e.preventDefault();
      guardarNuevoMovimiento();
    });

    // Enviar formulario de devolución
    $('#formDevolverPrestamo').on('submit', function (e) {
      e.preventDefault();
      guardarDevolucionPrestamo();
    });

    // Botón Imprimir expediente
    $('#btn-imprimir-expediente').on('click', function () {
      imprimirExpediente();
    });

    // Abrir modal visor de oficio sin descarga automática
    $(document).on('click', '.btn-ver-oficio-modal', function (e) {
      e.preventDefault();
      const url = $(this).data('url');
      const archivo = $(this).data('archivo');
      const folio = $(this).data('folio');
      abrirVisorOficio(url, archivo, folio);
    });

    // Limpiar visor de oficio al cerrar modal y preservar scroll en modal de detalle si estaba abierto
    $('#modalVisorOficio').on('hidden.bs.modal', function () {
      $('#visor-iframe-pdf').attr('src', '');
      $('#visor-img-preview').attr('src', '');
      if ($('#modalDetalleMovimiento').hasClass('show')) {
        $('body').addClass('modal-open');
      }
    });

    // Pestaña Explorador de Colecciones y Piezas
    $('#tab-btn-colecciones').on('shown.bs.tab', function () {
      if (!estadoColecciones.cargado) {
        cargarResumenColecciones();
      }
    });

    // Filtros de categoría rápida de colecciones
    $(document).on('click', '.btn-cat-coleccion', function () {
      $('.btn-cat-coleccion').removeClass('active btn-primary btn-success btn-secondary').addClass('btn-outline-primary');
      const cat = $(this).data('categoria');
      $(this).addClass('active').removeClass('btn-outline-primary');
      if (cat === 'Historia Natural') $(this).addClass('btn-success');
      else if (cat === 'Otras Colecciones') $(this).addClass('btn-secondary');
      else $(this).addClass('btn-primary');

      estadoColecciones.categoriaFiltro = cat;
      renderizarListaColecciones();
    });

    // Búsqueda en vivo de colección
    $('#input-buscar-colecciones').on('input', function () {
      estadoColecciones.terminoColeccion = $(this).val().trim();
      renderizarListaColecciones();
    });

    // Filtro por catálogo de acervo en piezas de la colección
    $('#select-filtro-acervo-coleccion').on('change', function () {
      estadoColecciones.tipoAcervoFiltro = $(this).val();
      estadoColecciones.paginaActual = 1;
      cargarPiezasColeccion();
    });

    // Búsqueda en piezas de la colección con debounce
    $('#input-buscar-piezas-coleccion').on('input', function () {
      clearTimeout(estadoColecciones.piezasTimer);
      const val = $(this).val().trim();
      estadoColecciones.piezasTimer = setTimeout(function () {
        estadoColecciones.terminoPiezas = val;
        estadoColecciones.paginaActual = 1;
        cargarPiezasColeccion();
      }, 350);
    });

    // Limpiar búsqueda en piezas
    $('#btn-limpiar-busqueda-piezas').on('click', function () {
      $('#input-buscar-piezas-coleccion').val('');
      estadoColecciones.terminoPiezas = '';
      estadoColecciones.paginaActual = 1;
      cargarPiezasColeccion();
    });

    // Quitar filtro de colección (volver a búsqueda global en todas las colecciones)
    $('#btn-ver-todas-colecciones').on('click', function () {
      seleccionarColeccion(obtenerObjetoTodasColecciones(), true);
    });

    // Click en tarjetas KPI del explorador para filtrar globalmente por catálogo
    $(document).on('click', '.kpi-col-acervo', function () {
      const acervo = $(this).data('acervo-kpi') || 'todos';
      estadoColecciones.tipoAcervoFiltro = acervo;
      $('#select-filtro-acervo-coleccion').val(acervo);
      seleccionarColeccion(obtenerObjetoTodasColecciones(), true);
    });
  }

  // =========================================================================
  // CARGAR LISTA DE MOVIMIENTOS VÍA AJAX
  // =========================================================================
  function cargarMovimientos() {
    $('#loading-state-prestamos').removeClass('d-none');
    $('#empty-state-prestamos').addClass('d-none');
    $('#tbody-prestamos').empty();

    const params = {
      tipo_movimiento: estado.tipoMovimiento,
      estatus: estado.estatus,
      tipo_acervo: estado.tipoAcervo,
      search: estado.search,
      page: estado.page,
      per_page: estado.perPage
    };

    $.ajax({
      url: 'admin/get_prestamos_transferencias_data',
      type: 'GET',
      data: params,
      dataType: 'json',
      success: function (res) {
        $('#loading-state-prestamos').addClass('d-none');

        if (res.status === 200) {
          if (res.user_context) {
            if (res.user_context.is_super_admin !== undefined) {
              $('#auth_user_is_super_admin').val(res.user_context.is_super_admin ? '1' : '0');
            }
            if (res.user_context.id_museo !== undefined) {
              $('#auth_user_museum_id').val(res.user_context.id_museo || '');
            }
            if (res.user_context.nombre_museo !== undefined) {
              $('#auth_user_museum_name').val(res.user_context.nombre_museo || '');
            }
          }
          actualizarKPIs(res.kpis || {});
          renderizarTabla(res.data || [], res.total || 0);
          renderizarPaginacion(res.total || 0, res.page || 1, res.per_page || 10, res.total_pages || 1);
        } else {
          toastr.error(res.msg || 'Error al obtener la lista de movimientos.');
        }
      },
      error: function (xhr, status, error) {
        $('#loading-state-prestamos').addClass('d-none');
        toastr.error('Error de conexión con el servidor al cargar movimientos.');
        console.error(error);
      }
    });
  }

  // =========================================================================
  // ACTUALIZACIÓN DE INDICADORES (KPIS)
  // =========================================================================
  function actualizarKPIs(kpis) {
    const total = kpis.total || 0;
    const pendientes = kpis.pendientes_aprobacion || 0;
    const activos = kpis.prestamos_activos || 0;
    const porVencer = kpis.prestamos_por_vencer || 0;
    const vencidos = kpis.prestamos_vencidos || 0;
    const devueltos = kpis.prestamos_devueltos || 0;
    const transferencias = kpis.transferencias || 0;

    $('#kpi-total').text(total);
    $('#kpi-pendientes').text(pendientes);
    $('#kpi-activos').text(activos);
    $('#kpi-por-vencer').text(porVencer);
    $('#kpi-vencidos').text(vencidos);
    $('#kpi-devueltos').text(devueltos);
    $('#kpi-transferencias').text(transferencias);

    // Banner de alerta de préstamos en riesgo
    const $banner = $('#banner-alerta-vencimientos');
    const totalEnRiesgo = vencidos + porVencer;

    if (totalEnRiesgo > 0) {
      $('#banner-conteo-vencidos').text(vencidos);
      $('#banner-conteo-por-vencer').text(porVencer);

      if (vencidos > 0 && porVencer > 0) {
        $('#banner-titulo-alerta').html("<i class='bx bx-alarm-exclamation me-1'></i> ¡Atención urgente! Se detectaron préstamos vencidos y por vencer");
      } else if (vencidos > 0) {
        $('#banner-titulo-alerta').html("<i class='bx bx-alarm-exclamation me-1'></i> ¡Atención urgente! Se detectaron préstamos con plazo de devolución vencido");
      } else {
        $('#banner-titulo-alerta').html("<i class='bx bx-time me-1'></i> Recordatorio preventivo: Préstamos próximos a vencer en los siguientes 7 días");
      }

      $banner.removeClass('d-none').addClass('d-flex');
    } else {
      $banner.addClass('d-none').removeClass('d-flex');
    }
  }

  // =========================================================================
  // RENDERIZADO DE TABLA DE MOVIMIENTOS
  // =========================================================================
  function renderizarTabla(movimientos, total) {
    const $tbody = $('#tbody-prestamos');
    $tbody.empty();

    if (!movimientos || movimientos.length === 0) {
      $('#empty-state-prestamos').removeClass('d-none');
      $('#lbl-total-registros').text('0 registros');
      return;
    }

    const totalMostrar = (total !== undefined && total !== null) ? total : movimientos.length;
    $('#lbl-total-registros').text(totalMostrar + ' registros');

    movimientos.forEach(function (m) {
      const tr = document.createElement('tr');

      // Folio y Tipo
      const esPrestamo = (m.tipo_movimiento === 'prestamo');
      const badgeTipo = esPrestamo
        ? `<span class="badge bg-info-subtle text-info border border-info px-2 py-1"><i class='bx bx-time-five me-1'></i>Préstamo</span>`
        : `<span class="badge bg-primary-subtle text-primary border border-primary px-2 py-1"><i class='bx bx-right-arrow-alt me-1'></i>Transferencia</span>`;

      // Foto de la pieza
      const fotoUrl = m.fotografia_url ? m.fotografia_url : 'assets/img/placeholder.png';

      // Badge de catálogo
      let badgeCat = `<span class="badge bg-secondary" style="font-size: 0.7rem;">General</span>`;
      if (m.tipo_acervo === 'arqueologico') {
        badgeCat = `<span class="badge bg-warning text-dark" style="font-size: 0.7rem;">Arqueológico</span>`;
      } else if (m.tipo_acervo === 'numismatica') {
        badgeCat = `<span class="badge bg-success" style="font-size: 0.7rem;">Numismático</span>`;
      }

      // Estatus Badge con semáforo institucional
      let badgeEstatus = '';
      if (m.estatus === 'pendiente_aprobacion') {
        badgeEstatus = `<span class="badge bg-warning text-dark"><i class='bx bx-time me-1'></i>Pendiente</span>`;
      } else if (m.estatus === 'activo') {
        if (m.es_vencido) {
          const txtVenc = (m.dias_vencido > 0) ? `+${m.dias_vencido}d` : 'Hoy';
          badgeEstatus = `<span class="badge bg-danger text-white pulse-danger d-inline-flex align-items-center gap-1 shadow-sm px-2 py-1" title="Plazo agotado hace ${m.dias_vencido} día(s)"><i class='bx bx-alarm-exclamation'></i>Vencido (${txtVenc})</span>`;
        } else if (m.es_por_vencer) {
          const txtPv = (m.dias_restantes === 0) ? 'Vence hoy' : (m.dias_restantes === 1 ? 'Vence mañana' : `Vence en ${m.dias_restantes}d`);
          badgeEstatus = `<span class="badge text-dark pulse-warning d-inline-flex align-items-center gap-1 shadow-sm px-2 py-1" style="background-color: #ffc107;" title="Préstamo próximo a vencer"><i class='bx bx-time'></i>${txtPv}</span>`;
        } else {
          const txtEnTiempo = (m.dias_restantes !== null && m.dias_restantes !== undefined) ? ` (${m.dias_restantes}d)` : '';
          badgeEstatus = `<span class="badge bg-info text-white d-inline-flex align-items-center gap-1 px-2 py-1"><i class='bx bx-check-circle'></i>Activo${txtEnTiempo}</span>`;
        }
      } else if (m.estatus === 'devuelto') {
        badgeEstatus = `<span class="badge bg-success"><i class='bx bx-check-double me-1'></i>Devuelto</span>`;
      } else if (m.estatus === 'completada') {
        badgeEstatus = `<span class="badge bg-primary"><i class='bx bx-check me-1'></i>Completada</span>`;
      } else if (m.estatus === 'declinado') {
        badgeEstatus = `<span class="badge bg-danger"><i class='bx bx-x-circle me-1'></i>Declinado</span>`;
      } else if (m.estatus === 'cancelado') {
        badgeEstatus = `<span class="badge bg-secondary"><i class='bx bx-x me-1'></i>Cancelado</span>`;
      }

      // Fechas
      const fSalida = formatearFecha(m.fecha_salida);
      let htmlFechas = `<div><small class="text-muted">Salida:</small> <strong>${fSalida}</strong></div>`;
      if (esPrestamo) {
        if (m.estatus === 'devuelto' && m.fecha_devolucion_real) {
          htmlFechas += `<div><small class="text-success">Retorno:</small> <span class="text-success font-weight-bold">${formatearFecha(m.fecha_devolucion_real)}</span></div>`;
        } else if (m.fecha_devolucion_estimada) {
          const fEst = formatearFecha(m.fecha_devolucion_estimada);
          if (m.es_vencido) {
            htmlFechas += `<div><span class="badge bg-danger-subtle text-danger border border-danger px-1 py-0" style="font-size: 0.73rem;"><i class='bx bx-alarm-exclamation me-1'></i>Venció: ${fEst}</span></div>`;
          } else if (m.es_por_vencer) {
            htmlFechas += `<div><span class="badge bg-warning-subtle text-dark border border-warning px-1 py-0" style="font-size: 0.73rem;"><i class='bx bx-time me-1'></i>Plazo: ${fEst}</span></div>`;
          } else {
            htmlFechas += `<div><small class="text-muted">Plazo:</small> <span class="text-muted">${fEst}</span></div>`;
          }
        }
      }

      // Dropdown de acciones
      let opcionesDropdown = `
        <li>
          <a class="dropdown-item btn-ver-detalle" href="javascript:void(0);" data-id="${m.id_movimiento}">
            <i class='bx text-primary bx__iconmenu bx-eye-alt'></i> Ver Expediente
          </a>
        </li>
      `;

      if (m.archivo_oficio_url) {
        const esSoloOficioTra = !esPrestamo && !m.archivo_oficio_ingreso_url;
        const lblDocPrincipal = esSoloOficioTra ? 'Ver Oficio de Transferencia (PDF)' : 'Ver Formato de Salida (PDF)';
        const sufijoDocPrincipal = esSoloOficioTra ? 'Oficio' : 'Salida';
        opcionesDropdown += `
          <li>
            <a class="dropdown-item btn-ver-oficio-modal" href="javascript:void(0);" data-url="${escapeHtml(m.archivo_oficio_url)}" data-archivo="${escapeHtml(m.archivo_oficio || lblDocPrincipal)}" data-folio="${escapeHtml(m.folio)} (${sufijoDocPrincipal})">
              <i class='bx text-danger bx__iconmenu bxs-file-pdf'></i> ${lblDocPrincipal}
            </a>
          </li>
        `;
      }

      if (m.archivo_oficio_ingreso_url) {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item btn-ver-oficio-modal" href="javascript:void(0);" data-url="${escapeHtml(m.archivo_oficio_ingreso_url)}" data-archivo="${escapeHtml(m.archivo_oficio_ingreso || 'Formato de Ingreso')}" data-folio="${escapeHtml(m.folio)} (Ingreso)">
              <i class='bx text-primary bx__iconmenu bxs-file-pdf'></i> Ver Formato de Ingreso (PDF)
            </a>
          </li>
        `;
      }

      if (m.archivo_oficio_devolucion_url) {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item btn-ver-oficio-modal" href="javascript:void(0);" data-url="${escapeHtml(m.archivo_oficio_devolucion_url)}" data-archivo="${escapeHtml(m.archivo_oficio_devolucion || 'Devolución Salida')}" data-folio="${escapeHtml(m.folio)} (Dev. Salida)">
              <i class='bx text-success bx__iconmenu bxs-file-pdf'></i> Ver Devolución — Salida (PDF)
            </a>
          </li>
        `;
      }

      if (m.archivo_oficio_devolucion_ingreso_url) {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item btn-ver-oficio-modal" href="javascript:void(0);" data-url="${escapeHtml(m.archivo_oficio_devolucion_ingreso_url)}" data-archivo="${escapeHtml(m.archivo_oficio_devolucion_ingreso || 'Devolución Ingreso')}" data-folio="${escapeHtml(m.folio)} (Dev. Ingreso)">
              <i class='bx text-success bx__iconmenu bxs-file-pdf'></i> Ver Devolución — Ingreso (PDF)
            </a>
          </li>
        `;
      }

      if (m.estatus === 'pendiente_aprobacion' && m.puede_dictaminar && permisosUsuario.dictaminar) {
        opcionesDropdown += `
          <li><hr class="dropdown-divider"></li>
          <li>
            <a class="dropdown-item btn-aceptar-movimiento text-success font-weight-bold" href="javascript:void(0);" data-id="${m.id_movimiento}">
              <i class='bx text-success bx__iconmenu bx-check-circle'></i> Aceptar Movimiento
            </a>
          </li>
          <li>
            <a class="dropdown-item btn-declinar-movimiento text-danger font-weight-bold" href="javascript:void(0);" data-id="${m.id_movimiento}">
              <i class='bx text-danger bx__iconmenu bx-x-circle'></i> Declinar Movimiento
            </a>
          </li>
        `;
      }

      if (esPrestamo && m.estatus === 'activo' && m.puede_devolver && permisosUsuario.devolver) {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item btn-devolver-prestamo text-success" href="javascript:void(0);" data-id="${m.id_movimiento}">
              <i class='bx text-success bx__iconmenu bx-undo'></i> Registrar Devolución
            </a>
          </li>
        `;
      }

      const puedeCancelarMov = (typeof m.puede_cancelar !== 'undefined')
        ? Boolean(m.puede_cancelar)
        : ((m.estatus === 'pendiente_aprobacion' || (m.estatus === 'activo' && contextoUsuario.isSuperAdmin)) && permisosUsuario.cancelar);

      if (puedeCancelarMov) {
        opcionesDropdown += `
          <li><hr class="dropdown-divider"></li>
          <li>
            <a class="dropdown-item btn-cancelar-movimiento text-danger" href="javascript:void(0);" data-id="${m.id_movimiento}">
              <i class='bx text-danger bx__iconmenu bx-trash'></i> Cancelar Movimiento
            </a>
          </li>
        `;
      }

      const htmlAcciones = `
        <div class="dropdown">
          <button class="btn btn__actions btn-sm btn-outline-primary" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Acciones">
            <i class='bx bx-caret-down'></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow">
            ${opcionesDropdown}
          </ul>
        </div>
      `;

      // Origen ➔ Destino
      const htmlTrayecto = `
        <div class="small">
          <div class="d-flex align-items-center mb-1">
            <i class='bx bx-log-out-circle text-info me-1'></i>
            <span class="font-weight-bold text-gray-800">${escapeHtml(m.lugar_origen)}</span>
          </div>
          <div class="d-flex align-items-center">
            <i class='bx bx-log-in-circle text-primary me-1'></i>
            <span class="font-weight-bold text-primary">${escapeHtml(m.lugar_destino)}</span>
          </div>
          ${m.responsable_destino ? `<div class="text-muted" style="font-size: 0.72rem;">Receptor: ${escapeHtml(m.responsable_destino)}</div>` : ''}
        </div>
      `;

      tr.innerHTML = `
        <td class="ps-3 align-middle">
          <div class="font-monospace font-weight-bold text-primary">${escapeHtml(m.folio)}</div>
          <div class="mt-1">${badgeTipo}</div>
        </td>
        <td class="align-middle">
          <div class="d-flex align-items-center">
            <img src="${fotoUrl}" alt="Pieza" class="rounded border me-2 shadow-sm" style="width: 45px; height: 45px; object-fit: cover;" onerror="this.src='assets/img/placeholder.png'">
            <div>
              <div class="d-flex align-items-center gap-1 mb-1">
                ${badgeCat}
                <span class="font-weight-bold text-dark font-monospace" style="font-size: 0.8rem;">${escapeHtml(m.codigo_interno_pieza || 'S/C')}</span>
              </div>
              <div class="text-gray-900 font-weight-bold text-truncate" style="max-width: 220px;" title="${escapeHtml(m.titulo_pieza || '')}">
                ${escapeHtml(m.titulo_pieza || 'Sin título')}
              </div>
            </div>
          </div>
        </td>
        <td class="align-middle">${htmlTrayecto}</td>
        <td class="align-middle">${htmlFechas}</td>
        <td class="align-middle text-center">${badgeEstatus}</td>
        <td class="align-middle text-center pe-3">${htmlAcciones}</td>
      `;

      $tbody.append(tr);
    });

    // Enlazar eventos de botones de acción
    $('.btn-ver-detalle').on('click', function (e) {
      e.preventDefault();
      const id = $(this).data('id');
      mostrarDetalleMovimiento(id);
    });

    $('.btn-aceptar-movimiento').on('click', function (e) {
      e.preventDefault();
      const id = $(this).data('id');
      confirmarAceptarMovimiento(id);
    });

    $('.btn-declinar-movimiento').on('click', function (e) {
      e.preventDefault();
      const id = $(this).data('id');
      confirmarDeclinarMovimiento(id);
    });

    $('.btn-devolver-prestamo').on('click', function (e) {
      e.preventDefault();
      const id = $(this).data('id');
      abrirModalDevolucion(id);
    });

    $('.btn-cancelar-movimiento').on('click', function (e) {
      e.preventDefault();
      const id = $(this).data('id');
      confirmarCancelarMovimiento(id);
    });
  }

  // =========================================================================
  // PAGINACIÓN DINÁMICA
  // =========================================================================
  function renderizarPaginacion(total, page, perPage, totalPages) {
    const $ul = $('#paginacion-prestamos');
    $ul.empty();

    if (total === 0) {
      $('#info-paginacion').text('Mostrando 0 de 0 movimientos');
      return;
    }

    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, total);
    $('#info-paginacion').text(`Mostrando ${start} a ${end} de ${total} movimientos`);

    if (totalPages <= 1) return;

    // Botón Anterior
    const liPrev = $(`<li class="page-item ${page === 1 ? 'disabled' : ''}"><a class="page-link" href="#"><i class='bx bx-chevron-left'></i></a></li>`);
    liPrev.on('click', function (e) {
      e.preventDefault();
      if (page > 1) {
        estado.page = page - 1;
        cargarMovimientos();
      }
    });
    $ul.append(liPrev);

    // Botones de Páginas numeradas
    let maxVisible = 5;
    let startPage = Math.max(1, page - Math.floor(maxVisible / 2));
    let endPage = Math.min(totalPages, startPage + maxVisible - 1);
    if (endPage - startPage + 1 < maxVisible) {
      startPage = Math.max(1, endPage - maxVisible + 1);
    }

    for (let p = startPage; p <= endPage; p++) {
      const li = $(`<li class="page-item ${p === page ? 'active' : ''}"><a class="page-link" href="#">${p}</a></li>`);
      li.on('click', function (e) {
        e.preventDefault();
        estado.page = p;
        cargarMovimientos();
      });
      $ul.append(li);
    }

    // Botón Siguiente
    const liNext = $(`<li class="page-item ${page === totalPages ? 'disabled' : ''}"><a class="page-link" href="#"><i class='bx bx-chevron-right'></i></a></li>`);
    liNext.on('click', function (e) {
      e.preventDefault();
      if (page < totalPages) {
        estado.page = page + 1;
        cargarMovimientos();
      }
    });
    $ul.append(liNext);
  }

  // =========================================================================
  // RESETEAR FILTROS
  // =========================================================================
  function resetearFiltros() {
    $('#filter-tipo-movimiento').val('todos');
    $('#filter-estatus').val('todos');
    $('#filter-tipo-acervo').val('todos');
    $('#filter-search').val('');
    estado.tipoMovimiento = 'todos';
    estado.estatus = 'todos';
    estado.tipoAcervo = 'todos';
    estado.search = '';
    estado.page = 1;
    sincronizarBotonesRapidos('todos', 'todos');
    cargarMovimientos();
  }

  function sincronizarBotonesRapidos(tipo, estatus) {
    $('.btn-filtro-rapido').removeClass('active');
    const $target = $(`.btn-filtro-rapido[data-tipo="${tipo}"][data-estatus="${estatus}"]`);
    if ($target.length) {
      $target.addClass('active');
    }
  }

  // =========================================================================
  // CONTROL DINÁMICO DE ORIGEN Y DESTINO (MUSEO VS OTRA DEPENDENCIA)
  // =========================================================================
  function alternarCamposEntidad(tipoEntidad, campo) {
    const esMuseo = (tipoEntidad === 'museo');
    const $wrapperMuseo = $('#wrapper-museo-' + campo);
    const $selectMuseo = $('#select_museo_' + campo + '_catalogo');
    const $wrapperLugar = $('#wrapper-lugar-' + campo);
    const $inputLugar = $('#input_lugar_' + campo);
    const $inputIdMuseo = $('#input_id_museo_' + campo);

    if (esMuseo) {
      $wrapperMuseo.removeClass('d-none').show();
      $wrapperLugar.addClass('d-none').hide();
      $inputLugar.prop('required', false);
      $selectMuseo.prop('required', true);

      // Si ya hay museo seleccionado en el combo, sincronizar
      const selVal = $selectMuseo.val();
      if (selVal) {
        $inputLugar.val(selVal);
        const opt = $selectMuseo.find('option:selected');
        $inputIdMuseo.val(opt.data('id') || '');
      }
    } else {
      $wrapperMuseo.addClass('d-none').hide();
      $wrapperLugar.removeClass('d-none').show();
      $selectMuseo.prop('required', false).val('');
      $inputIdMuseo.val('');
      $inputLugar.prop('required', true);
    }
  }

  // =========================================================================
  // MODAL NUEVO MOVIMIENTO
  // =========================================================================
  function abrirModalNuevoMovimiento() {
    if (!permisosUsuario.registrar) {
      toastr.warning('No cuenta con permisos para registrar nuevos préstamos o transferencias.');
      return;
    }
    $('#formNuevoMovimiento')[0].reset();
    deseleccionarPieza();
    $('#select_tipo_origen').val('museo');
    alternarCamposEntidad('museo', 'origen');
    $('#select_tipo_destino').val('museo');
    alternarCamposEntidad('museo', 'destino');
    $('#select_museo_origen_catalogo').val('');
    $('#select_museo_destino_catalogo').val('');
    $('#input_id_museo_origen').val('');
    $('#input_id_museo_destino').val('');
    $('#input_lugar_origen').val('');
    $('#input_lugar_destino').val('');
    $('#input_responsable_origen').val('');
    $('#input_responsable_destino').val('');
    $('#input_archivo_oficio').val('');
    $('#input_archivo_oficio_ingreso').val('');
    $('#badge-origen-autodetectado').addClass('d-none');

    // Si el usuario es administrador de sede, sugerir por defecto su museo asignado
    const isSuperAdmin = $('#auth_user_is_super_admin').val() === '1';
    const authMuseumName = ($('#auth_user_museum_name').val() || '').trim();
    const authMuseumId = ($('#auth_user_museum_id').val() || '').trim();
    if (!isSuperAdmin && authMuseumName) {
      $('#select_tipo_origen').val('museo');
      alternarCamposEntidad('museo', 'origen');
      $('#select_museo_origen_catalogo').val(authMuseumName).trigger('change');
      if (authMuseumId) {
        $('#input_id_museo_origen').val(authMuseumId);
      }
    }

    $('#tipo_prestamo').prop('checked', true);
    actualizarCamposTipoMovimiento('prestamo');
    $('#input_fecha_salida').val(obtenerFechaHoy());
    $('#modalNuevoMovimiento').modal('show');
  }

  function actualizarCamposTipoMovimiento(tipo) {
    if (tipo === 'transferencia') {
      $('#wrapper-fecha-devolucion').addClass('d-none');
      $('#input_fecha_devolucion_estimada').prop('required', false).val('');
      $('#wrapper-archivo-oficio-ingreso').addClass('d-none');
      $('#input_archivo_oficio_ingreso').prop('required', false).val('');
      $('#lbl-archivo-oficio-salida').text('Oficio de Transferencia (PDF)');
    } else {
      $('#wrapper-fecha-devolucion').removeClass('d-none');
      $('#input_fecha_devolucion_estimada').prop('required', true);
      $('#wrapper-archivo-oficio-ingreso').removeClass('d-none');
      $('#input_archivo_oficio_ingreso').prop('required', true);
      $('#lbl-archivo-oficio-salida').text('Formato de Salida (PDF)');
    }
  }

  // Búsqueda de piezas para asociar
  function buscarPiezasDisponibles(query, catalogo) {
    $.ajax({
      url: 'admin/buscar_piezas_para_movimiento',
      type: 'GET',
      data: { q: query, tipo_acervo: catalogo, limit: 15 },
      dataType: 'json',
      success: function (res) {
        if (res.status === 200) {
          renderizarResultadosPiezas(res.data || []);
        }
      }
    });
  }

  function renderizarResultadosPiezas(piezas) {
    const $container = $('#modal-piezas-resultados');
    $container.empty();

    if (!piezas || piezas.length === 0) {
      $container.html('<div class="p-3 text-center text-muted small">No se encontraron piezas aprobadas con ese término.</div>').removeClass('d-none');
      return;
    }

    piezas.forEach(function (p) {
      const fotoUrl = p.fotografia_url || 'assets/img/placeholder.png';
      const movCurso = p.movimiento_en_curso || null;
      const restCurso = p.restauracion_en_curso || null;
      const estaBloqueada = Boolean(movCurso || restCurso);

      const item = document.createElement('a');
      item.href = '#';
      item.className = 'list-group-item list-group-item-action p-2 d-flex align-items-center' + (estaBloqueada ? ' bg-light text-muted' : '');
      if (estaBloqueada) {
        item.style.cursor = 'not-allowed';
        item.style.opacity = '0.88';
      }

      let catBadge = `<span class="badge bg-secondary me-2">General</span>`;
      if (p.tipo_acervo === 'arqueologico') catBadge = `<span class="badge bg-warning text-dark me-2">Arqueológico</span>`;
      if (p.tipo_acervo === 'numismatica') catBadge = `<span class="badge bg-success me-2">Numismático</span>`;

      let estadoBloqueoHtml = '';
      let msgBloqueoItem = '';
      if (restCurso) {
        msgBloqueoItem = obtenerMensajeBloqueoRestauracion(restCurso);
        const folioRest = restCurso.folio ? ` (${escapeHtml(restCurso.folio)})` : '';
        const esPendRest = restCurso.estatus === 'pendiente_revision';
        estadoBloqueoHtml = `
          <div class="mt-1 d-flex align-items-center flex-wrap gap-1">
            <span class="badge bg-warning text-dark ms-1"><i class='bx bx-wrench me-1'></i>${esPendRest ? 'Pendiente restauración' : 'En Restauración'}${folioRest}</span>
            <span class="text-danger font-weight-bold" style="font-size: 0.72rem;">No disponible para préstamo ni transferencia</span>
          </div>
        `;
      } else if (movCurso) {
        msgBloqueoItem = obtenerMensajeBloqueoMovimiento(movCurso);
        const esPendiente = movCurso.estatus === 'pendiente_aprobacion';
        const badgeBloq = esPendiente
          ? `<span class="badge bg-warning text-dark ms-1"><i class='bx bx-time me-1'></i>En dictamen (${escapeHtml(movCurso.folio)})</span>`
          : `<span class="badge bg-danger text-white ms-1"><i class='bx bx-lock-alt me-1'></i>En préstamo (${escapeHtml(movCurso.folio)})</span>`;
        const destinoLabel = esPendiente ? 'Destino en trámite' : 'Prestada actualmente en';
        estadoBloqueoHtml = `
          <div class="mt-1 d-flex align-items-center flex-wrap gap-1">
            ${badgeBloq}
            <span class="text-danger font-weight-bold" style="font-size: 0.72rem;">${destinoLabel}: ${escapeHtml(movCurso.lugar_destino || 'No especificado')}</span>
          </div>
        `;
      }

      const yaAgregada = Array.isArray(estado.piezasSeleccionadas) && estado.piezasSeleccionadas.some(
        sel => sel.tipo_acervo === p.tipo_acervo && parseInt(sel.id_pieza, 10) === parseInt(p.id_pieza, 10)
      );

      const btnHtml = estaBloqueada
        ? `<button type="button" class="btn btn-secondary btn-sm ms-2 flex-shrink-0" disabled title="${escapeHtml(msgBloqueoItem)}"><i class='bx bx-lock-alt me-1'></i>No disponible</button>`
        : (yaAgregada
          ? `<button type="button" class="btn btn-success btn-sm ms-2 flex-shrink-0" disabled><i class='bx bx-check me-1'></i>Agregada</button>`
          : `<button type="button" class="btn btn-outline-primary btn-sm ms-2 flex-shrink-0"><i class='bx bx-plus me-1'></i>Agregar</button>`);

      item.innerHTML = `
        <img src="${fotoUrl}" alt="Thumb" class="rounded border me-2" style="width: 40px; height: 40px; object-fit: cover;${estaBloqueada ? ' filter: grayscale(40%);' : ''}" onerror="this.src='assets/img/placeholder.png'">
        <div class="flex-grow-1 overflow-hidden">
          <div class="d-flex align-items-center mb-1 flex-wrap">
            ${catBadge}
            <strong class="font-monospace text-dark me-2">${escapeHtml(p.codigo_interno || 'S/C')}</strong>
            <small class="text-muted text-truncate">${escapeHtml(p.no_inventario || '')}</small>
          </div>
          <div class="text-dark font-weight-bold text-truncate" style="font-size: 0.85rem;">${escapeHtml(p.titulo || 'Sin título')}</div>
          <div class="text-muted" style="font-size: 0.72rem;"><i class='bx bx-map-pin text-danger'></i> Ubicación: ${escapeHtml(p.ubicacion_fisica || 'No especificada')}</div>
          ${estadoBloqueoHtml}
        </div>
        ${btnHtml}
      `;

      $(item).on('click', function (e) {
        e.preventDefault();
        if (estaBloqueada) {
          toastr.warning(msgBloqueoItem);
          return;
        }
        seleccionarPieza(p);
      });

      $container.append(item);
    });

    $container.removeClass('d-none');
  }

  function sincronizarListaPiezasSeleccionadasUI() {
    if (!Array.isArray(estado.piezasSeleccionadas)) {
      estado.piezasSeleccionadas = [];
    }
    const lista = estado.piezasSeleccionadas;
    const $card = $('#modal-pieza-seleccionada');
    const $body = $('#lista-piezas-seleccionadas');
    $('#badge-count-piezas-sel').text(lista.length);

    if (lista.length === 0) {
      estado.piezaSeleccionada = null;
      $('#input_tipo_acervo').val('');
      $('#input_id_pieza').val('');
      $('#input_piezas_json').val('[]');
      $card.addClass('d-none');
      $body.empty();
      return;
    }

    estado.piezaSeleccionada = lista[0];
    $('#input_tipo_acervo').val(lista[0].tipo_acervo);
    $('#input_id_pieza').val(lista[0].id_pieza);
    $('#input_piezas_json').val(JSON.stringify(lista.map(item => ({
      tipo_acervo: item.tipo_acervo,
      id_pieza: parseInt(item.id_pieza, 10)
    }))));

    let html = '';
    lista.forEach(function (item, idx) {
      let catBadgeText = 'General';
      let catBadgeCls = 'bg-secondary';
      if (item.tipo_acervo === 'arqueologico') { catBadgeText = 'Arqueológico'; catBadgeCls = 'bg-warning text-dark'; }
      if (item.tipo_acervo === 'numismatica') { catBadgeText = 'Numismático'; catBadgeCls = 'bg-success'; }

      html += `
        <div class="d-flex align-items-center justify-content-between p-2 ${idx < lista.length - 1 ? 'border-bottom' : ''} gap-2">
          <div class="d-flex align-items-center gap-2 overflow-hidden">
            <img src="${escapeHtml(item.fotografia_url || 'assets/img/placeholder.png')}" alt="Pieza" class="rounded border flex-shrink-0" style="width: 44px; height: 44px; object-fit: cover;" onerror="this.src='assets/img/placeholder.png'">
            <div class="overflow-hidden">
              <div class="d-flex align-items-center gap-1 flex-wrap">
                <span class="badge ${catBadgeCls}" style="font-size: 0.7rem;">${catBadgeText}</span>
                <strong class="font-monospace small text-dark">${escapeHtml(item.codigo_interno || 'S/C')}</strong>
              </div>
              <div class="small font-weight-bold text-gray-900 text-truncate">${escapeHtml(item.titulo || 'Sin título')}</div>
              <div class="text-muted text-truncate" style="font-size: 0.72rem;">
                <i class='bx bx-map-pin text-danger'></i> ${escapeHtml(item.ubicacion_fisica || 'Sin ubicación')}
              </div>
            </div>
          </div>
          <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-quitar-pieza-sel flex-shrink-0" data-idx="${idx}" title="Quitar pieza">
            <i class='bx bx-x'></i>
          </button>
        </div>
      `;
    });

    $body.html(html);
    $body.find('.btn-quitar-pieza-sel').on('click', function () {
      const idx = parseInt($(this).data('idx'), 10);
      if (!isNaN(idx) && idx >= 0) {
        estado.piezasSeleccionadas.splice(idx, 1);
        if (estado.piezasSeleccionadas.length === 0) {
          deseleccionarPieza();
        } else {
          sincronizarListaPiezasSeleccionadasUI();
        }
      }
    });

    $card.removeClass('d-none');
  }

  function seleccionarPieza(p) {
    if (p && p.restauracion_en_curso) {
      toastr.warning(obtenerMensajeBloqueoRestauracion(p.restauracion_en_curso));
      return;
    }
    if (p && p.movimiento_en_curso) {
      toastr.warning(obtenerMensajeBloqueoMovimiento(p.movimiento_en_curso));
      return;
    }

    if (!Array.isArray(estado.piezasSeleccionadas)) {
      estado.piezasSeleccionadas = [];
    }

    const existe = estado.piezasSeleccionadas.some(
      item => item.tipo_acervo === p.tipo_acervo && parseInt(item.id_pieza, 10) === parseInt(p.id_pieza, 10)
    );
    if (existe) {
      toastr.info('Esta pieza ya se encuentra en la lista seleccionada.');
      return;
    }

    const esPrimera = estado.piezasSeleccionadas.length === 0;
    estado.piezasSeleccionadas.push(p);
    sincronizarListaPiezasSeleccionadasUI();

    if (!esPrimera) {
      toastr.success(`Pieza ${p.codigo_interno || ''} agregada (${estado.piezasSeleccionadas.length} seleccionadas).`);
      $('#modal-piezas-resultados').addClass('d-none').empty();
      $('#modal-search-pieza').val('').prop('disabled', false).focus();
      return;
    }

    let coleccionTexto = (p.coleccion || '').trim();
    if (!coleccionTexto) {
      if (p.tipo_acervo === 'general') coleccionTexto = 'Acervo General';
      else if (p.tipo_acervo === 'arqueologico') coleccionTexto = 'Acervo Arqueológico';
      else if (p.tipo_acervo === 'numismatica') coleccionTexto = 'Acervo Numismático';
    }

    // =======================================================================
    // RECUPERACIÓN AUTOMÁTICA DE LA COLECCIÓN EN EL COMBO BOX
    // =======================================================================
    let coleccionEncontrada = false;
    $('#select_coleccion option').each(function () {
      const optVal = ($(this).val() || '').trim();
      if (!optVal || optVal === '__otra__') return;
      const optLower = optVal.toLowerCase();
      const colLower = coleccionTexto.toLowerCase();
      if (optLower === colLower || (colLower === 'taxidermias' && optLower === 'taxidermia')) {
        $('#select_coleccion').val(optVal);
        coleccionEncontrada = true;
        return false;
      }
    });

    if (!coleccionEncontrada && coleccionTexto !== '') {
      // Si la colección de la pieza no existía en las opciones, se agrega al combo box y se selecciona
      const nuevaOpcion = new Option(coleccionTexto, coleccionTexto, true, true);
      const $optOtra = $('#select_coleccion option[value="__otra__"]');
      if ($optOtra.length > 0) {
        $optOtra.before(nuevaOpcion);
      } else {
        $('#select_coleccion').append(nuevaOpcion);
      }
      $('#select_coleccion').val(coleccionTexto);
    } else if (!coleccionTexto) {
      $('#select_coleccion').val('');
    }

    // Ocultar campo de otra colección si estuviera visible
    $('#wrapper-otra-coleccion').addClass('d-none');
    $('#input_otra_coleccion').prop('required', false).val('');

    // Mostrar badge indicando la recuperación automática de la colección
    if (coleccionTexto) {
      $('#badge-coleccion-recuperada')
        .removeClass('d-none')
        .html("<i class='bx bx-check-circle me-1'></i> Colección recuperada: <strong>" + escapeHtml(coleccionTexto) + "</strong>");
    } else {
      $('#badge-coleccion-recuperada').addClass('d-none');
    }

    // =======================================================================
    // RECUPERACIÓN AUTOMÁTICA DEL ORIGEN DE LA PIEZA
    // =======================================================================
    const orig = p.origen_detectado;
    if (orig && orig.tipo_origen === 'museo' && orig.nombre_museo) {
      $('#select_tipo_origen').val('museo');
      alternarCamposEntidad('museo', 'origen');

      // Seleccionar el museo en el combo por ID o por nombre
      let selEncontrado = false;
      if (orig.id_museo) {
        $('#select_museo_origen_catalogo option').each(function () {
          if (parseInt($(this).data('id'), 10) === parseInt(orig.id_museo, 10)) {
            $('#select_museo_origen_catalogo').val($(this).val());
            selEncontrado = true;
            return false;
          }
        });
      }
      if (!selEncontrado) {
        $('#select_museo_origen_catalogo').val(orig.nombre_museo);
      }

      $('#input_id_museo_origen').val(orig.id_museo || '');
      $('#input_lugar_origen').val(orig.nombre_museo);
      if (orig.responsable_origen) {
        $('#input_responsable_origen').val(orig.responsable_origen);
      }

      $('#badge-origen-autodetectado')
        .removeClass('d-none')
        .html("<i class='bx bx-check-circle me-1'></i> Origen recuperado: <strong>" + escapeHtml(orig.nombre_museo) + "</strong>");
    } else if (orig && orig.tipo_origen !== 'museo' && orig.lugar_origen) {
      $('#select_tipo_origen').val(orig.tipo_origen || 'unidad');
      alternarCamposEntidad(orig.tipo_origen || 'unidad', 'origen');

      $('#select_museo_origen_catalogo').val('');
      $('#input_id_museo_origen').val('');
      $('#input_lugar_origen').val(orig.lugar_origen);
      $('#badge-origen-autodetectado')
        .removeClass('d-none')
        .html("<i class='bx bx-check-circle me-1'></i> Origen recuperado: <strong>" + escapeHtml(orig.lugar_origen) + "</strong>");
    } else if (p.ubicacion_fisica) {
      // Fallback si no viniera origen_detectado: búsqueda inteligente en las opciones
      const locClean = (p.ubicacion_fisica || '').trim().toLowerCase();
      let encontrado = false;

      $('#select_museo_origen_catalogo option').each(function () {
        const val = ($(this).val() || '').trim().toLowerCase();
        if (val && (val === locClean || locClean.indexOf(val) !== -1 || val.indexOf(locClean) !== -1)) {
          $('#select_tipo_origen').val('museo');
          alternarCamposEntidad('museo', 'origen');
          $('#select_museo_origen_catalogo').val($(this).val()).trigger('change');
          encontrado = true;
          return false;
        }
      });

      if (!encontrado) {
        $('#select_tipo_origen').val('unidad');
        alternarCamposEntidad('unidad', 'origen');
        $('#select_museo_origen_catalogo').val('');
        $('#input_id_museo_origen').val('');
        $('#input_lugar_origen').val(p.ubicacion_fisica);
      }

      $('#badge-origen-autodetectado')
        .removeClass('d-none')
        .html("<i class='bx bx-check-circle me-1'></i> Origen recuperado: <strong>" + escapeHtml(p.ubicacion_fisica) + "</strong>");
    }

    $('#modal-pieza-seleccionada').removeClass('d-none');
    $('#modal-piezas-resultados').addClass('d-none').empty();
    $('#modal-search-pieza').val('').prop('disabled', false);
  }

  function deseleccionarPieza() {
    estado.piezaSeleccionada = null;
    estado.piezasSeleccionadas = [];
    $('#input_tipo_acervo').val('');
    $('#input_id_pieza').val('');
    $('#input_piezas_json').val('[]');
    $('#lista-piezas-seleccionadas').empty();
    $('#badge-count-piezas-sel').text('0');
    $('#select_coleccion').val('');
    $('#badge-coleccion-recuperada').addClass('d-none');
    $('#wrapper-otra-coleccion').addClass('d-none');
    $('#input_otra_coleccion').prop('required', false).val('');
    $('#modal-pieza-seleccionada').addClass('d-none');
    $('#badge-origen-autodetectado').addClass('d-none');
    $('#select_museo_origen_catalogo').val('');
    $('#input_id_museo_origen').val('');
    $('#input_lugar_origen').val('');
    $('#input_responsable_origen').val('');
    $('#select_tipo_origen').val('museo');
    alternarCamposEntidad('museo', 'origen');
    $('#modal-search-pieza').val('').prop('disabled', false).focus();
  }

  function validarArchivoPdfObligatorio(inputId, etiqueta) {
    const inp = document.getElementById(inputId);
    if (!inp || !inp.files || inp.files.length === 0) {
      Swal.fire({
        icon: 'warning',
        title: `${etiqueta} obligatorio`,
        text: `Debe adjuntar obligatoriamente el ${etiqueta} en formato PDF (.pdf).`
      });
      return false;
    }
    const f = inp.files[0];
    const ext = (f.name || '').split('.').pop().toLowerCase();
    if (ext !== 'pdf' || (f.type && f.type !== 'application/pdf' && f.type !== 'application/x-pdf')) {
      Swal.fire({
        icon: 'error',
        title: 'Formato no permitido',
        text: `El ${etiqueta} debe ser únicamente un archivo en formato PDF (.pdf).`
      });
      inp.value = '';
      return false;
    }
    if (f.size > 20 * 1024 * 1024) {
      Swal.fire({
        icon: 'warning',
        title: 'Archivo demasiado grande',
        text: `El ${etiqueta} supera el tamaño máximo permitido de 20 MB.`
      });
      inp.value = '';
      return false;
    }
    return true;
  }

  // Guardar nuevo movimiento
  function guardarNuevoMovimiento() {
    if (!Array.isArray(estado.piezasSeleccionadas) || estado.piezasSeleccionadas.length === 0) {
      Swal.fire({
        icon: 'warning',
        title: 'Pieza no seleccionada',
        text: 'Debe buscar y seleccionar una pieza válida del catálogo cultural.'
      });
      return;
    }

    // Validar origen según tipo de dependencia
    const tipoOrigen = $('#select_tipo_origen').val();
    let lugarOrigen = '';
    if (tipoOrigen === 'museo') {
      const nomMuseoOrig = $('#select_museo_origen_catalogo').val();
      if (!nomMuseoOrig) {
        Swal.fire({
          icon: 'warning',
          title: 'Museo de origen requerido',
          text: 'Por favor seleccione el museo de origen de la pieza.'
        });
        return;
      }
      lugarOrigen = nomMuseoOrig;
      $('#input_lugar_origen').val(nomMuseoOrig);
    } else {
      lugarOrigen = $('#input_lugar_origen').val().trim();
      if (!lugarOrigen) {
        Swal.fire({
          icon: 'warning',
          title: 'Sede de origen requerida',
          text: 'Por favor ingrese el nombre del lugar o sede de origen.'
        });
        return;
      }
    }

    // Validar destino según tipo de dependencia
    const tipoDestino = $('#select_tipo_destino').val();
    let lugarDestino = '';
    if (tipoDestino === 'museo') {
      const nomMuseoDest = $('#select_museo_destino_catalogo').val();
      if (!nomMuseoDest) {
        Swal.fire({
          icon: 'warning',
          title: 'Museo de destino requerido',
          text: 'Por favor seleccione el museo institucional de destino.'
        });
        return;
      }
      lugarDestino = nomMuseoDest;
      $('#input_lugar_destino').val(nomMuseoDest);
    } else {
      lugarDestino = $('#input_lugar_destino').val().trim();
      if (!lugarDestino) {
        Swal.fire({
          icon: 'warning',
          title: 'Sede de destino requerida',
          text: 'Por favor ingrese el nombre del lugar o sede de destino.'
        });
        return;
      }
    }

    // Validar que origen y destino no sean el mismo museo
    if (tipoOrigen === 'museo' && tipoDestino === 'museo') {
      const idOrig = $('#input_id_museo_origen').val();
      const idDest = $('#input_id_museo_destino').val();
      if (idOrig && idDest && String(idOrig) === String(idDest)) {
        Swal.fire({
          icon: 'warning',
          title: 'Origen y Destino Idénticos',
          text: 'El museo de destino debe ser diferente al museo de origen.'
        });
        return;
      }
    }

    const motivo = $('#input_motivo').val().trim();
    const tipoMov = $('input[name="tipo_movimiento"]:checked').val();

    if (!motivo) {
      Swal.fire({
        icon: 'warning',
        title: 'Motivo requerido',
        text: 'Por favor proporcione la justificación o motivo institucional del movimiento.'
      });
      return;
    }

    if (tipoMov === 'prestamo' && !$('#input_fecha_devolucion_estimada').val()) {
      Swal.fire({
        icon: 'warning',
        title: 'Fecha estimada requerida',
        text: 'Para préstamos temporales es obligatoria la fecha estimada de devolución.'
      });
      return;
    }

    if (tipoMov === 'transferencia') {
      if (!validarArchivoPdfObligatorio('input_archivo_oficio', 'Oficio de Transferencia (PDF)')) return;
    } else {
      if (!validarArchivoPdfObligatorio('input_archivo_oficio', 'Formato de Salida (PDF)')) return;
      if (!validarArchivoPdfObligatorio('input_archivo_oficio_ingreso', 'Formato de Ingreso (PDF)')) return;
    }

    // Validar colección seleccionada
    let coleccionFinal = $('#select_coleccion').val();
    if (!coleccionFinal) {
      Swal.fire({
        icon: 'warning',
        title: 'Colección requerida',
        text: 'Por favor seleccione la colección a la que pertenece la pieza.'
      });
      return;
    }
    if (coleccionFinal === '__otra__') {
      coleccionFinal = $('#input_otra_coleccion').val().trim();
      if (!coleccionFinal) {
        Swal.fire({
          icon: 'warning',
          title: 'Colección personalizada requerida',
          text: 'Por favor escriba el nombre de la colección.'
        });
        return;
      }
    }

    const formData = new FormData($('#formNuevoMovimiento')[0]);
    formData.set('coleccion', coleccionFinal);
    formData.set('piezas', JSON.stringify(estado.piezasSeleccionadas.map(item => ({
      tipo_acervo: item.tipo_acervo,
      id_pieza: parseInt(item.id_pieza, 10)
    }))));
    const $btn = $('#btn-guardar-movimiento');
    $btn.prop('disabled', true).html("<i class='bx bx-loader-alt bx-spin me-1'></i> Procesando...");

    $.ajax({
      url: 'admin/post_crear_movimiento',
      type: 'POST',
      data: formData,
      processData: false,
      contentType: false,
      dataType: 'json',
      success: function (res) {
        $btn.prop('disabled', false).html("<i class='bx bx-check-circle me-1'></i> Confirmar y Registrar Movimiento");

        if (res.status === 201) {
          $('#modalNuevoMovimiento').modal('hide');
          const foliosLista = Array.isArray(res.folios) && res.folios.length > 0 ? res.folios : [res.folio];
          const foliosHtml = foliosLista.map(f => `<span class="badge bg-primary font-monospace fs-6 me-1">${escapeHtml(f)}</span>`).join('');
          Swal.fire({
            icon: 'success',
            title: foliosLista.length > 1 ? `¡${foliosLista.length} Movimientos Registrados!` : '¡Movimiento Registrado!',
            html: `Folios institucionales generados:<div class="my-2">${foliosHtml}</div>El trámite ha quedado en estado <strong>Pendiente de Aprobación</strong> por el museo de destino.`,
            confirmButtonColor: '#4e73df'
          });
          cargarMovimientos();
          refrescarExploradorSiActivo();
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Error al registrar',
            text: res.msg || 'No se pudo completar el registro del movimiento.'
          });
        }
      },
      error: function (xhr, status, error) {
        $btn.prop('disabled', false).html("<i class='bx bx-check-circle me-1'></i> Confirmar y Registrar Movimiento");
        Swal.fire({
          icon: 'error',
          title: 'Error de servidor',
          text: 'Ocurrió un error inesperado al comunicarse con el servidor.'
        });
        console.error(error);
      }
    });
  }

  // =========================================================================
  // MODAL REGISTRAR DEVOLUCIÓN (INDIVIDUAL O POR LOTE CON MISMOS FORMATOS)
  // =========================================================================
  let devolucionLoteActual = [];
  let devolucionIdBase = 0;

  function sincronizarSeleccionDevolucionLote() {
    if (!devolucionLoteActual.length) {
      return;
    }

    const idsChecked = [];
    $('#dev-lista-lote .chk-dev-lote-item:checked').each(function () {
      const idVal = parseInt($(this).val(), 10);
      if (idVal > 0) idsChecked.push(idVal);
    });

    const seleccionados = devolucionLoteActual.filter(item => idsChecked.includes(parseInt(item.id_movimiento, 10)));
    $('#dev-lote-badge-count').text(`${seleccionados.length} de ${devolucionLoteActual.length} seleccionadas`);
    $('#dev_ids_movimientos').val(JSON.stringify(idsChecked));

    // Fecha mínima: la fecha de salida más reciente entre las piezas seleccionadas
    let maxFechaSalida = '';
    const origenes = new Set();
    seleccionados.forEach(item => {
      const f = item.fecha_salida ? String(item.fecha_salida).substring(0, 10) : '';
      if (f && (!maxFechaSalida || f > maxFechaSalida)) {
        maxFechaSalida = f;
      }
      if (item.lugar_origen) {
        origenes.add(String(item.lugar_origen).trim());
      }
    });

    const hoyIso = obtenerFechaHoy();
    const fechaActualInput = ($('#dev_fecha_real').val() || '').trim();
    if (maxFechaSalida) {
      $('#dev_fecha_real').attr('min', maxFechaSalida);
      if (!fechaActualInput || fechaActualInput < maxFechaSalida) {
        $('#dev_fecha_real').val(hoyIso < maxFechaSalida ? maxFechaSalida : hoyIso);
      }
    } else {
      $('#dev_fecha_real').removeAttr('min');
    }

    if (origenes.size === 1) {
      $('#dev_lugar_reinstalacion').val(Array.from(origenes)[0]);
    } else if (origenes.size > 1) {
      $('#dev_lugar_reinstalacion').val('Sede de origen de cada pieza');
    } else {
      $('#dev_lugar_reinstalacion').val('');
    }

    const $btn = $('#btn-confirmar-devolucion');
    if (seleccionados.length > 1) {
      $btn.html(`<i class='bx bx-check-double me-1'></i> Registrar Devolución (${seleccionados.length} piezas)`);
    } else {
      $btn.html("<i class='bx bx-check-double me-1'></i> Registrar Devolución Concluida");
    }
  }

  function abrirModalDevolucion(id) {
    $.ajax({
      url: 'admin/get_detalle_movimiento',
      type: 'GET',
      data: { id: id },
      dataType: 'json',
      success: function (res) {
        if (res.status === 200 && res.data) {
          const m = res.data;
          if (!m.puede_devolver) {
            toastr.warning('La devolución solo puede ser registrada por la sede de destino, no por la sede de origen.');
            return;
          }
          $('#formDevolverPrestamo')[0].reset();
          devolucionIdBase = parseInt(m.id_movimiento, 10) || 0;
          $('#dev_id_movimiento').val(devolucionIdBase);
          $('#dev_no_oficio').val('');
          $('#dev_archivo_oficio').val('');
          $('#dev_archivo_oficio_ingreso').val('');

          const hoyIso = obtenerFechaHoy();
          const loteActivas = Array.isArray(m.piezas_lote_activas) ? m.piezas_lote_activas : [];

          if (loteActivas.length > 1) {
            devolucionLoteActual = loteActivas;
            $('#dev-resumen-individual').addClass('d-none');
            $('#dev-lote-container').removeClass('d-none');

            const $lista = $('#dev-lista-lote');
            $lista.empty();

            loteActivas.forEach(item => {
              const mid = parseInt(item.id_movimiento, 10);
              const esBase = (mid === devolucionIdBase);
              const foto = item.fotografia_url || 'assets/img/placeholder.png';
              const badgeBase = esBase ? `<span class="badge bg-primary ms-1" style="font-size: 0.65rem;">Seleccionado</span>` : '';
              $lista.append(`
                <label class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-2 ps-3 pe-2" style="cursor: pointer;">
                  <input class="form-check-input chk-dev-lote-item flex-shrink-0" type="checkbox" value="${mid}" checked style="position: static; margin: 0 0 0 0.45rem; width: 1.15rem; height: 1.15rem; cursor: pointer;">
                  <img src="${escapeHtml(foto)}" alt="Foto" class="rounded border flex-shrink-0" style="width: 44px; height: 44px; object-fit: cover;" onerror="this.src='assets/img/placeholder.png'">
                  <div class="flex-grow-1 min-w-0">
                    <div class="d-flex align-items-center flex-wrap gap-1 mb-1">
                      <span class="badge bg-secondary font-monospace" style="font-size: 0.7rem;">${escapeHtml(item.folio)}</span>
                      <span class="badge bg-info" style="font-size: 0.7rem;">${escapeHtml(item.codigo_interno_pieza || 'S/C')}</span>
                      ${badgeBase}
                    </div>
                    <div class="font-weight-bold text-gray-900 small text-truncate" title="${escapeHtml(item.titulo_pieza || '')}">${escapeHtml(item.titulo_pieza || 'Sin título')}</div>
                    <div class="text-muted" style="font-size: 0.72rem;">
                      <strong>Origen:</strong> ${escapeHtml(item.lugar_origen || '--')} &nbsp;|&nbsp; <strong>Salida:</strong> ${formatearFecha(item.fecha_salida)}
                    </div>
                  </div>
                </label>
              `);
            });

            $('#dev_fecha_real').val(hoyIso);
            $('#dev_lugar_reinstalacion').prop('readonly', true);

            $lista.off('change', '.chk-dev-lote-item').on('change', '.chk-dev-lote-item', function () {
              sincronizarSeleccionDevolucionLote();
            });

            $('#btn-dev-lote-todas').off('click').on('click', function () {
              $('#dev-lista-lote .chk-dev-lote-item').prop('checked', true);
              sincronizarSeleccionDevolucionLote();
            });

            $('#btn-dev-lote-solo-actual').off('click').on('click', function () {
              $('#dev-lista-lote .chk-dev-lote-item').each(function () {
                $(this).prop('checked', parseInt($(this).val(), 10) === devolucionIdBase);
              });
              sincronizarSeleccionDevolucionLote();
            });

            sincronizarSeleccionDevolucionLote();
          } else {
            devolucionLoteActual = [];
            $('#dev-lote-container').addClass('d-none');
            $('#dev-lista-lote').empty();
            $('#dev-resumen-individual').removeClass('d-none');

            $('#dev_ids_movimientos').val(JSON.stringify([devolucionIdBase]));
            $('#dev_folio').text(m.folio);
            $('#dev_pieza_codigo').text(m.codigo_interno_pieza || 'S/C');
            $('#dev_pieza_titulo').text(m.titulo_pieza || 'Sin título');
            $('#dev_pieza_foto').attr('src', m.fotografia_url || 'assets/img/placeholder.png');
            $('#dev_lugar_destino').text(m.lugar_destino);
            $('#dev_fecha_salida').text(formatearFecha(m.fecha_salida));
            const fechaSalidaIso = m.fecha_salida ? String(m.fecha_salida).substring(0, 10) : '';
            if (fechaSalidaIso) {
              $('#dev_fecha_real').attr('min', fechaSalidaIso);
              $('#dev_fecha_real').val(hoyIso < fechaSalidaIso ? fechaSalidaIso : hoyIso);
            } else {
              $('#dev_fecha_real').removeAttr('min').val(hoyIso);
            }
            $('#dev_lugar_reinstalacion').val(m.lugar_origen || '').prop('readonly', true);
            $('#btn-confirmar-devolucion').html("<i class='bx bx-check-double me-1'></i> Registrar Devolución Concluida");
          }

          $('#modalDevolucionPrestamo').modal('show');
        } else {
          toastr.error('No se pudo obtener información del préstamo.');
        }
      }
    });
  }

  function guardarDevolucionPrestamo() {
    const lugar = $('#dev_lugar_reinstalacion').val().trim();
    const condiciones = $('#dev_condiciones').val().trim();
    const fechaReal = ($('#dev_fecha_real').val() || '').trim();
    const fechaMinSalida = ($('#dev_fecha_real').attr('min') || '').trim();

    let idsSeleccionados = [];
    if (devolucionLoteActual.length > 1) {
      $('#dev-lista-lote .chk-dev-lote-item:checked').each(function () {
        const idVal = parseInt($(this).val(), 10);
        if (idVal > 0) idsSeleccionados.push(idVal);
      });
      if (idsSeleccionados.length === 0) {
        Swal.fire({
          icon: 'warning',
          title: 'Seleccione al menos una pieza',
          text: 'Debe marcar al menos una pieza del préstamo múltiple para registrar su devolución.'
        });
        return;
      }
    } else {
      const idUnico = parseInt($('#dev_id_movimiento').val(), 10) || 0;
      if (idUnico > 0) idsSeleccionados.push(idUnico);
    }

    if (!fechaReal) {
      Swal.fire({
        icon: 'warning',
        title: 'Fecha requerida',
        text: 'Debe indicar la fecha real de devolución.'
      });
      return;
    }

    if (fechaMinSalida && fechaReal < fechaMinSalida) {
      Swal.fire({
        icon: 'warning',
        title: 'Fecha no válida',
        text: `La fecha real de devolución no puede ser anterior a la fecha de salida del préstamo (${formatearFecha(fechaMinSalida)}).`
      });
      $('#dev_fecha_real').focus();
      return;
    }

    if (!condiciones) {
      Swal.fire({
        icon: 'warning',
        title: 'Condiciones requeridas',
        text: 'La descripción de las condiciones físicas de entrega es obligatoria.'
      });
      return;
    }

    if (!validarArchivoPdfObligatorio('dev_archivo_oficio', 'Formato de Salida — Devolución (PDF)')) return;
    if (!validarArchivoPdfObligatorio('dev_archivo_oficio_ingreso', 'Formato de Ingreso — Devolución (PDF)')) return;

    const formData = new FormData($('#formDevolverPrestamo')[0]);
    formData.set('lugar_devolucion', lugar);
    formData.set('ids_movimientos', JSON.stringify(idsSeleccionados));
    const $btn = $('#btn-confirmar-devolucion');
    const textoBotonPrevio = $btn.html();
    $btn.prop('disabled', true).html("<i class='bx bx-loader-alt bx-spin me-1'></i> Registrando...");

    $.ajax({
      url: 'admin/post_devolver_prestamo',
      type: 'POST',
      data: formData,
      processData: false,
      contentType: false,
      dataType: 'json',
      success: function (res) {
        $btn.prop('disabled', false).html(textoBotonPrevio);

        if (res.status === 200) {
          $('#modalDevolucionPrestamo').modal('hide');
          const foliosDev = Array.isArray(res.folios) ? res.folios : [];
          if (foliosDev.length > 1) {
            const badgesHtml = foliosDev.map(f => `<span class="badge bg-success font-monospace fs-6 me-1 mb-1">${escapeHtml(f)}</span>`).join('');
            Swal.fire({
              icon: 'success',
              title: `¡${foliosDev.length} Piezas Devueltas!`,
              html: `<div class="mb-2">${badgesHtml}</div><div class="small text-muted">${escapeHtml(res.msg || '')}</div>`,
              confirmButtonColor: '#1cc88a'
            });
          } else {
            Swal.fire({
              icon: 'success',
              title: '¡Devolución Concluida!',
              text: res.msg,
              confirmButtonColor: '#1cc88a'
            });
          }
          cargarMovimientos();
          refrescarExploradorSiActivo();
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Error al registrar devolución',
            text: res.msg || 'No se pudo registrar la devolución.'
          });
        }
      },
      error: function (xhr, status, error) {
        $btn.prop('disabled', false).html(textoBotonPrevio);
        Swal.fire({
          icon: 'error',
          title: 'Error de servidor',
          text: 'Ocurrió un error inesperado al procesar la devolución.'
        });
        console.error(error);
      }
    });
  }

  // =========================================================================
  // DETALLE / EXPEDIENTE DEL MOVIMIENTO
  // =========================================================================
  function mostrarDetalleMovimiento(id) {
    $.ajax({
      url: 'admin/get_detalle_movimiento',
      type: 'GET',
      data: { id: id },
      dataType: 'json',
      success: function (res) {
        if (res.status === 200 && res.data) {
          const m = res.data;
          $('#det-folio').text(m.folio);
          $('#det-folio-sub').text('Folio: ' + m.folio);

          // Badges de encabezado
          const esPrestamo = (m.tipo_movimiento === 'prestamo');
          $('#det-tipo-badge').text(esPrestamo ? 'Préstamo Temporal' : 'Transferencia Definitiva')
            .attr('class', esPrestamo ? 'badge bg-info' : 'badge bg-primary');

          let estatusTexto = 'Activo';
          let estatusClass = 'badge bg-info text-white';
          if (m.estatus === 'pendiente_aprobacion') {
            estatusTexto = 'Pendiente de Aprobación';
            estatusClass = 'badge bg-warning text-dark';
          } else if (m.estatus === 'declinado') {
            estatusTexto = 'Declinado';
            estatusClass = 'badge bg-danger text-white';
          } else if (m.estatus === 'devuelto') {
            estatusTexto = 'Devuelto';
            estatusClass = 'badge bg-success text-white';
          } else if (m.estatus === 'completada') {
            estatusTexto = 'Completada';
            estatusClass = 'badge bg-primary text-white';
          } else if (m.estatus === 'cancelado') {
            estatusTexto = 'Cancelado';
            estatusClass = 'badge bg-secondary text-white';
          } else if (m.es_vencido) {
            estatusTexto = 'Plazo Vencido (' + (m.dias_vencido > 0 ? '+' + m.dias_vencido + ' días' : 'Hoy') + ')';
            estatusClass = 'badge bg-danger text-white pulse-danger';
          } else if (m.es_por_vencer) {
            estatusTexto = 'Por Vencer (' + (m.dias_restantes === 0 ? 'Vence hoy' : (m.dias_restantes === 1 ? 'Vence mañana' : m.dias_restantes + ' días restantes')) + ')';
            estatusClass = 'badge text-dark pulse-warning';
          }
          $('#det-estatus-badge').text(estatusTexto).attr('class', estatusClass);

          // Fechas
          $('#det-fecha-salida').text(formatearFecha(m.fecha_salida));
          if (esPrestamo && m.fecha_devolucion_estimada) {
            $('#det-wrapper-estimada').removeClass('d-none');
            $('#det-fecha-estimada').text(formatearFecha(m.fecha_devolucion_estimada));
          } else {
            $('#det-wrapper-estimada').addClass('d-none');
          }

          if (m.estatus === 'devuelto' && m.fecha_devolucion_real) {
            $('#det-wrapper-real').removeClass('d-none');
            $('#det-fecha-real').text(formatearFecha(m.fecha_devolucion_real));
          } else {
            $('#det-wrapper-real').addClass('d-none');
          }

          // Pieza
          $('#det-pieza-foto').attr('src', m.fotografia_url || 'assets/img/placeholder.png');
          $('#det-pieza-titulo').text(m.titulo_pieza || 'Sin título');
          $('#det-pieza-codigo').text(m.codigo_interno_pieza || 'S/C');
          $('#det-pieza-catalogo').text(m.tipo_acervo.toUpperCase());
          $('#det-pieza-coleccion').text(m.coleccion || '--');
          $('#det-pieza-ubicacion').text((m.pieza_actual && m.pieza_actual.ubicacion_fisica) ? m.pieza_actual.ubicacion_fisica : '--');

          // Origen
          $('#det-lugar-origen').text(m.lugar_origen || '--');
          $('#det-tipo-origen').text(formatearTipoDependencia(m.tipo_origen));
          $('#det-responsable-origen').text(m.responsable_origen || 'No especificado');

          // Destino
          $('#det-lugar-destino').text(m.lugar_destino || '--');
          $('#det-tipo-destino').text(formatearTipoDependencia(m.tipo_destino));
          $('#det-responsable-destino').text(m.responsable_destino || 'No especificado');

          // Documentación y Oficio
          $('#det-no-oficio').text(m.no_oficio_autorizacion || 'Sin oficio registrado');
          $('#det-usuario-registro').text(m.usuario_registro_nombre ? `${m.usuario_registro_nombre} (${formatearFecha(m.created_at)})` : '--');

          let oficiosHtml = '';
          if (m.archivo_oficio_url || m.archivo_oficio_ingreso_url) {
            oficiosHtml += `<div class="small font-weight-bold text-primary mb-1"><i class='bx bxs-file-pdf text-danger me-1'></i>Documentos del Movimiento</div>`;
            if (m.archivo_oficio_url) {
              const esSoloOficioTra = !esPrestamo && !m.archivo_oficio_ingreso_url;
              const lblVerDoc = esSoloOficioTra ? 'Ver Oficio de Transferencia' : 'Ver Formato de Salida';
              const lblDescDoc = esSoloOficioTra ? 'Descargar Oficio' : 'Descargar Salida';
              const sufijoDoc = esSoloOficioTra ? 'Oficio' : 'Salida';
              oficiosHtml += `
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 ${m.archivo_oficio_ingreso_url ? 'mb-2' : ''}">
                  <button type="button" class="btn btn-primary btn-sm btn-ver-oficio-modal shadow-sm" data-url="${escapeHtml(m.archivo_oficio_url)}" data-archivo="${escapeHtml(m.archivo_oficio || lblVerDoc)}" data-folio="${escapeHtml(m.folio)} (${sufijoDoc})">
                    <i class='bx bx-show me-1'></i> ${lblVerDoc}
                  </button>
                  <a href="${escapeHtml(m.archivo_oficio_url)}" download="${escapeHtml(m.archivo_oficio || (esSoloOficioTra ? 'oficio_transferencia.pdf' : 'formato_salida.pdf'))}" class="btn btn-outline-secondary btn-sm">
                    <i class='bx bx-download me-1'></i> ${lblDescDoc}
                  </a>
                </div>
              `;
            }
            if (m.archivo_oficio_ingreso_url) {
              oficiosHtml += `
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                  <button type="button" class="btn btn-outline-primary btn-sm btn-ver-oficio-modal shadow-sm" data-url="${escapeHtml(m.archivo_oficio_ingreso_url)}" data-archivo="${escapeHtml(m.archivo_oficio_ingreso || 'Formato de Ingreso')}" data-folio="${escapeHtml(m.folio)} (Ingreso)">
                    <i class='bx bx-show me-1'></i> Ver Formato de Ingreso
                  </button>
                  <a href="${escapeHtml(m.archivo_oficio_ingreso_url)}" download="${escapeHtml(m.archivo_oficio_ingreso || 'formato_ingreso.pdf')}" class="btn btn-outline-secondary btn-sm">
                    <i class='bx bx-download me-1'></i> Descargar Ingreso
                  </a>
                </div>
              `;
            }
          } else {
            oficiosHtml += '<span class="text-muted small d-block">Sin documentos digitales adjuntos</span>';
          }

          if (m.archivo_oficio_devolucion_url || m.archivo_oficio_devolucion_ingreso_url) {
            const numOfDev = m.no_oficio_devolucion ? ` <span class="text-muted small">(${escapeHtml(m.no_oficio_devolucion)})</span>` : '';
            oficiosHtml += `
              <hr class="my-2">
              <div class="small font-weight-bold text-success mb-1">
                <i class='bx bxs-file-pdf text-danger me-1'></i>Documentos de Devolución${numOfDev}
              </div>
            `;
            if (m.archivo_oficio_devolucion_url) {
              oficiosHtml += `
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                  <button type="button" class="btn btn-success btn-sm btn-ver-oficio-modal shadow-sm" data-url="${escapeHtml(m.archivo_oficio_devolucion_url)}" data-archivo="${escapeHtml(m.archivo_oficio_devolucion || 'Devolución Salida')}" data-folio="${escapeHtml(m.folio)} (Dev. Salida)">
                    <i class='bx bx-show me-1'></i> Ver Formato de Salida (Dev.)
                  </button>
                  <a href="${escapeHtml(m.archivo_oficio_devolucion_url)}" download="${escapeHtml(m.archivo_oficio_devolucion || 'devolucion_salida.pdf')}" class="btn btn-outline-success btn-sm">
                    <i class='bx bx-download me-1'></i> Descargar Salida
                  </a>
                </div>
              `;
            }
            if (m.archivo_oficio_devolucion_ingreso_url) {
              oficiosHtml += `
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                  <button type="button" class="btn btn-outline-success btn-sm btn-ver-oficio-modal shadow-sm" data-url="${escapeHtml(m.archivo_oficio_devolucion_ingreso_url)}" data-archivo="${escapeHtml(m.archivo_oficio_devolucion_ingreso || 'Devolución Ingreso')}" data-folio="${escapeHtml(m.folio)} (Dev. Ingreso)">
                    <i class='bx bx-show me-1'></i> Ver Formato de Ingreso (Dev.)
                  </button>
                  <a href="${escapeHtml(m.archivo_oficio_devolucion_ingreso_url)}" download="${escapeHtml(m.archivo_oficio_devolucion_ingreso || 'devolucion_ingreso.pdf')}" class="btn btn-outline-success btn-sm">
                    <i class='bx bx-download me-1'></i> Descargar Ingreso
                  </a>
                </div>
              `;
            }
          }
          $('#det-oficio-container').html(oficiosHtml);

          $('#det-motivo').text(m.motivo || 'No especificado');
          $('#det-condiciones-entrega').text(m.condiciones_entrega || 'Sin observaciones al momento de la entrega');
          $('#det-condiciones-devolucion').text(m.condiciones_devolucion || (m.estatus === 'devuelto' ? 'Recibido sin observaciones adicionales' : 'Pendiente de devolución'));
          $('#det-observaciones').text(m.observaciones || 'Sin observaciones registradas');

          // Dictamen de Sede Receptora
          if (m.estatus === 'declinado' || m.fecha_dictamen) {
            $('#det-card-dictamen').removeClass('d-none');
            $('#det-dictamen-usuario').text(m.usuario_dictamen_nombre || 'Administrador Receptor');
            $('#det-dictamen-fecha').text(formatearFecha(m.fecha_dictamen));

            if (m.estatus === 'declinado') {
              $('#det-dictamen-badge').text('Declinado').attr('class', 'badge bg-danger');
              $('#det-wrapper-motivo-declinacion').removeClass('d-none');
              $('#det-motivo-declinacion').text(m.motivo_declinacion || 'Sin motivo registrado');
            } else {
              $('#det-dictamen-badge').text('Aceptado').attr('class', 'badge bg-success');
              $('#det-wrapper-motivo-declinacion').addClass('d-none');
            }

            if (m.observaciones_dictamen) {
              $('#det-wrapper-obs-dictamen').removeClass('d-none');
              $('#det-observaciones-dictamen').text(m.observaciones_dictamen);
            } else {
              $('#det-wrapper-obs-dictamen').addClass('d-none');
            }
          } else {
            $('#det-card-dictamen').addClass('d-none');
          }

          // Botones de Dictamen en el Footer del Modal
          if (m.estatus === 'pendiente_aprobacion' && m.puede_dictaminar) {
            $('#det-acciones-dictamen').removeClass('d-none').addClass('d-flex');
            $('#btn-detalle-aceptar').off('click').on('click', function () {
              confirmarAceptarMovimiento(m.id_movimiento, true);
            });
            $('#btn-detalle-declinar').off('click').on('click', function () {
              confirmarDeclinarMovimiento(m.id_movimiento, true);
            });
          } else {
            $('#det-acciones-dictamen').addClass('d-none').removeClass('d-flex');
          }

          $('#modalDetalleMovimiento').modal('show');
        } else {
          toastr.error('No se pudo cargar el detalle del movimiento.');
        }
      }
    });
  }

  // =========================================================================
  // ACEPTAR MOVIMIENTO (DICTAMEN SEDE DESTINO)
  // =========================================================================
  function confirmarAceptarMovimiento(id, cerrarModalDetalle) {
    Swal.fire({
      title: '¿Aceptar préstamo o transferencia?',
      text: 'Al aceptar, el movimiento quedará formalmente aprobado y la pieza se reubicará a la sede de destino.',
      icon: 'question',
      input: 'text',
      inputPlaceholder: 'Observaciones de aceptación (opcional)...',
      showCancelButton: true,
      confirmButtonColor: '#198754',
      cancelButtonColor: '#6c757d',
      confirmButtonText: '<i class="bx bx-check-circle me-1"></i> Sí, Aceptar Movimiento',
      cancelButtonText: 'Cancelar'
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: 'Procesando dictamen...',
          text: 'Por favor espere mientras se valida y actualiza la ubicación de la pieza.',
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        $.ajax({
          url: 'admin/post_aceptar_movimiento',
          type: 'POST',
          data: {
            id_movimiento: id,
            observaciones_dictamen: result.value || ''
          },
          dataType: 'json',
          success: function (res) {
            if (res.status === 200) {
              if (cerrarModalDetalle) {
                $('#modalDetalleMovimiento').modal('hide');
              }
              Swal.fire({
                icon: 'success',
                title: '¡Movimiento Aceptado!',
                text: res.msg,
                confirmButtonColor: '#198754'
              });
              cargarMovimientos();
              refrescarExploradorSiActivo();
            } else {
              Swal.fire({
                icon: 'error',
                title: 'Error al aceptar',
                text: res.msg || 'No se pudo procesar la aceptación del movimiento.'
              });
            }
          },
          error: function (xhr, status, error) {
            Swal.fire({
              icon: 'error',
              title: 'Error de servidor',
              text: 'Ocurrió un error inesperado al comunicarse con el servidor.'
            });
            console.error(error);
          }
        });
      }
    });
  }

  // =========================================================================
  // DECLINAR MOVIMIENTO (DICTAMEN SEDE DESTINO)
  // =========================================================================
  function confirmarDeclinarMovimiento(id, cerrarModalDetalle) {
    Swal.fire({
      title: '¿Declinar préstamo o transferencia?',
      text: 'Indique obligatoriamente el motivo de la declinación. La pieza permanecerá resguardada en su sede de origen.',
      icon: 'warning',
      input: 'textarea',
      inputPlaceholder: 'Escriba la justificación institucional de la declinación...',
      inputAttributes: {
        'aria-label': 'Motivo de la declinación'
      },
      showCancelButton: true,
      confirmButtonColor: '#dc3545',
      cancelButtonColor: '#6c757d',
      confirmButtonText: '<i class="bx bx-x-circle me-1"></i> Sí, Declinar Movimiento',
      cancelButtonText: 'Cancelar',
      inputValidator: (value) => {
        if (!value || !value.trim()) {
          return 'Debe ingresar obligatoriamente el motivo de la declinación.';
        }
      }
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: 'Procesando dictamen...',
          text: 'Por favor espere...',
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        $.ajax({
          url: 'admin/post_declinar_movimiento',
          type: 'POST',
          data: {
            id_movimiento: id,
            motivo_declinacion: result.value
          },
          dataType: 'json',
          success: function (res) {
            if (res.status === 200) {
              if (cerrarModalDetalle) {
                $('#modalDetalleMovimiento').modal('hide');
              }
              Swal.fire({
                icon: 'success',
                title: 'Movimiento Declinado',
                text: res.msg,
                confirmButtonColor: '#6c757d'
              });
              cargarMovimientos();
              refrescarExploradorSiActivo();
            } else {
              Swal.fire({
                icon: 'error',
                title: 'Error al declinar',
                text: res.msg || 'No se pudo procesar la declinación del movimiento.'
              });
            }
          },
          error: function (xhr, status, error) {
            Swal.fire({
              icon: 'error',
              title: 'Error de servidor',
              text: 'Ocurrió un error inesperado al comunicarse con el servidor.'
            });
            console.error(error);
          }
        });
      }
    });
  }

  // =========================================================================
  // CANCELAR MOVIMIENTO
  // =========================================================================
  function confirmarCancelarMovimiento(id) {
    Swal.fire({
      title: '¿Cancelar movimiento?',
      text: 'La cancelación revertirá la ubicación física de la pieza a su sede de origen original.',
      icon: 'warning',
      input: 'textarea',
      inputPlaceholder: 'Indique el motivo de la cancelación...',
      inputAttributes: {
        'aria-label': 'Motivo de la cancelación'
      },
      showCancelButton: true,
      confirmButtonColor: '#e74a3b',
      cancelButtonColor: '#858796',
      confirmButtonText: 'Sí, cancelar movimiento',
      cancelButtonText: 'No, mantener activo',
      inputValidator: (value) => {
        if (!value || !value.trim()) {
          return 'Debe ingresar una justificación para cancelar el movimiento.';
        }
      }
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: 'admin/post_cancelar_movimiento',
          type: 'POST',
          data: {
            id_movimiento: id,
            motivo_cancelacion: result.value
          },
          dataType: 'json',
          success: function (res) {
            if (res.status === 200) {
              Swal.fire('Cancelado', res.msg, 'success');
              cargarMovimientos();
              refrescarExploradorSiActivo();
            } else {
              Swal.fire('Error', res.msg || 'No se pudo cancelar el movimiento.', 'error');
            }
          },
          error: function () {
            Swal.fire('Error', 'Error de conexión con el servidor.', 'error');
          }
        });
      }
    });
  }

  // =========================================================================
  // IMPRIMIR EXPEDIENTE
  // =========================================================================
  function imprimirExpediente() {
    const printContents = document.getElementById('printable-expediente-body').innerHTML;
    const originalContents = document.body.innerHTML;

    const ventanaImpresion = window.open('', '_blank', 'height=700,width=900');
    ventanaImpresion.document.write('<html><head><title>Expediente Institucional de Movimiento</title>');
    ventanaImpresion.document.write('<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css">');
    ventanaImpresion.document.write('<style>body{padding:20px;font-family:sans-serif;} .badge{border:1px solid #ccc;color:#000!important;background:none!important;}</style>');
    ventanaImpresion.document.write('</head><body>');
    ventanaImpresion.document.write('<div class="text-center mb-4"><h4 class="font-weight-bold">SECRETARÍA DE CULTURA Y TURISMO</h4><h5>EXPEDIENTE OFICIAL DE PRÉSTAMO / TRANSFERENCIA DE BIEN CULTURAL</h5><hr></div>');
    ventanaImpresion.document.write(printContents);
    ventanaImpresion.document.write('<div class="mt-5 pt-4 text-center"><div class="row"><div class="col-6"><p>___________________________________<br><strong>Entrega Sede de Origen</strong><br>Firma y Sello</p></div><div class="col-6"><p>___________________________________<br><strong>Recibe Sede de Destino</strong><br>Firma y Sello</p></div></div></div>');
    ventanaImpresion.document.write('</body></html>');
    ventanaImpresion.document.close();
    ventanaImpresion.focus();
    setTimeout(function () {
      ventanaImpresion.print();
      ventanaImpresion.close();
    }, 400);
  }

  // =========================================================================
  // VISOR MODAL DE OFICIO ADJUNTO
  // =========================================================================
  function abrirVisorOficio(url, nombreArchivo, folio) {
    if (!url) {
      toastr.warning('No se localizó la ruta del archivo de oficio digital.');
      return;
    }

    const cleanUrl = url.trim();
    const filename = (nombreArchivo || cleanUrl.split('/').pop() || 'Oficio').trim();
    const ext = filename.split('.').pop().toLowerCase();

    const folioBadge = folio ? ` &bull; Folio: <span class="font-monospace text-warning">${escapeHtml(folio)}</span>` : '';
    $('#visor-oficio-titulo').html(`Oficio Adjunto${folioBadge} &bull; <small class="text-white-50">${escapeHtml(filename)}</small>`);
    $('#btn-descargar-oficio-visor').attr('href', cleanUrl).attr('download', filename);
    $('#btn-descargar-oficio-alt').attr('href', cleanUrl).attr('download', filename);
    $('#btn-abrir-nueva-pestana').attr('href', cleanUrl);

    // Ocultar contenidos previos y mostrar loader
    $('#visor-oficio-loading').removeClass('d-none');
    $('#visor-container-pdf').addClass('d-none');
    $('#visor-container-img').addClass('d-none');
    $('#visor-container-no-preview').addClass('d-none');
    $('#visor-iframe-pdf').attr('src', '');
    $('#visor-img-preview').attr('src', '');

    const modalEl = document.getElementById('modalVisorOficio');
    if (modalEl) {
      const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
      modal.show();
    }

    if (ext === 'pdf') {
      $('#visor-container-pdf').removeClass('d-none');
      $('#visor-oficio-loading').addClass('d-none');
      $('#visor-iframe-pdf').attr('src', cleanUrl);
    } else if (['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(ext)) {
      $('#visor-img-preview').off('load error').on('load', function () {
        $('#visor-oficio-loading').addClass('d-none');
        $('#visor-container-img').removeClass('d-none');
      }).on('error', function () {
        $('#visor-oficio-loading').addClass('d-none');
        $('#visor-container-no-preview').removeClass('d-none');
        $('#visor-no-preview-filename').text(filename);
      });
      $('#visor-img-preview').attr('src', cleanUrl);
    } else {
      $('#visor-oficio-loading').addClass('d-none');
      $('#visor-container-no-preview').removeClass('d-none');
      $('#visor-no-preview-filename').text(filename);
    }
  }

  // =========================================================================
  // EXPLORADOR DE COLECCIONES Y PIEZAS REGISTRADAS
  // =========================================================================
  function normalizarTexto(str) {
    if (!str) return '';
    return str
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();
  }

  function cargarResumenColecciones(forzar) {
    if (estadoColecciones.cargando) return;
    if (estadoColecciones.cargado && !forzar) return;

    estadoColecciones.cargando = true;
    $('#loading-colecciones-master').removeClass('d-none');
    $('#lista-colecciones-master').empty();

    $.ajax({
      url: 'admin/get_resumen_colecciones_piezas',
      method: 'GET',
      dataType: 'json',
      success: function (res) {
        estadoColecciones.cargando = false;
        $('#loading-colecciones-master').addClass('d-none');

        if (res.status === 200 && res.data) {
          estadoColecciones.cargado = true;
          estadoColecciones.resumen = res.data;

          const totales = res.data.totales || {};
          $('#stat-col-piezas-total').text((totales.total_piezas || 0).toLocaleString());
          $('#stat-col-piezas-gen').text((totales.total_general || 0).toLocaleString());
          $('#stat-col-piezas-arq').text((totales.total_arqueologico || 0).toLocaleString());
          $('#stat-col-piezas-num').text((totales.total_numismatica || 0).toLocaleString());
          $('#badge-total-piezas-tab').text((totales.total_piezas || 0).toLocaleString());

          renderizarListaColecciones();

          // Seleccionar por defecto "Todas las colecciones" para permitir búsqueda libre inmediata
          if (!estadoColecciones.coleccionSeleccionada) {
            seleccionarColeccion(obtenerObjetoTodasColecciones());
          }
        } else {
          toastr.error(res.msg || 'Error al obtener el catálogo de colecciones');
        }
      },
      error: function () {
        estadoColecciones.cargando = false;
        $('#loading-colecciones-master').addClass('d-none');
      }
    });
  }

  function obtenerObjetoTodasColecciones() {
    const totales = (estadoColecciones.resumen && estadoColecciones.resumen.totales) ? estadoColecciones.resumen.totales : {};
    return {
      nombre: '__todas__',
      etiqueta: 'Todas las colecciones',
      categoria: 'Búsqueda Global',
      total: totales.total_piezas || 0,
      general: totales.total_general || 0,
      arqueologico: totales.total_arqueologico || 0,
      numismatica: totales.total_numismatica || 0
    };
  }

  function renderizarListaColecciones() {
    if (!estadoColecciones.resumen) return;

    const $lista = $('#lista-colecciones-master');
    $lista.empty();

    const secciones = estadoColecciones.resumen.secciones || {};
    let coleccionesAFiltrar = [];

    if (estadoColecciones.categoriaFiltro === 'todas') {
      coleccionesAFiltrar = [
        ...(secciones['Colecciones'] || []),
        ...(secciones['Historia Natural'] || []),
        ...(secciones['Otras Colecciones'] || [])
      ];
    } else {
      coleccionesAFiltrar = secciones[estadoColecciones.categoriaFiltro] || [];
    }

    const term = normalizarTexto(estadoColecciones.terminoColeccion);
    const filtradas = coleccionesAFiltrar.filter(function (col) {
      if (!term) return true;
      return normalizarTexto(col.nombre).includes(term);
    });

    $('#badge-total-colecciones-lista').text(filtradas.length);

    // Agregar opción fija "Todas las colecciones" al inicio si aplica
    const colTodas = obtenerObjetoTodasColecciones();
    const mostrarTodas = !term || normalizarTexto(colTodas.etiqueta).includes(term);
    if (mostrarTodas) {
      const esTodasActiva = !estadoColecciones.coleccionSeleccionada || estadoColecciones.coleccionSeleccionada.nombre === '__todas__';
      const todasHtml = `
        <a href="javascript:void(0)" class="list-group-item list-group-item-action py-2 px-3 border-start-0 border-end-0 border-bottom item-coleccion-lista ${esTodasActiva ? 'active border-primary' : ''}" data-col-nombre="__todas__" style="${esTodasActiva ? 'background-color: #eef5ff; border-left: 4px solid #0d6efd !important;' : 'background-color: #fcfcfd;'}">
          <div class="d-flex w-100 justify-content-between align-items-center">
            <div class="d-flex align-items-center">
              <i class='bx bx-globe me-2 ${esTodasActiva ? 'text-primary font-weight-bold' : 'text-dark'}' style="font-size: 1.15rem;"></i>
              <span class="font-weight-bold ${esTodasActiva ? 'text-primary' : 'text-dark'}">
                Todas las colecciones
              </span>
            </div>
            <span class="badge ${esTodasActiva ? 'bg-primary' : 'bg-dark'} rounded-pill font-weight-bold">
              ${colTodas.total.toLocaleString()}
            </span>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-1" style="font-size: 0.73rem;">
            <span class="text-muted">Buscar sin filtrar colección</span>
            <span class="text-muted">Todo el acervo</span>
          </div>
        </a>
      `;
      const $itemTodas = $(todasHtml);
      $itemTodas.on('click', function (e) {
        e.preventDefault();
        seleccionarColeccion(colTodas);
      });
      $lista.append($itemTodas);
    }

    if (filtradas.length === 0 && !mostrarTodas) {
      $lista.html(`
        <div class="text-center py-4 text-muted small">
          <i class='bx bx-search fs-3 opacity-50 mb-1'></i>
          <div>No se encontraron colecciones</div>
        </div>
      `);
      return;
    }

    filtradas.forEach(function (col) {
      const esActiva = estadoColecciones.coleccionSeleccionada && estadoColecciones.coleccionSeleccionada.nombre === col.nombre;

      let icono = 'bx-collection';
      let badgeCatColor = 'bg-primary';
      if (col.categoria === 'Historia Natural') {
        icono = 'bx-leaf';
        badgeCatColor = 'bg-success';
      } else if (col.categoria === 'Otras Colecciones') {
        icono = 'bx-archive';
        badgeCatColor = 'bg-secondary';
      }

      const itemHtml = `
        <a href="javascript:void(0)" class="list-group-item list-group-item-action py-2 px-3 border-start-0 border-end-0 item-coleccion-lista ${esActiva ? 'active border-primary' : ''}" data-col-nombre="${escapeHtml(col.nombre)}" style="${esActiva ? 'background-color: #f0f7ff; border-left: 4px solid #0d6efd !important;' : ''}">
          <div class="d-flex w-100 justify-content-between align-items-center">
            <div class="d-flex align-items-center">
              <i class='bx ${icono} me-2 ${esActiva ? 'text-primary font-weight-bold' : 'text-muted'}' style="font-size: 1.15rem;"></i>
              <span class="font-weight-bold text-truncate ${esActiva ? 'text-primary' : 'text-dark'}" style="max-width: 175px;" title="${escapeHtml(col.nombre)}">
                ${escapeHtml(col.nombre)}
              </span>
            </div>
            <span class="badge ${col.total > 0 ? (esActiva ? 'bg-primary' : 'bg-light text-dark border') : 'bg-light text-muted border'} rounded-pill font-weight-bold">
              ${col.total.toLocaleString()}
            </span>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-1" style="font-size: 0.73rem;">
            <span class="text-muted">${escapeHtml(col.categoria)}</span>
            <span class="text-muted">
              ${col.general > 0 ? `Gen: ${col.general.toLocaleString()} ` : ''}
              ${col.arqueologico > 0 ? `Arq: ${col.arqueologico.toLocaleString()} ` : ''}
              ${col.numismatica > 0 ? `Num: ${col.numismatica.toLocaleString()}` : ''}
            </span>
          </div>
        </a>
      `;

      const $item = $(itemHtml);
      $item.on('click', function (e) {
        e.preventDefault();
        seleccionarColeccion(col);
      });

      $lista.append($item);
    });
  }

  function seleccionarColeccion(col, preservarFiltros) {
    estadoColecciones.coleccionSeleccionada = col;
    estadoColecciones.paginaActual = 1;

    if (!preservarFiltros) {
      estadoColecciones.terminoPiezas = '';
      estadoColecciones.tipoAcervoFiltro = 'todos';
      $('#input-buscar-piezas-coleccion').val('');
      $('#select-filtro-acervo-coleccion').val('todos');
    }

    const esGlobal = !col || col.nombre === '__todas__';
    const tituloMostrar = esGlobal ? 'Todas las colecciones' : col.nombre;

    // Actualizar encabezado del detalle
    $('#vista-col-nombre').text(tituloMostrar);
    $('#vista-col-badge-cat').text(col.categoria || 'Búsqueda Global');
    $('#vista-col-badge-cat').removeClass('bg-primary bg-success bg-secondary bg-dark');

    if (esGlobal) {
      $('#vista-col-badge-cat').addClass('bg-dark');
      $('#btn-ver-todas-colecciones').addClass('d-none');
    } else {
      $('#btn-ver-todas-colecciones').removeClass('d-none');
      if (col.categoria === 'Historia Natural') {
        $('#vista-col-badge-cat').addClass('bg-success');
      } else if (col.categoria === 'Otras Colecciones') {
        $('#vista-col-badge-cat').addClass('bg-secondary');
      } else {
        $('#vista-col-badge-cat').addClass('bg-primary');
      }
    }

    $('#vista-col-badge-total').text(`${(col.total || 0).toLocaleString()} piezas`);

    const desglose = [];
    if (col.general > 0) desglose.push(`Acervo General: ${col.general.toLocaleString()}`);
    if (col.arqueologico > 0) desglose.push(`Arqueológico: ${col.arqueologico.toLocaleString()}`);
    if (col.numismatica > 0) desglose.push(`Numismática: ${col.numismatica.toLocaleString()}`);
    const desgloseTexto = desglose.length > 0 ? desglose.join(' | ') : 'Sin piezas registradas en los catálogos.';
    $('#vista-col-descripcion').text(desgloseTexto);

    // Actualizar resaltado en la lista
    renderizarListaColecciones();

    // Cargar piezas
    cargarPiezasColeccion();
  }

  function cargarPiezasColeccion() {
    if (!estadoColecciones.coleccionSeleccionada) {
      estadoColecciones.coleccionSeleccionada = obtenerObjetoTodasColecciones();
    }

    const colNombre = estadoColecciones.coleccionSeleccionada.nombre || '__todas__';
    $('#loading-piezas-coleccion').removeClass('d-none');
    $('#grid-piezas-coleccion').empty().addClass('d-none');
    $('#empty-piezas-coleccion').addClass('d-none');

    $.ajax({
      url: 'admin/get_piezas_coleccion_data',
      method: 'GET',
      data: {
        coleccion: colNombre,
        tipo_acervo: estadoColecciones.tipoAcervoFiltro,
        search: estadoColecciones.terminoPiezas,
        page: estadoColecciones.paginaActual,
        per_page: estadoColecciones.limitePorPagina
      },
      dataType: 'json',
      success: function (res) {
        $('#loading-piezas-coleccion').addClass('d-none');

        if (res.status === 200 && res.data) {
          const result = res.data;
          $('#vista-col-badge-total').text(`${(result.total || 0).toLocaleString()} piezas`);
          renderizarGridPiezas(result.piezas || []);
          renderizarPaginacionPiezas(result.total, result.page, result.per_page, result.total_pages);
        } else {
          $('#empty-piezas-coleccion').removeClass('d-none');
          toastr.error(res.msg || 'Error al obtener piezas de la colección');
        }
      },
      error: function () {
        $('#loading-piezas-coleccion').addClass('d-none');
        $('#empty-piezas-coleccion').removeClass('d-none');
        toastr.error('Error al comunicar con el servidor para consultar piezas.');
      }
    });
  }

  function renderizarGridPiezas(piezas) {
    const $grid = $('#grid-piezas-coleccion');
    $grid.empty();

    if (!piezas || piezas.length === 0) {
      $('#empty-piezas-coleccion').removeClass('d-none');
      $grid.addClass('d-none');
      return;
    }

    $grid.removeClass('d-none');

    piezas.forEach(function (p) {
      let badgeCat = '<span class="badge bg-primary">General</span>';
      if (p.tipo_acervo === 'arqueologico') badgeCat = '<span class="badge bg-warning text-dark">Arqueológico</span>';
      else if (p.tipo_acervo === 'numismatica') badgeCat = '<span class="badge bg-info text-dark">Numismática</span>';

      const fotoUrl = p.fotografia_url ? p.fotografia_url : 'assets/img/placeholder.png';
      const tituloPieza = p.titulo || 'Sin título registrado';
      const codigoInterno = p.codigo_interno || 'S/C';
      const noInventario = p.no_inventario ? `Inv: ${p.no_inventario}` : '';
      const ubicacion = p.ubicacion_fisica || 'Ubicación no especificada';
      const estadoCons = p.estado_conservacion || 'No especificado';
      const movCurso = p.movimiento_en_curso || null;
      const restCurso = p.restauracion_en_curso || null;
      const estaBloqueada = Boolean(movCurso || restCurso);
      const esPendiente = Boolean(movCurso && movCurso.estatus === 'pendiente_aprobacion');

      let badgeBloqueoTop = '';
      let alertaMovHtml = '';
      let btnPrestarHtml = permisosUsuario.registrar ? `
        <button type="button" class="btn btn-outline-primary btn-xs btn-prestar-desde-grid flex-fill font-weight-bold">
          <i class='bx bx-transfer-alt me-1'></i> Prestar / Transferir
        </button>
      ` : '';

      if (restCurso) {
        const folioRestTxt = restCurso.folio ? ` (${escapeHtml(restCurso.folio)})` : '';
        badgeBloqueoTop = `<div class="position-absolute top-0 end-0 m-2"><span class="badge bg-warning text-dark shadow-sm"><i class='bx bx-wrench me-1'></i>En Restauración</span></div>`;
        alertaMovHtml = `
          <div class="alert alert-warning py-1 px-2 mb-2 small" style="font-size: 0.72rem; line-height: 1.25;">
            <i class='bx bx-wrench me-1'></i><strong>En Restauración${folioRestTxt}:</strong> No se puede prestar ni transferir.
          </div>
        `;
        btnPrestarHtml = permisosUsuario.registrar ? `
          <button type="button" class="btn btn-secondary btn-xs flex-fill font-weight-bold" disabled title="${escapeHtml(obtenerMensajeBloqueoRestauracion(restCurso))}">
            <i class='bx bx-wrench me-1'></i> En Restauración
          </button>
        ` : '';
      } else if (movCurso) {
        badgeBloqueoTop = esPendiente
          ? `<div class="position-absolute top-0 end-0 m-2"><span class="badge bg-warning text-dark shadow-sm"><i class='bx bx-time me-1'></i>En dictamen</span></div>`
          : `<div class="position-absolute top-0 end-0 m-2"><span class="badge bg-danger text-white shadow-sm"><i class='bx bx-lock-alt me-1'></i>En préstamo</span></div>`;

        const textoEstado = esPendiente ? 'Trámite en dictamen' : 'Préstamo activo';
        alertaMovHtml = `
          <div class="alert ${esPendiente ? 'alert-warning' : 'alert-danger'} py-1 px-2 mb-2 small" style="font-size: 0.72rem; line-height: 1.25;">
            <i class='bx ${esPendiente ? 'bx-time' : 'bx-lock-alt'} me-1'></i><strong>${textoEstado} (${escapeHtml(movCurso.folio)}):</strong> ${escapeHtml(movCurso.lugar_destino || '')}
          </div>
        `;

        btnPrestarHtml = permisosUsuario.registrar ? `
          <button type="button" class="btn btn-secondary btn-xs flex-fill font-weight-bold" disabled title="${escapeHtml(obtenerMensajeBloqueoMovimiento(movCurso))}">
            <i class='bx bx-lock-alt me-1'></i> ${esPendiente ? 'En dictamen' : 'En préstamo'}
          </button>
        ` : '';
      }

      const cardHtml = `
        <div class="col-xl-4 col-md-6">
          <div class="card h-100 border-0 shadow-sm card-pieza-coleccion bg-white" style="transition: transform 0.2s, box-shadow 0.2s;">
            <!-- Cabecera de foto -->
            <div class="position-relative bg-light rounded-top overflow-hidden" style="height: 160px; display: flex; align-items: center; justify-content: center;">
              <img src="${fotoUrl}" alt="${escapeHtml(tituloPieza)}" class="w-100 h-100" style="object-fit: cover;" onerror="this.onerror=null; this.src='assets/img/placeholder.png';">
              <div class="position-absolute top-0 start-0 m-2 d-flex gap-1 flex-wrap">
                ${badgeCat}
              </div>
              ${badgeBloqueoTop}
              <div class="position-absolute bottom-0 end-0 m-2">
                <span class="badge bg-dark bg-opacity-75 text-white" style="font-size: 0.7rem;">
                  <i class='bx bx-check-shield text-success me-1'></i>${escapeHtml(estadoCons)}
                </span>
              </div>
            </div>

            <!-- Cuerpo de tarjeta -->
            <div class="card-body p-3 d-flex flex-column justify-content-between">
              <div>
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="badge bg-light text-primary border font-weight-bold" style="font-size: 0.75rem;">
                    ${escapeHtml(codigoInterno)}
                  </span>
                  ${noInventario ? `<span class="badge bg-light text-muted border" style="font-size: 0.7rem;">${escapeHtml(noInventario)}</span>` : ''}
                </div>
                <h6 class="font-weight-bold text-gray-800 mb-2 text-truncate-2" style="font-size: 0.9rem; min-height: 2.4rem; line-height: 1.2;" title="${escapeHtml(tituloPieza)}">
                  ${escapeHtml(tituloPieza)}
                </h6>
                <div class="small text-muted mb-1 d-flex align-items-center">
                  <i class='bx bx-map-pin text-danger me-1 flex-shrink-0'></i>
                  <span class="text-truncate" title="${escapeHtml(ubicacion)}">${escapeHtml(ubicacion)}</span>
                </div>
                <div class="small text-muted mb-2 d-flex align-items-center">
                  <i class='bx bx-collection text-primary me-1 flex-shrink-0'></i>
                  <span class="text-truncate" title="${escapeHtml(p.coleccion || 'Sin colección')}">${escapeHtml(p.coleccion || 'Sin colección')}</span>
                </div>
                ${alertaMovHtml}
              </div>

              <!-- Acciones de la pieza -->
              <div class="pt-2 border-top d-flex gap-1 justify-content-between mt-auto">
                <button type="button" class="btn btn-outline-secondary btn-xs btn-ver-ficha-pieza flex-fill" data-tipo-acervo="${p.tipo_acervo}" data-id-pieza="${p.id_pieza}">
                  <i class='bx bx-file-blank me-1'></i> Ficha
                </button>
                ${btnPrestarHtml}
              </div>
            </div>
          </div>
        </div>
      `;

      const $card = $(cardHtml);

      // Evento Ficha
      $card.find('.btn-ver-ficha-pieza').on('click', function () {
        abrirModalFichaTecnica(p.tipo_acervo, p.id_pieza);
      });

      // Evento Prestar
      if (!estaBloqueada) {
        $card.find('.btn-prestar-desde-grid').on('click', function () {
          iniciarMovimientoConPieza(p);
        });
      }

      $grid.append($card);
    });
  }

  function renderizarPaginacionPiezas(total, page, perPage, totalPages) {
    const $container = $('#paginacion-piezas-coleccion');
    $container.empty();

    if (total === 0) {
      $('#info-paginacion-piezas').text('Mostrando 0 piezas');
      return;
    }

    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, total);
    $('#info-paginacion-piezas').text(`Mostrando ${start} a ${end} de ${total.toLocaleString()} piezas`);

    if (totalPages <= 1) return;

    // Botón Anterior
    const $prev = $(`
      <li class="page-item ${page <= 1 ? 'disabled' : ''}">
        <a class="page-link" href="javascript:void(0)" aria-label="Anterior">&laquo;</a>
      </li>
    `);
    if (page > 1) {
      $prev.on('click', function () {
        estadoColecciones.paginaActual = page - 1;
        cargarPiezasColeccion();
      });
    }
    $container.append($prev);

    // Páginas numéricas con ventana flotante
    const maxBtns = 5;
    let startPage = Math.max(1, page - Math.floor(maxBtns / 2));
    let endPage = Math.min(totalPages, startPage + maxBtns - 1);
    if (endPage - startPage < maxBtns - 1) {
      startPage = Math.max(1, endPage - maxBtns + 1);
    }

    if (startPage > 1) {
      const $first = $('<li class="page-item"><a class="page-link" href="javascript:void(0)">1</a></li>');
      $first.on('click', function () {
        estadoColecciones.paginaActual = 1;
        cargarPiezasColeccion();
      });
      $container.append($first);
      if (startPage > 2) {
        $container.append('<li class="page-item disabled"><span class="page-link">...</span></li>');
      }
    }

    for (let p = startPage; p <= endPage; p++) {
      const $pItem = $(`
        <li class="page-item ${p === page ? 'active' : ''}">
          <a class="page-link" href="javascript:void(0)">${p}</a>
        </li>
      `);
      if (p !== page) {
        $pItem.on('click', (function (num) {
          return function () {
            estadoColecciones.paginaActual = num;
            cargarPiezasColeccion();
          };
        })(p));
      }
      $container.append($pItem);
    }

    if (endPage < totalPages) {
      if (endPage < totalPages - 1) {
        $container.append('<li class="page-item disabled"><span class="page-link">...</span></li>');
      }
      const $last = $(`<li class="page-item"><a class="page-link" href="javascript:void(0)">${totalPages}</a></li>`);
      $last.on('click', function () {
        estadoColecciones.paginaActual = totalPages;
        cargarPiezasColeccion();
      });
      $container.append($last);
    }

    // Botón Siguiente
    const $next = $(`
      <li class="page-item ${page >= totalPages ? 'disabled' : ''}">
        <a class="page-link" href="javascript:void(0)" aria-label="Siguiente">&raquo;</a>
      </li>
    `);
    if (page < totalPages) {
      $next.on('click', function () {
        estadoColecciones.paginaActual = page + 1;
        cargarPiezasColeccion();
      });
    }
    $container.append($next);
  }

  function refrescarExploradorSiActivo() {
    if (estadoColecciones.cargado && estadoColecciones.coleccionSeleccionada) {
      cargarPiezasColeccion();
    }
  }

  function obtenerMensajeBloqueoRestauracion(rest) {
    if (!rest) return '';
    const folioTxt = rest.folio ? ` (Folio: ${rest.folio})` : '';
    if (rest.estatus === 'pendiente_revision') {
      return `Pieza con solicitud pendiente de ingreso a restauración${folioTxt}. No puede prestarse ni transferirse.`;
    }
    return `Pieza actualmente En Restauración${folioTxt}. Debe finalizarse la restauración antes de prestarla o transferirla.`;
  }

  function obtenerMensajeBloqueoMovimiento(mov) {
    if (!mov) return '';
    if (mov.estatus === 'pendiente_aprobacion') {
      return `Pieza en trámite de dictamen (Folio: ${mov.folio} hacia ${mov.lugar_destino}). Debe dictaminarse o cancelarse antes de registrar otro movimiento.`;
    }
    return `Pieza actualmente en préstamo activo (Folio: ${mov.folio} en ${mov.lugar_destino}). Una pieza solo puede prestarse a un recinto al mismo tiempo.`;
  }

  function iniciarMovimientoConPieza(p) {
    if (!permisosUsuario.registrar) {
      toastr.warning('No cuenta con permisos para registrar préstamos o transferencias.');
      return;
    }
    if (p && p.restauracion_en_curso) {
      toastr.warning(obtenerMensajeBloqueoRestauracion(p.restauracion_en_curso));
      return;
    }
    if (p && p.movimiento_en_curso) {
      toastr.warning(obtenerMensajeBloqueoMovimiento(p.movimiento_en_curso));
      return;
    }

    // 1. Cambiar a la pestaña de movimientos
    const tabMovTrigger = document.querySelector('#tab-btn-movimientos');
    if (tabMovTrigger) {
      const tab = new bootstrap.Tab(tabMovTrigger);
      tab.show();
    }

    // 2. Abrir modal de nuevo movimiento
    abrirModalNuevoMovimiento();

    // 3. Seleccionar la pieza directamente
    setTimeout(function () {
      seleccionarPieza(p);
      toastr.info(`Pieza "${p.titulo || p.codigo_interno}" lista para registrar movimiento.`);
    }, 250);
  }

  function abrirModalFichaTecnica(tipoAcervo, idPieza) {
    const $modal = $('#modalDetallePiezaColeccion');
    $modal.modal('show');
    $('#modal-detalle-pieza-loading').removeClass('d-none');
    $('#modal-detalle-pieza-content').addClass('d-none');

    $.ajax({
      url: 'admin/get_detalle_pieza_acervo',
      method: 'GET',
      data: { tipo_acervo: tipoAcervo, id_pieza: idPieza },
      dataType: 'json',
      success: function (res) {
        $('#modal-detalle-pieza-loading').addClass('d-none');

        if (res.status === 200 && res.data) {
          const p = res.data;
          const hist = res.historial || [];

          $('#modal-detalle-pieza-content').removeClass('d-none');

          // Fotografía
          if (p.fotografia_url) {
            $('#ficha-pieza-img').attr('src', p.fotografia_url).removeClass('d-none');
            $('#ficha-pieza-img-fallback').addClass('d-none');
            $('#btn-ficha-descargar-img').attr('href', p.fotografia_url).removeClass('d-none');
          } else {
            $('#ficha-pieza-img').addClass('d-none');
            $('#ficha-pieza-img-fallback').removeClass('d-none');
            $('#btn-ficha-descargar-img').addClass('d-none');
          }

          // Textos
          $('#ficha-pieza-titulo').text(p.titulo || p.nombre_titulo_pieza || p.denominacion || 'Sin título');
          $('#ficha-pieza-codigo').text(p.codigo_interno || 'S/C');
          $('#ficha-pieza-inventario').text(p.no_inventario || p.no_inventario_scyt || 'S/N');
          $('#ficha-pieza-coleccion').text(p.coleccion || 'No asignada');
          $('#ficha-pieza-ubicacion').text(p.ubicacion_fisica || 'No especificada');
          $('#ficha-pieza-badge-estado').text(p.estado_conservacion || 'Sin dictamen');

          let catText = 'Acervo General';
          let catClass = 'bg-primary';
          if (tipoAcervo === 'arqueologico') {
            catText = 'Acervo Arqueológico';
            catClass = 'bg-warning text-dark';
          } else if (tipoAcervo === 'numismatica') {
            catText = 'Acervo Numismática';
            catClass = 'bg-info text-dark';
          }
          $('#ficha-pieza-badge-catalogo').text(catText).attr('class', `badge ${catClass} px-2 py-1`);

          // Filas condicionales
          const autor = p.autor || p.creador || '';
          if (autor) {
            $('#ficha-pieza-autor').text(autor);
            $('#ficha-row-autor').removeClass('d-none');
          } else {
            $('#ficha-row-autor').addClass('d-none');
          }

          const cultura = p.cultura_periodo || p.epoca || p.cultura || '';
          if (cultura) {
            $('#ficha-pieza-cultura').text(cultura);
            $('#ficha-row-cultura').removeClass('d-none');
          } else {
            $('#ficha-row-cultura').addClass('d-none');
          }

          const materia = p.materia_soporte || p.tecnica || p.material || '';
          if (materia) {
            $('#ficha-pieza-materia').text(materia);
            $('#ficha-row-materia').removeClass('d-none');
          } else {
            $('#ficha-row-materia').addClass('d-none');
          }

          const medidas = p.medidas || p.dimensiones || (p.alto && p.ancho ? `${p.alto} x ${p.ancho} cm` : '');
          if (medidas) {
            $('#ficha-pieza-medidas').text(medidas);
            $('#ficha-row-medidas').removeClass('d-none');
          } else {
            $('#ficha-row-medidas').addClass('d-none');
          }

          const desc = p.descripcion || p.observaciones || p.tema || 'Sin observaciones adicionales registradas.';
          $('#ficha-pieza-descripcion').text(desc);

          // Historial
          $('#ficha-historial-conteo').text(`${hist.length} movimiento(s)`);
          const $tbodyHist = $('#ficha-historial-tbody');
          $tbodyHist.empty();

          if (hist.length > 0) {
            $('#ficha-historial-empty').addClass('d-none');
            hist.forEach(function (m) {
              let estatusBadge = `<span class="badge bg-secondary">${escapeHtml(m.estatus)}</span>`;
              if (m.estatus === 'activo') estatusBadge = '<span class="badge bg-info text-white">Activo</span>';
              else if (m.estatus === 'devuelto') estatusBadge = '<span class="badge bg-success">Devuelto</span>';
              else if (m.estatus === 'completada') estatusBadge = '<span class="badge bg-primary">Completada</span>';
              else if (m.estatus === 'pendiente_aprobacion') estatusBadge = '<span class="badge bg-warning text-dark">Pendiente</span>';

              const rowHtml = `
                <tr>
                  <td class="ps-3 font-weight-bold text-primary">${escapeHtml(m.folio)}</td>
                  <td><span class="badge bg-light text-dark border">${escapeHtml(m.tipo_movimiento)}</span></td>
                  <td>${escapeHtml(m.lugar_origen || '-')} ➔ ${escapeHtml(m.lugar_destino || '-')}</td>
                  <td>${formatearFecha(m.fecha_salida)}</td>
                  <td class="text-center">${estatusBadge}</td>
                </tr>
              `;
              $tbodyHist.append(rowHtml);
            });
          } else {
            $('#ficha-historial-empty').removeClass('d-none');
          }

          // Guardar referencia en el botón para iniciar movimiento (o bloquear si ya tiene movimiento en curso)
          const $btnIniciar = $('#btn-ficha-iniciar-movimiento');
          $btnIniciar.off('click');

          if (p.restauracion_en_curso) {
            const folioR = p.restauracion_en_curso.folio ? ` (${escapeHtml(p.restauracion_en_curso.folio)})` : '';
            $btnIniciar
              .prop('disabled', true)
              .removeClass('btn-primary btn-secondary')
              .addClass('btn-warning text-dark')
              .attr('title', obtenerMensajeBloqueoRestauracion(p.restauracion_en_curso))
              .html(`<i class='bx bx-wrench me-1'></i> En Restauración${folioR}`);
          } else if (p.movimiento_en_curso) {
            const esPend = p.movimiento_en_curso.estatus === 'pendiente_aprobacion';
            $btnIniciar
              .prop('disabled', true)
              .removeClass('btn-primary')
              .addClass(esPend ? 'btn-warning text-dark' : 'btn-secondary')
              .attr('title', obtenerMensajeBloqueoMovimiento(p.movimiento_en_curso))
              .html(
                esPend
                  ? `<i class='bx bx-time me-1'></i> En dictamen (${escapeHtml(p.movimiento_en_curso.folio)})`
                  : `<i class='bx bx-lock-alt me-1'></i> En préstamo activo (${escapeHtml(p.movimiento_en_curso.folio)})`
              );
          } else {
            $btnIniciar
              .prop('disabled', false)
              .removeClass('btn-secondary btn-warning text-dark')
              .addClass('btn-primary')
              .removeAttr('title')
              .html(`<i class='bx bx-transfer-alt me-1'></i> Prestar / Transferir esta Pieza`)
              .on('click', function () {
                $modal.modal('hide');
                iniciarMovimientoConPieza(p);
              });
          }
        } else {
          toastr.error(res.msg || 'Error al obtener la ficha técnica');
        }
      },
      error: function () {
        $('#modal-detalle-pieza-loading').addClass('d-none');
        toastr.error('Error al comunicar con el servidor para consultar ficha técnica.');
      }
    });
  }

  // =========================================================================
  // FUNCIONES AUXILIARES
  // =========================================================================
  function formatearFecha(fechaStr) {
    if (!fechaStr) return '--';
    const partes = fechaStr.split(' ')[0].split('-');
    if (partes.length === 3) {
      return `${partes[2]}/${partes[1]}/${partes[0]}`;
    }
    return fechaStr;
  }

  function obtenerFechaHoy() {
    const d = new Date();
    const mes = String(d.getMonth() + 1).padStart(2, '0');
    const dia = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${mes}-${dia}`;
  }

  function formatearTipoDependencia(tipo) {
    switch (tipo) {
      case 'museo': return 'Museo Institucional';
      case 'unidad': return 'Unidad Administrativa';
      case 'area_scyt': return 'Área / Dirección SCyT';
      case 'otra_dependencia': return 'Otra Dependencia de Gobierno';
      default: return tipo || 'Dependencia';
    }
  }

  function escapeHtml(text) {
    if (!text) return '';
    return String(text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  $('#input_archivo_oficio, #input_archivo_oficio_ingreso, #dev_archivo_oficio, #dev_archivo_oficio_ingreso').on('change', function () {
    const file = this.files && this.files[0];
    if (!file) return;
    const ext = (file.name || '').split('.').pop().toLowerCase();
    if (ext !== 'pdf' || (file.type && file.type !== 'application/pdf' && file.type !== 'application/x-pdf')) {
      toastr.warning('Solo se permiten archivos en formato PDF (.pdf).');
      this.value = '';
      return;
    }
    if (file.size > 20 * 1024 * 1024) {
      toastr.warning('El archivo PDF supera el tamaño máximo permitido de 20 MB.');
      this.value = '';
    }
  });
});
