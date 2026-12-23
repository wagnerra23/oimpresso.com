// oficina-fila.jsx — Pátio em modo Fila: lista à esquerda, OS escolhida à direita.
// O detalhe é o MESMO da gaveta (window.OficinaOS.Detalhe). Expõe window.OficinaFila.
(() => {
function FilaView({ list, selectedId, setSelectedId }) {
  const { Plate, Etapa, Prazo, useOficina } = window.OficinaPage.partes, st = useOficina();
  const peso = (o) => (o.atraso ? 0 : o.urgent ? 1 : /^hoje/i.test(o.deadline) ? 2 : 3);
  const fila = [...list].sort((a, b) => peso(a) - peso(b) || (b.atraso || 0) - (a.atraso || 0));
  const sel = fila.find(o => o.id === selectedId) || fila[0];
  return (
    <div className="ofm-fila">
      <ul aria-label="Fila de atendimento, do mais urgente ao menos">
        {fila.map(o => (
          <li key={o.id}><button type="button" aria-current={sel && o.id === sel.id ? "true" : undefined} onClick={() => setSelectedId(o.id)}>
            <span className="l1"><Plate value={o.plate}/><b>{o.veh}</b></span><span className="l2">{o.symptom}</span><span className="l3"><Etapa id={o.stage} curto/><Prazo os={o}/></span>
          </button></li>
        ))}
      </ul>
      {sel && <window.OficinaOS.Detalhe key={sel.id} os={sel} st={st} modo="painel"/>}
    </div>
  );
}
window.OficinaFila = { FilaView };
})();
