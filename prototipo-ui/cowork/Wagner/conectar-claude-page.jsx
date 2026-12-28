// conectar-claude-page.jsx — Sistema › Conectar meu Claude (/ia/conectar-claude, US-COPI-155).
// O dono da empresa liga o próprio Claude Desktop ao oimpresso, vê as conexões e desliga.
// Visto por [W] em 2026-12-22. A chave nunca aparece na tela: ela vai dentro do arquivo baixado.
// Usa os componentes do DS via window.AcessosDS (Vazio · Confirm) e o PageHeader compilado.
// Expõe window.ConectarClaudePage.
(() => {
const { useState } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const { Vazio, Confirm } = window.AcessosDS;

const MAXIMO = 5;
const INICIAIS = [{ id: 1, nome: "Computador do escritório", usado: "Usado há 2 horas", ate: "20/06/2027" }];
const PERGUNTAS = ["Como está a empresa hoje?", "Quem está me devendo?", "Quais serviços estão atrasados?"];
const PODE = ["Ler os dados da sua empresa", "Sugerir o que fazer, com o link"];
const NAO_PODE = ["Alterar, aprovar ou enviar", "Ver outra empresa"];

const Laptop = () => <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true"><rect x="4" y="5" width="16" height="11" rx="2"/><path d="M2 20h20"/></svg>;

function Cartao({ id, titulo, children }) {
  return <section className="cc-cartao" data-contract={`claude-${id}`} aria-label={titulo}><h2>{titulo}</h2>{children}</section>;
}

function ConectarClaudePage() {
  const { PageHeader, StatusBadge } = DS();
  const [lista, setLista] = useState(INICIAIS);
  const [aberto, setAberto] = useState(false);
  const [nome, setNome] = useState("");
  const [erro, setErro] = useState("");
  const [pronto, setPronto] = useState(false);
  const [desligar, setDesligar] = useState(null);

  const abrir = () => { setAberto(true); setPronto(false); setErro(""); };
  const baixar = (e) => {
    e.preventDefault();
    if (!nome.trim()) { setErro("Dê um nome para reconhecer depois."); return; }
    if (lista.length >= MAXIMO) { setErro("Desligue uma conexão antes de criar outra."); return; }
    setLista((l) => [{ id: Date.now(), nome: nome.trim(), usado: null, ate: "20/06/2027" }, ...l]);
    setNome(""); setPronto(true);
  };
  const acao = <button type="button" className="os-btn primary" onClick={abrir}>+ Conectar computador</button>;

  return (
    <div className="os-page cc-page">
      {PageHeader
        ? <PageHeader title="Conectar meu Claude" subtitle="Pergunte sobre a sua empresa direto no Claude." actions={acao} />
        : <header className="os-page-h"><div className="os-page-h-l"><h1>Conectar meu Claude</h1><p>Pergunte sobre a sua empresa direto no Claude.</p></div>{acao}</header>}

      <div className="cc-corpo">
        {aberto && (
          <Cartao id="nova" titulo="Nova conexão">
            <form onSubmit={baixar} noValidate>
              <label htmlFor="cc-nome">Nome deste computador</label>
              <input id="cc-nome" value={nome} maxLength={60} placeholder="Computador do escritório" aria-invalid={!!erro}
                onChange={(e) => { setNome(e.target.value); setErro(""); }} />
              {erro && <p role="alert" className="cc-erro">{erro}</p>}
              <div className="cc-acoes">
                <button type="submit" className="os-btn primary">Baixar conexão</button>
                <button type="button" className="os-btn ghost" onClick={() => setAberto(false)}>{pronto ? "Fechar" : "Cancelar"}</button>
              </div>
              {pronto && <p role="status">Arquivo baixado. Abra no Claude Desktop e confirme a instalação. Não envie o arquivo a ninguém: quem tiver ele lê os dados da sua empresa.</p>}
            </form>
          </Cartao>
        )}

        <Cartao id="conexoes" titulo="Conexões">
          {lista.length === 0
            ? <Vazio variant="first" title="Nenhum computador conectado" description="Clique em Conectar computador para começar." />
            : <ul className="cc-lista">{lista.map((c) => (
                <li key={c.id}>
                  <Laptop />
                  <div><b>{c.nome}</b><small>{c.usado || "Aguardando a primeira pergunta"}, vale até {c.ate}</small></div>
                  {c.usado && (StatusBadge ? <StatusBadge tone="neutral">Ligado</StatusBadge> : <span>Ligado</span>)}
                  <button type="button" className="os-btn ghost" onClick={() => setDesligar(c)}>Desligar</button>
                </li>))}
              </ul>}
        </Cartao>

        <div className="cc-dupla">
          <Cartao id="exemplos" titulo="Experimente perguntar">
            <ul className="cc-perguntas">{PERGUNTAS.map((p) => <li key={p}>{p}</li>)}</ul>
          </Cartao>
          <Cartao id="limites" titulo="O que o Claude pode">
            <ul className="cc-limites">
              {PODE.map((p) => <li key={p}><i className="ok">✓</i>{p}</li>)}
              {NAO_PODE.map((p) => <li key={p}><i className="nao">✗</i>{p}</li>)}
            </ul>
          </Cartao>
        </div>
      </div>

      <Confirm open={!!desligar} title={`Desligar ${desligar?.nome}?`} cta="Desligar"
        onConfirm={() => setLista((l) => l.filter((c) => c.id !== desligar.id))} onClose={() => setDesligar(null)}>
        <p>O Claude desse computador para de ver os dados da empresa em até um minuto. Para voltar, crie outra conexão.</p>
      </Confirm>
    </div>
  );
}

window.ConectarClaudePage = ConectarClaudePage;
})();
