#!/usr/bin/env bash
# Testa os .htaccess num Apache de verdade (o php -S não lê .htaccess), nos dois apontamentos do subdomínio:
#   raiz   -> DocumentRoot no projeto (natal-app)      http :8081  https :8443
#   public -> DocumentRoot em public/ (natal-app/public) http :8082  https :8444
# Pré-requisito: Apache com mod_php 8.3, rewrite, headers e ssl configurado como no job "Apache" da CI.
# Uso: bash tests/apache.sh
set -uo pipefail
HOST=natal.ci.test
falhas=0
ok()   { echo "PASS: $*"; }
erro() { echo "FAIL: $*"; falhas=$((falhas + 1)); }
# status <porta> <caminho> [esquema]
status() { curl -sk -o /dev/null -w '%{http_code}' --resolve "$HOST:$1:127.0.0.1" "${3:-https}://$HOST:$1$2"; }

for modo in raiz:8081:8443 public:8082:8444; do
  IFS=: read -r nome http https <<<"$modo"
  echo "== DocumentRoot $nome =="

  for p in /.env /.env.example /.htaccess /storage/ /storage/logs/install.log /storage/natal_solidario.sqlite \
           /database/install.php /database/ /config/ /config/config.php /core/bootstrap.php /controllers/ /models/ \
           /views/ /vendor/ /vendor/autoload.php /tests/ /docs/ /composer.json /composer.lock /README.md /public/.htaccess; do
    c=$(status "$https" "$p")
    [[ $c == 403 || $c == 404 ]] && ok "$nome $p -> $c" || erro "$nome $p -> $c (esperado 403 ou 404)"
  done

  # Login: 200, cabeçalhos de segurança e links sem /public quando servido pela raiz.
  pagina=$(curl -sk -D cab.txt --resolve "$HOST:$https:127.0.0.1" "https://$HOST:$https/index.php?r=login")
  c=$(head -1 cab.txt | awk '{print $2}')
  [[ $c == 200 ]] && ok "$nome login -> 200" || erro "$nome login -> $c"
  for h in Strict-Transport-Security X-Frame-Options X-Content-Type-Options Content-Security-Policy; do
    grep -qi "^$h:" cab.txt && ok "$nome login envia $h" || erro "$nome login sem $h"
  done
  if grep -q '/public/' <<<"$pagina"; then erro "$nome login com link /public/"; else ok "$nome login sem /public/ nos links"; fi
  assets=$(grep -oE '(href|src)="/assets/[^"]+"' <<<"$pagina" | sed -E 's/^(href|src)="//; s/"$//; s/&amp;/\&/g' | sort -u)
  [[ -n $assets ]] && ok "$nome login tem assets" || erro "$nome login sem assets"
  for a in $assets; do
    c=$(status "$https" "$a")
    [[ $c == 200 ]] && ok "$nome asset $a -> 200" || erro "$nome asset $a -> $c"
  done

  # / leva ao login (sem /public na URL).
  loc=$(curl -sk -o /dev/null -w '%{http_code} %{redirect_url}' --resolve "$HOST:$https:127.0.0.1" "https://$HOST:$https/")
  [[ $loc =~ ^(200|30[12]) && $loc != */public/* ]] && ok "$nome / -> $loc" || erro "$nome / -> $loc"

  # HTTP -> HTTPS: um 301 para a mesma URL em https; em https responde 200 (sem loop).
  r=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --resolve "$HOST:$http:127.0.0.1" "http://$HOST:$http/index.php?r=login")
  [[ $r == "301 https://$HOST:$http/index.php?r=login" ]] && ok "$nome http -> $r" || erro "$nome http -> $r"
  n=$(curl -sk -L --max-redirs 5 -o /dev/null -w '%{http_code} %{num_redirects}' --resolve "$HOST:$https:127.0.0.1" "https://$HOST:$https/index.php?r=login")
  [[ $n == "200 0" ]] && ok "$nome https sem redirect -> $n" || erro "$nome https -> $n (loop?)"
done
rm -f cab.txt
echo "$falhas falha(s)"
exit $((falhas > 0))
