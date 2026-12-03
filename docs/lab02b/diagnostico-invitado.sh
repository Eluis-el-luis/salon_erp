#!/bin/bash
# LAB-02B. Revisar antes de ejecutar localmente. Solo lectura; sin SQL/red/sudo.
# Invocación: bash --noprofile --norc -p diagnostico-invitado.sh
# No genera archivos: los resultados se muestran únicamente en consola.
set -u
set -o pipefail
export LC_ALL=C
# Solo el proceso de diagnóstico; no cambia perfiles ni PATH persistente.
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
declare -A totals=([APROBADO]=0 [PENDIENTE]=0 [BLOQUEADO]=0 [FALLO]=0)
emit() {
    local state=$1 check=$2 detail=$3
    totals[$state]=$((totals[$state] + 1))
    printf '%s | %s | %s\n' "$state" "$check" "$detail"
}
have() { command -v "$1" >/dev/null 2>&1; }
if (($# != 0)); then
    printf '%s\n' 'FALLO | argumentos | Este diagnóstico no acepta rutas, credenciales u opciones.'
    exit 64
fi
printf '%s\n' 'LAB-02B/v1 | Diagnóstico local de lectura. No certifica SQL ni sustituye el preflight Windows.'
if [[ $(uname -s 2>/dev/null) != Linux ]]; then
    emit FALLO plataforma 'Solo se ejecuta en Linux; no realizar comprobaciones del anfitrión.'
    exit 1
fi
for utility in awk stat readlink timeout; do
    if ! have "$utility"; then
        emit PENDIENTE herramientas "Falta $utility; no se instala ni se ejecutan bloques incompletos."
        exit 3
    fi
done

# Datos de cuentas locales: nunca NSS remoto, shadow o miembros ajenos.
admin_uid=$(awk -F: '$1=="lab-salon"{print $3}' /etc/passwd 2>/dev/null)
runner_uid=$(awk -F: '$1=="labrunner"{print $3}' /etc/passwd 2>/dev/null)
runner_gid=$(awk -F: '$1=="labrunner"{print $4}' /etc/passwd 2>/dev/null)
current_uid=$(id -u)
for account in lab-salon labrunner; do
    row=$(awk -F: -v who="$account" '$1==who{printf "usuario=%s uid=%s gid=%s",$1,$3,$4}' /etc/passwd 2>/dev/null)
    if [[ -n $row ]]; then emit APROBADO "cuenta.$account" "$row (registro local; no acredita privilegios)";
    else emit BLOQUEADO "cuenta.$account" 'Cuenta local no localizada; no se crea ni consulta un directorio remoto.'; fi
done
if [[ $runner_uid == 0 || $runner_gid == 0 ]]; then
    emit BLOQUEADO runner.identidad 'El runner tiene UID/GID cero.'
fi
if [[ -n $runner_uid && $current_uid == "$runner_uid" ]]; then
    emit APROBADO contexto 'Sesión efectiva labrunner; se pueden consultar sus permisos de acceso.'
elif [[ $current_uid == 0 ]]; then
    emit PENDIENTE contexto 'Sesión root: permite inspección administrativa de lectura, no acredita permisos del runner.'
elif [[ -n $admin_uid && $current_uid == "$admin_uid" ]]; then
    emit PENDIENTE contexto 'Sesión lab-salon; permisos efectivos del runner requieren otra ejecución como labrunner.'
else
    emit BLOQUEADO contexto 'Sesión distinta de las cuentas del laboratorio; no se muestran sus datos.'
    exit 2
fi
for account in lab-salon labrunner; do
    primary=$(awk -F: -v who="$account" '$1==who{print $4}' /etc/passwd 2>/dev/null)
    memberships=$(awk -F: -v who="$account" -v primary="$primary" '
        $3==primary {printf "%s(gid=%s) ",$1,$3;next}
        {n=split($4,m,",");for(i=1;i<=n;i++)if(m[i]==who){printf "%s(gid=%s) ",$1,$3;break}}
    ' /etc/group 2>/dev/null)
    emit PENDIENTE "grupos.$account" "${memberships:-no determinados}; solo membresías de esta cuenta, validar privilegios/ACL."
    if [[ $account == labrunner && $memberships =~ (sudo|adm|docker|disk|lxd|incus-admin|vboxsf|root)\( ]]; then
        emit BLOQUEADO runner.grupos 'Membresía local de acceso amplio; revisar sin modificar.'
    fi
done
if [[ -n $runner_uid && $current_uid == "$runner_uid" ]]; then
    cap=$(awk '/^CapEff:/{print $2}' "/proc/$$/status" 2>/dev/null)
    if [[ $cap =~ ^0+$ ]]; then emit APROBADO runner.capabilities 'CapEff de esta sesión es cero.';
    elif [[ -n $cap ]]; then emit BLOQUEADO runner.capabilities 'Hay capacidades efectivas en la sesión del runner.';
    else emit PENDIENTE runner.capabilities 'No se pudo consultar CapEff.'; fi
fi
emit PENDIENTE runner.autorizaciones 'Grupos/capabilities no descartan sudo, ACL o elevación por otras vías. No se leen archivos de autenticación ni se solicita contraseña.'

# Solo ejecutar herramientas identificadas en prefijos del sistema o /opt,
# propiedad de root/administrador local y sin escritura de grupo/otros.
# La procedencia criptográfica se coteja manualmente con el acta de adquisición.
trusted_binary() {
    local real owner mode parent
    real=$(readlink -f -- "$1" 2>/dev/null) || return 1
    case "$real" in /usr/*|/bin/*|/sbin/*|/opt/*) ;; *) return 1;; esac
    [[ -f $real ]] || return 1
    [[ ${2:-executable} == data || -x $real ]] || return 1
    owner=$(stat -c '%u' -- "$real" 2>/dev/null) || return 1
    mode=$(stat -c '%a' -- "$real" 2>/dev/null) || return 1
    [[ $owner == 0 || ( -n $admin_uid && $owner == "$admin_uid" ) ]] || return 1
    [[ $mode =~ ^[0-7]{3,4}$ ]] || return 1
    (( (8#$mode & 8#6022) == 0 )) || return 1
    parent=${real%/*}
    while [[ -n $parent ]]; do
        owner=$(stat -c '%u' -- "$parent" 2>/dev/null) || return 1
        mode=$(stat -c '%a' -- "$parent" 2>/dev/null) || return 1
        [[ $owner == 0 || ( -n $admin_uid && $owner == "$admin_uid" ) ]] || return 1
        [[ $mode =~ ^[0-7]{3,4}$ ]] || return 1
        (( (8#$mode & 8#022) == 0 )) || return 1
        [[ $parent != / ]] || break
        parent=${parent%/*}; [[ -n $parent ]] || parent=/
    done
}

os=$(awk -F= '$1=="ID"||$1=="VERSION_ID"{gsub(/"/,"",$2);printf "%s=%s ",$1,$2}' /etc/os-release 2>/dev/null)
if [[ $os == *'ID=debian '* && $os == *'VERSION_ID=13 '* ]]; then emit APROBADO distribucion "$os";
else emit BLOQUEADO distribucion "${os:-no determinada}; se requiere Debian 13."; fi
arch=$(uname -m 2>/dev/null)
if [[ $arch == x86_64 ]]; then emit APROBADO arquitectura 'x86_64 (cotejar paquete amd64).';
else emit BLOQUEADO arquitectura "Arquitectura no admitida por este perfil: $arch"; fi
if have df; then
    for target in / /opt /srv; do
        space=$(df -B1 --output=avail,pcent -- "$target" 2>/dev/null | awk 'NR==2{print $1" "$2}')
        if [[ $space =~ ^([0-9]+)\ ([0-9]+)%$ ]]; then
            free=${BASH_REMATCH[1]}; used=${BASH_REMATCH[2]}
            if ((free < 5368709120 || used >= 90)); then emit BLOQUEADO "espacio.$target" "$space (bytes libres / uso); margen bajo para laboratorio.";
            else emit PENDIENTE "espacio.$target" "$space (bytes libres / uso); dimensionar paquetes/build/fixtures antes de aprobar capacidad."; fi
        else emit FALLO "espacio.$target" 'No fue posible consultar el espacio.'; fi
    done
else emit PENDIENTE espacio 'df no disponible.'; fi
if have lsblk; then
    disks=$(lsblk -dn -o TYPE,SIZE 2>/dev/null)
    if [[ -n $disks ]]; then printf '%s\n' 'EVIDENCIA | discos | Solo tipo/tamaño; sin seriales, UUID o nombres de usuarios.' "$disks";
    else emit PENDIENTE discos 'Sin metadatos de discos.'; fi
else emit PENDIENTE discos 'lsblk no disponible.'; fi

php_bin=$(command -v php 2>/dev/null || :)
if [[ -z $php_bin && -x /usr/local/bin/php ]]; then php_bin=/usr/local/bin/php; fi
if [[ -n $php_bin ]] && trusted_binary "$php_bin"; then
    php_version=$(timeout 8 "$php_bin" -n --version 2>/dev/null | awk 'NR==1{print $2}')
    if [[ $php_version =~ ^8\.4\. ]]; then emit APROBADO php.version "$php_version";
    elif [[ -n $php_version ]]; then emit BLOQUEADO php.version "Versión $php_version; objetivo 8.4.";
    else emit FALLO php.version 'Sin respuesta de versión.'; fi
    # Sin aplicación ni scripts prepend/append; desactivar preload CLI explícitamente.
    modules=$(timeout 8 "$php_bin" -d opcache.enable_cli=0 -d opcache.preload= -d auto_prepend_file= -d auto_append_file= -m 2>/dev/null)
    modules_rc=$?
    if ((modules_rc == 0)); then
        missing=''
        for ext in PDO pdo_mysql bcmath mbstring ctype filter hash openssl session tokenizer json fileinfo dom gd iconv libxml SimpleXML xml xmlreader xmlwriter zip zlib pcre Phar; do
            if ! awk -v needle="$ext" 'tolower($0)==tolower(needle){found=1}END{exit !found}' <<< "$modules"; then missing+="$ext "; fi
        done
        if [[ -z $missing ]]; then emit APROBADO php.modulos 'Módulos requeridos encontrados, sin resolver PDO.';
        else emit BLOQUEADO php.modulos "Faltan: $missing"; fi
    else emit FALLO php.modulos 'No se pudo obtener la lista; no se imprime stderr ni phpinfo.'; fi
else emit PENDIENTE php 'PHP ausente o binario no autorizado por metadatos; no se ejecuta.'; fi

composer_bin=$(command -v composer 2>/dev/null || :)
if [[ -z $composer_bin && -x /usr/local/bin/composer ]]; then composer_bin=/usr/local/bin/composer; fi
if [[ -n $composer_bin && -n $php_bin ]] && trusted_binary "$composer_bin" && trusted_binary "$php_bin"; then
    # Aislar la consulta de proyecto, plugins, auth y caches. No crear un HOME nuevo.
    composer_out=$(cd / && COMPOSER_HOME=/dev/null COMPOSER_CACHE_DIR=/dev/null COMPOSER_AUTH='{}' COMPOSER_DISABLE_NETWORK=1 timeout 8 "$php_bin" -d opcache.enable_cli=0 -d opcache.preload= -d auto_prepend_file= -d auto_append_file= "$composer_bin" --no-plugins --no-scripts --version 2>/dev/null)
    composer_rc=$?
    if ((composer_rc == 0)) && [[ $composer_out =~ Composer\ version\ (2\.[0-9]+\.[0-9]+) ]]; then emit APROBADO composer.version "${BASH_REMATCH[1]}";
    else emit PENDIENTE composer.version 'No se acreditó Composer 2 con esta consulta aislada; no se imprime su configuración.'; fi
else emit PENDIENTE composer 'No localizado/identificado como instalación verificable de este perfil.'; fi

declare -A seen_nodes=()
node_count=0
inspect_node() {
    local candidate=$1 real version prefix cli npm_out npm_rc
    real=$(readlink -f -- "$candidate" 2>/dev/null) || return
    [[ -n $real && -z ${seen_nodes[$real]+present} ]] || return
    seen_nodes[$real]=1
    if ! trusted_binary "$real"; then emit PENDIENTE node.binario 'Candidato sin metadatos de confianza; no ejecutado.'; return; fi
    node_count=$((node_count + 1))
    version=$(env -u NODE_OPTIONS -u NODE_PATH timeout 8 "$real" --version 2>/dev/null)
    if [[ $version =~ ^v24\.[0-9]+\.[0-9]+$ ]]; then emit APROBADO node.version "$version; binario=$real";
    elif [[ $version =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then emit BLOQUEADO node.version "$version; candidato distinto de 24: $real";
    else emit FALLO node.version 'Candidato identificado no respondió con versión válida.'; return; fi
    prefix=${real%/bin/node}
    if [[ $prefix == "$real" ]]; then emit PENDIENTE npm 'No se pudo derivar prefijo de esta instalación.'; return; fi
    cli="$prefix/lib/node_modules/npm/bin/npm-cli.js"
    if [[ ! -f $cli && $real == /usr/bin/node ]]; then cli=/usr/share/nodejs/npm/bin/npm-cli.js; fi
    # npm-cli.js normalmente no es ejecutable: validar dueño/modo como datos de código.
    if [[ -f $cli ]]; then
        if ! trusted_binary "$cli" data; then
            emit PENDIENTE npm 'CLI sin metadatos de confianza; no ejecutado.'; return
        fi
        cli=$(readlink -f -- "$cli")
        npm_out=$(cd / && env -u NODE_OPTIONS -u NODE_PATH NPM_CONFIG_USERCONFIG=/dev/null NPM_CONFIG_GLOBALCONFIG=/dev/null NPM_CONFIG_CACHE=/dev/null NPM_CONFIG_UPDATE_NOTIFIER=false NPM_CONFIG_AUDIT=false timeout 8 "$real" "$cli" --version 2>/dev/null)
        npm_rc=$?
        if ((npm_rc == 0)) && [[ $npm_out =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then emit APROBADO npm.version "$npm_out; consulta con Node absoluto, sin depender de su shebang/PATH.";
        else emit PENDIENTE npm.version 'Consulta aislada no concluyente; no reinstalar ni modificar PATH.'; fi
    else emit PENDIENTE npm 'CLI no encontrado junto a este Node; no demuestra ausencia en otras rutas.'; fi
}
for candidate in /usr/bin/node /usr/local/bin/node; do [[ ! -e $candidate ]] || inspect_node "$candidate"; done
shopt -s nullglob
for prefix in /opt/node-*; do
    [[ -d $prefix && -e $prefix/bin/node ]] || continue
    inspect_node "$prefix/bin/node"
done
shopt -u nullglob
if ((node_count == 0)); then emit PENDIENTE node 'No localizado/ejecutado en prefijos revisados; no equivale a ausencia absoluta.'; fi
emit PENDIENTE node.acceso 'El diagnóstico usa PATH propio de proceso; no certifica PATH interactivo original, firmas o ACL de toda la instalación.'

for tool in mysqld mysql; do
    bin=$(command -v "$tool" 2>/dev/null || :)
    if [[ -n $bin ]] && trusted_binary "$bin"; then
        if [[ $tool == mysql ]]; then out=$(timeout 8 "$bin" --no-defaults --no-login-paths --version 2>/dev/null);
        else out=$(timeout 8 "$bin" --no-defaults --version 2>/dev/null); fi
        tool_rc=$?
        if ((tool_rc != 0)); then emit PENDIENTE "$tool.version" 'Consulta sin defaults falló; no se intenta otra conexión.';
        elif [[ $out == *MariaDB* ]]; then emit BLOQUEADO "$tool.version" 'Se identificó MariaDB; objetivo Oracle MySQL 8.4.';
        elif [[ $out =~ (8\.4\.[0-9]+) ]]; then emit APROBADO "$tool.version" "${BASH_REMATCH[1]}; solo versión del binario, sin conexión.";
        else emit BLOQUEADO "$tool.version" 'No se acreditó familia MySQL 8.4; salida omitida.'; fi
    else emit PENDIENTE "$tool.version" 'Binario ausente/no identificado; no se instala ni se conecta.'; fi
done
if have dpkg-query; then
    for package in php8.4-cli composer nodejs npm mysql-community-server mysql-community-client mysql-server mariadb-server nftables; do
        installed=$(dpkg-query -W -f='${db:Status-Status} ${Version}' "$package" 2>/dev/null)
        package_rc=$?
        if [[ $installed == installed\ * ]]; then
            if [[ $package == mariadb-server ]]; then emit BLOQUEADO "paquete.$package" 'MariaDB instalado; no es el motor objetivo.';
            else emit APROBADO "paquete.$package" "$installed (presencia, no aceptación funcional)"; fi
        elif ((package_rc > 1)); then emit FALLO "paquete.$package" 'Consulta del registro de paquetes fallida.';
        elif [[ $package == nodejs || $package == npm || $package == mariadb-server || $package == mysql-server ]]; then
            emit APROBADO "paquete.$package" 'No instalado como paquete opcional/metapaquete; no exige instalarlo. Node/npm pueden estar en tar.'
        else emit PENDIENTE "paquete.$package" 'Paquete requerido no acreditado; no se instala automáticamente.'; fi
    done
else emit PENDIENTE paquetes 'dpkg-query no disponible.'; fi
if have systemctl; then
    for unit in mysql.service mariadb.service ssh.service nftables.service; do
        state=$(env -u SYSTEMD_HOST DBUS_SYSTEM_BUS_ADDRESS=unix:path=/run/dbus/system_bus_socket timeout 5 systemctl --no-pager show "$unit" -p LoadState -p ActiveState -p SubState -p UnitFileState 2>/dev/null)
        rc=$?
        if ((rc != 0)); then emit PENDIENTE "servicio.$unit" 'No fue posible consultar el estado.';
        else
            safe=$(awk -F= '$1=="LoadState"||$1=="ActiveState"||$1=="SubState"||$1=="UnitFileState"{printf "%s=%s ",$1,$2}' <<< "$state")
            emit PENDIENTE "servicio.$unit" "$safe (estado informativo; no se inicia ni modifica)"
        fi
    done
else emit PENDIENTE servicios 'systemctl no disponible.'; fi

if have ip; then
    links=$(ip -o link show 2>/dev/null); rc=$?
    if ((rc != 0)) || [[ -z $links ]]; then emit FALLO red.interfaces 'Consulta fallida.';
    else
        non_loop=$(awk -F': ' '$2!="lo"{n++}END{print n+0}' <<< "$links")
        if ((non_loop == 0)); then emit APROBADO red.interfaces 'Solo loopback listado.';
        else emit BLOQUEADO red.interfaces "$non_loop enlaces distintos de loopback; no se habilita/deshabilita ninguno."; fi
    fi
    for family in -4 -6; do
        routes=$(ip "$family" route show table all 2>/dev/null); rc=$?
        if ((rc != 0)); then emit FALLO "red.rutas$family" 'No se pudo consultar rutas.';
        elif [[ -z $routes ]]; then emit APROBADO "red.rutas$family" 'Sin rutas listadas; contrastar interfaces y reglas.';
        elif awk 'NF && $0 !~ /(^|[[:space:]])dev lo([[:space:]]|$)/{bad=1}END{exit !bad}' <<< "$routes"; then
            emit BLOQUEADO "red.rutas$family" 'Hay rutas no explicadas exclusivamente por loopback.'
        else emit APROBADO "red.rutas$family" 'Solo rutas con dev lo; no acredita aislamiento por sí solo.'; fi
        rules=$(ip "$family" rule show 2>/dev/null); rc=$?
        if ((rc == 0)); then emit PENDIENTE "red.reglas$family" 'Reglas locales consultables; revisión de policy routing necesaria.';
        else emit FALLO "red.reglas$family" 'No se pudo consultar policy routing.'; fi
    done
else emit PENDIENTE red 'ip no disponible; no se certifica aislamiento.'; fi
if have findmnt; then
    mounts=$(findmnt -rn -o FSTYPE 2>/dev/null); rc=$?
    if ((rc != 0)) || [[ -z $mounts ]]; then emit FALLO montajes 'No se pudo consultar tipos de montajes.';
    elif awk '/^(vboxsf|cifs|smb3|nfs|nfs4|9p|virtiofs|drvfs|fuse.*)$/{bad=1}END{exit !bad}' <<< "$mounts"; then emit BLOQUEADO montajes 'Montaje compartido/red/FUSE presente; no se leen rutas o contenidos.';
    else emit APROBADO montajes 'No se detectaron tipos compartidos conocidos; no descarta registro VBox o bind mounts.'; fi
else emit PENDIENTE montajes 'findmnt no disponible.'; fi
if have ss; then
    sockets=$(ss -H -lntu 2>/dev/null); rc=$?
    if ((rc != 0)); then emit FALLO puertos 'No se pudieron consultar listeners.';
    elif [[ -z $sockets ]]; then emit APROBADO puertos 'Sin listeners TCP/UDP listados.';
    elif awk '{a=$5;if(a !~ /^127\./ && a !~ /^\[::1\]:/ && a !~ /^::1:/){bad=1}}END{exit !bad}' <<< "$sockets"; then
        emit BLOQUEADO puertos 'Listeners fuera de loopback o formato no reconocido; sin procesos/usuarios en la salida.'
    else emit APROBADO puertos 'Listeners TCP/UDP solo loopback según formato reconocido.'; fi
    if ((rc == 0)) && [[ -n $sockets ]]; then
        # Solo familia y endpoint local numérico; no procesos, usuarios o peers.
        awk '{printf "EVIDENCIA | listener | %s %s\n",$1,$5}' <<< "$sockets"
    fi
else emit PENDIENTE puertos 'ss no disponible.'; fi
if have nft; then
    ruleset=$(timeout 8 nft -j list ruleset 2>/dev/null); rc=$?
    if ((rc != 0)); then emit PENDIENTE firewall 'Ruleset no legible en esta sesión; no hay elevación automática.';
    elif [[ -z $ruleset ]]; then emit FALLO firewall 'Consulta vacía inesperada.';
    elif have python3; then
        firewall_summary=$(python3 -I -c '
import json,sys
try:
    data=json.load(sys.stdin)["nftables"]
    chains=[x["chain"] for x in data if "chain" in x]
    rules=sum("rule" in x for x in data)
    policies=[]
    for hook in ("input","output","forward"):
        relevant=[c for c in chains if c.get("hook")==hook and c.get("family")=="inet"]
        policies.append(hook+"="+("drop" if relevant and all(c.get("policy")=="drop" for c in relevant) else "no_acreditado"))
    print("chains=%d rules=%d %s"%(len(chains),rules," ".join(policies)))
except Exception:
    sys.exit(1)
' <<< "$ruleset" 2>/dev/null); summary_rc=$?
        if ((summary_rc != 0)); then emit FALLO firewall 'No se pudo resumir el JSON; no se imprime contenido.';
        elif [[ $firewall_summary == *no_acreditado* ]]; then emit BLOQUEADO firewall "$firewall_summary; perfil inet DROP completo no acreditado.";
        else emit PENDIENTE firewall "$firewall_summary; revisar excepciones/prioridades sin imprimir comentarios ni identidades."; fi
    else emit PENDIENTE firewall 'Ruleset legible; Python3 no disponible para resumen privado. Revisión administrativa manual pendiente.'; fi
    unset ruleset
else emit PENDIENTE firewall 'nft ausente; aislamiento no acreditado.'; fi

for directory in /srv/salon-lab /srv/salon-lab/code /srv/salon-lab/runs /srv/salon-lab/manifests /srv/salon-lab/acquisition; do
    if [[ -L $directory ]]; then emit BLOQUEADO "directorio.$directory" 'Enlace simbólico rechazado.';
    elif [[ ! -d $directory ]]; then emit PENDIENTE "directorio.$directory" 'No disponible; no se crea ni se inspeccionan contenidos.';
    else
        metadata=$(stat -c 'modo=%a uid=%u gid=%g' -- "$directory" 2>/dev/null)
        emit PENDIENTE "directorio.$directory" "$metadata; contrastar propietarios/ACL con la política."
        if [[ -n $runner_uid && $current_uid == "$runner_uid" ]]; then
            if [[ -w $directory && $directory == /srv/salon-lab/manifests ]]; then emit BLOQUEADO runner.manifiestos 'El runner puede escribir el directorio de manifiestos.';
            elif [[ -w $directory ]]; then emit PENDIENTE runner.escritura "$directory permite escritura; no se creó ningún archivo.";
            else emit PENDIENTE runner.escritura "$directory no permite escritura a esta sesión; validar el uso previsto."; fi
        fi
    fi
done
emit PENDIENTE identidad.sql 'No se ejecutó SQL: UUID/datadir/schema/grants requieren autorización posterior.'
emit PENDIENTE aislamiento.host 'Registros globales VBox y canales del host deben comprobarse desde Windows; no se deducen del invitado.'
printf 'RESUMEN | APROBADO=%s PENDIENTE=%s BLOQUEADO=%s FALLO=%s\n' "${totals[APROBADO]}" "${totals[PENDIENTE]}" "${totals[BLOQUEADO]}" "${totals[FALLO]}"
printf '%s\n' 'FIN | No habilita LAB-03 ni escrituras. Requiere revisión del propietario.'
if ((totals[FALLO] > 0)); then exit 1; fi
if ((totals[BLOQUEADO] > 0)); then exit 2; fi
if ((totals[PENDIENTE] > 0)); then exit 3; fi
exit 0
