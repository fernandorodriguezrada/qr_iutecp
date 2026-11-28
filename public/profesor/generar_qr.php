<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/academico.php';

global $pdo;

redirigirSiNoAutenticado();

if ($_SESSION['rol'] !== 'profesor') {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Acceso denegado']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['accion'] ?? '') === 'rotar') {
    $profesor_id = (int)$_SESSION['usuario_id'];
    $sesion_id = (int)($_GET['sesion_id'] ?? 0);
    header('Content-Type: application/json');
    if ($sesion_id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Sesión inválida']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT id, codigo_qr, fecha, hora_expiracion
        FROM sesiones_qr
        WHERE id = ? AND profesor_id = ? AND activo = 1
          AND fecha = CURDATE()
          AND CONCAT(fecha, ' ', hora_expiracion) > NOW()
        LIMIT 1
    ");
    $stmt->execute([$sesion_id, $profesor_id]);
    $sesion_row = $stmt->fetch();

    if (!$sesion_row) {
        echo json_encode(['ok' => false, 'expirada' => true, 'error' => 'La sesión QR ha expirado']);
        exit;
    }

    $now_rot = time();
    $paso = QR_ROTATION_SECONDS;
    $payload_rotativo = generarPayloadQRRotativo((int)$sesion_row['id'], $sesion_row['codigo_qr'], $now_rot, $paso);
    $qr_svg_rot = generarQRSvg($payload_rotativo);
    $restante = $paso - ($now_rot % $paso);

    echo json_encode([
        'ok' => true,
        'qr_svg' => $qr_svg_rot,
        'rotacion_segundos' => $paso,
        'restante_rotacion' => $restante,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Acceso denegado']);
    exit;
}

try {
    $profesor_id = (int)$_SESSION['usuario_id'];
    $curso_id = (int)($_POST['curso_id'] ?? 0);
    $semana = (int)($_POST['semana'] ?? 1);

    if ($curso_id <= 0 || $semana < 1 || $semana > 12) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT expiracion_minutos, tolerancia_minutos FROM configuracion_profesor WHERE profesor_id = ?");
    $stmt->execute([$profesor_id]);
    $cfg = $stmt->fetch();
    $expiracion_minutos = $cfg && !empty($cfg['expiracion_minutos']) ? (int)$cfg['expiracion_minutos'] : 20;
    $tolerancia_minutos = $cfg && !empty($cfg['tolerancia_minutos']) ? min($expiracion_minutos, (int)$cfg['tolerancia_minutos']) : 10;
    $expiracion_segundos = $expiracion_minutos * 60;
    $tolerancia_segundos = $tolerancia_minutos * 60;

    $bloque_horario = trim($_POST['bloque_horario'] ?? '');

    $stmt = $pdo->prepare("SELECT id, horario FROM cursos WHERE id = ? AND profesor_id = ? AND activo = 1");
    $stmt->execute([$curso_id, $profesor_id]);
    $curso_row = $stmt->fetch();
    if (!$curso_row) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Curso no encontrado o no asignado']);
        exit;
    }

    if (empty($bloque_horario) && !empty($curso_row['horario'])) {
        $bloques = array_map('trim', explode('/', $curso_row['horario']));
        $bloque_horario = $bloques[0] ?? '';
    }

    $codigo_qr = bin2hex(random_bytes(16));
    $fecha = date('Y-m-d');
    $now = time();
    $hora_inicio = date('H:i:s', $now);
    $hora_tolerancia = date('H:i:s', $now + $tolerancia_segundos);
    $hora_expiracion = date('H:i:s', $now + $expiracion_segundos);

    $periodo_actual = obtenerPeriodoActual();
    $stmtAnt = $pdo->prepare("SELECT id, curso_id, semana, fecha, bloque_horario FROM sesiones_qr WHERE profesor_id = ? AND activo = 1");
    $stmtAnt->execute([$profesor_id]);
    foreach ($stmtAnt->fetchAll(PDO::FETCH_ASSOC) as $expirada) {
        $pdo->prepare("UPDATE sesiones_qr SET activo = 0 WHERE id = ?")->execute([$expirada['id']]);
        $insc = $pdo->prepare("SELECT i.id FROM inscripciones i WHERE i.curso_id = ? AND i.periodo = ?");
        $insc->execute([$expirada['curso_id'], $periodo_actual]);
        foreach ($insc->fetchAll(PDO::FETCH_ASSOC) as $i) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM asistencias WHERE inscripcion_id = ? AND semana = ? AND fecha = ? AND (bloque_horario = ? OR (bloque_horario = '' AND ? = ''))");
            $chk->execute([$i['id'], $expirada['semana'], $expirada['fecha'], $expirada['bloque_horario'], $expirada['bloque_horario']]);
            if ($chk->fetchColumn() == 0) {
                $pdo->prepare("INSERT INTO asistencias (inscripcion_id, semana, fecha, bloque_horario, estado) VALUES (?, ?, ?, ?, 'ausente')")->execute([$i['id'], $expirada['semana'], $expirada['fecha'], $expirada['bloque_horario']]);
            }
        }
    }

    $pdo->prepare("UPDATE sesiones_qr SET activo = 0 WHERE profesor_id = ? AND activo = 1")->execute([$profesor_id]);

    $pdo->prepare("
        DELETE a FROM asistencias a
        JOIN inscripciones i ON i.id = a.inscripcion_id
        WHERE i.curso_id = ? AND a.semana = ? AND a.fecha = ? 
          AND (a.bloque_horario = ? OR (a.bloque_horario = '' AND ? = '')) 
          AND a.estado = 'ausente'
    ")->execute([$curso_id, $semana, $fecha, $bloque_horario, $bloque_horario]);

    $stmt = $pdo->prepare("INSERT INTO sesiones_qr (curso_id, profesor_id, codigo_qr, fecha, hora_inicio, hora_tolerancia, tolerancia_minutos, hora_expiracion, semana, bloque_horario, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([$curso_id, $profesor_id, $codigo_qr, $fecha, $hora_inicio, $hora_tolerancia, $tolerancia_minutos, $hora_expiracion, $semana, $bloque_horario]);

    $sesion_id = (int)$pdo->lastInsertId();

    registrarAuditoria($pdo, $profesor_id, 'Generar QR', "Curso ID: $curso_id, Semana: $semana, Sesion QR ID: $sesion_id");

    $paso = QR_ROTATION_SECONDS;
    $payload_rotativo = generarPayloadQRRotativo($sesion_id, $codigo_qr, $now, $paso);
    $qr_svg = generarQRSvg($payload_rotativo);

    require_once __DIR__ . '/../../includes/phpqrcode/qrlib.php';
    ob_start();
    QRcode::png($payload_rotativo, false, QR_ECLEVEL_L, 6);
    $img_bytes = ob_get_clean();
    $qr_url = 'data:image/png;base64,' . base64_encode($img_bytes);

    header('Content-Type: application/json');
    echo json_encode([
        'ok' => true,
        'qr_svg' => $qr_svg,
        'qr_url' => $qr_url,
        'codigo' => $codigo_qr,
        'bloque_horario' => $bloque_horario,
        'expiracion_segundos' => $expiracion_segundos,
        'tolerancia_segundos' => $tolerancia_segundos,
        'rotacion_segundos' => $paso,
        'restante_rotacion' => $paso - ($now % $paso),
        'sesion_id' => $sesion_id,
    ]);
} catch (Throwable $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'ok' => false,
        'error' => 'Error: ' . $e->getMessage()
    ]);
}
