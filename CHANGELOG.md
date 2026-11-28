# Registro de Cambios (Changelog)

Todos los cambios notables en este proyecto serán documentados en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y este proyecto se adhiere a [Semantic Versioning (SemVer)](https://semver.org/lang/es/).

---

## [Sin lanzar]

### Añadido
- **Despliegue Web con Cloudflare Tunnel:**
  - Pila de producción web (`docker-compose.web.yml`, `deploy/nginx/web.conf`, `.env.web.example` y `deploy/setup_web_tunnel.sh`) diseñada para alojar el sistema en una PC institucional con dominio propio y HTTPS automático sin abrir puertos en el router.
- **QR Dinámico Rotativo (Anti-Suplantación):**
  - Generación y validación de tokens QR firmados con HMAC (`QR1:<sesion_id>:<slot>:<hmac16>`) que rotan automáticamente cada 15 segundos (`QR_ROTATION_SECONDS`) con ventana de gracia para impedir el uso de capturas enviadas por mensajería.
- **Alternancia Inteligente de Entornos:**
  - `bin/mode-demo.sh` ahora detiene entornos previos y abre automáticamente un Cloudflare Quick Tunnel temporal con URL pública HTTPS (con bandera `--local` para red local/hotspot).
  - `bin/mode-dev.sh` detiene automáticamente túneles y pilas de demo/producción antes de iniciar DDEV.

### Seguridad
- Eliminación de credenciales y tokens hardcodeados en `includes/config.php` y `bin/mode-demo.sh`; secretos de despliegue movidos a `.env.web` (ignorado en Git).
- Ocultación de detalles técnicos de errores PDO en modo producción (`APP_ENV=production`) con registro en `error_log`.
- Límite de intentos fallidos de inicio de sesión (rate limiting en Nginx y PHP vía `auditoria`) y regeneración de ID de sesión (`session_regenerate_id(true)`) al autenticar.
- Bloqueo de acceso público a `/seed/` y `/deploy/` en Nginx y resolución segura de IP real (`CF-Connecting-IP`) para registros de auditoría.

### Cambiado
- Rediseño integral de UX y flujo del Panel Administrativo (`public/admin/`): navegación ordenada con alertas en vivo, Panel Principal con métricas coherentes del período y gráfico semanal navegable (Semanas 1–12), Alertas de Ausencias enfocadas por defecto en casos en riesgo (≥25%), Reportes por Materia con pastillas de semana y navegación directa en detalle, Gestión de Entidades agrupada en 3 bloques con contadores reales y bitácora de auditoría unificada en `seguridad.php` (sin duplicados en `database.php`).
- Unificación de fecha de inicio del período académico para estudiantes regulares y de nuevo ingreso (`periodos.fecha_inicio`), eliminando `fecha_inicio_nuevos` y `es_nuevo_ingreso`.
- Incorporación de control de **Pausa y Reanudación de Cuatrimestre** (`periodo_pausas`, migración `002_periodo_pausas_y_limpieza.sql`) para congelar el avance automático de semanas ante contingencias sin alterar históricos.
- Retiro de módulos obsoletos de control de estudio (`📊 Notas` / `calificaciones`, `prerrequisitos` y `🔄 Avance automático de trayecto`) en `public/admin/cargar_inscripciones.php`, `bin/seed.php` y esquema inicial.
- Corrección de nombre de integrante del equipo en `CONTRIBUTING.md` y actualización de documentación técnica (`README.md`, `PRODUCT.md` y especificaciones de agentes).

---

## [1.0.0] - 2026-11-15 (Baseline de Producción)

### Añadido
- **Módulo Estudiante (PWA Móvil):**
  - Interfaz móvil optimizada como Progressive Web App (PWA) con diseño institucional (`#262865` y `#ffe001`).
  - Escáner de códigos QR en tiempo real para registro de asistencia.
  - Bloques de métricas rápidas en resumen académico: **Materias inscritas**, **Días en racha** e **Índice de puntualidad**.
  - Visualización del historial de asistencias desglosado por semanas (1 a 12) y estados (Presente, Tarde, Ausente, Justificado).
  - Gestor de cambio de contraseña para usuarios con clave temporal.
- **Módulo Profesor:**
  - Generador de códigos QR dinámicos con configuración personalizada de tiempos de llegada puntual y con retraso.
  - Visualización y conteo en tiempo real de alumnos que escanean en el aula.
  - Cierre automático de sesiones de asistencia y marcado de ausentes al expirar el tiempo de la clase.
  - Módulo de justificación manual de inasistencias con registro de motivos y auditoría.
- **Módulo Administrativo:**
  - Panel de control con balance semanal de asistencias vs. inasistencias y gráfico analítico por días.
  - Módulo de detección de **Ausencias Prolongadas** con filtros por carrera, nivel y porcentajes de inasistencia (en riesgo ≥25% y crítico ≥30%).
  - Carga masiva de inscripciones académicas y sincronización con el pénsum del IUTECP.
  - Gestión integral de usuarios (estudiantes, profesores, administradores) con control de estado y nuevo ingreso.
- **Base de Datos y Seguridad:**
  - Migración con datos reales para el 5.° cuatrimestre (cohorte de Informática 1D1, 2026-III).
  - Manejo de roles estricto, protección de sesiones y registro de auditoría de acciones sensibles.
  - Zona horaria configurada en `America/Caracas` (UTC-4) con soporte bimodal para desarrollo local (DDEV) y producción (InfinityFree).

### Modificado
- Desacoplamiento de la autoinscripción de materias del portal del estudiante, alineando la arquitectura a la importación oficial desde **Terna.net**.
- Separación de la métrica de asistencia real frente a la puntualidad estricta en el panel administrativo.
- Limpieza integral de código y comentarios superfluos a lo largo de toda la aplicación.
