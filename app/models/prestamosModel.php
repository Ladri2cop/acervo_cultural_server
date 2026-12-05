<?php

class PrestamosModel extends Model
{
    protected static $table = 'prestamos_transferencias';
    protected static $primaryKey = 'id_movimiento';

    /**
     * Obtiene un movimiento por su ID con información del usuario y detalles
     */
    public static function getById($id)
    {
        $sql = "SELECT pt.*, 
                       ur.username AS usuario_registro_nombre,
                       ud.username AS usuario_devolucion_nombre,
                       udict.username AS usuario_dictamen_nombre,
                       m_orig.nombre_museo AS museo_origen_nombre,
                       m_dest.nombre_museo AS museo_destino_nombre
                FROM " . self::$table . " pt
                LEFT JOIN bee_users ur ON pt.id_usuario_registro = ur.id
                LEFT JOIN bee_users ud ON pt.id_usuario_devolucion = ud.id
                LEFT JOIN bee_users udict ON pt.id_usuario_dictamen = udict.id
                LEFT JOIN museos m_orig ON pt.id_museo_origen = m_orig.id_museo
                LEFT JOIN museos m_dest ON pt.id_museo_destino = m_dest.id_museo
                WHERE pt." . self::$primaryKey . " = :id LIMIT 1";
        $rows = parent::query($sql, ['id' => $id]);
        if (!$rows || !isset($rows[0])) {
            return null;
        }

        $mov = $rows[0];
        $pieza = self::obtenerDetallePieza($mov['tipo_acervo'], $mov['id_pieza']);
        $mov['pieza_actual'] = $pieza;
        $mov['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
        $mov['archivo_oficio_url'] = !empty($mov['archivo_oficio']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio'] : '';
        $mov['archivo_oficio_ingreso_url'] = !empty($mov['archivo_oficio_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_ingreso'] : '';
        $mov['archivo_oficio_devolucion_url'] = !empty($mov['archivo_oficio_devolucion']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_devolucion'] : '';
        $mov['archivo_oficio_devolucion_ingreso_url'] = !empty($mov['archivo_oficio_devolucion_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_devolucion_ingreso'] : '';
        $mov['puede_dictaminar'] = function_exists('user_can_dictate_movement') ? user_can_dictate_movement($mov) : false;
        $mov['puede_devolver'] = function_exists('user_can_return_movement') ? user_can_return_movement($mov) : false;
        $mov['puede_cancelar'] = self::usuarioPuedeCancelarMovimiento($mov);
        self::enriquecerSemaforo($mov);
        return $mov;
    }

    /**
     * Obtiene un movimiento por su folio
     */
    public static function getByFolio($folio)
    {
        $sql = "SELECT pt.*, 
                       ur.username AS usuario_registro_nombre,
                       ud.username AS usuario_devolucion_nombre,
                       udict.username AS usuario_dictamen_nombre,
                       m_orig.nombre_museo AS museo_origen_nombre,
                       m_dest.nombre_museo AS museo_destino_nombre
                FROM " . self::$table . " pt
                LEFT JOIN bee_users ur ON pt.id_usuario_registro = ur.id
                LEFT JOIN bee_users ud ON pt.id_usuario_devolucion = ud.id
                LEFT JOIN bee_users udict ON pt.id_usuario_dictamen = udict.id
                LEFT JOIN museos m_orig ON pt.id_museo_origen = m_orig.id_museo
                LEFT JOIN museos m_dest ON pt.id_museo_destino = m_dest.id_museo
                WHERE pt.folio = :folio LIMIT 1";
        $rows = parent::query($sql, ['folio' => $folio]);
        if (!$rows || !isset($rows[0])) {
            return null;
        }
        $mov = $rows[0];
        $pieza = self::obtenerDetallePieza($mov['tipo_acervo'], $mov['id_pieza']);
        $mov['pieza_actual'] = $pieza;
        $mov['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
        $mov['archivo_oficio_url'] = !empty($mov['archivo_oficio']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio'] : '';
        $mov['archivo_oficio_ingreso_url'] = !empty($mov['archivo_oficio_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_ingreso'] : '';
        $mov['archivo_oficio_devolucion_url'] = !empty($mov['archivo_oficio_devolucion']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_devolucion'] : '';
        $mov['archivo_oficio_devolucion_ingreso_url'] = !empty($mov['archivo_oficio_devolucion_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $mov['archivo_oficio_devolucion_ingreso'] : '';
        $mov['puede_dictaminar'] = function_exists('user_can_dictate_movement') ? user_can_dictate_movement($mov) : false;
        $mov['puede_devolver'] = function_exists('user_can_return_movement') ? user_can_return_movement($mov) : false;
        $mov['puede_cancelar'] = self::usuarioPuedeCancelarMovimiento($mov);
        self::enriquecerSemaforo($mov);
        return $mov;
    }

    /**
     * Obtiene todos los préstamos activos que pertenecen al mismo lote o comparten
     * exactamente los mismos archivos de Formato de Salida e Ingreso que el movimiento dado.
     *
     * @param array $mov Movimiento base (debe ser préstamo activo)
     * @return array
     */
    public static function getPrestamosMismoLoteActivos(array $mov): array
    {
        if (($mov['tipo_movimiento'] ?? '') !== 'prestamo' || ($mov['estatus'] ?? '') !== 'activo') {
            return [];
        }

        $lote = trim((string)($mov['lote_movimiento'] ?? ''));
        $ofSalida = trim((string)($mov['archivo_oficio'] ?? ''));
        $ofIngreso = trim((string)($mov['archivo_oficio_ingreso'] ?? ''));

        $conds = [];
        $params = [];

        if ($lote !== '') {
            $conds[] = "pt.lote_movimiento = :lote";
            $params['lote'] = $lote;
        }
        if ($ofSalida !== '' && $ofIngreso !== '') {
            $conds[] = "(pt.archivo_oficio = :of_sal AND pt.archivo_oficio_ingreso = :of_ing)";
            $params['of_sal'] = $ofSalida;
            $params['of_ing'] = $ofIngreso;
        }

        if (empty($conds)) {
            return [];
        }

        $sql = "SELECT pt.*
                FROM " . self::$table . " pt
                WHERE pt.tipo_movimiento = 'prestamo'
                  AND pt.estatus = 'activo'
                  AND (" . implode(' OR ', $conds) . ")
                ORDER BY pt.id_movimiento ASC";

        $rows = parent::query($sql, $params);
        if (!$rows) {
            return [];
        }

        $resultado = [];
        foreach ($rows as $r) {
            $puedeDevolver = function_exists('user_can_return_movement') ? user_can_return_movement($r) : false;
            if (!$puedeDevolver) {
                continue;
            }
            $pieza = self::obtenerDetallePieza($r['tipo_acervo'], $r['id_pieza']);
            $r['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
            $r['puede_devolver'] = true;
            $resultado[] = $r;
        }

        return $resultado;
    }

    /**
     * Determina si dos movimientos pertenecen al mismo grupo/lote de préstamo
     * (mismo lote_movimiento o mismos archivos de salida e ingreso).
     */
    public static function pertenecenAlMismoLoteFormatos(array $movA, array $movB): bool
    {
        if ((int)($movA['id_movimiento'] ?? 0) === (int)($movB['id_movimiento'] ?? 0)) {
            return true;
        }

        $loteA = trim((string)($movA['lote_movimiento'] ?? ''));
        $loteB = trim((string)($movB['lote_movimiento'] ?? ''));
        if ($loteA !== '' && $loteB !== '' && $loteA === $loteB) {
            return true;
        }

        $salA = trim((string)($movA['archivo_oficio'] ?? ''));
        $ingA = trim((string)($movA['archivo_oficio_ingreso'] ?? ''));
        $salB = trim((string)($movB['archivo_oficio'] ?? ''));
        $ingB = trim((string)($movB['archivo_oficio_ingreso'] ?? ''));

        if ($salA !== '' && $ingA !== '' && $salA === $salB && $ingA === $ingB) {
            return true;
        }

        return false;
    }

    /**
     * Determina si el usuario actual puede cancelar un movimiento.
     * - Si está 'pendiente_aprobacion': cualquier usuario con permiso de cancelar.
     * - Si ya fue aceptado ('activo'): únicamente un Super Administrador.
     */
    public static function usuarioPuedeCancelarMovimiento(array $mov): bool
    {
        $estatus = $mov['estatus'] ?? '';
        if ($estatus === 'activo') {
            return function_exists('is_super_admin') ? is_super_admin() : false;
        }
        if ($estatus === 'pendiente_aprobacion') {
            return function_exists('user_can_cancel_prestamos') ? user_can_cancel_prestamos() : false;
        }
        return false;
    }

    /**
     * Enriquece un registro de movimiento con el estado del semáforo institucional
     * Calcula días restantes, vencidos y alerta de tiempo
     */
    public static function enriquecerSemaforo(&$mov, $today = null)
    {
        if ($today === null) {
            $today = date('Y-m-d');
        }
        $esPrestamo = ($mov['tipo_movimiento'] === 'prestamo');
        $esActivo = ($mov['estatus'] === 'activo');
        $fechaEstimada = !empty($mov['fecha_devolucion_estimada']) ? $mov['fecha_devolucion_estimada'] : null;

        $esVencido = false;
        $esPorVencer = false;
        $diasVencido = 0;
        $diasRestantes = null;
        $alertaTiempo = 'normal'; // 'vencido', 'por_vencer', 'en_tiempo', 'devuelto', 'completada', 'pendiente', etc.

        if ($esPrestamo && $esActivo && $fechaEstimada) {
            $diffDays = (int)round((strtotime($fechaEstimada) - strtotime($today)) / 86400);
            if ($diffDays < 0) {
                $esVencido = true;
                $diasVencido = abs($diffDays);
                $diasRestantes = 0;
                $alertaTiempo = 'vencido';
            } elseif ($diffDays <= 7) {
                $esPorVencer = true;
                $diasRestantes = $diffDays;
                $alertaTiempo = 'por_vencer';
            } else {
                $diasRestantes = $diffDays;
                $alertaTiempo = 'en_tiempo';
            }
        } elseif ($mov['estatus'] === 'devuelto') {
            $alertaTiempo = 'devuelto';
        } elseif ($mov['tipo_movimiento'] === 'transferencia' && $mov['estatus'] === 'completada') {
            $alertaTiempo = 'completada';
        } else {
            $alertaTiempo = $mov['estatus'];
        }

        $mov['es_vencido'] = $esVencido;
        $mov['es_por_vencer'] = $esPorVencer;
        $mov['dias_vencido'] = $diasVencido;
        $mov['dias_restantes'] = $diasRestantes;
        $mov['alerta_tiempo'] = $alertaTiempo;
    }

    /**
     * Genera un folio institucional único correlativo: PRE-2026-0001 o TRA-2026-0001
     */
    public static function generarFolio($tipo)
    {
        $prefijo = ($tipo === 'transferencia') ? 'TRA' : 'PRE';
        $anio = date('Y');
        $db = Db::connect();
        
        $sql = "SELECT COUNT(*) AS total_tipo FROM " . self::$table . " 
                WHERE tipo_movimiento = :tipo AND YEAR(created_at) = :anio";
        $stmt = $db->prepare($sql);
        $stmt->execute(['tipo' => $tipo, 'anio' => $anio]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $consecutivo = ($row ? (int)$row['total_tipo'] : 0) + 1;

        $folio = sprintf('%s-%s-%04d', $prefijo, $anio, $consecutivo);

        // Asegurar unicidad si ya existiese
        $check = $db->prepare("SELECT id_movimiento FROM " . self::$table . " WHERE folio = :f");
        $check->execute(['f' => $folio]);
        while ($check->fetch()) {
            $consecutivo++;
            $folio = sprintf('%s-%s-%04d', $prefijo, $anio, $consecutivo);
            $check->execute(['f' => $folio]);
        }

        return $folio;
    }

    /**
     * Obtiene los indicadores numéricos (KPIs) de préstamos y transferencias
     * Soporta filtrado por museo asignado para administradores
     */
    public static function getKPIs($idMuseo = null, $nombreMuseo = null, $esSuperAdmin = null)
    {
        $db = Db::connect();
        $today = date('Y-m-d');
        $where = [];
        $params = [
            'today'     => $today,
            'today_pv1' => $today,
            'today_pv2' => $today
        ];

        $numArgs = func_num_args();
        if ($esSuperAdmin === null && $numArgs < 3) {
            $esSuperAdmin = function_exists('is_super_admin') ? is_super_admin() : false;
        }

        // Si no es super administrador, aplicar restricción estricta de museo
        if (!$esSuperAdmin) {
            if ($idMuseo === null && $numArgs === 0 && function_exists('get_user_museum_id')) {
                $idMuseo = get_user_museum_id();
            }
            if ($nombreMuseo === null && $numArgs === 0 && function_exists('get_user_museum_name')) {
                $nombreMuseo = get_user_museum_name();
            }

            if (!empty($idMuseo)) {
                $idM = (int)$idMuseo;
                $nomM = !empty($nombreMuseo) ? trim($nombreMuseo) : '';
                if (!empty($nomM)) {
                    $where[] = "(id_museo_origen = :kpi_m_id1 
                                OR id_museo_destino = :kpi_m_id2 
                                OR lugar_origen = :kpi_m_nom1 
                                OR lugar_destino = :kpi_m_nom2 
                                OR lugar_origen LIKE :kpi_m_like1 
                                OR lugar_destino LIKE :kpi_m_like2)";
                    $params['kpi_m_id1'] = $idM;
                    $params['kpi_m_id2'] = $idM;
                    $params['kpi_m_nom1'] = $nomM;
                    $params['kpi_m_nom2'] = $nomM;
                    $params['kpi_m_like1'] = '%' . $nomM . '%';
                    $params['kpi_m_like2'] = '%' . $nomM . '%';
                } else {
                    $where[] = "(id_museo_origen = :kpi_m_id1 OR id_museo_destino = :kpi_m_id2)";
                    $params['kpi_m_id1'] = $idM;
                    $params['kpi_m_id2'] = $idM;
                }
            } else {
                // Administrador sin museo asignado: no tiene acceso a ningún indicador global
                return [
                    'total'                 => 0,
                    'pendientes_aprobacion' => 0,
                    'prestamos_activos'     => 0,
                    'prestamos_vencidos'    => 0,
                    'prestamos_por_vencer'  => 0,
                    'prestamos_devueltos'   => 0,
                    'transferencias'        => 0,
                    'declinados'            => 0
                ];
            }
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN estatus = 'pendiente_aprobacion' THEN 1 ELSE 0 END) AS pendientes_aprobacion,
                SUM(CASE WHEN tipo_movimiento = 'prestamo' AND estatus = 'activo' THEN 1 ELSE 0 END) AS prestamos_activos,
                SUM(CASE WHEN tipo_movimiento = 'prestamo' AND estatus = 'activo' AND fecha_devolucion_estimada IS NOT NULL AND fecha_devolucion_estimada < :today THEN 1 ELSE 0 END) AS prestamos_vencidos,
                SUM(CASE WHEN tipo_movimiento = 'prestamo' AND estatus = 'activo' AND fecha_devolucion_estimada IS NOT NULL AND fecha_devolucion_estimada >= :today_pv1 AND fecha_devolucion_estimada <= DATE_ADD(:today_pv2, INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS prestamos_por_vencer,
                SUM(CASE WHEN tipo_movimiento = 'prestamo' AND estatus = 'devuelto' THEN 1 ELSE 0 END) AS prestamos_devueltos,
                SUM(CASE WHEN tipo_movimiento = 'transferencia' AND estatus = 'completada' THEN 1 ELSE 0 END) AS transferencias,
                SUM(CASE WHEN estatus = 'declinado' THEN 1 ELSE 0 END) AS declinados
            FROM " . self::$table . "
            {$whereSql}
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total'                 => (int)($res['total'] ?? 0),
            'pendientes_aprobacion' => (int)($res['pendientes_aprobacion'] ?? 0),
            'prestamos_activos'     => (int)($res['prestamos_activos'] ?? 0),
            'prestamos_vencidos'    => (int)($res['prestamos_vencidos'] ?? 0),
            'prestamos_por_vencer'  => (int)($res['prestamos_por_vencer'] ?? 0),
            'prestamos_devueltos'   => (int)($res['prestamos_devueltos'] ?? 0),
            'transferencias'        => (int)($res['transferencias'] ?? 0),
            'declinados'            => (int)($res['declinados'] ?? 0)
        ];
    }

    /**
     * Lista movimientos con filtros, búsqueda y paginación
     */
    public static function getMovimientosList($filters = [], $page = 1, $perPage = 10)
    {
        $db = Db::connect();
        $where = [];
        $params = [];

        // Filtro de alcance territorial por museo asignado (para rol Administrador)
        $esSuperAdmin = isset($filters['es_super_admin'])
            ? (bool)$filters['es_super_admin']
            : (function_exists('is_super_admin') ? is_super_admin() : false);

        if (!$esSuperAdmin) {
            $idMUser = array_key_exists('id_museo_usuario', $filters)
                ? (!empty($filters['id_museo_usuario']) ? (int)$filters['id_museo_usuario'] : null)
                : (function_exists('get_user_museum_id') ? get_user_museum_id() : null);

            $nomMUser = array_key_exists('nombre_museo_usuario', $filters)
                ? trim((string)($filters['nombre_museo_usuario'] ?? ''))
                : (function_exists('get_user_museum_name') ? (string)get_user_museum_name() : '');

            if (!empty($idMUser)) {
                if (!empty($nomMUser)) {
                    $where[] = "(pt.id_museo_origen = :user_m_id1 
                                OR pt.id_museo_destino = :user_m_id2 
                                OR pt.lugar_origen = :user_m_nom1 
                                OR pt.lugar_destino = :user_m_nom2 
                                OR pt.lugar_origen LIKE :user_m_like1 
                                OR pt.lugar_destino LIKE :user_m_like2)";
                    $params['user_m_id1'] = $idMUser;
                    $params['user_m_id2'] = $idMUser;
                    $params['user_m_nom1'] = $nomMUser;
                    $params['user_m_nom2'] = $nomMUser;
                    $params['user_m_like1'] = '%' . $nomMUser . '%';
                    $params['user_m_like2'] = '%' . $nomMUser . '%';
                } else {
                    $where[] = "(pt.id_museo_origen = :user_m_id1 OR pt.id_museo_destino = :user_m_id2)";
                    $params['user_m_id1'] = $idMUser;
                    $params['user_m_id2'] = $idMUser;
                }
            } else {
                // Si el administrador no tiene museo asignado, NO debe ver registros
                $where[] = "1 = 0";
            }
        }

        if (!empty($filters['tipo_movimiento']) && in_array($filters['tipo_movimiento'], ['prestamo', 'transferencia'])) {
            $where[] = "pt.tipo_movimiento = :tipo_movimiento";
            $params['tipo_movimiento'] = $filters['tipo_movimiento'];
        }

        if (!empty($filters['estatus'])) {
            if ($filters['estatus'] === 'vencido') {
                $where[] = "pt.tipo_movimiento = 'prestamo' AND pt.estatus = 'activo' AND pt.fecha_devolucion_estimada IS NOT NULL AND pt.fecha_devolucion_estimada < :today_venc";
                $params['today_venc'] = date('Y-m-d');
            } elseif ($filters['estatus'] === 'por_vencer') {
                $where[] = "pt.tipo_movimiento = 'prestamo' AND pt.estatus = 'activo' AND pt.fecha_devolucion_estimada IS NOT NULL AND pt.fecha_devolucion_estimada >= :today_pv1 AND pt.fecha_devolucion_estimada <= DATE_ADD(:today_pv2, INTERVAL 7 DAY)";
                $params['today_pv1'] = date('Y-m-d');
                $params['today_pv2'] = date('Y-m-d');
            } elseif ($filters['estatus'] === 'en_riesgo') {
                $where[] = "pt.tipo_movimiento = 'prestamo' AND pt.estatus = 'activo' AND pt.fecha_devolucion_estimada IS NOT NULL AND pt.fecha_devolucion_estimada <= DATE_ADD(:today_riesgo, INTERVAL 7 DAY)";
                $params['today_riesgo'] = date('Y-m-d');
            } elseif ($filters['estatus'] === 'en_tiempo') {
                $where[] = "pt.tipo_movimiento = 'prestamo' AND pt.estatus = 'activo' AND (pt.fecha_devolucion_estimada IS NULL OR pt.fecha_devolucion_estimada > DATE_ADD(:today_entiempo, INTERVAL 7 DAY))";
                $params['today_entiempo'] = date('Y-m-d');
            } elseif (in_array($filters['estatus'], ['pendiente_aprobacion', 'activo', 'devuelto', 'completada', 'declinado', 'cancelado'])) {
                $where[] = "pt.estatus = :estatus";
                $params['estatus'] = $filters['estatus'];
            }
        }

        if (!empty($filters['tipo_acervo']) && in_array($filters['tipo_acervo'], ['general', 'arqueologico', 'numismatica'])) {
            $where[] = "pt.tipo_acervo = :tipo_acervo";
            $params['tipo_acervo'] = $filters['tipo_acervo'];
        }

        if (!empty($filters['search'])) {
            $s = '%' . trim($filters['search']) . '%';
            $where[] = "(pt.folio LIKE :s1 
                         OR pt.codigo_interno_pieza LIKE :s2 
                         OR pt.titulo_pieza LIKE :s3 
                         OR pt.lugar_origen LIKE :s4 
                         OR pt.lugar_destino LIKE :s5 
                         OR pt.responsable_origen LIKE :s6 
                         OR pt.responsable_destino LIKE :s7 
                         OR pt.no_oficio_autorizacion LIKE :s8 
                         OR pt.motivo LIKE :s9)";
            for ($i = 1; $i <= 9; $i++) {
                $params["s$i"] = $s;
            }
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        // Conteo total
        $countSql = "SELECT COUNT(*) FROM " . self::$table . " pt {$whereSql}";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $totalRecords = (int)$countStmt->fetchColumn();

        // Paginación
        $offset = ($page - 1) * $perPage;
        $orderSql = "ORDER BY pt.id_movimiento DESC";

        $sql = "
            SELECT pt.*,
                   ur.username AS usuario_registro_nombre,
                   ud.username AS usuario_devolucion_nombre,
                   udict.username AS usuario_dictamen_nombre,
                   m_orig.nombre_museo AS museo_origen_nombre,
                   m_dest.nombre_museo AS museo_destino_nombre
            FROM " . self::$table . " pt
            LEFT JOIN bee_users ur ON pt.id_usuario_registro = ur.id
            LEFT JOIN bee_users ud ON pt.id_usuario_devolucion = ud.id
            LEFT JOIN bee_users udict ON pt.id_usuario_dictamen = udict.id
            LEFT JOIN museos m_orig ON pt.id_museo_origen = m_orig.id_museo
            LEFT JOIN museos m_dest ON pt.id_museo_destino = m_dest.id_museo
            {$whereSql}
            {$orderSql}
            LIMIT {$perPage} OFFSET {$offset}
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $today = date('Y-m-d');
        foreach ($rows as &$r) {
            self::enriquecerSemaforo($r, $today);
            
            // Obtener foto rápida de la pieza
            $pieza = self::obtenerDetallePieza($r['tipo_acervo'], $r['id_pieza']);
            $r['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
            $r['ubicacion_actual'] = $pieza ? ($pieza['ubicacion_fisica'] ?? '') : '';
            $r['archivo_oficio_url'] = !empty($r['archivo_oficio']) ? 'assets/uploads/oficios_movimientos/' . $r['archivo_oficio'] : '';
            $r['archivo_oficio_ingreso_url'] = !empty($r['archivo_oficio_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $r['archivo_oficio_ingreso'] : '';
            $r['archivo_oficio_devolucion_url'] = !empty($r['archivo_oficio_devolucion']) ? 'assets/uploads/oficios_movimientos/' . $r['archivo_oficio_devolucion'] : '';
            $r['archivo_oficio_devolucion_ingreso_url'] = !empty($r['archivo_oficio_devolucion_ingreso']) ? 'assets/uploads/oficios_movimientos/' . $r['archivo_oficio_devolucion_ingreso'] : '';
            $r['puede_dictaminar'] = function_exists('user_can_dictate_movement') ? user_can_dictate_movement($r) : false;
            $r['puede_devolver'] = function_exists('user_can_return_movement') ? user_can_return_movement($r) : false;
            $r['puede_cancelar'] = self::usuarioPuedeCancelarMovimiento($r);
        }

        return [
            'data' => $rows,
            'total' => $totalRecords,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => ceil($totalRecords / $perPage)
        ];
    }

    /**
     * Busca piezas aprobadas del catálogo oficial para asignar a un préstamo o transferencia
     */
    public static function buscarPiezasDisponibles($search = '', $tipoAcervo = 'todos', $limit = 25)
    {
        $db = Db::connect();
        $subqueries = [];

        if ($tipoAcervo === 'todos' || $tipoAcervo === 'general') {
            $subqueries[] = "
                SELECT 'general' AS tipo_acervo, 
                       id_acervo_general AS id_pieza, 
                       codigo_interno, 
                       no_inventario, 
                       nombre_titulo_pieza AS titulo, 
                       COALESCE(coleccion, '') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_general 
                WHERE status = 1 AND estatus_revision = 'aprobado'
            ";
        }

        if ($tipoAcervo === 'todos' || $tipoAcervo === 'arqueologico') {
            $subqueries[] = "
                SELECT 'arqueologico' AS tipo_acervo, 
                       id_acervo_arq AS id_pieza, 
                       codigo_interno, 
                       no_inventario_scyt AS no_inventario, 
                       nombre_titulo_pieza AS titulo, 
                       COALESCE(NULLIF(coleccion, ''), 'Arqueológico') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_arqueologico 
                WHERE status = 1 AND estatus_revision = 'aprobado'
            ";
        }

        if ($tipoAcervo === 'todos' || $tipoAcervo === 'numismatica') {
            $subqueries[] = "
                SELECT 'numismatica' AS tipo_acervo, 
                       id_acervo_numismatica AS id_pieza, 
                       codigo_interno, 
                       no_inventario, 
                       denominacion AS titulo, 
                       COALESCE(NULLIF(coleccion, ''), 'Numismática') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_numismatica 
                WHERE status = 1 AND estatus_revision = 'aprobado'
            ";
        }

        if (empty($subqueries)) {
            return [];
        }

        $unionSql = implode(' UNION ALL ', $subqueries);
        $where = [];
        $params = [];

        if (!empty($search)) {
            $term = '%' . trim($search) . '%';
            $where[] = "(u.codigo_interno LIKE :s1 OR u.no_inventario LIKE :s2 OR u.titulo LIKE :s3 OR u.ubicacion_fisica LIKE :s4 OR u.coleccion LIKE :s5)";
            $params['s1'] = $term;
            $params['s2'] = $term;
            $params['s3'] = $term;
            $params['s4'] = $term;
            $params['s5'] = $term;
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT u.* FROM ({$unionSql}) AS u {$whereSql} ORDER BY u.titulo ASC LIMIT " . (int)$limit;

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $mapaEnCurso = self::getMovimientosEnCursoMapa();
        $mapaRest = self::getRestauracionesEnCursoMapa();

        foreach ($rows as &$r) {
            $r['fotografia_url'] = !empty($r['fotografia']) ? 'assets/uploads/' . $r['fotografia'] : '';
            $r['origen_detectado'] = self::resolverOrigenPieza($r['ubicacion_fisica'] ?? '', $r['tipo_acervo'], $r['id_pieza']);
            $keyMov = $r['tipo_acervo'] . '_' . (int)$r['id_pieza'];
            $r['movimiento_en_curso'] = $mapaEnCurso[$keyMov] ?? null;
            $r['restauracion_en_curso'] = $mapaRest[$keyMov] ?? self::detectarRestauracionPorEstado($r['estado_conservacion'] ?? '');
            $r['disponible_para_movimiento'] = ($r['movimiento_en_curso'] === null && $r['restauracion_en_curso'] === null);
        }

        return $rows;
    }

    /**
     * Verifica si una pieza cuenta con un movimiento en curso que bloquea nuevos traslados
     * (estatus 'pendiente_aprobacion' en dictamen o 'activo' en préstamo vigente).
     *
     * @param string   $tipoAcervo
     * @param int      $idPieza
     * @param int|null $excludeIdMovimiento ID de movimiento a excluir (útil al dictaminar)
     * @return array|null
     */
    public static function getMovimientoEnCursoPieza($tipoAcervo, $idPieza, $excludeIdMovimiento = null)
    {
        $db = Db::connect();
        $sql = "
            SELECT id_movimiento, folio, tipo_movimiento, estatus, lugar_origen, lugar_destino,
                   fecha_salida, fecha_devolucion_estimada
            FROM prestamos_transferencias
            WHERE tipo_acervo = :t
              AND id_pieza = :id
              AND estatus IN ('pendiente_aprobacion', 'activo')
        ";
        $params = [
            't'  => $tipoAcervo,
            'id' => (int)$idPieza
        ];

        if (!empty($excludeIdMovimiento)) {
            $sql .= " AND id_movimiento != :excl";
            $params['excl'] = (int)$excludeIdMovimiento;
        }

        $sql .= " ORDER BY CASE WHEN estatus = 'activo' THEN 0 ELSE 1 END, id_movimiento DESC LIMIT 1";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Obtiene un mapa indexado por "{tipo_acervo}_{id_pieza}" con todos los movimientos
     * actualmente en dictamen ('pendiente_aprobacion') o préstamo activo ('activo').
     *
     * @return array
     */
    public static function getMovimientosEnCursoMapa()
    {
        $db = Db::connect();
        $stmt = $db->query("
            SELECT id_movimiento, folio, tipo_movimiento, tipo_acervo, id_pieza, estatus,
                   lugar_origen, lugar_destino, fecha_salida, fecha_devolucion_estimada
            FROM prestamos_transferencias
            WHERE estatus IN ('pendiente_aprobacion', 'activo')
            ORDER BY CASE WHEN estatus = 'activo' THEN 0 ELSE 1 END, id_movimiento DESC
        ");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $mapa = [];
        foreach ($rows as $row) {
            $key = $row['tipo_acervo'] . '_' . (int)$row['id_pieza'];
            if (!isset($mapa[$key])) {
                $mapa[$key] = $row;
            }
        }
        return $mapa;
    }

    /**
     * Detecta si un estado_conservacion corresponde a "En Restauración"
     */
    private static function detectarRestauracionPorEstado($estado)
    {
        if (empty($estado)) {
            return null;
        }
        $norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], mb_strtolower(trim((string)$estado), 'UTF-8'));
        if ($norm === 'en restauracion') {
            return [
                'id_restauracion'          => null,
                'folio'                    => '',
                'estatus'                  => 'en_restauracion',
                'responsable_restauracion' => null
            ];
        }
        return null;
    }

    /**
     * Obtiene mapa de piezas con restauración activa o pendiente de revisión
     */
    public static function getRestauracionesEnCursoMapa()
    {
        try {
            $db = Db::connect();
            $stmt = $db->query("
                SELECT id_restauracion, folio, tipo_acervo, id_pieza, estatus, responsable_restauracion, fecha_estimada_fin
                FROM restauracion_historial
                WHERE estatus IN ('en_restauracion', 'pendiente_revision')
                ORDER BY CASE WHEN estatus = 'en_restauracion' THEN 0 ELSE 1 END, id_restauracion DESC
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $mapa = [];
            foreach ($rows as $row) {
                $key = $row['tipo_acervo'] . '_' . (int)$row['id_pieza'];
                if (!isset($mapa[$key])) {
                    $mapa[$key] = $row;
                }
            }
            return $mapa;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Verifica si una pieza se encuentra actualmente en restauración (o pendiente de autorización para restauración)
     */
    public static function getRestauracionEnCursoPieza($tipoAcervo, $idPieza, $piezaRow = null)
    {
        try {
            $db = Db::connect();
            $stmt = $db->prepare("
                SELECT id_restauracion, folio, estatus, responsable_restauracion, fecha_estimada_fin
                FROM restauracion_historial
                WHERE tipo_acervo = :t
                  AND id_pieza = :id
                  AND estatus IN ('en_restauracion', 'pendiente_revision')
                ORDER BY CASE WHEN estatus = 'en_restauracion' THEN 0 ELSE 1 END, id_restauracion DESC
                LIMIT 1
            ");
            $stmt->execute([
                't'  => $tipoAcervo,
                'id' => (int)$idPieza
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        } catch (Throwable $e) {
            // Si la tabla no existiera en algún entorno, continúa con validación por estado_conservacion
        }

        if ($piezaRow === null) {
            $piezaRow = self::obtenerDetallePieza($tipoAcervo, (int)$idPieza);
        }
        if (is_array($piezaRow)) {
            return self::detectarRestauracionPorEstado($piezaRow['estado_conservacion'] ?? '');
        }
        return null;
    }

    /**
     * Resuelve el origen institucional de una pieza a partir de su ubicación física
     * y su historial de préstamos/transferencias
     */
    public static function resolverOrigenPieza($ubicacionFisica, $tipoAcervo = null, $idPieza = null)
    {
        $db = Db::connect();

        // 1. Si se proporcionan catálogo e ID de pieza, verificar si tuvo un movimiento previo completado o activo
        if (!empty($tipoAcervo) && !empty($idPieza)) {
            $stmtMov = $db->prepare("
                SELECT id_movimiento, tipo_movimiento, tipo_destino, lugar_destino, id_museo_destino, responsable_destino, estatus
                FROM prestamos_transferencias
                WHERE tipo_acervo = :t AND id_pieza = :id AND estatus IN ('activo', 'completada')
                ORDER BY id_movimiento DESC
                LIMIT 1
            ");
            $stmtMov->execute(['t' => $tipoAcervo, 'id' => (int)$idPieza]);
            $ultMov = $stmtMov->fetch(PDO::FETCH_ASSOC);

            if ($ultMov && !empty($ultMov['id_museo_destino'])) {
                $stmtM = $db->prepare("SELECT id_museo, nombre_museo, responsable_museo FROM museos WHERE id_museo = :id LIMIT 1");
                $stmtM->execute(['id' => $ultMov['id_museo_destino']]);
                $museoMov = $stmtM->fetch(PDO::FETCH_ASSOC);
                if ($museoMov) {
                    return [
                        'tipo_origen' => 'museo',
                        'id_museo' => (int)$museoMov['id_museo'],
                        'nombre_museo' => $museoMov['nombre_museo'],
                        'responsable_origen' => $museoMov['responsable_museo'] ?? ($ultMov['responsable_destino'] ?? ''),
                        'lugar_origen' => $museoMov['nombre_museo'],
                        'ubicacion_original' => $ubicacionFisica,
                        'fuente' => 'movimiento_previo'
                    ];
                }
            }
        }

        $ubicacionLim = trim($ubicacionFisica ?? '');
        if (empty($ubicacionLim)) {
            return [
                'tipo_origen' => 'museo',
                'id_museo' => null,
                'nombre_museo' => '',
                'responsable_origen' => '',
                'lugar_origen' => '',
                'ubicacion_original' => '',
                'fuente' => 'vacio'
            ];
        }

        // 2. Normalización para búsqueda de texto sin acentos
        $unwanted = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'n'];
        $norm = function($str) use ($unwanted) {
            return strtolower(strtr(trim($str), $unwanted));
        };

        $locNorm = $norm($ubicacionLim);

        // Obtener todos los museos activos
        $stmtAll = $db->query("SELECT id_museo, nombre_museo, responsable_museo FROM museos WHERE status = 1 ORDER BY id_museo ASC");
        $museos = $stmtAll ? $stmtAll->fetchAll(PDO::FETCH_ASSOC) : [];
        $museosById = [];
        foreach ($museos as $m) {
            $museosById[$m['id_museo']] = $m;
        }

        // A. Coincidencia exacta o contenida con el nombre oficial del museo
        foreach ($museos as $m) {
            $mNorm = $norm($m['nombre_museo']);
            if ($locNorm === $mNorm || strpos($locNorm, $mNorm) !== false || strpos($mNorm, $locNorm) !== false) {
                return [
                    'tipo_origen' => 'museo',
                    'id_museo' => (int)$m['id_museo'],
                    'nombre_museo' => $m['nombre_museo'],
                    'responsable_origen' => $m['responsable_museo'] ?? '',
                    'lugar_origen' => $m['nombre_museo'],
                    'ubicacion_original' => $ubicacionLim,
                    'fuente' => 'coincidencia_nombre'
                ];
            }
        }

        // B. Diccionario de alias / acrónimos históricos para piezas registradas
        $aliases = [
            1 => ['acuarela'],
            2 => ['adolfo lopez mateos', 'lopez mateos'],
            3 => ['antonio ruiz perez', 'ruiz perez'],
            4 => ['antropologia', 'mahem', 'antropologia e historia'],
            5 => ['apaxco', 'arqueologico de apaxco'],
            6 => ['arte moderno', 'mam'],
            7 => ['bellas artes'],
            8 => ['plaza estado de mexico'],
            9 => ['ciencias naturales'],
            10 => ['cosmovitral', 'jardin botanico'],
            11 => ['culturas populares'],
            12 => ['jose ma. luis mora', 'luis mora', 'jose maria luis mora'],
            13 => ['roman pina chan', 'pina chan', 'tenango'],
            14 => ['estampa', 'la estampa'],
            15 => ['felipe santiago'],
            16 => ['pagaza', 'joaquin arcadio'],
            17 => ['velasco', 'jose maria velasco'],
            18 => ['mineria del oro', 'el oro'],
            19 => ['nishizawa'],
            20 => ['numismatica'],
            21 => ['ocuilan'],
            22 => ['virreinal', 'zinacantepec'],
            23 => ['isidro fabela', 'atlacomulco'],
            24 => ['torres bicentenario'],
            25 => ['casa toluca', 'boveda casa toluca'],
            26 => ['patrimonio cultural'],
            27 => ['acervo cultural'],
            28 => ['departamento de museos'],
            29 => ['biblioteca publica'],
            30 => ['archivo historico'],
            31 => ['cineteca']
        ];

        foreach ($aliases as $idM => $aliasList) {
            foreach ($aliasList as $al) {
                if (strpos($locNorm, $norm($al)) !== false) {
                    $m = $museosById[$idM] ?? null;
                    if ($m) {
                        return [
                            'tipo_origen' => 'museo',
                            'id_museo' => (int)$m['id_museo'],
                            'nombre_museo' => $m['nombre_museo'],
                            'responsable_origen' => $m['responsable_museo'] ?? '',
                            'lugar_origen' => $m['nombre_museo'],
                            'ubicacion_original' => $ubicacionLim,
                            'fuente' => 'alias_museo'
                        ];
                    }
                }
            }
        }

        // C. No coincide con museo: asignar como unidad o dependencia libre
        return [
            'tipo_origen' => 'unidad',
            'id_museo' => null,
            'nombre_museo' => '',
            'responsable_origen' => '',
            'lugar_origen' => $ubicacionLim,
            'ubicacion_original' => $ubicacionLim,
            'fuente' => 'ubicacion_personalizada'
        ];
    }

    /**
     * Obtiene los datos detallados de una pieza según su catálogo
     */
    public static function obtenerDetallePieza($tipoAcervo, $idPieza)
    {
        $db = Db::connect();
        $table = '';
        $pk = '';
        $titleCol = 'nombre_titulo_pieza';

        switch ($tipoAcervo) {
            case 'general':
                $table = 'acervo_general';
                $pk = 'id_acervo_general';
                break;
            case 'arqueologico':
                $table = 'acervo_arqueologico';
                $pk = 'id_acervo_arq';
                break;
            case 'numismatica':
                $table = 'acervo_numismatica';
                $pk = 'id_acervo_numismatica';
                $titleCol = 'denominacion';
                break;
            default:
                return null;
        }

        $sql = "SELECT *, {$titleCol} AS titulo FROM {$table} WHERE {$pk} = :id LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $idPieza]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Actualiza la ubicación física de una pieza
     */
    public static function actualizarUbicacionPieza($tipoAcervo, $idPieza, $nuevaUbicacion)
    {
        $db = Db::connect();
        $table = '';
        $pk = '';

        switch ($tipoAcervo) {
            case 'general':
                $table = 'acervo_general';
                $pk = 'id_acervo_general';
                break;
            case 'arqueologico':
                $table = 'acervo_arqueologico';
                $pk = 'id_acervo_arq';
                break;
            case 'numismatica':
                $table = 'acervo_numismatica';
                $pk = 'id_acervo_numismatica';
                break;
            default:
                return false;
        }

        $sql = "UPDATE {$table} SET ubicacion_fisica = :ubicacion, updated_at = NOW() WHERE {$pk} = :id";
        $stmt = $db->prepare($sql);
        return $stmt->execute([
            'ubicacion' => $nuevaUbicacion,
            'id' => $idPieza
        ]);
    }

    /**
     * Actualiza la colección asignada a una pieza en su tabla de acervo correspondiente
     */
    public static function actualizarColeccionPieza($tipoAcervo, $idPieza, $nuevaColeccion)
    {
        $nuevaColeccion = trim((string)$nuevaColeccion);
        if (empty($nuevaColeccion)) {
            return false;
        }

        $db = Db::connect();
        $table = '';
        $pk = '';

        switch ($tipoAcervo) {
            case 'general':
                $table = 'acervo_general';
                $pk = 'id_acervo_general';
                break;
            case 'arqueologico':
                $table = 'acervo_arqueologico';
                $pk = 'id_acervo_arq';
                break;
            case 'numismatica':
                $table = 'acervo_numismatica';
                $pk = 'id_acervo_numismatica';
                break;
            default:
                return false;
        }

        $sql = "UPDATE {$table} SET coleccion = :coleccion, updated_at = NOW() WHERE {$pk} = :id";
        $stmt = $db->prepare($sql);
        return $stmt->execute([
            'coleccion' => $nuevaColeccion,
            'id' => (int)$idPieza
        ]);
    }

    /**
     * Inserta un nuevo movimiento
     */
    public static function addMovimiento($data)
    {
        return parent::add(self::$table, $data);
    }

    /**
     * Actualiza un movimiento
     */
    public static function updateMovimiento($id, $data)
    {
        $haystack = [self::$primaryKey => $id];
        return parent::update(self::$table, $haystack, $data);
    }

    /**
     * Obtiene la lista estructurada de colecciones disponibles
     * organizada en secciones (Colecciones e Historia Natural),
     * con los siglos ordenados ascendentemente (Siglo XV a Siglo XX)
     * y excluyendo etiquetas genéricas como "Acervo General"
     * 
     * @return array
     */
    public static function getColeccionesDisponibles()
    {
        $db = Db::connect();
        $raw = [];

        try {
            $stmt = $db->query("
                SELECT nombre_coleccion 
                FROM colecciones 
                WHERE status = 1 
                  AND nombre_coleccion IS NOT NULL 
                  AND TRIM(nombre_coleccion) != '' 
                ORDER BY id_coleccion ASC
            ");
            if ($stmt) {
                while ($r = $stmt->fetchColumn()) {
                    $c = trim($r);
                    if ($c !== '' && !in_array($c, $raw, true)) {
                        $raw[] = $c;
                    }
                }
            }
        } catch (Throwable $t) {}

        $historiaNaturalKeys = ['historia natural', 'osteología', 'osteologia', 'rocas y minerales', 'taxidermia'];
        $generales = [];
        $historia = [];

        foreach ($raw as $col) {
            $c = trim($col);
            $cLower = mb_strtolower($c, 'UTF-8');
            if ($c === '' || in_array($cLower, ['acervo general', 'colección', 'coleccion', 'n/a', 'no aplica', 'sin colección', 'sin coleccion'], true)) {
                continue;
            }

            if (in_array($cLower, $historiaNaturalKeys, true)) {
                if (!in_array($c, $historia, true)) {
                    $historia[] = $c;
                }
            } else {
                if (!in_array($c, $generales, true)) {
                    $generales[] = $c;
                }
            }
        }

        // Asegurar que las opciones de Historia Natural existan en su sección
        $defaultHistoria = ['Historia Natural', 'Osteología', 'Rocas y minerales', 'Taxidermia'];
        foreach ($defaultHistoria as $dh) {
            $dhLower = mb_strtolower($dh, 'UTF-8');
            $yaEsta = false;
            foreach ($historia as $h) {
                if (mb_strtolower($h, 'UTF-8') === $dhLower) {
                    $yaEsta = true;
                    break;
                }
            }
            if (!$yaEsta) {
                $historia[] = $dh;
            }
        }

        // Ordenar Historia Natural: primero "Historia Natural", luego sus disciplinas
        usort($historia, function($a, $b) {
            if (mb_strtolower(trim($a), 'UTF-8') === 'historia natural') return -1;
            if (mb_strtolower(trim($b), 'UTF-8') === 'historia natural') return 1;
            return self::compararColecciones($a, $b);
        });

        // Ordenar Colecciones: alfabéticamente y siglos en orden cronológico ascendente (XV a XX)
        usort($generales, function($a, $b) {
            return self::compararColecciones($a, $b);
        });

        return [
            'Colecciones'      => array_values($generales),
            'Historia Natural' => array_values($historia)
        ];
    }

    /**
     * Compara dos nombres de colección para ordenamiento:
     * - Si ambos son "Siglo <romano>", compara el valor numérico (XV < XVI < XVII < XVIII < XIX < XX)
     * - De lo contrario, orden alfabético insensible a mayúsculas y acentos
     */
    private static function compararColecciones($a, $b)
    {
        $isSigloA = preg_match('/^siglo\s+([ivxlcdm]+)$/iu', trim($a), $mA);
        $isSigloB = preg_match('/^siglo\s+([ivxlcdm]+)$/iu', trim($b), $mB);

        if ($isSigloA && $isSigloB) {
            $numA = self::romanoAEntero($mA[1]);
            $numB = self::romanoAEntero($mB[1]);
            return $numA <=> $numB;
        }

        $table = [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'
        ];
        $normA = strtolower(strtr($a, $table));
        $normB = strtolower(strtr($b, $table));

        return strcmp($normA, $normB);
    }

    /**
     * Devuelve las condiciones SQL para filtrar piezas según la colección solicitada
     * considerando coincidencia exacta, equivalencias semánticas e históricas de los catálogos.
     * 
     * @param string $coleccion
     * @return array ['gen' => string, 'arq' => string, 'num' => string]
     */
    public static function getCondicionesColeccionSql($coleccion)
    {
        $colLower = mb_strtolower(trim((string)$coleccion), 'UTF-8');
        if ($colLower === '' || $colLower === '__todas__' || $colLower === 'todas') {
            return [
                'gen' => '1=1',
                'arq' => '1=1',
                'num' => '1=1'
            ];
        }
        $safeCol = addslashes(trim((string)$coleccion));

        switch ($colLower) {
            case 'arqueológico':
            case 'arqueologico':
                return [
                    'gen' => "coleccion LIKE '%Arqueol%'",
                    'arq' => "(coleccion IS NULL OR TRIM(coleccion) = '' OR coleccion LIKE '%Arqueol%' OR coleccion = 'Sin colección' OR coleccion = 'Sin coleccion')",
                    'num' => "coleccion LIKE '%Arqueol%'"
                ];
            case 'numismática':
            case 'numismatica':
                return [
                    'gen' => "coleccion LIKE '%Numismat%'",
                    'arq' => "coleccion LIKE '%Numismat%'",
                    'num' => "(coleccion IS NULL OR TRIM(coleccion) = '' OR coleccion LIKE '%Numismat%')"
                ];
            case 'historia natural':
                return [
                    'gen' => "(coleccion LIKE '%Historia Natural%' OR coleccion LIKE '%Ciencias Naturales%')",
                    'arq' => "(coleccion LIKE '%Historia Natural%' OR coleccion LIKE '%Ciencias Naturales%')",
                    'num' => "(coleccion LIKE '%Historia Natural%' OR coleccion LIKE '%Ciencias Naturales%')"
                ];
            case 'osteología':
            case 'osteologia':
                return [
                    'gen' => "coleccion LIKE '%Osteolog%'",
                    'arq' => "coleccion LIKE '%Osteolog%'",
                    'num' => "coleccion LIKE '%Osteolog%'"
                ];
            case 'rocas y minerales':
            case 'rocas':
            case 'minerales':
                return [
                    'gen' => "(coleccion LIKE '%Roca%' OR coleccion LIKE '%Mineral%')",
                    'arq' => "(coleccion LIKE '%Roca%' OR coleccion LIKE '%Mineral%')",
                    'num' => "(coleccion LIKE '%Roca%' OR coleccion LIKE '%Mineral%')"
                ];
            case 'taxidermia':
                return [
                    'gen' => "coleccion LIKE '%Taxiderm%'",
                    'arq' => "coleccion LIKE '%Taxiderm%'",
                    'num' => "coleccion LIKE '%Taxiderm%'"
                ];
            case 'libros':
                return [
                    'gen' => "(coleccion LIKE '%Libro%' OR coleccion LIKE '%Bibliograf%')",
                    'arq' => "coleccion LIKE '%Libro%'",
                    'num' => "coleccion LIKE '%Libro%'"
                ];
            case 'alfarería':
            case 'alfareria':
                return [
                    'gen' => "(coleccion LIKE '%Alfarer%' OR coleccion LIKE '%Ceramic%')",
                    'arq' => "(coleccion LIKE '%Alfarer%' OR coleccion LIKE '%Ceramic%')",
                    'num' => "coleccion LIKE '%Alfarer%'"
                ];
            case 'arte moderno':
                return [
                    'gen' => "coleccion LIKE '%Arte Moderno%'",
                    'arq' => "coleccion LIKE '%Arte Moderno%'",
                    'num' => "coleccion LIKE '%Arte Moderno%'"
                ];
            case 'siglo xx':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XX%' OR coleccion LIKE '%s. XX%')",
                    'arq' => "coleccion LIKE '%Siglo XX%'",
                    'num' => "coleccion LIKE '%Siglo XX%'"
                ];
            case 'siglo xix':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XIX%' OR coleccion LIKE '%s. XIX%')",
                    'arq' => "coleccion LIKE '%Siglo XIX%'",
                    'num' => "coleccion LIKE '%Siglo XIX%'"
                ];
            case 'siglo xviii':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XVIII%' OR coleccion LIKE '%s. XVIII%')",
                    'arq' => "coleccion LIKE '%Siglo XVIII%'",
                    'num' => "coleccion LIKE '%Siglo XVIII%'"
                ];
            case 'siglo xvii':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XVII%' OR coleccion LIKE '%s. XVII%')",
                    'arq' => "coleccion LIKE '%Siglo XVII%'",
                    'num' => "coleccion LIKE '%Siglo XVII%'"
                ];
            case 'siglo xvi':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XVI%' OR coleccion LIKE '%s. XVI%')",
                    'arq' => "coleccion LIKE '%Siglo XVI%'",
                    'num' => "coleccion LIKE '%Siglo XVI%'"
                ];
            case 'siglo xv':
                return [
                    'gen' => "(coleccion LIKE '%Siglo XV%' OR coleccion LIKE '%s. XV%')",
                    'arq' => "coleccion LIKE '%Siglo XV%'",
                    'num' => "coleccion LIKE '%Siglo XV%'"
                ];
            case 'virreinal':
                return [
                    'gen' => "coleccion LIKE '%Virrein%'",
                    'arq' => "coleccion LIKE '%Virrein%'",
                    'num' => "coleccion LIKE '%Virrein%'"
                ];
            case 'textiles':
                return [
                    'gen' => "coleccion LIKE '%Textil%'",
                    'arq' => "coleccion LIKE '%Textil%'",
                    'num' => "coleccion LIKE '%Textil%'"
                ];
            case 'cartonería':
            case 'cartoneria':
                return [
                    'gen' => "coleccion LIKE '%Carton%'",
                    'arq' => "coleccion LIKE '%Carton%'",
                    'num' => "coleccion LIKE '%Carton%'"
                ];
            case 'máscaras':
            case 'mascaras':
                return [
                    'gen' => "(coleccion LIKE '%Máscara%' OR coleccion LIKE '%Mascara%')",
                    'arq' => "coleccion LIKE '%Mascara%'",
                    'num' => "coleccion LIKE '%Mascara%'"
                ];
            case 'maquetas':
                return [
                    'gen' => "coleccion LIKE '%Maqueta%'",
                    'arq' => "coleccion LIKE '%Maqueta%'",
                    'num' => "coleccion LIKE '%Maqueta%'"
                ];
            case 'juguetes':
                return [
                    'gen' => "coleccion LIKE '%Juguete%'",
                    'arq' => "coleccion LIKE '%Juguete%'",
                    'num' => "coleccion LIKE '%Juguete%'"
                ];
            case 'nacimientos':
                return [
                    'gen' => "coleccion LIKE '%Nacimiento%'",
                    'arq' => "coleccion LIKE '%Nacimiento%'",
                    'num' => "coleccion LIKE '%Nacimiento%'"
                ];
            case 'papelería':
            case 'papeleria':
                return [
                    'gen' => "coleccion LIKE '%Papeler%'",
                    'arq' => "coleccion LIKE '%Papeler%'",
                    'num' => "coleccion LIKE '%Papeler%'"
                ];
            case 'documentos':
                return [
                    'gen' => "coleccion LIKE '%Documento%'",
                    'arq' => "coleccion LIKE '%Documento%'",
                    'num' => "coleccion LIKE '%Documento%'"
                ];
            case 'manualidades':
                return [
                    'gen' => "coleccion LIKE '%Manualidad%'",
                    'arq' => "coleccion LIKE '%Manualidad%'",
                    'num' => "coleccion LIKE '%Manualidad%'"
                ];
            case 'objeto histórico':
            case 'objeto historico':
                $c = "(coleccion LIKE '%Históric%' OR coleccion LIKE '%Historic%')";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época postclásica':
            case 'epoca postclasica':
                $c = "(coleccion LIKE '%Postclásic%' OR coleccion LIKE '%Postclasic%' OR coleccion LIKE '%Posclásic%' OR coleccion LIKE '%Posclasic%')";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época clásica':
            case 'epoca clasica':
                $c = "(coleccion LIKE '%Clásic%' OR coleccion LIKE '%Clasic%')";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época arcaica':
            case 'epoca arcaica':
                $c = "coleccion LIKE '%Arcaic%'";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época azteca':
            case 'epoca azteca':
                $c = "coleccion LIKE '%Aztec%'";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época colonial':
            case 'epoca colonial':
                $c = "coleccion LIKE '%Colonial%'";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            case 'época moderna':
            case 'epoca moderna':
                $c = "(coleccion LIKE '%Época Moderna%' OR coleccion LIKE '%Epoca Moderna%' OR coleccion = 'Época Moderna')";
                return ['gen' => $c, 'arq' => $c, 'num' => $c];
            default:
                $clean = preg_replace('/[^\p{L}\p{N}\s]/u', '', $colLower);
                $cond = "(coleccion = '{$safeCol}' OR coleccion LIKE '%" . addslashes($clean) . "%')";
                return ['gen' => $cond, 'arq' => $cond, 'num' => $cond];
        }
    }

    /**
     * Mapea una denominación o etiqueta textual registrada en una pieza
     * a su correspondiente colección oficial del catálogo
     * 
     * @param string $rawName
     * @param string $tipo
     * @return string
     */
    private static function mapearEtiquetaAColeccionOficial($rawName, $tipo)
    {
        $norm = mb_strtolower(trim((string)$rawName), 'UTF-8');
        if ($tipo === 'arqueologico' && ($norm === '' || $norm === 'sin colección' || $norm === 'sin coleccion' || $norm === 'n/a')) {
            return 'Arqueológico';
        }
        if ($tipo === 'numismatica' && ($norm === '' || $norm === 'numismática' || $norm === 'numismatica')) {
            return 'Numismática';
        }

        // Siglos
        if (preg_match('/(?:siglo|s\.)\s*xv\b/i', $norm)) return 'Siglo XV';
        if (preg_match('/(?:siglo|s\.)\s*xvi\b/i', $norm)) return 'Siglo XVI';
        if (preg_match('/(?:siglo|s\.)\s*xvii\b/i', $norm)) return 'Siglo XVII';
        if (preg_match('/(?:siglo|s\.)\s*xviii\b/i', $norm)) return 'Siglo XVIII';
        if (preg_match('/(?:siglo|s\.)\s*xix\b/i', $norm)) return 'Siglo XIX';
        if (preg_match('/(?:siglo|s\.)\s*xx\b/i', $norm)) return 'Siglo XX';

        // Específicos
        if (strpos($norm, 'arte moderno') !== false) return 'Arte Moderno';
        if (strpos($norm, 'textil') !== false) return 'Textiles';
        if (strpos($norm, 'libro') !== false || strpos($norm, 'bibliograf') !== false) return 'Libros';
        if (strpos($norm, 'alfarer') !== false || strpos($norm, 'ceramic') !== false) return 'Alfarería';
        if (strpos($norm, 'virrein') !== false) return 'Virreinal';
        if (strpos($norm, 'numismat') !== false) return 'Numismática';
        if (strpos($norm, 'arqueol') !== false) return 'Arqueológico';
        if (strpos($norm, 'osteolog') !== false) return 'Osteología';
        if (strpos($norm, 'taxiderm') !== false) return 'Taxidermia';
        if (strpos($norm, 'roca') !== false || strpos($norm, 'mineral') !== false) return 'Rocas y minerales';
        if (strpos($norm, 'historia natural') !== false || strpos($norm, 'ciencias naturales') !== false) return 'Historia Natural';
        if (strpos($norm, 'carton') !== false) return 'Cartonería';
        if (strpos($norm, 'mascara') !== false || strpos($norm, 'máscara') !== false) return 'Máscaras';
        if (strpos($norm, 'maqueta') !== false) return 'Maquetas';
        if (strpos($norm, 'juguete') !== false) return 'Juguetes';
        if (strpos($norm, 'nacimiento') !== false) return 'Nacimientos';
        if (strpos($norm, 'papeler') !== false) return 'Papelería';
        if (strpos($norm, 'documento') !== false) return 'Documentos';
        if (strpos($norm, 'manualidad') !== false) return 'Manualidades';
        if (strpos($norm, 'arcaic') !== false) return 'Época Arcaica';
        if (strpos($norm, 'aztec') !== false) return 'Época Azteca';
        if (strpos($norm, 'colonial') !== false) return 'Época Colonial';
        if (strpos($norm, 'postclasic') !== false || strpos($norm, 'posclasic') !== false || strpos($norm, 'postclásic') !== false || strpos($norm, 'posclásic') !== false) return 'Época Postclásica';
        if (strpos($norm, 'clasic') !== false || strpos($norm, 'clásic') !== false) return 'Época Clásica';
        if (strpos($norm, 'historic') !== false || strpos($norm, 'históric') !== false) return 'Objeto Histórico';

        return trim((string)$rawName);
    }

    /**
     * Obtiene el resumen consolidado de colecciones y recuento de piezas
     * divididas en Colecciones, Historia Natural y Otras Colecciones
     * 
     * @return array
     */
    public static function getResumenColeccionesConPiezas()
    {
        $db = Db::connect();

        $sql = "
            SELECT 
                'general' AS tipo,
                COALESCE(NULLIF(TRIM(coleccion), ''), 'Sin colección') AS col_nombre,
                COUNT(*) as cnt
            FROM acervo_general
            WHERE status = 1 AND estatus_revision = 'aprobado'
            GROUP BY col_nombre

            UNION ALL

            SELECT 
                'arqueologico' AS tipo,
                COALESCE(NULLIF(TRIM(coleccion), ''), 'Arqueológico') AS col_nombre,
                COUNT(*) as cnt
            FROM acervo_arqueologico
            WHERE status = 1 AND estatus_revision = 'aprobado'
            GROUP BY col_nombre

            UNION ALL

            SELECT 
                'numismatica' AS tipo,
                COALESCE(NULLIF(TRIM(coleccion), ''), 'Numismática') AS col_nombre,
                COUNT(*) as cnt
            FROM acervo_numismatica
            WHERE status = 1 AND estatus_revision = 'aprobado'
            GROUP BY col_nombre
        ";

        $stmt = $db->query($sql);
        $rawRows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $oficiales = self::getColeccionesDisponibles();
        $summary = [
            'Colecciones'      => [],
            'Historia Natural' => [],
            'Otras Colecciones'=> []
        ];

        foreach ($oficiales['Colecciones'] as $c) {
            $summary['Colecciones'][$c] = [
                'nombre'       => $c,
                'categoria'    => 'Colecciones',
                'total'        => 0,
                'general'      => 0,
                'arqueologico' => 0,
                'numismatica'  => 0
            ];
        }
        foreach ($oficiales['Historia Natural'] as $c) {
            $summary['Historia Natural'][$c] = [
                'nombre'       => $c,
                'categoria'    => 'Historia Natural',
                'total'        => 0,
                'general'      => 0,
                'arqueologico' => 0,
                'numismatica'  => 0
            ];
        }

        $granTotal = 0;
        $granGen = 0;
        $granArq = 0;
        $granNum = 0;

        foreach ($rawRows as $row) {
            $rawName = trim($row['col_nombre']);
            $tipo = $row['tipo'];
            $cnt = (int)$row['cnt'];

            $granTotal += $cnt;
            if ($tipo === 'general') $granGen += $cnt;
            elseif ($tipo === 'arqueologico') $granArq += $cnt;
            elseif ($tipo === 'numismatica') $granNum += $cnt;

            $mapped = self::mapearEtiquetaAColeccionOficial($rawName, $tipo);
            if (isset($summary['Colecciones'][$mapped])) {
                $summary['Colecciones'][$mapped]['total'] += $cnt;
                $summary['Colecciones'][$mapped][$tipo] += $cnt;
            } elseif (isset($summary['Historia Natural'][$mapped])) {
                $summary['Historia Natural'][$mapped]['total'] += $cnt;
                $summary['Historia Natural'][$mapped][$tipo] += $cnt;
            } else {
                if (!isset($summary['Otras Colecciones'][$mapped])) {
                    $summary['Otras Colecciones'][$mapped] = [
                        'nombre'       => $mapped,
                        'categoria'    => 'Otras Colecciones',
                        'total'        => 0,
                        'general'      => 0,
                        'arqueologico' => 0,
                        'numismatica'  => 0
                    ];
                }
                $summary['Otras Colecciones'][$mapped]['total'] += $cnt;
                $summary['Otras Colecciones'][$mapped][$tipo] += $cnt;
            }
        }

        // Filtrar y ordenar 'Otras Colecciones' excluyendo nulos/genéricos vacíos
        $otras = array_filter($summary['Otras Colecciones'], function($item) {
            $norm = mb_strtolower(trim($item['nombre']), 'UTF-8');
            return !in_array($norm, ['', 'sin colección', 'sin coleccion', 'n/a', 'no aplica'], true) && $item['total'] > 0;
        });
        usort($otras, function($a, $b) {
            return $b['total'] <=> $a['total'];
        });

        // Contar colecciones que tienen al menos 1 pieza registrada
        $activas = 0;
        foreach ($summary['Colecciones'] as $item) {
            if ($item['total'] > 0) $activas++;
        }
        foreach ($summary['Historia Natural'] as $item) {
            if ($item['total'] > 0) $activas++;
        }
        $activas += count($otras);

        return [
            'totales' => [
                'total_piezas'      => $granTotal,
                'total_general'     => $granGen,
                'total_arqueologico'=> $granArq,
                'total_numismatica' => $granNum,
                'total_colecciones' => $activas
            ],
            'secciones' => [
                'Colecciones'      => array_values($summary['Colecciones']),
                'Historia Natural' => array_values($summary['Historia Natural']),
                'Otras Colecciones'=> array_values($otras)
            ]
        ];
    }

    /**
     * Obtiene las piezas correspondientes a una colección con paginación,
     * filtros por catálogo y término de búsqueda
     * 
     * @param string $coleccion
     * @param string $tipoAcervo 'todos'|'general'|'arqueologico'|'numismatica'
     * @param string $search
     * @param int $page
     * @param int $perPage
     * @return array
     */
    public static function getPiezasPorColeccion($coleccion, $tipoAcervo = 'todos', $search = '', $page = 1, $perPage = 12)
    {
        $db = Db::connect();
        $conds = self::getCondicionesColeccionSql($coleccion);

        $subqueries = [];
        if ($tipoAcervo === 'todos' || $tipoAcervo === 'general') {
            $subqueries[] = "
                SELECT 'general' AS tipo_acervo, 
                       id_acervo_general AS id_pieza, 
                       codigo_interno, 
                       no_inventario, 
                       nombre_titulo_pieza AS titulo, 
                       COALESCE(coleccion, '') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_general 
                WHERE status = 1 AND estatus_revision = 'aprobado' AND {$conds['gen']}
            ";
        }

        if ($tipoAcervo === 'todos' || $tipoAcervo === 'arqueologico') {
            $subqueries[] = "
                SELECT 'arqueologico' AS tipo_acervo, 
                       id_acervo_arq AS id_pieza, 
                       codigo_interno, 
                       no_inventario_scyt AS no_inventario, 
                       nombre_titulo_pieza AS titulo, 
                       COALESCE(NULLIF(coleccion, ''), 'Arqueológico') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_arqueologico 
                WHERE status = 1 AND estatus_revision = 'aprobado' AND {$conds['arq']}
            ";
        }

        if ($tipoAcervo === 'todos' || $tipoAcervo === 'numismatica') {
            $subqueries[] = "
                SELECT 'numismatica' AS tipo_acervo, 
                       id_acervo_numismatica AS id_pieza, 
                       codigo_interno, 
                       no_inventario, 
                       denominacion AS titulo, 
                       COALESCE(NULLIF(coleccion, ''), 'Numismática') AS coleccion,
                       fotografia, 
                       ubicacion_fisica, 
                       estado_conservacion 
                FROM acervo_numismatica 
                WHERE status = 1 AND estatus_revision = 'aprobado' AND {$conds['num']}
            ";
        }

        if (empty($subqueries)) {
            return [
                'total' => 0,
                'page' => (int)$page,
                'per_page' => (int)$perPage,
                'total_pages' => 0,
                'piezas' => []
            ];
        }

        $unionSql = implode(' UNION ALL ', $subqueries);
        $where = [];
        $params = [];

        if (!empty($search)) {
            $term = '%' . trim($search) . '%';
            $where[] = "(u.codigo_interno LIKE :s1 OR u.no_inventario LIKE :s2 OR u.titulo LIKE :s3 OR u.ubicacion_fisica LIKE :s4 OR u.coleccion LIKE :s5)";
            $params['s1'] = $term;
            $params['s2'] = $term;
            $params['s3'] = $term;
            $params['s4'] = $term;
            $params['s5'] = $term;
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        $countSql = "SELECT COUNT(*) FROM ({$unionSql}) AS u {$whereSql}";
        $stmtCount = $db->prepare($countSql);
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $page = max(1, (int)$page);
        $perPage = max(1, min(100, (int)$perPage));
        $totalPages = $total > 0 ? (int)ceil($total / $perPage) : 1;
        $offset = ($page - 1) * $perPage;

        $dataSql = "SELECT u.* FROM ({$unionSql}) AS u {$whereSql} ORDER BY u.titulo ASC LIMIT {$perPage} OFFSET {$offset}";
        $stmtData = $db->prepare($dataSql);
        $stmtData->execute($params);
        $rows = $stmtData->fetchAll(PDO::FETCH_ASSOC);

        $mapaEnCurso = self::getMovimientosEnCursoMapa();
        $mapaRest = self::getRestauracionesEnCursoMapa();

        foreach ($rows as &$r) {
            $r['fotografia_url'] = !empty($r['fotografia']) ? 'assets/uploads/' . $r['fotografia'] : '';
            $r['origen_detectado'] = self::resolverOrigenPieza($r['ubicacion_fisica'] ?? '', $r['tipo_acervo'], $r['id_pieza']);
            $keyMov = $r['tipo_acervo'] . '_' . (int)$r['id_pieza'];
            $r['movimiento_en_curso'] = $mapaEnCurso[$keyMov] ?? null;
            $r['restauracion_en_curso'] = $mapaRest[$keyMov] ?? self::detectarRestauracionPorEstado($r['estado_conservacion'] ?? '');
            $r['disponible_para_movimiento'] = ($r['movimiento_en_curso'] === null && $r['restauracion_en_curso'] === null);
        }

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'piezas' => $rows
        ];
    }

    /**
     * Convierte un número romano a entero para ordenamiento cronológico
     */
    private static function romanoAEntero($romano)
    {
        $map = ['M' => 1000, 'D' => 500, 'C' => 100, 'L' => 50, 'X' => 10, 'V' => 5, 'I' => 1];
        $romano = strtoupper(trim($romano));
        $res = 0;
        $prev = 0;
        for ($i = strlen($romano) - 1; $i >= 0; $i--) {
            $val = $map[$romano[$i]] ?? 0;
            if ($val < $prev) {
                $res -= $val;
            } else {
                $res += $val;
                $prev = $val;
            }
        }
        return $res;
    }
}
