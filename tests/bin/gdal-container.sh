#!/usr/bin/env bash
# Starts (or stops) a long-lived GDAL container for the interoperability tests.
#
#   tests/bin/gdal-container.sh start   # prints: export GDAL_DOCKER_CONTAINER=php-shapefile-gdal
#   tests/bin/gdal-container.sh stop
#
# The image is pinned by digest: GDAL 3.13.3 "Iowa City" (ghcr.io/osgeo/gdal:ubuntu-small-3.13.3).
set -euo pipefail

IMAGE="${GDAL_IMAGE:-ghcr.io/osgeo/gdal@sha256:64250faf833c06d4b21afce4c27190039ba7ab58d70f0eebc87cf77d929c0b40}"
NAME="${GDAL_DOCKER_CONTAINER:-php-shapefile-gdal}"
REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

case "${1:-}" in
    start)
        docker rm -f "$NAME" >/dev/null 2>&1 || true
        docker run -d --name "$NAME" -v "$REPO:$REPO" -w "$REPO" "$IMAGE" sleep infinity >/dev/null
        docker exec "$NAME" gdalinfo --version >&2
        echo "export GDAL_DOCKER_CONTAINER=$NAME"
        ;;
    stop)
        docker rm -f "$NAME" >/dev/null
        ;;
    *)
        echo "usage: $0 start|stop" >&2
        exit 2
        ;;
esac
