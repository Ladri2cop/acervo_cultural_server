---
title: Stack Tecnológico y Dependencias
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-02
tags:
  - stack
  - dependencias
  - php
  - mysql
  - javascript
---

# 💻 Stack Tecnológico y Dependencias

Este documento especifica las tecnologías, librerías, estándares de codificación y dependencias que conforman el ecosistema de desarrollo y producción del **Sistema de Gestión de Acervo Cultural**.

---

## 1. Arquitectura de Servidor (Backend)

| Componente | Tecnología / Versión | Propósito / Responsabilidad |
| :--- | :--- | :--- |
| **Sistema Operativo** | Linux (Ubuntu Server / Debian) | Entorno base de ejecución del servidor web y base de datos. |
| **Servidor Web** | Apache HTTP Server 2.4+ | Gestión de tráfico HTTP/HTTPS, enrutamiento con módulo `mod_rewrite`. |
| **Lenguaje Backend** | PHP 8.3+ (servidor actual: PHP 8.3.6) | Lógica de negocio, controladores MVC, procesamiento GD de imágenes y generación de PDFs/Excel. |
| **Motor de Base de Datos** | MySQL 8.0+ / MariaDB 10.6+ | Base de datos relacional con soporte transaccional InnoDB y UTF-8 completo (`utf8mb4`). |
| **Driver de Datos** | PHP Data Objects (PDO) | Capa de abstracción y ejecución de sentencias preparadas contra inyección SQL. |
| **Manejo de Sesiones** | PHP Native Sessions | Almacenamiento seguro del contexto de usuario con cookies protegidas. |

---

## 2. Dependencias del Lado del Cliente (Frontend)

El frontend está construido sin frameworks pesados de compilación previa (como React o Angular), apostando por una carga ligera mediante módulos JavaScript Vanilla y jQuery, integrados con estilos basados en Bootstrap 5:

```mermaid
graph TD
    UI["Frontend UI"] --> CSS["Estilos y Apariencia"]
    UI --> JS["Lógica Interactiva y AJAX"]
    
    CSS --> B5["Bootstrap 5.3.1"]
    CSS --> SB["SB Admin 2 Base"]
    CSS --> BI["Boxicons 2.1.4"]
    CSS --> FA["FontAwesome 5.15"]
    CSS --> CUST["custom-admin.css (Reglas a la medida)"]

    JS --> JQ["jQuery 3.6+"]
    JS --> POP["Popper.js (Dropdown Fixed Strategy)"]
    JS --> DT["DataTables (Tablas dinámicas)"]
    JS --> S2["Select2 (Buscadores en select)"]
    JS --> SW2["SweetAlert2 (Alertas y diálogos)"]
    JS --> MODS["Módulos Propios (acervo.js, prestamos.js, etc.)"]
```

### Detalle de Librerías Frontend:
1. **Bootstrap 5.3.1**: Sistema de rejilla responsiva (grid), componentes de formularios, ventanas modales, badges y dropdowns.
2. **SB Admin 2**: Maquetación de la interfaz administrativa, barra lateral colapsable, barra superior con perfil de usuario y tarjetas informativas.
3. **Boxicons (v2.1.4)**: Catálogo primario de íconos vectoriales del sistema (`bx bx-show`, `bx bx-edit`, `bx bx-trash`, `bx bx-check-circle`, `bx bx-transfer`).
4. **Popper.js**: Motor de posicionamiento matemático para los menús desplegables (`.btn__actions`), configurado en modo `strategy: fixed` para evitar recortes dentro de contenedores con scroll (`.table-responsive`).
5. **DataTables**: Plugin de paginación, ordenamiento multinivel y búsqueda instantánea en tablas de catálogo y revisión.
6. **Select2**: Combos de selección enriquecidos con búsqueda en tiempo real, utilizados en la asignación de museos y selección de piezas para préstamos.
7. **SweetAlert2 y Toastr**: Alertas modales interactivas, confirmaciones destructivas, formularios de observaciones de dictamen y notificaciones flotantes no intrusivas.
8. **Chart.js (`assets/js/admin/Chart.min.js`)**: Gráficas analíticas en tiempo real del Dashboard (tendencia mensual de capturas y distribución patrimonial por acervo).

---

## 3. Dependencias Backend (Composer — `app/composer.json`)

| Paquete | Versión | Uso en SIPAC |
| :--- | :---: | :--- |
| `dompdf/dompdf` | `^2.0` | Generación de Fichas Técnicas PDF (`Dompdf`) y exportación tabular masiva vectorial de 10,000 piezas por bloque (`Dompdf\Cpdf` directo). |
| `phpoffice/phpspreadsheet` | `^5.10` | Exportación a Excel (`.xlsx`) y motor de importación masiva (`AcervoImportador`) con listas desplegables nativas (`DataValidation`). |
| `openspout/openspout` | `^5.3` | Lectura/escritura ligera de hojas de cálculo de alto volumen. |
| `verot/class.upload.php` | `^2.0` | Utilidades de carga y procesamiento de archivos. |
| `phpmailer/phpmailer` | `^6.1` | Envío SMTP de correos electrónicos del sistema. |
| `endroid/qr-code` | `^4.8` | Generación de códigos QR institucionales. |
| `twig/twig` | `^3.0` | Motor de plantillas opcional soportado por Bee Framework. |
| `vlucas/phpdotenv` | `^5.6` | Gestión de variables de entorno. |
| `cocur/slugify` | `^4.4` | Normalización de slugs de roles, permisos y recursos. |

---

## 4. Extensiones y Librerías Auxiliares de PHP

Para el procesamiento de archivos, imágenes optimizadas y reportes, el servidor requiere los siguientes módulos activos en `php.ini`:

- **`pdo_mysql`**: Comunicación con el servidor de base de datos MySQL/MariaDB.
- **`gd`**: Redimensionamiento y compresión JPEG de logotipos y fotografías de piezas para PDFs rápidos (`optimizarImagenParaPdf`), así como soporte de imágenes en `assets/uploads/`.
- **`mbstring`** e **`iconv`**: Manipulación de cadenas multibyte UTF-8 y conversión segura WinAnsi/Windows-1252 para fuentes nativas PDF (`Helvetica`).
- **`json`**: Serialización y deserialización de datos para la API AJAX y los campos `datos_antes` y `datos_despues` de auditoría.
- **`fileinfo`** y **`zip` / `xml`**: Validación del tipo MIME en cargas de archivos y lectura/generación de libros OpenXML (`.xlsx`).

---

## 5. Requisitos de Configuración (`php.ini`)

Para permitir la carga de fotografías de alta resolución correspondientes a las obras patrimoniales:

```ini
; Configuración recomendada para php.ini
upload_max_filesize = 32M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 120
default_charset = "UTF-8"
date.timezone = "America/Mexico_City"
```

---

## 6. Referencias Cruzadas
- Conoce la disposición de archivos en: [[04 - Estructura de Directorios del Proyecto]]
- Consulta la interacción del frontend en: [[05 - Componentes Frontend, Estilos CSS y JavaScript]]
- Revisa las pautas de despliegue en: [[06 - Despliegue, Servidor y Mantenimiento]]

