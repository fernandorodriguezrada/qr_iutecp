#!/usr/bin/env bash
set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
BOLD='\033[1m'
NC='\033[0m'

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_ROOT"

echo -e "${BLUE}${BOLD}======================================================${NC}"
echo -e "${BLUE}${BOLD}  SISTEMA DE ASISTENCIA QR - IUTECP                   ${NC}"
echo -e "${BLUE}${BOLD}  Despliegue Web con Cloudflare Tunnel                ${NC}"
echo -e "${BLUE}${BOLD}======================================================${NC}"
echo ""

if ! command -v docker >/dev/null 2>&1; then
    echo -e "${RED}[ERROR] Docker no está instalado. Instálalo antes de continuar.${NC}"
    exit 1
fi

if docker compose version >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker compose"
elif command -v docker-compose >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker-compose"
else
    echo -e "${RED}[ERROR] No se encontró 'docker compose'.${NC}"
    exit 1
fi

ENV_FILE="$PROJECT_ROOT/.env.web"
if [ ! -f "$ENV_FILE" ]; then
    echo -e "${YELLOW}[!] No existe .env.web. Creando plantilla desde .env.web.example...${NC}"
    cp "$PROJECT_ROOT/.env.web.example" "$ENV_FILE"
    chmod 600 "$ENV_FILE"
    echo -e "${RED}[ACCIÓN REQUERIDA] Edita .env.web con claves reales y tu CLOUDFLARE_TUNNEL_TOKEN, luego vuelve a ejecutar este script.${NC}"
    exit 1
fi

source "$ENV_FILE"

if [ -z "${CLOUDFLARE_TUNNEL_TOKEN:-}" ] || [[ "$CLOUDFLARE_TUNNEL_TOKEN" == PEGAR_* ]]; then
    echo -e "${RED}[ERROR] Configura un CLOUDFLARE_TUNNEL_TOKEN válido en .env.web.${NC}"
    exit 1
fi

if [ -z "${DB_PASS:-}" ] || [[ "$DB_PASS" == CAMBIAR_* ]] || [ -z "${DB_ROOT_PASSWORD:-}" ] || [[ "$DB_ROOT_PASSWORD" == CAMBIAR_* ]]; then
    echo -e "${RED}[ERROR] Reemplaza las contraseñas de ejemplo DB_PASS y DB_ROOT_PASSWORD en .env.web.${NC}"
    exit 1
fi

echo -e "${BLUE}[1/2] Deteniendo entornos previos y levantando pila web (MariaDB + PHP-FPM + Nginx + Cloudflare Tunnel)...${NC}"
if command -v ddev >/dev/null 2>&1; then
    ddev poweroff >/dev/null 2>&1 || true
fi
docker rm -f qr_iutecp_demo_tunnel >/dev/null 2>&1 || true
if [ -f "docker-compose.prod.yml" ]; then
    $DOCKER_COMPOSE -f docker-compose.prod.yml down >/dev/null 2>&1 || true
fi
$DOCKER_COMPOSE --env-file "$ENV_FILE" -f docker-compose.web.yml up -d --build

echo -e "${BLUE}[2/2] Verificando salud interna de Nginx...${NC}"
sleep 4
if docker exec qr_iutecp_web_nginx wget -q -O /dev/null http://127.0.0.1/index.php; then
    echo -e "${GREEN}${BOLD}  ✓ Servicio web interno respondiendo correctamente.${NC}"
else
    echo -e "${YELLOW}  [!] Nginx aún está iniciando. Revisa logs con: docker compose -f docker-compose.web.yml logs -f${NC}"
fi

echo ""
echo -e "${GREEN}${BOLD}======================================================${NC}"
echo -e "${GREEN}${BOLD}  DESPLIEGUE WEB ACTIVO VÍA CLOUDFLARE TUNNEL         ${NC}"
echo -e "${GREEN}${BOLD}======================================================${NC}"
echo -e "  • Asegúrate de que en Cloudflare Zero Trust el Public Hostname apunte a: ${BOLD}http://web:80${NC}"
echo -e "  • Recuerda cambiar la contraseña inicial del usuario ${BOLD}admin${NC} al primer ingreso."
echo -e "  • Logs en vivo: ${BOLD}docker compose --env-file .env.web -f docker-compose.web.yml logs -f${NC}"
echo ""
