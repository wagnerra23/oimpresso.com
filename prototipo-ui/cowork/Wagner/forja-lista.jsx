// forja-lista.jsx — Trabalho · Lista: grupos colapsáveis, rank híbrido (pin fura), seleção em
// massa, encerramento de onda e barra de totais. Tela da Onda 4 da paridade (Forja/Trabalho/Index).
// Extraído de forja-page.jsx (Onda 2 · 1 arquivo por tela); o estado segue sendo do shell (ctx).
function FjListaView({ ctx }) {
  const { podeMudar, mais, groups, collapsed, toggleGroup, groupLabel, groupBy, flat, sel, setSel, setOpenId, fav, toggleFav, selected, toggleSel, pin, togglePin, blocksCount, kidsOf, expanded, toggleExpand, filtered, bulkPrio, bulkFav, setSelected, moveExec, totals } = ctx;
  return (
        <React.Fragment>
          <div className="fj-list">
            {groups.map(([g, items, total, faltam]) => {
              const isC = !!collapsed[g];
              return (
                <div key={g} className={"fj-group" + (isC ? " collapsed" : "")}>
                  <div className="fj-group-head">
                    <button className="fj-group-toggle" aria-expanded={!isC} onClick={() => toggleGroup(g)}>
                      <span className="fj-group-chev" style={{ transform: isC ? "rotate(-90deg)" : "none" }}><I.chev size={12}/></span>
                      <span className="fj-group-title">{groupLabel(g)}</span>
                      <span className="fj-group-count">{total}</span>
                    </button>
                    {groupBy === "onda" && g !== "Sem onda" && (() => {
                      const o = window.FORJA.ONDAS.find(x => x.id === g);
                      return (
                        <span className="fj-onda-meta">
                          {o && <span className={"fj-onda-estado " + o.estado}>{o.estado}</span>}
                          {o && <span className="fj-onda-janela">{o.janela}</span>}
                        </span>
                      );
                    })()}
                  </div>
                  {!isC && items.map(({ i: issue, sub }) => {
                    const idx = flat.indexOf(issue);
                    const kids = kidsOf[issue.id];
                    return <FjIssueRow semSituacao={groupBy === "status"} key={(sub ? "s-" : "") + issue.id} issue={issue} active={idx === sel} fav={fav.has(issue.id)} onFav={toggleFav}
                      selected={selected.has(issue.id)} onSelect={toggleSel} pinned={pin.has(issue.id)} onPin={togglePin}
                      rankWhy={pin.has(issue.id) ? "fixado no topo por você" : fjWhyRank(issue, blocksCount[issue.id])}
                      kids={sub ? null : kids} expanded={expanded.has(issue.id)} onExpand={toggleExpand} sub={sub}
                      onClick={() => { setSel(idx); setOpenId(issue.id); }}/>;
                  })}
                  {!isC && faltam > 0 && <button className="os-btn ghost fj-mais" onClick={() => mais(g)}>Mostrar mais {Math.min(20, faltam)}</button>}
                </div>
              );
            })}
          </div>
          {podeMudar && selected.size > 0 && (
            <div className="fj-bulkbar">
              <span className="fj-bulk-n"><b>{selected.size}</b> {selected.size === 1 ? "selecionada" : "selecionadas"}</span>
              <span className="fj-bulk-lbl">Prioridade</span>
              {["P0", "P1", "P2", "P3"].map(p => <button key={p} className="fj-bulk-fase" onClick={() => bulkPrio(p)}>{{ P0: "Urgente", P1: "Alta", P2: "Normal", P3: "Baixa" }[p]}</button>)}
              <span className="fj-bulk-lbl">Situação</span>
              {["doing", "review", "done"].map(s => <button key={s} className="fj-bulk-fase" onClick={() => { moveExec([...selected], s); setSelected(new Set()); }}>{window.FORJA.STATUS.find(x => x.id === s).label}</button>)}
              <button className="fj-bulk-act" onClick={bulkFav}>Favoritar</button>
              <button className="fj-bulk-act" onClick={() => setSelected(new Set())}>Limpar seleção</button>
            </div>
          )}
          <div className="fj-totalbar">
            <span><b>{totals.n}</b> tarefas</span>
            <span><b>{totals.p0}</b> {totals.p0 === 1 ? "urgente" : "urgentes"}</span>
            <span><b>{totals.blocked}</b> {totals.blocked === 1 ? "parada" : "paradas"}</span>
            {pin.size > 0 && <span><b>{pin.size}</b> no topo</span>}
            <span className="fj-total-hint"><kbd>j</kbd><kbd>k</kbd> navega · <kbd>↵</kbd> abre · <kbd>?</kbd> atalhos</span>
          </div>
        </React.Fragment>
  );
}

window.FjListaView = FjListaView;
