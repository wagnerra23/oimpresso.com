// compras-cotacoes-page.jsx — Cotações entre fornecedores (rota cmp-cotacoes).
// A tela nasceu direto em produção (Pages/Compras/Cotacoes.tsx, US-COM-036), sem desenho aqui. As
// regras são as dela (CotacaoDeCompra): vence o menor preço do item; empate, o menor prazo; depois
// quem respondeu primeiro. Fechar gera um pedido por fornecedor escolhido, com o frete dele, e não
// move estoque nem gera conta a pagar. Item sem resposta não entra em pedido.
// O pedido gerado entra na lista de compras-extras.jsx (window.COMPRAS_EXTRAS).
// A tabela de comparação é feita à mão: o cabeçalho de cada fornecedor tem botões, e a DataTable só
// aceita texto no cabeçalho. A Nova cotação não usa o Widget: ele corta os menus que passam da borda.
// `data-contract` = o mesmo da produção.
(() => {
const { useState } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const CM = () => window.COMPRAS_MOCK || { SUPPLIERS: {}, PURCHASES: [] };
const EX = () => window.COMPRAS_EXTRAS || { STORE: { pedidos: [], reqs: [] }, proxRef: () => "PO-1" };
const Ic = ({ name, size = 14 }) => { const F = (window.I || {})[name]; return F ? <F size={size} /> : null; };
const nomeDe = (id) => (CM().SUPPLIERS[id] || {}).name || id;
const n = (v) => Number(v) || 0;
const brl = (v, casas = 2) => n(v).toLocaleString("pt-BR", { style: "currency", currency: "BRL", maximumFractionDigits: casas });
const qtd = (v) => n(v).toLocaleString("pt-BR", { maximumFractionDigits: 4 });
const conta = (k, um, varios) => k + " " + (k === 1 ? um : varios);
// Preço e quantidade têm 4 casas: a conta é feita em inteiros, como no servidor.
const dm = (v) => Math.round(n(v) * 1e4);
const HOJE = "22/08/2026";
const FILIAIS = ["Matriz", "Filial Centro"];
const SIT = { aberta: { l: "Aberta", tom: "warning" }, fechada: { l: "Virou pedido", tom: "success" }, cancelada: { l: "Cancelada", tom: "neutral" } };
// Só do protótipo: o que cada permissão enxerga. A produção decide no servidor.
const PERFIS = {
  comprador: { l: "Comprador", cota: true, ve: true },
  consulta: { l: "Só consulta", cota: false, ve: true },
  semPreco: { l: "Consulta sem ver preço", cota: false, ve: false },
};

// resp: fornecedor → { preco, prazo }, na ordem em que responderam.
const COTS = [
  { ref: "COT-2026-0008", status: "aberta", data: "22/08/2026", local: "Filial Centro", forns: [{ id: "SUP-002", frete: null }, { id: "SUP-004", frete: null }], pedidos: [], itens: [
    { sku: "INS-022", nome: "Tinta solvente CMYK 5L", un: "un", qtd: 6, resp: {} },
    { sku: "INS-081", nome: "Chapa PS 2mm", un: "m²", qtd: 20, resp: {} }] },
  { ref: "COT-2026-0007", status: "aberta", data: "21/08/2026", local: "Matriz", forns: [{ id: "SUP-001", frete: 120 }, { id: "SUP-003", frete: 180 }, { id: "SUP-002", frete: 90 }], pedidos: [], itens: [
    { sku: "PROD-200", nome: "Lona 380gr brilho", un: "m²", qtd: 200, resp: { "SUP-001": { preco: 7.5, prazo: 5 }, "SUP-002": { preco: 7.2, prazo: 10 }, "SUP-003": { preco: 7.2, prazo: 7 } } },
    { sku: "PROD-022", nome: "Vinil adesivo brilho", un: "m²", qtd: 100, resp: { "SUP-001": { preco: 5.8, prazo: 5 }, "SUP-003": { preco: 6.1, prazo: 7 } } },
    { sku: "INS-014", nome: "Ilhós metálico nº 12", un: "un", qtd: 5000, resp: { "SUP-001": { preco: 0.12, prazo: 5 }, "SUP-003": { preco: 0.115, prazo: null } } }] },
  { ref: "COT-2026-0006", status: "fechada", data: "18/08/2026", local: "Matriz", forns: [{ id: "SUP-003", frete: 0 }, { id: "SUP-001", frete: 150 }], pedidos: ["PO-2026-0113"], itens: [
    { sku: "INS-022", nome: "Tinta solvente CMYK 5L", un: "un", qtd: 10, vencedor: "SUP-003", resp: { "SUP-003": { preco: 500, prazo: 8 }, "SUP-001": { preco: 512, prazo: 5 } } },
    { sku: "INS-081", nome: "Chapa PS 2mm", un: "m²", qtd: 40, vencedor: "SUP-003", resp: { "SUP-003": { preco: 48, prazo: 8 }, "SUP-001": { preco: 48.4, prazo: 5 } } },
    { sku: "INS-004", nome: "Lona brilho 440g", un: "m²", qtd: 30, vencedor: "SUP-003", resp: { "SUP-003": { preco: 10, prazo: 8 }, "SUP-001": { preco: 10.1, prazo: 5 } } },
    { sku: "PROD-022", nome: "Vinil adesivo brilho", un: "m²", qtd: 16, vencedor: "SUP-003", resp: { "SUP-003": { preco: 6.25, prazo: 8 }, "SUP-001": { preco: 6.3, prazo: 5 } } }] },
  { ref: "COT-2026-0005", status: "cancelada", data: "12/08/2026", local: "Filial Centro", forns: [{ id: "SUP-002", frete: null }], pedidos: [], itens: [
    { sku: "PROD-201", nome: "Lona blackout 440gr", un: "m²", qtd: 80, resp: {} }] },
];

const melhorDe = (i) => {
  const r = Object.keys(i.resp).map((id, ordem) => ({ id, ordem, ...i.resp[id] }));
  r.sort((a, b) => dm(a.preco) - dm(b.preco) || (a.prazo ?? Infinity) - (b.prazo ?? Infinity) || a.ordem - b.ordem);
  return r.length ? r[0].id : null;
};
const responderam = (c) => c.forns.filter((f) => c.itens.some((i) => i.resp[f.id])).length;
const somaCom = (itens, f) => (itens.reduce((s, i) => s + dm(i.qtd) * dm(i.resp[f.id].preco), 0) / 1e4 + dm(f.frete)) / 1e4;
// O que já foi pago pelo produto, por fornecedor: lido das compras do protótipo.
const jaPago = (sku) => {
  const m = {};
  CM().PURCHASES.filter((p) => p.stage !== "rascunho" && p.stage !== "pedido").forEach((p) => (p.products || []).filter((x) => x.sku === sku).forEach((x) => {
    const a = m[p.supplier];
    if (!a) m[p.supplier] = { id: p.supplier, ultimo: x.net, em: p.date, menor: x.net, vezes: 1 };
    else { a.vezes++; a.menor = Math.min(a.menor, x.net); if (p.date > a.em) { a.ultimo = x.net; a.em = p.date; } }
  }));
  return Object.values(m).slice(0, 3);
};
const catalogo = () => {
  const m = new Map();
  CM().PURCHASES.forEach((p) => (p.products || []).forEach((x) => { if (!m.has(x.sku)) m.set(x.sku, { sku: x.sku, nome: x.name, un: x.unit }); }));
  return [...m.values()];
};

const ESTILO = `
.cmp-cot{padding:0 20px 32px;display:grid;gap:14px;overflow:auto;height:100%;align-content:start;grid-auto-rows:max-content;grid-template-columns:minmax(0,1fr)}
.cmp-cot .bt{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.cmp-cot .g2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}
.cmp-cot .cmp-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.cmp-cot .painel{padding:14px;background:var(--surface);border:1px solid var(--border);border-radius:12px}
.cmp-cot .painel h3{margin:0 0 12px;font:600 13.5px/1.25 var(--font-sans);color:var(--text)}
.cmp-cot .form{display:grid;gap:14px;max-width:760px}
.cmp-cot .busca{position:relative}
.cmp-cot .sug{position:absolute;left:0;right:0;top:100%;z-index:5;margin:4px 0 0;padding:4px;list-style:none;background:var(--surface);border:1px solid var(--border);border-radius:8px}
.cmp-cot .sug button{display:flex;width:100%;gap:8px;padding:6px 8px;border:0;border-radius:4px;background:none;color:var(--text);font:13px/1.4 var(--font-sans);text-align:left;cursor:pointer}
.cmp-cot .sug button:hover,.cmp-cot .sug button:focus-visible{background:var(--accent-soft)}
.cmp-cot .sug small{margin-left:auto;color:var(--text-mute)}
.cmp-cot .lin{display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--border-2);font-size:13px}
.cmp-cot .lin>:first-child{flex:1;min-width:0}
.cmp-cot .dim{color:var(--text-mute);font-size:12px}
.cmp-cot .num{width:96px;height:32px;box-sizing:border-box;padding:0 8px;border:1px solid var(--border);border-radius:6px;background:var(--surface);color:var(--text);font:13px var(--font-mono);text-align:right}
.cmp-cot .num.p{width:68px}
.cmp-cot .num:focus-visible{outline:0;border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-soft)}
.cmp-cot .erro{margin:0;font-size:12.5px;color:var(--color-destructive-fg)}
.cmp-cot .rola{overflow-x:auto}
.cmp-cot .comp{width:100%;border-collapse:collapse;font-size:13px}
.cmp-cot .comp th{padding:10px 12px;background:var(--bg-2);border-bottom:1px solid var(--border);text-align:left;vertical-align:top;font:600 12.5px/1.35 var(--font-sans);color:var(--text)}
.cmp-cot .comp th small{display:block;margin:2px 0 6px;font-weight:400;font-size:11.5px;color:var(--text-mute)}
.cmp-cot .comp td{padding:8px 12px;border-bottom:1px solid var(--border-2);vertical-align:top}
.cmp-cot .comp tr:last-child td{border-bottom:0}
.cmp-cot .comp tbody th{background:none;border-bottom:1px solid var(--border-2);font-weight:500;font-size:13px;min-width:200px}
.cmp-cot .comp tbody th small{margin:2px 0 0}
.cmp-cot .cel{display:grid;gap:2px;width:100%;min-width:138px;box-sizing:border-box;padding:7px 10px;border:1px solid transparent;border-radius:8px;background:none;color:var(--text);font:13px/1.35 var(--font-sans);text-align:left}
.cmp-cot button.cel{cursor:pointer}
.cmp-cot button.cel:hover{border-color:var(--border)}
.cmp-cot button.cel:focus-visible{outline:0;box-shadow:0 0 0 3px var(--accent-soft)}
.cmp-cot .cel.on{border-color:var(--accent);background:var(--accent-soft)}
.cmp-cot .cel b{font:600 13px var(--font-mono)}
.cmp-cot .cel.dim{color:var(--text-mute);font-size:12px}
.cmp-cot .cel small{font-size:11.5px;color:var(--text-mute)}
.cmp-cot .tot{display:grid;gap:0}
.cmp-cot .tot div{display:flex;flex-wrap:wrap;gap:4px 12px;padding:7px 0;border-bottom:1px solid var(--border-2);font-size:13px}
.cmp-cot .tot div:last-child{border-bottom:0;font-weight:600;font-size:14px}
.cmp-cot .tot span:first-child{flex:1}
.cmp-cot .fim{margin:10px 0 0;font:400 13px/1.5 var(--font-sans);color:var(--text-dim)}
.cmp-cot .mono{font-family:var(--font-mono);font-variant-numeric:tabular-nums}
.cmp-cot .link{width:100%;box-sizing:border-box;margin-top:6px;padding:7px 10px;border:1px solid var(--border);border-radius:6px;background:var(--surface);color:var(--text);font:12px var(--font-mono)}
.cmp-cot .rodape{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;color:var(--text-mute);font-size:12px}
.cmp-cot .rodape select{margin-left:6px;font:inherit;padding:2px 6px;border:1px dashed var(--border);border-radius:6px;background:var(--bg-2);color:var(--text-dim)}
`;

function NovaCotacao({ onPronta, onDesistir }) {
  const { Button, Input } = DS();
  const CmpSelect = window.CmpSelect || (() => null);
  const reqs = EX().STORE.reqs.filter((r) => r.status !== "concluido");
  const [origem, setOrigem] = useState("");
  const [local, setLocal] = useState("");
  const [itens, setItens] = useState([]);
  const [forns, setForns] = useState([]);
  const [busca, setBusca] = useState("");
  const [erro, setErro] = useState("");
  React.useEffect(() => setErro(""), [origem, local, itens, forns]);
  const req = reqs.find((r) => r.ref === origem);
  const termo = busca.trim().toLowerCase();
  const sug = termo ? catalogo().filter((c) => (c.nome + " " + c.sku).toLowerCase().includes(termo) && !itens.some((i) => i.sku === c.sku)).slice(0, 6) : [];
  const porNaLista = (c) => { setItens([...itens, { ...c, qtd: "1" }]); setBusca(""); };
  const livres = Object.keys(CM().SUPPLIERS).filter((id) => !forns.includes(id));

  const criar = () => {
    const lista = req ? window.CatchupUI.itensDe(req.ref, req.itens, req.itens * 890).map((l) => ({ sku: "", nome: l.nome, un: "un", qtd: l.qtd })) : itens;
    const e = !req && !local ? "Escolha a filial." : !lista.length ? "Escolha ao menos um produto."
      : lista.some((i) => !(n(i.qtd) > 0)) ? "Informe a quantidade de cada produto." : !forns.length ? "Escolha ao menos um fornecedor." : "";
    setErro(e);
    if (e) return;
    const num = Math.max(...COTS.map((c) => +c.ref.slice(-4))) + 1;
    const ref = "COT-2026-" + String(num).padStart(4, "0");
    COTS.unshift({ ref, status: "aberta", data: HOJE, local: req ? req.loc : local, forns: forns.map((id) => ({ id, frete: null })), pedidos: [], itens: lista.map((i) => ({ ...i, qtd: n(i.qtd), resp: {} })) });
    onPronta(ref);
  };

  return (
    <section className="painel" aria-label="Nova cotação">
      <h3>Nova cotação</h3>
      <div className="form">
        <div className="g2">
          <CmpSelect id="cot-origem" label="O que cotar" value={origem} onChange={setOrigem}
            options={[{ value: "", label: "Escolher os produtos" }, ...reqs.map((r) => ({ value: r.ref, label: "Requisição " + r.ref }))]} />
          {!req && <CmpSelect id="cot-filial" label="Entregar em *" value={local} onChange={setLocal}
            options={[{ value: "", label: "Escolha a filial" }, ...FILIAIS.map((f) => ({ value: f, label: f }))]} />}
        </div>
        {req ? <span className="dim">{conta(req.itens, "produto", "produtos")} da requisição, com entrega em {req.loc}.</span> : <>
          <div className="busca">
            <Input label="Produtos *" value={busca} placeholder="Buscar pelo nome ou código e teclar Enter" onChange={(e) => setBusca(e.target.value)}
              onKeyDown={(e) => { if (e.key === "Enter" && sug[0]) { e.preventDefault(); porNaLista(sug[0]); } else if (e.key === "Escape") setBusca(""); }} />
            {sug.length > 0 && <ul className="sug" aria-label="Produtos encontrados">{sug.map((c) => <li key={c.sku}><button type="button" onClick={() => porNaLista(c)}>{c.nome}<small>{c.sku}</small></button></li>)}</ul>}
          </div>
          {itens.length > 0 && <div>{itens.map((i, k) => (
            <div className="lin" key={i.sku}>
              <span>{i.nome}</span>
              <input className="num" type="number" min="0" step="0.0001" aria-label={"Quantidade de " + i.nome} value={i.qtd} onChange={(e) => setItens(itens.map((x, j) => (j === k ? { ...x, qtd: e.target.value } : x)))} />
              <span className="dim" style={{ width: 24 }}>{i.un}</span>
              <Button size="sm" variant="ghost" onClick={() => setItens(itens.filter((_, j) => j !== k))}><Ic name="x" size={12} /><span className="cmp-sr">Tirar {i.nome}</span></Button>
            </div>))}</div>}
        </>}
        <div>
          <div className="g2"><CmpSelect id="cot-forn" label="Fornecedores *" value="" onChange={(id) => id && setForns([...forns, id])}
            options={[{ value: "", label: livres.length ? "Adicionar fornecedor…" : "Todos já estão na cotação" }, ...livres.map((id) => ({ value: id, label: nomeDe(id) }))]} /></div>
          {forns.length > 0 && <div className="bt" style={{ marginTop: 8 }}>{forns.map((id) => (
            <Button key={id} size="sm" onClick={() => setForns(forns.filter((x) => x !== id))}><span className="cmp-sr">Tirar </span>{nomeDe(id)} <Ic name="x" size={12} /></Button>))}</div>}
        </div>
        {erro && <p className="erro" role="alert">{erro}</p>}
        <div className="bt"><Button variant="primary" onClick={criar}>Abrir cotação</Button><Button variant="ghost" onClick={onDesistir}>Desistir</Button></div>
      </div>
    </section>
  );
}

// Digitar o que um fornecedor respondeu. Item sem preço fica sem resposta.
function Resposta({ c, forn, onGravar, onVoltar }) {
  const { Modal, Button } = DS();
  const [frete, setFrete] = useState(forn.frete === null ? "" : String(forn.frete));
  const [lin, setLin] = useState(() => c.itens.map((i) => { const r = i.resp[forn.id]; return { preco: r ? String(r.preco) : "", prazo: r && r.prazo !== null ? String(r.prazo) : "" }; }));
  const muda = (k, campo) => (e) => setLin(lin.map((l, j) => (j === k ? { ...l, [campo]: e.target.value } : l)));
  return (
    <Modal open onClose={onVoltar} title={"Resposta de " + nomeDe(forn.id)} width={620}
      footer={<><Button variant="ghost" onClick={onVoltar}>Voltar</Button><Button variant="primary" onClick={() => onGravar(lin, frete)}>Gravar resposta</Button></>}>
      <div>
        {c.itens.map((i, k) => (
          <div className="lin" key={k}>
            <span>{i.nome}<br /><span className="dim">{qtd(i.qtd)} {i.un}</span></span>
            <input className="num" type="number" min="0" step="0.0001" placeholder="0,00" aria-label={"Preço de " + i.nome} value={lin[k].preco} onChange={muda(k, "preco")} />
            <span className="dim">por {i.un}, em</span>
            <input className="num p" type="number" min="0" max="3650" step="1" aria-label={"Prazo de " + i.nome + " em dias"} value={lin[k].prazo} onChange={muda(k, "prazo")} />
            <span className="dim">dias</span>
          </div>))}
        <div className="lin" style={{ borderBottom: 0 }}><label htmlFor="cot-frete">Frete (R$)</label>
          <input id="cot-frete" className="num" type="number" min="0" step="0.01" placeholder="0,00" value={frete} onChange={(e) => setFrete(e.target.value)} /></div>
        <span className="dim">Item sem preço fica sem resposta.</span>
      </div>
    </Modal>
  );
}

function Cotando({ c, perfil, mudou }) {
  const { Widget, Button, Alert, Modal, StatusBadge } = DS();
  const [resp, setResp] = useState(null);
  const [escolhas, setEscolhas] = useState({});
  const [confirmar, setConfirmar] = useState("");
  const [link, setLink] = useState(null);
  const aberta = c.status === "aberta" && perfil.cota;
  const escolhido = (i, k) => (c.status === "fechada" ? i.vencedor : i.resp[escolhas[k]] ? escolhas[k] : melhorDe(i));
  const pedidos = c.forns.map((f) => {
    const itens = c.itens.filter((i, k) => escolhido(i, k) === f.id);
    return { ...f, itens, total: itens.length ? somaCom(itens, f) : 0, prazo: Math.max(0, ...itens.map((i) => i.resp[f.id].prazo || 0)) };
  }).filter((p) => p.itens.length);
  const dividido = pedidos.reduce((s, p) => s + p.total, 0);
  const deUmSo = c.forns.filter((f) => c.itens.every((i) => i.resp[f.id])).map((f) => ({ ...f, total: somaCom(c.itens, f) })).sort((a, b) => a.total - b.total)[0];
  const semResposta = c.itens.filter((i) => !melhorDe(i)).length;

  const gravar = (lin, frete) => {
    c.itens.forEach((i, k) => {
      if (n(lin[k].preco) > 0) i.resp[resp.id] = { preco: n(lin[k].preco), prazo: lin[k].prazo === "" ? null : Math.round(n(lin[k].prazo)) };
      else delete i.resp[resp.id];
    });
    resp.frete = frete === "" ? null : n(frete);
    setResp(null); mudou();
  };
  const pegarLink = (f) => {
    const url = "https://oimpresso.com/cotacao/exemplo-" + c.ref.toLowerCase() + "-" + f.id.toLowerCase();
    const pronto = (copiado) => setLink({ de: nomeDe(f.id), url, copiado });
    if (navigator.clipboard) navigator.clipboard.writeText(url).then(() => pronto(true), () => pronto(false)); else pronto(false);
  };
  const fechar = () => {
    c.itens.forEach((i, k) => { i.vencedor = escolhido(i, k); });
    const { STORE, proxRef } = EX();
    pedidos.forEach((p) => {
      const ref = proxRef(STORE.pedidos);
      STORE.pedidos = [{ id: ref, data: HOJE, ref, loc: c.local, forn: p.id, status: "ordenado", itens: p.itens.length, qtd: p.itens.reduce((s, i) => s + i.qtd, 0), recebida: 0, envio: "ordered", quem: "Wagner Ramos", total: p.total }].concat(STORE.pedidos);
      c.pedidos.push(ref);
    });
    c.status = "fechada"; setConfirmar(""); setLink(null); mudou();
  };
  const cancelar = () => { c.status = "cancelada"; setConfirmar(""); setLink(null); mudou(); };

  return (
    <>
      {link && <Alert tone={link.copiado ? "success" : "info"} title={(link.copiado ? "Link copiado" : "Copie o link") + ": só " + link.de + " deve receber. Vale 15 dias."} onClose={() => setLink(null)}>
        <input className="link" readOnly aria-label={"Link de resposta de " + link.de} value={link.url} onFocus={(e) => e.target.select()} /></Alert>}
      <div data-contract="cotacao-aberta"><Widget flush title="Comparar respostas" note={conta(c.itens.length, "produto", "produtos") + " · " + responderam(c) + " de " + c.forns.length + " responderam"}>
        <div className="rola"><table className="comp">
          <caption className="cmp-sr">Preço e prazo de cada fornecedor, por produto</caption>
          <thead><tr><th scope="col">Produto</th>{c.forns.map((f) => {
            const q = c.itens.filter((i) => i.resp[f.id]).length;
            return <th scope="col" key={f.id}>{nomeDe(f.id)}<small>{q ? "respondeu " + q + " de " + c.itens.length : "sem resposta"}</small>
              {aberta && <span className="bt"><Button size="sm" onClick={() => setResp(f)}>{q ? "Mudar resposta" : "Digitar resposta"}<span className="cmp-sr"> de {nomeDe(f.id)}</span></Button>
                <Button size="sm" variant="ghost" onClick={() => pegarLink(f)}>Copiar link<span className="cmp-sr"> de resposta de {nomeDe(f.id)}</span></Button></span>}</th>;
          })}</tr></thead>
          <tbody>
            {c.itens.map((i, k) => { const melhor = melhorDe(i); return (
              <tr key={k}>
                <th scope="row">{i.nome}<small>{qtd(i.qtd)} {i.un}</small>
                  {perfil.ve && jaPago(i.sku).map((p) => <small key={p.id}>{nomeDe(p.id)}: {brl(p.ultimo, 4)} em {p.em.split("-").reverse().join("/")}{p.menor < p.ultimo && ", já fez " + brl(p.menor, 4)}</small>)}</th>
                {c.forns.map((f) => {
                  const r = i.resp[f.id];
                  if (!r) return <td key={f.id}><span className="cel dim">sem resposta</span></td>;
                  if (!perfil.ve) return <td key={f.id}><span className="cel">respondeu<small>{r.prazo === null ? "sem prazo" : conta(r.prazo, "dia", "dias")}</small></span></td>;
                  const on = escolhido(i, k) === f.id, Tag = aberta ? "button" : "span";
                  return <td key={f.id}><Tag className={"cel" + (on ? " on" : "")} {...(aberta ? { type: "button", "aria-pressed": on, "aria-label": i.nome + " com " + nomeDe(f.id) + ", " + brl(r.preco, 4), onClick: () => setEscolhas({ ...escolhas, [k]: f.id }) } : {})}>
                    <b>{brl(r.preco, 4)}</b><small>{r.prazo === null ? "sem prazo" : conta(r.prazo, "dia", "dias")}{melhor === f.id && " · melhor"}{on && (c.status === "fechada" ? " · ganhou" : " · escolhido")}</small></Tag></td>;
                })}
              </tr>); })}
            {perfil.ve && <tr><th scope="row">Frete</th>{c.forns.map((f) => <td key={f.id}><span className={"cel" + (f.frete === null ? " dim" : " mono")}>{f.frete === null ? "não informado" : brl(f.frete)}</span></td>)}</tr>}
          </tbody>
        </table></div>
      </Widget></div>

      {!perfil.ve && <Alert tone="info">Seu acesso não mostra preço de compra.</Alert>}
      {perfil.ve && pedidos.length > 0 && c.status !== "cancelada" && <Widget title={c.status === "fechada" ? "O que foi pedido" : "O que vai ser pedido"}
        note={c.status === "aberta" && aberta ? "Clique num preço para trocar o fornecedor do produto." : undefined}>
        <div className="tot">
          {pedidos.map((p) => <div key={p.id}><span>{nomeDe(p.id)}</span><span className="dim">{conta(p.itens.length, "produto", "produtos")} · {p.frete === null ? "frete não informado" : "com frete de " + brl(p.frete)}{p.prazo > 0 && " · em até " + conta(p.prazo, "dia", "dias")}</span><span className="mono">{brl(p.total)}</span></div>)}
          <div><span>Total com frete</span><span className="mono">{brl(dividido)}</span></div>
        </div>
      </Widget>}
      {perfil.ve && c.status === "aberta" && pedidos.length > 1 && deUmSo && dm(deUmSo.total) < dm(dividido) &&
        <Alert tone="info" title={"Tudo com " + nomeDe(deUmSo.id) + " sai por " + brl(deUmSo.total)}>São {brl(dividido - deUmSo.total)} a menos que dividir, já com o frete.</Alert>}
      {c.pedidos.length > 0 && <div className="bt"><span>{c.pedidos.length === 1 ? "Pedido gerado:" : "Pedidos gerados:"}</span>
        {c.pedidos.map((r) => <Button key={r} size="sm" onClick={() => window.__selectRoute && window.__selectRoute("cmp-pedidos")}>{r}</Button>)}</div>}
      {aberta && <div className="bt">
        <Button variant="primary" disabled={!pedidos.length} onClick={() => setConfirmar("fechar")}>{pedidos.length > 1 ? "Gerar " + pedidos.length + " pedidos" : "Gerar pedido"}</Button>
        <Button variant="ghost" onClick={() => setConfirmar("cancelar")}>Cancelar cotação</Button>
        {!pedidos.length && <span className="dim">Nenhum fornecedor respondeu ainda.</span>}
      </div>}

      {resp && <Resposta c={c} forn={resp} onGravar={gravar} onVoltar={() => setResp(null)} />}
      {confirmar === "fechar" && <Modal open onClose={() => setConfirmar("")} title={pedidos.length > 1 ? "Gerar " + pedidos.length + " pedidos?" : "Gerar o pedido?"} width={460}
        footer={<><Button variant="ghost" onClick={() => setConfirmar("")}>Voltar</Button><Button variant="primary" onClick={fechar}>{pedidos.length > 1 ? "Gerar pedidos" : "Gerar pedido"}</Button></>}>
        <div className="tot">{pedidos.map((p) => <div key={p.id} style={{ fontWeight: 400 }}><span>{nomeDe(p.id)}</span><span className="mono">{brl(p.total)}</span></div>)}</div>
        <p className="fim">A cotação fecha e não pode ser reaberta.{semResposta > 0 && " " + conta(semResposta, "produto sem resposta fica", "produtos sem resposta ficam") + " fora."}</p></Modal>}
      {confirmar === "cancelar" && <Modal open onClose={() => setConfirmar("")} title="Cancelar esta cotação?"
        footer={<><Button variant="ghost" onClick={() => setConfirmar("")}>Voltar</Button><Button variant="danger" onClick={cancelar}>Cancelar cotação</Button></>}>
        <p className="fim">Nenhum pedido é gerado. As respostas ficam guardadas.</p></Modal>}
    </>
  );
}

function ComprasCotacoesPage() {
  const { PageHeader, Button, Widget, DataTable, StatusBadge, EmptyState } = DS();
  const [sel, setSel] = useState("");
  const [nova, setNova] = useState(false);
  const [quem, setQuem] = useState("comprador");
  const [, tick] = useState(0);
  const perfil = PERFIS[quem], c = COTS.find((x) => x.ref === sel);
  const selo = (x) => <StatusBadge tone={SIT[x.status].tom} label={SIT[x.status].l} />;
  const abrir = (ref) => { setSel(ref); setNova(false); };
  const linhas = COTS.map((x) => ({ id: x.ref, cells: { ref: <b>{x.ref}</b>, local: x.local, data: x.data, itens: String(x.itens.length), resp: responderam(x) + " de " + x.forns.length, sit: selo(x) } }));
  return (
    <div className="cmp-cot">
      <style>{ESTILO}</style>
      <PageHeader context={c ? "Compras › Cotações" : "Compras"} title={c ? c.ref : "Cotações"} freshness={c ? selo(c) : undefined}
        subtitle={c ? c.local + " · aberta em " + c.data : "Compare preço, prazo e frete e gere o pedido de quem ganhou."}
        actions={c ? <Button onClick={() => setSel("")}>Todas as cotações</Button>
          : perfil.cota && !nova ? <Button variant="primary" onClick={() => setNova(true)}><Ic name="plus" size={12} /> Nova cotação</Button> : null} />
      {c ? <Cotando key={c.ref + quem} c={c} perfil={perfil} mudou={() => tick((t) => t + 1)} /> : <>
        {nova && <div data-contract="cotacao-nova"><NovaCotacao onPronta={abrir} onDesistir={() => setNova(false)} /></div>}
        <div data-contract="cotacao-lista"><Widget flush title="Todas as cotações" note={conta(COTS.length, "cotação", "cotações") + " · clique para abrir"}>
          {COTS.length ? <DataTable caption="Cotações de compra" rows={linhas} onRowClick={(r) => abrir(r.id)} columns={[
            { key: "ref", label: "Cotação", mono: true }, { key: "local", label: "Filial" }, { key: "data", label: "Data", mono: true },
            { key: "itens", label: "Produtos", align: "right", mono: true }, { key: "resp", label: "Responderam" }, { key: "sit", label: "Situação" }]} />
            : <EmptyState variant="first" icon={<Ic name="scale" size={18} />} title="Nenhuma cotação ainda" description="Abra uma cotação para comparar fornecedores antes de pedir." />}
        </Widget></div>
      </>}
      <div className="rodape">
        <span>A cotação não move estoque nem gera conta a pagar. A tela e o link do fornecedor são ligados por empresa, em Regras de suprimentos. Dados de exemplo.</span>
        <label>Ver como<select value={quem} onChange={(e) => { setQuem(e.target.value); setNova(false); }}>{Object.keys(PERFIS).map((k) => <option key={k} value={k}>{PERFIS[k].l}</option>)}</select></label>
      </div>
    </div>
  );
}

window.ComprasCotacoesPage = ComprasCotacoesPage;
})();
