<?php
require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../includes/session.php';
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/academico.php';

redirigirSiNoAutenticado();

if ($_SESSION['rol'] !== 'admin') {
    header('Location: /index.php');
    exit;
}

global $pdo;
$nav_estado_periodo = obtenerEstadoPeriodo();
$nav_periodo_activo = $nav_estado_periodo['periodo'];
$nav_alertas_count = 0;
try {
    $stmt_nav_al = $pdo->prepare("
        SELECT COUNT(*) FROM (
            SELECT i.id
            FROM inscripciones i
            JOIN asistencias a ON a.inscripcion_id = i.id
            WHERE i.periodo = ?
            GROUP BY i.id
            HAVING COUNT(a.id) > 0 AND ROUND((SUM(CASE WHEN a.estado = 'ausente' THEN 1 ELSE 0 END) / COUNT(a.id)) * 100) >= 25
        ) sub
    ");
    $stmt_nav_al->execute([$nav_periodo_activo]);
    $nav_alertas_count = (int)$stmt_nav_al->fetchColumn();
} catch (Throwable $e) {
    $nav_alertas_count = 0;
}

$pagina_actual = basename($_SERVER['PHP_SELF']);
$es_gestion = in_array($pagina_actual, ['usuarios.php', 'usuarios_lista.php', 'cursos_lista.php'], true);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" type="image/x-icon" href="/favicon.ico" />
    <title>Panel Administrativo - Sistema QR IUTECP</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../../assets/css/style.css') ?>" />
</head>
<body>
<div style="display:flex;flex:1;min-height:100vh;">
    <aside class="admin-sidebar">
        <img src="/assets/img/logoIUTECP_azul.png" alt="IUTECP" />
        <ul>
            <li class="<?= $pagina_actual === 'index.php' ? 'active' : '' ?>">
                <a href="/admin/index.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                    <span>Panel Principal</span>
                </a>
            </li>
            <li class="<?= $pagina_actual === 'ausencias.php' ? 'active' : '' ?>">
                <a href="/admin/ausencias.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    <span>Alertas de Ausencias</span>
                    <?php if ($nav_alertas_count > 0): ?>
                        <span class="nav-badge"><?= $nav_alertas_count ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="<?= $pagina_actual === 'reportes.php' ? 'active' : '' ?>">
                <a href="/admin/reportes.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span>Reportes por Materia</span>
                </a>
            </li>
            <li class="<?= $es_gestion ? 'active' : '' ?>">
                <a href="/admin/usuarios.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <span>Gestión de Entidades</span>
                </a>
            </li>
            <li class="<?= $pagina_actual === 'cargar_inscripciones.php' ? 'active' : '' ?>">
                <a href="/admin/cargar_inscripciones.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <span>Período e Inscripciones</span>
                </a>
            </li>
            <li class="<?= $pagina_actual === 'seguridad.php' ? 'active' : '' ?>">
                <a href="/admin/seguridad.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span>Seguridad y Auditoría</span>
                </a>
            </li>
            <li class="<?= $pagina_actual === 'database.php' ? 'active' : '' ?>">
                <a href="/admin/database.php">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
                    <span>Base de Datos</span>
                </a>
            </li>
            <li style="color:#a91d22;margin-top:20px">
                <a href="/logout.php" style="color:#a91d22;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span>Cerrar Sesión</span>
                </a>
            </li>
        </ul>
    </aside>
    <section class="admin-content">
        <div class="admin-topbar">
            <div class="admin-topbar-meta">
                <span><strong>Período:</strong> <?= htmlspecialchars($nav_periodo_activo) ?> · Semana <?= (int)$nav_estado_periodo['semana'] ?> de 12</span>
                <?php if ($nav_estado_periodo['pausado']): ?>
                    <span class="status-badge badge-critico">Calendario en pausa</span>
                <?php endif; ?>
            </div>
            <div class="admin-topbar-meta">
                <span><strong>Rol:</strong> Administrativo</span>
                <span><strong>Usuario:</strong> <?= htmlspecialchars($_SESSION['nombre']) ?></span>
                <?php if (!empty($_SESSION['email'])): ?>
                <span><?= htmlspecialchars($_SESSION['email']) ?></span>
                <?php endif; ?>
            </div>
        </div>
