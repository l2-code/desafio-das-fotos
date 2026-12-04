#!/bin/sh
# Roda o app em http://localhost:8032/fotos-encontro-2026/ com PHP 8.2 (a versao da HostGator).
# O banco fica dentro do conteiner e some ao parar. Opcional:
#   dev/config.php   senha do painel (copie de dev/config.exemplo.php)
#   FONTES_DIR=...   pasta com as fontes .otf, que nao estao no repositorio
#   ALBUM_EXEMPLO=1  le o album de exemplo (testes/album_exemplo.php) em vez do Google Fotos
set -e
APP=$(cd "$(dirname "$0")/.." && pwd)
set --
if [ -f "$APP/dev/config.php" ]; then
  set -- "$@" -v "$APP/dev/config.php:/var/dados/config.php:ro"
fi
if [ -n "$FONTES_DIR" ]; then
  set -- "$@" -v "$FONTES_DIR:/srv/fontes:ro" -e FONTES_DIR=/srv/fontes
fi
if [ -n "$ALBUM_EXEMPLO" ]; then
  set -- "$@" -e ENCONTRO_ALBUM_ARQUIVO=/srv/public_html/fotos-encontro-2026/testes/album_exemplo.php
fi
exec docker run --rm --init --name desafio-fotos-php -p 127.0.0.1:8032:8032 \
  -v "$APP:/srv/public_html/fotos-encontro-2026:ro" "$@" \
  -e ENCONTRO_DADOS=/var/dados -e PHP_CLI_SERVER_WORKERS=8 \
  php:8.2-cli php -S 0.0.0.0:8032 -t /srv/public_html /srv/public_html/fotos-encontro-2026/dev/router.php
