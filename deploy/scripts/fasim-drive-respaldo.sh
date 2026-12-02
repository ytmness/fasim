#!/bin/bash
# Respaldo diario de "Mi drive" (Panel FASIM). Guarda 7 días en disco local.
# Origen: /var/lib/fasim-panel/drive  ->  /var/backups/fasim-drive/drive-AAAAMMDD.tgz
set -u
SRC_PADRE=/var/lib/fasim-panel
SRC=drive
DEST=/var/backups/fasim-drive
LOG=/var/log/fasim-drive-respaldo.log
GUARDAR=7
MIN_LIBRE_KB=$((10 * 1024 * 1024))   # deja al menos 10 GB libres
log() { echo "$(date '+%F %T') $*" >> "$LOG"; }
[ -d "$SRC_PADRE/$SRC" ] || { log "sin datos que respaldar"; exit 0; }
install -d -m 700 -o root -g root "$DEST"
uso_kb=$(du -sk "$SRC_PADRE/$SRC" 2>/dev/null | awk '{print $1}')
libre_kb=$(df -Pk "$DEST" | awk 'NR==2{print $4}')
if [ $((libre_kb - uso_kb)) -lt $MIN_LIBRE_KB ]; then
  log "OMITIDO: poco disco (libre ${libre_kb} KB, drive ${uso_kb} KB)"; exit 1
fi
F="$DEST/drive-$(date +%Y%m%d).tgz"
TMP="$F.tmp"
if nice -n 19 ionice -c3 tar czf "$TMP" -C "$SRC_PADRE" "$SRC" 2>>"$LOG"; then
  chmod 600 "$TMP" && mv -f "$TMP" "$F"
  log "OK $(basename "$F") $(du -h "$F" | awk '{print $1}') (drive ${uso_kb} KB)"
else
  rm -f "$TMP"; log "ERROR al crear $F"; exit 1
fi
# rotación: conservar los 7 más recientes
ls -1t "$DEST"/drive-*.tgz 2>/dev/null | tail -n +$((GUARDAR + 1)) | while read -r v; do rm -f -- "$v"; log "rotado $(basename "$v")"; done
exit 0
