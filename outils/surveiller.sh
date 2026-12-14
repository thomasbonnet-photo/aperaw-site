#!/usr/bin/env bash
# Apé'RAW · la surveillance du site.
# Lancé toutes les 15 minutes par GitHub (.github/workflows/surveillance.yml), ou à la main :
#   bash outils/surveiller.sh                 -> le site en ligne
#   bash outils/surveiller.sh http://127.0.0.1:8899   -> un site lancé en local
# Si un contrôle rate, le script s'arrête en erreur et GitHub envoie un mail.
set -u
BASE="${1:-https://aperawangers.fr}"
LENT=5            # secondes : au-delà, une page est jugée trop lente
CERT_JOURS=14     # le certificat doit encore valoir au moins 14 jours
rates=0
resume="${GITHUB_STEP_SUMMARY:-/dev/null}"
echo "| Contrôle | Résultat | Détail |" >> "$resume"
echo "|---|---|---|" >> "$resume"

note() {  # note <ok|alerte|rate> <contrôle> <détail>
  local signe="✅"; [ "$1" = "alerte" ] && signe="⚠️"; [ "$1" = "rate" ] && signe="❌" && rates=$((rates + 1))
  printf '%s %-28s %s\n' "$signe" "$2" "$3"
  echo "| $2 | $signe | $3 |" >> "$resume"
}

# page <adresse> <nom> <texte attendu>
page() {
  local sortie code temps type
  sortie=$(curl -s -L --max-time 30 -o /tmp/aperaw-page -w '%{http_code} %{time_total} %{content_type}' "$BASE$1" 2>/dev/null)
  read -r code temps type <<< "$sortie"
  if [ "${code:-000}" = "000" ]; then note rate "$2" "injoignable (pas de réponse en 30 s)"; return; fi
  if [ "$code" != "200" ]; then note rate "$2" "HTTP $code"; return; fi
  if [ -n "$3" ] && ! grep -q "$3" /tmp/aperaw-page; then note rate "$2" "page vide ou incomplète (« $3 » introuvable)"; return; fi
  if awk "BEGIN{exit !($temps > $LENT)}"; then note alerte "$2" "lente : ${temps} s"; return; fi
  note ok "$2" "${temps} s"
}

page "/"            "Accueil"           "Apé"
page "/agenda"      "Agenda"            "Agenda"
page "/galerie"     "Galerie"           "Galerie"
page "/premiere-fois" "Ta première fois" "première"
page "/espace/"     "Espace membre"     "Espace membre"

# Une photo de la galerie s'affiche
sortie=$(curl -sS --max-time 30 -o /dev/null -w '%{http_code} %{content_type} %{size_download}' "$BASE/photos/groupe-tour-de-table-weforge-800.webp" 2>&1)
read -r code type taille <<< "$sortie"
if [ "$code" = "200" ] && [ "${type#image/}" != "$type" ] && [ "${taille:-0}" -gt 1000 ]; then note ok "Photos" "$((taille / 1024)) ko"; else note rate "Photos" "$sortie"; fi

# La santé du serveur (données, fichiers, plantages de la dernière heure)
sortie=$(curl -sS --max-time 30 -o /tmp/aperaw-sante -w '%{http_code}' "$BASE/sante" 2>&1)
if [ "$sortie" = "200" ] && grep -q '"etat":"ok"' /tmp/aperaw-sante; then
  note ok "Santé du serveur" "$(tr -d '\n' < /tmp/aperaw-sante | sed 's/|/\//g')"
elif [ "$sortie" = "404" ]; then
  note alerte "Santé du serveur" "page /sante pas encore en ligne"
else
  note rate "Santé du serveur" "HTTP $sortie $(tr -d '\n' < /tmp/aperaw-sante 2>/dev/null | head -c 300 | sed 's/|/\//g')"
fi

# Les originaux des participants : on pousse vers le Drive ce qui attend (au plus 2 min 30)
sortie=$(curl -sS --max-time 200 -o /tmp/aperaw-originaux -w '%{http_code}' "$BASE/espace/?p=originaux" 2>&1)
if [ "$sortie" = "200" ] && grep -q '"bloques":0' /tmp/aperaw-originaux; then
  if grep -q '"branche":false' /tmp/aperaw-originaux && ! grep -q '"attente":0' /tmp/aperaw-originaux; then
    note alerte "Originaux vers le Drive" "Drive pas branché : $(cat /tmp/aperaw-originaux)"
  else
    note ok "Originaux vers le Drive" "$(cat /tmp/aperaw-originaux)"
  fi
elif [ "$sortie" = "200" ]; then
  note rate "Originaux vers le Drive" "des originaux ne partent pas : $(cat /tmp/aperaw-originaux) (voir Participants dans l’espace du bureau)"
else
  note alerte "Originaux vers le Drive" "HTTP $sortie"
fi

# Le site en ligne seulement : redirection vers https et certificat
if [ "${BASE#https://}" != "$BASE" ]; then
  hote="${BASE#https://}"; hote="${hote%%/*}"
  code=$(curl -sS --max-time 30 -o /dev/null -w '%{http_code} %{redirect_url}' "http://$hote/" 2>&1)
  case "$code" in 301\ https://*) note ok "Redirection https" "$code" ;; *) note rate "Redirection https" "$code" ;; esac
  fin=$(echo | openssl s_client -servername "$hote" -connect "$hote:443" 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)
  if [ -z "$fin" ]; then note rate "Certificat" "illisible"
  else
    jours=$(( ( $(date -d "$fin" +%s) - $(date +%s) ) / 86400 ))
    if [ "$jours" -lt "$CERT_JOURS" ]; then note rate "Certificat" "expire dans $jours jours ($fin)"; else note ok "Certificat" "encore $jours jours"; fi
  fi
fi

if [ "$rates" -gt 0 ]; then
  echo; echo "$rates contrôle(s) raté(s)."
  exit 1
fi
echo; echo "Tout va bien."
