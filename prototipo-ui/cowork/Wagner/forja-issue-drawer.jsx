// forja-issue-drawer.jsx — gaveta da tarefa (PT-02): situação, quem faz, passos, anexos e comentários.
// Chamado: a situação é do chamado (Chamados e Jana decidem); aqui só se troca quem faz.
const { useState: useStateD, useEffect: useEffectD } = React;
const isoDia = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
function FjIssueDrawer({ issue, relations, podeMudar, following, onFollow, onClose, onPatch, onPrazo, onQuem, onComment, onLink }) {
  const chamado = issue.tipo === "chamado" ? +issue.id.replace(/\D/g, "") : null;
  // o relato é lido do chamado na hora, nunca copiado para a tarefa
  const relato = chamado && window.CHAMADOS.lista.find(c => c.id === chamado);
  const situacao = window.FORJA.STATUS.find(s => s.id === (issue.exec || "backlog"));
  const [editing, setEditing] = useStateD(false);
  const [draft, setDraft] = useStateD(issue.desc || "");
  const [comment, setComment] = useStateD("");
  const [lightbox, setLightbox] = useStateD(null);
  useEffectD(() => { setEditing(false); setDraft(issue.desc || ""); setComment(""); setLightbox(null); }, [issue.id]);
  // o que foi escrito só sai da tela depois de salvo
  useEffectD(() => { setEditing(false); setDraft(issue.desc || ""); }, [issue.desc]);
  const nComentarios = issue.atividade.filter(a => a.comment).length;
  useEffectD(() => { setComment(""); }, [nComentarios]);
  useEffectD(() => { const esc = (e) => { if (e.key === "Escape" && lightbox) { e.stopImmediatePropagation(); setLightbox(null); } }; window.addEventListener("keydown", esc, true); return () => window.removeEventListener("keydown", esc, true); }, [lightbox]);
  const muda = (partial, t, msg) => onPatch(issue.id, partial, { ator: "W", t, quando: "agora" }, msg);
  const comentar = () => { if (!comment.trim()) return; onComment(issue.id, comment.trim()); };
  const anexa = (name, file) => { const r = new FileReader(); r.onload = () => muda({ anexos: [...(issue.anexos || []), { name, url: r.result }] }, "anexou uma imagem", "Imagem anexada."); r.readAsDataURL(file); };
  const onFile = (e) => { const f = e.target.files && e.target.files[0]; if (f) anexa(f.name, f); e.target.value = ""; };
  const onPaste = (e) => { if (podeMudar) for (const it of (e.clipboardData && e.clipboardData.items) || []) if (it.type.indexOf("image") === 0) anexa("imagem colada", it.getAsFile()); };
  const quem = issue.assignee ? (window.FORJA.ACTORS[issue.assignee].kind === "agent" ? "claude-code" : "wagner") : issue.ownerNome || "";
  const pessoa = (role) => role && window.FORJA.ACTORS[role] ? (window.FORJA.ACTORS[role].kind === "agent" ? "Claude" : "Wagner") : role;
  const comments = issue.atividade.filter(a => a.comment);
  const historico = issue.atividade.filter(a => !a.comment);
  const travas = issue.bloqueado_por || [];
  const feitos = issue.subtarefas.filter(s => s.done).length;
  const Tarefa = ({ id }) => { const t = relations.titulo(id); return <button className="fj-kid" onClick={() => onLink(id)}><span className="fj-kid-t">{t || id}</span></button>; };
  return (
    <div className="fj-drawer-back" onClick={onClose}>
      <aside className="fj-drawer" role="dialog" aria-label={issue.titulo} onClick={(e) => e.stopPropagation()} onPaste={onPaste}>
        <header className="fj-dr-head">
          <div className="fj-dr-head-l">
            <span className="fj-dr-id">{issue.id}</span>
            <div className="fj-dr-chips">{(chamado || issue.tipo === "bug") && <FjTypeChip tipo={issue.tipo}/>}<FjStatusPill s={issue.exec}/></div>
          </div>
          <div className="fj-dr-head-r">
            <button className={"fj-follow" + (following ? " on" : "")} aria-pressed={following} onClick={() => onFollow(issue.id)}>{following ? "Acompanhando" : "Acompanhar"}</button>
            <button className="icon-btn" onClick={onClose} aria-label="Fechar"><I.x size={14}/></button>
          </div>
        </header>
        <div className="fj-dr-body">
          <h2 className="fj-dr-title">{issue.titulo}</h2>
          {relato && podeMudar ? (
            <div className="vdc-resp">
              <h3>O que a pessoa contou</h3>
              <p>{relato.texto}</p>
              <small>{[relato.autor || "Sem nome", relato.empresa, relato.tela && "Tela: " + relato.tela].filter(Boolean).join(" · ")}</small>
              <window.FotosDoChamado x={relato} />
              {relato.conversa && relato.conversa.map((c, i) => <p key={i}><b>{c.eq ? "Equipe" : relato.autor}:</b> {c.t}</p>)}
            </div>
          ) : !editing ? (
            <div className="fj-dr-desc-row">
              <p className="fj-dr-desc">{issue.desc || "Sem detalhes."}</p>
              {!chamado && podeMudar && <button className="fj-mini-edit" onClick={() => setEditing(true)} title="Editar" aria-label="Editar a descrição"><I.pencil size={11}/></button>}
            </div>
          ) : (
            <div className="fj-dr-edit">
              <textarea aria-label="Descrição" value={draft} onChange={e => setDraft(e.target.value)} rows={4}/>
              <div className="fj-dr-edit-act">
                <button className="os-btn ghost" onClick={() => { setEditing(false); setDraft(issue.desc || ""); }}>Cancelar</button>
                <button className="os-btn primary" onClick={() => { if (draft === (issue.desc || "")) setEditing(false); else muda({ desc: draft }, "mudou a descrição", "Descrição salva."); }}>Salvar</button>
              </div>
            </div>
          )}
          {chamado && (
            <div className="fj-dr-acoes">
              {issue.exec === "review" && <button className="os-btn primary" onClick={() => window.abrirCanalDaJana && window.abrirCanalDaJana("cham")}>Decidir na Jana</button>}
              <button className={"os-btn " + (issue.exec === "review" ? "ghost" : "primary")} onClick={() => { window.__chamadoAbrir = chamado; window.__go && window.__go("voz"); }}>Abrir o chamado</button>
              {relato && relato.rota && <button className="os-btn ghost" onClick={() => window.__go && window.__go(relato.rota)}>Abrir a tela</button>}
            </div>
          )}
          <div className="fj-dr-sec fj-campos">
            {!chamado && <label className="fj-campo"><span>Situação</span><select value={situacao.id} disabled={!podeMudar} onChange={e => { const n = window.FORJA.STATUS.find(s => s.id === e.target.value); muda({ exec: n.id }, "mudou para " + n.label, "Situação: " + n.label + "."); }}>{window.FORJA.STATUS.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}</select></label>}
            <label className="fj-campo"><span>Quem faz</span><select value={quem} disabled={!podeMudar || issue.exec === "done" || (chamado && issue.exec === "review")} onChange={e => onQuem(issue, e.target.value)}>{window.FJ_PESSOAS.concat(quem && !window.FJ_PESSOAS.some(p => p[0] === quem) ? [[quem, fjQuem(issue)]] : []).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
            <label className="fj-campo"><span>Prioridade</span><select value={issue.prio} disabled={!podeMudar} onChange={e => muda({ prio: e.target.value }, "mudou a prioridade para " + FJ_PRIO[e.target.value].label, "Prioridade: " + FJ_PRIO[e.target.value].label + ".")}>{Object.entries(FJ_PRIO).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}</select></label>
            {fjPlanejavel(issue) && <label className="fj-campo"><span>Prazo</span><input type="date" value={isoDia(fjPrazo(issue))} disabled={!podeMudar} onChange={e => { if (!e.target.value) return; const d = Math.round((new Date(e.target.value + "T00:00:00") - fjPrazo(issue)) / 86400000); if (d) onPrazo(issue, d); }}/></label>}
            <div className="fj-campo"><span>Módulo</span><b>{issue.modulo}</b></div>
          </div>
          {issue.subtarefas.length > 0 && (
            <div className="fj-dr-sec">
              <h3>Passos · {feitos} de {issue.subtarefas.length}</h3>
              <ul className="fj-subtasks">
                {issue.subtarefas.map((s, i) => (
                  <li key={i} className={s.done ? "done" : ""}><button className="fj-check-box" role="checkbox" disabled={!podeMudar} aria-checked={s.done} aria-label={s.t} onClick={() => onPatch(issue.id, { subtarefas: issue.subtarefas.map((x, j) => j === i ? { ...x, done: !x.done } : x) }, null, s.done ? "Passo desmarcado." : "Passo feito.")}>{s.done && <I.check size={10}/>}</button>{s.t}</li>
                ))}
              </ul>
            </div>
          )}
          {[["Dentro desta tarefa", relations.children.map(c => c.id)], ["Faz parte de", relations.parent ? [relations.parent] : []], ["Espera por", travas], ["Outras tarefas esperam por esta", relations.bloqueia]].filter(([, ids]) => ids.length).map(([titulo, ids]) => (
            <div key={titulo} className="fj-dr-sec"><h3>{titulo}</h3><div className="fj-rel-kids">{ids.map(id => <Tarefa key={id} id={id}/>)}</div></div>
          ))}
          <div className="fj-dr-sec">
            <h3>Anexos</h3>
            <div className="fj-anexos">
              {(issue.anexos || []).map((a, i) => (<button key={i} className="fj-anexo" onClick={() => setLightbox(a.url)} title={a.name}><img src={a.url} alt={a.name}/></button>))}
              {!podeMudar && !(issue.anexos || []).length && <p className="fj-dr-desc">Nenhum anexo.</p>}
              {podeMudar && <label className="fj-anexo-add"><input type="file" accept="image/*" style={{ display: "none" }} onChange={onFile}/><I.plus size={13}/>Anexar</label>}
            </div>
          </div>
          <div className="fj-dr-sec">
            <h3>Comentários da equipe</h3>
            {comments.length > 0 && <ul className="fj-comments">{comments.map((c, i) => <li key={c.cid || i}><div className="fj-cm-body"><b>{pessoa(c.ator)}</b> <span className="fj-act-when">{c.quando}</span><p className="fj-cm-t">{c.t}</p></div></li>)}</ul>}
            {!podeMudar && !comments.length && <p className="fj-dr-desc">Nenhum comentário.</p>}
            {podeMudar && <div className="fj-comment-box">
              <input aria-label="Comentar" value={comment} onChange={e => setComment(e.target.value)} onKeyDown={e => e.key === "Enter" && comentar()} placeholder="Só a equipe vê"/>
              <button className="os-btn ghost" aria-label="Enviar comentário" onClick={comentar} disabled={!comment.trim()}><I.send size={11}/></button>
            </div>}
          </div>
          {historico.length > 0 && (
            <div className="fj-dr-sec">
              <h3>Histórico</h3>
              <ul className="fj-activity">{historico.map((a, i) => <li key={i}><span className="fj-act-t">{pessoa(a.ator)} {a.t}</span><span className="fj-act-when">{a.quando}</span></li>)}</ul>
            </div>
          )}
        </div>
        {lightbox && <div className="fj-lightbox" onClick={(e) => { e.stopPropagation(); setLightbox(null); }}><img src={lightbox} alt="Anexo"/></div>}
      </aside>
    </div>
  );
}
window.FjIssueDrawer = FjIssueDrawer;
