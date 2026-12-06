# 🎄 Natal Solidário — Sistema de Gerenciamento

Sistema web para gerenciar o **Natal Solidário**: arrecadação de doações por turma, kits e cestas (cestas, roupas e brinquedos) com validade das cestas, rifas com prestação de contas, financeiro com divisão turma/escola, patrocínios, cestas por escola e entrega às famílias, pontuação e ranking, relatórios (PDF/Excel/CSV) e auditoria completa.

Construído em **PHP puro (MVC)**, **PDO com prepared statements**, **HTML5 + CSS3 + JavaScript vanilla**: sem frameworks e sem bibliotecas de interface. Funciona com **MySQL/MariaDB (XAMPP)** ou **SQLite** (para testar sem servidor de banco).

---

## 🚀 Como rodar

### Opção A: XAMPP (MySQL)
1. Copie a pasta do projeto para `C:\xampp\htdocs\natal-solidario`.
2. No phpMyAdmin, crie o banco: `CREATE DATABASE natal_solidario CHARACTER SET utf8mb4;`
3. Se o seu MySQL tem senha, crie `config/config.local.php` (veja `config/config.local.example.php`).
4. Acesse `http://localhost/natal-solidario/public/`.
5. Na primeira vez, o **assistente de instalação** cria as tabelas e a conta do diretor. Marque *"Carregar dados de demonstração"* para testar com dados prontos.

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
Crie `config/config.local.php` com `<?php return ['DB_DRIVER' => 'sqlite'];` e rode:
```bash
php database/install.php --fresh --demo
```

### Contas de demonstração (com `--demo`)
| Perfil | E-mail | Senha |
|---|---|---|
| Administrador (Diretor) | `admin@natal.local` | `admin123` |
| Sub-Administrador | `subadmin@natal.local` | `subadmin123` |
| Responsável de Coleta 3º A | `coleta.3a@natal.local` | `coleta123` |
| Turma 3º A (leitura) | `turma.3a@natal.local` | `turma123` |

> Em produção, **não** carregue os dados de demonstração.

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

**Status:** Disponível → Entregue à turma → Em andamento → Aguardando prestação de contas → Prestação realizada → Finalizado.
Desvios: **Com divergência**, **Em atraso** e **Cancelado**.

- *Aguardando prestação* e *Em atraso* são definidos **automaticamente** pela data prevista.
- **Fórmula:** `(vendidas + perdidas) × valor unitário = valor esperado`. A cobrança das perdidas pode ser desligada em Configurações.
- **Dois prazos opcionais:** prazo inicial e prazo de regularização configurável em dias, com ajuste por lote. Déficits financeiros sem rifas pendentes podem ser regularizados até a segunda data.
- `pendentes = entregues − vendidas − devolvidas − perdidas`. Rifas sem destino mantêm o lote **Com divergência**; um déficit somente financeiro pode ficar **Em andamento** até o prazo opcional de regularização.
- Rifas devolvidas **nunca** contam como vendidas.
- Devolução parcial ou total, pagamento complementar e conferência (**Aprovada / Pendente / Com divergência / Rejeitada**).
- Toda entrega, edição, devolução, prestação, conferência e cancelamento fica no **histórico do lote**.
- A resolução de divergências (finalizar com ressalva, perdoar déficit financeiro ou devolver para correção) é exclusiva do diretor e também fica auditada.
- O valor recebido entra automaticamente no Financeiro.
- O painel **Pendências e atrasos** reúne prestações pendentes, pagamentos atrasados, rifas não devolvidas e divergências.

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
config/        config.php (+ config.local.php opcional, ignorado pelo Git)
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
