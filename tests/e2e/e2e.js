// Teste ponta a ponta do Natal Solidário. Uso: node e2e.js <baseURL> <sql-cmd>
// O banco vem de tests/e2e/fixture.php: as contas abaixo são as que ele cria.
// <sql-cmd> recebe uma consulta SQL por stdin e imprime o resultado em TSV (sem cabeçalho).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const BASE = process.argv[2];
const SQLCMD = process.argv[3];
const U = (r, q = '') => `${BASE}/index.php?r=${r}${q}`;
const sql = (q) => execSync(SQLCMD, { input: q }).toString().trim();
// Datas no fuso do sistema (now()/today() em core/helpers.php usam America/Sao_Paulo); toISOString() seria UTC e viraria o dia às 21h.
const day = (n) => new Date(Date.now() + n * 864e5).toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' });

let pass = 0, fail = 0; const falhas = [];
const ok = (cond, msg, extra = '') => { if (cond) { pass++; console.log('PASS', msg); } else { fail++; falhas.push(msg + (extra ? ' — ' + extra : '')); console.log('FAIL', msg, extra); } };
const step = async (nome, fn) => { try { await fn(); } catch (e) { fail++; falhas.push(`${nome}: ${e.message.split('\n')[0]}`); console.log('FAIL', nome, e.message.split('\n')[0]); } };

const jsErrors = [];
async function novaSessao(browser, email, senha) {
  const ctx = await browser.newContext({ acceptDownloads: true });
  const page = await ctx.newPage();
  page.on('pageerror', (e) => jsErrors.push(`${email}: ${e.message}`));
  page.on('dialog', (d) => d.accept());
  await page.goto(U('login'));
  await page.fill('input[name=email]', email);
  await page.fill('input[name=senha]', senha);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  return page;
}
const toasts = async (page) => (await page.$$eval('.toast, .alert', (ts) => ts.map((t) => t.className.replace('toast ', '') + ': ' + t.innerText.trim()))).join(' | ');

/** Envia o formulário real da página cuja action aponta para `rota`, preenchendo `valores` (falha se um campo não existir). */
async function enviar(page, rota, valores, indice = 0) {
  const res = await page.evaluate(([rota, valores, indice]) => {
    const forms = [...document.querySelectorAll('form')].filter((f) => new URL(f.action, location.href).searchParams.get('r') === rota);
    const f = forms[indice];
    if (!f) return { erro: `formulário ${rota} não encontrado na página` };
    const faltando = [];
    for (const [nome, valor] of Object.entries(valores)) {
      const els = [...f.querySelectorAll(`[name="${CSS.escape(nome)}"]`)];
      if (!els.length) {
        if (nome === 'id' || nome.startsWith('_')) { const h = document.createElement('input'); h.type = 'hidden'; h.name = nome; h.value = valor; f.appendChild(h); continue; }
        faltando.push(nome); continue;
      }
      for (const el of els) {
        if (el.type === 'checkbox') el.checked = !!valor;
        else if (el.type === 'radio') el.checked = el.value === String(valor);
        else if (el.tagName === 'SELECT') { if (els.filter((x) => x.tagName === 'SELECT').every((x) => ![...x.options].some((o) => o.value === String(valor)))) faltando.push(`${nome}=${valor} (opção inexistente)`); if ([...el.options].some((o) => o.value === String(valor))) el.value = valor; }
        else el.value = valor;
      }
    }
    if (faltando.length) return { erro: 'campos inexistentes no formulário: ' + faltando.join(', ') };
    // Como o usuário ao escolher uma opção: o app.js reavalia os campos condicionais (data-show-when) no evento change.
    f.dispatchEvent(new Event('change', { bubbles: true }));
    f.setAttribute('data-e2e', '1');
    return {};
  }, [rota, valores, indice]);
  if (res.erro) throw new Error(res.erro);
  await Promise.all([page.waitForNavigation(), page.$eval('form[data-e2e]', (f) => HTMLFormElement.prototype.submit.call(f))]);
  return toasts(page);
}

async function rastrear(page, nome, inicio, max = 120) {
  const vistos = new Set(); const fila = [inicio]; const problemas = [];
  while (fila.length && vistos.size < max) {
    const u = fila.shift(); if (vistos.has(u)) continue; vistos.add(u);
    const resp = await page.goto(u); const html = await page.content();
    if (resp.status() >= 500 || /Fatal error|Warning:|Notice:|Deprecated:|Ocorreu um erro inesperado|Erro de banco de dados/.test(html)) problemas.push(`${u.replace(BASE, '')} → ${resp.status()}`);
    for (const h of await page.$$eval('a[href*="index.php?r="]', (as) => as.map((a) => a.href.split('#')[0]))) {
      if (!/logout|exportar|desfazer|excluir/.test(h) && h.startsWith(BASE) && !vistos.has(h)) fila.push(h);
    }
  }
  ok(problemas.length === 0, `${nome}: ${vistos.size} páginas abrem sem erro`, problemas.join('; '));
}

(async () => {
  const browser = await chromium.launch();
  const admin = await novaSessao(browser, 'diretor@e2e.test', 'e2e-diretor-senha');
  ok(admin.url().includes('dashboard'), 'login do diretor');

  // ---------- Navegação por perfil ----------
  await step('rastreio admin', () => rastrear(admin, 'Diretor', U('dashboard'), 150));
  const sub = await novaSessao(browser, 'subadmin@e2e.test', 'e2e-subadmin-senha');
  await step('rastreio subadmin', () => rastrear(sub, 'Sub-administrador', U('dashboard')));
  const coletaDemo = await novaSessao(browser, 'coleta.3a@e2e.test', 'e2e-coleta-senha');
  await step('rastreio coleta', () => rastrear(coletaDemo, 'Responsável de coleta', U('dashboard')));
  const turmaDemo = await novaSessao(browser, 'turma.3a@e2e.test', 'e2e-turma-senha');
  await step('rastreio turma', () => rastrear(turmaDemo, 'Turma (leitura)', U('dashboard')));

  // ---------- Permissões ----------
  await step('permissões', async () => {
    for (const [p, nome, rotas] of [[coletaDemo, 'coleta', ['financeiro', 'usuarios', 'configuracoes', 'auditoria', 'pontuacao']], [turmaDemo, 'turma', ['financeiro', 'usuarios', 'estoque/novo', 'rifas/novo']], [sub, 'subadmin', ['configuracoes', 'auditoria', 'financeiro']]]) {
      const abertas = [];
      for (const r of rotas) { const resp = await p.goto(U(r)); if (resp.status() !== 403) abertas.push(`${r} (${resp.status()})`); }
      ok(abertas.length === 0, `perfil ${nome} é bloqueado nas áreas restritas`, abertas.join(', '));
    }
    const outra = sql("SELECT id FROM turmas WHERE nome = '3º Ano B'");
    const prodOutra = sql(`SELECT id FROM produtos WHERE turma_id = ${outra} LIMIT 1`);
    const resp = await coletaDemo.goto(U('estoque/produto', `&id=${prodOutra}`));
    ok(resp.status() === 403, 'coleta não abre produto de outra turma', `status ${resp.status()}`);
    const sem = await (await browser.newContext()).newPage();
    await sem.goto(U('financeiro'));
    ok(sem.url().includes('r=login'), 'sem login, redireciona para o login');
  });

  // ---------- Turma e usuário ----------
  let turmaId; const coletaEmail = 'coleta.e2e@e2e.test';
  await step('cadastro de turma', async () => {
    await admin.goto(U('turmas'));
    const t = await enviar(admin, 'turmas/salvar', { nome: 'Turma E2E', serie: '3º ano', curso: 'Teste', turno: 'Manhã', lider_nome: 'Líder E2E' });
    turmaId = sql("SELECT id FROM turmas WHERE nome = 'Turma E2E'");
    ok(!!turmaId, 'cadastra turma pela tela', t);
  });
  await step('cadastro de usuário', async () => {
    await admin.goto(U('usuarios/form'));
    const t = await enviar(admin, 'usuarios/salvar', { nome: 'Coleta E2E', email: coletaEmail, perfil: 'coleta', turma_id: turmaId, senha: 'e2e-nova-coleta' });
    ok(sql(`SELECT COUNT(*) FROM usuarios WHERE email = '${coletaEmail}' AND turma_id = ${turmaId}`) === '1', 'cadastra responsável de coleta vinculado à turma', t);
  });

  // ---------- Estoque pela conta da coleta ----------
  const coleta = await novaSessao(browser, coletaEmail, 'e2e-nova-coleta');
  ok(coleta.url().includes('dashboard'), 'login do novo responsável de coleta');
  await step('registro de doação', async () => {
    await coleta.goto(U('estoque/novo'));
    await coleta.check('input[name=categoria][value=cesta]');
    await coleta.locator('[data-row] input[name$="[quantidade]"]:visible').first().fill('12');
    await coleta.locator('[data-row] input[name$="[descricao]"]:visible').first().fill('Cesta básica E2E');
    await coleta.locator('[data-row] input[name$="[validade]"]:visible').first().fill(day(200));
    await Promise.all([coleta.waitForNavigation(), coleta.click('button[type=submit]:has-text("Salvar doação")')]);
    const t = await toasts(coleta);
    ok(sql(`SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE turma_id = ${turmaId} AND categoria = 'cesta'`) === '12', 'coleta registra 12 cestas pela tela', t);
    await coleta.goto(U('estoque/novo'));
    await coleta.check('input[name=categoria][value=cesta]');
    await coleta.locator('[data-row] input[name$="[quantidade]"]:visible').first().fill('3');
    await coleta.locator('[data-row] input[name$="[validade]"]:visible').first().fill(day(-5));
    await Promise.all([coleta.waitForNavigation(), coleta.click('button[type=submit]:has-text("Salvar doação")')]);
    const t2 = await toasts(coleta);
    ok(/vencida/i.test(t2) && sql(`SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE turma_id = ${turmaId}`) === '12', 'cesta vencida é recusada com mensagem', t2);
  });

  // ---------- Configurações ----------
  await step('configurações', async () => {
    await admin.goto(U('configuracoes'));
    const t = await enviar(admin, 'configuracoes/salvar', { 'cfg[rifa_valor]': '6,50' });
    ok(sql("SELECT valor FROM configuracoes WHERE chave = 'rifa_valor'") === '6.50', 'altera o valor da rifa para R$ 6,50', t);
    await admin.goto(U('configuracoes'));
    const t2 = await enviar(admin, 'configuracoes/salvar', { 'cfg[rifa_valor]': 'abc' });
    ok(/inválido|valor/i.test(t2) && sql("SELECT valor FROM configuracoes WHERE chave = 'rifa_valor'") === '6.50', 'recusa valor de rifa inválido', t2);
    await admin.goto(U('configuracoes'));
    await enviar(admin, 'configuracoes/salvar', { 'cfg[rifa_valor]': '5,00' });
  });

  // ---------- Rifas: entrega, acerto de contas, financeiro ----------
  let loteId;
  await step('rifas', async () => {
    await admin.goto(U('rifas/novo'));
    const t = await enviar(admin, 'rifas/salvar', { turma_id: turmaId, quantidade: '100', valor_unitario: '5,00', data_prevista: day(10), lider_nome: 'Líder E2E', recebedor_turma: 'Líder E2E' });
    loteId = sql(`SELECT id FROM lotes_rifas WHERE turma_id = ${turmaId}`);
    ok(!!loteId, 'cria lote de rifas para a turma', t);
    await admin.goto(U('rifas/ver', `&id=${loteId}`));
    if (await admin.$('form[action*="r=rifas%2Fentregar"]')) await enviar(admin, 'rifas/entregar', { recebedor_turma: 'Líder E2E' });
    const st0 = sql(`SELECT status FROM lotes_rifas WHERE id = ${loteId}`);
    ok(st0 === 'com_turma', 'lote entregue fica "com a turma"', st0);
    await admin.goto(U('rifas/acerto', `&id=${loteId}`));
    const t2 = await enviar(admin, 'rifas/acerto', { qtd_vendida: '90', qtd_devolvida: '10', qtd_perdida: '0', valor_entregue: '450,00', prestacao_responsavel: 'Líder E2E' });
    const [st, esp, ent] = sql(`SELECT status, valor_esperado, valor_entregue FROM lotes_rifas WHERE id = ${loteId}`).split('\t');
    ok(st === 'encerrado' && Number(esp) === 450 && Number(ent) === 450, 'acerto de contas completo encerra o lote', `${st} ${esp} ${ent} | ${t2}`);
    ok(Number(sql(`SELECT valor FROM financeiro WHERE lote_rifa_id = ${loteId} AND categoria = 'rifas'`)) === 450, 'acerto lança R$ 450,00 de entrada no financeiro');
  });

  // ---------- Financeiro ----------
  await step('financeiro', async () => {
    await admin.goto(U('financeiro'));
    await admin.$eval('#modal-lanc [name=tipo][value=saida]', (el) => { const r = el.form.querySelector('[name=tipo][value=saida]') || el; if (r.type === 'radio') r.checked = true; else r.value = 'saida'; r.dispatchEvent(new Event('change', { bubbles: true })); });
    const t = await enviar(admin, 'financeiro/salvar', { tipo: 'saida', categoria: await admin.$eval('[data-show-when="tipo=saida"] select[name=categoria] option', o=>o.value), _x: '', descricao: 'Compra E2E', valor: '100,00', data: day(0) });
    ok(Number(sql("SELECT valor FROM financeiro WHERE descricao = 'Compra E2E'")) === 100, 'lança saída de R$ 100,00', t);
    await admin.goto(U('financeiro'));
    const t2 = await enviar(admin, 'financeiro/premio', { modo: 'unica', nome: 'Prêmio E2E', valor: '10,00', turma_id: turmaId, data: day(0) });
    ok(Number(sql(`SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE categoria = 'premio' AND turma_id = ${turmaId}`)) === 10, 'distribui prêmio de R$ 10,00 para a turma', t2);
    const premioId = sql(`SELECT id FROM financeiro WHERE categoria = 'premio' AND turma_id = ${turmaId}`);
    await admin.goto(U('financeiro'));
    const tok = await admin.inputValue('input[name=_csrf] >> nth=0');
    await admin.request.post(U('financeiro/excluir'), { form: { _csrf: tok, id: premioId } });
    ok(sql(`SELECT COUNT(*) FROM financeiro WHERE id = ${premioId}`) === '1', 'prêmio não pode ser excluído pelo formulário genérico');
  });

  // ---------- Patrocínio ----------
  await step('patrocínio', async () => {
    await admin.goto(U('patrocinio'));
    const t = await enviar(admin, 'patrocinio/salvar', { destino: 'evento', nome: 'Patrocinador E2E', contato_nome: 'Fulano' });
    const pid = sql("SELECT id FROM patrocinadores WHERE nome = 'Patrocinador E2E'");
    ok(!!pid, 'cadastra patrocinador', t);
    await admin.goto(U('patrocinio/ver', `&id=${pid}`));
    const t2 = await enviar(admin, 'patrocinio/contribuicao', { tipo: 'dinheiro', valor: '300,00', data: day(0), descricao: 'Doação E2E' });
    ok(Number(sql(`SELECT f.valor FROM financeiro f JOIN patrocinios c ON c.id = f.patrocinio_id WHERE c.patrocinador_id = ${pid}`)) === 300, 'contribuição em dinheiro entra no financeiro', t2);
    const cid = sql(`SELECT id FROM patrocinios WHERE patrocinador_id = ${pid}`);
    await admin.goto(U('patrocinio/ver', `&id=${pid}`));
    await enviar(admin, 'patrocinio/excluir-contribuicao', { id: cid });
    ok(sql(`SELECT COUNT(*) FROM financeiro WHERE patrocinio_id = ${cid}`) === '0' && sql(`SELECT COUNT(*) FROM patrocinios WHERE id = ${cid}`) === '0', 'excluir contribuição remove também o lançamento');
  });

  // ---------- Escolas, famílias e entrega ----------
  await step('famílias', async () => {
    const antes = Number(sql("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta'"));
    await admin.goto(U('familias/escolas'));
    const t = await enviar(admin, 'familias/salvar-escola', { nome: 'Escola E2E', cestas_destinadas: '2', ativo: 1 });
    const eid = sql("SELECT id FROM escolas WHERE nome = 'Escola E2E'");
    const depois = Number(sql("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta'"));
    ok(eid && antes === depois, 'escola com 2 cestas só separa: o estoque não muda no cadastro', `${antes}→${depois} | ${t}`);
    for (const nome of ['Família E2E Um', 'Família E2E Dois']) {
      await admin.goto(U('familias/form'));
      if (!(await admin.locator('[data-row] input[name$="[nome]"]:visible').count())) await admin.click('[data-add-row]');
      await admin.locator('[data-row] input[name$="[nome]"]:visible').first().fill(nome + ' (resp.)').catch(() => {});
      await enviar(admin, 'familias/salvar', { escola_id: eid, responsavel_nome: nome, responsavel_documento: '' });
    }
    const [f1, f2] = sql("SELECT id FROM familias WHERE responsavel_nome LIKE 'Família E2E%' ORDER BY id").split('\n');
    ok(f1 && f2, 'cadastra duas famílias na escola');
    ok(Number(sql(`SELECT COUNT(*) FROM familia_integrantes WHERE familia_id = ${f2}`)) >= 1, 'família salva com integrante');
    await admin.goto(U('familias', `&escola_id=${eid}`));
    await admin.check(`input[name="compareceu[${f1}]"]`); await admin.check(`input[name="entregue[${f1}]"]`);
    await Promise.all([admin.waitForNavigation(), admin.$eval(`input[name="entregue[${f1}]"]`, (i) => HTMLFormElement.prototype.submit.call(i.form))]);
    ok(sql(`SELECT entregue FROM familias WHERE id = ${f1}`) === '1', 'marca a entrega da cesta à família', await toasts(admin));
    const aposEntrega = Number(sql("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta'"));
    ok(depois - aposEntrega === 1, 'a entrega marcada tira 1 cesta do estoque', `${depois}→${aposEntrega}`);
    await admin.goto(U('familias/ver', `&id=${f2}`));
    await enviar(admin, 'familias/excluir', { id: f2 });
    ok(sql(`SELECT COUNT(*) FROM familias WHERE id = ${f2}`) === '0' && sql(`SELECT COUNT(*) FROM familia_integrantes WHERE familia_id = ${f2}`) === '0', 'excluir família apaga também os integrantes');
    await admin.goto(U('familias/escolas'));
    const t3 = await enviar(admin, 'familias/salvar-escola', { id: eid, nome: 'Escola E2E', cestas_destinadas: '0', ativo: 1 });
    ok(/já entregou/i.test(t3), 'não deixa reduzir cestas abaixo do já entregue', t3);
  });

  // ---------- Pontuação ----------
  await step('pontuação', async () => {
    await admin.goto(U('pontuacao'));
    const t = await enviar(admin, 'pontuacao/ajuste', { turma_id: turmaId, pontos: '15', motivo: 'Bônus E2E' });
    ok(sql(`SELECT pontos FROM pontuacao_ajustes WHERE turma_id = ${turmaId}`).startsWith('15'), 'registra bônus de 15 pontos', t);
    await admin.goto(U('pontuacao'));
    ok((await admin.content()).includes('Turma E2E'), 'turma nova aparece no ranking');
  });

  // ---------- Relatórios e exportações ----------
  await step('relatórios', async () => {
    const tipos = ['estoque', 'doacoes', 'produtos', 'validade', 'turma', 'rifas', 'pontuacao', 'financeiro', 'familias'];
    const ruins = [];
    for (const tipo of tipos) {
      for (const q of ['', `&turma_id=${turmaId}`]) {
        const r = await admin.goto(U('relatorios/ver', `&tipo=${tipo}${q}`));
        if (r.status() !== 200 || /Fatal|Warning:|Ocorreu um erro/.test(await admin.content())) ruins.push(`ver ${tipo}${q} (${r.status()})`);
      }
      for (const [fmt, tipoEsperado, magica] of [['pdf', 'application/pdf', '%PDF'], ['xlsx', 'spreadsheetml', 'PK'], ['csv', 'text/csv', '﻿']]) {
        const r = await admin.request.get(U('relatorios/exportar', `&tipo=${tipo}&formato=${fmt}`));
        const body = await r.body();
        if (r.status() !== 200 || !(r.headers()['content-type'] || '').includes(tipoEsperado) || !body.toString('utf8', 0, 4).startsWith(magica) || body.length < 150) ruins.push(`${tipo}.${fmt} (${r.status()}, ${r.headers()['content-type']}, ${body.length}b)`);
      }
    }
    ok(ruins.length === 0, `9 relatórios abrem na tela e exportam em PDF, Excel e CSV (${tipos.length * 3} arquivos)`, ruins.join('; '));
    const r = await admin.request.get(U('relatorios/exportar', `&tipo=rifas&formato=csv&turma_id=${turmaId}`));
    const csv = (await r.body()).toString();
    ok(csv.includes('Turma E2E') && !csv.includes('3º Ano B'), 'CSV de rifas filtrado só traz a turma escolhida');
  });

  // ---------- Redefinição de senha ----------
  await step('senha', async () => {
    const anon = await (await browser.newContext()).newPage();
    await anon.goto(U('esqueci-senha'));
    const t = await enviar(anon, 'esqueci-senha', { email: coletaEmail });
    ok(/Se o e-mail estiver cadastrado/.test(t), 'pedido de redefinição mostra mensagem neutra', t);
    await admin.goto(U('usuarios'));
    const uid = sql(`SELECT id FROM usuarios WHERE email = '${coletaEmail}'`);
    const idx = await admin.$$eval('form', (fs, uid) => fs.filter((f) => new URL(f.action).searchParams.get('r') === 'usuarios/link-senha').findIndex((f) => f.querySelector(`[name=id][value="${uid}"]`)), uid);
    await enviar(admin, 'usuarios/link-senha', { id: uid }, Math.max(0, idx));
    const link = (await admin.content()).match(/https?:\/\/[^"'<\s]+redefinir-senha[^"'<\s]+/);
    ok(!!link, 'diretor gera link de redefinição');
    await anon.goto(link[0].replace(/&amp;/g, '&').replace(/^https?:\/\/[^/]+/, new URL(BASE).origin));
    await enviar(anon, 'redefinir-senha', { senha: 'novaSenha1', senha_confirmacao: 'novaSenha1' });
    const nova = await novaSessao(browser, coletaEmail, 'novaSenha1');
    ok(nova.url().includes('dashboard'), 'login com a senha nova funciona');
    const velha = await novaSessao(browser, coletaEmail, 'e2e-nova-coleta');
    ok(velha.url().includes('login'), 'senha antiga deixa de funcionar');
  });

  // ---------- Segurança ----------
  await step('xss e csrf', async () => {
    let alerta = false;
    admin.removeAllListeners('dialog');
    admin.on('dialog', (d) => { alerta = true; d.dismiss(); });
    await admin.goto(U('turmas'));
    await enviar(admin, 'turmas/salvar', { id: turmaId, nome: '<img src=x onerror=alert(1)>' });
    for (const r of ['pontuacao', 'dashboard', `turmas/ver&id=${turmaId}`, 'financeiro', 'rifas']) { await admin.goto(U(r)); await admin.mouse.move(300, 300); await admin.mouse.move(600, 500); await admin.waitForTimeout(150); }
    ok(!alerta, 'nome de turma com HTML não executa código em nenhuma página');
    await admin.goto(U('turmas'));
    await enviar(admin, 'turmas/salvar', { id: turmaId, nome: 'Turma E2E' });
    const r = await admin.request.post(U('turmas/salvar'), { form: { _csrf: 'errado', nome: 'CSRF' }, maxRedirects: 0 });
    ok([302,419].includes(r.status()) && sql("SELECT COUNT(*) FROM turmas WHERE nome = 'CSRF'") === '0', 'POST sem token CSRF válido é recusado', `status ${r.status()}`);
  });

  // ---------- Histórico ----------
  await step('auditoria', async () => {
    const n = Number(sql(`SELECT COUNT(*) FROM auditoria WHERE criado_em >= '${day(0)}'`));
    ok(n >= 15, `ações de hoje registradas no histórico (${n})`);
  });

  ok(jsErrors.length === 0, 'nenhum erro de JavaScript no navegador', jsErrors.slice(0, 5).join(' | '));
  console.log(`\n${pass} passed, ${fail} failed`);
  if (falhas.length) console.log('FALHAS:\n- ' + falhas.join('\n- '));
  await browser.close();
  process.exit(fail ? 1 : 0);
})();
