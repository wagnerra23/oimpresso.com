// forja-saude.jsx — Manutenção · Saúde do sistema: o que pede atenção, testes e regras automáticas.
function FjSaudeView({ issues, onDrill, rules, onToggleRule, podeMudar }) {
  const abertas = issues.filter(i => i.exec !== "done");
  const ORDEM = { red: 0, amber: 1, green: 2 };
  const testes = [...window.FORJA.GATES].sort((a, b) => ORDEM[a.estado] - ORDEM[b.estado]);
  const certos = testes.filter(g => g.estado === "green").length;
  const n = (f) => abertas.filter(f).length;
  const parado = (i) => i.frescor === "inferido" || (i.frescorDias || 0) > 7;
  const numeros = [
    ["urgente", "Urgentes", n(i => i.prio === "P0"), "ainda em aberto"],
    ["blocked", "Paradas", n(i => i.exec === "blocked"), "esperando outra tarefa"],
    ["velhas", "Sem mexer", n(parado), "há mais de 7 dias"],
  ];
  return (
    <div className="fj-saude">
      <section className={"fj-mcp-card fj-saude-topo" + (certos < testes.length ? " atencao" : "")}>
        <h3>{certos === testes.length ? "Tudo certo para publicar" : testes[0].estado === "red" ? "Um teste falhou: " + testes[0].nome.toLowerCase() : "Um teste pede atenção"}</h3>
        <p>{certos} de {testes.length} testes certos. {rules.gateBlock && testes[0].estado === "red" ? "Nada vai ao ar até corrigir." : ""}</p>
      </section>
      <div className="fj-saude-grid">
        {numeros.map(([k, rotulo, val, nota]) => (
          <button key={k} className="fj-numero" onClick={() => onDrill(k)}><span>{rotulo}</span><b>{val}</b><small>{nota}</small></button>
        ))}
      </div>
      <section className="fj-mcp-card">
        <h3>Testes antes de publicar</h3>
        <ul className="fj-gate-health">
          {testes.map(g => (
            <li key={g.id}>
              <span className="fj-gate-nome"><b>{g.nome}</b><small>{g.nota}</small></span>
              <span className={"fj-gate fj-gate-" + g.estado}><span className="fj-gate-dot"/>{g.estado === "green" ? "Certo" : g.estado === "amber" ? "Atenção" : "Falhou"}</span>
            </li>
          ))}
        </ul>
      </section>
      <section className="fj-mcp-card">
        <h3>Regras automáticas</h3>
        <ul className="fj-rules">
          {FJ_RULES.map(r => (
            <li key={r.id}>
              <button className={"fj-rule-toggle" + (rules[r.id] ? " on" : "")} disabled={!r.live || !podeMudar} onClick={() => onToggleRule(r.id)} role="switch" aria-checked={!!rules[r.id]} aria-label={r.label}><span className="fj-rule-knob"/></button>
              <div className="fj-rule-tx"><b>{r.label}</b><small>{r.nota}</small></div>
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}
window.FjSaudeView = FjSaudeView;
