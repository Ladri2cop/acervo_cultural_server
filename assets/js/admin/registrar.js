function toggleInstructions(e) {
  const content = document.getElementById("instructionsContent");
  const button = (e && e.currentTarget) ? e.currentTarget : document.getElementById("toggleInstructionsBtn");
  if (!content) return;

  if (content.style.display === "none") {
    content.style.display = "block";
    if (button) button.innerHTML = "<i class='bx bx-hide'></i> Ocultar";
  } else {
    content.style.display = "none";
    if (button) button.innerHTML = "<i class='bx bx-show'></i> Mostrar";
  }
}

$(document).ready(function () {
  const toggleBtn = document.getElementById("toggleInstructionsBtn");
  if (toggleBtn) {
    toggleBtn.addEventListener("click", toggleInstructions);
  }

  // Inicializar Select2 en #select-acervo para evitar opciones en blanco en navegadores
  if (typeof $.fn.select2 !== "undefined" && $("#select-acervo").length) {
    $("#select-acervo").select2({
      placeholder: "Seleccione el tipo de acervo...",
      allowClear: false,
      width: "100%",
      minimumResultsForSearch: Infinity
    });
  }

  const contenedor = document.getElementById("formulario-dinamico");

  $("#select-acervo").on("change", function () {
    const tipo = $(this).val();

    if (!tipo) {
      if (contenedor) contenedor.innerHTML = "";
      const formCard = document.getElementById("formCard");
      if (formCard) formCard.style.display = "none";
      return;
    }

    const formData = new URLSearchParams();
    formData.append("tipo_acervo", tipo);

    fetch("admin/get_formulario_tipo", {
      method: "POST",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
        "X-Requested-With": "XMLHttpRequest",
        "Accept": "application/json"
      },
      body: formData.toString(),
    })
      .then((response) => {
        if (response.status === 403) {
          return response.json().then(data => {
            throw new Error(data.msg || "No tienes permisos suficientes para realizar esta acción.");
          });
        }
        return response.json();
      })
      .then((data) => {
        const formCard = document.getElementById("formCard");

        if (data.status === true || data.status === 200) {
          if (contenedor) contenedor.innerHTML = data.html;
          if (formCard) formCard.style.display = "block";
          inicializarVistaPrevia(); // Ejecutar script para vista previa de fotografía
          inicializarCampoDocumentoPdf(); // Validación y vista previa de documento PDF opcional
          inicializarCamposDinamicos(); // Lógica de dimensiones y ubicación física
          inicializarEnvioFormulario();
        } else {
          const errorMsg = data.msg || data.message || "No tienes permisos suficientes para realizar esta acción.";
          toastr.error(errorMsg, "Acceso Denegado");
          if (contenedor) {
            contenedor.innerHTML = `
              <div class="text-center py-5 text-danger">
                <i class='bx bx-lock-alt bx-lg mb-2'></i>
                <h5 class="fw-bold">${errorMsg}</h5>
              </div>
            `;
          }
          if (formCard) formCard.style.display = "block";
        }
      })
      .catch((error) => {
        const formCard = document.getElementById("formCard");
        const errorMsg = error.message || "No tienes permisos suficientes para realizar esta acción.";
        toastr.error(errorMsg, "Acceso Denegado");
        if (contenedor) {
          contenedor.innerHTML = `
            <div class="text-center py-5 text-danger">
              <i class='bx bx-lock-alt bx-lg mb-2'></i>
              <h5 class="fw-bold">${errorMsg}</h5>
            </div>
          `;
        }
        if (formCard) formCard.style.display = "block";
        console.error("Error en fetch:", error);
      });
  });

  // Si solo hay una opción de acervo permitida para el rol, seleccionarla y cargar formulario
  const selectElem = document.getElementById("select-acervo");
  if (selectElem) {
    const validOptions = Array.from(selectElem.options).filter(opt => opt.value !== "");
    if (validOptions.length === 1) {
      $("#select-acervo").val(validOptions[0].value).trigger("change");
    }
  }
});

function inicializarVistaPrevia() {
  const imageInput = document.getElementById("imageInput") || document.querySelector('input[type="file"][name="fotografia"]');
  const previewContainer = document.getElementById("previewContainer");
  const previewText = document.getElementById("previewText");
  const previewIcon = previewContainer ? previewContainer.querySelector("i") : null;

  if (!imageInput || !previewContainer || !previewText || !previewIcon) return;

  let previewImage = previewContainer.querySelector("img");

  if (!previewImage) {
    previewImage = document.createElement("img");
    previewImage.id = "previewImage";
    previewImage.className = "img-fluid mt-3 fade-in"; // clase animada
    previewImage.style.maxHeight = "300px";
    previewContainer.appendChild(previewImage);
  }

  imageInput.addEventListener("change", function () {
    const file = this.files[0];

    if (file) {
      const reader = new FileReader();
      reader.onload = function (e) {
        previewImage.src = e.target.result;
        previewImage.classList.add("show"); // 👈 activa fade-in
        previewText.innerText = file.name;
        previewText.classList.add("name-image_success");
        previewIcon.style.display = "none";
        previewContainer.classList.add("preview-reverse");
      };
      reader.readAsDataURL(file);
    } else {
      previewImage.src = "";
      previewImage.classList.remove("show");
      previewText.style.display = "inline";
      previewText.classList.remove("name-image_success");
      previewIcon.style.display = "inline";
      previewText.innerText = "No hay imagen seleccionada";
      previewContainer.classList.remove("preview-reverse");
    }
  });
}

function inicializarCampoDocumentoPdf() {
  const pdfInput = document.getElementById("documento-respaldo-pdf");
  const btnQuitar = document.getElementById("btn-quitar-documento-pdf");
  const previewBox = document.getElementById("documento-pdf-preview");
  const nombreSpan = document.getElementById("documento-pdf-nombre");
  const tamanoSpan = document.getElementById("documento-pdf-tamano");

  if (!pdfInput) return;

  const limpiarPdf = function () {
    pdfInput.value = "";
    if (previewBox) previewBox.classList.add("d-none");
    if (btnQuitar) btnQuitar.classList.add("d-none");
    if (nombreSpan) nombreSpan.textContent = "";
    if (tamanoSpan) tamanoSpan.textContent = "";
  };

  const formatearBytes = function (bytes) {
    if (!bytes || bytes <= 0) return "0 KB";
    if (bytes < 1024 * 1024) {
      return (bytes / 1024).toFixed(1) + " KB";
    }
    return (bytes / (1024 * 1024)).toFixed(2) + " MB";
  };

  pdfInput.addEventListener("change", function () {
    const file = this.files && this.files[0] ? this.files[0] : null;
    if (!file) {
      limpiarPdf();
      return;
    }

    const nombre = (file.name || "").toLowerCase();
    const tipo = (file.type || "").toLowerCase();
    const esExtensionPdf = nombre.endsWith(".pdf");
    const esMimeValido = !tipo || tipo === "application/pdf" || tipo === "application/x-pdf";

    if (!esExtensionPdf || !esMimeValido) {
      limpiarPdf();
      toastr.error("Solo se permiten archivos en formato PDF (.pdf).", "Formato no permitido");
      return;
    }

    const maxBytes = 20 * 1024 * 1024;
    if (file.size > maxBytes) {
      limpiarPdf();
      toastr.error("El documento PDF excede el tamaño máximo permitido de 20 MB.", "Archivo demasiado grande");
      return;
    }

    if (nombreSpan) nombreSpan.textContent = file.name;
    if (tamanoSpan) tamanoSpan.textContent = formatearBytes(file.size);
    if (previewBox) previewBox.classList.remove("d-none");
    if (btnQuitar) btnQuitar.classList.remove("d-none");
  });

  if (btnQuitar) {
    btnQuitar.addEventListener("click", limpiarPdf);
  }
}

function inicializarCamposDinamicos() {
  // 1. Lógica para dimensiones en Acervo General: Bidimensional vs Tridimensional
  const radiosDimension = $('input[name="tipo_dimension"]');
  if (radiosDimension.length) {
    function toggleDimensiones() {
      const valor = $('input[name="tipo_dimension"]:checked').val();
      if (valor === 'tridimensional') {
        $('.container-campo-cm').hide();
        $('#cm').prop('disabled', true).val('');
        $('.container-campo-medidas').show();
        $('#medidas').prop('disabled', false);
      } else {
        $('.container-campo-cm').show();
        $('#cm').prop('disabled', false);
        $('.container-campo-medidas').hide();
        $('#medidas').prop('disabled', true).val('');
      }
    }
    radiosDimension.off('change').on('change', toggleDimensiones);
    toggleDimensiones();

    // Auto-seleccionar dimensión según el tipo de obra (Acuerdo 1 Minuta)
    const selectTipoGeneral = $('#tipo');
    if (selectTipoGeneral.length) {
      selectTipoGeneral.off('change.tipoDim').on('change.tipoDim', function() {
        const val = $(this).val();
        const tridimensionales = ['Escultura', 'Mobiliario', 'Cerámica', 'Objeto', 'Otro'];
        const bidimensionales = ['Pintura', 'Dibujo', 'Grabado', 'Fotografía', 'Acuarela', 'Textil'];
        if (tridimensionales.includes(val)) {
          $('input[name="tipo_dimension"][value="tridimensional"]').prop('checked', true).trigger('change');
        } else if (bidimensionales.includes(val)) {
          $('input[name="tipo_dimension"][value="bidimensional"]').prop('checked', true).trigger('change');
        }
      });
    }
  }

  // 2. Lógica para dimensiones en Acervo Numismático: Bidimensional vs Tridimensional (Acuerdo 15 Minuta)
  const radiosDimensionNum = $('input[name="tipo_dimension_num"]');
  if (radiosDimensionNum.length) {
    function toggleDimensionesNum() {
      const valor = $('input[name="tipo_dimension_num"]:checked').val();
      if (valor === 'bidimensional') {
        $('.container-campo-num-cm').show();
        $('#num-cm').prop('disabled', false);
        $('.container-campo-num-medidas').hide();
        $('#num-medidas').prop('disabled', true).val('');
      } else {
        $('.container-campo-num-cm').hide();
        $('#num-cm').prop('disabled', true).val('');
        $('.container-campo-num-medidas').show();
        $('#num-medidas').prop('disabled', false);
      }
    }
    radiosDimensionNum.off('change').on('change', toggleDimensionesNum);
    toggleDimensionesNum();

    // Auto-seleccionar dimensión según tipo de acervo numismático
    const selectTipoNum = $('#tipo-obra-num');
    if (selectTipoNum.length) {
      selectTipoNum.off('change.tipoDimNum').on('change.tipoDimNum', function() {
        const val = $(this).val();
        const bidimensionales = ['Billetes o notafilia', 'Filatelia', 'Loterofilia', 'Acciones', 'Documentos fiduciarios', 'Sellos'];
        const tridimensionales = ['Monedas', 'Medallística', 'Tlacos', 'Condecoraciones', 'Otro'];
        if (bidimensionales.includes(val)) {
          $('input[name="tipo_dimension_num"][value="bidimensional"]').prop('checked', true).trigger('change');
        } else if (tridimensionales.includes(val)) {
          $('input[name="tipo_dimension_num"][value="tridimensional"]').prop('checked', true).trigger('change');
        }
      });
    }
  }

  // 3. Lógica para Ubicación Física: Museos de la Secretaría vs Otro
  const selectUbi = $('#ubicacion-fisica');
  if (selectUbi.length) {
    function toggleUbiOtro() {
      const valor = selectUbi.val();
      const containerOtro = $('.container-ubicacion-otro');
      const inputOtro = $('#ubicacion-fisica-otro');

      if (valor === 'Otro') {
        containerOtro.slideDown(200);
        inputOtro.prop('required', true);
      } else {
        containerOtro.slideUp(200);
        inputOtro.prop('required', false).val('');
      }
    }
    selectUbi.off('change').on('change', toggleUbiOtro);
    toggleUbiOtro();
  }

  // 4. Filtrado dependiente Técnica <-> Material por disciplina/categoría (General, Arqueológico y Numismático)
  inicializarFiltroTecnicaMaterial();
}

function inicializarFiltroTecnicaMaterial() {
  const norm = (str) =>
    (str || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();

  // Guarda una instantánea inmutable de los <optgroup> originales del <select>
  function cachearOpcionesOriginales($select) {
    if (!$select.length || $select.data('origCatalogoCache')) return;
    const $placeholder = $select.children('option').first().clone();
    const grupos = [];
    $select.children('optgroup').each(function () {
      grupos.push({
        label: $(this).attr('label') || '',
        labelNorm: norm($(this).attr('label') || ''),
        html: this.outerHTML
      });
    });
    $select.data('origCatalogoCache', {
      placeholderHtml: $placeholder.length ? $placeholder[0].outerHTML : '<option value="">Seleccione una opción...</option>',
      grupos: grupos
    });
  }

  // Obtiene la etiqueta del <optgroup> de la opción actualmente seleccionada
  function obtenerGrupoSeleccionado($select) {
    if (!$select.length) return '';
    const el = $select[0];
    if (!el || el.selectedIndex < 0) return '';
    const opt = el.options[el.selectedIndex];
    if (!opt || !opt.value) return '';
    const og = opt.closest('optgroup');
    return og ? (og.getAttribute('label') || '') : '';
  }

  // Reconstruye un <select> dejando únicamente los <optgroup> permitidos (o todos si allowedLabels es null)
  function filtrarSelectPorGrupos($select, allowedLabels) {
    if (!$select.length) return;
    cachearOpcionesOriginales($select);
    const cache = $select.data('origCatalogoCache');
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

    // Conservar selección previa solo si existe dentro de los grupos visibles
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
      }
    }
    if (!restaurado) {
      $select.val('');
    }

    // Mostrar/ocultar indicador visual de filtro activo debajo del campo
    const $contenedor = $select.closest('.mb-3, .form-group').length ? $select.closest('.mb-3, .form-group') : $select.parent();
    $contenedor.find('.filtro-tecnica-material-hint').remove();
    if (allowedNorm && gruposVisiblesLabels.length > 0 && gruposVisiblesLabels.length < cache.grupos.length) {
      $select.after(
        `<small class="text-primary d-block mt-1 filtro-tecnica-material-hint" style="font-size: 0.76rem;"><i class='bx bx-filter-alt'></i> Mostrando solo: <strong>${gruposVisiblesLabels.join(', ')}</strong></small>`
      );
    }
  }

  let actualizando = false;

  // =========================================================================
  // CASO A: ACERVO GENERAL (#tecnica <-> #material)
  // =========================================================================
  const $tecGen = $('#tecnica');
  const $matGen = $('#material');
  const $tecManufArq = $('#tecnica-manufactura');
  const $tecDecoArq = $('#tecnica-decorativa');
  const $tecNum = $('#tecnica-num');

  if ($tecGen.length && $matGen.length && !$tecManufArq.length && !$tecNum.length) {
    cachearOpcionesOriginales($tecGen);
    cachearOpcionesOriginales($matGen);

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

    // Restaurar estado limpio (útil tras form.reset())
    filtrarSelectPorGrupos($tecGen, null);
    filtrarSelectPorGrupos($matGen, null);

    $tecGen.off('change.filtroCat').on('change.filtroCat', function () {
      if (actualizando) return;
      actualizando = true;
      const grpTec = obtenerGrupoSeleccionado($tecGen);
      if (grpTec && mapaTecAMatGeneral[norm(grpTec)]) {
        filtrarSelectPorGrupos($matGen, mapaTecAMatGeneral[norm(grpTec)]);
      } else {
        filtrarSelectPorGrupos($matGen, null);
        // Si tampoco hay material seleccionado, restaurar técnicas también
        if (!$matGen.val()) {
          filtrarSelectPorGrupos($tecGen, null);
        }
      }
      actualizando = false;
    });

    $matGen.off('change.filtroCat').on('change.filtroCat', function () {
      if (actualizando) return;
      actualizando = true;
      const grpMat = obtenerGrupoSeleccionado($matGen);
      if (!$tecGen.val()) {
        if (grpMat && mapaMatATecGeneral[norm(grpMat)]) {
          filtrarSelectPorGrupos($tecGen, mapaMatATecGeneral[norm(grpMat)]);
        } else {
          filtrarSelectPorGrupos($tecGen, null);
        }
      }
      actualizando = false;
    });
    return;
  }

  // =========================================================================
  // CASO B: ACERVO ARQUEOLÓGICO (#tecnica-manufactura / #tecnica-decorativa <-> #material)
  // =========================================================================
  if ($tecManufArq.length && $tecDecoArq.length && $matGen.length) {
    cachearOpcionesOriginales($tecManufArq);
    cachearOpcionesOriginales($tecDecoArq);
    cachearOpcionesOriginales($matGen);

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

    filtrarSelectPorGrupos($tecManufArq, null);
    filtrarSelectPorGrupos($tecDecoArq, null);
    filtrarSelectPorGrupos($matGen, null);

    function sincronizarArqueologico(fuente) {
      if (actualizando) return;
      actualizando = true;

      const grpManuf = obtenerGrupoSeleccionado($tecManufArq);
      const grpDeco = obtenerGrupoSeleccionado($tecDecoArq);
      const grpMat = obtenerGrupoSeleccionado($matGen);

      if (fuente === 'manufactura') {
        if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpManuf)]);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf]);
        } else if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpDeco)]);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco]);
        } else if (grpMat && mapaMatATecArq[norm(grpMat)]) {
          const tecs = mapaMatATecArq[norm(grpMat)];
          filtrarSelectPorGrupos($tecManufArq, tecs);
          filtrarSelectPorGrupos($tecDecoArq, tecs);
        } else {
          filtrarSelectPorGrupos($matGen, null);
          filtrarSelectPorGrupos($tecManufArq, null);
          filtrarSelectPorGrupos($tecDecoArq, null);
        }
      } else if (fuente === 'decorativa') {
        if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpDeco)]);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco]);
        } else if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpManuf)]);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf]);
        } else if (grpMat && mapaMatATecArq[norm(grpMat)]) {
          const tecs = mapaMatATecArq[norm(grpMat)];
          filtrarSelectPorGrupos($tecManufArq, tecs);
          filtrarSelectPorGrupos($tecDecoArq, tecs);
        } else {
          filtrarSelectPorGrupos($matGen, null);
          filtrarSelectPorGrupos($tecManufArq, null);
          filtrarSelectPorGrupos($tecDecoArq, null);
        }
      } else if (fuente === 'material') {
        if (grpMat) {
          const tecs = Object.prototype.hasOwnProperty.call(mapaMatATecArq, norm(grpMat))
            ? mapaMatATecArq[norm(grpMat)]
            : null;
          filtrarSelectPorGrupos($tecManufArq, tecs);
          filtrarSelectPorGrupos($tecDecoArq, tecs);
        } else if (grpManuf && mapaTecAMatArq[norm(grpManuf)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpManuf)]);
          filtrarSelectPorGrupos($tecDecoArq, [grpManuf]);
        } else if (grpDeco && mapaTecAMatArq[norm(grpDeco)]) {
          filtrarSelectPorGrupos($matGen, mapaTecAMatArq[norm(grpDeco)]);
          filtrarSelectPorGrupos($tecManufArq, [grpDeco]);
        } else {
          filtrarSelectPorGrupos($matGen, null);
          filtrarSelectPorGrupos($tecManufArq, null);
          filtrarSelectPorGrupos($tecDecoArq, null);
        }
      }

      actualizando = false;
    }

    $tecManufArq.off('change.filtroCat').on('change.filtroCat', function () {
      sincronizarArqueologico('manufactura');
    });
    $tecDecoArq.off('change.filtroCat').on('change.filtroCat', function () {
      sincronizarArqueologico('decorativa');
    });
    $matGen.off('change.filtroCat').on('change.filtroCat', function () {
      sincronizarArqueologico('material');
    });
    return;
  }

  // =========================================================================
  // CASO C: ACERVO NUMISMÁTICO (#tecnica-num <-> #material)
  // =========================================================================
  if ($tecNum.length && $matGen.length) {
    cachearOpcionesOriginales($tecNum);
    cachearOpcionesOriginales($matGen);

    const mapaTecAMatNum = {
      [norm('Técnicas de Acuñación y Metalurgia')]: ['Metales y Aleaciones'],
      [norm('Técnicas de Impresión y Papel')]: ['Papel, Cartón y Soportes no Metálicos']
    };
    const mapaMatATecNum = {
      [norm('Metales y Aleaciones')]: ['Técnicas de Acuñación y Metalurgia'],
      [norm('Papel, Cartón y Soportes no Metálicos')]: ['Técnicas de Impresión y Papel']
    };

    filtrarSelectPorGrupos($tecNum, null);
    filtrarSelectPorGrupos($matGen, null);

    $tecNum.off('change.filtroCat').on('change.filtroCat', function () {
      if (actualizando) return;
      actualizando = true;
      const grpTec = obtenerGrupoSeleccionado($tecNum);
      if (grpTec && mapaTecAMatNum[norm(grpTec)]) {
        filtrarSelectPorGrupos($matGen, mapaTecAMatNum[norm(grpTec)]);
      } else {
        filtrarSelectPorGrupos($matGen, null);
        if (!$matGen.val()) {
          filtrarSelectPorGrupos($tecNum, null);
        }
      }
      actualizando = false;
    });

    $matGen.off('change.filtroCat').on('change.filtroCat', function () {
      if (actualizando) return;
      actualizando = true;
      const grpMat = obtenerGrupoSeleccionado($matGen);
      if (!$tecNum.val()) {
        if (grpMat && mapaMatATecNum[norm(grpMat)]) {
          filtrarSelectPorGrupos($tecNum, mapaMatATecNum[norm(grpMat)]);
        } else {
          filtrarSelectPorGrupos($tecNum, null);
        }
      } else if (!grpMat) {
        // Si limpió el material pero sigue habiendo técnica, mantener materiales filtrados por técnica
        const grpTec = obtenerGrupoSeleccionado($tecNum);
        filtrarSelectPorGrupos($matGen, grpTec ? (mapaTecAMatNum[norm(grpTec)] || null) : null);
      }
      actualizando = false;
    });
  }
}

function inicializarEnvioFormulario() {
  const form = document.getElementById("nuevo-registro");

  if (!form) return;

  form.addEventListener("submit", function (e) {
    e.preventDefault(); // 👈 Evita el envío tradicional

    // Validación previa para Ubicación Física = 'Otro'
    const selectUbi = $('#ubicacion-fisica');
    if (selectUbi.length && selectUbi.val() === 'Otro') {
      const ubiOtro = ($('#ubicacion-fisica-otro').val() || '').trim();
      if (!ubiOtro) {
        toastr.warning('Por favor especifica la sede o dependencia en Ubicación Física.', 'Campo Requerido');
        $('#ubicacion-fisica-otro').focus();
        return;
      }
    }

    // Validación previa del documento PDF opcional (solo si el usuario seleccionó uno)
    const pdfInput = document.getElementById("documento-respaldo-pdf");
    if (pdfInput && pdfInput.files && pdfInput.files[0]) {
      const pdfFile = pdfInput.files[0];
      const nombrePdf = (pdfFile.name || "").toLowerCase();
      const tipoPdf = (pdfFile.type || "").toLowerCase();
      if (!nombrePdf.endsWith(".pdf") || (tipoPdf && tipoPdf !== "application/pdf" && tipoPdf !== "application/x-pdf")) {
        toastr.error("El archivo de respaldo debe estar en formato PDF (.pdf).", "Formato no permitido");
        pdfInput.focus();
        return;
      }
      if (pdfFile.size > 20 * 1024 * 1024) {
        toastr.error("El documento PDF excede el tamaño máximo permitido de 20 MB.", "Archivo demasiado grande");
        pdfInput.focus();
        return;
      }
    }

    const formData = new FormData(form); // 👈 Captura todos los campos y archivos
    const endpoint = form.getAttribute("action") || "admin/post_registro";

    fetch(endpoint, {
      method: "POST",
      headers: {
        "X-Requested-With": "XMLHttpRequest",
        "Accept": "application/json"
      },
      body: formData,
    })
      .then((response) => {
        if (response.status === 403) {
          return response.json().then(data => {
            throw new Error(data.msg || "No tienes permisos suficientes para realizar esta acción.");
          });
        }
        return response.json();
      })
      .then((data) => {
        if (data.status === 200) {
          // ✅ Mostrar mensaje sin redirigir
          toastr.success(data.msg || "Registro guardado con éxito.", "EXCELENTE");
          console.log("Datos recibidos:", data);
          form.reset();
          setTimeout(inicializarCamposDinamicos, 50);
          const previewImage = document.getElementById("previewImage");
          const previewText = document.getElementById("previewText");
          const previewContainer = document.getElementById("previewContainer");
          const previewIcon = previewContainer ? previewContainer.querySelector("i") : null;
          if (previewImage) {
            previewImage.src = "";
            previewImage.classList.remove("show");
          }
          if (previewText) previewText.style.display = "inline";
          if (previewIcon) previewIcon.style.display = "inline";
          if (previewContainer) window.scrollTo({ top: 0, behavior: "smooth" });
          if (previewText) previewText.classList.remove("name-image_success");
          if (previewText) previewText.innerText = "No hay imagen seleccionada";
          if (previewContainer) previewContainer.classList.remove("preview-reverse");
          const pdfPreview = document.getElementById("documento-pdf-preview");
          const btnQuitarPdf = document.getElementById("btn-quitar-documento-pdf");
          const pdfNombre = document.getElementById("documento-pdf-nombre");
          const pdfTamano = document.getElementById("documento-pdf-tamano");
          if (pdfPreview) pdfPreview.classList.add("d-none");
          if (btnQuitarPdf) btnQuitarPdf.classList.add("d-none");
          if (pdfNombre) pdfNombre.textContent = "";
          if (pdfTamano) pdfTamano.textContent = "";
        } else {
          toastr.error(
            data.msg || data.message || "No tienes permisos suficientes para realizar esta acción.",
            "Acceso Denegado"
          );
          console.error("Error en datos recibidos:", data);
        }
      })
      .catch((error) => {
        console.error("Error al enviar el formulario:", error);
        toastr.error(error.message || "No tienes permisos suficientes para realizar esta acción.", "Acceso Denegado");
      });
  });
}
