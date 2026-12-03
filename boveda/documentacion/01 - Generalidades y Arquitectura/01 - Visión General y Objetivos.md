---
title: Visión General y Objetivos del Proyecto
type: overview
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-02
tags:
  - introduccion
  - objetivos
  - marco-institucional
---

# 🏛️ Visión General y Objetivos del Proyecto

## 1. Contexto Institucional
El **Sistema de Inventario Para el Acervo Cultural (SIPAC)** es una plataforma tecnológica institucional desarrollada para la **Secretaría de Cultura y Turismo del Gobierno del Estado de México**. Su propósito primordial es salvaguardar, registrar, clasificar, auditar y controlar el patrimonio material custodiado en los 31 museos, galerías, centros regionales de cultura y recintos históricos bajo su jurisdicción.

El acervo patrimonial del estado abarca **39,522 bienes culturales aprobados** clasificados en tres grandes categorías especializadas:
1. **Acervo General** (19,240 piezas): Obras de arte plástico y visual (pintura, escultura, grabado, textiles, mobiliario histórico, piezas mixtas).
2. **Acervo Arqueológico** (11,315 piezas): Vestigios prehispánicos, piezas cerámicas, líticas y entierros con registro y cotejo de número oficial INAH (Instituto Nacional de Antropología e Historia).
3. **Acervo Numismático** (8,967 piezas): Monedas, medallas conmemorativas, fichas de hacienda y papel moneda de trascendencia histórica, catalogadas con precisión por técnica de manufactura, ensayador, ceca, anverso y reverso.

---

## 2. Objetivos Principales

### 2.1. Custodia e Inventario Fidedigno
- Centralizar en una única base de datos estructurada el expediente técnico, fotográfico y legal de cada bien cultural.
- Eliminar la dispersión de información en hojas de cálculo no estandarizadas o registros físicos vulnerables a pérdida.

### 2.2. Flujo de Revisión y Control de Calidad
- Implementar un flujo de revisión por **Semáforo** (Aprobado, Cambios Solicitados, Rechazado, Pendiente) que garantice que ninguna pieza quede registrada como parte del inventario definitivo sin la previa validación de revisores y administradores autorizados.
- Permitir la retroalimentación continua entre el personal capturista y los revisores institucionales mediante observaciones específicas.

### 2.3. Control de Movilidad y Trazabilidad (Préstamos y Traslados)
- Registrar y fiscalizar cualquier salida de obra de su recinto habitual, ya sea para exposiciones temporales, restauración especializada o traslado definitivo entre recintos.
- Generar folios únicos de movimiento con registro de responsables de entrega, recepción, fechas límite y estado de conservación al momento del retorno.

### 2.4. Seguridad, Integridad y Auditoría Forense
- Registrar de manera inmutable cada inserción, modificación o eliminación de datos, capturando el estado previo (`datos_antes`), el estado resultante (`datos_despues`), usuario responsable, marca de tiempo, dirección IP y dirección MAC del equipo emisor.
- Establecer un control de acceso basado en roles (RBAC) para segregar funciones críticas.

---

## 3. Alcance de los Módulos Funcionales

```mermaid
mindmap
  root((SIPAC - Acervo Cultural))
    Registro y Catalogación
      Acervo General
        Bidimensional - cm
        Tridimensional - medidas
        Ubicación física en museos
        Ubicación topográfica
      Acervo Arqueológico
        No. Registro INAH
        Técnicas de manufactura y decoración
      Acervo Numismático
        Técnica, ensayador y denominación
        Anverso Cara A y Reverso Cara B
    Revisión de Acervo
      Semáforo de Validación
      Observaciones de corrección
      Historial de versiones
    Movilidad de Acervo
      Préstamos temporales y semáforo de plazos
      Transferencias definitivas y dictamen receptor
      Explorador interactivo de colecciones y piezas
      Bloqueo de movimientos simultáneos
    Catálogos e Ingesta Masiva
      8 Catálogos Maestros con borrado lógico
      Importador Masivo Excel y CSV con validaciones
    Auditoría Forense
      Snapshots JSON y trazabilidad de IPs
      Paginación compacta
    Reportes y Salidas
      Visor modal de Ficha Técnica PDF
      Exportación masiva a Excel XLSX
      Exportación masiva a PDF vectorial - 10,000 piezas por parte
```

---

## 4. Notas Relacionadas
- Para consultar la arquitectura técnica: [[02 - Arquitectura Bee Framework MVC]]
- Para explorar el modelo de base de datos: [[01 - Diagrama Entidad-Relación (ERD)]]
- Para la guía del usuario final: [[01 - Inicio de Sesión y Perfiles de Usuario]]

