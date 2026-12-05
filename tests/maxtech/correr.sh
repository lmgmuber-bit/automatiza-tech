#!/bin/bash
# Corre las pruebas de MAXTECH. Uso: bash tests/maxtech/correr.sh [filtro]
cd "$(dirname "$0")/../.."
PHP=${PHP:-/c/wamp64/bin/php/php8.5.0/php.exe}
export AT_WP_LOAD=${AT_WP_LOAD:?Falta AT_WP_LOAD (wp-load.php del sitio local de prueba)}
for f in tests/maxtech/*-test.php; do
	case "$f" in *"$1"*)
		o=$("$PHP" "$f" 2>&1)
		printf '%-34s %4s ok | %4s FALLA | %s\n' "$(basename "$f")" "$(echo "$o" | grep -c '^ok')" "$(echo "$o" | grep -c '^FALLA')" "$(echo "$o" | tail -1)";;
	esac
done
