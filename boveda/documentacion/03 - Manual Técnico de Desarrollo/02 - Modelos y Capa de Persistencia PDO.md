---
title: Modelos y Capa de Persistencia PDO
type: technical
project: SIPAC - Sistema de Inventario Para el Acervo Cultural
date: 2026-12-04
tags:
  - modelos
  - pdo
  - sql
  - persistencia
---

# 💾 Modelos y Capa de Persistencia PDO

La interacción con la base de datos se realiza a través de clases modelo en `app/models/`, las cuales encapsulan las consultas SQL mediante **PHP Data Objects (PDO)**, asegurando la separación de capas y blindaje contra ataques de inyección SQL mediante sentencias preparadas nativas.

---

## 1. Conexión Singleton (`app/classes/Db.php`)

Para optimizar el uso de conexiones en el servidor y evitar la saturación de conexiones abiertas en MariaDB/MySQL, la clase `Db` gestiona una única instancia compartida:

```php
class Db
{
  private static $instance = null;
  private $link = null;

  public static function connect(bool $throw_exception = false) 
  {
    try {
      if (self::$instance === null) {
        self::$instance = new self();
      }
      return self::$instance->link;
    } catch (PDOException $e) {
      if ($throw_exception) throw $e;
      die('Error al conectar a la base de datos: ' . $e->getMessage());
    }
  }

  public static function query(string $sql, array $params = [])
  {
    $db = self::connect();
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
  }
}
```

---

## 2. Modelos Especializados del Sistema

```mermaid
classDiagram
    class Model {
        +all()
        +by_id(id)
        +query(sql, params)
    }

    class acervoGeneralModel {
        +table: string = "acervo_general"
        +pk: string = "id_acervo_general"
        +get_all_activos()
        +get_by_codigo(codigo)
    }

    class acervoArqueologicoModel {
        +table: string = "acervo_arqueologico"
        +pk: string = "id_acervo_arq"
        +get_by_inah(registro)
    }

    class acervoNumismaticaModel {
        +table: string = "acervo_numismatica"
        +pk: string = "id_acervo_numismatica"
        +get_by_denominacion(denom)
    }

    class prestamosModel {
        +table: string = "prestamos_transferencias"
        +pk: string = "id_movimiento"
        +generarFolio(tipo)
        +getMovimientoEnCursoPieza(tipo, id)
        +getMovimientosEnCursoMapa()
        +getRestauracionEnCursoPieza(tipo, id)
        +getPrestamosMismoLoteActivos(mov)
        +pertenecenAlMismoLoteFormatos(a, b)
        +usuarioPuedeCancelarMovimiento(mov)
        +getResumenColeccionesConPiezas()
        +getPiezasPorColeccion(...)
        +actualizarColeccionPieza(tipo, id, col)
    }

    class restauracionModel {
        +table: string = "restauracion_historial"
        +pk: string = "id_restauracion"
        +generarFolio()
        +getHistorial(filtros, page, perPage)
        +getDetalle(id)
        +buscarPiezasParaRestauracion(...)
        +crearSolicitudParaRevision(data)
        +aprobarSolicitudDesdeRevision(...)
        +completarDatosIngreso(id, data)
        +agregarNota(id, nota, tipo, ...)
        +finalizar(id, estadoPost, obs, ...)
        +cancelar(id, motivo)
    }

    class userModel {
        +table: string = "bee_users"
        +pk: string = "id"
        +get_by_username(user)
        +get_permisos(id_usuario)
    }

    class catalogosModel {
        +getCatalogosDisponibles()
        +getCatalogoConfig(slug)
        +getItems(slug, filtroStatus, busqueda, categoria)
        +getItemById(slug, id)
        +guardar(slug, data, id)
        +eliminar(slug, id)
        +restaurar(slug, id)
        +getEstadisticas()
        +getCategorias(slug)
    }

    Model <|-- acervoGeneralModel
    Model <|-- acervoArqueologicoModel
    Model <|-- acervoNumismaticaModel
    Model <|-- prestamosModel
    Model <|-- restauracionModel
    Model <|-- userModel
    Model <|-- catalogosModel
```

### 2.6. Modelo de Catálogos Maestros (`catalogosModel.php`)
Centraliza el acceso y mantenimiento de los 8 catálogos oficiales del patrimonio cultural (`museos`, `materiales`, `tecnicas`, `epocas_periodos`, `tipo_obras`, `estado_conservacion`, `colecciones`, `autor_cultura`):
* **Configuración Unificada**: Método estático `getCatalogosDisponibles()` que mapea cada tabla, llave primaria, campo de nombre descriptivo, títulos, iconos y campos dinámicos (como `categoria`, `ubicacion`, `responsable_museo`, `telefono`, `siglo`).
* **Borrado Lógico Puro (`eliminar`)**:
  ```php
  // Nada se destruye físicamente de la base de datos
  $stmt = $db->prepare("UPDATE `{$table}` SET `status` = 0, `updated_at` = NOW() WHERE `{$pk}` = :id");
  $stmt->execute([':id' => $id]);
  ```
* **Restauración Instantánea (`restaurar`)**:
  ```php
  // Reactiva el elemento y lo vuelve visible para nuevas capturas
  $stmt = $db->prepare("UPDATE `{$table}` SET `status` = 1, `updated_at` = NOW() WHERE `{$pk}` = :id");
  $stmt->execute([':id' => $id]);
  ```
* **Integración con Auditoría**: Registra automáticamente los eventos `CREAR_CATALOGO`, `ACTUALIZAR_CATALOGO`, `ELIMINAR_CATALOGO` y `RESTAURAR_CATALOGO` con snapshots JSON completos.

### 2.7. Modelo de Restauración de Acervo (`restauracionModel.php`)
Encapsula el ciclo de vida de `restauracion_historial` y `restauracion_notas`:
* **Generación de Folios (`generarFolio`)**: Genera folios únicos `RES-YYYY-XXXX`.
* **Flujo Unificado con Revisión (`crearSolicitudParaRevision`, `aprobarSolicitudDesdeRevision`, `cancelarPendienteDesdeRevision`)**: Sincroniza el estado de la pieza con la bandeja de Revisión de Acervo.
* **Control de Datos Obligatorios (`requiereDatosIngreso`, `completarDatosIngreso`)**: Exige Responsable/Taller, Fecha estimada de conclusión (`>= fecha_ingreso`) y dictamen inicial PDF cuando la pieza ingresó a restauración por edición directa en Acervo.
* **Bloqueo Cruzado con Préstamos**: Impide iniciar restauración sobre piezas con préstamos/transferencias vigentes y provee detección para bloquear préstamos sobre piezas `pendiente_revision` o `en_restauracion`.
* **Historial Multi-Ingreso (`getDetalle`)**: Devuelve la bitácora del folio actual y las notas de folios anteriores de la misma pieza agrupadas por folio.

---

## 3. Manejo de Transacciones y Consistencia de Datos

En operaciones compuestas que involucran más de una tabla (por ejemplo, registrar una transferencia y actualizar la ubicación física de la pieza en su tabla correspondiente), se emplean transacciones explícitas gestionadas con precisión atómica.

### 3.1. Arquitectura de Transacciones en `Db.php` (Versión 1.9.0)
Para solventar conflictos de tipo `PDOException: There is already an active transaction` derivados de consultas de lectura anidadas, la clase `Db` implementa las siguientes reglas arquitectónicas:

1. **Bypass en Consultas de Lectura (`SELECT`)**: `Db::query()` evalúa si la sentencia SQL comienza con palabras reservadas de lectura (`SELECT`, `SHOW`, `DESCRIBE`). De ser así, se ejecutan de manera directa sin iniciar transacciones implícitas en el motor PDO.
2. **Control de Transacción Local (`$weStartedTransaction`)**: La clase rastrea si la transacción actual fue iniciada en ese mismo bloque o por una capa superior, impidiendo que métodos anidados (como `registrar_auditoria()`) ejecuten un `commit()` o `rollBack()` prematuro sobre la transacción envolvente del negocio.
3. **Comprobación Defensiva `inTransaction()`**: Los controladores verifican el estado activo de la conexión antes de iniciar o confirmar:

```php
$db = Db::connect();
try {
  // Iniciar solo si no hay transacción previa abierta
  if (!$db->inTransaction()) {
    $db->beginTransaction();
  }

  // 1. Insertar el movimiento en prestamos_transferencias
  $sqlMov = "INSERT INTO prestamos_transferencias (folio, tipo_movimiento, ...) VALUES (...)";
  $stmtMov = $db->prepare($sqlMov);
  $stmtMov->execute($paramsMov);

  // 2. Al aceptar una transferencia definitiva, actualizar la ubicación de la pieza
  if ($tipoMovimiento === 'transferencia') {
    $sqlPieza = "UPDATE acervo_general SET ubicacion_fisica = :nuevo_destino WHERE id_acervo_general = :id";
    $stmtPieza = $db->prepare($sqlPieza);
    $stmtPieza->execute(['nuevo_destino' => $lugarDestino, 'id' => $idPieza]);
  }

  // 3. Registrar auditoría forense (helper global que respeta transacciones activas)
  registrar_auditoria('MOVIMIENTO_REGISTRO', 'prestamos_transferencias', $idMovimiento, 'Registro de movimiento', null, $datosNuevos);

  // Confirmar la transacción si sigue activa
  if ($db->inTransaction()) {
    $db->commit();
  }
} catch (Exception $e) {
  // Revertir ante cualquier inconsistencia
  if ($db->inTransaction()) {
    $db->rollBack();
  }
  throw $e;
}
```

---

## 4. Estándares de Seguridad en Consultas

1. **Sentencias Preparadas Obligatorias**: Ninguna variable externa de `$_GET` o `$_POST` se concatena directamente en las sentencias SQL. Se utilizan marcadores posicionales (`?`) o por nombre (`:param`).
2. **Desactivación de Emulación**: `PDO::ATTR_EMULATE_PREPARES => false` obliga al motor MySQL nativo a compilar la sentencia por separado antes de recibir los valores de parámetros.
3. **Escapado Automático UTF-8**: La codificación `utf8mb4` configurada en el DSN garantiza la protección contra ataques de inyección basados en bytes nulos o caracteres multibyte malformados.

---

## 5. Referencias Cruzadas
- Conoce los controladores que invocan estos modelos: [[01 - Controladores y Flujo de Peticiones]]
- Revisa el esquema relacional en: [[01 - Diagrama Entidad-Relación (ERD)]]
- Consulta los campos de tablas en: [[02 - Tablas de Acervo (General, Arqueológico, Numismático)]]

