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
// Título proposto quando a Jana não sugeriu um: só o tipo e a tela, nunca o texto do cliente.
const sugere = (x) => x.tipo === "elogio" ? "" : `${x.tipo === "sugestão" ? "Avaliar a sugestão sobre" : "Corrigir o problema em"} ${x.tela || x.modulo}`;
const SEV = { alta: { t: "danger", l: "Alta" }, "média": { t: "warning", l: "Média" }, baixa: { t: "neutral", l: "Baixa" } };

function VozDoClientePage({ estado = "dados", papel = "produto", dense = false }) {
  const { PageHeader, StatusBadge, Skeleton, Input } = DS();
  const { Vazio, Confirm } = A();
  const [aba, setAba] = useState(() => (window.CHAMADOS.lista.find((x) => x.id === window.__chamadoAbrir) || { status: "pending" }).status);
  const [modulo, setModulo] = useState("");
  const [lista, setLista] = useState(window.CHAMADOS.lista);
  const [escolhido, setEscolhido] = useState(() => { const id = window.__chamadoAbrir || null; delete window.__chamadoAbrir; return id; });
  const [triar, setTriar] = useState(null);
  const [titulo, setTitulo] = useState("");
  const [motivo, setMotivo] = useState("Resolvido");
  const [resposta, setResposta] = useState("");
  const [quem, setQuem] = useState("Equipe");
  const [modCerto, setModCerto] = useState("");
  const [igual, setIgual] = useState("");
  const [destino, setDestino] = useState("aceitar");
  const [aviso, setAviso] = useState(null);
  const [erro, setErro] = useState(null);
  const [busca, setBusca] = useState("");
  const [quantos, setQuantos] = useState(POR_VEZ);
  const [refeito, setRefeito] = useState(false);
  const segura = useRef(false), relogio = useRef(null);
  useEffect(() => { setRefeito(false); }, [estado]);
  useEffect(() => { const f = () => setLista(window.CHAMADOS.lista); window.addEventListener("oi:chamados", f); return () => window.removeEventListener("oi:chamados", f); }, []);

  const base = estado === "vazio" ? [] : estado === "muitos" ? [...lista, ...MUITOS] : lista;
  const daAba = base.filter((x) => x.status === aba);
  if (aba === "pending") daAba.sort((a, b) => (b.sev === "alta") - (a.sev === "alta")); // quem não consegue trabalhar vem primeiro
  const modulos = [...new Set(daAba.map((x) => x.modulo))].sort((a, b) => a.localeCompare(b, "pt-BR"));
  const mod = modulos.includes(modulo) ? modulo : "";
  const doModulo = mod ? daAba.filter((x) => x.modulo === mod) : daAba;
  const termo = semAcento(busca.trim());
  const filtrada = termo ? doModulo.filter((x) => semAcento([x.id, x.texto, x.empresa, x.autor].join(" ")).includes(termo)) : doModulo;
  const atual = ABAS.find((x) => x.key === aba);
  const podeTriar = papel === "produto";
  const cls = "os-page vdc-page" + (dense ? " dense" : "");

  const fala = (t, faz, rot = "Desfazer", ruim) => { clearTimeout(relogio.current); setAviso({ t, faz, rot, ruim }); relogio.current = setTimeout(() => setAviso(null), ruim ? 15000 : 8000); };
  const volta = (x) => { window.CHAMADOS.lista = window.CHAMADOS.lista.map((y) => y.id === x.id ? x : y); }; // só o chamado mexido: o que chegou depois fica
  const mover = (id, muda, t) => {
    window.CHAMADOS.lista = window.CHAMADOS.lista.map((x) => x.id !== id ? x : { ...x, ...muda, hist: [{ t, q: "Wagner", at: AGORA }, ...(x.hist || [])] }); // a Equipe e quem relatou leem a mesma lista
  };
  const abrirAcao = (x, qual) => { setTriar(x); setDestino(qual); setTitulo(x.sugestao || sugere(x)); setResposta(x.tipo === "elogio" ? "Obrigado! A equipe toda leu." : ""); setQuem("Equipe"); setMotivo(x.tipo === "elogio" ? "Respondido" : x.status === "pending" ? "Não vamos fazer" : "Resolvido"); setModCerto(x.modulo); setIgual(""); setErro(null); };
  const repetido = destino === "fechar" && motivo === "Duplicado";
  const aplicar = () => {
    const falta = destino === "aceitar" ? !titulo.trim() && "Escreva o que precisa ser feito." : repetido ? !igual && "Escolha o chamado que já existe." : !resposta.trim() && (destino === "perguntar" ? "Escreva a pergunta." : "Escreva a resposta.");
    if (falta) { segura.current = true; setErro({ campo: falta }); return; }
    if (estado === "falha ao salvar" && !(erro && erro.geral)) { segura.current = true; setErro({ geral: "Não foi possível salvar. O que você escreveu continua aqui." }); return; }
    if (destino === "aceitar") {
      mover(triar.id, { status: "triaged", us: `CHAM-${triar.id}`, titulo: titulo.trim(), quem, modulo: modCerto, respondeu: false, espera: false }, `Aceito, com ${quem === "Claude" ? "o Claude" : "a equipe"}`);
      fala(`O chamado ${triar.id} foi para Em andamento e para a Equipe, com o mesmo número.`, () => volta(triar));
    } else if (destino === "perguntar") {
      mover(triar.id, { aguardando: true, respondeu: false, conversa: [...(triar.conversa || []), { eq: true, t: resposta.trim() }] }, "Pergunta enviada");
      fala(`${triar.autor} recebe a pergunta aqui no sistema.`, () => volta(triar));
    } else if (repetido) {
      mover(triar.id, { status: "closed", fim: "Duplicado", igual: +igual, juntou: false, resposta: "Já estamos cuidando disso. Quando terminar, a resposta chega aqui.", lida: false, aguardando: false }, `Junto com o chamado ${igual}`);
      fala(`Chamado ${triar.id} junto com o ${igual}. Os dois recebem a mesma resposta.`, () => volta(triar));
    } else { mover(triar.id, { status: "closed", fim: motivo, resposta: resposta.trim(), espera: false, lida: false, aguardando: false, respondeu: false }, `Fechado: ${motivo.toLowerCase()}`); fala(`Chamado ${triar.id} concluído.` + (triar.autor ? ` ${triar.autor} recebe a resposta.` : ""), () => volta(triar)); }
    setTriar(null);
  };
  const reabrir = (x, insiste) => {
    if (estado === "falha ao salvar" && !insiste) { fala("Não foi possível salvar. Nada mudou.", () => reabrir(x, true), "Tentar de novo", true); return; }
    mover(x.id, { status: "pending", us: null, quem: null, espera: false, resposta: null, lida: false, igual: null, juntou: false }, "Reaberto"); fala(`Chamado ${x.id} voltou para a Entrada.`, () => volta(x));
  };

  const selo = (tone, label) => StatusBadge ? <StatusBadge tone={tone} label={label} /> : <b>{label}</b>;
  const andamento = (x) => x.espera ? "Espera a decisão na Jana" : x.quem === "Claude" ? (x.comecou ? "O Claude está resolvendo" : "Na fila do Claude") : x.quem === "Equipe" ? "Esperando alguém da equipe pegar" : `${x.quem} está resolvendo`;
  const situacao = (x) => x.status !== "closed" && x.aguardando ? selo("neutral", "Esperando quem relatou") : x.status !== "closed" && x.respondeu ? selo("info", "Quem relatou respondeu") : x.status === "triaged" ? selo(x.espera ? "warning" : "info", andamento(x)) : x.status === "closed" ? selo(["Resolvido", "Respondido", "Era uma dúvida"].includes(x.fim) ? "success" : "neutral", x.fim) : x.sev === "alta" ? selo("danger", "Gravidade alta") : null;
  const tipo = (x) => x.tipo && x.tipo !== "problema" ? <span className="vdc-mod">{x.tipo === "elogio" ? "Elogio" : "Sugestão"}</span> : null;
  const marcado = filtrada.find((x) => x.id === escolhido);
  const aberto = marcado || filtrada[0];

  const cont = (st) => base.filter((x) => x.status === st).length;
  const esperando = base.filter((x) => x.espera).length;
  const sub = !base.length ? "Nenhum chamado ainda"
    : [cont("pending") ? `O mais antigo chegou ${idade(base.filter((x) => x.status === "pending").reduce((m, x) => x.at < m ? x.at : m, AGORA))}` : "Tudo que chegou já foi aceito",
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
                        <span className="vdc-item-s"><span className="vdc-mod">{x.modulo}</span>{tipo(x)}{situacao(x)}</span>
                      </button>
                    </li>
                  ))}
                  {filtrada.length > quantos && <li className="vdc-mais"><button className="os-btn ghost" onClick={() => setQuantos((q) => q + POR_VEZ)}>Mostrar mais {Math.min(POR_VEZ, filtrada.length - quantos)}</button></li>}
                </ul>
                <article className="vdc-det" aria-label={`Chamado ${aberto.id}`}>
                  <button className="vdc-btn vdc-voltar" onClick={() => setEscolhido(null)}>Voltar para a fila</button>
                  <header className="vdc-det-h"><h2>Chamado {aberto.id}</h2><span className="vdc-mod">{aberto.modulo}</span>{tipo(aberto)}{situacao(aberto)}</header>
                  <p className="vdc-det-t">{aberto.texto}</p>
                  {aberto.volta && aberto.status !== "closed" && <section className="vdc-resp" aria-label="Ainda não resolveu"><h3>Quem relatou diz que ainda não resolveu</h3><p>{aberto.volta}</p></section>}
                  {aberto.status === "closed" && aberto.resposta && <section className="vdc-resp" aria-label="Resposta"><h3>Resposta</h3><p>{aberto.resposta}</p></section>}
                  <window.FotosDoChamado x={aberto} />
                  {!!aberto.conversa?.length && <section className="vdc-resp" aria-label="Perguntas e respostas">{aberto.conversa.map((c, i) => <p key={i}><b>{c.eq ? "Equipe" : aberto.autor}:</b> {c.t}</p>)}</section>}
                  {podeTriar && <div className="vdc-det-a" data-contract="triagem">
                    {aberto.status === "pending" && (aberto.tipo === "elogio" ? <button className="os-btn primary" onClick={() => abrirAcao(aberto, "fechar")}>Responder</button> : <button className="os-btn primary" onClick={() => abrirAcao(aberto, "aceitar")}>Aceitar</button>)}
                    {aberto.espera && <button className="os-btn primary" onClick={() => window.abrirCanalDaJana("cham")}>Decidir na Jana</button>}
                    {aberto.status === "triaged" && <button className="os-btn ghost" onClick={() => verNaEquipe(aberto.us)}>Ver na Equipe</button>}
                    {aberto.status !== "closed" && !aberto.espera && !aberto.aguardando && aberto.autor && aberto.tipo !== "elogio" && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "perguntar")}>Perguntar</button>}
                    {aberto.status === "triaged" && !aberto.espera && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "fechar")}>Concluir</button>}
                    {aberto.status === "pending" && aberto.tipo !== "elogio" && <button className="os-btn ghost" onClick={() => abrirAcao(aberto, "fechar")}>Fechar sem fazer</button>}
                    {aberto.status === "closed" && <button className="os-btn ghost" onClick={() => reabrir(aberto)}>Reabrir</button>}
                  </div>}
                  {!!aberto.hist?.length && <ol className="vdc-hist" aria-label="Histórico">
                    {aberto.hist.map((h, i) => <li key={i}>{h.t}<small>{h.q} · {dt(h.at)}</small></li>)}
                  </ol>}
                  <dl className="vdc-dados">
                    <div><dt>Empresa</dt><dd>{aberto.empresa}</dd></div>
                    <div><dt>Quem relatou</dt><dd>{aberto.autor || "—"}</dd></div>
                    {aberto.doc && <div><dt>Pedido, OS ou nota</dt><dd>{aberto.doc}</dd></div>}
                    <div><dt>Quando</dt><dd>{dt(aberto.at)} · {idade(aberto.at)}</dd></div>
                    {SEV[aberto.sev] && <div><dt>Gravidade</dt><dd>{selo(SEV[aberto.sev].t, SEV[aberto.sev].l)}</dd></div>}
                    <div><dt>Tela em que aconteceu</dt><dd>{aberto.tela || aberto.vista}</dd></div>
                  </dl>
                  <div className="vdc-det-a">
                    <button className="os-btn ghost" disabled={!aberto.rota} onClick={() => window.__go(aberto.rota)}>Abrir esta tela</button>
                  </div>
                </article>
              </div>}
      </div>

      <p className="vdc-fine">
        Ao concluir, quem relatou recebe a resposta aqui no sistema, em “Meus chamados”.{!podeTriar && " Sua função só consulta."}
      </p>

      {Confirm &&
        <Confirm open={!!triar} title={triar ? (destino === "aceitar" ? `Aceitar o chamado ${triar.id}` : destino === "perguntar" ? `Perguntar sobre o chamado ${triar.id}` : triar.tipo === "elogio" ? `Responder o chamado ${triar.id}` : `Concluir o chamado ${triar.id}`) : ""}
          cta={erro && erro.geral ? "Tentar de novo" : destino === "aceitar" ? "Aceitar chamado" : destino === "perguntar" ? "Enviar pergunta" : triar && triar.tipo === "elogio" ? "Enviar resposta" : "Concluir chamado"} ctaTone="primary" onClose={() => { if (segura.current) { segura.current = false; return; } setTriar(null); }} onConfirm={aplicar}>
          {triar && <>
            <p className="vdc-modal-m">{destino === "aceitar" ? "Vai para Em andamento e aparece na Equipe com o mesmo número."
              : destino === "perguntar" ? `${triar.autor} responde aqui no sistema, em “Meus chamados”. O chamado continua onde está.`
              : repetido ? "Quando o outro terminar, quem relatou este recebe a mesma resposta."
              : triar.autor ? `${triar.autor} recebe esta resposta aqui no sistema. Dá para reabrir depois.` : "O relato veio sem nome: a resposta fica só no chamado."}</p>
            <div className="vdc-modal-f">
              {destino === "aceitar"
                ? <>
                    {Input ? <Input label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} error={erro && erro.campo} help="Título sugerido: confira e mude se precisar. Toda a equipe vê, então não escreva nome nem dado do cliente." />
                      : <input aria-label="O que precisa ser feito" value={titulo} onChange={(e) => setTitulo(e.target.value)} />}
                    {[["Equipe", "Vai direto para a equipe"], ["Claude", "O Claude tenta primeiro"]].map(([k, l]) => (
                      <label key={k} className="vdc-motivo"><input type="radio" name="vdc-quem" checked={quem === k} onChange={() => setQuem(k)} /> {l}</label>))}
                    <label className="fj-campo"><span>Módulo</span><select value={modCerto} onChange={(e) => setModCerto(e.target.value)}>{[...new Set([...lista.map((x) => x.modulo), triar.modulo])].sort((a, b) => a.localeCompare(b, "pt-BR")).map((m) => <option key={m}>{m}</option>)}</select></label>
                  </>
                : <>
                    {destino === "fechar" && triar.tipo !== "elogio" && ["Resolvido", "Era uma dúvida", "Duplicado", "Não vamos fazer"].map((m) => (
                      <label key={m} className="vdc-motivo"><input type="radio" name="vdc-motivo" checked={motivo === m} onChange={() => setMotivo(m)} /> {m}</label>))}
                    {repetido ? <label className="fj-campo"><span>É igual a qual chamado?</span><select value={igual} aria-invalid={!!(erro && erro.campo)} onChange={(e) => { setIgual(e.target.value); setErro(null); }}><option value="">Escolha</option>{lista.filter((x) => x.id !== triar.id && x.status !== "closed").map((x) => <option key={x.id} value={x.id}>{x.id} · {x.texto.slice(0, 60)}</option>)}</select>{erro && erro.campo && <span className="fj-erro" role="alert">{erro.campo}</span>}</label>
                      : Input ? <Input label={destino === "perguntar" ? "Pergunta" : "Resposta"} value={resposta} onChange={(e) => setResposta(e.target.value)} error={erro && erro.campo} help={destino === "perguntar" ? "Uma pergunta por vez ajuda a pessoa a responder." : "Diga em uma frase como terminou."} />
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
