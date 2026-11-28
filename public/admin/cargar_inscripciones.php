<?php
require_once __DIR__ . "/../../includes/academico.php";
require_once __DIR__ . "/includes/header.php";

function findOrCreateCurso($pdo, $codigo, $seccion) {
    if (empty($seccion)) {
        $stmt = $pdo->prepare("SELECT id FROM cursos WHERE codigo = ? AND activo = 1");
        $stmt->execute([$codigo]);
        return $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare("SELECT id FROM cursos WHERE codigo = ? AND seccion = ? AND activo = 1");
    $stmt->execute([$codigo, $seccion]);
    $id = $stmt->fetchColumn();
    if ($id) return $id;

    $stmt = $pdo->prepare("SELECT id FROM cursos WHERE codigo = ? AND (seccion IS NULL OR seccion = '') AND activo = 1 LIMIT 1");
    $stmt->execute([$codigo]);
    $existing_id = $stmt->fetchColumn();
    if ($existing_id) {
        $stmt = $pdo->prepare("UPDATE cursos SET seccion = ? WHERE id = ?");
        $stmt->execute([$seccion, $existing_id]);
        return $existing_id;
    }

    $stmt = $pdo->prepare("SELECT nombre, carrera_id, aula, horario, trayecto, creditos, tipo FROM cursos WHERE codigo = ? AND activo = 1 LIMIT 1");
    $stmt->execute([$codigo]);
    $template = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$template) return null;

    $stmt = $pdo->prepare("INSERT INTO cursos (nombre, codigo, carrera_id, profesor_id, aula, seccion, horario, trayecto, creditos, tipo, activo) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([
        $template['nombre'], $codigo, $template['carrera_id'],
        $template['aula'], $seccion, $template['horario'],
        $template['trayecto'], $template['creditos'], $template['tipo']
    ]);
    return $pdo->lastInsertId();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["accion"])) {
    if ($_POST["accion"] === "cambiar_periodo") {
        $nuevo_periodo = limpiarInput($_POST["periodo_activo"] ?? "");
        if ($nuevo_periodo) {
            $stmt = $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES ('periodo_activo', ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
            $stmt->execute([$nuevo_periodo]);
            registrarAuditoria($pdo, $_SESSION["usuario_id"], "Cambiar período activo", "Nuevo: $nuevo_periodo");
            header("Location: cargar_inscripciones.php?msg=periodo_ok");
            exit();
        }
    }
    if ($_POST["accion"] === "pausar_periodo") {
        $codigo = trim($_POST["codigo"] ?? obtenerPeriodoActual());
        $motivo = trim($_POST["motivo"] ?? "");
        if ($codigo && pausarPeriodo($pdo, $codigo, $motivo, (int)$_SESSION["usuario_id"])) {
            registrarAuditoria($pdo, $_SESSION["usuario_id"], "Pausar cuatrimestre", "$codigo" . ($motivo ? " — Motivo: $motivo" : ""));
            header("Location: cargar_inscripciones.php?msg=pausa_ok");
            exit();
        }
    }
    if ($_POST["accion"] === "reanudar_periodo") {
        $codigo = trim($_POST["codigo"] ?? obtenerPeriodoActual());
        if ($codigo && reanudarPeriodo($pdo, $codigo, (int)$_SESSION["usuario_id"])) {
            registrarAuditoria($pdo, $_SESSION["usuario_id"], "Reanudar cuatrimestre", $codigo);
            header("Location: cargar_inscripciones.php?msg=reanuda_ok");
            exit();
        }
    }
}

$mensaje = $_GET["msg"] ?? "";
$resultado_ins = null;
$errores_ins = [];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES["archivo_csv"])) {
    $archivo = $_FILES["archivo_csv"];
    if ($archivo["error"] !== UPLOAD_ERR_OK) {
        $resultado_ins = ["ok" => false, "error" => "Error al subir el archivo. Código: " . $archivo["error"]];
    } elseif (strtolower(pathinfo($archivo["name"], PATHINFO_EXTENSION)) !== "csv") {
        $resultado_ins = ["ok" => false, "error" => "Solo se permiten archivos .csv"];
    } else {
        $handle = fopen($archivo["tmp_name"], "r");
        if (!$handle) {
            $resultado_ins = ["ok" => false, "error" => "No se pudo abrir el archivo"];
        } else {
            $insertados = 0;
            $omitidos = 0;
            $errores_ins = [];
            $fila = 0;

            $col_cedula = false;
            $col_codigo = false;
            $col_seccion = false;
            $col_periodo = false;

            $stmt_check_est = $pdo->prepare("SELECT id, carrera_id FROM usuarios WHERE cedula = ? AND rol = 'estudiante' AND activo = 1");
            $stmt_insert = $pdo->prepare(
                "INSERT IGNORE INTO inscripciones (estudiante_id, curso_id, periodo) VALUES (?, ?, ?)"
            );

            while (($data = fgetcsv($handle, 0, ",", "\"", "")) !== false) {
                $fila++;
                if ($fila === 1) {
                    $header_lower = array_map('strtolower', array_map('trim', $data));
                    $header_lower[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header_lower[0]);
                    $col_cedula = array_search('cedula', $header_lower);
                    if ($col_cedula === false) $col_cedula = array_search('cédula', $header_lower);
                    if ($col_cedula === false) $col_cedula = array_search('ci', $header_lower);
                    if ($col_cedula === false) $col_cedula = array_search('documento', $header_lower);
                    $col_codigo = array_search('codigo', $header_lower);
                    if ($col_codigo === false) $col_codigo = array_search('código', $header_lower);
                    if ($col_codigo === false) $col_codigo = array_search('materia', $header_lower);
                    if ($col_codigo === false) $col_codigo = array_search('curso', $header_lower);
                    if ($col_codigo === false) $col_codigo = array_search('codigo_materia', $header_lower);
                    $col_seccion = array_search('seccion', $header_lower);
                    if ($col_seccion === false) $col_seccion = array_search('sección', $header_lower);
                    $col_periodo = array_search('periodo', $header_lower);
                    continue;
                }

                if ($col_cedula === false) {
                    $errores_ins[] = "Encabezado: no se pudo detectar columna de cédula";
                    break;
                }
                if ($col_codigo === false) {
                    $errores_ins[] = "Encabezado: no se pudo detectar columna de código de materia (codigo_materia)";
                    break;
                }

                $raw_cedula = $data[$col_cedula] ?? '';
                $raw_codigo = $data[$col_codigo] ?? '';
                $raw_seccion = $col_seccion !== false ? trim($data[$col_seccion] ?? '') : '';
                $raw_periodo = $col_periodo !== false ? trim($data[$col_periodo] ?? '') : '';

                $solo_digitos = preg_replace('/[^0-9]/', '', $raw_cedula);
                if ($solo_digitos === '') {
                    $errores_ins[] = "Fila $fila: cédula vacía";
                    continue;
                }
                $cedula = 'V' . $solo_digitos;

                $stmt_check_est->execute([$cedula]);
                $row = $stmt_check_est->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    $errores_ins[] = "Fila $fila: estudiante no encontrado (cédula: $cedula)";
                    continue;
                }
                $est_id = $row['id'];

                $codigo = strtoupper(trim($raw_codigo));
                if (empty($codigo)) {
                    $errores_ins[] = "Fila $fila: código de materia vacío";
                    continue;
                }

                $cur_id = findOrCreateCurso($pdo, $codigo, $raw_seccion);
                if (!$cur_id) {
                    $errores_ins[] = "Fila $fila: materia no encontrada (código: $codigo" . ($raw_seccion ? ", seccion: $raw_seccion" : "") . ")";
                    continue;
                }

                $periodo = $raw_periodo ? strtoupper($raw_periodo) : obtenerPeriodoActual();

                try {
                    $stmt_insert->execute([$est_id, $cur_id, $periodo]);
                    if ($stmt_insert->rowCount() === 1) $insertados++;
                    else $omitidos++;
                } catch (Exception $e) {
                    $errores_ins[] = "Fila $fila: error BD — " . $e->getMessage();
                }
            }
            fclose($handle);

            $total_filas = max(0, $fila - 1);
            $resultado_ins = [
                "ok" => true,
                "total" => $total_filas,
                "insertados" => $insertados,
                "actualizados" => $omitidos,
                "errores" => count($errores_ins),
            ];

            if ($insertados > 0 || $omitidos > 0) {
                registrarAuditoria($pdo, $_SESSION["usuario_id"], "Cargar inscripciones CSV", "Nuevas: $insertados, Existentes: $omitidos, Fallos: " . count($errores_ins));
            }
        }
    }
}

$estado_periodo = obtenerEstadoPeriodo();
$periodo_activo_valor = $estado_periodo['periodo'];
$periodos_disponibles = $pdo->query("SELECT DISTINCT periodo FROM inscripciones UNION SELECT codigo FROM periodos UNION SELECT '2026-I' UNION SELECT '2026-II' UNION SELECT '2026-III' UNION SELECT '2027-I' UNION SELECT '2027-II' UNION SELECT '2027-III' ORDER BY periodo DESC")->fetchAll(PDO::FETCH_COLUMN);
?>
<h2 style="color:var(--primary);margin-bottom:20px">📥 Carga de Inscripciones y Período</h2>

<p style="font-size:13px;color:#666;margin-bottom:20px">
    Importa las inscripciones oficiales del período desde Terna.net y administra el período académico activo.
</p>

<?php if ($mensaje === "periodo_ok"): ?>
<div style="background:#d4edda;color:#155724;padding:10px;border-radius:4px;margin-bottom:15px;border:1px solid #c3e6cb;">✓ Período activo actualizado.</div>
<?php elseif ($mensaje === "pausa_ok"): ?>
<div style="background:#fff3cd;color:#856404;padding:10px;border-radius:4px;margin-bottom:15px;border:1px solid #ffeeba;">⏸️ Cuatrimestre pausado. El conteo automático de semanas quedó congelado.</div>
<?php elseif ($mensaje === "reanuda_ok"): ?>
<div style="background:#d4edda;color:#155724;padding:10px;border-radius:4px;margin-bottom:15px;border:1px solid #c3e6cb;">▶️ Cuatrimestre reanudado. El calendario continúa desde la semana en que se pausó.</div>
<?php endif; ?>

<?php if ($resultado_ins): ?>
    <?php if ($resultado_ins["ok"]): ?>
    <div style="background:#d4edda;color:#155724;padding:12px;border-radius:4px;margin-bottom:15px;border:1px solid #c3e6cb;">
        <strong>✓ Inscripciones cargadas</strong><br>
        Procesadas: <strong><?= $resultado_ins["total"] ?></strong> · Nuevas: <strong><?= $resultado_ins["insertados"] ?></strong> · Ya existentes: <strong><?= $resultado_ins["actualizados"] ?></strong> · Errores: <strong><?= $resultado_ins["errores"] ?></strong>
    </div>
    <?php else: ?>
    <div style="background:#f8d7da;color:#721c24;padding:12px;border-radius:4px;margin-bottom:15px;border:1px solid #f5c6cb;">
        <strong>✗ Error inscripciones:</strong> <?= htmlspecialchars($resultado_ins["error"]) ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php if (!empty($errores_ins)): ?>
<div style="background:#fff3cd;color:#856404;padding:12px;border-radius:4px;margin-bottom:15px;border:1px solid #ffeeba;">
    <strong>Errores en inscripciones:</strong>
    <ul style="margin:8px 0 0;font-size:12px;max-height:150px;overflow-y:auto;">
        <?php foreach ($errores_ins as $e): ?>
        <li><?= htmlspecialchars($e) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px">
    <h3 style="color:var(--primary);margin-bottom:15px">Período Activo y Estado del Calendario</h3>
    <p style="font-size:13px;color:#666;margin-bottom:10px">
        El período activo determina qué materias ven los estudiantes en su inicio.
        Actual: <strong><?= htmlspecialchars($periodo_activo_valor) ?></strong> · Semana <strong><?= (int)$estado_periodo['semana'] ?></strong> de 12
        <?php if ($estado_periodo['pausado']): ?>
            · <span style="color:#b91c1c;font-weight:bold;">⏸️ En pausa desde <?= htmlspecialchars($estado_periodo['pausa_activa']['fecha_inicio']) ?></span>
        <?php else: ?>
            · <span style="color:#15803d;font-weight:bold;">▶️ Activo</span>
        <?php endif; ?>
    </p>
    <form method="POST" action="" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px;">
        <input type="hidden" name="accion" value="cambiar_periodo" />
        <select name="periodo_activo" required style="flex:1;min-width:150px;margin:0;height:38px;box-sizing:border-box;">
            <?php foreach ($periodos_disponibles as $p): ?>
            <option value="<?= htmlspecialchars($p) ?>" <?= $p === $periodo_activo_valor ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary" style="height:38px;margin:0;display:inline-flex;align-items:center;">Establecer Período</button>
    </form>

    <div style="padding-top:12px;border-top:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <span style="font-size:12px;color:#666;">
            ¿Contingencia o suspensión temporal de clases? Pausa el avance automático de semanas sin afectar el histórico.
        </span>
        <?php if ($estado_periodo['pausado']): ?>
            <form method="POST" action="" style="display:flex;gap:8px;align-items:center;margin:0;">
                <input type="hidden" name="accion" value="reanudar_periodo" />
                <input type="hidden" name="codigo" value="<?= htmlspecialchars($periodo_activo_valor) ?>" />
                <button type="submit" class="btn btn-primary" style="font-size:12px;padding:6px 12px;height:34px;margin:0;display:inline-flex;align-items:center;">▶️ Reanudar cuatrimestre</button>
            </form>
        <?php else: ?>
            <form method="POST" action="" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0;">
                <input type="hidden" name="accion" value="pausar_periodo" />
                <input type="hidden" name="codigo" value="<?= htmlspecialchars($periodo_activo_valor) ?>" />
                <input type="text" name="motivo" placeholder="Motivo (opcional)" maxlength="200" style="padding:6px 10px;border:1px solid var(--border-color);border-radius:4px;font-size:12px;width:190px;height:34px;margin:0;box-sizing:border-box;" />
                <button type="submit" class="btn btn-danger" style="font-size:12px;padding:6px 12px;height:34px;margin:0;display:inline-flex;align-items:center;">⏸️ Pausar cuatrimestre</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-bottom:20px">
    <h3 style="color:var(--primary);margin-bottom:10px">📋 Inscripciones</h3>
    <p style="font-size:12px;color:#666;margin-bottom:8px">Columnas: <code>cedula, codigo_materia, seccion, periodo</code> (<code>seccion</code> y <code>periodo</code> opcionales). Se importa al inicio de <strong>cada período</strong>.</p>
    <form method="POST" action="" enctype="multipart/form-data">
        <div style="margin-bottom:10px">
            <input type="file" name="archivo_csv" accept=".csv" required style="display:block" />
        </div>
        <button type="submit" class="btn btn-primary" style="font-size:13px">Cargar Inscripciones</button>
    </form>
    <hr style="margin:15px 0;border-color:var(--border-color)">
    <p style="font-size:12px;color:#595959">
        <strong>Ejemplo:</strong><br>
        <code>cedula,codigo_materia,seccion,periodo<br>V3010000001,MAT1143,1D1,2026-III</code>
    </p>
</div>

<?php
require_once __DIR__ . "/includes/footer.php";
?>
