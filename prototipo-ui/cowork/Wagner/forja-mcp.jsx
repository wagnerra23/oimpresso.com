// forja-mcp.jsx — Manutenção · MCP: pedidos de tela, o que o Claude pode fazer, acessos e registro.
const { useState: useStateM } = React;
const FJ_HO_STATE = {
  pending: { lbl: "Na fila",       cls: "pend" },
  applied: { lbl: "Em teste",      cls: "appl" },
  merged:  { lbl: "Publicado",     cls: "merg" },
  blocked: { lbl: "Com problema",  cls: "blok" },
  stale:   { lbl: "Parado",        cls: "stal" },
};
function HandoffPanel() {
  const [filtro, setFiltro] = useStateM("all");
  const [feito, setFeito] = useStateM({});
  const all = window.FORJA.HANDOFFS;
  const hb = window.FORJA.HANDOFF_HEARTBEAT;
  const list = filtro === "all" ? all : all.filter(h => h.estado === filtro);
  const tabs = [["all", "Todos", all.length]].concat(Object.keys(FJ_HO_STATE).map(s => [s, FJ_HO_STATE[s].lbl, all.filter(h => h.estado === s).length])).filter(t => t[2]);
  return (
    <section className="fj-mcp-card fj-ho">
      <div className="fj-ho-head">
        <h3>Pedidos de tela</h3>
        <div className="fj-ho-tabs">
          {tabs.map(([id, lbl, n]) => (
            <button key={id} className={"fj-ho-tab" + (filtro === id ? " on" : "")} aria-pressed={filtro === id} onClick={() => setFiltro(id)}>
              {lbl}<span className="fj-ho-tab-n">{n}</span>
            </button>
          ))}
        </div>
      </div>
      <p className="fj-ho-sub">O desenho aprovado vira pedido, o Claude faz a tela e os testes dizem se ficou certo.</p>
      <ul className="fj-ho-list">
        {list.map(h => {
          const st = FJ_HO_STATE[h.estado];
          return (
            <li key={h.slug} className={"fj-ho-item fj-ho-" + st.cls}>
              <span className={"fj-ho-dot fj-ho-dot-" + st.cls}></span>
              <div className="fj-ho-main">
                <div className="fj-ho-l1"><span className="fj-ho-slug">{h.tela}</span></div>
                <div className="fj-ho-nota">{feito[h.slug] || h.nota}</div>
                {!feito[h.slug] && (h.estado === "stale" || h.estado === "blocked") && (
                  <div className="fj-ho-levers">
                    <button className="fj-ho-lever" onClick={() => setFeito(f => ({ ...f, [h.slug]: "Pedido enviado de novo agora" }))}>Pedir de novo</button>
                  </div>
                )}
              </div>
              <div className="fj-ho-meta">
                <span className={"fj-ho-state fj-ho-state-" + st.cls}>{st.lbl}</span>
                <span className="fj-ho-when">{h.quando}</span>
              </div>
            </li>
          );
        })}
        {list.length === 0 && <li className="fj-ho-empty">Nenhum pedido aqui.</li>}
      </ul>
      <div className={"fj-ho-hb" + (hb.saudavel ? "" : " alerta")}>
        <span className="fj-ho-hb-dot"></span>{hb.saudavel ? "Funcionando" : "Sem sinal"}, último pedido recebido {hb.lastIngest}
      </div>
    </section>
  );
}

function ForjaMCPView({ podeMudar, avisa }) {
  const [cortados, setCortados] = useStateM([]);
  const cortar = (tk) => { setCortados(c => [...c, tk.id]); avisa("Acesso cortado: " + tk.nome + ".", () => setCortados(c => c.filter(x => x !== tk.id))); };
  const permLbl = { ok: "Pode", propoe: "Pede antes", deny: "Não pode" };
  return (
    <div className="fj-mcp">
      <div className="fj-mcp-intro">MCP é a ligação entre o Claude e o sistema. Ele vê e propõe. Publicar e mudar regra é só com você.</div>
      <HandoffPanel/>
      <div className="fj-mcp-grid">
        <section className="fj-mcp-card">
          <h3>O que o Claude pode fazer</h3>
          <table className="fj-mcp-tbl">
            <thead><tr><th>Ação</th><th>Permissão</th></tr></thead>
            <tbody>
              {window.FORJA.MCP_TOOLS.map(t => (
                <tr key={t.tool}>
                  <td>{t.nome}</td>
                  <td><span className={"fj-perm fj-perm-" + t.perm}>{permLbl[t.perm]}</span><span className="fj-perm-nota">{t.nota}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
        <section className="fj-mcp-card">
          <h3>Acessos ligados</h3>
          <ul className="fj-token-list">
            {window.FORJA.MCP_TOKENS.map(tk => (
              <li key={tk.id}>
                <span>{tk.nome}</span>
                <span className="fj-token-scope">{tk.escopo}</span>
                <span className="fj-token-meta">{cortados.includes(tk.id) ? "Cortado agora" : tk.exp + " · " + tk.uso}</span>
                {podeMudar && !cortados.includes(tk.id) && <button className="fj-token-revoke" onClick={() => cortar(tk)}>Cortar acesso</button>}
              </li>
            ))}
          </ul>
        </section>
      </div>
      <section className="fj-mcp-card">
        <h3>O que o Claude fez hoje</h3>
        <ul className="fj-audit">
          {window.FORJA.MCP_AUDIT.map((a, i) => (
            <li key={i} className={a.deny ? "deny" : ""}>
              <span className="fj-audit-ts">{a.ts}</span>
              <span>{a.quem} {a.fez}</span>
              <span className={"fj-audit-res" + (a.deny ? " deny" : "")}>{a.res}</span>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}
window.ForjaMCPView = ForjaMCPView;
window.HandoffPanel = HandoffPanel;
