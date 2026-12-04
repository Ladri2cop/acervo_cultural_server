$(document).ready(function () {
  console.log("registros.js loaded");
  inicializarVistaPreviaEdicion();
  mostrarEstadoInicialAcervo();

  let searchTimeout;
  let perPageTimeout;

  $('#tipo_registro, #filtro_control').on('change', function () {
    const tipoAcervo = $('#tipo_registro').val();
    if (!tipoAcervo) {
      mostrarEstadoInicialAcervo();
      return;
    }

    const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
    const searchTerm = $('#buscar-registro').val() || '';
    mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
  });

  // Aplica Select2 a todos los selects dentro de la barra de filtros
  $("#tipo_registro, #filtro_control").select2({
    dropdownAutoWidth: true,
    width: "100%",
    minimumResultsForSearch: 5, // Muestra buscador solo si hay más de 5 opciones
    dropdownCssClass: "select2-scroll-limit",
  });

  // Si solo hay una opción de acervo permitida para visualizar, seleccionarla automáticamente
  const tipoRegistroSelect = document.getElementById("tipo_registro");
  if (tipoRegistroSelect) {
    const validOptions = Array.from(tipoRegistroSelect.options).filter(opt => opt.value !== "");
    if (validOptions.length === 1) {
      $('#tipo_registro').val(validOptions[0].value).trigger('change');
    }
  }

  // Funcionalidad de búsqueda con debounce
  $("#buscar-registro").on("input", function () {
    clearTimeout(searchTimeout);
    const searchTerm = $(this).val();
    const tipoAcervo = $("#tipo_registro").val();

    if (!tipoAcervo) {
      return;
    }

    // Esperar 500ms después de que el usuario deje de escribir
    searchTimeout = setTimeout(function () {
      console.log("Buscando:", searchTerm);
      const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
      mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo); // Reiniciar a página 1 con el término de búsqueda
    }, 500);
  });

  $("#numeroRegistros").on("change", function () {
    const tipoAcervo = $("#tipo_registro").val();
    if (!tipoAcervo) {
      return;
    }

    clearTimeout(perPageTimeout);
    perPageTimeout = setTimeout(function () {
      const perPage = parseInt($("#numeroRegistros").val(), 10) || 10;
      const searchTerm = $("#buscar-registro").val() || '';
      mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
    }, 100);
  });

  // Botones de exportación Excel y PDF
  $('#btn-exportar-excel, #btn-exportar-pdf').on('click', function (e) {
    e.preventDefault();
    const action = $(this).attr('id') === 'btn-exportar-excel' ? 'exportar_excel' : 'exportar_pdf';
    const tipoAcervo = $('#tipo_registro').val();
    
    if (!tipoAcervo) {
      toastr.warning('Por favor, selecciona un tipo de acervo primero', 'Advertencia');
      return;
    }

    const search = $('#buscar-registro').val() || '';
    const esSicopa = $('#filtro_control').val() ?? '';
    const baseUrl = `admin/${action}?tipo_registro=${encodeURIComponent(tipoAcervo)}&search=${encodeURIComponent(search)}&ubicacion=&anio=&es_sicopa=${encodeURIComponent(esSicopa)}`;

    if (action === 'exportar_excel') {
      window.open(baseUrl, '_blank');
      return;
    }

    // Helper para descargar el PDF mediante fetch + Blob (sin pestañas en blanco y con feedback inmediato)
    const descargarPdfArchivo = async function (url, fallbackFilename) {
      const response = await fetch(url, { method: 'GET', credentials: 'same-origin' });
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }
      const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
      if (!contentType.includes('application/pdf')) {
        throw new Error('La respuesta no es un documento PDF válido.');
      }

      let filename = fallbackFilename;
      const disposition = response.headers.get('Content-Disposition') || '';
      const match = disposition.match(/filename="?([^";]+)"?/i);
      if (match && match[1]) {
        filename = match[1];
      }

      const blob = await response.blob();
      const blobUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = blobUrl;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      setTimeout(() => URL.revokeObjectURL(blobUrl), 1500);
    };

    // Para exportación PDF, verificar total y partes (bloques optimizados de 10,000 registros)
    const $btnPdf = $('#btn-exportar-pdf');
    const originalBtnHtml = $btnPdf.html();
    $btnPdf.prop('disabled', true).html('<i class="fas fa-spinner fa-spin fa-sm me-1"></i> Consultando...');

    const restoreBtnPdf = function () {
      $btnPdf.prop('disabled', false).html(originalBtnHtml);
    };

    const checkUrl = baseUrl + '&count_only=1';
    $.getJSON(checkUrl, function (res) {
      if (res && res.total > res.limit) {
        restoreBtnPdf();

        const totalPartes = res.total_partes;
        let botonesPartesHtml = '';
        for (let i = 1; i <= totalPartes; i++) {
          const inicio = ((i - 1) * res.limit) + 1;
          const fin = Math.min(i * res.limit, res.total);
          botonesPartesHtml += `
            <button type="button" class="btn btn-outline-danger w-100 d-flex justify-content-between align-items-center mb-2 btn-descargar-parte-pdf"
                    data-parte="${i}">
              <span><i class="bx bxs-file-pdf me-1"></i><strong>Parte ${i} de ${totalPartes}</strong></span>
              <span class="small text-muted">Piezas ${inicio.toLocaleString()} – ${fin.toLocaleString()}</span>
            </button>
          `;
        }

        Swal.fire({
          title: 'Exportar Reporte a PDF',
          html: `
            <p class="mb-3 text-start small">
              Se encontraron <b>${res.total.toLocaleString()}</b> piezas. Para una descarga rápida y archivos ligeros,
              el reporte se agrupa en <b>${totalPartes} ${totalPartes === 1 ? 'parte' : 'partes'}</b> de hasta
              <b>${res.limit.toLocaleString()}</b> registros cada una.
            </p>
            <div class="text-start" id="lista-partes-pdf">${botonesPartesHtml}</div>
          `,
          icon: 'info',
          showConfirmButton: false,
          showCancelButton: true,
          cancelButtonText: 'Cerrar',
          didOpen: (popup) => {
            $(popup).on('click', '.btn-descargar-parte-pdf', async function () {
              const $btn = $(this);
              const parte = $btn.data('parte');
              const htmlOriginal = $btn.html();
              $btn.prop('disabled', true).html(
                '<span><i class="fas fa-spinner fa-spin me-2"></i>Generando Parte ' + parte + '...</span><span class="small">Espere un momento</span>'
              );
              try {
                await descargarPdfArchivo(
                  `${baseUrl}&parte=${encodeURIComponent(parte)}`,
                  `reporte_acervo_${tipoAcervo}_parte_${parte}_de_${totalPartes}.pdf`
                );
                $btn.removeClass('btn-outline-danger').addClass('btn-outline-success').html(
                  '<span><i class="bx bx-check-circle me-1"></i><strong>Parte ' + parte + ' descargada</strong></span><span class="small">Clic para volver a descargar</span>'
                );
                toastr.success(`Parte ${parte} de ${totalPartes} descargada correctamente.`);
              } catch (err) {
                console.error('Error al descargar parte PDF:', err);
                $btn.html(htmlOriginal);
                window.open(`${baseUrl}&parte=${encodeURIComponent(parte)}`, '_blank');
              } finally {
                $btn.prop('disabled', false);
              }
            });
          }
        });
      } else {
        $btnPdf.html('<i class="fas fa-spinner fa-spin fa-sm me-1"></i> Generando PDF...');
        descargarPdfArchivo(baseUrl, `reporte_acervo_${tipoAcervo}.pdf`)
          .then(function () {
            toastr.success('Reporte PDF descargado correctamente.');
          })
          .catch(function (err) {
            console.error('Error al descargar PDF:', err);
            window.open(baseUrl, '_blank');
          })
          .finally(restoreBtnPdf);
      }
    }).fail(function () {
      restoreBtnPdf();
      window.open(baseUrl, '_blank');
    });
  });
});

function mostrarEstadoInicialAcervo() {
  const loader = document.getElementById("loader-tabla");
  const tabla = document.getElementById("tabla-acervo");
  const tablaPiezas = document.getElementById("tabla-piezas");
  const paginacion = document.getElementById("paginacion-container");

  if (loader) loader.style.display = "none";
  if (tabla) tabla.style.display = "table";
  if (paginacion) {
    paginacion.innerHTML = "";
    paginacion.style.opacity = "1";
  }

  if (tablaPiezas) {
    tablaPiezas.innerHTML = `
      <tr>
        <td colspan="6" class="text-center py-4">
          <i class='bx bx-filter-alt bx-lg text-muted'></i>
          <p class="text-muted mt-2">Selecciona un tipo de acervo para cargar los registros</p>
        </td>
      </tr>
    `;
  }
}

function obtenerConfiguracionAcervo(tipoAcervo) {
  if (tipoAcervo === 'arqueologico') {
    return {
      listUrl: 'admin/get_acervo_arq',
      deleteUrl: 'admin/acervo_arq_eliminar',
      getByIdUrl: 'admin/acervo_arq_get_by_id',
      editUrl: 'admin/acervo_arq_editar',
      idField: 'id_acervo_arq',
      dateField: 'no_registro_inah',
      tipo: 'arqueologico',
    };
  }

  if (tipoAcervo === 'numismatica') {
    return {
      listUrl: 'admin/get_acervo_numismatica',
      deleteUrl: 'admin/acervo_numismatica_eliminar',
      getByIdUrl: 'admin/acervo_numismatica_get_by_id',
      editUrl: 'admin/acervo_numismatica_editar',
      idField: 'id_acervo_numismatica',
      dateField: 'fecha',
      tipo: 'numismatica',
    };
  }

  return {
    listUrl: 'admin/get_acervo_general',
    deleteUrl: 'admin/acervo_general_eliminar',
    getByIdUrl: 'admin/acervo_general_get_by_id',
    editUrl: 'admin/acervo_general_editar',
    idField: 'id_acervo_general',
    dateField: 'fecha',
    tipo: 'general',
  };
}

function inicializarVistaPreviaEdicion() {
  inicializarVistaPreviaEdicionPorPrefijo('editar');
  inicializarVistaPreviaEdicionPorPrefijo('editar-arq');
  inicializarVistaPreviaEdicionPorPrefijo('editar-num');
  inicializarCampoDocumentoPdfEdicionPorPrefijo('editar');
  inicializarCampoDocumentoPdfEdicionPorPrefijo('editar-arq');
  inicializarCampoDocumentoPdfEdicionPorPrefijo('editar-num');
}

function inicializarCampoDocumentoPdfEdicionPorPrefijo(prefijo) {
  const input = document.getElementById(`${prefijo}-documento_respaldo`);
  const btnQuitar = document.getElementById(`${prefijo}-btn-quitar-doc`);
  const preview = document.getElementById(`${prefijo}-doc-nuevo-preview`);
  const nombreSpan = document.getElementById(`${prefijo}-doc-nuevo-nombre`);
  const tamanoSpan = document.getElementById(`${prefijo}-doc-nuevo-tamano`);
  const chkEliminar = document.getElementById(`${prefijo}-eliminar-documento`);

  if (!input) return;

  const limpiarSeleccion = function () {
    input.value = '';
    if (preview) preview.classList.add('d-none');
    if (btnQuitar) btnQuitar.classList.add('d-none');
    if (nombreSpan) nombreSpan.textContent = '';
    if (tamanoSpan) tamanoSpan.textContent = '';
  };

  const formatearBytes = function (bytes) {
    if (!bytes || bytes <= 0) return '0 KB';
    return bytes < 1024 * 1024
      ? (bytes / 1024).toFixed(1) + ' KB'
      : (bytes / (1024 * 1024)).toFixed(2) + ' MB';
  };

  input.addEventListener('change', function () {
    const file = this.files && this.files[0] ? this.files[0] : null;
    if (!file) {
      limpiarSeleccion();
      return;
    }

    const nombre = (file.name || '').toLowerCase();
    const tipo = (file.type || '').toLowerCase();
    if (!nombre.endsWith('.pdf') || (tipo && tipo !== 'application/pdf' && tipo !== 'application/x-pdf')) {
      limpiarSeleccion();
      toastr.error('Solo se permiten archivos en formato PDF (.pdf).', 'Formato no permitido');
      return;
    }

    if (file.size > 20 * 1024 * 1024) {
      limpiarSeleccion();
      toastr.error('El documento PDF excede el tamaño máximo permitido de 20 MB.', 'Archivo demasiado grande');
      return;
    }

    if (chkEliminar) chkEliminar.checked = false;
    if (nombreSpan) nombreSpan.textContent = file.name;
    if (tamanoSpan) tamanoSpan.textContent = formatearBytes(file.size);
    if (preview) preview.classList.remove('d-none');
    if (btnQuitar) btnQuitar.classList.remove('d-none');
  });

  if (btnQuitar) {
    btnQuitar.addEventListener('click', limpiarSeleccion);
  }
}

function cargarEstadoDocumentoPdfEdicion(prefijo, docRel) {
  const actual = (docRel || '').trim();
  const inputHidden = document.getElementById(`${prefijo}-documento_respaldo_actual`);
  const actualBox = document.getElementById(`${prefijo}-doc-actual-box`);
  const actualNombre = document.getElementById(`${prefijo}-doc-actual-nombre`);
  const actualVer = document.getElementById(`${prefijo}-doc-actual-ver`);
  const chkEliminar = document.getElementById(`${prefijo}-eliminar-documento`);
  const inputFile = document.getElementById(`${prefijo}-documento_respaldo`);
  const btnQuitar = document.getElementById(`${prefijo}-btn-quitar-doc`);
  const preview = document.getElementById(`${prefijo}-doc-nuevo-preview`);
  const nuevoNombre = document.getElementById(`${prefijo}-doc-nuevo-nombre`);
  const nuevoTamano = document.getElementById(`${prefijo}-doc-nuevo-tamano`);

  if (inputHidden) inputHidden.value = actual;
  if (chkEliminar) chkEliminar.checked = false;
  if (inputFile) inputFile.value = '';
  if (btnQuitar) btnQuitar.classList.add('d-none');
  if (preview) preview.classList.add('d-none');
  if (nuevoNombre) nuevoNombre.textContent = '';
  if (nuevoTamano) nuevoTamano.textContent = '';

  if (actual && actualBox) {
    const url = `assets/uploads/${actual.replace(/^\/+/, '')}`;
    const nombre = actual.split('/').pop() || 'documento_respaldo.pdf';
    if (actualNombre) actualNombre.textContent = nombre;
    if (actualVer) actualVer.setAttribute('href', url);
    actualBox.classList.remove('d-none');
  } else if (actualBox) {
    if (actualNombre) actualNombre.textContent = '';
    if (actualVer) actualVer.setAttribute('href', '#');
    actualBox.classList.add('d-none');
  }
}

function actualizarBadgeControlVer(selector, valor) {
  const esSicopa = parseInt(valor, 10) === 1;
  const $el = $(selector);
  if (!$el.length) return;
  if (esSicopa) {
    $el.removeClass('bg-secondary').addClass('bg-primary')
      .html('<i class="bx bx-check-shield me-1"></i>SICOPA');
  } else {
    $el.removeClass('bg-primary').addClass('bg-secondary')
      .html('<i class="bx bx-clipboard me-1"></i>Control Interno');
  }
}

function setRadioControlEdicion(radioName, valor) {
  const valStr = parseInt(valor, 10) === 1 ? '1' : '0';
  $(`input[name="${radioName}"][value="${valStr}"]`).prop('checked', true);
}

function adjuntarDocumentoPdfAFormData(prefijo, formData) {
  const inputFile = document.getElementById(`${prefijo}-documento_respaldo`);
  const inputHidden = document.getElementById(`${prefijo}-documento_respaldo_actual`);
  const chkEliminar = document.getElementById(`${prefijo}-eliminar-documento`);

  if (inputFile && inputFile.files && inputFile.files[0]) {
    const file = inputFile.files[0];
    const nombre = (file.name || '').toLowerCase();
    const tipo = (file.type || '').toLowerCase();
    if (!nombre.endsWith('.pdf') || (tipo && tipo !== 'application/pdf' && tipo !== 'application/x-pdf')) {
      toastr.error('El archivo de respaldo debe estar en formato PDF (.pdf).', 'Formato no permitido');
      inputFile.focus();
      return false;
    }
    if (file.size > 20 * 1024 * 1024) {
      toastr.error('El documento PDF excede el tamaño máximo permitido de 20 MB.', 'Archivo demasiado grande');
      inputFile.focus();
      return false;
    }
    formData.append('documento_respaldo', file);
  }

  formData.append('documento_respaldo_actual', inputHidden ? inputHidden.value : '');
  formData.append('eliminar_documento_respaldo', (chkEliminar && chkEliminar.checked) ? '1' : '0');
  return true;
}

function inicializarVistaPreviaEdicionPorPrefijo(prefijo) {
  const imageInput = document.getElementById(`${prefijo}-fotografia`);
  const previewContainer = document.getElementById(`${prefijo}-previewContainer`);
  const previewText = document.getElementById(`${prefijo}-previewText`);
  const previewIcon = document.getElementById(`${prefijo}-previewIcon`);

  if (!imageInput || !previewContainer || !previewText || !previewIcon) return;

  let previewImage = document.getElementById(`${prefijo}-previewImage`);

  if (!previewImage) {
    previewImage = document.createElement('img');
    previewImage.id = `${prefijo}-previewImage`;
    previewImage.className = 'img-fluid mt-3 fade-in w-100';
    previewImage.style.maxHeight = '240px';
    previewImage.style.display = 'none';
    previewContainer.appendChild(previewImage);
  }

  const mostrarPreview = function (src, nombreArchivo = '') {
    if (!src) {
      previewImage.src = '';
      previewImage.style.display = 'none';
      previewImage.classList.remove('show');
      previewText.style.display = 'inline';
      previewText.classList.remove('name-image_success');
      previewIcon.style.display = 'inline';
      previewText.innerText = 'No hay imagen seleccionada';
      previewContainer.classList.remove('preview-reverse');
      return;
    }

    previewImage.onload = function () {
      previewImage.style.display = 'block';
      previewImage.classList.add('show');
      previewText.innerText = nombreArchivo || 'Imagen cargada';
      previewText.classList.add('name-image_success');
      previewIcon.style.display = 'none';
      previewContainer.classList.add('preview-reverse');
    };

    previewImage.onerror = function () {
      previewImage.src = '';
      previewImage.style.display = 'none';
      previewText.style.display = 'inline';
      previewText.classList.remove('name-image_success');
      previewIcon.style.display = 'inline';
      previewText.innerText = nombreArchivo || 'No hay imagen seleccionada';
      previewContainer.classList.remove('preview-reverse');
    };

    previewImage.src = src;
  };

  if (prefijo === 'editar') {
    window.mostrarPreviewEdicionFotografia = mostrarPreview;
  }

  if (prefijo === 'editar-arq') {
    window.mostrarPreviewEdicionFotografiaArq = mostrarPreview;
  }

  if (prefijo === 'editar-num') {
    window.mostrarPreviewEdicionFotografiaNum = mostrarPreview;
  }

  imageInput.addEventListener('change', function () {
    const file = this.files[0];

    if (file) {
      const reader = new FileReader();
      reader.onload = function (e) {
        mostrarPreview(e.target.result, file.name);
      };
      reader.readAsDataURL(file);
    } else {
      mostrarPreview('', 'No hay imagen seleccionada');
    }
  });
}

function mostrarListaPaginada(page = 1, perPage = 10, search = "", tipoAcervo = null) {
  const tipoSeleccionado = tipoAcervo || $('#tipo_registro').val();
  if (!tipoSeleccionado) {
    mostrarEstadoInicialAcervo();
    return;
  }

  const config = obtenerConfiguracionAcervo(tipoSeleccionado);

  // Mostrar el loader y ocultar la tabla
  const loader = document.getElementById("loader-tabla");
  const tabla = document.getElementById("tabla-acervo");
  const paginacion = document.getElementById("paginacion-container");

  if (loader) {
    loader.style.display = "block";
  }
  if (tabla) {
    tabla.style.display = "none";
  }
  if (paginacion) {
    paginacion.style.opacity = "0.5";
  }

  // Limpiar la tabla antes de cargar
  const tablaPiezas = document.getElementById("tabla-piezas");
  if (tablaPiezas) {
    tablaPiezas.innerHTML = "";
  }

  // Lógica para mostrar la lista del acervo cultural
  let formData = new FormData();
  formData.append("hook", "action");
  formData.append("action", "get");
  formData.append("page", page);
  formData.append("per_page", perPage);
  formData.append("search", search);
  formData.append("ubicacion", '');
  formData.append("anio", '');
  formData.append("es_sicopa", $('#filtro_control').val() ?? '');
  formData.append("csrf", Bee.csrf);

  $.ajax({
    url: config.listUrl,
    type: "POST",
    dataType: "json",
    data: formData,
    error: function (err) {
      console.log(`AJAX error in request: ${JSON.stringify(err, null, 2)}`);
      let errorMsg = "Ocurrió un error al cargar los datos, intenta más tarde";
      if (err.responseJSON && err.responseJSON.msg) {
        errorMsg = err.responseJSON.msg;
      } else if (err.status === 403) {
        errorMsg = "No tienes permisos suficientes para realizar esta acción.";
      }
      toastr.error(errorMsg, "Acceso Denegado");
      // Ocultar loader y mostrar tabla en caso de error
      if (loader) {
        loader.style.display = "none";
      }
      if (tabla) {
        tabla.style.display = "table";
      }
      if (paginacion) {
        paginacion.style.opacity = "1";
      }
    },
    processData: false,
    contentType: false,
    cache: false,
    success: function (dataresponse) {
      // Ocultar el loader y mostrar la tabla
      if (loader) {
        loader.style.display = "none";
      }
      if (tabla) {
        tabla.style.display = "table";
      }
      if (paginacion) {
        paginacion.style.opacity = "1";
      }

      if (dataresponse.status === 200) {
        console.log(dataresponse);
        const piezas = dataresponse.data;
        const pagination = dataresponse.pagination;

        // Mostrar mensaje si no hay resultados
        if (piezas.length === 0 && search) {
          toastr.info(`No se encontraron resultados para "${search}"`, "Sin resultados");
        }

        innerListaAcervo(piezas, pagination, config);
        construirPaginacion(pagination, search, tipoSeleccionado);
      } else {
        console.log(dataresponse);
        const msg = dataresponse.msg || "No tienes permisos suficientes para realizar esta acción.";
        toastr.error(msg, "Acceso Denegado");

        const tablaPiezas = document.getElementById("tabla-piezas");
        if (tablaPiezas) {
          tablaPiezas.innerHTML = `
            <tr>
              <td colspan="6" class="text-center py-4 text-danger">
                <i class='bx bx-lock-alt bx-lg mb-2'></i>
                <p class="mb-0 fw-bold">${msg}</p>
              </td>
            </tr>
          `;
        }
        if (paginacion) {
          paginacion.innerHTML = "";
        }
      }
    },
  });
}

function mostrarListaAcervo() {
  // Lógica para mostrar la lista del acervo cultural
  let formData = new FormData();
  formData.append("hook", "action");
  formData.append("action", "get");

  formData.append("csrf", Bee.csrf);

  $.ajax({
    url: "admin/get_acervo_general",
    type: "POST",
    dataType: "json",
    data: formData,
    error: function (err) {
      console.log(`AJAX error in request: ${JSON.stringify(err, null, 2)}`);
      toastr.error(
        "Ocurrió un error al registrar, intenta más tarde",
        "ERROR!"
      );
    },
    processData: false,
    contentType: false,
    cache: false,
    success: function (dataresponse) {
      if (dataresponse.status === 200) {
        console.log(dataresponse.msg);
        const piezas = dataresponse.data;
        innerListaAcervo(piezas);
      } else {
        console.log(dataresponse);
      }
    },
  });
}

function innerListaAcervo(piezas, pagination = null, config = null) {
  const tabla = document.getElementById("tabla-piezas");
  const tipoAcervo = config ? config.tipo : ($('#tipo_registro').val() || 'general');

  // Limpiar tabla antes de agregar nuevos datos
  tabla.innerHTML = "";

  // Mostrar información de la paginación si existe
  if (pagination) {
    console.log(`Mostrando página ${pagination.current_page} de ${pagination.total_pages}`);
    console.log(`Total de registros: ${pagination.total}`);
  }

  // Mostrar mensaje si no hay resultados
  if (piezas.length === 0) {
    const fila = document.createElement("tr");
    fila.innerHTML = `
      <td colspan="6" class="text-center py-4">
        <i class='bx bx-search-alt bx-lg text-muted'></i>
        <p class="text-muted mt-2">No se encontraron registros</p>
      </td>
    `;
    tabla.appendChild(fila);
    return;
  }

  // Actualizar encabezados de la tabla dinámicamente según el tipo de acervo
  const headerTabla = document.querySelector("#tabla-acervo thead");
  if (headerTabla) {
    if (tipoAcervo === 'arqueologico') {
      headerTabla.innerHTML = `
        <tr>
          <th>Imagen</th>
          <th>Nombre</th>
          <th>Código Interno</th>
          <th>No. INAH</th>
          <th>Descripción</th>
          <th>Acción</th>
        </tr>
      `;
    } else if (tipoAcervo === 'numismatica') {
      headerTabla.innerHTML = `
        <tr>
          <th>Imagen</th>
          <th>Denominación</th>
          <th>Código Interno</th>
          <th>Ubicación Física</th>
          <th>Material</th>
          <th>Acción</th>
        </tr>
      `;
    } else {
      headerTabla.innerHTML = `
        <tr>
          <th>Imagen</th>
          <th>Nombre</th>
          <th>Código Interno</th>
          <th>Autor</th>
          <th>Descripción</th>
          <th>Acción</th>
        </tr>
      `;
    }
  }

  const permisos = (window.permisosAcervo && window.permisosAcervo[tipoAcervo])
    ? window.permisosAcervo[tipoAcervo]
    : { editar: false, eliminar: false };

  const puedeEditar = Boolean(permisos.editar);
  const puedeEliminar = Boolean(permisos.eliminar);

  piezas.forEach((pieza) => {
    const fila = document.createElement("tr");
    const codigoTxt = pieza.codigo_interno || '-';
    const autorTxt = pieza.autor || '-';

    let opcionesDropdown = `
      <li><a class="dropdown-item btn-ver" href="javascript:void(0);" data-id="${pieza.id}" data-tipo="${tipoAcervo}"> <i class='bx text-info bx__iconmenu bx-eye-alt'></i> Ver</a></li>
    `;

    if (puedeEditar) {
      opcionesDropdown += `
        <li><a class="dropdown-item btn-editar" href="javascript:void(0);" data-id="${pieza.id}"><i class='bx text-warning bx__iconmenu bx-pencil-circle'></i> Editar</a></li>
      `;
    }

    opcionesDropdown += `
      <li><a class="dropdown-item btn-ficha" href="javascript:void(0);" data-id="${pieza.id}" data-tipo="${tipoAcervo}" data-nombre="${escapeHtmlAcervo(pieza.nombre || '')}" data-codigo="${escapeHtmlAcervo(codigoTxt || '')}"><i class='bx text-success bx__iconmenu bx-file'></i> Ficha Técnica</a></li>
    `;

    if (puedeEliminar) {
      opcionesDropdown += `
        <hr class="dropdown-divider">
        <li><a class="dropdown-item btn-eliminar" href="javascript:void(0);" data-id="${pieza.id}"><i class='bx text-danger bx__iconmenu bx-trash'></i> Eliminar</a></li>
      `;
    }

    fila.innerHTML = `
        <td><img src="${pieza.image}" alt="${pieza.nombre}" class="img__miniatura" /></td>
        <td>${pieza.nombre || '-'}</td>
        <td>${codigoTxt}</td>
        <td>${autorTxt}</td>
        <td>${pieza.descripcion || '-'}</td>
        <td>
          <div class="dropdown">
            <button class="btn btn__actions btn-sm btn-outline-primary" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Acciones">
              <i class='bx bx-caret-down'></i> 
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
              ${opcionesDropdown}
            </ul>
          </div>
        </td>
      `;
    tabla.appendChild(fila);
  });

  // Delegación de eventos para Ver, Editar, Ficha Técnica y Eliminar
  tabla.querySelectorAll('.btn-ver').forEach(btn => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      const id = this.getAttribute('data-id');
      const tipo = this.getAttribute('data-tipo') || tipoAcervo;
      abrirModalVerPieza(id, tipo);
    });
  });

  tabla.querySelectorAll('.btn-ficha').forEach(btn => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      const id = this.getAttribute('data-id');
      const tipo = this.getAttribute('data-tipo') || tipoAcervo;
      const nombre = this.getAttribute('data-nombre') || '';
      const codigo = this.getAttribute('data-codigo') || '';
      abrirVisorFichaTecnica(id, tipo, nombre, codigo);
    });
  });

  if (puedeEliminar) {
    tabla.querySelectorAll('.btn-eliminar').forEach(btn => {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        const id = this.getAttribute('data-id');

        Swal.fire({
          title: '¿Estás seguro?',
          text: 'Esta acción eliminará el registro seleccionado de forma permanente.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#e74a3b',
          cancelButtonColor: '#858796',
          confirmButtonText: '<i class="fas fa-trash me-1"></i> Sí, eliminar',
          cancelButtonText: 'Cancelar',
          customClass: {
            confirmButton: 'btn btn-danger px-4',
            cancelButton: 'btn btn-secondary px-4'
          },
          buttonsStyling: false
        }).then((result) => {
          if (result.isConfirmed) {
            eliminarPieza(id, tipoAcervo);
          }
        });
      });
    });
  }

  if (puedeEditar) {
    if (tipoAcervo === 'general') {
      tabla.querySelectorAll('.btn-editar').forEach(btn => {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          const id = this.getAttribute('data-id');
          abrirModalEditarPieza(id, 'general');
        });
      });
    } else if (tipoAcervo === 'arqueologico') {
      tabla.querySelectorAll('.btn-editar').forEach(btn => {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          const id = this.getAttribute('data-id');
          abrirModalEditarPiezaArq(id);
        });
      });
    } else if (tipoAcervo === 'numismatica') {
      tabla.querySelectorAll('.btn-editar').forEach(btn => {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          const id = this.getAttribute('data-id');
          abrirModalEditarPiezaNum(id);
        });
      });
    }
  }
}

function setSelectValueOrAppend(selectId, value) {
  const select = $(selectId);
  if (!select.length) return;

  const valToSet = (value !== null && value !== undefined) ? String(value).trim() : '';

  if (valToSet === '') {
    select.val('');
    return;
  }

  let exists = false;
  select.find('option').each(function() {
    if ($(this).val() === valToSet) {
      exists = true;
      return false; // break
    }
  });

  if (!exists) {
    select.append(new Option(valToSet, valToSet));
  }

  select.val(valToSet);
}

function setUbicacionFisicaSelect(selectSelector, containerOtroSelector, inputOtroSelector, valorUbi) {
  const select = $(selectSelector);
  const container = $(containerOtroSelector);
  const input = $(inputOtroSelector);
  valorUbi = (valorUbi || '').trim();

  let encontrada = false;
  select.find('option').each(function () {
    const val = $(this).val();
    if (val && val !== 'Otro' && val.toLowerCase() === valorUbi.toLowerCase()) {
      encontrada = true;
      select.val(val);
      return false;
    }
  });

  if (encontrada) {
    container.hide();
    input.val('').prop('required', false);
  } else if (valorUbi !== '') {
    select.val('Otro');
    container.show();
    input.val(valorUbi).prop('required', true);
  } else {
    select.val('');
    container.hide();
    input.val('').prop('required', false);
  }
}

$(document).on('change', '.select-editar-ubicacion_fisica', function () {
  const modal = $(this).closest('.modal');
  const containerOtro = modal.find('[id*="ubicacion_otro"]');
  const inputOtro = modal.find('[id*="ubicacion_fisica_otro"]');
  if ($(this).val() === 'Otro') {
    containerOtro.slideDown(200);
    inputOtro.prop('required', true).focus();
  } else {
    containerOtro.slideUp(200);
    inputOtro.prop('required', false).val('');
  }
});

$(document).on('change', 'input[name="editar_tipo_dimension"]', function () {
  const tipo = $('input[name="editar_tipo_dimension"]:checked').val();
  if (tipo === 'tridimensional') {
    $('#container-editar-cm').hide();
    $('#editar-cm').val('');
    $('#container-editar-medidas').show();
  } else {
    $('#container-editar-cm').show();
    $('#container-editar-medidas').hide();
    $('#editar-medidas').val('');
  }
});

$(document).on('change', '#editar-tipo', function () {
  const val = $(this).val();
  const tridimensionales = ['Escultura', 'Mobiliario', 'Cerámica', 'Objeto', 'Otro'];
  const bidimensionales = ['Pintura', 'Dibujo', 'Grabado', 'Fotografía', 'Acuarela', 'Textil'];
  if (tridimensionales.includes(val)) {
    $('#editar_dimension_tridimensional').prop('checked', true).trigger('change');
  } else if (bidimensionales.includes(val)) {
    $('#editar_dimension_bidimensional').prop('checked', true).trigger('change');
  }
});

$(document).on('change', 'input[name="editar_tipo_dimension_num"]', function () {
  const tipo = $('input[name="editar_tipo_dimension_num"]:checked').val();
  if (tipo === 'bidimensional') {
    $('#container-editar-num-cm').show();
    $('#container-editar-num-medidas').hide();
    $('#editar-num-medidas').val('');
  } else {
    $('#container-editar-num-cm').hide();
    $('#editar-num-cm').val('');
    $('#container-editar-num-medidas').show();
  }
});

$(document).on('change', '#editar-num-tipo_obra', function () {
  const val = $(this).val();
  const bidimensionales = ['Billetes o notafilia', 'Filatelia', 'Loterofilia', 'Acciones', 'Documentos fiduciarios', 'Sellos'];
  const tridimensionales = ['Monedas', 'Medallística', 'Tlacos', 'Condecoraciones', 'Otro'];
  if (bidimensionales.includes(val)) {
    $('#editar_num_dimension_bidimensional').prop('checked', true).trigger('change');
  } else if (tridimensionales.includes(val)) {
    $('#editar_num_dimension_tridimensional').prop('checked', true).trigger('change');
  }
});

function abrirModalEditarPiezaNum(id, esCorreccion = false) {
  const permisos = (window.permisosAcervo && window.permisosAcervo.numismatica)
    ? window.permisosAcervo.numismatica
    : { editar: false, eliminar: false };
  if (!permisos.editar && !esCorreccion && !(window.currentUser && window.currentUser.isAdmin)) {
    toastr.error('No tienes permisos para editar piezas de acervo numismático.', 'Acceso Denegado');
    return;
  }

  let formData = new FormData();
  formData.append('id', id);
  formData.append('csrf', Bee.csrf);

  $.ajax({
    url: 'admin/acervo_numismatica_get_by_id',
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200 && resp.data) {
        const pieza = resp.data;

        $('#editar-num-id').val(pieza.id_acervo_numismatica || pieza.id || '');
        setRadioControlEdicion('editar_num_es_sicopa', pieza.es_sicopa);
        $('#editar-num-codigo_interno').val(pieza.codigo_interno || '');
        $('#editar-num-no_inventario').val(pieza.no_inventario || '');
        setSelectValueOrAppend('#editar-num-tipo_obra', pieza.tipo_obra);
        $('#editar-num-ensayador').val(pieza.ensayador || '');
        $('#editar-num-denominacion').val(pieza.denominacion || '');
        if (typeof window.restaurarSelectEdicion === 'function') {
          window.restaurarSelectEdicion('#editar-num-tecnica');
          window.restaurarSelectEdicion('#editar-num-material');
        }
        setSelectValueOrAppend('#editar-num-tecnica', pieza.tecnica);
        setSelectValueOrAppend('#editar-num-material', pieza.material);
        if (typeof window.aplicarFiltroInicialEdicionNumismatica === 'function') {
          window.aplicarFiltroInicialEdicionNumismatica();
        }
        setSelectValueOrAppend('#editar-num-fecha_epoca', pieza.fecha_epoca);

        // Lógica de dimensiones para Numismática
        const bidimensionalesNum = ['Billetes o notafilia', 'Filatelia', 'Loterofilia', 'Acciones', 'Documentos fiduciarios', 'Sellos'];
        if (pieza.medidas && pieza.medidas.trim() !== '') {
          $('#editar_num_dimension_tridimensional').prop('checked', true).trigger('change');
          $('#editar-num-medidas').val(pieza.medidas);
          $('#editar-num-cm').val('');
        } else if (pieza.cm && pieza.cm.trim() !== '') {
          $('#editar_num_dimension_bidimensional').prop('checked', true).trigger('change');
          $('#editar-num-cm').val(pieza.cm);
          $('#editar-num-medidas').val('');
        } else if (bidimensionalesNum.includes(pieza.tipo_obra)) {
          $('#editar_num_dimension_bidimensional').prop('checked', true).trigger('change');
          $('#editar-num-cm').val(pieza.dimensiones || '');
          $('#editar-num-medidas').val('');
        } else {
          $('#editar_num_dimension_tridimensional').prop('checked', true).trigger('change');
          $('#editar-num-medidas').val(pieza.dimensiones || '');
          $('#editar-num-cm').val('');
        }
        $('#editar-num-dimensiones').val(pieza.dimensiones || '');

        setUbicacionFisicaSelect('#editar-num-ubicacion_fisica', '#container-editar-num-ubicacion_otro', '#editar-num-ubicacion_fisica_otro', pieza.ubicacion_fisica);
        $('#editar-num-ubicacion_topografica').val(pieza.ubicacion_topografica || '');
        setSelectValueOrAppend('#editar-num-estado_conservacion', pieza.estado_conservacion);
        $('#editar-num-observaciones').val(pieza.observaciones || '');
        $('#editar-num-descripcion_cara_a').val(pieza.descripcion_cara_a || '');
        $('#editar-num-descripcion_cara_b').val(pieza.descripcion_cara_b || '');
        $('#editar-num-fotografia_actual').val(pieza.fotografia || '');

        const fotografiaUrlNum = pieza.fotografia_url || (pieza.fotografia ? `assets/uploads/${pieza.fotografia}` : '');
        if (typeof window.mostrarPreviewEdicionFotografiaNum === 'function') {
          window.mostrarPreviewEdicionFotografiaNum(fotografiaUrlNum, pieza.fotografia || 'Imagen cargada');
        }

        const inputFotografiaNum = document.getElementById('editar-num-fotografia');
        if (inputFotografiaNum) {
          inputFotografiaNum.value = '';
        }
        cargarEstadoDocumentoPdfEdicion('editar-num', pieza.documento_respaldo);

        const modalEl = document.getElementById('modalEditarPiezaNum');
        if (!modalEl) {
          toastr.error('No se pudo encontrar el formulario de edición numismático.', 'Error');
          return;
        }
        aplicarResaltadoCorreccionesEdicion(modalEl, pieza);
        const modalNum = new bootstrap.Modal(modalEl);
        modalNum.show();
      } else {
        toastr.error('No se pudo obtener la información de la pieza numismática', 'Error');
      }
    },
    error: function () {
      toastr.error('Error de red al obtener la pieza numismática', 'Error');
    }
  });
}

function abrirModalEditarPiezaArq(id, esCorreccion = false) {
  const permisos = (window.permisosAcervo && window.permisosAcervo.arqueologico)
    ? window.permisosAcervo.arqueologico
    : { editar: false, eliminar: false };
  if (!permisos.editar && !esCorreccion && !(window.currentUser && window.currentUser.isAdmin)) {
    toastr.error('No tienes permisos para editar piezas de acervo arqueológico.', 'Acceso Denegado');
    return;
  }

  let formData = new FormData();
  formData.append('id', id);
  formData.append('csrf', Bee.csrf);

  $.ajax({
    url: 'admin/acervo_arq_get_by_id',
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200 && resp.data) {
        const pieza = resp.data;

        $('#editar-arq-id').val(pieza.id_acervo_arq || pieza.id || '');
        setRadioControlEdicion('editar_arq_es_sicopa', pieza.es_sicopa);
        $('#editar-arq-codigo_interno').val(pieza.codigo_interno || '');
        $('#editar-arq-no_inventario_scyt').val(pieza.no_inventario_scyt || '');
        $('#editar-arq-no_registro_inah').val(pieza.no_registro_inah || '');
        $('#editar-arq-otros').val(pieza.otros || '');
        $('#editar-arq-nombre_titulo_pieza').val(pieza.nombre_titulo_pieza || '');
        $('#editar-arq-numero_pieza_por_lote').val(pieza.numero_pieza_por_lote || '');
        setSelectValueOrAppend('#editar-arq-epoca', pieza.epoca);
        $('#editar-arq-procedencia').val(pieza.procedencia || '');
        if (typeof window.restaurarSelectEdicion === 'function') {
          window.restaurarSelectEdicion('#editar-arq-material');
          window.restaurarSelectEdicion('#editar-arq-tecnica_manufactura');
          window.restaurarSelectEdicion('#editar-arq-tecnica_decorativa');
        }
        setSelectValueOrAppend('#editar-arq-material', pieza.material);
        $('#editar-arq-medidas').val(pieza.medidas || '');
        $('#editar-arq-forma').val(pieza.forma || '');
        setSelectValueOrAppend('#editar-arq-tecnica_manufactura', pieza.tecnica_manufactura);
        setSelectValueOrAppend('#editar-arq-tecnica_decorativa', pieza.tecnica_decorativa);
        if (typeof window.aplicarFiltroInicialEdicionArqueologico === 'function') {
          window.aplicarFiltroInicialEdicionArqueologico();
        }
        $('#editar-arq-obtencion').val(pieza.obtencion || '');
        setUbicacionFisicaSelect('#editar-arq-ubicacion_fisica', '#container-editar-arq-ubicacion_otro', '#editar-arq-ubicacion_fisica_otro', pieza.ubicacion_fisica);
        $('#editar-arq-ubicacion_topografica').val(pieza.ubicacion_topografica || '');
        setSelectValueOrAppend('#editar-arq-estado_conservacion', pieza.estado_conservacion);
        $('#editar-arq-observaciones').val(pieza.observaciones || '');
        $('#editar-arq-descripcion').val(pieza.descripcion || '');
        $('#editar-arq-representacion').val(pieza.representacion || '');
        $('#editar-arq-fotografia_actual').val(pieza.fotografia || '');

        const fotografiaUrlArq = pieza.fotografia_url || (pieza.fotografia ? `assets/uploads/${pieza.fotografia}` : '');
        if (typeof window.mostrarPreviewEdicionFotografiaArq === 'function') {
          window.mostrarPreviewEdicionFotografiaArq(fotografiaUrlArq, pieza.fotografia || 'Imagen cargada');
        }

        const inputFotografiaArq = document.getElementById('editar-arq-fotografia');
        if (inputFotografiaArq) {
          inputFotografiaArq.value = '';
        }
        cargarEstadoDocumentoPdfEdicion('editar-arq', pieza.documento_respaldo);

        const modalEl = document.getElementById('modalEditarPiezaArq');
        if (!modalEl) {
          toastr.error('No tienes permisos para editar piezas de acervo arqueológico.', 'Acceso Denegado');
          return;
        }
        aplicarResaltadoCorreccionesEdicion(modalEl, pieza);
        const modalArq = new bootstrap.Modal(modalEl);
        modalArq.show();
      } else {
        toastr.error('No se pudo obtener la información de la pieza arqueológica', 'Error');
      }
    },
    error: function () {
      toastr.error('Error de red al obtener la pieza arqueológica', 'Error');
    }
  });
}

// Abre el modal de visualización de detalles (Solo Lectura)
function abrirModalVerPieza(id, tipoAcervo = 'general') {
  let formData = new FormData();
  formData.append('id', id);
  formData.append('csrf', Bee.csrf);

  const config = obtenerConfiguracionAcervo(tipoAcervo);

  $.ajax({
    url: config.getByIdUrl,
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200 && resp.data) {
        const pieza = resp.data;

        // Ocultar todas las secciones
        $('#ver-seccion-general, #ver-seccion-arq, #ver-seccion-num').hide();

        const imgUrl = pieza.fotografia_url || (pieza.fotografia ? `assets/uploads/${pieza.fotografia}` : '');

        if (tipoAcervo === 'arqueologico') {
          $('#modalVerPiezaLabel').html('<i class="bx bx-show me-2"></i>Ver Pieza Arqueológica');

          if (imgUrl) {
            $('#ver-arq-imagen').attr('src', imgUrl).show();
            $('#ver-arq-no-imagen').hide();
          } else {
            $('#ver-arq-imagen').attr('src', '').hide();
            $('#ver-arq-no-imagen').show();
          }

          $('#ver-arq-codigo_interno').text(pieza.codigo_interno || '-');
          actualizarBadgeControlVer('#ver-arq-es_sicopa', pieza.es_sicopa);
          $('#ver-arq-no_inventario_scyt').text(pieza.no_inventario_scyt || '-');
          $('#ver-arq-no_registro_inah').text(pieza.no_registro_inah || '-');
          $('#ver-arq-otros').text(pieza.otros || '-');
          $('#ver-arq-nombre_titulo_pieza').text(pieza.nombre_titulo_pieza || '-');
          $('#ver-arq-numero_pieza_por_lote').text(pieza.numero_pieza_por_lote || '-');

          $('#ver-arq-epoca').text(pieza.epoca || '-');
          $('#ver-arq-procedencia').text(pieza.procedencia || '-');
          $('#ver-arq-obtencion').text(pieza.obtencion || '-');

          $('#ver-arq-tecnica_manufactura').text(pieza.tecnica_manufactura || '-');
          $('#ver-arq-tecnica_decorativa').text(pieza.tecnica_decorativa || '-');
          $('#ver-arq-material').text(pieza.material || '-');
          $('#ver-arq-forma').text(pieza.forma || '-');
          $('#ver-arq-medidas').text(pieza.medidas || '-');

          $('#ver-arq-ubicacion_fisica').text(pieza.ubicacion_fisica || '-');
          $('#ver-arq-ubicacion_topografica').text(pieza.ubicacion_topografica || '-');
          $('#ver-arq-estado_conservacion').text(pieza.estado_conservacion || '-');

          $('#ver-arq-descripcion').text(pieza.descripcion || '-');
          $('#ver-arq-representacion').text(pieza.representacion || '-');
          $('#ver-arq-observaciones').text(pieza.observaciones || '-');

          $('#ver-seccion-arq').show();

        } else if (tipoAcervo === 'numismatica') {
          $('#modalVerPiezaLabel').html('<i class="bx bx-show me-2"></i>Ver Pieza Numismática');

          if (imgUrl) {
            $('#ver-num-imagen').attr('src', imgUrl).show();
            $('#ver-num-no-imagen').hide();
          } else {
            $('#ver-num-imagen').attr('src', '').hide();
            $('#ver-num-no-imagen').show();
          }

          $('#ver-num-codigo_interno').text(pieza.codigo_interno || '-');
          actualizarBadgeControlVer('#ver-num-es_sicopa', pieza.es_sicopa);
          $('#ver-num-no_inventario').text(pieza.no_inventario || '-');
          $('#ver-num-tipo_obra').text(pieza.tipo_obra || '-');

          $('#ver-num-denominacion').text(pieza.denominacion || '-');
          $('#ver-num-ensayador').text(pieza.ensayador || '-');
          $('#ver-num-fecha_epoca').text(pieza.fecha_epoca || '-');
          $('#ver-num-tecnica').text(pieza.tecnica || '-');
          $('#ver-num-material').text(pieza.material || '-');

          // Lógica de dimensiones para Numismática en visualización
          const bidimensionalesNum = ['Billetes o notafilia', 'Filatelia', 'Loterofilia', 'Acciones', 'Documentos fiduciarios', 'Sellos'];
          let esTridimensional = true;

          if (pieza.medidas && pieza.medidas.trim() !== '') {
            esTridimensional = true;
          } else if (pieza.cm && pieza.cm.trim() !== '') {
            esTridimensional = false;
          } else if (bidimensionalesNum.includes(pieza.tipo_obra)) {
            esTridimensional = false;
          } else {
            esTridimensional = true;
          }

          const cmVal = pieza.cm || (!esTridimensional ? (pieza.dimensiones || '') : '');
          const medidasVal = pieza.medidas || (esTridimensional ? (pieza.dimensiones || '') : '');

          if (esTridimensional) {
            $('#ver-num-tipo_dimension_badge')
              .removeClass('bg-info')
              .addClass('bg-primary')
              .text('Tridimensional');
          } else {
            $('#ver-num-tipo_dimension_badge')
              .removeClass('bg-primary')
              .addClass('bg-info')
              .text('Bidimensional');
          }

          $('#ver-num-cm').text(cmVal || '-');
          $('#ver-num-medidas').text(medidasVal || '-');
          $('#ver-num-dimensiones').val(pieza.dimensiones || (esTridimensional ? medidasVal : cmVal) || '-');

          $('#ver-num-ubicacion_fisica').text(pieza.ubicacion_fisica || '-');
          $('#ver-num-ubicacion_topografica').text(pieza.ubicacion_topografica || '-');
          $('#ver-num-estado_conservacion').text(pieza.estado_conservacion || '-');

          $('#ver-num-descripcion_cara_a').text(pieza.descripcion_cara_a || '-');
          $('#ver-num-descripcion_cara_b').text(pieza.descripcion_cara_b || '-');
          $('#ver-num-observaciones').text(pieza.observaciones || '-');

          $('#ver-seccion-num').show();

        } else {
          // General
          $('#modalVerPiezaLabel').html('<i class="bx bx-show me-2"></i>Ver Pieza de Acervo General');

          if (imgUrl) {
            $('#ver-gen-imagen').attr('src', imgUrl).show();
            $('#ver-gen-no-imagen').hide();
          } else {
            $('#ver-gen-imagen').attr('src', '').hide();
            $('#ver-gen-no-imagen').show();
          }

          $('#ver-gen-codigo_interno').text(pieza.codigo_interno || '-');
          actualizarBadgeControlVer('#ver-gen-es_sicopa', pieza.es_sicopa);
          $('#ver-gen-no_inventario').text(pieza.no_inventario || '-');
          $('#ver-gen-nombre').text(pieza.nombre_titulo_pieza || pieza.nombre || '-');

          $('#ver-gen-autor').text(pieza.autor || '-');
          $('#ver-gen-anio').text(pieza.anio || '-');
          $('#ver-gen-epoca').text(pieza.epoca || '-');

          $('#ver-gen-tecnica').text(pieza.tecnica || '-');
          $('#ver-gen-origen').text(pieza.origen || '-');
          $('#ver-gen-material').text(pieza.material || '-');
          $('#ver-gen-cm').text(pieza.cm || '-');
          $('#ver-gen-medidas').text(pieza.medidas || '-');
          $('#ver-gen-lote').text(pieza.lote || '-');
          $('#ver-gen-peso').text(pieza.peso || '-');
          $('#ver-gen-tipo').text(pieza.tipo || '-');

          $('#ver-gen-ubicacion_fisica').text(pieza.ubicacion_fisica || '-');
          $('#ver-gen-ubicacion_topografica').text(pieza.ubicacion_topografica || '-');
          $('#ver-gen-estado_conservacion').text(pieza.estado_conservacion || '-');

          $('#ver-gen-descripcion').text(pieza.descripcion || '-');
          $('#ver-gen-observaciones').text(pieza.observaciones || '-');

          $('#ver-seccion-general').show();
        }

        // Mostrar documento PDF de respaldo opcional (compra, donación, etc.) si existe
        const docRel = (pieza.documento_respaldo || '').trim();
        if (docRel) {
          const docUrl = `assets/uploads/${docRel.replace(/^\/+/, '')}`;
          const docNombre = docRel.split('/').pop() || 'documento_respaldo.pdf';
          $('#ver-doc-nombre-archivo').text(docNombre);
          $('#ver-doc-btn-ver').attr('href', docUrl);
          $('#ver-doc-btn-descargar').attr('href', docUrl).attr('download', docNombre);
          $('#ver-doc-con-archivo').removeClass('d-none');
          $('#ver-doc-sin-archivo').addClass('d-none');
        } else {
          $('#ver-doc-nombre-archivo').text('');
          $('#ver-doc-btn-ver').attr('href', '#');
          $('#ver-doc-btn-descargar').attr('href', '#');
          $('#ver-doc-con-archivo').addClass('d-none');
          $('#ver-doc-sin-archivo').removeClass('d-none');
        }

        // Configurar botón de Ficha Técnica PDF en el footer del modal Ver
        const $btnVerFicha = $('#btn-ver-abrir-ficha');
        if ($btnVerFicha.length) {
          const tituloPiezaVer = pieza.nombre_titulo_pieza || pieza.denominacion || pieza.nombre || '';
          const codigoPiezaVer = pieza.codigo_interno || '';
          $btnVerFicha.show().off('click').on('click', function () {
            abrirVisorFichaTecnica(id, tipoAcervo, tituloPiezaVer, codigoPiezaVer);
          });
        }

        const modalVerEl = document.getElementById('modalVerPieza');
        if (modalVerEl) {
          const modalVer = bootstrap.Modal.getOrCreateInstance(modalVerEl);
          modalVer.show();
        }
      } else {
        toastr.error('No se pudo obtener la información de la pieza', 'Error');
      }
    },
    error: function () {
      toastr.error('Error de red al consultar la pieza', 'Error');
    }
  });
}

// =========================================================================
// VISOR MODAL DE FICHA TÉCNICA OFICIAL (CARGA ÚNICA + DESCARGA INSTANTÁNEA)
// =========================================================================
let fichaPdfBlobUrl = null;
let fichaPdfAbortController = null;

function limpiarEstadoVisorFichaTecnica() {
  if (fichaPdfAbortController) {
    try { fichaPdfAbortController.abort(); } catch (e) {}
    fichaPdfAbortController = null;
  }
  if (fichaPdfBlobUrl) {
    try { URL.revokeObjectURL(fichaPdfBlobUrl); } catch (e) {}
    fichaPdfBlobUrl = null;
  }
}

function abrirVisorFichaTecnica(id, tipoAcervo = 'general', tituloPieza = '', codigoInterno = '') {
  if (!id) {
    toastr.warning('No se identificó el registro de la pieza.');
    return;
  }

  limpiarEstadoVisorFichaTecnica();

  const tipo = tipoAcervo || 'general';
  const inlineUrl = `admin/ficha_tecnica?id=${encodeURIComponent(id)}&tipo_acervo=${encodeURIComponent(tipo)}`;
  const downloadUrl = `${inlineUrl}&download=1`;
  const filename = `ficha_tecnica_${tipo}_${id}.pdf`;

  const codigoBadge = (codigoInterno && codigoInterno !== '-')
    ? ` &bull; <span class="font-monospace text-warning">${escapeHtmlAcervo(codigoInterno)}</span>`
    : '';
  const tituloTexto = (tituloPieza && tituloPieza !== '-')
    ? ` &bull; <small class="text-white-50">${escapeHtmlAcervo(tituloPieza)}</small>`
    : '';

  $('#visor-ficha-titulo').html(`Ficha Técnica Oficial${codigoBadge}${tituloTexto}`);

  const $btnDescargar = $('#btn-descargar-ficha-visor');
  const $btnPestana = $('#btn-abrir-ficha-pestana');
  $btnDescargar
    .attr('href', downloadUrl)
    .attr('download', filename)
    .addClass('disabled')
    .attr('aria-disabled', 'true');
  $btnPestana.attr('href', inlineUrl);

  // Mostrar spinner overlay mientras se obtiene el PDF y limpiar iframe previo
  $('#visor-ficha-loading').removeClass('d-none');

  const $iframe = $('#visor-ficha-iframe');
  $iframe.off('load').attr('src', '');

  const modalEl = document.getElementById('modalVisorFichaTecnica');
  if (modalEl) {
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();
  }

  // Descargar el PDF una sola vez en memoria (Blob) para vista previa + descarga instantánea sin doble generación
  const controller = new AbortController();
  fichaPdfAbortController = controller;

  fetch(inlineUrl, {
    method: 'GET',
    credentials: 'same-origin',
    signal: controller.signal
  })
    .then(async function (response) {
      if (!response.ok) {
        throw new Error(`Error HTTP ${response.status}`);
      }
      const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
      if (!contentType.includes('application/pdf')) {
        throw new Error('La respuesta recibida no es un documento PDF válido.');
      }
      return response.blob();
    })
    .then(function (blob) {
      if (controller.signal.aborted) return;

      fichaPdfBlobUrl = URL.createObjectURL(blob);

      // Apuntar botón de descarga y nueva pestaña al mismo Blob ya cargado (0 ms de espera al descargar)
      $btnDescargar
        .attr('href', fichaPdfBlobUrl)
        .attr('download', filename)
        .removeClass('disabled')
        .removeAttr('aria-disabled');
      $btnPestana.attr('href', fichaPdfBlobUrl);

      $iframe.one('load', function () {
        $('#visor-ficha-loading').addClass('d-none');
      });
      $iframe.attr('src', fichaPdfBlobUrl);

      // Respaldo para navegadores donde el visor nativo de PDF tarda en disparar onload sobre blob:
      setTimeout(function () {
        if (!controller.signal.aborted) {
          $('#visor-ficha-loading').addClass('d-none');
        }
      }, 300);
    })
    .catch(function (err) {
      if (err && err.name === 'AbortError') return;
      console.error('Error al cargar la ficha técnica PDF:', err);
      $('#visor-ficha-loading').addClass('d-none');
      $btnDescargar.removeClass('disabled').removeAttr('aria-disabled');
      toastr.error('No se pudo generar la ficha técnica PDF. Intenta nuevamente.', 'Error');
    });
}

// Limpiar visor de ficha técnica al cerrar modal y preservar scroll en modal Ver si está abierto
document.addEventListener('DOMContentLoaded', function () {
  const modalFichaEl = document.getElementById('modalVisorFichaTecnica');
  if (modalFichaEl) {
    modalFichaEl.addEventListener('hidden.bs.modal', function () {
      limpiarEstadoVisorFichaTecnica();
      $('#visor-ficha-iframe').off('load').attr('src', '');
      $('#visor-ficha-loading').removeClass('d-none');
      $('#btn-descargar-ficha-visor').removeClass('disabled').removeAttr('aria-disabled');
      if ($('#modalVerPieza').hasClass('show')) {
        $('body').addClass('modal-open');
      }
    });
  }
});

// Abre el modal de edición y rellena los campos
function abrirModalEditarPieza(id, tipoAcervo = 'general', esCorreccion = false) {
  const permisos = (window.permisosAcervo && window.permisosAcervo[tipoAcervo])
    ? window.permisosAcervo[tipoAcervo]
    : { editar: false, eliminar: false };
  if (!permisos.editar && !esCorreccion && !(window.currentUser && window.currentUser.isAdmin)) {
    toastr.error('No tienes permisos para editar piezas de este acervo.', 'Acceso Denegado');
    return;
  }

  // Petición AJAX para obtener todos los datos de la pieza
  let formData = new FormData();
  formData.append('id', id);
  formData.append('csrf', Bee.csrf);

  const config = obtenerConfiguracionAcervo(tipoAcervo);

  $.ajax({
    url: config.getByIdUrl,
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200 && resp.data) {
        const pieza = resp.data;
        if (tipoAcervo === 'arqueologico') {
          $('#editar-arq-id').val(pieza.id_acervo_arq);
          setRadioControlEdicion('editar_arq_es_sicopa', pieza.es_sicopa);
          $('#editar-arq-codigo_interno').val(pieza.codigo_interno);
          $('#editar-arq-no_inventario_scyt').val(pieza.no_inventario_scyt);
          $('#editar-arq-no_registro_inah').val(pieza.no_registro_inah);
          $('#editar-arq-otros').val(pieza.otros);
          $('#editar-arq-nombre_titulo_pieza').val(pieza.nombre_titulo_pieza);
          $('#editar-arq-numero_pieza_por_lote').val(pieza.numero_pieza_por_lote);
          $('#editar-arq-epoca').val(pieza.epoca);
          $('#editar-arq-procedencia').val(pieza.procedencia);
          if (typeof window.restaurarSelectEdicion === 'function') {
            window.restaurarSelectEdicion('#editar-arq-material');
            window.restaurarSelectEdicion('#editar-arq-tecnica_manufactura');
            window.restaurarSelectEdicion('#editar-arq-tecnica_decorativa');
          }
          setSelectValueOrAppend('#editar-arq-material', pieza.material);
          $('#editar-arq-medidas').val(pieza.medidas);
          $('#editar-arq-forma').val(pieza.forma);
          setSelectValueOrAppend('#editar-arq-tecnica_manufactura', pieza.tecnica_manufactura);
          setSelectValueOrAppend('#editar-arq-tecnica_decorativa', pieza.tecnica_decorativa);
          if (typeof window.aplicarFiltroInicialEdicionArqueologico === 'function') {
            window.aplicarFiltroInicialEdicionArqueologico();
          }
          $('#editar-arq-obtencion').val(pieza.obtencion);
          setUbicacionFisicaSelect('#editar-arq-ubicacion_fisica', '#container-editar-arq-ubicacion_otro', '#editar-arq-ubicacion_fisica_otro', pieza.ubicacion_fisica);
          $('#editar-arq-ubicacion_topografica').val(pieza.ubicacion_topografica || '');
          $('#editar-arq-estado_conservacion').val(pieza.estado_conservacion);
          $('#editar-arq-observaciones').val(pieza.observaciones);
          $('#editar-arq-descripcion').val(pieza.descripcion);
          $('#editar-arq-representacion').val(pieza.representacion);
          $('#editar-arq-fotografia_actual').val(pieza.fotografia || '');

          const fotografiaUrlArq = pieza.fotografia_url || (pieza.fotografia ? `assets/uploads/${pieza.fotografia}` : '');
          if (typeof window.mostrarPreviewEdicionFotografiaArq === 'function') {
            window.mostrarPreviewEdicionFotografiaArq(fotografiaUrlArq, pieza.fotografia || 'Imagen cargada');
          }

          const inputFotografiaArq = document.getElementById('editar-arq-fotografia');
          if (inputFotografiaArq) {
            inputFotografiaArq.value = '';
          }
          cargarEstadoDocumentoPdfEdicion('editar-arq', pieza.documento_respaldo);

          const modalArqEl = document.getElementById('modalEditarPiezaArq');
          aplicarResaltadoCorreccionesEdicion(modalArqEl, pieza);
          const modalArq = new bootstrap.Modal(modalArqEl);
          modalArq.show();
          return;
        }

        $('#editar-id').val(pieza.id_acervo_general);
        setRadioControlEdicion('editar_es_sicopa', pieza.es_sicopa);
        $('#editar-codigo_interno').val(pieza.codigo_interno);
        $('#editar-no_inventario').val(pieza.no_inventario);
        $('#editar-nombre').val(pieza.nombre_titulo_pieza);
        
        // Dimensiones: Bidimensional (cm) vs Tridimensional (medidas)
        if (pieza.medidas && pieza.medidas.trim() !== '') {
          $('#editar_dimension_tridimensional').prop('checked', true).trigger('change');
          $('#editar-medidas').val(pieza.medidas);
          $('#editar-cm').val('');
        } else {
          $('#editar_dimension_bidimensional').prop('checked', true).trigger('change');
          $('#editar-cm').val(pieza.cm || '');
          $('#editar-medidas').val('');
        }

        $('#editar-materia').val(pieza.materia || '');
        $('#editar-autor').val(pieza.autor);
        $('#editar-fecha').val(pieza.anio);
        setSelectValueOrAppend('#editar-epoca', pieza.epoca);
        if (typeof window.restaurarSelectEdicion === 'function') {
          window.restaurarSelectEdicion('#editar-tecnica');
          window.restaurarSelectEdicion('#editar-material');
        }
        setSelectValueOrAppend('#editar-tecnica', pieza.tecnica);
        $('#editar-origen').val(pieza.origen);
        setSelectValueOrAppend('#editar-material', pieza.material);
        if (typeof window.aplicarFiltroInicialEdicionGeneral === 'function') {
          window.aplicarFiltroInicialEdicionGeneral();
        }
        $('#editar-lote').val(pieza.lote);
        $('#editar-peso').val(pieza.peso);
        setSelectValueOrAppend('#editar-tipo', pieza.tipo);
        setUbicacionFisicaSelect('#editar-ubicacion_fisica', '#container-editar-ubicacion_otro', '#editar-ubicacion_fisica_otro', pieza.ubicacion_fisica);
        $('#editar-ubicacion_topografica').val(pieza.ubicacion_topografica || '');
        setSelectValueOrAppend('#editar-estado_conservacion', pieza.estado_conservacion);
        $('#editar-observaciones').val(pieza.observaciones);
        $('#editar-descripcion').val(pieza.descripcion);
        $('#editar-fotografia_actual').val(pieza.fotografia || '');

        const fotografiaUrl = pieza.fotografia_url || (pieza.fotografia ? `assets/uploads/${pieza.fotografia}` : '');
        if (typeof window.mostrarPreviewEdicionFotografia === 'function') {
          window.mostrarPreviewEdicionFotografia(fotografiaUrl, pieza.fotografia || 'Imagen cargada');
        }

        const inputFotografia = document.getElementById('editar-fotografia');
        if (inputFotografia) {
          inputFotografia.value = '';
        }
        cargarEstadoDocumentoPdfEdicion('editar', pieza.documento_respaldo);

        const modalEl = document.getElementById(tipoAcervo === 'arqueologico' ? 'modalEditarPiezaArq' : 'modalEditarPieza');
        if (!modalEl) {
          toastr.error('No tienes permisos para editar piezas de este acervo.', 'Acceso Denegado');
          return;
        }
        aplicarResaltadoCorreccionesEdicion(modalEl, pieza);
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
      } else {
        toastr.error('No se pudo obtener la información de la pieza', 'Error');
      }
    },
    error: function () {
      toastr.error('Error de red al obtener la pieza', 'Error');
    }
  });
}

// Manejar el envío del formulario de edición y eventos globales
document.addEventListener('DOMContentLoaded', function () {
  // Delegación de evento click para el botón Ver
  $(document).on('click', '.btn-ver', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const id = $(this).attr('data-id');
    const tipoAcervo = $('#tipo_registro').val() || 'general';
    if (id) {
      abrirModalVerPieza(id, tipoAcervo);
    }
  });

  const formEditar = document.getElementById('formEditarPieza');
  if (formEditar) {
    formEditar.addEventListener('submit', function (e) {
      e.preventDefault();

      let formData = new FormData();
      formData.append('id', $('#editar-id').val());
      formData.append('es_sicopa', $('input[name="editar_es_sicopa"]:checked').val() === '1' ? '1' : '0');
      formData.append('codigo_interno', $('#editar-codigo_interno').val());
      formData.append('no_inventario', $('#editar-no_inventario').val());
      formData.append('nombre_titulo_pieza', $('#editar-nombre').val());

      const tipoDim = $('input[name="editar_tipo_dimension"]:checked').val() || 'bidimensional';
      formData.append('editar_tipo_dimension', tipoDim);
      formData.append('cm', tipoDim === 'bidimensional' ? $('#editar-cm').val() : '');
      formData.append('medidas', tipoDim === 'tridimensional' ? $('#editar-medidas').val() : '');
      formData.append('materia', '');
      formData.append('autor', $('#editar-autor').val());
      formData.append('anio', $('#editar-fecha').val());
      formData.append('epoca', $('#editar-epoca').val());
      formData.append('tecnica', $('#editar-tecnica').val());
      formData.append('origen', $('#editar-origen').val());
      formData.append('material', $('#editar-material').val());
      formData.append('lote', $('#editar-lote').val());
      formData.append('peso', $('#editar-peso').val());
      formData.append('coleccion', '');
      formData.append('tipo', $('#editar-tipo').val());

      const ubiGenVal = $('#editar-ubicacion_fisica').val();
      const ubiGenOtro = ($('#editar-ubicacion_fisica_otro').val() || '').trim();
      if (ubiGenVal === 'Otro' && !ubiGenOtro) {
        toastr.warning('Por favor especifica la sede o dependencia en Ubicación Física.', 'Campo Requerido');
        $('#editar-ubicacion_fisica_otro').focus();
        return;
      }
      formData.append('ubicacion_fisica', ubiGenVal === 'Otro' ? ubiGenOtro : ubiGenVal);
      formData.append('ubicacion_fisica_otro', ubiGenOtro);
      formData.append('ubicacion_topografica', $('#editar-ubicacion_topografica').val());
      formData.append('estado_conservacion', $('#editar-estado_conservacion').val());
      formData.append('observaciones', $('#editar-observaciones').val());
      formData.append('descripcion', $('#editar-descripcion').val());
      const fotografiaNueva = document.getElementById('editar-fotografia').files[0];
      if (fotografiaNueva) {
        formData.append('fotografia', fotografiaNueva);
      }
      formData.append('fotografia_actual', $('#editar-fotografia_actual').val());
      if (!adjuntarDocumentoPdfAFormData('editar', formData)) return;
      if (!validarCambiosMarcadosAntesDeEnviar(document.getElementById('modalEditarPieza'), formData, 'editar')) return;
      formData.append('csrf', Bee.csrf);

      $.ajax({
        url: 'admin/acervo_general_editar',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (resp) {
          if (resp.status === 200) {
            toastr.success(resp.msg, 'Actualizado');
            const tipoAcervo = $('#tipo_registro').val() || 'general';
            const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
            const searchTerm = $('#buscar-registro').val() || '';
            mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
            if (typeof window.cargarMisRegistros === 'function') {
              window.cargarMisRegistros();
            }
            // Cerrar el modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPieza'));
            if (modal) modal.hide();
          } else {
            toastr.error(resp.msg || 'No se pudo actualizar', 'Error');
          }
        },
        error: function (xhr) {
          const msg = (xhr.responseJSON && xhr.responseJSON.msg) ? xhr.responseJSON.msg : (xhr.status === 403 ? 'No tienes permisos suficientes para realizar esta acción.' : 'Error de red al actualizar.');
          toastr.error(msg, 'Acceso Denegado');
        }
      });
    });
  }

  const formEditarArq = document.getElementById('formEditarPiezaArq');
  if (formEditarArq) {
    formEditarArq.addEventListener('submit', function (e) {
      e.preventDefault();

      let formData = new FormData();
      formData.append('id', $('#editar-arq-id').val());
      formData.append('es_sicopa', $('input[name="editar_arq_es_sicopa"]:checked').val() === '1' ? '1' : '0');
      formData.append('codigo_interno', $('#editar-arq-codigo_interno').val());
      formData.append('no_inventario_scyt', $('#editar-arq-no_inventario_scyt').val());
      formData.append('no_registro_inah', $('#editar-arq-no_registro_inah').val());
      formData.append('otros', $('#editar-arq-otros').val());
      formData.append('nombre_titulo_pieza', $('#editar-arq-nombre_titulo_pieza').val());
      formData.append('numero_pieza_por_lote', $('#editar-arq-numero_pieza_por_lote').val());
      formData.append('epoca', $('#editar-arq-epoca').val());
      formData.append('procedencia', $('#editar-arq-procedencia').val());
      formData.append('material', $('#editar-arq-material').val());
      formData.append('medidas', $('#editar-arq-medidas').val());
      formData.append('forma', $('#editar-arq-forma').val());
      formData.append('tecnica_manufactura', $('#editar-arq-tecnica_manufactura').val());
      formData.append('tecnica_decorativa', $('#editar-arq-tecnica_decorativa').val());
      formData.append('obtencion', $('#editar-arq-obtencion').val());

      const ubiArqVal = $('#editar-arq-ubicacion_fisica').val();
      const ubiArqOtro = ($('#editar-arq-ubicacion_fisica_otro').val() || '').trim();
      if (ubiArqVal === 'Otro' && !ubiArqOtro) {
        toastr.warning('Por favor especifica la sede o dependencia en Ubicación Física.', 'Campo Requerido');
        $('#editar-arq-ubicacion_fisica_otro').focus();
        return;
      }
      formData.append('ubicacion_fisica', ubiArqVal === 'Otro' ? ubiArqOtro : ubiArqVal);
      formData.append('ubicacion_fisica_otro', ubiArqOtro);
      formData.append('ubicacion_topografica', $('#editar-arq-ubicacion_topografica').val());
      formData.append('estado_conservacion', $('#editar-arq-estado_conservacion').val());
      formData.append('observaciones', $('#editar-arq-observaciones').val());
      formData.append('descripcion', $('#editar-arq-descripcion').val());
      formData.append('representacion', $('#editar-arq-representacion').val());
      const fotografiaNuevaArq = document.getElementById('editar-arq-fotografia').files[0];
      if (fotografiaNuevaArq) {
        formData.append('fotografia', fotografiaNuevaArq);
      }
      formData.append('fotografia_actual', $('#editar-arq-fotografia_actual').val());
      if (!adjuntarDocumentoPdfAFormData('editar-arq', formData)) return;
      if (!validarCambiosMarcadosAntesDeEnviar(document.getElementById('modalEditarPiezaArq'), formData, 'editar-arq')) return;
      formData.append('csrf', Bee.csrf);

      $.ajax({
        url: 'admin/acervo_arq_editar',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (resp) {
          if (resp.status === 200) {
            toastr.success(resp.msg, 'Actualizado');
            const tipoAcervo = $('#tipo_registro').val() || 'arqueologico';
            const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
            const searchTerm = $('#buscar-registro').val() || '';
            mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
            if (typeof window.cargarMisRegistros === 'function') {
              window.cargarMisRegistros();
            }
            const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPiezaArq'));
            if (modal) modal.hide();
          } else {
            toastr.error(resp.msg || 'No se pudo actualizar', 'Error');
          }
        },
        error: function (xhr) {
          const msg = (xhr.responseJSON && xhr.responseJSON.msg) ? xhr.responseJSON.msg : (xhr.status === 403 ? 'No tienes permisos suficientes para realizar esta acción.' : 'Error de red al actualizar.');
          toastr.error(msg, 'Acceso Denegado');
        }
      });
    });
  }

  const formEditarNum = document.getElementById('formEditarPiezaNum');
  if (formEditarNum) {
    formEditarNum.addEventListener('submit', function (e) {
      e.preventDefault();

      let formData = new FormData();
      formData.append('id', $('#editar-num-id').val());
      formData.append('es_sicopa', $('input[name="editar_num_es_sicopa"]:checked').val() === '1' ? '1' : '0');
      formData.append('codigo_interno', $('#editar-num-codigo_interno').val());
      formData.append('no_inventario', $('#editar-num-no_inventario').val());
      formData.append('tipo_obra', $('#editar-num-tipo_obra').val());
      formData.append('ensayador', $('#editar-num-ensayador').val());
      formData.append('denominacion', $('#editar-num-denominacion').val());
      formData.append('material', $('#editar-num-material').val());
      formData.append('fecha_epoca', $('#editar-num-fecha_epoca').val());
      formData.append('tecnica', $('#editar-num-tecnica').val() || '');

      const tipoDimNum = $('input[name="editar_tipo_dimension_num"]:checked').val() || 'tridimensional';
      const cmVal = (tipoDimNum === 'bidimensional') ? ($('#editar-num-cm').val() || '') : '';
      const medidasVal = (tipoDimNum === 'tridimensional') ? ($('#editar-num-medidas').val() || '') : '';
      formData.append('editar_tipo_dimension_num', tipoDimNum);
      formData.append('cm', cmVal);
      formData.append('medidas', medidasVal);
      formData.append('dimensiones', tipoDimNum === 'bidimensional' ? cmVal : medidasVal);

      const ubiNumVal = $('#editar-num-ubicacion_fisica').val();
      const ubiNumOtro = ($('#editar-num-ubicacion_fisica_otro').val() || '').trim();
      if (ubiNumVal === 'Otro' && !ubiNumOtro) {
        toastr.warning('Por favor especifica la sede o dependencia en Ubicación Física.', 'Campo Requerido');
        $('#editar-num-ubicacion_fisica_otro').focus();
        return;
      }
      formData.append('ubicacion_fisica', ubiNumVal === 'Otro' ? ubiNumOtro : ubiNumVal);
      formData.append('ubicacion_fisica_otro', ubiNumOtro);
      formData.append('ubicacion_topografica', $('#editar-num-ubicacion_topografica').val());
      formData.append('estado_conservacion', $('#editar-num-estado_conservacion').val());
      formData.append('observaciones', $('#editar-num-observaciones').val());
      formData.append('descripcion_cara_a', $('#editar-num-descripcion_cara_a').val());
      formData.append('descripcion_cara_b', $('#editar-num-descripcion_cara_b').val());
      const fotografiaNuevaNum = document.getElementById('editar-num-fotografia').files[0];
      if (fotografiaNuevaNum) {
        formData.append('fotografia', fotografiaNuevaNum);
      }
      formData.append('fotografia_actual', $('#editar-num-fotografia_actual').val());
      if (!adjuntarDocumentoPdfAFormData('editar-num', formData)) return;
      if (!validarCambiosMarcadosAntesDeEnviar(document.getElementById('modalEditarPiezaNum'), formData, 'editar-num')) return;
      formData.append('csrf', Bee.csrf);

      $.ajax({
        url: 'admin/acervo_numismatica_editar',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (resp) {
          if (resp.status === 200) {
            toastr.success(resp.msg, 'Actualizado');
            const tipoAcervo = $('#tipo_registro').val() || 'numismatica';
            const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
            const searchTerm = $('#buscar-registro').val() || '';
            mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
            if (typeof window.cargarMisRegistros === 'function') {
              window.cargarMisRegistros();
            }
            const modal = bootstrap.Modal.getInstance(document.getElementById('modalEditarPiezaNum'));
            if (modal) modal.hide();
          } else {
            toastr.error(resp.msg || 'No se pudo actualizar', 'Error');
          }
        },
        error: function (xhr) {
          const msg = (xhr.responseJSON && xhr.responseJSON.msg) ? xhr.responseJSON.msg : (xhr.status === 403 ? 'No tienes permisos suficientes para realizar esta acción.' : 'Error de red al actualizar.');
          toastr.error(msg, 'Acceso Denegado');
        }
      });
    });
  }
});

// Eliminar pieza por ID
function eliminarPieza(id) {
  const tipoAcervo = $('#tipo_registro').val() || 'general';
  const permisos = (window.permisosAcervo && window.permisosAcervo[tipoAcervo])
    ? window.permisosAcervo[tipoAcervo]
    : { editar: false, eliminar: false };
  if (!permisos.eliminar) {
    toastr.error('No tienes permisos suficientes para eliminar registros de este acervo.', 'Acceso Denegado');
    return;
  }

  const config = obtenerConfiguracionAcervo(tipoAcervo);
  let formData = new FormData();
  formData.append('id', id);
  formData.append('csrf', Bee.csrf);
  $.ajax({
    url: config.deleteUrl,
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200) {
        toastr.success(resp.msg, 'Eliminado');
        const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
        const searchTerm = $('#buscar-registro').val() || '';
        mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
      } else {
        toastr.error(resp.msg || 'No se pudo eliminar', 'Error');
      }
    },
    error: function (xhr) {
      const msg = (xhr.responseJSON && xhr.responseJSON.msg) ? xhr.responseJSON.msg : (xhr.status === 403 ? 'No tienes permisos suficientes para realizar esta acción.' : 'Error de red al eliminar.');
      toastr.error(msg, 'Acceso Denegado');
    }
  });
}

// Editar pieza por ID (básico: solo muestra un prompt para nombre, puedes mejorar con modal/formulario)
function editarPieza(id) {
  const nuevoNombre = prompt('Nuevo nombre para la pieza:');
  if (!nuevoNombre) return;
  let formData = new FormData();
  formData.append('id', id);
  formData.append('nombre_titulo_pieza', nuevoNombre);
  formData.append('csrf', Bee.csrf);
  $.ajax({
    url: 'admin/acervo_general_editar',
    type: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function (resp) {
      if (resp.status === 200) {
        toastr.success(resp.msg, 'Actualizado');
        const tipoAcervo = $('#tipo_registro').val() || 'general';
        const perPage = parseInt($('#numeroRegistros').val(), 10) || 10;
        const searchTerm = $('#buscar-registro').val() || '';
        mostrarListaPaginada(1, perPage, searchTerm, tipoAcervo);
      } else {
        toastr.error(resp.msg || 'No se pudo actualizar', 'Error');
      }
    },
    error: function () {
      toastr.error('Error de red al actualizar', 'Error');
    }
  });
}


/**
 * Construye los controles de paginación
 * @param {Object} pagination - Objeto con información de paginación
 * @param {string} search - Término de búsqueda actual
 */
function construirPaginacion(pagination, search = "") {
  const contenedorPaginacion = document.getElementById("paginacion-container");

  if (!contenedorPaginacion) {
    console.warn("No se encontró el contenedor de paginación con id 'paginacion-container'");
    return;
  }

  const { current_page, total_pages, total, per_page } = pagination;
  const tipoAcervo = $('#tipo_registro').val() || 'general';

  // Limpiar paginación anterior
  contenedorPaginacion.innerHTML = "";

  // Si no hay datos, no mostrar paginación
  if (total === 0) {
    return;
  }

  // Crear estructura de paginación
  const nav = document.createElement("nav");
  nav.setAttribute("aria-label", "Navegación de páginas");

  const ul = document.createElement("ul");
  ul.className = "pagination justify-content-center";

  // Información de registros
  const info = document.createElement("div");
  info.className = "text-center mb-2 text-muted";
  const mostrandoDesde = ((current_page - 1) * per_page) + 1;
  const mostrandoHasta = Math.min(current_page * per_page, total);
  info.innerHTML = `Mostrando ${mostrandoDesde} - ${mostrandoHasta} de ${total} registro${total !== 1 ? 's' : ''}`;

  // Agregar indicador de búsqueda si existe
  if (search) {
    info.innerHTML += ` <span class="badge bg-info ms-2">Filtrando: "${search}"</span>`;
  }

  contenedorPaginacion.appendChild(info);

  // Botón anterior
  const liPrev = document.createElement("li");
  liPrev.className = `page-item ${current_page === 1 ? "disabled" : ""}`;
  liPrev.innerHTML = `
    <a class="page-link" href="javascript:void(0);" ${current_page === 1 ? 'tabindex="-1"' : ""}>
      <i class='bx bx-chevron-left'></i> Anterior
    </a>
  `;
  if (current_page > 1) {
    liPrev.querySelector("a").addEventListener("click", (e) => {
      e.preventDefault();
      mostrarListaPaginada(current_page - 1, per_page, search, tipoAcervo);
    });
  }
  ul.appendChild(liPrev);

  // Páginas numéricas
  const maxPagesToShow = 5;
  let startPage = Math.max(1, current_page - Math.floor(maxPagesToShow / 2));
  let endPage = Math.min(total_pages, startPage + maxPagesToShow - 1);

  // Ajustar si estamos cerca del final
  if (endPage - startPage < maxPagesToShow - 1) {
    startPage = Math.max(1, endPage - maxPagesToShow + 1);
  }

  // Primera página si no está visible
  if (startPage > 1) {
    const li = crearBotonPagina(1, current_page, per_page, search);
    ul.appendChild(li);

    if (startPage > 2) {
      const liDots = document.createElement("li");
      liDots.className = "page-item disabled";
      liDots.innerHTML = '<span class="page-link">...</span>';
      ul.appendChild(liDots);
    }
  }

  // Páginas del rango
  for (let i = startPage; i <= endPage; i++) {
    const li = crearBotonPagina(i, current_page, per_page, search, tipoAcervo);
    ul.appendChild(li);
  }

  // Última página si no está visible
  if (endPage < total_pages) {
    if (endPage < total_pages - 1) {
      const liDots = document.createElement("li");
      liDots.className = "page-item disabled";
      liDots.innerHTML = '<span class="page-link">...</span>';
      ul.appendChild(liDots);
    }

    const li = crearBotonPagina(total_pages, current_page, per_page, search, tipoAcervo);
    ul.appendChild(li);
  }

  // Botón siguiente
  const liNext = document.createElement("li");
  liNext.className = `page-item ${current_page === total_pages ? "disabled" : ""}`;
  liNext.innerHTML = `
    <a class="page-link" href="javascript:void(0);" ${current_page === total_pages ? 'tabindex="-1"' : ""}>
      Siguiente <i class='bx bx-chevron-right'></i>
    </a>
  `;
  if (current_page < total_pages) {
    liNext.querySelector("a").addEventListener("click", (e) => {
      e.preventDefault();
      mostrarListaPaginada(current_page + 1, per_page, search, tipoAcervo);
    });
  }
  ul.appendChild(liNext);

  nav.appendChild(ul);
  contenedorPaginacion.appendChild(nav);
}

/**
 * Crea un botón de página individual
 */
function crearBotonPagina(pageNum, currentPage, perPage, search = "", tipoAcervo = null) {
  const li = document.createElement("li");
  li.className = `page-item ${pageNum === currentPage ? "active" : ""}`;

  const a = document.createElement("a");
  a.className = "page-link";
  a.href = "javascript:void(0);";
  a.textContent = pageNum;

  if (pageNum === currentPage) {
    a.setAttribute("aria-current", "page");
  } else {
    a.addEventListener("click", (e) => {
      e.preventDefault();
      mostrarListaPaginada(pageNum, perPage, search, tipoAcervo || $('#tipo_registro').val() || 'general');
    });
  }

  li.appendChild(a);
  return li;
}

function cargarAniosDinamicos() {
  $.ajax({
    url: 'admin/get_todos_anios',
    type: 'POST',
    dataType: 'json',
    data: { csrf: Bee.csrf },
    success: function (resp) {
      if (resp.status === 200 && resp.data) {
        const selectAnio = $('#anio');
        if (selectAnio.length) {
          const selectedVal = selectAnio.val();
          selectAnio.html('<option value="" hidden>Seleccione...</option>');

          resp.data.forEach(anio => {
            selectAnio.append(`<option value="${anio}">${anio}</option>`);
          });

          if (selectedVal) {
            selectAnio.val(selectedVal);
          }

          if (selectAnio.hasClass('select2-hidden-accessible')) {
            selectAnio.trigger('change.select2');
          }
        }
      }
    },
    error: function () {
      console.error('Error al cargar la lista dinámica de años');
    }
  });
}

// ==========================================================
// MÓDULO: MIS REGISTROS EN REVISIÓN (SEMÁFORO CAPTURISTA)
// ==========================================================

let estadoMisRegistros = {
  tipo: 'todos',
  semaforo: 'todos',
  search: '',
  cargando: false
};

window.cargarMisRegistros = function () {
  const tbody = document.getElementById('tbody-mis-registros');
  if (!tbody) return;

  tbody.innerHTML = `
    <tr>
      <td colspan="8" class="text-center py-4 text-muted">
        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
        Cargando mis registros...
      </td>
    </tr>
  `;

  const params = new URLSearchParams({
    tipo: estadoMisRegistros.tipo,
    semaforo: estadoMisRegistros.semaforo,
    search: estadoMisRegistros.search
  });

  fetch(`admin/get_mis_registros?${params.toString()}`, {
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
    .then(res => res.json())
    .then(resp => {
      if (resp.status === 200) {
        actualizarMisKpis(resp.kpis);
        renderizarTablaMisRegistros(resp.data);
      } else {
        tbody.innerHTML = `
          <tr>
            <td colspan="8" class="text-center py-4 text-danger">
              <i class='bx bx-error'></i> ${resp.msg || 'Error al obtener mis registros.'}
            </td>
          </tr>
        `;
      }
    })
    .catch(err => {
      console.error(err);
      tbody.innerHTML = `
        <tr>
          <td colspan="8" class="text-center py-4 text-danger">
            <i class='bx bx-wifi-off'></i> Error de conexión con el servidor.
          </td>
        </tr>
      `;
    });
};

function actualizarMisKpis(kpis) {
  if (!kpis) return;
  const elPend = document.getElementById('mis-kpi-pendientes');
  const elCamb = document.getElementById('mis-kpi-cambios');
  const elRech = document.getElementById('mis-kpi-rechazados');
  const elApro = document.getElementById('mis-kpi-aprobados');
  const badgeCambios = document.getElementById('badge-mis-cambios-pendientes');

  if (elPend) elPend.textContent = Number(kpis.pendientes || 0).toLocaleString();
  if (elCamb) elCamb.textContent = Number(kpis.cambios || 0).toLocaleString();
  if (elRech) elRech.textContent = Number(kpis.rechazados || 0).toLocaleString();
  if (elApro) elApro.textContent = Number(kpis.aprobados || 0).toLocaleString();

  if (badgeCambios) {
    const numCambios = Number(kpis.cambios || 0);
    if (numCambios > 0) {
      badgeCambios.textContent = `${numCambios} por corregir`;
      badgeCambios.style.display = 'inline-block';
    } else {
      badgeCambios.style.display = 'none';
    }
  }
}

function renderizarTablaMisRegistros(filas) {
  const tbody = document.getElementById('tbody-mis-registros');
  if (!tbody) return;

  if (!filas || filas.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="8" class="text-center py-5 text-muted">
          <i class='bx bx-folder-open fa-3x d-block mb-2 text-gray-400'></i>
          <strong>No se encontraron registros con los filtros seleccionados.</strong>
        </td>
      </tr>
    `;
    const badge = document.getElementById('badge-total-mis-registros');
    if (badge) badge.textContent = '0 piezas';
    return;
  }

  const badge = document.getElementById('badge-total-mis-registros');
  if (badge) badge.textContent = `${filas.length} pieza${filas.length === 1 ? '' : 's'}`;

  let html = '';
  filas.forEach(p => {
    const fotoUrl = p.fotografia_url ? p.fotografia_url : 'assets/images/preview.svg';
    const badgeTipo = p.tipo === 'arqueologico' 
      ? '<span class="badge bg-light text-info border border-info">Arqueológico</span>'
      : (p.tipo === 'numismatica' ? '<span class="badge bg-light text-warning border border-warning">Numismática</span>' : '<span class="badge bg-light text-primary border border-primary">General</span>');

    let semaforoBadge = '';
    let obsBox = '';

    if (p.estatus_revision === 'aprobado') {
      semaforoBadge = `<span class="badge bg-success text-white py-1 px-2"><i class='bx bxs-check-circle me-1'></i> Aprobado (Verde)</span>`;
      obsBox = `<div class="small text-success"><i class='bx bx-check-double'></i> Aprobado y publicado en el catálogo oficial</div>`;
    } else if (p.estatus_revision === 'cambios_solicitados') {
      semaforoBadge = `<span class="badge bg-warning text-dark py-1 px-2"><i class='bx bxs-error me-1'></i> Cambios (Amarillo)</span>`;
      const camposListaMr = Array.isArray(p.campos_cambios_lista) ? p.campos_cambios_lista : [];
      const chipsCamposMr = camposListaMr.length > 0
        ? `<div class="mt-2 d-flex flex-column gap-1">` + camposListaMr.map(c => `
            <div class="p-1 px-2 rounded bg-white border border-warning small" style="white-space: pre-line; word-break: break-word;">
              <strong class="text-dark"><i class='bx bx-error-circle text-warning me-1'></i>${escapeHtmlAcervo(c.etiqueta || c.campo)}</strong>${c.nota ? `: <span class="text-muted">${escapeHtmlAcervo(c.nota)}</span>` : ''}
            </div>
          `).join('') + `</div>`
        : '';
      obsBox = `
        <div class="p-2 rounded bg-warning bg-opacity-10 border border-warning small text-dark" style="white-space: pre-line; word-break: break-word;">
          <strong class="d-block text-warning-emphasis"><i class='bx bx-edit-alt'></i> Correcciones del Administrador:</strong>
          <span>${escapeHtmlAcervo(p.observacion_revision || 'Favor de corregir los datos señalados.')}</span>
          ${chipsCamposMr}
        </div>
      `;
    } else if (p.estatus_revision === 'rechazado') {
      semaforoBadge = `<span class="badge bg-danger text-white py-1 px-2"><i class='bx bxs-x-circle me-1'></i> Rechazado (Rojo)</span>`;
      obsBox = `
        <div class="p-2 rounded bg-danger bg-opacity-10 border border-danger small text-danger">
          <strong class="d-block"><i class='bx bx-x-circle'></i> Motivo de Rechazo:</strong>
          <span>${escapeHtmlAcervo(p.observacion_revision || 'Registro no admitido.')}</span>
        </div>
      `;
    } else {
      semaforoBadge = `<span class="badge bg-primary text-white py-1 px-2"><i class='bx bxs-time-five me-1'></i> En Revisión</span>`;
      obsBox = `<span class="text-muted small fst-italic">En espera de evaluación por el administrador</span>`;
    }

    const esEdicion = !!(p.updated_at && p.created_at && p.updated_at !== p.created_at);
    const fechaMostrar = p.updated_at || p.created_at;
    const fecha = fechaMostrar ? fechaMostrar.substring(0, 16) : 'S/F';

    let opcionesMisRegistros = `
      <li>
        <a class="dropdown-item" href="javascript:void(0);" onclick="window.verMiPieza('${p.tipo}', ${p.id})">
          <i class='bx text-info bx__iconmenu bx-eye-alt me-1'></i> Ver Detalle
        </a>
      </li>
    `;

    if (p.estatus_revision === 'cambios_solicitados' || p.estatus_revision === 'pendiente') {
      opcionesMisRegistros += `
        <li>
          <a class="dropdown-item" href="javascript:void(0);" onclick="window.corregirMiPieza('${p.tipo}', ${p.id})">
            <i class='bx text-warning bx__iconmenu bx-pencil-circle me-1'></i> ${p.estatus_revision === 'cambios_solicitados' ? 'Corregir y Reenviar' : 'Editar Pieza'}
          </a>
        </li>
      `;
    }

    html += `
      <tr>
        <td class="text-center">
          <img src="${fotoUrl}" alt="Miniatura" class="rounded border" style="width: 48px; height: 48px; object-fit: cover;">
        </td>
        <td><span class="fw-bold font-monospace">${escapeHtmlAcervo(p.codigo_interno || 'S/C')}</span></td>
        <td>
          <span class="fw-semibold text-dark">${escapeHtmlAcervo(p.titulo || 'Sin Título')}</span>
        </td>
        <td>${badgeTipo}</td>
        <td>
          <small class="text-muted d-block"><i class='bx bx-calendar'></i> ${escapeHtmlAcervo(fecha)}</small>
          ${esEdicion ? '<span class="badge bg-warning text-dark border border-warning" style="font-size: 0.7rem;"><i class="bx bx-edit-alt"></i> Modificada</span>' : '<span class="badge bg-light text-muted border" style="font-size: 0.7rem;"><i class="bx bx-plus"></i> Nueva</span>'}
        </td>
        <td>${semaforoBadge}</td>
        <td>${obsBox}</td>
        <td class="text-center align-middle">
          <div class="dropdown">
            <button class="btn btn__actions btn-sm btn-outline-primary" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Acciones">
              <i class='bx bx-caret-down'></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow">
              ${opcionesMisRegistros}
            </ul>
          </div>
        </td>
      </tr>
    `;
  });

  tbody.innerHTML = html;
}

window.verMiPieza = function (tipo, id) {
  abrirModalVerPieza(id, tipo);
};

window.corregirMiPieza = function (tipo, id) {
  if (tipo === 'general') {
    abrirModalEditarPieza(id, 'general', true);
  } else if (tipo === 'arqueologico') {
    abrirModalEditarPiezaArq(id, true);
  } else if (tipo === 'numismatica') {
    abrirModalEditarPiezaNum(id, true);
  }
};

// Resalta visualmente en el modal de edición los campos y notas solicitados desde Revisión de Acervo
function aplicarResaltadoCorreccionesEdicion(modalEl, pieza) {
  if (!modalEl) return;

  // Limpiar cualquier resaltado previo
  modalEl.querySelectorAll('.banner-correcciones-edicion, .badge-requiere-cambio-campo, .nota-cambio-campo-box').forEach(el => el.remove());
  modalEl.querySelectorAll('.campo-requiere-cambio').forEach(el => {
    el.classList.remove('campo-requiere-cambio', 'campo-cambio-completado', 'campo-cambio-faltante');
    el.removeAttribute('data-correccion-campo');
  });
  modalEl._correccionContext = null;

  if (!pieza || pieza.estatus_revision !== 'cambios_solicitados') {
    return;
  }

  let campos = [];
  if (Array.isArray(pieza.campos_cambios_lista)) {
    campos = pieza.campos_cambios_lista;
  } else if (pieza.campos_cambios_solicitados) {
    try {
      const parsed = typeof pieza.campos_cambios_solicitados === 'string'
        ? JSON.parse(pieza.campos_cambios_solicitados)
        : pieza.campos_cambios_solicitados;
      if (Array.isArray(parsed)) campos = parsed;
    } catch (e) {
      campos = [];
    }
  }

  const obsGeneral = (pieza.observacion_revision || '').trim();
  if (!obsGeneral && campos.length === 0) {
    return;
  }

  const modalBody = modalEl.querySelector('.modal-body');
  if (!modalBody) return;

  const prefijo = modalEl.id === 'modalEditarPiezaArq'
    ? 'editar-arq'
    : (modalEl.id === 'modalEditarPiezaNum' ? 'editar-num' : 'editar');

  // Resaltar cada campo señalado en el formulario
  const contenedoresPorCampo = new Map();
  campos.forEach(item => {
    if (!item || !item.campo) return;
    const campoKey = item.campo;
    let inputEl = null;

    if (campoKey === 'es_sicopa') {
      inputEl = modalEl.querySelector('input[name="editar_es_sicopa"], input[name="editar_arq_es_sicopa"], input[name="editar_num_es_sicopa"]');
    } else {
      inputEl = modalEl.querySelector(`[name="${campoKey}"]`);
    }

    if (!inputEl) return;

    let wrapper = null;
    if (campoKey === 'es_sicopa') {
      wrapper = inputEl.closest('.mb-3, .col-12, .col-md-6, .col-md-4, .form-group') || inputEl.parentElement;
    } else if (campoKey === 'fotografia' || campoKey === 'documento_respaldo') {
      wrapper = inputEl.closest('.card, .mb-3, .col-12') || inputEl.parentElement;
    } else {
      wrapper = inputEl.closest('.mb-3, .col-md-12, .col-md-6, .col-md-4, .col-sm-6, .col-12, .form-group') || inputEl.parentElement;
    }

    if (!wrapper) return;

    wrapper.classList.add('campo-requiere-cambio');
    wrapper.setAttribute('data-correccion-campo', campoKey);
    contenedoresPorCampo.set(campoKey, { wrapper, inputEl, item });

    // Agregar insignia junto al label
    const label = wrapper.querySelector('label, .form-label, h6');
    const badgeHtml = `<span class="badge bg-warning text-dark ms-2 badge-requiere-cambio-campo" data-badge-campo="${escapeHtmlAcervo(campoKey)}"><i class='bx bx-error-circle me-1'></i>Requiere corrección</span>`;
    if (label) {
      label.insertAdjacentHTML('beforeend', badgeHtml);
    } else {
      wrapper.insertAdjacentHTML('afterbegin', `<div class="mb-1">${badgeHtml}</div>`);
    }

    // Agregar caja de nota específica del revisor si existe
    if (item.nota && String(item.nota).trim() !== '') {
      const notaBox = document.createElement('div');
      notaBox.className = 'nota-cambio-campo-box mt-2 p-2 rounded border border-warning bg-white small text-dark';
      notaBox.style.whiteSpace = 'pre-line';
      notaBox.style.wordBreak = 'break-word';
      notaBox.innerHTML = `<strong class="text-warning-emphasis"><i class='bx bx-message-square-edit me-1'></i>Nota del revisor:</strong> ${escapeHtmlAcervo(item.nota)}`;
      wrapper.appendChild(notaBox);
    }
  });

  // Guardar contexto de validación en el modal
  modalEl._correccionContext = {
    campos,
    piezaOriginal: Object.assign({}, pieza),
    contenedoresPorCampo,
    prefijo
  };

  // Insertar banner resumen en la parte superior del modal
  const banner = document.createElement('div');
  banner.className = 'banner-correcciones-edicion alert alert-warning border border-warning shadow-sm mb-3';
  const chipsHtml = campos.length > 0
    ? `<div class="mt-2">
         <div class="small fw-bold text-dark mb-1">Campos obligatorios por modificar (haz clic para ir directo al campo):</div>
         <div class="d-flex flex-wrap gap-1">
           ${campos.map(c => `
             <button type="button" class="btn btn-sm btn-warning text-dark border border-dark border-opacity-25 fw-semibold chip-ir-campo-cambio" data-ir-campo="${escapeHtmlAcervo(c.campo)}" title="${escapeHtmlAcervo(c.nota || 'Ir al campo')}">
               <i class='bx bx-error-circle me-1'></i>${escapeHtmlAcervo(c.etiqueta || c.campo)}
             </button>
           `).join('')}
         </div>
       </div>`
    : '';

  banner.innerHTML = `
    <div class="d-flex align-items-start gap-2">
      <i class='bx bxs-error-circle fs-3 text-warning-emphasis flex-shrink-0'></i>
      <div class="w-100">
        <div class="fw-bold text-dark">Correcciones solicitadas en Revisión de Acervo</div>
        ${obsGeneral ? `<div class="small text-dark mt-1 p-2 bg-white rounded border" style="white-space: pre-line; word-break: break-word;">${escapeHtmlAcervo(obsGeneral)}</div>` : ''}
        ${chipsHtml}
      </div>
    </div>
  `;

  modalBody.insertBefore(banner, modalBody.firstChild);

  banner.querySelectorAll('.chip-ir-campo-cambio').forEach(btn => {
    btn.addEventListener('click', function () {
      const key = this.getAttribute('data-ir-campo');
      const ref = contenedoresPorCampo.get(key);
      if (ref && ref.wrapper) {
        ref.wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (ref.inputEl && typeof ref.inputEl.focus === 'function') {
          setTimeout(() => ref.inputEl.focus(), 250);
        }
      }
    });
  });

  // Escuchar cambios en vivo para actualizar el estado visual (ámbar -> verde al modificar)
  const actualizarEstadoVisualCampo = (campoKey) => {
    const ref = contenedoresPorCampo.get(campoKey);
    if (!ref) return;
    const cambiado = estaCampoMarcadoModificadoEnDOM(modalEl, campoKey, pieza, prefijo);
    ref.wrapper.classList.remove('campo-cambio-faltante');
    ref.wrapper.classList.toggle('campo-cambio-completado', cambiado);

    const badge = ref.wrapper.querySelector(`.badge-requiere-cambio-campo[data-badge-campo="${campoKey}"]`);
    if (badge) {
      if (cambiado) {
        badge.className = 'badge bg-success text-white ms-2 badge-requiere-cambio-campo';
        badge.innerHTML = `<i class='bx bx-check-circle me-1'></i>Modificado`;
      } else {
        badge.className = 'badge bg-warning text-dark ms-2 badge-requiere-cambio-campo';
        badge.innerHTML = `<i class='bx bx-error-circle me-1'></i>Requiere corrección`;
      }
    }

    const chip = banner.querySelector(`.chip-ir-campo-cambio[data-ir-campo="${campoKey}"]`);
    if (chip) {
      if (cambiado) {
        chip.classList.remove('btn-warning', 'text-dark');
        chip.classList.add('btn-success', 'text-white');
        chip.innerHTML = `<i class='bx bx-check-circle me-1'></i>${escapeHtmlAcervo(ref.item.etiqueta || campoKey)}`;
      } else {
        chip.classList.remove('btn-success', 'text-white');
        chip.classList.add('btn-warning', 'text-dark');
        chip.innerHTML = `<i class='bx bx-error-circle me-1'></i>${escapeHtmlAcervo(ref.item.etiqueta || campoKey)}`;
      }
    }
  };

  modalEl._correccionContext.actualizarEstadoVisualCampo = actualizarEstadoVisualCampo;

  if (!modalEl._correccionLiveListenerAttached) {
    modalEl._correccionLiveListenerAttached = true;
    const handlerVivo = () => {
      if (!modalEl._correccionContext || typeof modalEl._correccionContext.actualizarEstadoVisualCampo !== 'function') return;
      modalEl._correccionContext.campos.forEach(c => {
        if (c && c.campo) modalEl._correccionContext.actualizarEstadoVisualCampo(c.campo);
      });
    };
    modalEl.addEventListener('input', handlerVivo);
    modalEl.addEventListener('change', handlerVivo);
  }
}

function estaCampoMarcadoModificadoEnDOM(modalEl, campoKey, piezaOrig, prefijo) {
  if (campoKey === 'fotografia') {
    const fileInp = document.getElementById(`${prefijo}-fotografia`);
    return !!(fileInp && fileInp.files && fileInp.files.length > 0);
  }
  if (campoKey === 'documento_respaldo') {
    const pdfInp = document.getElementById(`${prefijo}-documento_respaldo`);
    const chkDel = document.getElementById(`${prefijo}-eliminar-documento`);
    const subio = !!(pdfInp && pdfInp.files && pdfInp.files.length > 0);
    const elimino = !!(chkDel && chkDel.checked && (piezaOrig.documento_respaldo || '').trim() !== '');
    return subio || elimino;
  }
  if (campoKey === 'es_sicopa') {
    const radioName = prefijo === 'editar-arq'
      ? 'editar_arq_es_sicopa'
      : (prefijo === 'editar-num' ? 'editar_num_es_sicopa' : 'editar_es_sicopa');
    const actual = ($(`input[name="${radioName}"]:checked`).val() === '1') ? 1 : 0;
    const orig = (parseInt(piezaOrig.es_sicopa, 10) === 1) ? 1 : 0;
    return actual !== orig;
  }
  if (campoKey === 'ubicacion_fisica') {
    const sel = $(`#${prefijo}-ubicacion_fisica`).val() || '';
    const otro = ($(`#${prefijo}-ubicacion_fisica_otro`).val() || '').trim();
    const actual = (sel === 'Otro' ? otro : sel).trim();
    const orig = String(piezaOrig.ubicacion_fisica ?? '').trim();
    return actual !== orig;
  }
  const inp = modalEl.querySelector(`[name="${campoKey}"]`);
  if (!inp) return true;
  const actual = String(inp.value ?? '').trim();
  const orig = String(piezaOrig[campoKey] ?? '').trim();
  return actual !== orig;
}

function validarCambiosMarcadosAntesDeEnviar(modalEl, formData, prefijo) {
  if (!modalEl || !modalEl._correccionContext) return true;
  const ctx = modalEl._correccionContext;
  if (!ctx.campos || ctx.campos.length === 0) return true;

  const orig = ctx.piezaOriginal || {};
  const faltantes = [];
  let primerFaltanteRef = null;

  ctx.campos.forEach(item => {
    if (!item || !item.campo) return;
    const campoKey = item.campo;
    const etiqueta = item.etiqueta || campoKey;
    let modificado = false;

    if (campoKey === 'fotografia') {
      const fileInp = document.getElementById(`${prefijo}-fotografia`);
      modificado = !!(fileInp && fileInp.files && fileInp.files.length > 0);
    } else if (campoKey === 'documento_respaldo') {
      const pdfInp = document.getElementById(`${prefijo}-documento_respaldo`);
      const chkDel = document.getElementById(`${prefijo}-eliminar-documento`);
      modificado = !!(pdfInp && pdfInp.files && pdfInp.files.length > 0) || !!(chkDel && chkDel.checked && String(orig.documento_respaldo ?? '').trim() !== '');
    } else if (campoKey === 'es_sicopa') {
      const actual = (String(formData.get('es_sicopa') ?? '0') === '1') ? 1 : 0;
      const origVal = (parseInt(orig.es_sicopa, 10) === 1) ? 1 : 0;
      modificado = (actual !== origVal);
    } else {
      const actual = String(formData.get(campoKey) ?? '').trim();
      const origVal = String(orig[campoKey] ?? '').trim();
      modificado = (actual !== origVal);
    }

    const ref = ctx.contenedoresPorCampo ? ctx.contenedoresPorCampo.get(campoKey) : null;
    if (!modificado) {
      faltantes.push(etiqueta);
      if (ref && ref.wrapper) {
        ref.wrapper.classList.remove('campo-cambio-completado');
        ref.wrapper.classList.add('campo-cambio-faltante');
        if (!primerFaltanteRef) primerFaltanteRef = ref;
      }
    } else if (ref && ref.wrapper) {
      ref.wrapper.classList.remove('campo-cambio-faltante');
      ref.wrapper.classList.add('campo-cambio-completado');
    }
  });

  if (faltantes.length > 0) {
    if (primerFaltanteRef && primerFaltanteRef.wrapper) {
      primerFaltanteRef.wrapper.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (primerFaltanteRef.inputEl && typeof primerFaltanteRef.inputEl.focus === 'function') {
        setTimeout(() => primerFaltanteRef.inputEl.focus(), 250);
      }
    }

    const msg = `Debe modificar todos los campos señalados por el revisor antes de reenviar la pieza. Faltan por corregir: ${faltantes.join(', ')}.`;
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'warning',
        title: 'Faltan cambios solicitados',
        html: `
          <p class="small text-muted mb-2">No es posible reenviar la pieza hasta modificar todos los campos marcados por Revisión de Acervo:</p>
          <ul class="text-start small text-danger fw-semibold mb-0">
            ${faltantes.map(f => `<li>${escapeHtmlAcervo(f)}</li>`).join('')}
          </ul>
        `,
        confirmButtonColor: '#f59e0b',
        confirmButtonText: 'Entendido'
      });
    } else if (typeof toastr !== 'undefined') {
      toastr.warning(msg, 'Cambios pendientes');
    } else {
      alert(msg);
    }
    return false;
  }

  return true;
}

function escapeHtmlAcervo(text) {
  if (text === null || text === undefined) return '';
  return String(text)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

// Inicializar listeners de "Mis Registros en Revisión"
document.addEventListener('DOMContentLoaded', function () {
  const tabMisRegistros = document.getElementById('tab-mis-registros');
  if (tabMisRegistros) {
    tabMisRegistros.addEventListener('shown.bs.tab', function () {
      window.cargarMisRegistros();
    });
  }

  const btnRecargar = document.getElementById('btn-recargar-mis-registros');
  if (btnRecargar) {
    btnRecargar.addEventListener('click', function () {
      window.cargarMisRegistros();
    });
  }

  const filtroTipo = document.getElementById('filtro_mis_tipo');
  if (filtroTipo) {
    filtroTipo.addEventListener('change', function () {
      estadoMisRegistros.tipo = this.value;
      window.cargarMisRegistros();
    });
  }

  const filtroSemaforo = document.getElementById('filtro_mis_semaforo');
  if (filtroSemaforo) {
    filtroSemaforo.addEventListener('change', function () {
      estadoMisRegistros.semaforo = this.value;
      window.cargarMisRegistros();
    });
  }

  const searchInput = document.getElementById('busqueda_mis_registros');
  let timeoutMisSearch = null;
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      clearTimeout(timeoutMisSearch);
      timeoutMisSearch = setTimeout(function () {
        estadoMisRegistros.search = searchInput.value.trim();
        window.cargarMisRegistros();
      }, 350);
    });
  }

  // Pre-cargar contador de cambios al entrar
  window.cargarMisRegistros();

  // Inicializar filtrado dependiente Técnica <-> Material en los modales de edición (General, Arqueológico, Numismático)
  inicializarFiltrosTecnicaMaterialEdicion();
});

function inicializarFiltrosTecnicaMaterialEdicion() {
  const norm = (str) =>
    (str || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();

  function cachearOpcionesSelect($select) {
    if (!$select.length || $select.data('origCatalogoEdicionCache')) return;
    let placeholderHtml = '<option value="">Seleccione una opción...</option>';
    $select.children('option').each(function () {
      if (($(this).val() || '') === '' && !$(this).prop('hidden')) {
        placeholderHtml = this.outerHTML;
        return false;
      }
    });
    const grupos = [];
    $select.children('optgroup').each(function () {
      grupos.push({
        label: $(this).attr('label') || '',
        labelNorm: norm($(this).attr('label') || ''),
        html: this.outerHTML
      });
    });
    $select.data('origCatalogoEdicionCache', {
      placeholderHtml: placeholderHtml,
      grupos: grupos
    });
  }

  function obtenerGrupoSeleccionado($select) {
    if (!$select.length) return '';
    const el = $select[0];
    if (!el || el.selectedIndex < 0) return '';
    const opt = el.options[el.selectedIndex];
    if (!opt || !opt.value) return '';
    const og = opt.closest('optgroup');
    return og ? (og.getAttribute('label') || '') : '';
  }

  function filtrarSelectPorGrupos($select, allowedLabels, preservarHistorico) {
    if (!$select.length) return;
    cachearOpcionesSelect($select);
    const cache = $select.data('origCatalogoEdicionCache');
    if (!cache || !cache.grupos.length) return;

    const valorActual = $select.val() || '';
    const grupoActual = obtenerGrupoSeleccionado($select);
    const allowedNorm = Array.isArray(allowedLabels) ? allowedLabels.map(norm) : null;

    let nuevoHtml = cache.placeholderHtml;
    const gruposVisiblesLabels = [];

    cache.grupos.forEach(function (g) {
      if (!allowedNorm || allowedNorm.includes(g.labelNorm)) {
        nuevoHtml += g.html;
        gruposVisiblesLabels.push(g.label);
      }
    });

    $select.html(nuevoHtml);

    let restaurado = false;
    if (valorActual) {
      const $optsCoincidentes = $select.find('option').filter(function () {
        return $(this).val() === valorActual;
      });
      if ($optsCoincidentes.length === 1) {
        $optsCoincidentes.prop('selected', true);
        restaurado = true;
      } else if ($optsCoincidentes.length > 1) {
        const $mismoGrupo = $optsCoincidentes.filter(function () {
          const og = this.closest('optgroup');
          return og && norm(og.getAttribute('label')) === norm(grupoActual);
        });
        if ($mismoGrupo.length) {
          $mismoGrupo.first().prop('selected', true);
        } else {
          $optsCoincidentes.first().prop('selected', true);
        }
        restaurado = true;
      } else if (preservarHistorico) {
        // En carga inicial de edición, conservar un valor histórico guardado para no borrarlo silenciosamente
        const optLegacy = new Option(valorActual, valorActual, true, true);
        $select.append(optLegacy);
        restaurado = true;
      }
    }
    if (!restaurado) {
      $select.val('');
    }

    const $contenedor = $select.parent();
    $contenedor.find('.filtro-tecnica-material-hint').remove();
    if (allowedNorm && gruposVisiblesLabels.length > 0 && gruposVisiblesLabels.length < cache.grupos.length) {
      $select.after(
        `<small class="text-primary d-block mt-1 filtro-tecnica-material-hint" style="font-size: 0.76rem;"><i class='bx bx-filter-alt'></i> Mostrando solo: <strong>${gruposVisiblesLabels.join(', ')}</strong></small>`
      );
    }
  }

  window.restaurarSelectEdicion = function (selector) {
    const $sel = $(selector);
    if (!$sel.length) return;
    cachearOpcionesSelect($sel);
    const cache = $sel.data('origCatalogoEdicionCache');
    if (!cache || !cache.grupos.length) return;
    let html = cache.placeholderHtml;
    cache.grupos.forEach(function (g) {
      html += g.html;
    });
    $sel.html(html);
    $sel.val('');
    $sel.parent().find('.filtro-tecnica-material-hint').remove();
  };

  // =========================================================================
  // 1. EDICIÓN ACERVO GENERAL (#editar-tecnica <-> #editar-material)
  // =========================================================================
  const $tecGen = $('#editar-tecnica');
  const $matGen = $('#editar-material');
  if ($tecGen.length && $matGen.length) {
    cachearOpcionesSelect($tecGen);
    cachearOpcionesSelect($matGen);

    const mapaTecAMatGeneral = {
      [norm('Técnicas Pictóricas')]: ['Materiales Pictóricos'],
      [norm('Técnicas de Culturas Populares')]: ['Materiales para Culturas Populares'],
      [norm('Técnicas para Ciencias Naturales')]: ['Materiales para Ciencias Naturales']
    };
    const mapaMatATecGeneral = {
      [norm('Materiales Pictóricos')]: ['Técnicas Pictóricas'],
      [norm('Materiales para Culturas Populares')]: ['Técnicas de Culturas Populares'],
      [norm('Materiales para Ciencias Naturales')]: ['Técnicas para Ciencias Naturales']
    };

    let actGen = false;

    window.aplicarFiltroInicialEdicionGeneral = function () {
      if (actGen) return;
      actGen = true;
      const grpTec = obtenerGrupoSeleccionado($tecGen);
      const grpMat = obtenerGrupoSeleccionado($matGen);
      if (grpTec && mapaTecAMatGeneral[norm(grpTec)]) {
        filtrarSelectPorGrupos($matGen, mapaTecAMatGeneral[norm(grpTec)], true);
      } else if (!$tecGen.val() && grpMat && mapaMatATecGeneral[norm(grpMat)]) {
        filtrarSelectPorGrupos($tecGen, mapaMatATecGeneral[norm(grpMat)], true);
      }
      actGen = false;
    };

    $tecGen.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      if (actGen) return;
      actGen = true;
      const grpTec = obtenerGrupoSeleccionado($tecGen);
      if (grpTec && mapaTecAMatGeneral[norm(grpTec)]) {
        filtrarSelectPorGrupos($matGen, mapaTecAMatGeneral[norm(grpTec)], false);
      } else {
        filtrarSelectPorGrupos($matGen, null, false);
        if (!$matGen.val()) {
          filtrarSelectPorGrupos($tecGen, null, false);
        }
      }
      actGen = false;
    });

    $matGen.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      if (actGen) return;
      actGen = true;
      const grpMat = obtenerGrupoSeleccionado($matGen);
      if (!$tecGen.val()) {
        if (grpMat && mapaMatATecGeneral[norm(grpMat)]) {
          filtrarSelectPorGrupos($tecGen, mapaMatATecGeneral[norm(grpMat)], false);
        } else {
          filtrarSelectPorGrupos($tecGen, null, false);
        }
      }
      actGen = false;
    });
  }

  // =========================================================================
  // 2. EDICIÓN ACERVO ARQUEOLÓGICO (#editar-arq-tecnica_manufactura / #editar-arq-tecnica_decorativa <-> #editar-arq-material)
  // =========================================================================
  const $tecManufArq = $('#editar-arq-tecnica_manufactura');
  const $tecDecoArq = $('#editar-arq-tecnica_decorativa');
  const $matArq = $('#editar-arq-material');
  if ($tecManufArq.length && $tecDecoArq.length && $matArq.length) {
    cachearOpcionesSelect($tecManufArq);
    cachearOpcionesSelect($tecDecoArq);
    cachearOpcionesSelect($matArq);

    const mapaTecAMatArq = {
      [norm('Arcillas y Mezclas')]: ['Barro'],
      [norm('Rocas y Minerales')]: ['Roca', 'Lítica'],
      [norm('Metales y Aleaciones')]: ['Metales y Aleaciones'],
      [norm('Material animal')]: ['Cuero', 'Melacológico']
    };
    const mapaMatATecArq = {
      [norm('Barro')]: ['Arcillas y Mezclas'],
      [norm('Roca')]: ['Rocas y Minerales'],
      [norm('Lítica')]: ['Rocas y Minerales'],
      [norm('Metales y Aleaciones')]: ['Metales y Aleaciones'],
      [norm('Cuero')]: ['Material animal'],
      [norm('Melacológico')]: ['Material animal'],
      [norm('Madera')]: null
    };

    let actArq = false;

    function sincronizarArqEdicion(fuente, preservarHistorico) {
      if (actArq) return;
      actArq = true;

      const grpManuf = obtenerGrupoSeleccionado($tecManufArq);
      const grpDeco = obtenerGrupoSeleccionado($tecDecoArq);
      const grpMat = obtenerGrupoSeleccionado($matArq);

      if (fuente === 'manufactura') {
        if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpManuf)], preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf], preservarHistorico);
        } else if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpDeco)], preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco], preservarHistorico);
        } else if (grpMat && mapaMatATecArq[norm(grpMat)]) {
          const tecs = mapaMatATecArq[norm(grpMat)];
          filtrarSelectPorGrupos($tecManufArq, tecs, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, tecs, preservarHistorico);
        } else {
          filtrarSelectPorGrupos($matArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, null, preservarHistorico);
        }
      } else if (fuente === 'decorativa') {
        if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpDeco)], preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco], preservarHistorico);
        } else if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpManuf)], preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf], preservarHistorico);
        } else if (grpMat && mapaMatATecArq[norm(grpMat)]) {
          const tecs = mapaMatATecArq[norm(grpMat)];
          filtrarSelectPorGrupos($tecManufArq, tecs, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, tecs, preservarHistorico);
        } else {
          filtrarSelectPorGrupos($matArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, null, preservarHistorico);
        }
      } else if (fuente === 'material') {
        if (grpMat) {
          const tecs = Object.prototype.hasOwnProperty.call(mapaMatATecArq, norm(grpMat))
            ? mapaMatATecArq[norm(grpMat)]
            : null;
          filtrarSelectPorGrupos($tecManufArq, tecs, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, tecs, preservarHistorico);
        } else if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpManuf)], preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf], preservarHistorico);
        } else if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matArq, mapaTecAMatArq[norm(grpDeco)], preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco], preservarHistorico);
        } else {
          filtrarSelectPorGrupos($matArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecManufArq, null, preservarHistorico);
          filtrarSelectPorGrupos($tecDecoArq, null, preservarHistorico);
        }
      }

      actArq = false;
    }

    window.aplicarFiltroInicialEdicionArqueologico = function () {
      const grpManuf = obtenerGrupoSeleccionado($tecManufArq);
      const grpDeco = obtenerGrupoSeleccionado($tecDecoArq);
      const grpMat = obtenerGrupoSeleccionado($matArq);
      if (grpManuf) sincronizarArqEdicion('manufactura', true);
      else if (grpDeco) sincronizarArqEdicion('decorativa', true);
      else if (grpMat) sincronizarArqEdicion('material', true);
    };

    $tecManufArq.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      sincronizarArqEdicion('manufactura', false);
    });
    $tecDecoArq.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      sincronizarArqEdicion('decorativa', false);
    });
    $matArq.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      sincronizarArqEdicion('material', false);
    });
  }

  // =========================================================================
  // 3. EDICIÓN ACERVO NUMISMÁTICO (#editar-num-tecnica <-> #editar-num-material)
  // =========================================================================
  const $tecNum = $('#editar-num-tecnica');
  const $matNum = $('#editar-num-material');
  if ($tecNum.length && $matNum.length) {
    cachearOpcionesSelect($tecNum);
    cachearOpcionesSelect($matNum);

    const mapaTecAMatNum = {
      [norm('Técnicas de Acuñación y Metalurgia')]: ['Metales y Aleaciones'],
      [norm('Técnicas de Impresión y Papel')]: ['Papel, Cartón y Soportes no Metálicos']
    };
    const mapaMatATecNum = {
      [norm('Metales y Aleaciones')]: ['Técnicas de Acuñación y Metalurgia'],
      [norm('Papel, Cartón y Soportes no Metálicos')]: ['Técnicas de Impresión y Papel']
    };

    let actNum = false;

    window.aplicarFiltroInicialEdicionNumismatica = function () {
      if (actNum) return;
      actNum = true;
      const grpTec = obtenerGrupoSeleccionado($tecNum);
      const grpMat = obtenerGrupoSeleccionado($matNum);
      if (grpTec && mapaTecAMatNum[norm(grpTec)]) {
        filtrarSelectPorGrupos($matNum, mapaTecAMatNum[norm(grpTec)], true);
      } else if (!$tecNum.val() && grpMat && mapaMatATecNum[norm(grpMat)]) {
        filtrarSelectPorGrupos($tecNum, mapaMatATecNum[norm(grpMat)], true);
      }
      actNum = false;
    };

    $tecNum.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      if (actNum) return;
      actNum = true;
      const grpTec = obtenerGrupoSeleccionado($tecNum);
      if (grpTec && mapaTecAMatNum[norm(grpTec)]) {
        filtrarSelectPorGrupos($matNum, mapaTecAMatNum[norm(grpTec)], false);
      } else {
        filtrarSelectPorGrupos($matNum, null, false);
        if (!$matNum.val()) {
          filtrarSelectPorGrupos($tecNum, null, false);
        }
      }
      actNum = false;
    });

    $matNum.off('change.filtroCatEd').on('change.filtroCatEd', function () {
      if (actNum) return;
      actNum = true;
      const grpMat = obtenerGrupoSeleccionado($matNum);
      if (!$tecNum.val()) {
        if (grpMat && mapaMatATecNum[norm(grpMat)]) {
          filtrarSelectPorGrupos($tecNum, mapaMatATecNum[norm(grpMat)], false);
        } else {
          filtrarSelectPorGrupos($tecNum, null, false);
        }
      } else if (!grpMat) {
        const grpTec = obtenerGrupoSeleccionado($tecNum);
        filtrarSelectPorGrupos($matNum, grpTec ? (mapaTecAMatNum[norm(grpTec)] || null) : null, false);
      }
      actNum = false;
    });
  }
}