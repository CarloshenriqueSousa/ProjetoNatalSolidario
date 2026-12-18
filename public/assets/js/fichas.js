// Fichas e pulseiras: escolher quais e quantas imprimir, alterar o texto antes de imprimir e montar as folhas A4.
// A lista (#itens) é onde se marca e edita; a prévia (#impressao) é o que sai na impressão. Arquivo à parte: a CSP não permite script inline.
(function () {
  var lista = document.getElementById('itens');
  var saida = document.getElementById('impressao');
  if (!lista || !saida) return;
  var porFolhaSel = document.getElementById('por-folha');
  var contador = document.getElementById('contador');
  var copias = document.getElementById('copias');
  var porIlha = document.getElementById('marcar-ilha');

  function itens() { return Array.prototype.slice.call(lista.querySelectorAll('.item')); }
  function qtd(item) {
    var n = parseInt(item.querySelector('.qtd').value, 10);
    return item.querySelector('.marca').checked && n > 0 ? Math.min(n, 20) : 0;
  }

  function montar() {
    var por = parseInt(porFolhaSel ? porFolhaSel.value : lista.getAttribute('data-por-folha'), 10) || 1;
    var folha = null, n = 0, marcadas = 0;
    saida.textContent = '';
    itens().forEach(function (it) {
      var q = qtd(it);
      it.classList.toggle('fora', !q);
      if (q) marcadas++;
      for (var c = 0; c < q; c++) {
        if (n % por === 0) { folha = document.createElement('section'); folha.className = 'folha'; saida.appendChild(folha); }
        var peca = it.querySelector('.peca').cloneNode(true);
        Array.prototype.forEach.call(peca.querySelectorAll('[contenteditable]'), function (el) { el.removeAttribute('contenteditable'); });
        folha.appendChild(peca);
        n++;
      }
    });
    var folhas = saida.children.length;
    if (contador) contador.textContent = n
      ? n + ' para imprimir (' + marcadas + ' de ' + itens().length + ' marcadas) · ' + folhas + (folhas === 1 ? ' folha' : ' folhas')
      : 'Nada marcado para imprimir';
  }

  var espera;
  function montarDepois() { clearTimeout(espera); espera = setTimeout(montar, 150); }

  lista.addEventListener('input', montarDepois);
  lista.addEventListener('change', montar);
  if (porFolhaSel) porFolhaSel.addEventListener('change', montar);
  if (copias) copias.addEventListener('change', function () {
    var n = Math.max(1, Math.min(20, parseInt(copias.value, 10) || 1));
    copias.value = n;
    itens().forEach(function (it) { it.querySelector('.qtd').value = n; });
    montar();
  });
  if (porIlha) porIlha.addEventListener('change', function () {
    var v = porIlha.value;
    if (v === '*') return;
    itens().forEach(function (it) { it.querySelector('.marca').checked = v === '' || it.getAttribute('data-ilha') === v; });
    montar();
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-marcar]');
    if (!b) return;
    var marcar = b.getAttribute('data-marcar') === 'todas';
    itens().forEach(function (it) { it.querySelector('.marca').checked = marcar; });
    if (porIlha) porIlha.value = marcar ? '' : '*';
    montar();
  });
  // Enter não quebra linha dentro da ficha: termina a edição.
  lista.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.isContentEditable) { e.preventDefault(); e.target.blur(); }
  });
  window.addEventListener('beforeprint', montar);
  montar();
})();
