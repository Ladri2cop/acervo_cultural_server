---
title: Sistema de Roles y Permisos (RBAC)
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - rbac
  - seguridad
  - roles
  - permisos
  - sesiones
---

# 🛡️ Sistema de Roles y Permisos (RBAC)

La plataforma implementa un esquema de **Control de Acceso Basado en Roles (RBAC - Role-Based Access Control)** dinámico y granular que asegura que cada funcionario acceda exclusivamente a los módulos y acciones autorizados.

---

## 1. Modelo de Datos de Seguridad

El esquema relacional se compone de cuatro entidades interconectadas:

```mermaid
erDiagram
    BEE_ROLES ||--o{ BEE_USERS : "asignado a"
    BEE_ROLES ||--o{ BEE_ROLES_PERMISOS : "agrupa"
    BEE_PERMISOS ||--o{ BEE_ROLES_PERMISOS : "concede"

    BEE_ROLES {
        int id PK
        varchar nombre
        varchar slug
        datetime creado
        int created_by FK
        int id_museo FK
    }

    BEE_USERS {
        int id PK
        int id_role FK
        int id_museo FK
        varchar auth_token
        varchar username
        varchar password
        varchar email
        datetime created_at
        int created_by FK
    }

    BEE_PERMISOS {
        int id PK
        varchar nombre
        varchar slug
        varchar descripcion
    }

    BEE_ROLES_PERMISOS {
        int id PK
        int id_role FK
        int id_permiso FK
    }
```

---

## 2. Catálogo Oficial de Roles Institucionales (`bee_roles`)

La base de datos cuenta con **8 roles oficiales** (2 perfiles administrativos transversales y 6 perfiles operativos segregados por fondo del acervo):

| ID | Nombre del Rol | Slug del Rol | Permisos | Alcance y Responsabilidades |
| :---: | :--- | :--- | :---: | :--- |
| **1** | **Super Administrador** | `super-administrador` | **34** | Acceso irrestricto global (`is_super_admin()`). Configuración del sistema, auditoría, roles, usuarios, cancelación de préstamos activos y operación sobre los 31 museos. |
| **2** | **Administrador** | `administrador` | **30** | Gestión de acervo y recintos adscritos. Dictamen en semáforo, préstamos/transferencias, restauración completa, catálogos maestros, importación y exportaciones (sin `admin-access` ni `gestion_roles`). |
| **5** | **Capturista Acervo General** | `capturista-acervo-general` | **6** | Consulta, registro y edición de piezas en **Acervo General**, además de consultar/solicitar restauración y registrar notas de seguimiento. |
| **6** | **Lector Acervo General** | `lector-acervo-general` | **2** | Consulta y fichas técnicas de piezas aprobadas en **Acervo General** y visualización del módulo de **Restauración**. |
| **9** | **Capturista Acervo Arqueológico** | `capturista-acervo-arqueologico` | **6** | Consulta, registro y edición de piezas en **Acervo Arqueológico**, además de consultar/solicitar restauración y registrar notas de seguimiento. |
| **10** | **Lector Acervo Arqueológico** | `lector-acervo-arqueologico` | **2** | Consulta y fichas técnicas de piezas aprobadas en **Acervo Arqueológico** y visualización del módulo de **Restauración**. |
| **11** | **Capturista Acervo Numismático** | `capturista-acervo-numismatico` | **6** | Consulta, registro y edición de piezas en **Acervo Numismático**, además de consultar/solicitar restauración y registrar notas de seguimiento. |
| **12** | **Lector Acervo Numismático** | `lector-acervo-numismatico` | **2** | Consulta y fichas técnicas de piezas aprobadas en **Acervo Numismático** y visualización del módulo de **Restauración**. |

---

## 3. Matriz Oficial de Permisos (`bee_permisos`)

El sistema cuenta con un catálogo de **34 permisos granulares** (IDs `1` y `10`–`42`), clasificados temáticamente en **8 áreas funcionales** en `rolesView.php` (cero permisos sin categorizar):

| Categoría | ID | Permiso (`slug`) | Nombre Oficial | Super Admin | Admin | Capturista | Lector |
| :--- | :---: | :--- | :--- | :---: | :---: | :---: | :---: |
| **Acervo General** | `10` | `ver_acervo_general` | Visualizar Acervo General | ✅ | ✅ | ✅ | ✅ |
| | `11` | `registrar_acervo_general` | Registrar Acervo General | ✅ | ✅ | ✅ | ❌ |
| | `12` | `editar_acervo_general` | Editar Acervo General | ✅ | ✅ | ⚠️ *(Propias)* | ❌ |
| | `13` | `eliminar_acervo_general` | Eliminar Acervo General | ✅ | ✅ | ❌ | ❌ |
| **Acervo Arqueológico** | `14` | `ver_acervo_arqueologico` | Visualizar Acervo Arqueológico | ✅ | ✅ | ✅ | ✅ |
| | `15` | `registrar_acervo_arqueologico` | Registrar Acervo Arqueológico | ✅ | ✅ | ✅ | ❌ |
| | `16` | `editar_acervo_arqueologico` | Editar Acervo Arqueológico | ✅ | ✅ | ⚠️ *(Propias)* | ❌ |
| | `17` | `eliminar_acervo_arqueologico` | Eliminar Acervo Arqueológico | ✅ | ✅ | ❌ | ❌ |
| **Acervo Numismático** | `18` | `ver_acervo_numismatica` | Visualizar Acervo Numismático | ✅ | ✅ | ✅ | ✅ |
| | `19` | `registrar_acervo_numismatica` | Registrar Acervo Numismático | ✅ | ✅ | ✅ | ❌ |
| | `20` | `editar_acervo_numismatica` | Editar Acervo Numismático | ✅ | ✅ | ⚠️ *(Propias)* | ❌ |
| | `21` | `eliminar_acervo_numismatica` | Eliminar Acervo Numismático | ✅ | ✅ | ❌ | ❌ |
| **Revisión y Dictamen** | `24` | `ver_revision_acervo` | Visualizar Revisión de Acervo | ✅ | ✅ | ❌ | ❌ |
| | `25` | `dictaminar_acervo` | Dictaminar Piezas de Acervo | ✅ | ✅ | ❌ | ❌ |
| | `26` | `ver_mis_registros` | Visualizar Mis Registros | ✅ | ✅ | ❌ *(Configurable)* | ❌ |
| **Préstamos y Transferencias** | `27` | `ver_prestamos_transferencias` | Visualizar Préstamos y Transferencias | ✅ | ✅ | ❌ | ❌ |
| | `37` | `ver_colecciones_prestamos` | Explorar Colecciones y Piezas | ✅ | ✅ | ❌ | ❌ |
| | `28` | `registrar_prestamo_transferencia` | Registrar Préstamos y Transferencias | ✅ | ✅ | ❌ | ❌ |
| | `29` | `dictaminar_prestamo_transferencia` | Dictaminar Movimientos de Obra | ✅ | ✅ | ❌ | ❌ |
| | `30` | `devolver_prestamo` | Registrar Devolución de Préstamos | ✅ | ✅ | ❌ | ❌ |
| | `31` | `cancelar_prestamo_transferencia` | Cancelar Movimientos de Obra *(Activos: solo Super Admin)* | ✅ | ✅ *(Pendientes)* | ❌ | ❌ |
| **Restauración de Acervo** | `38` | `ver_restauracion` | Visualizar Restauración de Acervo | ✅ | ✅ | ✅ | ✅ |
| | `39` | `registrar_restauracion` | Enviar Piezas a Restauración | ✅ | ✅ | ✅ | ❌ |
| | `40` | `notas_restauracion` | Registrar Notas en Restauración | ✅ | ✅ | ✅ | ❌ |
| | `41` | `finalizar_restauracion` | Finalizar Restauración | ✅ | ✅ | ❌ | ❌ |
| | `42` | `cancelar_restauracion` | Cancelar Restauración | ✅ | ✅ | ❌ | ❌ |
| **Importación, Reportes y Exportación** | `36` | `importar_acervo` | Importación Masiva de Acervo | ✅ | ✅ | ❌ | ❌ |
| | `22` | `exportar_excel` | Exportar Excel | ✅ | ✅ | ❌ | ❌ |
| | `23` | `exportar_pdf` | Exportar PDF | ✅ | ✅ | ❌ | ❌ |
| **Gestión y Auditoría** | `1` | `admin-access` | Acceso de administrador | ✅ | ❌ | ❌ | ❌ |
| | `32` | `gestion_usuarios` | Gestión de Usuarios | ✅ | ✅ | ❌ | ❌ |
| | `33` | `gestion_roles` | Gestión de Roles y Permisos | ✅ | ❌ | ❌ | ❌ |
| | `35` | `gestion_catalogos` | Gestión de Catálogos Maestros | ✅ | ❌ *(Configurable)* | ❌ | ❌ |
| | `34` | `ver_auditoria` | Visualizar Auditoría Forense | ✅ | ❌ *(Configurable)* | ❌ | ❌ |

> [!NOTE]
> - **Super Administrador (ID 1)**: Posee la totalidad de los **34 permisos** y cuenta con bypass irrestricto en `user_can()` mediante `is_super_admin()`. Además, es el único rol autorizado para cancelar un préstamo que ya fue aceptado (`estatus = 'activo'`).
> - **Administrador (ID 2)** (30 permisos asignados) y demás roles: Sus facultades se evalúan **estrictamente de forma dinámica** contra la tabla relacional `bee_roles_permisos`. Si el Super Administrador revoca un permiso específico (por ejemplo `finalizar_restauracion` o `ver_colecciones_prestamos`), el acceso al módulo, botones y endpoints se inhabilita en tiempo real.
> - Los permisos de administración raíz (`admin-access` y `gestion_roles`) quedan reservados exclusivamente al Super Administrador.

---

## 4. Implementación en Código

### 4.1. Funciones Helper de Verificación Granular
En `app/functions/bee_custom_functions.php`:
```php
// Consulta atómica de permisos por slug
function user_can(string $permissionSlug): bool;

// Módulo de Acervo
function user_can_view_acervo(): bool;
function user_can_register(): bool;
function user_can_import_acervo(): bool;
function user_can_edit_acervo(?string $tipo = null): bool;
function user_can_delete_acervo(?string $tipo = null): bool;

// Módulo de Revisión y Dictamen
function user_can_access_revision(): bool;
function user_can_dictate_acervo(): bool;
function user_can_view_mis_registros(): bool;

// Módulo de Préstamos y Transferencias
function user_can_access_prestamos(): bool;
function user_can_view_movimientos_prestamos(): bool;
function user_can_view_colecciones_prestamos(): bool;
function user_can_register_prestamos(): bool;
function user_can_dictate_prestamos(): bool;
function user_can_dictate_movement($movimiento): bool; // Valida además sede destino
function user_can_return_prestamos(): bool;
function user_can_return_movement($movimiento): bool;  // Valida además sede destino
function user_can_cancel_prestamos(): bool;

// Módulo de Restauración de Acervo
function user_can_access_restauracion(): bool;
function user_can_register_restauracion(): bool;
function user_can_add_notas_restauracion(): bool;
function user_can_finish_restauracion(): bool;
function user_can_cancel_restauracion(): bool;

// Módulo de Gestión y Auditoría
function user_can_manage_users(): bool;
function user_can_manage_roles(): bool;
function user_can_manage_catalogos(): bool;
function user_can_view_auditoria(): bool;
```

### 4.2. Protección en Controladores (`adminController.php`)
Cada endpoint verifica de forma imperativa el permiso correspondiente antes de procesar datos:
```php
public function revision()
{
  if (!user_can_access_revision()) {
    Flasher::error('Acceso denegado. No cuentas con permisos para acceder a Revisión de Acervo.');
    Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
    exit;
  }
  // ...
}
```

### 4.3. Renderizado Condicional en Vistas (Sidebar y Módulos)
En `templates/includes/admin/sidebar.php` y en las interfaces de usuario:
```php
<?php if (user_can_access_revision()): ?>
  <li class="nav-item" data-page="revision">
    <a class="nav-link" href="admin/revision">
      <i class='bx bx-clipboard-check'></i>
      <span>Revisión de Acervo</span>
    </a>
  </li>
<?php endif; ?>
```

---

## 5. Tenencia Territorial por Museo y Jerarquía de Creador (Multi-Tenancy)

A partir de la versión 1.9.0, el sistema cuenta con un esquema de aislamiento y supervisión territorial por museo (`id_museo`) y jerarquía de creación de usuarios (`created_by`), complementando el modelo RBAC tradicional.

### 5.1. Herencia de Museo en Usuarios Creados
Cuando un usuario con rol de **Administrador** da de alta a un nuevo usuario (típicamente un **Capturista** o **Lector General**):
1. El backend asigna automáticamente el campo `created_by = $admin_id`.
2. El nuevo usuario hereda obligatoriamente el `id_museo` del administrador creador.
3. En la interfaz gráfica (`usuariosView.php`), el selector de museo se bloquea y preselecciona dicho museo de adscripción, impidiendo asignaciones accidentales o no autorizadas a otros recintos.
4. El rol **Super Administrador** (`id_role = 1`) mantiene el selector editable para asignar o reasignar usuarios libremente a cualquiera de los 31 museos del catálogo.

### 5.2. Reglas de Validación de Revisión y Alcance del Semáforo (`check_museo_tenancy`)
La función interna `check_museo_tenancy($tipo_acervo, $id_pieza)` en `adminController.php` gobierna qué piezas puede dictaminar cada usuario en los endpoints `/admin/autorizar_pieza`, `/admin/solicitar_cambios_pieza` y `/admin/rechazar_pieza`:

```mermaid
flowchart TD
    Inicio["Petición de Dictamen (ID Pieza)"] --> SuperAdmin{"¿Es Super Administrador?"}
    SuperAdmin -- Sí --> Autorizado["Acceso Permitido (Global)"]
    SuperAdmin -- No --> EsCreador{"¿Es el creador directo de la pieza?"}
    EsCreador -- Sí --> Autorizado
    EsCreador -- No --> EsCreadorDelCapturista{"¿El creador de la pieza fue dado de alta por este admin? (created_by)"}
    EsCreadorDelCapturista -- Sí --> Autorizado
    EsCreadorDelCapturista -- No --> MismoMuseo{"¿La pieza pertenece al mismo museo del admin? (id_museo o coincidencia de texto)"}
    MismoMuseo -- Sí --> Autorizado
    MismoMuseo -- No --> Denegado["403 Forbidden: Sin privilegios sobre este recinto o pieza"]
```

### 5.3. Prevención de IDOR (Insecure Direct Object Reference)
Este mecanismo neutraliza cualquier intento de manipulación cruzada: incluso si un administrador malicioso conoce el identificador numérico de una pieza resguardada en otro museo o registrada por un capturista ajeno a su jurisdicción, el sistema aborta la transacción con una excepción HTTP 403 y registra la alerta de seguridad en la bitácora de auditoría.

---

## 6. Referencias Cruzadas
- Consulta el flujo de autenticación en: [[01 - Inicio de Sesión y Perfiles de Usuario]]
- Revisa el controlador central en: [[01 - Controladores y Flujo de Peticiones]]
- Modelo de datos: [[01 - Diagrama Entidad-Relación (ERD)]]
- Flujo de revisión de semáforo: [[04 - Flujo de Revisión y Semáforo de Aprobación]]

