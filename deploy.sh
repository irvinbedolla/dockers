#!/bin/sh
# Deploy de SíConcilio. Uso, desde el servidor:
#   sh /var/www/dockers/deploy.sh          Revisa, pregunta si hay algo delicado y despliega
#   sh /var/www/dockers/deploy.sh --si     Igual, pero sin preguntar (contesta "sí")
#   sh /var/www/dockers/deploy.sh --revisar Sólo muestra qué cambiaría; no toca nada
#   sh /var/www/dockers/deploy.sh --migrate Sólo muestra las migraciones: corridas, pendientes
#                                           y las que traería el próximo deploy; no toca nada
#
# Orden:
#   1. Revisión previa (no cambia nada): commits nuevos, archivos, choques con
#      lo modificado en el servidor, Dockerfile, composer, migraciones nuevas y
#      variables nuevas del .env. Si hay un choque, se detiene aquí.
#   2. Respaldo de la base de datos en respaldos/ (y se verifica que esté completo).
#   3. Código: guarda los cambios locales (stash), avanza con --ff-only y los regresa.
#   4. composer install (sólo si cambió composer.lock) y migraciones (sólo si hay pendientes;
#      mientras corren, el sistema muestra la pantalla de mantenimiento).
#   5. Cachés, permisos y worker de la cola.
#   6. Revisión final: errores en el log y que /login responda.

# Usa bash aunque lo llamen con "sh" (las comparaciones de listas lo necesitan).
if [ -z "$BASH_VERSION" ]; then exec bash "$0" "$@"; fi
set -eo pipefail

CONTENEDOR=siconcilio-app
CONTENEDOR_BD=siconcilio-rds-aurora
DOMINIO=siconcilio.ccl.michoacan.gob.mx
RESPALDOS=respaldos
GUARDAR_RESPALDOS=15          # cuántos respaldos antes_deploy_* se conservan
MB_MINIMOS=1024               # espacio libre mínimo para respaldar y desplegar

SI=0; SOLO_REVISAR=0; SOLO_MIGRACIONES=0
for a in "$@"; do
    case "$a" in
        --si|-y) SI=1 ;;
        --revisar) SOLO_REVISAR=1 ;;
        --migrate|--migraciones) SOLO_MIGRACIONES=1 ;;
        *) echo "Opción desconocida: $a"; exit 2 ;;
    esac
done

cd "$(dirname "$0")"

titulo() { echo ""; echo "== $* =="; }
alto()   { echo ""; echo "!!  $*"; exit 1; }
confirmar() {
    [ "$SI" = 1 ] && return 0
    read -r -p "$1 (s/N) " r </dev/tty
    case "$r" in s|S|si|SI|sí|Sí) return 0 ;; *) echo "Deploy cancelado. No se cambió nada."; exit 1 ;; esac
}

# ------------------------------------------------------------------ 0. Condiciones
[ -e .git/index.lock ] && alto "Hay un .git/index.lock (otro git corriendo o uno que se quedó). Revise y bórrelo antes de desplegar."
for c in "$CONTENEDOR" "$CONTENEDOR_BD"; do
    [ "$(docker inspect -f '{{.State.Running}}' "$c" 2>/dev/null)" = "true" ] || alto "El contenedor $c no está corriendo."
done
LIBRE=$(df -Pm . | awk 'NR==2 {print $4}')
[ "$LIBRE" -lt "$MB_MINIMOS" ] && alto "Sólo quedan ${LIBRE} MB libres en el disco (mínimo ${MB_MINIMOS} MB)."

RAMA=$(git rev-parse --abbrev-ref HEAD)
ARRIBA=$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null) || alto "La rama $RAMA no sigue a ninguna rama remota."

# ------------------------------------------------------------------ --migrate: sólo consulta
if [ "$SOLO_MIGRACIONES" = 1 ]; then
    titulo "Migraciones en la base (php artisan migrate:status)"
    ESTADO=$(docker exec "$CONTENEDOR" php artisan migrate:status 2>&1) || { echo "$ESTADO"; alto "No se pudo leer el estado de las migraciones."; }
    TOTAL=$(grep -cE "Ran|Pending" <<<"$ESTADO" || true)
    CORRIDAS=$(grep -c "Ran" <<<"$ESTADO" || true)
    PENDIENTES=$(grep -c "Pending" <<<"$ESTADO" || true)
    echo "Últimas 10 corridas:"
    grep "Ran" <<<"$ESTADO" | tail -n 10 | sed 's/^ */   /' || true
    echo ""
    echo "Total: $TOTAL · corridas: $CORRIDAS · pendientes: $PENDIENTES"
    if [ "$PENDIENTES" -gt 0 ]; then
        titulo "Pendientes (ya están en el código del servidor, falta correrlas)"
        grep "Pending" <<<"$ESTADO" | sed 's/^ */   /' || true
        echo "   Se corren con: sh deploy.sh"
    fi

    titulo "Las que traería el próximo deploy ($ARRIBA)"
    git fetch --quiet origin || echo "(no se pudo consultar $ARRIBA; se usa lo último descargado)"
    NUEVAS=$(git diff --name-only --diff-filter=AM HEAD "$ARRIBA" -- src/database/migrations)
    if [ -z "$NUEVAS" ]; then
        echo "ninguna"
    else
        for f in $NUEVAS; do echo "   $(basename "$f" .php)"; done
    fi
    exit 0
fi

# ------------------------------------------------------------------ 1. Revisión previa
titulo "Bajando información de $ARRIBA (git fetch)"
git fetch --quiet origin

SIN_CODIGO=0
if [ "$(git rev-parse HEAD)" = "$(git rev-parse "$ARRIBA")" ]; then
    echo "El servidor ya está en la última versión ($(git log -1 --format='%h %s'))."
    # Puede haber migraciones que no se corrieron (p. ej. un deploy hecho a mano).
    ESTADO=$(docker exec "$CONTENEDOR" php artisan migrate:status --pending 2>/dev/null || true)
    if grep -q "Pending" <<<"$ESTADO"; then
        echo "Pero hay migraciones pendientes:"
        grep "Pending" <<<"$ESTADO" | sed 's/^/   /' || true
        [ "$SOLO_REVISAR" = 1 ] && exit 0
        confirmar "¿Respaldar la base y correrlas?"
        SIN_CODIGO=1
    else
        echo "No hay nada que desplegar."
        exit 0
    fi
fi
if [ "$SIN_CODIGO" = 0 ]; then
git merge-base --is-ancestor HEAD "$ARRIBA" || alto "El servidor tiene commits que no están en $ARRIBA. No se puede avanzar sin un merge; revíselo a mano."

titulo "Commits nuevos ($RAMA → $ARRIBA)"
git log --oneline HEAD.."$ARRIBA"

titulo "Archivos"
git diff --stat HEAD "$ARRIBA" | tail -3

titulo "Choques (modificados en el servidor y que también cambian en $ARRIBA)"
CHOQUES=$(comm -12 <(git status --porcelain --untracked-files=no | awk '{print $NF}' | sort -u) \
                   <(git diff --name-only HEAD "$ARRIBA" | sort -u) || true)
# Archivos sin versionar en el servidor que el deploy crearía: git se negaría a sobrescribirlos.
ENCIMA=$(comm -12 <(git ls-files --others --exclude-standard | sort -u) \
                  <(git diff --name-only --diff-filter=A HEAD "$ARRIBA" | sort -u) || true)
if [ -n "$CHOQUES$ENCIMA" ]; then
    [ -n "$CHOQUES" ] && { echo "Modificados en el servidor:"; echo "$CHOQUES" | sed 's/^/   /'; }
    [ -n "$ENCIMA" ]  && { echo "Existen en el servidor sin versionar y el deploy los trae:"; echo "$ENCIMA" | sed 's/^/   /'; }
    alto "Hay choques. Revise esos archivos en el servidor (git diff / git status), resuélvalos y vuelva a correr el deploy. No se cambió nada."
fi
echo "ninguno"

DELICADO=""

titulo "¿Cambia el Dockerfile o docker-compose.yml?"
if git diff --quiet HEAD "$ARRIBA" -- Dockerfile docker-compose.yml; then
    echo "no"
else
    git diff --stat HEAD "$ARRIBA" -- Dockerfile docker-compose.yml
    alto "Cambian archivos de Docker: este script no reconstruye imágenes. Haga ese deploy a mano (docker compose up -d --build). No se cambió nada."
fi

titulo "¿Cambia composer?"
if git diff --quiet HEAD "$ARRIBA" -- src/composer.json src/composer.lock; then echo "no"; else echo "SÍ (se correrá composer install)"; fi

titulo "Migraciones nuevas"
MIGRACIONES=$(git diff --name-only --diff-filter=AM HEAD "$ARRIBA" -- src/database/migrations)
if [ -z "$MIGRACIONES" ]; then
    echo "ninguna"
else
    for f in $MIGRACIONES; do
        echo "----- $(basename "$f")"
        if git show "$ARRIBA:$f" | grep -nE "DB::|->update\(|->delete\(|->insert|drop|->change\(\)|truncate|renameColumn|default\(|nullable"; then
            DELICADO="$DELICADO migraciones"
        else
            echo "   (sin operaciones a revisar)"
        fi
    done
    [ -n "$(git diff --name-only --diff-filter=M HEAD "$ARRIBA" -- src/database/migrations)" ] && {
        echo "   OJO: se modificó una migración que ya existía; si ya se corrió en el servidor, NO se volverá a correr."
        DELICADO="$DELICADO migración-modificada"
    }
fi

titulo ".env.example"
NUEVAS=$(git diff HEAD "$ARRIBA" -- src/.env.example | grep "^+[A-Z]" || true)
if [ -n "$NUEVAS" ]; then
    echo "$NUEVAS"
    echo "   Agregue esas variables al .env del servidor si hacen falta."
    DELICADO="$DELICADO env"
else
    echo "sin variables nuevas"
fi

if [ "$SOLO_REVISAR" = 1 ]; then
    echo ""; echo "==> Sólo revisión (--revisar). No se cambió nada."; exit 0
fi
if [ -n "$DELICADO" ]; then
    echo ""
    confirmar "Hay puntos a revisar arriba ($DELICADO ). ¿Continuar con el deploy?"
fi
fi  # SIN_CODIGO

# ------------------------------------------------------------------ 2. Respaldo
mkdir -p "$RESPALDOS"
RESPALDO="$RESPALDOS/antes_deploy_$(date +%F_%H%M%S).sql.gz"
titulo "Respaldando la base de datos en $RESPALDO"
docker exec "$CONTENEDOR_BD" sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump -u"$MYSQL_USER" --no-tablespaces --single-transaction --routines --triggers "$MYSQL_DATABASE"' \
    | gzip > "$RESPALDO" || { rm -f "$RESPALDO"; alto "Falló el respaldo. No se cambió nada."; }
# mysqldump termina con "-- Dump completed ..." sólo si llegó al final.
ULTIMA=$(zcat "$RESPALDO" | tail -n 1)
grep -q "Dump completed" <<<"$ULTIMA" || alto "El respaldo $RESPALDO está incompleto. No se cambió nada."
echo "Respaldo completo ($(du -h "$RESPALDO" | cut -f1))."
# Se conservan los más recientes.
ls -1t "$RESPALDOS"/antes_deploy_*.sql.gz 2>/dev/null | tail -n +$((GUARDAR_RESPALDOS + 1)) | xargs -r rm -f

# ------------------------------------------------------------------ 3. Código
COMMIT_ANTES=$(git rev-parse HEAD)
HICE_STASH=0
if [ "$SIN_CODIGO" = 0 ]; then

titulo "Guardando cambios locales del servidor (git stash)"
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    git stash push -m "deploy $(date '+%Y-%m-%d %H:%M:%S')" || alto "No se pudieron guardar los cambios locales (git stash). El código quedó como estaba."
    HICE_STASH=1
else
    echo "No hay cambios locales que guardar."
fi

titulo "Avanzando a $ARRIBA (git merge --ff-only)"
if ! git merge --ff-only "$ARRIBA"; then
    [ "$HICE_STASH" = 1 ] && git stash pop
    alto "git merge falló. Se regresaron los cambios locales; el código quedó como estaba."
fi

if [ "$HICE_STASH" = 1 ]; then
    titulo "Regresando cambios locales del servidor (git stash pop)"
    if ! git stash pop; then
        echo "!!  Conflicto al regresar los cambios locales. El deploy se detuvo ANTES de"
        echo "!!  migrar y de reconstruir cachés. Los cambios siguen en 'git stash list'."
        echo "!!  Resuelva los archivos en conflicto ('git status'), luego 'git stash drop'"
        echo "!!  y vuelva a correr este script."
        exit 1
    fi
fi

fi  # SIN_CODIGO

# ------------------------------------------------------------------ 4. Dependencias y migraciones
if ! git diff --quiet "$COMMIT_ANTES" HEAD -- src/composer.lock; then
    titulo "composer.lock cambió: instalando dependencias"
    docker exec "$CONTENEDOR" composer install --no-interaction --optimize-autoloader
fi

titulo "Migraciones"
if ESTADO=$(docker exec "$CONTENEDOR" php artisan migrate:status --pending 2>&1); then
    PENDIENTES=$(echo "$ESTADO" | grep -c "Pending" || true)
else
    echo "(no se pudo leer el estado de las migraciones; se corre migrate de todos modos)"
    PENDIENTES=1
fi
if [ "${PENDIENTES:-0}" -gt 0 ]; then
    echo "$ESTADO" | grep "Pending" | sed 's/^/   /' || true
    # Mientras migra, pantalla de mantenimiento (y se quita pase lo que pase).
    docker exec "$CONTENEDOR" php artisan down --render="errors::503" --refresh=30 --retry=30
    trap 'docker exec "$CONTENEDOR" php artisan up >/dev/null 2>&1 || true' EXIT
    if ! docker exec "$CONTENEDOR" php artisan migrate --force; then
        trap - EXIT   # se queda en mantenimiento: código nuevo con la base a medias da errores
        echo ""
        echo "!!  El sistema SE QUEDÓ EN MANTENIMIENTO. Al resolverlo: sh mantenimiento.sh off"
        echo "!!  Falló una migración. El código ya es el nuevo; la base pudo quedar a medias."
        echo "!!  Respaldo de antes del deploy: $RESPALDO"
        echo "!!  Para regresar el código:  git reset --hard $COMMIT_ANTES"
        echo "!!  Para regresar la base:    zcat $RESPALDO | docker exec -i $CONTENEDOR_BD sh -c 'MYSQL_PWD=\"\$MYSQL_PASSWORD\" mysql -u\"\$MYSQL_USER\" \"\$MYSQL_DATABASE\"'"
        exit 1
    fi
else
    echo "no hay migraciones pendientes"
fi

# ------------------------------------------------------------------ 5. Cachés y cola
titulo "Reconstruyendo cachés de Laravel"
docker exec "$CONTENEDOR" php artisan optimize:clear
docker exec "$CONTENEDOR" php artisan optimize
docker exec "$CONTENEDOR" php artisan permission:cache-reset

# El worker de la cola carga el código una sola vez, al arrancar: hay que
# reiniciarlo para que tome lo nuevo. "up -d" lo crea si todavía no existe.
titulo "Reiniciando el worker de la cola"
docker compose up -d --no-deps queue
docker exec -u www-data siconcilio-queue php artisan queue:restart

if [ "${PENDIENTES:-0}" -gt 0 ]; then
    docker exec "$CONTENEDOR" php artisan up
    trap - EXIT
fi

# ------------------------------------------------------------------ 6. Revisión final
titulo "Errores recientes en el log"
tail -n 30 src/storage/logs/laravel.log 2>/dev/null | grep -E "ERROR|CRITICAL" || echo "sin errores recientes"

titulo "¿Responde el sistema?"
CODIGO=$(curl -s -o /dev/null -w "%{http_code}" -H "Host: $DOMINIO" http://localhost/login || true)
case "$CODIGO" in
    200|302) echo "HTTP $CODIGO: en línea" ;;
    *) echo "!!  HTTP $CODIGO al pedir /login. Revise el sistema en el navegador y el log." ;;
esac

echo ""
echo "==> Deploy terminado: $(git log -1 --format='%h %s')"
echo "    Respaldo de antes del deploy: $RESPALDO"
