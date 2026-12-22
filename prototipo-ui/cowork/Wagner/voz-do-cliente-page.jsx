// voz-do-cliente-page.jsx — Chamados (Modules/VozDoCliente · /voz-do-cliente), item próprio da PLATAFORMA.
// Redesenho [W] 2026-12-22: fila à esquerda e chamado aberto à direita, no lugar da tabela de 7
// colunas e dos 4 KPIs que repetiam os filtros. O texto do cliente é o conteúdo principal.
// Situação: pending → Pendente · triaged → Triado [· US] · closed → Fechado.
// Ações ([W] 2026-12-22), sempre manuais: pendente vira tarefa na Forja; pendente ou triado fecha
// com motivo; fechado reabre. Tarefa recusada na Forja devolve o chamado com o motivo.
// ONDA O2/O6: estado (dados/vazio/carregando/erro) · papel · densidade por Tweak.
// Expõe window.VozDoClientePage.
(() => {
const { useState, useMemo } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const A = () => window.AcessosDS || {};

const p2 = (n) => String(n).padStart(2, "0");
const dt = (d) => `${p2(d.getDate())}/${p2(d.getMonth() + 1)}/${d.getFullYear()} ${p2(d.getHours())}:${p2(d.getMinutes())}`;
const AGORA = new Date(2026, 7, 24, 10, 40);
const atras = (h) => { const d = new Date(AGORA); d.setHours(d.getHours() - h); return d; };
const idade = (d) => { const h = Math.round((AGORA - d) / 36e5); if (h < 1) return "agora"; if (h < 24) return `há ${h} h`; const x = Math.round(h / 24); return x === 1 ? "há 1 dia" : `há ${x} dias`; };
const frescor = (d) => { const h = (AGORA - d) / 36e5; return h <= 24 ? "recente" : h <= 48 ? "fresc" : h <= 96 ? "frio" : "distante"; };

const INICIAIS = [
  { id: 91, at: atras(2), empresa: "Loja Exemplo", autor: "Larissa Prado", texto: "O total da venda mudou depois que troquei o cliente — precisei refazer a linha do banner.", vista: "/sells/create", sev: "alta", status: "pending" },
  { id: 90, at: atras(5), empresa: "Gráfica Exemplo", autor: "Eliana Souza", texto: "Baixa de boleto pago não aparece no extrato no mesmo dia. Fico sem saber se entrou.", vista: "/financeiro/receber", sev: "alta", status: "triaged", us: "CHAM-12", hist: [{ t: "Virou a tarefa CHAM-12", q: "Wagner", at: atras(4) }] },
  { id: 89, at: atras(9), empresa: "Vestuário Exemplo", autor: "Larissa Prado", texto: "Na busca de cliente, digitar CNPJ com ponto não acha ninguém.", vista: "/contacts?type=all", sev: "média", status: "triaged", us: "CHAM-11", hist: [{ t: "Virou a tarefa CHAM-11", q: "Wagner", at: atras(8) }] },
  { id: 88, at: atras(26), empresa: "Oficina Exemplo", autor: "Marcos Vinícius", texto: "No tablet da oficina o botão de iniciar execução fica atrás do teclado.", vista: "/oficina-auto/os/8815", sev: "média", status: "pending", hist: [{ t: "Tarefa CHAM-10 recusada: esperar a tela nova do tablet", q: "Wagner", at: atras(20) }, { t: "Virou a tarefa CHAM-10", q: "Ana", at: atras(24) }] },
  { id: 87, at: atras(31), empresa: "Loja Exemplo", autor: null, texto: "Etiqueta saiu com o preço cortado na direita.", vista: "/vestuario/etiquetas", sev: "baixa", status: "pending" },
  { id: 86, at: atras(52), empresa: "WR2 Sistemas", autor: "Wagner Ramos", texto: "Relatório de estoque demora uns 20 segundos com filtro de local vazio.", vista: "/reports/stock-report", sev: "baixa", status: "closed", hist: [{ t: "Fechado: Resolvido", q: "Wagner", at: atras(40) }] },
  { id: 85, at: atras(74), empresa: "Loja Exemplo", autor: "Larissa Prado", texto: "Não consigo imprimir a OS sem passar pelo orçamento antes.", vista: "/os/1187", sev: "média", status: "closed", hist: [{ t: "Fechado: Não vamos fazer", q: "Wagner", at: atras(60) }] },
  { id: 84, at: atras(96), empresa: "Gráfica Exemplo", autor: "Eliana Souza", texto: "A conciliação some do menu quando entro pela empresa da matriz.", vista: "/financeiro/conciliacao", sev: "alta", status: "closed", hist: [{ t: "Fechado: Duplicado", q: "Wagner", at: atras(90) }] },
];

const FILTROS = [
  { id: "todos", label: "Todos" },
  { id: "pending", label: "Pendentes" },
  { id: "triaged", label: "Triados" },
  { id: "closed", label: "Fechados" },
];
const SEV = { alta: { t: "danger", l: "Alta" }, "média": { t: "warning", l: "Média" }, baixa: { t: "neutral", l: "Baixa" } };

function VozDoClientePage({ estado = "dados", papel = "produto", dense = false }) {
  const { PageHeader, StatusBadge, Skeleton, Input } = DS();
  const { Vazio, Confirm } = A();
  const [filtro, setFiltro] = useState("todos");
  const [lista, setLista] = useState(INICIAIS);
  const [escolhido, setEscolhido] = useState(null);
  const [triar, setTriar] = useState(null);
  const [titulo, setTitulo] = useState("");
  const [motivo, setMotivo] = useState("Resolvido");
  const [destino, setDestino] = useState("tarefa");
  const [aviso, setAviso] = useState(null);

  const base = estado === "vazio" ? [] : lista;
  const filtrada = useMemo(() => filtro === "todos" ? base : base.filter((s) => s.status === filtro), [filtro, base]);
  const cont = (st) => base.filter((s) => s.status === st).length;
  const podeTriar = papel === "produto";
  const cls = "os-page vdc-page" + (dense ? " dense" : "");

  const fala = (t) => { setAviso(t); setTimeout(() => setAviso(null), 5000); };
  const mover = (id, muda, t) => setLista((l) => l.map((x) => x.id !== id ? x : { ...x, ...muda, hist: [{ t, q: "Wagner", at: AGORA }, ...(x.hist || [])] }));
  const abrirAcao = (x, qual) => { setTriar(x); setDestino(qual); setTitulo(""); setMotivo("Resolvido"); };
  const aplicar = () => {
    if (destino === "tarefa" && !titulo.trim()) return;
    if (destino === "tarefa") { mover(triar.id, { status: "triaged", us: "CHAM-13" }, "Virou a tarefa CHAM-13"); fala("Tarefa CHAM-13 criada na fila da Forja."); }
    else { mover(triar.id, { status: "closed" }, `Fechado: ${motivo}`); fala(`Chamado ${triar.id} fechado.`); }
    setTriar(null);
  };
  const reabrir = (x) => { mover(x.id, { status: x.us ? "triaged" : "pending" }, "Reaberto"); fala(`Chamado ${x.id} reaberto.`); };

  const selo = (tone, label) => StatusBadge ? <StatusBadge tone={tone} label={label} /> : <b>{label}</b>;
  const situacao = (x) => x.status === "pending" ? selo("warning", "Pendente") : x.status === "triaged" ? selo("info", "Triado") : selo("neutral", "Fechado");
  const marcado = filtrada.find((x) => x.id === escolhido);
  const aberto = marcado || filtrada[0];

  const pend = base.filter((x) => x.status === "pending");
  const altas = pend.filter((x) => x.sev === "alta").length;
  const sub = !base.length ? "Nenhum chamado ainda" : !pend.length ? "Nenhum chamado pendente"
    : [`${pend.length} ${pend.length === 1 ? "pendente" : "pendentes"}`, `o mais antigo ${idade(pend.reduce((m, x) => x.at < m ? x.at : m, pend[0].at))}`,
       altas > 0 && `${altas} de gravidade alta`].filter(Boolean).join(" · ");

  if (papel === "sem-acesso") {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle="acesso negado" />}
        {Vazio && <Vazio variant="no-perm" title="Sua função não lê os chamados."
          description="O que as pessoas relataram inclui nome e tela de origem — é dado de pessoa identificada (LGPD Art. 7º). Só quem cuida de produto vê a caixa." />}
      </div>
    );
  }
  if (estado === "carregando") {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle={sub} />}
        <div className="vdc-lista">{Skeleton ? <Skeleton variant="row" count={6} /> : <p>Carregando…</p>}</div>
      </div>
    );
  }
  if (estado === "erro") {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle={sub} />}
        {Vazio && <Vazio variant="error" title="Não foi possível ler os chamados."
          description="A tabela de sinais não respondeu. Nenhum chamado foi perdido — eles continuam gravados; recarregue a tela." />}
      </div>
    );
  }

  return (
    <div className={cls} data-screen-label="Plataforma · Chamados">
      <div data-contract="cabecalho">
        {PageHeader
          ? <PageHeader title="Chamados" subtitle={sub} />
          : <header className="os-page-h"><div className="os-page-h-l"><h1>Chamados</h1><p>{sub}</p></div></header>}
      </div>

      {base.length > 0 &&
        <nav className="vdc-filtros" data-contract="filtros" aria-label="Situação">
          {FILTROS.map((f) => (
            <button key={f.id} className={"vdc-f" + (filtro === f.id ? " active" : "")} onClick={() => setFiltro(f.id)}>
              {f.label}<span className="mono">{f.id === "todos" ? base.length : cont(f.id)}</span>
            </button>
          ))}
        </nav>}

      <div data-contract="lista">
        {base.length === 0
          ? (Vazio ? <Vazio variant="first" title="Nenhum chamado ainda."
              description="Quando alguém usar o botão “Reclamar ou sugerir”, o chamado aparece aqui, com a tela em que aconteceu." /> : <p>Nenhum chamado ainda.</p>)
          : filtrada.length === 0
            ? (Vazio ? <Vazio variant="filtered" title="Nada nesta situação." description="Troque o filtro acima para ver os outros chamados." /> : <p>Nada nesta situação.</p>)
            : <div className={"vdc-caixa" + (marcado ? " aberta" : "")}>
                <ul className="vdc-fila" aria-label="Fila de chamados">
                  {filtrada.map((x) => (
                    <li key={x.id}>
                      <button className={"vdc-item" + (x.status === "closed" ? " fechado" : "")} aria-current={x.id === aberto.id ? "true" : undefined} onClick={() => setEscolhido(x.id)}>
                        <span className="vdc-item-t">{x.texto}</span>
                        <span className="vdc-item-m">{[x.empresa, x.autor, idade(x.at)].filter(Boolean).join(" · ")}</span>
                        <span className="vdc-item-s">{filtro === "todos" && situacao(x)}{x.sev === "alta" && selo("danger", "Gravidade alta")}</span>
                      </button>
                    </li>
                  ))}
                </ul>
                <article className="vdc-det" aria-label={`Chamado ${aberto.id}`}>
                  <button className="vdc-btn vdc-voltar" onClick={() => setEscolhido(null)}>Voltar para a fila</button>
                  <header className="vdc-det-h"><h2>Chamado {aberto.id}</h2>{situacao(aberto)}{aberto.us && <code>{aberto.us}</code>}</header>
                  <p className="vdc-det-t">{aberto.texto}</p>
                  {podeTriar && <div className="vdc-det-a" data-contract="triagem">
                    {aberto.status === "pending" && <button className="os-btn primary" onClick={() => abrirAcao(aberto, "tarefa")}>Virar tarefa</button>}
                    {aberto.status !== "closed" && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "fechar")}>Fechar</button>}
                    {aberto.status === "closed" && <button className="os-btn ghost" onClick={() => reabrir(aberto)}>Reabrir</button>}
                  </div>}
                  {!!aberto.hist?.length && <ol className="vdc-hist" aria-label="Histórico">
                    {aberto.hist.map((h, i) => <li key={i}>{h.t}<small>{h.q} · {dt(h.at)}</small></li>)}
                  </ol>}
                  <dl className="vdc-dados">
                    <div><dt>Empresa</dt><dd>{aberto.empresa}</dd></div>
                    <div><dt>Quem relatou</dt><dd>{aberto.autor || "—"}</dd></div>
                    <div><dt>Quando</dt><dd>{dt(aberto.at)} · {idade(aberto.at)}</dd></div>
                    <div><dt>Gravidade</dt><dd>{selo(SEV[aberto.sev].t, SEV[aberto.sev].l)}</dd></div>
                    <div><dt>Entrou por</dt><dd>Botão no sistema</dd></div>
                    <div><dt>Tela em que aconteceu</dt><dd><code>{aberto.vista}</code></dd></div>
                  </dl>
                  <div className="vdc-det-a">
                    <button className="os-btn ghost">Abrir esta tela</button>
                  </div>
                </article>
              </div>}
      </div>

      <p className="vdc-fine">
        Quem abriu o chamado ainda não recebe resposta por aqui.{!podeTriar && " Sua função lê, mas não tria."}
      </p>

      {Confirm &&
        <Confirm open={!!triar} title={triar ? (destino === "tarefa" ? `Virar tarefa · chamado ${triar.id}` : `Fechar o chamado ${triar.id}`) : ""}
          cta={destino === "tarefa" ? "Criar tarefa" : "Fechar chamado"} ctaTone="primary" onClose={() => setTriar(null)} onConfirm={aplicar}>
          {triar && <>
            <p className="vdc-modal-m">{destino === "tarefa" ? "A tarefa entra na fila da Forja, ligada a este chamado."
              : triar.us ? `A tarefa ${triar.us} continua na Forja. Quem abriu o chamado não é avisado.` : "Quem abriu o chamado não é avisado. Dá para reabrir depois."}</p>
            <div className="vdc-modal-f">
              {destino === "tarefa"
                ? (Input ? <Input label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} help="Toda a equipe vê a tarefa: não escreva nome nem dado do cliente. O relato fica só aqui." />
                  : <input aria-label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} />)
                : ["Resolvido", "Duplicado", "Não vamos fazer"].map((m) => (
                  <label key={m} className="vdc-motivo"><input type="radio" name="vdc-motivo" checked={motivo === m} onChange={() => setMotivo(m)} /> {m}</label>))}
            </div>
          </>}
        </Confirm>}

      {aviso && <div className="vdc-toast"><b>Feito.</b> {aviso}</div>}
    </div>
  );
}

window.VozDoClientePage = VozDoClientePage;
})();
