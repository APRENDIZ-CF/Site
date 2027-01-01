#!/usr/bin/env bash
# Gera dist/ (conteúdo de public_html na Hostinger) e dist.zip.
# Uso: ./build_hostinger.sh
set -euo pipefail
cd "$(dirname "$0")"

python3 build.py

rm -rf dist dist.zip
mkdir -p dist/api
cp ./*.html robots.txt sitemap.xml .htaccess dist/
cp -r assets dist/
cp api/*.php api/_pagamento.json dist/api/
rm -f dist/api/_config.php   # a configuração real nunca vai no pacote

(cd dist && zip -qr ../dist.zip . -x '.DS_Store')
echo "OK: dist/ e dist.zip prontos ($(du -sh dist | cut -f1))."
