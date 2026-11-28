<?php
require_once __DIR__ . '/config.php';

class PdoSessionHandler implements SessionHandlerInterface {
    private PDO $pdo;
    private int $lifetime;

    public function __construct(PDO $pdo, int $lifetime) {
        $this->pdo = $pdo;
        $this->lifetime = $lifetime;
    }

    public function open(string $path, string $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read(string $id): string|false {
        try {
            $stmt = $this->pdo->prepare("SELECT data FROM sesiones_php WHERE id = ? AND updated_at > ?");
            $stmt->execute([$id, time() - $this->lifetime]);
            $data = $stmt->fetchColumn();
            return $data !== false ? (string)$data : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        try {
            $stmt = $this->pdo->prepare("REPLACE INTO sesiones_php (id, data, updated_at) VALUES (?, ?, ?)");
            return $stmt->execute([$id, $data, time()]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function destroy(string $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM sesiones_php WHERE id = ?");
            return $stmt->execute([$id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM sesiones_php WHERE updated_at < ?");
            $stmt->execute([time() - $this->lifetime]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (session_status() === PHP_SESSION_NONE) {
    global $pdo;
    $duracion_sesion = 60 * 60 * 24 * 30; // 30 días de persistencia
    ini_set('session.gc_maxlifetime', (string)$duracion_sesion);
    ini_set('session.cookie_lifetime', (string)$duracion_sesion);

    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $handler = new PdoSessionHandler($pdo, $duracion_sesion);
            session_set_save_handler($handler, true);
        } catch (Throwable $e) {
        }
    }

    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    session_set_cookie_params([
        'lifetime' => $duracion_sesion,
        'path' => '/',
        'domain' => '',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function estaAutenticado(): bool {
    return isset($_SESSION['usuario_id']) && isset($_SESSION['rol']);
}

function redirigirSiNoAutenticado(): void {
    if (!estaAutenticado()) {
        header('Location: ' . APP_URL . '/index.php');
        exit;
    }
}

function redirigirSegunRol(): void {
    if (!estaAutenticado()) return;

    $rol = $_SESSION['rol'];
    if ($rol === 'admin') {
        header('Location: ' . APP_URL . '/admin/index.php');
    } elseif ($rol === 'profesor') {
        header('Location: ' . APP_URL . '/profesor/index.php');
    } elseif ($rol === 'estudiante') {
        header('Location: ' . APP_URL . '/estudiante/index.php');
    }
    exit;
}

function obtenerIpCliente(): string {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $es_proxy_privado = filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($es_proxy_privado && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cf_ip = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cf_ip, FILTER_VALIDATE_IP)) {
            return $cf_ip;
        }
    }
    return $remote;
}

function registrarAuditoria(PDO $pdo, ?int $usuario_id, string $accion, string $detalle = ''): void {
    $ip = obtenerIpCliente();
    if ($usuario_id !== null) {
        $check = $pdo->prepare("SELECT 1 FROM usuarios WHERE id = ?");
        $check->execute([$usuario_id]);
        if (!$check->fetchColumn()) {
            $usuario_id = null;
        }
    }
    $stmt = $pdo->prepare("INSERT INTO auditoria (usuario_id, accion, detalle, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->execute([$usuario_id, $accion, $detalle, $ip]);
}
