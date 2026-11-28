<?php
require_once __DIR__ . "/../../includes/config.php";
require_once __DIR__ . "/../../includes/session.php";
require_once __DIR__ . "/../../includes/functions.php";
require_once __DIR__ . "/../../includes/academico.php";
global $pdo;

redirigirSiNoAutenticado();
if ($_SESSION['rol'] !== 'admin') {
    header('Location: /index.php');
    exit;
}

if (isset($_GET['accion']) && $_GET['accion'] === 'detalle') {
    $curso_id = (int)($_GET['curso_id'] ?? 0);
    $semana = (int)($_GET['semana'] ?? 1);
    if ($curso_id <= 0 || $semana < 1 || $semana > 12) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Parámetros inválidos']);
        exit;
    }
    $periodo = !empty($_GET['periodo']) ? $_GET['periodo'] : obtenerPeriodoActual();

    $stmt = $pdo->prepare("
        SELECT u.nombre_completo, u.cedula, a.estado, a.fecha, a.hora_escaneo
        FROM inscripciones i
        JOIN usuarios u ON u.id = i.estudiante_id
        LEFT JOIN asistencias a ON a.inscripcion_id = i.id AND a.semana = ?
        WHERE i.curso_id = ? AND i.periodo = ?
        ORDER BY u.nombre_completo
    ");
    $stmt->execute([$semana, $curso_id, $periodo]);
    $estudiantes = $stmt->fetchAll();

    $stmt2 = $pdo->prepare("SELECT nombre, codigo, seccion FROM cursos WHERE id = ?");
    $stmt2->execute([$curso_id]);
    $curso = $stmt2->fetch();

    header('Content-Type: application/json');
    echo json_encode([
        'ok' => true,
        'curso' => $curso ? $curso['nombre'] . ' (' . $curso['codigo'] . ($curso['seccion'] ? ' · Sec. ' . $curso['seccion'] : '') . ')' : '',
        'semana' => $semana,
        'periodo' => $periodo,
        'estudiantes' => $estudiantes,
    ]);
    exit;
}

require_once __DIR__ . "/includes/header.php";

$current = $nav_periodo_activo;
$periodo_selected = $_GET['periodo'] ?? $current;
$carrera_selected = (int)($_GET['carrera'] ?? 0);
$nivel_selected = (int)($_GET['nivel'] ?? 0);
$profesor_selected = (int)($_GET['profesor'] ?? 0);
$search = trim($_GET['search'] ?? '');

$periodos = $pdo->query("SELECT DISTINCT periodo FROM inscripciones ORDER BY periodo DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($current, $periodos, true)) {
    array_unshift($periodos, $current);
}

$carreras = $pdo->query("SELECT id, CONCAT(nombre, ' (', nivel, ')') as label FROM carreras ORDER BY nombre, nivel")->fetchAll();
$niveles = $pdo->query("SELECT DISTINCT trayecto FROM cursos WHERE activo = 1 ORDER BY trayecto")->fetchAll(PDO::FETCH_COLUMN);
$profesores = $pdo->query("SELECT id, nombre_completo FROM usuarios WHERE rol = 'profesor' AND activo = 1 ORDER BY nombre_completo")->fetchAll();

$where_clauses = ["c.activo = 1"];
$params = [];

$join_sql = "";
$join_params = [];
if ($periodo_selected !== '' && $periodo_selected !== 'todos') {
    $where_clauses[] = "i.periodo = ?";
    $params[] = $periodo_selected;
    $join_sql = " AND i.periodo = ?";
    $join_params[] = $periodo_selected;
}
if ($carrera_selected > 0) {
    $where_clauses[] = "c.carrera_id = ?";
    $params[] = $carrera_selected;
}
if ($nivel_selected > 0) {
    $where_clauses[] = "c.trayecto = ?";
    $params[] = $nivel_selected;
}
if ($profesor_selected > 0) {
    $where_clauses[] = "c.profesor_id = ?";
    $params[] = $profesor_selected;
}
if ($search !== '') {
    $where_clauses[] = "(c.nombre LIKE ? OR c.codigo LIKE ? OR c.seccion LIKE ? OR ue.nombre_completo LIKE ? OR ue.cedula LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_sql = implode(' AND ', $where_clauses);

$stmt = $pdo->prepare("
    SELECT DISTINCT c.id, c.nombre, c.codigo, c.seccion, c.trayecto, c.carrera_id,
           u.nombre_completo as profesor,
           cr.nombre as carrera_nombre, cr.nivel as carrera_nivel
    FROM cursos c
    LEFT JOIN inscripciones i ON i.curso_id = c.id $join_sql
    LEFT JOIN usuarios ue ON ue.id = i.estudiante_id
    LEFT JOIN usuarios u ON u.id = c.profesor_id
    JOIN carreras cr ON cr.id = c.carrera_id
    WHERE $where_sql
    ORDER BY cr.nombre, cr.nivel, c.trayecto, c.nombre, c.seccion
");
$stmt->execute(array_merge($join_params, $params));
$cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$detail_periodo = ($periodo_selected !== '' && $periodo_selected !== 'todos') ? $periodo_selected : $current;

$inscritos_por_curso = [];
$stats_por_curso = [];
$semanas_por_curso = [];

if (!empty($cursos)) {
    $curso_ids = array_column($cursos, 'id');
    $ph = implode(',', array_fill(0, count($curso_ids), '?'));

    $st_insc = $pdo->prepare("
        SELECT curso_id, COUNT(DISTINCT estudiante_id) as total
        FROM inscripciones
        WHERE periodo = ? AND curso_id IN ($ph)
        GROUP BY curso_id
    ");
    $st_insc->execute(array_merge([$detail_periodo], $curso_ids));
    foreach ($st_insc->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $inscritos_por_curso[(int)$row['curso_id']] = (int)$row['total'];
    }

    $st_ast = $pdo->prepare("
        SELECT i.curso_id,
               COUNT(a.id) as total,
               SUM(CASE WHEN a.estado = 'presente' THEN 1 ELSE 0 END) as presentes,
               SUM(CASE WHEN a.estado = 'tarde' THEN 1 ELSE 0 END) as tardes,
               SUM(CASE WHEN a.estado = 'justificado' THEN 1 ELSE 0 END) as justificados,
               SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) as ausentes
        FROM asistencias a
        JOIN inscripciones i ON i.id = a.inscripcion_id
        WHERE i.periodo = ? AND i.curso_id IN ($ph)
        GROUP BY i.curso_id
    ");
    $st_ast->execute(array_merge([$detail_periodo], $curso_ids));
    foreach ($st_ast->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cid = (int)$row['curso_id'];
        $tot = (int)$row['total'];
        $val = (int)$row['presentes'] + (int)$row['tardes'] + (int)$row['justificados'];
        $stats_por_curso[$cid] = [
            'total' => $tot,
            'validas' => $val,
            'presentes' => (int)$row['presentes'],
            'tardes' => (int)$row['tardes'],
            'justificados' => (int)$row['justificados'],
            'ausentes' => (int)$row['ausentes'],
            'pct' => $tot > 0 ? (int)round(($val / $tot) * 100) : null,
        ];
    }

    $st_sem = $pdo->prepare("
        SELECT DISTINCT i.curso_id, a.semana
        FROM asistencias a
        JOIN inscripciones i ON i.id = a.inscripcion_id
        WHERE i.periodo = ? AND i.curso_id IN ($ph)
    ");
    $st_sem->execute(array_merge([$detail_periodo], $curso_ids));
    foreach ($st_sem->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $semanas_por_curso[(int)$row['curso_id']][(int)$row['semana']] = true;
    }
}

$grupos = [];
foreach ($cursos as $curso) {
    $cid = (int)$curso['id'];
    $gKey = (int)$curso['carrera_id'] . '_' . (int)$curso['trayecto'];
    if (!isset($grupos[$gKey])) {
        $grupos[$gKey] = [
            'carrera_nombre' => $curso['carrera_nombre'],
            'carrera_nivel' => $curso['carrera_nivel'],
            'trayecto' => (int)$curso['trayecto'],
            'cursos' => [],
            'total_registros' => 0,
            'asistencias_validas' => 0,
            'total_inscritos' => 0,
            'tiene_datos' => false,
        ];
    }
    $st = $stats_por_curso[$cid] ?? ['total' => 0, 'validas' => 0];
    $grupos[$gKey]['cursos'][] = $curso;
    $grupos[$gKey]['total_registros'] += $st['total'];
    $grupos[$gKey]['asistencias_validas'] += $st['validas'];
    $grupos[$gKey]['total_inscritos'] += ($inscritos_por_curso[$cid] ?? 0);
    if ($st['total'] > 0) {
        $grupos[$gKey]['tiene_datos'] = true;
    }
}
?>
<div id="admin-reports">
    <div class="admin-page-header">
        <div>
            <h2>Reportes por Materia</h2>
            <p>Rendimiento de asistencia del período <?= htmlspecialchars($detail_periodo) ?> agrupado por carrera y nivel</p>
        </div>
    </div>

    <div id="admin-reports-filters" class="card" style="margin-bottom:18px;padding:14px 16px;">
        <form method="GET" action="" class="filters" onkeydown="if(event.key==='Enter'&&event.target.tagName!=='TEXTAREA'){event.preventDefault();this.querySelector('button[type=submit]').click()}">
            <input type="text" name="search" placeholder="Buscar materia, código, sección o estudiante..." value="<?= htmlspecialchars($search) ?>" />
            <select name="periodo" aria-label="Período">
                <?php foreach ($periodos as $p): ?>
                <option value="<?= htmlspecialchars($p) ?>" <?= $periodo_selected === $p ? 'selected' : '' ?>>Período <?= htmlspecialchars($p) ?></option>
                <?php endforeach; ?>
                <option value="todos" <?= $periodo_selected === 'todos' ? 'selected' : '' ?>>Todos los períodos</option>
            </select>
            <select name="carrera" aria-label="Carrera">
                <option value="0">Todas las carreras</option>
                <?php foreach ($carreras as $c): ?>
                <option value="<?= $c['id'] ?>" <?= (int)$c['id'] === $carrera_selected ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['label']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <select name="nivel" aria-label="Nivel">
                <option value="0">Todos los niveles</option>
                <?php foreach ($niveles as $n): ?>
                <option value="<?= (int)$n ?>" <?= (int)$n === $nivel_selected ? 'selected' : '' ?>>Nivel <?= (int)$n ?></option>
                <?php endforeach; ?>
            </select>
            <select name="profesor" aria-label="Profesor">
                <option value="0">Todos los profesores</option>
                <?php foreach ($profesores as $pr): ?>
                <option value="<?= (int)$pr['id'] ?>" <?= (int)$pr['id'] === $profesor_selected ? 'selected' : '' ?>>
                    <?= htmlspecialchars($pr['nombre_completo']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filtrar</button>
            <a href="reportes.php" class="btn btn-ghost">Limpiar</a>
        </form>
    </div>

    <div id="admin-reports-list" class="card" style="padding:16px;">
        <?php if (empty($cursos)): ?>
        <p style="padding:20px;text-align:center;color:#595959;margin:0;">No hay materias registradas que coincidan con los filtros seleccionados.</p>
        <?php else: ?>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
            <div class="tabular-num" style="font-size:13px;color:#555555;">
                <strong style="color:var(--primary);font-size:14px;"><?= count($cursos) ?> materia(s)</strong> en <?= count($grupos) ?> nivel(es) · las semanas resaltadas tienen registros
            </div>
            <?php if (count($grupos) > 1): ?>
            <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-ghost" style="padding:4px 10px;font-size:12px;" onclick="toggleAllCourseGroups(true)">Expandir todos</button>
                <button type="button" class="btn btn-ghost" style="padding:4px 10px;font-size:12px;" onclick="toggleAllCourseGroups(false)">Contraer todos</button>
            </div>
            <?php endif; ?>
        </div>

        <?php foreach ($grupos as $g):
            $nivel_rom = numeroRomano($g['trayecto']) ?: (string)$g['trayecto'];
            $pct_grupo = $g['total_registros'] > 0 ? (int)round(($g['asistencias_validas'] / $g['total_registros']) * 100) : null;
            $badge_grupo = $pct_grupo === null ? 'badge-neutral' : ($pct_grupo >= 75 ? 'badge-ok' : ($pct_grupo >= 60 ? 'badge-riesgo' : 'badge-critico'));
        ?>
        <details class="class-accordion admin-course-accordion">
            <summary>
                <div class="admin-accordion-summary-content">
                    <span><?= htmlspecialchars($g['carrera_nombre']) ?> (<?= htmlspecialchars($g['carrera_nivel']) ?>) — Nivel <?= htmlspecialchars($nivel_rom) ?></span>
                    <span class="admin-accordion-meta tabular-num">
                        <span><?= count($g['cursos']) ?> materia(s)</span>
                        <?php if ($pct_grupo !== null): ?>
                            <span class="status-badge <?= $badge_grupo ?>"><?= $pct_grupo ?>% asistencia</span>
                        <?php else: ?>
                            <span style="color:#595959;">Sin registros</span>
                        <?php endif; ?>
                    </span>
                </div>
            </summary>
            <div class="accordion-list-body">
                <table class="accordion-list-table">
                    <thead>
                        <tr>
                            <th>Materia y Sección</th>
                            <th>Profesor</th>
                            <th style="text-align:center;">Inscritos</th>
                            <th style="min-width:140px;">Asistencia</th>
                            <th style="min-width:340px;">Semanas (clic para detalle)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($g['cursos'] as $curso):
                            $cid = (int)$curso['id'];
                            $inscritos = $inscritos_por_curso[$cid] ?? 0;
                            $st = $stats_por_curso[$cid] ?? ['total' => 0, 'presentes' => 0, 'tardes' => 0, 'justificados' => 0, 'ausentes' => 0, 'pct' => null];
                            $sems = $semanas_por_curso[$cid] ?? [];
                        ?>
                        <tr>
                            <td>
                                <strong style="color:var(--primary);display:block;line-height:1.25;"><?= htmlspecialchars($curso['nombre'] ?? '') ?></strong>
                                <div style="display:flex;align-items:center;gap:6px;margin-top:2px;">
                                    <small class="tabular-num" style="color:#595959;"><?= htmlspecialchars($curso['codigo'] ?? '-') ?></small>
                                    <?php if (!empty($curso['seccion'])): ?>
                                    <span class="status-badge badge-neutral" style="padding:1px 6px;font-size:11px;">Sec. <?= htmlspecialchars($curso['seccion']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?= $curso['profesor'] ? htmlspecialchars($curso['profesor']) : '<span style="color:#595959;">Sin asignar</span>' ?></td>
                            <td class="tabular-num" style="text-align:center;font-weight:700;"><?= $inscritos ?></td>
                            <td>
                                <?php if ($st['total'] === 0): ?>
                                    <span style="font-size:12px;color:#595959;">Sin registros</span>
                                <?php else:
                                    $pct = (int)$st['pct'];
                                    $pctColor = $pct >= 75 ? '#15803d' : ($pct >= 60 ? '#b45309' : '#b91c1c');
                                ?>
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:3px;">
                                        <strong class="tabular-num" style="color:<?= $pctColor ?>;font-size:13px;"><?= $pct ?>%</strong>
                                        <span class="tabular-num" style="font-size:11.5px;color:#595959;"><?= $st['total'] ?> reg.</span>
                                    </div>
                                    <div class="stacked-bar" style="height:6px;">
                                        <?php if ($st['presentes'] > 0): ?><div style="width:<?= ($st['presentes'] / $st['total']) * 100 ?>%;background:#22c55e;"></div><?php endif; ?>
                                        <?php if ($st['tardes'] > 0): ?><div style="width:<?= ($st['tardes'] / $st['total']) * 100 ?>%;background:#f59e0b;"></div><?php endif; ?>
                                        <?php if ($st['justificados'] > 0): ?><div style="width:<?= ($st['justificados'] / $st['total']) * 100 ?>%;background:#06b6d4;"></div><?php endif; ?>
                                        <?php if ($st['ausentes'] > 0): ?><div style="width:<?= ($st['ausentes'] / $st['total']) * 100 ?>%;background:#ef4444;"></div><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="admin-week-pills">
                                    <?php for ($w = 1; $w <= 12; $w++): ?>
                                    <button type="button"
                                        class="week-pill <?= isset($sems[$w]) ? 'has-data' : '' ?>"
                                        onclick="viewReportDetalle(<?= $cid ?>, <?= $w ?>, '<?= htmlspecialchars($curso['nombre'] ?? '', ENT_QUOTES) ?>', '<?= htmlspecialchars($detail_periodo, ENT_QUOTES) ?>')">
                                        S<?= $w ?>
                                    </button>
                                    <?php endfor; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div id="admin-reports-detail" class="card hidden">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #ececec;">
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                <button type="button" class="btn btn-ghost" style="padding:7px 14px;font-size:13px;" onclick="volverReportes()">
                    Volver a materias
                </button>
                <div>
                    <h3 id="report-detail-title" style="color:var(--primary);margin:0;font-size:16px;">Detalle de asistencia</h3>
                    <span id="report-detail-sub" style="font-size:12.5px;color:#555555;"></span>
                </div>
            </div>
            <div class="admin-week-nav">
                <button type="button" id="detail-prev-week" class="btn-nav" onclick="cambiarSemanaDetalle(-1)">◀</button>
                <select id="detail-week-select" aria-label="Cambiar semana" onchange="irSemanaDetalle(this.value)">
                    <?php for ($w = 1; $w <= 12; $w++): ?>
                    <option value="<?= $w ?>">Semana <?= $w ?></option>
                    <?php endfor; ?>
                </select>
                <button type="button" id="detail-next-week" class="btn-nav" onclick="cambiarSemanaDetalle(1)">▶</button>
            </div>
        </div>

        <div id="report-detail-summary" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px;"></div>

        <div style="overflow-x:auto;">
            <table class="table-compact" style="margin-top:0;">
                <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Estudiante</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Hora</th>
                    </tr>
                </thead>
                <tbody id="report-detail-body">
                    <tr><td colspan="5" style="text-align:center;color:#595959;">Cargando...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
var detalleEstado = { cursoId: 0, semana: 1, cursoNombre: '', periodo: '' };

function toggleAllCourseGroups(open) {
    document.querySelectorAll('#admin-reports-list .admin-course-accordion').forEach(function(el) {
        if (open) el.setAttribute('open', '');
        else el.removeAttribute('open');
    });
}

function escapeHtmlRep(str) {
    if (!str) return '';
    var d = document.createElement('div');
    d.textContent = str;
    return d.innerHTML;
}

function viewReportDetalle(cursoId, semana, cursoNombre, periodo) {
    detalleEstado.cursoId = cursoId;
    detalleEstado.semana = parseInt(semana, 10) || 1;
    detalleEstado.cursoNombre = cursoNombre || '';
    detalleEstado.periodo = periodo || '';

    document.getElementById('admin-reports-list').classList.add('hidden');
    document.getElementById('admin-reports-filters').classList.add('hidden');
    document.getElementById('admin-reports-detail').classList.remove('hidden');

    cargarDetalleSemana();
}

function cambiarSemanaDetalle(delta) {
    var nueva = detalleEstado.semana + delta;
    if (nueva < 1 || nueva > 12) return;
    detalleEstado.semana = nueva;
    cargarDetalleSemana();
}

function irSemanaDetalle(val) {
    var nueva = parseInt(val, 10);
    if (isNaN(nueva) || nueva < 1 || nueva > 12) return;
    detalleEstado.semana = nueva;
    cargarDetalleSemana();
}

function cargarDetalleSemana() {
    var s = detalleEstado.semana;
    var sel = document.getElementById('detail-week-select');
    if (sel) sel.value = String(s);

    var prevBtn = document.getElementById('detail-prev-week');
    var nextBtn = document.getElementById('detail-next-week');
    if (prevBtn) prevBtn.classList.toggle('disabled', s <= 1);
    if (nextBtn) nextBtn.classList.toggle('disabled', s >= 12);

    document.getElementById('report-detail-title').textContent = detalleEstado.cursoNombre + ' — Semana ' + s;
    document.getElementById('report-detail-sub').textContent = 'Período ' + detalleEstado.periodo;
    document.getElementById('report-detail-summary').innerHTML = '';
    document.getElementById('report-detail-body').innerHTML = '<tr><td colspan="5" style="text-align:center;color:#595959;padding:20px;">Cargando...</td></tr>';

    fetch('?accion=detalle&curso_id=' + encodeURIComponent(detalleEstado.cursoId) + '&semana=' + encodeURIComponent(s) + '&periodo=' + encodeURIComponent(detalleEstado.periodo))
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                document.getElementById('report-detail-body').innerHTML = '<tr><td colspan="5" style="text-align:center;color:#b91c1c;">Error al cargar datos</td></tr>';
                return;
            }
            if (data.curso) {
                document.getElementById('report-detail-title').textContent = data.curso + ' — Semana ' + s;
            }

            var conteo = { presente: 0, tarde: 0, justificado: 0, ausente: 0, pendiente: 0 };
            var html = '';
            data.estudiantes.forEach(function(e) {
                var estado = e.estado || 'pendiente';
                if (conteo[estado] !== undefined) conteo[estado]++;
                else conteo.pendiente++;

                var color = estado === 'presente' ? '#15803d'
                    : (estado === 'tarde' ? '#b45309'
                    : (estado === 'justificado' ? '#0f766e'
                    : (estado === 'ausente' ? '#b91c1c' : '#595959')));

                var fecha = e.fecha || '--';
                var hora = '--:--';
                if (e.hora_escaneo) {
                    var parts = e.hora_escaneo.split(':');
                    var h = parseInt(parts[0], 10);
                    var m = parts[1] || '00';
                    var ampm = h >= 12 ? 'PM' : 'AM';
                    h = h % 12;
                    h = h ? h : 12;
                    hora = (h < 10 ? '0' + h : h) + ':' + m + ' ' + ampm;
                }
                var labelEstado = estado === 'pendiente' ? 'Sin registro' : (estado.charAt(0).toUpperCase() + estado.slice(1));
                html += '<tr>' +
                    '<td class="tabular-num">' + escapeHtmlRep(e.cedula) + '</td>' +
                    '<td>' + escapeHtmlRep(e.nombre_completo) + '</td>' +
                    '<td class="tabular-num">' + escapeHtmlRep(fecha) + '</td>' +
                    '<td style="color:' + color + ';font-weight:700">' + escapeHtmlRep(labelEstado) + '</td>' +
                    '<td class="tabular-num">' + escapeHtmlRep(hora) + '</td>' +
                    '</tr>';
            });
            if (!html) {
                html = '<tr><td colspan="5" style="text-align:center;color:#595959;padding:20px;">Sin estudiantes inscritos en esta materia.</td></tr>';
            }
            document.getElementById('report-detail-summary').innerHTML =
                '<span class="status-badge badge-ok">Puntual: ' + conteo.presente + '</span>' +
                '<span class="status-badge badge-riesgo">Con retraso: ' + conteo.tarde + '</span>' +
                '<span class="status-badge badge-neutral">Justificados: ' + conteo.justificado + '</span>' +
                '<span class="status-badge badge-critico">Ausentes: ' + conteo.ausente + '</span>' +
                (conteo.pendiente > 0 ? '<span class="status-badge" style="background:#f3f4f6;color:#555555;border:1px solid #d1d5db;">Sin registro: ' + conteo.pendiente + '</span>' : '');

            document.getElementById('report-detail-body').innerHTML = html;
        })
        .catch(function() {
            document.getElementById('report-detail-body').innerHTML = '<tr><td colspan="5" style="text-align:center;color:#b91c1c;">Error de conexión</td></tr>';
        });
}

function volverReportes() {
    document.getElementById('admin-reports-list').classList.remove('hidden');
    document.getElementById('admin-reports-filters').classList.remove('hidden');
    document.getElementById('admin-reports-detail').classList.add('hidden');
}
</script>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
