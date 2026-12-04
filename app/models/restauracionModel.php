<?php

class RestauracionModel extends Model
{
    public const ESTADO_RESTAURACION = 'En Restauración';
    protected static $table = 'restauracion_historial';
    protected static $tableNotas = 'restauracion_notas';
    protected static $primaryKey = 'id_restauracion';

    /**
     * Determina si un registro activo en restauración aún requiere completar sus datos iniciales
     * (Responsable/Taller y Fecha estimada de conclusión) antes de registrar notas o finalizar.
     */
    public static function requiereDatosIngreso(array $row): bool
    {
        if (($row['estatus'] ?? '') !== 'en_restauracion') {
            return false;
        }
        $resp = trim((string)($row['responsable_restauracion'] ?? ''));
        $fechaEst = trim((string)($row['fecha_estimada_fin'] ?? ''));
        $docPdf = trim((string)($row['documento_pdf'] ?? ''));
        return ($resp === '' || $fechaEst === '' || $docPdf === '');
    }

    /**
     * Determina si un estado de conservación corresponde a "En Restauración"
     */
    public static function esEstadoEnRestauracion(?string $estado): bool
    {
        if ($estado === null) {
            return false;
        }
        $norm = mb_strtolower(trim($estado), 'UTF-8');
        $norm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $norm);
        return $norm === 'en restauracion';
    }

    /**
     * Retorna metadatos de la tabla según el tipo de acervo
     */
    public static function getTablaMeta(string $tipoAcervo): ?array
    {
        switch ($tipoAcervo) {
            case 'general':
                return [
                    'table'     => 'acervo_general',
                    'pk'        => 'id_acervo_general',
                    'title_col' => 'nombre_titulo_pieza',
                    'inv_col'   => 'no_inventario',
                    'id_modulo' => 5,
                    'label'     => 'Acervo General'
                ];
            case 'arqueologico':
                return [
                    'table'     => 'acervo_arqueologico',
                    'pk'        => 'id_acervo_arq',
                    'title_col' => 'nombre_titulo_pieza',
                    'inv_col'   => 'no_inventario_scyt',
                    'id_modulo' => 3,
                    'label'     => 'Acervo Arqueológico'
                ];
            case 'numismatica':
                return [
                    'table'     => 'acervo_numismatica',
                    'pk'        => 'id_acervo_numismatica',
                    'title_col' => 'denominacion',
                    'inv_col'   => 'no_inventario',
                    'id_modulo' => 4,
                    'label'     => 'Acervo Numismático'
                ];
            default:
                return null;
        }
    }

    /**
     * Obtiene los datos actuales de una pieza de cualquier acervo
     */
    public static function obtenerDetallePieza(string $tipoAcervo, int $idPieza): ?array
    {
        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            return null;
        }

        $db = Db::connect();
        $sql = "SELECT *, {$meta['title_col']} AS titulo_normalizado, {$meta['inv_col']} AS inventario_normalizado
                FROM {$meta['table']}
                WHERE {$meta['pk']} = :id
                LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $idPieza]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Actualiza el estado de conservación directamente en la tabla del acervo
     */
    public static function actualizarEstadoConservacionPieza(string $tipoAcervo, int $idPieza, string $nuevoEstado): bool
    {
        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            return false;
        }

        $db = Db::connect();
        $sql = "UPDATE {$meta['table']} SET estado_conservacion = :estado WHERE {$meta['pk']} = :id";
        $stmt = $db->prepare($sql);
        return $stmt->execute([
            'estado' => $nuevoEstado,
            'id'     => $idPieza
        ]);
    }

    /**
     * Genera un folio único secuencial con formato RES-YYYY-XXXX
     */
    public static function generarFolio(?PDO $db = null): string
    {
        if ($db === null) {
            $db = Db::connect();
        }
        $anio = date('Y');
        $prefix = "RES-{$anio}-";
        $stmt = $db->prepare("SELECT folio FROM " . self::$table . " WHERE folio LIKE :prefix ORDER BY id_restauracion DESC LIMIT 1");
        $stmt->execute(['prefix' => $prefix . '%']);
        $last = $stmt->fetchColumn();

        $nextNum = 1;
        if ($last && preg_match('/RES-\d{4}-(\d+)/', (string)$last, $m)) {
            $nextNum = ((int)$m[1]) + 1;
        }

        // Asegurar unicidad ante concurrencia
        for ($i = 0; $i < 20; $i++) {
            $candidate = $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);
            $chk = $db->prepare("SELECT COUNT(*) FROM " . self::$table . " WHERE folio = :folio");
            $chk->execute(['folio' => $candidate]);
            if ((int)$chk->fetchColumn() === 0) {
                return $candidate;
            }
            $nextNum++;
        }

        return $prefix . strtoupper(substr(uniqid(), -5));
    }

    /**
     * Verifica si una pieza cuenta con un préstamo activo vigente en prestamos_transferencias
     */
    public static function getPrestamoActivoPieza(string $tipoAcervo, int $idPieza): ?array
    {
        if ($idPieza <= 0) {
            return null;
        }
        try {
            $db = Db::connect();
            $stmt = $db->prepare(
                "SELECT id_movimiento, folio, tipo_movimiento, estatus, lugar_origen, lugar_destino, fecha_salida, fecha_devolucion_estimada
                 FROM prestamos_transferencias
                 WHERE tipo_acervo = :tipo
                   AND id_pieza = :id
                   AND tipo_movimiento = 'prestamo'
                   AND estatus = 'activo'
                 ORDER BY id_movimiento DESC
                 LIMIT 1"
            );
            $stmt->execute([
                'tipo' => $tipoAcervo,
                'id'   => $idPieza
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Busca si una pieza ya tiene un proceso activo en restauración
     */
    public static function getActivaPorPieza(string $tipoAcervo, int $idPieza): ?array
    {
        $db = Db::connect();
        $stmt = $db->prepare(
            "SELECT * FROM " . self::$table . "
             WHERE tipo_acervo = :tipo AND id_pieza = :id AND estatus = 'en_restauracion'
             ORDER BY id_restauracion DESC LIMIT 1"
        );
        $stmt->execute([
            'tipo' => $tipoAcervo,
            'id'   => $idPieza
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Busca si una pieza tiene una solicitud de restauración pendiente de autorización en Revisión de Acervo
     */
    public static function getPendientePorPieza(string $tipoAcervo, int $idPieza): ?array
    {
        $db = Db::connect();
        $stmt = $db->prepare(
            "SELECT * FROM " . self::$table . "
             WHERE tipo_acervo = :tipo AND id_pieza = :id AND estatus = 'pendiente_revision'
             ORDER BY id_restauracion DESC LIMIT 1"
        );
        $stmt->execute([
            'tipo' => $tipoAcervo,
            'id'   => $idPieza
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Busca si una pieza ya tiene un proceso activo o pendiente de revisión
     */
    public static function getPendienteOActivaPorPieza(string $tipoAcervo, int $idPieza): ?array
    {
        $db = Db::connect();
        $stmt = $db->prepare(
            "SELECT * FROM " . self::$table . "
             WHERE tipo_acervo = :tipo AND id_pieza = :id AND estatus IN ('pendiente_revision', 'en_restauracion')
             ORDER BY id_restauracion DESC LIMIT 1"
        );
        $stmt->execute([
            'tipo' => $tipoAcervo,
            'id'   => $idPieza
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Envía una pieza aprobada a Revisión de Acervo con estado_conservacion = 'En Restauración'
     * resguardando el estado previo en datos_anteriores_edicion para poder revertirlo si se rechaza.
     */
    public static function enviarPiezaARevisionParaRestauracion(
        string $tipoAcervo,
        int $idPieza,
        array $piezaRow,
        ?int $idUsuario = null,
        ?string $observacionRevision = null
    ): bool {
        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            return false;
        }

        // Respaldar únicamente columnas reales de la tabla (excluyendo alias calculados)
        $snapshot = $piezaRow;
        unset($snapshot['titulo_normalizado'], $snapshot['inventario_normalizado']);
        $datosAnteriores = !empty($piezaRow['datos_anteriores_edicion'])
            ? $piezaRow['datos_anteriores_edicion']
            : json_encode($snapshot, JSON_UNESCAPED_UNICODE);

        $obsLimpia = trim((string)($observacionRevision ?? ''));
        if ($obsLimpia === '') {
            $obsLimpia = 'Solicitud de ingreso a En Restauración.';
        }

        $db = Db::connect();
        $sql = "UPDATE {$meta['table']}
                SET estado_conservacion = :estado,
                    datos_anteriores_edicion = :datos_ant,
                    estatus_revision = 'pendiente',
                    status = 0,
                    observacion_revision = :obs_rev,
                    fecha_revision = NULL,
                    id_usuario_revisor = NULL,
                    id_usuario_creador = COALESCE(:id_usuario, id_usuario_creador),
                    updated_at = NOW()
                WHERE {$meta['pk']} = :id";
        $stmt = $db->prepare($sql);
        return $stmt->execute([
            'estado'     => self::ESTADO_RESTAURACION,
            'datos_ant'  => $datosAnteriores,
            'obs_rev'    => $obsLimpia,
            'id_usuario' => $idUsuario ?: null,
            'id'         => $idPieza
        ]);
    }

    /**
     * Restaura una pieza desde datos_anteriores_edicion cuando se cancela una solicitud pendiente
     */
    public static function restaurarPiezaDesdeRespaldo(string $tipoAcervo, int $idPieza, string $estadoFallback = 'Regular'): bool
    {
        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            return false;
        }

        $pieza = self::obtenerDetallePieza($tipoAcervo, $idPieza);
        if (!$pieza) {
            return false;
        }

        $db = Db::connect();
        if (!empty($pieza['datos_anteriores_edicion'])) {
            $orig = json_decode($pieza['datos_anteriores_edicion'], true);
            if (is_array($orig) && !empty($orig)) {
                unset($orig[$meta['pk']], $orig['titulo_normalizado'], $orig['inventario_normalizado']);
                $orig['status'] = 1;
                $orig['estatus_revision'] = 'aprobado';
                $orig['datos_anteriores_edicion'] = null;
                $orig['observacion_revision'] = null;
                $orig['updated_at'] = date('Y-m-d H:i:s');

                $setClauses = [];
                $params = ['pk_id' => $idPieza];
                $i = 0;
                foreach ($orig as $col => $val) {
                    $k = 'c_' . $i++;
                    $setClauses[] = "`{$col}` = :{$k}";
                    $params[$k] = $val;
                }
                $stmt = $db->prepare("UPDATE {$meta['table']} SET " . implode(', ', $setClauses) . " WHERE {$meta['pk']} = :pk_id");
                return $stmt->execute($params);
            }
        }

        $stmt = $db->prepare(
            "UPDATE {$meta['table']}
             SET estado_conservacion = :estado,
                 status = 1,
                 estatus_revision = 'aprobado',
                 datos_anteriores_edicion = NULL,
                 observacion_revision = NULL,
                 updated_at = NOW()
             WHERE {$meta['pk']} = :id"
        );
        return $stmt->execute([
            'estado' => $estadoFallback,
            'id'     => $idPieza
        ]);
    }

    /**
     * Obtiene el listado paginado de historial de restauración y los KPIs consolidados
     */
    public static function getHistorial(array $filtros = [], int $page = 1, int $perPage = 15): array
    {
        $db = Db::connect();
        $where = [];
        $params = [];

        $scopeWhere = [];
        $scopeParams = [];

        $esSuperAdmin = isset($filtros['es_super_admin']) ? (bool)$filtros['es_super_admin'] : true;
        $nombreMuseo = trim((string)($filtros['nombre_museo_usuario'] ?? ''));

        if (!$esSuperAdmin && $nombreMuseo !== '') {
            $scopeWhere[] = "(r.ubicacion_fisica = :scope_museo_eq OR r.ubicacion_fisica LIKE :scope_museo_like)";
            $scopeParams['scope_museo_eq'] = $nombreMuseo;
            $scopeParams['scope_museo_like'] = '%' . $nombreMuseo . '%';
        }

        $where = $scopeWhere;
        $params = $scopeParams;

        $tipoAcervo = trim((string)($filtros['tipo_acervo'] ?? 'todos'));
        if (in_array($tipoAcervo, ['general', 'arqueologico', 'numismatica'], true)) {
            $where[] = "r.tipo_acervo = :tipo_acervo";
            $params['tipo_acervo'] = $tipoAcervo;
        }

        $estatus = trim((string)($filtros['estatus'] ?? 'todos'));
        if (in_array($estatus, ['pendiente_revision', 'en_restauracion', 'finalizada', 'cancelada'], true)) {
            $where[] = "r.estatus = :estatus";
            $params['estatus'] = $estatus;
        }

        $search = trim((string)($filtros['search'] ?? ''));
        if ($search !== '') {
            $where[] = "(r.folio LIKE :q1
                        OR r.codigo_interno LIKE :q2
                        OR r.titulo_pieza LIKE :q3
                        OR r.responsable_restauracion LIKE :q4
                        OR r.ubicacion_fisica LIKE :q5
                        OR r.motivo_ingreso LIKE :q6)";
            $like = '%' . $search . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
            $params['q6'] = $like;
        }

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $scopeWhereSql = !empty($scopeWhere) ? 'WHERE ' . implode(' AND ', $scopeWhere) : '';

        // KPIs globales (respetando alcance territorial del usuario)
        $sqlKpis = "SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN r.estatus = 'pendiente_revision' THEN 1 ELSE 0 END) AS pendientes_revision,
                        SUM(CASE WHEN r.estatus = 'en_restauracion' THEN 1 ELSE 0 END) AS en_restauracion,
                        SUM(CASE WHEN r.estatus = 'finalizada' THEN 1 ELSE 0 END) AS finalizadas,
                        SUM(CASE WHEN r.estatus = 'cancelada' THEN 1 ELSE 0 END) AS canceladas
                    FROM " . self::$table . " r
                    {$scopeWhereSql}";
        $stmtKpi = $db->prepare($sqlKpis);
        $stmtKpi->execute($scopeParams);
        $kpiRow = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: [];

        $sqlNotasKpi = "SELECT COUNT(n.id_nota)
                        FROM " . self::$tableNotas . " n
                        INNER JOIN " . self::$table . " r ON r.id_restauracion = n.id_restauracion
                        {$scopeWhereSql}";
        $stmtNK = $db->prepare($sqlNotasKpi);
        $stmtNK->execute($scopeParams);
        $totalNotasGlobal = (int)$stmtNK->fetchColumn();

        $kpis = [
            'pendientes_revision' => (int)($kpiRow['pendientes_revision'] ?? 0),
            'en_restauracion'     => (int)($kpiRow['en_restauracion'] ?? 0),
            'finalizadas'         => (int)($kpiRow['finalizadas'] ?? 0),
            'canceladas'          => (int)($kpiRow['canceladas'] ?? 0),
            'total'               => (int)($kpiRow['total'] ?? 0),
            'total_notas'         => $totalNotasGlobal
        ];

        // Total filtrado
        $stmtCount = $db->prepare("SELECT COUNT(*) FROM " . self::$table . " r {$whereSql}");
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT r.*,
                       ur.username AS usuario_registro_nombre,
                       uc.username AS usuario_cierre_nombre,
                       (SELECT COUNT(*) FROM " . self::$tableNotas . " n WHERE n.id_restauracion = r.id_restauracion) AS total_notas,
                       (SELECT COUNT(*) FROM " . self::$table . " rp WHERE rp.tipo_acervo = r.tipo_acervo AND rp.id_pieza = r.id_pieza AND rp.id_restauracion < r.id_restauracion) AS ingresos_previos,
                       (SELECT n2.nota FROM " . self::$tableNotas . " n2 WHERE n2.id_restauracion = r.id_restauracion ORDER BY n2.created_at DESC, n2.id_nota DESC LIMIT 1) AS ultima_nota,
                       (SELECT n3.created_at FROM " . self::$tableNotas . " n3 WHERE n3.id_restauracion = r.id_restauracion ORDER BY n3.created_at DESC, n3.id_nota DESC LIMIT 1) AS ultima_nota_fecha
                FROM " . self::$table . " r
                LEFT JOIN bee_users ur ON r.id_usuario_registro = ur.id
                LEFT JOIN bee_users uc ON r.id_usuario_cierre = uc.id
                {$whereSql}
                ORDER BY CASE r.estatus
                            WHEN 'en_restauracion' THEN 0
                            WHEN 'pendiente_revision' THEN 1
                            ELSE 2
                         END ASC,
                         r.fecha_ingreso DESC,
                         r.id_restauracion DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $nowTs = time();
        foreach ($rows as &$row) {
            $meta = self::getTablaMeta($row['tipo_acervo']);
            $row['tipo_acervo_label'] = $meta ? $meta['label'] : ucfirst($row['tipo_acervo']);
            $pieza = self::obtenerDetallePieza($row['tipo_acervo'], (int)$row['id_pieza']);
            $row['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
            $row['documento_pdf_url'] = !empty($row['documento_pdf']) ? 'assets/uploads/' . $row['documento_pdf'] : '';
            $row['estado_actual_pieza'] = $pieza['estado_conservacion'] ?? ($row['estado_posterior'] ?: self::ESTADO_RESTAURACION);

            $startTs = !empty($row['fecha_ingreso']) ? strtotime($row['fecha_ingreso']) : $nowTs;
            $endTs = ($row['estatus'] !== 'en_restauracion' && !empty($row['fecha_finalizacion']))
                ? strtotime($row['fecha_finalizacion'])
                : $nowTs;
            $row['dias_en_restauracion'] = max(0, (int)floor(($endTs - $startTs) / 86400));
            $row['total_notas'] = (int)($row['total_notas'] ?? 0);
            $row['ingresos_previos'] = (int)($row['ingresos_previos'] ?? 0);
            $row['numero_ingreso_pieza'] = $row['ingresos_previos'] + 1;
            $row['requiere_datos_ingreso'] = self::requiereDatosIngreso($row);
        }
        unset($row);

        return [
            'data'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
            'kpis'        => $kpis
        ];
    }

    /**
     * Obtiene el detalle completo de un registro de restauración con su bitácora de notas
     */
    public static function getDetalle(int $idRestauracion): ?array
    {
        if ($idRestauracion <= 0) {
            return null;
        }

        $db = Db::connect();
        $sql = "SELECT r.*,
                       ur.username AS usuario_registro_nombre,
                       uc.username AS usuario_cierre_nombre
                FROM " . self::$table . " r
                LEFT JOIN bee_users ur ON r.id_usuario_registro = ur.id
                LEFT JOIN bee_users uc ON r.id_usuario_cierre = uc.id
                WHERE r.id_restauracion = :id
                LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $idRestauracion]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $meta = self::getTablaMeta($row['tipo_acervo']);
        $row['tipo_acervo_label'] = $meta ? $meta['label'] : ucfirst($row['tipo_acervo']);

        $pieza = self::obtenerDetallePieza($row['tipo_acervo'], (int)$row['id_pieza']);
        $row['pieza_actual'] = $pieza;
        $row['fotografia_url'] = ($pieza && !empty($pieza['fotografia'])) ? 'assets/uploads/' . $pieza['fotografia'] : '';
        $row['documento_pdf_url'] = !empty($row['documento_pdf']) ? 'assets/uploads/' . $row['documento_pdf'] : '';
        $row['estado_actual_pieza'] = $pieza['estado_conservacion'] ?? ($row['estado_posterior'] ?: self::ESTADO_RESTAURACION);

        $stmtNotas = $db->prepare(
            "SELECT n.*, COALESCE(u.username, n.username, 'Sistema') AS autor_nombre
             FROM " . self::$tableNotas . " n
             LEFT JOIN bee_users u ON n.id_usuario = u.id
             WHERE n.id_restauracion = :id
             ORDER BY n.created_at DESC, n.id_nota DESC"
        );
        $stmtNotas->execute(['id' => $idRestauracion]);
        $notas = $stmtNotas->fetchAll(PDO::FETCH_ASSOC);
        foreach ($notas as &$n) {
            $n['documento_pdf_url'] = !empty($n['documento_pdf']) ? 'assets/uploads/' . $n['documento_pdf'] : '';
        }
        unset($n);
        $row['notas'] = $notas;
        $row['total_notas'] = count($row['notas']);
        $row['requiere_datos_ingreso'] = self::requiereDatosIngreso($row);

        // Recuperar historial de restauraciones anteriores de la misma pieza agrupadas por folio
        $stmtPrev = $db->prepare(
            "SELECT r.id_restauracion, r.folio, r.estatus, r.estado_anterior, r.estado_posterior,
                    r.fecha_ingreso, r.fecha_estimada_fin, r.fecha_finalizacion,
                    r.responsable_restauracion, r.motivo_ingreso, r.observaciones_cierre, r.documento_pdf,
                    ur.username AS usuario_registro_nombre,
                    uc.username AS usuario_cierre_nombre
             FROM " . self::$table . " r
             LEFT JOIN bee_users ur ON r.id_usuario_registro = ur.id
             LEFT JOIN bee_users uc ON r.id_usuario_cierre = uc.id
             WHERE r.tipo_acervo = :tipo
               AND r.id_pieza = :id_pieza
               AND r.id_restauracion < :id_actual
             ORDER BY r.id_restauracion DESC"
        );
        $stmtPrev->execute([
            'tipo'      => $row['tipo_acervo'],
            'id_pieza'  => (int)$row['id_pieza'],
            'id_actual' => $idRestauracion
        ]);
        $prevRows = $stmtPrev->fetchAll(PDO::FETCH_ASSOC);

        $historialAnterior = [];
        $totalNotasAnteriores = 0;
        if (!empty($prevRows)) {
            $stmtPrevNotas = $db->prepare(
                "SELECT n.*, COALESCE(u.username, n.username, 'Sistema') AS autor_nombre
                 FROM " . self::$tableNotas . " n
                 LEFT JOIN bee_users u ON n.id_usuario = u.id
                 WHERE n.id_restauracion = :id_prev
                 ORDER BY n.created_at DESC, n.id_nota DESC"
            );
            foreach ($prevRows as $prev) {
                $stmtPrevNotas->execute(['id_prev' => (int)$prev['id_restauracion']]);
                $prevNotas = $stmtPrevNotas->fetchAll(PDO::FETCH_ASSOC);
                foreach ($prevNotas as &$pn) {
                    $pn['documento_pdf_url'] = !empty($pn['documento_pdf']) ? 'assets/uploads/' . $pn['documento_pdf'] : '';
                }
                unset($pn);

                $prev['documento_pdf_url'] = !empty($prev['documento_pdf']) ? 'assets/uploads/' . $prev['documento_pdf'] : '';
                $prev['notas'] = $prevNotas;
                $prev['total_notas'] = count($prevNotas);
                $totalNotasAnteriores += $prev['total_notas'];
                $historialAnterior[] = $prev;
            }
        }

        $row['historial_anterior'] = $historialAnterior;
        $row['total_notas_anteriores'] = $totalNotasAnteriores;
        $row['numero_ingreso_pieza'] = count($historialAnterior) + 1;

        return $row;
    }

    /**
     * Registra una solicitud de ingreso a restauración desde el módulo de Restauración
     * y envía la pieza a Revisión de Acervo para autorización.
     */
    public static function crearSolicitudParaRevision(array $datos): array
    {
        $tipoAcervo = trim((string)($datos['tipo_acervo'] ?? ''));
        $idPieza = (int)($datos['id_pieza'] ?? 0);

        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            throw new InvalidArgumentException('Debe seleccionar una pieza válida del acervo.');
        }

        $pieza = self::obtenerDetallePieza($tipoAcervo, $idPieza);
        if (!$pieza) {
            throw new RuntimeException('La pieza seleccionada no fue encontrada en el catálogo.');
        }

        if ((int)($pieza['status'] ?? 0) !== 1 || ($pieza['estatus_revision'] ?? '') !== 'aprobado') {
            throw new RuntimeException('Solo es posible solicitar restauración para piezas aprobadas y vigentes en el catálogo oficial.');
        }

        $prestamoActivo = self::getPrestamoActivoPieza($tipoAcervo, $idPieza);
        if ($prestamoActivo) {
            throw new RuntimeException(
                'No es posible enviar esta pieza a restauración porque tiene un préstamo activo vigente (Folio: '
                . $prestamoActivo['folio']
                . (!empty($prestamoActivo['lugar_destino']) ? ' en ' . $prestamoActivo['lugar_destino'] : '')
                . '). Debe registrarse la devolución del préstamo antes de ingresar a restauración.'
            );
        }

        $existente = self::getPendienteOActivaPorPieza($tipoAcervo, $idPieza);
        if ($existente) {
            $desc = ($existente['estatus'] === 'pendiente_revision')
                ? 'una solicitud pendiente de revisión'
                : 'un proceso de restauración activo';
            throw new RuntimeException("Esta pieza ya cuenta con {$desc} ({$existente['folio']}).");
        }

        $db = Db::connect();
        $folio = self::generarFolio($db);

        $codigoInterno = trim((string)($datos['codigo_interno'] ?? ($pieza['codigo_interno'] ?? '')));
        $tituloPieza = trim((string)($datos['titulo_pieza'] ?? ($pieza['titulo_normalizado'] ?? 'Sin título')));
        $ubicacionFisica = trim((string)($datos['ubicacion_fisica'] ?? ($pieza['ubicacion_fisica'] ?? '')));

        $estadoAnterior = $datos['estado_anterior'] ?? ($pieza['estado_conservacion'] ?? null);
        if (self::esEstadoEnRestauracion($estadoAnterior)) {
            $estadoAnterior = 'No especificado';
        }

        $responsable = trim((string)($datos['responsable_restauracion'] ?? ''));
        $fechaEstimada = trim((string)($datos['fecha_estimada_fin'] ?? ''));
        if ($fechaEstimada === '') {
            $fechaEstimada = null;
        } else {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEstimada)) {
                throw new InvalidArgumentException('La fecha estimada de conclusión no tiene un formato válido.');
            }
            $hoy = date('Y-m-d');
            if ($fechaEstimada < $hoy) {
                throw new InvalidArgumentException('La fecha estimada de conclusión no puede ser anterior a la fecha de ingreso (' . date('d/m/Y') . ').');
            }
        }
        $motivo = trim((string)($datos['motivo_ingreso'] ?? ''));
        $documentoPdf = trim((string)($datos['documento_pdf'] ?? ''));
        if ($documentoPdf === '') {
            throw new InvalidArgumentException('Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF.');
        }
        $idUsuario = isset($datos['id_usuario_registro']) ? (int)$datos['id_usuario_registro'] : (function_exists('get_user') ? (int)get_user('id') : null);
        $username = $datos['username'] ?? (function_exists('get_user') ? (string)(get_user('username') ?: 'Sistema') : 'Sistema');

        $sql = "INSERT INTO " . self::$table . "
                (folio, tipo_acervo, id_pieza, codigo_interno, titulo_pieza, ubicacion_fisica,
                 estado_anterior, estatus, fecha_ingreso, fecha_estimada_fin,
                 responsable_restauracion, motivo_ingreso, documento_pdf, id_usuario_registro)
                VALUES
                (:folio, :tipo_acervo, :id_pieza, :codigo_interno, :titulo_pieza, :ubicacion_fisica,
                 :estado_anterior, 'pendiente_revision', NOW(), :fecha_estimada_fin,
                 :responsable, :motivo, :documento_pdf, :id_usuario)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'folio'              => $folio,
            'tipo_acervo'        => $tipoAcervo,
            'id_pieza'           => $idPieza,
            'codigo_interno'     => $codigoInterno !== '' ? $codigoInterno : null,
            'titulo_pieza'       => $tituloPieza !== '' ? $tituloPieza : 'Sin título',
            'ubicacion_fisica'   => $ubicacionFisica !== '' ? $ubicacionFisica : null,
            'estado_anterior'    => $estadoAnterior !== '' ? $estadoAnterior : null,
            'fecha_estimada_fin' => $fechaEstimada,
            'responsable'        => $responsable !== '' ? $responsable : null,
            'motivo'             => $motivo !== '' ? $motivo : null,
            'documento_pdf'      => $documentoPdf !== '' ? $documentoPdf : null,
            'id_usuario'         => $idUsuario ?: null
        ]);

        $idRestauracion = (int)$db->lastInsertId();

        // Construir observación automática para Revisión de Acervo
        $obsAutoRevision = "Solicitud de ingreso a En Restauración ({$folio}).";
        if ($motivo !== '') {
            $obsAutoRevision .= " Motivo: {$motivo}";
        }
        if ($responsable !== '') {
            $obsAutoRevision .= " | Responsable/Taller: {$responsable}";
        }

        // Enviar la pieza a Revisión de Acervo resguardando su estado original
        self::enviarPiezaARevisionParaRestauracion($tipoAcervo, $idPieza, $pieza, $idUsuario ?: null, $obsAutoRevision);

        $notaInicial = $motivo !== ''
            ? "[Enviada a Revisión de Acervo] {$motivo}"
            : 'Solicitud de ingreso a restauración registrada y enviada a Revisión de Acervo para autorización.';
        self::agregarNota($idRestauracion, $notaInicial, 'diagnostico', $idUsuario ?: null, $username);

        return [
            'id_restauracion' => $idRestauracion,
            'folio'           => $folio,
            'estatus'         => 'pendiente_revision'
        ];
    }

    /**
     * Registra el ingreso activo de una pieza a restauración (usado al autorizarse en Revisión de Acervo)
     */
    public static function crearIngreso(array $datos, bool $actualizarPieza = false): array
    {
        $tipoAcervo = trim((string)($datos['tipo_acervo'] ?? ''));
        $idPieza = (int)($datos['id_pieza'] ?? 0);

        $meta = self::getTablaMeta($tipoAcervo);
        if (!$meta || $idPieza <= 0) {
            throw new InvalidArgumentException('Debe seleccionar una pieza válida del acervo.');
        }

        $pieza = self::obtenerDetallePieza($tipoAcervo, $idPieza);
        if (!$pieza) {
            throw new RuntimeException('La pieza seleccionada no fue encontrada en el catálogo.');
        }

        $prestamoActivo = self::getPrestamoActivoPieza($tipoAcervo, $idPieza);
        if ($prestamoActivo) {
            throw new RuntimeException(
                'No es posible ingresar esta pieza a restauración porque tiene un préstamo activo vigente (Folio: '
                . $prestamoActivo['folio']
                . (!empty($prestamoActivo['lugar_destino']) ? ' en ' . $prestamoActivo['lugar_destino'] : '')
                . '). Debe registrarse la devolución del préstamo primero.'
            );
        }

        $activa = self::getActivaPorPieza($tipoAcervo, $idPieza);
        if ($activa) {
            throw new RuntimeException('Esta pieza ya cuenta con un proceso de restauración activo (' . $activa['folio'] . ').');
        }

        $db = Db::connect();
        $folio = self::generarFolio($db);

        $codigoInterno = trim((string)($datos['codigo_interno'] ?? ($pieza['codigo_interno'] ?? '')));
        $tituloPieza = trim((string)($datos['titulo_pieza'] ?? ($pieza['titulo_normalizado'] ?? 'Sin título')));
        $ubicacionFisica = trim((string)($datos['ubicacion_fisica'] ?? ($pieza['ubicacion_fisica'] ?? '')));

        $estadoAnterior = $datos['estado_anterior'] ?? ($pieza['estado_conservacion'] ?? null);
        if (self::esEstadoEnRestauracion($estadoAnterior)) {
            $estadoAnterior = 'No especificado';
        }

        $responsable = trim((string)($datos['responsable_restauracion'] ?? ''));
        $fechaEstimada = trim((string)($datos['fecha_estimada_fin'] ?? ''));
        if ($fechaEstimada === '') {
            $fechaEstimada = null;
        }
        $motivo = trim((string)($datos['motivo_ingreso'] ?? ''));
        $documentoPdf = trim((string)($datos['documento_pdf'] ?? ''));
        $idUsuario = isset($datos['id_usuario_registro']) ? (int)$datos['id_usuario_registro'] : (function_exists('get_user') ? (int)get_user('id') : null);
        $username = $datos['username'] ?? (function_exists('get_user') ? (string)(get_user('username') ?: 'Sistema') : 'Sistema');

        $sql = "INSERT INTO " . self::$table . "
                (folio, tipo_acervo, id_pieza, codigo_interno, titulo_pieza, ubicacion_fisica,
                 estado_anterior, estatus, fecha_ingreso, fecha_estimada_fin,
                 responsable_restauracion, motivo_ingreso, documento_pdf, id_usuario_registro)
                VALUES
                (:folio, :tipo_acervo, :id_pieza, :codigo_interno, :titulo_pieza, :ubicacion_fisica,
                 :estado_anterior, 'en_restauracion', NOW(), :fecha_estimada_fin,
                 :responsable, :motivo, :documento_pdf, :id_usuario)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'folio'              => $folio,
            'tipo_acervo'        => $tipoAcervo,
            'id_pieza'           => $idPieza,
            'codigo_interno'     => $codigoInterno !== '' ? $codigoInterno : null,
            'titulo_pieza'       => $tituloPieza !== '' ? $tituloPieza : 'Sin título',
            'ubicacion_fisica'   => $ubicacionFisica !== '' ? $ubicacionFisica : null,
            'estado_anterior'    => $estadoAnterior !== '' ? $estadoAnterior : null,
            'fecha_estimada_fin' => $fechaEstimada,
            'responsable'        => $responsable !== '' ? $responsable : null,
            'motivo'             => $motivo !== '' ? $motivo : null,
            'documento_pdf'      => $documentoPdf !== '' ? $documentoPdf : null,
            'id_usuario'         => $idUsuario ?: null
        ]);

        $idRestauracion = (int)$db->lastInsertId();

        if ($actualizarPieza) {
            self::actualizarEstadoConservacionPieza($tipoAcervo, $idPieza, self::ESTADO_RESTAURACION);
        }

        // Registrar primera nota en bitácora
        $notaInicial = $motivo !== ''
            ? $motivo
            : 'Ingreso a proceso de restauración registrado en el sistema.';
        self::agregarNota($idRestauracion, $notaInicial, 'diagnostico', $idUsuario ?: null, $username);

        return [
            'id_restauracion' => $idRestauracion,
            'folio'           => $folio
        ];
    }

    /**
     * Completa los datos iniciales de un expediente que ingresó a restauración desde Acervo
     * (responsable/taller, fecha estimada de conclusión, motivo/diagnóstico y PDF opcional).
     */
    public static function completarDatosIngreso(
        int $idRestauracion,
        array $datos,
        ?int $idUsuario = null,
        ?string $username = null
    ): bool {
        $detalle = self::getDetalle($idRestauracion);
        if (!$detalle) {
            throw new RuntimeException('Registro de restauración no encontrado.');
        }
        if (($detalle['estatus'] ?? '') !== 'en_restauracion') {
            throw new RuntimeException('Solo se pueden completar datos de ingreso en registros actualmente En Restauración.');
        }

        $responsable = trim((string)($datos['responsable_restauracion'] ?? ''));
        $fechaEstimada = trim((string)($datos['fecha_estimada_fin'] ?? ''));
        $motivo = trim((string)($datos['motivo_ingreso'] ?? ''));
        $documentoPdf = trim((string)($datos['documento_pdf'] ?? ''));

        if ($responsable === '') {
            throw new InvalidArgumentException('Debe indicar el responsable o taller de restauración.');
        }
        if ($fechaEstimada === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEstimada)) {
            throw new InvalidArgumentException('Debe indicar una fecha estimada de conclusión válida.');
        }
        $docExistente = trim((string)($detalle['documento_pdf'] ?? ''));
        if ($documentoPdf === '' && $docExistente === '') {
            throw new InvalidArgumentException('Debe adjuntar obligatoriamente el oficio de restauración / dictamen inicial en formato PDF.');
        }

        $fechaIngresoDia = !empty($detalle['fecha_ingreso'])
            ? substr((string)$detalle['fecha_ingreso'], 0, 10)
            : date('Y-m-d');
        if ($fechaEstimada < $fechaIngresoDia) {
            throw new InvalidArgumentException(
                'La fecha estimada de conclusión no puede ser anterior a la fecha de ingreso (' . date('d/m/Y', strtotime($fechaIngresoDia)) . ').'
            );
        }

        if ($idUsuario === null && function_exists('get_user')) {
            $idUsuario = (int)get_user('id') ?: null;
        }
        if ($username === null && function_exists('get_user')) {
            $username = (string)(get_user('username') ?: 'Sistema');
        }

        $db = Db::connect();
        $sql = "UPDATE " . self::$table . "
                SET responsable_restauracion = :responsable,
                    fecha_estimada_fin = :fecha_est,
                    motivo_ingreso = :motivo,
                    documento_pdf = COALESCE(:documento_pdf, documento_pdf)
                WHERE id_restauracion = :id";
        $stmt = $db->prepare($sql);
        $ok = $stmt->execute([
            'responsable'   => $responsable,
            'fecha_est'     => $fechaEstimada,
            'motivo'        => $motivo !== '' ? $motivo : ($detalle['motivo_ingreso'] ?? null),
            'documento_pdf' => $documentoPdf !== '' ? $documentoPdf : null,
            'id'            => $idRestauracion
        ]);

        if ($ok) {
            $textoNota = "Datos iniciales de restauración completados. Responsable/Taller: {$responsable} | Fecha estimada de conclusión: {$fechaEstimada}.";
            if ($motivo !== '') {
                $textoNota .= " Diagnóstico/Motivo: {$motivo}";
            }
            self::agregarNota(
                $idRestauracion,
                $textoNota,
                'diagnostico',
                $idUsuario,
                $username,
                $documentoPdf !== '' ? $documentoPdf : null
            );
        }

        return $ok;
    }

    /**
     * Agrega una observación, avance, diagnóstico o intervención a la bitácora
     */
    public static function agregarNota(
        int $idRestauracion,
        string $nota,
        string $tipoNota = 'observacion',
        ?int $idUsuario = null,
        ?string $username = null,
        ?string $documentoPdf = null
    ): int {
        $nota = trim($nota);
        if ($idRestauracion <= 0 || $nota === '') {
            throw new InvalidArgumentException('La nota u observación no puede estar vacía.');
        }

        $tiposValidos = ['observacion', 'avance', 'diagnostico', 'intervencion', 'cierre'];
        if (!in_array($tipoNota, $tiposValidos, true)) {
            $tipoNota = 'observacion';
        }

        if ($idUsuario === null && function_exists('get_user')) {
            $idUsuario = (int)get_user('id') ?: null;
        }
        if ($username === null && function_exists('get_user')) {
            $username = (string)(get_user('username') ?: 'Sistema');
        }

        $docLimpio = trim((string)($documentoPdf ?? ''));

        $db = Db::connect();
        $stmt = $db->prepare(
            "INSERT INTO " . self::$tableNotas . " (id_restauracion, tipo_nota, nota, documento_pdf, id_usuario, username)
             VALUES (:id_rest, :tipo_nota, :nota, :documento_pdf, :id_usuario, :username)"
        );
        $stmt->execute([
            'id_rest'       => $idRestauracion,
            'tipo_nota'     => $tipoNota,
            'nota'          => $nota,
            'documento_pdf' => $docLimpio !== '' ? $docLimpio : null,
            'id_usuario'    => $idUsuario,
            'username'      => $username ?: 'Sistema'
        ]);

        return (int)$db->lastInsertId();
    }

    /**
     * Finaliza una restauración y actualiza el estado de conservación final de la pieza
     */
    public static function finalizar(
        int $idRestauracion,
        string $estadoPosterior,
        string $observacionesCierre = '',
        ?int $idUsuario = null,
        ?string $username = null,
        bool $actualizarPieza = true,
        ?string $documentoPdf = null
    ): bool {
        $detalle = self::getDetalle($idRestauracion);
        if (!$detalle) {
            throw new RuntimeException('Registro de restauración no encontrado.');
        }
        if ($detalle['estatus'] !== 'en_restauracion') {
            throw new RuntimeException('Este registro ya no se encuentra activo en restauración.');
        }

        $estadoPosterior = trim($estadoPosterior);
        if ($estadoPosterior === '' || self::esEstadoEnRestauracion($estadoPosterior)) {
            throw new InvalidArgumentException('Debe seleccionar un estado de conservación final válido (p. ej. Bueno, Regular o Malo).');
        }

        if ($idUsuario === null && function_exists('get_user')) {
            $idUsuario = (int)get_user('id') ?: null;
        }
        if ($username === null && function_exists('get_user')) {
            $username = (string)(get_user('username') ?: 'Sistema');
        }

        $db = Db::connect();
        $stmt = $db->prepare(
            "UPDATE " . self::$table . "
             SET estatus = 'finalizada',
                 estado_posterior = :estado_posterior,
                 fecha_finalizacion = NOW(),
                 observaciones_cierre = :obs,
                 id_usuario_cierre = :id_usuario
             WHERE id_restauracion = :id"
        );
        $ok = $stmt->execute([
            'estado_posterior' => $estadoPosterior,
            'obs'              => trim($observacionesCierre) !== '' ? trim($observacionesCierre) : null,
            'id_usuario'       => $idUsuario,
            'id'               => $idRestauracion
        ]);

        if ($ok && $actualizarPieza) {
            self::actualizarEstadoConservacionPieza($detalle['tipo_acervo'], (int)$detalle['id_pieza'], $estadoPosterior);
        }

        $textoNota = "Restauración finalizada. Estado de conservación posterior: {$estadoPosterior}.";
        if (trim($observacionesCierre) !== '') {
            $textoNota .= ' ' . trim($observacionesCierre);
        }
        self::agregarNota($idRestauracion, $textoNota, 'cierre', $idUsuario, $username, $documentoPdf);

        return $ok;
    }

    /**
     * Cancela un proceso activo de restauración y restituye el estado anterior de la pieza
     */
    public static function cancelar(
        int $idRestauracion,
        string $motivo = '',
        ?int $idUsuario = null,
        ?string $username = null
    ): bool {
        $detalle = self::getDetalle($idRestauracion);
        if (!$detalle) {
            throw new RuntimeException('Registro de restauración no encontrado.');
        }
        if (!in_array($detalle['estatus'], ['en_restauracion', 'pendiente_revision'], true)) {
            throw new RuntimeException('Solo es posible cancelar registros activos o pendientes de revisión.');
        }

        if ($idUsuario === null && function_exists('get_user')) {
            $idUsuario = (int)get_user('id') ?: null;
        }
        if ($username === null && function_exists('get_user')) {
            $username = (string)(get_user('username') ?: 'Sistema');
        }

        $eraPendiente = ($detalle['estatus'] === 'pendiente_revision');
        $estadoRestaurado = trim((string)($detalle['estado_anterior'] ?? ''));
        if ($estadoRestaurado === '' || $estadoRestaurado === 'No especificado' || self::esEstadoEnRestauracion($estadoRestaurado)) {
            $estadoRestaurado = 'Regular';
        }

        $db = Db::connect();
        $stmt = $db->prepare(
            "UPDATE " . self::$table . "
             SET estatus = 'cancelada',
                 estado_posterior = :estado_posterior,
                 fecha_finalizacion = NOW(),
                 observaciones_cierre = :obs,
                 id_usuario_cierre = :id_usuario
             WHERE id_restauracion = :id"
        );
        $ok = $stmt->execute([
            'estado_posterior' => $estadoRestaurado,
            'obs'              => trim($motivo) !== '' ? trim($motivo) : ($eraPendiente ? 'Solicitud de restauración cancelada antes de su autorización.' : 'Proceso de restauración cancelado.'),
            'id_usuario'       => $idUsuario,
            'id'               => $idRestauracion
        ]);

        if ($ok) {
            if ($eraPendiente) {
                self::restaurarPiezaDesdeRespaldo($detalle['tipo_acervo'], (int)$detalle['id_pieza'], $estadoRestaurado);
            } else {
                self::actualizarEstadoConservacionPieza($detalle['tipo_acervo'], (int)$detalle['id_pieza'], $estadoRestaurado);
            }
        }

        $textoNota = $eraPendiente
            ? "Solicitud cancelada antes de su aprobación en Revisión de Acervo. La pieza permanece en su estado original ({$estadoRestaurado})."
            : "Proceso cancelado. Se restituyó el estado de conservación a: {$estadoRestaurado}.";
        if (trim($motivo) !== '') {
            $textoNota .= ' Motivo: ' . trim($motivo);
        }
        self::agregarNota($idRestauracion, $textoNota, 'cierre', $idUsuario, $username);

        return $ok;
    }

    /**
     * Sincroniza el módulo de Restauración ÚNICAMENTE cuando una pieza es aprobada en Revisión de Acervo.
     */
    public static function sincronizarAlAprobarPieza(
        string $tipoAcervo,
        int $idPieza,
        array $datosDespues,
        ?string $estadoAnterior = null,
        ?int $idUsuarioRevisor = null,
        ?string $usernameRevisor = null
    ): void {
        try {
            $meta = self::getTablaMeta($tipoAcervo);
            if (!$meta || $idPieza <= 0) {
                return;
            }

            if ($idUsuarioRevisor === null && function_exists('get_user')) {
                $idUsuarioRevisor = (int)get_user('id') ?: null;
            }
            if ($usernameRevisor === null && function_exists('get_user')) {
                $usernameRevisor = (string)(get_user('username') ?: 'Sistema');
            }

            $estadoNuevo = trim((string)($datosDespues['estado_conservacion'] ?? ''));
            $pendiente = self::getPendientePorPieza($tipoAcervo, $idPieza);
            $activa = self::getActivaPorPieza($tipoAcervo, $idPieza);

            if (self::esEstadoEnRestauracion($estadoNuevo)) {
                if ($pendiente) {
                    // Promover solicitud pendiente a proceso activo en restauración
                    $db = Db::connect();
                    $titulo = trim((string)($datosDespues[$meta['title_col']] ?? ($pendiente['titulo_pieza'] ?? 'Sin título')));
                    $codigo = trim((string)($datosDespues['codigo_interno'] ?? ($pendiente['codigo_interno'] ?? '')));
                    $ubicacion = trim((string)($datosDespues['ubicacion_fisica'] ?? ($pendiente['ubicacion_fisica'] ?? '')));

                    $stmt = $db->prepare(
                        "UPDATE " . self::$table . "
                         SET estatus = 'en_restauracion',
                             fecha_ingreso = NOW(),
                             codigo_interno = :codigo,
                             titulo_pieza = :titulo,
                             ubicacion_fisica = :ubicacion
                         WHERE id_restauracion = :id"
                    );
                    $stmt->execute([
                        'codigo'    => $codigo !== '' ? $codigo : null,
                        'titulo'    => $titulo !== '' ? $titulo : 'Sin título',
                        'ubicacion' => $ubicacion !== '' ? $ubicacion : null,
                        'id'        => (int)$pendiente['id_restauracion']
                    ]);

                    self::agregarNota(
                        (int)$pendiente['id_restauracion'],
                        'Ingreso a restauración autorizado en Revisión de Acervo. La pieza se encuentra oficialmente En Restauración.',
                        'avance',
                        $idUsuarioRevisor,
                        $usernameRevisor
                    );
                } elseif (!$activa) {
                    // Alta automática al aprobar un registro/edición proveniente de Registrar o Editar
                    $obsPieza = trim((string)($datosDespues['observaciones'] ?? ''));
                    $motivo = $obsPieza !== ''
                        ? "Autorizado en Revisión de Acervo. Observaciones de la pieza: {$obsPieza}"
                        : 'Ingreso automático autorizado desde Revisión de Acervo al aprobarse con estado "En Restauración".';

                    self::crearIngreso([
                        'tipo_acervo'         => $tipoAcervo,
                        'id_pieza'            => $idPieza,
                        'codigo_interno'      => $datosDespues['codigo_interno'] ?? null,
                        'titulo_pieza'        => $datosDespues[$meta['title_col']] ?? null,
                        'ubicacion_fisica'    => $datosDespues['ubicacion_fisica'] ?? null,
                        'estado_anterior'     => $estadoAnterior,
                        'motivo_ingreso'      => $motivo,
                        'id_usuario_registro' => $idUsuarioRevisor,
                        'username'            => $usernameRevisor
                    ], false);
                }
            } else {
                // La pieza fue aprobada con un estado distinto de "En Restauración"
                if ($pendiente) {
                    $db = Db::connect();
                    $stmt = $db->prepare(
                        "UPDATE " . self::$table . "
                         SET estatus = 'cancelada',
                             estado_posterior = :est_post,
                             fecha_finalizacion = NOW(),
                             observaciones_cierre = :obs,
                             id_usuario_cierre = :usr
                         WHERE id_restauracion = :id"
                    );
                    $stmt->execute([
                        'est_post' => $estadoNuevo !== '' ? $estadoNuevo : ($pendiente['estado_anterior'] ?? 'Regular'),
                        'obs'      => 'Solicitud cancelada al aprobarse la pieza con otro estado de conservación.',
                        'usr'      => $idUsuarioRevisor,
                        'id'       => (int)$pendiente['id_restauracion']
                    ]);
                    self::agregarNota(
                        (int)$pendiente['id_restauracion'],
                        'Solicitud cancelada automáticamente al aprobarse la pieza en Revisión de Acervo con estado: ' . ($estadoNuevo ?: 'Sin especificar') . '.',
                        'cierre',
                        $idUsuarioRevisor,
                        $usernameRevisor
                    );
                }

                if ($activa && $estadoNuevo !== '') {
                    self::finalizar(
                        (int)$activa['id_restauracion'],
                        $estadoNuevo,
                        'Finalización automática al aprobar cambio de estado de conservación en Revisión de Acervo.',
                        $idUsuarioRevisor,
                        $usernameRevisor,
                        false
                    );
                }
            }
        } catch (Throwable $e) {
            error_log('RestauracionModel::sincronizarAlAprobarPieza error: ' . $e->getMessage());
        }
    }

    /**
     * Cancela una solicitud pendiente de restauración si la pieza fue rechazada en Revisión de Acervo
     */
    public static function cancelarPendientePorRechazo(
        string $tipoAcervo,
        int $idPieza,
        string $motivoRechazo = '',
        ?int $idUsuarioRevisor = null,
        ?string $usernameRevisor = null
    ): void {
        try {
            $pendiente = self::getPendientePorPieza($tipoAcervo, $idPieza);
            if (!$pendiente) {
                return;
            }

            if ($idUsuarioRevisor === null && function_exists('get_user')) {
                $idUsuarioRevisor = (int)get_user('id') ?: null;
            }
            if ($usernameRevisor === null && function_exists('get_user')) {
                $usernameRevisor = (string)(get_user('username') ?: 'Sistema');
            }

            $estadoOrig = $pendiente['estado_anterior'] ?: 'Regular';
            $obs = trim($motivoRechazo) !== ''
                ? 'Rechazada en Revisión de Acervo. Motivo: ' . trim($motivoRechazo)
                : 'Solicitud rechazada en Revisión de Acervo.';

            $db = Db::connect();
            $stmt = $db->prepare(
                "UPDATE " . self::$table . "
                 SET estatus = 'cancelada',
                     estado_posterior = :est_post,
                     fecha_finalizacion = NOW(),
                     observaciones_cierre = :obs,
                     id_usuario_cierre = :usr
                 WHERE id_restauracion = :id"
            );
            $stmt->execute([
                'est_post' => $estadoOrig,
                'obs'      => $obs,
                'usr'      => $idUsuarioRevisor,
                'id'       => (int)$pendiente['id_restauracion']
            ]);

            self::agregarNota(
                (int)$pendiente['id_restauracion'],
                $obs . " La pieza conserva su estado original ({$estadoOrig}).",
                'cierre',
                $idUsuarioRevisor,
                $usernameRevisor
            );
        } catch (Throwable $e) {
            error_log('RestauracionModel::cancelarPendientePorRechazo error: ' . $e->getMessage());
        }
    }

    /**
     * Busca piezas disponibles en los tres acervos para ingresarlas a restauración
     */
    public static function buscarPiezasParaRestauracion(
        string $q = '',
        string $tipoAcervo = 'todos',
        int $limit = 20,
        bool $esSuperAdmin = true,
        ?string $nombreMuseoUsuario = null
    ): array {
        $db = Db::connect();
        $q = trim($q);
        $limit = max(5, min(50, $limit));

        $tipos = in_array($tipoAcervo, ['general', 'arqueologico', 'numismatica'], true)
            ? [$tipoAcervo]
            : ['general', 'arqueologico', 'numismatica'];

        $resultados = [];
        $perTypeLimit = count($tipos) === 1 ? $limit : max(8, (int)ceil($limit / count($tipos)) + 3);

        foreach ($tipos as $tipo) {
            $meta = self::getTablaMeta($tipo);
            if (!$meta) {
                continue;
            }

            $where = ["p.status = 1", "p.estatus_revision = 'aprobado'"];
            $params = [];

            if (!$esSuperAdmin && !empty($nombreMuseoUsuario)) {
                $where[] = "(p.ubicacion_fisica = :museo_eq OR p.ubicacion_fisica LIKE :museo_like)";
                $params['museo_eq'] = $nombreMuseoUsuario;
                $params['museo_like'] = '%' . $nombreMuseoUsuario . '%';
            }

            if ($q !== '') {
                $where[] = "(p.codigo_interno LIKE :q1
                            OR p.{$meta['title_col']} LIKE :q2
                            OR p.{$meta['inv_col']} LIKE :q3
                            OR p.ubicacion_fisica LIKE :q4)";
                $like = '%' . $q . '%';
                $params['q1'] = $like;
                $params['q2'] = $like;
                $params['q3'] = $like;
                $params['q4'] = $like;
            }

            $whereSql = implode(' AND ', $where);
            $sql = "SELECT
                        p.{$meta['pk']} AS id_pieza,
                        '{$tipo}' AS tipo_acervo,
                        p.codigo_interno,
                        p.{$meta['inv_col']} AS no_inventario,
                        p.{$meta['title_col']} AS titulo,
                        p.ubicacion_fisica,
                        p.estado_conservacion,
                        p.fotografia,
                        (
                            SELECT r.estatus FROM " . self::$table . " r
                            WHERE r.tipo_acervo = '{$tipo}'
                              AND r.id_pieza = p.{$meta['pk']}
                              AND r.estatus IN ('en_restauracion', 'pendiente_revision')
                            ORDER BY r.id_restauracion DESC LIMIT 1
                        ) AS estatus_restauracion_actual,
                        (
                            SELECT pt.folio FROM prestamos_transferencias pt
                            WHERE pt.tipo_acervo = '{$tipo}'
                              AND pt.id_pieza = p.{$meta['pk']}
                              AND pt.tipo_movimiento = 'prestamo'
                              AND pt.estatus = 'activo'
                            ORDER BY pt.id_movimiento DESC LIMIT 1
                        ) AS prestamo_activo_folio,
                        (
                            SELECT pt2.lugar_destino FROM prestamos_transferencias pt2
                            WHERE pt2.tipo_acervo = '{$tipo}'
                              AND pt2.id_pieza = p.{$meta['pk']}
                              AND pt2.tipo_movimiento = 'prestamo'
                              AND pt2.estatus = 'activo'
                            ORDER BY pt2.id_movimiento DESC LIMIT 1
                        ) AS prestamo_activo_destino
                    FROM {$meta['table']} p
                    WHERE {$whereSql}
                    ORDER BY p.{$meta['pk']} DESC
                    LIMIT {$perTypeLimit}";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $r) {
                $r['tipo_acervo_label'] = $meta['label'];
                $r['fotografia_url'] = !empty($r['fotografia']) ? 'assets/uploads/' . $r['fotografia'] : '';
                $r['estatus_restauracion_actual'] = $r['estatus_restauracion_actual'] ?: '';
                $r['en_restauracion_activa'] = ($r['estatus_restauracion_actual'] !== '');
                $r['prestamo_activo_folio'] = $r['prestamo_activo_folio'] ?: '';
                $r['prestamo_activo_destino'] = $r['prestamo_activo_destino'] ?: '';
                $r['tiene_prestamo_activo'] = ($r['prestamo_activo_folio'] !== '');
                $resultados[] = $r;
            }
        }

        return array_slice($resultados, 0, $limit);
    }
}
