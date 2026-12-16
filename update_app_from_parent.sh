#!/bin/bash

#Exemple invocació: ./update_app_from_parent.sh

WARNINGS=0

function warn {
    echo "AVÍS: $1" >&2
    WARNINGS=$((WARNINGS + 1))
}

function copy_to_new {
    filename=$1
    if [ ! -e dossier_old/"$filename" ]; then
        warn "dossier_old/$filename no existeix. Es manté la versió de xtecblocs."
        return
    fi
    rm -Rf html/"$filename"
    cp -p dossier_old/"$filename" html/"$filename" || warn "No s'ha pogut copiar $filename"
}

# Copia un directori. Si és un enllaç simbòlic es copia l'enllaç, encara que el destí no existeixi en aquesta màquina:
# a la MV, wp-content/uploads apunta a /dades/dossier/uploads, que només existeix dins la MV
function copy_to_new_dir {
    filename=$1
    if [ ! -d dossier_old/"$filename" ] && [ ! -L dossier_old/"$filename" ]; then
        warn "El directori dossier_old/$filename no existeix. No es copia."
        return
    fi
    cp -Rp dossier_old/"$filename" html/"$filename" || warn "No s'ha pogut copiar el directori $filename"
}

function delete_new {
    filename=$1
    if [ ! -e html/"$filename" ]; then
        warn "html/$filename no existeix (ja no ve de xtecblocs o el nom és incorrecte?)"
        return
    fi
    rm -Rf html/"$filename"
}

# Esborra els fitxers que coincideixen amb un patró (per exemple, les traduccions d'un tema esborrat)
function delete_new_matching {
    pattern=$1
    shopt -s nullglob
    files=(html/$pattern)
    shopt -u nullglob
    if [ ${#files[@]} -eq 0 ]; then
        warn "No hi ha cap fitxer html/$pattern (ja no ve de xtecblocs o el patró és incorrecte?)"
        return
    fi
    rm -Rf "${files[@]}"
}

function abort {
    echo "ERROR: $1" >&2
    exit 1
}

# Esborra el clon descarregat i avorta. Només s'ha de cridar un cop comprovat
# que xtecblocs no existia abans, per no esborrar res que no hagi creat l'script.
function abort_and_clean {
    rm -Rf "$BASE_DIR/xtecblocs"
    abort "$1"
}

# Treballa sempre des del directori on hi ha l'script, independentment d'on es cridi
cd "$(dirname "$(readlink -f "$0")")" || abort "No s'ha pogut accedir al directori de l'script"
BASE_DIR=$(pwd)

if [ -e dossier_old ]; then
    abort "dossier_old ja existeix (execució anterior interrompuda?). Revisa'l i esborra'l abans de continuar."
fi

if [ -e xtecblocs ]; then
    abort "xtecblocs ja existeix (execució anterior interrompuda?). Revisa'l i esborra'l abans de continuar."
fi

if [ ! -d html ]; then
    abort "No hi ha cap directori html a $BASE_DIR. Executa l'script des del directori de Dossier."
fi

# Clona només l'últim commit de la branca i dels submòduls: no cal l'historial
git clone --branch xtecblocs-7.x --depth 1 --recurse-submodules --shallow-submodules \
    https://github.com/projectestac/xtecblocs.git xtecblocs \
    || abort_and_clean "No s'ha pogut clonar la branca xtecblocs-7.x de xtecblocs amb els submòduls"
echo 'Codi i submòduls descarregats'

# Elimina .git, .gitignore, .gitmodules, .github, etc. -prune evita entrar en directoris que s'esborren
find xtecblocs -name '.git*' -prune -exec rm -rf {} +

if [ ! -d xtecblocs/html ]; then
    abort_and_clean "El clon de xtecblocs no conté el directori html"
fi

mv html dossier_old || abort_and_clean "No s'ha pogut moure html a dossier_old"
if ! mv xtecblocs/html html; then
    mv dossier_old html
    abort_and_clean "No s'ha pogut moure xtecblocs/html a html. S'ha restaurat l'html original."
fi

#Copy files
copy_to_new .htaccess
copy_to_new .htaccess-dist
copy_to_new CHANGES.txt
copy_to_new wp-config.php
copy_to_new db-config.php
copy_to_new wp-config-dist.php
#copy_to_new wp-signup.php
copy_to_new works.php
copy_to_new wp-content/mu-plugins/dossier-functions.php

#Copy directories
copy_to_new_dir wp-content/uploads
copy_to_new_dir wp-content/mu-plugins/assets
copy_to_new_dir wp-content/mu-plugins/i18n

#Delete directories
delete_new wp-content/plugins/eduhack
delete_new wp-content/plugins/xtec-eduhack
delete_new wp-content/plugins/google-calendar-events
delete_new wp-content/plugins/xtec-weekblog2
delete_new wp-content/plugins/xtec-portal
delete_new wp-content/themes/ipsum
delete_new wp-content/themes/reddle
delete_new wp-content/themes/twentyeleven
delete_new wp-content/themes/twentyfifteen
delete_new wp-content/themes/twentyfourteen
delete_new wp-content/themes/twentynineteen
delete_new wp-content/themes/twentyseventeen
delete_new wp-content/themes/twentyten
delete_new wp-content/themes/twentythirteen
delete_new wp-content/themes/twentytwelve
delete_new wp-content/themes/twentytwenty
delete_new wp-content/themes/twentytwentyfive
delete_new wp-content/themes/twentytwentyfour
delete_new wp-content/themes/twentytwentyone
delete_new wp-content/themes/twentytwentythree
delete_new wp-content/themes/twentytwentytwo
delete_new wp-content/themes/xtecblocsdefault

#Delete the translations of the deleted themes
delete_new_matching 'wp-content/languages/themes/ipsum-*'
delete_new_matching 'wp-content/languages/themes/reddle-*'
delete_new_matching 'wp-content/languages/themes/twentyeleven-*'
delete_new_matching 'wp-content/languages/themes/twentyfifteen-*'
delete_new_matching 'wp-content/languages/themes/twentyfourteen-*'
delete_new_matching 'wp-content/languages/themes/twentyten-*'
delete_new_matching 'wp-content/languages/themes/twentythirteen-*'
delete_new_matching 'wp-content/languages/themes/twentytwelve-*'
delete_new_matching 'wp-content/languages/themes/twentytwentyfive-*'
delete_new_matching 'wp-content/languages/themes/twentytwentyfour-*'
delete_new_matching 'wp-content/languages/themes/twentytwentythree-*'
delete_new_matching 'wp-content/languages/themes/twentytwentytwo-*'

rm -Rf dossier_old
rm -Rf xtecblocs

if [ "$WARNINGS" -gt 0 ]; then
    echo "Hi ha hagut $WARNINGS avís(os). Revisa'ls a la sortida anterior." >&2
fi

echo "ATTENTION: For major upgradings it's necessary to check manually if there are new themes and new versions of the specific plugins"
