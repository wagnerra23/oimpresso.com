// marketplaces-pedidos-page.jsx — Pedidos dos marketplaces com a Nuvemshop (ADR 0443, fatia e).
// Protótipo de 27/10/2026, fonte desta tela no shell. Estende a tela viva
// resources/js/Pages/Marketplaces/Pedidos.tsx (contas no topo + lista de pedidos): o bloco de contas
// ganha a loja Nuvemshop com botão de conectar, e a lista ganha a coluna Canal.
// 22/12/2026 (lote L7 da auditoria): estados do PT-01 e da conta (seletor "Estado da tela", que só
// existe no protótipo), selo de situação do PT-01 (ponto + texto, sem fundo), links com rótulo
// acessível e o painel lateral do pedido (OrderSheet, US-MKT-008). A chave "Enviar estoque para a
// loja" fica marcada como PROPOSTA: não há coluna nem US para ela (ADR 0443 fatia d), [W] decide.
// O HTML vai literal abaixo; o prototipo-html-page.jsx o monta numa shadow root.
// Para editar: dentro deste texto crase, ${ e barra invertida vão com barra na frente.
(window.PROTO_HTML = window.PROTO_HTML || {})["marketplaces-pedidos"] = `<title>Pedidos dos marketplaces</title>
<meta name="claude:viewport-fit-sides" content="cover">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
<style>
/* Tokens = .cockpit de prototipo-ui/design-system/colors_and_type.css (ADR 0438 · DS no git).
   Layout: PT-01 Lista — cabeçalho, bloco de contas, filtro, tabela e drawer. Dados de EXEMPLO. */
:root {
  --font-sans: "IBM Plex Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
  --font-mono: "IBM Plex Mono", ui-monospace, "SF Mono", Menlo, monospace;
  --bg: oklch(0.985 0.003 90); --bg-2: oklch(0.965 0.004 90); --surface: #ffffff;
  --border: oklch(0.90 0.004 90); --border-2: oklch(0.93 0.004 90);
  --text: oklch(0.22 0.01 80); --text-dim: oklch(0.50 0.01 80); --text-mute: oklch(0.555 0.01 80);
  --accent: oklch(0.55 0.15 295); --accent-soft: oklch(0.95 0.04 295); --accent-fg: #ffffff;
  --pos: oklch(0.50 0.12 150); --warn: oklch(0.56 0.12 70); --neg: oklch(0.55 0.18 25);
  --radius: 8px; --radius-sm: 6px;
}
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) {
  --bg: oklch(0.26 0.006 240); --bg-2: oklch(0.23 0.006 240); --surface: oklch(0.30 0.008 240);
  --border: oklch(0.34 0.008 240); --border-2: oklch(0.31 0.008 240);
  --text: oklch(0.94 0.005 90); --text-dim: oklch(0.72 0.005 90); --text-mute: oklch(0.67 0.005 90);
  --accent-soft: oklch(0.33 0.09 295); --pos: oklch(0.76 0.18 150); --warn: oklch(0.82 0.16 75);
  --neg: oklch(0.74 0.19 25); color-scheme: dark; } }
:root[data-theme="dark"] {
  --bg: oklch(0.26 0.006 240); --bg-2: oklch(0.23 0.006 240); --surface: oklch(0.30 0.008 240);
  --border: oklch(0.34 0.008 240); --border-2: oklch(0.31 0.008 240);
  --text: oklch(0.94 0.005 90); --text-dim: oklch(0.72 0.005 90); --text-mute: oklch(0.67 0.005 90);
  --accent-soft: oklch(0.33 0.09 295); --pos: oklch(0.76 0.18 150); --warn: oklch(0.82 0.16 75);
  --neg: oklch(0.74 0.19 25); color-scheme: dark; }
body { background: var(--bg); color: var(--text); font-family: var(--font-sans); font-size: 13px; margin: 0; }
[hidden] { display: none !important; }
.page { max-width: 1240px; margin: 0 auto; padding-block: 20px 40px;
  padding-left: max(16px, env(safe-area-inset-left, 0px)); padding-right: max(16px, env(safe-area-inset-right, 0px));
  display: grid; gap: 16px; }
.num { font-family: var(--font-mono); font-variant-numeric: tabular-nums; }
.proto { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 8px 12px; font-size: 12px;
  border: 1px dashed var(--border); border-radius: var(--radius); color: var(--text-dim); }
header.ph { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px;
  border-bottom: 1px solid var(--border); padding-bottom: 12px; }
.crumb { color: var(--text-mute); font-size: 12px; }
h1 { font-size: 20px; font-weight: 600; margin: 2px 0 0; }
h2 { font-size: 14px; font-weight: 600; margin: 0; }
h3 { font-size: 12px; font-weight: 600; margin: 0 0 6px; color: var(--text-dim); text-transform: uppercase; letter-spacing: .04em; }
.sub { color: var(--text-dim); font-size: 12px; margin: 2px 0 0; }
.acoes { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.btn { font: inherit; font-size: 12.5px; border: 1px solid var(--border); background: var(--surface); color: var(--text);
  border-radius: var(--radius-sm); padding: 6px 12px; cursor: pointer; min-height: 32px; }
.btn.primary { background: var(--accent); border-color: var(--accent); color: var(--accent-fg); font-weight: 500; }
.btn:disabled, select:disabled, .chave input:disabled { opacity: .55; cursor: not-allowed; }
.btn:focus-visible, select:focus-visible, input:focus-visible, .lnk:focus-visible, a:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); min-width: 0; }
.panel > .hd { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px;
  padding: 12px 14px; border-bottom: 1px solid var(--border-2); }
.contas { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; padding: 14px; }
.conta { border: 1px solid var(--border-2); border-radius: var(--radius); padding: 12px; display: grid; gap: 10px; }
.conta .topo { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.canal { font-weight: 600; }
.vend { color: var(--text-dim); font-size: 12px; }
/* Selo de situação = PT-01 (ponto + texto colorido, fundo transparente). Escolha do lote L7. */
.selo { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--text-dim); }
.selo::before { content: ""; width: 6px; height: 6px; border-radius: 999px; background: currentColor; }
.selo.ok { color: var(--pos); } .selo.warn { color: var(--warn); } .selo.neg { color: var(--neg); }
.tag { font-size: 11px; border: 1px dashed var(--warn); color: var(--warn); border-radius: var(--radius-sm); padding: 1px 6px; }
.linha { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; font-size: 12.5px; }
select { font: inherit; border: 1px solid var(--border); background: var(--surface); color: var(--text);
  border-radius: var(--radius-sm); padding: 5px 8px; min-width: 180px; min-height: 32px; }
.chave { display: inline-flex; align-items: center; gap: 8px; }
.chave input { width: 16px; height: 16px; accent-color: var(--accent); }
.dica { color: var(--text-mute); font-size: 11.5px; margin: 0; }
.aviso { font-size: 12px; margin: 0; color: var(--warn); }
.aviso.neg { color: var(--neg); }
.vazio { display: grid; justify-items: center; gap: 8px; padding: 32px 16px; text-align: center; }
.vazio p { margin: 0; color: var(--text-dim); max-width: 46ch; }
.sk { background: var(--bg-2); border-radius: var(--radius-sm); height: 12px; animation: pulsa 1.2s ease-in-out infinite; }
.sk.card { height: 96px; border-radius: var(--radius); }
@keyframes pulsa { 50% { opacity: .5; } }
@media (prefers-reduced-motion: reduce) { .sk { animation: none; } }
.filtro { display: flex; flex-wrap: wrap; gap: 6px; padding: 12px 14px; border-bottom: 1px solid var(--border-2); }
.filtro button { font: inherit; font-size: 12px; border: 1px solid var(--border); background: var(--surface); color: var(--text-dim);
  border-radius: 999px; padding: 4px 10px; cursor: pointer; min-height: 28px; }
.filtro button[aria-pressed="true"] { background: var(--accent-soft); border-color: transparent; color: var(--accent); font-weight: 500; }
.tabela { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
th, td { text-align: left; padding: 8px 14px; border-bottom: 1px solid var(--border-2); white-space: nowrap; }
th { color: var(--text-dim); font-weight: 500; font-size: 11.5px; text-transform: uppercase; letter-spacing: .04em; background: var(--bg-2); }
td.r, th.r { text-align: right; }
a, .lnk { color: var(--accent); text-decoration: none; }
a:hover, .lnk:hover { text-decoration: underline; }
.lnk { font: inherit; background: none; border: 0; padding: 0; cursor: pointer; }
.veu { position: fixed; inset: 0; background: oklch(0.2 0 0 / .35); }
.sheet { position: fixed; top: 0; right: 0; bottom: 0; width: min(760px, 100%); background: var(--surface);
  border-left: 1px solid var(--border); display: grid; grid-template-rows: auto 1fr auto; }
@media (max-width: 1100px) { .sheet { width: 100%; } }
.sheet > .hd, .sheet > .pe { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 14px 16px; }
.sheet > .hd { border-bottom: 1px solid var(--border-2); }
.sheet > .pe { border-top: 1px solid var(--border-2); }
.sheet .corpo { overflow: auto; padding: 16px; display: grid; gap: 18px; align-content: start; }
dl { display: grid; grid-template-columns: 140px 1fr; gap: 6px 12px; margin: 0; font-size: 12.5px; }
dt { color: var(--text-dim); } dd { margin: 0; }
ol.tempo { margin: 0; padding-left: 18px; display: grid; gap: 4px; font-size: 12.5px; }
</style>
<div class="page" data-estado="cheia">
  <div class="proto" role="group" aria-label="Controle do protótipo">
    <label for="estado">Estado da tela (só no protótipo):</label>
    <select id="estado">
      <option value="cheia">Com contas e pedidos</option><option value="vazio">Vazia (primeiro acesso)</option>
      <option value="carregando">Carregando</option><option value="erro">Erro ao carregar</option>
      <option value="sem-local">Conta sem local de venda</option><option value="expirada">Acesso da conta expirado</option>
      <option value="sem-permissao">Sem permissão de conectar</option><option value="desligada">Nuvemshop e NF-e desligadas</option>
    </select>
  </div>

  <header class="ph">
    <div>
      <div class="crumb">Vendas · Marketplaces</div>
      <h1>Pedidos dos marketplaces</h1>
      <p class="sub">Pedido pago vira venda no local escolhido em cada conta.</p>
    </div>
    <div class="acoes">
      <span class="dica" data-mostra="sem-permissao">Conectar contas pede a permissão "Conectar e desconectar contas".</span>
      <span class="dica" data-mostra="desligada">Nuvemshop desligada nesta empresa.</span>
      <button class="btn" data-trava="sem-permissao">Conectar Mercado Livre</button>
      <button class="btn primary" data-trava="sem-permissao desligada">Conectar Nuvemshop</button>
    </div>
  </header>

  <section class="panel" aria-labelledby="t-contas">
    <div class="hd"><h2 id="t-contas">Contas conectadas</h2><span class="dica" data-esconde="vazio carregando erro">2 contas</span></div>
    <div class="contas" data-mostra="carregando" aria-busy="true" aria-label="Carregando contas"><div class="sk card"></div><div class="sk card"></div></div>
    <div class="vazio" data-mostra="erro" role="alert">
      <p class="aviso neg">Não foi possível carregar as contas.</p><button class="btn">Tentar de novo</button>
    </div>
    <div class="vazio" data-mostra="vazio">
      <p>Nenhuma conta conectada. Conecte a conta do Mercado Livre ou a loja Nuvemshop para os pedidos pagos virarem venda.</p>
      <div class="acoes"><button class="btn">Conectar Mercado Livre</button><button class="btn primary">Conectar Nuvemshop</button></div>
    </div>
    <div class="contas" data-esconde="vazio carregando erro">
      <article class="conta">
        <div class="topo"><div><div class="canal">Mercado Livre</div><div class="vend">Vendedor 7001</div></div>
          <span class="selo ok" data-esconde="expirada">Conectada</span><span class="selo neg" data-mostra="expirada">Acesso expirado</span></div>
        <div class="linha"><span>Local de venda</span>
          <select aria-label="Local de venda da conta 7001" data-trava="sem-permissao"><option>Loja Centro</option><option>Depósito</option></select></div>
        <div class="linha" data-mostra="expirada">
          <p class="aviso neg">Pedidos novos desta conta não chegam até você reconectar.</p>
          <button class="btn primary" data-trava="sem-permissao">Reconectar</button>
        </div>
        <p class="dica" data-esconde="expirada">O estoque do Mercado Livre ainda é ajustado no anúncio.</p>
      </article>
      <article class="conta" data-esconde="desligada">
        <div class="topo"><div><div class="canal">Nuvemshop</div><div class="vend">Loja 817495</div></div>
          <span class="selo ok" data-esconde="sem-local">Conectada</span><span class="selo warn" data-mostra="sem-local">Sem local de venda</span></div>
        <div class="linha"><span>Local de venda</span>
          <select aria-label="Local de venda da loja 817495" data-trava="sem-permissao">
            <option data-mostra="sem-local">Escolha o local</option><option>Loja Centro</option><option>Depósito</option></select></div>
        <p class="aviso" data-mostra="sem-local">Pedidos pagos desta loja não viram venda até você escolher o local.</p>
        <div class="linha">
          <label class="chave"><input type="checkbox" disabled> Enviar estoque para a loja</label>
          <span class="tag" title="Não existe no código nem no SPEC (ADR 0443 fatia d)">Proposta · [W] decide</span>
        </div>
      </article>
      <article class="conta" data-mostra="desligada">
        <div class="topo"><div class="canal">Nuvemshop</div><span class="selo">Desligada</span></div>
        <p class="dica">A integração Nuvemshop está desligada nesta empresa. Os pedidos da loja não entram até ela ser ligada.</p>
      </article>
    </div>
  </section>

  <section class="panel" aria-labelledby="t-pedidos">
    <div class="hd"><h2 id="t-pedidos">Pedidos</h2></div>
    <div class="filtro" role="group" aria-label="Filtrar pedidos" data-esconde="vazio carregando erro">
      <button aria-pressed="true">Todos</button><button aria-pressed="false">Sem venda</button><button aria-pressed="false">Com venda</button>
      <button aria-pressed="false">Mercado Livre</button><button aria-pressed="false">Nuvemshop</button>
    </div>
    <div class="vazio" data-mostra="carregando" aria-busy="true" aria-label="Carregando pedidos">
      <div class="sk" style="width:100%"></div><div class="sk" style="width:100%"></div><div class="sk" style="width:100%"></div>
    </div>
    <div class="vazio" data-mostra="erro" role="alert">
      <p class="aviso neg">Não foi possível carregar os pedidos.</p><button class="btn">Tentar de novo</button>
    </div>
    <div class="vazio" data-mostra="vazio"><p>Ainda não há pedidos. Eles chegam sozinhos depois que uma conta é conectada.</p></div>
    <div class="tabela" data-esconde="vazio carregando erro">
      <table>
        <caption hidden>Pedidos recebidos dos marketplaces</caption>
        <thead><tr><th>Pedido</th><th>Canal</th><th>Data</th><th>Situação</th><th class="r">Total</th><th>Venda</th></tr></thead>
        <tbody>
          <tr><td class="num"><button class="lnk num" data-abre="306" aria-haspopup="dialog" aria-label="Abrir pedido 306">306</button></td><td>Nuvemshop</td><td class="num">27/10 10:05</td>
            <td><span class="selo ok">Pago</span></td><td class="r num">105,00</td><td><a href="#" aria-label="Ver venda 4512">#4512</a></td></tr>
          <tr><td class="num"><button class="lnk num" data-abre="2000009871" aria-haspopup="dialog" aria-label="Abrir pedido 2000009871">2000009871</button></td><td>Mercado Livre</td><td class="num">27/10 09:40</td>
            <td><span class="selo ok">Pago</span></td><td class="r num">99,80</td><td><a href="#" aria-label="Ver venda 4511">#4511</a></td></tr>
          <tr><td class="num"><button class="lnk num" data-abre="305" aria-haspopup="dialog" aria-label="Abrir pedido 305">305</button></td><td>Nuvemshop</td><td class="num">27/10 08:12</td>
            <td><span class="selo warn">Aguardando pagamento</span></td><td class="r num">48,90</td><td class="dica">—</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <div class="veu" data-fecha hidden></div>
  <aside class="sheet" id="pedido" role="dialog" aria-modal="true" aria-labelledby="t-pedido" hidden>
    <div class="hd">
      <div><div class="crumb">Nuvemshop · 27/10 10:05 · exemplo, o mesmo em toda linha</div><h2 id="t-pedido">Pedido <span class="num" id="num-pedido">306</span></h2></div>
      <div class="acoes"><span class="selo ok">Pago</span><button class="btn" data-fecha aria-label="Fechar o pedido">Fechar</button></div>
    </div>
    <div class="corpo">
      <section><h3>Itens</h3>
        <table><thead><tr><th>Produto</th><th class="r">Qtd.</th><th class="r">Preço</th></tr></thead><tbody>
          <tr><td>Camiseta básica M (exemplo)</td><td class="r num">2</td><td class="r num">40,00</td></tr>
          <tr><td>Frete</td><td class="r num">1</td><td class="r num">25,00</td></tr>
        </tbody></table></section>
      <section><h3>Comprador</h3>
        <dl><dt>Nome</dt><dd>Comprador Exemplo</dd><dt>UF</dt><dd>SC</dd><dt>Documento</dt><dd class="num">•••.•••.123-••</dd></dl>
        <p class="dica">Só o necessário para identificar a venda (LGPD). Endereço completo fica na etiqueta de envio.</p></section>
      <section><h3>Envio</h3>
        <dl><dt>Modo</dt><dd>Envio da loja (exemplo)</dd><dt>Rastreio</dt><dd class="dica">Ainda não enviado</dd></dl></section>
      <section><h3>Linha do tempo</h3>
        <ol class="tempo"><li><span class="num">10:05</span> Pedido recebido da loja</li><li><span class="num">10:06</span> Pagamento confirmado</li>
          <li><span class="num">10:07</span> Venda <a href="#" aria-label="Ver venda 4512">#4512</a> criada na Loja Centro</li></ol></section>
      <section><h3>Nota fiscal</h3>
        <p class="dica">A NF-e automática está desligada nesta empresa. A nota sai pela venda, como hoje.</p></section>
      <section><h3>Disputa</h3><p class="dica">Sem disputa aberta.</p></section>
    </div>
    <div class="pe"><span class="dica">Ações em lote (NF-e, etiqueta, marcar enviado) ficam para depois (US-MKT-008).</span>
      <a class="btn" href="#" aria-label="Ver venda 4512">Ver venda</a></div>
  </aside>
</div>
<script>
var pagina = document.querySelector(".page");
function aplica(estado) {
  pagina.setAttribute("data-estado", estado);
  document.querySelectorAll("[data-mostra]").forEach(function (el) { el.hidden = el.getAttribute("data-mostra").split(" ").indexOf(estado) < 0; });
  document.querySelectorAll("[data-esconde]").forEach(function (el) { el.hidden = el.getAttribute("data-esconde").split(" ").indexOf(estado) >= 0; });
  document.querySelectorAll("[data-trava]").forEach(function (el) { el.disabled = el.getAttribute("data-trava").split(" ").indexOf(estado) >= 0; });
}
var sheet = document.getElementById("pedido"), veu = document.querySelector(".veu"), origem = null;
function fecha() { sheet.hidden = true; veu.hidden = true; if (origem) origem.focus(); }
document.getElementById("estado").addEventListener("change", function (e) { aplica(e.target.value); });
document.querySelectorAll("[data-abre]").forEach(function (b) {
  b.addEventListener("click", function () {
    origem = b;
    sheet.hidden = false; veu.hidden = false; sheet.querySelector("[data-fecha]").focus();
  });
});
document.querySelectorAll("[data-fecha]").forEach(function (b) { b.addEventListener("click", fecha); });
sheet.addEventListener("keydown", function (e) { if (e.key === "Escape") fecha(); });
aplica("cheia");
</script>
`;
