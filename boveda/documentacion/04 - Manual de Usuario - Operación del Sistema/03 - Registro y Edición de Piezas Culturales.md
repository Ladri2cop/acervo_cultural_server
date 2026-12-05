---
title: Registro y Edición de Piezas Culturales
type: user-guide
project: Sistema de Gestión de Acervo Cultural
date: 2026-12-04
tags:
  - registro
  - edicion
  - formularios
  - manual-usuario
---

# 📝 Registro y Edición de Piezas Culturales

Esta sección detalla el procedimiento que debe seguir el personal capturista y administrativo para dar de alta una nueva pieza o actualizar un expediente existente.

---

## 1. Acceso al Módulo de Registro

1. En la barra lateral izquierda, haz clic en **"Registrar"** (`/admin/registrar`).
2. Se presentará una pantalla con un selector inicial para elegir el tipo de acervo:
   - **Acervo General**
   - **Acervo Arqueológico**
   - **Acervo Numismático**

> [!TIP]
> **Mejora Visual Aplicada**: Las opciones del menú desplegable de selección de acervo se muestran con contraste optimizado en texto oscuro desde el primer clic, facilitando su visualización en cualquier resolución de pantalla.

---

## 2. Formulario de Alta: Acervo General (Paso a Paso)

Al seleccionar **Acervo General**, el sistema desplegará el formulario dinámico. Completa los campos conforme a las siguientes pautas:

```mermaid
flowchart TD
    Inicio["Iniciar Registro"] --> Id["1. Datos de Identificación (Código, Inventario, Título)"]
    Id --> Dim{"2. ¿Tipo de Pieza?"}
    
    Dim -- Bidimensional --> Radio2D["Seleccionar 'Bidimensional' -> Capturar Centímetros (cm)"]
    Dim -- Tridimensional --> Radio3D["Seleccionar 'Tridimensional' -> Capturar Medidas Completas"]
    
    Radio2D --> Cur["3. Datos De revisión (Autor, Año, Técnica, Material)"]
    Radio3D --> Cur
    
    Cur --> Ubi["4. Ubicación"]
    Ubi --> UbiFis{"¿Ubicación Física?"}
    UbiFis -- Museo Oficial --> SelMus["Elegir museo del catálogo"]
    UbiFis -- Sede Externa --> SelOtro["Elegir 'Otro' -> Especificar dependencia externa"]
    
    SelMus --> UbiTop["Capturar Ubicación Topográfica (Sala, Estante, Bóveda)"]
    SelOtro --> UbiTop
    
    UbiTop --> Foto["5. Cargar Fotografía y Estado de Conservación"]
    Foto --> Enviar["Guardar -> Estatus 'Pendiente' en Semáforo"]
```

### 2.1. Identificación Básica y Tipo de Control
- **Tipo de Control (`es_sicopa`)**: Selector obligatorio entre **Control Interno (`0`)** y **SICOPA (`1`)**, disponible en los tres acervos, reflejado en filtros del catálogo, expedientes y KPIs del Dashboard.
- **Código Interno**: Clave institucional de control patrimonial (ej. `SCYT-AG-2026-015`).
- **No. de Inventario**: Folio de inventario gubernamental oficial.
- **Nombre o Título de la Pieza**: Título catalogado de la obra.

### 2.2. Conmutador de Dimensiones (Bidimensional vs. Tridimensional)
Para evitar confusiones en la captura, se dispone de botones de selección dimensional:
- 🔘 **Bidimensional (Pinturas, dibujos, lienzos, grabados, fotografías)**:
  - Al marcar esta opción, se habilita el campo **Centímetros (cm)**.
  - Formato sugerido: `Alto x Ancho cm` (ejemplo: `120 x 85 cm`).
- 🔘 **Tridimensional (Esculturas, mobiliario, piezas mixtas, monumentos)**:
  - Al marcar esta opción, se habilita el campo **Medidas**.
  - Formato sugerido: Detallar cotas completas (ejemplo: `Alto: 45 cm, Ancho: 30 cm, Profundidad: 25 cm, Peso: 12 kg`).

> [!IMPORTANT]
> **Simplificación y Homologación de Formularios (v2.0.3)**:
> - Conforme a la normativa técnica institucional, se retiraron los campos en desuso `Materia` y `Colección` en **Acervo General**, **Acervo Numismático** y **Acervo Arqueológico** (dejando los tres acervos homologados). Toda la información referente a la constitución física se registra en el campo estandarizado **Material**.
> - En **Acervo Numismático** se incorporó el campo **Técnica de Manufactura** (`tecnica`) en Registro, Edición, Detalle ("Ver") y Ficha Técnica PDF.
> - Los formularios de **Registrar**, **Editar** y el modal **Ver Pieza** siguen exactamente el mismo **orden ergonómico por bloques temáticos** (*1. Identificación y Control*, *2. Autoría / Procedencia y Cronología*, *3. Características Físicas y Técnicas*, *4. Dimensiones*, *5. Ubicación y Conservación*, *6. Descripción y Observaciones*, *7. Registro Fotográfico*), y el modal *Ver Pieza* incluye acceso directo al visor de **Ficha Técnica PDF**.

### 2.3. Ubicación: Física vs. Topográfica
- **Ubicación Física (Inmueble / Museo)**:
  - Despliega el catálogo oficial de museos administrados por la Secretaría.
  - **Sedes Externas**: Si la obra está resguardada fuera de la red de museos (por ejemplo, en el Despacho de la Secretaría de Finanzas o en una galería en comodato), selecciona la opción **"Otro"**. Inmediatamente aparecerá un campo de texto adicional para capturar la sede externa correspondiente.
- **Ubicación Topográfica (Coordenadas internas)**:
  - Especifica la localización micro al interior del inmueble (ejemplo: *Bóveda de Seguridad 2, Estante 4, Nivel B* o *Sala 3 Virreinal, Muro Norte*).

### 2.4. Fotografía, Documento de Respaldo PDF y Conservación
- **Estado de Conservación**: Selecciona entre *Excelente*, *Bueno*, *Regular*, *Malo* o *En Restauración* (al cambiar una pieza a *En Restauración*, se vincula automáticamente con el módulo de [[09 - Gestión de Restauración de Acervo]] una vez aprobada en Revisión).
- **Fotografía de la Pieza**: Carga un archivo de imagen nítido en formato JPG, PNG o WebP (tamaño máximo recomendado: 32 MB).
- **Documento de Respaldo (PDF)**: Permite adjuntar documentación oficial de respaldo en formato `.pdf` (`documento_respaldo`), visualizable y descargable desde el detalle de la pieza y en **Ver Expediente** de Revisión de Acervo.
- **Descripción y Observaciones**: Anota peculiaridades estilísticas, firmas visibles, sellos en reverso o desprendimientos observados.

### 2.5. Filtrado Dinámico Dependiente entre Técnica y Material
Para prevenir inconsistencias de catalogación, los desplegables de **Técnica** y **Material** se sincronizan automáticamente por disciplina en los tres acervos:
- **Acervo General**:
  - *Técnicas Pictóricas* ➔ Muestra solo *Materiales Pictóricos*.
  - *Técnicas de Culturas Populares* ➔ Muestra solo *Materiales para Culturas Populares*.
  - *Técnicas para Ciencias Naturales* ➔ Muestra solo *Materiales para Ciencias Naturales*.
- **Acervo Arqueológico**:
  - *Arcillas y Mezclas* ➔ Muestra solo *Barro* (y sincroniza técnicas manufactura/decorativa).
  - *Rocas y Minerales* ➔ Muestra solo *Roca* y *Lítica*.
  - *Metales y Aleaciones* ➔ Muestra solo *Metales y Aleaciones*.
  - *Material animal* ➔ Muestra solo *Cuero* y *Melacológico*.
- **Acervo Numismático**:
  - *Técnicas de Acuñación y Metalurgia* ➔ Muestra solo *Metales y Aleaciones*.
  - *Técnicas de Impresión y Papel* ➔ Muestra solo *Papel, Cartón y Soportes no Metálicos*.
- Al limpiar la selección del campo principal, se restauran automáticamente todas las categorías disponibles.

---

## 3. Envío y Estado Inicial de Revisión

Al presionar el botón **"Guardar Pieza"**:
1. El sistema valida que todos los campos obligatorios estén completos.
2. La imagen se almacena en el servidor y se genera el registro en la base de datos.
3. La pieza ingresa con estatus de revisión **"Pendiente"** (marcador azul) y se canaliza a la **Bandeja de Revisión** para dictamen de los revisores.

---

## 4. Edición de Piezas con "Cambios Solicitados"

Si un revisor o administrador evaluó tu pieza y solicitó modificaciones:
1. Recibirás el registro en tu listado con el distintivo amarillo **"Cambios Solicitados"**.
2. Haz clic en el menú **"Acciones"** y selecciona **"Editar Pieza"**.
3. En la parte superior del formulario podrás leer las **Observaciones del Revisor** y la lista de **campos marcados para corrección**:
   - Cada campo señalado se resalta visualmente en **ámbar** (con la nota específica del revisor si existe).
   - Conforme modificas cada campo marcado, su indicador cambia automáticamente a **verde**.
   - El sistema bloquea el reenvío (tanto en navegador como en servidor) hasta que **todos los campos marcados** hayan sido efectivamente corregidos.
4. Haz clic en **"Reenviar a Revisión"**. La pieza regresará al semáforo junto con una tabla comparativa automática de cambios para su autorización definitiva.

---

## 5. Referencias Cruzadas
- Conoce el proceso de aprobación de revisión: [[04 - Flujo de Revisión y Semáforo de Aprobación]]
- Consulta el catálogo de piezas aprobadas: [[02 - Exploración, Búsqueda y Filtrado del Acervo]]
- Préstamos y movimientos de piezas: [[05 - Gestión de Préstamos y Transferencias]]

