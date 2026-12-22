// forja-lista.jsx — Trabalho · Lista: grupos colapsáveis, rank híbrido (pin fura), seleção em
// massa, encerramento de onda e barra de totais. Tela da Onda 4 da paridade (Forja/Trabalho/Index).
// Extraído de forja-page.jsx (Onda 2 · 1 arquivo por tela); o estado segue sendo do shell (ctx).
function FjListaView({ ctx }) {
  const { ondaMsg, denso, groups, collapsed, toggleGroup, groupLabel, groupBy, encerrarOnda, setIaPanel, flat, sel, setSel, setOpenId, fav, toggleFav, selected, toggleSel, pin, togglePin, blocksCount, kidsOf, expanded, toggleExpand, filtered, bulkPhase, bulkAssign, bulkPrio, bulkOnda, bulkFav, setSelected, moveExec, totals } = ctx;
  return (
        <React.Fragment>
          {ondaMsg && <div className="fj-onda-msg">{ondaMsg}</div>}
          <div className={"fj-list" + (denso ? " compact" : "")}>
            {groups.map(([g, items]) => {
              const isC = !!collapsed[g];
              return (
                <div key={g} className={"fj-group" + (isC ? " collapsed" : "")}>
                  <div className="fj-group-head">
                    <button className="fj-group-toggle" onClick={() => toggleGroup(g)}>
                      <span className="fj-group-chev" style={{ transform: isC ? "rotate(-90deg)" : "none" }}><I.chev size={12}/></span>
                      <span className="fj-group-title">{groupLabel(g)}</span>
                      <span className="fj-group-count">{items.length}</span>
                    </button>
                    {groupBy === "onda" && g !== "Sem onda" && (() => {
                      const o = window.FORJA.ONDAS.find(x => x.id === g);
                      const carga = ["P", "M", "G", "GG"].map(t => { const n = items.filter(x => x.i.tam === t && !x.sub).length; return n ? n + t : null; }).filter(Boolean).join(" · ");
                      return (
                        <span className="fj-onda-meta">
                          {o && <span className={"fj-onda-estado " + o.estado}>{o.estado}</span>}
                          {o && <span className="fj-onda-janela">{o.janela}</span>}
                          {carga && <span className="fj-onda-carga" title="Carga da onda por tamanho (P/M/G/GG) — responde: cabe na janela?">carga {carga}</span>}
                          {o && o.estado === "ativa" && <button className="fj-onda-encerrar" onClick={() => encerrarOnda(g)} title="Encerra o ciclo: não-concluídos carregam pra próxima onda e o fechamento entra no changelog">Encerrar etapa</button>}
                          <button className="fj-group-ia" onClick={() => setIaPanel({ mode: "digest", onda: g })} title="Resumir onda"><span className="fj-ia-spark">✦</span>Resumir</button>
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
                </div>
              );
            })}
            {filtered.length === 0 && (
              <div className="fj-empty">
                <p>Nenhuma tarefa com esse filtro.</p>
                <button className="os-btn ghost" onClick={() => setIaPanel({ mode: "ask" })}><span className="fj-ia-spark">✦</span>Perguntar à memória sobre isso</button>
              </div>
            )}
          </div>
          {selected.size > 0 && (
            <div className="fj-bulkbar">
              <span className="fj-bulk-n"><b>{selected.size}</b> selecionados</span>
              <span className="fj-bulk-lbl">Prioridade</span>
              {["P0", "P1", "P2", "P3"].map(p => <button key={p} className="fj-bulk-fase" onClick={() => bulkPrio(p)}>{{ P0: "Urgente", P1: "Alta", P2: "Normal", P3: "Baixa" }[p]}</button>)}
              <span className="fj-bulk-lbl">Situação</span>
              {["doing", "review", "done"].map(s => <button key={s} className="fj-bulk-fase" onClick={() => { selected.forEach(id => moveExec(id, s)); setSelected(new Set()); }}>{window.FORJA.STATUS.find(x => x.id === s).label}</button>)}
              <button className="fj-bulk-act" onClick={bulkFav}>Favoritar</button>
              <button className="fj-bulk-act" onClick={() => setSelected(new Set())}>Limpar seleção</button>
            </div>
          )}
          <div className="fj-totalbar">
            <span><b>{totals.n}</b> tarefas</span>
            <span><b>{totals.p0}</b> urgentes</span>
            <span><b>{totals.blocked}</b> paradas</span>
            <span className="fj-total-rank" title="Sobe o que é mais urgente, está parado há mais tempo e destrava outras tarefas. O que você fixa fica no topo.">ordem: automática{pin.size > 0 && <b> + {pin.size} fixado{pin.size > 1 ? "s" : ""}</b>}</span>
            <span className="fj-total-hint"><kbd>j</kbd><kbd>k</kbd> navega · <kbd>↵</kbd> abre · <kbd>?</kbd> atalhos</span>
          </div>
        </React.Fragment>
  );
}

window.FjListaView = FjListaView;
