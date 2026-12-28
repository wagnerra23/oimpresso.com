// compras-nova-compra.jsx — Nova compra em tela cheia (rota cmp-nova).
// Junta numa tela só o que a produção já tem em Pages/Purchase/Create.tsx (dados gerais, itens,
// desconto/frete, totais, notas) com os cards que ela ainda não tem (despesas e anexo, prazo e campos
// da empresa, pagamento opcional, importar planilha; PRs fechados #10061 · #10070 · #10071 · #10073 ·
// #10074 · #10077). `contrato` = mesmo data-contract da produção, para a comparação achar o par. Status com os rótulos da
// produção (lang_v1: Recebido · pendente · Solicitado). Salvar põe a compra no topo da lista de
// compras-page.jsx (mesmo array do mock) e volta para ela.
// Componentes do DS: PageHeader, Button, Input, Select, Textarea, EmptyState e Modal. A tabela de
// itens usa campos nativos, como a produção (célula numérica estreita, sem rótulo visível).
(() => {
const { useState, useMemo, useRef } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const MOCK = () => window.COMPRAS_MOCK || { SUPPLIERS: {}, PURCHASES: [] };
const brl = (n) => "R$ " + Number(n || 0).toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const cent = (n) => Math.round((Number(n) || 0) * 100) / 100;
const n = (v) => Number(v) || 0;
const STATUS = [{ value: "recebido", label: "Recebido" }, { value: "rascunho", label: "Pendente" }, { value: "pedido", label: "Solicitado" }];
const FILIAIS = ["Matriz", "Filial Centro"];
const FORMAS = [{ value: "pix", label: "PIX" }, { value: "boleto", label: "Boleto" }, { value: "dinheiro", label: "Dinheiro" }, { value: "transferencia", label: "Transferência" }];
// Exemplo: em produção aparecem só os campos com rótulo em Empresa › Rótulos.
const CAMPOS_EMPRESA = [{ id: "pedido", label: "Pedido do fornecedor", obrigatorio: true }, { id: "transportadora", label: "Transportadora" }];
const CONTAS = [{ value: "", label: "Sem conta" }, { value: "bb", label: "Banco do Brasil" }, { value: "caixa", label: "Caixa da loja" }];

// Catálogo do mock: cada produto que já entrou em alguma compra, com o último custo líquido.
const catalogo = () => {
  const m = new Map();
  MOCK().PURCHASES.forEach((p) => (p.products || []).forEach((it) => { if (!m.has(it.sku)) m.set(it.sku, { sku: it.sku, name: it.name, unit: it.unit, cost: it.net }); }));
  return [...m.values()];
};

const ESTILO = `
.cmp-nc{padding:0 20px 20px;overflow:auto;height:100%}
.cmp-nc .corpo{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:12px;align-items:start;margin-top:12px}
.cmp-nc .col{display:flex;flex-direction:column;gap:12px;min-width:0}
.cmp-nc .topo{position:sticky;top:0;z-index:6;background:var(--bg)}
.cmp-nc .lado{position:sticky;top:92px}
.cmp-nc .card{background:var(--cmp-paper);border:1px solid var(--cmp-line);border-radius:6px}
.cmp-nc .card-hd{display:flex;align-items:center;gap:8px;padding:10px 14px 6px}
.cmp-nc .card-hd h3{flex:1;margin:0;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--cmp-ink-3);font-weight:500}
.cmp-nc .card-bd{padding:4px 14px 14px}
.cmp-nc .g{display:grid;gap:10px}
.cmp-nc .g2{grid-template-columns:1fr 1fr}
.cmp-nc .g4{grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
.cmp-nc .dica{font-size:11px;color:var(--cmp-ink-3);margin:4px 0 0}
.cmp-nc .erro{font-size:12px;color:var(--cmp-err);margin:6px 0 0}
.cmp-nc table{width:100%;border-collapse:collapse;font-size:12.5px}
.cmp-nc th{text-align:left;font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--cmp-ink-3);font-weight:500;padding:6px 4px;border-bottom:1px solid var(--cmp-line)}
.cmp-nc td{padding:4px;border-bottom:1px solid var(--cmp-line-2)}
.cmp-nc .r{text-align:right}
.cmp-nc td input{width:100%;height:30px;padding:0 8px;border:1px solid var(--cmp-line);border-radius:5px;background:var(--cmp-bg);color:var(--cmp-ink);font:inherit}
.cmp-nc td input[type=number]{text-align:right;font-family:var(--cmp-mono)}
.cmp-nc .mono{font-family:var(--cmp-mono)}
.cmp-nc .busca{position:relative;margin-bottom:10px}
.cmp-nc .sug{position:absolute;left:0;right:0;top:100%;margin:4px 0 0;padding:4px;list-style:none;background:var(--cmp-paper);border:1px solid var(--cmp-line);border-radius:6px;z-index:5}
.cmp-nc .sug button{display:flex;width:100%;gap:8px;padding:6px 8px;border:0;border-radius:4px;background:none;color:var(--cmp-ink);text-align:left;cursor:pointer;font:inherit}
.cmp-nc .sug button[aria-selected="true"],.cmp-nc .sug button:hover{background:var(--cmp-accent-soft)}
.cmp-nc .sug small{margin-left:auto;color:var(--cmp-ink-3)}
.cmp-nc .linha-total{display:flex;justify-content:space-between;padding:3px 0;font-size:13px}
.cmp-nc .linha-total span:last-child{font-family:var(--cmp-mono)}
.cmp-nc .linha-total.final{border-top:1px solid var(--cmp-line);margin-top:6px;padding-top:8px;font-weight:600;font-size:15px}
.cmp-nc .remover{border:0;background:none;color:var(--cmp-err);cursor:pointer;padding:4px 6px}
.cmp-nc .arquivo{font-size:12px}
`;

function Card({ titulo, acoes, children, contrato }) {
  return (
    <section className="card" aria-label={titulo} data-contract={contrato}>
      <div className="card-hd"><h3>{titulo}</h3>{acoes}</div>
      <div className="card-bd">{children}</div>
    </section>
  );
}

function ComprasNovaCompraPage() {
  const { PageHeader, Button, Input, Textarea, EmptyState, Modal } = DS();
  // Campos de seleção: o CmpSelect do módulo (compras-select.jsx), com a lista no DropdownMenu do DS.
  const Select = window.CmpSelect || (() => null);
  const SUP = MOCK().SUPPLIERS;
  const cat = useMemo(catalogo, []);
  const [g, setG] = useState({ filial: "", fornecedor: "", ref: "", data: "2026-05-22T10:30", status: "recebido" });
  const [linhas, setLinhas] = useState([]);
  const [busca, setBusca] = useState("");
  const [ativo, setAtivo] = useState(0);
  const [desc, setDesc] = useState({ tipo: "percent", valor: "" });
  const [frete, setFrete] = useState("");
  const [despesas, setDespesas] = useState([{ nome: "", valor: "" }, { nome: "", valor: "" }, { nome: "", valor: "" }, { nome: "", valor: "" }]);
  const [anexo, setAnexo] = useState("");
  const [prazo, setPrazo] = useState({ qtd: "30", unidade: "dias", frete: "" });
  const [pg, setPg] = useState({ valor: "", forma: "pix", data: "2026-05-22T10:30", conta: "" });
  const [campos, setCampos] = useState({});
  const [notas, setNotas] = useState("");
  const [erros, setErros] = useState({});
  const [sair, setSair] = useState(false);
  const [aviso, setAviso] = useState("");
  const planilha = useRef(null);

  const muda = (k) => (e) => { setG({ ...g, [k]: e.target.value }); setErros((er) => ({ ...er, [k]: "" })); };
  const escolhe = (k) => (v) => muda(k)({ target: { value: v } });
  const sugestoes = busca.trim() ? cat.filter((c) => (c.name + " " + c.sku).toLowerCase().includes(busca.trim().toLowerCase())).slice(0, 6) : [];
  const adicionar = (c) => {
    setLinhas((ls) => [...ls, c ? { sku: c.sku, nome: c.name, unit: c.unit, qtd: "1", custo: String(c.cost), desc: "0" } : { sku: "", nome: busca.trim(), unit: "un", qtd: "1", custo: "", desc: "0" }]);
    setBusca(""); setAtivo(0); setErros((e) => ({ ...e, itens: "" }));
  };
  const naBusca = (e) => {
    if (e.key === "ArrowDown" && sugestoes.length) { e.preventDefault(); setAtivo((ativo + 1) % sugestoes.length); }
    else if (e.key === "ArrowUp" && sugestoes.length) { e.preventDefault(); setAtivo((ativo - 1 + sugestoes.length) % sugestoes.length); }
    else if (e.key === "Enter") { e.preventDefault(); adicionar(sugestoes[ativo]); }
    else if (e.key === "Escape") setBusca("");
  };
  const mudaLinha = (i, k, v) => setLinhas((ls) => ls.map((l, j) => (j === i ? { ...l, [k]: v } : l)));
  const subLinha = (l) => cent(n(l.qtd) * n(l.custo) * (1 - n(l.desc) / 100));

  const t = useMemo(() => {
    const subtotal = cent(linhas.reduce((s, l) => s + subLinha(l), 0));
    const descontoValor = cent(desc.tipo === "percent" ? subtotal * n(desc.valor) / 100 : n(desc.valor));
    const somaDespesas = cent(despesas.reduce((s, d) => s + n(d.valor), 0));
    const total = cent(subtotal - descontoValor + n(frete) + somaDespesas);
    return { subtotal, descontoValor, somaDespesas, frete: cent(frete), total };
  }, [linhas, desc, frete, despesas]);
  const pago = cent(pg.valor);
  const acima = pago > t.total;

  const baixarModelo = () => {
    const url = URL.createObjectURL(new Blob(["sku;quantidade;custo\nPROD-200;10;7,50\n"], { type: "text/csv" }));
    const a = document.createElement("a"); a.href = url; a.download = "modelo-itens-compra.csv"; a.click(); URL.revokeObjectURL(url);
  };
  const importar = (e) => {
    const f = e.target.files && e.target.files[0]; if (!f) return;
    f.text().then((txt) => {
      const novas = txt.split(/\r?\n/).slice(1).map((ln) => ln.split(";")).filter((c) => c[0] && c[0].trim()).map(([sku, q, c]) => {
        const p = cat.find((x) => x.sku === sku.trim());
        return { sku: sku.trim(), nome: p ? p.name : sku.trim(), unit: p ? p.unit : "un", qtd: String(n((q || "").replace(",", "."))), custo: String(n((c || "").replace(",", ".")) || (p ? p.cost : 0)), desc: "0" };
      });
      setLinhas((ls) => [...ls, ...novas]);
      setAviso(novas.length ? `${novas.length} ${novas.length === 1 ? "item entrou" : "itens entraram"} da planilha ${f.name}.` : `A planilha ${f.name} não tinha linhas de item.`);
    });
    e.target.value = "";
  };

  const salvar = () => {
    const er = {};
    if (!g.filial) er.filial = "Escolha a filial.";
    if (!g.fornecedor) er.fornecedor = "Escolha o fornecedor.";
    if (!linhas.length) er.itens = "Adicione pelo menos um item.";
    else if (linhas.some((l) => !l.nome.trim() || n(l.qtd) <= 0)) er.itens = "Todo item precisa de nome e quantidade maior que zero.";
    CAMPOS_EMPRESA.forEach((c) => { if (c.obrigatorio && !(campos[c.id] || "").trim()) er[c.id] = "Preencha: " + c.label.toLowerCase() + "."; });
    if (acima) er.pago = "O pagamento passa do total da compra.";
    setErros(er);
    if (Object.keys(er).length) return;
    const lista = MOCK().PURCHASES;
    const prox = Math.max(0, ...lista.map((p) => parseInt(String(p.id).replace(/\D/g, ""), 10) || 0)) + 1;
    const recebida = g.status === "recebido";
    lista.unshift({
      id: "COMP-" + prox, ref: g.ref.trim() || "-", supplier: g.fornecedor, date: g.data.slice(0, 10), hora: g.data.slice(11, 16), stage: g.status,
      total: t.total, paid: pago, due: recebida ? cent(t.total - pago) : 0, items: linhas.length, locName: g.filial,
      xmlChave: "", payTerm: pago >= t.total && t.total > 0 ? "À vista" : `${n(prazo.qtd)} ${prazo.unidade}`, desc: desc.tipo === "percent" ? n(desc.valor) : 0,
      shipping: t.frete, expenses: t.somaDespesas, notes: notas.trim(), returnExists: false, returnDue: 0, document: anexo,
      products: linhas.map((l) => ({ name: l.nome, sku: l.sku || "-", qty: n(l.qtd), unit: l.unit, costBefore: n(l.custo), disc: n(l.desc), net: cent(n(l.custo) * (1 - n(l.desc) / 100)), tax: 0, total: subLinha(l), lot: "-" })),
      timeline: [{ t: "now", by: "Wagner", at: g.data.replace("T", " "), title: "Compra lançada na Nova compra" }],
    });
    if (window.__selectRoute) window.__selectRoute("compras");
  };
  const cancelar = () => (linhas.length || g.fornecedor ? setSair(true) : window.__selectRoute && window.__selectRoute("compras"));

  return (
    <div className="compras-root">
      <style>{ESTILO}</style>
      <div className="cmp-nc">
        <div className="topo"><PageHeader title="Nova compra" subtitle="Registrar entrada de mercadoria — fornecedor, itens, totais."
          actions={<div style={{ display: "flex", gap: 8 }}>
            <Button variant="ghost" onClick={cancelar}>Cancelar</Button>
            <Button variant="primary" onClick={salvar}>Salvar compra</Button>
          </div>} /></div>
        <div className="corpo">
          <div className="col">
            <Card contrato="purchase-dados-gerais" titulo="Dados gerais">
              <div className="g g4">
                <Select id="nc-filial" label="Filial *" value={g.filial} onChange={escolhe("filial")} error={erros.filial}
                  options={[{ value: "", label: "Selecione uma filial…" }, ...FILIAIS.map((f) => ({ value: f, label: f }))]} />
                <Select id="nc-fornecedor" label="Fornecedor *" value={g.fornecedor} onChange={escolhe("fornecedor")} error={erros.fornecedor}
                  options={[{ value: "", label: "Selecione o fornecedor…" }, ...Object.keys(SUP).map((k) => ({ value: k, label: SUP[k].name }))]} />
                <Input label="Ref. Nº" value={g.ref} onChange={muda("ref")} placeholder="(gerado se vazio)" />
                <Input label="Data *" type="datetime-local" value={g.data} onChange={muda("data")} />
                <Select id="nc-status" label="Status *" value={g.status} onChange={escolhe("status")} options={STATUS} />
              </div>
            </Card>

            <Card contrato="purchase-itens" titulo="Itens da compra" acoes={<>
              <span className="dica" style={{ margin: 0 }}>{linhas.length} {linhas.length === 1 ? "item" : "itens"}</span>
              <Button size="sm" onClick={() => planilha.current && planilha.current.click()}>Importar planilha</Button>
              <Button size="sm" onClick={baixarModelo}>Baixar modelo</Button>
              <input ref={planilha} type="file" accept=".csv,text/csv" hidden onChange={importar} aria-label="Planilha de itens" />
            </>}>
              <div className="busca">
                <Input value={busca} onChange={(e) => { setBusca(e.target.value); setAtivo(0); }} onKeyDown={naBusca}
                  placeholder="Buscar produto pelo nome ou código e tecle Enter" />
                {sugestoes.length > 0 &&
                  <ul className="sug" role="listbox" aria-label="Produtos encontrados">
                    {sugestoes.map((c, i) => <li key={c.sku}><button type="button" role="option" aria-selected={i === ativo} onClick={() => adicionar(c)}>
                      {c.name}<small>{c.sku} · {brl(c.cost)}/{c.unit}</small></button></li>)}
                  </ul>}
              </div>
              {aviso && <p className="dica" role="status">{aviso}</p>}
              {erros.itens && <p className="erro" role="alert">{erros.itens}</p>}
              {linhas.length === 0
                ? <EmptyState title="Nenhum item adicionado" description="Busque um produto acima, importe uma planilha ou digite o nome e tecle Enter." />
                : <table>
                    <thead><tr><th>Produto</th><th className="r" style={{ width: 80 }}>Qtd</th><th className="r" style={{ width: 100 }}>Custo unit.</th><th className="r" style={{ width: 70 }}>Desc %</th><th className="r" style={{ width: 110 }}>Subtotal</th><th style={{ width: 32 }}></th></tr></thead>
                    <tbody>{linhas.map((l, i) => (
                      <tr key={i}>
                        <td><input aria-label={`Item ${i + 1}: produto`} value={l.nome} onChange={(e) => mudaLinha(i, "nome", e.target.value)} /></td>
                        <td><input type="number" step="0.01" min="0" aria-label={`Item ${i + 1}: quantidade`} value={l.qtd} onChange={(e) => mudaLinha(i, "qtd", e.target.value)} /></td>
                        <td><input type="number" step="0.01" min="0" aria-label={`Item ${i + 1}: custo unitário`} value={l.custo} onChange={(e) => mudaLinha(i, "custo", e.target.value)} /></td>
                        <td><input type="number" step="0.01" min="0" max="100" aria-label={`Item ${i + 1}: desconto em %`} value={l.desc} onChange={(e) => mudaLinha(i, "desc", e.target.value)} /></td>
                        <td className="r mono">{brl(subLinha(l))}</td>
                        <td><button type="button" className="remover" aria-label={`Remover item ${i + 1}`} onClick={() => setLinhas(linhas.filter((_, j) => j !== i))}>✕</button></td>
                      </tr>))}</tbody>
                  </table>}
            </Card>

            <Card contrato="purchase-despesas-anexo" titulo="Despesas adicionais e anexo">
              <div className="g g2">
                <div className="g">
                  {despesas.map((d, i) => (
                    <div key={i} className="g" style={{ gridTemplateColumns: "1fr 8rem" }}>
                      <Input value={d.nome} placeholder={`Despesa ${i + 1}`} onChange={(e) => setDespesas(despesas.map((x, j) => (j === i ? { ...x, nome: e.target.value } : x)))} />
                      <Input type="number" value={d.valor} placeholder="0,00" onChange={(e) => setDespesas(despesas.map((x, j) => (j === i ? { ...x, valor: e.target.value } : x)))} />
                    </div>))}
                  <p className="dica">Somam ao total final da compra.</p>
                </div>
                <div>
                  <label className="arquivo">Anexo da nota<br />
                    <input type="file" onChange={(e) => setAnexo(e.target.files && e.target.files[0] ? e.target.files[0].name : "")} />
                  </label>
                  <p className="dica">{anexo ? "Anexado: " + anexo : "PDF, imagem, planilha ou documento."}</p>
                </div>
              </div>
            </Card>

            <Card contrato="purchase-campos-extras" titulo="Prazo, frete e campos da empresa">
              <div className="g g4">
                <Input label="Prazo de pagamento" type="number" value={prazo.qtd} onChange={(e) => setPrazo({ ...prazo, qtd: e.target.value })} />
                <Select id="nc-prazo-un" label="Unidade do prazo" value={prazo.unidade} onChange={(v) => setPrazo({ ...prazo, unidade: v })} options={[{ value: "dias", label: "dias" }, { value: "meses", label: "meses" }]} />
                <div style={{ gridColumn: "span 2" }}><Input label="Detalhes do frete" value={prazo.frete} placeholder="CIF por conta do fornecedor" onChange={(e) => setPrazo({ ...prazo, frete: e.target.value })} /></div>
                {CAMPOS_EMPRESA.map((c) => <Input key={c.id} label={c.label + (c.obrigatorio ? " *" : "")} value={campos[c.id] || ""} error={erros[c.id]}
                  onChange={(e) => { setCampos({ ...campos, [c.id]: e.target.value }); setErros((er) => ({ ...er, [c.id]: "" })); }} />)}
              </div>
              <p className="dica">Os dois últimos são exemplo: aparecem só os campos que a empresa configurou em Empresa › Rótulos.</p>
            </Card>

            <Card contrato="purchase-notas" titulo="Notas adicionais">
              <Textarea value={notas} onChange={(e) => setNotas(e.target.value)} placeholder="Observações internas sobre esta compra" rows={2} />
            </Card>
          </div>

          <div className="col lado">
            <Card contrato="purchase-descontos" titulo="Desconto e frete">
              <div className="g g2">
                <Select id="nc-desc-tipo" label="Tipo do desconto" value={desc.tipo} onChange={(v) => setDesc({ ...desc, tipo: v })} options={[{ value: "percent", label: "Percentual" }, { value: "fixed", label: "Valor (R$)" }]} />
                <Input label={desc.tipo === "percent" ? "Desconto (%)" : "Desconto (R$)"} type="number" value={desc.valor} onChange={(e) => setDesc({ ...desc, valor: e.target.value })} />
              </div>
              <div style={{ marginTop: 10 }}><Input label="Frete (R$)" type="number" value={frete} onChange={(e) => setFrete(e.target.value)} /></div>
            </Card>
            <Card contrato="purchase-totais" titulo="Totais">
              <div className="linha-total"><span>Subtotal itens</span><span>{brl(t.subtotal)}</span></div>
              <div className="linha-total"><span>Desconto</span><span>- {brl(t.descontoValor)}</span></div>
              <div className="linha-total"><span>Frete</span><span>+ {brl(t.frete)}</span></div>
              <div className="linha-total"><span>Despesas adicionais</span><span>+ {brl(t.somaDespesas)}</span></div>
              <div className="linha-total final"><span>Total final</span><span>{brl(t.total)}</span></div>
            </Card>
            <Card contrato="purchase-pagamento" titulo="Pagamento (opcional)">
              <div className="g">
                <Input label="Valor pago agora" type="number" value={pg.valor} onChange={(e) => setPg({ ...pg, valor: e.target.value })} error={acima ? "O pagamento passa do total da compra." : erros.pago} />
                <div className="g g2">
                  <Select id="nc-forma" label="Forma" value={pg.forma} onChange={(v) => setPg({ ...pg, forma: v })} options={FORMAS} />
                  <Select id="nc-conta" label="Conta" value={pg.conta} onChange={(v) => setPg({ ...pg, conta: v })} options={CONTAS} />
                </div>
                <Input label="Data do pagamento" type="datetime-local" value={pg.data} onChange={(e) => setPg({ ...pg, data: e.target.value })} />
              </div>
              <p className="dica">Em branco, a compra nasce a prazo: {n(prazo.qtd)} {prazo.unidade}.</p>
            </Card>
          </div>
        </div>
      </div>
      {sair && <Modal open onClose={() => setSair(false)} title="Sair sem salvar?"
        footer={<><Button variant="ghost" onClick={() => setSair(false)}>Continuar editando</Button><Button variant="danger" onClick={() => window.__selectRoute && window.__selectRoute("compras")}>Sair sem salvar</Button></>}>
        <p style={{ margin: 0 }}>Os itens e os dados desta compra não foram salvos e serão perdidos.</p>
      </Modal>}
    </div>
  );
}

window.ComprasNovaCompraPage = ComprasNovaCompraPage;
})();
