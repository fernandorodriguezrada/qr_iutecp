<?php

function obtenerInicioCuatrimestre(string $periodo): ?DateTime {
    $partes = explode('-', $periodo);
    if (count($partes) !== 2) return null;
    $anio = (int)$partes[0];
    $cuatri = strtoupper($partes[1]);

    switch ($cuatri) {
        case 'I':   $mes = 1;  break;
        case 'II':  $mes = 5;  break;
        case 'III': $mes = 9;  break;
        default:    return null;
    }

    $fecha = new DateTime("$anio-$mes-01");
    $diaSemana = (int)$fecha->format('N');
    if ($diaSemana !== 1) {
        $diasParaSumar = (8 - $diaSemana) % 7;
        if ($diasParaSumar === 0) $diasParaSumar = 7;
        $fecha->modify("+$diasParaSumar days");
    }
    return $fecha;
}

function obtenerInicioPeriodo(string $periodo): ?DateTime {
    global $pdo;
    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT fecha_inicio FROM periodos WHERE codigo = ?");
            $stmt->execute([$periodo]);
            $fecha = $stmt->fetchColumn();
            if ($fecha) return new DateTime($fecha);
        } catch (Exception $e) {}
    }
    return obtenerInicioCuatrimestre($periodo);
}

function obtenerPeriodoActual(): string {
    global $pdo;
    if (isset($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = ?");
            $stmt->execute(['periodo_activo']);
            $periodo = $stmt->fetchColumn();
            if ($periodo) return $periodo;
        } catch (Exception $e) {}
    }
    $mes = (int)date('n');
    $anio = date('Y');
    if ($mes >= 1 && $mes <= 4)      $cuatri = 'I';
    elseif ($mes >= 5 && $mes <= 8)  $cuatri = 'II';
    else                             $cuatri = 'III';
    return "$anio-$cuatri";
}

function obtenerPausasPeriodo(string $periodo): array {
    global $pdo;
    if (!isset($pdo)) return [];
    try {
        $stmt = $pdo->prepare("
            SELECT id, periodo_codigo, fecha_inicio, fecha_fin, motivo, creado_por, created_at
            FROM periodo_pausas
            WHERE periodo_codigo = ?
            ORDER BY fecha_inicio ASC, id ASC
        ");
        $stmt->execute([$periodo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

function obtenerPausaActiva(?string $periodo = null): ?array {
    global $pdo;
    if (!isset($pdo)) return null;
    $periodo = $periodo ?: obtenerPeriodoActual();
    try {
        $stmt = $pdo->prepare("
            SELECT id, periodo_codigo, fecha_inicio, fecha_fin, motivo, creado_por, created_at
            FROM periodo_pausas
            WHERE periodo_codigo = ? AND fecha_fin IS NULL
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([$periodo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Exception $e) {
        return null;
    }
}

function calcularDiasPausadosIntervalos(array $pausas, DateTime $inicio, DateTime $fechaRef): int {
    if ($fechaRef <= $inicio || empty($pausas)) return 0;

    $intervalos = [];
    foreach ($pausas as $p) {
        if (empty($p['fecha_inicio'])) continue;
        $pInicio = new DateTime($p['fecha_inicio']);
        $pFin = !empty($p['fecha_fin']) ? new DateTime($p['fecha_fin']) : clone $fechaRef;

        if ($pInicio < $inicio) $pInicio = clone $inicio;
        if ($pFin > $fechaRef) $pFin = clone $fechaRef;
        if ($pFin <= $pInicio) continue;

        $intervalos[] = [$pInicio->getTimestamp(), $pFin->getTimestamp()];
    }

    if (empty($intervalos)) return 0;

    usort($intervalos, fn($a, $b) => $a[0] <=> $b[0]);
    $merged = [$intervalos[0]];
    for ($i = 1; $i < count($intervalos); $i++) {
        $last = count($merged) - 1;
        if ($intervalos[$i][0] <= $merged[$last][1]) {
            if ($intervalos[$i][1] > $merged[$last][1]) {
                $merged[$last][1] = $intervalos[$i][1];
            }
        } else {
            $merged[] = $intervalos[$i];
        }
    }

    $dias = 0;
    foreach ($merged as [$iniTs, $finTs]) {
        $dias += (int)floor(($finTs - $iniTs) / 86400);
    }
    return $dias;
}

function calcularDiasPausadosHasta(string $periodo, DateTime $inicio, DateTime $fechaRef): int {
    return calcularDiasPausadosIntervalos(obtenerPausasPeriodo($periodo), $inicio, $fechaRef);
}

function calcularSemanaEfectiva(DateTime $inicio, DateTime $fechaRef, array $pausas = []): int {
    if ($fechaRef < $inicio) return 1;
    $diasTotales = (int)$inicio->diff($fechaRef)->days;
    $diasPausados = calcularDiasPausadosIntervalos($pausas, $inicio, $fechaRef);
    $diasEfectivos = max(0, $diasTotales - $diasPausados);
    $semana = (int)floor($diasEfectivos / 7) + 1;
    return min($semana, 12);
}

function obtenerSemanaActual(?string $periodo = null): int {
    $periodo = $periodo ?: obtenerPeriodoActual();
    $inicio = obtenerInicioPeriodo($periodo);
    if (!$inicio) return 1;
    $hoy = new DateTime('today');
    return calcularSemanaEfectiva($inicio, $hoy, obtenerPausasPeriodo($periodo));
}

function obtenerEstadoPeriodo(?string $periodo = null): array {
    $periodo = $periodo ?: obtenerPeriodoActual();
    $inicio = obtenerInicioPeriodo($periodo);
    $hoy = new DateTime('today');
    $pausas = obtenerPausasPeriodo($periodo);
    $pausaActiva = null;
    foreach ($pausas as $p) {
        if ($p['fecha_fin'] === null) {
            $pausaActiva = $p;
        }
    }
    $diasPausados = $inicio ? calcularDiasPausadosIntervalos($pausas, $inicio, $hoy) : 0;
    $semana = $inicio ? calcularSemanaEfectiva($inicio, $hoy, $pausas) : 1;
    $finEstimado = null;
    if ($inicio) {
        $finDt = clone $inicio;
        $finDt->modify('+' . (84 + $diasPausados) . ' days');
        $finEstimado = $finDt->format('Y-m-d');
    }

    return [
        'periodo' => $periodo,
        'fecha_inicio' => $inicio ? $inicio->format('Y-m-d') : null,
        'semana' => $semana,
        'pausado' => $pausaActiva !== null,
        'pausa_activa' => $pausaActiva,
        'dias_pausados' => $diasPausados,
        'fecha_fin_estimada' => $finEstimado,
    ];
}

function pausarPeriodo(PDO $pdo, string $periodo, ?string $motivo = null, ?int $usuario_id = null, ?string $fecha_inicio = null): bool {
    if (obtenerPausaActiva($periodo) !== null) {
        return false;
    }
    $fecha = $fecha_inicio ?: date('Y-m-d');
    $stmt = $pdo->prepare("
        INSERT INTO periodo_pausas (periodo_codigo, fecha_inicio, fecha_fin, motivo, creado_por)
        VALUES (?, ?, NULL, ?, ?)
    ");
    return $stmt->execute([$periodo, $fecha, $motivo !== '' ? $motivo : null, $usuario_id]);
}

function reanudarPeriodo(PDO $pdo, string $periodo, ?int $usuario_id = null, ?string $fecha_fin = null): bool {
    $activa = obtenerPausaActiva($periodo);
    if (!$activa) {
        return false;
    }
    $fecha = $fecha_fin ?: date('Y-m-d');
    if ($fecha < $activa['fecha_inicio']) {
        $fecha = $activa['fecha_inicio'];
    }
    $stmt = $pdo->prepare("UPDATE periodo_pausas SET fecha_fin = ? WHERE id = ?");
    return $stmt->execute([$fecha, $activa['id']]);
}

function fechaEnPeriodo(string $periodo, string $fecha): bool {
    $inicio = obtenerInicioPeriodo($periodo);
    if (!$inicio) return false;
    $fechaDt = new DateTime($fecha);
    $diasPausados = calcularDiasPausadosHasta($periodo, $inicio, $fechaDt);
    $fin = clone $inicio;
    $fin->modify('+' . (84 + $diasPausados) . ' days');
    return $fechaDt >= $inicio && $fechaDt < $fin;
}

function semanaDeFecha(string $periodo, string $fecha): int {
    $inicio = obtenerInicioPeriodo($periodo);
    if (!$inicio) return 1;
    $fechaDt = new DateTime($fecha);
    return calcularSemanaEfectiva($inicio, $fechaDt, obtenerPausasPeriodo($periodo));
}

function numeroRomano(int $n): string {
    $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
    return $map[$n] ?? '';
}
