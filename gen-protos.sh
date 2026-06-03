#!/usr/bin/env bash
# Generate PHP protobuf classes from the Meshtastic proto files.
# Requires: protoc >= 3.19 (ideally matching the firmware's nanopb version).
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
# The Meshtastic proto definitions live in a separate checkout of
# https://github.com/meshtastic/protobufs cloned as a sibling of this repo.
PROTO_ROOT="$HERE/../protobufs"
OUT_DIR="$HERE/gen"

if [[ ! -d "$PROTO_ROOT/meshtastic" ]]; then
    echo "error: protobuf sources not found at $PROTO_ROOT" >&2
    echo "       clone them next to this repo, e.g.:" >&2
    echo "         git clone https://github.com/meshtastic/protobufs \"$HERE/../protobufs\"" >&2
    exit 1
fi

mkdir -p "$OUT_DIR"
rm -rf "$OUT_DIR"/*

# We only need a minimal subset to parse ServiceEnvelope + MeshPacket + Data + PortNum.
protoc \
    --proto_path="$PROTO_ROOT" \
    --php_out="$OUT_DIR" \
    "$PROTO_ROOT/meshtastic/mqtt.proto" \
    "$PROTO_ROOT/meshtastic/mesh.proto" \
    "$PROTO_ROOT/meshtastic/portnums.proto" \
    "$PROTO_ROOT/meshtastic/channel.proto" \
    "$PROTO_ROOT/meshtastic/config.proto" \
    "$PROTO_ROOT/meshtastic/module_config.proto" \
    "$PROTO_ROOT/meshtastic/telemetry.proto" \
    "$PROTO_ROOT/meshtastic/localonly.proto" \
    "$PROTO_ROOT/meshtastic/admin.proto" \
    "$PROTO_ROOT/meshtastic/apponly.proto" \
    "$PROTO_ROOT/meshtastic/storeforward.proto" \
    "$PROTO_ROOT/meshtastic/xmodem.proto" \
    "$PROTO_ROOT/meshtastic/connection_status.proto" \
    "$PROTO_ROOT/meshtastic/paxcount.proto" \
    "$PROTO_ROOT/meshtastic/cannedmessages.proto" \
    "$PROTO_ROOT/meshtastic/atak.proto" \
    "$PROTO_ROOT/meshtastic/remote_hardware.proto" \
    "$PROTO_ROOT/meshtastic/device_ui.proto"

echo "Generated PHP classes in $OUT_DIR"
