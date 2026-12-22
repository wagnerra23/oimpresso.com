// forja-changelog.jsx — Changelog: feed do git (PRs · ADRs · sessões · ondas) com filtro.
// Tela da Onda 9 da paridade. Extraído de forja-page.jsx.
const { useState: useStateC, useMemo: useMemoC, useEffect: useEffectC, useRef: useRefC } = React;
function FjChangelogFeed() {
  const [filter, setFilter] = useStateC("all");
  const dia = (e) => e.data.split("/").reverse().join("");
  const LOG = [...window.FORJA.CHANGELOG].sort((a, b) => dia(b).localeCompare(dia(a)));
  const NOME = { pr: "Mudança", adr: "Decisão", sessao: "Revisão", onda: "Etapa" };
  const dot = { pr: "oklch(0.52 0.10 195)", adr: "oklch(0.55 0.16 270)", sessao: "oklch(0.60 0.13 60)", onda: "oklch(0.55 0.13 150)" };
  const filtered = filter === "all" ? LOG : LOG.filter(e => e.tipo === filter);
  const tabs = [["all","Tudo"],["pr","Mudanças"],["adr","Decisões"],["sessao","Revisões"],["onda","Etapas"]];
  return (
    <div className="fj-changelog">
      <div className="fj-clog-tabs">{tabs.map(([k, l]) => (<button key={k} className={"fj-clog-tab" + (filter === k ? " active" : "")} onClick={() => setFilter(k)}>{l}</button>))}</div>
      <ul className="fj-feed">
        {filtered.map((e, i) => (
          <li key={i} className="fj-feed-item">
            <span className="fj-feed-dot" style={{ background: dot[e.tipo] }}/>
            <div className="fj-feed-body">
              <p className="fj-feed-resumo">{e.resumo}</p>
              <div className="fj-feed-meta">
                {e.modulos.map(m => <span key={m} className="fj-mod sm">{m}</span>)}
                <span>{NOME[e.tipo]}{e.tipo === "pr" || e.tipo === "adr" ? " " + e.ref.replace("ADR ", "") : ""}</span>
                <span className="fj-feed-when">{e.data}</span>
              </div>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}
window.FjChangelogFeed = FjChangelogFeed;
