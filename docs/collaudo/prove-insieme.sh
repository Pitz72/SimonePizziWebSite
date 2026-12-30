#!/usr/bin/env bash
# Tutte le prove che girano sul computer, in un colpo solo.
#
#   bash docs/collaudo/prove-insieme.sh
#
# Le serie che passano dal server scrivono tutte nel database di sviluppo e
# azzerano gli stessi freni: lanciate insieme si darebbero fastidio. Qui ognuna
# lavora su una copia sua del sito, con il suo server e il suo database, e
# girano nello stesso momento. Quello che c'è in scratch/ non si tocca.
#
# Se una serie fallisce, le sue righe si vedono qui e la cartella provvisoria
# resta, con il registro del server. prova-produzione.sh non è qui: quella
# guarda il sito vero.

set -uo pipefail

R="$(cd "$(dirname "$0")/../.." && pwd)"
T="$(mktemp -d)"
win() { command -v cygpath >/dev/null 2>&1 && cygpath -m "$1" || printf '%s' "$1"; }

[ -f "$R/scratch/sviluppo.sqlite" ] || { echo "Manca scratch/sviluppo.sqlite: vedi scripts/sviluppo/."; exit 1; }

# lancia <serie> <porta>
lancia() {
  local serie="$1" porta="$2" d="$T/$1" server
  mkdir -p "$d/scratch/simonepizzi-dati"
  tar -C "$R" --exclude=public/promo -cf - public docs/collaudo scripts | tar -C "$d" -xf -
  cp "$R/scratch/sviluppo.sqlite" "$d/scratch/"
  # Le copertine dei video già prese: così le prove non dipendono dalla rete.
  cp -r "$R/scratch/simonepizzi-dati/video" "$d/scratch/simonepizzi-dati/" 2>/dev/null
  # L'indirizzo a cui arrivano gli avvisi: serve solo ai messaggi, alle altre non dà fastidio.
  printf '<?php\n%s\nreturn require "%s/public/dev-router.php";\n' \
    "$([ "$serie" = prova-messaggi ] && echo 'define("MAIL_INFO", "prova@esempio.it");')" "$(win "$d")" > "$d/scratch/router.php"

  ( cd "$d" && exec php -S "127.0.0.1:$porta" -t public scratch/router.php ) > "$d/server.log" 2>&1 &
  server=$!
  for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$porta/robots.txt" && break; sleep 0.1; done
  ( cd "$d" && bash "docs/collaudo/$serie.sh" "http://127.0.0.1:$porta" ) > "$d/esito.txt" 2>&1
  echo $? > "$d/codice"
  kill "$server" 2>/dev/null
}

# Queste due non hanno bisogno di un server: un secondo, e prima delle copie
# perché quella sui video scrive per un attimo in uploads/video/.
for s in prova-safe-html prova-versioni; do
  mkdir -p "$T/$s"; php "$R/docs/collaudo/$s.php" > "$T/$s/esito.txt" 2>&1; echo $? > "$T/$s/codice"
done

SERIE="prova-rotte prova-pannello prova-sicurezza prova-dati prova-messaggi"
porta=8131
for s in $SERIE; do lancia "$s" "$porta" & porta=$((porta + 1)); done
wait

rosse=0
for s in $SERIE prova-safe-html prova-versioni; do
  ultima="$(grep -v '^[[:space:]]*$' "$T/$s/esito.txt" | tail -1)"
  if [ "$(cat "$T/$s/codice")" = "0" ]; then printf '  ok  %-16s %s\n' "$s" "$ultima"
  else rosse=$((rosse + 1)); printf '  NO  %-16s %s\n' "$s" "$ultima"; grep -A2 '^  NO' "$T/$s/esito.txt" | sed 's/^/      /'; fi
done
if [ "$rosse" -eq 0 ]; then rm -rf "$T"; echo "Tutto verde."; exit 0; fi
echo "$rosse serie rosse. I registri: $T"
exit 1
