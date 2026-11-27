(() => {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const csrf = document.querySelector('meta[name=csrf-token]').content;
  const NS = 'http://www.w3.org/2000/svg';
  let ultimo = null, tostTimer;

  // ---------- comunicação ----------
  async function api(url, method = 'GET', corpo) {
    const r = await fetch(url, {
      method,
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: corpo ? JSON.stringify(corpo) : undefined,
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.message || Object.values(j.errors || {})[0]?.[0] || 'Erro na requisição');
    return j;
  }
  function toast(msg) {
    const t = $('toast'); t.textContent = msg; t.hidden = false;
    clearTimeout(tostTimer); tostTimer = setTimeout(() => (t.hidden = true), 3500);
  }
  async function enviar(acao, sensor) {
    try { render(await api('/api/comando', 'POST', { acao, sensor })); }
    catch (e) { toast(e.message); }
  }

  // ---------- relógio ----------
  function relogio() {
    const d = new Date();
    $('hora').textContent = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    $('data').textContent = d.toLocaleDateString('pt-BR');
  }

  // ---------- renderização ----------
  const TXT = { operacao: 'Em Operação', parado: 'Parado', falha: 'Em Falha', desconhecido: 'Sem comunicação' };
  const nf = (n) => new Intl.NumberFormat('pt-BR').format(n);

  function render(s) {
    ultimo = s;
    // status: texto + indicador visual (nunca só cor)
    $('painelStatus').className = 'panel status ' + s.status;
    $('statusTxt').textContent = TXT[s.status];
    $('statusMotivo').textContent = s.motivo;
    $('dotStatus').className = 'dot ' + (s.status === 'operacao' ? 'ok' : s.status === 'falha' ? 'falha' : s.status === 'parado' ? 'aviso' : '');
    $('signal').classList.toggle('off', s.clp !== 'online');

    // rendimento
    $('rend').textContent = s.rendimento === null ? '—' : Math.round(s.rendimento) + '%';
    $('rendBar').style.width = (s.rendimento || 0) + '%';
    $('rendDelta').textContent = s.rendimento_delta === null ? '' :
      (s.rendimento_delta >= 0 ? '↗ +' : '↘ ') + s.rendimento_delta + '% vs. lote anterior';

    // produção (meta vem do lote)
    $('prod').textContent = s.lote ? `${nf(s.produzidas)} / ${nf(s.meta)}` : '— / —';
    $('progBar').style.width = s.progresso + '%';
    $('progTxt').textContent = String(s.progresso).replace('.', ',') + '%';
    $('restante').textContent = nf(s.restante);
    $('paletes').textContent = s.paletes_concluidos;

    // lote
    $('iLote').textContent = s.lote ? '#' + s.lote.id : '—';
    $('iProd').textContent = s.lote?.produto ?? '—';
    $('iMeta').textContent = s.lote ? nf(s.meta) + ' caixas' : '—';
    $('iInicio').textContent = s.lote?.inicio ?? '—';

    // atividades
    $('atividades').innerHTML = s.atividades.slice(0, 8).map((a) =>
      `<li class="${a.nivel}"><i></i><span>${esc(a.msg)}</span><time>${a.hora}</time></li>`).join('') ||
      '<li class="muted">Nenhuma atividade registrada. Configure um lote para começar.</li>';

    // sensores
    $('sensores').innerHTML = Object.values(s.sensores).map((x) =>
      `<li class="${x.estado}" title="${esc(x.msg || '')}"><i class="dot ${x.estado === 'ok' ? 'ok' : 'falha'}"></i>${x.nome}` +
      `<span class="tag">${x.estado === 'ok' ? 'OK' : 'FALHA'}</span></li>`).join('');

    // CLP / modo
    $('clpTxt').textContent = s.clp === 'online' ? 'Online' : 'Indisponível';
    $('dotClp').className = 'dot ' + (s.clp === 'online' ? 'ok' : 'aviso');
    $('modoTxt').textContent = s.modo;
    $('btnAuto').textContent = 'Falhas aleatórias: ' + (s.falhas_auto ? 'ligadas' : 'desligadas');

    // emergência (apenas visual)
    $('btnEmerg').classList.toggle('ativa', s.emergencia);
    $('emergTxt').textContent = s.emergencia ? 'Emergência ATIVA' : 'Emergência';

    banner(s); cena(s); grafico(s.historico);
  }

  function esc(t) { return String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])); }

  // alertas proporcionais à gravidade
  function banner(s) {
    const b = $('banner');
    if (!s.alertas.length) { b.hidden = true; return; }
    const crit = s.alertas.some((a) => a.nivel === 'critico');
    b.className = 'banner ' + (crit ? 'critico' : 'aviso');
    b.innerHTML = `<span>${(crit ? '⚠ ' : 'ℹ ') + s.alertas.map((a) => esc(a.msg)).join(' · ')}</span>` +
      (crit ? '<button class="btn" id="bnRearme">Rearmar</button>' : '');
    b.hidden = false;
    $('bnRearme')?.addEventListener('click', () => enviar('rearmar'));
  }

  // ---------- cena e palete isométrico (Etapa 3) ----------
  function cena(s) {
    const svg = $('cena');
    svg.classList.toggle('parada', s.status !== 'operacao');
    svg.classList.toggle('falha', s.status === 'falha');

    $('badgePalete').hidden = !s.palete_completo;
    const p = s.palete;
    $('paleteInfo').textContent = s.lote
      ? `Montagem: ${s.caixas_palete}/${p.capacidade} caixas`
      : 'Aguardando configuração do lote';

    // três etapas visíveis do processo
    const esteiraAtiva = s.status === 'operacao' && s.lote;
    const roboAtivo = esteiraAtiva && s.caixas_palete > 0;
    const paleteAtivo = esteiraAtiva;
    setProcessStep('stageEsteira', esteiraAtiva, esteiraAtiva ? 'Recebendo caixa' : s.lote ? 'Aguardando' : 'Sem lote');
    setProcessStep('stageRobo', roboAtivo, roboAtivo ? 'Posicionando caixa' : 'Aguardando');
    setProcessStep('stagePalete', paleteAtivo, `${s.caixas_palete}/${p.capacidade} caixas`);

    $('cenaLegenda').setAttribute('opacity', '1');
    $('cenaLegendaTxt').textContent = s.status === 'operacao' ? 'PROCESSO EM OPERAÇÃO'
      : s.status === 'falha' ? 'PROCESSO EM FALHA'
      : s.status === 'desconhecido' ? 'COMUNICAÇÃO INDISPONÍVEL'
      : s.lote ? 'PROCESSO PAUSADO' : 'AGUARDANDO LOTE';

    // caixa em trânsito pela esteira e braço em movimento apenas em operação
    $('caixaEmTransito').style.display = esteiraAtiva ? '' : 'none';
    $('caixaNaGarra').style.display = esteiraAtiva ? '' : 'none';
    svg.querySelector('#robo').classList.toggle('operando', esteiraAtiva);

    // Renderiza exatamente a matriz configurada: colunas × linhas × camadas.
    const g = $('paleteCaixas');
    const caixas = [];
    for (let i = 0; i < s.caixas_palete; i++) {
      const base = p.colunas * p.linhas;
      const camada = Math.floor(i / base);
      const posicao = i % base;
      caixas.push({
        i,
        camada,
        linha: Math.floor(posicao / p.colunas),
        coluna: posicao % p.colunas,
      });
    }

    caixas.sort((m, n) => m.camada - n.camada || m.linha - n.linha || m.coluna - n.coluna);

    const O = { x: 430, y: 278 };
    const a = { x: 24, y: 12 };  // direção das colunas
    const b = { x: 48, y: -12 }; // direção das linhas
    const h = 20;                 // altura de cada camada
    const pt = (x, y) => `${x.toFixed(1)},${y.toFixed(1)}`;

    g.innerHTML = caixas.map((c) => {
      const x = O.x + c.coluna * a.x + c.linha * b.x;
      const y = O.y + c.coluna * a.y + c.linha * b.y - c.camada * h;
      const top = [[x, y-h], [x+a.x, y+a.y-h], [x+a.x+b.x, y+a.y+b.y-h], [x+b.x, y+b.y-h]];
      const left = [[x, y], [x+a.x, y+a.y], [x+a.x, y+a.y-h], [x, y-h]];
      const right = [[x+a.x, y+a.y], [x+a.x+b.x, y+a.y+b.y], [x+a.x+b.x, y+a.y+b.y-h], [x+a.x, y+a.y-h]];
      const poly = (pts, fill) => `<polygon points="${pts.map((q) => pt(...q)).join(' ')}" fill="${fill}" stroke="#80633a" stroke-width=".8"/>`;
      const destaque = c.i === caixas.length - 1 ? ' class="caixa-nova"' : '';
      return `<g${destaque}>${poly(left, '#b77a32')}${poly(right, '#8d5d27')}${poly(top, '#e3b172')}</g>`;
    }).join('');
  }

  function setProcessStep(id, ativo, descricao) {
    const el = $(id);
    el.classList.toggle('active', ativo);
    el.querySelector('small').textContent = descricao;
  }

  // ---------- gráfico de rendimento ----------
  function grafico(hist) {
    const svg = $('grafico'), W = 560, H = 100, L = 34, B = 14, T = 4;
    let out = '';
    [0, 50, 100].forEach((v) => {
      const y = T + (H - B - T) * (1 - v / 100);
      out += `<line x1="${L}" x2="${W}" y1="${y}" y2="${y}" stroke="#2b313b"/><text x="0" y="${y + 3}" fill="#8b94a3" font-size="9">${v}%</text>`;
    });
    if (hist.length > 1) {
      const pts = hist.map((h, i) => [L + (W - L) * i / (hist.length - 1), T + (H - B - T) * (1 - h.v / 100)]);
      const linha = pts.map((q) => q.map((n) => n.toFixed(1)).join(',')).join(' ');
      out += `<polygon points="${L},${H - B} ${linha} ${W},${H - B}" fill="#22c55e22"/><polyline points="${linha}" fill="none" stroke="#22c55e" stroke-width="2"/>`;
      pts.forEach((q) => (out += `<circle cx="${q[0]}" cy="${q[1]}" r="2.2" fill="#22c55e"/>`));
      [0, Math.floor(hist.length / 2), hist.length - 1].forEach((i) => {
        out += `<text x="${pts[i][0]}" y="${H - 2}" fill="#8b94a3" font-size="9" text-anchor="middle">${hist[i].t.slice(0, 8)}</text>`;
      });
    } else {
      out += `<text x="${W / 2}" y="${H / 2}" fill="#8b94a3" font-size="11" text-anchor="middle">Aguardando amostras de rendimento…</text>`;
    }
    svg.innerHTML = out;
  }

  // ---------- eventos ----------
  $('btnLote').onclick = () => { $('erroLote').textContent = ''; $('erroMeta').textContent = ''; $('dlgLote').showModal(); };
  $('btnSim').onclick = () => $('dlgSim').showModal();
  $('btnEmerg').onclick = () => {
    if (ultimo?.emergencia) { toast('Emergência ativa. Use "Rearmar" no aviso superior.'); return; }
    if (confirm('Registrar acionamento de emergência? (apenas simulação — não é um circuito de segurança)')) enviar('emergencia');
  };
  $('formLote').addEventListener('submit', async (e) => {
    if (e.submitter?.value !== 'default') return;
    e.preventDefault();
    const f = new FormData($('formLote'));
    try {
      render(await api('/api/lote', 'POST', { produto: f.get('produto'), meta: Number(f.get('meta')) }));
      $('dlgLote').close(); toast('Lote iniciado');
    } catch (err) { $('erroLote').textContent = err.message; }
  });
  $('formMeta').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = new FormData($('formMeta'));
    try {
      render(await api('/api/meta', 'POST', { meta: Number(f.get('meta')), pin: f.get('pin') }));
      $('dlgLote').close(); toast('Meta alterada e registrada no histórico');
    } catch (err) { $('erroMeta').textContent = err.message; }
  });
  document.querySelectorAll('[data-acao]').forEach((el) =>
    el.addEventListener('click', () => enviar(el.dataset.acao, el.dataset.sensor)));

  // ---------- atualização automática ----------
  async function ciclo() {
    try { render(await api('/api/estado')); }
    catch { $('banner').className = 'banner aviso'; $('banner').textContent = 'Falha ao consultar o servidor — tentando novamente…'; $('banner').hidden = false; }
  }
  relogio(); setInterval(relogio, 1000);
  ciclo(); setInterval(ciclo, 1000);
})();
