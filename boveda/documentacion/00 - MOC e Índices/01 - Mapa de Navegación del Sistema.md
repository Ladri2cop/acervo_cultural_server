---
title: Mapa de Navegación del Sistema
type: guide
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - navegacion
  - arquitectura
  - diagramas
  - flujos
---

# 🗺️ Mapa de Navegación del Sistema

Esta nota describe la topología de navegación de la aplicación web, ilustrando las rutas accesibles según los roles de usuario y los flujos de interacción entre módulos.

---

## 1. Diagrama de Flujo de Navegación Global

El acceso a los diferentes módulos está gobernado por el estado de autenticación y los permisos RBAC (Role-Based Access Control) del usuario.

```mermaid
flowchart TD
    Inicio["/ (Home / Login)"] --> AuthCheck{"¿Sesión Activa?"}
    
    AuthCheck -- No --> LoginForm["/login (Formulario de Ingreso)"]
    LoginForm --> ValidaCred{"Validar Credenciales"}
    ValidaCred -- Inválidas --> LoginForm
    ValidaCred -- Válidas --> Dashboard["/admin (Dashboard Principal)"]
    
    AuthCheck -- Sí --> Dashboard
    
    Dashboard --> NavMenu["Barra Lateral de Navegación"]
    
    NavMenu --> ModAcervo["/admin/acervo (Catálogo Unificado)"]
    NavMenu --> ModRegistrar["/admin/registrar (Alta de Bienes Culturales)"]
    NavMenu --> ModImportar["/admin/importar (Importador Masivo Excel/CSV)"]
    NavMenu --> ModRevision["/admin/revision (Revisión y Semáforo)"]
    NavMenu --> ModPrestamos["/admin/prestamos_transferencias (Movimientos)"]
    NavMenu --> ModRestauracion["/admin/restauracion (Restauración de Acervo)"]
    NavMenu --> ModAuditoria["/admin/auditoria (Bitácora de Eventos)"]
    NavMenu --> ModUsuarios["/admin/usuarios (Gestión de Personal)"]
    NavMenu --> ModRoles["/admin/roles (Control de Privilegios)"]
    NavMenu --> ModCatalogos["/admin/catalogos (Tablas Maestras)"]
    NavMenu --> ModPerfil["/admin/perfil (Mi Cuenta)"]
    NavMenu --> Logout["/logout (Cerrar Sesión)"]
    
    ModAcervo --> SubGen["Acervo General"]
    ModAcervo --> SubArq["Acervo Arqueológico"]
    ModAcervo --> SubNum["Acervo Numismático"]
    ModAcervo --> FichaTec["Ficha Técnica Modal / Vista"]
    
    ModRevision --> RevDetalle["Modal de Evaluación de Revisión"]
    RevDetalle --> RevAccion["Aprobar / Solicitar Cambios / Rechazar"]
    
    ModPrestamos --> MovNuevo["Registrar Movimiento (Préstamo / Traslado)"]
    ModPrestamos --> MovDevolver["Registrar Devolución"]
    ModPrestamos --> MovCancelar["Cancelar Movimiento"]
    ModPrestamos --> MovDetalle["Expediente Completo del Movimiento"]

    ModRestauracion --> RestNueva["Enviar Pieza a Restauración"]
    ModRestauracion --> RestNotas["Bitácora de Notas y Avances"]
    ModRestauracion --> RestFinalizar["Finalizar con Dictamen PDF"]
    ModRestauracion --> RestFormatos["Formatos Verificación Interna/Externa"]
```

---

## 2. Mapa de Rutas y Controladores

A continuación se detalla la correspondencia entre las URIs del sistema, los métodos en los controladores y las vistas asociadas:

| URI del Sistema | Controlador / Método | Archivo de Vista | Descripción Funcional |
| :--- | :--- | :--- | :--- |
| `/login` | `loginController->index()` | `login/loginView.php` | Formulario de autenticación por usuario y contraseña. |
| `/logout` | `logoutController->index()` | *(Redirección a login)* | Cierra sesión segura y destruye variables globales. |
| `/admin` | `adminController->index()` | `admin/indexView.php` | Métricas generales, conteo de piezas, accesos rápidos. |
| `/admin/acervo` | `adminController->acervo()` | `admin/acervo/acervoView.php` | Listado tabular de piezas con filtrado AJAX, edición y eliminación. |
| `/admin/registrar` | `adminController->registrar()` | `admin/registrar/registrarView.php` | Formulario dinámico de alta de piezas con carga fotográfica. |
| `/admin/importar` | `adminController->importar()` | `admin/importar/importarView.php` | Ingesta masiva de piezas culturales por Excel (.xlsx) y CSV (.csv) con descarga de plantillas oficiales. |
| `/admin/revision` | `adminController->revision()` | `admin/revision/revisionView.php` | Bandeja de revisión de control de calidad y semáforo. |
| `/admin/prestamos_transferencias` | `adminController->prestamos_transferencias()` | `admin/prestamos/prestamosView.php` | Control de préstamos múltiples, transferencias, devoluciones por lote y explorador de colecciones. |
| `/admin/restauracion` | `adminController->restauracion()` | `admin/restauracion/restauracionView.php` | Gestión de procesos de restauración, bitácora técnica, formatos de verificación y cierre con dictamen PDF. |
| `/admin/auditoria` | `adminController->auditoria()` | `admin/auditoria/auditoriaView.php` | Monitoreo forense de modificaciones a registros patrimoniales. |
| `/admin/usuarios` | `adminController->usuarios()` | `admin/usuarios/usuariosView.php` | Catálogo de usuarios, altas, ediciones y asignación de rol. |
| `/admin/roles` | `adminController->roles()` | `admin/roles/rolesView.php` | Configuración de perfiles y asignación de permisos específicos. |
| `/admin/catalogos` | `adminController->catalogos()` | `admin/catalogos/catalogosView.php` | Gestión centralizada de 8 vocabularios controlados, clasificación por disciplinas y borrado lógico. |
| `/admin/perfil` | `adminController->perfil()` | `admin/perfilView.php` | Actualización de datos de cuenta del usuario conectado. |

---

## 3. Matriz de Permisos por Rol

El sistema implementa **8 roles oficiales** en `bee_roles` (2 roles administrativos transversales y 6 perfiles operativos especializados por fondo del acervo: Capturista y Lector para General, Arqueológico y Numismático), gobernados dinámicamente por **34 permisos granulares** en `bee_permisos`:

```mermaid
graph LR
    subgraph Roles
        SA["Super Administrador (34 permisos)"]
        AD["Administrador (30 permisos)"]
        CP["Capturistas por Acervo (6 permisos)"]
        LG["Lectores por Acervo (2 permisos)"]
    end

    subgraph Modulos
        M_Admin["Gestión del Sistema (Roles, Usuarios, Auditoría, Catálogos)"]
        M_Rev["Bandeja de Revisión e Importador Masivo"]
        M_Mov["Préstamos, Transferencias y Explorador de Colecciones"]
        M_Rest["Restauración de Acervo (5 permisos granulares)"]
        M_Reg["Registro y Edición de Piezas del Acervo Asignado"]
        M_Con["Consulta y Fichas Técnicas PDF"]
    end

    SA --> M_Admin
    SA --> M_Rev
    SA --> M_Mov
    SA --> M_Rest
    SA --> M_Reg
    SA --> M_Con

    AD --> M_Admin
    AD --> M_Rev
    AD --> M_Mov
    AD --> M_Rest
    AD --> M_Reg
    AD --> M_Con

    CP --> M_Reg
    CP --> M_Rest
    CP --> M_Con
    
    LG --> M_Con
    LG --> M_Rest
```

Para más detalles sobre la implementación técnica de este mecanismo, consulta:
- [[03 - Sistema de Roles y Permisos (RBAC)]]
- [[01 - Inicio de Sesión y Perfiles de Usuario]]

