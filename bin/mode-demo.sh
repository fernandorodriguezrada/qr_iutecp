#!/usr/bin/env bash
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_ROOT"

USAR_TUNEL=true
if [[ "${1:-}" == "--local" ]]; then
    USAR_TUNEL=false
fi

echo "=========================================================="
echo "  Iniciando MODO DEMOSTRACIÓN (Producción + Túnel Web)..."
echo "=========================================================="

echo "  [1/5] Limpiando entornos previos (DDEV / Web / Túnel anterior)..."
if command -v ddev >/dev/null 2>&1; then
    ddev poweroff >/dev/null 2>&1 || true
fi
docker rm -f qr_iutecp_demo_tunnel >/dev/null 2>&1 || true
if [ -f "docker-compose.web.yml" ]; then
    docker compose -f docker-compose.web.yml down >/dev/null 2>&1 || true
fi

echo "  [2/5] Detectando IP de red actual..."
HOST_IP=$(ip -4 addr show scope global | grep -v 'docker\|br-\|veth' | awk '/inet / {print $2}' | cut -d/ -f1 | head -n1 || true)
if [ -z "$HOST_IP" ]; then
    HOST_IP="127.0.0.1"
fi
echo "        ✓ IP detectada: $HOST_IP"

sed "s/__SERVER_IP__/${HOST_IP}/g" deploy/dnsmasq/dnsmasq.conf > deploy/dnsmasq/dnsmasq.generated.conf

echo "  [3/5] Sincronizando con DuckDNS (si hay credenciales e internet)..."
ACTUALIZADO_DUCK=false
DUCK_CONF="$PROJECT_ROOT/deploy/.duckdns.env"
if [ -f "$DUCK_CONF" ]; then
    source "$DUCK_CONF"
fi

if [ -n "${DUCKDNS_TOKEN:-}" ] && [ -n "${DUCKDNS_DOMAIN:-}" ] && curl -s --max-time 4 "https://www.duckdns.org/update?domains=${DUCKDNS_DOMAIN}&token=${DUCKDNS_TOKEN}&ip=${HOST_IP}" | grep -q "OK"; then
    echo "        ✓ DuckDNS actualizado a la IP: $HOST_IP"
    ACTUALIZADO_DUCK=true
else
    echo "        ℹ️ Sin credenciales DuckDNS o sin conexión (se omitió DuckDNS)"
fi

echo "  [4/5] Levantando pila de producción (Nginx + PHP + MariaDB + DNS)..."
docker compose -f docker-compose.prod.yml up -d

TUNNEL_URL=""
if [ "$USAR_TUNEL" = true ]; then
    echo "  [5/5] Abriendo túnel público HTTPS (Cloudflare Quick Tunnel)..."
    docker run -d --name qr_iutecp_demo_tunnel \
        --network qr_iutecp_network \
        cloudflare/cloudflared:latest \
        tunnel --no-tls-verify --url https://qr_iutecp_web:443 >/dev/null

    for _ in $(seq 1 15); do
        TUNNEL_URL=$(docker logs qr_iutecp_demo_tunnel 2>&1 | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | head -n1 || true)
        if [ -n "$TUNNEL_URL" ]; then
            break
        fi
        sleep 1
    done

    if [ -n "$TUNNEL_URL" ]; then
        echo "        ✓ Túnel público listo: $TUNNEL_URL"
    else
        echo "        ⚠️ No se pudo obtener URL de Cloudflare (revisa tu internet o usa: docker logs qr_iutecp_demo_tunnel)"
    fi
else
    echo "  [5/5] Túnel Cloudflare omitido (--local)."
fi

echo ""
echo "=========================================================="
echo "  ✅ MODO DEMOSTRACIÓN ACTIVO"
echo "=========================================================="
if [ -n "$TUNNEL_URL" ]; then
    echo "  🌍 Enlace Web (datos/Wi-Fi):  ${TUNNEL_URL}"
fi
if [ "$ACTUALIZADO_DUCK" = true ]; then
    echo "  🦆 DuckDNS local:             https://${DUCKDNS_DOMAIN}.duckdns.org"
fi
echo "  📱 Red local / Hotspot:       https://${HOST_IP}"
echo "=========================================================="
echo "  • Sin túnel (solo red local): ./bin/mode-demo.sh --local"
echo "  • Volver a desarrollo (DDEV): ./bin/mode-dev.sh"
echo "=========================================================="
echo ""
