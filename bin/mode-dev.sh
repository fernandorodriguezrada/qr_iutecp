#!/usr/bin/env bash
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_ROOT"

echo "=========================================================="
echo "  Iniciando MODO DESARROLLO (DDEV)..."
echo "=========================================================="

echo "  [1/3] Deteniendo entornos de demo/producción y túneles..."
docker rm -f qr_iutecp_demo_tunnel >/dev/null 2>&1 || true
if [ -f "docker-compose.prod.yml" ]; then
    docker compose -f docker-compose.prod.yml down >/dev/null 2>&1 || true
fi
if [ -f "docker-compose.web.yml" ]; then
    docker compose -f docker-compose.web.yml down >/dev/null 2>&1 || true
fi

echo "  [2/3] Detectando IP de la red local..."
HOST_IP=$(ip -4 addr show scope global | grep -v 'docker\|br-\|veth' | awk '/inet / {print $2}' | cut -d/ -f1 | head -n1 || true)
if [ -n "$HOST_IP" ]; then
    echo "$HOST_IP" > "$PROJECT_ROOT/.host_ip"
    echo "        ✓ IP local: $HOST_IP"
else
    echo "127.0.0.1" > "$PROJECT_ROOT/.host_ip"
    echo "        (!) No se detectó red externa, usando 127.0.0.1"
fi

echo "  [3/3] Iniciando DDEV..."
ddev start

echo ""
echo "=========================================================="
echo "  ✅ MODO DESARROLLO ACTIVO"
echo "=========================================================="
echo "  💻 En tu laptop:     https://qr-iutecp.ddev.site"
if [ -n "$HOST_IP" ] && [ "$HOST_IP" != "127.0.0.1" ]; then
    echo "  📱 En tu celular:    https://${HOST_IP}:8443"
fi
echo "  🗄️ Base de datos:    http://localhost:8081 (Adminer)"
echo "=========================================================="
echo "  • Pasar a demo con túnel web: ./bin/mode-demo.sh"
echo "=========================================================="
echo ""
