# 🎄 Natal Solidário — Sistema de Gerenciamento

Sistema web para gerenciar o **Natal Solidário**: arrecadação de doações por turma, kits e cestas (cestas, roupas e brinquedos) com validade das cestas, rifas com acerto de contas, financeiro com prêmios às turmas (uma turma ou compartilhado entre salas), patrocínios, cestas por escola e entrega às famílias, pontuação e ranking, relatórios (PDF/Excel/CSV) e auditoria completa.

Construído em **PHP puro (MVC)**, **PDO com prepared statements**, **HTML5 + CSS3 + JavaScript vanilla**: sem frameworks e sem bibliotecas de interface. Funciona com **MySQL (XAMPP)** ou **SQLite** (para testar sem servidor de banco).

---

## 🚀 Como rodar

Requer **PHP 8.3 ou superior** (o `vendor/` commitado exige 8.3). O XAMPP com PHP 8.2 não é mais suportado: nele todas as páginas dão erro 500. **Produção é num servidor Linux, sem Docker** (siga o [DEPLOY.md](DEPLOY.md)), com `NS_APP_ENV=production`, que bloqueia o assistente web e os dados de demonstração. As opções abaixo são só para desenvolvimento.

**Configuração:** tudo vem do arquivo `.env` na raiz do projeto (copie o [.env.example](.env.example); ele nunca vai para o Git). Sem `.env`, o sistema assume produção e o assistente de instalação fica bloqueado. **Para desenvolver na sua máquina, o `.env` precisa ter `NS_APP_ENV=development`**, além do banco (`NS_DB_*`).

### Opção A: XAMPP (MySQL) com PHP 8.3
1. Copie a pasta do projeto para `C:\xampp\htdocs\natal-solidario`.
2. No phpMyAdmin, crie o banco: `CREATE DATABASE natal_solidario CHARACTER SET utf8mb4;`
3. Crie o `.env` na raiz com `NS_APP_ENV=development` e os dados do seu MySQL (`NS_DB_HOST=127.0.0.1`, `NS_DB_USER=root`, `NS_DB_PASS=...`).
4. Acesse `http://localhost/natal-solidario/public/`.
5. Na primeira vez, o **assistente de instalação** cria as tabelas e a conta do diretor. Para testar com dados prontos, use `php database/install.php --demo` (Opção B).

### Opção B: linha de comando
```bash
php database/install.php --demo
```

```bash
php -S 127.0.0.1:8000 -t public
```
Acesse `http://127.0.0.1:8000`.

### Testes
Requer PDO SQLite habilitado no PHP CLI.
```bash
php tests/financeiro.php
php tests/estoque_familias.php
php tests/ajustes_diretor.php
```

### Opção C: SQLite (sem MySQL)
Crie o `.env` na raiz com `NS_APP_ENV=development` e `NS_DB_DRIVER=sqlite` e rode:
```bash
php database/install.php --fresh --demo
```

### Opção D: Linux com LAMP (Apache + PHP 8.3 + MySQL)
1. Copie o projeto para `/var/www/html/natal-solidario` (ou outra pasta servida pelo Apache).
2. Crie um banco e um usuário MySQL dedicado:
   ```bash
   sudo mysql
   ```
   No prompt do MySQL, execute (substitua a senha por uma senha local forte):
   ```sql
   CREATE DATABASE natal_solidario CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'natal_app'@'127.0.0.1' IDENTIFIED BY 'SENHA_FORTE';
   GRANT ALL PRIVILEGES ON natal_solidario.* TO 'natal_app'@'127.0.0.1';
   EXIT;
   ```
3. Crie o `.env` na raiz do projeto com `NS_APP_ENV=development`, `NS_DB_HOST=127.0.0.1`, `NS_DB_NAME=natal_solidario`, `NS_DB_USER=natal_app` e `NS_DB_PASS` com a mesma senha. O `.env` é ignorado pelo Git.
4. Garanta que o Apache possa gravar em `public/uploads` (em Debian/Ubuntu, normalmente o usuário é `www-data`):
   ```bash
   sudo chown -R www-data:www-data public/uploads
   sudo chmod 775 public/uploads
   ```
5. Acesse `http://localhost/natal-solidario/public/` (ajuste o endereço conforme a pasta configurada no Apache). No primeiro acesso, use o assistente para criar as tabelas e a conta do diretor. Não carregue dados de demonstração se for usar dados reais.

### Contas de demonstração (com `--demo`, só para desenvolvimento)
| Perfil | E-mail | Senha |
|---|---|---|
| Administrador (Diretor) | `admin@natal.local` | `admin123` |
| Sub-Administrador | `subadmin@natal.local` | `subadmin123` |
| Responsável de Coleta 3º A | `coleta.3a@natal.local` | `coleta123` |
| Turma 3º A (leitura) | `turma.3a@natal.local` | `turma123` |

> A demonstração é só para desenvolvimento: com `NS_APP_ENV=production`, `--demo` é recusado e o painel de contas não aparece no login.

---

## 🧩 Módulos e responsáveis

| Módulo | Responsável | Arquivos principais |
|---|---|---|
| Login e recuperar senha | Euclaudio | `controllers/AuthController.php`, `views/auth/` |
| Banco de dados | Carlos | `database/schema.php`, `database/Installer.php`, `core/Database.php` |
| Usuários e permissões | PH / Lorenzo | `controllers/UsuariosController.php`, `core/Auth.php` |
| Rifas | Brenno | `controllers/RifasController.php`, `models/Rifa.php`, `views/rifas/` |
| Kits e Cestas | Samuel | `controllers/EstoqueController.php`, `models/Produto.php`, `views/estoque/` |
| Financeiro | Thiago | `controllers/FinanceiroController.php`, `models/Financeiro.php` |
| Famílias | Lorenzo | `controllers/FamiliasController.php`, `views/familias/` |
| Patrocínio | Euclaudio | `controllers/PatrocinioController.php`, `views/patrocinio/` |
| Admin: Dashboard, Turmas, Pontuação, Relatórios, Configurações | Todos | `DashboardController`, `TurmasController`, `PontuacaoController`, `RelatoriosController`, `ConfiguracoesController` |

---

## 👥 Perfis de acesso

| Perfil | Pode | Não pode |
|---|---|---|
| **Administrador (Diretor)** | Tudo. Conta única. Cria sub-admins e define o que cada um acessa. Habilita quem entrega/recebe rifas. | — |
| **Sub-Administrador** | Apenas os módulos liberados (nível *Visualizar* ou *Editar*). | O que não foi liberado. |
| **Responsável de Coleta** | Registrar e conferir produtos **da sua turma**. | Pontuação, ranking, gráficos gerais, relatórios, outras turmas, configurações. |
| **Turma** | Ver produtos e rifas **da própria turma** e valores pendentes. | Editar, ranking, dados financeiros de outras turmas. |

Acessos indevidos retornam **HTTP 403**.

---

## 🎟️ Rifas: controle consolidado por lote

O controle é feito **por lote entregue à turma**, sem acompanhar cada rifa ou aluno individualmente.

**Fluxo:** Entregar → Acertar contas → Encerrado.

| Situação | Quando acontece |
|---|---|
| **Com a turma** | Rifas entregues e prazo ainda não venceu |
| **Atrasado** | Prazo venceu sem acerto de contas (automático; prorrogar o prazo tira do atraso) |
| **Com pendência** | Acerto feito, mas falta dinheiro ou faltam rifas |
| **Encerrado** | Tudo bate — ou o diretor encerrou mesmo assim, com justificativa |

- **Acerto de contas** é uma tela só: vendidas, devolvidas, perdidas e total recebido. O resultado aparece enquanto se digita ("Tudo certo" ou "Faltam R$ 40,00 · 8 rifas sem destino").
- Se tudo bate, o lote **encerra sozinho**. Se não, fica *Com pendência*; quando a turma trouxer o restante, basta refazer o acerto com o novo total.
- **Fórmula:** `(vendidas + perdidas) × valor unitário = valor esperado`. A cobrança das perdidas pode ser desligada em Configurações. Rifas devolvidas **nunca** contam como vendidas.
- Só o diretor pode **encerrar mesmo assim** um lote com pendência; a falta em dinheiro é perdoada e a decisão fica no histórico.
- A lista de rifas mostra no topo o que **precisa de atenção** e, em cada lote, **o que fazer** em seguida.
- Toda entrega, edição, acerto e cancelamento fica no **histórico do lote**, e o valor recebido entra automaticamente no Financeiro.
- Lotes do fluxo antigo (9 status) são convertidos automaticamente, sem perder dados.

---

## 🧺 Kits, cestas e entrega por escola

1. A turma arrecada os alimentos e monta as cestas; em **Kits e Cestas** registra-se o lote (cestas com validade, roupas ou brinquedos).
2. Em **Famílias → Escolas e cestas**, cadastra-se a escola e quantas cestas ela recebe. Essas cestas **saem do estoque** (validade mais próxima primeiro, nunca vencidas). Reduzir a quantidade devolve as cestas ao estoque.
3. As famílias são cadastradas dentro da escola.
4. No dia da entrega, a lista de famílias tem dois checkboxes: **família veio** e **cesta entregue**. Cesta não entregue fica **com a escola**, que entrega depois.
5. Baixas de doações (cesta vencida, item danificado etc.) são feitas por **Entrada/Saída** no item.

---

## 🏆 Pontuação configurável

Em **Pontuação & Ranking → Regras e metas**, o diretor cria, edita, ativa ou desativa regras sem mexer no código:
doações por item (por categoria), rifas vendidas, percentual de vendas, valor arrecadado, prestação no prazo, atraso (penalidade), pagamento integral e pagamento pendente (penalidade).
**Metas** dão bônus a quem atinge e não tiram pontos de quem não atinge. Também é possível aplicar **bônus ou penalidades manuais**.
O ranking pode ser ordenado por pontuação, quantidade vendida, valor arrecadado, percentual de vendas, prazos ou itens doados.

---

## 📁 Estrutura

```text
config/        config.php (valores padrão; os reais vêm do .env da raiz, ignorado pelo Git)
core/          bootstrap, Database (PDO), Auth (RBAC), helpers, View/Settings/Audit
controllers/   um controller por módulo
models/        Rifa, Produto, Financeiro, Pontuacao, Relatorio
views/         layouts/ + uma pasta por módulo
database/      schema.php (DDL MySQL/SQLite), Installer.php, install.php (CLI)
public/        index.php (front controller) + assets/css, assets/js
storage/       banco SQLite (quando usado)
vendor/        dompdf (PDF) e PhpSpreadsheet (Excel)
```

Rotas: `public/index.php?r=modulo/acao`. Funciona em qualquer servidor, inclusive em subpastas do XAMPP, sem configurar `.htaccess`.

---

## 🎨 Interface

Design system próprio em `public/assets/css/app.css`:
- tokens de cor, **tema claro e escuro** (botão no topo; segue o sistema por padrão);
- layout responsivo com menu lateral recolhível no celular;
- componentes reutilizáveis: KPIs, tabelas com busca e ordenação, modais, toasts, stepper de status, linha do tempo e pódio;
- gráficos em **SVG puro** (`assets/js/charts.js`): linha, barras (empilhadas), donut, barras horizontais e sparklines.

---

## 🔐 Segurança

- Senhas com `password_hash` (bcrypt).
- **CSRF** em todos os formulários.
- Saída escapada com `htmlspecialchars`.
- Consultas 100% preparadas.
- Sessão com `httponly` e `SameSite`, regeneração no login e expiração por inatividade.
- Limite de tentativas de login.
- Recuperação de senha por token de uso único (1 hora), armazenado como hash. Sem servidor de e-mail, o diretor gera o link em **Usuários**.
- Auditoria de todas as ações em **Histórico**.

---

## 🔄 Fluxo no GitHub

Desenvolvimento → GitHub → Avaliação → Aprovação → Projeto Oficial.
Cada integrante trabalha em uma branch do seu módulo (ex.: `rifas/prestacao`) e abre um Pull Request para revisão do grupo.

- [Configuração do banco de dados](BD.md)
- [Fluxo de branches e Pull Requests](FLUXO_DE_PR.md)
