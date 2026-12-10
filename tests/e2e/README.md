# Teste de ponta a ponta (navegador)

Percorre o sistema num navegador real (Playwright/Chromium) com os 4 perfis, usando os formulários de verdade:
permissões, coleta, rifas, financeiro, patrocínio, escolas/famílias, pontuação, relatórios (PDF/Excel/CSV),
redefinição de senha, XSS e CSRF. **Apaga/cria dados — use só num banco de teste.**

```bash
# 1. Banco de teste com dados de demonstração
NS_DB_DRIVER=sqlite NS_DB_SQLITE=/tmp/ns-e2e.sqlite php database/install.php --fresh --demo
# 2. Servidor
NS_DB_DRIVER=sqlite NS_DB_SQLITE=/tmp/ns-e2e.sqlite php -S 127.0.0.1:8090 -t public
# 3. Teste (precisa de: npm i playwright && npx playwright install chromium)
node tests/e2e/e2e.js http://127.0.0.1:8090 "php tests/e2e/sqlite_query.php /tmp/ns-e2e.sqlite"
```

No MySQL, o segundo argumento é um comando que lê SQL da entrada padrão, por exemplo
`"mysql -uroot -N -B --default-character-set=utf8mb4 natal_solidario"`.
