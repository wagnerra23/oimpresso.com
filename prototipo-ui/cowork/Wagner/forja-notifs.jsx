// forja-notifs.jsx — Avisos da Equipe: tarefas da pessoa, comentários e o que ela acompanha.
function ForjaNotifs({ notifs, seen, onOpen, onSeen, onMarkAll, onJana, onClose }) {
  const secoes = [["mine", "Suas tarefas"], ["comments", "Comentários"], ["follow", "Você acompanha"]].filter(([k]) => notifs[k].length);
  return (
    <div className="fj-pal-back fj-notif-back" onClick={onClose}>
      <div className="fj-notif-pop" role="dialog" aria-label="Avisos" onClick={e => e.stopPropagation()}>
        <div className="fj-notif-head"><b>Avisos</b><button className="fj-notif-markall" onClick={onMarkAll}>Marcar tudo como lido</button><button className="icon-btn" aria-label="Fechar" onClick={onClose}><I.x size={13}/></button></div>
        <div className="fj-notif-body">
          {secoes.map(([sec, titulo]) => (
            <div key={sec} className="fj-notif-sec">
              <h4>{titulo}<span className="fj-notif-n">{notifs[sec].length}</span></h4>
              <ul>{notifs[sec].map(i => {
                const novo = !seen.has(sec + ":" + i.id);
                return (
                  <li key={i.id} className={novo ? "unread" : ""} onClick={() => { onSeen(sec + ":" + i.id); onOpen(i.id); }}>
                    <span className={"fj-notif-dot" + (novo ? " on" : "")}/>
                    <span className="fj-notif-t">{i.titulo}</span>
                    <span className="fj-mod sm">{i.modulo}</span>
                  </li>
                );
              })}</ul>
            </div>
          ))}
          {!secoes.length && <div className="fj-notif-empty">Nenhum aviso.</div>}
          <div className="fj-notif-sec"><button className="os-btn ghost" onClick={onJana}>O que espera a sua decisão está na Jana</button></div>
        </div>
      </div>
    </div>
  );
}
window.ForjaNotifs = ForjaNotifs;
