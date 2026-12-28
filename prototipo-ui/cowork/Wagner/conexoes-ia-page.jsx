// conexoes-ia-page.jsx — Plataforma › Manutenção › Conexões de IA (/superadmin/conexoes-ia, US-COPI-156).
// Só superadmin. Quem ligou o Claude, em qual empresa, quanto usa; corta uma conexão ou todas da empresa.
// Combinado com [W] em 2026-12-22. Usa o estilo de conectar-claude-page.css (.cc-*).
// Expõe window.ConexoesIaPage.
(() => {
const { useState } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const { Vazio, Confirm } = window.AcessosDS;

const INICIAIS = [
  { id: 901, nome: "Empresa Exemplo Gráfica", equipe: false, conexoes: [
    { id: 1, nome: "Computador do escritório", pessoa: "Ana Dona", usado: "Usado há 2 horas", consultas: 84, ate: "20/06/2027" },
    { id: 2, nome: "Notebook", pessoa: "Ana Dona", usado: null, consultas: 0, ate: "20/06/2027" }] },
  { id: 1, nome: "Equipe oimpresso", equipe: true, conexoes: [
    { id: 3, nome: "Claude Code", pessoa: "Pessoa da equipe", usado: "Usado há 5 minutos", consultas: 1930, ate: "10/05/2027" }] },
];
const soma = (e) => e.conexoes.reduce((t, c) => t + c.consultas, 0);
const plural = (n, um, varios) => `${n.toLocaleString("pt-BR")} ${n === 1 ? um : varios}`;

function ConexoesIaPage() {
  const { PageHeader } = DS();
  const [empresas, setEmpresas] = useState(INICIAIS);
  const [corte, setCorte] = useState(null); // { empresa, conexao? }
  const total = empresas.reduce((t, e) => t + e.conexoes.length, 0);
  const sub = `${plural(total, "conexão ligada", "conexões ligadas")} em ${plural(empresas.length, "empresa", "empresas")}`;
  const cortar = () => setEmpresas((l) => l
    .map((e) => e.id !== corte.empresa.id ? e : { ...e, conexoes: corte.conexao ? e.conexoes.filter((c) => c.id !== corte.conexao.id) : [] })
    .filter((e) => e.conexoes.length));

  return (
    <div className="os-page cc-page">
      {PageHeader ? <PageHeader title="Conexões de IA" subtitle={sub} /> : <header className="os-page-h"><div className="os-page-h-l"><h1>Conexões de IA</h1><p>{sub}</p></div></header>}
      {window.SaSubnav && <window.SaSubnav ativo="sa-conexoes-ia" />}
      <div className="cc-corpo" data-contract="conexoes-ia-lista">
        {empresas.length === 0 && <Vazio variant="first" title="Ninguém conectou o Claude ainda" description="O dono da empresa conecta em Sistema, Conectar meu Claude." />}
        {empresas.map((e) => (
          <section key={e.id} className="cc-cartao" aria-label={e.nome}>
            <div className="cc-acoes" style={{ justifyContent: "space-between" }}>
              <div><h2>{e.nome}</h2><small>{plural(e.conexoes.length, "conexão", "conexões")}, {plural(soma(e), "consulta", "consultas")} em 30 dias</small></div>
              {e.equipe ? <span>Equipe</span> : <button type="button" className="os-btn ghost" onClick={() => setCorte({ empresa: e })}>Cortar todas</button>}
            </div>
            <ul className="cc-lista">{e.conexoes.map((c) => (
              <li key={c.id}>
                <div><b>{c.nome}</b><small>{c.pessoa}. {c.usado || "Nunca usado"}, vale até {c.ate}</small></div>
                <span>{plural(c.consultas, "consulta", "consultas")}</span>
                <button type="button" className="os-btn ghost" onClick={() => setCorte({ empresa: e, conexao: c })}>Cortar</button>
              </li>))}
            </ul>
          </section>
        ))}
      </div>
      <Confirm open={!!corte} cta="Cortar acesso" onConfirm={cortar} onClose={() => setCorte(null)}
        title={corte?.conexao ? `Cortar ${corte.conexao.nome}?` : `Cortar todas as conexões de ${corte?.empresa.nome}?`}>
        <p>O Claude para de ver os dados em até um minuto. O dono ainda pode conectar de novo; para impedir, tire a Jana do pacote da empresa.</p>
      </Confirm>
    </div>
  );
}

window.ConexoesIaPage = ConexoesIaPage;
})();
