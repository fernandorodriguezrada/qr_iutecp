<?php require_once __DIR__ . '/includes/header.php'; ?>

<?php
global $pdo;
$estado_periodo = $nav_estado_periodo;
$periodo_activo = $estado_periodo['periodo'];
$semana_actual = (int)$estado_periodo['semana'];

$total_semanas = 12;
$semanas_transcurridas = min($total_semanas, max(1, $semana_actual));
$semanas_restantes = max(0, $total_semanas - $semanas_transcurridas);
$porcentaje_avance_periodo = min(100, round(($semanas_transcurridas / $total_semanas) * 100));

$stmt_totales = $pdo->prepare("
    SELECT
        COUNT(a.id) as total,
        SUM(CASE WHEN a.estado = 'presente' THEN 1 ELSE 0 END) as presentes,
        SUM(CASE WHEN a.estado = 'tarde' THEN 1 ELSE 0 END) as tardes,
        SUM(CASE WHEN a.estado = 'justificado' THEN 1 ELSE 0 END) as justificados,
        SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) as ausentes
    FROM asistencias a
    JOIN inscripciones i ON i.id = a.inscripcion_id
    WHERE i.periodo = ?
");
$stmt_totales->execute([$periodo_activo]);
$tot = $stmt_totales->fetch(PDO::FETCH_ASSOC);

$total_registros = (int)($tot['total'] ?? 0);
$cnt_presente = (int)($tot['presentes'] ?? 0);
$cnt_tarde = (int)($tot['tardes'] ?? 0);
$cnt_justificado = (int)($tot['justificados'] ?? 0);
$cnt_ausente = (int)($tot['ausentes'] ?? 0);

$asistencias_validas = $cnt_presente + $cnt_tarde + $cnt_justificado;
$asistencias_presenciales = $cnt_presente + $cnt_tarde;

$pct_asistencia = $total_registros > 0 ? (int)round(($asistencias_validas / $total_registros) * 100) : 100;
$pct_puntualidad = $asistencias_presenciales > 0 ? (int)round(($cnt_presente / $asistencias_presenciales) * 100) : 100;

$pct_presente = $total_registros > 0 ? round(($cnt_presente / $total_registros) * 100) : 0;
$pct_tarde = $total_registros > 0 ? round(($cnt_tarde / $total_registros) * 100) : 0;
$pct_justificado = $total_registros > 0 ? round(($cnt_justificado / $total_registros) * 100) : 0;
$pct_ausente = $total_registros > 0 ? round(($cnt_ausente / $total_registros) * 100) : 0;

$stmt_aus = $pdo->prepare("
    SELECT
        SUM(CASE WHEN pct >= 25 AND pct < 30 THEN 1 ELSE 0 END) as en_riesgo,
        SUM(CASE WHEN pct >= 30 THEN 1 ELSE 0 END) as criticos
    FROM (
        SELECT
            ROUND((SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) / COUNT(a.id)) * 100) as pct
        FROM inscripciones i
        JOIN asistencias a ON a.inscripcion_id = i.id
        WHERE i.periodo = ?
        GROUP BY i.id
        HAVING COUNT(a.id) > 0
    ) sub
");
$stmt_aus->execute([$periodo_activo]);
$ausencias_data = $stmt_aus->fetch(PDO::FETCH_ASSOC);
$ausencias_riesgo = (int)($ausencias_data['en_riesgo'] ?? 0);
$ausencias_criticos = (int)($ausencias_data['criticos'] ?? 0);

$datos_por_semana = [];
for ($w = 1; $w <= $total_semanas; $w++) {
    $datos_por_semana[$w] = [
        'total' => 0,
        'asistieron' => 0,
        'ausentes' => 0,
        'pct' => 0,
        'dias' => [],
    ];
}

$stmt_sem_all = $pdo->prepare("
    SELECT a.semana,
           DAYOFWEEK(a.fecha) as dia,
           COUNT(*) as total,
           SUM(CASE WHEN a.estado IN ('presente', 'tarde', 'justificado') THEN 1 ELSE 0 END) as asistieron,
           SUM(CASE WHEN a.estado = 'presente' THEN 1 ELSE 0 END) as puntuales,
           SUM(CASE WHEN a.estado = 'tarde' THEN 1 ELSE 0 END) as tardes,
           SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) as ausentes,
           SUM(CASE WHEN a.estado = 'justificado' THEN 1 ELSE 0 END) as justificados
    FROM asistencias a
    JOIN inscripciones i ON i.id = a.inscripcion_id
    WHERE i.periodo = ? AND a.semana BETWEEN 1 AND 12
    GROUP BY a.semana, DAYOFWEEK(a.fecha)
    ORDER BY a.semana ASC, dia ASC
");
$stmt_sem_all->execute([$periodo_activo]);

$semanas_con_datos = [];
$ultima_semana_con_datos = null;
foreach ($stmt_sem_all->fetchAll(PDO::FETCH_ASSOC) as $a) {
    $s_num = (int)$a['semana'];
    $dia_idx = (int)$a['dia'];
    $t = (int)$a['total'];
    $asist = (int)$a['asistieron'];
    $aus = (int)$a['ausentes'];

    $datos_por_semana[$s_num]['total'] += $t;
    $datos_por_semana[$s_num]['asistieron'] += $asist;
    $datos_por_semana[$s_num]['ausentes'] += $aus;
    $datos_por_semana[$s_num]['dias'][$dia_idx] = [
        'total' => $t,
        'asistieron' => $asist,
        'puntuales' => (int)$a['puntuales'],
        'tardes' => (int)$a['tardes'],
        'ausentes' => $aus,
        'justificados' => (int)$a['justificados'],
        'pct' => $t > 0 ? (int)round(($asist / $t) * 100) : 0,
    ];
    $semanas_con_datos[$s_num] = $datos_por_semana[$s_num]['total'];
    $ultima_semana_con_datos = $s_num;
}
foreach ($datos_por_semana as $w => $wd) {
    $datos_por_semana[$w]['pct'] = $wd['total'] > 0 ? (int)round(($wd['asistieron'] / $wd['total']) * 100) : 0;
}

if (isset($_GET['semana'])) {
    $semana_sel = max(1, min(12, (int)$_GET['semana']));
} elseif (!empty($semanas_con_datos[$semana_actual])) {
    $semana_sel = $semana_actual;
} elseif ($ultima_semana_con_datos !== null) {
    $semana_sel = $ultima_semana_con_datos;
} else {
    $semana_sel = $semana_actual;
}

$dias_mostrar = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
$sem_actual_data = $datos_por_semana[$semana_sel];
$datos_dias = $sem_actual_data['dias'];
$sem_total = $sem_actual_data['total'];
$sem_asistieron = $sem_actual_data['asistieron'];
$sem_ausentes = $sem_actual_data['ausentes'];
$sem_pct = $sem_actual_data['pct'];

function colorAsistencia(int $pct): array {
    if ($pct >= 80) {
        return ['text' => '#15803d', 'bar' => '#22c55e'];
    } elseif ($pct >= 50) {
        return ['text' => '#b45309', 'bar' => '#f59e0b'];
    } else {
        return ['text' => '#b91c1c', 'bar' => '#ef4444'];
    }
}

if ($total_registros === 0) {
    $dim_asist_badge = ['class' => 'badge-neutral', 'text' => 'Asistencia: S/D'];
    $dim_punt_badge  = ['class' => 'badge-neutral', 'text' => 'Puntualidad: S/D'];
    $dim_aus_badge   = ['class' => 'badge-neutral', 'text' => 'Inasistencias: S/D'];

    $resumen_inteligente_html = 'Aún no hay sesiones registradas en este período. Cuando los docentes activen el QR en clase, verás aquí el balance de asistencia, puntualidad e inasistencias.';
} else {
    if ($pct_asistencia >= 75) {
        $dim_asist_badge = ['class' => 'badge-ok', 'text' => "Asistencia {$pct_asistencia}% · Óptima"];
    } elseif ($pct_asistencia >= 60) {
        $dim_asist_badge = ['class' => 'badge-riesgo', 'text' => "Asistencia {$pct_asistencia}% · Regular"];
    } else {
        $dim_asist_badge = ['class' => 'badge-critico', 'text' => "Asistencia {$pct_asistencia}% · Baja"];
    }

    if ($asistencias_presenciales === 0) {
        $dim_punt_badge = ['class' => 'badge-neutral', 'text' => 'Puntualidad: S/D'];
    } elseif ($pct_puntualidad >= 80) {
        $dim_punt_badge = ['class' => 'badge-ok', 'text' => "Puntualidad {$pct_puntualidad}% · Alta"];
    } elseif ($pct_puntualidad >= 60) {
        $dim_punt_badge = ['class' => 'badge-riesgo', 'text' => "Puntualidad {$pct_puntualidad}% · Moderada"];
    } else {
        $dim_punt_badge = ['class' => 'badge-critico', 'text' => "Puntualidad {$pct_puntualidad}% · Baja"];
    }

    if ($pct_ausente < 15) {
        $dim_aus_badge = ['class' => 'badge-ok', 'text' => "Inasistencias {$pct_ausente}% · Bajas"];
    } elseif ($pct_ausente < 25) {
        $dim_aus_badge = ['class' => 'badge-riesgo', 'text' => "Inasistencias {$pct_ausente}% · Moderadas"];
    } else {
        $dim_aus_badge = ['class' => 'badge-critico', 'text' => "Inasistencias {$pct_ausente}% · Críticas"];
    }

    $p_asist = (int)$pct_asistencia;
    $p_punt  = (int)$pct_puntualidad;
    $p_aus   = (int)$pct_ausente;
    $p_tarde = (int)$pct_tarde;
    $p_just  = (int)$pct_justificado;

    $partes_resumen = [];
    if ($pct_asistencia < 60 || $pct_ausente >= 25) {
        $partes_resumen[] = "La asistencia válida cae a <span class=\"insight-primary\">{$p_asist}%</span> debido a un <span class=\"insight-danger\">{$p_aus}% de inasistencias ({$cnt_ausente})</span>"
            . ($asistencias_presenciales > 0
                ? ", con <span class=\"insight-ok\">{$p_punt}% de puntualidad</span> y <span class=\"insight-warn\">{$cnt_tarde} ingresos con retraso ({$p_tarde}%)</span>."
                : '.');
    } elseif ($pct_asistencia >= 75 && $asistencias_presenciales > 0 && $pct_puntualidad >= 80) {
        $partes_resumen[] = "Desempeño equilibrado con <span class=\"insight-primary\">{$p_asist}%</span> de asistencia válida, <span class=\"insight-ok\">{$p_punt}% de puntualidad presencial</span> (<span class=\"insight-warn\">{$cnt_tarde} con retraso</span>) y <span class=\"insight-danger\">{$p_aus}% de inasistencias ({$cnt_ausente})</span>.";
    } elseif ($pct_asistencia >= 75 && $asistencias_presenciales === 0) {
        $partes_resumen[] = "La asistencia válida alcanza <span class=\"insight-primary\">{$p_asist}%</span> a partir de <span class=\"insight-info\">{$cnt_justificado} registros justificados ({$p_just}%)</span> y <span class=\"insight-danger\">{$p_aus}% de inasistencias ({$cnt_ausente})</span>.";
    } elseif ($pct_asistencia >= 75) {
        $partes_resumen[] = "La asistencia válida alcanza <span class=\"insight-primary\">{$p_asist}%</span> con <span class=\"insight-danger\">{$p_aus}% de inasistencias ({$cnt_ausente})</span>, porque los <span class=\"insight-warn\">{$cnt_tarde} ingresos con retraso ({$p_tarde}%)</span> siguen contando como asistencia, aunque solo <span class=\"insight-ok\">{$p_punt}%</span> de los ingresos presenciales fueron puntuales.";
    } else {
        $partes_resumen[] = "Asistencia regular de <span class=\"insight-primary\">{$p_asist}%</span> frente a <span class=\"insight-danger\">{$p_aus}% de inasistencias ({$cnt_ausente})</span>"
            . ($asistencias_presenciales > 0
                ? ", con <span class=\"insight-warn\">{$cnt_tarde} ingresos con retraso ({$p_tarde}%)</span> y <span class=\"insight-ok\">{$p_punt}% de puntualidad presencial</span>."
                : '.');
    }

    if ($cnt_justificado > 0 && $p_just >= 10 && $asistencias_presenciales > 0) {
        $partes_resumen[] = "Además, <span class=\"insight-info\">{$cnt_justificado} registros ({$p_just}%)</span> corresponden a justificaciones.";
    }
    $resumen_inteligente_html = implode(' ', $partes_resumen);
}
?>

<div id="admin-dashboard">
    <div class="admin-page-header">
        <div>
            <h2>Panel de Control</h2>
            <p>Resumen institucional de asistencia para el período <?= htmlspecialchars($periodo_activo) ?></p>
        </div>
        <a href="/admin/reportes.php" class="btn btn-primary" style="padding:9px 15px;font-size:13px;text-decoration:none;display:inline-flex;align-items:center;">Ver reportes por materia</a>
    </div>

    <div class="card" style="margin-bottom:20px;padding:16px 20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
            <span style="font-weight:bold;color:var(--primary);font-size:15px;">Período <?= htmlspecialchars($periodo_activo) ?></span>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <span class="status-badge <?= $estado_periodo['pausado'] ? 'badge-critico' : 'badge-neutral' ?>">
                    Semana <?= $semanas_transcurridas ?> de <?= $total_semanas ?>
                </span>
                <a href="/admin/cargar_inscripciones.php" style="font-size:12.5px;color:var(--primary);font-weight:600;text-decoration:none;">Gestionar período</a>
            </div>
        </div>
        <?php if ($estado_periodo['pausado']): ?>
        <div style="font-size:12.5px;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:4px;padding:8px 12px;margin-bottom:10px;">
            Cuatrimestre en pausa temporal desde <?= htmlspecialchars($estado_periodo['pausa_activa']['fecha_inicio']) ?><?= !empty($estado_periodo['pausa_activa']['motivo']) ? ' (' . htmlspecialchars($estado_periodo['pausa_activa']['motivo']) . ')' : '' ?>.
        </div>
        <?php endif; ?>
        <div style="width:100%;background:#e2e8f0;height:8px;border-radius:4px;overflow:hidden;margin-bottom:8px;">
            <div style="width:<?= $porcentaje_avance_periodo ?>%;background:var(--primary);height:100%;"></div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;font-size:12.5px;color:#555555;">
            <span class="tabular-num"><?= $porcentaje_avance_periodo ?>% del período transcurrido</span>
            <span class="tabular-num"><?= $semanas_restantes ?> semana<?= $semanas_restantes === 1 ? '' : 's' ?> restante<?= $semanas_restantes === 1 ? '' : 's' ?></span>
        </div>
    </div>

    <div class="admin-summary-grid">
        <div class="card" style="display:flex;flex-direction:column;justify-content:space-between;gap:14px;">
            <div>
                <div class="summary-header">
                    <div>
                        <span class="summary-kpi-label">Asistencia Global del Período</span>
                        <div class="summary-kpi-row">
                            <strong class="summary-kpi-value"><?= $total_registros > 0 ? $pct_asistencia . '%' : 'Sin datos' ?></strong>
                            <span class="summary-kpi-sub">
                                <?= $total_registros > 0 ? "{$asistencias_validas} de {$total_registros} registros válidos" : "Sin sesiones registradas aún" ?>
                            </span>
                        </div>
                    </div>
                    <div class="summary-dimensions" aria-label="Desglose de estado por dimensión">
                        <span class="status-badge <?= $dim_asist_badge['class'] ?>"><?= htmlspecialchars($dim_asist_badge['text']) ?></span>
                        <span class="status-badge <?= $dim_punt_badge['class'] ?>"><?= htmlspecialchars($dim_punt_badge['text']) ?></span>
                        <span class="status-badge <?= $dim_aus_badge['class'] ?>"><?= htmlspecialchars($dim_aus_badge['text']) ?></span>
                    </div>
                </div>

                <div class="stacked-bar" style="margin-bottom:14px;">
                    <?php if ($total_registros === 0): ?>
                        <div style="width:100%;background:#cbd5e1;height:100%;"></div>
                    <?php else: ?>
                        <?php if ($cnt_presente > 0): ?>
                            <div style="width:<?= ($cnt_presente / $total_registros) * 100 ?>%;background:#22c55e;height:100%;" title="Puntual: <?= $cnt_presente ?>"></div>
                        <?php endif; ?>
                        <?php if ($cnt_tarde > 0): ?>
                            <div style="width:<?= ($cnt_tarde / $total_registros) * 100 ?>%;background:#f59e0b;height:100%;" title="Con retraso: <?= $cnt_tarde ?>"></div>
                        <?php endif; ?>
                        <?php if ($cnt_justificado > 0): ?>
                            <div style="width:<?= ($cnt_justificado / $total_registros) * 100 ?>%;background:#06b6d4;height:100%;" title="Justificadas: <?= $cnt_justificado ?>"></div>
                        <?php endif; ?>
                        <?php if ($cnt_ausente > 0): ?>
                            <div style="width:<?= ($cnt_ausente / $total_registros) * 100 ?>%;background:#ef4444;height:100%;" title="Inasistencias: <?= $cnt_ausente ?>"></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="admin-stat-tiles">
                    <div class="stat-tile stat-tile--present">
                        <div class="stat-tile-value"><?= $cnt_presente ?></div>
                        <div class="stat-tile-label">Puntual</div>
                        <div class="stat-tile-sub"><?= $pct_presente ?>% del total</div>
                    </div>
                    <div class="stat-tile stat-tile--late">
                        <div class="stat-tile-value"><?= $cnt_tarde ?></div>
                        <div class="stat-tile-label">Con retraso</div>
                        <div class="stat-tile-sub"><?= $pct_tarde ?>% del total</div>
                    </div>
                    <div class="stat-tile stat-tile--justified">
                        <div class="stat-tile-value"><?= $cnt_justificado ?></div>
                        <div class="stat-tile-label">Justificadas</div>
                        <div class="stat-tile-sub"><?= $pct_justificado ?>% del total</div>
                    </div>
                    <div class="stat-tile stat-tile--absent">
                        <div class="stat-tile-value"><?= $cnt_ausente ?></div>
                        <div class="stat-tile-label">Inasistencias</div>
                        <div class="stat-tile-sub"><?= $pct_ausente ?>% del total</div>
                    </div>
                </div>
            </div>

            <p class="summary-insight"><?= $resumen_inteligente_html ?></p>
        </div>

        <div style="display:flex;flex-direction:column;gap:16px;">
            <div class="card" style="flex:1;display:flex;flex-direction:column;justify-content:space-between;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                    <h3 style="color:var(--primary);font-size:15px;margin:0;">Alertas de Deserción</h3>
                    <a href="/admin/ausencias.php" class="btn btn-primary" style="padding:6px 12px;font-size:12.5px;text-decoration:none;">Revisar casos</a>
                </div>
                <?php if ($ausencias_criticos === 0 && $ausencias_riesgo === 0): ?>
                    <p style="font-size:13px;color:#15803d;font-weight:600;margin:8px 0 0;">Sin estudiantes en umbral de riesgo (≥25%) en este período.</p>
                <?php else: ?>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:4px;">
                        <div class="stat-tile stat-tile--absent">
                            <div class="stat-tile-value"><?= $ausencias_criticos ?></div>
                            <div class="stat-tile-label">Críticos (≥30%)</div>
                        </div>
                        <div class="stat-tile stat-tile--late">
                            <div class="stat-tile-value"><?= $ausencias_riesgo ?></div>
                            <div class="stat-tile-label">En riesgo (25–29%)</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card">
                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;">
                    <div>
                        <span style="font-size:13px;color:#555555;display:block;margin-bottom:2px;">Índice de Puntualidad</span>
                        <strong class="tabular-num" style="font-size:26px;color:var(--primary);line-height:1;"><?= $asistencias_presenciales > 0 ? $pct_puntualidad . '%' : '--' ?></strong>
                    </div>
                    <span class="tabular-num" style="font-size:12.5px;color:#555555;text-align:right;">
                        <?= $asistencias_presenciales > 0 ? "$cnt_presente de $asistencias_presenciales asistencias presenciales llegaron a tiempo" : "Sin registros presenciales aún" ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #ececec;">
            <div>
                <h3 id="dash-week-title" style="color:var(--primary);margin:0 0 4px 0;font-size:16px;">
                    Asistencia por Día — Semana <?= $semana_sel ?>
                </h3>
                <p id="dash-week-subtitle" class="tabular-num" style="margin:0;font-size:12.5px;color:#555555;">
                    <?php if ($sem_total > 0): ?>
                        <?= $sem_pct ?>% asistencia semanal · <?= $sem_asistieron ?> válidas y <?= $sem_ausentes ?> inasistencias (<?= $sem_total ?> registros)
                    <?php else: ?>
                        Sin clases registradas en la Semana <?= $semana_sel ?>
                    <?php endif; ?>
                </p>
            </div>
            <div style="display:flex;align-items:center;flex-wrap:wrap;gap:16px;">
                <div style="font-size:12px;color:#555555;display:flex;gap:12px;align-items:center;">
                    <span><strong style="color:#22c55e;">■</strong> ≥80%</span>
                    <span><strong style="color:#f59e0b;">■</strong> 50–79%</span>
                    <span><strong style="color:#ef4444;">■</strong> &lt;50%</span>
                </div>
                <div class="admin-week-nav">
                    <button type="button" id="dash-prev-week" class="btn-nav <?= $semana_sel <= 1 ? 'disabled' : '' ?>" <?= $semana_sel <= 1 ? 'disabled' : '' ?> onclick="cambiarSemanaDashboard(-1)" title="Semana anterior" aria-label="Semana anterior">◀</button>
                    <select id="dash-week-select" aria-label="Seleccionar semana" onchange="seleccionarSemanaDashboard(this.value)">
                        <?php for ($w = 1; $w <= 12; $w++): ?>
                            <option value="<?= $w ?>" <?= $w === $semana_sel ? 'selected' : '' ?>>
                                Semana <?= $w ?><?= isset($semanas_con_datos[$w]) ? ' (' . $semanas_con_datos[$w] . ')' : ' (sin datos)' ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <button type="button" id="dash-next-week" class="btn-nav <?= $semana_sel >= 12 ? 'disabled' : '' ?>" <?= $semana_sel >= 12 ? 'disabled' : '' ?> onclick="cambiarSemanaDashboard(1)" title="Semana siguiente" aria-label="Semana siguiente">▶</button>
                </div>
            </div>
        </div>

        <div class="css-chart">
            <div class="chart-y-axis">
                <span>100%</span>
                <span>75%</span>
                <span>50%</span>
                <span>25%</span>
                <span>0%</span>
            </div>
            <div class="chart-content">
                <div id="dash-chart-bars" class="chart-bars-container">
                    <div class="chart-guide" style="top:0%"></div>
                    <div class="chart-guide" style="top:25%"></div>
                    <div class="chart-guide" style="top:50%"></div>
                    <div class="chart-guide" style="top:75%"></div>

                    <?php foreach ($dias_mostrar as $i => $dia_nombre):
                        $dia_num = $i + 2;
                        $d = $datos_dias[$dia_num] ?? null;
                    ?>
                    <div class="chart-bar-wrapper">
                        <?php if (!$d || $d['total'] === 0): ?>
                            <div style="margin-bottom:12px;font-size:11px;font-weight:600;color:#595959;text-align:center;">
                                Sin clases
                            </div>
                        <?php else:
                            $pct = $d['pct'];
                            $c = colorAsistencia($pct);
                            $tooltip = "Total: {$d['total']} | Puntuales: {$d['puntuales']} | Tardes: {$d['tardes']} | Justificados: {$d['justificados']} | Ausentes: {$d['ausentes']}";
                        ?>
                            <div class="chart-bar" style="height:<?= max($pct, 2) ?>%;background:<?= $c['bar'] ?>" title="<?= htmlspecialchars($tooltip) ?>">
                                <span class="chart-tooltip tabular-num" style="color:<?= $c['text'] ?>"><?= $pct ?>%</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="chart-x-axis">
                    <?php foreach ($dias_mostrar as $dia): ?>
                    <span><?= $dia ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
var dashDatosSemanas = <?= json_encode($datos_por_semana, JSON_UNESCAPED_UNICODE) ?>;
var dashSemanaActual = <?= (int)$semana_sel ?>;

function dashColorAsistencia(pct) {
    if (pct >= 80) return { text: '#15803d', bar: '#22c55e' };
    if (pct >= 50) return { text: '#b45309', bar: '#f59e0b' };
    return { text: '#b91c1c', bar: '#ef4444' };
}

function seleccionarSemanaDashboard(semana) {
    var w = parseInt(semana, 10) || 1;
    if (w < 1) w = 1;
    if (w > 12) w = 12;
    dashSemanaActual = w;

    var data = dashDatosSemanas[String(w)] || { total: 0, asistieron: 0, ausentes: 0, pct: 0, dias: {} };
    var titleEl = document.getElementById('dash-week-title');
    var subEl = document.getElementById('dash-week-subtitle');
    var selEl = document.getElementById('dash-week-select');
    var prevBtn = document.getElementById('dash-prev-week');
    var nextBtn = document.getElementById('dash-next-week');
    var barsContainer = document.getElementById('dash-chart-bars');

    if (titleEl) {
        titleEl.textContent = 'Asistencia por Día — Semana ' + w;
    }
    if (subEl) {
        subEl.textContent = data.total > 0
            ? data.pct + '% asistencia semanal · ' + data.asistieron + ' válidas y ' + data.ausentes + ' inasistencias (' + data.total + ' registros)'
            : 'Sin clases registradas en la Semana ' + w;
    }
    if (selEl) {
        selEl.value = String(w);
    }
    if (prevBtn) {
        prevBtn.disabled = w <= 1;
        prevBtn.classList.toggle('disabled', w <= 1);
    }
    if (nextBtn) {
        nextBtn.disabled = w >= 12;
        nextBtn.classList.toggle('disabled', w >= 12);
    }

    if (barsContainer) {
        barsContainer.innerHTML = '';
        ['0%', '25%', '50%', '75%'].forEach(function(topPos) {
            var guide = document.createElement('div');
            guide.className = 'chart-guide';
            guide.style.top = topPos;
            barsContainer.appendChild(guide);
        });

        var diasObj = data.dias || {};
        for (var diaNum = 2; diaNum <= 6; diaNum++) {
            var wrapper = document.createElement('div');
            wrapper.className = 'chart-bar-wrapper';
            var d = diasObj[String(diaNum)];

            if (!d || !d.total) {
                var empty = document.createElement('div');
                empty.style.cssText = 'margin-bottom:12px;font-size:11px;font-weight:600;color:#595959;text-align:center;';
                empty.textContent = 'Sin clases';
                wrapper.appendChild(empty);
            } else {
                var col = dashColorAsistencia(d.pct);
                var bar = document.createElement('div');
                bar.className = 'chart-bar';
                bar.style.height = Math.max(d.pct, 2) + '%';
                bar.style.background = col.bar;
                bar.title = 'Total: ' + d.total + ' | Puntuales: ' + d.puntuales + ' | Tardes: ' + d.tardes + ' | Justificados: ' + d.justificados + ' | Ausentes: ' + d.ausentes;

                var tip = document.createElement('span');
                tip.className = 'chart-tooltip tabular-num';
                tip.style.color = col.text;
                tip.textContent = d.pct + '%';
                bar.appendChild(tip);
                wrapper.appendChild(bar);
            }
            barsContainer.appendChild(wrapper);
        }
    }

    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', '?semana=' + w);
    }
}

function cambiarSemanaDashboard(delta) {
    seleccionarSemanaDashboard(dashSemanaActual + delta);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
