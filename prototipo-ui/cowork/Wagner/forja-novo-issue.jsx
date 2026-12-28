// forja-novo-issue.jsx — Nova tarefa interna: o que fazer, módulo, quem e prioridade.
const { useState: useStateNi } = React;
const FJ_PESSOAS = [["", "Equipe"], ["claude-code", "Claude"], ["felipe", "Felipe"], ["maiara", "Maiara"], ["luiz", "Luiz"], ["eliana", "Eliana"], ["wagner", "Wagner"]];
window.FJ_PESSOAS = FJ_PESSOAS;
const FJ_ERRO_CRIAR = "Não foi possível criar. O que você escreveu continua aqui.";
function ForjaNewIssue({ modulos, falha, onCreate, onClose }) {
  const [erro, setErro] = useStateNi(null);
  const [f, setF] = useStateNi({ titulo: "", desc: "", modulo: "Sistema", quem: "", prio: "P2" });
  const set = (k) => (e) => setF(x => ({ ...x, [k]: e.target.value }));
  const create = (e) => {
    e.preventDefault();
    if (!f.titulo.trim()) { setErro("Escreva o que precisa ser feito."); return; }
    if (falha && erro !== FJ_ERRO_CRIAR) { setErro(FJ_ERRO_CRIAR); return; }
    onCreate({ titulo: f.titulo.trim(), desc: f.desc.trim(), modulo: f.modulo, ownerNome: f.quem || null, prio: f.prio });
    onClose();
  };
  return (
    <div className="fj-pal-back" onClick={onClose}>
      <form className="fj-new" role="dialog" aria-label="Nova tarefa" onSubmit={create} onClick={e => e.stopPropagation()} onKeyDown={e => e.key === "Escape" && onClose()}>
        <div className="fj-new-head"><b>Nova tarefa</b><button type="button" className="icon-btn" aria-label="Fechar" onClick={onClose}><I.x size={13}/></button></div>
        <div className="fj-new-body">
          <label className="fj-campo"><span>O que precisa ser feito?</span><input autoFocus maxLength={120} aria-invalid={!!erro && !f.titulo.trim()} value={f.titulo} onChange={set("titulo")}/></label>
          <label className="fj-campo"><span>Detalhes (opcional)</span><textarea rows={3} value={f.desc} onChange={set("desc")}/></label>
          <div className="fj-campos">
            <label className="fj-campo"><span>Módulo</span><select value={f.modulo} onChange={set("modulo")}>{modulos.map(m => <option key={m}>{m}</option>)}</select></label>
            <label className="fj-campo"><span>Quem faz</span><select value={f.quem} onChange={set("quem")}>{FJ_PESSOAS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
            <label className="fj-campo"><span>Prioridade</span><select value={f.prio} onChange={set("prio")}>{Object.entries(FJ_PRIO).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}</select></label>
          </div>
        </div>
        <div className="fj-new-foot">
          {erro ? <span className="fj-erro" role="alert">{erro}</span> : <span className="fj-foot-note">Entra em A fazer. Pedido de cliente entra por Chamados.</span>}
          <button type="submit" className="os-btn primary">{erro === FJ_ERRO_CRIAR ? "Tentar de novo" : "Criar tarefa"}</button>
        </div>
      </form>
    </div>
  );
}
window.ForjaNewIssue = ForjaNewIssue;
