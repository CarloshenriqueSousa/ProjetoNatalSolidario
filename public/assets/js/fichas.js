// Fichas e pulseiras: monta as folhas A4 com todas as peças (× cópias) e deixa corrigir o texto direto na prévia.
// As peças vêm prontas do servidor em #pecas (escondido); a prévia em #impressao é o que sai na impressão.
// Arquivo à parte: a CSP não permite script inline.
(function () {
  var fonte = document.getElementById('pecas');
  var saida = document.getElementById('impressao');
  if (!fonte || !saida) return;
  var porFolhaSel = document.getElementById('por-folha');
  var copias = document.getElementById('copias');
  var contador = document.getElementById('contador');
  var cada = Array.prototype.forEach;

  function montar() {
    var por = parseInt(porFolhaSel ? porFolhaSel.value : saida.getAttribute('data-por-folha'), 10) || 1;
    var cop = Math.max(1, Math.min(20, parseInt(copias ? copias.value : '1', 10) || 1));
    if (copias) copias.value = cop;
    var folha = null, n = 0;
    saida.textContent = '';
    cada.call(fonte.children, function (peca) {
      for (var c = 0; c < cop; c++) {
        if (n % por === 0) { folha = document.createElement('section'); folha.className = 'folha'; saida.appendChild(folha); }
        folha.appendChild(peca.cloneNode(true));
        n++;
      }
    });
    if (contador) {
      var f = saida.children.length;
      contador.textContent = n + ' para imprimir em ' + f + (f === 1 ? ' folha' : ' folhas');
    }
  }

  // Corrigir um texto numa peça corrige também as cópias dela.
  saida.addEventListener('input', function (e) {
    var el = e.target.closest('[data-campo]');
    if (!el) return;
    var sel = '.peca[data-id="' + el.closest('.peca').getAttribute('data-id') + '"] [data-campo="' + el.getAttribute('data-campo') + '"]';
    [fonte, saida].forEach(function (raiz) {
      cada.call(raiz.querySelectorAll(sel), function (x) { if (x !== el) x.textContent = el.textContent; });
    });
  });
  // Enter não quebra linha: termina a edição.
  saida.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.isContentEditable) { e.preventDefault(); e.target.blur(); }
  });
  if (porFolhaSel) porFolhaSel.addEventListener('change', montar);
  if (copias) copias.addEventListener('change', montar);
  montar();
})();
