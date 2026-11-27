<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Transpallet — Monitoramento de Paletização</title>
  <link rel="stylesheet" href="{{ asset('css/transpallet.css') }}">
</head>
<body>
<div class="app">

  <header class="topbar">
    <div class="brand">
      <svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true"><path d="M4 12l12-6 12 6-12 6z" fill="#e0a458"/><path d="M4 12v10l12 6V18z" fill="#c78a3c"/><path d="M28 12v10l-12 6V18z" fill="#a8702c"/><path d="M4 12L1 7l9-3 6 2zM28 12l3-5-9-3-6 2z" fill="#d9a35e"/></svg>
      <span>Transpallet</span>
    </div>
    <div class="top-actions">
      <button class="btn" id="btnLote">Configurar lote</button>
      <button class="btn ghost" id="btnSim">Simulação</button>
      <button class="btn-emerg" id="btnEmerg" title="Elemento visual do protótipo. Não substitui o circuito de segurança por hardware.">
        <svg viewBox="0 0 24 24" width="16" height="16"><path d="M12 3l10 18H2z" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 10v5M12 18v.5" stroke="currentColor" stroke-width="2"/></svg>
        <span id="emergTxt">Emergência</span>
      </button>
      <div class="clock"><b id="hora">--:--</b><small id="data">--/--/----</small></div>
    </div>
  </header>

  <div id="banner" class="banner" hidden></div>

  <main class="grid">
    <section class="col-left">
      <article class="panel status" id="painelStatus">
        <div class="ph"><i class="dot" id="dotStatus"></i> Status do Sistema <span class="signal" id="signal"><s></s><s></s><s></s><s></s></span></div>
        <div class="status-txt" id="statusTxt">—</div>
        <div class="muted" id="statusMotivo"></div>
      </article>

      <article class="panel">
        <div class="ph">↗ Rendimento</div>
        <div class="big"><span id="rend">—</span><small id="rendDelta"></small></div>
        <div class="bar"><i id="rendBar"></i></div>
      </article>

      <article class="panel">
        <div class="ph">▣ Produção Atual</div>
        <div class="big"><span id="prod">0 / 0</span></div>
        <div class="bar"><i id="progBar"></i></div>
        <div class="row"><span class="muted">Restante: <b id="restante">0</b></span><b id="progTxt">0%</b></div>
        <div class="row"><span class="muted">Paletes concluídos: <b id="paletes">0</b></span></div>
      </article>
    </section>

    <section class="panel center">
      <div class="ph">▢ Processo de Paletização
        <span id="badgePalete" class="badge" hidden>PALETE COMPLETO</span>
        <span class="muted right" id="paleteInfo"></span>
      </div>
      <div class="process-flow" aria-label="Fluxo do processo">
        <div id="stageEsteira" class="process-step active"><span>1</span><b>Esteira</b><small>Recebendo caixa</small></div>
        <i></i>
        <div id="stageRobo" class="process-step"><span>2</span><b>Robô</b><small>Aguardando</small></div>
        <i></i>
        <div id="stagePalete" class="process-step"><span>3</span><b>Palete</b><small>Montando</small></div>
      </div>
      <svg id="cena" class="cena" viewBox="0 0 640 340" preserveAspectRatio="xMidYMid meet" aria-label="Esteira, robô e palete">
        <defs>
          <linearGradient id="gFloor" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#303844"/><stop offset="1" stop-color="#181c23"/></linearGradient>
          <linearGradient id="gSteel" x1="0" x2="1"><stop offset="0" stop-color="#697587"/><stop offset="1" stop-color="#35404d"/></linearGradient>
          <filter id="shadow"><feDropShadow dx="0" dy="5" stdDeviation="5" flood-opacity=".35"/></filter>
        </defs>
        <rect x="0" y="0" width="640" height="340" rx="8" fill="#1a1f26"/>
        <polygon points="0,250 640,250 640,340 0,340" fill="url(#gFloor)"/>
        <g opacity=".25" stroke="#596273">
          <line x1="0" y1="280" x2="640" y2="280"/><line x1="0" y1="310" x2="640" y2="310"/>
          <line x1="80" y1="250" x2="80" y2="340"/><line x1="160" y1="250" x2="160" y2="340"/><line x1="240" y1="250" x2="240" y2="340"/><line x1="320" y1="250" x2="320" y2="340"/><line x1="400" y1="250" x2="400" y2="340"/><line x1="480" y1="250" x2="480" y2="340"/><line x1="560" y1="250" x2="560" y2="340"/>
        </g>

        <!-- esteira -->
        <g id="esteira">
          <polygon points="20,205 340,205 340,238 20,238" fill="#313945" stroke="#697587" stroke-width="2"/>
          <polygon points="20,238 340,238 354,252 34,252" fill="#20252d"/>
          <g stroke="#5e6978" stroke-width="3">
            <line x1="65" y1="208" x2="65" y2="238"/><line x1="105" y1="208" x2="105" y2="238"/><line x1="145" y1="208" x2="145" y2="238"/><line x1="185" y1="208" x2="185" y2="238"/><line x1="225" y1="208" x2="225" y2="238"/><line x1="265" y1="208" x2="265" y2="238"/><line x1="305" y1="208" x2="305" y2="238"/>
          </g>
          <g id="caixaEmTransito" class="caixa-em-transito">
            <polygon points="320,166 358,166 358,204 320,204" fill="#c98f4a" stroke="#e5b86e" stroke-width="1.5"/>
            <polygon points="320,166 334,154 372,154 358,166" fill="#e3b172" stroke="#b17b3b"/>
            <polygon points="358,166 372,154 372,192 358,204" fill="#a8702c"/>
          </g>
          <rect x="20" y="252" width="334" height="12" rx="5" fill="#11151a"/>
        </g>

        <!-- proteções industriais -->
        <g stroke="#d5ad28" stroke-width="5"><line x1="366" y1="142" x2="366" y2="252"/><line x1="366" y1="142" x2="600" y2="142"/><line x1="600" y1="142" x2="600" y2="252"/></g>

        <!-- robô -->
        <g id="robo" filter="url(#shadow)">
          <rect x="284" y="238" width="86" height="26" rx="5" fill="url(#gSteel)" stroke="#8994a3"/>
          <rect x="309" y="226" width="36" height="18" rx="4" fill="#596574"/>
          <circle cx="327" cy="222" r="17" fill="#7f8997" stroke="#b1bac6" stroke-width="3"/>
          <line id="braco1" x1="327" y1="222" x2="350" y2="148" stroke="#aeb7c4" stroke-width="16" stroke-linecap="round"/>
          <circle cx="350" cy="148" r="12" fill="#697587" stroke="#c2c9d2" stroke-width="3"/>
          <g id="bracoSuperior">
            <line id="braco2" x1="350" y1="148" x2="430" y2="126" stroke="#c2c9d2" stroke-width="13" stroke-linecap="round"/>
            <circle cx="430" cy="126" r="9" fill="#eef1f5" stroke="#9aa4b2" stroke-width="3"/>
            <g id="garra">
              <rect x="428" y="132" width="28" height="8" rx="3" fill="#596574"/>
              <rect id="dedoEsquerdo" x="426" y="138" width="6" height="25" rx="2" fill="#596574"/>
              <rect id="dedoDireito" x="452" y="138" width="6" height="25" rx="2" fill="#596574"/>
              <circle cx="429" cy="163" r="3" fill="#22c55e"/><circle cx="455" cy="163" r="3" fill="#22c55e"/>
              <g id="caixaNaGarra" style="display:none">
                <polygon points="432,166 446,162 460,166 446,171" fill="#e3b172"/>
                <polygon points="432,166 446,171 446,185 432,180" fill="#c98f4a"/>
                <polygon points="446,171 460,166 460,180 446,185" fill="#a8702c"/>
              </g>
            </g>
          </g>
        </g>

        <!-- base e caixas do palete -->
        <g id="paleteMontado">
          <polygon points="430,278 502,314 598,290 526,254" fill="#382716" stroke="#80633a" stroke-width="2"/>
          <polygon points="430,278 502,314 502,326 430,290" fill="#24190f"/>
          <polygon points="502,314 598,290 598,302 502,326" fill="#4a351d"/>
          <g id="gradePalete" opacity=".28" stroke="#c6a56c" stroke-width="1">
            <line x1="454" y1="290" x2="526" y2="266"/><line x1="478" y1="302" x2="574" y2="278"/><line x1="478" y1="266" x2="550" y2="302"/><line x1="502" y1="254" x2="574" y2="290"/>
          </g>
          <g id="paleteCaixas"></g>
        </g>

        <g id="cenaLegenda" opacity="0">
          <rect x="238" y="15" width="164" height="28" rx="14" fill="#11151a" stroke="#3a414d"/>
          <text id="cenaLegendaTxt" x="320" y="34" text-anchor="middle" fill="#e8eaee" font-size="12" font-weight="700">PROCESSO EM OPERAÇÃO</text>
        </g>
      </svg>
    </section>

    <section class="col-right">
      <article class="panel">
        <div class="ph">▢ Informações do Lote</div>
        <dl class="kv">
          <dt>Lote Atual</dt><dd id="iLote" class="strong">—</dd>
          <dt>Produto</dt><dd id="iProd">—</dd>
          <dt>Meta</dt><dd id="iMeta">—</dd>
          <dt>Início do Lote</dt><dd id="iInicio">—</dd>
        </dl>
      </article>
      <article class="panel grow">
        <div class="ph">◷ Últimas Atividades</div>
        <ul class="timeline" id="atividades"></ul>
      </article>
    </section>

    <section class="bottom">
      <article class="panel">
        <div class="ph">▥ Rendimento ao Longo do Tempo</div>
        <svg id="grafico" viewBox="0 0 560 100" preserveAspectRatio="xMidYMid meet"></svg>
      </article>
      <article class="panel">
        <div class="ph">◉ Sensores</div>
        <ul class="sensores" id="sensores"></ul>
      </article>
      <article class="panel">
        <div class="ph">⛓ Conexão CLP</div>
        <div class="conn"><i class="dot" id="dotClp"></i> <b id="clpTxt">Online</b></div>
        <div class="ph second">⚙ Modo</div>
        <div class="conn"><span class="play">▶</span> <b id="modoTxt">Produção</b></div>
      </article>
    </section>
  </main>
</div>

<dialog id="dlgLote">
  <form method="dialog" id="formLote">
    <h2>Configurar lote</h2>
    <label>Produto <input name="produto" value="Produto A" required maxlength="60"></label>
    <label>Meta de caixas do lote <input name="meta" type="number" min="1" step="1" required placeholder="ex.: 350"></label>
    <p class="muted">A meta pertence ao lote e não à capacidade de um palete. Um lote pode ocupar vários paletes.</p>
    <p class="erro" id="erroLote"></p>
    <div class="dlg-actions"><button class="btn ghost" value="cancel" formnovalidate>Cancelar</button><button class="btn" id="okLote" value="default">Iniciar lote</button></div>
  </form>
  <hr>
  <form id="formMeta">
    <h3>Alterar meta do lote ativo</h3>
    <label>Nova meta <input name="meta" type="number" min="1" step="1" required></label>
    <label>PIN do usuário autorizado <input name="pin" type="password" required autocomplete="off"></label>
    <p class="erro" id="erroMeta"></p>
    <div class="dlg-actions"><button class="btn ghost" type="submit">Registrar alteração</button></div>
  </form>
</dialog>

<dialog id="dlgSim">
  <h2>Simulação do processo</h2>
  <p class="muted">Dados simulados. Use para demonstrar paradas, falhas e alertas.</p>
  <div class="sim-grid">
    <button class="btn" data-acao="pausar">Pausar</button>
    <button class="btn" data-acao="retomar">Retomar</button>
    <button class="btn" data-acao="falha" data-sensor="entrada">Falha: entrada</button>
    <button class="btn" data-acao="falha" data-sensor="saida">Falha: saída</button>
    <button class="btn" data-acao="falha" data-sensor="altura">Falha: altura</button>
    <button class="btn" data-acao="clp">Alternar CLP</button>
    <button class="btn" data-acao="auto" id="btnAuto">Falhas aleatórias</button>
    <button class="btn" data-acao="rearmar">Rearmar sistema</button>
  </div>
  <div class="dlg-actions"><button class="btn ghost" onclick="document.getElementById('dlgSim').close()">Fechar</button></div>
</dialog>

<div id="toast" class="toast" hidden></div>
<script src="{{ asset('js/transpallet.js') }}"></script>
</body>
</html>
