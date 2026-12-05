/**
 * Módulo de Revisión y Semáforo de Acervo Cultural
 * Gestión de aprobaciones, solicitudes de cambios y rechazos por administradores
 */

document.addEventListener('DOMContentLoaded', function () {
  let estadoRevision = {
    tipo: 'todos',
    semaforo: 'pendiente',
    search: '',
    pagina: 1,
    perPage: 10,
    totalPaginas: 1,
    cargando: false
  };

  const tbody = document.getElementById('tbody-revision');
  const paginacion = document.getElementById('paginacion-revision');
  const infoPaginacion = document.getElementById('info-paginacion');
  const badgeTotalFilas = document.getElementById('badge-total-filas');
  const selectTipo = document.getElementById('filtro_tipo_acervo');
  const selectSemaforo = document.getElementById('filtro_semaforo');
  const inputSearch = document.getElementById('busqueda_revision');
  const btnLimpiarSearch = document.getElementById('btn-limpiar-busqueda');
  const selectPerPage = document.getElementById('per_page_revision');
  const btnRefresh = document.getElementById('btn-refresh-revision');

  // Inicializar vista
  cargarDatos();

  // Event Listeners de Filtros
  if (selectTipo) {
    selectTipo.addEventListener('change', function () {
      estadoRevision.tipo = this.value;
      estadoRevision.pagina = 1;
      cargarDatos();
    });
  }

  if (selectSemaforo) {
    selectSemaforo.addEventListener('change', function () {
      estadoRevision.semaforo = this.value;
      estadoRevision.pagina = 1;
      actualizarEstiloKpis();
      cargarDatos();
    });
  }

  if (selectPerPage) {
    selectPerPage.addEventListener('change', function () {
      estadoRevision.perPage = parseInt(this.value) || 10;
      estadoRevision.pagina = 1;
      cargarDatos();
    });
  }

  if (btnRefresh) {
    btnRefresh.addEventListener('click', function () {
      cargarDatos();
    });
  }

  // Búsqueda con debounce
  let timeoutBusqueda = null;
  if (inputSearch) {
    inputSearch.addEventListener('input', function () {
      clearTimeout(timeoutBusqueda);
      timeoutBusqueda = setTimeout(function () {
        estadoRevision.search = inputSearch.value.trim();
        estadoRevision.pagina = 1;
        cargarDatos();
      }, 350);
    });
  }

  if (btnLimpiarSearch) {
    btnLimpiarSearch.addEventListener('click', function () {
      if (inputSearch) {
        inputSearch.value = '';
        estadoRevision.search = '';
        estadoRevision.pagina = 1;
        cargarDatos();
      }
    });
  }

  // Clic en KPIs para filtrar directamente
  document.querySelectorAll('.kpi-card').forEach(function (card) {
    card.addEventListener('click', function () {
      const semaforoCard = this.getAttribute('data-semaforo');
      if (semaforoCard) {
        estadoRevision.semaforo = semaforoCard;
        if (selectSemaforo) selectSemaforo.value = semaforoCard;
        estadoRevision.pagina = 1;
        actualizarEstiloKpis();
        cargarDatos();
      }
    });
  });

  function actualizarEstiloKpis() {
    document.querySelectorAll('.kpi-card').forEach(function (card) {
      if (card.getAttribute('data-semaforo') === estadoRevision.semaforo) {
        card.style.outline = '3px solid #4e73df';
        card.style.boxShadow = '0 .5rem 1rem rgba(0,0,0,.15)';
      } else {
        card.style.outline = 'none';
        card.style.boxShadow = '';
      }
    });
  }

  // Función principal para cargar datos vía AJAX
  function cargarDatos() {
    if (estadoRevision.cargando) return;
    estadoRevision.cargando = true;

    tbody.innerHTML = `
      <tr>
        <td colspan="8" class="text-center py-5 text-muted">
          <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
          Cargando registros en revisión...
        </td>
      </tr>
    `;

    const params = new URLSearchParams({
      tipo: estadoRevision.tipo,
      semaforo: estadoRevision.semaforo,
      search: estadoRevision.search,
      page: estadoRevision.pagina,
      per_page: estadoRevision.perPage
    });

    fetch(`admin/get_revision_data?${params.toString()}`, {
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      }
    })
      .then(res => {
        if (!res.ok) throw new Error('Error de conexión con el servidor');
        return res.json();
      })
      .then(resp => {
        estadoRevision.cargando = false;
        if (resp.status === 200) {
          actualizarKpis(resp.kpis);
          renderizarTabla(resp.data);
          renderizarPaginacion(resp.total, resp.page, resp.per_page, resp.total_pages);
        } else {
          tbody.innerHTML = `
            <tr>
              <td colspan="8" class="text-center py-4 text-danger">
                <i class='bx bx-error-circle'></i> ${resp.msg || 'Error al obtener los datos.'}
              </td>
            </tr>
          `;
        }
      })
      .catch(err => {
        estadoRevision.cargando = false;
        console.error(err);
        tbody.innerHTML = `
          <tr>
            <td colspan="8" class="text-center py-4 text-danger">
              <i class='bx bx-wifi-off'></i> Error al comunicar con el servidor. Verifique su conexión.
            </td>
          </tr>
        `;
      });
  }

  // Actualizar contadores del semáforo en los KPIs
  function actualizarKpis(kpis) {
    if (!kpis) return;
    const elPend = document.getElementById('kpi-pendientes');
    const elCamb = document.getElementById('kpi-cambios');
    const elRech = document.getElementById('kpi-rechazados');
    const elApro = document.getElementById('kpi-aprobados');

    if (elPend) elPend.textContent = Number(kpis.pendientes || 0).toLocaleString();
    if (elCamb) elCamb.textContent = Number(kpis.cambios || 0).toLocaleString();
    if (elRech) elRech.textContent = Number(kpis.rechazados || 0).toLocaleString();
    if (elApro) elApro.textContent = Number(kpis.aprobados || 0).toLocaleString();
  }

  // Renderizar filas de la tabla
  function renderizarTabla(filas) {
    if (!filas || filas.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="8" class="text-center py-5 text-muted">
            <i class='bx bx-folder-open fa-3x d-block mb-2 text-gray-400'></i>
            <strong>No se encontraron piezas con los filtros seleccionados.</strong>
            <p class="small mb-0 mt-1">Pruebe seleccionando "Todos los estados" o cambiando el término de búsqueda.</p>
          </td>
        </tr>
      `;
      if (badgeTotalFilas) badgeTotalFilas.textContent = '0 registros';
      return;
    }

    let html = '';
    filas.forEach(p => {
      const fotoUrl = p.fotografia_url ? p.fotografia_url : 'assets/images/preview.svg';
      const badgeTipo = obtenerBadgeTipo(p.tipo);
      const semaforoBadge = obtenerSemaforoBadge(p.estatus_revision);
      const obsHtml = renderizarObservacionSnippet(p.observacion_revision, p.revisor_username, p.fecha_revision, p.campos_cambios_lista);
      const esEdicion = !!(p.updated_at && p.created_at && p.updated_at !== p.created_at);
      const fechaMostrar = p.updated_at || p.created_at;
      const fechaFormateada = fechaMostrar ? fechaMostrar.substring(0, 16) : 'S/F';

      const docPdfUrl = p.documento_respaldo_url ? p.documento_respaldo_url : (p.documento_respaldo ? `assets/uploads/${String(p.documento_respaldo).replace(/^\/+/, '')}` : '');

      let opcionesDropdown = `
        <li>
          <a class="dropdown-item" href="javascript:void(0);" onclick="window.abrirModalDetalleRevision('${p.tipo}', ${p.id})">
            <i class='bx text-info bx__iconmenu bx-eye-alt'></i> Ver Expediente
          </a>
        </li>
      `;

      if (docPdfUrl) {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item" href="${escapeHtml(docPdfUrl)}" target="_blank" rel="noopener">
              <i class='bx text-danger bx__iconmenu bxs-file-pdf'></i> Ver Documento PDF
            </a>
          </li>
        `;
      }

      if (p.estatus_revision !== 'aprobado') {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item" href="javascript:void(0);" onclick="window.confirmarAprobacion('${p.tipo}', ${p.id}, '${escapeJs(p.titulo || p.codigo_interno)}')">
              <i class='bx text-success bx__iconmenu bx-check-circle'></i> Aprobar Registro
            </a>
          </li>
        `;
      }

      if (p.estatus_revision !== 'cambios_solicitados') {
        opcionesDropdown += `
          <li>
            <a class="dropdown-item" href="javascript:void(0);" onclick="window.abrirModalCambios('${p.tipo}', ${p.id}, '${escapeJs(p.codigo_interno)}', '${escapeJs(p.titulo)}')">
              <i class='bx text-warning bx__iconmenu bx-edit-alt'></i> Solicitar Cambios
            </a>
          </li>
        `;
      }

      if (p.estatus_revision !== 'rechazado') {
        opcionesDropdown += `
          <li><hr class="dropdown-divider"></li>
          <li>
            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="window.abrirModalRechazo('${p.tipo}', ${p.id}, '${escapeJs(p.codigo_interno)}', '${escapeJs(p.titulo)}')">
              <i class='bx text-danger bx__iconmenu bx-x-circle'></i> Rechazar Registro
            </a>
          </li>
        `;
      }

      html += `
        <tr data-id="${p.id}" data-tipo="${p.tipo}">
          <!-- Fotografía / Miniatura -->
          <td class="text-center">
            <img src="${fotoUrl}" alt="Miniatura" class="rounded shadow-sm border" style="width: 50px; height: 50px; object-fit: cover; cursor: pointer;" onclick="window.abrirModalDetalleRevision('${p.tipo}', ${p.id})">
          </td>

          <!-- Código Interno -->
          <td>
            <span class="fw-bold text-dark font-monospace">${escapeHtml(p.codigo_interno || 'S/C')}</span>
            <div class="mt-1">${obtenerBadgeTipoControl(p.es_sicopa)}</div>
          </td>

          <!-- Título / Denominación -->
          <td>
            <a href="javascript:void(0)" class="text-decoration-none fw-semibold text-primary" onclick="window.abrirModalDetalleRevision('${p.tipo}', ${p.id})">
              ${escapeHtml(p.titulo || 'Sin Título')}
            </a>
            ${p.ya_en_restauracion
              ? `<span class="badge bg-warning text-dark ms-1" title="Esta pieza ya se encuentra en restauración"><i class='bx bx-wrench'></i> En Restauración (Activa)</span>`
              : (p.es_para_restauracion ? `<span class="badge bg-warning text-dark ms-1" title="Solicitud vinculada a Restauración"><i class='bx bx-wrench'></i> En Restauración</span>` : '')}
            ${docPdfUrl ? `<a href="${escapeHtml(docPdfUrl)}" target="_blank" rel="noopener" class="badge bg-danger text-white text-decoration-none ms-1" title="Abrir documento de respaldo PDF"><i class='bx bxs-file-pdf'></i> PDF</a>` : ''}
            ${p.ubicacion_fisica ? `<div class="small text-muted"><i class='bx bx-map-pin'></i> ${escapeHtml(p.ubicacion_fisica)}</div>` : ''}
          </td>

          <!-- Tipo de Acervo -->
          <td>${badgeTipo}</td>

          <!-- Capturista y Fecha -->
          <td>
            <div class="small fw-semibold text-gray-800 d-flex align-items-center flex-wrap gap-1">
              <span><i class='bx bx-user text-muted'></i> ${escapeHtml(p.creador_username || 'Sistema / Desconocido')}</span>
              ${esEdicion ? '<span class="badge bg-warning text-dark border border-warning" title="Registro modificado pendiente de aprobación"><i class="bx bx-edit-alt"></i> Edición</span>' : '<span class="badge bg-light text-secondary border" title="Nuevo registro"><i class="bx bx-plus-circle"></i> Nuevo</span>'}
            </div>
            <div class="small text-muted mt-1">
              <i class='bx bx-calendar'></i> ${escapeHtml(fechaFormateada)}
            </div>
          </td>

          <!-- Semáforo Institucional -->
          <td>${semaforoBadge}</td>

          <!-- Observaciones del Administrador -->
          <td>${obsHtml}</td>

          <!-- Botones de Acción -->
          <td class="text-center align-middle">
            <div class="dropdown">
              <button class="btn btn__actions btn-sm btn-outline-primary" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Acciones">
                <i class='bx bx-caret-down'></i>
              </button>
              <ul class="dropdown-menu dropdown-menu-end shadow">
                ${opcionesDropdown}
              </ul>
            </div>
          </td>
        </tr>
      `;
    });

    tbody.innerHTML = html;
  }

  // Generador de badge del Tipo de Control (0 = Control Interno, 1 = SICOPA)
  function obtenerBadgeTipoControl(esSicopa) {
    if (parseInt(esSicopa, 10) === 1) {
      return '<span class="badge bg-primary text-white"><i class="bx bx-check-shield me-1"></i>SICOPA</span>';
    }
    return '<span class="badge bg-secondary text-white"><i class="bx bx-clipboard me-1"></i>Control Interno</span>';
  }

  // Generador de badge del Tipo de Acervo
  function obtenerBadgeTipo(tipo) {
    switch (tipo) {
      case 'arqueologico':
        return '<span class="badge bg-light text-info border border-info"><i class="bx bx-pyramid"></i> Arqueológico</span>';
      case 'numismatica':
        return '<span class="badge bg-light text-warning border border-warning"><i class="bx bx-coin"></i> Numismática</span>';
      case 'general':
      default:
        return '<span class="badge bg-light text-primary border border-primary"><i class="bx bx-arch"></i> General</span>';
    }
  }

  // Generador de badge del Semáforo
  function obtenerSemaforoBadge(estatus) {
    switch (estatus) {
      case 'aprobado':
        return `<span class="badge bg-success text-white py-1 px-2 d-inline-flex align-items-center">
                  <i class='bx bxs-check-circle me-1'></i> Aprobado (Verde)
                </span>`;
      case 'cambios_solicitados':
        return `<span class="badge bg-warning text-dark py-1 px-2 d-inline-flex align-items-center">
                  <i class='bx bxs-error me-1'></i> Cambios (Amarillo)
                </span>`;
      case 'rechazado':
        return `<span class="badge bg-danger text-white py-1 px-2 d-inline-flex align-items-center">
                  <i class='bx bxs-x-circle me-1'></i> Rechazado (Rojo)
                </span>`;
      case 'pendiente':
      default:
        return `<span class="badge bg-primary text-white py-1 px-2 d-inline-flex align-items-center">
                  <i class='bx bxs-time-five me-1'></i> Pendiente
                </span>`;
    }
  }

  // Renderizar observación completa sin recortar + badges de campos marcados
  function renderizarObservacionSnippet(obs, revisor, fecha, camposLista) {
    const campos = Array.isArray(camposLista) ? camposLista : [];
    const tieneObs = obs && obs.trim() !== '';
    if (!tieneObs && campos.length === 0) {
      return '<span class="text-muted small fst-italic">Sin observaciones</span>';
    }
    const cleanObs = tieneObs ? escapeHtml(obs) : '';
    let camposBadges = '';
    if (campos.length > 0) {
      camposBadges = `<div class="mt-1 d-flex flex-wrap gap-1">` + campos.map(c => {
        const notaTxt = c.nota ? `: ${escapeHtml(c.nota)}` : '';
        return `<span class="badge bg-warning text-dark border border-warning text-wrap text-start" style="font-size: 0.72rem; white-space: normal;"><i class='bx bx-edit-alt me-1'></i><strong>${escapeHtml(c.etiqueta || c.campo)}</strong>${notaTxt}</span>`;
      }).join('') + `</div>`;
    }
    return `
      <div class="small p-2 rounded bg-light border" style="white-space: pre-line; word-break: break-word;">
        ${cleanObs ? `<span class="text-dark">${cleanObs}</span>` : ''}
        ${camposBadges}
        ${revisor ? `<div class="text-muted text-xs mt-1" style="font-size: 0.72rem;"><i class='bx bx-user-check'></i> ${escapeHtml(revisor)}</div>` : ''}
      </div>
    `;
  }

  // Paginación
  function renderizarPaginacion(total, pagina, perPage, totalPaginas) {
    estadoRevision.totalPaginas = totalPaginas || 1;
    if (badgeTotalFilas) {
      badgeTotalFilas.textContent = `${total} registro${total === 1 ? '' : 's'}`;
    }

    if (infoPaginacion) {
      const inicio = total === 0 ? 0 : (pagina - 1) * perPage + 1;
      const fin = Math.min(pagina * perPage, total);
      infoPaginacion.textContent = `Mostrando ${inicio} a ${fin} de ${total} registros (Página ${pagina} de ${totalPaginas || 1})`;
    }

    if (!paginacion) return;

    if (totalPaginas <= 1) {
      paginacion.innerHTML = '';
      return;
    }

    let pHtml = '';
    // Botón Anterior
    pHtml += `
      <li class="page-item ${pagina <= 1 ? 'disabled' : ''}">
        <a class="page-link" href="javascript:void(0)" onclick="window.cambiarPaginaRevision(${pagina - 1})">
          <i class='bx bx-chevron-left'></i>
        </a>
      </li>
    `;

    const startP = Math.max(1, pagina - 2);
    const endP = Math.min(totalPaginas, pagina + 2);

    if (startP > 1) {
      pHtml += `<li class="page-item"><a class="page-link" href="javascript:void(0)" onclick="window.cambiarPaginaRevision(1)">1</a></li>`;
      if (startP > 2) pHtml += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
    }

    for (let i = startP; i <= endP; i++) {
      pHtml += `
        <li class="page-item ${i === pagina ? 'active' : ''}">
          <a class="page-link" href="javascript:void(0)" onclick="window.cambiarPaginaRevision(${i})">${i}</a>
        </li>
      `;
    }

    if (endP < totalPaginas) {
      if (endP < totalPaginas - 1) pHtml += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
      pHtml += `<li class="page-item"><a class="page-link" href="javascript:void(0)" onclick="window.cambiarPaginaRevision(${totalPaginas})">${totalPaginas}</a></li>`;
    }

    // Botón Siguiente
    pHtml += `
      <li class="page-item ${pagina >= totalPaginas ? 'disabled' : ''}">
        <a class="page-link" href="javascript:void(0)" onclick="window.cambiarPaginaRevision(${pagina + 1})">
          <i class='bx bx-chevron-right'></i>
        </a>
      </li>
    `;

    paginacion.innerHTML = pHtml;
  }

  // Cambio de página accesible globalmente
  window.cambiarPaginaRevision = function (nuevaPagina) {
    if (nuevaPagina < 1 || nuevaPagina > estadoRevision.totalPaginas || nuevaPagina === estadoRevision.pagina) return;
    estadoRevision.pagina = nuevaPagina;
    cargarDatos();
  };

  // ==========================================================
  // ACCIONES DEL SEMÁFORO
  // ==========================================================

  // 1. Confirmar Aprobación (Verde)
  window.confirmarAprobacion = function (tipo, id, titulo) {
    Swal.fire({
      title: '¿Aprobar y Autorizar Registro?',
      html: `
        <p class="text-muted mb-2">Está a punto de autorizar la siguiente pieza:</p>
        <div class="p-2 bg-light rounded text-dark fw-bold mb-3 border">
          ${escapeHtml(titulo)}
        </div>
        <p class="small text-success mb-0">
          <i class='bx bxs-check-circle'></i> Pasará a estatus <strong>Aprobado (Verde)</strong> y se reflejará inmediatamente en el catálogo oficial de acervo.
        </p>
      `,
      icon: 'question',
      showCancelButton: true,
      confirmButtonColor: '#198754',
      cancelButtonColor: '#6c757d',
      confirmButtonText: '<i class="bx bx-check"></i> Sí, Aprobar Pieza',
      cancelButtonText: 'Cancelar'
    }).then((result) => {
      if (result.isConfirmed) {
        ejecutarAprobacion(tipo, id);
      }
    });
  };

  function ejecutarAprobacion(tipo, id) {
    const formData = new FormData();
    formData.append('tipo', tipo);
    formData.append('id', id);
    if (window.Bee && window.Bee.csrf) formData.append('csrf', window.Bee.csrf);

    fetch('admin/autorizar_pieza', {
      method: 'POST',
      body: formData,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(res => res.json())
      .then(resp => {
        if (resp.status === 200) {
          Swal.fire({
            title: '¡Pieza Aprobada!',
            text: resp.msg,
            icon: 'success',
            confirmButtonColor: '#198754'
          });
          // Cerrar modal de detalle si estaba abierto
          const modalDetalleEl = document.getElementById('modalDetalleRevision');
          if (modalDetalleEl) {
            const modalDetalle = bootstrap.Modal.getInstance(modalDetalleEl);
            if (modalDetalle) modalDetalle.hide();
          }
          cargarDatos();
        } else {
          Swal.fire('Error', resp.msg || 'No se pudo autorizar la pieza', 'error');
        }
      })
      .catch(err => {
        console.error(err);
        Swal.fire('Error', 'Fallo de comunicación con el servidor', 'error');
      });
  }

  // Catálogo de campos revisables por tipo de acervo
  const CAMPOS_POR_TIPO = {
    general: [
      { campo: 'fotografia', etiqueta: 'Fotografía' },
      { campo: 'documento_respaldo', etiqueta: 'Documento PDF de Respaldo' },
      { campo: 'es_sicopa', etiqueta: 'Tipo de Control (Control Interno / SICOPA)' },
      { campo: 'codigo_interno', etiqueta: 'Código Interno' },
      { campo: 'no_inventario', etiqueta: 'No. de Inventario' },
      { campo: 'nombre_titulo_pieza', etiqueta: 'Nombre / Título de la Pieza' },
      { campo: 'autor', etiqueta: 'Autor' },
      { campo: 'anio', etiqueta: 'Año' },
      { campo: 'epoca', etiqueta: 'Época' },
      { campo: 'tipo', etiqueta: 'Tipo' },
      { campo: 'tecnica', etiqueta: 'Técnica' },
      { campo: 'material', etiqueta: 'Material' },
      { campo: 'origen', etiqueta: 'Origen' },
      { campo: 'cm', etiqueta: 'Medidas (Bidimensional / cm)' },
      { campo: 'medidas', etiqueta: 'Medidas (Tridimensional)' },
      { campo: 'lote', etiqueta: 'Lote' },
      { campo: 'peso', etiqueta: 'Peso' },
      { campo: 'ubicacion_fisica', etiqueta: 'Ubicación Física' },
      { campo: 'ubicacion_topografica', etiqueta: 'Ubicación Topográfica' },
      { campo: 'estado_conservacion', etiqueta: 'Estado de Conservación' },
      { campo: 'descripcion', etiqueta: 'Descripción' },
      { campo: 'observaciones', etiqueta: 'Observaciones' }
    ],
    arqueologico: [
      { campo: 'fotografia', etiqueta: 'Fotografía' },
      { campo: 'documento_respaldo', etiqueta: 'Documento PDF de Respaldo' },
      { campo: 'es_sicopa', etiqueta: 'Tipo de Control (Control Interno / SICOPA)' },
      { campo: 'codigo_interno', etiqueta: 'Código Interno' },
      { campo: 'no_inventario_scyt', etiqueta: 'No. de Inventario SCyT' },
      { campo: 'no_registro_inah', etiqueta: 'No. de Registro INAH' },
      { campo: 'otros', etiqueta: 'Otros Registros' },
      { campo: 'nombre_titulo_pieza', etiqueta: 'Nombre / Título de la Pieza' },
      { campo: 'numero_pieza_por_lote', etiqueta: 'No. de Pieza por Lote' },
      { campo: 'epoca', etiqueta: 'Época' },
      { campo: 'procedencia', etiqueta: 'Procedencia' },
      { campo: 'material', etiqueta: 'Material' },
      { campo: 'medidas', etiqueta: 'Medidas' },
      { campo: 'forma', etiqueta: 'Forma' },
      { campo: 'tecnica_manufactura', etiqueta: 'Técnica de Manufactura' },
      { campo: 'tecnica_decorativa', etiqueta: 'Técnica Decorativa' },
      { campo: 'obtencion', etiqueta: 'Obtención' },
      { campo: 'ubicacion_fisica', etiqueta: 'Ubicación Física' },
      { campo: 'ubicacion_topografica', etiqueta: 'Ubicación Topográfica' },
      { campo: 'estado_conservacion', etiqueta: 'Estado de Conservación' },
      { campo: 'descripcion', etiqueta: 'Descripción' },
      { campo: 'representacion', etiqueta: 'Representación' },
      { campo: 'observaciones', etiqueta: 'Observaciones' }
    ],
    numismatica: [
      { campo: 'fotografia', etiqueta: 'Fotografía' },
      { campo: 'documento_respaldo', etiqueta: 'Documento PDF de Respaldo' },
      { campo: 'es_sicopa', etiqueta: 'Tipo de Control (Control Interno / SICOPA)' },
      { campo: 'codigo_interno', etiqueta: 'Código Interno' },
      { campo: 'no_inventario', etiqueta: 'No. de Inventario' },
      { campo: 'denominacion', etiqueta: 'Denominación' },
      { campo: 'tipo_obra', etiqueta: 'Tipo de Obra' },
      { campo: 'ensayador', etiqueta: 'Ensayador' },
      { campo: 'fecha_epoca', etiqueta: 'Fecha / Época' },
      { campo: 'tecnica', etiqueta: 'Técnica' },
      { campo: 'material', etiqueta: 'Material' },
      { campo: 'cm', etiqueta: 'Medidas (Bidimensional / cm)' },
      { campo: 'medidas', etiqueta: 'Medidas (Tridimensional)' },
      { campo: 'ubicacion_fisica', etiqueta: 'Ubicación Física' },
      { campo: 'ubicacion_topografica', etiqueta: 'Ubicación Topográfica' },
      { campo: 'estado_conservacion', etiqueta: 'Estado de Conservación' },
      { campo: 'descripcion_cara_a', etiqueta: 'Descripción Anverso (Cara A)' },
      { campo: 'descripcion_cara_b', etiqueta: 'Descripción Reverso (Cara B)' },
      { campo: 'observaciones', etiqueta: 'Observaciones' }
    ]
  };

  let camposSeleccionadosModal = new Map();
  let camposMarcadosExpediente = new Map();
  let expedienteActualMeta = null;

  function renderizarSelectorCamposModal(tipo) {
    const grid = document.getElementById('cambios_campos_grid');
    if (!grid) return;
    const lista = CAMPOS_POR_TIPO[tipo] || CAMPOS_POR_TIPO.general;
    grid.innerHTML = lista.map(item => {
      const activo = camposSeleccionadosModal.has(item.campo);
      return `
        <button type="button"
                class="btn btn-sm btn-outline-secondary chip-campo-cambio ${activo ? 'activo' : ''}"
                data-campo="${escapeHtml(item.campo)}"
                data-etiqueta="${escapeHtml(item.etiqueta)}">
          <i class='bx ${activo ? 'bx-check-square' : 'bx-square'} me-1'></i>${escapeHtml(item.etiqueta)}
        </button>
      `;
    }).join('');

    grid.querySelectorAll('.chip-campo-cambio').forEach(btn => {
      btn.addEventListener('click', function () {
        const campo = this.getAttribute('data-campo');
        const etiqueta = this.getAttribute('data-etiqueta');
        if (camposSeleccionadosModal.has(campo)) {
          camposSeleccionadosModal.delete(campo);
        } else {
          camposSeleccionadosModal.set(campo, { campo, etiqueta, nota: '' });
        }
        renderizarSelectorCamposModal(tipo);
        renderizarListaNotasCamposModal();
      });
    });

    renderizarListaNotasCamposModal();
  }

  function renderizarListaNotasCamposModal() {
    const wrap = document.getElementById('cambios_campos_notas_wrap');
    const list = document.getElementById('cambios_campos_notas_list');
    const counter = document.getElementById('cambios_contador_campos');
    if (counter) {
      const n = camposSeleccionadosModal.size;
      counter.textContent = `${n} seleccionado${n === 1 ? '' : 's'}`;
    }
    if (!wrap || !list) return;

    if (camposSeleccionadosModal.size === 0) {
      wrap.classList.add('d-none');
      list.innerHTML = '';
      return;
    }

    wrap.classList.remove('d-none');
    let html = '';
    camposSeleccionadosModal.forEach((item, campo) => {
      html += `
        <div class="p-2 rounded border border-warning bg-warning bg-opacity-10">
          <div class="d-flex align-items-center justify-content-between mb-1">
            <span class="small fw-bold text-dark">
              <i class='bx bx-error-circle text-warning me-1'></i>${escapeHtml(item.etiqueta)}
            </span>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 btn-quitar-campo-cambio" data-campo="${escapeHtml(campo)}" title="Quitar campo">
              <i class='bx bx-x fs-5'></i>
            </button>
          </div>
          <input type="text"
                 class="form-control form-control-sm input-nota-campo-cambio"
                 data-campo="${escapeHtml(campo)}"
                 value="${escapeHtml(item.nota || '')}"
                 placeholder="Nota opcional para este campo (ej. corregir ortografía, completar dato)...">
        </div>
      `;
    });
    list.innerHTML = html;

    list.querySelectorAll('.input-nota-campo-cambio').forEach(inp => {
      inp.addEventListener('input', function () {
        const c = this.getAttribute('data-campo');
        if (camposSeleccionadosModal.has(c)) {
          camposSeleccionadosModal.get(c).nota = this.value;
        }
      });
    });

    list.querySelectorAll('.btn-quitar-campo-cambio').forEach(btn => {
      btn.addEventListener('click', function () {
        const c = this.getAttribute('data-campo');
        camposSeleccionadosModal.delete(c);
        const tipo = document.getElementById('cambios_pieza_tipo').value || 'general';
        renderizarSelectorCamposModal(tipo);
      });
    });
  }

  // 2. Abrir Modal de Solicitar Cambios (Amarillo)
  window.abrirModalCambios = function (tipo, id, codigo, titulo, usarMarcadosExpediente = false) {
    document.getElementById('cambios_pieza_id').value = id;
    document.getElementById('cambios_pieza_tipo').value = tipo;
    document.getElementById('cambios_pieza_info').innerHTML = `
      <strong>${escapeHtml(codigo || 'S/C')}</strong> — ${escapeHtml(titulo || 'Sin Título')}
    `;
    document.getElementById('cambios_observacion').value = '';

    camposSeleccionadosModal = new Map();
    if (usarMarcadosExpediente && camposMarcadosExpediente.size > 0) {
      camposMarcadosExpediente.forEach((v, k) => {
        camposSeleccionadosModal.set(k, { campo: v.campo, etiqueta: v.etiqueta, nota: v.nota || '' });
      });
    }
    renderizarSelectorCamposModal(tipo);

    const modal = new bootstrap.Modal(document.getElementById('modalSolicitarCambios'));
    modal.show();
  };

  // Envío del Formulario de Cambios (Amarillo)
  const formCambios = document.getElementById('formSolicitarCambios');
  if (formCambios) {
    formCambios.addEventListener('submit', function (e) {
      e.preventDefault();
      const id = document.getElementById('cambios_pieza_id').value;
      const tipo = document.getElementById('cambios_pieza_tipo').value;
      const observacion = document.getElementById('cambios_observacion').value.trim();
      const camposArr = Array.from(camposSeleccionadosModal.values()).map(item => ({
        campo: item.campo,
        etiqueta: item.etiqueta,
        nota: (item.nota || '').trim()
      }));

      if (!observacion && camposArr.length === 0) {
        toastr.warning('Seleccione al menos un campo a corregir o ingrese una observación general.');
        return;
      }

      const formData = new FormData();
      formData.append('id', id);
      formData.append('tipo', tipo);
      formData.append('observacion', observacion);
      formData.append('campos_cambios', JSON.stringify(camposArr));
      if (window.Bee && window.Bee.csrf) formData.append('csrf', window.Bee.csrf);

      const btnSubmit = document.getElementById('btn-confirmar-cambios');
      btnSubmit.disabled = true;
      btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm" role="status"></span> Enviando...`;

      fetch('admin/solicitar_cambios_pieza', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(res => res.json())
        .then(resp => {
          btnSubmit.disabled = false;
          btnSubmit.innerHTML = `<i class='bx bx-send'></i> Enviar a Corrección (Amarillo)`;

          if (resp.status === 200) {
            const modalEl = document.getElementById('modalSolicitarCambios');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            // Si el modal de detalle estaba abierto, cerrarlo también
            const modalDetalleEl = document.getElementById('modalDetalleRevision');
            if (modalDetalleEl) {
              const modalDetalle = bootstrap.Modal.getInstance(modalDetalleEl);
              if (modalDetalle) modalDetalle.hide();
            }

            Swal.fire({
              title: 'Cambios Solicitados (Amarillo)',
              text: resp.msg,
              icon: 'warning',
              confirmButtonColor: '#ffc107',
              confirmButtonText: 'Entendido'
            });
            cargarDatos();
          } else {
            Swal.fire('Error', resp.msg || 'No se pudo registrar la solicitud de cambios', 'error');
          }
        })
        .catch(err => {
          btnSubmit.disabled = false;
          btnSubmit.innerHTML = `<i class='bx bx-send'></i> Enviar a Corrección (Amarillo)`;
          console.error(err);
          Swal.fire('Error', 'Fallo de comunicación con el servidor', 'error');
        });
    });
  }

  // 3. Abrir Modal de Rechazo (Rojo)
  window.abrirModalRechazo = function (tipo, id, codigo, titulo) {
    document.getElementById('rechazar_pieza_id').value = id;
    document.getElementById('rechazar_pieza_tipo').value = tipo;
    document.getElementById('rechazar_pieza_info').innerHTML = `
      <strong>${escapeHtml(codigo || 'S/C')}</strong> — ${escapeHtml(titulo || 'Sin Título')}
    `;
    document.getElementById('rechazar_observacion').value = '';

    const modal = new bootstrap.Modal(document.getElementById('modalRechazarPieza'));
    modal.show();
  };

  // Envío del Formulario de Rechazo (Rojo)
  const formRechazar = document.getElementById('formRechazarPieza');
  if (formRechazar) {
    formRechazar.addEventListener('submit', function (e) {
      e.preventDefault();
      const id = document.getElementById('rechazar_pieza_id').value;
      const tipo = document.getElementById('rechazar_pieza_tipo').value;
      const observacion = document.getElementById('rechazar_observacion').value.trim();

      if (!observacion) {
        toastr.warning('Por favor ingrese el motivo del rechazo del registro.');
        return;
      }

      const formData = new FormData();
      formData.append('id', id);
      formData.append('tipo', tipo);
      formData.append('observacion', observacion);
      if (window.Bee && window.Bee.csrf) formData.append('csrf', window.Bee.csrf);

      const btnSubmit = document.getElementById('btn-confirmar-rechazo');
      btnSubmit.disabled = true;
      btnSubmit.innerHTML = `<span class="spinner-border spinner-border-sm" role="status"></span> Procesando...`;

      fetch('admin/rechazar_pieza', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(res => res.json())
        .then(resp => {
          btnSubmit.disabled = false;
          btnSubmit.innerHTML = `<i class='bx bx-x-circle'></i> Confirmar Rechazo (Rojo)`;

          if (resp.status === 200) {
            const modalEl = document.getElementById('modalRechazarPieza');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();

            // Cerrar modal de detalle si estaba abierto
            const modalDetalleEl = document.getElementById('modalDetalleRevision');
            if (modalDetalleEl) {
              const modalDetalle = bootstrap.Modal.getInstance(modalDetalleEl);
              if (modalDetalle) modalDetalle.hide();
            }

            Swal.fire({
              title: resp.restaurado ? 'Edición Rechazada y Restaurada' : 'Registro Rechazado (Rojo)',
              text: resp.msg,
              icon: resp.restaurado ? 'info' : 'error',
              confirmButtonColor: resp.restaurado ? '#4e73df' : '#dc3545',
              confirmButtonText: 'Entendido'
            });
            cargarDatos();
          } else {
            Swal.fire('Error', resp.msg || 'No se pudo rechazar el registro', 'error');
          }
        })
        .catch(err => {
          btnSubmit.disabled = false;
          btnSubmit.innerHTML = `<i class='bx bx-x-circle'></i> Confirmar Rechazo (Rojo)`;
          console.error(err);
          Swal.fire('Error', 'Fallo de comunicación con el servidor', 'error');
        });
    });
  }

  // 4. Modal de Expediente / Ver Detalle Completo para Revisión
  window.abrirModalDetalleRevision = function (tipo, id) {
    const bodyEl = document.getElementById('modalDetalleRevisionBody');
    const footerAcciones = document.getElementById('modalDetalleRevisionAcciones');
    const modalEl = document.getElementById('modalDetalleRevision');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();

    bodyEl.innerHTML = `
      <div class="text-center py-5">
        <div class="spinner-border text-primary" role="status"></div>
        <p class="mt-2 text-muted">Cargando expediente completo de la pieza...</p>
      </div>
    `;
    footerAcciones.innerHTML = '';

    fetch(`admin/get_pieza_detalle_revision?tipo=${encodeURIComponent(tipo)}&id=${encodeURIComponent(id)}`, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(res => res.json())
      .then(resp => {
        if (resp.status === 200) {
          const p = resp.data;
          renderizarCuerpoDetalleRevision(p, bodyEl, footerAcciones);
        } else {
          bodyEl.innerHTML = `
            <div class="alert alert-danger">
              <i class='bx bx-error'></i> ${resp.msg || 'No se pudo cargar la información de la pieza.'}
            </div>
          `;
        }
      })
      .catch(err => {
        console.error(err);
        bodyEl.innerHTML = `
          <div class="alert alert-danger">
            <i class='bx bx-wifi-off'></i> Error de conexión con el servidor.
          </div>
        `;
      });
  };

  function renderizarCuerpoDetalleRevision(p, bodyEl, footerAcciones) {
    const fotoUrl = p.fotografia_url ? p.fotografia_url : 'assets/images/preview.svg';
    const docPdfUrl = p.documento_respaldo_url ? p.documento_respaldo_url : (p.documento_respaldo ? `assets/uploads/${String(p.documento_respaldo).replace(/^\/+/, '')}` : '');
    const docPdfNombre = p.documento_respaldo ? String(p.documento_respaldo).split('/').pop() : 'documento_respaldo.pdf';
    const semaforoBadge = obtenerSemaforoBadge(p.estatus_revision);
    const titulo = p.nombre_titulo_pieza || p.denominacion || 'Sin Título';
    const piezaId = p.id_acervo_general || p.id_acervo_arq || p.id_acervo_numismatica;
    const puedeMarcarCampos = (p.estatus_revision !== 'aprobado');

    // Inicializar mapa de campos marcados en este expediente
    camposMarcadosExpediente = new Map();
    expedienteActualMeta = { tipo: p.tipo_acervo, id: piezaId, codigo: p.codigo_interno || '', titulo };
    if (Array.isArray(p.campos_cambios_lista)) {
      p.campos_cambios_lista.forEach(c => {
        if (c && c.campo) {
          camposMarcadosExpediente.set(c.campo, {
            campo: c.campo,
            etiqueta: c.etiqueta || c.campo,
            nota: c.nota || ''
          });
        }
      });
    }

    function renderCampoRevisable(campoKey, etiqueta, valorHtml, colClass = 'col-sm-6') {
      const marcado = camposMarcadosExpediente.has(campoKey);
      const notaVal = marcado ? (camposMarcadosExpediente.get(campoKey).nota || '') : '';
      if (!puedeMarcarCampos) {
        return `
          <div class="${colClass}">
            <span class="text-muted d-block">${escapeHtml(etiqueta)}:</span>
            ${valorHtml}
          </div>
        `;
      }
      return `
        <div class="${colClass}">
          <div class="campo-revisable-item ${marcado ? 'campo-marcado' : ''}"
               data-rev-campo="${escapeHtml(campoKey)}"
               data-rev-etiqueta="${escapeHtml(etiqueta)}"
               title="Clic para marcar o desmarcar este campo como cambio requerido">
            <div class="d-flex justify-content-between align-items-start gap-1">
              <span class="text-muted d-block">${escapeHtml(etiqueta)}:</span>
              <span class="badge ${marcado ? 'bg-warning text-dark' : 'bg-light text-muted border'} badge-estado-campo-rev" style="font-size: 0.68rem;">
                <i class='bx ${marcado ? 'bx-check' : 'bx-edit-alt'}'></i> ${marcado ? 'Marcado' : 'Marcar'}
              </span>
            </div>
            <div>${valorHtml}</div>
            <div class="mt-2 box-nota-campo-rev ${marcado ? '' : 'd-none'}" onclick="event.stopPropagation();">
              <input type="text"
                     class="form-control form-control-sm input-nota-expediente"
                     data-rev-campo="${escapeHtml(campoKey)}"
                     value="${escapeHtml(notaVal)}"
                     placeholder="Nota opcional para este campo...">
            </div>
          </div>
        </div>
      `;
    }

    let estadoAlert = '';
    if (p.estatus_revision === 'aprobado') {
      estadoAlert = `
        <div class="alert alert-success border-0 shadow-sm d-flex align-items-center mb-3">
          <i class='bx bxs-check-circle fa-2x me-3'></i>
          <div>
            <strong>Pieza Aprobada y Autorizada (Verde)</strong><br>
            <span class="small">Este registro cumple con todos los requisitos y se encuentra publicado en el catálogo oficial de la institución.</span>
            ${p.revisor_username ? `<div class="small text-muted mt-1">Autorizado por: <strong>${escapeHtml(p.revisor_username)}</strong> el ${escapeHtml(p.fecha_revision || '')}</div>` : ''}
          </div>
        </div>
      `;
    } else if (p.estatus_revision === 'cambios_solicitados') {
      const camposSolic = Array.isArray(p.campos_cambios_lista) ? p.campos_cambios_lista : [];
      const listaCamposHtml = camposSolic.length > 0
        ? `<div class="mt-2 d-flex flex-column gap-1">` + camposSolic.map(c => `
            <div class="p-2 bg-white rounded border border-warning small">
              <strong class="text-dark"><i class='bx bx-error-circle text-warning me-1'></i>${escapeHtml(c.etiqueta || c.campo)}</strong>
              ${c.nota ? `<div class="text-muted mt-1" style="white-space: pre-line;">${escapeHtml(c.nota)}</div>` : ''}
            </div>
          `).join('') + `</div>`
        : '';
      estadoAlert = `
        <div class="alert alert-warning border-0 shadow-sm d-flex align-items-start mb-3">
          <i class='bx bxs-error-circle fa-2x me-3 text-warning mt-1'></i>
          <div class="w-100">
            <strong>Cambios y Correcciones Solicitados (Amarillo)</strong><br>
            <span class="small">Se solicitaron correcciones al capturista antes de autorizar.</span>
            <div class="p-2 bg-white rounded mt-2 border text-dark small" style="white-space: pre-line;">
              ${escapeHtml(p.observacion_revision || 'Sin detalle de observaciones')}
            </div>
            ${listaCamposHtml}
            ${p.revisor_username ? `<div class="small text-muted mt-1">Revisor: <strong>${escapeHtml(p.revisor_username)}</strong> el ${escapeHtml(p.fecha_revision || '')}</div>` : ''}
          </div>
        </div>
      `;
    } else if (p.estatus_revision === 'rechazado') {
      estadoAlert = `
        <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center mb-3">
          <i class='bx bxs-x-circle fa-2x me-3 text-danger'></i>
          <div>
            <strong>Registro Rechazado (Rojo)</strong><br>
            <span class="small">El registro no fue admitido para el catálogo oficial.</span>
            <div class="p-2 bg-white rounded mt-2 border text-danger small">
              <strong>Motivo de rechazo:</strong> ${escapeHtml(p.observacion_revision || 'Sin motivo especificado')}
            </div>
            ${p.revisor_username ? `<div class="small text-muted mt-1">Rechazado por: <strong>${escapeHtml(p.revisor_username)}</strong> el ${escapeHtml(p.fecha_revision || '')}</div>` : ''}
          </div>
        </div>
      `;
    } else {
      const obsPendiente = (p.observacion_revision && String(p.observacion_revision).trim() !== '')
        ? String(p.observacion_revision).trim()
        : (p.ya_en_restauracion
          ? 'Pieza actualmente en restauración (edición enviada a revisión).'
          : (p.es_para_restauracion ? 'Solicitud de cambio de estado de conservación a "En Restauración".' : ''));
      estadoAlert = `
        <div class="alert alert-primary border-0 shadow-sm d-flex align-items-start mb-3">
          <i class='bx bxs-time-five fa-2x me-3 text-primary mt-1'></i>
          <div class="w-100">
            <strong>Registro en Espera de Dictamen (Pendiente)</strong><br>
            <span class="small">Revise minuciosamente los campos y cambios realizados para dictaminar si se aprueba, requiere cambios o se rechaza.</span>
            ${obsPendiente ? `
              <div class="p-2 bg-white rounded mt-2 border text-dark small" style="white-space: pre-line;">
                <strong><i class='bx bx-message-square-detail text-primary me-1'></i>${p.ya_en_restauracion ? 'Estado de restauración / edición:' : 'Observación automática / motivo:'}</strong>
                ${escapeHtml(obsPendiente)}
              </div>
            ` : ''}
          </div>
        </div>
      `;
    }

    // Bloque de solicitud de restauración vinculada (si aplica)
    let bloqueRestauracion = '';
    if (p.solicitud_restauracion_pendiente) {
      const sr = p.solicitud_restauracion_pendiente;
      bloqueRestauracion = `
        <div class="card border-warning shadow-sm mb-3">
          <div class="card-header bg-warning text-dark py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h6 class="m-0 font-weight-bold small">
              <i class='bx bx-wrench me-1'></i> Solicitud de Ingreso a Restauración
            </h6>
            <span class="badge bg-dark text-white">${escapeHtml(sr.folio || '')}</span>
          </div>
          <div class="card-body py-2 px-3 small">
            <div class="row g-2">
              <div class="col-md-4"><strong>Responsable / Taller:</strong> ${escapeHtml(sr.responsable_restauracion || 'Sin asignar')}</div>
              <div class="col-md-4"><strong>Fecha estimada fin:</strong> ${escapeHtml(sr.fecha_estimada_fin || 'Sin definir')}</div>
              <div class="col-md-4"><strong>Estado anterior:</strong> ${escapeHtml(sr.estado_anterior || 'No especificado')}</div>
              ${sr.motivo_ingreso ? `<div class="col-12"><strong>Motivo / Diagnóstico inicial:</strong> ${escapeHtml(sr.motivo_ingreso)}</div>` : ''}
              ${sr.documento_pdf_url ? `
                <div class="col-12 mt-1">
                  <a href="${escapeHtml(sr.documento_pdf_url)}" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm py-0 px-2">
                    <i class='bx bxs-file-pdf me-1'></i> Ver PDF de dictamen / solicitud de restauración
                  </a>
                </div>
              ` : ''}
            </div>
          </div>
        </div>
      `;
    }

    // Bloque comparativo de cambios realizados en la pieza (para cualquier edición)
    let bloqueCambios = '';
    const cambios = Array.isArray(p.cambios_realizados) ? p.cambios_realizados : [];
    if (p.es_edicion) {
      if (cambios.length > 0) {
        let filasCambios = '';
        cambios.forEach(c => {
          filasCambios += `
            <tr>
              <td class="fw-semibold text-dark small" style="width: 26%;">${escapeHtml(c.etiqueta || c.campo)}</td>
              <td class="small" style="width: 37%; background-color: #fff5f5;">
                <span class="text-danger" style="white-space: pre-line;">${escapeHtml(c.antes)}</span>
              </td>
              <td class="small" style="width: 37%; background-color: #f0fff4;">
                <span class="text-success fw-semibold" style="white-space: pre-line;">${escapeHtml(c.despues)}</span>
              </td>
            </tr>
          `;
        });
        bloqueCambios = `
          <div class="card border-info shadow-sm mb-3">
            <div class="card-header bg-light py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
              <h6 class="m-0 font-weight-bold text-info small">
                <i class='bx bx-git-compare me-1'></i> Cambios Realizados en la Pieza
              </h6>
              <span class="badge bg-info text-white">${cambios.length} campo${cambios.length === 1 ? '' : 's'} modificado${cambios.length === 1 ? '' : 's'}</span>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                  <thead class="table-light small text-uppercase text-secondary">
                    <tr>
                      <th>Campo</th>
                      <th><i class='bx bx-minus-circle text-danger me-1'></i>Valor Anterior</th>
                      <th><i class='bx bx-plus-circle text-success me-1'></i>Valor Nuevo</th>
                    </tr>
                  </thead>
                  <tbody>
                    ${filasCambios}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        `;
      } else {
        bloqueCambios = `
          <div class="alert alert-light border small py-2 px-3 mb-3 text-muted">
            <i class='bx bx-git-compare me-1'></i>
            <strong>Edición de pieza existente:</strong> No se detectaron diferencias en los campos respecto a la versión previamente aprobada.
          </div>
        `;
      }
    } else if (p.estatus_revision !== 'aprobado') {
      bloqueCambios = `
        <div class="alert alert-light border small py-2 px-3 mb-3 text-muted">
          <i class='bx bx-plus-circle text-primary me-1'></i>
          <strong>Registro nuevo:</strong> Primera captura de esta pieza en el sistema (sin versión previa aprobada para comparar).
        </div>
      `;
    }

    const campoTituloKey = (p.tipo_acervo === 'numismatica') ? 'denominacion' : 'nombre_titulo_pieza';
    const campoTituloLabel = (p.tipo_acervo === 'numismatica') ? 'Denominación' : 'Nombre / Título de la Pieza';
    const campoInvKey = (p.tipo_acervo === 'arqueologico') ? 'no_inventario_scyt' : 'no_inventario';
    const campoInvLabel = (p.tipo_acervo === 'arqueologico') ? 'No. de Inventario SCyT' : 'No. de Inventario';
    const campoEpocaKey = (p.tipo_acervo === 'numismatica') ? 'fecha_epoca' : 'epoca';
    const campoTecnicaKey = (p.tipo_acervo === 'arqueologico') ? 'tecnica_manufactura' : 'tecnica';

    const fotoMarcada = camposMarcadosExpediente.has('fotografia');
    const fotoNota = fotoMarcada ? (camposMarcadosExpediente.get('fotografia').nota || '') : '';
    const pdfMarcado = camposMarcadosExpediente.has('documento_respaldo');
    const pdfNota = pdfMarcado ? (camposMarcadosExpediente.get('documento_respaldo').nota || '') : '';

    const barraTipMarcado = puedeMarcarCampos ? `
      <div class="alert alert-light border border-warning py-2 px-3 mb-3 small d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span>
          <i class='bx bx-pointer text-warning me-1'></i>
          <strong>Marcar campos para corrección:</strong> Haz clic sobre cualquier campo de la ficha (incluida la fotografía o el PDF) para señalarlo y añadirle una nota antes de pulsar <strong>Solicitar Cambios</strong>.
        </span>
        <span class="badge bg-warning text-dark" id="exp-contador-campos-marcados">${camposMarcadosExpediente.size} campo${camposMarcadosExpediente.size === 1 ? '' : 's'} marcado${camposMarcadosExpediente.size === 1 ? '' : 's'}</span>
      </div>
    ` : '';

    bodyEl.innerHTML = `
      ${estadoAlert}
      ${bloqueRestauracion}
      ${bloqueCambios}
      ${barraTipMarcado}

      <div class="row g-4">
        <!-- Columna Izquierda: Fotografía e Identificación -->
        <div class="col-12 col-md-4 text-center">
          <div class="card shadow-sm border ${puedeMarcarCampos ? 'campo-revisable-item p-0 ' + (fotoMarcada ? 'campo-marcado' : '') : ''}"
               ${puedeMarcarCampos ? `data-rev-campo="fotografia" data-rev-etiqueta="Fotografía"` : ''}>
            <div class="card-body p-2">
              ${puedeMarcarCampos ? `
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="small text-muted fw-bold">Fotografía</span>
                  <span class="badge ${fotoMarcada ? 'bg-warning text-dark' : 'bg-light text-muted border'} badge-estado-campo-rev" style="font-size: 0.68rem;">
                    <i class='bx ${fotoMarcada ? 'bx-check' : 'bx-edit-alt'}'></i> ${fotoMarcada ? 'Marcado' : 'Marcar'}
                  </span>
                </div>
              ` : ''}
              <a href="${fotoUrl}" target="_blank" title="Ver imagen original en grande" onclick="event.stopPropagation();">
                <img src="${fotoUrl}" class="img-fluid rounded" alt="Fotografía de la pieza" style="max-height: 300px; object-fit: contain;">
              </a>
              <div class="mt-2 text-muted small">
                <i class='bx bx-zoom-in'></i> Clic en la foto para ampliar
              </div>
              ${puedeMarcarCampos ? `
                <div class="mt-2 box-nota-campo-rev text-start ${fotoMarcada ? '' : 'd-none'}" onclick="event.stopPropagation();">
                  <input type="text" class="form-control form-control-sm input-nota-expediente" data-rev-campo="fotografia" value="${escapeHtml(fotoNota)}" placeholder="Nota opcional sobre la fotografía...">
                </div>
              ` : ''}
            </div>
          </div>

          <div class="card shadow-sm border mt-3 text-start">
            <div class="card-header bg-light py-2">
              <h6 class="m-0 font-weight-bold text-dark small">
                <i class='bx bx-info-circle'></i> Metadatos de Captura
              </h6>
            </div>
            <div class="card-body p-2 small">
              <div class="mb-1"><strong>Colección:</strong> ${escapeHtml(p.tipo_acervo_label)}</div>
              <div class="mb-1"><strong>Tipo de Control:</strong> ${obtenerBadgeTipoControl(p.es_sicopa)}</div>
              <div class="mb-1"><strong>Capturado por:</strong> ${escapeHtml(p.creador_username || 'No registrado')}</div>
              <div class="mb-1"><strong>Fecha de registro:</strong> ${escapeHtml(p.created_at || 'S/F')}</div>
              <div class="mb-1"><strong>Semáforo:</strong> ${semaforoBadge}</div>
            </div>
          </div>

          <div class="card shadow-sm border mt-3 text-start ${puedeMarcarCampos ? 'campo-revisable-item p-0 ' + (pdfMarcado ? 'campo-marcado' : '') : ''}"
               ${puedeMarcarCampos ? `data-rev-campo="documento_respaldo" data-rev-etiqueta="Documento PDF de Respaldo"` : ''}>
            <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
              <h6 class="m-0 font-weight-bold text-dark small">
                <i class='bx bxs-file-pdf text-danger'></i> Documentación de Respaldo (PDF)
              </h6>
              ${puedeMarcarCampos ? `
                <span class="badge ${pdfMarcado ? 'bg-warning text-dark' : 'bg-light text-muted border'} badge-estado-campo-rev" style="font-size: 0.68rem;">
                  <i class='bx ${pdfMarcado ? 'bx-check' : 'bx-edit-alt'}'></i> ${pdfMarcado ? 'Marcado' : 'Marcar'}
                </span>
              ` : ''}
            </div>
            <div class="card-body p-2 small">
              ${docPdfUrl ? `
                <div class="d-flex align-items-center mb-2 text-truncate">
                  <i class='bx bxs-file-pdf text-danger fs-4 me-2 flex-shrink-0'></i>
                  <span class="font-monospace text-dark text-truncate" title="${escapeHtml(docPdfNombre)}">${escapeHtml(docPdfNombre)}</span>
                </div>
                <div class="d-flex flex-wrap gap-2" onclick="event.stopPropagation();">
                  <a href="${escapeHtml(docPdfUrl)}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger fw-semibold flex-grow-1">
                    <i class='bx bx-show me-1'></i>Ver PDF
                  </a>
                  <a href="${escapeHtml(docPdfUrl)}" download="${escapeHtml(docPdfNombre)}" class="btn btn-sm btn-danger fw-semibold flex-grow-1">
                    <i class='bx bx-download me-1'></i>Descargar
                  </a>
                </div>
                <button type="button" class="btn btn-sm btn-light border w-100 mt-2 fw-semibold" id="btn-toggle-preview-pdf-revision" onclick="event.stopPropagation();">
                  <i class='bx bx-window-open me-1'></i>Previsualizar aquí
                </button>
              ` : `
                <span class="text-muted fst-italic">Sin documento de respaldo PDF adjunto.</span>
              `}
              ${puedeMarcarCampos ? `
                <div class="mt-2 box-nota-campo-rev ${pdfMarcado ? '' : 'd-none'}" onclick="event.stopPropagation();">
                  <input type="text" class="form-control form-control-sm input-nota-expediente" data-rev-campo="documento_respaldo" value="${escapeHtml(pdfNota)}" placeholder="Nota opcional sobre el PDF...">
                </div>
              ` : ''}
            </div>
          </div>
        </div>

        <!-- Columna Derecha: Atributos y Descripciones -->
        <div class="col-12 col-md-8">
          <div class="card shadow-sm border mb-3">
            <div class="card-header bg-light py-2">
              <h6 class="m-0 font-weight-bold text-primary">
                <i class='bx bx-detail'></i> Ficha Técnica y Características
              </h6>
            </div>
            <div class="card-body p-3">
              <div class="row g-2 small">
                ${renderCampoRevisable('es_sicopa', 'Tipo de Control', obtenerBadgeTipoControl(p.es_sicopa), 'col-sm-4')}
                ${renderCampoRevisable('codigo_interno', 'Código Interno', `<span class="fw-bold font-monospace">${escapeHtml(p.codigo_interno || '-')}</span>`, 'col-sm-4')}
                ${renderCampoRevisable(campoInvKey, campoInvLabel, `<span class="fw-bold">${escapeHtml(p.no_inventario || p.no_inventario_scyt || '-')}</span>`, 'col-sm-4')}
                ${renderCampoRevisable(campoTituloKey, campoTituloLabel, `<span class="fw-bold fs-6 text-dark">${escapeHtml(titulo)}</span>`, 'col-sm-12')}

                ${p.tipo_acervo === 'general' ? renderCampoRevisable('autor', 'Autor', `<span class="fw-bold">${escapeHtml(p.autor || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'general' ? renderCampoRevisable('anio', 'Año', `<span>${escapeHtml(p.anio || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'numismatica' ? renderCampoRevisable('tipo_obra', 'Tipo de Obra', `<span>${escapeHtml(p.tipo_obra || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'numismatica' ? renderCampoRevisable('ensayador', 'Ensayador', `<span>${escapeHtml(p.ensayador || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('no_registro_inah', 'No. de Registro INAH', `<span>${escapeHtml(p.no_registro_inah || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('otros', 'Otros Registros', `<span>${escapeHtml(p.otros || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('numero_pieza_por_lote', 'No. de Pieza por Lote', `<span>${escapeHtml(p.numero_pieza_por_lote || '-')}</span>`, 'col-sm-6') : ''}

                ${renderCampoRevisable(campoEpocaKey, 'Época / Periodo', `<span>${escapeHtml(p.epoca || p.fecha_epoca || '-')}</span>`, 'col-sm-6')}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('procedencia', 'Procedencia', `<span>${escapeHtml(p.procedencia || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'general' ? renderCampoRevisable('origen', 'Origen', `<span>${escapeHtml(p.origen || '-')}</span>`, 'col-sm-6') : ''}
                ${renderCampoRevisable('material', 'Material', `<span>${escapeHtml(p.material || '-')}</span>`, 'col-sm-6')}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('forma', 'Forma', `<span>${escapeHtml(p.forma || '-')}</span>`, 'col-sm-6') : ''}
                ${renderCampoRevisable(campoTecnicaKey, p.tipo_acervo === 'arqueologico' ? 'Técnica de Manufactura' : 'Técnica', `<span>${escapeHtml(p.tecnica || p.tecnica_manufactura || '-')}</span>`, 'col-sm-6')}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('tecnica_decorativa', 'Técnica Decorativa', `<span>${escapeHtml(p.tecnica_decorativa || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('obtencion', 'Obtención', `<span>${escapeHtml(p.obtencion || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'general' ? renderCampoRevisable('tipo', 'Tipo', `<span>${escapeHtml(p.tipo || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'general' ? renderCampoRevisable('lote', 'Lote', `<span>${escapeHtml(p.lote || '-')}</span>`, 'col-sm-6') : ''}
                ${p.tipo_acervo === 'general' ? renderCampoRevisable('peso', 'Peso', `<span>${escapeHtml(p.peso || '-')}</span>`, 'col-sm-6') : ''}

                ${p.cm ? renderCampoRevisable('cm', 'Centímetros (Bidimensional)', `<span class="fw-bold text-dark">${escapeHtml(p.cm)}</span>`, 'col-sm-6') : ''}
                ${p.medidas ? renderCampoRevisable('medidas', 'Medidas (Tridimensional)', `<span class="fw-bold text-dark">${escapeHtml(p.medidas)}</span>`, 'col-sm-6') : ''}
                ${!p.cm && !p.medidas ? renderCampoRevisable('medidas', 'Medidas / Dimensiones', `<span class="fw-bold text-dark">${escapeHtml(p.dimensiones || '-')}</span>`, 'col-sm-6') : ''}

                ${renderCampoRevisable('ubicacion_topografica', 'Ubicación Topográfica', `<span><i class='bx bx-map text-primary'></i> ${escapeHtml(p.ubicacion_topografica || '-')}</span>`, 'col-sm-6')}
                ${renderCampoRevisable('ubicacion_fisica', 'Ubicación Física', `<span><i class='bx bx-map-pin text-danger'></i> ${escapeHtml(p.ubicacion_fisica || '-')}</span>`, 'col-sm-6')}
                ${renderCampoRevisable('estado_conservacion', 'Estado de Conservación', `<span class="badge bg-light text-dark border">${escapeHtml(p.estado_conservacion || '-')}</span>`, 'col-sm-6')}
              </div>
            </div>
          </div>

          <!-- Bloques de Texto / Descripciones -->
          <div class="card shadow-sm border">
            <div class="card-header bg-light py-2">
              <h6 class="m-0 font-weight-bold text-dark small">
                <i class='bx bx-align-left'></i> Descripciones y Observaciones de Captura
              </h6>
            </div>
            <div class="card-body p-3 small">
              <div class="row g-2">
                ${p.tipo_acervo !== 'numismatica' ? renderCampoRevisable('descripcion', 'Descripción de la Pieza', `<p class="mb-0 text-dark" style="white-space: pre-wrap;">${escapeHtml(p.descripcion || '-')}</p>`, 'col-12') : ''}
                ${p.tipo_acervo === 'arqueologico' ? renderCampoRevisable('representacion', 'Representación', `<p class="mb-0 text-dark" style="white-space: pre-wrap;">${escapeHtml(p.representacion || '-')}</p>`, 'col-12') : ''}
                ${p.tipo_acervo === 'numismatica' ? renderCampoRevisable('descripcion_cara_a', 'Descripción Anverso (Cara A)', `<p class="mb-0 text-dark" style="white-space: pre-wrap;">${escapeHtml(p.descripcion_cara_a || '-')}</p>`, 'col-12') : ''}
                ${p.tipo_acervo === 'numismatica' ? renderCampoRevisable('descripcion_cara_b', 'Descripción Reverso (Cara B)', `<p class="mb-0 text-dark" style="white-space: pre-wrap;">${escapeHtml(p.descripcion_cara_b || '-')}</p>`, 'col-12') : ''}
                ${renderCampoRevisable('observaciones', 'Observaciones de Registro', `<p class="mb-0 text-dark" style="white-space: pre-wrap;">${escapeHtml(p.observaciones || '-')}</p>`, 'col-12')}
              </div>
            </div>
          </div>

          ${docPdfUrl ? `
          <div class="card shadow-sm border mt-3 d-none" id="contenedor-preview-pdf-revision">
            <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
              <h6 class="m-0 font-weight-bold text-danger small">
                <i class='bx bxs-file-pdf'></i> Vista Previa — ${escapeHtml(docPdfNombre)}
              </h6>
              <button type="button" class="btn-close btn-sm" aria-label="Ocultar vista previa" id="btn-cerrar-preview-pdf-revision"></button>
            </div>
            <div class="card-body p-0">
              <iframe id="iframe-preview-pdf-revision" src="" style="width: 100%; height: 480px; border: 0;" title="Vista previa documento de respaldo PDF"></iframe>
            </div>
          </div>` : ''}
        </div>
      </div>
    `;

    // Toggle vista previa embebida del PDF de respaldo dentro del expediente de revisión
    if (docPdfUrl) {
      const btnTogglePdf = document.getElementById('btn-toggle-preview-pdf-revision');
      const btnCerrarPdf = document.getElementById('btn-cerrar-preview-pdf-revision');
      const boxPdf = document.getElementById('contenedor-preview-pdf-revision');
      const iframePdf = document.getElementById('iframe-preview-pdf-revision');

      if (btnTogglePdf && boxPdf && iframePdf) {
        btnTogglePdf.addEventListener('click', function () {
          const estaOculto = boxPdf.classList.contains('d-none');
          if (estaOculto) {
            if (!iframePdf.getAttribute('src')) {
              iframePdf.setAttribute('src', docPdfUrl);
            }
            boxPdf.classList.remove('d-none');
            btnTogglePdf.innerHTML = "<i class='bx bx-hide me-1'></i>Ocultar vista previa";
            boxPdf.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          } else {
            boxPdf.classList.add('d-none');
            btnTogglePdf.innerHTML = "<i class='bx bx-window-open me-1'></i>Previsualizar aquí";
          }
        });
      }
      if (btnCerrarPdf && boxPdf && btnTogglePdf) {
        btnCerrarPdf.addEventListener('click', function () {
          boxPdf.classList.add('d-none');
          btnTogglePdf.innerHTML = "<i class='bx bx-window-open me-1'></i>Previsualizar aquí";
        });
      }
    }

    // Eventos interactivos de marcado de campos dentro de Ver Expediente
    function actualizarContadorExpediente() {
      const n = camposMarcadosExpediente.size;
      const badgeExp = document.getElementById('exp-contador-campos-marcados');
      if (badgeExp) {
        badgeExp.textContent = `${n} campo${n === 1 ? '' : 's'} marcado${n === 1 ? '' : 's'}`;
      }
      const btnFooterCambios = document.getElementById('btn-footer-solicitar-cambios');
      if (btnFooterCambios) {
        btnFooterCambios.innerHTML = n > 0
          ? `<i class='bx bx-edit-alt me-1 fs-6'></i> Solicitar Cambios (${n})`
          : `<i class='bx bx-edit-alt me-1 fs-6'></i> Solicitar Cambios (Amarillo)`;
      }
    }

    if (puedeMarcarCampos) {
      bodyEl.querySelectorAll('.campo-revisable-item').forEach(el => {
        el.addEventListener('click', function () {
          const campoKey = this.getAttribute('data-rev-campo');
          const etiqueta = this.getAttribute('data-rev-etiqueta') || campoKey;
          const badge = this.querySelector('.badge-estado-campo-rev');
          const boxNota = this.querySelector('.box-nota-campo-rev');
          const inpNota = this.querySelector('.input-nota-expediente');

          if (camposMarcadosExpediente.has(campoKey)) {
            camposMarcadosExpediente.delete(campoKey);
            this.classList.remove('campo-marcado');
            if (badge) {
              badge.className = 'badge bg-light text-muted border badge-estado-campo-rev';
              badge.innerHTML = `<i class='bx bx-edit-alt'></i> Marcar`;
            }
            if (boxNota) boxNota.classList.add('d-none');
          } else {
            camposMarcadosExpediente.set(campoKey, {
              campo: campoKey,
              etiqueta: etiqueta,
              nota: inpNota ? inpNota.value : ''
            });
            this.classList.add('campo-marcado');
            if (badge) {
              badge.className = 'badge bg-warning text-dark badge-estado-campo-rev';
              badge.innerHTML = `<i class='bx bx-check'></i> Marcado`;
            }
            if (boxNota) boxNota.classList.remove('d-none');
            if (inpNota) setTimeout(() => inpNota.focus(), 30);
          }
          actualizarContadorExpediente();
        });
      });

      bodyEl.querySelectorAll('.input-nota-expediente').forEach(inp => {
        inp.addEventListener('input', function () {
          const campoKey = this.getAttribute('data-rev-campo');
          if (camposMarcadosExpediente.has(campoKey)) {
            camposMarcadosExpediente.get(campoKey).nota = this.value;
          }
        });
      });
    }

    // Botones de acción en el footer del modal
    const nMarcados = camposMarcadosExpediente.size;
    footerAcciones.innerHTML = `
      <div class="d-inline-flex align-items-center gap-2 flex-wrap" role="group">
        ${p.estatus_revision !== 'rechazado' ? `
          <button type="button" class="btn btn-danger btn-sm px-3 shadow-sm d-inline-flex align-items-center" onclick="window.abrirModalRechazo('${p.tipo_acervo}', ${piezaId}, '${escapeJs(p.codigo_interno)}', '${escapeJs(titulo)}')">
            <i class='bx bx-x-circle me-1 fs-6'></i> Rechazar (Rojo)
          </button>
        ` : ''}
        ${p.estatus_revision !== 'aprobado' ? `
          <button type="button" id="btn-footer-solicitar-cambios" class="btn btn-warning btn-sm text-dark font-weight-bold px-3 shadow-sm d-inline-flex align-items-center" onclick="window.abrirModalCambios('${p.tipo_acervo}', ${piezaId}, '${escapeJs(p.codigo_interno)}', '${escapeJs(titulo)}', true)">
            <i class='bx bx-edit-alt me-1 fs-6'></i> ${nMarcados > 0 ? `Solicitar Cambios (${nMarcados})` : 'Solicitar Cambios (Amarillo)'}
          </button>
        ` : ''}
        ${p.estatus_revision !== 'aprobado' ? `
          <button type="button" class="btn btn-success btn-sm font-weight-bold px-3 shadow-sm d-inline-flex align-items-center" onclick="window.confirmarAprobacion('${p.tipo_acervo}', ${piezaId}, '${escapeJs(titulo)}')">
            <i class='bx bx-check-double me-1 fs-6'></i> Aprobar y Publicar (Verde)
          </button>
        ` : ''}
      </div>
    `;
  }

  // Utilidades para sanitización
  function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function escapeJs(text) {
    if (text === null || text === undefined) return '';
    return String(text).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
  }

});
