---
title: Arquitectura Bee Framework MVC
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-02
tags:
  - arquitectura
  - mvc
  - bee-framework
  - php
---

# 🐝 Arquitectura Bee Framework MVC

## 1. Fundamentos y Patrón de Diseño
El sistema está construido sobre el núcleo de **Bee Framework (v1.5.8)**, un framework PHP minimalista, estructurado bajo el patrón arquitectónico **Modelo-Vista-Controlador (MVC)**. Este diseño garantiza una estricta separación entre la lógica de negocio, la capa de persistencia relacional y la presentación de la interfaz de usuario.

```mermaid
flowchart LR
    Browser["Navegador Web"] <--> Routing["Bee::fly() Router"]
    
    subgraph MVC ["Arquitectura Bee Framework"]
        Routing <--> Controller["Controlador (adminController)"]
        Controller <--> Model["Modelos (acervoGeneralModel, etc.)"]
        Model <--> DB[("MySQL / MariaDB (PDO)")]
        Controller <--> View["Vistas (PHP / SB Admin 2 / HTML5)"]
    end
```

---

## 2. Ciclo de Vida de una Petición (Request Lifecycle)

Cada petición entrante al servidor web sigue el siguiente ciclo de resolución:

```mermaid
sequenceDiagram
    autonumber
    actor U as Cliente / Navegador
    participant S as Apache (.htaccess)
    participant F as index.php (Front Controller)
    participant B as Bee::fly() Core
    participant C as adminController
    participant M as Model / Db (PDO)
    participant V as View Template

    U->>S: GET /admin/acervo
    S->>F: Reescribe URI a index.php?uri=admin/acervo
    F->>B: Inicializa constantes y ejecuta Bee::fly()
    B->>B: Parsea URI en [controlador: admin, método: acervo]
    B->>C: Instancia new adminController()
    C->>C: Ejecuta __construct() y check_user_permission()
    C->>M: Consulta registros de acervo mediante PDO
    M-->>C: Retorna arreglos asociativos de datos
    C->>V: Renderiza View::render('admin/acervo/acervoView', $data)
    V-->>U: Respuesta HTML5 + CSS + JavaScript
```

### Fases del Procesamiento:
1. **Reescritura de URL (`.htaccess`)**: El servidor web Apache redirige todas las peticiones que no corresponden a archivos físicos existentes hacia `index.php`.
2. **Punto de Entrada (`index.php`)**: Invoca la clase principal `Bee` mediante el método estático `Bee::fly()`.
3. **Inicialización del Entorno (`app/config/bee_config.php`)**: Define constantes globales del sistema (`URL`, `BASEPATH`, `DB_*`), credenciales de acceso a base de datos, llaves de cifrado (`AUTH_SALT`) y configuraciones de sesión.
4. **Enrutamiento Dinámico**: El enrutador analiza la cadena `$_GET['uri']`, segmentándola mediante delimitadores `/` en:
   - Controlador: `controladorController.php` (ej. `adminController.php`).
   - Método de acción: nombre de la función a ejecutar (ej. `prestamos_transferencias()`).
   - Parámetros adicionales: argumentos pasados por URL posicionalmente.
5. **Control de Acceso y Middleware**: El constructor del controlador valida el estado de la sesión (`check_session()`) y verifica los privilegios RBAC antes de ejecutar cualquier lógica de negocio.
6. **Despacho y Respuesta**: El método correspondiente procesa los datos y devuelve una vista HTML o una respuesta serializada en formato JSON (para peticiones AJAX).

---

## 3. Componentes Principales del Sistema

### 3.1. Front Controller, Núcleo y Configuración
- **`index.php`**: Archivo raíz que inicializa el cargador de clases (`Bee::fly()`).
- **`app/config/bee_config.php`** y **`app/core/settings.php`**: Archivos maestros de configuración que definen:
  - Detección automática del entorno (Local vs Producción) mediante `IS_LOCAL`.
  - Credenciales de base de datos (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) y constantes de directorios (`CONTROLLERS`, `MODELS`, `VIEWS`, `UPLOADS`, `IMAGES_PATH`).
  - Identidad institucional `SIPAC`, política de sesión (`SESSION_TIMEOUT = 1800`, `BEE_COOKIES = false`) y parámetros de seguridad (`AUTH_SALT`).
- **`app/classes/`**: Clases especializadas del núcleo y utilidades de negocio, destacando `Db.php`, `BeePdf.php` (Dompdf + motor vectorial directo `Dompdf\Cpdf`), `AcervoImportador.php` (PhpSpreadsheet), `PaginationHandler.php` (paginación compacta con elipsis) y `BeeRoleManager.php`.

### 3.2. Capa de Controladores (`app/controllers/`)
Los controladores reciben las solicitudes del usuario, invocan los modelos pertinentes, aplican reglas de validación y determinan qué vista o payload JSON debe devolverse:
- **`adminController.php`**: Controlador neurálgico del panel administrativo (~6,200 líneas) que orquesta el dashboard, consulta/edición de acervo, formularios dinámicos, importación masiva, bandeja de revisión, préstamos/transferencias, explorador de colecciones, catálogos maestros, usuarios, roles, perfil, auditoría, fichas técnicas y exportaciones Excel/PDF.
- **`loginController.php`** y **`logoutController.php`**: Gestión de ciclo de vida de sesiones, verificación `password_verify($password . AUTH_SALT, ...)` y cierre por inactividad.
- **`homeController.php`**: Redirección inicial hacia el punto de acceso del sistema.

### 3.3. Capa de Modelos (`app/models/`)
Encapsulan las operaciones CRUD y las consultas relacionales directas sobre las tablas:
- `acervoGeneralModel.php`, `acervoArqueologicoModel.php`, `acervoNumismaticaModel.php`, `acervoModel.php`
- `prestamosModel.php`
- `catalogosModel.php`
- `userModel.php`
- `optionModel.php`

### 3.4. Capa de Vistas y Plantillas (`templates/views/` y `templates/includes/admin/`)
Las vistas utilizan PHP nativo con componentes reutilizables en `templates/includes/admin/`:
- `header.php`, `sidebar.php`, `topbar.php`, `footer.php`, `dashboardTop.php` y `dashboardBottom.php`.
- Módulos específicos en `templates/views/admin/`: `acervo/`, `registrar/`, `importar/`, `revision/`, `prestamos/`, `catalogos/`, `auditoria/`, `usuarios/`, `roles/`, además de `indexView.php` y `perfilView.php`.

---

## 4. Patrón Singleton en la Conexión de Datos (`Db.php`)
Para evitar la sobrecarga por apertura excesiva de sockets a la base de datos MySQL, la clase `Db` implementa el patrón **Singleton**:
- Se mantiene una única instancia compartida del objeto `PDO` a lo largo del hilo de ejecución de la petición PHP.
- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` garantiza que cualquier inconsistencia relacional lance una excepción interceptable.
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC` retorna arreglos indexados por nombre de columna.
- `PDO::ATTR_EMULATE_PREPARES => false` asegura el uso de sentencias preparadas nativas en el motor MySQL, previniendo inyecciones SQL.

---

## 5. Referencias Cruzadas
- Conoce el stack completo en: [[03 - Stack Tecnológico y Dependencias]]
- Profundiza en el modelo de datos en: [[01 - Diagrama Entidad-Relación (ERD)]]
- Consulta los endpoints en: [[04 - Endpoints AJAX y API Interna]]

