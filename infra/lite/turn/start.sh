#!/bin/sh
# The relay for calls in Messages (config/calls.php): writes coturn's settings
# from the environment, then runs it. The `turn` service of
# docker-compose.prod.yml, on only with COMPOSE_PROFILES=turn (README, §12).
#
# It carries sound and picture for signed-in people only: each call gets a
# login made from CALLS_TURN_SECRET that lapses by itself. It relays to the
# internet and to its own other callers — never into this box, its containers
# or AWS' metadata address.
set -eu

if [ "${#CALLS_TURN_SECRET}" -lt 32 ]; then
  echo "turn: CALLS_TURN_SECRET must be at least 32 characters — not starting." >&2
  exit 1
fi
case "${TURN_PUBLIC_IP:-}" in
  *[!0-9.]* | '') echo "turn: TURN_PUBLIC_IP must be the box's public IPv4 address — not starting." >&2; exit 1 ;;
esac

# The box's own address on its network (EC2 hands out the public one by NAT).
PRIVATE_IP="${TURN_PRIVATE_IP:-$(ip -4 route get 1.1.1.1 | sed -n 's/.* src \([0-9.]*\).*/\1/p')}"
[ -n "$PRIVATE_IP" ] || { echo "turn: no private address found — not starting." >&2; exit 1; }

umask 077
cat > /tmp/turnserver.conf <<CONF
listening-port=3478
listening-ip=$PRIVATE_IP
relay-ip=$PRIVATE_IP
external-ip=$TURN_PUBLIC_IP/$PRIVATE_IP
min-port=49160
max-port=49400

realm=superlms.in
use-auth-secret
static-auth-secret=$CALLS_TURN_SECRET
fingerprint
stale-nonce=600

# UDP relays only, plain TURN over UDP or TCP (the call itself is encrypted
# end to end by the browsers).
no-tcp-relay
no-tls
no-software-attribute
no-multicast-peers

# A browser takes a place here per address and per network card in every call,
# also one that ends up going direct: room for about 25 calls at once. One leg
# carries at most 4 Mbit/s (max-bps is bytes a second).
user-quota=12
total-quota=200
max-bps=500000

# The other caller's relay is this box itself; everything else that is not
# the public internet is closed. IPv4 alone: the relay has no IPv6 address, and
# a deny range over all of IPv6 also catches every IPv4 peer (tried).
allowed-peer-ip=$PRIVATE_IP
denied-peer-ip=0.0.0.0-0.255.255.255
denied-peer-ip=10.0.0.0-10.255.255.255
denied-peer-ip=100.64.0.0-100.127.255.255
denied-peer-ip=127.0.0.0-127.255.255.255
denied-peer-ip=169.254.0.0-169.254.255.255
denied-peer-ip=172.16.0.0-172.31.255.255
denied-peer-ip=192.0.0.0-192.0.0.255
denied-peer-ip=192.0.2.0-192.0.2.255
denied-peer-ip=192.88.99.0-192.88.99.255
denied-peer-ip=192.168.0.0-192.168.255.255
denied-peer-ip=198.18.0.0-198.19.255.255
denied-peer-ip=198.51.100.0-198.51.100.255
denied-peer-ip=203.0.113.0-203.0.113.255
denied-peer-ip=240.0.0.0-255.255.255.255

log-file=stdout
simple-log
CONF

exec turnserver -c /tmp/turnserver.conf
