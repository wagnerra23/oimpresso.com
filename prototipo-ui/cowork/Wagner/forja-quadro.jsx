// forja-quadro.jsx — Equipe · Quadro por situação.
// Tela da Onda 5 da paridade (_components/TrabalhoQuadro). Extraído de forja-page.jsx.
const { useState: useStateQ, useMemo: useMemoQ, useEffect: useEffectQ, useRef: useRefQ } = React;
function FjKanbanCard({ issue, onClick, fav, onFav, onDrag, podeMudar }) {
  const prio = FJ_PRIO[issue.prio];
  return (
    <div className="fj-kc" draggable={podeMudar} role="button" tabIndex={0} onKeyDown={(e) => { if (e.key === "Enter" && e.target === e.currentTarget) { e.stopPropagation(); onClick(); } }} onDragStart={(e) => onDrag(e, issue.id)} onClick={onClick}>
      <div className="fj-kc-top">
        <span className="fj-prio-dot" style={{ background: `oklch(0.6 0.18 ${prio.hue})` }}/>
        <span className="fj-id">{issue.id}</span>
        <span className="fj-kc-spacer"/>
        <FjStar on={fav} onClick={() => onFav(issue.id)}/>
      </div>
      <div className="fj-kc-title">{issue.titulo}</div>
      <div className="fj-kc-foot">
        <FjOwnerSeal issue={issue}/>
        <span className="fj-kc-spacer"/>
        {issue.tipo === "bug" && <FjTypeChip tipo={issue.tipo}/>}
        {(issue.bloqueado_por || []).length > 0 && <FjLockIco/>}
        <span className="fj-mod">{issue.modulo}</span>
      </div>
    </div>
  );
}
function FjKanbanView({ issues, onOpen, onMoveExec, fav, onFav, podeMudar }) {
  const [mostra, setMostra] = useStateQ({});
  const [dragId, setDragId] = useStateQ(null);
  const [over, setOver] = useStateQ(null);
  const onDrag = (e, id) => { e.dataTransfer.effectAllowed = "move"; setDragId(id); };
  const cols = ["todo", "doing", "review", "done"].map(id => window.FORJA.STATUS.find(s => s.id === id));
  return (
    <div className="fj-quadro-wrap">
      <p className="fj-quadro-ancora"><span className="fj-so-pc">{podeMudar ? "Arraste para mudar a situação. " : ""}O que está parado ou ficou para depois aparece na Lista.</span><span className="fj-so-cel">Deslize para ver as outras colunas.</span></p>
      <div className="fj-kanban">
        {cols.map(c => {
          const items = issues.filter(i => (i.exec || "backlog") === c.id), limite = mostra[c.id] || 20;
          return (
            <section key={c.id} className={"fj-kcol" + (over === c.id ? " over" : "")} style={{ "--ph": c.hue }}
                     onDragOver={(e) => { e.preventDefault(); setOver(c.id); }}
                     onDragLeave={() => setOver(o => o === c.id ? null : o)}
                     onDrop={(e) => { e.preventDefault(); const t = issues.find(x => x.id === dragId); if (t && t.exec !== c.id) onMoveExec([dragId], c.id); setDragId(null); setOver(null); }}>
              <header className="fj-kcol-head">
                <div className="fj-kcol-top"><span className="fj-kcol-dot"/><b>{c.label}</b><span className="fj-kcol-count">{items.length}</span></div>
              </header>
              <div className="fj-kcol-body">
                {items.slice(0, limite).map(i => <FjKanbanCard podeMudar={podeMudar} key={i.id} issue={i} fav={fav.has(i.id)} onFav={onFav} onDrag={onDrag} onClick={() => onOpen(i.id)}/>)}
                {items.length > limite && <button className="os-btn ghost" onClick={() => setMostra(m => ({ ...m, [c.id]: limite + 20 }))}>Mostrar mais {Math.min(20, items.length - limite)}</button>}
                {items.length === 0 && <div className="fj-kcol-empty">Nenhuma tarefa aqui</div>}
              </div>
            </section>
          );
        })}
      </div>
    </div>
  );
}
window.FjKanbanCard = FjKanbanCard;
window.FjKanbanView = FjKanbanView;
