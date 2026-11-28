<?php
require_once __DIR__ . '/includes/header.php';
global $pdo;

$periodo_actual = $nav_periodo_activo;
$filtro_periodo = $_GET['periodo'] ?? $periodo_actual;
$filtro_carrera = $_GET['carrera'] ?? '';
$filtro_nivel = (int)($_GET['nivel'] ?? 0);
$filtro_curso = trim($_GET['curso'] ?? '');
$vista = $_GET['vista'] ?? 'riesgo';
if (!in_array($vista, ['riesgo', 'criticos', 'preventivo', 'todos'], true)) {
    $vista = 'riesgo';
}

$where = ["i.periodo = ?"];
$params = [$filtro_periodo];

if (!empty($filtro_carrera)) {
    $where[] = "u.carrera_id = ?";
    $params[] = $filtro_carrera;
}
if ($filtro_nivel > 0) {
    $where[] = "c.trayecto = ?";
    $params[] = $filtro_nivel;
}

$where_sql = implode(" AND ", $where);

$stmt = $pdo->prepare("
    SELECT
        u.cedula,
        u.nombre_completo as estudiante,
        ca.nombre as carrera,
        c.nombre as curso,
        c.codigo,
        c.seccion,
        c.trayecto,
        i.estudiante_id,
        i.id as insc_id,
        COUNT(a.id) as total_sesiones,
        SUM(CASE WHEN a.estado = 'presente' THEN 1 ELSE 0 END) as presentes,
        SUM(CASE WHEN a.estado = 'tarde' THEN 1 ELSE 0 END) as tardes,
        SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) as ausencias,
        SUM(CASE WHEN a.estado = 'justificado' THEN 1 ELSE 0 END) as justificados,
        ROUND((SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) / COUNT(a.id)) * 100) as pct_ausencia
    FROM inscripciones i
    JOIN usuarios u ON i.estudiante_id = u.id
    JOIN carreras ca ON u.carrera_id = ca.id
    JOIN cursos c ON i.curso_id = c.id
    LEFT JOIN asistencias a ON a.inscripcion_id = i.id
    WHERE $where_sql
    GROUP BY i.estudiante_id, i.curso_id, i.id
    HAVING COUNT(a.id) > 0
    ORDER BY pct_ausencia DESC, ausencias DESC, u.nombre_completo ASC
");
$stmt->execute($params);
$all_rows_base = $stmt->fetchAll(PDO::FETCH_ASSOC);

$cursos_lista = [];
foreach ($all_rows_base as $r) {
    $cursos_lista[$r['codigo']] = ['nombre' => $r['curso'], 'codigo' => $r['codigo']];
}
ksort($cursos_lista);

$rows_por_curso = [];
foreach ($all_rows_base as $r) {
    if ($filtro_curso !== '' && $r['codigo'] !== $filtro_curso) {
        continue;
    }
    $rows_por_curso[] = $r;
}

$cnt_riesgo = 0;
$cnt_criticos = 0;
$cnt_preventivo = 0;
$cnt_todos = count($rows_por_curso);

$rows = [];
foreach ($rows_por_curso as $r) {
    $pct = (int)$r['pct_ausencia'];
    if ($pct >= 30) {
        $cnt_criticos++;
        $cnt_riesgo++;
    } elseif ($pct >= 25) {
        $cnt_preventivo++;
        $cnt_riesgo++;
    }

    if ($vista === 'riesgo' && $pct >= 25) {
        $rows[] = $r;
    } elseif ($vista === 'criticos' && $pct >= 30) {
        $rows[] = $r;
    } elseif ($vista === 'preventivo' && $pct >= 25 && $pct < 30) {
        $rows[] = $r;
    } elseif ($vista === 'todos') {
        $rows[] = $r;
    }
}

$just_map = [];
if (!empty($rows)) {
    $insc_ids = array_column($rows, 'insc_id');
    $placeholders = implode(',', array_fill(0, count($insc_ids), '?'));
    $st = $pdo->prepare("SELECT a.inscripcion_id, a.fecha, a.justificacion, c.nombre as curso, c.codigo, c.seccion FROM asistencias a JOIN inscripciones i ON i.id = a.inscripcion_id JOIN cursos c ON c.id = i.curso_id WHERE a.inscripcion_id IN ($placeholders) AND a.justificacion IS NOT NULL AND a.justificacion != '' ORDER BY a.fecha");
    $st->execute($insc_ids);
    while ($j = $st->fetch()) {
        $just_map[$j['inscripcion_id']][] = ['f' => $j['fecha'], 't' => $j['justificacion'], 'm' => $j['curso'] . ' (' . $j['codigo'] . ')', 's' => $j['seccion']];
    }
}

$periodos = $pdo->query("SELECT DISTINCT periodo FROM inscripciones ORDER BY periodo DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($periodo_actual, $periodos, true)) {
    array_unshift($periodos, $periodo_actual);
}
$carreras = $pdo->query("SELECT id, CONCAT(nombre, ' (', nivel, ')') as label FROM carreras ORDER BY nombre")->fetchAll();
$niveles = $pdo->query("SELECT DISTINCT trayecto FROM cursos ORDER BY trayecto")->fetchAll(PDO::FETCH_COLUMN);

function ausenciasTabUrl(string $targetVista, string $periodo, string $carrera, int $nivel, string $curso): string {
    return '?' . http_build_query([
        'vista' => $targetVista,
        'periodo' => $periodo,
        'carrera' => $carrera,
        'nivel' => $nivel,
        'curso' => $curso,
    ]);
}
?>

<div id="admin-ausencias">
    <div class="admin-page-header">
        <div>
            <h2>Alertas de Ausencias Prolongadas</h2>
            <p>Seguimiento de inasistencias por estudiante y materia (Preventivo ≥25% · Crítico ≥30%)</p>
        </div>
    </div>

    <div class="admin-tabs">
        <a class="admin-tab <?= $vista === 'riesgo' ? 'active' : '' ?>" href="<?= htmlspecialchars(ausenciasTabUrl('riesgo', $filtro_periodo, $filtro_carrera, $filtro_nivel, $filtro_curso)) ?>">
            <span>En riesgo (≥25%)</span>
            <span class="tab-count"><?= $cnt_riesgo ?></span>
        </a>
        <a class="admin-tab <?= $vista === 'criticos' ? 'active' : '' ?>" href="<?= htmlspecialchars(ausenciasTabUrl('criticos', $filtro_periodo, $filtro_carrera, $filtro_nivel, $filtro_curso)) ?>">
            <span>Críticos (≥30%)</span>
            <span class="tab-count"><?= $cnt_criticos ?></span>
        </a>
        <a class="admin-tab <?= $vista === 'preventivo' ? 'active' : '' ?>" href="<?= htmlspecialchars(ausenciasTabUrl('preventivo', $filtro_periodo, $filtro_carrera, $filtro_nivel, $filtro_curso)) ?>">
            <span>Preventivo (25–29%)</span>
            <span class="tab-count"><?= $cnt_preventivo ?></span>
        </a>
        <a class="admin-tab <?= $vista === 'todos' ? 'active' : '' ?>" href="<?= htmlspecialchars(ausenciasTabUrl('todos', $filtro_periodo, $filtro_carrera, $filtro_nivel, $filtro_curso)) ?>">
            <span>Todos los registros</span>
            <span class="tab-count"><?= $cnt_todos ?></span>
        </a>
    </div>

    <div class="card" style="margin-bottom:18px;">
        <form method="get" class="filters" style="margin-bottom:12px;" onkeydown="if(event.key==='Enter'){event.preventDefault();this.querySelector('button[type=submit]').click()}">
            <input type="hidden" name="vista" value="<?= htmlspecialchars($vista) ?>" />
            <select name="periodo" aria-label="Período">
                <?php foreach ($periodos as $p): ?>
                <option value="<?= htmlspecialchars($p) ?>" <?= $filtro_periodo === $p ? 'selected' : '' ?>>Período <?= htmlspecialchars($p) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="carrera" aria-label="Carrera">
                <option value="">Todas las carreras</option>
                <?php foreach ($carreras as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $filtro_carrera == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="nivel" aria-label="Nivel">
                <option value="0">Todos los niveles</option>
                <?php foreach ($niveles as $n): ?>
                <option value="<?= $n ?>" <?= $filtro_nivel === (int)$n ? 'selected' : '' ?>>Nivel <?= (int)$n ?></option>
                <?php endforeach; ?>
            </select>
            <select name="curso" aria-label="Materia">
                <option value="">Todas las materias</option>
                <?php foreach ($cursos_lista as $cl): ?>
                <option value="<?= htmlspecialchars($cl['codigo']) ?>" <?= $filtro_curso === $cl['codigo'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cl['nombre'] . ' (' . $cl['codigo'] . ')') ?>
                </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Aplicar</button>
            <a href="ausencias.php?vista=<?= htmlspecialchars($vista) ?>" class="btn btn-ghost">Limpiar</a>
        </form>
        <input type="text" id="search-ausencias" placeholder="Filtrar esta lista por nombre o cédula del estudiante..." oninput="filtrarAusencias(this.value)" style="margin-bottom:0;" />
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
            <h3 style="color:var(--primary);margin:0;font-size:16px;">Casos por Estudiante y Materia</h3>
            <span id="ausencias-count-label" class="tabular-num" style="font-size:13px;color:#555555;">
                Mostrando <?= count($rows) ?> registro(s)
            </span>
        </div>
        <div style="overflow-x:auto">
            <table style="margin-top:0;font-size:13px;">
                <thead>
                    <tr>
                        <th>Estudiante</th>
                        <th>Materia</th>
                        <th>Estado</th>
                        <th style="text-align:center;">Sesiones</th>
                        <th style="text-align:center;">Puntual</th>
                        <th style="text-align:center;">Tarde</th>
                        <th style="text-align:center;">Ausente</th>
                        <th style="text-align:center;">Justif.</th>
                        <th>% Inasistencia</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rows) === 0): ?>
                    <tr><td colspan="9" style="text-align:center;color:#666666;padding:24px;">No hay estudiantes que cumplan este criterio con los filtros aplicados.</td></tr>
                    <?php else: ?>
                    <?php foreach ($rows as $r):
                        $pct = (int)$r['pct_ausencia'];
                        if ($pct >= 30) {
                            $badgeClass = 'badge-critico';
                            $badgeLabel = 'Crítico';
                            $barColor = '#ef4444';
                            $textColor = '#b91c1c';
                        } elseif ($pct >= 25) {
                            $badgeClass = 'badge-riesgo';
                            $badgeLabel = 'En riesgo';
                            $barColor = '#f59e0b';
                            $textColor = '#b45309';
                        } else {
                            $badgeClass = 'badge-ok';
                            $badgeLabel = 'Regular';
                            $barColor = '#22c55e';
                            $textColor = '#15803d';
                        }
                        $justs = $just_map[$r['insc_id']] ?? [];
                    ?>
                    <tr class="ausencia-row" data-nombre="<?= htmlspecialchars($r['estudiante']) ?>" data-cedula="<?= htmlspecialchars($r['cedula']) ?>">
                        <td>
                            <strong style="display:block;color:var(--text-dark);"><?= htmlspecialchars($r['estudiante']) ?></strong>
                            <small class="tabular-num" style="color:#666666;"><?= htmlspecialchars($r['cedula']) ?></small>
                        </td>
                        <td>
                            <strong style="color:var(--primary);display:block;"><?= htmlspecialchars($r['curso']) ?></strong>
                            <small style="color:#666666;">
                                <?= htmlspecialchars($r['codigo']) ?>
                                <?= $r['seccion'] ? ' · Sec. ' . htmlspecialchars($r['seccion']) : '' ?>
                                · <?= htmlspecialchars($r['carrera']) ?> (Nivel <?= (int)$r['trayecto'] ?>)
                            </small>
                        </td>
                        <td><span class="status-badge <?= $badgeClass ?>"><?= $badgeLabel ?></span></td>
                        <td class="tabular-num" style="text-align:center;"><?= (int)$r['total_sesiones'] ?></td>
                        <td class="tabular-num" style="text-align:center;color:#15803d;font-weight:700;"><?= (int)$r['presentes'] ?></td>
                        <td class="tabular-num" style="text-align:center;color:#b45309;font-weight:700;"><?= (int)$r['tardes'] ?></td>
                        <td class="tabular-num" style="text-align:center;color:#b91c1c;font-weight:700;"><?= (int)$r['ausencias'] ?></td>
                        <td class="tabular-num" style="text-align:center;">
                            <?php if ((int)$r['justificados'] > 0): ?>
                                <button type="button" onclick='abrirJustAdmin(<?= json_encode($justs, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="background:#f0fdfa;border:1px solid #99f6e4;color:#0f766e;font-weight:700;padding:2px 8px;border-radius:4px;cursor:pointer;font-size:12px;">
                                    <?= (int)$r['justificados'] ?> ver
                                </button>
                            <?php else: ?>
                                <span style="color:#595959;">0</span>
                            <?php endif; ?>
                        </td>
                        <td style="min-width:110px;">
                            <div style="display:flex;align-items:center;gap:8px;">
                                <div style="flex:1;height:6px;background:#e2e8f0;border-radius:4px;overflow:hidden;min-width:50px;">
                                    <div style="width:<?= min(100, $pct) ?>%;height:100%;background:<?= $barColor ?>;"></div>
                                </div>
                                <span class="tabular-num" style="color:<?= $textColor ?>;font-weight:700;min-width:34px;text-align:right;"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="popup-just-admin" class="scan-popup" style="transition:none;" onclick="if(event.target===this)cerrarJustAdmin()">
    <div class="popup-content" style="max-width:90%;width:420px;padding:20px;border-radius:8px;transform:none;transition:none;text-align:left;" onclick="event.stopPropagation()">
        <h4 style="color:var(--primary);margin:0 0 15px 0;font-size:15px;">Justificaciones</h4>
        <div id="just-admin-lista"></div>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <button type="button" class="btn btn-ghost" onclick="cerrarJustAdmin()" style="padding:8px 16px;">Cerrar</button>
        </div>
    </div>
</div>

<script>
function abrirJustAdmin(justs) {
    var container = document.getElementById('just-admin-lista');
    if (!justs || justs.length === 0) {
        container.innerHTML = '<p style="color:#666;font-size:14px;">Sin justificaciones registradas.</p>';
    } else {
        var html = '';
        justs.forEach(function(j) {
            var txt = document.createElement('div');
            txt.textContent = j.t;
            html += '<div style="margin-bottom:12px;padding:12px;background:var(--bg-light);border-radius:6px;">';
            html += '<div style="font-size:13px;color:var(--primary);font-weight:bold;margin-bottom:4px;">' + j.m + '</div>';
            html += '<div style="font-size:12px;color:#666;margin-bottom:2px;">Sección ' + j.s + ' &middot; ' + j.f + '</div>';
            html += '<div style="font-size:14px;color:#000;margin-top:6px;padding-top:6px;border-top:1px solid #ddd;">' + txt.innerHTML + '</div>';
            html += '</div>';
        });
        container.innerHTML = html;
    }
    document.getElementById('popup-just-admin').classList.add('show');
}

function cerrarJustAdmin() {
    document.getElementById('popup-just-admin').classList.remove('show');
}

function filtrarAusencias(valor) {
    var q = valor.toLowerCase().trim();
    var visibles = 0;
    document.querySelectorAll('.ausencia-row').forEach(function(f) {
        var nom = (f.getAttribute('data-nombre') || '').toLowerCase();
        var ced = (f.getAttribute('data-cedula') || '').toLowerCase();
        var ok = !q || nom.indexOf(q) !== -1 || ced.indexOf(q) !== -1;
        f.style.display = ok ? '' : 'none';
        if (ok) visibles++;
    });
    var lbl = document.getElementById('ausencias-count-label');
    if (lbl) lbl.textContent = 'Mostrando ' + visibles + ' registro(s)';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
