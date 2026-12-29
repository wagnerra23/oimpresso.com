// forja-integra.jsx — Manutenção · Integrador: de onde vem cada informação e se a ligação funciona.
const FORJA_LIGACOES = [
  { nome: "Chamados",            nota: "O que os clientes relatam dentro do sistema",   origem: "Botão de relato, em todas as telas", estado: "existe",  quando: "há 1 h" },
  { nome: "Tarefas da Equipe",   nota: "Tarefas internas e chamados aceitos",           origem: "Banco de dados do sistema",          estado: "existe",  quando: "agora" },
  { nome: "Decisões da Jana",    nota: "O que espera a sua resposta",                   origem: "Chamados e Equipe",                  estado: "parcial", quando: "falta ligar os chamados" },
  { nome: "Entregas",            nota: "O que já foi ao ar",                            origem: "GitHub",                             estado: "existe",  quando: "há 12 min" },
  { nome: "Testes",              nota: "Se a mudança pode ser publicada",               origem: "GitHub",                             estado: "existe",  quando: "há 12 min" },
  { nome: "Trabalho do Claude",  nota: "O que ele viu, propôs e tentou",                origem: "MCP",                                estado: "existe",  quando: "há 6 min" },
  { nome: "Concluir sozinho",    nota: "Fechar a tarefa quando a mudança for ao ar",    origem: "GitHub",                             estado: "falta",   quando: "ainda não existe" },
];
const EST_META = { existe: "Ligado", parcial: "Em parte", falta: "Falta ligar" };
function ForjaIntegrador() {
  const n = (e) => FORJA_LIGACOES.filter(l => l.estado === e).length;
  return (
    <div className="fj-integra">
      <div className="fj-mcp-intro">De onde vem cada informação. {n("existe")} ligações funcionando, {n("parcial")} em parte e {n("falta")} por fazer.</div>
      <div className="fj-int-table">
        <div className="fj-int-row fj-int-head"><span>Informação</span><span>De onde vem</span><span>Situação</span><span>Atualizada</span></div>
        {FORJA_LIGACOES.map(r => (
          <div key={r.nome} className="fj-int-row">
            <span className="fj-int-forja"><b>{r.nome}</b><small>{r.nota}</small></span>
            <span>{r.origem}</span>
            <span><span className={"fj-int-est fj-est-" + r.estado}>{EST_META[r.estado]}</span></span>
            <span>{r.quando}</span>
          </div>
        ))}
      </div>
    </div>
  );
}
window.ForjaIntegrador = ForjaIntegrador;
