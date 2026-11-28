<?php
require_once __DIR__ . '/includes/header.php';

$search = trim($_GET['search'] ?? '');
$filtro_carrera = $_GET['carrera'] ?? '';
$filtro_profesor = $_GET['profesor'] ?? '';
$filtro_nivel = (int)($_GET['nivel'] ?? 0);
$filtro_seccion = trim($_GET['seccion'] ?? '');

$where = ["cu.activo = 1"];
$params = [];

if ($search !== '') {
    $where[] = "(cu.nombre LIKE ? OR cu.codigo LIKE ? OR cu.seccion LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($filtro_carrera !== '') {
    $where[] = "cu.carrera_id = ?";
    $params[] = $filtro_carrera;
}
if ($filtro_profesor === 'sin_asignar') {
    $where[] = "cu.profesor_id IS NULL";
} elseif ($filtro_profesor !== '') {
    $where[] = "cu.profesor_id = ?";
    $params[] = $filtro_profesor;
}
if ($filtro_nivel > 0) {
    $where[] = "cu.trayecto = ?";
    $params[] = $filtro_nivel;
}
if ($filtro_seccion !== '') {
    $where[] = "cu.seccion = ?";
    $params[] = $filtro_seccion;
}

global $pdo;

$sql = "SELECT cu.id, cu.nombre, cu.codigo, cu.aula, cu.seccion, cu.horario, cu.trayecto,
               cu.carrera_id, ca.nombre as carrera_nombre, ca.nivel as carrera_nivel,
               u.nombre_completo as profesor_nombre, u.cedula as profesor_cedula
        FROM cursos cu
        LEFT JOIN carreras ca ON cu.carrera_id = ca.id
        LEFT JOIN usuarios u ON cu.profesor_id = u.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY ca.nombre ASC, ca.nivel ASC, cu.trayecto ASC, cu.nombre ASC, cu.seccion ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$carreras = obtenerCarreras($pdo);
$profesores = $pdo->query("SELECT id, nombre_completo FROM usuarios WHERE rol='profesor' AND activo=1 ORDER BY nombre_completo")->fetchAll();
$niveles = $pdo->query("SELECT DISTINCT trayecto FROM cursos WHERE activo=1 ORDER BY trayecto ASC")->fetchAll(PDO::FETCH_COLUMN);
$secciones = $pdo->query("SELECT DISTINCT seccion FROM cursos WHERE activo=1 AND seccion IS NOT NULL AND seccion != '' ORDER BY seccion ASC")->fetchAll(PDO::FETCH_COLUMN);

if (isset($_GET['accion']) && $_GET['accion'] === 'desactivar') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE cursos SET activo = FALSE WHERE id = ?")->execute([$id]);
        registrarAuditoria($pdo, $_SESSION['usuario_id'], 'Desactivar materia', "ID: $id");
        header('Location: cursos_lista.php?msg=desactivado');
        exit;
    }
}

$grupos = [];
foreach ($cursos as $c) {
    $gKey = (int)$c['carrera_id'] . '_' . (int)$c['trayecto'];
    if (!isset($grupos[$gKey])) {
        $grupos[$gKey] = [
            'carrera_nombre' => $c['carrera_nombre'] ?? 'Sin carrera',
            'carrera_nivel' => $c['carrera_nivel'] ?? '',
            'trayecto' => (int)$c['trayecto'],
            'cursos' => [],
            'sin_profesor' => 0,
        ];
    }
    $grupos[$gKey]['cursos'][] = $c;
    if (empty($c['profesor_nombre'])) {
        $grupos[$gKey]['sin_profesor']++;
    }
}

$mensaje = $_GET['msg'] ?? '';
?>
<div>
    <div class="admin-page-header">
        <div>
            <h2>Catálogo de Materias</h2>
            <p>Materias y secciones registradas agrupadas por carrera y nivel</p>
        </div>
        <a href="usuarios.php" class="btn btn-ghost" style="padding:8px 14px;font-size:13px;">Volver a Entidades</a>
    </div>

    <?php if ($mensaje === 'desactivado'): ?>
    <div style="background:#d4edda;color:#155724;padding:10px 14px;border-radius:4px;margin-bottom:15px;border:1px solid #c3e6cb;">Materia desactivada correctamente.</div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:15px;padding:14px 16px;">
        <form method="GET" action="cursos_lista.php" class="filters" onkeydown="if(event.key==='Enter'&&event.target.tagName!=='TEXTAREA'){event.preventDefault();this.querySelector('button[type=submit]').click()}">
            <input type="text" name="search" placeholder="Buscar materia, código o sección..." value="<?= htmlspecialchars($search) ?>" />
            <select name="carrera" aria-label="Carrera">
                <option value="">Todas las carreras</option>
                <?php foreach ($carreras as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $filtro_carrera == $c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['nombre'] . ' (' . $c['nivel'] . ')') ?>
                </option>
                <?php endforeach; ?>
            </select>
            <select name="nivel" aria-label="Nivel">
                <option value="0">Todos los niveles</option>
                <?php foreach ($niveles as $n): ?>
                <option value="<?= (int)$n ?>" <?= $filtro_nivel === (int)$n ? 'selected' : '' ?>>Nivel <?= (int)$n ?></option>
                <?php endforeach; ?>
            </select>
            <select name="seccion" aria-label="Sección">
                <option value="">Todas las secciones</option>
                <?php foreach ($secciones as $sec): ?>
                <option value="<?= htmlspecialchars($sec) ?>" <?= $filtro_seccion === $sec ? 'selected' : '' ?>>Sección <?= htmlspecialchars($sec) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="profesor" aria-label="Profesor">
                <option value="">Todos los profesores</option>
                <option value="sin_asignar" <?= $filtro_profesor === 'sin_asignar' ? 'selected' : '' ?>>Sin profesor asignado</option>
                <?php foreach ($profesores as $p): ?>
                <option value="<?= $p['id'] ?>" <?= $filtro_profesor == $p['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($p['nombre_completo']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filtrar</button>
            <a href="cursos_lista.php" class="btn btn-ghost">Limpiar</a>
        </form>
    </div>

    <div class="card" style="padding:16px;">
        <?php if (count($cursos) === 0): ?>
            <p style="color:#595959;font-size:14px;text-align:center;padding:24px;margin:0;">No se encontraron materias con los filtros aplicados.</p>
        <?php else: ?>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
            <span class="tabular-num" style="font-size:13px;color:#555555;">
                <strong style="color:var(--primary);"><?= count($cursos) ?> materia(s)</strong> en <?= count($grupos) ?> nivel(es)
            </span>
            <?php if (count($grupos) > 1): ?>
            <div style="display:flex;gap:6px;">
                <button type="button" class="btn btn-ghost" style="padding:4px 10px;font-size:12px;" onclick="toggleAllCatalogGroups(true)">Expandir todos</button>
                <button type="button" class="btn btn-ghost" style="padding:4px 10px;font-size:12px;" onclick="toggleAllCatalogGroups(false)">Contraer todos</button>
            </div>
            <?php endif; ?>
        </div>

        <?php foreach ($grupos as $g):
            $nivel_rom = numeroRomano($g['trayecto']) ?: (string)$g['trayecto'];
        ?>
        <details class="class-accordion admin-course-accordion">
            <summary>
                <div class="admin-accordion-summary-content">
                    <span><?= htmlspecialchars($g['carrera_nombre']) ?><?= $g['carrera_nivel'] ? ' (' . htmlspecialchars($g['carrera_nivel']) . ')' : '' ?> — Nivel <?= htmlspecialchars($nivel_rom) ?></span>
                    <span class="admin-accordion-meta tabular-num">
                        <span><?= count($g['cursos']) ?> materia(s)</span>
                        <?php if ($g['sin_profesor'] > 0): ?>
                            <span class="status-badge badge-riesgo"><?= $g['sin_profesor'] ?> sin docente</span>
                        <?php endif; ?>
                    </span>
                </div>
            </summary>
            <div class="accordion-list-body">
                <table class="accordion-list-table">
                    <thead>
                        <tr>
                            <th>Materia</th>
                            <th>Código</th>
                            <th>Sección</th>
                            <th>Profesor</th>
                            <th>Aula</th>
                            <th>Horario</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($g['cursos'] as $c): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($c['nombre']) ?></strong></td>
                            <td class="tabular-num"><?= htmlspecialchars($c['codigo'] ?? '-') ?></td>
                            <td>
                                <?php if (!empty($c['seccion'])): ?>
                                    <span class="status-badge badge-neutral"><?= htmlspecialchars($c['seccion']) ?></span>
                                <?php else: ?>
                                    <span style="color:#595959;">Base (sin sección)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($c['profesor_nombre'])): ?>
                                    <?= htmlspecialchars($c['profesor_nombre']) ?>
                                <?php else: ?>
                                    <span class="status-badge badge-riesgo">Sin asignar</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($c['aula'] ?: '-') ?></td>
                            <td style="font-size:12px;"><?= htmlspecialchars($c['horario'] ?: '-') ?></td>
                            <td>
                                <a href="cursos_lista.php?accion=desactivar&id=<?= $c['id'] ?>&<?= http_build_query($_GET) ?>"
                                   onclick="return confirmarAccion(event, {
                                       titulo: 'Desactivar Materia',
                                       mensaje: '¿Deseas desactivar la materia <strong><?= htmlspecialchars(addslashes($c['nombre'])) ?></strong>?',
                                       advertencia: 'La materia ya no estará disponible para nuevas inscripciones ni asistencias.',
                                       tipo: 'warning',
                                       textoBoton: 'Desactivar',
                                       url: this.href
                                   })"
                                   style="color:#b91c1c;font-size:12px;font-weight:600;text-decoration:none;">Desactivar</a>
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
</div>

<script>
function toggleAllCatalogGroups(open) {
    document.querySelectorAll('.admin-course-accordion').forEach(function(el) {
        if (open) el.setAttribute('open', '');
        else el.removeAttribute('open');
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
