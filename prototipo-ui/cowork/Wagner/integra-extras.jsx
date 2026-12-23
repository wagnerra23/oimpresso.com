// integra-extras.jsx — WooCommerce (Modules/Woocommerce) e Restaurante (restaurant/table +
// service staff). Onda 5 (paridade com o main, lido 2026-08-22, tree 6a8e45998ee5):
//   · a navegação viva do módulo tem só duas telas próprias — Log de sincronização e
//     Configurações da API (layouts/nav.blade.php); o resto vive no index (Sincronizar
//     produtos "todos"/"só novos", Sincronizar pedidos, mapa de impostos, configurações de
//     produto/pedido/webhook, redefinir sincronizados, auto sync).
//   · sync_log.blade.php: Data · Tipo de sincronização · Operação · Sincronizado por ·
//     Registros, com linha expansível de detalhes.
//   · status de pedido do Woo (lang.php): pending · processing · on-hold · completed ·
//     cancelled · refunded · failed · shipped, cada um mapeado para um status de venda do POS.
//   · erros do vivo têm forma fixa: "ERRO:IGNORADO: pedido #N ignorado porque …".
//   · restaurant/table/index: Mesa · Local do negócio · Descrição · Ação (ação por último),
//     permissão única `access_tables`.
// Refino: (1) coerência — o log conta a MESMA sincronização dos produtos, o pedido da loja
// aponta a venda de origem online, e a ocupação da mesa é derivada de quem está em atendimento
// no mesmo local; (2) drawer PT-02 com ação que muda estado (vincular SKU, reenviar, abrir e
// encerrar atendimento); (3) teclado j/k · ↵ · / · d.
// Expõe window.WooCommercePage e window.RestauranteExtrasPage.
(() => {
const { useState, useRef } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const UI = () => window.PBUI || {};
const MP = () => window.ModuloPadrao || {};
const CU = () => window.CatchupUI || {};
const Ic = ({ name, size = 14 }) => { const F = (window.I || {})[name]; return F ? <F size={size} /> : null; };
const brl = (n) => "R$ " + Number(n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// ─────────── WooCommerce ───────────
const PRODUTOS0 = [
  { id: 1, sku: "PRD-0001", nome: "Lona 380g impressa", woo: "#1042", preco: 55, estoque: 1240, sync: "ok", quando: "22/08 09:40" },
  { id: 2, sku: "PRD-0004", nome: "Cartão de visita 1.000 un", woo: "#1051", preco: 149.8, estoque: null, sync: "ok", quando: "22/08 09:40" },
  { id: 3, sku: "PRD-0009", nome: "Adesivo de recorte", woo: "—", preco: 39.5, estoque: 418, sync: "pendente", quando: "—" },
  { id: 4, sku: "PRD-0010", nome: "Banner 440g com bastão", woo: "#0998", preco: 75, estoque: 0, sync: "erro", quando: "21/08 18:12" },
  { id: 5, sku: "PRD-0021", nome: "Serviço de instalação (hora)", woo: "—", preco: 120, estoque: null, sync: "desativado", quando: "—" },
];
const MOTIVO = {
  pendente: "Sem vínculo na loja: o SKU ainda não existe no catálogo do WooCommerce. Enquanto não casa, preço e estoque não sobem.",
  erro: "A loja recusou o envio: o produto está inativo no catálogo do ERP. Reative ou tire da fila de sincronização.",
  ok: "Preço e estoque enviados na última execução — a loja confirmou o recebimento.",
  desativado: "Fora da fila: a ficha do produto está marcada \"não sincronizar com o WooCommerce\" — serviço sem estoque não vai pra loja.",
  tirado: "Fora da fila: foi tirado da sincronização nesta tela. Continua no catálogo do ERP e na loja como estava; só deixa de ser atualizado.",
};
// Status de pedido do Woo e o equivalente que a venda recebe no ERP (order_sync_settings).
const WOO_STATUS = {
  pending: { l: "Pendente", erp: "Rascunho" }, processing: { l: "Processando", erp: "Finalizada" },
  "on-hold": { l: "Em espera", erp: "Rascunho" }, completed: { l: "Concluído", erp: "Finalizada" },
  cancelled: { l: "Cancelado", erp: "Cancelada" }, refunded: { l: "Reembolsado", erp: "Devolução" },
  failed: { l: "Falhou", erp: "Rascunho" }, shipped: { l: "Enviado", erp: "Finalizada · enviado" },
};
const pedidosLoja = () => (window.VENDAS_MOCK || []).filter((v) => v && v.source === "online").map((v, i) => {
  const st = v.total_paid >= v.final_total ? "completed" : v.total_paid > 0 ? "processing" : "pending";
  return {
    id: v.id, woo: "#" + (3391 - i * 3), data: v.dia + "/2026 " + v.hora, cli: v.cli,
    itens: String(v.items_summary || "").split("+").length, resumo: v.items_summary,
    total: v.final_total, pago: v.total_paid, venda: v.invoice_no, st,
    status: WOO_STATUS[st].l, erp: WOO_STATUS[st].erp,
  };
});
// Mapa de impostos (taxes[id_erp] = id_loja; vazio = nenhuma). As taxas da loja vêm da API dela,
// lidas só quando o mapa abre — o painel não chama a loja ao abrir (charter do Painel).
const TAXAS_ERP = [
  { id: 1, nome: "ICMS 17%", aliquota: 17, loja: "2" },
  { id: 2, nome: "ICMS 12%", aliquota: 12, loja: "" },
  { id: 3, nome: "Isento", aliquota: 0, loja: "5" },
];
const TAXAS_LOJA = [{ id: "2", nome: "Padrão (17%)" }, { id: "3", nome: "Reduzida (12%)" }, { id: "5", nome: "Taxa zero" }];
// Estado fora do componente (aba/rota remonta a página): um SKU vinculado continua vinculado.
const WOO_STORE = { produtos: PRODUTOS0, taxas: TAXAS_ERP, ultimas: { categorias: "22/08 09:38", produtos: "22/08 09:40", pedidos: "22/08 09:40" } };
const plural = (n, um, muitos) => n + " " + (n === 1 ? um : muitos);

// Estados simulados (Tweaks do app.jsx): estado = dados · vazio · carregando · erro-conexao ·
// credencial · webhook-falhou; papel = admin · operador (sem Configuração) · sem-acesso;
// pacote = woocommerce_module na assinatura da empresa.
function WooCommercePage({ estado = "dados", papel = "admin", pacote = true }) {
  const M = MP();
  const { Widget, Fld, Sel, Kebab } = UI();
  const { Alert, StatusBadge, Skeleton, Progress } = DS();
  const Vazio = (window.AcessosDS || {}).Vazio;
  const vazio = estado === "vazio", carregando = estado === "carregando";
  const falhaLoja = estado === "erro-conexao" || estado === "credencial";
  const { Grade, Toolbar, Kpis, Painel, Def, Itens, useNav } = CU();
  const [, tick] = useState(0);
  const produtos = vazio ? [] : WOO_STORE.produtos;
  const setProdutos = (fn) => { WOO_STORE.produtos = fn(WOO_STORE.produtos); tick((t) => t + 1); };
  const [aba, setAba] = useState("produtos");
  const [busca, setBusca] = useState("");
  const [densa, setDensa] = useState(false);
  const [sel, setSel] = useState(null);
  const [cfg, setCfg] = useState({ url: "https://loja.oimpresso.com.br", auto: "A cada hora", local: "Matriz" });
  const [avisoNode, avisar] = M.useAviso ? M.useAviso() : [null, () => {}];
  const boxRef = useRef(null), buscaRef = useRef(null);
  if (useNav) useNav(boxRef, buscaRef, setDensa);
  const fechar = () => setSel(null);
  // Um nome por estado, igual no selo, no KPI, na coluna e no log.
  const ROTULO = { ok: "Sincronizado", pendente: "Pendente de vínculo", erro: "Com erro", desativado: "Fora da fila" };
  const selo = (s) => { const l = ROTULO[s] || s; return StatusBadge ? <StatusBadge kind="documento" value={l} /> : l; };
  // Execução do log tem rótulo próprio: "Sincronizado" é de produto, não de execução.
  const seloExec = (r) => { const l = r === "erro" ? "Concluída com recusas" : "Concluída"; return StatusBadge ? <StatusBadge kind="documento" value={l} /> : l; };
  const [desfazer, setDesfazer] = useState(null);
  const [logAberto, setLogAberto] = useState(null);
  const Confirm = (window.AcessosDS || {}).Confirm;
  const [rodando, setRodando] = useState(null);
  const [progresso, setProgresso] = useState(null);
  const [reiniciar, setReiniciar] = useState(null);
  const [certeza, setCerteza] = useState(false);
  const [mapaAberto, setMapaAberto] = useState(false);
  const [mapa, setMapa] = useState(null);
  const ultimas = WOO_STORE.ultimas;
  // Sincronizar = os mesmos endpoints da tela viva (sync-categories · sync-products em páginas · sync-orders).
  // Produtos sobem em páginas de 100 (sync-products): o progresso conta página a página.
  const sincronizar = (qual, msg) => {
    const paginas = qual === "todos" ? 4 : 1;
    setRodando(qual); setProgresso({ pag: 0, de: paginas });
    let pag = 0;
    const passo = () => {
      pag += 1; setProgresso({ pag, de: paginas });
      if (pag < paginas) { setTimeout(passo, 700); return; }
      WOO_STORE.ultimas = { ...WOO_STORE.ultimas, [qual === "novos" || qual === "todos" ? "produtos" : qual]: agora };
      setRodando(null); setProgresso(null); avisar(msg, "ok");
    };
    setTimeout(passo, 700);
  };
  const ROTULO_SYNC = { categorias: "categorias", novos: "produtos novos", todos: "todos os produtos", pedidos: "pedidos" };
  const confirmarReinicio = () => {
    const q = reiniciar; setReiniciar(null); setCerteza(false);
    if (q === "produtos") setProdutos((L) => L.map((x) => x.sync === "desativado" ? x : { ...x, woo: "—", sync: "pendente", quando: "—" }));
    avisar(q === "produtos" ? "Vínculo dos produtos apagado no ERP — a próxima sincronização cria tudo de novo na loja." : "Vínculo das categorias apagado no ERP — a próxima sincronização cria as categorias de novo.", "warn");
  };
  const abrirMapa = () => { setMapaAberto(true); setMapa(null); setTimeout(() => setMapa(Object.fromEntries(WOO_STORE.taxas.map((t) => [t.id, t.loja]))), 500); };
  const salvarMapa = () => {
    WOO_STORE.taxas = WOO_STORE.taxas.map((t) => ({ ...t, loja: mapa[t.id] || "" }));
    setMapaAberto(false); avisar("Mapa de impostos salvo — vale para o próximo envio de produtos.", "ok");
  };
  const casa = (s) => !busca || String(s).toLowerCase().includes(busca.toLowerCase());
  const conta = produtos.reduce((a, p) => { a[p.sync] = (a[p.sync] || 0) + 1; return a; }, {});
  const agora = "22/08 " + new Date().toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });

  const vincular = (p) => {
    const novo = "#" + (1100 + p.id);
    setProdutos((L) => L.map((x) => x.id === p.id ? { ...x, woo: novo, sync: "ok", quando: agora } : x));
    fechar(); avisar(p.sku + " vinculado a " + novo + " — preço e estoque subiram nesta execução.", "ok");
  };
  const reenviar = (p) => {
    setProdutos((L) => L.map((x) => x.id === p.id ? { ...x, sync: "ok", quando: agora } : x));
    fechar(); avisar(p.sku + " reenviado — a loja aceitou.", "ok");
  };
  const tirarDaFila = (p) => {
    setProdutos((L) => L.map((x) => x.id === p.id ? { ...x, sync: "desativado", antes: x.sync } : x));
    fechar(); setDesfazer(p);
  };
  const voltarParaFila = (p) => {
    setProdutos((L) => L.map((x) => x.id === p.id ? { ...x, sync: x.antes || "pendente", antes: undefined } : x));
    fechar(); setDesfazer(null); avisar(p.sku + " voltou para a fila de sincronização.", "ok");
  };

  // O log descreve a execução dos produtos acima: as duas abas nunca contam diferente.
  const log = () => {
    const partes = [plural(conta.ok || 0, "produto enviado", "produtos enviados")];
    if (conta.pendente) partes.push(plural(conta.pendente, "pendente de vínculo", "pendentes de vínculo"));
    if (conta.erro) partes.push(plural(conta.erro, "recusado pela loja", "recusados pela loja"));
    if (conta.desativado) partes.push(plural(conta.desativado, "fora da fila", "fora da fila"));
    if (vazio) return [];
    const ped = pedidosLoja();
    const webhook = estado === "webhook-falhou" ? [{ id: 4, quando: "22/08/2026 10:05", tipo: "Webhook de pedido", op: "Criado", quem: "Loja (webhook)", regs: "1 registro", r: "erro", det: "ERRO: o pedido #3394 chegou pelo webhook, mas a assinatura não conferiu com o segredo salvo. O pedido não entrou; a próxima sincronização de pedidos o importa." }] : [];
    return [...webhook,
      { id: 1, quando: "22/08/2026 09:40", tipo: "Produtos", op: "Atualizado", quem: "Sincronização automática (cron)", regs: plural(conta.ok || 0, "registro", "registros"), r: conta.erro ? "erro" : "ok", det: partes.join(" · ") },
      { id: 2, quando: "22/08/2026 09:40", tipo: "Pedidos", op: "Criado", quem: "Sincronização automática (cron)", regs: plural(ped.length, "registro", "registros"), r: "ok", det: ped.map((p) => p.woo + " → " + p.venda + " (" + p.status + ")").join(" · ") },
      { id: 3, quando: "21/08/2026 18:12", tipo: "Produtos", op: "Atualizado", quem: "Renata Alves", regs: "1 registro", r: "erro", det: "ERRO:IGNORADO: PRD-0010 ignorado porque o produto está inativo no catálogo do ERP." },
    ];
  };

  const colsProd = [
    { key: "acao", label: "Ação", width: 84, resizable: false },
    { key: "sku", label: "SKU", width: 124, mono: true },
    { key: "nome", label: "Produto", width: 226 },
    { key: "woo", label: "ID na loja", width: 116, mono: true },
    { key: "preco", label: "Preço", width: 124, align: "right", mono: true },
    { key: "estoque", label: "Estoque enviado", width: 148, align: "right", mono: true },
    { key: "sync", label: "Situação", width: 146 },
    { key: "quando", label: "Última sincronização", width: 172, mono: true },
    { key: "fila", label: "Na fila de sincronização", width: 190 },
  ];
  const colsPed = [
    { key: "woo", label: "Pedido na loja", width: 136, mono: true },
    { key: "data", label: "Data", width: 156, mono: true },
    { key: "cli", label: "Cliente", width: 200 },
    { key: "itens", label: "Itens", width: 84, align: "right", mono: true },
    { key: "total", label: "Total", width: 136, align: "right", mono: true },
    { key: "status", label: "Status na loja", width: 160 },
    { key: "erp", label: "Equivalente no ERP", width: 178 },
    { key: "venda", label: "Venda no ERP", width: 152, mono: true },
  ];

  const painel = () => {
    if (!sel || !Painel) return null;
    if (sel.k === "prod") {
      const p = sel.d;
      return <Painel aberto onClose={fechar} titulo={p.nome} sub={p.sku + (p.woo !== "—" ? " · loja " + p.woo : " · sem vínculo")} badge={selo(p.sync)} largura={500}
        secoes={[
          { t: "Produto", c: <Def pares={[["SKU", p.sku], ["ID na loja", p.woo], ["Preço enviado", brl(p.preco)], ["Estoque enviado", p.estoque == null ? "não controla estoque" : p.estoque + " un"], ["Local do estoque", cfg.local], ["Última sincronização", p.quando]]} /> },
          { t: "Situação", c: <p className="cu-nota">{p.sync === "desativado" && p.antes ? MOTIVO.tirado : MOTIVO[p.sync]}</p> },
        ]}
        acoes={<div className="cu-dr-acoes">
          {p.sync === "pendente" && <button className="os-btn primary" onClick={() => vincular(p)}><Ic name="plug" size={13} /> Vincular SKU na loja</button>}
          {p.sync === "erro" && <button className="os-btn primary" onClick={() => reenviar(p)}><Ic name="refresh" size={13} /> Reenviar</button>}
          <div className="sp" />
          {p.sync === "desativado"
            ? (p.antes && <button className="os-btn" onClick={() => voltarParaFila(p)}>Voltar para a fila</button>)
            : <button className="os-btn danger" onClick={() => tirarDaFila(p)}>Tirar da fila</button>}
        </div>} />;
    }
    const o = sel.d;
    return <Painel aberto onClose={fechar} titulo={"Pedido " + o.woo} sub={o.cli + " · " + o.data} badge={StatusBadge ? <StatusBadge kind="documento" value={o.status} /> : o.status} largura={500}
      secoes={[
        { t: "Pedido da loja", c: <Def pares={[["Cliente", o.cli], ["Data", o.data], ["Total", brl(o.total)], ["Pago na loja", brl(o.pago)], ["Venda no ERP", o.venda], ["Origem no ERP", "Online"]]} /> },
        { t: "Itens", c: <p className="cu-nota">{o.resumo || "sem resumo de itens"}</p> },
        { t: "Como entra no ERP", c: <p className="cu-nota">Pedido pago vira venda com origem Online e cai em Todas as vendas — o número da loja fica guardado na venda, então o mesmo pedido não entra duas vezes.</p> },
      ]}
      acoes={<div className="cu-dr-acoes"><button className="os-btn primary" onClick={() => { fechar(); window.__selectRoute && window.__selectRoute("venda-todas"); }}>Abrir {o.venda}</button></div>} />;
  };

  const pedidos = vazio ? [] : pedidosLoja();
  // "Aguardando pagamento" = pedido ainda "pending" na loja (nada pago). Antes lia STATUS_LOJA.due,
  // constante que nunca existiu: com pedido online no mock, a aba Pedidos derrubava a tela.
  const aguardando = pedidos.filter((p) => p.st === "pending").length;
  // A rota pode montar antes de produto-blade (PBUI) e catchup-shared terminarem de carregar:
  // sem esta espera o primeiro render quebrava em "Element type is invalid" e o boundary piscava.
  if (!Widget || !Grade) return <div className="pb-root vb-root" data-screen-label="Integrações · WooCommerce"><p className="cu-nota">Carregando…</p></div>;
  // Sem pacote ou sem permissão: a tela explica o motivo em vez de abrir vazia.
  if (!pacote || papel === "sem-acesso") return (
    <div className="pb-root vb-root" data-screen-label="Integrações · WooCommerce">
      {M.Header && <M.Header modulo="WooCommerce" papel="Sincronização da loja" glyph={<Ic name="plug" />} />}
      <div className="pb-body">
        {Vazio && (!pacote
          ? <Vazio variant="no-perm" title="O WooCommerce não está no plano desta empresa." description="A integração com a loja é um módulo à parte da assinatura. Peça ao responsável pela conta para incluí-lo; os produtos e as vendas do ERP não mudam enquanto isso." />
          : <Vazio variant="no-perm" title="Sua função não acessa a integração com a loja." description="Sincronizar produtos e pedidos com o WooCommerce exige a permissão de acesso ao módulo. Peça a um administrador." />)}
      </div>
    </div>
  );
  const esqueleto = Skeleton ? <Skeleton variant="row" count={5} /> : <p className="cu-nota">Carregando…</p>;
  const bloqueado = !!rodando || falhaLoja || carregando;
  return (
    <div className="pb-root vb-root" data-screen-label="Integrações · WooCommerce" ref={boxRef}>
      {M.Header &&
        <M.Header modulo="WooCommerce" papel="Sincronização da loja"
          contexto={[((window.__company && window.__company.name) || "Sua empresa").toUpperCase(), cfg.url.replace("https://", ""), (conta.ok || 0) + " de " + produtos.length + " produtos sincronizados"]}
          atualizadoAs={new Date().toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" })}
          glyph={<Ic name="plug" />}
          acoes={<div style={{ display: "flex", gap: 8, alignItems: "center" }}>
            <button className="os-btn" onClick={abrirMapa}><Ic name="percent" size={13} /> Mapear impostos</button>
          </div>} />}
      <div className="pb-body">
        {window.CliTabs && <window.CliTabs ariaLabel="Áreas do WooCommerce" className="vb-nav" tabs={[["produtos", "Produtos"], ["pedidos", "Pedidos"], ["log", "Log de sincronização"], ["config", "Configuração"]].map(([k, l]) => ({ key: k, label: l }))} active={aba} onChange={setAba} />}

        {Alert && estado === "erro-conexao" && <Alert tone="danger" title="A loja não respondeu">O endereço {cfg.url.replace("https://", "")} não respondeu na última tentativa. Nada foi enviado nem apagado; as sincronizações ficam paradas até a loja voltar.</Alert>}
        {Alert && estado === "credencial" && <Alert tone="danger" title="A loja recusou as chaves">O WooCommerce respondeu que a consumer key ou o secret não valem mais. {papel === "admin" ? "Troque as chaves na aba Configuração." : "Peça a um administrador para trocar as chaves."}</Alert>}
        {Alert && estado === "webhook-falhou" && <Alert tone="warn" title="Um webhook de pedido falhou">O pedido #3394 avisou a loja, mas não entrou no ERP. Veja o motivo no Log de sincronização; a próxima sincronização de pedidos o importa.</Alert>}

        {aba === "produtos" && Grade &&
          <>
            <div className="pb-grid" data-screen-label="WooCommerce · Sincronizar">
              <Widget titulo={<><Ic name="tag" size={13} /> Categorias</>} nota={"Última: " + ultimas.categorias}>
                <button className="os-btn primary" disabled={bloqueado} onClick={() => sincronizar("categorias", "Categorias sincronizadas — novas e alteradas subiram para a loja.")}><Ic name="refresh" size={13} /> {rodando === "categorias" ? "Sincronizando…" : "Sincronizar categorias"}</button>
                <button className="os-btn ghost" disabled={bloqueado} onClick={() => setReiniciar("categorias")}>Reiniciar categorias sincronizadas</button>
              </Widget>
              <Widget titulo={<><Ic name="product" size={13} /> Produtos</>} nota={"Última: " + ultimas.produtos}>
                <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
                  <button className="os-btn" disabled={bloqueado} title="Só cria na loja os produtos que ainda não estão lá." onClick={() => sincronizar("novos", "Produtos novos criados na loja — páginas de 100 até acabar.")}>{rodando === "novos" ? "Sincronizando…" : "Só os novos"}</button>
                  <button className="os-btn primary" disabled={bloqueado} title="Cria os novos e atualiza os que mudaram desde a última sincronização." onClick={() => sincronizar("todos", "Todos os produtos sincronizados — processo demorado; não recarregue a página.")}><Ic name="refresh" size={13} /> {rodando === "todos" ? "Sincronizando…" : "Sincronizar todos"}</button>
                </div>
                <button className="os-btn ghost" disabled={bloqueado} onClick={() => setReiniciar("produtos")}>Reiniciar produtos sincronizados</button>
              </Widget>
              <Widget titulo={<><Ic name="orders" size={13} /> Pedidos</>} nota={"Última: " + ultimas.pedidos}>
                <button className="os-btn primary" disabled={bloqueado} onClick={() => sincronizar("pedidos", "Pedidos da loja importados — pagos viram venda de origem Online.")}><Ic name="refresh" size={13} /> {rodando === "pedidos" ? "Sincronizando…" : "Sincronizar pedidos"}</button>
              </Widget>
            </div>
            {progresso && <div role="status" aria-live="polite" className="cu-nota">
              {Progress ? <Progress value={Math.round(progresso.pag / progresso.de * 100)} label={"Sincronizando " + ROTULO_SYNC[rodando] + (progresso.de > 1 ? " · " + progresso.pag + " de " + progresso.de + " páginas de 100 enviadas" : "")} showValue /> : "Sincronizando " + ROTULO_SYNC[rodando] + "…"}
              <span className="pb-help">Não recarregue a página: a sincronização para no meio e retoma do começo.</span>
            </div>}
            {!carregando && <Kpis itens={[
              { l: "Sincronizados", v: String(conta.ok || 0), tom: "pos", n: "preço e estoque na loja" },
              { l: "Pendente de vínculo", v: String(conta.pendente || 0), tom: conta.pendente ? "warn" : "", n: "SKU sem par no catálogo da loja" },
              { l: "Com erro", v: String(conta.erro || 0), tom: conta.erro ? "warn" : "pos", n: conta.erro ? "a loja recusou o envio" : "nenhuma recusa" },
              { l: "Fora da fila", v: String(conta.desativado || 0), n: "não são atualizados na loja" },
            ]} />}
            <Widget flush titulo={<><Ic name="product" size={13} /> Produtos na loja</>} nota={carregando ? "carregando…" : produtos.length + " produto(s)"}>
              {desfazer && Alert && <Alert tone="info" title={desfazer.sku + " está fora da fila"}>Continua no catálogo do ERP e na loja como estava; só deixa de ser atualizado. <button className="os-btn ghost" onClick={() => voltarParaFila(desfazer)}>Desfazer</button></Alert>}
              <Toolbar busca={busca} setBusca={setBusca} buscaRef={buscaRef} ph="Buscar SKU ou produto…" densa={densa} setDensa={setDensa} />
              {carregando ? esqueleto : <Grade densa={densa} columns={colsProd} vazio={vazio ? { t: "Nenhum produto vinculado à loja ainda", d: "Rode “Sincronizar todos” para criar na loja os produtos do catálogo do ERP." } : undefined} onRowClick={(r) => setSel({ k: "prod", d: (r.cells || r)._p })} rows={produtos.filter((p) => casa(p.sku + " " + p.nome)).map((p) => ({
                id: p.id, _p: p, state: p.sync === "erro" ? "urgent" : undefined,
                acao: Kebab ? <Kebab acoes={[
                  { l: "Ver produto", ic: "search", on: () => setSel({ k: "prod", d: p }) },
                  ...(p.sync === "pendente" ? [{ l: "Vincular SKU", ic: "plug", on: () => vincular(p) }] : []),
                  ...(p.sync === "erro" ? [{ l: "Reenviar", ic: "refresh", on: () => reenviar(p) }] : []),
                  ...(p.sync === "desativado"
                    ? (p.antes ? ["-", { l: "Voltar para a fila", ic: "refresh", on: () => voltarParaFila(p) }] : [])
                    : ["-", { l: "Tirar da fila", ic: "x", tone: "danger", on: () => tirarDaFila(p) }]),
                ]} /> : null,
                sku: p.sku, nome: p.nome, woo: p.woo, preco: brl(p.preco),
                estoque: p.estoque == null ? "não controla" : p.estoque, sync: selo(p.sync), quando: p.quando,
                fila: p.sync === "desativado" ? (p.antes ? "Não · tirado nesta tela" : "Não · pela ficha do produto") : "Sim",
              }))} />}
              <div className="pb-pag"><span className="pb-help">Produto sem vínculo não vai pra loja: primeiro casa o SKU, depois o preço e o estoque sobem.</span></div>
            </Widget>
          </>}

        {aba === "pedidos" && Grade &&
          <>
            {!carregando && <Kpis itens={[
              { l: "Pedidos importados", v: String(pedidos.length), n: "viraram venda de origem Online" },
              { l: "Valor na loja", v: brl(pedidos.reduce((a, p) => a + p.total, 0)), n: "mesmo total das vendas no ERP" },
              { l: "Aguardando pagamento", v: String(aguardando), tom: aguardando ? "warn" : "pos", n: "pedido não pago não libera produção" },
            ]} />}
            <Widget flush titulo={<><Ic name="orders" size={13} /> Pedidos da loja</>} nota={carregando ? "carregando…" : pedidos.length + " pedido(s)"}>
              {carregando ? esqueleto : <Grade densa={densa} columns={colsPed} altura={240} vazio={{ t: "Nenhum pedido da loja importado", d: "Pedido novo entra por webhook ou por “Sincronizar pedidos” na aba Produtos." }} onRowClick={(r) => setSel({ k: "ped", d: (r.cells || r)._o })} rows={pedidos.map((p) => ({
                id: p.id, _o: p, woo: p.woo, data: p.data, cli: p.cli, itens: p.itens, total: brl(p.total),
                status: StatusBadge ? <StatusBadge kind="documento" value={p.status} /> : p.status, erp: p.erp, venda: p.venda,
              }))} />}
              <div className="pb-pag"><span className="pb-help">Pedido pago vira venda com origem <span className="mono">Online</span> — a mesma origem que aparece em Todas as vendas. Pedido sem cliente ou com produto que não existe no ERP é <b>ignorado</b> e vai pro log, não entra pela metade.</span></div>
            </Widget>
          </>}

        {aba === "log" &&
          <Widget titulo={<><Ic name="clock" size={13} /> Log de sincronização</>} nota={carregando ? "carregando…" : log().length + " execução(ões)"}>
            {carregando ? esqueleto : log().length === 0 ? (Vazio && <Vazio variant="first" title="Nenhuma sincronização registrada" description="Cada execução manual, automática ou por webhook entra aqui com o que subiu, o que foi ignorado e por quê." />) : <table className="pb-tbl">
              <thead><tr><th scope="col" style={{ width: 28 }}><span className="sr-only">Detalhes</span></th><th scope="col">Data</th><th scope="col">Tipo de sincronização</th><th scope="col">Operação</th><th scope="col">Sincronizado por</th><th scope="col">Registros</th></tr></thead>
              <tbody>{log().map((l) => [
                <tr key={l.id} onClick={() => setLogAberto(logAberto === l.id ? null : l.id)} style={{ cursor: "pointer" }}>
                  <td className="mono"><button type="button" className="os-btn ghost" aria-expanded={logAberto === l.id} aria-controls={"woo-log-" + l.id}
                    aria-label={(logAberto === l.id ? "Ocultar" : "Ver") + " os registros da execução de " + l.quando} onClick={(e) => { e.stopPropagation(); setLogAberto(logAberto === l.id ? null : l.id); }}>
                    <span aria-hidden="true">{logAberto === l.id ? "−" : "+"}</span></button></td>
                  <td className="mono">{l.quando}</td><td>{l.tipo}</td><td>{l.op}</td><td>{l.quem}</td>
                  <td>{l.regs} {seloExec(l.r)}</td>
                </tr>,
                logAberto === l.id ? <tr key={l.id + "-d"} id={"woo-log-" + l.id}><td /><td colSpan="5" className="pb-help">{l.det}</td></tr> : null,
              ])}</tbody>
            </table>}
            <div className="pb-pag"><span className="pb-help">Clique na linha, ou no botão + com o teclado, para ver os registros da execução. A linha de produtos conta a fila desta tela: vincule ou reenvie um item e o log muda com ela.</span></div>
          </Widget>}

        {aba === "config" && papel !== "admin" && Vazio &&
          <Vazio variant="no-perm" title="Sua função não altera a conexão com a loja." description="Você sincroniza produtos e pedidos, mas o endereço, as chaves e a sincronização automática exigem a permissão de configurações da API. Peça a um administrador." />}

        {aba === "config" && papel === "admin" &&
          <>
            {Alert && <Alert tone="warn" title="Chaves ficam no servidor">A consumer key e o secret do WooCommerce não aparecem nesta tela — quem configura é o administrador, e a tela só mostra se a conexão responde.</Alert>}
            <Widget titulo={<><Ic name="cog" size={13} /> Configuração</>}>
              <div className="pb-grid c2">
                <Fld label="Endereço da loja" req><input value={cfg.url} onChange={(e) => setCfg({ ...cfg, url: e.target.value })} /></Fld>
                <Fld label="Local do estoque enviado" req><Sel value={cfg.local} onChange={(v) => setCfg({ ...cfg, local: v })} options={["Matriz", "Filial Centro"]} /></Fld>
                <Fld label="Sincronização automática"><Sel value={cfg.auto} onChange={(v) => setCfg({ ...cfg, auto: v })} options={["Desligada", "A cada hora", "A cada 6 horas", "Uma vez por dia"]} /></Fld>
                <div className="pb-fld" style={{ justifyContent: "flex-end" }}>
                  <button className="os-btn" onClick={() => avisar("Conexão testada — a loja respondeu em 240 ms.", "ok")}>Testar conexão</button>
                </div>
              </div>
              <p className="cu-nota">Outras seções da tela viva de configurações: campos do produto que sobem na criação e na atualização, equivalência entre status do pedido da loja e status da venda, webhooks de pedido (criado, atualizado, excluído, restaurado) (o mapa de impostos e o reinício dos sincronizados ficam no painel, aba Produtos).</p>
            </Widget>
          </>}
      </div>
      {painel()}
      {Confirm && <Confirm open={!!reiniciar} title={reiniciar === "produtos" ? "Reiniciar produtos sincronizados?" : "Reiniciar categorias sincronizadas?"}
        cta="Reiniciar" ctaDisabled={!certeza} onClose={() => { setReiniciar(null); setCerteza(false); }} onConfirm={confirmarReinicio}>
        <p>O vínculo com a loja é apagado no ERP e a próxima sincronização cria tudo de novo. Nada é apagado na loja.</p>
        <label style={{ display: "flex", gap: 8, alignItems: "center" }}><input type="checkbox" checked={certeza} onChange={(e) => setCerteza(e.target.checked)} /> Sim, quero reiniciar</label>
      </Confirm>}
      {mapaAberto && Painel &&
        <Painel aberto onClose={() => setMapaAberto(false)} titulo="Mapear impostos" sub="Cada taxa do ERP usa a taxa equivalente da loja quando o produto sobe." largura={500}
          secoes={[{ t: "Taxa do ERP → taxa da loja", c: !mapa ? <p className="cu-nota">Carregando as taxas da loja…</p> :
            <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 10, alignItems: "center" }}>
              {WOO_STORE.taxas.map((t) => [
                <span key={t.id + "n"}>{t.nome} <span className="pb-help">({t.aliquota}%)</span></span>,
                <select key={t.id + "s"} aria-label={"Taxa da loja para " + t.nome} value={mapa[t.id] || ""} onChange={(e) => setMapa({ ...mapa, [t.id]: e.target.value })}>
                  <option value="">Nenhuma</option>
                  {TAXAS_LOJA.map((l) => <option key={l.id} value={l.id}>{l.nome}</option>)}
                </select>,
              ])}
            </div> },
            { t: "Se a loja não devolver taxas", c: <p className="cu-nota">A tela avisa que a loja não respondeu ou não tem taxa cadastrada, e não deixa salvar um mapa vazio.</p> }]}
          acoes={<div className="cu-dr-acoes"><div className="sp" /><button className="os-btn primary" disabled={!mapa} onClick={salvarMapa}>Salvar</button></div>} />}
      {avisoNode}
    </div>
  );
}

// ─────────── Restaurante: mesas e atendentes ───────────
const MESAS = [
  { id: 1, nome: "Mesa 01", loc: "Matriz", desc: "Balcão de atendimento — 2 lugares" },
  { id: 2, nome: "Mesa 02", loc: "Matriz", desc: "Mesa de reunião com cliente" },
  { id: 3, nome: "Mesa 03", loc: "Filial Centro", desc: "Atendimento rápido" },
];
const ATEND0 = [
  { id: 1, nome: "Larissa Prado", loc: "Matriz", pedidos: 12, status: "Em atendimento" },
  { id: 2, nome: "Marcos Vinícius", loc: "Filial Centro", pedidos: 7, status: "Disponível" },
  { id: 3, nome: "Eliana Souza", loc: "Matriz", pedidos: 0, status: "Fora do turno" },
];
// Mesa não guarda "ocupada": ela está ocupada se existe atendente EM ATENDIMENTO no mesmo
// local. Uma fonte só — mudar o atendente muda a mesa na hora.
const REST_STORE = { ats: ATEND0 };
const ocupacao = (ats) => {
  const mapa = {}; const fila = {};
  ats.filter((a) => a.status === "Em atendimento").forEach((a) => {
    const mesasLoc = MESAS.filter((m) => m.loc === a.loc);
    const k = fila[a.loc] || 0; fila[a.loc] = k + 1;
    const m = mesasLoc[k]; if (m) mapa[m.id] = a;
  });
  return mapa;
};

function RestauranteExtrasPage({ view = "cfg-mesas" }) {
  const M = MP();
  const { Widget, Kebab } = UI();
  const { Alert, StatusBadge } = DS();
  const { Grade, Toolbar, Kpis, Painel, Def, useNav } = CU();
  const [, tickR] = useState(0);
  const ats = REST_STORE.ats;
  const setAts = (fn) => { REST_STORE.ats = fn(REST_STORE.ats); tickR((t) => t + 1); };
  const [busca, setBusca] = useState("");
  const [densa, setDensa] = useState(false);
  const [sel, setSel] = useState(null);
  const [avisoNode, avisar] = M.useAviso ? M.useAviso() : [null, () => {}];
  const boxRef = useRef(null), buscaRef = useRef(null);
  if (useNav) useNav(boxRef, buscaRef, setDensa);
  const ir = (r) => window.__selectRoute && window.__selectRoute(r);
  const mesas = view === "cfg-mesas";
  const fechar = () => setSel(null);
  const bad = (v) => StatusBadge ? <StatusBadge kind="documento" value={v} /> : v;
  const casa = (s) => !busca || String(s).toLowerCase().includes(busca.toLowerCase());
  const oc = ocupacao(ats);
  const mesaDe = (a) => { const k = Object.keys(oc).find((id) => oc[id].id === a.id); return k ? (MESAS.find((m) => m.id === +k) || {}).nome : null; };

  const abrirAtendimento = (a) => {
    const livre = MESAS.filter((m) => m.loc === a.loc && !oc[m.id])[0];
    setAts((L) => L.map((x) => x.id === a.id ? { ...x, status: "Em atendimento" } : x));
    fechar(); avisar(a.nome + " em atendimento" + (livre ? " na " + livre.nome : " — sem mesa livre em " + a.loc) + ".", livre ? "ok" : "warn");
  };
  const encerrar = (a) => {
    const m = mesaDe(a);
    setAts((L) => L.map((x) => x.id === a.id ? { ...x, status: "Disponível", pedidos: x.pedidos + 1 } : x));
    fechar(); avisar(a.nome + " encerrou o atendimento" + (m ? " — " + m + " ficou livre" : "") + ".", "ok");
  };

  const colsMesa = [
    { key: "nome", label: "Mesa", width: 140, sortable: true },
    { key: "loc", label: "Local do negócio", width: 170 },
    { key: "desc", label: "Descrição", width: 280 },
    { key: "estado", label: "Situação", width: 140 },
    { key: "quem", label: "Atendente", width: 180 },
    { key: "acao", label: "Ação", width: 84, resizable: false },
  ];
  const colsAt = [
    { key: "acao", label: "Ação", width: 84, resizable: false },
    { key: "nome", label: "Atendente", width: 190, sortable: true },
    { key: "loc", label: "Local do negócio", width: 170 },
    { key: "mesa", label: "Mesa agora", width: 140 },
    { key: "pedidos", label: "Pedidos hoje", width: 134, align: "right", mono: true },
    { key: "status", label: "Situação", width: 164 },
  ];
  const linhas = mesas
    ? MESAS.filter((m) => casa(m.nome + " " + m.loc)).map((m) => ({
        id: m.id, _m: m, state: oc[m.id] ? "urgent" : undefined,
        acao: Kebab ? <Kebab acoes={[
          { l: "Ver mesa", ic: "search", on: () => setSel({ k: "mesa", d: m }) },
          { l: "Editar", ic: "pencil", on: () => avisar("Editando " + m.nome + ".", "ok") },
          "-",
          { l: "Excluir", ic: "x", tone: "danger", on: () => avisar(oc[m.id] ? m.nome + " está em atendimento com " + oc[m.id].nome + " — não se exclui agora." : m.nome + " excluída.", oc[m.id] ? "warn" : "ok") },
        ]} /> : null,
        nome: m.nome, loc: m.loc, desc: m.desc,
        estado: bad(oc[m.id] ? "Ocupada" : "Livre"), quem: oc[m.id] ? oc[m.id].nome : "—",
      }))
    : ats.filter((a) => casa(a.nome + " " + a.loc)).map((a) => ({
        id: a.id, _a: a, state: a.status === "Fora do turno" ? "archived" : undefined,
        acao: Kebab ? <Kebab acoes={[
          { l: "Ver atendente", ic: "search", on: () => setSel({ k: "at", d: a }) },
          ...(a.status === "Em atendimento"
            ? [{ l: "Encerrar atendimento", ic: "check", on: () => encerrar(a) }]
            : [{ l: "Abrir atendimento", ic: "play", on: () => abrirAtendimento(a) }]),
        ]} /> : null,
        nome: a.nome, loc: a.loc, mesa: mesaDe(a) || "—", pedidos: a.pedidos, status: bad(a.status),
      }));

  const painel = () => {
    if (!sel || !Painel) return null;
    if (sel.k === "mesa") {
      const m = sel.d, a = oc[m.id];
      return <Painel aberto onClose={fechar} titulo={m.nome} sub={m.loc} badge={bad(a ? "Ocupada" : "Livre")} largura={460}
        secoes={[
          { t: "Mesa", c: <Def pares={[["Local do negócio", m.loc], ["Situação", a ? "ocupada" : "livre"], ["Atendente", a ? a.nome : "—"], ["Pedidos do atendente hoje", a ? String(a.pedidos) : "—"]]} /> },
          { t: "Descrição", c: <p className="cu-nota">{m.desc}</p> },
          ...(window.RestauranteProximaReserva ? [{ t: "Próxima reserva", c: (() => { const r = window.RestauranteProximaReserva(m.nome); return r ? <Def pares={[["Cliente", r.cli], ["Início", r.ini], ["Fim", r.fim]]} /> : <p className="cu-nota">Nenhuma reserva em aberto para esta mesa.</p>; })() }] : []),
          { t: "Como a situação é apurada", c: <p className="cu-nota">A mesa não guarda um campo "ocupada": ela está ocupada enquanto existe atendente em atendimento neste local. Encerre o atendimento em Atendentes e ela fica livre aqui na hora.</p> },
        ]}
        acoes={<div className="cu-dr-acoes">
          {a && <button className="os-btn primary" onClick={() => encerrar(a)}>Encerrar atendimento</button>}
          <div className="sp" />
          <button className="os-btn" onClick={() => { fechar(); ir("cfg-atendentes"); }}>Ver atendentes</button>
        </div>} />;
    }
    const a = sel.d, m = mesaDe(a);
    return <Painel aberto onClose={fechar} titulo={a.nome} sub={a.loc} badge={bad(a.status)} largura={460}
      secoes={[
        { t: "Atendente", c: <Def pares={[["Local do negócio", a.loc], ["Situação", a.status], ["Mesa agora", m || "nenhuma"], ["Pedidos hoje", String(a.pedidos)]]} /> },
        { t: "De onde vem", c: <p className="cu-nota">O atendente é um usuário do ERP marcado como pessoal de atendimento — não se cadastra pessoa nova aqui, marca-se em Usuários.</p> },
      ]}
      acoes={<div className="cu-dr-acoes">
        {a.status === "Em atendimento"
          ? <button className="os-btn primary" onClick={() => encerrar(a)}>Encerrar atendimento</button>
          : <button className="os-btn primary" onClick={() => abrirAtendimento(a)}>Abrir atendimento</button>}
        <div className="sp" />
        <button className="os-btn" onClick={() => { fechar(); ir("usuarios"); }}>Abrir em Usuários</button>
      </div>} />;
  };

  const ocupadas = MESAS.filter((m) => oc[m.id]).length;
  return (
    <div className="pb-root vb-root" data-screen-label={"Restaurante · " + (mesas ? "Mesas" : "Atendentes")} ref={boxRef}>
      {M.Header &&
        <M.Header modulo="Restaurante" papel={mesas ? "Mesas" : "Atendentes"}
          contexto={["OFFICEIMPRESSO", "matriz", ocupadas + " de " + MESAS.length + " mesas ocupadas"]}
          atualizadoAs={new Date().toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" })}
          glyph={<Ic name="grid" />}
          acoes={<button className="os-btn primary" onClick={() => avisar(mesas ? "Nova mesa — nome e local obrigatórios." : "Atendente vem de Usuários, marcado como pessoal de atendimento.", "ok")}><Ic name="plus" size={13} /> Adicionar</button>} />}
      <div className="pb-body">
        {window.CliTabs && <window.CliTabs ariaLabel="Restaurante" className="vb-nav" tabs={window.RestauranteAbas || [{ key: "cfg-mesas", label: "Mesas" }, { key: "cfg-atendentes", label: "Atendentes" }]} active={mesas ? "cfg-mesas" : "cfg-atendentes"} onChange={ir} />}
        {Alert && <Alert tone="info" title="Fora do piloto de comunicação visual">Mesa e atendente pertencem ao módulo Restaurante do legado — a permissão é uma só (<span className="mono">access_tables</span>) e vale pra tela inteira. Ficam aqui para quem liga o módulo; o relatório de mesas segue declarado fora de escopo no catálogo de relatórios.</Alert>}
        {Grade &&
          <>
            <Kpis itens={[
              { l: mesas ? "Mesas ocupadas" : "Em atendimento", v: mesas ? ocupadas + " de " + MESAS.length : String(ats.filter((a) => a.status === "Em atendimento").length), tom: ocupadas ? "warn" : "pos", n: "derivado de quem está em atendimento" },
              { l: mesas ? "Livres" : "Disponíveis", v: String(mesas ? MESAS.length - ocupadas : ats.filter((a) => a.status === "Disponível").length), tom: "pos", n: mesas ? "prontas para receber cliente" : "no turno, sem cliente na mesa" },
              { l: "Pedidos hoje", v: String(ats.reduce((a, x) => a + x.pedidos, 0)), n: "somando o pessoal de atendimento" },
            ]} />
            <Widget flush titulo={<><Ic name="grid" size={13} /> {mesas ? "Todas as suas mesas" : "Pessoal de atendimento"}</>} nota={linhas.length + (mesas ? " mesa(s)" : " atendente(s)")}>
              <Toolbar busca={busca} setBusca={setBusca} buscaRef={buscaRef} ph={mesas ? "Buscar mesa ou local…" : "Buscar atendente ou local…"} densa={densa} setDensa={setDensa} />
              <Grade densa={densa} columns={mesas ? colsMesa : colsAt} rows={linhas} altura={240}
                onRowClick={(r) => { const c = r.cells || r; setSel(mesas ? { k: "mesa", d: c._m } : { k: "at", d: c._a }); }} />
            </Widget>
          </>}
      </div>
      {painel()}
      {avisoNode}
    </div>
  );
}

Object.assign(window, { WooCommercePage, RestauranteExtrasPage, RestauranteDados: { MESAS, REST_STORE } });
})();
