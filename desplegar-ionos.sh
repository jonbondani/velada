#!/bin/bash
# Sube la plataforma a un alojamiento de IONOS por SSH.
# Instalacion nueva o actualizacion: si ya existe config/config.php en el servidor,
# conserva la configuracion, los documentos, las fotos y el .htaccess.
#
# Uso, desde la carpeta del proyecto:   bash desplegar-ionos.sh
# La contraseña de SSH se pide una sola vez y no se guarda en ningun sitio.
set -e
cd "$(dirname "$0")"

pregunta() { local p="$1" d="$2" r; read -r -p "$p${d:+ [$d]}: " r; echo "${r:-$d}"; }
echo "== Subida de la plataforma a IONOS =="
echo "Los datos de conexión están en IONOS > Hosting > SFTP & SSH."
HOST=$(pregunta "Servidor (ej. access123456789.webspace-data.io)" "${IONOS_HOST:-}")
USUARIO=$(pregunta "Usuario SSH (ej. u12345678)" "${IONOS_USER:-}")
CARPETA=$(pregunta "Carpeta de destino dentro del espacio web" "${IONOS_DIR:-eventos}")
PUERTO=$(pregunta "Puerto" "${IONOS_PORT:-22}")
[ -n "$HOST" ] && [ -n "$USUARIO" ] && [ -n "$CARPETA" ] || { echo "Faltan datos."; exit 1; }
case "$CARPETA" in /*|*..*|*' '*) echo "La carpeta debe ser un nombre simple, como eventos."; exit 1;; esac

# Una sola conexion compartida: la contraseña se escribe una vez
CTL="/tmp/velada-ssh-$$"
COMUNES=(-o ControlMaster=auto -o ControlPath="$CTL" -o ControlPersist=300 -o StrictHostKeyChecking=accept-new)
SSH_OPTS=(-p "$PUERTO" "${COMUNES[@]}")
SCP_OPTS=(-P "$PUERTO" "${COMUNES[@]}")
remoto() { ssh "${SSH_OPTS[@]}" "$USUARIO@$HOST" "$@"; }
limpiar() { ssh "${SSH_OPTS[@]}" -O exit "$USUARIO@$HOST" 2>/dev/null || true; rm -f "$PAQUETE"; }
PAQUETE="${TMPDIR:-/tmp}/velada-$$.zip"
trap limpiar EXIT

echo; echo "1/4 Preparando el paquete…"
for f in index.php .htaccess app/core.php app/mcp.php; do [ -f "$f" ] || { echo "No encuentro $f. Ejecuta el script desde la carpeta del proyecto."; exit 1; }; done
rm -f "$PAQUETE"
zip -qr "$PAQUETE" index.php .htaccess LEEME.md app assets config/.htaccess storage/.htaccess uploads/.htaccess -x '*.DS_Store'
echo "   $(du -h "$PAQUETE" | cut -f1) listos para subir"

echo; echo "2/4 Conectando con $USUARIO@$HOST (te pedirá la contraseña)…"
remoto true
# Se prueba cada PHP: en contratos antiguos php8.X es la version CGI y no sirve para la linea de comandos
PHP=$(remoto 'for p in php8.4-cli php8.4 php8.3-cli php8.3 php8.5-cli php8.5 php8.2-cli php8.2; do [ -x /usr/bin/$p ] && [ "$(/usr/bin/$p -r "echo 7*6;" 2>/dev/null)" = "42" ] && { echo /usr/bin/$p; break; }; done; true')
[ -n "$PHP" ] || { echo "No encuentro PHP 8 en el servidor. Revisa que el plan tenga SSH y PHP 8."; exit 1; }
echo "   PHP del servidor: $(remoto "$PHP -r 'echo PHP_VERSION;'")"
FALTAN=$(remoto "$PHP -r 'foreach ([\"pdo_mysql\",\"mbstring\",\"fileinfo\",\"zip\"] as \$e) if (!extension_loaded(\$e)) echo \$e, \" \";'")
[ -z "$FALTAN" ] || echo "   Aviso: faltan extensiones de PHP en la línea de comandos: $FALTAN (la web puede tenerlas igualmente)"

echo; echo "3/4 Subiendo…"
scp -q "${SCP_OPTS[@]}" "$PAQUETE" "$USUARIO@$HOST:velada-subida.zip"

echo; echo "4/4 Instalando en ~/$CARPETA…"
remoto "PHP='$PHP' DEST=\"\$HOME/$CARPETA\" bash -s" <<'REMOTO'
set -e
TMP="$HOME/.velada-tmp"; rm -rf "$TMP"; mkdir -p "$TMP"
if command -v unzip >/dev/null 2>&1; then unzip -q "$HOME/velada-subida.zip" -d "$TMP"
else "$PHP" -r '$z=new ZipArchive; if($z->open($argv[1])!==true) exit(1); $z->extractTo($argv[2]); $z->close();' "$HOME/velada-subida.zip" "$TMP"; fi
if [ -f "$DEST/config/config.php" ]; then
  COPIA="$HOME/velada-copia-$(date +%Y%m%d-%H%M%S).tgz"
  tar czf "$COPIA" -C "$DEST" config storage uploads .htaccess
  echo "   Actualización. Copia de seguridad de configuración, documentos y fotos: $COPIA"
  rm -f "$TMP/.htaccess"
  cp -R "$TMP/." "$DEST/"
elif [ -f "$DEST/app/mcp.php" ] && [ -f "$DEST/index.php" ]; then
  cp -R "$TMP/." "$DEST/"
  echo "   Ficheros de la plataforma actualizados (aún sin instalar)."
else
  if [ -e "$DEST" ] && [ -n "$(ls -A "$DEST" 2>/dev/null)" ]; then
    echo "   La carpeta $DEST ya existe y no está vacía, y no contiene una instalación de la plataforma."
    echo "   Por seguridad no se toca. Elige otra carpeta o vacíala antes."
    rm -rf "$TMP" "$HOME/velada-subida.zip"; exit 3
  fi
  mkdir -p "$DEST"; cp -R "$TMP/." "$DEST/"
  echo "   Instalación nueva."
fi
chmod 755 "$DEST" "$DEST/config" "$DEST/storage" "$DEST/uploads"
find "$DEST" -type f -name '*.php' -exec chmod 644 {} \;
find "$DEST/app" "$DEST/assets" -type f -exec chmod 644 {} \;
for d in app/admin app/site app/cli app assets; do [ -d "$DEST/$d" ] && chmod 755 "$DEST/$d"; done
ERR=0; for f in $(find "$DEST/app" -name '*.php') "$DEST/index.php"; do "$PHP" -l "$f" >/dev/null 2>&1 || { echo "   Error de sintaxis en $f"; ERR=1; }; done
rm -rf "$TMP" "$HOME/velada-subida.zip"
[ $ERR = 0 ] && echo "   Código comprobado con el PHP del servidor: sin errores." || exit 4
REMOTO

echo
echo "== Listo =="
echo "Siguientes pasos:"
echo " 1. En IONOS, apunta tu dominio o subdominio a la carpeta /$CARPETA (si no lo has hecho ya)."
echo " 2. Activa el certificado SSL de ese dominio."
echo " 3. Abre el dominio en el navegador. Si es una instalación nueva, aparecerá el instalador."
