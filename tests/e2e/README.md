# Teste de ponta a ponta (navegador)

Percorre o sistema num navegador real (Playwright/Chromium) com os 4 perfis, usando os formulários de verdade:
permissões, coleta, rifas, financeiro, patrocínio, escolas/famílias, pontuação, relatórios (PDF/Excel/CSV),
redefinição de senha, XSS e CSRF. **Apaga/cria dados — use só num banco de teste.**

```bash
# 1. Banco de teste novo com o cenário do e2e (diretor, sub-admin, coleta e turma do 3º A, 4 turmas, contas @e2e.test)
rm -f /tmp/ns-e2e.sqlite && php tests/e2e/fixture.php /tmp/ns-e2e.sqlite
# 2. Servidor
NS_DB_DRIVER=sqlite NS_DB_SQLITE=/tmp/ns-e2e.sqlite php -S 127.0.0.1:8090 -t public
# 3. Teste (precisa de: npm i playwright && npx playwright install chromium)
node tests/e2e/e2e.js http://127.0.0.1:8090 "php tests/e2e/sqlite_query.php /tmp/ns-e2e.sqlite"
```

O fixture só cria SQLite. O segundo argumento do e2e é um comando que lê SQL da entrada padrão e imprime TSV.
