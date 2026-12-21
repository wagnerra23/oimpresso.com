/* cobranca-recorrente-reajuste.jsx — Cobrança recorrente › Reajustes (rota rb-reajustes).
   Pedido [W] 2026-12-21: "a atualização dos contratos IPCA" foi feita à mão no Financeiro; "isso deveria
   ser feito pela recorrência e conferência?" → sim. Desenho: o índice mora no contrato (IPCA, IGP-M ou
   sem reajuste); no aniversário a Recorrência calcula a mensalidade nova e muda junto as faturas e os
   títulos ainda abertos; o dono vê antes→depois e aprova o mês de uma vez. A conferência só recebe o
   que foge da regra (contrato sem índice, título editado à mão).
   Âncora no SPEC: US-RB-001 (indice_reajuste no plano) e R-RB-006 (reajuste no aniversário, índice
   pelo Banco Central) — especificados e ainda não construídos. Mexe em valor: regra mestre (dupla
   prova + antes→depois + aprovação). Percentuais e valores são de exemplo. */
(function () {
  const { useState, useMemo } = React;
  const BRL = (n) => (n || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
  const PCT = (n) => n.toLocaleString("pt-BR", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + "%";
  const R2 = (n) => Math.round(n * 100) / 100;
  // Índices de exemplo (no sistema: Banco Central, IPCA série 433 e IGP-M série 189, acumulado de 12 meses)
  const INDICE = { IPCA: { pct: 4.46, janela: "dez/2025 a nov/2026" }, "IGP-M": { pct: 3.12, janela: "dez/2025 a nov/2026" } };
  const novo = (c) => (c.indice && INDICE[c.indice] ? R2(c.valor * (1 + INDICE[c.indice].pct / 100)) : c.valor);

  // situação: pronto · mao (já reajustado à mão no Financeiro) · sem_indice · editado (título mexido à mão)
  const BASE = [
    { id: "AS-1042", cli: "Padaria Pão Quente", plano: "Sinalização Mensal", indice: "IPCA", mes: "2026-12", aniv: "12/12", valor: 450, abertas: 1, sit: "mao", mao: { em: "10/12/2026", de: 450, para: 470, quem: "Maiara (financeiro)" } },
    { id: "AS-1094", cli: "Mercado União", plano: "Adesivos Frota Mensal", indice: "IPCA", mes: "2026-12", aniv: "09/12", valor: 680, abertas: 2, sit: "mao", mao: { em: "10/12/2026", de: 680, para: 711, quem: "Maiara (financeiro)" } },
    { id: "AS-1128", cli: "Ótica Visão Clara", plano: "Sinalização Mensal", indice: "IPCA", mes: "2026-12", aniv: "18/12", valor: 450, abertas: 1, sit: "mao", mao: { em: "11/12/2026", de: 450, para: 475, quem: "Maiara (financeiro)" } },
    { id: "AS-1133", cli: "Pet Shop Amigo Fiel", plano: "Adesivos Frota Mensal", indice: "IPCA", mes: "2026-12", aniv: "20/12", valor: 680, abertas: 1, sit: "pronto" },
    { id: "AS-1137", cli: "Construtora Alicerce", plano: "Manutenção Fachada Anual", indice: "IGP-M", mes: "2026-12", aniv: "15/12", valor: 3600, abertas: 1, sit: "pronto" },
    { id: "AS-1140", cli: "Papelaria Ponto Azul", plano: "Sinalização Mensal", indice: null, mes: "2026-12", aniv: "05/12", valor: 450, abertas: 1, sit: "sem_indice" },
    { id: "AS-1051", cli: "Auto Posto Trevo", plano: "Adesivos Frota Mensal", indice: "IPCA", mes: "2027-01", aniv: "03/01", valor: 680, abertas: 1, sit: "pronto" },
    { id: "AS-1070", cli: "Academia CorpoForte", plano: "Sinalização Mensal", indice: "IPCA", mes: "2027-01", aniv: "15/01", valor: 450, abertas: 2, sit: "pronto" },
    { id: "AS-1146", cli: "Hotel Serra Azul", plano: "Impressão Trimestral", indice: "IPCA", mes: "2027-01", aniv: "08/01", valor: 1200, abertas: 1, sit: "pronto" },
    { id: "AS-1150", cli: "Clínica Sorriso", plano: "Sinalização Mensal", indice: "IPCA", mes: "2027-01", aniv: "12/01", valor: 450, abertas: 1, sit: "editado" },
    { id: "AS-1152", cli: "Imobiliária Lar Novo", plano: "Sinalização Mensal", indice: "IGP-M", mes: "2027-01", aniv: "20/01", valor: 450, abertas: 1, sit: "pronto" },
    { id: "AS-1155", cli: "Buffet Festa Boa", plano: "Banner Promocional Semestral", indice: null, mes: "2027-01", aniv: "22/01", valor: 900, abertas: 1, sit: "sem_indice" },
    { id: "AS-1158", cli: "Colégio Novo Saber", plano: "Impressão Trimestral", indice: "IPCA", mes: "2027-01", aniv: "25/01", valor: 1200, abertas: 1, sit: "pronto" },
    { id: "AS-1161", cli: "Distribuidora Rota Sul", plano: "Adesivos Frota Mensal", indice: "IPCA", mes: "2027-01", aniv: "28/01", valor: 680, abertas: 1, sit: "pronto" },
  ];
  const MESES = [{ k: "2026-12", l: "Dezembro 2026", nota: "aniversários já passaram" }, { k: "2027-01", l: "Janeiro 2027", nota: "próximo mês" }];

  const S = {
    sec: { margin: "16px 24px 0" },
    card: { border: "1px solid var(--border)", background: "var(--surface)", borderRadius: 10, padding: "12px 14px" },
    th: { padding: "8px 10px", fontSize: 10, fontWeight: 700, textTransform: "uppercase", letterSpacing: "1px", color: "var(--text-mute)", textAlign: "left", borderBottom: "1px solid var(--border)", whiteSpace: "nowrap" },
    td: { padding: "6px 10px", height: 34, fontSize: 12.5, color: "var(--text)", borderBottom: "1px solid var(--border)", verticalAlign: "middle" },
    num: { fontVariantNumeric: "tabular-nums", textAlign: "right", whiteSpace: "nowrap" },
    mut: { fontSize: 11.5, color: "var(--text-mute)" },
    btn: { height: 30, padding: "0 12px", fontSize: 12.5, borderRadius: 6, border: "1px solid var(--border)", background: "var(--surface)", color: "var(--text)", cursor: "pointer", whiteSpace: "nowrap" },
    chip: (on) => ({ display: "inline-flex", gap: 6, alignItems: "center", padding: "5px 12px", fontSize: 12.5, borderRadius: 999, cursor: "pointer", border: "1px solid " + (on ? "var(--accent)" : "var(--border)"), background: on ? "var(--accent-soft)" : "var(--surface)", color: on ? "var(--text)" : "var(--text-mute)", fontWeight: on ? 600 : 400 }),
    tag: (tom) => ({ display: "inline-block", fontSize: 11, fontWeight: 600, padding: "2px 8px", borderRadius: 999, whiteSpace: "nowrap",
      background: { ok: "color-mix(in oklab,oklch(0.6 0.12 162) 16%,transparent)", aviso: "color-mix(in oklab,oklch(0.7 0.12 75) 20%,transparent)", info: "var(--accent-soft)", mudo: "color-mix(in oklab,var(--text) 7%,transparent)" }[tom],
      color: { ok: "oklch(0.55 0.12 162)", aviso: "oklch(0.6 0.12 75)", info: "var(--accent)", mudo: "var(--text-mute)" }[tom] }),
  };

  function RbReajustes() {
    const [lista, setLista] = useState(() => BASE.map((c) => ({ ...c })));
    const [mes, setMes] = useState("2026-12");
    const [papel, setPapel] = useState("dono");
    const [modo, setModo] = useState("aprovar");
    const [sel, setSel] = useState(() => new Set(BASE.filter((c) => c.sit === "pronto").map((c) => c.id)));
    const [conferi, setConferi] = useState(false);
    const [confirma, setConfirma] = useState(false);
    const [hist, setHist] = useState([{ quando: "10 e 11/12/2026", quem: "Maiara (financeiro)", texto: "3 mensalidades mudadas à mão nos títulos do Financeiro, fora da regra do contrato", desfaz: null }]);
    const [aviso, setAviso] = useState(null);
    const dono = papel === "dono";

    const doMes = lista.filter((c) => c.mes === mes);
    const aplicaveis = doMes.filter((c) => c.sit === "pronto");
    const escolhidos = aplicaveis.filter((c) => sel.has(c.id));
    const tot = useMemo(() => {
      const antes = escolhidos.reduce((a, c) => a + c.valor, 0), depois = escolhidos.reduce((a, c) => a + novo(c), 0);
      const fat = escolhidos.reduce((a, c) => a + c.abertas, 0);
      const fatAntes = escolhidos.reduce((a, c) => a + c.valor * c.abertas, 0), fatDepois = escolhidos.reduce((a, c) => a + novo(c) * c.abertas, 0);
      return { antes: R2(antes), depois: R2(depois), fat, fatAntes: R2(fatAntes), fatDepois: R2(fatDepois) };
    }, [escolhidos]);
    const contagem = (k) => lista.filter((c) => c.mes === k && c.sit !== "feito" && c.sit !== "registrado").length;

    const muda = (id, f) => setLista((l) => l.map((c) => (c.id === id ? { ...c, ...f } : c)));
    const toggle = (id) => setSel((s) => { const n = new Set(s); n.has(id) ? n.delete(id) : n.add(id); return n; });
    const flash = (t) => { setAviso(t); clearTimeout(flash.t); flash.t = setTimeout(() => setAviso(null), 4000); };

    const aplicar = () => {
      const ids = escolhidos.map((c) => c.id), antes = lista.map((c) => ({ ...c }));
      setLista((l) => l.map((c) => (ids.includes(c.id) ? { ...c, sit: "feito", valorAntigo: c.valor, valor: novo(c) } : c)));
      setHist((h) => [{ quando: "Hoje, " + new Date().toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" }), quem: "Você", texto: `${ids.length} contratos reajustados pelo índice do contrato · mensalidades ${BRL(tot.antes)} → ${BRL(tot.depois)} · ${tot.fat} faturas abertas atualizadas e enviadas ao Asaas`, desfaz: () => setLista(antes) }, ...h]);
      setConfirma(false); setConferi(false); flash(`Reajuste aplicado em ${ids.length} contratos. Pode desfazer até a primeira cobrança com o valor novo.`);
    };

    const Situacao = ({ c }) => {
      if (c.sit === "feito") return <span style={S.tag("ok")}>Reajustado hoje · era {BRL(c.valorAntigo)}</span>;
      if (c.sit === "registrado") return <span style={S.tag("mudo")}>Registrado como o reajuste deste ano</span>;
      if (c.sit === "mao") return (
        <span style={{ display: "grid", gap: 4, justifyItems: "start" }}>
          <span style={S.tag("aviso")} title={`${c.mao.quem}, ${c.mao.em}`}>Já mudado à mão em {c.mao.em.slice(0, 5)}: {BRL(c.mao.de)} → {BRL(c.mao.para)}</span>
          {dono && <span style={{ display: "flex", gap: 6 }}><button style={{ ...S.btn, height: 26 }} onClick={() => { muda(c.id, { sit: "registrado", valor: c.mao.para }); flash(`${c.cli}: o valor feito à mão fica como o reajuste deste ano. Nada muda na cobrança.`); }}>Manter o valor feito à mão</button>}
          <button style={{ ...S.btn, height: 26 }} onClick={() => { muda(c.id, { sit: "pronto", valor: c.mao.de }); setSel((s) => new Set(s).add(c.id)); flash(`${c.cli}: volta para o valor do contrato e entra no reajuste pelo ${c.indice}.`); }}>Refazer pelo {c.indice}</button></span>}
        </span>);
      if (c.sit === "sem_indice") return (
        <span style={{ display: "inline-flex", gap: 6, alignItems: "center" }}>
          <span style={S.tag("mudo")}>Contrato sem índice</span>
          <select aria-label={`Índice de ${c.cli}`} style={{ ...S.btn, height: 26, padding: "0 6px" }} value="" onChange={(e) => { const v = e.target.value; if (v === "nenhum") { muda(c.id, { sit: "registrado" }); flash(`${c.cli}: fica sem reajuste.`); } else { muda(c.id, { indice: v, sit: "pronto" }); setSel((s) => new Set(s).add(c.id)); } }}>
            <option value="" disabled>Escolher…</option><option value="IPCA">IPCA</option><option value="IGP-M">IGP-M</option><option value="nenhum">Sem reajuste</option>
          </select>
        </span>);
      if (c.sit === "editado") return <span style={S.tag("aviso")} title="A fatura aberta deste contrato foi editada à mão no Financeiro. Ela fica na conferência; o contrato reajusta normalmente.">Fatura editada à mão · vai para A conferir</span>;
      return <span style={S.tag("info")}>Pronto para reajustar</span>;
    };

    return (
      <div style={{ paddingBottom: 110 }}>
        <div style={{ ...S.sec, display: "flex", flexWrap: "wrap", gap: 8, alignItems: "center", fontSize: 11.5, color: "var(--text-mute)", border: "1px dashed var(--border)", borderRadius: 8, padding: "6px 10px" }}>
          <span>Protótipo, valores e índices de exemplo. Ver como:</span>
          {["dono", "financeiro"].map((p) => <button key={p} style={{ ...S.chip(papel === p), padding: "2px 10px" }} aria-pressed={papel === p} onClick={() => setPapel(p)}>{p === "dono" ? "Dono" : "Financeiro"}</button>)}
        </div>

        <section style={{ ...S.sec, ...S.card, display: "grid", gap: 10 }} aria-labelledby="rj-como">
          <div style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", gap: 10 }}>
            <div style={{ maxWidth: "72ch" }}>
              <h2 id="rj-como" style={{ margin: 0, fontSize: 14, fontWeight: 600 }}>O reajuste anual é feito aqui, não nos títulos</h2>
              <p style={{ margin: "4px 0 0", fontSize: 12.5, color: "var(--text-mute)" }}>Cada contrato tem o seu índice. No aniversário, a mensalidade sobe pelo acumulado de 12 meses, e as faturas ainda não pagas mudam junto, inclusive no Asaas. Mudar o valor direto no título do Financeiro deixa o contrato com o valor antigo e manda o título para a conferência.</p>
            </div>
            <div style={{ display: "grid", gap: 2, fontSize: 12.5, fontVariantNumeric: "tabular-nums" }}>
              {Object.entries(INDICE).map(([k, v]) => <span key={k}><b>{k}</b> {PCT(v.pct)} <span style={S.mut}>· {v.janela}</span></span>)}
              <span style={S.mut}>Fonte: Banco Central, atualizado todo dia 10</span>
            </div>
          </div>
          <fieldset style={{ border: 0, padding: 0, margin: 0, display: "flex", flexWrap: "wrap", gap: "6px 18px", fontSize: 12.5 }}>
            <legend style={{ ...S.mut, padding: 0, marginBottom: 4 }}>Quando o aniversário chegar</legend>
            <label style={{ display: "flex", gap: 6, alignItems: "center" }}><input type="radio" name="rj-modo" checked={modo === "aprovar"} onChange={() => setModo("aprovar")} disabled={!dono} /> Mostrar aqui e esperar a minha aprovação (recomendado)</label>
            <label style={{ display: "flex", gap: 6, alignItems: "center" }}><input type="radio" name="rj-modo" checked={modo === "sozinho"} onChange={() => setModo("sozinho")} disabled={!dono} /> Aplicar sozinho no aniversário e me avisar</label>
          </fieldset>
        </section>

        <div style={{ ...S.sec, display: "flex", flexWrap: "wrap", gap: 6 }} role="group" aria-label="Mês do aniversário">
          {MESES.map((m) => <button key={m.k} style={S.chip(mes === m.k)} aria-pressed={mes === m.k} onClick={() => setMes(m.k)}>{m.l} <span style={{ fontVariantNumeric: "tabular-nums" }}>{contagem(m.k)}</span> <span style={S.mut}>· {m.nota}</span></button>)}
        </div>

        <div style={{ ...S.sec, border: "1px solid var(--border)", borderRadius: 10, background: "var(--surface)", overflowX: "auto" }}>
          <table style={{ width: "100%", borderCollapse: "collapse", minWidth: 1080 }}>
            <thead><tr>
              <th style={{ ...S.th, width: 36 }}><input type="checkbox" aria-label="Marcar todos os prontos" checked={aplicaveis.length > 0 && escolhidos.length === aplicaveis.length} onChange={(e) => setSel((s) => { const n = new Set(s); aplicaveis.forEach((c) => (e.target.checked ? n.add(c.id) : n.delete(c.id))); return n; })} /></th>
              <th style={S.th}>Cliente</th><th style={S.th}>Índice</th><th style={S.th}>Aniversário</th>
              <th style={{ ...S.th, textAlign: "right" }}>Hoje</th><th style={{ ...S.th, textAlign: "right" }}>Novo</th><th style={{ ...S.th, textAlign: "right" }}>A mais por mês</th>
              <th style={{ ...S.th, textAlign: "right" }}>Faturas abertas</th><th style={S.th}>Situação</th>
            </tr></thead>
            <tbody>
              {doMes.map((c) => {
                const pode = c.sit === "pronto", n = novo(c);
                return (
                  <tr key={c.id} style={sel.has(c.id) && pode ? { background: "var(--accent-soft)" } : null}>
                    <td style={S.td}>{pode && <input type="checkbox" aria-label={`Reajustar ${c.cli}`} checked={sel.has(c.id)} onChange={() => toggle(c.id)} />}</td>
                    <td style={{ ...S.td, minWidth: 200 }}><div style={{ fontWeight: 500, whiteSpace: "nowrap" }}>{c.cli}</div><div style={{ ...S.mut, whiteSpace: "nowrap" }}>{c.id} · {c.plano}</div></td>
                    <td style={S.td}>{c.indice ? <span>{c.indice} <span style={S.mut}>{PCT(INDICE[c.indice].pct)}</span></span> : <span style={S.mut}>—</span>}</td>
                    <td style={{ ...S.td, fontVariantNumeric: "tabular-nums" }}>{c.aniv}</td>
                    <td style={{ ...S.td, ...S.num }}>{BRL(c.sit === "feito" ? c.valorAntigo : c.valor)}</td>
                    <td style={{ ...S.td, ...S.num, fontWeight: 600 }}>{c.sit === "feito" ? BRL(c.valor) : pode ? BRL(n) : <span style={S.mut}>—</span>}</td>
                    <td style={{ ...S.td, ...S.num }}>{pode ? "+ " + BRL(R2(n - c.valor)) : <span style={S.mut}>—</span>}</td>
                    <td style={{ ...S.td, ...S.num }}>{c.abertas}</td>
                    <td style={S.td}><Situacao c={c} /></td>
                  </tr>);
              })}
            </tbody>
          </table>
        </div>
        <p style={{ ...S.sec, ...S.mut, marginTop: 8 }}>O valor novo é arredondado para o centavo. Fatura já paga não muda; o valor novo vale a partir da próxima. Fatura editada à mão vai para A conferir, no Financeiro.</p>

        <section style={{ ...S.sec, marginTop: 18 }} aria-labelledby="rj-hist">
          <h2 id="rj-hist" style={{ fontSize: 13, fontWeight: 600, margin: "0 0 6px" }}>Reajustes feitos</h2>
          <ul style={{ listStyle: "none", margin: 0, padding: 0, border: "1px solid var(--border)", borderRadius: 8, background: "var(--surface)" }}>
            {hist.map((h, i) => (
              <li key={i} style={{ display: "flex", flexWrap: "wrap", justifyContent: "space-between", gap: "4px 12px", alignItems: "center", padding: "7px 12px", borderTop: i ? "1px solid var(--border)" : 0, fontSize: 12.5, textDecoration: h.desfeito ? "line-through" : null, color: h.desfeito ? "var(--text-mute)" : null }}>
                <span><span style={S.mut}>{h.quando}</span> · {h.quem}: {h.texto}</span>
                {h.desfaz && !h.desfeito && dono && <button style={{ ...S.btn, height: 26 }} onClick={() => { h.desfaz(); setHist((x) => x.map((y, j) => (j === i ? { ...y, desfeito: true } : y))); flash("Reajuste desfeito. Contratos e faturas voltaram ao valor anterior."); }}>Desfazer</button>}
              </li>))}
          </ul>
        </section>

        {escolhidos.length > 0 &&
        <div role="region" aria-label="Resumo do reajuste" style={{ position: "sticky", bottom: 0, margin: "16px 24px 0", padding: "10px 14px", border: "1px solid var(--accent)", borderRadius: 10, background: "var(--surface)", boxShadow: "0 -4px 16px rgba(0,0,0,.12)", display: "flex", flexWrap: "wrap", gap: "8px 18px", alignItems: "center", fontSize: 12.5 }}>
          <b>{escolhidos.length} contratos</b>
          <span style={{ fontVariantNumeric: "tabular-nums" }}>Mensalidades {BRL(tot.antes)} → <b>{BRL(tot.depois)}</b> <span style={S.mut}>(+ {BRL(R2(tot.depois - tot.antes))} por mês)</span></span>
          <span style={{ fontVariantNumeric: "tabular-nums" }}>{tot.fat} faturas abertas: {BRL(tot.fatAntes)} → {BRL(tot.fatDepois)}</span>
          <span style={{ marginLeft: "auto", display: "flex", gap: 8 }}>
            {dono ? <button className="cr-primary" onClick={() => setConfirma(true)}>Revisar e aplicar</button>
              : <button className="cr-primary" onClick={() => flash(`Enviado ao dono: ${escolhidos.length} contratos para aprovar.`)}>Mandar ao dono aprovar</button>}
          </span>
        </div>}

        {confirma &&
        <div role="presentation" onClick={(e) => e.target === e.currentTarget && setConfirma(false)} style={{ position: "fixed", inset: 0, background: "rgba(0,0,0,.45)", display: "grid", placeItems: "center", zIndex: 60, padding: 16 }}>
          <div role="alertdialog" aria-modal="true" aria-labelledby="rj-conf" style={{ width: "min(560px,100%)", background: "var(--surface)", color: "var(--text)", borderRadius: 10, border: "1px solid var(--border)", padding: 18, display: "grid", gap: 12 }}>
            <h2 id="rj-conf" style={{ margin: 0, fontSize: 15 }}>Aplicar o reajuste em {escolhidos.length} contratos?</h2>
            <table style={{ borderCollapse: "collapse", fontSize: 12.5, fontVariantNumeric: "tabular-nums" }}>
              <thead><tr><th style={S.th}></th><th style={{ ...S.th, textAlign: "right" }}>Antes</th><th style={{ ...S.th, textAlign: "right" }}>Depois</th></tr></thead>
              <tbody>
                <tr><td style={S.td}>Soma das mensalidades</td><td style={{ ...S.td, ...S.num }}>{BRL(tot.antes)}</td><td style={{ ...S.td, ...S.num, fontWeight: 600 }}>{BRL(tot.depois)}</td></tr>
                <tr><td style={S.td}>{tot.fat} faturas abertas (e os títulos delas)</td><td style={{ ...S.td, ...S.num }}>{BRL(tot.fatAntes)}</td><td style={{ ...S.td, ...S.num, fontWeight: 600 }}>{BRL(tot.fatDepois)}</td></tr>
                <tr><td style={S.td}>Faturas já pagas</td><td style={{ ...S.td, ...S.num }} colSpan={2}>não mudam</td></tr>
              </tbody>
            </table>
            <p style={{ margin: 0, fontSize: 12.5, color: "var(--text-mute)" }}>O valor novo vai para o Asaas nas cobranças ainda não pagas. A Jana passa a cobrar pelo valor novo. Dá para desfazer até a primeira cobrança com o valor novo.</p>
            <label style={{ display: "flex", gap: 8, alignItems: "center", fontSize: 12.5 }}><input type="checkbox" checked={conferi} onChange={(e) => setConferi(e.target.checked)} /> Conferi os valores de antes e depois</label>
            <div style={{ display: "flex", justifyContent: "flex-end", gap: 8 }}>
              <button style={S.btn} onClick={() => setConfirma(false)}>Voltar</button>
              <button className="cr-primary" disabled={!conferi} style={!conferi ? { opacity: 0.5, cursor: "not-allowed" } : null} onClick={aplicar}>Aplicar reajuste</button>
            </div>
          </div>
        </div>}

        {aviso && <div role="status" style={{ position: "fixed", right: 20, bottom: 20, zIndex: 70, maxWidth: 420, background: "var(--text)", color: "var(--bg)", padding: "10px 14px", borderRadius: 8, fontSize: 12.5, boxShadow: "0 6px 20px rgba(0,0,0,.25)" }}>{aviso}</div>}
      </div>);
  }

  RbReajustes.resumo = () => {
    const pend = BASE.filter((c) => c.mes === "2026-12" && c.sit !== "pronto").length;
    return `${BASE.length} CONTRATOS FAZEM ANIVERSÁRIO EM DEZ E JAN · IPCA 12 MESES ${PCT(INDICE.IPCA.pct)} · ${pend} PEDEM SUA DECISÃO`;
  };
  window.RbReajustes = RbReajustes;
})();
