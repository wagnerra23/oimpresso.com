// voz-do-cliente-page.jsx — Chamados (Modules/VozDoCliente · /voz-do-cliente), item próprio da PLATAFORMA.
// Redesenho [W] 2026-12-22: fila à esquerda e chamado aberto à direita, no lugar da tabela de 7
// colunas e dos 4 KPIs que repetiam os filtros. O texto do cliente é o conteúdo principal.
// Só chamados (proposta [W] 2026-12-22, separar os assuntos): Entrada = chegou e ninguém pegou ·
// Em andamento = alguém da equipe ou o Claude está resolvendo · Concluídos = terminou, com a resposta.
// O trabalho interno fica em Equipe, a decisão do dono no canal Chamados da Jana e a parte técnica em Manutenção.
// A lista é window.CHAMADOS (data.jsx), a mesma que a Equipe lê: aceito aparece lá com o mesmo número.
// ONDA O2/O6: estado (dados/vazio/carregando/erro) · papel · densidade por Tweak.
// Expõe window.VozDoClientePage.
(() => {
const { useState, useRef, useEffect } = React;
const DS = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const A = () => window.AcessosDS || {};

const p2 = (n) => String(n).padStart(2, "0");
const dt = (d) => `${p2(d.getDate())}/${p2(d.getMonth() + 1)}/${d.getFullYear()} ${p2(d.getHours())}:${p2(d.getMinutes())}`;
const AGORA = window.CHAMADOS.AGORA;
const idade = (d) => { const h = Math.round((AGORA - d) / 36e5); if (h < 1) return "agora"; if (h < 24) return `há ${h} h`; const x = Math.round(h / 24); return x === 1 ? "há 1 dia" : `há ${x} dias`; };
const frescor = (d) => { const h = (AGORA - d) / 36e5; return h <= 24 ? "recente" : h <= 48 ? "fresc" : h <= 96 ? "frio" : "distante"; };

// Tweak "muitos": enche a fila para ver a tela com volume e relato longo.
const MUITOS = Array.from({ length: 70 }, (_, n) => ({ id: 300 - n, modulo: ["Vendas", "Financeiro", "Estoque", "Fiscal", "Compras", "Clientes", "Produção", "Oficina"][n % 8], at: new Date(AGORA.getTime() - (3 + n) * 36e5), empresa: "Empresa Exemplo", autor: "Pessoa Exemplo", texto: n % 6 ? "Relato de exemplo número " + (n + 1) + "." : "Relato de exemplo bem comprido. " + "A pessoa conta tudo o que fez, em que tela estava, o que esperava ver e o que apareceu no lugar. ".repeat(6), vista: "/exemplo", sev: ["baixa", "média", "alta"][n % 3], status: ["pending", "pending", "closed"][n % 3], fim: "Resolvido", resposta: "Resposta de exemplo.", hist: [] }));
const POR_VEZ = 20;
const semAcento = (t) => t.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

const ABAS = [
  { key: "pending", label: "Entrada", vazio: "Nenhum chamado esperando.", ajuda: "O que chegar pelo botão “Reclamar ou sugerir” aparece aqui." },
  { key: "triaged", label: "Em andamento", vazio: "Nenhum chamado em andamento.", ajuda: "Aceite um chamado da Entrada para começar." },
  { key: "closed", label: "Concluídos", vazio: "Nenhum chamado concluído.", ajuda: "O chamado resolvido fica aqui, com a resposta." },
];
const verNaEquipe = (us) => {
  window.__equipeAbrir = us;
  try { localStorage.setItem("oimpresso.forja.view", "trabalho"); localStorage.setItem("oimpresso.forja.trabvis", "lista"); } catch (e) {}
  if (window.__go) window.__go("projects");
};
const SEV = { alta: { t: "danger", l: "Alta" }, "média": { t: "warning", l: "Média" }, baixa: { t: "neutral", l: "Baixa" } };

function VozDoClientePage({ estado = "dados", papel = "produto", dense = false }) {
  const { PageHeader, StatusBadge, Skeleton, Input } = DS();
  const { Vazio, Confirm } = A();
  const [aba, setAba] = useState(() => (window.CHAMADOS.lista.find((x) => x.id === window.__chamadoAbrir) || { status: "pending" }).status);
  const [modulo, setModulo] = useState("");
  const [lista, setLista] = useState(window.CHAMADOS.lista);
  const [escolhido, setEscolhido] = useState(() => { const id = window.__chamadoAbrir || null; window.__chamadoAbrir = null; return id; });
  const [triar, setTriar] = useState(null);
  const [titulo, setTitulo] = useState("");
  const [motivo, setMotivo] = useState("Resolvido");
  const [resposta, setResposta] = useState("");
  const [quem, setQuem] = useState("Claude");
  const [destino, setDestino] = useState("aceitar");
  const [aviso, setAviso] = useState(null);
  const [erro, setErro] = useState(null);
  const [busca, setBusca] = useState("");
  const [quantos, setQuantos] = useState(POR_VEZ);
  const [refeito, setRefeito] = useState(false);
  const segura = useRef(false), relogio = useRef(null);
  useEffect(() => { setRefeito(false); }, [estado]);

  const base = estado === "vazio" ? [] : estado === "muitos" ? [...lista, ...MUITOS] : lista;
  const daAba = base.filter((x) => x.status === aba);
  const modulos = [...new Set(daAba.map((x) => x.modulo))].sort((a, b) => a.localeCompare(b, "pt-BR"));
  const mod = modulos.includes(modulo) ? modulo : "";
  const doModulo = mod ? daAba.filter((x) => x.modulo === mod) : daAba;
  const termo = semAcento(busca.trim());
  const filtrada = termo ? doModulo.filter((x) => semAcento([x.id, x.texto, x.empresa, x.autor].join(" ")).includes(termo)) : doModulo;
  const atual = ABAS.find((x) => x.key === aba);
  const podeTriar = papel === "produto";
  const cls = "os-page vdc-page" + (dense ? " dense" : "");

  const fala = (t, faz, rot = "Desfazer", ruim) => { clearTimeout(relogio.current); setAviso({ t, faz, rot, ruim }); relogio.current = setTimeout(() => setAviso(null), ruim ? 15000 : 8000); };
  const volta = () => { window.CHAMADOS.lista = lista; setLista(lista); };
  const mover = (id, muda, t) => {
    const nova = lista.map((x) => x.id !== id ? x : { ...x, ...muda, hist: [{ t, q: "Wagner", at: AGORA }, ...(x.hist || [])] });
    window.CHAMADOS.lista = nova; // a Equipe lê a mesma lista
    setLista(nova);
  };
  const abrirAcao = (x, qual) => { setTriar(x); setDestino(qual); setTitulo(""); setResposta(""); setQuem("Claude"); setMotivo(x.status === "pending" ? "Não vamos fazer" : "Resolvido"); setErro(null); };
  const aplicar = () => {
    const falta = destino === "aceitar" ? !titulo.trim() && "Escreva o que precisa ser feito." : !resposta.trim() && "Escreva a resposta.";
    if (falta) { segura.current = true; setErro({ campo: falta }); return; }
    if (estado === "falha ao salvar" && !(erro && erro.geral)) { segura.current = true; setErro({ geral: "Não foi possível salvar. O que você escreveu continua aqui." }); return; }
    if (destino === "aceitar") {
      mover(triar.id, { status: "triaged", us: `CHAM-${triar.id}`, titulo: titulo.trim(), quem, espera: false }, `Aceito, com ${quem === "Claude" ? "o Claude" : "a equipe"}`);
      fala(`O chamado ${triar.id} foi para Em andamento e para a Equipe, com o mesmo número.`, volta);
    } else { mover(triar.id, { status: "closed", fim: motivo, resposta: resposta.trim(), espera: false }, `Fechado: ${motivo.toLowerCase()}`); fala(`Chamado ${triar.id} concluído.`, volta); }
    setTriar(null);
  };
  const reabrir = (x, insiste) => {
    if (estado === "falha ao salvar" && !insiste) { fala("Não foi possível salvar. Nada mudou.", () => reabrir(x, true), "Tentar de novo", true); return; }
    mover(x.id, { status: "pending", us: null, quem: null, espera: false }, "Reaberto"); fala(`Chamado ${x.id} voltou para a Entrada.`, volta);
  };

  const selo = (tone, label) => StatusBadge ? <StatusBadge tone={tone} label={label} /> : <b>{label}</b>;
  const andamento = (x) => x.espera ? "Espera a decisão na Jana" : x.quem === "Claude" ? "O Claude está resolvendo" : x.quem === "Equipe" ? "Esperando alguém da equipe pegar" : `${x.quem} está resolvendo`;
  const situacao = (x) => x.status === "triaged" ? selo(x.espera ? "warning" : "info", andamento(x)) : x.status === "closed" ? selo(x.fim === "Resolvido" ? "success" : "neutral", x.fim) : x.sev === "alta" ? selo("danger", "Gravidade alta") : null;
  const marcado = filtrada.find((x) => x.id === escolhido);
  const aberto = marcado || filtrada[0];

  const cont = (st) => base.filter((x) => x.status === st).length;
  const esperando = base.filter((x) => x.espera).length;
  const sub = !base.length ? "Nenhum chamado ainda"
    : [cont("pending") ? `O mais antigo chegou ${idade(base.filter((x) => x.status === "pending").reduce((m, x) => x.at < m ? x.at : m, AGORA))}` : "Tudo que chegou já tem alguém cuidando",
       esperando > 0 && `${esperando} ${esperando === 1 ? "espera" : "esperam"} decisão na Jana`].filter(Boolean).join(" · ");

  if (papel === "sem-acesso") {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle="Sem acesso" />}
        {Vazio && <Vazio variant="no-perm" title="Sua função não lê os chamados."
          description="Os relatos têm o nome de quem escreveu. Quem administra a empresa pode liberar em Usuários e funções." />}
      </div>
    );
  }
  if (estado === "carregando") {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle="Carregando" />}
        <div className="vdc-lista" aria-busy="true">{Skeleton ? <Skeleton variant="row" count={6} /> : <p>Carregando…</p>}</div>
      </div>
    );
  }
  if (estado === "erro" && !refeito) {
    return (
      <div className={cls} data-screen-label="Plataforma · Chamados">
        {PageHeader && <PageHeader title="Chamados" subtitle="Sem conexão com os chamados" />}
        {Vazio && <Vazio variant="error" title="Não foi possível ler os chamados."
          description="Nenhum chamado foi perdido. Tente de novo em alguns segundos." action={<button className="os-btn primary" onClick={() => setRefeito(true)}>Tentar de novo</button>} />}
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

      <div data-contract="abas">
        <window.CliTabs ariaLabel="Situação dos chamados" active={aba} onChange={(k) => { setAba(k); setModulo(""); setBusca(""); setQuantos(POR_VEZ); setEscolhido(null); }}
          tabs={ABAS.map((x) => ({ key: x.key, label: x.label, count: cont(x.key) }))} />
      </div>

      {modulos.length > 1 &&
        <nav className="vdc-filtros" data-contract="filtros" aria-label="Módulo">
          {["", ...modulos].map((m) => (
            <button key={m} className={"vdc-f" + (mod === m ? " active" : "")} aria-pressed={mod === m} onClick={() => { setModulo(m); setQuantos(POR_VEZ); setEscolhido(null); }}>
              {m || "Todos os módulos"}<span className="mono">{m ? daAba.filter((x) => x.modulo === m).length : daAba.length}</span>
            </button>
          ))}
        </nav>}

      {daAba.length > 8 &&
        <input className="vdc-busca" type="search" aria-label="Buscar chamado" placeholder="Buscar por número, texto, empresa ou pessoa" value={busca} onChange={(e) => { setBusca(e.target.value); setQuantos(POR_VEZ); setEscolhido(null); }} />}

      <div data-contract="lista">
        {base.length === 0
          ? (Vazio ? <Vazio variant="first" title="Nenhum chamado ainda."
              description="Quando alguém usar o botão “Reclamar ou sugerir”, o chamado aparece aqui, com a tela em que aconteceu." /> : <p>Nenhum chamado ainda.</p>)
          : termo && filtrada.length === 0
            ? (Vazio ? <Vazio variant="filtered" title="Nenhum chamado com essa busca." action={<button className="os-btn ghost" onClick={() => { setBusca(""); setModulo(""); }}>Limpar busca</button>} /> : <p>Nenhum chamado com essa busca.</p>)
          : filtrada.length === 0
            ? (Vazio ? <Vazio variant="filtered" title={atual.vazio} description={atual.ajuda} /> : <p>{atual.vazio}</p>)
            : <div className={"vdc-caixa" + (marcado ? " aberta" : "")}>
                <ul className="vdc-fila" aria-label="Fila de chamados">
                  {filtrada.slice(0, quantos).map((x) => (
                    <li key={x.id}>
                      <button className={"vdc-item" + (x.status === "closed" ? " fechado" : "")} aria-current={x.id === aberto.id ? "true" : undefined} onClick={() => setEscolhido(x.id)}>
                        <span className="vdc-item-t">{x.texto}</span>
                        <span className="vdc-item-m">{[x.id, x.empresa, idade(x.at)].join(" · ")}</span>
                        <span className="vdc-item-s"><span className="vdc-mod">{x.modulo}</span>{situacao(x)}</span>
                      </button>
                    </li>
                  ))}
                  {filtrada.length > quantos && <li className="vdc-mais"><button className="os-btn ghost" onClick={() => setQuantos((q) => q + POR_VEZ)}>Mostrar mais {Math.min(POR_VEZ, filtrada.length - quantos)}</button></li>}
                </ul>
                <article className="vdc-det" aria-label={`Chamado ${aberto.id}`}>
                  <button className="vdc-btn vdc-voltar" onClick={() => setEscolhido(null)}>Voltar para a fila</button>
                  <header className="vdc-det-h"><h2>Chamado {aberto.id}</h2><span className="vdc-mod">{aberto.modulo}</span>{situacao(aberto)}</header>
                  <p className="vdc-det-t">{aberto.texto}</p>
                  {aberto.status === "closed" && aberto.resposta && <section className="vdc-resp" aria-label="Resposta"><h3>Resposta</h3><p>{aberto.resposta}</p></section>}
                  {podeTriar && <div className="vdc-det-a" data-contract="triagem">
                    {aberto.status === "pending" && <button className="os-btn primary" onClick={() => abrirAcao(aberto, "aceitar")}>Aceitar</button>}
                    {aberto.espera && <button className="os-btn primary" onClick={() => window.abrirCanalDaJana("cham")}>Decidir na Jana</button>}
                    {aberto.status === "triaged" && <button className="os-btn ghost" onClick={() => verNaEquipe(aberto.us)}>Ver na Equipe</button>}
                    {aberto.status === "triaged" && !aberto.espera && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "fechar")}>Concluir</button>}
                    {aberto.status === "pending" && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "fechar")}>Fechar sem fazer</button>}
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
                    <div><dt>Tela em que aconteceu</dt><dd><code>{aberto.vista}</code></dd></div>
                  </dl>
                  <div className="vdc-det-a">
                    <button className="os-btn ghost">Abrir esta tela</button>
                  </div>
                </article>
              </div>}
      </div>

      <p className="vdc-fine">
        A resposta fica guardada no chamado. Quem pediu ainda não recebe aviso.{!podeTriar && " Sua função só consulta."}
      </p>

      {Confirm &&
        <Confirm open={!!triar} title={triar ? (destino === "aceitar" ? `Aceitar o chamado ${triar.id}` : `Concluir o chamado ${triar.id}`) : ""}
          cta={erro && erro.geral ? "Tentar de novo" : destino === "aceitar" ? "Aceitar chamado" : "Concluir chamado"} ctaTone="primary" onClose={() => { if (segura.current) { segura.current = false; return; } setTriar(null); }} onConfirm={aplicar}>
          {triar && <>
            <p className="vdc-modal-m">{destino === "aceitar" ? "Vai para Em andamento e aparece na Equipe com o mesmo número."
              : "A resposta fica no chamado. Dá para reabrir depois."}</p>
            <div className="vdc-modal-f">
              {destino === "aceitar"
                ? <>
                    {Input ? <Input label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} error={erro && erro.campo} help="Toda a equipe vê este título: não escreva nome nem dado do cliente." />
                      : <input aria-label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} />}
                    {[["Claude", "O Claude tenta primeiro"], ["Equipe", "Vai direto para a equipe"]].map(([k, l]) => (
                      <label key={k} className="vdc-motivo"><input type="radio" name="vdc-quem" checked={quem === k} onChange={() => setQuem(k)} /> {l}</label>))}
                  </>
                : <>
                    {["Resolvido", "Duplicado", "Não vamos fazer"].map((m) => (
                      <label key={m} className="vdc-motivo"><input type="radio" name="vdc-motivo" checked={motivo === m} onChange={() => setMotivo(m)} /> {m}</label>))}
                    {Input ? <Input label="Resposta" value={resposta} onChange={(e) => setResposta(e.target.value)} error={erro && erro.campo} help="Diga em uma frase como terminou." />
                      : <input aria-label="Resposta" value={resposta} onChange={(e) => setResposta(e.target.value)} />}
                  </>}
              {erro && erro.geral && <p className="fj-erro" role="alert">{erro.geral}</p>}
            </div>
          </>}
        </Confirm>}

      {aviso && <div className={"vdc-toast fj-aviso" + (aviso.ruim ? " erro" : "")} role={aviso.ruim ? "alert" : "status"}><span>{aviso.t}</span><button className="os-btn ghost" onClick={() => { const f = aviso.faz; setAviso(null); f(); }}>{aviso.rot}</button></div>}
    </div>
  );
}

window.VozDoClientePage = VozDoClientePage;
})();
