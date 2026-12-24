// compras-entrada-xml-page.jsx — Entrada por XML (rota cmp-entrada-xml): conferência da NF-e do
// fornecedor antes de virar compra. Fonte da tela Compras/EntradaXml (US-COM-003 · ADR entrada por
// XML, fase 4); parte da aba Entradas de fiscal-tributacao.jsx (TrEntradas, UC-TRB-18).
// Era um HTML solto do protótipo de 27/10/2026, com tokens, botões e <select> próprios numa shadow
// root. Agora é página React com os componentes do DS: PageHeader, StatusBadge, Button, Alert,
// DataTable e Widget; os campos de seleção usam o CmpSelect do módulo (lista no DropdownMenu do DS).
// A tabela de itens é feita à mão: a célula da DataTable e o Widget cortam o que passa da borda, e
// o menu do CmpSelect abre dentro da célula. Por isso o .painel dela também não tem overflow.
// Mesmos dados de EXEMPLO e as mesmas regras de trava.
(() => {
const { useState, useRef } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const brl = (v) => v.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });

// CFOP da nota do fornecedor → CFOP da nossa entrada.
const CFOP = { "5102": "1102", "6102": "2102", "5101": "1101", "6101": "2101", "5405": "1403", "6403": "2403", "5949": "1949" };
const PRODUTOS = ["Lona front 440g", "Tinta solvente ciano 1L", "Diluente 5L", "ACM 3mm branco"];
const NOVO = "Produto novo (fora de venda)";
const LOCAIS = ["Loja Centro", "Depósito"];
const NOTAS = [
  { id: 1, forn: "Lona e Cia Distribuidora", nota: "1174", data: "20/10/2026", origem: "SEFAZ", total: 1392.00, cad: true, itens: [
    { d: "LONA FRONT 440G 3,20M", cod: "LF440", q: "50 M2", ncm: "39211390", cfop: "6102", cst: "000", icms: 96.00, v: 1100.00, prod: "Lona front 440g" },
    { d: "TINTA SOLV CIANO 1L", cod: "TS-C1", q: "4 UN", ncm: "32089010", cfop: "6102", cst: "000", icms: 14.40, v: 120.00, prod: null, sug: "Tinta solvente ciano 1L" },
    { d: "DILUENTE 5L", cod: "DL5", q: "2 GL", ncm: "38140000", cfop: "6403", cst: "060", icms: null, v: 120.00, prod: null } ] },
  { id: 2, forn: "Chapas Norte Ltda", nota: "88", data: "18/10/2026", origem: "Arquivo", total: 640.00, cad: false, itens: [
    { d: "ACM 3MM BRANCO 1,22X5", cod: "ACM3B", q: "2 UN", ncm: "76061290", cfop: "5102", cst: "101", icms: null, v: 640.00, prod: "ACM 3mm branco" } ] },
];
const COLUNAS_NOTAS = [
  { key: "forn", label: "Fornecedor" },
  { key: "nota", label: "Nota", mono: true },
  { key: "data", label: "Emissão" },
  { key: "origem", label: "Origem" },
  { key: "total", label: "Valor", align: "right", mono: true },
];

const ESTILO = `
.cmp-exml{padding:0 20px 48px;display:grid;gap:14px;overflow:auto;scrollbar-gutter:stable;height:100%;align-content:start;grid-auto-rows:max-content;grid-template-columns:minmax(0,1fr)}
.cmp-exml .arquivo{max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;color:var(--text-dim)}
.cmp-exml .cards{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.cmp-exml .linha{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:6px 0;border-top:1px solid var(--border-2);font-size:12.5px;line-height:1.4}
.cmp-exml .linha:first-child{border-top:0;padding-top:0}
.cmp-exml .linha:last-child{padding-bottom:0}
.cmp-exml .linha > :first-child{color:var(--text-dim);flex:none}
.cmp-exml .linha > :last-child{text-align:right}
.cmp-exml .mono{font-family:var(--font-mono);font-variant-numeric:tabular-nums}
.cmp-exml .painel{background:var(--surface);border:1px solid var(--border);border-radius:12px;min-width:0}
.cmp-exml .painel h3{margin:0;padding:12px 14px;font:600 13.5px/1.25 var(--font-sans);color:var(--text)}
.cmp-exml .itens{width:100%;border-collapse:collapse;font-size:12.5px}
.cmp-exml .itens th{padding:7px 10px;background:var(--bg-2);border-block:1px solid var(--border);text-align:left;font:600 10px/1.3 var(--font-sans);text-transform:uppercase;letter-spacing:.05em;color:var(--text-mute)}
.cmp-exml .itens td{padding:9px 10px;border-bottom:1px solid var(--border-2);vertical-align:top}
.cmp-exml .itens tr:last-child td{border-bottom:0}
.cmp-exml .itens .r{text-align:right}
.cmp-exml .itens .nq{white-space:nowrap}
.cmp-exml .itens small{display:block;margin-top:2px;font-size:11.5px;color:var(--text-mute)}
.cmp-exml .itens small.st{color:var(--color-warning-fg);white-space:nowrap}
.cmp-exml .itens .prod{width:290px}
.cmp-exml .vinc{display:grid;gap:6px;justify-items:stretch}
.cmp-exml .feito{display:flex;flex-wrap:wrap;align-items:center;gap:6px 8px}
.cmp-exml .fechar{display:flex;flex-wrap:wrap;gap:12px;align-items:end}
.cmp-exml .fechar > .local{width:220px}
.cmp-exml .fechar > .motivo{flex:1;min-width:280px}
.cmp-exml .nota{color:var(--text-mute);font-size:12px;line-height:1.5;max-width:90ch;margin:0}
@media (max-width:1100px){.cmp-exml .itens .prod{width:230px}}
@media (max-width:900px){.cmp-exml .cards{grid-template-columns:1fr}}
`;

function ComprasEntradaXmlPage() {
  const { PageHeader, StatusBadge, Button, Alert, DataTable, Widget } = DS();
  const CmpSelect = window.CmpSelect;
  const [sel, setSel] = useState(1);
  const [vinc, setVinc] = useState({}); // "nota-item" → produto escolhido, ou null quando a pessoa clicou em trocar
  const [local, setLocal] = useState(LOCAIS[0]);
  const [arquivo, setArquivo] = useState("");
  const [envio, setEnvio] = useState(null); // { tone, texto } do arquivo
  const [gerada, setGerada] = useState("");
  const campo = useRef(null);

  const nota = NOTAS.find((x) => x.id === sel);
  const chave = (k) => sel + "-" + k;
  const produto = (i, k) => (chave(k) in vinc ? vinc[chave(k)] : i.prod);
  const faltam = nota.itens.filter((i, k) => !produto(i, k)).length;
  const trava = !nota.cad ? "Cadastre o fornecedor antes de gerar a compra." : faltam > 0 ? "Vincule os itens para gerar a compra." : "";

  const abrirNota = (id) => { setSel(id); setGerada(""); };
  const vincular = (k, p) => { setVinc((v) => ({ ...v, [chave(k)]: p || null })); setGerada(""); };
  const escolherArquivo = (e) => {
    const f = e.target.files && e.target.files[0];
    e.target.value = ""; // permite escolher o mesmo arquivo de novo
    if (!f) return;
    const xml = /\.xml$/i.test(f.name);
    setArquivo(xml ? f.name : "");
    setEnvio(xml ? null : { tone: "danger", texto: f.name + " não é um XML. Escolha o arquivo .xml da nota." });
  };
  const enviar = () => {
    setEnvio({ tone: "success", texto: arquivo + " enviado: a nota aparece na lista abaixo. No protótipo a lista não muda." });
    setArquivo("");
  };
  const gerar = () => setGerada("Compra criada a partir da NF-e " + nota.nota + ", com entrada em " + local + ". No protótipo a lista de Compras não muda.");

  const linhasNotas = NOTAS.map((x) => ({
    id: x.id, state: x.id === sel ? "selected" : undefined,
    cells: { forn: <b>{x.forn}</b>, nota: x.nota, data: x.data, origem: x.origem, total: brl(x.total) },
  }));

  return (
    <div className="cmp-exml">
      <style>{ESTILO}</style>
      <PageHeader context="Compras › Entrada por XML" title="Entrada por XML"
        subtitle="Confira a nota do fornecedor antes de ela virar compra."
        actions={<>
          {arquivo && <span className="arquivo" title={arquivo}>{arquivo}</span>}
          <input ref={campo} type="file" accept=".xml" hidden onChange={escolherArquivo} aria-label="Arquivo XML da nota" />
          <Button onClick={() => campo.current && campo.current.click()}>{arquivo ? "Trocar XML" : "Escolher XML"}</Button>
          <Button variant="primary" disabled={!arquivo} onClick={enviar}>Enviar XML</Button>
        </>} />

      {envio && <Alert tone={envio.tone} onClose={() => setEnvio(null)}>{envio.texto}</Alert>}

      <Widget title="Notas esperando virar compra" flush
        note="Notas da SEFAZ chegam sozinhas; as outras você envia em arquivo. Clique numa nota para conferir."
        actions={<StatusBadge tone="warning" label="Desligada por padrão · NFEBRASIL_ENTRADA_XML" />}>
        <DataTable columns={COLUNAS_NOTAS} rows={linhasNotas} onRowClick={(r) => abrirNota(r.id)}
          caption="Notas esperando virar compra" emptyLabel="Nenhuma nota esperando." />
      </Widget>

      <div className="cards">
        <Widget title="Como a entrada é lida">
          <div className="linha"><span>Fornecedor</span><span>{nota.forn}</span></div>
          <div className="linha"><span>Total da nota</span><span className="mono">{brl(nota.total)}</span></div>
          <div className="linha"><span>Produto</span><span>código do fornecedor → seu produto, lembrado</span></div>
          <div className="linha"><span>Crédito de ICMS</span><span>Simples não credita — vai pro custo</span></div>
        </Widget>
        <Widget title="O que trava a entrada">
          <div className="linha"><span>Item sem produto vinculado</span>
            <span><StatusBadge tone={faltam ? "warning" : "success"} label={faltam ? String(faltam) : "nenhum"} /></span></div>
          <div className="linha"><span>Fornecedor</span>
            <span><StatusBadge tone={nota.cad ? "success" : "danger"} label={nota.cad ? "cadastrado" : "CNPJ não cadastrado"} /></span></div>
          <div className="linha"><span>CST 060 (ST retida)</span><span>marcado no item; o produto não muda sozinho</span></div>
        </Widget>
      </div>

      <section className="painel" aria-label={"Itens da nota " + nota.nota}>
        <h3>Itens da nota {nota.nota}</h3>
        <table className="itens">
          <thead><tr>
            <th scope="col">Item do XML</th><th scope="col">NCM</th><th scope="col">CFOP fornecedor → entrada</th><th scope="col">CST</th>
            <th scope="col" className="r">ICMS destacado</th><th scope="col" className="r">Valor</th><th scope="col" className="prod">Seu produto</th>
          </tr></thead>
          <tbody>{nota.itens.map((i, k) => {
            const p = produto(i, k);
            return (
              <tr key={chave(k)}>
                <td><b>{i.d}</b><small>{i.cod} · {i.q}</small></td>
                <td className="mono">{i.ncm}</td>
                <td className="mono nq">{i.cfop} → <b>{CFOP[i.cfop] || "?"}</b></td>
                <td className="mono">{i.cst}{i.cst === "060" && <small className="st">ST retida</small>}</td>
                <td className="r mono nq">{i.icms === null ? "—" : brl(i.icms)}</td>
                <td className="r mono nq">{brl(i.v)}</td>
                <td className="prod">
                  {p
                    ? <div className="feito" role="group" aria-label={"Produto de " + i.d}>
                        <StatusBadge tone="success" label={p} />
                        <Button size="sm" onClick={() => vincular(k, null)}>Trocar</Button>
                      </div>
                    : <div className="vinc" role="group" aria-label={"Vincular " + i.d}>
                        {i.sug && <Button size="sm" onClick={() => vincular(k, i.sug)} style={{ height: "auto", minHeight: 26, padding: "5px 10px", lineHeight: 1.3 }}>Usar {i.sug} (mesmo EAN)</Button>}
                        <Button size="sm" onClick={() => vincular(k, NOVO)}>Criar produto novo</Button>
                        {CmpSelect && <CmpSelect id={"exml-" + chave(k)} label="Ou vincular a um existente" value="" onChange={(v) => vincular(k, v)}
                          options={[{ value: "", label: "Vincular produto…" }, ...PRODUTOS.map((x) => ({ value: x, label: x }))]} />}
                      </div>}
                </td>
              </tr>
            );
          })}</tbody>
        </table>
      </section>

      <div className="fechar">
        <div className="local">{CmpSelect && <CmpSelect id="exml-local" label="Local de estoque" value={local} onChange={(v) => { setLocal(v); setGerada(""); }}
          options={LOCAIS.map((x) => ({ value: x, label: x }))} />}</div>
        <Button variant="primary" size="lg" disabled={!!trava} onClick={gerar}>Gerar compra</Button>
        {(trava || gerada) && <div className="motivo"><Alert tone={trava ? "warn" : "success"}>{trava || gerada}</Alert></div>}
      </div>

      <p className="nota">Compra = produtos − desconto + frete + IPI/ST/seguro/outras = total da nota; se não fechar, a importação é recusada. Produto novo nasce fora de venda, com preço 0. Dados de exemplo.</p>
    </div>
  );
}

window.ComprasEntradaXmlPage = ComprasEntradaXmlPage;
})();
