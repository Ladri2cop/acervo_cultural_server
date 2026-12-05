$(function () {
  const canGestionar = $('#rest_can_gestionar').val() === '1';
  const canRegistrar = $('#rest_can_registrar').val() === '1';
  const canNotas     = $('#rest_can_notas').val() === '1';
  const canFinalizar = $('#rest_can_finalizar').val() === '1';
  const canCancelar  = $('#rest_can_cancelar').val() === '1';

  let currentPage = 1;
  let perPage = parseInt($('#filtro-rest-per-page').val(), 10) || 10;
  let totalPagesActual = 1;
  let searchTimer = null;
  let pieceSearchTimer = null;
  let detalleActual = null;

  const modalNuevaEl = document.getElementById('modalNuevaRestauracion');
  const modalHistorialEl = document.getElementById('modalHistorialRestauracion');
  const modalFinalizarEl = document.getElementById('modalFinalizarRestauracion');

  const modalNueva = modalNuevaEl ? new bootstrap.Modal(modalNuevaEl) : null;
  const modalHistorial = modalHistorialEl ? new bootstrap.Modal(modalHistorialEl) : null;
  const modalFinalizar = modalFinalizarEl ? new bootstrap.Modal(modalFinalizarEl) : null;

  function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function formatFecha(fechaStr, soloFecha = false) {
    if (!fechaStr) return '—';
    const d = new Date(String(fechaStr).replace(' ', 'T'));
    if (isNaN(d.getTime())) return escapeHtml(fechaStr);
    const pad = (n) => String(n).padStart(2, '0');
    const base = `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
    if (soloFecha) return base;
    return `${base} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
  }

  function badgeEstatus(estatus) {
    if (estatus === 'pendiente_revision') {
      return '<span class="badge bg-info text-white"><i class="bx bx-time-five me-1"></i>Pendiente de Revisión</span>';
    }
    if (estatus === 'en_restauracion') {
      return '<span class="badge bg-warning text-dark"><i class="bx bx-wrench me-1"></i>En Restauración</span>';
    }
    if (estatus === 'finalizada') {
      return '<span class="badge bg-success"><i class="bx bx-check-circle me-1"></i>Finalizada</span>';
    }
    if (estatus === 'cancelada') {
      return '<span class="badge bg-secondary"><i class="bx bx-x-circle me-1"></i>Cancelada</span>';
    }
    return `<span class="badge bg-light text-dark">${escapeHtml(estatus)}</span>`;
  }

  function badgeTipoNota(tipo) {
    const mapa = {
      diagnostico: { label: 'Diagnóstico', cls: 'bg-warning text-dark', dot: '#f6c23e' },
      avance: { label: 'Avance', cls: 'bg-primary text-white', dot: '#4e73df' },
      intervencion: { label: 'Intervención', cls: 'bg-info text-white', dot: '#36b9cc' },
      cierre: { label: 'Cierre', cls: 'bg-success text-white', dot: '#1cc88a' },
      observacion: { label: 'Observación', cls: 'bg-secondary text-white', dot: '#858796' }
    };
    return mapa[tipo] || mapa.observacion;
  }

  function badgeAcervo(tipo, label) {
    const cls = tipo === 'arqueologico'
      ? 'bg-info text-dark'
      : (tipo === 'numismatica' ? 'bg-dark text-white' : 'bg-primary text-white');
    return `<span class="badge ${cls}">${escapeHtml(label || tipo)}</span>`;
  }

  function notificar(tipo, mensaje) {
    if (typeof toastr !== 'undefined' && toastr[tipo]) {
      toastr[tipo](mensaje);
    } else if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: tipo === 'error' ? 'error' : (tipo === 'warning' ? 'warning' : 'success'),
        title: tipo === 'error' ? 'Error' : 'Aviso',
        text: mensaje
      });
    } else {
      alert(mensaje);
    }
  }

  function validarArchivoPdf(inputSelector) {
    const input = $(inputSelector)[0];
    if (!input || !input.files || !input.files.length) {
      return { valido: true, file: null };
    }
    const file = input.files[0];
    const ext = (file.name || '').split('.').pop().toLowerCase();
    if (ext !== 'pdf' || (file.type && file.type !== 'application/pdf' && file.type !== 'application/x-pdf')) {
      notificar('warning', 'Solo se permiten archivos en formato PDF (.pdf).');
      $(inputSelector).val('');
      return { valido: false, file: null };
    }
    const maxBytes = 20 * 1024 * 1024;
    if (file.size > maxBytes) {
      notificar('warning', 'El documento PDF excede el tamaño máximo permitido de 20 MB.');
      $(inputSelector).val('');
      return { valido: false, file: null };
    }
    return { valido: true, file };
  }

  function cargarHistorial(page = 1) {
    currentPage = page;
    const tbody = $('#tbody-restauracion');
    tbody.html(`
      <tr>
        <td colspan="8" class="text-center py-4 text-muted">
          <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
          Cargando historial de restauración...
        </td>
      </tr>
    `);

    const params = {
      tipo_acervo: $('#filtro-rest-acervo').val(),
      estatus: $('#filtro-rest-estatus').val(),
      search: $('#filtro-rest-search').val().trim(),
      page: currentPage,
      per_page: perPage
    };

    $.ajax({
      url: 'admin/get_restauracion_data',
      type: 'GET',
      data: params,
      dataType: 'json',
      success: function (res) {
        if (!res || res.status !== 200) {
          tbody.html(`<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(res && res.msg ? res.msg : 'Error al cargar datos')}</td></tr>`);
          return;
        }

        const kpis = res.kpis || {};
        $('#kpi-rest-activas').text(kpis.en_restauracion ?? 0);
        const pend = parseInt(kpis.pendientes_revision ?? 0, 10) || 0;
        $('#kpi-rest-pendientes').text(pend);
        $('#kpi-rest-pendientes-wrap').toggleClass('d-none', pend <= 0);
        $('#kpi-rest-finalizadas').text(kpis.finalizadas ?? 0);
        $('#kpi-rest-total').text(kpis.total ?? 0);
        $('#kpi-rest-notas').text(kpis.total_notas ?? 0);

        renderTabla(res.data || []);
        renderPaginacion(res.total || 0, res.page || 1, res.per_page || perPage, res.total_pages || 1);
      },
      error: function () {
        tbody.html('<tr><td colspan="8" class="text-center text-danger py-4">No se pudo conectar con el servidor.</td></tr>');
      }
    });
  }

  function renderTabla(rows) {
    const tbody = $('#tbody-restauracion');
    if (!rows.length) {
      tbody.html(`
        <tr>
          <td colspan="8" class="text-center py-5 text-muted">
            <i class='bx bx-wrench d-block mb-2' style="font-size: 2.2rem; opacity: 0.45;"></i>
            No se encontraron piezas en el historial de restauración con los filtros actuales.
          </td>
        </tr>
      `);
      return;
    }

    let html = '';
    rows.forEach((r) => {
      const thumbHtml = r.fotografia_url
        ? `<img src="${escapeHtml(r.fotografia_url)}" class="rest-piece-thumb me-2" alt="Pieza">`
        : `<span class="rest-piece-placeholder me-2"><i class='bx bx-image'></i></span>`;

      const estadoAnt = escapeHtml(r.estado_anterior || 'No especificado');
      const estadoAct = r.estatus === 'pendiente_revision'
        ? '<span class="badge bg-info text-white">Pendiente de autorización</span>'
        : (r.estatus === 'en_restauracion'
          ? '<span class="badge bg-warning text-dark">En Restauración</span>'
          : `<span class="badge bg-light text-dark border">${escapeHtml(r.estado_posterior || r.estado_actual_pieza || '—')}</span>`);

      const ultimaNotaPreview = r.ultima_nota
        ? `<div class="small text-muted mt-1" style="white-space: pre-line; word-break: break-word;"><i class='bx bx-comment-detail me-1'></i>${escapeHtml(r.ultima_nota)}</div>`
        : '';

      const diasLabel = r.estatus === 'pendiente_revision'
        ? '<div class="small text-info font-weight-bold">En Revisión de Acervo</div>'
        : (r.estatus === 'en_restauracion'
          ? `<div class="small text-warning font-weight-bold">${r.dias_en_restauracion} día(s) activa</div>`
          : `<div class="small text-muted">Duración: ${r.dias_en_restauracion} día(s)</div>`);

      const fechasHtml = `
        <div class="small"><strong>Ingreso:</strong> ${formatFecha(r.fecha_ingreso, true)}</div>
        ${r.fecha_estimada_fin ? `<div class="small text-muted"><strong>Est.:</strong> ${formatFecha(r.fecha_estimada_fin, true)}</div>` : ''}
        ${r.fecha_finalizacion ? `<div class="small text-success"><strong>Cierre:</strong> ${formatFecha(r.fecha_finalizacion, true)}</div>` : ''}
        ${diasLabel}
      `;

      let accionesHtml = '';
      if (r.estatus === 'pendiente_revision') {
        accionesHtml = `
          <button type="button" class="btn btn-outline-info btn-sm btn-ver-historial" data-id="${r.id_restauracion}" title="Ver solicitud pendiente">
            <i class='bx bx-show'></i> Ver
          </button>
        `;
      } else if (r.requiere_datos_ingreso && canRegistrar) {
        accionesHtml = `
          <button type="button" class="btn btn-warning text-dark font-weight-bold btn-sm btn-ver-historial" data-id="${r.id_restauracion}" title="Completar responsable y fecha estimada">
            <i class='bx bx-edit-alt me-1'></i>Completar datos
          </button>
        `;
      } else {
        accionesHtml = `
          <button type="button" class="btn btn-outline-primary btn-sm btn-ver-historial" data-id="${r.id_restauracion}" title="Ver historial y agregar notas">
            <i class='bx bx-book-content'></i> Notas
          </button>
        `;
        if (canFinalizar && r.estatus === 'en_restauracion') {
          accionesHtml += `
            <button type="button" class="btn btn-outline-success btn-sm btn-abrir-finalizar" data-id="${r.id_restauracion}" data-folio="${escapeHtml(r.folio)}" data-titulo="${escapeHtml(r.titulo_pieza)}" title="Finalizar restauración">
              <i class='bx bx-check'></i>
            </button>
          `;
        }
      }

      const alertaDatosTabla = r.requiere_datos_ingreso
        ? `<div class="mt-1"><span class="badge bg-danger text-white" title="Falta registrar responsable y fecha estimada"><i class='bx bx-edit-alt me-1'></i>Faltan datos</span></div>`
        : '';

      const pdfLinkHtml = r.documento_pdf_url
        ? `<div class="mt-1"><a href="${escapeHtml(r.documento_pdf_url)}" target="_blank" rel="noopener noreferrer" class="badge bg-danger text-white text-decoration-none" title="Abrir documento PDF adjunto"><i class='bx bxs-file-pdf me-1'></i>PDF</a></div>`
        : '';

      const ingresoPrevBadge = (r.ingresos_previos && r.ingresos_previos > 0)
        ? `<div class="mt-1"><span class="badge bg-info text-white" title="Esta pieza tiene ${r.ingresos_previos} ingreso(s) previo(s) a restauración"><i class='bx bx-history me-1'></i>Ingreso #${r.numero_ingreso_pieza || (r.ingresos_previos + 1)}</span></div>`
        : '';

      html += `
        <tr>
          <td class="font-weight-bold text-primary small text-nowrap">
            ${escapeHtml(r.folio)}
            ${ingresoPrevBadge}
            ${pdfLinkHtml}
          </td>
          <td>
            <div class="d-flex align-items-center">
              ${thumbHtml}
              <div>
                <div class="font-weight-bold text-dark small">${escapeHtml(r.titulo_pieza || 'Sin título')}</div>
                <div class="small text-muted">Código: <strong>${escapeHtml(r.codigo_interno || 'S/C')}</strong></div>
                ${ultimaNotaPreview}
              </div>
            </div>
          </td>
          <td>
            <div class="mb-1">${badgeAcervo(r.tipo_acervo, r.tipo_acervo_label)}</div>
            <div class="small text-muted">${escapeHtml(r.ubicacion_fisica || 'Sin sede')}</div>
          </td>
          <td class="small">
            <div><span class="text-muted">Anterior:</span> ${estadoAnt}</div>
            <div class="mt-1"><span class="text-muted">Actual:</span> ${estadoAct}</div>
          </td>
          <td>
            <div class="small font-weight-bold text-dark mb-1">${escapeHtml(r.responsable_restauracion || 'Sin asignar')}</div>
            ${fechasHtml}
          </td>
          <td class="text-center">
            ${badgeEstatus(r.estatus)}
            ${alertaDatosTabla}
          </td>
          <td class="text-center">
            <button type="button" class="btn btn-sm btn-light border btn-ver-historial" data-id="${r.id_restauracion}" title="Abrir bitácora de observaciones">
              <i class='bx bx-message-square-detail text-info me-1'></i>
              <span class="font-weight-bold">${r.total_notas}</span>
            </button>
          </td>
          <td class="text-center text-nowrap">
            <div class="d-inline-flex gap-1">${accionesHtml}</div>
          </td>
        </tr>
      `;
    });

    tbody.html(html);
  }

  function renderPaginacion(total, page, limit, totalPages) {
    totalPagesActual = Math.max(1, parseInt(totalPages, 10) || 1);
    const start = total === 0 ? 0 : (page - 1) * limit + 1;
    const end = Math.min(total, page * limit);
    $('#rest-resumen-conteo').text(`${total} registro${total === 1 ? '' : 's'} encontrado${total === 1 ? '' : 's'}`);
    $('#rest-pagination-info').text(
      total === 0
        ? 'Mostrando 0 registros'
        : `Mostrando ${start} - ${end} de ${total} registros (Página ${page} de ${totalPagesActual})`
    );

    const ul = $('#rest-pagination');
    if (total === 0) {
      ul.empty();
      return;
    }

    let html = `
      <li class="page-item ${page <= 1 ? 'disabled' : ''}">
        <a class="page-link" href="#" data-page="${page - 1}" aria-label="Anterior">
          <i class='bx bx-chevron-left'></i> Anterior
        </a>
      </li>
    `;

    const from = Math.max(1, page - 2);
    const to = Math.min(totalPagesActual, page + 2);

    if (from > 1) {
      html += `
        <li class="page-item">
          <a class="page-link" href="#" data-page="1">1</a>
        </li>
      `;
      if (from > 2) {
        html += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
      }
    }

    for (let p = from; p <= to; p++) {
      html += `
        <li class="page-item ${p === page ? 'active' : ''}">
          <a class="page-link" href="#" data-page="${p}">${p}</a>
        </li>
      `;
    }

    if (to < totalPagesActual) {
      if (to < totalPagesActual - 1) {
        html += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
      }
      html += `
        <li class="page-item">
          <a class="page-link" href="#" data-page="${totalPagesActual}">${totalPagesActual}</a>
        </li>
      `;
    }

    html += `
      <li class="page-item ${page >= totalPagesActual ? 'disabled' : ''}">
        <a class="page-link" href="#" data-page="${page + 1}" aria-label="Siguiente">
          Siguiente <i class='bx bx-chevron-right'></i>
        </a>
      </li>
    `;
    ul.html(html);
  }

  // ---- Búsqueda de piezas en modal de Nueva Restauración ----
  function buscarPiezasModal() {
    const box = $('#rest-buscar-resultados');
    box.html('<div class="p-3 text-center text-muted small"><div class="spinner-border spinner-border-sm me-1"></div> Buscando piezas...</div>');

    $.ajax({
      url: 'admin/buscar_piezas_para_restauracion',
      type: 'GET',
      data: {
        q: $('#rest-buscar-pieza-input').val().trim(),
        tipo_acervo: $('#rest-buscar-tipo').val(),
        limit: 20
      },
      dataType: 'json',
      success: function (res) {
        const items = (res && res.status === 200 && Array.isArray(res.data)) ? res.data : [];
        if (!items.length) {
          box.html('<div class="p-3 text-center text-muted small">No se encontraron piezas aprobadas que coincidan con la búsqueda.</div>');
          return;
        }

        let html = '';
        items.forEach((p) => {
          const bloqueadaPorPrestamo = !!p.tiene_prestamo_activo;
          const bloqueada = !!p.en_restauracion_activa || bloqueadaPorPrestamo;
          const disabled = bloqueada ? 'disabled' : '';
          const thumb = p.fotografia_url
            ? `<img src="${escapeHtml(p.fotografia_url)}" class="rest-piece-thumb me-2" alt="Pieza">`
            : `<span class="rest-piece-placeholder me-2"><i class='bx bx-image'></i></span>`;
          let estadoBadge = `<span class="badge bg-light text-dark border">${escapeHtml(p.estado_conservacion || 'Sin estado')}</span>`;
          if (bloqueadaPorPrestamo) {
            estadoBadge = `<span class="badge bg-danger text-white" title="Préstamo activo en ${escapeHtml(p.prestamo_activo_destino || 'sede externa')}"><i class='bx bx-lock-alt me-1'></i>En préstamo (${escapeHtml(p.prestamo_activo_folio)})</span>`;
          } else if (p.estatus_restauracion_actual === 'pendiente_revision') {
            estadoBadge = '<span class="badge bg-info text-white">Pendiente en revisión</span>';
          } else if (p.en_restauracion_activa) {
            estadoBadge = '<span class="badge bg-warning text-dark">Ya en restauración</span>';
          }

          html += `
            <div class="p-2 border-bottom d-flex align-items-center justify-content-between rest-search-item ${disabled}"
                 data-tipo="${escapeHtml(p.tipo_acervo)}"
                 data-id="${p.id_pieza}"
                 data-titulo="${escapeHtml(p.titulo || 'Sin título')}"
                 data-codigo="${escapeHtml(p.codigo_interno || 'S/C')}"
                 data-ubicacion="${escapeHtml(p.ubicacion_fisica || 'Sin sede')}"
                 data-estado="${escapeHtml(p.estado_conservacion || 'No especificado')}"
                 data-acervo-label="${escapeHtml(p.tipo_acervo_label)}"
                 data-foto="${escapeHtml(p.fotografia_url || '')}"
                 data-activa="${p.en_restauracion_activa ? '1' : '0'}"
                 data-prestamo="${bloqueadaPorPrestamo ? '1' : '0'}"
                 data-prestamo-folio="${escapeHtml(p.prestamo_activo_folio || '')}"
                 data-prestamo-destino="${escapeHtml(p.prestamo_activo_destino || '')}">
              <div class="d-flex align-items-center">
                ${thumb}
                <div>
                  <div class="font-weight-bold small text-dark">${escapeHtml(p.titulo || 'Sin título')}</div>
                  <div class="small text-muted">
                    ${badgeAcervo(p.tipo_acervo, p.tipo_acervo_label)}
                    <span class="ms-1">Código: <strong>${escapeHtml(p.codigo_interno || 'S/C')}</strong></span>
                    ${p.ubicacion_fisica ? `<span class="ms-1">• ${escapeHtml(p.ubicacion_fisica)}</span>` : ''}
                  </div>
                </div>
              </div>
              <div class="ms-2 text-end">${estadoBadge}</div>
            </div>
          `;
        });
        box.html(html);
      },
      error: function () {
        box.html('<div class="p-3 text-center text-danger small">Error al buscar piezas.</div>');
      }
    });
  }

  function limpiarPiezaSeleccionada() {
    $('#rest-nueva-tipo-acervo').val('');
    $('#rest-nueva-id-pieza').val('');
    $('#rest-pieza-seleccionada-box').addClass('d-none');
  }

  // ---- Detalle y Bitácora de Notas ----
  function abrirHistorial(idRestauracion) {
    if (!modalHistorial) return;
    detalleActual = null;
    $('#det-rest-loading').removeClass('d-none');
    $('#det-rest-content').addClass('d-none');
    $('#det-rest-folio').text('');
    $('#nota-texto').val('');
    $('#nota-tipo').val('observacion');
    $('#nota-documento-pdf').val('');
    modalHistorial.show();

    $.ajax({
      url: 'admin/get_restauracion_detalle',
      type: 'GET',
      data: { id_restauracion: idRestauracion },
      dataType: 'json',
      success: function (res) {
        if (!res || res.status !== 200 || !res.data) {
          notificar('error', (res && res.msg) ? res.msg : 'No se pudo cargar el expediente.');
          modalHistorial.hide();
          return;
        }
        renderDetalle(res.data);
      },
      error: function () {
        notificar('error', 'Error de comunicación al cargar el expediente.');
        modalHistorial.hide();
      }
    });
  }

  function renderDetalle(d) {
    detalleActual = d;
    $('#det-rest-loading').addClass('d-none');
    $('#det-rest-content').removeClass('d-none');

    $('#det-rest-folio').text(d.folio || '');
    $('#det-rest-folio-bitacora').text(d.folio ? `(${d.folio})` : '');
    const numIng = parseInt(d.numero_ingreso_pieza || 1, 10);
    if (numIng > 1) {
      $('#det-rest-num-ingreso').text(`Ingreso #${numIng}`).removeClass('d-none');
    } else {
      $('#det-rest-num-ingreso').addClass('d-none');
    }
    $('#nota-id-restauracion').val(d.id_restauracion);

    const fotoHtml = d.fotografia_url
      ? `<img src="${escapeHtml(d.fotografia_url)}" style="width:76px;height:76px;object-fit:cover;border-radius:8px;border:1px solid #d1d3e2;" alt="Pieza">`
      : `<div style="width:76px;height:76px;border-radius:8px;border:1px solid #d1d3e2;background:#fff;" class="d-flex align-items-center justify-content-center text-muted"><i class='bx bx-image fs-2'></i></div>`;
    $('#det-rest-foto-wrap').html(fotoHtml);

    $('#det-rest-titulo').text(d.titulo_pieza || 'Sin título');
    $('#det-rest-estatus-badge').html(badgeEstatus(d.estatus));
    $('#det-rest-acervo-badge').text(d.tipo_acervo_label || d.tipo_acervo);
    $('#det-rest-subtitulo').text(`Código interno: ${d.codigo_interno || 'S/C'}  •  Sede: ${d.ubicacion_fisica || 'Sin sede'}`);

    $('#det-rest-estado-ant').text(d.estado_anterior || 'No especificado');
    $('#det-rest-estado-post').text(
      d.estatus === 'pendiente_revision'
        ? 'Pendiente de autorización en Revisión de Acervo'
        : (d.estatus === 'en_restauracion' ? 'En Restauración' : (d.estado_posterior || d.estado_actual_pieza || '—'))
    );
    $('#det-rest-responsable').text(d.responsable_restauracion || 'Sin asignar');
    $('#det-rest-fecha-ing').text(formatFecha(d.fecha_ingreso));
    $('#det-rest-fecha-est').text(d.fecha_estimada_fin ? formatFecha(d.fecha_estimada_fin, true) : 'Sin definir');
    $('#det-rest-fecha-fin').text(d.fecha_finalizacion ? formatFecha(d.fecha_finalizacion) : (d.estatus === 'pendiente_revision' ? 'Pendiente de revisión' : 'En curso'));

    $('#det-rest-pendiente-alert').toggleClass('d-none', d.estatus !== 'pendiente_revision');

    $('#det-rest-motivo').text(d.motivo_ingreso || 'Sin observaciones de ingreso registradas.');
    if (d.documento_pdf_url) {
      $('#det-rest-pdf-link').attr('href', d.documento_pdf_url);
      $('#det-rest-pdf-wrap').removeClass('d-none');
    } else {
      $('#det-rest-pdf-wrap').addClass('d-none');
    }
    if (d.observaciones_cierre) {
      $('#det-rest-cierre').text(d.observaciones_cierre);
      $('#det-rest-cierre-wrap').removeClass('d-none');
    } else {
      $('#det-rest-cierre-wrap').addClass('d-none');
    }

    if (canGestionar) {
      const esPendienteRev = (d.estatus === 'pendiente_revision');
      const requiereDatos = !!d.requiere_datos_ingreso;
      const bloquearNotas = esPendienteRev || requiereDatos;

      // Formulario obligatorio de datos iniciales
      if (canRegistrar) {
        $('#det-rest-completar-datos-wrap').toggleClass('d-none', !requiereDatos);
        if (requiereDatos) {
          const fechaIngresoIso = d.fecha_ingreso ? String(d.fecha_ingreso).substring(0, 10) : new Date().toISOString().substring(0, 10);
          $('#comp-id-restauracion').val(d.id_restauracion);
          $('#comp-responsable').val(d.responsable_restauracion || '');
          $('#comp-fecha-estimada').attr('min', fechaIngresoIso).val(d.fecha_estimada_fin || '');
          $('#comp-motivo').val(d.motivo_ingreso || '');
          $('#comp-documento-pdf').val('').prop('required', !d.documento_pdf_url);
        }
      }

      if (canNotas) {
        $('#det-rest-nota-bloqueada').toggleClass('d-none', !bloquearNotas);
        if (esPendienteRev) {
          $('#det-rest-nota-bloqueada-msg').html('No es posible agregar observaciones ni archivos hasta que la solicitud sea aprobada en <strong>Revisión de Acervo</strong>.');
        } else if (requiereDatos) {
          $('#det-rest-nota-bloqueada-msg').html('Primero complete el <strong>Responsable / Taller</strong>, la <strong>Fecha estimada de conclusión</strong> y el <strong>Oficio de dictamen inicial (PDF)</strong> arriba para habilitar notas, observaciones y cierre.');
        }
        $('#formAgregarNotaRest').toggleClass('d-none', bloquearNotas);
        $('#formAgregarNotaRest').find('input, select, textarea, button').prop('disabled', bloquearNotas);
      }

      if (canFinalizar || canCancelar) {
        if (d.estatus === 'en_restauracion') {
          const mostrarFin = canFinalizar && !requiereDatos;
          const mostrarCan = canCancelar;
          $('#det-rest-acciones-activas').toggleClass('d-none', !(mostrarFin || mostrarCan));
          if (canFinalizar) $('#btn-det-finalizar').toggleClass('d-none', requiereDatos);
          if (canCancelar) $('#btn-det-cancelar').removeClass('d-none').html("<i class='bx bx-x-circle me-1'></i> Cancelar Proceso");
        } else if (esPendienteRev) {
          $('#det-rest-acciones-activas').toggleClass('d-none', !canCancelar);
          if (canFinalizar) $('#btn-det-finalizar').addClass('d-none');
          if (canCancelar) $('#btn-det-cancelar').removeClass('d-none').html("<i class='bx bx-x-circle me-1'></i> Cancelar Solicitud");
        } else {
          $('#det-rest-acciones-activas').addClass('d-none');
        }
      }
    }

    renderTimeline(d.notas || []);
    renderHistorialAnterior(d.historial_anterior || [], d.total_notas_anteriores || 0);
  }

  function renderNotasHtml(notas) {
    if (!notas || !notas.length) {
      return '<div class="text-muted small py-2">Sin notas registradas en este folio.</div>';
    }
    let html = '';
    notas.forEach((n) => {
      const cfg = badgeTipoNota(n.tipo_nota);
      const notaPdfHtml = n.documento_pdf_url
        ? `<div class="mt-2">
             <a href="${escapeHtml(n.documento_pdf_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-danger btn-sm py-0 px-2">
               <i class='bx bxs-file-pdf me-1'></i> Ver archivo PDF adjunto
             </a>
           </div>`
        : '';
      html += `
        <div class="rest-timeline-item">
          <span class="rest-timeline-dot" style="background-color: ${cfg.dot};"></span>
          <div class="card border shadow-none">
            <div class="card-body py-2 px-3">
              <div class="d-flex flex-wrap justify-content-between align-items-center mb-1 gap-1">
                <div>
                  <span class="badge ${cfg.cls} me-1">${cfg.label}</span>
                  <span class="small font-weight-bold text-dark">${escapeHtml(n.autor_nombre || n.username || 'Sistema')}</span>
                </div>
                <span class="small text-muted"><i class='bx bx-calendar me-1'></i>${formatFecha(n.created_at)}</span>
              </div>
              <div class="small text-gray-800" style="white-space: pre-line; word-break: break-word;">${escapeHtml(n.nota)}</div>
              ${notaPdfHtml}
            </div>
          </div>
        </div>
      `;
    });
    return html;
  }

  function renderTimeline(notas) {
    $('#det-rest-notas-count').text(`${notas.length} nota${notas.length === 1 ? '' : 's'}`);
    const container = $('#det-rest-timeline');
    if (!notas.length) {
      container.html('<div class="text-muted small py-3">Aún no se han registrado observaciones ni notas técnicas para este folio.</div>');
      return;
    }
    container.html(renderNotasHtml(notas));
  }

  function renderHistorialAnterior(historialPrevio, totalNotasAnt) {
    const wrap = $('#det-rest-historial-anterior-wrap');
    const body = $('#det-rest-historial-anterior-body');
    const resumen = $('#det-rest-anterior-resumen');

    if (!Array.isArray(historialPrevio) || historialPrevio.length === 0) {
      wrap.addClass('d-none');
      body.empty();
      return;
    }

    wrap.removeClass('d-none');
    resumen.text(`${historialPrevio.length} folio${historialPrevio.length === 1 ? '' : 's'} previo${historialPrevio.length === 1 ? '' : 's'} • ${totalNotasAnt} nota${totalNotasAnt === 1 ? '' : 's'}`);

    let html = '<div class="accordion" id="accordionHistorialAnteriorRest">';
    historialPrevio.forEach((prev, idx) => {
      const collapseId = `collapse-prev-rest-${prev.id_restauracion}`;
      const isFirst = idx === 0;
      const pdfPrevBtn = prev.documento_pdf_url
        ? `<a href="${escapeHtml(prev.documento_pdf_url)}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-danger btn-sm py-0 px-2 mt-1">
             <i class='bx bxs-file-pdf me-1'></i> Ver PDF del folio ${escapeHtml(prev.folio)}
           </a>`
        : '';

      html += `
        <div class="accordion-item mb-2 border rounded overflow-hidden">
          <h2 class="accordion-header" id="heading-${collapseId}">
            <button class="accordion-button ${isFirst ? '' : 'collapsed'} py-2 px-3 bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="${isFirst ? 'true' : 'false'}" aria-controls="${collapseId}">
              <div class="d-flex flex-wrap align-items-center gap-2 w-100 pe-2 small">
                <span class="font-weight-bold text-primary"><i class='bx bx-folder-open me-1'></i>${escapeHtml(prev.folio)}</span>
                ${badgeEstatus(prev.estatus)}
                <span class="text-muted">Ingreso: <strong>${formatFecha(prev.fecha_ingreso, true)}</strong></span>
                ${prev.fecha_finalizacion ? `<span class="text-muted">• Cierre: <strong>${formatFecha(prev.fecha_finalizacion, true)}</strong></span>` : ''}
                <span class="badge bg-info text-white ms-auto">${prev.total_notas} nota${prev.total_notas === 1 ? '' : 's'}</span>
              </div>
            </button>
          </h2>
          <div id="${collapseId}" class="accordion-collapse collapse ${isFirst ? 'show' : ''}" aria-labelledby="heading-${collapseId}">
            <div class="accordion-body py-2 px-3 bg-white">
              <div class="row g-2 small text-muted mb-2 pb-2 border-bottom">
                <div class="col-md-4"><strong>Responsable / Taller:</strong> ${escapeHtml(prev.responsable_restauracion || 'Sin asignar')}</div>
                <div class="col-md-4"><strong>Estado anterior:</strong> ${escapeHtml(prev.estado_anterior || 'No especificado')}</div>
                <div class="col-md-4"><strong>Estado posterior:</strong> ${escapeHtml(prev.estado_posterior || '—')}</div>
                ${prev.motivo_ingreso ? `<div class="col-12 text-dark"><strong>Motivo / Diagnóstico inicial:</strong> ${escapeHtml(prev.motivo_ingreso)}</div>` : ''}
                ${pdfPrevBtn ? `<div class="col-12">${pdfPrevBtn}</div>` : ''}
              </div>
              <div class="rest-timeline">
                ${renderNotasHtml(prev.notas || [])}
              </div>
            </div>
          </div>
        </div>
      `;
    });
    html += '</div>';
    body.html(html);
  }

  function abrirModalFinalizar(idRest, folio, titulo) {
    if (!modalFinalizar) return;
    $('#fin-id-restauracion').val(idRest);
    $('#fin-folio').text(folio || '');
    $('#fin-pieza').text(titulo || '');
    $('#fin-estado-posterior').val('');
    $('#fin-observaciones').val('');
    $('#fin-documento-pdf').val('');
    modalFinalizar.show();
  }

  // ---- Eventos de filtros y paginación ----
  $('#filtro-rest-acervo, #filtro-rest-estatus').on('change', function () {
    cargarHistorial(1);
  });

  $('#filtro-rest-per-page').on('change', function () {
    perPage = parseInt($(this).val(), 10) || 10;
    cargarHistorial(1);
  });

  $('#filtro-rest-search').on('input', function () {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => cargarHistorial(1), 350);
  });

  $('#btn-rest-limpiar').on('click', function () {
    $('#filtro-rest-acervo').val('todos');
    $('#filtro-rest-estatus').val('todos');
    $('#filtro-rest-search').val('');
    $('#filtro-rest-per-page').val('10');
    perPage = 10;
    cargarHistorial(1);
  });

  $('#btn-rest-refresh').on('click', function () {
    cargarHistorial(currentPage);
  });

  $(document).on('click', '#rest-pagination .page-link', function (e) {
    e.preventDefault();
    const li = $(this).closest('.page-item');
    if (li.hasClass('disabled') || li.hasClass('active')) {
      return;
    }
    const p = parseInt($(this).data('page'), 10);
    if (!isNaN(p) && p >= 1 && p <= totalPagesActual) {
      cargarHistorial(p);
      const tabla = document.getElementById('tabla-restauracion');
      if (tabla) {
        tabla.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }
  });

  // ---- Eventos Modal Nueva Restauración ----
  $('#btn-nueva-restauracion').on('click', function () {
    if (!modalNueva) return;
    $('#formNuevaRestauracion')[0].reset();
    limpiarPiezaSeleccionada();
    $('#rest-buscar-tipo').val('todos');
    $('#rest-buscar-pieza-input').val('');
    modalNueva.show();
    buscarPiezasModal();
  });

  $('#rest-buscar-tipo').on('change', buscarPiezasModal);
  $('#rest-buscar-pieza-input').on('input', function () {
    clearTimeout(pieceSearchTimer);
    pieceSearchTimer = setTimeout(buscarPiezasModal, 300);
  });

  $(document).on('click', '.rest-search-item', function () {
    if ($(this).data('prestamo') == 1) {
      const f = $(this).data('prestamo-folio') || '';
      const dest = $(this).data('prestamo-destino') || '';
      notificar('warning', `No puede entrar a restauración: la pieza tiene un préstamo activo vigente${f ? ' (' + f + ')' : ''}${dest ? ' en ' + dest : ''}. Debe devolverse primero.`);
      return;
    }
    if ($(this).data('activa') == 1 || $(this).hasClass('disabled')) {
      notificar('warning', 'Esta pieza ya tiene un proceso de restauración activo o pendiente en revisión.');
      return;
    }
    const tipo = $(this).data('tipo');
    const id = $(this).data('id');
    const titulo = $(this).data('titulo');
    const codigo = $(this).data('codigo');
    const ubicacion = $(this).data('ubicacion');
    const estado = $(this).data('estado');
    const acervoLabel = $(this).data('acervo-label');
    const foto = $(this).data('foto');

    $('#rest-nueva-tipo-acervo').val(tipo);
    $('#rest-nueva-id-pieza').val(id);
    $('#rest-sel-titulo').text(titulo);
    $('#rest-sel-meta').text(`${acervoLabel} • Código: ${codigo} • Sede: ${ubicacion} • Estado actual: ${estado}`);
    $('#rest-sel-thumb').html(
      foto
        ? `<img src="${escapeHtml(foto)}" class="rest-piece-thumb" alt="Pieza">`
        : `<span class="rest-piece-placeholder"><i class='bx bx-image'></i></span>`
    );
    $('#rest-pieza-seleccionada-box').removeClass('d-none');
  });

  $('#btn-rest-quitar-pieza').on('click', limpiarPiezaSeleccionada);

  $('#formNuevaRestauracion').on('submit', function (e) {
    e.preventDefault();
    const tipoAcervo = $('#rest-nueva-tipo-acervo').val();
    const idPieza = $('#rest-nueva-id-pieza').val();
    if (!tipoAcervo || !idPieza) {
      notificar('warning', 'Debe seleccionar una pieza del catálogo.');
      return;
    }

    const fechaEstNueva = $('#rest-fecha-estimada').val();
    if (fechaEstNueva) {
      const hoy = new Date();
      const hoyIso = `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-${String(hoy.getDate()).padStart(2, '0')}`;
      if (fechaEstNueva < hoyIso) {
        notificar('warning', 'La fecha estimada de conclusión no puede ser anterior a la fecha de ingreso.');
        $('#rest-fecha-estimada').focus();
        return;
      }
    }

    const pdfCheck = validarArchivoPdf('#rest-documento-pdf');
    if (!pdfCheck.valido) {
      return;
    }
    if (!pdfCheck.file) {
      notificar('warning', 'Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF.');
      $('#rest-documento-pdf').focus();
      return;
    }

    const btn = $('#btn-submit-nueva-rest');
    btn.prop('disabled', true);

    const formData = new FormData();
    formData.append('csrf', typeof Bee !== 'undefined' ? Bee.csrf : '');
    formData.append('tipo_acervo', tipoAcervo);
    formData.append('id_pieza', idPieza);
    formData.append('responsable_restauracion', $('#rest-responsable').val().trim());
    formData.append('fecha_estimada_fin', $('#rest-fecha-estimada').val());
    formData.append('motivo_ingreso', $('#rest-motivo').val().trim());
    if (pdfCheck.file) {
      formData.append('documento_pdf', pdfCheck.file);
    }

    $.ajax({
      url: 'admin/post_crear_restauracion',
      type: 'POST',
      dataType: 'json',
      data: formData,
      processData: false,
      contentType: false,
      success: function (res) {
        if (res && res.status === 200) {
          notificar('success', res.msg || 'Pieza enviada a restauración.');
          if (modalNueva) modalNueva.hide();
          cargarHistorial(1);
        } else {
          notificar('error', (res && res.msg) ? res.msg : 'No se pudo registrar el ingreso.');
        }
      },
      error: function () {
        notificar('error', 'Error de conexión al guardar.');
      },
      complete: function () {
        btn.prop('disabled', false);
      }
    });
  });

  // ---- Eventos Bitácora / Notas ----
  $(document).on('click', '.btn-ver-historial', function () {
    const id = $(this).data('id');
    if (id) abrirHistorial(id);
  });

  // ---- Formulario Obligatorio: Completar Datos Iniciales de Restauración ----
  $('#formCompletarDatosRest').on('submit', function (e) {
    e.preventDefault();
    const idRest = $('#comp-id-restauracion').val();
    const responsable = $('#comp-responsable').val().trim();
    const fechaEst = $('#comp-fecha-estimada').val();

    if (!idRest || !responsable || !fechaEst) {
      notificar('warning', 'Debe ingresar el Responsable / Taller y la Fecha estimada de conclusión.');
      return;
    }

    const minFechaIngreso = $('#comp-fecha-estimada').attr('min') || '';
    if (minFechaIngreso && fechaEst < minFechaIngreso) {
      notificar('warning', `La fecha estimada de conclusión no puede ser anterior a la fecha de ingreso (${formatFecha(minFechaIngreso, true)}).`);
      $('#comp-fecha-estimada').focus();
      return;
    }

    const pdfCheck = validarArchivoPdf('#comp-documento-pdf');
    if (!pdfCheck.valido) {
      return;
    }
    const yaTienePdf = Boolean(detalleActual && detalleActual.documento_pdf_url);
    if (!pdfCheck.file && !yaTienePdf) {
      notificar('warning', 'Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF.');
      $('#comp-documento-pdf').focus();
      return;
    }

    const btn = $('#btn-submit-completar-datos');
    btn.prop('disabled', true);

    const formData = new FormData();
    formData.append('csrf', typeof Bee !== 'undefined' ? Bee.csrf : '');
    formData.append('id_restauracion', idRest);
    formData.append('responsable_restauracion', responsable);
    formData.append('fecha_estimada_fin', fechaEst);
    formData.append('motivo_ingreso', $('#comp-motivo').val().trim());
    if (pdfCheck.file) {
      formData.append('documento_pdf', pdfCheck.file);
    }

    $.ajax({
      url: 'admin/post_completar_datos_restauracion',
      type: 'POST',
      dataType: 'json',
      data: formData,
      processData: false,
      contentType: false,
      success: function (res) {
        if (res && res.status === 200) {
          notificar('success', res.msg || 'Datos iniciales guardados correctamente.');
          if (res.data) {
            renderDetalle(res.data);
          }
          cargarHistorial(currentPage);
        } else {
          notificar('error', (res && res.msg) ? res.msg : 'No se pudieron guardar los datos iniciales.');
        }
      },
      error: function () {
        notificar('error', 'Error de conexión al guardar los datos iniciales.');
      },
      complete: function () {
        btn.prop('disabled', false);
      }
    });
  });

  $('#formAgregarNotaRest').on('submit', function (e) {
    e.preventDefault();
    if (detalleActual && detalleActual.estatus === 'pendiente_revision') {
      notificar('warning', 'No es posible agregar notas mientras la solicitud esté pendiente en Revisión de Acervo.');
      return;
    }
    if (detalleActual && detalleActual.requiere_datos_ingreso) {
      notificar('warning', 'Primero complete el Responsable/Taller y la Fecha estimada de conclusión.');
      return;
    }
    const idRest = $('#nota-id-restauracion').val();
    const nota = $('#nota-texto').val().trim();
    const tipoNota = $('#nota-tipo').val();

    if (!idRest || !nota) {
      notificar('warning', 'Escriba una observación o nota antes de guardar.');
      return;
    }

    const pdfCheck = validarArchivoPdf('#nota-documento-pdf');
    if (!pdfCheck.valido) {
      return;
    }

    const btn = $('#btn-submit-nota-rest');
    btn.prop('disabled', true);

    const formData = new FormData();
    formData.append('csrf', typeof Bee !== 'undefined' ? Bee.csrf : '');
    formData.append('id_restauracion', idRest);
    formData.append('tipo_nota', tipoNota);
    formData.append('nota', nota);
    if (pdfCheck.file) {
      formData.append('documento_pdf', pdfCheck.file);
    }

    $.ajax({
      url: 'admin/post_agregar_nota_restauracion',
      type: 'POST',
      dataType: 'json',
      data: formData,
      processData: false,
      contentType: false,
      success: function (res) {
        if (res && res.status === 200) {
          notificar('success', res.msg || 'Observación registrada.');
          $('#nota-texto').val('');
          $('#nota-documento-pdf').val('');
          if (res.data) {
            renderDetalle(res.data);
          }
          cargarHistorial(currentPage);
        } else {
          notificar('error', (res && res.msg) ? res.msg : 'No se pudo guardar la nota.');
        }
      },
      error: function () {
        notificar('error', 'Error de conexión al guardar la observación.');
      },
      complete: function () {
        btn.prop('disabled', false);
      }
    });
  });

  // ---- Eventos Finalizar y Cancelar ----
  $(document).on('click', '.btn-abrir-finalizar', function () {
    abrirModalFinalizar($(this).data('id'), $(this).data('folio'), $(this).data('titulo'));
  });

  $('#btn-det-finalizar').on('click', function () {
    if (!detalleActual) return;
    if (modalHistorial) modalHistorial.hide();
    abrirModalFinalizar(detalleActual.id_restauracion, detalleActual.folio, detalleActual.titulo_pieza);
  });

  $('#formFinalizarRestauracion').on('submit', function (e) {
    e.preventDefault();
    const idRest = $('#fin-id-restauracion').val();
    const estadoPost = $('#fin-estado-posterior').val();
    if (!idRest || !estadoPost) {
      notificar('warning', 'Seleccione el estado de conservación posterior.');
      return;
    }

    const pdfCheck = validarArchivoPdf('#fin-documento-pdf');
    if (!pdfCheck.valido) {
      return;
    }
    if (!pdfCheck.file) {
      notificar('warning', 'Debe adjuntar obligatoriamente el informe o dictamen final en formato PDF.');
      $('#fin-documento-pdf').focus();
      return;
    }

    const btn = $('#btn-submit-finalizar-rest');
    btn.prop('disabled', true);

    const formData = new FormData();
    formData.append('csrf', typeof Bee !== 'undefined' ? Bee.csrf : '');
    formData.append('id_restauracion', idRest);
    formData.append('estado_posterior', estadoPost);
    formData.append('observaciones_cierre', $('#fin-observaciones').val().trim());
    if (pdfCheck.file) {
      formData.append('documento_pdf', pdfCheck.file);
    }

    $.ajax({
      url: 'admin/post_finalizar_restauracion',
      type: 'POST',
      dataType: 'json',
      data: formData,
      processData: false,
      contentType: false,
      success: function (res) {
        if (res && res.status === 200) {
          notificar('success', res.msg || 'Restauración finalizada.');
          if (modalFinalizar) modalFinalizar.hide();
          cargarHistorial(currentPage);
        } else {
          notificar('error', (res && res.msg) ? res.msg : 'No se pudo finalizar el proceso.');
        }
      },
      error: function () {
        notificar('error', 'Error de conexión al finalizar.');
      },
      complete: function () {
        btn.prop('disabled', false);
      }
    });
  });

  $('#btn-det-cancelar').on('click', function () {
    if (!detalleActual) return;
    const idRest = detalleActual.id_restauracion;
    const folio = detalleActual.folio;

    const ejecutarCancelacion = (motivo) => {
      $.ajax({
        url: 'admin/post_cancelar_restauracion',
        type: 'POST',
        dataType: 'json',
        data: {
          csrf: typeof Bee !== 'undefined' ? Bee.csrf : '',
          id_restauracion: idRest,
          motivo: motivo || ''
        },
        success: function (res) {
          if (res && res.status === 200) {
            notificar('success', res.msg || 'Proceso cancelado.');
            if (modalHistorial) modalHistorial.hide();
            cargarHistorial(currentPage);
          } else {
            notificar('error', (res && res.msg) ? res.msg : 'No se pudo cancelar el proceso.');
          }
        },
        error: function () {
          notificar('error', 'Error de conexión al cancelar.');
        }
      });
    };

    const esPendiente = detalleActual.estatus === 'pendiente_revision';
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        title: esPendiente ? `¿Cancelar solicitud ${folio}?` : `¿Cancelar restauración ${folio}?`,
        text: esPendiente
          ? 'La solicitud saldrá de Revisión de Acervo y la pieza permanecerá aprobada con su estado de conservación original.'
          : 'La pieza volverá automáticamente a su estado de conservación anterior.',
        input: 'textarea',
        inputPlaceholder: 'Motivo de la cancelación (opcional)...',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e74a3b',
        confirmButtonText: esPendiente ? 'Sí, cancelar solicitud' : 'Sí, cancelar proceso',
        cancelButtonText: 'Volver'
      }).then((result) => {
        if (result.isConfirmed) {
          ejecutarCancelacion(result.value || '');
        }
      });
    } else if (confirm(`¿Desea cancelar ${folio}?`)) {
      ejecutarCancelacion('');
    }
  });

  // Carga inicial
  cargarHistorial(1);
});
