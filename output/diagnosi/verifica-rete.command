#!/bin/bash
cd "$(dirname "$0")" || exit 1
log="verifica-$(date +%Y%m%d-%H%M%S).txt"
{
date
for host in autoradiocanario.com www.autoradiocanario.com config.autoradiocanario.com www.autoradioitaliano.it; do
  echo "=== $host ==="
  addresses=$(dscacheutil -q host -a name "$host")
  echo "$addresses" | grep 'address:' 
  for family in 4 6; do
    echo "IPv$family"
    args=()
    if [ "$family" = 6 ]; then
      ip=$(echo "$addresses" | awk '/^ipv6_address:/{print $2; exit}')
      if [ -z "$ip" ]; then echo "Nessun indirizzo IPv6"; continue; fi
      args=(--resolve "$host:443:[$ip]")
    fi
    curl -q "-$family" "${args[@]}" -sS --connect-timeout 5 --max-time 9 -o /dev/null -w 'IP=%{remote_ip} DNS=%{time_namelookup} TCP=%{time_connect} TLS=%{time_appconnect} HTTP=%{http_code}\n' "https://$host/"
    echo "Esito curl $?"
  done
done
} 2>&1 | tee "$log"
echo "Risultati salvati in $PWD/$log"
