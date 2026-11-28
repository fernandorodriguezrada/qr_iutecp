<?php
function generarPasswordTemporal(string $nombre_completo, string $fecha): string {
    $partes = explode(' ', trim($nombre_completo));
    $nombres = [];
    $apellidos = [];

    foreach ($partes as $p) {
        $p = trim($p);
        if (empty($p)) continue;
        if (empty($nombres)) {
            $nombres[] = $p;
        } elseif (count($apellidos) < 2) {
            $apellidos[] = $p;
        } elseif (count($apellidos) === 0) {
            $apellidos[] = $p;
        }
    }

    $primera = strtolower(mb_substr($nombres[0] ?? '', 0, 1));

    $segunda = '';
    if (!empty($apellidos[0])) {
        $segunda = strtolower(mb_substr($apellidos[0], 0, 1));
    }

    $tercera = '';
    if (!empty($apellidos[1])) {
        $tercera = strtolower(mb_substr($apellidos[1], 0, 1));
    }

    $fecha_dt = new DateTime($fecha);
    $fecha_str = $fecha_dt->format('j-n-Y');

    return $primera . $segunda . $tercera . $fecha_str . '!';
}

function limpiarInput(string $data): string {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function generarUsername(PDO $pdo, string $nombre_completo): string {
    $partes = explode(' ', trim($nombre_completo));
    $nombres = [];
    $apellidos = [];
    foreach ($partes as $p) {
        $p = trim($p);
        if (empty($p)) continue;
        if (empty($nombres)) {
            $nombres[] = $p;
        } elseif (count($apellidos) < 1) {
            $apellidos[] = $p;
        }
    }
    $primera = strtolower(mb_substr($nombres[0] ?? '', 0, 1));
    $apellido = strtolower($apellidos[0] ?? '');
    $base = 'iut.' . $primera . $apellido;

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE username = ?");
    $stmt->execute([$base]);
    if ((int)$stmt->fetchColumn() === 0) return $base;

    $stmt = $pdo->prepare("SELECT username FROM usuarios WHERE username REGEXP ? ORDER BY id DESC LIMIT 1");
    $stmt->execute(['^' . preg_quote($base, '/') . '\\d+$']);
    $last = $stmt->fetchColumn();
    if ($last && preg_match('/\\d+$/', $last, $m)) return $base . ((int)$m[0] + 1);

    return $base . '2';
}

function obtenerCarreras(PDO $pdo): array {
    $stmt = $pdo->query("SELECT id, nombre, nivel, codigo FROM carreras ORDER BY nombre, nivel");
    return $stmt->fetchAll();
}

function obtenerUsuariosPorRol(PDO $pdo, string $rol): array {
    $stmt = $pdo->prepare("SELECT id, cedula, nombre_completo, email, activo FROM usuarios WHERE rol = ? AND activo = 1 ORDER BY nombre_completo");
    $stmt->execute([$rol]);
    return $stmt->fetchAll();
}

function generarQRSvg(string $codigo): string {
    require_once __DIR__ . '/phpqrcode/qrlib.php';
    $enc = QRencode::factory(QR_ECLEVEL_L, 3, 2);
    $matrix = $enc->encode($codigo);
    $size = count($matrix);
    $path = '';
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($matrix[$y][$x] === '1' || $matrix[$y][$x] === 1) {
                $path .= "M{$x},{$y}h1v1h-1z";
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" width="100%" height="100%" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#ffffff"/><path d="' . $path . '" fill="#000000"/></svg>';
}

function generarPayloadQRRotativo(int $sesion_id, string $secreto, ?int $timestamp = null, int $intervalo = 0): string {
    $paso = $intervalo > 0 ? $intervalo : (defined('QR_ROTATION_SECONDS') ? QR_ROTATION_SECONDS : 15);
    $ts = $timestamp ?? time();
    $slot = (int)floor($ts / $paso);
    $firma = substr(hash_hmac('sha256', $sesion_id . ':' . $slot, $secreto), 0, 16);
    return "QR1:{$sesion_id}:{$slot}:{$firma}";
}

function validarPayloadQRRotativo(string $payload, int $sesion_id, string $secreto, ?int $timestamp = null, int $intervalo = 0): array {
    if (!preg_match('/^QR1:(\d+):(\d+):([a-f0-9]{16})$/', $payload, $m)) {
        return ['valido' => false, 'motivo' => 'formato'];
    }
    $p_sesion = (int)$m[1];
    $p_slot = (int)$m[2];
    $p_firma = $m[3];
    if ($p_sesion !== $sesion_id) {
        return ['valido' => false, 'motivo' => 'sesion'];
    }
    $paso = $intervalo > 0 ? $intervalo : (defined('QR_ROTATION_SECONDS') ? QR_ROTATION_SECONDS : 15);
    $ts = $timestamp ?? time();
    $slot_actual = (int)floor($ts / $paso);
    $firma_esperada = substr(hash_hmac('sha256', $sesion_id . ':' . $p_slot, $secreto), 0, 16);
    if (!hash_equals($firma_esperada, $p_firma)) {
        return ['valido' => false, 'motivo' => 'firma'];
    }
    if ($p_slot < ($slot_actual - 1) || $p_slot > ($slot_actual + 1)) {
        return ['valido' => false, 'motivo' => 'rotado'];
    }
    return ['valido' => true, 'motivo' => 'ok', 'slot' => $p_slot];
}
