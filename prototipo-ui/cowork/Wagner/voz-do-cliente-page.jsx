// voz-do-cliente-page.jsx — Chamados (Modules/VozDoCliente · /voz-do-cliente), item próprio da PLATAFORMA.
// Redesenho [W] 2026-12-22: fila à esquerda e chamado aberto à direita, no lugar da tabela de 7
// colunas e dos 4 KPIs que repetiam os filtros. O texto do cliente é o conteúdo principal.
// Situação: pending → Pendente · triaged → Triado [· US] · closed → Fechado.
// ONDA O5: triagem MANUAL (nunca automática) — o relato pendente vira US do backlog ou fecha com
// motivo. Nada é notificado nem escalado sozinho: priorizar é decisão de produto.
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
  { id: 90, at: atras(5), empresa: "Gráfica Exemplo", autor: "Eliana Souza", texto: "Baixa de boleto pago não aparece no extrato no mesmo dia. Fico sem saber se entrou.", vista: "/financeiro/receber", sev: "alta", status: "triaged", us: "US-FIN-114" },
  { id: 89, at: atras(9), empresa: "Vestuário Exemplo", autor: "Larissa Prado", texto: "Na busca de cliente, digitar CNPJ com ponto não acha ninguém.", vista: "/contacts?type=all", sev: "média", status: "triaged", us: "US-CLI-042" },
  { id: 88, at: atras(26), empresa: "Oficina Exemplo", autor: "Marcos Vinícius", texto: "No tablet da oficina o botão de iniciar execução fica atrás do teclado.", vista: "/oficina-auto/os/8815", sev: "média", status: "pending" },
  { id: 87, at: atras(31), empresa: "Loja Exemplo", autor: null, texto: "Etiqueta saiu com o preço cortado na direita.", vista: "/vestuario/etiquetas", sev: "baixa", status: "pending" },
  { id: 86, at: atras(52), empresa: "WR2 Sistemas", autor: "Wagner Ramos", texto: "Relatório de estoque demora uns 20 segundos com filtro de local vazio.", vista: "/reports/stock-report", sev: "baixa", status: "closed", motivo: "resolvido no índice da query" },
  { id: 85, at: atras(74), empresa: "Loja Exemplo", autor: "Larissa Prado", texto: "Não consigo imprimir a OS sem passar pelo orçamento antes.", vista: "/os/1187", sev: "média", status: "closed", motivo: "é o fluxo desenhado — virou treinamento" },
  { id: 84, at: atras(96), empresa: "Gráfica Exemplo", autor: "Eliana Souza", texto: "A conciliação some do menu quando entro pela empresa da matriz.", vista: "/financeiro/conciliacao", sev: "alta", status: "closed", motivo: "duplicado do 79" },
];

const FILTROS = [
  { id: "todos", label: "Todos" },
  { id: "pending", label: "Pendentes" },
  { id: "triaged", label: "Triados" },
  { id: "closed", label: "Fechados" },
];
const SEV = { alta: { t: "danger", l: "Alta" }, "média": { t: "warning", l: "Média" }, baixa: { t: "neutral", l: "Baixa" } };

function VozDoClientePage({ estado = "dados", papel = "produto", dense = false }) {
  const { PageHeader, StatusBadge, Skeleton, Input, Select } = DS();
  const { Vazio, Confirm } = A();
  const [filtro, setFiltro] = useState("todos");
  const [lista, setLista] = useState(INICIAIS);
  const [escolhido, setEscolhido] = useState(null);
  const [triar, setTriar] = useState(null);
  const [us, setUs] = useState("");
  const [destino, setDestino] = useState("us");
  const [aviso, setAviso] = useState(null);

  const base = estado === "vazio" ? [] : lista;
  const filtrada = useMemo(() => filtro === "todos" ? base : base.filter((s) => s.status === filtro), [filtro, base]);
  const cont = (st) => base.filter((s) => s.status === st).length;
  const podeTriar = papel === "produto";
  const cls = "os-page vdc-page" + (dense ? " dense" : "");

  const fala = (t) => { setAviso(t); setTimeout(() => setAviso(null), 5000); };
  const aplicar = () => {
    const s = triar;
    setLista((l) => l.map((x) => x.id !== s.id ? x : destino === "us"
      ? { ...x, status: "triaged", us: us.trim() || "US-NOVA-001" }
      : { ...x, status: "closed", motivo: us.trim() || "sem ação" }));
    setTriar(null); setUs("");
    fala(destino === "us" ? `Relato #${s.id} triado para ${us.trim() || "US-NOVA-001"}.` : `Relato #${s.id} fechado — nada foi notificado a quem relatou.`);
  };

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
                  <dl className="vdc-dados">
                    <div><dt>Empresa</dt><dd>{aberto.empresa}</dd></div>
                    <div><dt>Quem relatou</dt><dd>{aberto.autor || "—"}</dd></div>
                    <div><dt>Quando</dt><dd>{dt(aberto.at)} · {idade(aberto.at)}</dd></div>
                    <div><dt>Gravidade</dt><dd>{selo(SEV[aberto.sev].t, SEV[aberto.sev].l)}</dd></div>
                    <div><dt>Entrou por</dt><dd>Botão no sistema</dd></div>
                    <div><dt>Tela em que aconteceu</dt><dd><code>{aberto.vista}</code></dd></div>
                    {aberto.motivo && <div><dt>Motivo do fechamento</dt><dd>{aberto.motivo}</dd></div>}
                  </dl>
                  <div className="vdc-det-a">
                    {aberto.status === "pending" && podeTriar &&
                      <button className="os-btn primary" onClick={() => { setTriar(aberto); setUs(""); setDestino("us"); }}>Triar</button>}
                    <button className="os-btn ghost">Abrir esta tela</button>
                  </div>
                </article>
              </div>}
      </div>

      <p className="vdc-fine">
        Quem abriu o chamado ainda não recebe resposta por aqui.{!podeTriar && " Sua função lê, mas não tria."}
      </p>

      {Confirm &&
        <Confirm open={!!triar} title={triar ? `Triar relato #${triar.id}` : ""} cta={destino === "us" ? "Triar para a US" : "Fechar relato"}
          ctaTone={destino === "us" ? "primary" : "danger"} onClose={() => setTriar(null)} onConfirm={aplicar}>
          {triar && <>
            <p className="vdc-modal-q">“{triar.texto}”</p>
            <p className="vdc-modal-m">{triar.autor || "anônimo"} · <code>{triar.vista}</code> · {idade(triar.at)}</p>
            <div className="vdc-modal-f">
              {Select
                ? <Select label="O que fazer" value={destino} onChange={(e) => setDestino(e.target.value)}
                    options={[{ value: "us", label: "Virar US do backlog" }, { value: "close", label: "Fechar sem ação" }]} />
                : <select value={destino} onChange={(e) => setDestino(e.target.value)}><option value="us">Virar US do backlog</option><option value="close">Fechar sem ação</option></select>}
              {Input
                ? <Input label={destino === "us" ? "Código da US" : "Motivo do fechamento"} value={us} onChange={(e) => setUs(e.target.value)}
                    placeholder={destino === "us" ? "US-CV-0xx" : "duplicado do #79"} help={destino === "us" ? "Sem código, entra como US-NOVA-001 pra alguém nomear depois." : "Quem relatou não é notificado — o motivo é pra você."} />
                : <input value={us} onChange={(e) => setUs(e.target.value)} />}
            </div>
          </>}
        </Confirm>}

      {aviso && <div className="vdc-toast"><b>Feito.</b> {aviso}</div>}
    </div>
  );
}

window.VozDoClientePage = VozDoClientePage;
})();
