<?php

use Cocur\Slugify\Slugify;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;

/**
 * Plantilla general de controladores
 * @version 1.0.5
 *
 * Controlador de admin
 */
class adminController extends Controller implements ControllerInterface
{
  /**
   * Verifica si el usuario en sesión tiene un permiso específico
   */
  private function check_user_permission(string $permissionSlug)
  {
    $id_role = get_user('id_role');
    // Regla de seguridad: Denegación por defecto (Fail-closed)
    if (!$id_role) {
      $isAjax = is_ajax() || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) || !empty($_POST);
      if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 403,
          'msg' => 'Sesión sin privilegios asignados. Acceso denegado.'
        ]);
        exit;
      }
      Flasher::error('No tienes permisos suficientes para acceder a esta sección.');
      Redirect::to('login');
      exit;
    }
    
    // Obtener slug del rol
    $roleRow = userModel::query("SELECT slug FROM bee_roles WHERE id = :id LIMIT 1", ['id' => $id_role]);
    $roleSlug = ($roleRow && isset($roleRow[0]['slug'])) ? $roleRow[0]['slug'] : '';

    $roleManager = new BeeRoleManager($roleSlug);
    if (!$roleManager->can($permissionSlug)) {
      $isAjax = is_ajax() || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) || !empty($_POST);
      if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 403,
          'msg' => 'No tienes permisos suficientes para realizar esta acción.'
        ]);
        exit;
      }
      Flasher::error('No tienes permisos suficientes para acceder a esta sección.');
      Redirect::to(is_admin_user() ? 'admin' : 'admin/acervo');
      exit;
    }
  }

  /**
   * Valida si el usuario en sesión tiene autorización geográfica/museística sobre la pieza (Control IDOR y Tenancy)
   * Super Administrador (id_role = 1): acceso a todos los recintos.
   * Administrador: tiene control sobre su museo asignado, piezas creadas por él y piezas de usuarios creados por él / de su museo.
   * Capturista: solo sobre su museo asignado o piezas creadas por él.
   */
  private function check_museo_tenancy(array $piezaRow): bool
  {
    $idRole = (int)get_user('id_role');
    if ($idRole === 1 || is_super_admin()) {
      return true; // Super Admin tiene acceso global irrestricto
    }

    $currentUserId = (int)get_user('id');
    $idCreador = isset($piezaRow['id_usuario_creador']) ? (int)$piezaRow['id_usuario_creador'] : 0;

    // 1. Creada directamente por el usuario actual
    if ($currentUserId && $idCreador === $currentUserId) {
      return true;
    }

    $db = Db::connect();

    // 2. Si el usuario actual es Administrador o tiene usuarios a su cargo:
    // Puede validar/editar piezas registradas o modificadas por usuarios que él mismo creó o de su mismo museo
    if ($currentUserId && $idCreador > 0) {
      $stmtDep = $db->prepare("SELECT created_by, id_museo FROM bee_users WHERE id = :id_creador LIMIT 1");
      $stmtDep->execute(['id_creador' => $idCreador]);
      $depUser = $stmtDep->fetch(PDO::FETCH_ASSOC);
      if ($depUser) {
        // Creado por este administrador
        if ((int)($depUser['created_by'] ?? 0) === $currentUserId) {
          return true;
        }
        // Del mismo museo
        $idMuseo = (int)get_user('id_museo');
        if ($idMuseo > 0 && !empty($depUser['id_museo']) && (int)$depUser['id_museo'] === $idMuseo) {
          return true;
        }
      }
    }

    // 3. Perteneciente al museo asignado mediante coincidencia geográfica
    $idMuseo = (int)get_user('id_museo');
    if ($idMuseo <= 0) {
      return false;
    }

    $stmtM = $db->prepare("SELECT nombre_museo FROM museos WHERE id_museo = :id LIMIT 1");
    $stmtM->execute(['id' => $idMuseo]);
    $nombreMuseo = $stmtM->fetchColumn();

    if (empty($nombreMuseo)) {
      return false;
    }

    $ubi = $piezaRow['ubicacion_fisica'] ?? '';
    if (stripos($ubi, $nombreMuseo) !== false) {
      return true;
    }

    return false;
  }

  function __construct()
  {
    // Validación de sesión de usuario
    if (!Auth::validate()) {
      Flasher::new('Debes iniciar sesión primero.', 'danger');
      Redirect::to('login');
      exit;
    }

    // Ejecutar la funcionalidad del Controller padre
    parent::__construct();
  }


  function index()
  {
    if (!is_admin_user()) {
      Redirect::to('admin/acervo');
      exit;
    }

    $db = Db::connect();

    require_once APP . 'models/acervoGeneralModel.php';
    require_once APP . 'models/acervoArqueologicoModel.php';
    require_once APP . 'models/acervoNumismaticaModel.php';

    // 1. Totales de piezas aprobadas por colección
    $totalGeneral = AcervoGeneralModel::getTotal();
    $totalArq     = AcervoArqueologicoModel::getTotal();
    $totalNum     = AcervoNumismaticaModel::getTotal();
    $totalAprobados = $totalGeneral + $totalArq + $totalNum;

    // 1.1. Totales por Tipo de Control (0 = Control Interno, 1 = SICOPA) sobre inventario aprobado
    $sqlControl = "SELECT es_sicopa,
        SUM(CASE WHEN tipo = 'general' THEN 1 ELSE 0 END) AS gen,
        SUM(CASE WHEN tipo = 'arqueologico' THEN 1 ELSE 0 END) AS arq,
        SUM(CASE WHEN tipo = 'numismatica' THEN 1 ELSE 0 END) AS num,
        COUNT(*) AS total
      FROM (
        SELECT 'general' AS tipo, es_sicopa FROM acervo_general WHERE status = 1 AND estatus_revision = 'aprobado'
        UNION ALL
        SELECT 'arqueologico' AS tipo, es_sicopa FROM acervo_arqueologico WHERE status = 1 AND estatus_revision = 'aprobado'
        UNION ALL
        SELECT 'numismatica' AS tipo, es_sicopa FROM acervo_numismatica WHERE status = 1 AND estatus_revision = 'aprobado'
      ) c
      GROUP BY es_sicopa";
    $controlRows = $db->query($sqlControl)->fetchAll(PDO::FETCH_ASSOC);
    $totalControlInterno = 0;
    $controlInternoDesglose = ['gen' => 0, 'arq' => 0, 'num' => 0];
    $totalSicopa = 0;
    $sicopaDesglose = ['gen' => 0, 'arq' => 0, 'num' => 0];
    foreach ($controlRows as $cr) {
      if ((int)$cr['es_sicopa'] === 1) {
        $totalSicopa = (int)$cr['total'];
        $sicopaDesglose = ['gen' => (int)$cr['gen'], 'arq' => (int)$cr['arq'], 'num' => (int)$cr['num']];
      } else {
        $totalControlInterno += (int)$cr['total'];
        $controlInternoDesglose['gen'] += (int)$cr['gen'];
        $controlInternoDesglose['arq'] += (int)$cr['arq'];
        $controlInternoDesglose['num'] += (int)$cr['num'];
      }
    }

    // 2. Semáforo de dictamen en tiempo real
    $sqlSemaforo = "SELECT estatus_revision, COUNT(*) as cnt FROM (
        SELECT estatus_revision FROM acervo_general
        UNION ALL
        SELECT estatus_revision FROM acervo_arqueologico
        UNION ALL
        SELECT estatus_revision FROM acervo_numismatica
    ) t GROUP BY estatus_revision";
    $semaforoRows = $db->query($sqlSemaforo)->fetchAll(PDO::FETCH_KEY_PAIR);
    $totalPendientes = (int)($semaforoRows['pendiente'] ?? 0);
    $totalCambios    = (int)($semaforoRows['cambios_solicitados'] ?? 0);
    $totalRechazados = (int)($semaforoRows['rechazado'] ?? 0);
    $totalEnRevision = $totalPendientes + $totalCambios;
    $totalRegistrados = $totalAprobados + $totalEnRevision + $totalRechazados;

    // 3. Métricas de Préstamos y Traslados
    $stmtPrestamos = $db->query("SELECT 
        COUNT(*) as total_movimientos,
        SUM(CASE WHEN estatus = 'activo' THEN 1 ELSE 0 END) as activos,
        SUM(CASE WHEN estatus = 'activo' AND fecha_devolucion_estimada IS NOT NULL AND fecha_devolucion_estimada < CURDATE() THEN 1 ELSE 0 END) as vencidos
        FROM prestamos_transferencias");
    $prestamosStats = $stmtPrestamos->fetch(PDO::FETCH_ASSOC);
    $prestamosActivos = (int)($prestamosStats['activos'] ?? 0);
    $prestamosVencidos = (int)($prestamosStats['vencidos'] ?? 0);
    $prestamosTotal = (int)($prestamosStats['total_movimientos'] ?? 0);

    // 4. Total de Museos Activos
    $totalMuseos = (int) $db->query("SELECT COUNT(*) FROM museos WHERE status = 1")->fetchColumn();

    // 5. Top 5 Museos con Mayor Acervo Registrado
    $sqlTopMuseos = "SELECT COALESCE(NULLIF(TRIM(ubicacion_fisica), ''), 'Sin Asignar') as museo, COUNT(*) as total 
        FROM (
            SELECT ubicacion_fisica FROM acervo_general WHERE status = 1
            UNION ALL
            SELECT ubicacion_fisica FROM acervo_arqueologico WHERE status = 1
            UNION ALL
            SELECT ubicacion_fisica FROM acervo_numismatica WHERE status = 1
        ) u 
        GROUP BY museo 
        ORDER BY total DESC 
        LIMIT 5";
    $topMuseos = $db->query($sqlTopMuseos)->fetchAll(PDO::FETCH_ASSOC);

    // 6. Tendencia de Registro Mensual (Últimos 6 meses)
    $sqlMeses = "SELECT DATE_FORMAT(created_at, '%Y-%m') as periodo, COUNT(*) as total 
        FROM (
            SELECT created_at FROM acervo_general
            UNION ALL
            SELECT created_at FROM acervo_arqueologico
            UNION ALL
            SELECT created_at FROM acervo_numismatica
        ) t 
        WHERE created_at IS NOT NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) 
        GROUP BY periodo 
        ORDER BY periodo ASC";
    $mesesRaw = $db->query($sqlMeses)->fetchAll(PDO::FETCH_ASSOC);
    $mesesNombres = [
      '01' => 'Ene', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr',
      '05' => 'May', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago',
      '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dic'
    ];
    $chartMesesLabels = [];
    $chartMesesValues = [];
    foreach ($mesesRaw as $m) {
      $partes = explode('-', $m['periodo']);
      $mesNum = $partes[1] ?? '';
      $nomMes = ($mesesNombres[$mesNum] ?? $mesNum) . ' ' . ($partes[0] ?? '');
      $chartMesesLabels[] = $nomMes;
      $chartMesesValues[] = (int)$m['total'];
    }

    // 7. Actividad Patrimonial Reciente (Últimas 6 piezas)
    $sqlRecientes = "(SELECT id_acervo_general as id, 'general' as tipo, codigo_interno, nombre_titulo_pieza as titulo, fotografia, ubicacion_fisica, estatus_revision, created_at FROM acervo_general ORDER BY id_acervo_general DESC LIMIT 6)
    UNION ALL
    (SELECT id_acervo_arq as id, 'arqueologico' as tipo, codigo_interno, nombre_titulo_pieza as titulo, fotografia, ubicacion_fisica, estatus_revision, created_at FROM acervo_arqueologico ORDER BY id_acervo_arq DESC LIMIT 6)
    UNION ALL
    (SELECT id_acervo_numismatica as id, 'numismatica' as tipo, codigo_interno, denominacion as titulo, fotografia, ubicacion_fisica, estatus_revision, created_at FROM acervo_numismatica ORDER BY id_acervo_numismatica DESC LIMIT 6)
    ORDER BY created_at DESC, id DESC LIMIT 6";
    $piezasRecientes = $db->query($sqlRecientes)->fetchAll(PDO::FETCH_ASSOC);

    $this->setTitle('Dashboard');
    $this->addToData('totalRegistrados', $totalRegistrados);
    $this->addToData('totalAprobados', $totalAprobados);
    $this->addToData('totalGeneral', $totalGeneral);
    $this->addToData('totalArq', $totalArq);
    $this->addToData('totalNum', $totalNum);
    $this->addToData('totalControlInterno', $totalControlInterno);
    $this->addToData('controlInternoDesglose', $controlInternoDesglose);
    $this->addToData('totalSicopa', $totalSicopa);
    $this->addToData('sicopaDesglose', $sicopaDesglose);
    $this->addToData('totalPendientes', $totalPendientes);
    $this->addToData('totalCambios', $totalCambios);
    $this->addToData('totalRechazados', $totalRechazados);
    $this->addToData('totalEnRevision', $totalEnRevision);
    $this->addToData('prestamosActivos', $prestamosActivos);
    $this->addToData('prestamosVencidos', $prestamosVencidos);
    $this->addToData('prestamosTotal', $prestamosTotal);
    $this->addToData('totalMuseos', $totalMuseos);
    $this->addToData('topMuseos', $topMuseos);
    $this->addToData('chartMesesLabels', $chartMesesLabels);
    $this->addToData('chartMesesValues', $chartMesesValues);
    $this->addToData('piezasRecientes', $piezasRecientes);

    $this->render();
  }

  function perfil()
  {
    $this->setTitle('Perfil de Usuario');
    $this->setView('perfil');

    try {
      $userId = (int) get_user('id');
      $db = Db::connect();
      $stmt = $db->prepare("SELECT u.*, r.nombre AS rol_nombre, m.nombre_museo 
                            FROM bee_users u 
                            LEFT JOIN bee_roles r ON u.id_role = r.id 
                            LEFT JOIN museos m ON u.id_museo = m.id_museo 
                            WHERE u.id = :id LIMIT 1");
      $stmt->execute(['id' => $userId]);
      $perfilUsuario = $stmt->fetch(PDO::FETCH_OBJ);

      $this->addToData('perfil', $perfilUsuario);
    } catch (Throwable $t) {
      // Fallback si falla la consulta
      $this->addToData('perfil', (object) get_user());
    }

    $this->render();
  }

  /**
   * Procesa el cambio de contraseña solicitado por el propio usuario desde su perfil
   */
  public function post_cambiar_password()
  {
    try {
      if (!check_posted_data(['password_actual', 'password_nuevo', 'password_confirmar'], $_POST)) {
        throw new Exception('Por favor completa todos los campos requeridos.');
      }

      if (!Csrf::validate($_POST['csrf'] ?? null)) {
        throw new Exception(get_bee_message(0));
      }

      $userId = (int) get_user('id');
      if (empty($userId)) {
        throw new Exception('Sesión de usuario no válida.');
      }

      $passwordActual    = (string) $_POST['password_actual'];
      $passwordNuevo     = (string) $_POST['password_nuevo'];
      $passwordConfirmar = (string) $_POST['password_confirmar'];

      // 1. Validar que los campos no vengan vacíos
      if (empty(trim($passwordActual)) || empty(trim($passwordNuevo)) || empty(trim($passwordConfirmar))) {
        throw new Exception('Ningún campo de contraseña puede quedar en blanco.');
      }

      // 2. Validar que la nueva contraseña coincida con su confirmación
      if ($passwordNuevo !== $passwordConfirmar) {
        throw new Exception('La nueva contraseña y su confirmación no coinciden.');
      }

      // 3. Validar longitud mínima
      if (strlen($passwordNuevo) < 8) {
        throw new Exception('La nueva contraseña debe tener al menos 8 caracteres.');
      }

      // 4. Obtener usuario de la base de datos
      $user = userModel::by_id($userId);
      if (!$user) {
        throw new Exception('No se encontró el registro del usuario.');
      }

      // 5. Validar contraseña actual con el salt de seguridad institucional
      if (!password_verify($passwordActual . AUTH_SALT, $user['password'])) {
        throw new Exception('La contraseña actual ingresada es incorrecta.');
      }

      // 6. Validar que la nueva contraseña no sea igual a la actual
      if (password_verify($passwordNuevo . AUTH_SALT, $user['password'])) {
        throw new Exception('La nueva contraseña no puede ser idéntica a tu contraseña actual.');
      }

      // 7. Encriptar y actualizar en la base de datos
      $nuevoHash = password_hash($passwordNuevo . AUTH_SALT, PASSWORD_BCRYPT);
      $resultado = userModel::update(userModel::$t1, ['id' => $userId], ['password' => $nuevoHash]);
      if (!$resultado) {
        throw new Exception('Ocurrió un error al intentar actualizar la contraseña.');
      }

      // 8. Registrar en bitácora de auditoría
      if (function_exists('registrar_auditoria')) {
        registrar_auditoria('UPDATE', 'bee_users', $userId, sprintf('Cambio exitoso de contraseña para usuario ID %d (%s) desde su perfil', $userId, $user['username']));
      }

      Flasher::success('Tu contraseña ha sido actualizada con éxito.');
      Redirect::to('admin/perfil#seguridad');
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::to('admin/perfil#seguridad');
    }
  }

  /**
   * Procesa la actualización de datos básicos de perfil (correo electrónico)
   */
  public function post_actualizar_perfil()
  {
    try {
      if (!check_posted_data(['email'], $_POST)) {
        throw new Exception('Por favor ingresa un correo electrónico.');
      }

      if (!Csrf::validate($_POST['csrf'] ?? null)) {
        throw new Exception(get_bee_message(0));
      }

      $userId = (int) get_user('id');
      if (empty($userId)) {
        throw new Exception('Sesión de usuario no válida.');
      }

      $email = filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL);
      if (!$email) {
        throw new Exception('El formato del correo electrónico institucional no es válido.');
      }

      $user = userModel::by_id($userId);
      if (!$user) {
        throw new Exception('No se encontró el registro del usuario.');
      }

      // Validar si el correo ya pertenece a otro usuario
      $db = Db::connect();
      $check = $db->prepare("SELECT id FROM bee_users WHERE email = :email AND id != :id LIMIT 1");
      $check->execute(['email' => $email, 'id' => $userId]);
      if ($check->fetch()) {
        throw new Exception('El correo electrónico ingresado ya está asignado a otra cuenta.');
      }

      if ($email !== $user['email']) {
        $resultado = userModel::update(userModel::$t1, ['id' => $userId], ['email' => $email]);
        if (!$resultado) {
          throw new Exception('Ocurrió un error al actualizar los datos de perfil.');
        }

        // Actualizar datos en sesión activa
        if (isset($_SESSION['user_session']['email'])) {
          $_SESSION['user_session']['email'] = $email;
        }

        if (function_exists('registrar_auditoria')) {
          registrar_auditoria('UPDATE', 'bee_users', $userId, sprintf('Actualización de correo de %s a %s', $user['email'], $email));
        }

        Flasher::success('Tu información de perfil ha sido actualizada correctamente.');
      } else {
        Flasher::info('No se detectaron cambios en tu correo electrónico.');
      }

      Redirect::to('admin/perfil');
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::to('admin/perfil');
    }
  }

  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// USUARIOS
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  function roles()
  {
    if (!user_can_manage_roles()) {
      Flasher::error('Acceso denegado. No cuentas con permisos para gestionar roles.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $this->setTitle('Roles y permisos');
    $currentRole = get_user('id_role');
    
    // Obtener roles con cantidad única de permisos asignados (si no es super-admin id=1, omitir rol Super Administrador y Administrador General)
    $whereRoles = ($currentRole == 1) ? "" : "WHERE r.id NOT IN (1, 13) AND r.slug NOT IN ('super-admin', 'super-administrador', 'administrador-general')";
    $sqlRoles = sprintf("SELECT r.*, COUNT(DISTINCT rp.id_permiso) as total_permisos FROM bee_roles r LEFT JOIN bee_roles_permisos rp ON r.id = rp.id_role %s GROUP BY r.id ORDER BY r.id ASC", $whereRoles);
    $roles = userModel::query($sqlRoles);
    
    // Obtener permisos de los CRUDs existentes (omitir permisos de administración de usuarios/roles)
    if ($currentRole == 1) {
      $sqlPermisos = "SELECT * FROM bee_permisos ORDER BY id ASC";
    } else {
      $sqlPermisos = "SELECT * FROM bee_permisos WHERE slug NOT IN ('admin-access', 'gestion_usuarios', 'gestion_roles') ORDER BY id ASC";
    }
    $permisos = userModel::query($sqlPermisos);
    
    $this->addToData('roles', $roles ? $roles : []);
    $this->addToData('permisos', $permisos ? $permisos : []);
    $this->addToData('slug', 'roles');
    $this->setView('roles/roles');
    $this->render();
  }

  function get_permisos_rol($id_role = null)
  {
    header('Content-Type: application/json');
    if (!$id_role) {
      echo json_encode(['status' => 400, 'permisos' => []]);
      exit;
    }
    $sql = "SELECT id_permiso FROM bee_roles_permisos WHERE id_role = :id_role";
    $rows = userModel::query($sql, ['id_role' => $id_role]);
    $ids = $rows ? array_column($rows, 'id_permiso') : [];
    echo json_encode(['status' => 200, 'permisos' => $ids]);
    exit;
  }

  function post_roles()
  {
    try {
      if (!user_can_manage_roles()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para registrar nuevos roles.');
      }

      if (!check_posted_data(['nombre'], $_POST)) {
        throw new Exception('Por favor ingresa el nombre del rol.');
      }

      if (!Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $currentRole = get_user('id_role');
      $nombre   = sanitize_input($_POST['nombre']);
      $slug     = (new Slugify())->slugify($nombre);
      $permisos = isset($_POST['permisos']) && is_array($_POST['permisos']) ? $_POST['permisos'] : [];

      if (empty($nombre)) {
        throw new Exception('El nombre del rol no puede estar vacío.');
      }

      // Verificar si ya existe un rol con el mismo nombre o slug
      $sqlCheck = "SELECT id FROM bee_roles WHERE slug = :slug OR nombre = :nombre LIMIT 1";
      if (userModel::query($sqlCheck, ['slug' => $slug, 'nombre' => $nombre])) {
        throw new Exception('Ya existe un rol con ese nombre.');
      }

      // Si no es Super Administrador, restringir permisos asignables solo a CRUDs de acervo y exportaciones
      if ($currentRole != 1) {
        $allowedRows = userModel::query("SELECT id FROM bee_permisos WHERE slug NOT IN ('admin-access', 'gestion_usuarios', 'gestion_roles')");
        $allowedIds = $allowedRows ? array_column($allowedRows, 'id') : [];
        $permisos = array_intersect(array_map('intval', $permisos), $allowedIds);
      }

      $dataRole = [
        'nombre' => $nombre,
        'slug'   => $slug,
        'creado' => now()
      ];

      $id_role = userModel::add('bee_roles', $dataRole);
      if (!$id_role) {
        throw new Exception('Hubo un error al guardar el rol en la base de datos.');
      }

      // Insertar permisos asignados
      foreach ($permisos as $id_permiso) {
        userModel::add('bee_roles_permisos', [
          'id_role'    => $id_role,
          'id_permiso' => (int)$id_permiso
        ]);
      }

      registrar_auditoria('INSERT', 'bee_roles', $id_role, sprintf('Creación de rol: %s con %d permisos', $nombre, count($permisos)));

      Flasher::success(sprintf('Rol <b>%s</b> creado exitosamente.', $nombre));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function post_editar_rol()
  {
    try {
      if (!user_can_manage_roles()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para editar roles.');
      }

      if (!check_posted_data(['id_role', 'nombre'], $_POST)) {
        throw new Exception('Faltan datos obligatorios para editar el rol.');
      }

      if (!Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $currentRole = get_user('id_role');
      $id_role  = (int)$_POST['id_role'];
      $nombre   = sanitize_input($_POST['nombre']);
      $slug     = (new Slugify())->slugify($nombre);
      $permisos = isset($_POST['permisos']) && is_array($_POST['permisos']) ? $_POST['permisos'] : [];

      if ($id_role <= 0) {
        throw new Exception('ID de rol no válido.');
      }

      if (($id_role === 1 || $id_role === 13) && $currentRole != 1) {
        throw new Exception('No tienes permisos para modificar este rol protegido.');
      }

      // Verificar existencia
      $sqlCheckRole = "SELECT * FROM bee_roles WHERE id = :id LIMIT 1";
      if (!userModel::query($sqlCheckRole, ['id' => $id_role])) {
        throw new Exception('El rol que intentas editar no existe.');
      }

      // Verificar duplicidad de nombre
      $sqlCheckDup = "SELECT id FROM bee_roles WHERE (slug = :slug OR nombre = :nombre) AND id != :id LIMIT 1";
      if (userModel::query($sqlCheckDup, ['slug' => $slug, 'nombre' => $nombre, 'id' => $id_role])) {
        throw new Exception('Ya existe otro rol con ese nombre.');
      }

      // Si no es Super Administrador, filtrar permisos asignables
      if ($currentRole != 1) {
        $allowedRows = userModel::query("SELECT id FROM bee_permisos WHERE slug NOT IN ('admin-access', 'gestion_usuarios', 'gestion_roles')");
        $allowedIds = $allowedRows ? array_column($allowedRows, 'id') : [];
        $permisos = array_intersect(array_map('intval', $permisos), $allowedIds);
      }

      // Actualizar nombre y slug del rol
      userModel::update('bee_roles', ['id' => $id_role], ['nombre' => $nombre, 'slug' => $slug]);

      // Eliminar asignaciones actuales de permisos del rol mediante consulta directa
      userModel::query("DELETE FROM bee_roles_permisos WHERE id_role = :id_role", ['id_role' => $id_role]);

      // Reinsertar permisos seleccionados sin duplicados
      $permisos = array_unique(array_map('intval', $permisos));
      foreach ($permisos as $id_permiso) {
        userModel::add('bee_roles_permisos', [
          'id_role'    => $id_role,
          'id_permiso' => $id_permiso
        ]);
      }

      registrar_auditoria('UPDATE', 'bee_roles', $id_role, sprintf('Edición de rol: %s con %d permisos', $nombre, count($permisos)));

      Flasher::success(sprintf('Rol <b>%s</b> actualizado exitosamente.', $nombre));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function borrar_rol($id_role = null)
  {
    try {
      if (!user_can_manage_roles()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para eliminar roles.');
      }

      if (!Csrf::validate($_GET['_t'])) {
        throw new Exception(get_bee_message(0));
      }

      if (!$id_role) {
        throw new Exception('ID de rol no proporcionado.');
      }

      $id_role = (int)$id_role;

      if ($id_role === 1 || ($id_role === 13 && $currentRole != 1)) {
        throw new Exception('No puedes eliminar este rol protegido del sistema.');
      }

      // Verificar si hay usuarios asociados a este rol
      $sqlUsers = "SELECT id FROM bee_users WHERE id_role = :id_role LIMIT 1";
      if (userModel::query($sqlUsers, ['id_role' => $id_role])) {
        throw new Exception('No se puede eliminar el rol porque hay usuarios asignados a él.');
      }

      userModel::query("DELETE FROM bee_roles_permisos WHERE id_role = :id_role", ['id_role' => $id_role]);
      userModel::query("DELETE FROM bee_roles WHERE id = :id_role", ['id_role' => $id_role]);

      registrar_auditoria('DELETE', 'bee_roles', $id_role, 'Eliminación de rol');

      Flasher::success('Rol eliminado con éxito.');
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function usuarios()
  {
    if (!user_can_manage_users()) {
      Flasher::error('Acceso denegado. No cuentas con permisos para gestionar usuarios.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $this->setTitle('Usuarios');
    $currentRole = get_user('id_role');
    $currentUserId = get_user('id');

    // Si es super-admin id_role = 1, ve todos los usuarios y todos los roles.
    // Si es otro rol de administración, ve los usuarios que él creó y los roles disponibles excepto el rol 1 (Super Admin).
    if ($currentRole == 1) {
      $sqlUsers = "SELECT u.*, r.nombre as role_name, m.nombre_museo as museo_nombre 
                   FROM bee_users u 
                   LEFT JOIN bee_roles r ON u.id_role = r.id 
                   LEFT JOIN museos m ON u.id_museo = m.id_museo 
                   ORDER BY u.id DESC";
      $users = PaginationHandler::paginate($sqlUsers);
      $roles = userModel::get_roles();
    } else {
      $sqlUsers = sprintf("SELECT u.*, r.nombre as role_name, m.nombre_museo as museo_nombre 
                           FROM bee_users u 
                           LEFT JOIN bee_roles r ON u.id_role = r.id 
                           LEFT JOIN museos m ON u.id_museo = m.id_museo 
                           WHERE u.created_by = %d OR u.id = %d 
                           ORDER BY u.id DESC", (int)$currentUserId, (int)$currentUserId);
      $users = PaginationHandler::paginate($sqlUsers);

      $sqlRoles = "SELECT * FROM bee_roles WHERE id NOT IN (1, 13) AND slug NOT IN ('super-admin', 'super-administrador', 'administrador-general') ORDER BY id ASC";
      $roles = userModel::query($sqlRoles) ?: [];
    }

    $sqlMuseos = "SELECT id_museo, nombre_museo FROM museos WHERE status = 1 ORDER BY nombre_museo ASC";
    $museos = userModel::query($sqlMuseos) ?: [];

    $this->addToData('users', $users);
    $this->addToData('roles', $roles);
    $this->addToData('museos', $museos);
    $this->addToData('slug', 'usuarios');
    $this->setView('usuarios/usuarios');
    $this->render();
  }

  function auditoria()
  {
    if (!user_can_view_auditoria()) {
      Flasher::error('Acceso denegado. No cuentas con permisos para consultar la bitácora de auditoría.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $this->setTitle('Registro de Auditoría');
    $sql = "SELECT * FROM db_framework.auditoria ORDER BY id_auditoria DESC";
    $auditoria = PaginationHandler::paginate($sql, [], 20, null, false, true, 5);

    $this->addToData('auditoria', $auditoria);
    $this->addToData('slug', 'auditoria');
    $this->setView('auditoria/auditoria');
    $this->render();
  }

  function post_usuarios()
  {
    try {
      if (!user_can_manage_users()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para registrar usuarios.');
      }

      if (!check_posted_data(['username', 'email', 'password', 'id_role'], $_POST)) {
        throw new Exception('Por favor completa el formulario.');
      }

      if (!Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      // Definición de variables
      array_map('sanitize_input', $_POST);
      $username     = $_POST['username'];
      $email        = $_POST['email'];
      $password     = $_POST['password'];
      $id_role      = (int)$_POST['id_role'];
      $id_museo     = !empty($_POST['id_museo']) ? (int)$_POST['id_museo'] : null;
      $currentRole  = get_user('id_role');
      $currentUserId = get_user('id');
      $errorMessage = '';
      $errors       = 0;

      $roleRowCheck = userModel::query("SELECT slug FROM bee_roles WHERE id = :id LIMIT 1", ['id' => $id_role]);
      $slugCheck = ($roleRowCheck && isset($roleRowCheck[0]['slug'])) ? $roleRowCheck[0]['slug'] : '';
      if (($id_role === 1 || $id_role === 13 || in_array($slugCheck, ['super-admin', 'super-administrador', 'administrador-general'])) && $currentRole != 1) {
        throw new Exception('No tienes permisos para asignar el rol de Super Administrador o Administrador General.');
      }

      // Herencia de museo: Si el usuario creador tiene un museo asignado (ej. Administrador de museo),
      // los usuarios creados por él deben pertenecer obligatoriamente a su mismo museo.
      $creatorMuseumId = get_user_museum_id();
      if (!empty($creatorMuseumId) && $currentRole != 1) {
        $id_museo = (int)$creatorMuseumId;
      }

      if ($id_role === 2 && empty($id_museo)) {
        throw new Exception('Todo usuario con rol de Administrador debe estar asignado obligatoriamente a un museo.');
      }
      if ($id_role === 1) {
        $id_museo = null;
      }

      // Verificar que no exista ya un usuario con ese username o correo electrónico
      $sql = 'SELECT * FROM bee_users WHERE username = :username OR email = :email';
      if (userModel::query($sql, ['username' => $username, 'email' => $email])) {
        throw new Exception('Ya existe un usuario registrado con ese nombre de usuario o correo electrónico.');
      }

      // Validaciones necesarias
      if (!preg_match('/^[a-zA-Z0-9]{5,20}$/', $username)) {
        $errorMessage .= '- Tu nombre de usuario debe estar formado por mínimo 5 caracteres y máximo 20.<br>';
        $errors++;
      }

      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage .= '- El correo electrónico no es válido.<br>';
        $errors++;
      }

      if (is_temporary_email($email)) {
        $errorMessage .= '- El dominio del correo electrónico no está autorizado.<br>';
        $errors++;
      }

      if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*_-])[A-Za-z\d!@#$%^&*_-]{5,20}$/', $password)) {
        $errorMessage .= '- La contraseña debe ser de entre 5 y 20 caracteres, por lo menos debe contar con: 1 letra minúscula, 1 letra mayúscula, 1 digito y 1 caracter especial de entre <b>!@#$%^&*_-</b>';
        $errors++;
      }

      if ($id_role <= 0) {
        $errorMessage .= '- Por favor selecciona un rol válido.<br>';
        $errors++;
      }

      if ($errors > 0) {
        throw new Exception($errorMessage);
      }

      // Agregar el nuevo usuario a la base de datos vinculando el id del creador
      $user     =
        [
          'id_role'    => $id_role,
          'id_museo'   => $id_museo,
          'username'   => $username,
          'email'      => $email,
          'password'   => password_hash($password . AUTH_SALT, PASSWORD_BCRYPT),
          'created_at' => now(),
          'created_by' => $currentUserId
        ];

      // Insertando el registro en la base de datos
      if (!$id = userModel::add(userModel::$t1, $user)) {
        throw new Exception('Hubo un problema al agregar el usuario.');
      }

      registrar_auditoria('INSERT', 'bee_users', $id, sprintf('Creación de nuevo usuario: %s con id_role: %d', $username, $id_role));

      Flasher::success(sprintf('Nuevo usuario agregado con éxito:<br>Usuario: <b>%s</b><br>Contraseña: <b>%s</b>', $user['username'], $password));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function post_editar_usuario()
  {
    try {
      if (!user_can_manage_users()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para editar usuarios.');
      }

      if (!check_posted_data(['id_usuario', 'username', 'email', 'id_role'], $_POST)) {
        throw new Exception('Por favor completa los datos obligatorios.');
      }

      if (!Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      array_map('sanitize_input', $_POST);
      $id_usuario   = (int)$_POST['id_usuario'];
      $username     = $_POST['username'];
      $email        = $_POST['email'];
      $id_role      = (int)$_POST['id_role'];
      $id_museo     = !empty($_POST['id_museo']) ? (int)$_POST['id_museo'] : null;
      $password     = isset($_POST['password']) ? trim($_POST['password']) : '';
      $currentRole  = get_user('id_role');
      $errorMessage = '';
      $errors       = 0;

      $roleRowCheck = userModel::query("SELECT slug FROM bee_roles WHERE id = :id LIMIT 1", ['id' => $id_role]);
      $slugCheck = ($roleRowCheck && isset($roleRowCheck[0]['slug'])) ? $roleRowCheck[0]['slug'] : '';
      if (($id_role === 1 || $id_role === 13 || in_array($slugCheck, ['super-admin', 'super-administrador', 'administrador-general'])) && $currentRole != 1) {
        throw new Exception('No tienes permisos para asignar el rol de Super Administrador o Administrador General.');
      }

      // Herencia de museo: Si quien edita es un administrador de museo (no Super Admin),
      // los usuarios asignados a su ámbito conservan o heredan su museo
      $creatorMuseumId = get_user_museum_id();
      if (!empty($creatorMuseumId) && $currentRole != 1) {
        $id_museo = (int)$creatorMuseumId;
      }

      if ($id_role === 2 && empty($id_museo)) {
        throw new Exception('Todo usuario con rol de Administrador debe estar asignado obligatoriamente a un museo.');
      }
      if ($id_role === 1) {
        $id_museo = null;
      }

      // Verificar existencia del usuario
      if (!$userExisting = userModel::by_id($id_usuario)) {
        throw new Exception('El usuario que intentas editar no existe.');
      }

      // Verificar duplicados en username o email
      $sql = 'SELECT * FROM bee_users WHERE (username = :username OR email = :email) AND id != :id';
      if (userModel::query($sql, ['username' => $username, 'email' => $email, 'id' => $id_usuario])) {
        throw new Exception('Ya existe otro usuario registrado con ese nombre de usuario o correo electrónico.');
      }

      if (!preg_match('/^[a-zA-Z0-9]{5,20}$/', $username)) {
        $errorMessage .= '- El nombre de usuario debe contener entre 5 y 20 caracteres alfanuméricos.<br>';
        $errors++;
      }

      if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage .= '- El correo electrónico no es válido.<br>';
        $errors++;
      }

      if (is_temporary_email($email)) {
        $errorMessage .= '- El dominio del correo electrónico no está autorizado.<br>';
        $errors++;
      }

      if (!empty($password)) {
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*_-])[A-Za-z\d!@#$%^&*_-]{5,20}$/', $password)) {
          $errorMessage .= '- La nueva contraseña debe ser de entre 5 y 20 caracteres (minúscula, mayúscula, dígito y caracter especial !@#$%^&*_-).<br>';
          $errors++;
        }
      }

      if ($id_role <= 0) {
        $errorMessage .= '- Por favor selecciona un rol válido.<br>';
        $errors++;
      }

      if ($errors > 0) {
        throw new Exception($errorMessage);
      }

      $dataUpdate = [
        'username' => $username,
        'email'    => $email,
        'id_role'  => $id_role,
        'id_museo' => $id_museo
      ];

      if (!empty($password)) {
        $dataUpdate['password'] = password_hash($password . AUTH_SALT, PASSWORD_BCRYPT);
      }

      if (!userModel::update_by_id($id_usuario, $dataUpdate)) {
        throw new Exception('No se realizaron cambios o hubo un problema al actualizar el usuario.');
      }

      registrar_auditoria('UPDATE', 'bee_users', $id_usuario, sprintf('Edición de usuario: %s con id_role: %d', $username, $id_role));

      Flasher::success(sprintf('Usuario <b>%s</b> actualizado con éxito.', $username));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function borrar_usuario($id = null)
  {
    try {
      if (!user_can_manage_users()) {
        throw new Exception('Acceso denegado. No cuentas con permisos para eliminar usuarios.');
      }

      if (!Csrf::validate($_GET['_t'])) {
        throw new Exception(get_bee_message(0));
      }

      // Verificar que exista el usuario
      if (!$user = userModel::by_id($id)) {
        throw new Exception('No existe el usuario en la base de datos.');
      }

      // Validar que no sea el propio usuario que está solicitando la petición
      if ($id == get_user('id')) {
        throw new Exception('No puedes realizar esta acción sobre ti mismo.');
      }

      // Borrando el registro de la base de datos
      if (!userModel::remove(userModel::$t1, ['id' => $id], 1)) {
        throw new Exception('Hubo un problema al borrar el usuario.');
      }

      registrar_auditoria('DELETE', 'bee_users', (int)$id, sprintf('Eliminación de usuario: %s', $user['username']));

      Flasher::success(sprintf('Usuario <b>%s</b> borrado con éxito.', $user['username']));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  function destruir_sesion($id = null)
  {
    try {
      if (!Csrf::validate($_GET['_t'])) {
        throw new Exception(get_bee_message(0));
      }

      // Verificar que exista el usuario
      if (!$user = userModel::by_id($id)) {
        throw new Exception('No existe el usuario en la base de datos.');
      }

      // Validar que no sea el propio usuario que está solicitando la petición
      if ($id == get_user('id')) {
        throw new Exception('No puedes realizar esta acción sobre ti mismo.');
      }

      // Verificar que el usuario tenga una sesión activa
      if (empty($user['auth_token']) || $user['auth_token'] == null) {
        throw new Exception('El usuario no tiene una sesión activa.');
      }

      // Cerrando su sesión
      if (!userModel::update(userModel::$t1, ['id' => $id], ['auth_token' => null])) {
        throw new Exception('Hubo un problema al actualizar el usuario.');
      }

      registrar_auditoria('DESTRUIR_SESION', 'bee_users', (int)$id, sprintf('Cierre forzado de sesión para el usuario %s por un administrador', $user['username']));

      Flasher::success(sprintf('La sesión de <b>%s</b> ha sido cerrada con éxito.', $user['username']));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// ACERVO
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  function acervo()
  {
    if (!user_can_view_acervo()) {
      Flasher::error('No tienes permisos suficientes para visualizar el acervo.');
      Redirect::to(is_admin_user() ? 'admin' : 'login');
      exit;
    }

    $this->setTitle('Acervo');
    $this->addToData('acervo', acervoModel::all_paginated());
    $this->addToData('slug', 'acervo');

    try {
      $db = Db::connect();
      $stmt = $db->query("SELECT nombre_museo FROM museos WHERE status = 1 ORDER BY nombre_museo ASC");
      $museos = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
      $this->addToData('museos', $museos);
    } catch (Exception $e) {
      $this->addToData('museos', []);
    }

    $this->setView('acervo/acervo');
    $this->render();
  }

  function post_acervo()
  {
    try {
      if (!check_posted_data(['nombre', 'sku', 'descripcion', 'precio', 'precio_comparacion', 'stock'], $_POST)) {
        throw new Exception('Por favor completa el formulario.');
      }

      if (!Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      // Definición de variables
      array_map('sanitize_input', $_POST);
      $nombre             = $_POST['nombre'];
      $sku                = $_POST["sku"];
      $descripcion        = $_POST["descripcion"];
      $precio             = (float) $_POST["precio"];
      $precio_comparacion = (float) $_POST["precio_comparacion"];
      $rastrear_stock     = isset($_POST["rastrear_stock"]) ? 1 : 0;
      $stock              = (int) $_POST["stock"];
      $imagen             = $_FILES["imagen"];
      $errorMessage       = '';
      $errors             = 0;

      // Crear slug con base al nombre del producto
      $slugify = new Slugify();
      $slug    = $slugify->slugify($nombre);

      // Verificar que no exista ya un producto con el sku si es que no está vacío
      $sql = 'SELECT * FROM productos WHERE sku = :sku OR nombre = :nombre OR slug = :slug';
      if (acervoModel::query($sql, ['sku' => $sku, 'nombre' => $nombre, 'slug' => $slug])) {
        throw new Exception('Ya existe un producto registrado con el mismo SKU o nombre.');
      }

      // Validar longitud del nombre, no mayor a 150 caracteres
      if (strlen($nombre) > 150) {
        $errorMessage .= '- El nombre del producto debe ser menor a 150 caracteres.' . PHP_EOL;
        $errors++;
      }

      // Validar el precio regular del producto
      if ($precio == 0) {
        $errorMessage .= '- Ingresa un precio mayor a 0.' . PHP_EOL;
        $errors++;
      }

      // Validar el precio de comparación si no es igual a 0
      if ($precio_comparacion != 0 && $precio_comparacion < $precio) {
        $errorMessage .= '- El precio de comparación debe ser mayor al precio principal del producto.' . PHP_EOL;
        $errors++;
      }

      // Validación de la imagen
      if ($imagen['error'] !== 0) {
        $errorMessage .= '- Selecciona una imagen de producto válida por favor.' . PHP_EOL;
        $errors++;
      }

      // Procesar imagen
      $tmp_name = $imagen['tmp_name'];
      $filename = $imagen['name'];
      $type     = $imagen['type'];
      $ext      = pathinfo($filename, PATHINFO_EXTENSION);
      $new_name = generate_filename() . '.' . $ext;

      if (!move_uploaded_file($tmp_name, UPLOADS . $new_name)) {
        $errorMessage .= '- Hubo un problema al subir el archivo de imagen.' . PHP_EOL;
        $errors++;
      }

      if ($errors > 0) {
        if (is_file(UPLOADS . $new_name)) {
          unlink(UPLOADS . $new_name);
        }
        throw new Exception($errorMessage);
      }

      // Array de información del producto
      $data =
        [
          'nombre'             => $nombre,
          'slug'               => $slug,
          'sku'                => empty($sku) ? random_password(8, 'numeric') : $sku,
          'descripcion'        => $descripcion,
          'precio'             => $precio,
          'precio_comparacion' => $precio_comparacion,
          'rastrear_stock'     => $rastrear_stock,
          'stock'              => empty($stock) ? 0 : $stock,
          'imagen'             => $new_name,
          'creado'             => now()
        ];

      // Agregar producto a la base de datos
      if (!$id = acervoModel::insertOne($data)) {
        throw new Exception('Hubo un error, intenta de nuevo.');
      }

      $producto = acervoModel::by_id($id);

      Flasher::success(sprintf('Nuevo producto <b>%s</b> agregado con éxito.', $producto['nombre']));
      Redirect::back();
    } catch (Exception $e) {
      Flasher::error($e->getMessage());
      Redirect::back();
    }
  }

  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// REGISTROS
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// GESTIÓN DE CATÁLOGOS MAESTROS (CRUD)
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  function catalogos($catalogoActivo = 'museos')
  {
    $this->check_user_permission('gestion_catalogos');
    $this->setTitle('Catálogos');

    $catalogos = catalogosModel::getCatalogosDisponibles();
    if (!isset($catalogos[$catalogoActivo])) {
      $catalogoActivo = 'museos';
    }

    $estadisticas = catalogosModel::getEstadisticas();
    $categorias = catalogosModel::getCategorias($catalogoActivo);
    $items = catalogosModel::getItems($catalogoActivo);

    $this->addToData('catalogos', $catalogos);
    $this->addToData('catalogo_activo', $catalogoActivo);
    $this->addToData('config_activa', $catalogos[$catalogoActivo]);
    $this->addToData('estadisticas', $estadisticas);
    $this->addToData('categorias', $categorias);
    $this->addToData('items', $items);
    $this->addToData('slug', 'catalogos');
    $this->setView('catalogos/catalogos');
    $this->render();
  }

  /**
   * Endpoint AJAX: Retorna los elementos de un catálogo con estadísticas
   */
  public function get_catalogo_items()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');
      $slug = trim($_GET['catalogo'] ?? 'museos');
      $status = isset($_GET['status']) && $_GET['status'] !== '' ? (int)$_GET['status'] : null;
      $search = trim($_GET['search'] ?? '');
      $categoria = trim($_GET['categoria'] ?? '');

      $cfg = catalogosModel::getCatalogoConfig($slug);
      if (!$cfg) {
        throw new Exception('Catálogo no válido.');
      }

      $items = catalogosModel::getItems($slug, $status, $search, $categoria);
      $categorias = catalogosModel::getCategorias($slug);
      $stats = catalogosModel::getEstadisticas();

      echo json_encode([
        'status'       => true,
        'catalogo'     => $slug,
        'config'       => $cfg,
        'items'        => $items,
        'categorias'   => $categorias,
        'estadisticas' => $stats
      ]);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  /**
   * Endpoint AJAX: Obtiene un elemento por ID para poblar modal de edición
   */
  public function get_catalogo_item()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');
      $slug = trim($_GET['catalogo'] ?? '');
      $id   = (int)($_GET['id'] ?? 0);

      if (empty($slug) || $id <= 0) {
        throw new Exception('Parámetros de consulta incompletos.');
      }

      $cfg = catalogosModel::getCatalogoConfig($slug);
      if (!$cfg) {
        throw new Exception('Catálogo no válido.');
      }

      $item = catalogosModel::getItemById($slug, $id);
      if (!$item) {
        throw new Exception('El registro solicitado no fue encontrado.');
      }

      echo json_encode([
        'status' => true,
        'config' => $cfg,
        'item'   => $item
      ]);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  /**
   * Endpoint AJAX / POST: Guarda (crea o actualiza) un elemento de catálogo
   */
  public function post_guardar_catalogo()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');

      if (!isset($_POST['csrf']) || !Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $slug = trim($_POST['catalogo'] ?? '');
      $id   = isset($_POST['id']) && (int)$_POST['id'] > 0 ? (int)$_POST['id'] : null;

      $cfg = catalogosModel::getCatalogoConfig($slug);
      if (!$cfg) {
        throw new Exception('Catálogo no especificado o inválido.');
      }

      $res = catalogosModel::guardar($slug, $_POST, $id);
      echo json_encode($res);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  /**
   * Endpoint AJAX / POST: Conmuta el estatus (Activo/Inactivo)
   */
  public function post_toggle_status_catalogo()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');

      if (!isset($_POST['csrf']) || !Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $slug = trim($_POST['catalogo'] ?? '');
      $id   = (int)($_POST['id'] ?? 0);

      if (empty($slug) || $id <= 0) {
        throw new Exception('Parámetros requeridos no proporcionados.');
      }

      $res = catalogosModel::toggleStatus($slug, $id);
      echo json_encode($res);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  /**
   * Endpoint AJAX / POST: Elimina un registro previa verificación de dependencias
   */
  public function post_eliminar_catalogo()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');

      if (!isset($_POST['csrf']) || !Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $slug = trim($_POST['catalogo'] ?? '');
      $id   = (int)($_POST['id'] ?? 0);

      if (empty($slug) || $id <= 0) {
        throw new Exception('Identificador de registro no proporcionado.');
      }

      $res = catalogosModel::eliminar($slug, $id);
      echo json_encode($res);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  /**
   * Endpoint AJAX / POST: Restaura lógicamente un elemento del catálogo (status 0 -> 1)
   */
  public function post_restaurar_catalogo()
  {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $this->check_user_permission('gestion_catalogos');

      if (!isset($_POST['csrf']) || !Csrf::validate($_POST['csrf'])) {
        throw new Exception(get_bee_message(0));
      }

      $slug = trim($_POST['catalogo'] ?? '');
      $id   = (int)($_POST['id'] ?? 0);

      if (empty($slug) || $id <= 0) {
        throw new Exception('Identificador de registro no proporcionado.');
      }

      $res = catalogosModel::restaurar($slug, $id);
      echo json_encode($res);
      exit;
    } catch (Throwable $e) {
      echo json_encode([
        'status'  => false,
        'message' => $e->getMessage()
      ]);
      exit;
    }
  }

  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// FORMULARIOS
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  function formularios()
  {
    $this->setTitle('Formularios');
    $this->setView('formularios/formularios');
    $this->render();
  }


  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  //////// REGISTRAR
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  ////////////////////////////////////////////////////
  public function get_formulario_tipo()
  {
    $tipo = $_POST['tipo_acervo'] ?? '';
    $campos = [];
    $action = 'admin/post_registro';

    switch ((int)$tipo) {
      case 1:
        $this->check_user_permission('registrar_acervo_general');
        $campos = obtenerCamposAcervoGeneral();
        $action = 'admin/post_registro';
        break;
      case 2:
        $this->check_user_permission('registrar_acervo_arqueologico');
        $campos = obtenerCamposAcervoArqueologico();
        $action = 'admin/post_registro_arq';
        break;
      case 3:
        $this->check_user_permission('registrar_acervo_numismatica');
        $campos = obtenerCamposAcervoNumismatica();
        $action = 'admin/post_registro_numismatica';
        break;
    }

    // Si no se encontraron campos, responder con status false
    if (empty($campos)) {
      echo json_encode([
        'status' => false,
        'message' => 'No se encontró un formulario para el tipo de acervo seleccionado.'
      ]);
      return;
    }

    // Si hay campos, construir el formulario
    $form = new BeeFormBuilder('nuevo-registro', 'nuevo-registro', ['needs-validation'], $action, true, false);
    $form->addCustomFields(insert_inputs());
    $form->addCustomFields('
      <div class="col-12 mb-4 container-preview-image">
        <!-- Input oculto -->
        <input type="file" id="imageInput" accept="image/*" class="input-file" name="fotografia" required>

        <!-- Contenedor de vista previa -->
        <div class="card shadow-sm text-center p-4 border border-secondary rounded preview-clickable" id="previewContainer">
          <i class="bx bx-image fs-1 text-muted" id="previewIcon"></i>
          <span id="previewText" class="text-muted d-block mt-2">Haz clic para seleccionar una imagen</span>
        </div>
      </div>
    ');
    agregarCamposDinamicos($form, $campos);
    $form->addCustomFields('
      <div class="col-12 mt-3 mb-2">
        <div class="d-flex align-items-center pb-2 border-bottom border-primary-subtle">
          <i class="bx bxs-file-pdf text-danger fs-5 me-2"></i>
          <h6 class="mb-0 fw-bold text-primary text-uppercase" style="letter-spacing: 0.4px; font-size: 0.85rem;">Documentación de Respaldo (Opcional)</h6>
        </div>
      </div>
      <div class="col-12 mb-3">
        <label for="documento-respaldo-pdf" class="form-label fw-semibold text-gray-800">
          Archivo de compra, donación, comodato u otro comprobante <span class="badge bg-light text-muted border ms-1 fw-normal">Solo PDF &bull; Opcional</span>
        </label>
        <div class="input-group">
          <span class="input-group-text bg-danger-subtle text-danger"><i class="bx bxs-file-pdf"></i></span>
          <input type="file" id="documento-respaldo-pdf" name="documento_respaldo" class="form-control" accept="application/pdf,.pdf">
          <button type="button" class="btn btn-outline-secondary d-none" id="btn-quitar-documento-pdf" title="Quitar archivo seleccionado">
            <i class="bx bx-x"></i> Quitar
          </button>
        </div>
        <div class="form-text text-muted">
          No es obligatorio. Si cuentas con documento probatorio (compra, donación, comodato, resguardo, etc.), adjúntalo únicamente en formato <strong>PDF</strong> (máximo 20 MB).
        </div>
        <div id="documento-pdf-preview" class="d-none mt-2 p-2 px-3 rounded border border-danger-subtle bg-light d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center text-truncate">
            <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
            <span id="documento-pdf-nombre" class="fw-semibold text-dark text-truncate"></span>
          </div>
          <span id="documento-pdf-tamano" class="badge bg-secondary ms-2"></span>
        </div>
      </div>
    ');
    $form->addCustomFields('<div class="col-12"><hr class="my-4"></div>');
    $form->addCustomFields('
    <div class="d-flex justify-content-end gap-2 mt-4">
      <button type="reset" class="btn btn-secondary" id="cancel-button">Cancelar</button>
      <button type="submit" class="btn btn-primary" id="submit-button">Registrar pieza</button>
    </div>
  ');

    echo json_encode([
      'status' => true,
      'html' => $form->getFormHtml()
    ]);
  }

  function registrar()
  {
    if (!user_can_register() || user_has_only_view_permissions()) {
      Flasher::error('No tienes permisos suficientes para registrar piezas.');
      Redirect::to('admin/acervo');
      exit;
    }

    $form = new BeeFormBuilder('nuevo-registro', 'nuevo-registro', ['needs-validation'], 'admin/post_registro', true, false);

    $campos = [
      ['type' => 'text', 'name' => 'codigo_interno', 'label' => 'Código interno', 'id' => 'codigo_interno', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: 001-AQ-2026', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'no_inventario', 'label' => 'No. Inventario', 'id' => 'no_inventario', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: INV-1234', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'nombre_titulo_pieza', 'label' => 'Nombre/Título de la pieza', 'id' => 'nombre_titulo_pieza', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Jarrón de cerámica', 'column_class' => 'col-12 mb-3'],
      ['type' => 'text', 'name' => 'cm', 'label' => 'CM', 'id' => 'cm', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: 12.5', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'fotografia', 'label' => 'Fotografía', 'id' => 'fotografia', 'class' => 'form-control', 'required' => false, 'placeholder' => 'URL o nombre de archivo', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'autor', 'label' => 'Autor', 'id' => 'autor', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Juan Pérez', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'anio', 'label' => 'Año', 'id' => 'anio', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: 1980', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'epoca', 'label' => 'Época', 'id' => 'epoca', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Siglo XX', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'tecnica', 'label' => 'Técnica', 'id' => 'tecnica', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Acuarela', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'material', 'label' => 'Material', 'id' => 'material', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Cerámica', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'medidas', 'label' => 'Medidas', 'id' => 'medidas', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: 20x15x10 cm', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'lote', 'label' => 'Lote', 'id' => 'lote', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: L-2026-01', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'peso', 'label' => 'Peso', 'id' => 'peso', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: 2.3 kg', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'coleccion', 'label' => 'Colección', 'id' => 'coleccion', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Colección privada', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'tipo', 'label' => 'Tipo', 'id' => 'tipo', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Escultura', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'ubicacion_fisica', 'label' => 'Ubicación física', 'id' => 'ubicacion_fisica', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Sala 2, vitrina 4', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'estado_conservacion', 'label' => 'Estado de conservación', 'id' => 'estado_conservacion', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Ej: Bueno', 'column_class' => 'col-12 col-md-6 mb-3'],
      ['type' => 'text', 'name' => 'observaciones', 'label' => 'Observaciones', 'id' => 'observaciones', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Notas adicionales', 'column_class' => 'col-12 mb-3'],
      ['type' => 'textarea', 'name' => 'descripcion', 'label' => 'Descripción', 'id' => 'descripcion', 'class' => 'form-control', 'required' => false, 'placeholder' => 'Descripción detallada de la pieza', 'rows' => 4, 'cols' => 5, 'column_class' => 'col-12 mb-3']
    ];

    agregarCamposDinamicos($form, $campos);
    $form->addCustomFields('
      <div class="col-12 mt-3 mb-2">
        <div class="d-flex align-items-center pb-2 border-bottom border-primary-subtle">
          <i class="bx bxs-file-pdf text-danger fs-5 me-2"></i>
          <h6 class="mb-0 fw-bold text-primary text-uppercase" style="letter-spacing: 0.4px; font-size: 0.85rem;">Documentación de Respaldo (Opcional)</h6>
        </div>
      </div>
      <div class="col-12 mb-3">
        <label for="documento-respaldo-pdf" class="form-label fw-semibold text-gray-800">
          Archivo de compra, donación, comodato u otro comprobante <span class="badge bg-light text-muted border ms-1 fw-normal">Solo PDF &bull; Opcional</span>
        </label>
        <div class="input-group">
          <span class="input-group-text bg-danger-subtle text-danger"><i class="bx bxs-file-pdf"></i></span>
          <input type="file" id="documento-respaldo-pdf" name="documento_respaldo" class="form-control" accept="application/pdf,.pdf">
          <button type="button" class="btn btn-outline-secondary d-none" id="btn-quitar-documento-pdf" title="Quitar archivo seleccionado">
            <i class="bx bx-x"></i> Quitar
          </button>
        </div>
        <div class="form-text text-muted">
          No es obligatorio. Si cuentas con documento probatorio (compra, donación, comodato, resguardo, etc.), adjúntalo únicamente en formato <strong>PDF</strong> (máximo 20 MB).
        </div>
        <div id="documento-pdf-preview" class="d-none mt-2 p-2 px-3 rounded border border-danger-subtle bg-light d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center text-truncate">
            <i class="bx bxs-file-pdf text-danger fs-4 me-2"></i>
            <span id="documento-pdf-nombre" class="fw-semibold text-dark text-truncate"></span>
          </div>
          <span id="documento-pdf-tamano" class="badge bg-secondary ms-2"></span>
        </div>
      </div>
    ');
    $form->addCustomFields('<div class="col-12"><hr class="my-4"></div>');

    $form->addCustomFields('
      <div class="d-flex justify-content-end gap-2 mt-4">
        <button type="reset" class="btn btn-secondary" id="cancel-button">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="submit-button">Registrar pieza</button>
      </div>
    ');

    // HTML del formulario
    $this->addToData('form', $form->getFormHtml());

    // Script de envío con fetch
    $script = $form->generateFetchScript('admin/post_registro');
    $this->addToData('script', $script);

    $this->setTitle('Registrar Acervo');
    $this->setView('registrar/registrar');
    $this->render();
  }

  function post_registro()
  {
    $this->check_user_permission('registrar_acervo_general');

    $ubicacionFisica = trim($_POST['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($_POST['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($_POST['ubicacion_fisica_otro']);
    }
    $ubicacionTopografica = trim($_POST['ubicacion_topografica'] ?? '');

    $tipoDimension = $_POST['tipo_dimension'] ?? 'bidimensional';
    $cm = ($tipoDimension === 'bidimensional') ? ($_POST['cm'] ?? '') : '';
    $medidas = ($tipoDimension === 'tridimensional') ? ($_POST['medidas'] ?? '') : '';

    // Procesar y guardar los datos del formulario de acervoGeneral
    $data = [
      'codigo_interno'        => $_POST['codigo_interno'] ?? '',
      'es_sicopa'             => (isset($_POST['es_sicopa']) && (int)$_POST['es_sicopa'] === 1) ? 1 : 0,
      'no_inventario'         => $_POST['no_inventario'] ?? '',
      'nombre_titulo_pieza'   => $_POST['nombre_titulo_pieza'] ?? '',
      'cm'                    => $cm,
      'materia'               => '', // Campo removido según requerimiento
      'fotografia'            => '', // Se actualizará si se sube archivo
      'documento_respaldo'    => null, // PDF opcional (compra, donación, etc.)
      'autor'                 => $_POST['autor'] ?? '',
      'anio'                  => $_POST['anio'] ?? '',
      'epoca'                 => $_POST['epoca'] ?? '',
      'tecnica'               => $_POST['tecnica'] ?? '',
      'origen'                => $_POST['origen'] ?? '',
      'material'              => $_POST['material'] ?? '',
      'medidas'               => $medidas,
      'lote'                  => $_POST['lote'] ?? '',
      'peso'                  => $_POST['peso'] ?? '',
      'coleccion'             => '', // Campo removido según requerimiento
      'tipo'                  => $_POST['tipo'] ?? '',
      'ubicacion_fisica'      => $ubicacionFisica,
      'ubicacion_topografica' => $ubicacionTopografica,
      'estado_conservacion'   => $_POST['estado_conservacion'] ?? '',
      'observaciones'         => $_POST['observaciones'] ?? '',
      'descripcion'           => $_POST['descripcion'] ?? '',
      'id_modulo'             => 5
    ];

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $data['observacion_revision'] = 'Registro de pieza con estado de conservación "En Restauración".';
    }

    // Procesar imagen de forma segura si se envió
    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $data['fotografia'] = procesar_fotografia_segura($_FILES['fotografia']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en la fotografía: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Procesar documento PDF de respaldo opcional si se envió
    if (isset($_FILES['documento_respaldo']) && $_FILES['documento_respaldo']['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
        $data['documento_respaldo'] = procesar_documento_pdf_seguro($_FILES['documento_respaldo']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en el documento PDF: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Guardar en la base de datos usando el modelo AcervoGeneralModel
    require_once APP . 'models/acervoGeneralModel.php';
    $id = AcervoGeneralModel::addPieza($data);

    if ($id) {
      registrar_auditoria('INSERT', 'acervo_general', $id, 'Registro de nueva pieza: ' . ($data['nombre_titulo_pieza'] ?? ''), 5);
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => 'Registro guardado exitosamente. La pieza ha sido enviada para revisión y autorización del administrador.',
        'id' => $id
      ]);
    } else {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al guardar el registro'
      ]);
    }
    exit;
  }

  function post_registro_arq()
  {
    $this->check_user_permission('registrar_acervo_arqueologico');

    $ubicacionFisica = trim($_POST['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($_POST['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($_POST['ubicacion_fisica_otro']);
    }
    $ubicacionTopografica = trim($_POST['ubicacion_topografica'] ?? '');

    // Procesar y guardar los datos del formulario de acervoArqueologico
    $data = [
      'codigo_interno'          => $_POST['codigo_interno'] ?? '',
      'es_sicopa'               => (isset($_POST['es_sicopa']) && (int)$_POST['es_sicopa'] === 1) ? 1 : 0,
      'no_inventario_scyt'      => $_POST['no_inventario_scyt'] ?? '',
      'no_registro_inah'        => $_POST['no_registro_inah'] ?? '',
      'otros'                   => $_POST['otros'] ?? '',
      'nombre_titulo_pieza'     => $_POST['nombre_titulo_pieza'] ?? '',
      'fotografia'              => '', // Se actualizará si se sube archivo
      'documento_respaldo'      => null, // PDF opcional (compra, donación, etc.)
      'numero_pieza_por_lote'   => $_POST['numero_pieza_por_lote'] ?? '',
      'epoca'                   => $_POST['epoca'] ?? '',
      'procedencia'             => $_POST['procedencia'] ?? '',
      'material'                => $_POST['material'] ?? '',
      'medidas'                 => $_POST['medidas'] ?? '',
      'forma'                   => $_POST['forma'] ?? '',
      'tecnica_manufactura'     => $_POST['tecnica_manufactura'] ?? '',
      'tecnica_decorativa'      => $_POST['tecnica_decorativa'] ?? '',
      'coleccion'               => $_POST['coleccion'] ?? '',
      'obtencion'               => $_POST['obtencion'] ?? '',
      'ubicacion_fisica'        => $ubicacionFisica,
      'ubicacion_topografica'   => $ubicacionTopografica,
      'estado_conservacion'     => $_POST['estado_conservacion'] ?? '',
      'observaciones'           => $_POST['observaciones'] ?? '',
      'descripcion'             => $_POST['descripcion'] ?? '',
      'representacion'          => $_POST['representacion'] ?? '',
      'id_modulo'               => 3
    ];

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $data['observacion_revision'] = 'Registro de pieza arqueológica con estado de conservación "En Restauración".';
    }

    // Procesar imagen de forma segura si se envió
    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $data['fotografia'] = procesar_fotografia_segura($_FILES['fotografia']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en la fotografía: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Procesar documento PDF de respaldo opcional si se envió
    if (isset($_FILES['documento_respaldo']) && $_FILES['documento_respaldo']['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
        $data['documento_respaldo'] = procesar_documento_pdf_seguro($_FILES['documento_respaldo']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en el documento PDF: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Guardar en la base de datos usando el modelo AcervoArqueologicoModel
    require_once APP . 'models/acervoArqueologicoModel.php';
    $id = AcervoArqueologicoModel::addPieza($data);

    if ($id) {
      registrar_auditoria('INSERT', 'acervo_arqueologico', $id, 'Registro de pieza arqueológica: ' . ($data['nombre_titulo_pieza'] ?? ''), 3);
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => 'Registro guardado exitosamente. La pieza ha sido enviada para revisión y autorización del administrador.',
        'id' => $id
      ]);
    } else {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al guardar el registro'
      ]);
    }
    exit;
  }

  function post_registro_numismatica()
  {
    $this->check_user_permission('registrar_acervo_numismatica');

    $ubicacionFisica = trim($_POST['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($_POST['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($_POST['ubicacion_fisica_otro']);
    }
    $ubicacionTopografica = trim($_POST['ubicacion_topografica'] ?? '');

    $tipoDimensionNum = $_POST['tipo_dimension_num'] ?? ($_POST['tipo_dimension'] ?? 'tridimensional');
    $cmNum = trim($_POST['cm'] ?? '');
    $medidasNum = trim($_POST['medidas'] ?? '');
    $dimensionesStr = trim($_POST['dimensiones'] ?? '');
    if (empty($dimensionesStr)) {
      $dimensionesStr = ($tipoDimensionNum === 'bidimensional') ? $cmNum : $medidasNum;
    }

    // Procesar y guardar los datos del formulario de acervoNumismatica
    $data = [
      'codigo_interno'        => $_POST['codigo_interno'] ?? '',
      'es_sicopa'             => (isset($_POST['es_sicopa']) && (int)$_POST['es_sicopa'] === 1) ? 1 : 0,
      'no_inventario'         => $_POST['no_inventario'] ?? '',
      'fotografia'            => '', // Se actualizará si se sube archivo
      'documento_respaldo'    => null, // PDF opcional (compra, donación, etc.)
      'tipo_obra'             => $_POST['tipo_obra'] ?? '',
      'ensayador'             => $_POST['ensayador'] ?? '',
      'denominacion'          => $_POST['denominacion'] ?? '',
      'material'              => $_POST['material'] ?? '',
      'fecha_epoca'           => $_POST['fecha_epoca'] ?? '',
      'tecnica'               => $_POST['tecnica'] ?? '',
      'cm'                    => $cmNum,
      'medidas'               => $medidasNum,
      'dimensiones'           => $dimensionesStr,
      'ubicacion_fisica'      => $ubicacionFisica,
      'ubicacion_topografica' => $ubicacionTopografica,
      'estado_conservacion'   => $_POST['estado_conservacion'] ?? '',
      'observaciones'         => $_POST['observaciones'] ?? '',
      'descripcion_cara_a'    => $_POST['descripcion_cara_a'] ?? '',
      'descripcion_cara_b'    => $_POST['descripcion_cara_b'] ?? '',
      'id_modulo'             => 4
    ];

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $data['observacion_revision'] = 'Registro de pieza numismática con estado de conservación "En Restauración".';
    }

    // Procesar imagen de forma segura si se envió
    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $data['fotografia'] = procesar_fotografia_segura($_FILES['fotografia']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en la fotografía: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Procesar documento PDF de respaldo opcional si se envió
    if (isset($_FILES['documento_respaldo']) && $_FILES['documento_respaldo']['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
        $data['documento_respaldo'] = procesar_documento_pdf_seguro($_FILES['documento_respaldo']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg' => 'Error en el documento PDF: ' . $e->getMessage()
        ]);
        exit;
      }
    }

    // Guardar en la base de datos usando el modelo AcervoNumismaticaModel
    require_once APP . 'models/acervoNumismaticaModel.php';
    $id = AcervoNumismaticaModel::addPieza($data);

    if ($id) {
      registrar_auditoria('INSERT', 'acervo_numismatica', $id, 'Registro de pieza numismática: ' . ($data['denominacion'] ?? ''), 4);
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => 'Registro guardado exitosamente. La pieza ha sido enviada para revisión y autorización del administrador.',
        'id' => $id
      ]);
    } else {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al guardar el registro'
      ]);
    }
    exit;
  }

  // Endpoint para AJAX: listado paginado de Acervo General
  private function filtrarAcervoPorPropiedades(array $all)
  {
    // Filtro por Ubicación
    $ubicacionId = isset($_REQUEST['ubicacion']) ? trim($_REQUEST['ubicacion']) : '';
    if ($ubicacionId !== '') {
      $mapUbi = [
        '1' => 'Acambay',
        '2' => 'Tenancingo',
        '3' => 'Toluca',
        '4' => 'Zinacantepec'
      ];
      $ubiText = $mapUbi[$ubicacionId] ?? '';
      if ($ubiText !== '') {
        $all = array_filter($all, function ($pieza) use ($ubiText) {
          $camposBuscar = ['ubicacion_fisica', 'nombre_titulo_pieza', 'descripcion', 'procedencia', 'coleccion', 'observaciones', 'codigo_interno'];
          foreach ($camposBuscar as $campo) {
            if (isset($pieza[$campo]) && stripos($pieza[$campo], $ubiText) !== false) {
              return true;
            }
          }
          return false;
        });
        $all = array_values($all);
      }
    }

    // Filtro por Año
    $anioVal = isset($_REQUEST['anio']) ? trim($_REQUEST['anio']) : '';
    if ($anioVal !== '') {
      $all = array_filter($all, function ($pieza) use ($anioVal) {
        $camposBuscar = ['anio', 'fecha_epoca', 'epoca', 'no_registro_inah', 'descripcion', 'observaciones', 'nombre_titulo_pieza'];
        foreach ($camposBuscar as $campo) {
          if (isset($pieza[$campo]) && stripos($pieza[$campo], $anioVal) !== false) {
            return true;
          }
        }
        return false;
      });
      $all = array_values($all);
    }

    // Filtro por Tipo de Control (0 = Control Interno, 1 = SICOPA)
    $esSicopaFiltro = isset($_REQUEST['es_sicopa']) ? trim((string)$_REQUEST['es_sicopa']) : '';
    if (in_array($esSicopaFiltro, ['0', '1'], true)) {
      $targetVal = (int)$esSicopaFiltro;
      $all = array_values(array_filter($all, function ($pieza) use ($targetVal) {
        return ((int)($pieza['es_sicopa'] ?? 0)) === $targetVal;
      }));
    }

    return $all;
  }

  /**
   * Obtiene datos o conteo filtrado directamente en base de datos para exportaciones de alto rendimiento.
   *
   * @param string $tipoAcervo ('general' | 'arqueologico' | 'numismatica')
   * @param int|null $limit
   * @param int $offset
   * @param bool $countOnly
   * @param array|null $columns
   * @return array|int
   */
  private function get_export_query_data($tipoAcervo, $limit = null, $offset = 0, $countOnly = false, $columns = null)
  {
    $tipo = in_array($tipoAcervo, ['arqueologico', 'numismatica', 'general']) ? $tipoAcervo : 'general';

    if ($tipo === 'arqueologico') {
      $table = 'acervo_arqueologico';
      $pk = 'id_acervo_arq';
    } elseif ($tipo === 'numismatica') {
      $table = 'acervo_numismatica';
      $pk = 'id_acervo_numismatica';
    } else {
      $table = 'acervo_general';
      $pk = 'id_acervo_general';
    }

    $db = Db::connect();
    $whereParts = ["status = 1", "estatus_revision = 'aprobado'"];
    $params = [];

    // 1. Filtro de búsqueda textual
    $search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : (isset($_REQUEST['busqueda']) ? trim($_REQUEST['busqueda']) : '');
    if ($search !== '') {
      $term = '%' . $search . '%';
      if ($tipo === 'arqueologico') {
        $whereParts[] = "(codigo_interno LIKE :s1 OR nombre_titulo_pieza LIKE :s2 OR no_registro_inah LIKE :s3 OR procedencia LIKE :s4 OR descripcion LIKE :s5 OR observaciones LIKE :s6)";
        $params['s1'] = $term; $params['s2'] = $term; $params['s3'] = $term;
        $params['s4'] = $term; $params['s5'] = $term; $params['s6'] = $term;
      } elseif ($tipo === 'numismatica') {
        $whereParts[] = "(codigo_interno LIKE :s1 OR denominacion LIKE :s2 OR ensayador LIKE :s3 OR material LIKE :s4 OR descripcion_cara_a LIKE :s5 OR descripcion_cara_b LIKE :s6 OR observaciones LIKE :s7)";
        $params['s1'] = $term; $params['s2'] = $term; $params['s3'] = $term;
        $params['s4'] = $term; $params['s5'] = $term; $params['s6'] = $term; $params['s7'] = $term;
      } else {
        $whereParts[] = "(codigo_interno LIKE :s1 OR nombre_titulo_pieza LIKE :s2 OR autor LIKE :s3 OR descripcion LIKE :s4 OR observaciones LIKE :s5)";
        $params['s1'] = $term; $params['s2'] = $term; $params['s3'] = $term;
        $params['s4'] = $term; $params['s5'] = $term;
      }
    }

    // 2. Filtro de ubicación
    $ubicacion = isset($_REQUEST['ubicacion']) ? trim($_REQUEST['ubicacion']) : (isset($_REQUEST['filtro_ubicacion']) ? trim($_REQUEST['filtro_ubicacion']) : '');
    if ($ubicacion !== '') {
      $mapUbi = [
        '1' => 'Acambay',
        '2' => 'Tenancingo',
        '3' => 'Toluca',
        '4' => 'Zinacantepec'
      ];
      $ubiText = $mapUbi[$ubicacion] ?? $ubicacion;
      if ($ubiText !== '') {
        $ubiTerm = '%' . $ubiText . '%';
        if ($tipo === 'numismatica') {
          $whereParts[] = "(ubicacion_fisica LIKE :u1 OR denominacion LIKE :u2)";
          $params['u1'] = $ubiTerm; $params['u2'] = $ubiTerm;
        } else {
          $whereParts[] = "(ubicacion_fisica LIKE :u1 OR nombre_titulo_pieza LIKE :u2 OR descripcion LIKE :u3)";
          $params['u1'] = $ubiTerm; $params['u2'] = $ubiTerm; $params['u3'] = $ubiTerm;
        }
      }
    }

    // 3. Filtro de año / época
    $anio = isset($_REQUEST['anio']) ? trim($_REQUEST['anio']) : (isset($_REQUEST['filtro_anio']) ? trim($_REQUEST['filtro_anio']) : '');
    if ($anio !== '') {
      $anioTerm = '%' . $anio . '%';
      if ($tipo === 'numismatica') {
        $whereParts[] = "(fecha_epoca LIKE :a1 OR observaciones LIKE :a2)";
        $params['a1'] = $anioTerm; $params['a2'] = $anioTerm;
      } elseif ($tipo === 'arqueologico') {
        $whereParts[] = "(epoca LIKE :a1 OR no_registro_inah LIKE :a2 OR descripcion LIKE :a3)";
        $params['a1'] = $anioTerm; $params['a2'] = $anioTerm; $params['a3'] = $anioTerm;
      } else {
        $whereParts[] = "(anio LIKE :a1 OR epoca LIKE :a2 OR descripcion LIKE :a3)";
        $params['a1'] = $anioTerm; $params['a2'] = $anioTerm; $params['a3'] = $anioTerm;
      }
    }

    // 4. Filtro por Tipo de Control (0 = Control Interno, 1 = SICOPA)
    $esSicopa = isset($_REQUEST['es_sicopa']) ? trim((string)$_REQUEST['es_sicopa']) : '';
    if (in_array($esSicopa, ['0', '1'], true)) {
      $whereParts[] = "es_sicopa = :es_sicopa";
      $params['es_sicopa'] = (int)$esSicopa;
    }

    $whereSql = implode(' AND ', $whereParts);

    // Si solo se solicita conteo (ultra-rápido para AJAX count_only en <20ms)
    if ($countOnly) {
      $countSql = "SELECT COUNT(*) FROM {$table} WHERE {$whereSql}";
      $stmt = $db->prepare($countSql);
      $stmt->execute($params);
      return (int)$stmt->fetchColumn();
    }

    // Columnas a consultar
    $selectCols = '*';
    if (!empty($columns) && is_array($columns)) {
      $selectCols = implode(', ', array_map(function($c) { return '`' . str_replace('`', '', $c) . '`'; }, $columns));
    }

    $sql = "SELECT {$selectCols} FROM {$table} WHERE {$whereSql} ORDER BY {$pk} DESC";
    if ($limit !== null) {
      $sql .= " LIMIT :offset, :limit";
    }

    $stmt = $db->prepare($sql);
    foreach ($params as $k => $v) {
      $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    if ($limit !== null) {
      $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    }

    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }

  private function get_filtered_acervo_data($tipoAcervo)
  {
    return $this->get_export_query_data($tipoAcervo, null, 0, false, null);
  }

  public function get_acervo_general()
  {
    $this->check_user_permission('ver_acervo_general');
    $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
    $perPage = isset($_REQUEST['per_page']) ? max(1, min(100, (int)$_REQUEST['per_page'])) : 10;
    $offset = ($page - 1) * $perPage;

    require_once APP . 'models/acervoGeneralModel.php';
    $filtros = [
      'search'    => $_REQUEST['search'] ?? ($_REQUEST['busqueda'] ?? ''),
      'ubicacion' => $_REQUEST['ubicacion'] ?? ($_REQUEST['filtro_ubicacion'] ?? ''),
      'anio'      => $_REQUEST['anio'] ?? ($_REQUEST['filtro_anio'] ?? ''),
      'es_sicopa' => $_REQUEST['es_sicopa'] ?? ''
    ];
    $res = AcervoGeneralModel::getPiezasFiltradas($filtros, $perPage, $offset);
    $total = $res['total'];
    $piezas = $res['piezas'];

    // Formatear datos para la tabla
    $data = array_map(function ($pieza) {
      return [
        'image' => !empty($pieza['fotografia']) ? 'assets/uploads/' . $pieza['fotografia'] : '',
        'id' => $pieza['id_acervo_general'],
        'nombre' => !empty($pieza['nombre_titulo_pieza']) ? $pieza['nombre_titulo_pieza'] : (!empty($pieza['nombre']) ? $pieza['nombre'] : '-'),
        'codigo_interno' => !empty($pieza['codigo_interno']) ? $pieza['codigo_interno'] : '-',
        'autor' => !empty($pieza['autor']) ? $pieza['autor'] : '-',
        'descripcion' => !empty($pieza['descripcion']) ? $pieza['descripcion'] : '-',
      ];
    }, $piezas);

    // Paginación
    $pagination = [
      'current_page' => $page,
      'total_pages' => max(1, (int)ceil($total / $perPage)),
      'total' => $total,
      'per_page' => $perPage
    ];

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'data' => $data,
      'pagination' => $pagination
    ]);
    exit;
  }

  // Endpoint para AJAX: listado paginado de Acervo Arqueológico
  public function get_acervo_arq()
  {
    $this->check_user_permission('ver_acervo_arqueologico');
    $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
    $perPage = isset($_REQUEST['per_page']) ? max(1, min(100, (int)$_REQUEST['per_page'])) : 10;
    $offset = ($page - 1) * $perPage;

    require_once APP . 'models/acervoArqueologicoModel.php';
    $filtros = [
      'search'    => $_REQUEST['search'] ?? ($_REQUEST['busqueda'] ?? ''),
      'ubicacion' => $_REQUEST['ubicacion'] ?? ($_REQUEST['filtro_ubicacion'] ?? ''),
      'anio'      => $_REQUEST['anio'] ?? ($_REQUEST['filtro_anio'] ?? ''),
      'es_sicopa' => $_REQUEST['es_sicopa'] ?? ''
    ];
    $res = AcervoArqueologicoModel::getPiezasFiltradas($filtros, $perPage, $offset);
    $total = $res['total'];
    $piezas = $res['piezas'];

    // Formatear datos para la tabla
    $data = array_map(function ($pieza) {
      return [
        'image' => !empty($pieza['fotografia']) ? 'assets/uploads/' . $pieza['fotografia'] : '',
        'id' => $pieza['id_acervo_arq'],
        'nombre' => !empty($pieza['nombre_titulo_pieza']) ? $pieza['nombre_titulo_pieza'] : (!empty($pieza['nombre']) ? $pieza['nombre'] : '-'),
        'codigo_interno' => !empty($pieza['codigo_interno']) ? $pieza['codigo_interno'] : '-',
        'autor' => !empty($pieza['no_registro_inah']) ? $pieza['no_registro_inah'] : '-',
        'ubicacion' => !empty($pieza['ubicacion_fisica']) ? $pieza['ubicacion_fisica'] : '-',
        'descripcion' => !empty($pieza['descripcion']) ? $pieza['descripcion'] : '-',
        'fecha' => !empty($pieza['no_registro_inah']) ? $pieza['no_registro_inah'] : '-',
        'no_registro_inah' => !empty($pieza['no_registro_inah']) ? $pieza['no_registro_inah'] : '-',
      ];
    }, $piezas);

    // Paginación
    $pagination = [
      'current_page' => $page,
      'total_pages' => max(1, (int)ceil($total / $perPage)),
      'total' => $total,
      'per_page' => $perPage
    ];

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'data' => $data,
      'pagination' => $pagination
    ]);
    exit;
  }

  // Endpoint para AJAX: listado paginado de Acervo Numismática
  public function get_acervo_numismatica()
  {
    $this->check_user_permission('ver_acervo_numismatica');
    $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
    $perPage = isset($_REQUEST['per_page']) ? max(1, min(100, (int)$_REQUEST['per_page'])) : 10;
    $offset = ($page - 1) * $perPage;

    require_once APP . 'models/acervoNumismaticaModel.php';
    $filtros = [
      'search'    => $_REQUEST['search'] ?? ($_REQUEST['busqueda'] ?? ''),
      'ubicacion' => $_REQUEST['ubicacion'] ?? ($_REQUEST['filtro_ubicacion'] ?? ''),
      'anio'      => $_REQUEST['anio'] ?? ($_REQUEST['filtro_anio'] ?? ''),
      'es_sicopa' => $_REQUEST['es_sicopa'] ?? ''
    ];
    $res = AcervoNumismaticaModel::getPiezasFiltradas($filtros, $perPage, $offset);
    $total = $res['total'];
    $piezas = $res['piezas'];

    // Formatear datos para la tabla
    $data = array_map(function ($pieza) {
      return [
        'image' => !empty($pieza['fotografia']) ? 'assets/uploads/' . $pieza['fotografia'] : '',
        'id' => $pieza['id_acervo_numismatica'],
        'nombre' => !empty($pieza['denominacion']) ? $pieza['denominacion'] : (!empty($pieza['tipo_obra']) ? $pieza['tipo_obra'] : 'Pieza Numismática'),
        'codigo_interno' => !empty($pieza['codigo_interno']) ? $pieza['codigo_interno'] : '-',
        'autor' => !empty($pieza['ubicacion_fisica']) ? $pieza['ubicacion_fisica'] : '-',
        'ubicacion' => !empty($pieza['ubicacion_fisica']) ? $pieza['ubicacion_fisica'] : '-',
        'descripcion' => !empty($pieza['material']) ? $pieza['material'] : '-',
        'fecha' => !empty($pieza['fecha_epoca']) ? $pieza['fecha_epoca'] : '-',
      ];
    }, $piezas);

    // Paginación
    $pagination = [
      'current_page' => $page,
      'total_pages' => max(1, (int)ceil($total / $perPage)),
      'total' => $total,
      'per_page' => $perPage
    ];

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'data' => $data,
      'pagination' => $pagination
    ]);
    exit;
  }

  /**
   * Genera y cachea en disco una versión JPEG optimizada de una imagen local para incrustar en PDF.
   * Devuelve la ruta física al archivo JPEG optimizado (o cadena vacía si no fue posible).
   */
  private function obtenerRutaJpegOptimizadoParaPdf(string $rutaArchivo, int $maxAncho = 720, int $maxAlto = 720, int $calidad = 84, array $fondoRgb = [255, 255, 255]): string
  {
    if (!is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
      return '';
    }

    $mtime = @filemtime($rutaArchivo) ?: 0;
    $fsize = @filesize($rutaArchivo) ?: 0;
    $firma = md5($rutaArchivo . '|' . $mtime . '|' . $fsize . '|' . $maxAncho . 'x' . $maxAlto . '|q' . $calidad . '|' . implode(',', $fondoRgb));

    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/sipac_pdf_cache/img';
    $cacheFile = $cacheDir . '/' . $firma . '.jpg';
    if (is_file($cacheFile) && is_readable($cacheFile) && filesize($cacheFile) > 0) {
      return $cacheFile;
    }

    // Reutilizar la generación y caché de optimizarImagenParaPdf
    $dataUri = $this->optimizarImagenParaPdf($rutaArchivo, $maxAncho, $maxAlto, $calidad, $fondoRgb);
    if ($dataUri !== '' && is_file($cacheFile) && is_readable($cacheFile)) {
      return $cacheFile;
    }

    // Fallback si la imagen ya es JPEG y no se pudo escribir en caché temporal
    $info = @getimagesize($rutaArchivo);
    if ($info !== false && (int)$info[2] === IMAGETYPE_JPEG) {
      return $rutaArchivo;
    }

    return '';
  }

  /**
   * Optimiza y redimensiona una imagen local para incrustarla en Dompdf como JPEG base64.
   * Evita el cuello de botella de Dompdf al decodificar PNGs con canal alfa o fotos de varios MB,
   * y cachea el resultado en disco para reutilización instantánea entre solicitudes.
   */
  private function optimizarImagenParaPdf(string $rutaArchivo, int $maxAncho = 720, int $maxAlto = 720, int $calidad = 84, array $fondoRgb = [255, 255, 255]): string
  {
    static $memoriaCache = [];

    if (!is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
      return '';
    }

    $mtime = @filemtime($rutaArchivo) ?: 0;
    $fsize = @filesize($rutaArchivo) ?: 0;
    $firma = md5($rutaArchivo . '|' . $mtime . '|' . $fsize . '|' . $maxAncho . 'x' . $maxAlto . '|q' . $calidad . '|' . implode(',', $fondoRgb));

    if (isset($memoriaCache[$firma])) {
      return $memoriaCache[$firma];
    }

    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/sipac_pdf_cache/img';
    $cacheFile = $cacheDir . '/' . $firma . '.jpg';
    if (is_file($cacheFile) && is_readable($cacheFile)) {
      $cached = @file_get_contents($cacheFile);
      if ($cached !== false && $cached !== '') {
        return $memoriaCache[$firma] = 'data:image/jpeg;base64,' . base64_encode($cached);
      }
    }

    $info = @getimagesize($rutaArchivo);
    if ($info === false) {
      return '';
    }

    $srcW = (int)$info[0];
    $srcH = (int)$info[1];
    $imgType = (int)$info[2];
    $mime = $info['mime'] ?? 'image/jpeg';

    if (function_exists('imagecreatetruecolor') && $srcW > 0 && $srcH > 0) {
      $srcImg = null;
      if ($imgType === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        $srcImg = @imagecreatefromjpeg($rutaArchivo);
      } elseif ($imgType === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $srcImg = @imagecreatefrompng($rutaArchivo);
      } elseif ($imgType === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $srcImg = @imagecreatefromwebp($rutaArchivo);
      } elseif ($imgType === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
        $srcImg = @imagecreatefromgif($rutaArchivo);
      }

      if ($srcImg !== false && $srcImg !== null) {
        $escala = min($maxAncho / $srcW, $maxAlto / $srcH, 1.0);
        $dstW = max(1, (int)round($srcW * $escala));
        $dstH = max(1, (int)round($srcH * $escala));

        $dstImg = imagecreatetruecolor($dstW, $dstH);
        $bgColor = imagecolorallocate(
          $dstImg,
          (int)($fondoRgb[0] ?? 255),
          (int)($fondoRgb[1] ?? 255),
          (int)($fondoRgb[2] ?? 255)
        );
        imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $bgColor);
        imagealphablending($dstImg, true);
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        imagejpeg($dstImg, null, $calidad);
        $jpgBytes = ob_get_clean();

        imagedestroy($srcImg);
        imagedestroy($dstImg);

        if ($jpgBytes !== false && $jpgBytes !== '') {
          if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
          }
          if (is_dir($cacheDir) && is_writable($cacheDir)) {
            @file_put_contents($cacheFile, $jpgBytes, LOCK_EX);
          }
          return $memoriaCache[$firma] = 'data:image/jpeg;base64,' . base64_encode($jpgBytes);
        }
      }
    }

    // Fallback seguro si el formato no es soportado por GD
    $raw = @file_get_contents($rutaArchivo);
    if ($raw === false) {
      return '';
    }
    return $memoriaCache[$firma] = 'data:' . $mime . ';base64,' . base64_encode($raw);
  }

  private function get_logo_base64()
  {
    $logoPath = IMAGES_PATH . 'cultura_turismo.png';
    return $this->optimizarImagenParaPdf($logoPath, 420, 220, 90, [255, 255, 255]);
  }

  private function get_gobierno_logo_base64()
  {
    $logoPath = IMAGES_PATH . 'gobierno.png';
    return $this->optimizarImagenParaPdf($logoPath, 420, 220, 90, [255, 255, 255]);
  }

  private function get_adm_logo_base64()
  {
    $logoPath = IMAGES_PATH . 'adm.png';
    return $this->optimizarImagenParaPdf($logoPath, 420, 220, 90, [255, 255, 255]);
  }

  public function exportar_excel()
  {
    $this->check_user_permission('exportar_excel');
    ini_set('memory_limit', '1024M');
    set_time_limit(300);

    $tipo = isset($_REQUEST['tipo_registro']) ? trim($_REQUEST['tipo_registro']) : 'general';
    $all = $this->get_filtered_acervo_data($tipo);

    $tipoNombre = mb_strtoupper($tipo === 'numismatica' ? 'NUMISMÁTICO' : ($tipo === 'arqueologico' ? 'ARQUEOLÓGICO' : 'GENERAL'), 'UTF-8');
    $titulo = "REPORTE OFICIAL DE ACERVO " . $tipoNombre;

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Acervo Cultural');

    // Headers por tipo de registro
    if ($tipo === 'arqueologico') {
      $headers = [
        'ID', 'Código Interno', 'No. Inventario SCYT', 'No. Registro INAH', 'Otros Registros',
        'Nombre / Título', 'Pieza por Lote', 'Época', 'Procedencia', 'Material',
        'Medidas', 'Forma', 'Técnica Manufactura', 'Técnica Decorativa', 'Colección',
        'Forma de Obtención', 'Ubicación Física', 'Estado de Conservación', 'Descripción',
        'Representación', 'Observaciones', 'Fotografía'
      ];
    } elseif ($tipo === 'numismatica') {
      $headers = [
        'ID', 'Código Interno', 'No. Inventario', 'Tipo de Obra', 'Ensayador',
        'Denominación', 'Material', 'Época', 'Dimensiones (cm)', 'Ubicación Física',
        'Estado de Conservación', 'Descripción Cara A', 'Descripción Cara B', 'Observaciones', 'Fotografía'
      ];
    } else {
      $headers = [
        'ID', 'Código Interno', 'No. Inventario', 'Nombre / Título', 'Centímetros (cm)',
        'Materia', 'Autor', 'Año', 'Época', 'Técnica',
        'Origen', 'Material', 'Medidas', 'Lote', 'Peso (kg)',
        'Colección', 'Tipo de Obra', 'Ubicación Física', 'Estado de Conservación', 'Descripción',
        'Observaciones', 'Fotografía'
      ];
    }

    $colCount = count($headers);
    $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);

    // Incrustar Logo Gobierno (Izquierda)
    if (file_exists(IMAGES_PATH . 'gobierno.png')) {
      $drawing1 = new Drawing();
      $drawing1->setName('Gobierno');
      $drawing1->setPath(IMAGES_PATH . 'gobierno.png');
      $drawing1->setHeight(48);
      $drawing1->setCoordinates('A1');
      $drawing1->setOffsetX(5);
      $drawing1->setOffsetY(4);
      $drawing1->setWorksheet($sheet);
    }

    // Incrustar Logo ADM (Derecha)
    if (file_exists(IMAGES_PATH . 'adm.png')) {
      $drawing2 = new Drawing();
      $drawing2->setName('ADM');
      $drawing2->setPath(IMAGES_PATH . 'adm.png');
      $drawing2->setHeight(48);
      $drawing2->setCoordinates($lastColLetter . '1');
      $drawing2->setOffsetX(5);
      $drawing2->setOffsetY(4);
      $drawing2->setWorksheet($sheet);
    }

    // Título Central
    $midStart = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(4);
    $midEnd = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(5, $colCount - 3));
    
    $sheet->mergeCells("{$midStart}1:{$midEnd}1");
    $sheet->setCellValue("{$midStart}1", htmlspecialchars($titulo));
    $sheet->getStyle("{$midStart}1")->getFont()->setBold(true)->setSize(12)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF6B1D2F'));
    $sheet->getStyle("{$midStart}1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

    $sheet->mergeCells("{$midStart}2:{$midEnd}2");
    $sheet->setCellValue("{$midStart}2", "SISTEMA DE INVENTARIO PARA EL ACERVO CULTURAL");
    $sheet->getStyle("{$midStart}2")->getFont()->setBold(true)->setSize(9)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFB38E2E'));
    $sheet->getStyle("{$midStart}2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

    $sheet->getRowDimension(1)->setRowHeight(32);
    $sheet->getRowDimension(2)->setRowHeight(22);

    // Barra Informativa
    $sheet->mergeCells("A3:{$lastColLetter}3");
    $sheet->setCellValue('A3', 'Generado el: ' . date('d/m/Y H:i:s') . ' | Total de registros: ' . number_format(count($all)));
    $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF333333'));
    $sheet->getStyle('A3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8F9FA');
    $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getRowDimension(3)->setRowHeight(20);

    // Encabezados de Tabla en Fila 5
    $sheet->fromArray($headers, null, 'A5');
    $sheet->getRowDimension(5)->setRowHeight(26);
    $sheet->getStyle("A5:{$lastColLetter}5")->getFont()->setBold(true)->setSize(9)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_WHITE));
    $sheet->getStyle("A5:{$lastColLetter}5")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF6B1D2F');
    $sheet->getStyle("A5:{$lastColLetter}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getStyle("A5:{$lastColLetter}5")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF541725');

    // Extraer filas de datos
    $rows = [];
    foreach ($all as $p) {
      if ($tipo === 'arqueologico') {
        $rows[] = [
          $p['id_acervo_arq'] ?? '-',
          $p['codigo_interno'] ?? '-',
          $p['no_inventario_scyt'] ?? '-',
          $p['no_registro_inah'] ?? '-',
          $p['otros'] ?? '-',
          $p['nombre_titulo_pieza'] ?? '-',
          $p['numero_pieza_por_lote'] ?? '-',
          $p['epoca'] ?? '-',
          $p['procedencia'] ?? '-',
          $p['material'] ?? ($p['Material'] ?? '-'),
          $p['medidas'] ?? '-',
          $p['forma'] ?? '-',
          $p['tecnica_manufactura'] ?? '-',
          $p['tecnica_decorativa'] ?? '-',
          $p['coleccion'] ?? '-',
          $p['obtencion'] ?? '-',
          $p['ubicacion_fisica'] ?? '-',
          $p['estado_conservacion'] ?? '-',
          $p['descripcion'] ?? '-',
          $p['representacion'] ?? '-',
          $p['observaciones'] ?? '-',
          $p['fotografia'] ?? '-'
        ];
      } elseif ($tipo === 'numismatica') {
        $rows[] = [
          $p['id_acervo_numismatica'] ?? '-',
          $p['codigo_interno'] ?? '-',
          $p['no_inventario'] ?? '-',
          $p['tipo_obra'] ?? '-',
          $p['ensayador'] ?? '-',
          $p['denominacion'] ?? '-',
          $p['material'] ?? '-',
          $p['fecha_epoca'] ?? '-',
          $p['dimensiones'] ?? '-',
          $p['ubicacion_fisica'] ?? '-',
          $p['estado_conservacion'] ?? '-',
          $p['descripcion_cara_a'] ?? '-',
          $p['descripcion_cara_b'] ?? '-',
          $p['observaciones'] ?? '-',
          $p['fotografia'] ?? '-'
        ];
      } else {
        $rows[] = [
          $p['id_acervo_general'] ?? '-',
          $p['codigo_interno'] ?? '-',
          $p['no_inventario'] ?? '-',
          $p['nombre_titulo_pieza'] ?? '-',
          $p['cm'] ?? '-',
          $p['materia'] ?? '-',
          $p['autor'] ?? '-',
          $p['anio'] ?? '-',
          $p['epoca'] ?? '-',
          $p['tecnica'] ?? '-',
          $p['origen'] ?? '-',
          $p['material'] ?? '-',
          $p['medidas'] ?? '-',
          $p['lote'] ?? '-',
          $p['peso'] ?? '-',
          $p['coleccion'] ?? '-',
          $p['tipo'] ?? '-',
          $p['ubicacion_fisica'] ?? '-',
          $p['estado_conservacion'] ?? '-',
          $p['descripcion'] ?? '-',
          $p['observaciones'] ?? '-',
          $p['fotografia'] ?? '-'
        ];
      }
    }

    $totalRows = count($rows);
    if ($totalRows > 0) {
      $sheet->fromArray($rows, null, 'A6');
    }

    $filename = "acervo_" . $tipo . "_" . date('Y-m-d_H-i-s') . ".xlsx";
    registrar_auditoria('EXPORT_EXCEL', 'acervo_' . $tipo, null, 'Exportación de reporte a Excel (Tipo: ' . $tipo . ')');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->setPreCalculateFormulas(false);
    $writer->save('php://output');
    exit;
  }

  public function exportar_pdf()
  {
    $this->check_user_permission('exportar_pdf');
    ini_set('memory_limit', '512M');
    set_time_limit(180);

    $tipo = isset($_REQUEST['tipo_registro']) ? trim($_REQUEST['tipo_registro']) : 'general';
    if (!in_array($tipo, ['general', 'arqueologico', 'numismatica'])) {
      $tipo = 'general';
    }

    // Con motor vectorial directo Cpdf soportamos 10,000 piezas por archivo en ~1-2 segundos y bajo uso de RAM
    $limit = 10000;

    // Si solo se consulta la cantidad para la interfaz (conteo directo en SQL en <20ms)
    if (isset($_REQUEST['count_only']) && $_REQUEST['count_only'] == '1') {
      if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
      }
      $totalRegistros = $this->get_export_query_data($tipo, null, 0, true);
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'total' => $totalRegistros,
        'limit' => $limit,
        'total_partes' => max(1, (int)ceil($totalRegistros / $limit))
      ]);
      exit;
    }

    $parteSolicitada = isset($_REQUEST['parte']) ? max(1, (int)$_REQUEST['parte']) : 1;
    registrar_auditoria('EXPORT_PDF', 'acervo_' . $tipo, null, 'Exportación de reporte a PDF (Tipo: ' . $tipo . ', Parte: ' . $parteSolicitada . ')');

    // Liberar bloqueo de sesión antes de consultar miles de filas y renderizar el PDF
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }

    // Conteo total para paginación de partes y aviso informativo
    $totalRegistros = $this->get_export_query_data($tipo, null, 0, true);
    $totalPartes = (int)ceil($totalRegistros / $limit);
    if ($totalPartes < 1) $totalPartes = 1;

    $parte = min($parteSolicitada, $totalPartes);
    $offset = ($parte - 1) * $limit;

    // Extraer únicamente las columnas requeridas para el reporte PDF según tipo de acervo
    if ($tipo === 'arqueologico') {
      $cols = ['codigo_interno', 'nombre_titulo_pieza', 'no_registro_inah', 'procedencia', 'descripcion'];
      $columnsDef = [
        ['label' => 'Código Interno', 'width' => 0.14],
        ['label' => 'Nombre',         'width' => 0.25],
        ['label' => 'No. INAH',       'width' => 0.15],
        ['label' => 'Procedencia',    'width' => 0.15],
        ['label' => 'Descripción',    'width' => 0.31],
      ];
    } elseif ($tipo === 'numismatica') {
      $cols = ['codigo_interno', 'denominacion', 'ubicacion_fisica', 'material', 'fecha_epoca', 'estado_conservacion'];
      $columnsDef = [
        ['label' => 'Código Interno',   'width' => 0.15],
        ['label' => 'Denominación',     'width' => 0.25],
        ['label' => 'Ubicación Física', 'width' => 0.20],
        ['label' => 'Material',         'width' => 0.15],
        ['label' => 'Época',            'width' => 0.14],
        ['label' => 'Estado',           'width' => 0.11],
      ];
    } else {
      $cols = ['codigo_interno', 'nombre_titulo_pieza', 'autor', 'material', 'materia', 'descripcion'];
      $columnsDef = [
        ['label' => 'Código Interno', 'width' => 0.14],
        ['label' => 'Nombre',         'width' => 0.25],
        ['label' => 'Autor',          'width' => 0.15],
        ['label' => 'Material',       'width' => 0.15],
        ['label' => 'Descripción',    'width' => 0.31],
      ];
    }

    // Consulta SQL directa paginada
    $all = $this->get_export_query_data($tipo, $limit, $offset, false, $cols);

    // Convertir a filas indexadas compactas para el motor vectorial
    $rows = [];
    if ($tipo === 'arqueologico') {
      foreach ($all as $p) {
        $rows[] = [
          $p['codigo_interno'] ?? '-',
          $p['nombre_titulo_pieza'] ?? '-',
          $p['no_registro_inah'] ?? '-',
          $p['procedencia'] ?? '-',
          $p['descripcion'] ?? '-',
        ];
      }
    } elseif ($tipo === 'numismatica') {
      foreach ($all as $p) {
        $rows[] = [
          $p['codigo_interno'] ?? '-',
          $p['denominacion'] ?? '-',
          $p['ubicacion_fisica'] ?? '-',
          $p['material'] ?? '-',
          $p['fecha_epoca'] ?? '-',
          $p['estado_conservacion'] ?? '-',
        ];
      }
    } else {
      foreach ($all as $p) {
        $mat = !empty($p['material']) ? $p['material'] : (!empty($p['materia']) ? $p['materia'] : '-');
        $rows[] = [
          $p['codigo_interno'] ?? '-',
          $p['nombre_titulo_pieza'] ?? '-',
          $p['autor'] ?? '-',
          $mat,
          $p['descripcion'] ?? '-',
        ];
      }
    }
    unset($all);

    if ($totalRegistros > $limit) {
      $inicio = $offset + 1;
      $fin = min($offset + $limit, $totalRegistros);
      $aviso = "Mostrando Parte {$parte} de {$totalPartes}: Registros del " . number_format($inicio) . " al " . number_format($fin) . " (Total en sistema: " . number_format($totalRegistros) . ").";
    } else {
      $aviso = "Total de registros exportados: " . number_format($totalRegistros);
    }

    $tipoNombre = mb_strtoupper($tipo === 'numismatica' ? 'NUMISMÁTICO' : ($tipo === 'arqueologico' ? 'ARQUEOLÓGICO' : 'GENERAL'), 'UTF-8');
    $titulo = "REPORTE OFICIAL DE ACERVO " . $tipoNombre;
    $filename = 'reporte_acervo_' . $tipo . ($totalPartes > 1 ? '_parte_' . $parte . '_de_' . $totalPartes : '') . '.pdf';

    // Caché en disco invalidada automáticamente ante cualquier cambio en los registros o día
    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/sipac_pdf_cache/reportes';
    $cacheKey = md5('rep_v3|' . $tipo . '|' . $parte . '|' . $totalPartes . '|' . $totalRegistros . '|' . date('Y-m-d') . '|' . json_encode($rows));
    $cachePath = $cacheDir . '/' . $cacheKey . '.pdf';

    $pdfBytes = null;
    if (is_file($cachePath) && is_readable($cachePath)) {
      $cached = @file_get_contents($cachePath);
      if ($cached !== false && $cached !== '') {
        $pdfBytes = $cached;
      }
    }

    if ($pdfBytes === null) {
      $logoLeft = $this->obtenerRutaJpegOptimizadoParaPdf(IMAGES_PATH . 'gobierno.png', 420, 220, 90, [255, 255, 255]);
      if ($logoLeft === '') {
        $logoLeft = $this->obtenerRutaJpegOptimizadoParaPdf(IMAGES_PATH . 'cultura_turismo.png', 420, 220, 90, [255, 255, 255]);
      }
      $logoRight = $this->obtenerRutaJpegOptimizadoParaPdf(IMAGES_PATH . 'adm.png', 420, 220, 90, [255, 255, 255]);

      require_once APP . 'classes/BeePdf.php';
      $pdf = new BeePdf();
      $pdfBytes = $pdf->renderReporteTabular([
        'institucion' => 'Secretaría de Cultura y Turismo',
        'subtitulo'   => 'Sistema de Inventario Para el Acervo Cultural',
        'titulo'      => $titulo,
        'fecha'       => date('d/m/Y H:i'),
        'aviso'       => $aviso,
        'footer'      => 'Secretaría de Cultura y Turismo — Gobierno del Estado | Sistema de Inventario Para el Acervo Cultural — Documento de Control Oficial',
        'logo_left'   => $logoLeft,
        'logo_right'  => $logoRight,
        'columns'     => $columnsDef,
        'rows'        => $rows,
      ]);

      if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0775, true);
      }
      if (is_dir($cacheDir) && is_writable($cacheDir)) {
        @file_put_contents($cachePath, $pdfBytes, LOCK_EX);

        // Limpieza ocasional de reportes en caché con más de 24 horas
        if (mt_rand(1, 20) === 1) {
          $limite = time() - 86400;
          foreach ((array)@glob($cacheDir . '/*.pdf') as $archivoViejo) {
            if (@filemtime($archivoViejo) < $limite) {
              @unlink($archivoViejo);
            }
          }
        }
      }
    }

    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=60');
    echo $pdfBytes;
    exit;
  }

  /**
   * Procesa el documento PDF de respaldo opcional durante la edición de una pieza
   * (subida nueva/reemplazo, eliminación explícita o preservación del archivo previo).
   */
  private function procesarDocumentoRespaldoEdicion(array &$data, array $piezaRow): void
  {
    $docActual = $piezaRow['documento_respaldo'] ?? null;
    $eliminarDoc = isset($_POST['eliminar_documento_respaldo']) && (string)$_POST['eliminar_documento_respaldo'] === '1';

    unset($data['documento_respaldo_actual']);
    unset($data['eliminar_documento_respaldo']);

    // Normalizar campo binario de control (0 = Control Interno, 1 = SICOPA)
    if (isset($data['es_sicopa'])) {
      $data['es_sicopa'] = ((int)$data['es_sicopa'] === 1) ? 1 : 0;
    } else {
      $data['es_sicopa'] = ((int)($piezaRow['es_sicopa'] ?? 0) === 1) ? 1 : 0;
    }

    if (isset($_FILES['documento_respaldo']) && $_FILES['documento_respaldo']['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
        $data['documento_respaldo'] = procesar_documento_pdf_seguro($_FILES['documento_respaldo']);
      } catch (Throwable $e) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Error en el documento PDF: ' . $e->getMessage()]);
        exit;
      }
    } elseif ($eliminarDoc) {
      $data['documento_respaldo'] = null;
    } else {
      $data['documento_respaldo'] = $docActual ?: null;
    }
  }

  // Editar pieza de acervo general (AJAX)
  public function acervo_general_editar()
  {
    $id = isset($_POST['id_acervo_general']) ? (int)$_POST['id_acervo_general'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoGeneralModel.php';
    $piezaActual = AcervoGeneralModel::getById($id);
    if (!$piezaActual || !isset($piezaActual[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $piezaActual[0];
    $userId = get_user('id');
    $puedeEditar = user_can_edit_acervo('general');
    $esCreadorEnRevision = ($userId && isset($piezaRow['id_usuario_creador']) && (int)$piezaRow['id_usuario_creador'] === (int)$userId && in_array($piezaRow['estatus_revision'] ?? '', ['cambios_solicitados', 'pendiente']));

    if (!$puedeEditar && !$esCreadorEnRevision) {
      echo json_encode(['status' => 403, 'msg' => 'No tienes permisos para editar esta pieza.']);
      exit;
    }

    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para editar piezas de otro recinto cultural.']);
      exit;
    }

    $fotoActual = $piezaRow['fotografia'] ?? '';

    $data = $_POST;
    unset($data['id_acervo_general']);
    unset($data['id']);
    unset($data['csrf']);
    unset($data['fotografia_actual']);

    // Resolver Ubicación Física (si eligió 'Otro') y Ubicación Topográfica
    $ubicacionFisica = trim($data['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($data['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($data['ubicacion_fisica_otro']);
    }
    $data['ubicacion_fisica'] = $ubicacionFisica;
    unset($data['ubicacion_fisica_otro']);

    if (isset($data['editar_tipo_dimension'])) {
      if ($data['editar_tipo_dimension'] === 'bidimensional') {
        $data['medidas'] = '';
      } elseif ($data['editar_tipo_dimension'] === 'tridimensional') {
        $data['cm'] = '';
      }
      unset($data['editar_tipo_dimension']);
    }

    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $newName = procesar_fotografia_segura($_FILES['fotografia']);
        $data['fotografia'] = $newName;
      } catch (Throwable $e) {
        echo json_encode(['status' => 400, 'msg' => 'Error en la fotografía: ' . $e->getMessage()]);
        exit;
      }
    } elseif (!empty($_POST['fotografia_actual'])) {
      $data['fotografia'] = $_POST['fotografia_actual'];
    } elseif (!empty($fotoActual)) {
      $data['fotografia'] = $fotoActual;
    }

    $this->procesarDocumentoRespaldoEdicion($data, $piezaRow);

    $faltantes = $this->validarCamposMarcadosModificados($piezaRow, $data, $_FILES);
    if (!empty($faltantes)) {
      echo json_encode([
        'status' => 400,
        'msg'    => 'Debe corregir todos los campos señalados por el revisor antes de reenviar la pieza. Faltan por modificar: ' . implode(', ', $faltantes) . '.'
      ]);
      exit;
    }

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $prestamoActivo = RestauracionModel::getPrestamoActivoPieza('general', $id);
      if ($prestamoActivo) {
        echo json_encode([
          'status' => 409,
          'msg'    => 'No es posible cambiar esta pieza a "En Restauración" porque tiene un préstamo activo vigente (Folio: ' . $prestamoActivo['folio'] . (!empty($prestamoActivo['lugar_destino']) ? ' en ' . $prestamoActivo['lugar_destino'] : '') . '). Debe registrarse la devolución del préstamo primero.'
        ]);
        exit;
      }
    }

    // Si la pieza ya estaba aprobada o tiene respaldo previo, resguardar el estado original anterior
    if (!empty($piezaRow['datos_anteriores_edicion'])) {
      $data['datos_anteriores_edicion'] = $piezaRow['datos_anteriores_edicion'];
    } elseif (($piezaRow['estatus_revision'] ?? '') === 'aprobado' || (int)($piezaRow['status'] ?? 0) === 1) {
      $data['datos_anteriores_edicion'] = json_encode($piezaRow, JSON_UNESCAPED_UNICODE);
    }

    // Toda edición requiere revisión y autorización de un administrador para verse reflejada en el catálogo oficial
    $data['estatus_revision'] = 'pendiente';
    $data['status'] = 0;
    $data['observacion_revision'] = $this->resolverObservacionEdicionRestauracion('general', $id, $piezaRow, $data);
    $data['campos_cambios_solicitados'] = null;
    $data['fecha_revision'] = null;
    $data['id_usuario_revisor'] = null;
    if ($userId) {
      $data['id_usuario_creador'] = $userId;
    }

    $ok = AcervoGeneralModel::updatePieza($id, $data);
    if ($ok) {
      $piezaDespues = AcervoGeneralModel::getById($id);
      $datosAntesJson = $piezaRow;
      $datosDespuesJson = ($piezaDespues && isset($piezaDespues[0])) ? $piezaDespues[0] : $piezaDespues;
      
      $eraCambioSolicitado = (($piezaRow['estatus_revision'] ?? '') === 'cambios_solicitados');
      $accionAuditoria = $eraCambioSolicitado ? 'REENVIAR_REVISION' : 'EDICION_ENVIADA_REVISION';
      $descAuditoria = $eraCambioSolicitado 
        ? 'Corrección y reenvío a revisión de pieza de acervo general' 
        : 'Edición de pieza de acervo general enviada a revisión y autorización';
      registrar_auditoria($accionAuditoria, 'acervo_general', $id, $descAuditoria, 5, null, $datosAntesJson, $datosDespuesJson);

      $msgExito = $eraCambioSolicitado
        ? 'Registro corregido y reenviado a revisión del administrador exitosamente.'
        : 'Los cambios fueron guardados y enviados a revisión. La pieza se reflejará en el catálogo oficial una vez que sea autorizada por un administrador.';
      echo json_encode(['status' => 200, 'msg' => $msgExito]);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al actualizar la pieza']);
    }
    exit;
  }

  // Editar pieza de acervo arqueológico (AJAX)
  public function acervo_arq_editar()
  {
    $id = isset($_POST['id_acervo_arq']) ? (int)$_POST['id_acervo_arq'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoArqueologicoModel.php';
    $piezaActual = AcervoArqueologicoModel::getById($id);
    if (!$piezaActual || !isset($piezaActual[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $piezaActual[0];
    $userId = get_user('id');
    $puedeEditar = user_can_edit_acervo('arqueologico');
    $esCreadorEnRevision = ($userId && isset($piezaRow['id_usuario_creador']) && (int)$piezaRow['id_usuario_creador'] === (int)$userId && in_array($piezaRow['estatus_revision'] ?? '', ['cambios_solicitados', 'pendiente']));

    if (!$puedeEditar && !$esCreadorEnRevision) {
      echo json_encode(['status' => 403, 'msg' => 'No tienes permisos para editar esta pieza.']);
      exit;
    }

    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para editar piezas de otro recinto cultural.']);
      exit;
    }

    $fotoActual = $piezaRow['fotografia'] ?? '';

    $data = $_POST;
    unset($data['id_acervo_arq']);
    unset($data['id']);
    unset($data['csrf']);
    unset($data['fotografia_actual']);

    // Resolver Ubicación Física (si eligió 'Otro') y Ubicación Topográfica
    $ubicacionFisica = trim($data['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($data['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($data['ubicacion_fisica_otro']);
    }
    $data['ubicacion_fisica'] = $ubicacionFisica;
    unset($data['ubicacion_fisica_otro']);

    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $newName = procesar_fotografia_segura($_FILES['fotografia']);
        $data['fotografia'] = $newName;
      } catch (Throwable $e) {
        echo json_encode(['status' => 400, 'msg' => 'Error en la fotografía: ' . $e->getMessage()]);
        exit;
      }
    } elseif (!empty($_POST['fotografia_actual'])) {
      $data['fotografia'] = $_POST['fotografia_actual'];
    } elseif (!empty($fotoActual)) {
      $data['fotografia'] = $fotoActual;
    }

    $this->procesarDocumentoRespaldoEdicion($data, $piezaRow);

    $faltantes = $this->validarCamposMarcadosModificados($piezaRow, $data, $_FILES);
    if (!empty($faltantes)) {
      echo json_encode([
        'status' => 400,
        'msg'    => 'Debe corregir todos los campos señalados por el revisor antes de reenviar la pieza. Faltan por modificar: ' . implode(', ', $faltantes) . '.'
      ]);
      exit;
    }

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $prestamoActivo = RestauracionModel::getPrestamoActivoPieza('arqueologico', $id);
      if ($prestamoActivo) {
        echo json_encode([
          'status' => 409,
          'msg'    => 'No es posible cambiar esta pieza a "En Restauración" porque tiene un préstamo activo vigente (Folio: ' . $prestamoActivo['folio'] . (!empty($prestamoActivo['lugar_destino']) ? ' en ' . $prestamoActivo['lugar_destino'] : '') . '). Debe registrarse la devolución del préstamo primero.'
        ]);
        exit;
      }
    }

    // Si la pieza ya estaba aprobada o tiene respaldo previo, resguardar el estado original anterior
    if (!empty($piezaRow['datos_anteriores_edicion'])) {
      $data['datos_anteriores_edicion'] = $piezaRow['datos_anteriores_edicion'];
    } elseif (($piezaRow['estatus_revision'] ?? '') === 'aprobado' || (int)($piezaRow['status'] ?? 0) === 1) {
      $data['datos_anteriores_edicion'] = json_encode($piezaRow, JSON_UNESCAPED_UNICODE);
    }

    // Toda edición requiere revisión y autorización de un administrador para verse reflejada en el catálogo oficial
    $data['estatus_revision'] = 'pendiente';
    $data['status'] = 0;
    $data['observacion_revision'] = $this->resolverObservacionEdicionRestauracion('arqueologico', $id, $piezaRow, $data);
    $data['campos_cambios_solicitados'] = null;
    $data['fecha_revision'] = null;
    $data['id_usuario_revisor'] = null;
    if ($userId) {
      $data['id_usuario_creador'] = $userId;
    }

    $ok = AcervoArqueologicoModel::updatePieza($id, $data);
    if ($ok) {
      $piezaDespues = AcervoArqueologicoModel::getById($id);
      $datosAntesJson = $piezaRow;
      $datosDespuesJson = ($piezaDespues && isset($piezaDespues[0])) ? $piezaDespues[0] : $piezaDespues;
      
      $eraCambioSolicitado = (($piezaRow['estatus_revision'] ?? '') === 'cambios_solicitados');
      $accionAuditoria = $eraCambioSolicitado ? 'REENVIAR_REVISION' : 'EDICION_ENVIADA_REVISION';
      $descAuditoria = $eraCambioSolicitado 
        ? 'Corrección y reenvío a revisión de pieza de acervo arqueológico' 
        : 'Edición de pieza de acervo arqueológico enviada a revisión y autorización';
      registrar_auditoria($accionAuditoria, 'acervo_arqueologico', $id, $descAuditoria, 3, null, $datosAntesJson, $datosDespuesJson);

      $msgExito = $eraCambioSolicitado
        ? 'Registro corregido y reenviado a revisión del administrador exitosamente.'
        : 'Los cambios fueron guardados y enviados a revisión. La pieza se reflejará en el catálogo oficial una vez que sea autorizada por un administrador.';
      echo json_encode(['status' => 200, 'msg' => $msgExito]);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al actualizar la pieza']);
    }
    exit;
  }

  // Editar pieza de acervo numismático (AJAX)
  public function acervo_numismatica_editar()
  {
    $id = isset($_POST['id_acervo_numismatica']) ? (int)$_POST['id_acervo_numismatica'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoNumismaticaModel.php';
    $piezaActual = AcervoNumismaticaModel::getById($id);
    if (!$piezaActual || !isset($piezaActual[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $piezaActual[0];
    $userId = get_user('id');
    $puedeEditar = user_can_edit_acervo('numismatica');
    $esCreadorEnRevision = ($userId && isset($piezaRow['id_usuario_creador']) && (int)$piezaRow['id_usuario_creador'] === (int)$userId && in_array($piezaRow['estatus_revision'] ?? '', ['cambios_solicitados', 'pendiente']));

    if (!$puedeEditar && !$esCreadorEnRevision) {
      echo json_encode(['status' => 403, 'msg' => 'No tienes permisos para editar esta pieza.']);
      exit;
    }

    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para editar piezas de otro recinto cultural.']);
      exit;
    }

    $fotoActual = $piezaRow['fotografia'] ?? '';

    $data = $_POST;
    unset($data['id_acervo_numismatica']);
    unset($data['id']);
    unset($data['csrf']);
    unset($data['fotografia_actual']);

    // Resolver Ubicación Física (si eligió 'Otro') y Ubicación Topográfica
    $ubicacionFisica = trim($data['ubicacion_fisica'] ?? '');
    if ($ubicacionFisica === 'Otro' && !empty($data['ubicacion_fisica_otro'])) {
      $ubicacionFisica = trim($data['ubicacion_fisica_otro']);
    }
    $data['ubicacion_fisica'] = $ubicacionFisica;
    unset($data['ubicacion_fisica_otro']);

    // Dimensiones en numismática (Bidimensional vs Tridimensional)
    $tipoDimNum = $data['editar_tipo_dimension_num'] ?? ($data['tipo_dimension_num'] ?? ($data['editar_tipo_dimension'] ?? ''));
    if ($tipoDimNum === 'bidimensional') {
      $data['medidas'] = '';
      $data['dimensiones'] = trim($data['cm'] ?? '');
    } elseif ($tipoDimNum === 'tridimensional') {
      $data['cm'] = '';
      $data['dimensiones'] = trim($data['medidas'] ?? '');
    } elseif (!empty($data['cm']) && empty($data['medidas'])) {
      $data['dimensiones'] = trim($data['cm']);
    } elseif (!empty($data['medidas']) && empty($data['cm'])) {
      $data['dimensiones'] = trim($data['medidas']);
    } elseif (!empty($data['dimensiones'])) {
      if (empty($data['cm']) && empty($data['medidas'])) {
        $data['medidas'] = $data['dimensiones'];
      }
    }
    unset($data['editar_tipo_dimension_num']);
    unset($data['tipo_dimension_num']);
    unset($data['editar_tipo_dimension']);

    if (isset($_FILES['fotografia']) && $_FILES['fotografia']['error'] === UPLOAD_ERR_OK) {
      try {
        $newName = procesar_fotografia_segura($_FILES['fotografia']);
        $data['fotografia'] = $newName;
      } catch (Throwable $e) {
        echo json_encode(['status' => 400, 'msg' => 'Error en la fotografía: ' . $e->getMessage()]);
        exit;
      }
    } elseif (!empty($_POST['fotografia_actual'])) {
      $data['fotografia'] = $_POST['fotografia_actual'];
    } elseif (!empty($fotoActual)) {
      $data['fotografia'] = $fotoActual;
    }

    $this->procesarDocumentoRespaldoEdicion($data, $piezaRow);

    $faltantes = $this->validarCamposMarcadosModificados($piezaRow, $data, $_FILES);
    if (!empty($faltantes)) {
      echo json_encode([
        'status' => 400,
        'msg'    => 'Debe corregir todos los campos señalados por el revisor antes de reenviar la pieza. Faltan por modificar: ' . implode(', ', $faltantes) . '.'
      ]);
      exit;
    }

    require_once APP . 'models/restauracionModel.php';
    if (RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '')) {
      $prestamoActivo = RestauracionModel::getPrestamoActivoPieza('numismatica', $id);
      if ($prestamoActivo) {
        echo json_encode([
          'status' => 409,
          'msg'    => 'No es posible cambiar esta pieza a "En Restauración" porque tiene un préstamo activo vigente (Folio: ' . $prestamoActivo['folio'] . (!empty($prestamoActivo['lugar_destino']) ? ' en ' . $prestamoActivo['lugar_destino'] : '') . '). Debe registrarse la devolución del préstamo primero.'
        ]);
        exit;
      }
    }

    // Si la pieza ya estaba aprobada o tiene respaldo previo, resguardar el estado original anterior
    if (!empty($piezaRow['datos_anteriores_edicion'])) {
      $data['datos_anteriores_edicion'] = $piezaRow['datos_anteriores_edicion'];
    } elseif (($piezaRow['estatus_revision'] ?? '') === 'aprobado' || (int)($piezaRow['status'] ?? 0) === 1) {
      $data['datos_anteriores_edicion'] = json_encode($piezaRow, JSON_UNESCAPED_UNICODE);
    }

    // Toda edición requiere revisión y autorización de un administrador para verse reflejada en el catálogo oficial
    $data['estatus_revision'] = 'pendiente';
    $data['status'] = 0;
    $data['observacion_revision'] = $this->resolverObservacionEdicionRestauracion('numismatica', $id, $piezaRow, $data);
    $data['campos_cambios_solicitados'] = null;
    $data['fecha_revision'] = null;
    $data['id_usuario_revisor'] = null;
    if ($userId) {
      $data['id_usuario_creador'] = $userId;
    }

    $ok = AcervoNumismaticaModel::updatePieza($id, $data);
    if ($ok) {
      $piezaDespues = AcervoNumismaticaModel::getById($id);
      $datosAntesJson = $piezaRow;
      $datosDespuesJson = ($piezaDespues && isset($piezaDespues[0])) ? $piezaDespues[0] : $piezaDespues;
      
      $eraCambioSolicitado = (($piezaRow['estatus_revision'] ?? '') === 'cambios_solicitados');
      $accionAuditoria = $eraCambioSolicitado ? 'REENVIAR_REVISION' : 'EDICION_ENVIADA_REVISION';
      $descAuditoria = $eraCambioSolicitado 
        ? 'Corrección y reenvío a revisión de pieza numismática' 
        : 'Edición de pieza numismática enviada a revisión y autorización';
      registrar_auditoria($accionAuditoria, 'acervo_numismatica', $id, $descAuditoria, 4, null, $datosAntesJson, $datosDespuesJson);

      $msgExito = $eraCambioSolicitado
        ? 'Registro corregido y reenviado a revisión del administrador exitosamente.'
        : 'Los cambios fueron guardados y enviados a revisión. La pieza se reflejará en el catálogo oficial una vez que sea autorizada por un administrador.';
      echo json_encode(['status' => 200, 'msg' => $msgExito]);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al actualizar la pieza']);
    }
    exit;
  }

  // Eliminar pieza de acervo general (AJAX)
  public function acervo_general_eliminar()
  {
    $this->check_user_permission('eliminar_acervo_general');
    if (isset($_POST['csrf']) && !check_csrf($_POST['csrf'])) {
      echo json_encode(['status' => 403, 'msg' => 'Token CSRF inválido o expirado.']);
      exit;
    }
    $id = isset($_POST['id_acervo_general']) ? (int)$_POST['id_acervo_general'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoGeneralModel.php';
    $pieza = AcervoGeneralModel::getById($id);
    if (empty($pieza) || !isset($pieza[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $pieza[0];
    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para eliminar piezas de otro recinto cultural.']);
      exit;
    }

    $ok = AcervoGeneralModel::deletePieza($id);
    if ($ok) {
      registrar_auditoria('DELETE', 'acervo_general', $id, 'Eliminación de pieza de acervo general', 5, null, $piezaRow, ['status' => 0]);
      echo json_encode(['status' => 200, 'msg' => 'Pieza eliminada correctamente']);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al eliminar la pieza']);
    }
    exit;
  }

  // Eliminar pieza de acervo arqueológico (AJAX)
  public function acervo_arq_eliminar()
  {
    $this->check_user_permission('eliminar_acervo_arqueologico');
    if (isset($_POST['csrf']) && !check_csrf($_POST['csrf'])) {
      echo json_encode(['status' => 403, 'msg' => 'Token CSRF inválido o expirado.']);
      exit;
    }
    $id = isset($_POST['id_acervo_arq']) ? (int)$_POST['id_acervo_arq'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoArqueologicoModel.php';
    $pieza = AcervoArqueologicoModel::getById($id);
    if (empty($pieza) || !isset($pieza[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $pieza[0];
    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para eliminar piezas de otro recinto cultural.']);
      exit;
    }

    $ok = AcervoArqueologicoModel::deletePieza($id);
    if ($ok) {
      registrar_auditoria('DELETE', 'acervo_arqueologico', $id, 'Eliminación de pieza de acervo arqueológico', 3, null, $piezaRow, ['status' => 0]);
      echo json_encode(['status' => 200, 'msg' => 'Pieza eliminada correctamente']);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al eliminar la pieza']);
    }
    exit;
  }

  // Eliminar pieza de acervo numismático (AJAX)
  public function acervo_numismatica_eliminar()
  {
    $this->check_user_permission('eliminar_acervo_numismatica');
    if (isset($_POST['csrf']) && !check_csrf($_POST['csrf'])) {
      echo json_encode(['status' => 403, 'msg' => 'Token CSRF inválido o expirado.']);
      exit;
    }
    $id = isset($_POST['id_acervo_numismatica']) ? (int)$_POST['id_acervo_numismatica'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoNumismaticaModel.php';
    $pieza = AcervoNumismaticaModel::getById($id);
    if (empty($pieza) || !isset($pieza[0])) {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }
    $piezaRow = $pieza[0];
    if (!$this->check_museo_tenancy($piezaRow)) {
      echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: No tienes autorización para eliminar piezas de otro recinto cultural.']);
      exit;
    }

    $ok = AcervoNumismaticaModel::deletePieza($id);
    if ($ok) {
      registrar_auditoria('DELETE', 'acervo_numismatica', $id, 'Eliminación de pieza numismática', 4, null, $piezaRow, ['status' => 0]);
      echo json_encode(['status' => 200, 'msg' => 'Pieza eliminada correctamente']);
    } else {
      echo json_encode(['status' => 500, 'msg' => 'Error al eliminar la pieza']);
    }
    exit;
  }

  // Obtener todos los datos de una pieza de acervo general (AJAX)
  public function acervo_general_get_by_id()
  {
    $id = isset($_POST['id_acervo_general']) ? (int)$_POST['id_acervo_general'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoGeneralModel.php';
    $pieza = AcervoGeneralModel::getById($id);
    if ($pieza && isset($pieza[0])) {
      $pieza[0]['fotografia_url'] = !empty($pieza[0]['fotografia']) ? 'assets/uploads/' . $pieza[0]['fotografia'] : '';
      echo json_encode(['status' => 200, 'data' => $pieza[0]]);
    } else {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
    }
    exit;
  }

  // Obtener todos los datos de una pieza de acervo arqueológico (AJAX)
  public function acervo_arq_get_by_id()
  {
    $id = isset($_POST['id_acervo_arq']) ? (int)$_POST['id_acervo_arq'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoArqueologicoModel.php';
    $pieza = AcervoArqueologicoModel::getById($id);
    if ($pieza && isset($pieza[0])) {
      $pieza[0]['fotografia_url'] = !empty($pieza[0]['fotografia']) ? 'assets/uploads/' . $pieza[0]['fotografia'] : '';
      echo json_encode(['status' => 200, 'data' => $pieza[0]]);
    } else {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
    }
    exit;
  }

  // Obtener todos los datos de una pieza de acervo numismática (AJAX)
  public function acervo_numismatica_get_by_id()
  {
    $id = isset($_POST['id_acervo_numismatica']) ? (int)$_POST['id_acervo_numismatica'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
    if ($id <= 0) {
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    require_once APP . 'models/acervoNumismaticaModel.php';
    $pieza = AcervoNumismaticaModel::getById($id);
    if ($pieza && isset($pieza[0])) {
      $pieza[0]['fotografia_url'] = !empty($pieza[0]['fotografia']) ? 'assets/uploads/' . $pieza[0]['fotografia'] : '';
      echo json_encode(['status' => 200, 'data' => $pieza[0]]);
    } else {
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
    }
    exit;
  }

    // Obtener lista dinámica de años y épocas registrados en todas las colecciones
  public function get_todos_anios()
  {
    try {
      $db = Db::connect();
      
      // Consultar de acervo_general (columna 'anio')
      $aniosGeneral = $db->query("SELECT DISTINCT anio FROM acervo_general WHERE anio IS NOT NULL AND anio != ''")->fetchAll(PDO::FETCH_COLUMN);
      
      // Consultar de acervo_arqueologico (columna 'epoca')
      $aniosArq = $db->query("SELECT DISTINCT epoca FROM acervo_arqueologico WHERE epoca IS NOT NULL AND epoca != ''")->fetchAll(PDO::FETCH_COLUMN);
      
      // Consultar de acervo_numismatica (columna 'fecha_epoca')
      $aniosNum = $db->query("SELECT DISTINCT fecha_epoca FROM acervo_numismatica WHERE fecha_epoca IS NOT NULL AND fecha_epoca != ''")->fetchAll(PDO::FETCH_COLUMN);
      
      $todos = array_merge($aniosGeneral, $aniosArq, $aniosNum);
      
      $todosClean = [];
      foreach ($todos as $val) {
        $val = trim($val);
        if ($val !== '' && stripos($val, 'sin ') === false && stripos($val, 'no ') === false && stripos($val, 's/a') === false && stripos($val, 's/f') === false && stripos($val, 'sin dato') === false) {
          $todosClean[] = $val;
        }
      }
      
      $todosClean = array_unique($todosClean);
      
      // Ordenar: numéricos primero (cronológicamente), luego textos (ej: épocas)
      usort($todosClean, function($a, $b) {
        $aIsNum = is_numeric($a);
        $bIsNum = is_numeric($b);
        if ($aIsNum && $bIsNum) {
          return (int)$a - (int)$b;
        }
        if ($aIsNum) return -1;
        if ($bIsNum) return 1;
        return strcasecmp($a, $b);
      });
      
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => array_values($todosClean)
      ]);
     } catch (Exception $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => $e->getMessage()
      ]);
    }
  }

  public function ficha_tecnica()
  {
    // Liberar bloqueo de sesión cuanto antes para no detener otras peticiones del usuario
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }

    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $tipo = isset($_GET['tipo_acervo']) ? trim($_GET['tipo_acervo']) : '';

    if ($id <= 0 || empty($tipo)) {
      die('ID o tipo de acervo inválidos.');
    }

    $pieza = null;
    $tipoLabel = '';

    if ($tipo === 'arqueologico') {
      require_once APP . 'models/acervoArqueologicoModel.php';
      $rows = AcervoArqueologicoModel::getById($id);
      if (!empty($rows)) {
        $pieza = $rows[0];
        $tipoLabel = 'Acervo Arqueológico';
      }
    } elseif ($tipo === 'numismatica') {
      require_once APP . 'models/acervoNumismaticaModel.php';
      $rows = AcervoNumismaticaModel::getById($id);
      if (!empty($rows)) {
        $pieza = $rows[0];
        $tipoLabel = 'Acervo Numismático';
      }
    } else {
      require_once APP . 'models/acervoGeneralModel.php';
      $rows = AcervoGeneralModel::getById($id);
      if (!empty($rows)) {
        $pieza = $rows[0];
        $tipoLabel = 'Acervo General';
      }
    }

    if (!$pieza) {
      die('No se encontró el registro especificado.');
    }

    $descargar = isset($_GET['download']) && (string)$_GET['download'] === '1';
    $safeTipo = preg_replace('/[^a-z0-9_-]/i', '', $tipo) ?: 'general';
    $pdfFilename = 'ficha_tecnica_' . $safeTipo . '_' . $id . '.pdf';

    // Verificar caché en disco invalidado automáticamente ante cualquier cambio en la pieza o foto
    $fotoRuta = (!empty($pieza['fotografia']) && is_file(UPLOADS . $pieza['fotografia']))
      ? UPLOADS . $pieza['fotografia']
      : '';
    $fotoMeta = $fotoRuta !== ''
      ? ((@filemtime($fotoRuta) ?: 0) . ':' . (@filesize($fotoRuta) ?: 0))
      : 'sin_foto';
    $logoPath = IMAGES_PATH . 'cultura_turismo.png';
    $logoMeta = is_file($logoPath) ? ((@filemtime($logoPath) ?: 0) . ':' . (@filesize($logoPath) ?: 0)) : 'sin_logo';

    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/sipac_pdf_cache/fichas';
    $cacheKey = md5('ficha_v3|' . $safeTipo . '|' . $id . '|' . date('Y-m-d') . '|' . $fotoMeta . '|' . $logoMeta . '|' . json_encode($pieza));
    $cachePath = $cacheDir . '/' . $cacheKey . '.pdf';

    $pdfBytes = null;
    if (is_file($cachePath) && is_readable($cachePath)) {
      $cachedPdf = @file_get_contents($cachePath);
      if ($cachedPdf !== false && $cachedPdf !== '') {
        $pdfBytes = $cachedPdf;
      }
    }

    if ($pdfBytes === null) {
      // Procesar la imagen optimizada en JPEG base64 para renderizado rápido en Dompdf
      $imgHtml = '<div class="no-img">Sin imagen</div>';
      if ($fotoRuta !== '') {
        $imgSrc = $this->optimizarImagenParaPdf($fotoRuta, 720, 720, 82, [250, 250, 250]);
        if ($imgSrc !== '') {
          $imgHtml = '<img src="' . $imgSrc . '" alt="Imagen de la pieza" class="img-pieza" />';
        }
      }

    $titulo = "Ficha Técnica - " . ($pieza['nombre_titulo_pieza'] ?? $pieza['denominacion'] ?? 'Pieza sin título');

    // Mapeo de propiedades a mostrar según el tipo de acervo
    $propiedades = [];
    $descripciones = [];

    if ($tipo === 'arqueologico') {
      $propiedades = [
        'Código Interno' => $pieza['codigo_interno'] ?? '-',
        'Tipo de Control' => ((int)($pieza['es_sicopa'] ?? 0) === 1) ? 'SICOPA' : 'Control Interno',
        'No. Inventario SCYT' => $pieza['no_inventario_scyt'] ?? '-',
        'No. Registro INAH' => $pieza['no_registro_inah'] ?? '-',
        'Pieza por Lote' => $pieza['numero_pieza_por_lote'] ?? '-',
        'Otros Registros' => $pieza['otros'] ?? '-',
        'Época' => $pieza['epoca'] ?? '-',
        'Procedencia' => $pieza['procedencia'] ?? '-',
        'Forma de Obtención' => $pieza['obtencion'] ?? '-',
        'Técnica de Manufactura' => $pieza['tecnica_manufactura'] ?? '-',
        'Técnica Decorativa' => $pieza['tecnica_decorativa'] ?? '-',
        'Material' => $pieza['material'] ?? '-',
        'Forma' => $pieza['forma'] ?? '-',
        'Medidas (cm)' => $pieza['medidas'] ?? '-',
        'Ubicación Física' => $pieza['ubicacion_fisica'] ?? '-',
        'Ubicación Topográfica' => $pieza['ubicacion_topografica'] ?? '-',
        'Estado de Conservación' => $pieza['estado_conservacion'] ?? '-',
      ];
      $descripciones = [
        'Descripción' => $pieza['descripcion'] ?? '-',
        'Representación' => $pieza['representacion'] ?? '-',
        'Observaciones' => $pieza['observaciones'] ?? '-',
      ];
    } elseif ($tipo === 'numismatica') {
      $propiedades = [
        'Código Interno' => $pieza['codigo_interno'] ?? '-',
        'Tipo de Control' => ((int)($pieza['es_sicopa'] ?? 0) === 1) ? 'SICOPA' : 'Control Interno',
        'Número de Inventario' => $pieza['no_inventario'] ?? '-',
        'Tipo de Acervo Numismático' => $pieza['tipo_obra'] ?? '-',
        'Denominación' => $pieza['denominacion'] ?? '-',
        'Ensayador' => $pieza['ensayador'] ?? '-',
        'Época' => $pieza['fecha_epoca'] ?? '-',
        'Técnica de Manufactura' => $pieza['tecnica'] ?? '-',
        'Material' => $pieza['material'] ?? '-',
        'Dimensiones' => $pieza['dimensiones'] ?? ($pieza['medidas'] ?? ($pieza['cm'] ?? '-')),
        'Ubicación Física' => $pieza['ubicacion_fisica'] ?? '-',
        'Ubicación Topográfica' => $pieza['ubicacion_topografica'] ?? '-',
        'Estado de Conservación' => $pieza['estado_conservacion'] ?? '-',
      ];
      $descripciones = [
        'Descripción Anverso (Cara A)' => $pieza['descripcion_cara_a'] ?? '-',
        'Descripción Reverso (Cara B)' => $pieza['descripcion_cara_b'] ?? '-',
        'Observaciones' => $pieza['observaciones'] ?? '-',
      ];
    } else {
      // General
      $propiedades = [
        'Código Interno' => $pieza['codigo_interno'] ?? '-',
        'Tipo de Control' => ((int)($pieza['es_sicopa'] ?? 0) === 1) ? 'SICOPA' : 'Control Interno',
        'No. Inventario' => $pieza['no_inventario'] ?? '-',
        'Tipo de Obra' => $pieza['tipo'] ?? '-',
        'Lote' => $pieza['lote'] ?? '-',
        'Autor' => $pieza['autor'] ?? '-',
        'Año' => $pieza['anio'] ?? '-',
        'Época' => $pieza['epoca'] ?? '-',
        'Origen' => $pieza['origen'] ?? '-',
        'Técnica' => $pieza['tecnica'] ?? '-',
        'Material' => $pieza['material'] ?? '-',
        'Peso' => $pieza['peso'] ?? '-',
        'Centímetros (Bidimensional)' => $pieza['cm'] ?? '-',
        'Medidas (Tridimensional)' => $pieza['medidas'] ?? '-',
        'Ubicación Física' => $pieza['ubicacion_fisica'] ?? '-',
        'Ubicación Topográfica' => $pieza['ubicacion_topografica'] ?? '-',
        'Estado de Conservación' => $pieza['estado_conservacion'] ?? '-',
      ];
      $descripciones = [
        'Descripción' => $pieza['descripcion'] ?? '-',
        'Observaciones' => $pieza['observaciones'] ?? '-',
      ];
    }

    $logoBase64 = $this->get_logo_base64();

    $html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8">
      <title>' . $titulo . '</title>
      <style>
        @page { margin: 20px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #222; line-height: 1.4; margin: 0; padding: 0; }
        .container { border: 2px solid #6b1d2f; padding: 15px; position: relative; background-color: #ffffff; }
        
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; border-bottom: 2px solid #6b1d2f; padding-bottom: 8px; }
        .header-logo { width: 220px; vertical-align: middle; }
        .header-logo img { max-height: 52px; max-width: 210px; }
        .header-text { text-align: right; vertical-align: middle; }
        .header-text h1 { margin: 0; font-size: 14px; text-transform: uppercase; color: #6b1d2f; font-weight: bold; letter-spacing: 0.5px; }
        .header-text h2 { margin: 2px 0 0 0; font-size: 10px; font-weight: bold; color: #b38e2e; text-transform: uppercase; }
        .header-text .doc-type { margin-top: 3px; font-size: 11px; font-weight: bold; color: #111; text-transform: uppercase; }
        
        .main-grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .img-col { width: 42%; text-align: center; vertical-align: middle; border: 1px solid #dcdcdc; padding: 8px; background-color: #fafafa; }
        .img-pieza { max-width: 100%; max-height: 240px; object-fit: contain; }
        .no-img { font-size: 12px; color: #999; font-style: italic; padding: 50px 0; }
        
        .data-col { width: 58%; vertical-align: top; padding-left: 12px; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table td { padding: 4px 6px; border-bottom: 1px solid #eee; font-size: 9.5px; }
        .label { font-weight: bold; color: #6b1d2f; width: 45%; }
        .value { color: #333; width: 55%; }
        
        .section-title { font-size: 10px; font-weight: bold; background-color: #6b1d2f; color: #ffffff; padding: 5px 8px; border-left: 4px solid #b38e2e; margin-top: 12px; margin-bottom: 8px; text-transform: uppercase; }
        
        .text-block { margin-bottom: 8px; padding: 6px 10px; background-color: #fdf8f9; border: 1px solid #f2cfd5; border-left: 3px solid #6b1d2f; }
        .text-title { font-weight: bold; margin-bottom: 3px; color: #6b1d2f; font-size: 9.5px; text-transform: uppercase; }
        .text-content { text-align: justify; color: #333; font-size: 9px; line-height: 1.35; }
        
        .footer { text-align: center; font-size: 7.5px; color: #666; border-top: 1px solid #dcdcdc; padding-top: 6px; margin-top: 20px; }
      </style>
    </head>
    <body>
      <div class="container">
        <table class="header-table">
          <tr>
            <td class="header-logo">';
    if ($logoBase64) {
      $html .= '<img src="' . $logoBase64 . '" alt="Secretaría de Cultura y Turismo" />';
    }
    $html .= '
            </td>
            <td class="header-text">
              <h1>Secretaría de Cultura y Turismo</h1>
              <h2>Sistema de Inventario Para el Acervo Cultural</h2>
              <div class="doc-type">Ficha Técnica Oficial — ' . htmlspecialchars($tipoLabel) . '</div>
            </td>
          </tr>
        </table>
        
        <table class="main-grid">
          <tr>
            <td class="img-col">' . $imgHtml . '</td>
            <td class="data-col">
              <table class="data-table">';
              
    foreach ($propiedades as $lbl => $val) {
      $html .= '
                <tr>
                  <td class="label">' . htmlspecialchars($lbl) . '</td>
                  <td class="value">' . htmlspecialchars($val) . '</td>
                </tr>';
    }

    $html .= '
              </table>
            </td>
          </tr>
        </table>
        
        <div class="section-title">Detalles y Descripciones Oficiales</div>';
        
    foreach ($descripciones as $title => $content) {
      if (!empty($content) && $content !== '-') {
        $html .= '
        <div class="text-block">
          <div class="text-title">' . htmlspecialchars($title) . '</div>
          <div class="text-content">' . nl2br(htmlspecialchars($content)) . '</div>
        </div>';
      }
    }

    $html .= '
        <div class="footer">
          Secretaría de Cultura y Turismo — Gobierno del Estado | Ficha Oficial de Registro de Acervo | Generado el ' . date('d/m/Y H:i') . '
        </div>
      </div>
    </body>
    </html>';

    require_once APP . 'classes/BeePdf.php';
    $pdf = new BeePdf();
    $pdf->setOrientation('portrait');
    $pdf->setRemoteEnabled(false);
    $pdfBytes = $pdf->renderOutput($html);

    // Guardar en caché en disco para aperturas/descargas instantáneas posteriores
    if (!is_dir($cacheDir)) {
      @mkdir($cacheDir, 0775, true);
    }
    if (is_dir($cacheDir) && is_writable($cacheDir)) {
      @file_put_contents($cachePath, $pdfBytes, LOCK_EX);

      // Limpieza ocasional de archivos en caché con más de 7 días de antigüedad
      if (mt_rand(1, 100) === 1) {
        $limite = time() - (7 * 86400);
        foreach ((array)@glob($cacheDir . '/*.pdf') as $archivoViejo) {
          if (@filemtime($archivoViejo) < $limite) {
            @unlink($archivoViejo);
          }
        }
      }
    }
    } // fin if ($pdfBytes === null)

    // Enviar PDF directamente con cabeceras limpias y Content-Length
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    $disposition = $descargar ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="' . $pdfFilename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=60');
    echo $pdfBytes;
    exit;
  }

  // ==========================================================
  // MÓDULO DE REVISIÓN Y SEMÁFORO DE ACERVO
  // ==========================================================

  private function resolverTablaAcervo($tipo)
  {
    switch ($tipo) {
      case 'arqueologico':
        return [
          'tabla' => 'acervo_arqueologico',
          'pk' => 'id_acervo_arq',
          'modulo' => 3,
          'nombre' => 'Acervo Arqueológico',
          'model' => 'AcervoArqueologicoModel'
        ];
      case 'numismatica':
        return [
          'tabla' => 'acervo_numismatica',
          'pk' => 'id_acervo_numismatica',
          'modulo' => 4,
          'nombre' => 'Acervo Numismático',
          'model' => 'AcervoNumismaticaModel'
        ];
      case 'general':
      default:
        return [
          'tabla' => 'acervo_general',
          'pk' => 'id_acervo_general',
          'modulo' => 5,
          'nombre' => 'Acervo General',
          'model' => 'AcervoGeneralModel'
        ];
    }
  }

  public function revision()
  {
    if (!user_can_access_revision()) {
      Flasher::error('Acceso denegado. Solo administradores o personal con permisos de revisión pueden gestionar la revisión.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $this->setTitle('Revisión y Autorización de Acervo');
    $this->addToData('slug', 'revision');
    $this->setView('revision/revision');
    $this->render();
  }

  public function get_revision_data()
  {
    if (!user_can_access_revision()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado']);
      exit;
    }

    $tipo = isset($_REQUEST['tipo']) ? trim($_REQUEST['tipo']) : 'todos';
    $semaforo = isset($_REQUEST['semaforo']) ? trim($_REQUEST['semaforo']) : 'todos';
    $search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
    $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
    $perPage = isset($_REQUEST['per_page']) ? max(5, (int)$_REQUEST['per_page']) : 10;
    $offset = ($page - 1) * $perPage;

    $db = Db::connect();
    $isSuperAdmin = is_super_admin();
    $currentUserId = (int)get_user('id');
    $idMuseo = (int)get_user('id_museo');
    $nombreMuseo = get_user_museum_name() ?: '';

    // Condición de tenencia / ámbito para Administradores de museo
    $tenancyWhere = '';
    $tenancyParams = [];
    if (!$isSuperAdmin) {
      $tenancyWhere = "(t.id_usuario_creador = :uid1 OR uc.created_by = :uid2" 
        . ($idMuseo > 0 ? " OR (uc.id_museo IS NOT NULL AND uc.id_museo = :umuseo)" : "") 
        . (!empty($nombreMuseo) ? " OR (t.ubicacion_fisica IS NOT NULL AND t.ubicacion_fisica != '' AND t.ubicacion_fisica LIKE :umuseoname)" : "") 
        . ")";
      $tenancyParams['uid1'] = $currentUserId;
      $tenancyParams['uid2'] = $currentUserId;
      if ($idMuseo > 0) $tenancyParams['umuseo'] = $idMuseo;
      if (!empty($nombreMuseo)) $tenancyParams['umuseoname'] = '%' . $nombreMuseo . '%';
    }

    // Cálculo optimizado de KPIs
    $kpis = [
      'pendientes' => 0,
      'cambios' => 0,
      'rechazados' => 0,
      'aprobados' => 0,
      'total' => 0
    ];

    try {
      if ($isSuperAdmin) {
        $tablasKpi = [];
        if ($tipo === 'todos' || $tipo === 'general') $tablasKpi[] = 'acervo_general';
        if ($tipo === 'todos' || $tipo === 'arqueologico') $tablasKpi[] = 'acervo_arqueologico';
        if ($tipo === 'todos' || $tipo === 'numismatica') $tablasKpi[] = 'acervo_numismatica';

        foreach ($tablasKpi as $tbl) {
          $stmtK = $db->query("SELECT estatus_revision, COUNT(*) as c FROM {$tbl} WHERE estatus_revision != 'aprobado' GROUP BY estatus_revision");
          while ($r = $stmtK->fetch(PDO::FETCH_ASSOC)) {
            if ($r['estatus_revision'] === 'pendiente') $kpis['pendientes'] += (int)$r['c'];
            if ($r['estatus_revision'] === 'cambios_solicitados') $kpis['cambios'] += (int)$r['c'];
            if ($r['estatus_revision'] === 'rechazado') $kpis['rechazados'] += (int)$r['c'];
          }
          $stmtA = $db->query("SELECT COUNT(*) FROM {$tbl} WHERE estatus_revision = 'aprobado'");
          $kpis['aprobados'] += (int)$stmtA->fetchColumn();
        }
        $kpis['total'] = $kpis['pendientes'] + $kpis['cambios'] + $kpis['rechazados'] + $kpis['aprobados'];
      } else {
        $kpiSub = [];
        if ($tipo === 'todos' || $tipo === 'general') {
          $kpiSub[] = "SELECT estatus_revision, id_usuario_creador, ubicacion_fisica FROM acervo_general";
        }
        if ($tipo === 'todos' || $tipo === 'arqueologico') {
          $kpiSub[] = "SELECT estatus_revision, id_usuario_creador, ubicacion_fisica FROM acervo_arqueologico";
        }
        if ($tipo === 'todos' || $tipo === 'numismatica') {
          $kpiSub[] = "SELECT estatus_revision, id_usuario_creador, ubicacion_fisica FROM acervo_numismatica";
        }
        $kpiSubUnion = implode(' UNION ALL ', $kpiSub);
        $kpiSql = "
          SELECT 
            SUM(CASE WHEN t.estatus_revision = 'pendiente' THEN 1 ELSE 0 END) AS pendientes,
            SUM(CASE WHEN t.estatus_revision = 'cambios_solicitados' THEN 1 ELSE 0 END) AS cambios,
            SUM(CASE WHEN t.estatus_revision = 'rechazado' THEN 1 ELSE 0 END) AS rechazados,
            SUM(CASE WHEN t.estatus_revision = 'aprobado' THEN 1 ELSE 0 END) AS aprobados,
            COUNT(*) AS total
          FROM ({$kpiSubUnion}) AS t
          LEFT JOIN bee_users uc ON t.id_usuario_creador = uc.id
          WHERE {$tenancyWhere}
        ";
        $stmtKpi = $db->prepare($kpiSql);
        foreach ($tenancyParams as $k => $v) {
          $stmtKpi->bindValue(':' . $k, $v);
        }
        $stmtKpi->execute();
        $kpiRow = $stmtKpi->fetch(PDO::FETCH_ASSOC);
        if ($kpiRow) {
          $kpis = [
            'pendientes' => (int)($kpiRow['pendientes'] ?? 0),
            'cambios' => (int)($kpiRow['cambios'] ?? 0),
            'rechazados' => (int)($kpiRow['rechazados'] ?? 0),
            'aprobados' => (int)($kpiRow['aprobados'] ?? 0),
            'total' => (int)($kpiRow['total'] ?? 0)
          ];
        }
      }

      // Armar subconsultas para listado con WHERE pushdown para velocidad extrema
      $subWhereSql = '';
      if ($semaforo !== 'todos' && in_array($semaforo, ['pendiente', 'cambios_solicitados', 'rechazado', 'aprobado'])) {
        $subWhereSql = " WHERE estatus_revision = " . $db->quote($semaforo);
      } elseif ($search === '') {
        // En vista "todos" sin búsqueda, priorizar piezas en flujo de revisión (no aprobado)
        $subWhereSql = " WHERE estatus_revision != 'aprobado'";
      }

      $listSubqueries = [];
      if ($tipo === 'todos' || $tipo === 'general') {
        $listSubqueries[] = "SELECT 'general' AS tipo, id_acervo_general AS id, codigo_interno, es_sicopa, nombre_titulo_pieza AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor, ubicacion_fisica FROM acervo_general" . $subWhereSql;
      }
      if ($tipo === 'todos' || $tipo === 'arqueologico') {
        $listSubqueries[] = "SELECT 'arqueologico' AS tipo, id_acervo_arq AS id, codigo_interno, es_sicopa, nombre_titulo_pieza AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor, ubicacion_fisica FROM acervo_arqueologico" . $subWhereSql;
      }
      if ($tipo === 'todos' || $tipo === 'numismatica') {
        $listSubqueries[] = "SELECT 'numismatica' AS tipo, id_acervo_numismatica AS id, codigo_interno, es_sicopa, denominacion AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor, ubicacion_fisica FROM acervo_numismatica" . $subWhereSql;
      }

      $subQuery = implode(' UNION ALL ', $listSubqueries);

      $whereParts = [];
      $params = [];

      // Filtro de semáforo a nivel exterior si fue 'todos'
      if ($semaforo !== 'todos' && in_array($semaforo, ['pendiente', 'cambios_solicitados', 'rechazado', 'aprobado'])) {
        $whereParts[] = "t.estatus_revision = :semaforo";
        $params['semaforo'] = $semaforo;
      }

      // Filtro de búsqueda
      if ($search !== '') {
        $whereParts[] = "(t.codigo_interno LIKE :s1 OR t.titulo LIKE :s2 OR uc.username LIKE :s3 OR t.observacion_revision LIKE :s4)";
        $term = '%' . $search . '%';
        $params['s1'] = $term;
        $params['s2'] = $term;
        $params['s3'] = $term;
        $params['s4'] = $term;
      }

      // Filtro de tenencia para administrador
      if (!$isSuperAdmin) {
        $whereParts[] = $tenancyWhere;
        $params = array_merge($params, $tenancyParams);
      }

      $whereSql = !empty($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';

      $countSql = "SELECT COUNT(*) FROM ({$subQuery}) AS t LEFT JOIN bee_users uc ON t.id_usuario_creador = uc.id {$whereSql}";
      $stmtCount = $db->prepare($countSql);
      foreach ($params as $k => $v) {
        $stmtCount->bindValue(':' . $k, $v);
      }
      $stmtCount->execute();
      $totalRecords = (int)$stmtCount->fetchColumn();

      $sql = "
        SELECT t.*, uc.username AS creador_username, ur.username AS revisor_username
        FROM ({$subQuery}) AS t
        LEFT JOIN bee_users uc ON t.id_usuario_creador = uc.id
        LEFT JOIN bee_users ur ON t.id_usuario_revisor = ur.id
        {$whereSql}
        ORDER BY 
          CASE t.estatus_revision 
            WHEN 'pendiente' THEN 1 
            WHEN 'cambios_solicitados' THEN 2 
            WHEN 'rechazado' THEN 3 
            ELSE 4 
          END, 
          COALESCE(t.updated_at, t.created_at) DESC, 
          t.id DESC
        LIMIT :offset, :limit
      ";
      $stmt = $db->prepare($sql);
      foreach ($params as $k => $v) {
        $stmt->bindValue(':' . $k, $v);
      }
      $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int)$perPage, PDO::PARAM_INT);
      $stmt->execute();
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

      require_once APP . 'models/restauracionModel.php';
      foreach ($rows as &$r) {
        $r['fotografia_url'] = !empty($r['fotografia']) ? 'assets/uploads/' . $r['fotografia'] : '';
        $r['documento_respaldo_url'] = !empty($r['documento_respaldo']) ? 'assets/uploads/' . ltrim($r['documento_respaldo'], '/') : '';
        $esRest = RestauracionModel::esEstadoEnRestauracion($r['estado_conservacion'] ?? '');
        $r['es_para_restauracion'] = $esRest;

        $datosOrigFila = !empty($r['datos_anteriores_edicion']) ? json_decode($r['datos_anteriores_edicion'], true) : null;
        $yaEnRest = $esRest && (
          (is_array($datosOrigFila) && RestauracionModel::esEstadoEnRestauracion($datosOrigFila['estado_conservacion'] ?? ''))
          || (RestauracionModel::getActivaPorPieza($r['tipo'], (int)$r['id']) !== null)
        );
        $r['ya_en_restauracion'] = $yaEnRest;

        $obsActual = trim((string)($r['observacion_revision'] ?? ''));
        $esObsGenericaSolicitud = ($obsActual === 'Solicitud de cambio de estado de conservación a "En Restauración".');

        if ($esRest && ($r['estatus_revision'] ?? '') === 'pendiente') {
          if ($yaEnRest) {
            if ($obsActual === '' || $esObsGenericaSolicitud) {
              $piezaCompleta = RestauracionModel::obtenerDetallePieza($r['tipo'], (int)$r['id']);
              if (is_array($datosOrigFila) && is_array($piezaCompleta)) {
                $cambiosFila = $this->calcularCambiosEdicion($datosOrigFila, $piezaCompleta);
                if (!empty($cambiosFila)) {
                  $r['observacion_revision'] = 'Pieza actualmente en restauración. Campos editados: ' . implode(', ', array_column($cambiosFila, 'etiqueta')) . '.';
                } else {
                  $r['observacion_revision'] = 'Pieza actualmente en restauración (edición enviada a revisión).';
                }
              } else {
                $r['observacion_revision'] = 'Pieza actualmente en restauración (edición enviada a revisión).';
              }
            }
          } elseif ($obsActual === '') {
            $r['observacion_revision'] = 'Solicitud de cambio de estado de conservación a "En Restauración".';
          }
        }
        unset($r['datos_anteriores_edicion']);

        $decodedCampos = !empty($r['campos_cambios_solicitados']) ? json_decode($r['campos_cambios_solicitados'], true) : [];
        $r['campos_cambios_lista'] = is_array($decodedCampos) ? $decodedCampos : [];
      }
      unset($r);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $rows,
        'kpis' => $kpis,
        'total' => $totalRecords,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => ceil($totalRecords / $perPage)
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al obtener datos de revisión: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function get_pieza_detalle_revision()
  {
    if (!user_can_access_revision()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado']);
      exit;
    }

    $tipo = $_REQUEST['tipo'] ?? 'general';
    $id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
    if ($id <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }

    $info = $this->resolverTablaAcervo($tipo);
    $db = Db::connect();
    $sql = "
      SELECT t.*, uc.username AS creador_username, uc.email AS creador_email, ur.username AS revisor_username
      FROM {$info['tabla']} t
      LEFT JOIN bee_users uc ON t.id_usuario_creador = uc.id
      LEFT JOIN bee_users ur ON t.id_usuario_revisor = ur.id
      WHERE t.{$info['pk']} = :id
      LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
      if (!$this->check_museo_tenancy($row)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 403, 'msg' => 'Acceso denegado: no cuenta con permisos para ver este registro o recinto.']);
        exit;
      }
      $row['fotografia_url'] = !empty($row['fotografia']) ? 'assets/uploads/' . $row['fotografia'] : '';
      $row['documento_respaldo_url'] = !empty($row['documento_respaldo']) ? 'assets/uploads/' . ltrim($row['documento_respaldo'], '/') : '';
      $row['es_sicopa'] = ((int)($row['es_sicopa'] ?? 0) === 1) ? 1 : 0;
      $row['tipo_control_label'] = ($row['es_sicopa'] === 1) ? 'SICOPA' : 'Control Interno';
      $row['tipo_acervo_label'] = $info['nombre'];
      $row['tipo_acervo'] = $tipo;

      // Calcular diferencias respecto a la versión previa aprobada (cuando es edición)
      $row['es_edicion'] = false;
      $row['cambios_realizados'] = [];
      $datosOrigDet = null;
      if (!empty($row['datos_anteriores_edicion'])) {
        $datosOrig = json_decode($row['datos_anteriores_edicion'], true);
        if (is_array($datosOrig) && !empty($datosOrig)) {
          $datosOrigDet = $datosOrig;
          $row['es_edicion'] = true;
          $row['cambios_realizados'] = $this->calcularCambiosEdicion($datosOrig, $row);
        }
      }

      // Información de solicitud de restauración pendiente si existe
      require_once APP . 'models/restauracionModel.php';
      $solRest = RestauracionModel::getPendientePorPieza($tipo, $id);
      if ($solRest) {
        $solRest['documento_pdf_url'] = !empty($solRest['documento_pdf']) ? 'assets/uploads/' . ltrim($solRest['documento_pdf'], '/') : '';
        $row['solicitud_restauracion_pendiente'] = $solRest;
      } else {
        $row['solicitud_restauracion_pendiente'] = null;
      }
      $esRestActual = RestauracionModel::esEstadoEnRestauracion($row['estado_conservacion'] ?? '');
      $yaEnRest = $esRestActual && ($solRest === null) && (
        (is_array($datosOrigDet) && RestauracionModel::esEstadoEnRestauracion($datosOrigDet['estado_conservacion'] ?? ''))
        || (RestauracionModel::getActivaPorPieza($tipo, $id) !== null)
      );
      $row['es_para_restauracion'] = ($solRest !== null) || $esRestActual;
      $row['ya_en_restauracion'] = $yaEnRest;

      if ($yaEnRest && ($row['estatus_revision'] ?? '') === 'pendiente') {
        $obsDet = trim((string)($row['observacion_revision'] ?? ''));
        if ($obsDet === '' || $obsDet === 'Solicitud de cambio de estado de conservación a "En Restauración".') {
          if (!empty($row['cambios_realizados'])) {
            $row['observacion_revision'] = 'Pieza actualmente en restauración. Campos editados: ' . implode(', ', array_column($row['cambios_realizados'], 'etiqueta')) . '.';
          } else {
            $row['observacion_revision'] = 'Pieza actualmente en restauración (edición enviada a revisión).';
          }
        }
      }

      $decodedCamposDet = !empty($row['campos_cambios_solicitados']) ? json_decode($row['campos_cambios_solicitados'], true) : [];
      $row['campos_cambios_lista'] = is_array($decodedCamposDet) ? $decodedCamposDet : [];

      header('Content-Type: application/json');
      echo json_encode(['status' => 200, 'data' => $row]);
    } else {
      header('Content-Type: application/json');
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
    }
    exit;
  }

  private function calcularCambiosEdicion(array $antes, array $despues): array
  {
    $etiquetas = [
      'codigo_interno'        => 'Código Interno',
      'es_sicopa'             => 'Tipo de Control',
      'no_inventario'         => 'No. de Inventario',
      'no_inventario_scyt'    => 'No. de Inventario SCyT',
      'no_registro_inah'      => 'No. de Registro INAH',
      'otros'                 => 'Otros registros',
      'nombre_titulo_pieza'   => 'Nombre / Título de la Pieza',
      'denominacion'          => 'Denominación',
      'tipo_obra'             => 'Tipo de Obra',
      'autor'                 => 'Autor',
      'ensayador'             => 'Ensayador',
      'anio'                  => 'Año',
      'epoca'                 => 'Época',
      'fecha_epoca'           => 'Fecha / Época',
      'tecnica'               => 'Técnica',
      'tecnica_manufactura'   => 'Técnica de Manufactura',
      'tecnica_decorativa'    => 'Técnica Decorativa',
      'origen'                => 'Origen',
      'procedencia'           => 'Procedencia',
      'material'              => 'Material',
      'forma'                 => 'Forma',
      'cm'                    => 'Medidas (Bidimensional / cm)',
      'medidas'               => 'Medidas (Tridimensional)',
      'dimensiones'           => 'Dimensiones',
      'lote'                  => 'Lote',
      'numero_pieza_por_lote' => 'Número de Pieza por Lote',
      'peso'                  => 'Peso',
      'coleccion'             => 'Colección',
      'obtencion'             => 'Obtención',
      'tipo'                  => 'Tipo',
      'ubicacion_fisica'      => 'Ubicación Física',
      'ubicacion_topografica' => 'Ubicación Topográfica',
      'estado_conservacion'   => 'Estado de Conservación',
      'fotografia'            => 'Fotografía',
      'documento_respaldo'    => 'Documento de Respaldo (PDF)',
      'observaciones'         => 'Observaciones',
      'descripcion'           => 'Descripción',
      'representacion'        => 'Representación',
      'descripcion_cara_a'    => 'Descripción Anverso (Cara A)',
      'descripcion_cara_b'    => 'Descripción Reverso (Cara B)'
    ];

    $ignorar = [
      'id_acervo_general', 'id_acervo_arq', 'id_acervo_numismatica',
      'id_modulo', 'status', 'estatus_revision', 'observacion_revision', 'campos_cambios_solicitados', 'campos_cambios_lista',
      'fecha_revision', 'id_usuario_revisor', 'id_usuario_creador',
      'datos_anteriores_edicion', 'created_at', 'updated_at',
      'creador_username', 'creador_email', 'creador_nombre',
      'revisor_username', 'revisor_email', 'revisor_nombre',
      'fotografia_url', 'documento_respaldo_url',
      'tipo_control_label', 'tipo_acervo_label', 'tipo_acervo',
      'titulo_normalizado', 'inventario_normalizado',
      'es_edicion', 'cambios_realizados', 'solicitud_restauracion_pendiente', 'es_para_restauracion', 'ya_en_restauracion'
    ];

    $campos = array_unique(array_merge(array_keys($antes), array_keys($despues)));
    $cambios = [];

    foreach ($campos as $campo) {
      if (in_array($campo, $ignorar, true)) {
        continue;
      }

      $rawAntes = $antes[$campo] ?? null;
      $rawDespues = $despues[$campo] ?? null;

      if ($campo === 'es_sicopa') {
        $normAntes = ((int)$rawAntes === 1) ? 'SICOPA' : 'Control Interno';
        $normDespues = ((int)$rawDespues === 1) ? 'SICOPA' : 'Control Interno';
      } else {
        $normAntes = trim((string)($rawAntes ?? ''));
        $normDespues = trim((string)($rawDespues ?? ''));
      }

      if ($normAntes === $normDespues) {
        continue;
      }

      if ($campo === 'fotografia' || $campo === 'documento_respaldo') {
        $dispAntes = $normAntes !== '' ? basename($normAntes) : 'Sin archivo';
        $dispDespues = $normDespues !== '' ? basename($normDespues) : 'Sin archivo';
      } else {
        $dispAntes = $normAntes !== '' ? $normAntes : '(Vacío)';
        $dispDespues = $normDespues !== '' ? $normDespues : '(Vacío)';
      }

      $cambios[] = [
        'campo'    => $campo,
        'etiqueta' => $etiquetas[$campo] ?? ucfirst(str_replace('_', ' ', $campo)),
        'antes'    => $dispAntes,
        'despues'  => $dispDespues
      ];
    }

    return $cambios;
  }

  /**
   * Valida que cuando una pieza está en 'cambios_solicitados' con campos específicos marcados,
   * el usuario haya modificado efectivamente TODOS los campos señalados antes de reenviarla.
   * Devuelve un arreglo con las etiquetas de los campos que aún no fueron modificados.
   */
  private function validarCamposMarcadosModificados(array $piezaRow, array $data, array $files = []): array
  {
    if (($piezaRow['estatus_revision'] ?? '') !== 'cambios_solicitados') {
      return [];
    }
    if (empty($piezaRow['campos_cambios_solicitados'])) {
      return [];
    }

    $campos = json_decode($piezaRow['campos_cambios_solicitados'], true);
    if (!is_array($campos) || empty($campos)) {
      return [];
    }

    $faltantes = [];
    foreach ($campos as $item) {
      if (!is_array($item) || empty($item['campo'])) {
        continue;
      }
      $campo = (string)$item['campo'];
      $etiqueta = trim((string)($item['etiqueta'] ?? $campo));
      $modificado = false;

      if ($campo === 'fotografia') {
        $subioNueva = isset($files['fotografia']) && ($files['fotografia']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
        $fotoAntes = trim((string)($piezaRow['fotografia'] ?? ''));
        $fotoDespues = trim((string)($data['fotografia'] ?? ''));
        $modificado = $subioNueva || ($fotoAntes !== $fotoDespues);
      } elseif ($campo === 'documento_respaldo') {
        $subioPdf = isset($files['documento_respaldo']) && ($files['documento_respaldo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
        $docAntes = trim((string)($piezaRow['documento_respaldo'] ?? ''));
        $docDespues = trim((string)($data['documento_respaldo'] ?? ''));
        $modificado = $subioPdf || ($docAntes !== $docDespues);
      } elseif ($campo === 'es_sicopa') {
        $antes = ((int)($piezaRow['es_sicopa'] ?? 0) === 1) ? 1 : 0;
        $despues = ((int)($data['es_sicopa'] ?? 0) === 1) ? 1 : 0;
        $modificado = ($antes !== $despues);
      } else {
        $antes = trim((string)($piezaRow[$campo] ?? ''));
        $despues = trim((string)($data[$campo] ?? ''));
        $modificado = ($antes !== $despues);
      }

      if (!$modificado) {
        $faltantes[] = $etiqueta;
      }
    }

    return $faltantes;
  }

  /**
   * Construye la observación automática de revisión al editar una pieza.
   * Si la pieza ya estaba aprobada en restauración, no muestra "solicitud de cambio a En Restauración",
   * sino que indica que ya está en restauración y lista los campos que se están editando.
   */
  private function resolverObservacionEdicionRestauracion(string $tipoAcervo, int $idPieza, array $piezaRow, array $data): ?string
  {
    require_once APP . 'models/restauracionModel.php';
    $nuevoEsRest = RestauracionModel::esEstadoEnRestauracion($data['estado_conservacion'] ?? '');
    if (!$nuevoEsRest) {
      return null;
    }

    $baseAntes = $piezaRow;
    if (!empty($piezaRow['datos_anteriores_edicion'])) {
      $origDecoded = json_decode($piezaRow['datos_anteriores_edicion'], true);
      if (is_array($origDecoded) && !empty($origDecoded)) {
        $baseAntes = $origDecoded;
      }
    }

    $yaEstabaEnRest = RestauracionModel::esEstadoEnRestauracion($baseAntes['estado_conservacion'] ?? '')
      || (RestauracionModel::getActivaPorPieza($tipoAcervo, $idPieza) !== null);

    if (!$yaEstabaEnRest) {
      return 'Solicitud de cambio de estado de conservación a "En Restauración".';
    }

    $despues = array_merge($piezaRow, $data);
    $cambios = $this->calcularCambiosEdicion($baseAntes, $despues);
    if (!empty($cambios)) {
      $etiquetas = array_map(function ($c) {
        return $c['etiqueta'];
      }, $cambios);
      return 'Pieza actualmente en restauración. Campos editados: ' . implode(', ', $etiquetas) . '.';
    }

    return 'Pieza actualmente en restauración (edición enviada a revisión).';
  }

  public function autorizar_pieza()
  {
    if (!user_can_dictate_acervo()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para dictaminar piezas de acervo.']);
      exit;
    }

    $tipo = $_POST['tipo'] ?? 'general';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }

    $info = $this->resolverTablaAcervo($tipo);
    $db = Db::connect();

    try {
      if (!$db->inTransaction()) {
        $db->beginTransaction();
      }

      $stmtAntes = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
      $stmtAntes->execute(['id' => $id]);
      $datosAntes = $stmtAntes->fetch(PDO::FETCH_ASSOC);

      if (!$datosAntes) {
        if ($db->inTransaction()) {
          $db->rollBack();
        }
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
        exit;
      }

      if (!$this->check_museo_tenancy($datosAntes)) {
        if ($db->inTransaction()) {
          $db->rollBack();
        }
        header('Content-Type: application/json');
        echo json_encode(['status' => 403, 'msg' => 'Acceso denegado: no cuenta con permisos para dictaminar piezas fuera de su recinto asignado o de usuarios no dependientes.']);
        exit;
      }

      require_once APP . 'models/restauracionModel.php';
      if (RestauracionModel::esEstadoEnRestauracion($datosAntes['estado_conservacion'] ?? '')) {
        $prestamoActivoAprob = RestauracionModel::getPrestamoActivoPieza($tipo, $id);
        if ($prestamoActivoAprob) {
          if ($db->inTransaction()) {
            $db->rollBack();
          }
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 409,
            'msg'    => 'No es posible autorizar el ingreso a "En Restauración" porque la pieza tiene un préstamo activo vigente (Folio: ' . $prestamoActivoAprob['folio'] . (!empty($prestamoActivoAprob['lugar_destino']) ? ' en ' . $prestamoActivoAprob['lugar_destino'] : '') . '). Debe registrarse la devolución del préstamo primero.'
          ]);
          exit;
        }
      }

      $user_id = get_user('id');

      $estadoAnteriorEdicion = null;
      // Si era una edición y cambió la fotografía, limpiamos la foto previa que fue reemplazada
      if (!empty($datosAntes['datos_anteriores_edicion'])) {
        $datosOrig = json_decode($datosAntes['datos_anteriores_edicion'], true);
        if (is_array($datosOrig)) {
          $estadoAnteriorEdicion = $datosOrig['estado_conservacion'] ?? null;
          if (!empty($datosOrig['fotografia']) && !empty($datosAntes['fotografia']) && $datosOrig['fotografia'] !== $datosAntes['fotografia']) {
            if (is_file(UPLOADS . $datosOrig['fotografia'])) {
              @unlink(UPLOADS . $datosOrig['fotografia']);
            }
          }
        }
      }

      $stmt = $db->prepare("
        UPDATE {$info['tabla']} 
        SET status = 1, 
            estatus_revision = 'aprobado', 
            datos_anteriores_edicion = NULL,
            campos_cambios_solicitados = NULL,
            id_usuario_revisor = :revisor, 
            fecha_revision = NOW(),
            updated_at = NOW()
        WHERE {$info['pk']} = :id
      ");
      $stmt->execute([
        'revisor' => $user_id,
        'id' => $id
      ]);

      $stmtDespues = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
      $stmtDespues->execute(['id' => $id]);
      $datosDespues = $stmtDespues->fetch(PDO::FETCH_ASSOC);

      $tituloPieza = $datosAntes['nombre_titulo_pieza'] ?? ($datosAntes['denominacion'] ?? ('ID ' . $id));
      registrar_auditoria(
        'APROBAR_PIEZA',
        $info['tabla'],
        $id,
        "Aprobación y autorización de pieza ({$info['nombre']}): {$tituloPieza}",
        $info['modulo'],
        null,
        $datosAntes,
        $datosDespues
      );

      if ($db->inTransaction()) {
        $db->commit();
      }

      // Sincronizar módulo de Restauración únicamente tras la aprobación oficial
      require_once APP . 'models/restauracionModel.php';
      RestauracionModel::sincronizarAlAprobarPieza(
        $tipo,
        $id,
        $datosDespues ?: $datosAntes,
        $estadoAnteriorEdicion,
        $user_id ? (int)$user_id : null,
        (string)(get_user('username') ?: 'Sistema')
      );

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => 'La pieza ha sido autorizada y aprobada correctamente. Ahora está reflejada en el catálogo oficial.'
      ]);
    } catch (Throwable $e) {
      if ($db->inTransaction()) {
        $db->rollBack();
      }
      header('Content-Type: application/json');
      echo json_encode(['status' => 500, 'msg' => 'Error al autorizar la pieza: ' . $e->getMessage()]);
    }
    exit;
  }

  public function solicitar_cambios_pieza()
  {
    if (!user_can_dictate_acervo()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para dictaminar piezas de acervo.']);
      exit;
    }

    $tipo = $_POST['tipo'] ?? 'general';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $observacion = isset($_POST['observacion']) ? trim($_POST['observacion']) : '';
    $camposRaw = isset($_POST['campos_cambios']) ? trim((string)$_POST['campos_cambios']) : '';

    $camposLimpios = [];
    if ($camposRaw !== '') {
      $decoded = json_decode($camposRaw, true);
      if (is_array($decoded)) {
        $vistos = [];
        foreach ($decoded as $item) {
          if (!is_array($item)) continue;
          $campoKey = trim((string)($item['campo'] ?? ''));
          if ($campoKey === '' || isset($vistos[$campoKey])) continue;
          $vistos[$campoKey] = true;
          $etiqueta = trim((string)($item['etiqueta'] ?? $campoKey));
          $notaCampo = trim((string)($item['nota'] ?? ''));
          $camposLimpios[] = [
            'campo'    => $campoKey,
            'etiqueta' => $etiqueta !== '' ? $etiqueta : $campoKey,
            'nota'     => $notaCampo
          ];
        }
      }
    }

    if ($id <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    if (empty($observacion) && empty($camposLimpios)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'Debe seleccionar al menos un campo a corregir o ingresar una observación detallando los cambios requeridos.']);
      exit;
    }

    if (empty($observacion) && !empty($camposLimpios)) {
      $resumen = array_map(function ($c) {
        return $c['nota'] !== '' ? ($c['etiqueta'] . ': ' . $c['nota']) : $c['etiqueta'];
      }, $camposLimpios);
      $observacion = 'Corregir los siguientes campos: ' . implode(' | ', $resumen);
    }

    $camposJson = !empty($camposLimpios) ? json_encode($camposLimpios, JSON_UNESCAPED_UNICODE) : null;

    $info = $this->resolverTablaAcervo($tipo);
    $db = Db::connect();

    $stmtAntes = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
    $stmtAntes->execute(['id' => $id]);
    $datosAntes = $stmtAntes->fetch(PDO::FETCH_ASSOC);

    if (!$datosAntes) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }

    if (!$this->check_museo_tenancy($datosAntes)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado: no cuenta con permisos para solicitar cambios en piezas fuera de su recinto asignado o de usuarios no dependientes.']);
      exit;
    }

    $user_id = get_user('id');
    $stmt = $db->prepare("
      UPDATE {$info['tabla']} 
      SET status = 0, 
          estatus_revision = 'cambios_solicitados', 
          observacion_revision = :observacion,
          campos_cambios_solicitados = :campos_cambios,
          id_usuario_revisor = :revisor, 
          fecha_revision = NOW(),
          updated_at = NOW()
      WHERE {$info['pk']} = :id
    ");
    $stmt->execute([
      'observacion'    => $observacion,
      'campos_cambios' => $camposJson,
      'revisor'        => $user_id,
      'id'             => $id
    ]);

    $stmtDespues = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
    $stmtDespues->execute(['id' => $id]);
    $datosDespues = $stmtDespues->fetch(PDO::FETCH_ASSOC);

    $tituloPieza = $datosAntes['nombre_titulo_pieza'] ?? ($datosAntes['denominacion'] ?? ('ID ' . $id));
    registrar_auditoria(
      'SOLICITAR_CAMBIOS_PIEZA',
      $info['tabla'],
      $id,
      "Solicitud de cambios en pieza ({$info['nombre']}): {$tituloPieza}. Observaciones: {$observacion}",
      $info['modulo'],
      null,
      $datosAntes,
      $datosDespues
    );

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'msg' => 'Se han solicitado las correcciones para la pieza. El capturista podrá corregir y reenviarla.'
    ]);
    exit;
  }

  public function rechazar_pieza()
  {
    if (!user_can_dictate_acervo()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para dictaminar piezas de acervo.']);
      exit;
    }

    $tipo = $_POST['tipo'] ?? 'general';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $observacion = isset($_POST['observacion']) ? trim($_POST['observacion']) : '';

    if ($id <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'ID inválido']);
      exit;
    }
    if (empty($observacion)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 400, 'msg' => 'Debe ingresar el motivo por el cual se rechaza el registro (ortografía, datos incorrectos, etc.).']);
      exit;
    }

    $info = $this->resolverTablaAcervo($tipo);
    $db = Db::connect();

    $stmtAntes = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
    $stmtAntes->execute(['id' => $id]);
    $datosAntes = $stmtAntes->fetch(PDO::FETCH_ASSOC);

    if (!$datosAntes) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada']);
      exit;
    }

    if (!$this->check_museo_tenancy($datosAntes)) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado: no cuenta con permisos para rechazar piezas fuera de su recinto asignado o de usuarios no dependientes.']);
      exit;
    }

    $user_id = get_user('id');
    $tituloPieza = $datosAntes['nombre_titulo_pieza'] ?? ($datosAntes['denominacion'] ?? ('ID ' . $id));

    // Si es una edición de una pieza preexistente, revertir los datos al estado previo tal y como estaba y volver a publicarla en acervo
    if (!empty($datosAntes['datos_anteriores_edicion'])) {
      $datosOriginales = json_decode($datosAntes['datos_anteriores_edicion'], true);
      if (is_array($datosOriginales) && !empty($datosOriginales)) {
        // Eliminar del disco la foto rechazada si se subió una nueva durante la edición
        if (!empty($datosAntes['fotografia']) && !empty($datosOriginales['fotografia']) && $datosAntes['fotografia'] !== $datosOriginales['fotografia']) {
          if (is_file(UPLOADS . $datosAntes['fotografia'])) {
            @unlink(UPLOADS . $datosAntes['fotografia']);
          }
        }

        // Excluir la clave primaria del set de datos
        unset($datosOriginales[$info['pk']]);
        $datosOriginales['status'] = 1;
        $datosOriginales['estatus_revision'] = 'aprobado';
        $datosOriginales['datos_anteriores_edicion'] = null;
        $datosOriginales['observacion_revision'] = null;
        $datosOriginales['campos_cambios_solicitados'] = null;
        $datosOriginales['id_usuario_revisor'] = $user_id;
        $datosOriginales['fecha_revision'] = date('Y-m-d H:i:s');
        $datosOriginales['updated_at'] = date('Y-m-d H:i:s');

        $setClauses = [];
        $paramsRestore = ['pk_id' => $id];
        $i = 0;
        foreach ($datosOriginales as $col => $val) {
          $paramKey = 'c_' . $i++;
          $setClauses[] = "`{$col}` = :{$paramKey}";
          $paramsRestore[$paramKey] = $val;
        }

        $sqlRestore = "UPDATE {$info['tabla']} SET " . implode(', ', $setClauses) . " WHERE {$info['pk']} = :pk_id";
        $stmtRestore = $db->prepare($sqlRestore);
        $stmtRestore->execute($paramsRestore);

        $stmtDespues = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
        $stmtDespues->execute(['id' => $id]);
        $datosDespues = $stmtDespues->fetch(PDO::FETCH_ASSOC);

        registrar_auditoria(
          'RECHAZAR_EDICION_Y_RESTAURAR',
          $info['tabla'],
          $id,
          "Rechazo de edición y restauración de pieza ({$info['nombre']}) al estado original anterior: {$tituloPieza}. Motivo: {$observacion}",
          $info['modulo'],
          null,
          $datosAntes,
          $datosDespues
        );

        require_once APP . 'models/restauracionModel.php';
        RestauracionModel::cancelarPendientePorRechazo(
          $tipo,
          $id,
          $observacion,
          $user_id ? (int)$user_id : null,
          (string)(get_user('username') ?: 'Sistema')
        );

        header('Content-Type: application/json');
        echo json_encode([
          'status' => 200,
          'restaurado' => true,
          'msg' => 'La edición ha sido rechazada. El registro fue restaurado exactamente a su estado anterior y permanece visible en el catálogo de Acervo.'
        ]);
        exit;
      }
    }

    // Si es un registro nuevo que nunca estuvo publicado:
    $stmt = $db->prepare("
      UPDATE {$info['tabla']} 
      SET status = 0, 
          estatus_revision = 'rechazado', 
          observacion_revision = :observacion,
          id_usuario_revisor = :revisor, 
          fecha_revision = NOW(),
          updated_at = NOW() 
      WHERE {$info['pk']} = :id
    ");
    $stmt->execute([
      'observacion' => $observacion,
      'revisor' => $user_id,
      'id' => $id
    ]);

    $stmtDespues = $db->prepare("SELECT * FROM {$info['tabla']} WHERE {$info['pk']} = :id LIMIT 1");
    $stmtDespues->execute(['id' => $id]);
    $datosDespues = $stmtDespues->fetch(PDO::FETCH_ASSOC);

    registrar_auditoria(
      'RECHAZAR_PIEZA',
      $info['tabla'],
      $id,
      "Rechazo de registro de pieza ({$info['nombre']}): {$tituloPieza}. Motivo: {$observacion}",
      $info['modulo'],
      null,
      $datosAntes,
      $datosDespues
    );

    require_once APP . 'models/restauracionModel.php';
    RestauracionModel::cancelarPendientePorRechazo(
      $tipo,
      $id,
      $observacion,
      $user_id ? (int)$user_id : null,
      (string)(get_user('username') ?: 'Sistema')
    );

    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'restaurado' => false,
      'msg' => 'El registro ha sido marcado como rechazado.'
    ]);
    exit;
  }

  public function get_mis_registros()
  {
    $userId = (int)(get_user('id') ?: 0);
    if ($userId <= 0) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 401, 'msg' => 'Sesión expirada']);
      exit;
    }

    $tipo = isset($_REQUEST['tipo']) ? trim($_REQUEST['tipo']) : 'todos';
    $search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
    $semaforo = isset($_REQUEST['semaforo']) ? trim($_REQUEST['semaforo']) : 'todos';

    try {
      $db = Db::connect();

      $userFilter = "id_usuario_creador = " . $userId;
      if (is_admin_user() && !is_super_admin()) {
        $idMuseo = (int)get_user_museum_id();
        $userFilter = "(id_usuario_creador = " . $userId . " OR id_usuario_creador IN (SELECT id FROM bee_users WHERE created_by = " . $userId . ($idMuseo > 0 ? " OR (id_museo = " . $idMuseo . " AND id_museo IS NOT NULL)" : "") . "))";
      }

      $subqueries = [];
      if ($tipo === 'todos' || $tipo === 'general') {
        $subqueries[] = "SELECT 'general' AS tipo, id_acervo_general AS id, codigo_interno, es_sicopa, nombre_titulo_pieza AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor FROM acervo_general WHERE " . $userFilter;
      }
      if ($tipo === 'todos' || $tipo === 'arqueologico') {
        $subqueries[] = "SELECT 'arqueologico' AS tipo, id_acervo_arq AS id, codigo_interno, es_sicopa, nombre_titulo_pieza AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor FROM acervo_arqueologico WHERE " . $userFilter;
      }
      if ($tipo === 'todos' || $tipo === 'numismatica') {
        $subqueries[] = "SELECT 'numismatica' AS tipo, id_acervo_numismatica AS id, codigo_interno, es_sicopa, denominacion AS titulo, fotografia, documento_respaldo, estado_conservacion, estatus_revision, observacion_revision, campos_cambios_solicitados, datos_anteriores_edicion, fecha_revision, created_at, updated_at, id_usuario_creador, id_usuario_revisor FROM acervo_numismatica WHERE " . $userFilter;
      }

      $unionSql = implode(' UNION ALL ', $subqueries);

      $kpis = [
        'pendientes' => 0,
        'cambios' => 0,
        'rechazados' => 0,
        'aprobados' => 0,
        'total' => 0
      ];

      if (!empty($unionSql)) {
        $stmtKpi = $db->query("
          SELECT 
            SUM(CASE WHEN estatus_revision = 'pendiente' THEN 1 ELSE 0 END) AS pendientes,
            SUM(CASE WHEN estatus_revision = 'cambios_solicitados' THEN 1 ELSE 0 END) AS cambios,
            SUM(CASE WHEN estatus_revision = 'rechazado' THEN 1 ELSE 0 END) AS rechazados,
            SUM(CASE WHEN estatus_revision = 'aprobado' THEN 1 ELSE 0 END) AS aprobados,
            COUNT(*) AS total
          FROM ({$unionSql}) AS t_kpi
        ");
        $kpiRow = $stmtKpi ? $stmtKpi->fetch(PDO::FETCH_ASSOC) : null;
        if ($kpiRow) {
          $kpis = [
            'pendientes' => (int)($kpiRow['pendientes'] ?? 0),
            'cambios' => (int)($kpiRow['cambios'] ?? 0),
            'rechazados' => (int)($kpiRow['rechazados'] ?? 0),
            'aprobados' => (int)($kpiRow['aprobados'] ?? 0),
            'total' => (int)($kpiRow['total'] ?? 0)
          ];
        }
      }

      $whereParts = [];
      $params = [];

      if ($semaforo !== 'todos' && in_array($semaforo, ['pendiente', 'cambios_solicitados', 'rechazado', 'aprobado'])) {
        $whereParts[] = "t.estatus_revision = :semaforo";
        $params['semaforo'] = $semaforo;
      }

      if ($search !== '') {
        $whereParts[] = "(t.codigo_interno LIKE :s1 OR t.titulo LIKE :s2 OR t.observacion_revision LIKE :s3)";
        $term = '%' . $search . '%';
        $params['s1'] = $term;
        $params['s2'] = $term;
        $params['s3'] = $term;
      }

      $whereSql = !empty($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';

      $sql = "
        SELECT t.*, uc.username AS creador_username, ur.username AS revisor_username
        FROM ({$unionSql}) AS t
        LEFT JOIN bee_users uc ON t.id_usuario_creador = uc.id
        LEFT JOIN bee_users ur ON t.id_usuario_revisor = ur.id
        {$whereSql}
        ORDER BY 
          CASE t.estatus_revision 
            WHEN 'cambios_solicitados' THEN 1 
            WHEN 'pendiente' THEN 2 
            WHEN 'rechazado' THEN 3 
            ELSE 4 
          END, 
          COALESCE(t.updated_at, t.created_at) DESC
      ";

      $stmt = $db->prepare($sql);
      $stmt->execute($params);
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

      require_once APP . 'models/restauracionModel.php';
      foreach ($rows as &$r) {
        $r['fotografia_url'] = !empty($r['fotografia']) ? 'assets/uploads/' . $r['fotografia'] : '';
        $r['documento_respaldo_url'] = !empty($r['documento_respaldo']) ? 'assets/uploads/' . ltrim($r['documento_respaldo'], '/') : '';
        $esRest = RestauracionModel::esEstadoEnRestauracion($r['estado_conservacion'] ?? '');
        $r['es_para_restauracion'] = $esRest;

        $datosOrigMr = !empty($r['datos_anteriores_edicion']) ? json_decode($r['datos_anteriores_edicion'], true) : null;
        $yaEnRestMr = $esRest && (
          (is_array($datosOrigMr) && RestauracionModel::esEstadoEnRestauracion($datosOrigMr['estado_conservacion'] ?? ''))
          || (RestauracionModel::getActivaPorPieza($r['tipo'], (int)$r['id']) !== null)
        );
        $r['ya_en_restauracion'] = $yaEnRestMr;

        $obsMr = trim((string)($r['observacion_revision'] ?? ''));
        if ($esRest && ($r['estatus_revision'] ?? '') === 'pendiente') {
          if ($yaEnRestMr) {
            if ($obsMr === '' || $obsMr === 'Solicitud de cambio de estado de conservación a "En Restauración".') {
              $piezaCompMr = RestauracionModel::obtenerDetallePieza($r['tipo'], (int)$r['id']);
              if (is_array($datosOrigMr) && is_array($piezaCompMr)) {
                $cambiosMr = $this->calcularCambiosEdicion($datosOrigMr, $piezaCompMr);
                $r['observacion_revision'] = !empty($cambiosMr)
                  ? 'Pieza actualmente en restauración. Campos editados: ' . implode(', ', array_column($cambiosMr, 'etiqueta')) . '.'
                  : 'Pieza actualmente en restauración (edición enviada a revisión).';
              } else {
                $r['observacion_revision'] = 'Pieza actualmente en restauración (edición enviada a revisión).';
              }
            }
          } elseif ($obsMr === '') {
            $r['observacion_revision'] = 'Solicitud de cambio de estado de conservación a "En Restauración".';
          }
        }
        unset($r['datos_anteriores_edicion']);

        $decodedCamposMr = !empty($r['campos_cambios_solicitados']) ? json_decode($r['campos_cambios_solicitados'], true) : [];
        $r['campos_cambios_lista'] = is_array($decodedCamposMr) ? $decodedCamposMr : [];
      }
      unset($r);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $rows,
        'kpis' => $kpis
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al consultar registros: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  // =========================================================================
  // MÓDULO: PRÉSTAMOS Y TRANSFERENCIAS DE ACERVO
  // =========================================================================

  public function prestamos_transferencias()
  {
    if (!user_can_access_prestamos()) {
      Flasher::error('Acceso denegado. Solo personal con permisos puede acceder a préstamos y transferencias.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $db = Db::connect();
    $stmt = $db->query("SELECT id_museo, nombre_museo, ubicacion, responsable_museo FROM museos WHERE status = 1 ORDER BY nombre_museo ASC");
    $museos = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $isSuperAdmin = is_super_admin();
    $userMuseumId = get_user_museum_id();
    $userMuseumName = get_user_museum_name();
    $colecciones = PrestamosModel::getColeccionesDisponibles();

    $this->setTitle('Préstamos y Transferencias de Acervo');
    $this->addToData('slug', 'prestamos_transferencias');
    $this->addToData('museos', $museos);
    $this->addToData('colecciones', $colecciones);
    $this->addToData('is_super_admin', $isSuperAdmin);
    $this->addToData('user_museum_id', $userMuseumId);
    $this->addToData('user_museum_name', $userMuseumName);
    $this->addToData('can_ver_movimientos', user_can_view_movimientos_prestamos());
    $this->addToData('can_ver_colecciones', user_can_view_colecciones_prestamos());
    $this->addToData('can_registrar_prestamos', user_can_register_prestamos());
    $this->addToData('can_dictaminar_prestamos', user_can_dictate_prestamos());
    $this->addToData('can_devolver_prestamos', user_can_return_prestamos());
    $this->addToData('can_cancelar_prestamos', user_can_cancel_prestamos());
    $this->setView('prestamos/prestamos');
    $this->render();
  }

  public function get_prestamos_transferencias_data()
  {
    if (!user_can_view_movimientos_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para consultar el listado de préstamos y transferencias.']);
      exit;
    }

    try {
      $tipoMovimiento = isset($_REQUEST['tipo_movimiento']) ? trim($_REQUEST['tipo_movimiento']) : 'todos';
      $estatus = isset($_REQUEST['estatus']) ? trim($_REQUEST['estatus']) : 'todos';
      $tipoAcervo = isset($_REQUEST['tipo_acervo']) ? trim($_REQUEST['tipo_acervo']) : 'todos';
      $search = isset($_REQUEST['search']) ? trim($_REQUEST['search']) : '';
      $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
      $perPage = isset($_REQUEST['per_page']) ? max(5, (int)$_REQUEST['per_page']) : 10;

      $isSuperAdmin = is_super_admin();
      $userMuseumId = get_user_museum_id();
      $userMuseumName = get_user_museum_name();

      $filters = [
        'tipo_movimiento'      => $tipoMovimiento,
        'estatus'              => $estatus,
        'tipo_acervo'          => $tipoAcervo,
        'search'               => $search,
        'es_super_admin'       => $isSuperAdmin,
        'id_museo_usuario'     => $userMuseumId,
        'nombre_museo_usuario' => $userMuseumName
      ];

      $kpis = PrestamosModel::getKPIs($userMuseumId, $userMuseumName, $isSuperAdmin);
      $result = PrestamosModel::getMovimientosList($filters, $page, $perPage);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $result['data'],
        'kpis' => $kpis,
        'total' => $result['total'],
        'page' => $result['page'],
        'per_page' => $result['per_page'],
        'total_pages' => $result['total_pages'],
        'user_context' => [
          'is_super_admin' => $isSuperAdmin,
          'id_museo'       => $userMuseumId,
          'nombre_museo'   => $userMuseumName,
          'permisos'       => [
            'ver_movimientos' => user_can_view_movimientos_prestamos(),
            'ver_colecciones' => user_can_view_colecciones_prestamos(),
            'registrar'       => user_can_register_prestamos(),
            'dictaminar'      => user_can_dictate_prestamos(),
            'devolver'        => user_can_return_prestamos(),
            'cancelar'        => user_can_cancel_prestamos()
          ]
        ]
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al obtener datos de movimientos: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function ping_session()
  {
    // adminController::__construct() ya ejecutó Auth::validate(), renovando last_activity
    header('Content-Type: application/json');
    echo json_encode([
      'status' => 200,
      'msg' => 'Sesión activa renovada',
      'time' => time(),
      'last_activity' => $_SESSION['user_session']['last_activity'] ?? time(),
      'timeout_seconds' => defined('SESSION_TIMEOUT') ? SESSION_TIMEOUT : 1800
    ]);
    exit;
  }

  public function buscar_piezas_para_movimiento()
  {
    if (!user_can_register_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para registrar préstamos o transferencias.']);
      exit;
    }

    try {
      $search = isset($_REQUEST['q']) ? trim($_REQUEST['q']) : '';
      $tipoAcervo = isset($_REQUEST['tipo_acervo']) ? trim($_REQUEST['tipo_acervo']) : 'todos';
      $limit = isset($_REQUEST['limit']) ? min(100, max(5, (int)$_REQUEST['limit'])) : 25;

      $piezas = PrestamosModel::buscarPiezasDisponibles($search, $tipoAcervo, $limit);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $piezas
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al buscar piezas: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function obtener_origen_pieza()
  {
    if (!user_can_access_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado']);
      exit;
    }

    try {
      $tipo = isset($_REQUEST['tipo_acervo']) ? trim($_REQUEST['tipo_acervo']) : '';
      $id = isset($_REQUEST['id_pieza']) ? (int)$_REQUEST['id_pieza'] : 0;

      $pieza = PrestamosModel::obtenerDetallePieza($tipo, $id);
      if (!$pieza) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada en el catálogo']);
        exit;
      }

      $origen = PrestamosModel::resolverOrigenPieza($pieza['ubicacion_fisica'] ?? '', $tipo, $id);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $origen,
        'pieza' => [
          'tipo_acervo' => $tipo,
          'id_pieza' => $id,
          'codigo_interno' => $pieza['codigo_interno'] ?? '',
          'titulo' => $pieza['titulo'] ?? ($pieza['nombre_titulo_pieza'] ?? ''),
          'ubicacion_fisica' => $pieza['ubicacion_fisica'] ?? '',
          'coleccion' => $pieza['coleccion'] ?? ''
        ]
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 500, 'msg' => 'Error al resolver origen: ' . $e->getMessage()]);
    }
    exit;
  }

  /**
   * Valida estrictamente un archivo PDF de oficio/formato de préstamos y lo resguarda en oficios_movimientos/.
   */
  private function validarYGuardarOficioPdf(array $file, string $prefijoNombre, string $etiquetaCampo): array
  {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
      throw new InvalidArgumentException("Debe adjuntar obligatoriamente el {$etiquetaCampo} en formato PDF (.pdf).");
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if ($ext !== 'pdf') {
      throw new InvalidArgumentException("Formato no válido en {$etiquetaCampo}. Se permiten únicamente archivos PDF (.pdf).");
    }

    if (class_exists('finfo')) {
      $finfo = new finfo(FILEINFO_MIME_TYPE);
      $realMime = $finfo->file($file['tmp_name']);
      if (!in_array($realMime, ['application/pdf', 'application/x-pdf'], true)) {
        throw new InvalidArgumentException("El contenido de {$etiquetaCampo} no corresponde a un documento PDF válido (.pdf).");
      }
    }

    $fh = @fopen($file['tmp_name'], 'rb');
    $header = $fh ? fread($fh, 1024) : '';
    if ($fh) {
      fclose($fh);
    }
    if ($header === false || strpos($header, '%PDF-') === false) {
      throw new InvalidArgumentException("El archivo seleccionado para {$etiquetaCampo} no es un PDF auténtico.");
    }

    if (($file['size'] ?? 0) <= 0) {
      throw new InvalidArgumentException("El archivo PDF de {$etiquetaCampo} está vacío.");
    }

    if ($file['size'] > 20 * 1024 * 1024) {
      throw new InvalidArgumentException("El archivo PDF de {$etiquetaCampo} supera el tamaño máximo permitido (20 MB).");
    }

    $uploadDir = ROOT . 'assets' . DS . 'uploads' . DS . 'oficios_movimientos' . DS;
    if (!is_dir($uploadDir)) {
      @mkdir($uploadDir, 0755, true);
    }

    $prefijoLimpio = preg_replace('/[^A-Za-z0-9_-]/', '_', strtolower($prefijoNombre));
    $nombreArchivo = $prefijoLimpio . '_' . time() . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.pdf';
    $rutaDestino = $uploadDir . $nombreArchivo;

    if (!move_uploaded_file($file['tmp_name'], $rutaDestino)) {
      throw new RuntimeException("Error al guardar el archivo de {$etiquetaCampo} en el servidor.");
    }
    @chmod($rutaDestino, 0644);

    return [
      'nombre' => $nombreArchivo,
      'ruta'   => $rutaDestino
    ];
  }

  public function post_crear_movimiento()
  {
    if (!user_can_register_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para registrar préstamos y transferencias.']);
      exit;
    }

    $archivosGuardados = [];

    try {
      $tipoMovimiento = isset($_POST['tipo_movimiento']) ? trim($_POST['tipo_movimiento']) : '';
      $tipoOrigen = isset($_POST['tipo_origen']) ? trim($_POST['tipo_origen']) : 'museo';
      $lugarOrigen = isset($_POST['lugar_origen']) ? trim($_POST['lugar_origen']) : '';
      $responsableOrigen = isset($_POST['responsable_origen']) ? trim($_POST['responsable_origen']) : '';
      $tipoDestino = isset($_POST['tipo_destino']) ? trim($_POST['tipo_destino']) : 'museo';
      $lugarDestino = isset($_POST['lugar_destino']) ? trim($_POST['lugar_destino']) : '';
      $responsableDestino = isset($_POST['responsable_destino']) ? trim($_POST['responsable_destino']) : '';
      $fechaSalida = isset($_POST['fecha_salida']) ? trim($_POST['fecha_salida']) : date('Y-m-d');
      $fechaDevolucionEstimada = isset($_POST['fecha_devolucion_estimada']) ? trim($_POST['fecha_devolucion_estimada']) : null;
      $motivo = isset($_POST['motivo']) ? trim($_POST['motivo']) : '';
      $noOficio = isset($_POST['no_oficio_autorizacion']) ? trim($_POST['no_oficio_autorizacion']) : null;
      $condicionesEntrega = isset($_POST['condiciones_entrega']) ? trim($_POST['condiciones_entrega']) : null;
      $observaciones = isset($_POST['observaciones']) ? trim($_POST['observaciones']) : null;

      if (!in_array($tipoMovimiento, ['prestamo', 'transferencia'], true)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe seleccionar un tipo de movimiento válido (Préstamo o Transferencia).']);
        exit;
      }

      // Resolver lista de piezas (soporta 1 o más piezas mediante POST['piezas'] JSON o fallback individual)
      $piezasInput = [];
      if (!empty($_POST['piezas'])) {
        $decodedPiezas = json_decode((string)$_POST['piezas'], true);
        if (is_array($decodedPiezas)) {
          $piezasInput = $decodedPiezas;
        }
      }
      if (empty($piezasInput)) {
        $tipoAcervoSingle = isset($_POST['tipo_acervo']) ? trim($_POST['tipo_acervo']) : '';
        $idPiezaSingle = isset($_POST['id_pieza']) ? (int)$_POST['id_pieza'] : 0;
        if ($tipoAcervoSingle !== '' && $idPiezaSingle > 0) {
          $piezasInput[] = ['tipo_acervo' => $tipoAcervoSingle, 'id_pieza' => $idPiezaSingle];
        }
      }

      $piezasNormalizadas = [];
      $vistosKeys = [];
      foreach ($piezasInput as $item) {
        if (!is_array($item)) continue;
        $t = trim((string)($item['tipo_acervo'] ?? ''));
        $pid = (int)($item['id_pieza'] ?? 0);
        if (!in_array($t, ['general', 'arqueologico', 'numismatica'], true) || $pid <= 0) continue;
        $key = $t . '_' . $pid;
        if (isset($vistosKeys[$key])) continue;
        $vistosKeys[$key] = true;
        $piezasNormalizadas[] = ['tipo_acervo' => $t, 'id_pieza' => $pid];
      }

      if (empty($piezasNormalizadas)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe seleccionar al menos una pieza válida del catálogo.']);
        exit;
      }

      if (empty($lugarOrigen) || empty($lugarDestino)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'El lugar de origen y el lugar de destino son obligatorios.']);
        exit;
      }

      if (empty($fechaSalida)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'La fecha de salida es obligatoria.']);
        exit;
      }

      if ($tipoMovimiento === 'prestamo' && empty($fechaDevolucionEstimada)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Para préstamos temporales, la fecha estimada de devolución es obligatoria.']);
        exit;
      }

      if ($tipoMovimiento === 'prestamo' && !empty($fechaDevolucionEstimada) && $fechaDevolucionEstimada < $fechaSalida) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'La fecha estimada de devolución no puede ser anterior a la fecha de salida.']);
        exit;
      }

      if (empty($motivo)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'El motivo del movimiento es obligatorio.']);
        exit;
      }

      // Validar todas las piezas seleccionadas antes de subir archivos o iniciar la transacción
      $piezasValidadas = [];
      foreach ($piezasNormalizadas as $pItem) {
        $t = $pItem['tipo_acervo'];
        $pid = $pItem['id_pieza'];
        $pieza = PrestamosModel::obtenerDetallePieza($t, $pid);
        if (!$pieza) {
          header('Content-Type: application/json');
          echo json_encode(['status' => 404, 'msg' => "Una de las piezas seleccionadas ({$t} #{$pid}) no fue encontrada en el catálogo."]);
          exit;
        }

        $etiquetaPieza = trim((string)($pieza['codigo_interno'] ?? '')) ?: ('#' . $pid);
        $movEnCurso = PrestamosModel::getMovimientoEnCursoPieza($t, $pid);
        if ($movEnCurso) {
          $msgBloqueo = ($movEnCurso['estatus'] === 'pendiente_aprobacion')
            ? sprintf(
                'No se puede registrar el movimiento porque la pieza %s ya tiene un trámite pendiente de dictamen (Folio: %s hacia %s).',
                $etiquetaPieza,
                $movEnCurso['folio'],
                $movEnCurso['lugar_destino']
              )
            : sprintf(
                'No se puede registrar el movimiento porque la pieza %s ya se encuentra en préstamo activo (Folio: %s en %s).',
                $etiquetaPieza,
                $movEnCurso['folio'],
                $movEnCurso['lugar_destino']
              );
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 409,
            'msg'    => $msgBloqueo,
            'movimiento_en_curso' => $movEnCurso
          ]);
          exit;
        }

        $restEnCurso = PrestamosModel::getRestauracionEnCursoPieza($t, $pid, $pieza);
        if ($restEnCurso) {
          $folioRestTxt = !empty($restEnCurso['folio']) ? ' (Folio: ' . $restEnCurso['folio'] . ')' : '';
          $msgRestBloqueo = (($restEnCurso['estatus'] ?? '') === 'pendiente_revision')
            ? "No es posible prestar ni transferir la pieza {$etiquetaPieza} porque tiene una solicitud pendiente de ingreso a restauración{$folioRestTxt}."
            : "No es posible prestar ni transferir la pieza {$etiquetaPieza} porque se encuentra actualmente En Restauración{$folioRestTxt}. Debe finalizarse la restauración antes de mover la pieza.";
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 409,
            'msg'    => $msgRestBloqueo,
            'restauracion_en_curso' => $restEnCurso
          ]);
          exit;
        }

        $piezasValidadas[] = [
          'tipo_acervo' => $t,
          'id_pieza'    => $pid,
          'pieza'       => $pieza
        ];
      }

      // Validar y guardar PDFs obligatorios según tipo de movimiento:
      // - Préstamo: Formato de Salida (PDF) + Formato de Ingreso (PDF)
      // - Transferencia: únicamente Oficio de Transferencia (PDF)
      $esTransferencia = ($tipoMovimiento === 'transferencia');
      if (!isset($_FILES['archivo_oficio'])) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 400,
          'msg'    => $esTransferencia
            ? 'Debe adjuntar obligatoriamente el Oficio de Transferencia en PDF (.pdf).'
            : 'Debe adjuntar obligatoriamente el Formato de Salida en PDF (.pdf).'
        ]);
        exit;
      }
      if (!$esTransferencia && !isset($_FILES['archivo_oficio_ingreso'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el Formato de Ingreso en PDF (.pdf).']);
        exit;
      }

      $prefijoBase = ($esTransferencia ? 'tra' : 'pre') . '_' . date('Ymd');
      $nombreArchivoIngreso = null;
      try {
        $pdfSalida = $this->validarYGuardarOficioPdf(
          $_FILES['archivo_oficio'],
          ($esTransferencia ? 'oficio_transferencia_' : 'formato_salida_') . $prefijoBase,
          $esTransferencia ? 'Oficio de Transferencia' : 'Formato de Salida'
        );
        $archivosGuardados[] = $pdfSalida['ruta'];

        if (!$esTransferencia) {
          $pdfIngreso = $this->validarYGuardarOficioPdf(
            $_FILES['archivo_oficio_ingreso'],
            'formato_ingreso_' . $prefijoBase,
            'Formato de Ingreso'
          );
          $archivosGuardados[] = $pdfIngreso['ruta'];
          $nombreArchivoIngreso = $pdfIngreso['nombre'];
        }
      } catch (InvalidArgumentException $ie) {
        foreach ($archivosGuardados as $rDel) {
          if (is_file($rDel)) @unlink($rDel);
        }
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => $ie->getMessage()]);
        exit;
      }

      // Resolver IDs de museos origen y destino si aplican
      $idMuseoOrigen = isset($_POST['id_museo_origen']) && (int)$_POST['id_museo_origen'] > 0 ? (int)$_POST['id_museo_origen'] : null;
      $idMuseoDestino = isset($_POST['id_museo_destino']) && (int)$_POST['id_museo_destino'] > 0 ? (int)$_POST['id_museo_destino'] : null;

      if (!$idMuseoOrigen && !empty($lugarOrigen)) {
        $rowMO = Model::query("SELECT id_museo FROM museos WHERE nombre_museo = :nom LIMIT 1", ['nom' => $lugarOrigen]);
        if ($rowMO && isset($rowMO[0]['id_museo'])) {
          $idMuseoOrigen = (int)$rowMO[0]['id_museo'];
        }
      }

      if (!$idMuseoDestino && !empty($lugarDestino)) {
        $rowMD = Model::query("SELECT id_museo FROM museos WHERE nombre_museo = :nom LIMIT 1", ['nom' => $lugarDestino]);
        if ($rowMD && isset($rowMD[0]['id_museo'])) {
          $idMuseoDestino = (int)$rowMD[0]['id_museo'];
        }
      }

      $estatus = 'pendiente_aprobacion';
      $idUser = (int)(get_user('id') ?: (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : 1));
      $coleccionPost = isset($_POST['coleccion']) ? trim($_POST['coleccion']) : '';
      $loteMovimiento = count($piezasValidadas) > 1
        ? 'LOTE-' . date('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))
        : null;

      $db = Db::connect();
      $db->beginTransaction();

      $foliosCreados = [];
      $idsCreados = [];

      foreach ($piezasValidadas as $pv) {
        $t = $pv['tipo_acervo'];
        $pid = $pv['id_pieza'];
        $pieza = $pv['pieza'];

        $coleccion = $coleccionPost;
        if (empty($coleccion)) {
          $coleccion = $pieza['coleccion'] ?? '';
          if (empty($coleccion)) {
            if ($t === 'general') $coleccion = 'Acervo General';
            elseif ($t === 'arqueologico') $coleccion = 'Acervo Arqueológico';
            elseif ($t === 'numismatica') $coleccion = 'Acervo Numismático';
          }
        }

        $folio = PrestamosModel::generarFolio($tipoMovimiento);

        $movData = [
          'folio' => $folio,
          'lote_movimiento' => $loteMovimiento,
          'tipo_movimiento' => $tipoMovimiento,
          'tipo_acervo' => $t,
          'id_pieza' => $pid,
          'codigo_interno_pieza' => $pieza['codigo_interno'] ?? '',
          'titulo_pieza' => $pieza['titulo'] ?? ($pieza['nombre_titulo_pieza'] ?? ''),
          'coleccion' => $coleccion,
          'tipo_origen' => $tipoOrigen,
          'lugar_origen' => $lugarOrigen,
          'id_museo_origen' => $idMuseoOrigen,
          'responsable_origen' => $responsableOrigen,
          'tipo_destino' => $tipoDestino,
          'lugar_destino' => $lugarDestino,
          'id_museo_destino' => $idMuseoDestino,
          'responsable_destino' => $responsableDestino,
          'fecha_salida' => $fechaSalida,
          'fecha_devolucion_estimada' => ($tipoMovimiento === 'prestamo') ? $fechaDevolucionEstimada : null,
          'motivo' => $motivo,
          'no_oficio_autorizacion' => $noOficio,
          'archivo_oficio' => $pdfSalida['nombre'],
          'archivo_oficio_ingreso' => $nombreArchivoIngreso,
          'condiciones_entrega' => $condicionesEntrega,
          'observaciones' => $observaciones,
          'estatus' => $estatus,
          'id_usuario_registro' => $idUser
        ];

        $idMovimiento = PrestamosModel::addMovimiento($movData);
        if (!$idMovimiento) {
          throw new RuntimeException('No se pudo guardar el registro del movimiento para la pieza ' . ($pieza['codigo_interno'] ?? ('#' . $pid)) . '.');
        }

        if (!empty($coleccion)) {
          PrestamosModel::actualizarColeccionPieza($t, $pid, $coleccion);
        }

        $descAudit = sprintf(
          'Registro de %s con folio %s para la pieza %s (Origen: %s -> Destino: %s). Pendiente de aceptación por el museo destino.',
          ucfirst($tipoMovimiento),
          $folio,
          $movData['codigo_interno_pieza'],
          $lugarOrigen,
          $lugarDestino
        );
        registrar_auditoria('INSERT', 'prestamos_transferencias', $idMovimiento, $descAudit);

        $foliosCreados[] = $folio;
        $idsCreados[] = $idMovimiento;
      }

      if ($db->inTransaction()) {
        $db->commit();
      }

      $totalCreados = count($foliosCreados);
      $msgExito = $totalCreados === 1
        ? sprintf('Movimiento registrado exitosamente con folio %s en espera de aprobación por el museo de destino.', $foliosCreados[0])
        : sprintf('Se registraron %d movimientos exitosamente (Folios: %s) en espera de aprobación por el museo de destino.', $totalCreados, implode(', ', $foliosCreados));

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 201,
        'msg'    => $msgExito,
        'folio'  => $foliosCreados[0],
        'folios' => $foliosCreados,
        'id'     => $idsCreados[0],
        'ids'    => $idsCreados,
        'lote'   => $loteMovimiento
      ]);
    } catch (Throwable $e) {
      $db = Db::connect();
      if ($db->inTransaction()) {
        $db->rollBack();
      }
      foreach ($archivosGuardados as $rDel) {
        if (is_file($rDel)) {
          @unlink($rDel);
        }
      }
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al registrar movimiento: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function post_aceptar_movimiento()
  {
    if (!user_can_dictate_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para dictaminar movimientos de acervo.']);
      exit;
    }

    try {
      $idMovimiento = isset($_POST['id_movimiento']) ? (int)$_POST['id_movimiento'] : 0;
      $observaciones = isset($_POST['observaciones_dictamen']) ? trim($_POST['observaciones_dictamen']) : '';

      if ($idMovimiento <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'ID de movimiento no válido.']);
        exit;
      }

      $mov = PrestamosModel::getById($idMovimiento);
      if (!$mov) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'El movimiento especificado no existe.']);
        exit;
      }

      if ($mov['estatus'] !== 'pendiente_aprobacion') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => sprintf('El movimiento no se encuentra en espera de aprobación (Estatus actual: %s).', $mov['estatus'])]);
        exit;
      }

      if (!user_can_dictate_movement($mov)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 403, 'msg' => 'No tiene autorización para dictaminar este movimiento. Solo el administrador asignado al museo de destino o el Super Administrador pueden aceptar el movimiento.']);
        exit;
      }

      // Verificar que no exista otro préstamo activo simultáneo para esta misma pieza
      $otroEnCurso = PrestamosModel::getMovimientoEnCursoPieza($mov['tipo_acervo'], $mov['id_pieza'], $idMovimiento);
      if ($otroEnCurso && $otroEnCurso['estatus'] === 'activo') {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 409,
          'msg' => sprintf(
            'No es posible aceptar este movimiento porque la pieza ya cuenta con un préstamo activo vigente (Folio: %s en %s). Debe registrarse la devolución previa antes de autorizar un nuevo traslado.',
            $otroEnCurso['folio'],
            $otroEnCurso['lugar_destino']
          )
        ]);
        exit;
      }

      // Verificar que la pieza no se encuentre en restauración
      $restEnCursoAcept = PrestamosModel::getRestauracionEnCursoPieza($mov['tipo_acervo'], $mov['id_pieza']);
      if ($restEnCursoAcept) {
        $folioRestTxt = !empty($restEnCursoAcept['folio']) ? ' (Folio: ' . $restEnCursoAcept['folio'] . ')' : '';
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 409,
          'msg'    => 'No es posible aceptar este movimiento porque la pieza se encuentra actualmente En Restauración' . $folioRestTxt . '. Debe finalizarse la restauración antes de autorizar préstamos o transferencias.'
        ]);
        exit;
      }

      $idUser = (int)(get_user('id') ?: (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : 1));
      $tipoMovimiento = $mov['tipo_movimiento'];
      $nuevoEstatus = ($tipoMovimiento === 'transferencia') ? 'completada' : 'activo';

      $db = Db::connect();
      $db->beginTransaction();

      // Actualizar ubicación física de la pieza ahora que ha sido formalmente aceptada
      if ($tipoMovimiento === 'transferencia') {
        $nuevaUbicacion = $mov['lugar_destino'];
      } else {
        $nuevaUbicacion = sprintf('En préstamo en: %s (Folio: %s)', $mov['lugar_destino'], $mov['folio']);
      }
      PrestamosModel::actualizarUbicacionPieza($mov['tipo_acervo'], $mov['id_pieza'], $nuevaUbicacion);
      if (!empty($mov['coleccion'])) {
        PrestamosModel::actualizarColeccionPieza($mov['tipo_acervo'], $mov['id_pieza'], $mov['coleccion']);
      }

      $obsFinal = $mov['observaciones'] ?? '';
      if (!empty($observaciones)) {
        $obsFinal = trim($obsFinal . "\n[Aceptado " . date('d/m/Y H:i') . "]: " . $observaciones);
      }

      $updateData = [
        'estatus' => $nuevoEstatus,
        'id_usuario_dictamen' => $idUser,
        'fecha_dictamen' => date('Y-m-d H:i:s'),
        'observaciones_dictamen' => $observaciones,
        'observaciones' => $obsFinal
      ];

      PrestamosModel::updateMovimiento($idMovimiento, $updateData);

      // Auditoría
      $descAudit = sprintf(
        'Aceptación de %s con folio %s por sede destino %s. Estatus actualizado a %s y pieza reubicada en %s',
        $tipoMovimiento,
        $mov['folio'],
        $mov['lugar_destino'],
        $nuevoEstatus,
        $nuevaUbicacion
      );
      registrar_auditoria('UPDATE', 'prestamos_transferencias', $idMovimiento, $descAudit);

      if ($db->inTransaction()) {
        $db->commit();
      }

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => sprintf('Movimiento %s aceptado exitosamente. La pieza ha sido incorporada a la sede de destino.', $mov['folio']),
        'estatus' => $nuevoEstatus
      ]);
    } catch (Throwable $e) {
      $db = Db::connect();
      if ($db->inTransaction()) {
        $db->rollBack();
      }
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al aceptar movimiento: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function post_declinar_movimiento()
  {
    if (!user_can_dictate_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para dictaminar movimientos de acervo.']);
      exit;
    }

    try {
      $idMovimiento = isset($_POST['id_movimiento']) ? (int)$_POST['id_movimiento'] : 0;
      $motivoDeclinacion = isset($_POST['motivo_declinacion']) ? trim($_POST['motivo_declinacion']) : '';
      $observaciones = isset($_POST['observaciones_dictamen']) ? trim($_POST['observaciones_dictamen']) : '';

      if ($idMovimiento <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'ID de movimiento no válido.']);
        exit;
      }

      if (empty($motivoDeclinacion)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'El motivo o justificación de la declinación es obligatorio.']);
        exit;
      }

      $mov = PrestamosModel::getById($idMovimiento);
      if (!$mov) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'El movimiento especificado no existe.']);
        exit;
      }

      if ($mov['estatus'] !== 'pendiente_aprobacion') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => sprintf('El movimiento no se encuentra en espera de aprobación (Estatus actual: %s).', $mov['estatus'])]);
        exit;
      }

      if (!user_can_dictate_movement($mov)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 403, 'msg' => 'No tiene autorización para dictaminar este movimiento. Solo el administrador asignado al museo de destino o el Super Administrador pueden declinar el movimiento.']);
        exit;
      }

      $idUser = (int)(get_user('id') ?: (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : 1));

      // La pieza no se traslada, permanece en origen
      $obsFinal = $mov['observaciones'] ?? '';
      $obsFinal = trim($obsFinal . "\n[Declinado " . date('d/m/Y H:i') . "]: Motivo: " . $motivoDeclinacion);
      if (!empty($observaciones)) {
        $obsFinal .= " | Observaciones: " . $observaciones;
      }

      $updateData = [
        'estatus' => 'declinado',
        'id_usuario_dictamen' => $idUser,
        'fecha_dictamen' => date('Y-m-d H:i:s'),
        'motivo_declinacion' => $motivoDeclinacion,
        'observaciones_dictamen' => $observaciones,
        'observaciones' => $obsFinal
      ];

      PrestamosModel::updateMovimiento($idMovimiento, $updateData);

      // Auditoría
      $descAudit = sprintf(
        'Declinación de %s con folio %s por sede destino %s. Motivo: %s',
        $mov['tipo_movimiento'],
        $mov['folio'],
        $mov['lugar_destino'],
        $motivoDeclinacion
      );
      registrar_auditoria('UPDATE', 'prestamos_transferencias', $idMovimiento, $descAudit);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => sprintf('El movimiento %s ha sido declinado debidamente. La pieza permanece en su sede de origen.', $mov['folio']),
        'estatus' => 'declinado'
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al declinar movimiento: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function post_devolver_prestamo()
  {
    if (!user_can_return_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para registrar devoluciones de préstamos.']);
      exit;
    }

    try {
      $idMovimiento = isset($_POST['id_movimiento']) ? (int)$_POST['id_movimiento'] : 0;
      $fechaDevolucion = isset($_POST['fecha_devolucion_real']) ? trim($_POST['fecha_devolucion_real']) : date('Y-m-d H:i:s');
      $lugarDevolucion = isset($_POST['lugar_devolucion']) ? trim($_POST['lugar_devolucion']) : '';
      $noOficioDevolucion = isset($_POST['no_oficio_devolucion']) ? trim($_POST['no_oficio_devolucion']) : null;
      $condicionesDevolucion = isset($_POST['condiciones_devolucion']) ? trim($_POST['condiciones_devolucion']) : '';
      $observacionesDevolucion = isset($_POST['observaciones_devolucion']) ? trim($_POST['observaciones_devolucion']) : '';

      // Permitir devolver 1 o varias piezas que fueron prestadas con los mismos formatos de salida e ingreso
      $idsSolicitados = [];
      if (!empty($_POST['ids_movimientos'])) {
        $rawIds = is_string($_POST['ids_movimientos'])
          ? json_decode($_POST['ids_movimientos'], true)
          : $_POST['ids_movimientos'];
        if (is_array($rawIds)) {
          foreach ($rawIds as $rid) {
            $intId = (int)$rid;
            if ($intId > 0 && !in_array($intId, $idsSolicitados, true)) {
              $idsSolicitados[] = $intId;
            }
          }
        }
      }
      if (empty($idsSolicitados) && $idMovimiento > 0) {
        $idsSolicitados[] = $idMovimiento;
      }

      if (empty($idsSolicitados)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe seleccionar al menos un préstamo válido para devolver.']);
        exit;
      }

      // Cargar movimiento base para validar pertenencia al mismo lote/formatos
      $idBase = $idMovimiento > 0 ? $idMovimiento : $idsSolicitados[0];
      $movBase = PrestamosModel::getById($idBase);
      if (!$movBase) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'El movimiento especificado no existe.']);
        exit;
      }

      $movimientosADevolver = [];
      foreach ($idsSolicitados as $mid) {
        $m = ($mid === (int)$movBase['id_movimiento']) ? $movBase : PrestamosModel::getById($mid);
        if (!$m) {
          header('Content-Type: application/json');
          echo json_encode(['status' => 404, 'msg' => 'Uno de los movimientos seleccionados (ID #' . $mid . ') no existe.']);
          exit;
        }
        if ($m['tipo_movimiento'] !== 'prestamo') {
          header('Content-Type: application/json');
          echo json_encode(['status' => 400, 'msg' => 'Solo los préstamos temporales admiten registro de devolución (Folio: ' . $m['folio'] . ').']);
          exit;
        }
        if ($m['estatus'] !== 'activo') {
          header('Content-Type: application/json');
          echo json_encode(['status' => 400, 'msg' => 'El préstamo ' . $m['folio'] . ' ya no se encuentra en estatus activo.']);
          exit;
        }
        if (!user_can_return_movement($m)) {
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 403,
            'msg' => 'Acceso denegado. La devolución del folio ' . $m['folio'] . ' solo puede ser registrada por la sede de destino (' . ($m['lugar_destino'] ?? 'receptor') . '), no por la sede de origen.'
          ]);
          exit;
        }
        if (count($idsSolicitados) > 1 && !PrestamosModel::pertenecenAlMismoLoteFormatos($movBase, $m)) {
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 400,
            'msg' => 'Solo se pueden devolver de forma conjunta piezas que fueron prestadas con los mismos formatos de salida e ingreso (Folio incompatible: ' . $m['folio'] . ').'
          ]);
          exit;
        }
        $movimientosADevolver[] = $m;
      }

      // Validar que la fecha real de devolución no sea anterior a la fecha de salida de ninguna pieza seleccionada
      $fechaDevDia = substr($fechaDevolucion, 0, 10);
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDevDia)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe indicar una fecha real de devolución válida.']);
        exit;
      }
      foreach ($movimientosADevolver as $m) {
        $fechaSalidaDia = !empty($m['fecha_salida']) ? substr((string)$m['fecha_salida'], 0, 10) : '';
        if ($fechaSalidaDia !== '' && $fechaDevDia < $fechaSalidaDia) {
          header('Content-Type: application/json');
          echo json_encode([
            'status' => 400,
            'msg' => 'La fecha real de devolución no puede ser anterior a la fecha de salida del préstamo ' . $m['folio'] . ' (' . date('d/m/Y', strtotime($fechaSalidaDia)) . ').'
          ]);
          exit;
        }
      }

      // Validar y guardar AMBOS PDFs obligatorios de devolución (Formato de Salida y Formato de Ingreso)
      $archivosDevGuardados = [];
      if (!isset($_FILES['archivo_oficio_devolucion'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el Formato de Salida de devolución en formato PDF (.pdf).']);
        exit;
      }
      if (!isset($_FILES['archivo_oficio_devolucion_ingreso'])) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el Formato de Ingreso de devolución en formato PDF (.pdf).']);
        exit;
      }

      $folioLimpioDev = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$movimientosADevolver[0]['folio']);
      $prefijoLote = count($movimientosADevolver) > 1 ? 'lote_' : '';
      try {
        $pdfDevSalida = $this->validarYGuardarOficioPdf(
          $_FILES['archivo_oficio_devolucion'],
          'devolucion_salida_' . $prefijoLote . $folioLimpioDev,
          'Formato de Salida (Devolución)'
        );
        $archivosDevGuardados[] = $pdfDevSalida['ruta'];

        $pdfDevIngreso = $this->validarYGuardarOficioPdf(
          $_FILES['archivo_oficio_devolucion_ingreso'],
          'devolucion_ingreso_' . $prefijoLote . $folioLimpioDev,
          'Formato de Ingreso (Devolución)'
        );
        $archivosDevGuardados[] = $pdfDevIngreso['ruta'];
      } catch (InvalidArgumentException $ie) {
        foreach ($archivosDevGuardados as $rDel) {
          if (is_file($rDel)) @unlink($rDel);
        }
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => $ie->getMessage()]);
        exit;
      }

      $idUser = (int)(get_user('id') ?: (isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : 1));
      $marcaTiempoDev = date('d/m/Y H:i');

      $db = Db::connect();
      $db->beginTransaction();

      $foliosDevueltos = [];
      $lugaresRetorno = [];

      foreach ($movimientosADevolver as $m) {
        $mid = (int)$m['id_movimiento'];
        // El lugar de reincorporación es inmutable y corresponde forzosamente a la sede de origen de la pieza
        $lugarDevMov = !empty($m['lugar_origen']) ? $m['lugar_origen'] : (!empty($lugarDevolucion) ? $lugarDevolucion : 'Sede de Origen');

        $obsFinal = $m['observaciones'] ?? '';
        if (!empty($observacionesDevolucion)) {
          $obsFinal = trim($obsFinal . "\n[Devolución " . $marcaTiempoDev . "]: " . $observacionesDevolucion);
        }

        $updateData = [
          'estatus' => 'devuelto',
          'fecha_devolucion_real' => $fechaDevolucion,
          'lugar_devolucion' => $lugarDevMov,
          'no_oficio_devolucion' => !empty($noOficioDevolucion) ? $noOficioDevolucion : null,
          'archivo_oficio_devolucion' => $pdfDevSalida['nombre'],
          'archivo_oficio_devolucion_ingreso' => $pdfDevIngreso['nombre'],
          'condiciones_devolucion' => $condicionesDevolucion,
          'observaciones' => $obsFinal,
          'id_usuario_devolucion' => $idUser
        ];

        PrestamosModel::updateMovimiento($mid, $updateData);

        // Reincorporar pieza a su ubicación de retorno
        PrestamosModel::actualizarUbicacionPieza($m['tipo_acervo'], $m['id_pieza'], $lugarDevMov);

        // Auditoría
        $descAudit = sprintf(
          'Devolución de préstamo registrada para folio %s. Pieza %s reincorporada en %s (Salida: %s | Ingreso: %s)',
          $m['folio'],
          $m['codigo_interno_pieza'],
          $lugarDevMov,
          $pdfDevSalida['nombre'],
          $pdfDevIngreso['nombre']
        );
        registrar_auditoria('UPDATE', 'prestamos_transferencias', $mid, $descAudit);

        $foliosDevueltos[] = $m['folio'];
        $lugaresRetorno[$lugarDevMov] = true;
      }

      if ($db->inTransaction()) {
        $db->commit();
      }

      $totalDevueltas = count($foliosDevueltos);
      $lugaresTxt = implode(', ', array_keys($lugaresRetorno));
      $msgExito = $totalDevueltas === 1
        ? sprintf('Devolución del préstamo %s registrada exitosamente. La pieza ha sido reincorporada a %s.', $foliosDevueltos[0], $lugaresTxt)
        : sprintf('Devolución múltiple registrada exitosamente para %d piezas (Folios: %s). Las piezas han sido reincorporadas a %s.', $totalDevueltas, implode(', ', $foliosDevueltos), $lugaresTxt);

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg'    => $msgExito,
        'folios' => $foliosDevueltos,
        'total'  => $totalDevueltas
      ]);
    } catch (Throwable $e) {
      $db = Db::connect();
      if ($db->inTransaction()) {
        $db->rollBack();
      }
      if (!empty($archivosDevGuardados)) {
        foreach ($archivosDevGuardados as $rDel) {
          if (is_file($rDel)) @unlink($rDel);
        }
      }
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al registrar devolución: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function get_detalle_movimiento()
  {
    if (!user_can_view_movimientos_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado']);
      exit;
    }

    try {
      $id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
      if ($id <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'ID no válido']);
        exit;
      }

      $mov = PrestamosModel::getById($id);
      if (!$mov) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'Movimiento no encontrado']);
        exit;
      }

      // Restricción para administradores que no sean super administradores: solo ver movimientos de su museo asignado
      if (!is_super_admin()) {
        $userMuseumId = get_user_museum_id();
        $userMuseumName = get_user_museum_name();
        $matchesMuseum = false;

        if (!empty($userMuseumId)) {
          if ((int)($mov['id_museo_origen'] ?? 0) === (int)$userMuseumId || (int)($mov['id_museo_destino'] ?? 0) === (int)$userMuseumId) {
            $matchesMuseum = true;
          }
        }

        if (!$matchesMuseum && !empty($userMuseumName)) {
          $orig = trim((string)($mov['lugar_origen'] ?? ''));
          $dest = trim((string)($mov['lugar_destino'] ?? ''));
          if (mb_stripos($orig, $userMuseumName) !== false || mb_stripos($dest, $userMuseumName) !== false) {
            $matchesMuseum = true;
          }
        }

        if (!$matchesMuseum) {
          header('Content-Type: application/json');
          echo json_encode(['status' => 403, 'msg' => 'No tiene autorización para consultar este movimiento fuera de su museo asignado.']);
          exit;
        }
      }

      // Incluir préstamos activos del mismo lote/formatos (para devolución conjunta)
      $mov['piezas_lote_activas'] = ($mov['tipo_movimiento'] === 'prestamo' && $mov['estatus'] === 'activo')
        ? PrestamosModel::getPrestamosMismoLoteActivos($mov)
        : [];

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data' => $mov
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al obtener detalle del movimiento: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  public function post_cancelar_movimiento()
  {
    if (!user_can_cancel_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para cancelar movimientos de obra.']);
      exit;
    }

    try {
      $id = isset($_POST['id_movimiento']) ? (int)$_POST['id_movimiento'] : 0;
      $motivoCancelacion = isset($_POST['motivo_cancelacion']) ? trim($_POST['motivo_cancelacion']) : '';

      if ($id <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'ID no válido']);
        exit;
      }

      $mov = PrestamosModel::getById($id);
      if (!$mov) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'Movimiento no encontrado']);
        exit;
      }

      // Restricción para administradores que no sean super administradores: solo ver movimientos de su museo asignado
      if (!is_super_admin()) {
        $userMuseumId = get_user_museum_id();
        $userMuseumName = get_user_museum_name();
        $matchesMuseum = false;

        if (!empty($userMuseumId)) {
          if ((int)($mov['id_museo_origen'] ?? 0) === (int)$userMuseumId || (int)($mov['id_museo_destino'] ?? 0) === (int)$userMuseumId) {
            $matchesMuseum = true;
          }
        }

        if (!$matchesMuseum && !empty($userMuseumName)) {
          $orig = trim((string)($mov['lugar_origen'] ?? ''));
          $dest = trim((string)($mov['lugar_destino'] ?? ''));
          if (mb_stripos($orig, $userMuseumName) !== false || mb_stripos($dest, $userMuseumName) !== false) {
            $matchesMuseum = true;
          }
        }

        if (!$matchesMuseum) {
          header('Content-Type: application/json');
          echo json_encode(['status' => 403, 'msg' => 'No tiene autorización para cancelar este movimiento fuera de su museo asignado.']);
          exit;
        }
      }

      if ($mov['estatus'] === 'cancelado') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'El movimiento ya se encuentra cancelado.']);
        exit;
      }

      if ($mov['estatus'] === 'activo' && !is_super_admin()) {
        header('Content-Type: application/json');
        echo json_encode([
          'status' => 403,
          'msg' => 'No es posible cancelar un movimiento que ya fue aceptado. Solo un Super Administrador puede cancelar un préstamo activo.'
        ]);
        exit;
      }

      if (!in_array($mov['estatus'], ['activo', 'pendiente_aprobacion'], true)) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Solo es posible cancelar movimientos pendientes de aprobación (o activos únicamente por un Super Administrador).']);
        exit;
      }

      $obs = $mov['observaciones'] ?? '';
      $obs = trim($obs . "\n[Cancelado el " . date('d/m/Y H:i') . "]: " . $motivoCancelacion);

      PrestamosModel::updateMovimiento($id, [
        'estatus' => 'cancelado',
        'observaciones' => $obs
      ]);

      // Revertir ubicación de la pieza a lugar_origen
      PrestamosModel::actualizarUbicacionPieza($mov['tipo_acervo'], $mov['id_pieza'], $mov['lugar_origen']);

      registrar_auditoria('UPDATE', 'prestamos_transferencias', $id, sprintf('Cancelación del movimiento folio %s. Ubicación revertida a %s', $mov['folio'], $mov['lugar_origen']));

      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'msg' => 'Movimiento cancelado exitosamente. La ubicación de la pieza fue revertida a su origen.'
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg' => 'Error al cancelar movimiento: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  /**
   * Endpoint AJAX para obtener el resumen consolidado de colecciones y recuento de piezas
   */
  public function get_resumen_colecciones_piezas()
  {
    if (!user_can_view_colecciones_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para explorar colecciones y piezas.']);
      exit;
    }

    try {
      $data = PrestamosModel::getResumenColeccionesConPiezas();
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 200,
        'data'   => $data
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg'    => 'Error al obtener el resumen de colecciones: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  /**
   * Endpoint AJAX para obtener las piezas paginadas de una colección seleccionada
   */
  public function get_piezas_coleccion_data()
  {
    if (!user_can_view_colecciones_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para explorar colecciones y piezas.']);
      exit;
    }

    try {
      $coleccion = isset($_REQUEST['coleccion']) ? trim((string)$_REQUEST['coleccion']) : '__todas__';
      $tipoAcervo = isset($_REQUEST['tipo_acervo']) ? trim((string)$_REQUEST['tipo_acervo']) : 'todos';
      $search = isset($_REQUEST['search']) ? trim((string)$_REQUEST['search']) : '';
      $page = isset($_REQUEST['page']) ? (int)$_REQUEST['page'] : 1;
      $perPage = isset($_REQUEST['per_page']) ? (int)$_REQUEST['per_page'] : 12;

      if ($coleccion === '') {
        $coleccion = '__todas__';
      }

      $result = PrestamosModel::getPiezasPorColeccion($coleccion, $tipoAcervo, $search, $page, $perPage);

      header('Content-Type: application/json');
      echo json_encode([
        'status'    => 200,
        'coleccion' => $coleccion,
        'data'      => $result
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg'    => 'Error al cargar piezas de la colección: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  /**
   * Endpoint AJAX para consultar la ficha técnica y antecedentes de una pieza cultural
   */
  public function get_detalle_pieza_acervo()
  {
    if (!user_can_view_colecciones_prestamos()) {
      header('Content-Type: application/json');
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado. No cuenta con permisos para consultar fichas de colecciones.']);
      exit;
    }

    try {
      $tipoAcervo = isset($_REQUEST['tipo_acervo']) ? trim((string)$_REQUEST['tipo_acervo']) : '';
      $idPieza = isset($_REQUEST['id_pieza']) ? (int)$_REQUEST['id_pieza'] : 0;

      if (empty($tipoAcervo) || $idPieza <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 400, 'msg' => 'Parámetros insuficientes']);
        exit;
      }

      $pieza = PrestamosModel::obtenerDetallePieza($tipoAcervo, $idPieza);
      if (!$pieza) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 404, 'msg' => 'Pieza no encontrada en el catálogo']);
        exit;
      }

      $pieza['tipo_acervo'] = $tipoAcervo;
      $pieza['id_pieza'] = $idPieza;
      $pieza['fotografia_url'] = !empty($pieza['fotografia']) ? 'assets/uploads/' . $pieza['fotografia'] : '';
      $pieza['origen_detectado'] = PrestamosModel::resolverOrigenPieza($pieza['ubicacion_fisica'] ?? '', $tipoAcervo, $idPieza);
      $pieza['movimiento_en_curso'] = PrestamosModel::getMovimientoEnCursoPieza($tipoAcervo, $idPieza);
      $pieza['restauracion_en_curso'] = PrestamosModel::getRestauracionEnCursoPieza($tipoAcervo, $idPieza, $pieza);
      $pieza['disponible_para_movimiento'] = ($pieza['movimiento_en_curso'] === null && $pieza['restauracion_en_curso'] === null);

      // Consultar historial de movimientos en prestamos_transferencias
      $db = Db::connect();
      $stmtHist = $db->prepare("
        SELECT id_movimiento, folio, tipo_movimiento, fecha_salida, fecha_devolucion_estimada, 
               lugar_origen, lugar_destino, estatus, motivo
        FROM prestamos_transferencias
        WHERE tipo_acervo = :t AND id_pieza = :id
        ORDER BY id_movimiento DESC
        LIMIT 10
      ");
      $stmtHist->execute(['t' => $tipoAcervo, 'id' => $idPieza]);
      $historial = $stmtHist->fetchAll(PDO::FETCH_ASSOC);

      header('Content-Type: application/json');
      echo json_encode([
        'status'    => 200,
        'data'      => $pieza,
        'historial' => $historial
      ]);
    } catch (Throwable $e) {
      header('Content-Type: application/json');
      echo json_encode([
        'status' => 500,
        'msg'    => 'Error al obtener ficha de la pieza: ' . $e->getMessage()
      ]);
    }
    exit;
  }

  /**
   * Vista principal del módulo de Importación Masiva de Acervo Cultural
   */
  public function importar()
  {
    $this->check_user_permission('importar_acervo');

    $this->addToData('es_super_admin', is_super_admin());
    $this->addToData('user_museum_id', get_user_museum_id());
    $this->addToData('user_museum_name', get_user_museum_name());
    $this->addToData('museos_opciones', obtenerOpcionesMuseos());

    $this->setTitle('Importación Masiva de Acervo Cultural');
    $this->setView('importar/importar');
    $this->render();
  }

  /**
   * Alias de ruta para admin/importar_acervo
   */
  public function importar_acervo()
  {
    $this->importar();
  }

  /**
   * Descarga la plantilla oficial en Excel (.xlsx) o CSV (.csv) para el acervo seleccionado
   */
  public function descargar_plantilla_importacion()
  {
    $this->check_user_permission('importar_acervo');

    $tipo = isset($_GET['tipo']) ? trim((string)$_GET['tipo']) : 'general';
    $formato = isset($_GET['formato']) ? trim((string)$_GET['formato']) : 'xlsx';

    require_once CLASSES . 'AcervoImportador.php';
    AcervoImportador::generarPlantilla($tipo, $formato);
    exit;
  }

  /**
   * Procesa la importación masiva vía AJAX multipart/form-data
   */
  public function post_importar_acervo()
  {
    $this->check_user_permission('importar_acervo');

    header('Content-Type: application/json; charset=UTF-8');

    // Validación de Token CSRF
    if (!check_csrf()) {
      echo json_encode([
        'status' => false,
        'msg'    => 'Token CSRF inválido o sesión expirada. Por favor recargue la página.'
      ]);
      exit;
    }

    if (!isset($_FILES['archivo_acervo'])) {
      echo json_encode([
        'status' => false,
        'msg'    => 'No se recibió ningún archivo para procesar.'
      ]);
      exit;
    }

    $tipoAcervo = isset($_POST['tipo_acervo']) ? trim((string)$_POST['tipo_acervo']) : 'general';
    $manejoDuplicados = isset($_POST['manejo_duplicados']) ? trim((string)$_POST['manejo_duplicados']) : 'skip';
    $autoAprobar = !empty($_POST['auto_aprobar']) && (is_super_admin() || user_can_dictate_acervo());

    $opciones = [
      'manejo_duplicados'    => $manejoDuplicados,
      'auto_aprobar'         => $autoAprobar,
      'id_usuario'           => get_user_id(),
      'id_museo_usuario'     => get_user_museum_id(),
      'museo_usuario_nombre' => get_user_museum_name(),
      'es_super_admin'       => is_super_admin()
    ];

    require_once CLASSES . 'AcervoImportador.php';
    $resultado = AcervoImportador::procesarImportacion($_FILES['archivo_acervo'], $tipoAcervo, $opciones);

    echo json_encode($resultado);
    exit;
  }

  // =========================================================================
  // MÓDULO DE RESTAURACIÓN DE ACERVO (HISTORIAL Y BITÁCORA DE OBSERVACIONES)
  // =========================================================================

  public function restauracion()
  {
    if (!user_can_access_restauracion()) {
      Flasher::error('Acceso denegado. No cuenta con permisos para consultar el módulo de restauración.');
      Redirect::to(user_can_view_acervo() ? 'admin/acervo' : 'admin');
      exit;
    }

    $estadosConservacion = obtenerOpcionesEstadoConservacion();
    // Excluir "En Restauración" de las opciones de cierre
    $estadosFinalizacion = [];
    foreach ($estadosConservacion as $val => $label) {
      $norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim((string)$val), 'UTF-8'));
      if ($norm !== 'en restauracion') {
        $estadosFinalizacion[$val] = $label;
      }
    }

    $canRegistrar = user_can_register_restauracion();
    $canNotas     = user_can_add_notas_restauracion();
    $canFinalizar = user_can_finish_restauracion();
    $canCancelar  = user_can_cancel_restauracion();
    $canGestionar = $canRegistrar || $canNotas || $canFinalizar || $canCancelar;

    $this->setTitle('Restauración de Acervo');
    $this->addToData('slug', 'restauracion');
    $this->addToData('can_gestionar', $canGestionar);
    $this->addToData('can_registrar_restauracion', $canRegistrar);
    $this->addToData('can_notas_restauracion', $canNotas);
    $this->addToData('can_finalizar_restauracion', $canFinalizar);
    $this->addToData('can_cancelar_restauracion', $canCancelar);
    $this->addToData('estados_finalizacion', $estadosFinalizacion);
    $this->addToData('is_super_admin', is_super_admin());
    $this->addToData('user_museum_name', get_user_museum_name());
    $this->setView('restauracion/restauracion');
    $this->render();
  }

  public function get_restauracion_data()
  {
    header('Content-Type: application/json');
    if (!user_can_access_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $filtros = [
        'tipo_acervo'          => isset($_REQUEST['tipo_acervo']) ? trim((string)$_REQUEST['tipo_acervo']) : 'todos',
        'estatus'              => isset($_REQUEST['estatus']) ? trim((string)$_REQUEST['estatus']) : 'todos',
        'search'               => isset($_REQUEST['search']) ? trim((string)$_REQUEST['search']) : '',
        'es_super_admin'       => is_super_admin(),
        'nombre_museo_usuario' => get_user_museum_name()
      ];
      $page = isset($_REQUEST['page']) ? max(1, (int)$_REQUEST['page']) : 1;
      $perPage = isset($_REQUEST['per_page']) ? max(5, min(100, (int)$_REQUEST['per_page'])) : 15;

      $res = RestauracionModel::getHistorial($filtros, $page, $perPage);
      echo json_encode([
        'status'      => 200,
        'data'        => $res['data'],
        'kpis'        => $res['kpis'],
        'total'       => $res['total'],
        'page'        => $res['page'],
        'per_page'    => $res['per_page'],
        'total_pages' => $res['total_pages']
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 500, 'msg' => 'Error al consultar historial de restauración: ' . $e->getMessage()]);
    }
    exit;
  }

  public function get_restauracion_detalle()
  {
    header('Content-Type: application/json');
    if (!user_can_access_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado.']);
      exit;
    }

    try {
      $id = isset($_REQUEST['id_restauracion']) ? (int)$_REQUEST['id_restauracion'] : (isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0);
      if ($id <= 0) {
        echo json_encode(['status' => 400, 'msg' => 'ID de restauración inválido.']);
        exit;
      }

      require_once APP . 'models/restauracionModel.php';
      $detalle = RestauracionModel::getDetalle($id);
      if (!$detalle) {
        echo json_encode(['status' => 404, 'msg' => 'Registro de restauración no encontrado.']);
        exit;
      }

      echo json_encode(['status' => 200, 'data' => $detalle]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 500, 'msg' => 'Error al consultar el detalle: ' . $e->getMessage()]);
    }
    exit;
  }

  public function buscar_piezas_para_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_register_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'Acceso denegado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $q = isset($_REQUEST['q']) ? trim((string)$_REQUEST['q']) : '';
      $tipo = isset($_REQUEST['tipo_acervo']) ? trim((string)$_REQUEST['tipo_acervo']) : 'todos';
      $limit = isset($_REQUEST['limit']) ? (int)$_REQUEST['limit'] : 20;

      $piezas = RestauracionModel::buscarPiezasParaRestauracion(
        $q,
        $tipo,
        $limit,
        is_super_admin(),
        get_user_museum_name()
      );
      echo json_encode(['status' => 200, 'data' => $piezas]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 500, 'msg' => 'Error al buscar piezas: ' . $e->getMessage()]);
    }
    exit;
  }

  public function post_crear_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_register_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'No cuenta con permisos para enviar piezas a restauración.']);
      exit;
    }

    if (!Csrf::validate($_POST['csrf'] ?? null)) {
      echo json_encode(['status' => 403, 'msg' => 'Token de seguridad inválido o expirado. Recargue la página e intente de nuevo.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $tipoAcervo = trim((string)($_POST['tipo_acervo'] ?? ''));
      $idPieza = (int)($_POST['id_pieza'] ?? 0);
      $responsable = trim((string)($_POST['responsable_restauracion'] ?? ''));
      $fechaEstimada = trim((string)($_POST['fecha_estimada_fin'] ?? ''));
      $motivo = trim((string)($_POST['motivo_ingreso'] ?? ''));

      if (!in_array($tipoAcervo, ['general', 'arqueologico', 'numismatica'], true) || $idPieza <= 0) {
        echo json_encode(['status' => 400, 'msg' => 'Debe seleccionar una pieza válida del catálogo.']);
        exit;
      }

      $pieza = RestauracionModel::obtenerDetallePieza($tipoAcervo, $idPieza);
      if (!$pieza) {
        echo json_encode(['status' => 404, 'msg' => 'La pieza seleccionada no existe.']);
        exit;
      }

      if (!$this->check_museo_tenancy($pieza)) {
        echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: no puede enviar a restauración piezas de otro recinto cultural.']);
        exit;
      }

      if (!isset($_FILES['documento_pdf']) || $_FILES['documento_pdf']['error'] === UPLOAD_ERR_NO_FILE) {
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF (.pdf).']);
        exit;
      }
      $documentoPdf = procesar_documento_pdf_seguro($_FILES['documento_pdf'], 'documentos_restauracion');

      $creado = RestauracionModel::crearSolicitudParaRevision([
        'tipo_acervo'              => $tipoAcervo,
        'id_pieza'                 => $idPieza,
        'responsable_restauracion' => $responsable,
        'fecha_estimada_fin'       => $fechaEstimada,
        'motivo_ingreso'           => $motivo,
        'documento_pdf'            => $documentoPdf
      ]);

      $meta = RestauracionModel::getTablaMeta($tipoAcervo);
      registrar_auditoria(
        'RESTAURACION_SOLICITUD',
        'restauracion_historial',
        $creado['id_restauracion'],
        'Solicitud de restauración (' . $creado['folio'] . ') enviada a Revisión de Acervo para pieza ' . ($pieza['codigo_interno'] ?? '#' . $idPieza),
        $meta ? $meta['id_modulo'] : null
      );

      echo json_encode([
        'status'          => 200,
        'msg'             => 'Solicitud ' . $creado['folio'] . ' enviada a Revisión de Acervo. La pieza pasará a "En Restauración" una vez que sea autorizada.',
        'id_restauracion' => $creado['id_restauracion'],
        'folio'           => $creado['folio']
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 400, 'msg' => $e->getMessage()]);
    }
    exit;
  }

  public function post_agregar_nota_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_add_notas_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'No cuenta con permisos para registrar notas u observaciones en restauración.']);
      exit;
    }

    if (!Csrf::validate($_POST['csrf'] ?? null)) {
      echo json_encode(['status' => 403, 'msg' => 'Token de seguridad inválido o expirado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $idRest = (int)($_POST['id_restauracion'] ?? 0);
      $tipoNota = trim((string)($_POST['tipo_nota'] ?? 'observacion'));
      $nota = trim((string)($_POST['nota'] ?? ''));

      if ($idRest <= 0 || $nota === '') {
        echo json_encode(['status' => 400, 'msg' => 'Escriba una observación o nota válida.']);
        exit;
      }

      $detalle = RestauracionModel::getDetalle($idRest);
      if (!$detalle) {
        echo json_encode(['status' => 404, 'msg' => 'Registro de restauración no encontrado.']);
        exit;
      }

      if (($detalle['estatus'] ?? '') === 'pendiente_revision') {
        echo json_encode(['status' => 400, 'msg' => 'No es posible agregar notas ni observaciones mientras la solicitud esté pendiente de autorización en Revisión de Acervo.']);
        exit;
      }

      if (RestauracionModel::requiereDatosIngreso($detalle)) {
        echo json_encode(['status' => 400, 'msg' => 'Primero debe completar los datos iniciales de restauración (Responsable/Taller y Fecha estimada de conclusión) antes de registrar notas u observaciones.']);
        exit;
      }

      if (!empty($detalle['pieza_actual']) && !$this->check_museo_tenancy($detalle['pieza_actual'])) {
        echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: no puede comentar piezas de otro recinto cultural.']);
        exit;
      }

      $documentoPdf = null;
      if (isset($_FILES['documento_pdf']) && $_FILES['documento_pdf']['error'] !== UPLOAD_ERR_NO_FILE) {
        $documentoPdf = procesar_documento_pdf_seguro($_FILES['documento_pdf'], 'documentos_restauracion');
      }

      $idNota = RestauracionModel::agregarNota($idRest, $nota, $tipoNota, null, null, $documentoPdf);
      $meta = RestauracionModel::getTablaMeta($detalle['tipo_acervo']);
      registrar_auditoria(
        'RESTAURACION_NOTA',
        'restauracion_notas',
        $idNota,
        'Nota (' . $tipoNota . ') en restauración ' . $detalle['folio'],
        $meta ? $meta['id_modulo'] : null
      );

      $actualizado = RestauracionModel::getDetalle($idRest);
      echo json_encode([
        'status' => 200,
        'msg'    => 'Observación registrada correctamente en la bitácora.',
        'data'   => $actualizado
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 400, 'msg' => $e->getMessage()]);
    }
    exit;
  }

  public function post_finalizar_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_finish_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'No cuenta con permisos para finalizar procesos de restauración.']);
      exit;
    }

    if (!Csrf::validate($_POST['csrf'] ?? null)) {
      echo json_encode(['status' => 403, 'msg' => 'Token de seguridad inválido o expirado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $idRest = (int)($_POST['id_restauracion'] ?? 0);
      $estadoPosterior = trim((string)($_POST['estado_posterior'] ?? ''));
      $observaciones = trim((string)($_POST['observaciones_cierre'] ?? ''));

      $detalle = RestauracionModel::getDetalle($idRest);
      if (!$detalle) {
        echo json_encode(['status' => 404, 'msg' => 'Registro de restauración no encontrado.']);
        exit;
      }

      if (($detalle['estatus'] ?? '') === 'pendiente_revision') {
        echo json_encode(['status' => 400, 'msg' => 'No es posible finalizar una solicitud que aún está pendiente de autorización en Revisión de Acervo.']);
        exit;
      }

      if (RestauracionModel::requiereDatosIngreso($detalle)) {
        echo json_encode(['status' => 400, 'msg' => 'Primero debe completar los datos iniciales de restauración (Responsable/Taller y Fecha estimada de conclusión) antes de finalizar el proceso.']);
        exit;
      }

      if (!empty($detalle['pieza_actual']) && !$this->check_museo_tenancy($detalle['pieza_actual'])) {
        echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: no puede finalizar procesos de otro recinto cultural.']);
        exit;
      }

      if (!isset($_FILES['documento_pdf']) || $_FILES['documento_pdf']['error'] === UPLOAD_ERR_NO_FILE) {
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el informe o dictamen final en formato PDF (.pdf) para finalizar la restauración.']);
        exit;
      }
      $documentoPdf = procesar_documento_pdf_seguro($_FILES['documento_pdf'], 'documentos_restauracion');

      RestauracionModel::finalizar($idRest, $estadoPosterior, $observaciones, null, null, true, $documentoPdf);
      $meta = RestauracionModel::getTablaMeta($detalle['tipo_acervo']);
      registrar_auditoria(
        'RESTAURACION_FINALIZADA',
        'restauracion_historial',
        $idRest,
        'Finalización de restauración ' . $detalle['folio'] . ' -> Estado posterior: ' . $estadoPosterior,
        $meta ? $meta['id_modulo'] : null
      );

      echo json_encode([
        'status' => 200,
        'msg'    => 'Restauración finalizada. El estado de conservación de la pieza se actualizó a "' . $estadoPosterior . '".'
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 400, 'msg' => $e->getMessage()]);
    }
    exit;
  }

  public function post_cancelar_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_cancel_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'No cuenta con permisos para cancelar procesos de restauración.']);
      exit;
    }

    if (!Csrf::validate($_POST['csrf'] ?? null)) {
      echo json_encode(['status' => 403, 'msg' => 'Token de seguridad inválido o expirado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $idRest = (int)($_POST['id_restauracion'] ?? 0);
      $motivo = trim((string)($_POST['motivo'] ?? ''));

      $detalle = RestauracionModel::getDetalle($idRest);
      if (!$detalle) {
        echo json_encode(['status' => 404, 'msg' => 'Registro de restauración no encontrado.']);
        exit;
      }

      if (!empty($detalle['pieza_actual']) && !$this->check_museo_tenancy($detalle['pieza_actual'])) {
        echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: no puede cancelar procesos de otro recinto cultural.']);
        exit;
      }

      RestauracionModel::cancelar($idRest, $motivo);
      $meta = RestauracionModel::getTablaMeta($detalle['tipo_acervo']);
      registrar_auditoria(
        'RESTAURACION_CANCELADA',
        'restauracion_historial',
        $idRest,
        'Cancelación de restauración ' . $detalle['folio'],
        $meta ? $meta['id_modulo'] : null
      );

      echo json_encode([
        'status' => 200,
        'msg'    => 'Proceso de restauración cancelado y estado de conservación restituido.'
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 400, 'msg' => $e->getMessage()]);
    }
    exit;
  }

  public function post_completar_datos_restauracion()
  {
    header('Content-Type: application/json');
    if (!user_can_register_restauracion()) {
      echo json_encode(['status' => 403, 'msg' => 'No cuenta con permisos para completar los datos iniciales de restauración.']);
      exit;
    }

    if (!Csrf::validate($_POST['csrf'] ?? null)) {
      echo json_encode(['status' => 403, 'msg' => 'Token de seguridad inválido o expirado.']);
      exit;
    }

    try {
      require_once APP . 'models/restauracionModel.php';
      $idRest = (int)($_POST['id_restauracion'] ?? 0);
      $responsable = trim((string)($_POST['responsable_restauracion'] ?? ''));
      $fechaEstimada = trim((string)($_POST['fecha_estimada_fin'] ?? ''));
      $motivo = trim((string)($_POST['motivo_ingreso'] ?? ''));

      $detalle = RestauracionModel::getDetalle($idRest);
      if (!$detalle) {
        echo json_encode(['status' => 404, 'msg' => 'Registro de restauración no encontrado.']);
        exit;
      }

      if (!empty($detalle['pieza_actual']) && !$this->check_museo_tenancy($detalle['pieza_actual'])) {
        echo json_encode(['status' => 403, 'msg' => 'Violación de custodia: no puede editar expedientes de otro recinto cultural.']);
        exit;
      }

      $documentoPdf = null;
      if (isset($_FILES['documento_pdf']) && $_FILES['documento_pdf']['error'] !== UPLOAD_ERR_NO_FILE) {
        $documentoPdf = procesar_documento_pdf_seguro($_FILES['documento_pdf'], 'documentos_restauracion');
      } elseif (empty($detalle['documento_pdf'])) {
        echo json_encode(['status' => 400, 'msg' => 'Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF (.pdf).']);
        exit;
      }

      RestauracionModel::completarDatosIngreso($idRest, [
        'responsable_restauracion' => $responsable,
        'fecha_estimada_fin'       => $fechaEstimada,
        'motivo_ingreso'           => $motivo,
        'documento_pdf'            => $documentoPdf
      ]);

      $meta = RestauracionModel::getTablaMeta($detalle['tipo_acervo']);
      registrar_auditoria(
        'RESTAURACION_DATOS_INGRESO',
        'restauracion_historial',
        $idRest,
        'Datos iniciales completados en restauración ' . $detalle['folio'] . ' (Responsable: ' . $responsable . ', Est.: ' . $fechaEstimada . ')',
        $meta ? $meta['id_modulo'] : null
      );

      $actualizado = RestauracionModel::getDetalle($idRest);
      echo json_encode([
        'status' => 200,
        'msg'    => 'Datos iniciales de restauración guardados correctamente. Ahora puede registrar observaciones y dar seguimiento.',
        'data'   => $actualizado
      ]);
    } catch (Throwable $e) {
      echo json_encode(['status' => 400, 'msg' => $e->getMessage()]);
    }
    exit;
  }

  public function descargar_formato_restauracion()
  {
    if (!user_can_access_restauracion()) {
      Flasher::error('Acceso denegado.');
      Redirect::to('admin');
      exit;
    }

    $tipo = isset($_GET['tipo']) ? strtolower(trim((string)$_GET['tipo'])) : '';
    $formatos = [
      'externa' => [
        'ruta'   => ROOT . 'boveda' . DS . 'FORMATO VERIFICACIÓN EXTERNA (1).pdf',
        'nombre' => 'FORMATO_VERIFICACION_EXTERNA.pdf'
      ],
      'interna' => [
        'ruta'   => ROOT . 'boveda' . DS . 'FORMATO VERIFICACIÓN INTERNA.pdf',
        'nombre' => 'FORMATO_VERIFICACION_INTERNA.pdf'
      ]
    ];

    if (!isset($formatos[$tipo]) || !is_file($formatos[$tipo]['ruta'])) {
      http_response_code(404);
      header('Content-Type: text/plain; charset=utf-8');
      echo 'El formato PDF solicitado no fue encontrado en el servidor.';
      exit;
    }

    $ruta = $formatos[$tipo]['ruta'];
    $nombre = $formatos[$tipo]['nombre'];

    while (ob_get_level() > 0) {
      ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . filesize($ruta));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    readfile($ruta);
    exit;
  }

}

function crearEncabezadoSeccionFormulario(string $id, string $icono, string $titulo, bool $esPrimera = false): array
{
  $mtClass = $esPrimera ? 'mt-1' : 'mt-3';
  return [
    'type' => 'custom',
    'name' => $id,
    'label' => null,
    'required' => false,
    'id' => $id,
    'class' => '',
    'content' => sprintf(
      '<div class="col-12 %s mb-3"><h6 class="text-primary fw-bold font-weight-bold border-bottom pb-2 mb-0"><i class="%s me-1"></i>%s</h6></div>',
      $mtClass,
      htmlspecialchars($icono),
      htmlspecialchars($titulo)
    )
  ];
}

function crearCampoControlSicopaFormulario(string $idPrefix): array
{
  $id0 = 'es_sicopa_' . $idPrefix . '_0';
  $id1 = 'es_sicopa_' . $idPrefix . '_1';
  return [
    'type' => 'custom',
    'name' => 'es_sicopa_container_' . $idPrefix,
    'label' => null,
    'required' => false,
    'id' => 'es_sicopa_container_' . $idPrefix,
    'class' => '',
    'content' => '
      <div class="col-12 mb-3">
        <label class="form-label font-weight-bold text-gray-800 d-block">Tipo de control <span class="text-danger">*</span></label>
        <div class="d-flex flex-wrap align-items-center gap-4 mt-1">
          <div class="form-check">
            <input class="form-check-input" type="radio" name="es_sicopa" id="' . $id0 . '" value="0" checked>
            <label class="form-check-label fw-semibold text-dark" for="' . $id0 . '">
              <i class="bx bx-clipboard me-1 text-secondary"></i> Control Interno
            </label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="es_sicopa" id="' . $id1 . '" value="1">
            <label class="form-check-label fw-semibold text-dark" for="' . $id1 . '">
              <i class="bx bx-check-shield me-1 text-primary"></i> SICOPA
            </label>
          </div>
        </div>
      </div>
    '
  ];
}

function obtenerCamposAcervoGeneral()
{
  $opcionesMuseos = obtenerOpcionesMuseos();

  $campos = [
    crearEncabezadoSeccionFormulario('sec-gen-identificacion', 'bx bx-info-circle', 'Identificación y Control', true),
    crearCampoControlSicopaFormulario('gen'),
    [
      'type' => 'text',
      'name' => 'codigo_interno',
      'label' => 'Código interno',
      'id' => 'codigo-interno',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. CI-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'no_inventario',
      'label' => 'Número de inventario',
      'id' => 'no-inventario',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. INV-2025-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'nombre_titulo_pieza',
      'label' => 'Nombre o título de la pieza',
      'id' => 'nombre-titulo-pieza',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. Retrato de Sor Juana Inés de la Cruz',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'tipo',
      'label' => 'Tipo de obra',
      'id' => 'tipo',
      'class' => 'form-select select-tipo-obra-general',
      'required' => true,
      'options' => obtenerOpcionesTiposGeneral(),
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'lote',
      'label' => 'Lote',
      'id' => 'lote',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Lote 12',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-gen-autoria', 'bx bx-user', 'Autoría, Datación y Origen'),
    [
      'type' => 'text',
      'name' => 'autor',
      'label' => 'Autor',
      'id' => 'autor',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Anónimo',
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'anio',
      'label' => 'Año',
      'id' => 'anio',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 1892',
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'epoca',
      'label' => 'Época',
      'id' => 'epoca',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEpocas(),
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'origen',
      'label' => 'Origen',
      'id' => 'origen',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. México',
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-gen-tecnica', 'bx bx-cube', 'Técnica, Material y Dimensiones'),
    [
      'type' => 'select',
      'name' => 'tecnica',
      'label' => 'Técnica',
      'id' => 'tecnica',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesTecnicasGeneral(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'material',
      'label' => 'Material',
      'id' => 'material',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesMaterialesGeneral(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'peso',
      'label' => 'Peso (kg)',
      'id' => 'peso',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 5.2 kg',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'custom',
      'name' => 'tipo_dimension_container',
      'label' => null,
      'required' => false,
      'id' => 'tipo_dimension_container',
      'class' => '',
      'content' => '
        <div class="col-12 col-sm-6 col-lg-6 mb-3">
          <label class="form-label font-weight-bold text-gray-800 d-block">Tipo de dimensiones <span class="text-danger">*</span></label>
          <div class="d-flex align-items-center gap-4 mt-2">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="tipo_dimension" id="dimension_bidimensional" value="bidimensional" checked>
              <label class="form-check-label fw-semibold text-dark" for="dimension_bidimensional">
                <i class="bx bx-shape-square me-1 text-primary"></i> Bidimensional
              </label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="tipo_dimension" id="dimension_tridimensional" value="tridimensional">
              <label class="form-check-label fw-semibold text-dark" for="dimension_tridimensional">
                <i class="bx bx-cube me-1 text-primary"></i> Tridimensional
              </label>
            </div>
          </div>
        </div>
      '
    ],
    [
      'type' => 'text',
      'name' => 'cm',
      'label' => 'Centímetros (Bidimensional)',
      'id' => 'cm',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 50 x 70 cm',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3 container-campo-cm'
    ],
    [
      'type' => 'text',
      'name' => 'medidas',
      'label' => 'Medidas (Tridimensional)',
      'id' => 'medidas',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 20 x 15 x 10 cm',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3 container-campo-medidas'
    ],

    crearEncabezadoSeccionFormulario('sec-gen-ubicacion', 'bx bx-map-pin', 'Ubicación y Estado de Conservación'),
    [
      'type' => 'select',
      'name' => 'ubicacion_fisica',
      'label' => 'Ubicación física',
      'id' => 'ubicacion-fisica',
      'class' => 'form-select select-ubicacion-fisica',
      'required' => true,
      'options' => $opcionesMuseos,
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_fisica_otro',
      'label' => 'Especificar sede o dependencia externa',
      'id' => 'ubicacion-fisica-otro',
      'class' => 'form-control input-ubicacion-fisica-otro',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sede Central, Secretaría de Cultura y Turismo / Palacio de Gobierno',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3 container-ubicacion-otro'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_topografica',
      'label' => 'Ubicación topográfica',
      'id' => 'ubicacion-topografica',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sala 3, vitrina 5',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'estado_conservacion',
      'label' => 'Estado de conservación',
      'id' => 'estado-conservacion',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEstadoConservacion(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-gen-descripcion', 'bx bx-detail', 'Descripción y Observaciones'),
    [
      'type' => 'textarea',
      'name' => 'descripcion',
      'label' => 'Descripción',
      'id' => 'descripcion',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Descripción detallada de la pieza',
      'rows' => 4,
      'cols' => 5,
      'column_class' => 'col-12 col-md-6 mb-3'
    ],
    [
      'type' => 'textarea',
      'name' => 'observaciones',
      'label' => 'Observaciones',
      'id' => 'observaciones',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Observaciones sobre la pieza',
      'rows' => 4,
      'cols' => 5,
      'column_class' => 'col-12 col-md-6 mb-3'
    ]
  ];

  return $campos;
}

function obtenerCamposAcervoArqueologico()
{
  $opcionesMuseos = obtenerOpcionesMuseos();

  $campos = [
    crearEncabezadoSeccionFormulario('sec-arq-identificacion', 'bx bx-info-circle', 'Identificación y Control', true),
    crearCampoControlSicopaFormulario('arq'),
    [
      'type' => 'text',
      'name' => 'codigo_interno',
      'label' => 'Código interno',
      'id' => 'codigo-interno',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. CI-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'no_inventario_scyt',
      'label' => 'Número de inventario SCYT',
      'id' => 'no-inventario-scyt',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. INV-SCYT-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'no_registro_inah',
      'label' => 'Número de registro INAH',
      'id' => 'no-registro-inah',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. INAH-REG-2025-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'nombre_titulo_pieza',
      'label' => 'Nombre o título de la pieza',
      'id' => 'nombre-titulo-pieza',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. Cajete trípode policromado',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'numero_pieza_por_lote',
      'label' => 'Número de pieza por lote',
      'id' => 'numero-pieza-por-lote',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 1 de 10',
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'otros',
      'label' => 'Otros',
      'id' => 'otros',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Claves adicionales o referencias',
      'column_class' => 'col-12 col-sm-6 col-lg-3 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-arq-contexto', 'bx bx-world', 'Contexto Cultural y Procedencia'),
    [
      'type' => 'select',
      'name' => 'epoca',
      'label' => 'Época',
      'id' => 'epoca',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEpocas(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'procedencia',
      'label' => 'Procedencia',
      'id' => 'procedencia',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. Teotihuacán / Malinalco',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'obtencion',
      'label' => 'Obtención',
      'id' => 'obtencion',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Excavación científica / Donación',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-arq-tecnica', 'bx bx-cube', 'Técnica, Material y Morfología'),
    [
      'type' => 'select',
      'name' => 'tecnica_manufactura',
      'label' => 'Técnica de manufactura',
      'id' => 'tecnica-manufactura',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesTecnicasManufacturaArqueologico(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'tecnica_decorativa',
      'label' => 'Técnica decorativa',
      'id' => 'tecnica-decorativa',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesTecnicasDecorativasArqueologico(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'material',
      'label' => 'Material',
      'id' => 'material',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesMaterialesArqueologico(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'forma',
      'label' => 'Forma',
      'id' => 'forma',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesFormasArqueologico(),
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'medidas',
      'label' => 'Medidas (cm)',
      'id' => 'medidas',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Alto: 25 cm, Diámetro: 18 cm',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-arq-ubicacion', 'bx bx-map-pin', 'Ubicación y Estado de Conservación'),
    [
      'type' => 'select',
      'name' => 'ubicacion_fisica',
      'label' => 'Ubicación física',
      'id' => 'ubicacion-fisica',
      'class' => 'form-select select-ubicacion-fisica',
      'required' => true,
      'options' => $opcionesMuseos,
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_fisica_otro',
      'label' => 'Especificar sede o dependencia externa',
      'id' => 'ubicacion-fisica-otro',
      'class' => 'form-control input-ubicacion-fisica-otro',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sede Central, Secretaría de Cultura y Turismo / Palacio de Gobierno',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3 container-ubicacion-otro'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_topografica',
      'label' => 'Ubicación topográfica',
      'id' => 'ubicacion-topografica',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sala 3, vitrina 5',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'estado_conservacion',
      'label' => 'Estado de conservación',
      'id' => 'estado-conservacion',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEstadoConservacion(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-arq-descripcion', 'bx bx-detail', 'Descripción y Observaciones'),
    [
      'type' => 'textarea',
      'name' => 'descripcion',
      'label' => 'Descripción',
      'id' => 'descripcion',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Descripción contextual e iconográfica',
      'rows' => 4,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ],
    [
      'type' => 'textarea',
      'name' => 'representacion',
      'label' => 'Representación',
      'id' => 'representacion',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Zoomorfa, antropomorfa, fitomorfa, deidad...',
      'rows' => 4,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ],
    [
      'type' => 'textarea',
      'name' => 'observaciones',
      'label' => 'Observaciones',
      'id' => 'observaciones',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Observaciones de revisión',
      'rows' => 4,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ]
  ];

  return $campos;
}

function obtenerCamposAcervoNumismatica()
{
  $opcionesMuseos = obtenerOpcionesMuseos();

  $campos = [
    crearEncabezadoSeccionFormulario('sec-num-identificacion', 'bx bx-info-circle', 'Identificación y Datación', true),
    crearCampoControlSicopaFormulario('num'),
    [
      'type' => 'text',
      'name' => 'codigo_interno',
      'label' => 'Código interno',
      'id' => 'codigo-interno',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. CI-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'no_inventario',
      'label' => 'Número de inventario',
      'id' => 'no-inventario',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. INV-2025-001',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'tipo_obra',
      'label' => 'Tipo de acervo numismático',
      'id' => 'tipo-obra-num',
      'class' => 'form-select select-tipo-obra-num',
      'required' => true,
      'options' => obtenerOpcionesTiposNumismatica(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'denominacion',
      'label' => 'Denominación',
      'id' => 'denominacion',
      'class' => 'form-control',
      'required' => true,
      'default_value' => '',
      'placeholder' => 'Ej. 8 Reales / 1 Peso Fuerte',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'ensayador',
      'label' => 'Ensayador',
      'id' => 'ensayador',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. M, F, TH o Anónimo',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'fecha_epoca',
      'label' => 'Época',
      'id' => 'fecha-epoca',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEpocas(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-num-tecnica', 'bx bx-coin', 'Técnica, Material y Dimensiones'),
    [
      'type' => 'select',
      'name' => 'tecnica',
      'label' => 'Técnica de manufactura',
      'id' => 'tecnica-num',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesTecnicasNumismatica(),
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'material',
      'label' => 'Material',
      'id' => 'material',
      'class' => 'form-select',
      'required' => true,
      'options' => obtenerOpcionesMaterialesNumismatica(),
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3'
    ],
    [
      'type' => 'custom',
      'name' => 'tipo_dimension_container_num',
      'label' => null,
      'required' => false,
      'id' => 'tipo_dimension_container_num',
      'class' => '',
      'content' => '
        <div class="col-12 col-sm-6 col-lg-6 mb-3">
          <label class="form-label font-weight-bold text-gray-800 d-block">Tipo de dimensiones <span class="text-danger">*</span></label>
          <div class="d-flex align-items-center gap-4 mt-2">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="tipo_dimension_num" id="dimension_num_tridimensional" value="tridimensional" checked>
              <label class="form-check-label fw-semibold text-dark" for="dimension_num_tridimensional">
                <i class="bx bx-cube me-1 text-primary"></i> Tridimensional (Monedas/Medallas)
              </label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="tipo_dimension_num" id="dimension_num_bidimensional" value="bidimensional">
              <label class="form-check-label fw-semibold text-dark" for="dimension_num_bidimensional">
                <i class="bx bx-shape-square me-1 text-primary"></i> Bidimensional (Billetes/Documentos)
              </label>
            </div>
          </div>
        </div>
      '
    ],
    [
      'type' => 'text',
      'name' => 'cm',
      'label' => 'Dimensiones (Bidimensional)',
      'id' => 'num-cm',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. 15.5 x 6.5 cm',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3 container-campo-num-cm'
    ],
    [
      'type' => 'text',
      'name' => 'medidas',
      'label' => 'Dimensiones (Tridimensional)',
      'id' => 'num-medidas',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Diámetro: 38 mm, Grosor: 2.5 mm, Peso: 27 g',
      'column_class' => 'col-12 col-sm-6 col-lg-6 mb-3 container-campo-num-medidas'
    ],

    crearEncabezadoSeccionFormulario('sec-num-ubicacion', 'bx bx-map-pin', 'Ubicación y Estado de Conservación'),
    [
      'type' => 'select',
      'name' => 'ubicacion_fisica',
      'label' => 'Ubicación física',
      'id' => 'ubicacion-fisica',
      'class' => 'form-select select-ubicacion-fisica',
      'required' => true,
      'options' => $opcionesMuseos,
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_fisica_otro',
      'label' => 'Especificar sede o dependencia externa',
      'id' => 'ubicacion-fisica-otro',
      'class' => 'form-control input-ubicacion-fisica-otro',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sede Central, Secretaría de Cultura y Turismo / Palacio de Gobierno',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3 container-ubicacion-otro'
    ],
    [
      'type' => 'text',
      'name' => 'ubicacion_topografica',
      'label' => 'Ubicación topográfica',
      'id' => 'ubicacion-topografica',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Ej. Sala 3, vitrina 5',
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],
    [
      'type' => 'select',
      'name' => 'estado_conservacion',
      'label' => 'Estado de conservación',
      'id' => 'estado-conservacion',
      'class' => 'form-select',
      'required' => false,
      'options' => obtenerOpcionesEstadoConservacion(),
      'column_class' => 'col-12 col-sm-6 col-lg-4 mb-3'
    ],

    crearEncabezadoSeccionFormulario('sec-num-descripcion', 'bx bx-detail', 'Descripciones de Caras y Observaciones'),
    [
      'type' => 'textarea',
      'name' => 'descripcion_cara_a',
      'label' => 'Descripción Anverso (Cara A)',
      'id' => 'descripcion-cara-a',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Descripción del anverso: escudo, efigie, leyendas...',
      'rows' => 3,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ],
    [
      'type' => 'textarea',
      'name' => 'descripcion_cara_b',
      'label' => 'Descripción Reverso (Cara B)',
      'id' => 'descripcion-cara-b',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Descripción del reverso: columnas, valor, cruz...',
      'rows' => 3,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ],
    [
      'type' => 'textarea',
      'name' => 'observaciones',
      'label' => 'Observaciones',
      'id' => 'observaciones',
      'class' => 'form-control',
      'required' => false,
      'default_value' => '',
      'placeholder' => 'Observaciones generales sobre la pieza',
      'rows' => 3,
      'cols' => 5,
      'column_class' => 'col-12 col-md-4 mb-3'
    ]
  ];

  return $campos;
}
