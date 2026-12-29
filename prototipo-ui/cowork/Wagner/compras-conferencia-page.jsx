// compras-conferencia-page.jsx — Conferir mercadoria (rota cmp-conferencia, aberta pela gaveta da compra).
// A tela nasceu direto em produção (Pages/Compras/Conferencia.tsx, US-COM-034), sem desenho aqui. As
// regras são as dela (ConferenciaController e InspecaoDoRecebimento): bom + defeito + falta = o que a
// compra diz; o que faltou ou tem defeito sai do estoque e vira UMA devolução por compra; cada produto é
// conferido uma vez; na conferência cega a quantidade da compra não aparece enquanto se conta.
// Diferença proposta: sem a cega, digitar o defeito já desconta do "Chegou bom" (em produção a pessoa
// tem de baixar os dois campos, senão o servidor recusa por passar da compra).
// Lista em grid, e não DataTable: no celular do depósito cada produto vira um bloco com os seus campos.
// `data-contract` = o mesmo da produção.
(() => {
const { useState } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const CM = () => window.COMPRAS_MOCK || { SUPPLIERS: {}, PURCHASES: [], etapa: () => "" };
const n = (v) => Number(v) || 0;
// Quantidade tem 4 casas: a conta é feita em inteiros, como no servidor.
const dm = (v) => Math.round(n(v) * 1e4);
const qtd = (v) => n(v).toLocaleString("pt-BR", { maximumFractionDigits: 4 });
const conta = (k, um, varios) => k + " " + (k === 1 ? um : varios);
const RESULTADO = { aprovado: ["Tudo certo", "success"], parcial: ["Parte voltou", "warning"], reprovado: ["Voltou tudo", "danger"] };
// Só do protótipo: em produção a regra é da empresa e a situação vem da compra.
const MODOS = { vendo: "Vendo a quantidade da compra", cega: "Conferência cega", pendente: "Compra ainda não recebida" };
const RECEBIDAS = ["recebido", "conferido", "pago"];

const faltaDe = (it, l) => (dm(it.qty) - dm(l.boa) - dm(l.defeito)) / 1e4;
const motivoDe = (l, falta) => [n(l.defeito) > 0 && qtd(l.defeito) + " com defeito: " + l.motivo.trim(), falta > 0 && "faltou " + qtd(falta)].filter(Boolean).join("; ");

// Grava como o servidor: resultado por produto e uma devolução por compra (a que já existe é somada).
function gravar(p, linhas) {
  p.conferencia = p.products.map((it, k) => {
    const falta = faltaDe(it, linhas[k]), fora = (dm(linhas[k].defeito) + dm(falta)) / 1e4;
    return { boa: n(linhas[k].boa), fora, motivo: motivoDe(linhas[k], falta), resultado: fora === 0 ? "aprovado" : n(linhas[k].boa) === 0 ? "reprovado" : "parcial" };
  });
  const voltam = p.products.map((it, k) => ({ it, c: p.conferencia[k] })).filter((x) => x.c.fora > 0);
  const valor = Math.round(voltam.reduce((s, x) => s + x.c.fora * x.it.total / x.it.qty, 0) * 100) / 100;
  const EX = window.COMPRAS_EXTRAS;
  if (voltam.length && EX) {
    const motivo = voltam.map((x) => x.it.name + ": " + x.c.motivo).join(". ") + ".";
    let d = EX.STORE.devs.find((x) => x.pai === p.id);
    if (d) { d.total = Math.round((d.total + valor) * 100) / 100; d.itens += voltam.length; d.motivo += " " + motivo; }
    else {
      const num = Math.max(0, ...EX.STORE.devs.map((x) => +x.ref.slice(-4))) + 1;
      d = { id: "conf-" + p.id, data: "22/08/2026", ref: "DC-2026-" + String(num).padStart(4, "0"), pai: p.id, loc: p.locName, total: valor, itens: voltam.length, motivo };
      EX.STORE.devs = [d].concat(EX.STORE.devs);
    }
    p.returnExists = true; p.returnDue = d.total; p.devolucaoRef = d.ref;
  }
  p.devolvidoNaConferencia = valor;
  p.timeline = [{ t: "ok", by: "Larissa", at: "2026-05-22 12:00", title: "Mercadoria conferida",
    notes: voltam.length ? conta(voltam.length, "produto voltou", "produtos voltaram") + " para o fornecedor, no todo ou em parte." : "Tudo certo." }].concat(p.timeline || []);
}

const ESTILO = `
.cmp-conf{padding:0 20px 32px;display:grid;gap:14px;overflow:auto;height:100%;align-content:start;grid-auto-rows:max-content;grid-template-columns:minmax(0,1fr);container-type:inline-size}
.cmp-conf .cmp-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.cmp-conf .bt{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.cmp-conf .dim{color:var(--text-mute);font-size:12px}
.cmp-conf ul{margin:0;padding:0;list-style:none}
.cmp-conf .cab,.cmp-conf .lin{display:grid;grid-template-columns:minmax(0,1.5fr) 96px 108px 108px minmax(150px,1fr) 124px;gap:4px 14px;padding:10px 14px;border-bottom:1px solid var(--border-2);align-items:start}
.cmp-conf .cega .cab,.cmp-conf .cega .lin{grid-template-columns:minmax(0,1.5fr) 108px 108px minmax(150px,1fr) 124px}
.cmp-conf .cab{padding-block:8px;background:var(--bg-2);border-color:var(--border);font:600 11.5px/1.35 var(--font-sans);color:var(--text-dim)}
.cmp-conf .lin:last-child{border-bottom:0}
.cmp-conf .r{text-align:right}
.cmp-conf .prod b{display:block;font:500 13.5px/1.35 var(--font-sans);color:var(--text)}
.cmp-conf .na{padding-top:7px;text-align:right;font:13px/1.35 var(--font-mono);color:var(--text-dim)}
.cmp-conf .rot{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.cmp-conf .campo{display:block;position:relative}
.cmp-conf .campo input{width:100%;height:32px;box-sizing:border-box;padding:0 8px;border:1px solid var(--border);border-radius:6px;background:var(--surface);color:var(--text);font:13px var(--font-sans)}
.cmp-conf .campo input[type=number]{font-family:var(--font-mono);text-align:right}
.cmp-conf .campo input:focus-visible{outline:0;border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-soft)}
.cmp-conf .campo input[aria-invalid=true]{border-color:var(--color-destructive-fg)}
.cmp-conf .campo input:disabled{opacity:.6}
.cmp-conf .sit{display:grid;gap:3px;justify-items:start;padding-top:5px}
.cmp-conf .res{grid-column:2/-2;padding-top:6px;font-size:13px;color:var(--text-dim)}
.cmp-conf .erro{grid-column:1/-1;margin:2px 0 0;font-size:12.5px;color:var(--color-destructive-fg)}
.cmp-conf .volta{display:grid;margin:0 0 10px;padding:0;list-style:none}
.cmp-conf .volta li{display:flex;gap:12px;justify-content:space-between;padding:7px 0;border-bottom:1px solid var(--border-2);font-size:13px}
.cmp-conf .volta li span:last-child{text-align:right;color:var(--text-dim)}
.cmp-conf .fim{margin:0;font:400 13px/1.5 var(--font-sans);color:var(--text-dim)}
.cmp-conf .fim+.fim{margin-top:8px}
.cmp-conf .rodape{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;color:var(--text-mute);font-size:12px}
.cmp-conf .rodape select{margin-left:6px;font:inherit;padding:2px 6px;border:1px dashed var(--border);border-radius:6px;background:var(--bg-2);color:var(--text-dim)}
@container (max-width:760px){
.cmp-conf .cab{display:none}
.cmp-conf .lin,.cmp-conf .cega .lin{grid-template-columns:1fr 1fr;gap:10px}
.cmp-conf .prod,.cmp-conf .mot,.cmp-conf .sit,.cmp-conf .res{grid-column:1/-1}
.cmp-conf .na{grid-column:1/-1;padding:0;text-align:left}
.cmp-conf .na .cmp-sr{position:static;clip:auto;width:auto;height:auto}
.cmp-conf .mot:empty{display:none}
.cmp-conf .rot{position:static;display:block;width:auto;height:auto;clip:auto;margin-bottom:4px;font:500 12px/1.35 var(--font-sans);color:var(--text-dim)}
.cmp-conf .campo input{height:44px;font-size:16px}
}
`;

function Conferir({ p, modo, mudou }) {
  const { Widget, Button, Alert, Modal, StatusBadge } = DS();
  const cega = modo === "cega", recebida = modo !== "pendente" && RECEBIDAS.includes(CM().etapa(p));
  const feita = p.conferencia;
  const [linhas, setLinhas] = useState(() => p.products.map((it) => ({ boa: cega || !recebida ? "" : String(it.qty), defeito: "", motivo: "", mexeu: cega })));
  const [erros, setErros] = useState({});
  const [confirmar, setConfirmar] = useState(false);
  const muda = (k, campo) => (e) => {
    const v = e.target.value;
    setErros((x) => ({ ...x, [k]: undefined }));
    setLinhas((ls) => ls.map((l, j) => {
      if (j !== k) return l;
      const novo = { ...l, [campo]: v };
      if (campo === "boa") novo.mexeu = true;
      if (campo === "defeito" && !l.mexeu) novo.boa = String(Math.max(0, (dm(p.products[k].qty) - dm(v)) / 1e4));
      return novo;
    }));
  };
  const situacao = (it, l) => {
    if (!recebida) return ["A conferir", "neutral"];
    if (cega) return l.boa === "" ? ["Falta contar", "neutral"] : ["Contado", "info"];
    const falta = faltaDe(it, l);
    if (falta < 0) return ["Veio a mais", "danger"];
    return falta === 0 && n(l.defeito) === 0 ? ["Tudo certo", "success"] : n(l.boa) === 0 ? ["Volta tudo", "danger"] : ["Parte volta", "warning"];
  };
  const terminar = () => {
    const e = {};
    p.products.forEach((it, k) => {
      const l = linhas[k];
      if (n(l.boa) < 0) e[k] = ["boa", "Informe quanto chegou bom."];
      else if (n(l.defeito) < 0) e[k] = ["defeito", "Informe quanto veio com defeito."];
      else if (faltaDe(it, l) < 0) e[k] = ["boa", "Chegou mais do que a compra diz. Lance o que veio a mais em outra compra."];
      else if (n(l.defeito) > 0 && !l.motivo.trim()) e[k] = ["motivo", "Diga qual é o defeito."];
    });
    setErros(e);
    const primeiro = Object.keys(e)[0];
    if (primeiro === undefined) setConfirmar(true);
    else { const alvo = document.getElementById("conf-" + e[primeiro][0] + "-" + primeiro); if (alvo) alvo.focus(); }
  };
  const semContar = linhas.filter((l) => l.boa === "").length;
  const voltam = p.products.map((it, k) => ({ it, l: linhas[k], falta: faltaDe(it, linhas[k]) })).filter((x) => n(x.l.defeito) > 0 || x.falta > 0);
  const campo = (k, nome, rotulo, extra) => {
    const it = p.products[k], ruim = erros[k] && erros[k][0] === nome;
    return <label className="campo"><span className="rot">{rotulo}</span>
      <input id={"conf-" + nome + "-" + k} aria-label={rotulo + " de " + it.name} aria-invalid={ruim || undefined} aria-describedby={ruim ? "conf-erro-" + k : undefined}
        disabled={!recebida} value={linhas[k][nome]} onChange={muda(k, nome)} {...extra} /></label>;
  };
  const numero = { type: "number", min: "0", step: "0.0001", inputMode: "decimal" };
  const irDevolucoes = () => window.__selectRoute && window.__selectRoute("cmp-devolucoes");

  return (
    <>
      {!recebida && !feita && <Alert tone="warn" title="Esta compra ainda não está como recebida">Marque como recebida para conferir.</Alert>}
      {feita && (p.devolvidoNaConferencia > 0
        ? <Alert tone="success" title="Conferência gravada" action={<Button size="sm" onClick={irDevolucoes}>Ver a devolução {p.devolucaoRef}</Button>}>O que faltou ou veio com defeito saiu do estoque como devolução ao fornecedor.</Alert>
        : <Alert tone="success" title="Conferência gravada: tudo certo">O estoque não mudou.</Alert>)}
      <div data-contract="conferencia"><Widget flush title="O que chegou" note={conta(p.products.length, "produto", "produtos") + (cega && !feita ? " · conte sem consultar a nota" : "")}>
        <div className={cega && !feita ? "cega" : undefined}>
          <div className="cab" aria-hidden="true"><span>Produto</span>{!(cega && !feita) && <span className="r">Na compra</span>}
            {feita ? <><span style={{ gridColumn: "span 3" }}>Como ficou</span></> : <><span className="r">Chegou bom</span><span className="r">Com defeito</span><span>Qual defeito</span></>}<span>Situação</span></div>
          <ul>
            {p.products.map((it, k) => {
              const c = feita && feita[k], [rotulo, tom] = c ? RESULTADO[c.resultado] : situacao(it, linhas[k]), falta = faltaDe(it, linhas[k]);
              return (
                <li className="lin" key={it.sku}>
                  <span className="prod"><b>{it.name}</b><span className="dim">{it.sku}{it.lot && it.lot !== "-" && " · lote " + it.lot}</span></span>
                  {!(cega && !c) && <span className="na">{qtd(it.qty)} {it.unit}<span className="cmp-sr"> na compra</span></span>}
                  {c ? <span className="res" style={{ gridColumn: "span 3" }}>{c.boa === 0 ? "Nada ficou" : qtd(c.boa) + " " + it.unit + (c.boa === 1 ? " ficou" : " ficaram")} no estoque{c.motivo && "; " + c.motivo}.</span> : <>
                    {campo(k, "boa", "Chegou bom", numero)}
                    {campo(k, "defeito", "Com defeito", { ...numero, placeholder: recebida ? "0" : "" })}
                    <span className="mot">{n(linhas[k].defeito) > 0 && campo(k, "motivo", "Qual defeito", { type: "text", maxLength: 150, placeholder: "Ex.: rasgado, cor errada" })}</span></>}
                  <span className="sit"><StatusBadge tone={tom} label={rotulo} />{!c && !cega && recebida && falta > 0 && <span className="dim">{falta === 1 ? "falta" : "faltam"} {qtd(falta)} {it.unit}</span>}</span>
                  {erros[k] && !c && <p className="erro" id={"conf-erro-" + k} role="alert">{it.name}: {erros[k][1].charAt(0).toLowerCase() + erros[k][1].slice(1)}</p>}
                </li>);
            })}
          </ul>
        </div>
      </Widget></div>
      {!feita && recebida && <div className="bt"><Button variant="primary" onClick={terminar}>Terminar conferência</Button>
        {cega && semContar > 0 && <span className="dim">{conta(semContar, "produto por contar", "produtos por contar")}</span>}</div>}
      {confirmar && <Modal open onClose={() => setConfirmar(false)} title="Gravar a conferência?" width={480}
        footer={<><Button variant="ghost" onClick={() => setConfirmar(false)}>Voltar</Button><Button variant="primary" onClick={() => { gravar(p, linhas); setConfirmar(false); mudou(); }}>Gravar</Button></>}>
        <div>
          {!cega && voltam.length > 0 && <ul className="volta" aria-label="O que volta ao fornecedor">{voltam.map((x) => <li key={x.it.sku}><span>{x.it.name}</span><span>{motivoDe(x.l, x.falta)}</span></li>)}</ul>}
          {cega && semContar > 0 && <p className="fim">{conta(semContar, "produto ficou sem quantidade e conta", "produtos ficaram sem quantidade e contam")} como não recebido.</p>}
          <p className="fim">{!cega && !voltam.length ? "Tudo chegou certo, e o estoque não muda." : "O que faltou ou veio com defeito sai do estoque e vira devolução ao fornecedor."} Cada produto é conferido uma vez só.</p>
        </div></Modal>}
    </>
  );
}

function ComprasConferenciaPage() {
  const { PageHeader, Button, EmptyState, StatusBadge } = DS();
  // A compra vem da gaveta; pelo endereço direto, a primeira recebida com itens.
  const [id] = useState(() => window.__comprasConferir || (CM().PURCHASES.find((p) => p.products && RECEBIDAS.includes(CM().etapa(p))) || {}).id);
  React.useEffect(() => { delete window.__comprasConferir; }, []);
  const [modo, setModo] = useState("vendo");
  const [, tick] = useState(0);
  const p = CM().PURCHASES.find((x) => x.id === id);
  const voltar = () => { window.__comprasPedido = p ? { abrir: p.id, aba: "conferencia" } : {}; if (window.__selectRoute) window.__selectRoute("compras"); };
  return (
    <div className="cmp-conf">
      <style>{ESTILO}</style>
      <PageHeader context="Compras" title="Conferir mercadoria" freshness={p && p.conferencia ? <StatusBadge tone="success" label="Conferida" /> : undefined}
        subtitle={p ? "Compra " + p.id + " · " + p.ref + " · " + (CM().SUPPLIERS[p.supplier] || {}).name : undefined}
        actions={<Button onClick={voltar}>Voltar para a compra</Button>} />
      {p && p.products ? <Conferir key={p.id + modo} p={p} modo={modo} mudou={() => tick((t) => t + 1)} />
        : EmptyState && <EmptyState title="Itens não detalhados" description="Importe o XML da NF-e para conferir produto a produto." />}
      <div className="rodape">
        <span>A conferência e a conferência cega são ligadas por empresa, em Regras de suprimentos. Dados de exemplo.</span>
        <label>Ver como<select value={modo} onChange={(e) => setModo(e.target.value)}>{Object.keys(MODOS).map((k) => <option key={k} value={k}>{MODOS[k]}</option>)}</select></label>
      </div>
    </div>
  );
}

window.ComprasConferenciaPage = ComprasConferenciaPage;
})();
