#!/bin/bash
cd "$(dirname "$0")" || exit 1
log="offerta-$(date +%Y%m%d-%H%M%S).txt"
tmp=$(mktemp) || exit 1
trap 'rm -f "$tmp"' EXIT
measure() {
  echo "$1"
  curl -q -sS -L --max-redirs 3 --connect-timeout 12 --max-time 25 -o "$3" -w 'IP=%{remote_ip} DNS=%{time_namelookup} TCP=%{time_connect} TLS=%{time_appconnect} FIRST=%{time_starttransfer} TOTAL=%{time_total} HTTP=%{http_code} BYTES=%{size_download}\n' "$2"
}
{
date
route -n get default | grep interface
measure Home https://www.autoradiocanario.com/ /dev/null
base=https://config.autoradiocanario.com
measure Scheda "$base/checkout/oferta/59404687606104?lang=es" "$tmp"
photo=$(grep -oE '<img src="/storage/[^"]+"' "$tmp" | head -1 | cut -d '"' -f2)
if [[ "$photo" == /storage/* ]]; then measure Foto "$base$photo" /dev/null; fi
measure Seconda_scheda "$base/checkout/oferta/59404686786904?lang=es" /dev/null
} 2>&1 | tee "$log"
echo "Salvato in $PWD/$log"
