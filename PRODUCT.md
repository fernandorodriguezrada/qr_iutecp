# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Estudiantes (audiencia prioritaria en móvil):** Alumnos del **Instituto Universitario de Tecnología Elías Calixto Pompa (IUTECP)** — inicialmente cohorte de 5.º cuatrimestre de Informática (TSU, Sección 1D1, Sede Guatire) — que usan teléfonos móviles de gama de entrada bajo la red local del campus para registrar su asistencia en el aula escaneando códigos QR y consultar su historial de 12 semanas, racha y puntualidad.
- **Profesores (audiencia prioritaria en aula):** Docentes del IUTECP que generan sesiones de asistencia con códigos QR dinámicos al inicio de la clase, supervisan en tiempo real quién escanea, cierran sesiones y justifican manualmente inasistencias cuando corresponde.
- **Administradores / Coordinación Académica:** Personal institucional que monitorea el balance semanal de asistencias, identifica estudiantes en riesgo por ausencias prolongadas (≥25% preventivo, ≥30% crítico), carga inscripciones oficiales desde Terna.net, gestiona usuarios y cursos y audita operaciones sensibles.

## Product Purpose

**Sistema de Control de Asistencia QR - IUTECP** (`QR IUTECP`) es una aplicación web instalable (PWA) para digitalizar el registro, seguimiento y auditoría de la asistencia estudiantil en el IUTECP.

El proyecto se encuentra actualmente en etapa de **piloto universitario con meta de despliegue real en la web pública con dominio institucional propio**, con los tres roles activos y foco principal en la agilidad de la experiencia móvil del estudiante y el flujo de toma de asistencia del profesor en el aula. El éxito consiste en capturar asistencias en clase de forma rápida y verificable en dispositivos cotidianos sin fricción técnica, impedir fraudes de asistencia remota, mantener integridad académica en los registros y alertar tempranamente sobre riesgo de deserción.

## Positioning

A diferencia del pase de lista manual o de formularios estáticos, **QR IUTECP** combina generación de códigos QR dinámicos rotativos (tokens firmados con HMAC que caducan cada 15 segundos para impedir envíos por foto/WhatsApp) con ventanas de tolerancia configurables (`hora_inicio`, `hora_tolerancia`, `hora_expiracion`), barrido transaccional automático de inasistencias al expirar la sesión, reglas nativas del calendario de 12 semanas del IUTECP (umbrales de alerta del 25% y 30%, carga de inscripciones alineada a Terna.net) y despliegue web económico mediante **Docker + Cloudflare Tunnel** sobre un servidor local de la universidad con dominio propio y HTTPS válido.

## Operating Context

- **Entorno de aula:** Uso en tiempo real durante bloques de clase presenciales, donde el profesor proyecta o muestra un QR dinámico rotativo y los estudiantes lo escanean simultáneamente desde la cámara del navegador móvil (usando Wi-Fi del campus o sus propios datos móviles).
- **Infraestructura objetivo:** Despliegue web público con dominio pago del IUTECP alojado en una PC institucional encendida 24/7 mediante contenedores Docker (`docker-compose.web.yml`: MariaDB 11.8, PHP-FPM, Nginx y `cloudflared` / Cloudflare Tunnel con SSL automático sin abrir puertos en el router); desarrollo local en DDEV (`https://qr-iutecp.ddev.site`, `http://localhost:8080`).
- **Calendario y normativa:** Períodos cuatrimestrales/trimestrales de 12 semanas, zona horaria fija `America/Caracas` (UTC-4), estados de asistencia `presente`, `tarde`, `ausente` y `justificado`, e importación oficial de materias inscritas desde **Terna.net** (sin autoinscripción libre por parte del estudiante).
- **Idioma:** Español (`es`).

## Capabilities and Constraints

- **Capacidades confirmadas en el repositorio:**
  - Portal Estudiante (PWA instalable): escáner QR en navegador (`jsQR` + `getUserMedia`), resumen de materias inscritas, racha e índice de puntualidad, desglose por semanas (1–12) y cambio obligatorio de contraseña temporal.
  - Portal Profesor: generador de QR dinámicos (`phpqrcode`, tokens criptográficos), configuración de tolerancia y expiración, conteo en vivo en aula, cierre automático de sesiones con marcado de ausentes y justificación manual auditada.
  - Portal Administrativo: panel semanal de asistencia vs. inasistencia, módulo de ausencias prolongadas (≥25% en riesgo, ≥30% crítico), carga masiva CSV/inscripciones, gestión de usuarios/cursos, respaldos y registro de auditoría (`registrarAuditoria`).
- **Restricciones técnicas y de producto:**
  - **HTTPS obligatorio** en producción y pruebas móviles para habilitar la API de cámara (`navigator.mediaDevices.getUserMedia`) y la instalación PWA.
  - **PWA ligera:** Interfaz en Vanilla CSS/JS sin frameworks pesados para garantizar carga rápida en conexiones lentas del campus y teléfonos de gama de entrada.
  - **Experiencia limpia sin datos técnicos:** Estudiantes y profesores nunca deben ver direcciones IP internas, puertos ni URLs técnicas crudas en sus flujos normales; cualquier aviso de ayuda DDEV pertenece exclusivamente al entorno local y se oculta en móviles.
  - **Integridad y auditoría:** Toda creación/modificación masiva, ajuste manual de asistencia o cambio de permisos debe quedar registrado en auditoría; la autoinscripción estudiantil está desacoplada por diseño.
- **Decisiones explícitamente abiertas:**
  - Estándar formal de accesibilidad (p. ej. nivel WCAG objetivo): pendiente por confirmar.
  - Diferenciación formal de tono de voz entre portales (institucional vs. cercano): pendiente por confirmar.
  - Alcance exacto de uso de la mascota **K-Listo** en los portales de Profesor y Administración: pendiente por confirmar.

## Brand Commitments

- **Nombre institucional:** Sistema de Control de Asistencia QR - IUTECP (`QR IUTECP`), perteneciente al **Instituto Universitario de Tecnología Elías Calixto Pompa (IUTECP)**.
- **Activos institucionales existentes:** Logotipo oficial (`public/assets/img/logoIUTECP_azul.png`), emblema/ícono de la aplicación (`public/assets/img/qr_iutecp.png` y juego de íconos PWA en `public/assets/icons/`), y mascota institucional **K-Listo** (`public/assets/img/k-listo-foto.png`, `public/assets/img/k-listo-happy.png`).
- **Compromiso de claridad:** Comunicación en español libre de jerga técnica de red o infraestructura en pantallas de usuarios finales.

## Evidence on Hand

- **Documentación y especificación del producto:** `README.md`, `CHANGELOG.md`, `CONTRIBUTING.md`, `.agents/agents/academic-admin.md`, `.agents/agents/attendance-engine.md`, `.agents/agents/pwa-frontend.md`, `.agents/agents/devops-infra.md`.
- **Capturas reales de la aplicación en funcionamiento (`docs/screenshots/`):**
  - Administración: `1panel_principal.png`, `2gestion_de_entidades.png`, `3reportes_y_datos.png`, `reportes_y_datos(tabla).png`, `4seguridad_y_accesos.png`.
  - Estudiante: `alumnoinicio.png`, `alumnoescaneo.png`, `alumnohistorial.png`.
  - Profesor: `profegenerar_qr.png`, `profeasistencias.png`, `profeajustes.png`.
- **Activos gráficos reales:** `public/assets/img/logoIUTECP_azul.png`, `public/assets/img/qr_iutecp.png`, `public/assets/img/k-listo-foto.png`, `public/assets/img/k-listo-happy.png`, e íconos PWA en `public/assets/icons/`.
- **Datos de demostración reales de cohorte:** Esquema `database/migrations/001_initial_schema.sql` y datos del 5.º cuatrimestre de Informática (1D1, 2026-III) en `database/seeds/` y `README.md`.
- **Ausencias que el trabajo futuro no debe fabricar:** No existen métricas verificadas de adopción masiva en producción, testimonios de autoridades o estudiantes, encuestas de satisfacción ni benchmarks de velocidad en aula; no inventarlos.

## Product Principles

1. **Velocidad y fiabilidad en el aula real:** El flujo crítico (generar QR y escanearlo desde móviles de gama de entrada sobre Wi-Fi local) prima sobre cualquier complejidad innecesaria.
2. **Cero exposición de infraestructura al usuario final:** La complejidad de red local, DDEV, Docker, IPs o certificados permanece invisible para estudiantes y docentes.
3. **Integridad académica y trazabilidad por defecto:** Las reglas del calendario de 12 semanas, las ventanas de tolerancia, el barrido automático de ausencias y la auditoría de cambios manuales protegen la confiabilidad institucional del registro.
4. **Ligereza técnica como requisito de inclusión:** Mantener una PWA liviana en Vanilla CSS/JS asegura que ningún estudiante quede fuera por limitaciones de dispositivo o ancho de banda en la sede.
