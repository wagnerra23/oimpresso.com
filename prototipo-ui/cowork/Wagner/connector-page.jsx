// connector-page.jsx — módulo Conector (API) no app único. Espelha o que existe de UI no
// Modules/Connector do main: Pages/Api/Index.tsx (lista, criar, "Ver quem usa", excluir e as abas
// ?aba=docs|saude|modulo) lido junto de ClientController, StoreOauthClientRequest e InstallController
// (o GET de instalar/atualizar/desinstalar não executa: leva para /modulos, onde se confirma).
// Contrato: governance/design/contracts/connector-api.contract.json. Documentação e saúde vivem em
// connector-api.jsx.
// Views: clients · docs · saude · modulo — todas dentro desta rota, nenhum .html novo.
// DS vivo via acessos-ds.jsx (Kpi · Nota · Confirm · Vazio) + Modal/Input do bundle onde cabe;
// tabela, botões, busca e kebab seguem do shell de propósito.
// Expõe window.ConnectorPage.
(() => {
const { useState, useEffect, useMemo, useRef } = React;
const I = window.I;
const ds = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const ADS = () => window.AcessosDS || {};
const API = () => window.ConnectorApi || {};

const VIEWS = [
  { id:"clients", label:"API clients" },
  { id:"webhooks", label:"Webhooks" },
  { id:"docs", label:"Documentação" },
  { id:"saude", label:"Saúde" },
  { id:"modulo", label:"Módulo" },
];

const seg = (n) => Array.from({ length: n }, () => "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"[Math.floor(Math.random() * 62)]).join("");

// O segredo não vive no estado da tela: o banco guarda hash e a lista nunca o recebe.
// `acessos` são os tokens abertos de usuários DESTE negócio, do uso mais recente ao mais antigo:
// top 5 + contagem do resto (UC-CONN-21). Datas de exemplo relativas a hoje, para não vencerem no arquivo.
// `encerrados` são tokens vencidos ou revogados: quem parou de entrar e por quê.
const quando = (dias, h, m) => {
  const d = new Date(); d.setDate(d.getDate() + dias); d.setHours(h, m, 0, 0);
  return d.toLocaleString("pt-BR", { dateStyle: "short", timeStyle: "short" });
};
const acesso = (nome, uso, vence) => ({ nome, uso: quando(...uso), vence: quando(...vence) });
const CLIENTS0 = [
  { id:3, name:"WR Comercial — balcão Loja Modelo", user:"Renata", criado:"04/02/2026", tokens:11, resto:6, acessos:[
    acesso("Beatriz", [-1, 18, 2], [14, 8, 5]), acesso("Caio", [-1, 17, 40], [14, 8, 11]),
    acesso("Denise", [-1, 16, 25], [13, 9, 0]), acesso("Elias", [-1, 15, 3], [13, 7, 52]),
    acesso("Fabiana", [-1, 14, 47], [12, 8, 30]),
  ] },
  { id:5, name:"Delphi — Oficina Exemplo", user:"Renata", criado:"18/03/2026", tokens:3, resto:0, acessos:[
    acesso("Gustavo", [-1, 17, 55], [9, 7, 30]), acesso("Heloísa", [-1, 11, 20], [8, 10, 15]), acesso("Ivo", [-1, 9, 8], [6, 9, 8]),
  ] },
  { id:7, name:"App do técnico (Android)", user:"Renata", criado:"09/06/2026", tokens:0, resto:0, acessos:[], encerrados:[
    { nome:"Júlia", como:"Venceu", em:quando(-2, 8, 30) }, { nome:"Leandro", como:"Revogado", em:quando(-6, 16, 10) },
  ] },
];

// "Ana, Bruno e mais 3 acessos" — a confirmação de excluir diz QUEM perde o acesso.
const maisAcessos = (n) => `${n} acesso${n > 1 ? "s" : ""}`;
function nomesQuePerdem(acessos, resto) {
  const nomes = [...new Set(acessos.map((a) => a.nome))];
  if (resto > 0) return `${nomes.join(", ")} e mais ${maisAcessos(resto)}`;
  return nomes.length < 2 ? nomes.join("") : `${nomes.slice(0, -1).join(", ")} e ${nomes[nomes.length - 1]}`;
}

// Kebab: delega pro CliKebab (adaptador do Kebab do DS). Eram SEIS cópias
// idênticas deste componente no build; o DS publica um que ainda navega por teclado,
// coisa que nenhuma das seis fazia.
function Kebab({ items }) {
  return <window.CliKebab items={items} label="Ações do client" />;
}

// Segredo NUNCA é exibível depois da criação ([W] 2026-08-19): a tela não tem caminho de leitura.
// O valor continua guardado e válido — o Delphi em campo autentica pra sempre com a credencial dele.
function Segredo() {
  return (
    <span className="cnx-secret">
      <span className="cnx-hash mono">•••• guardado</span>
      <span className="cnx-secret-nota">não é exibível</span>
    </span>
  );
}

// ── Criar client (StoreOauthClientRequest: name obrigatório, até 191 caracteres) ──
function NovoClient({ open, onClose, onSalvar, nomes }) {
  const { Modal } = ds();
  const [nome, setNome] = useState("");
  const [tocado, setTocado] = useState(false);
  const [tentou, setTentou] = useState(false);
  const campoRef = useRef(null);
  useEffect(() => { if (open) { setNome(""); setTocado(false); setTentou(false); } }, [open]);
  if (!open) return null;
  const limpo = nome.trim();
  const erro = limpo.length === 0 ? "O nome do client OAuth é obrigatório."
    : limpo.length > 191 ? "O nome do client não pode ultrapassar 191 caracteres." : null;
  const dup = !erro && nomes.some((n) => n.toLowerCase() === limpo.toLowerCase());
  const mostraErro = !!erro && (tocado || tentou);
  const corpo = (
    <div className="cnx-form" data-contract="novo-client-form">
      <label className="cnx-lbl" htmlFor="cnx-nome">Nome</label>
      <input ref={campoRef} id="cnx-nome" className="dsfa cnx-input" value={nome} maxLength={220} autoFocus
        onChange={(e) => { setNome(e.target.value); setTocado(true); }}
        placeholder="Onde essa credencial vai rodar" required aria-invalid={mostraErro ? "true" : undefined}
        aria-describedby={`cnx-nome-ajuda${mostraErro ? " cnx-nome-erro" : dup ? " cnx-nome-dup" : ""}`}/>
      <p id="cnx-nome-ajuda" className="cnx-help">Use o nome do lugar que consome a API — “WR Comercial — balcão”, “App do técnico”. É o que aparece na lista quando você precisar revogar.</p>
      {mostraErro && <p id="cnx-nome-erro" className="cnx-err" role="alert">{erro}</p>}
      {dup && <p id="cnx-nome-dup" className="cnx-warn-inline">Já existe um client com esse nome. O legado aceita duplicado — depois ninguém sabe qual revogar.</p>}
      <div className="cnx-fixed">
        <div><span className="cnx-fixed-l">Redirecionamento</span><code className="mono">http://localhost</code></div>
        <div><span className="cnx-fixed-l">Tipo</span><span className="cnx-fixed-v">Client de senha</span></div>
      </div>
      <p className="cnx-help">Os dois campos são fixos. No client de senha, o app troca o usuário e a senha do colaborador por um token; não há autorização pelo navegador.</p>
      <p className="cnx-help">Ao salvar, o segredo aparece <b>uma única vez</b>: depois disso nenhuma tela do sistema mostra esse valor — nem para você. A credencial continua valendo no app; o que deixa de existir é o caminho de leitura.</p>
    </div>
  );
  const foot = (
    <>
      <button className="os-btn ghost" onClick={onClose}>Cancelar</button>
      <button className="os-btn primary" onClick={() => { if (erro) { setTentou(true); campoRef.current?.focus(); return; } onSalvar(limpo); onClose(); }}>Salvar</button>
    </>
  );
  if (!Modal) return (
    <>
      <div className="os-drawer-back" onClick={onClose}></div>
      <div className="usr-modal" role="dialog" aria-modal="true" aria-labelledby="cnx-novo-t"><h2 id="cnx-novo-t">Criar API client</h2>{corpo}<div className="usr-modal-f">{foot}</div></div>
    </>
  );
  return <Modal open={open} onClose={onClose} title="Criar API client" footer={foot}>{corpo}</Modal>;
}

// ── Quem usa a credencial (drawer aprovado por [W] em 2026-10-05) ──
function QuemUsa({ client, onClose }) {
  const { Drawer } = ds();
  const A = ADS();
  if (!client) return null;
  const titulo = `Quem usa “${client.name}”`;
  const sub = "Acessos abertos com esta credencial, do uso mais recente ao mais antigo. Excluir o client derruba todos.";
  const corpo = (
    <div className="cnx-quem" data-contract="quem-usa">
      {client.acessos.length > 0 ? (
        <>
          <table className="os-table">
            <thead><tr><th>Colaborador</th><th>Último uso</th><th>Vence em</th></tr></thead>
            <tbody>
              {client.acessos.map((a, i) => (
                <tr key={i}><td className="cnx-quem-n">{a.nome}</td><td className="tabular">{a.uso}</td><td className="tabular">{a.vence}</td></tr>
              ))}
            </tbody>
          </table>
          {client.resto > 0 && <p className="cnx-note">e mais {maisAcessos(client.resto)} aberto{client.resto > 1 ? "s" : ""}, mais antigos.</p>}
        </>
      ) : A.Vazio
        ? <A.Vazio title="Ninguém com acesso aberto" description="Nenhum colaborador deste negócio tem token válido com esta credencial. Excluir não derruba ninguém."/>
        : <div className="mod-empty"><b>Ninguém com acesso aberto</b><p>Excluir não derruba ninguém.</p></div>}
      {client.encerrados?.length > 0 && (
        <section className="cnx-encerrados" data-contract="acessos-encerrados">
          <h3>Acessos encerrados</h3>
          <ul>{client.encerrados.map((a) => (
            <li key={a.nome}><b>{a.nome}</b><span className="mod-badge inactive">{a.como}</span><span className="tabular">{a.em}</span></li>
          ))}</ul>
          <p className="cnx-note">O app recebe “não autenticado” e precisa entrar de novo com usuário e senha.</p>
        </section>
      )}
    </div>
  );
  if (!Drawer) return (
    <>
      <div className="os-drawer-back" onClick={onClose}></div>
      <aside className="os-drawer" role="dialog" aria-modal="true" aria-label={titulo}>
        <h2>{titulo}</h2><p>{sub}</p>{corpo}<button className="os-btn" onClick={onClose}>Fechar</button>
      </aside>
    </>
  );
  return <Drawer open onClose={onClose} title={titulo} subtitle={sub} width={460}>{corpo}</Drawer>;
}

// Linhas fantasma enquanto a lista não chega.
function Carregando() {
  const { Skeleton } = ds();
  return (
    <div className="cnx-carregando" role="status">
      <span className="sr-only">Carregando credenciais…</span>
      {Skeleton ? <Skeleton variant="row" count={3}/> : <p aria-hidden="true">Carregando…</p>}
    </div>
  );
}

function ClientsView({ toast, cenario }) {
  const A = ADS();
  // "Primeira vez" começa sem linhas e segue vivo: o client criado entra na lista e no KPI.
  const comLinhas = cenario === "normal" || cenario === "falha-excluir";
  const podeCriar = comLinhas || cenario === "vazio";
  const [rows, setRows] = useState(comLinhas ? CLIENTS0 : []);
  const [q, setQ] = useState("");
  const [novo, setNovo] = useState(false);
  const [excluir, setExcluir] = useState(null);
  const [quemUsa, setQuemUsa] = useState(null);
  const [criado, setCriado] = useState(null);
  const [naoExcluiu, setNaoExcluiu] = useState(null);
  const buscaRef = useRef(null);

  const dialogoAberto = novo || !!excluir || !!quemUsa;

  useEffect(() => {
    const k = (e) => {
      if (dialogoAberto || e.ctrlKey || e.metaKey || e.altKey) return;
      const digitando = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || e.target.isContentEditable;
      if (e.key === "/" && !digitando) { e.preventDefault(); buscaRef.current?.focus(); }
      if (e.key === "n" && !digitando && podeCriar) { e.preventDefault(); setNovo(true); }
    };
    document.addEventListener("keydown", k);
    return () => document.removeEventListener("keydown", k);
  }, [podeCriar, dialogoAberto]);

  const demo = cenario === "demo";
  const carregando = cenario === "carregando";
  const erroLeitura = cenario === "erro";
  const semLeitura = carregando || erroLeitura;
  const busca = q.trim().toLowerCase();
  const lista = rows.filter((r) => !busca || (r.name + " " + r.id).toLowerCase().includes(busca));
  const tokens = rows.reduce((n, r) => n + r.tokens, 0);

  // Só diz "copiado" quando o navegador confirmou a cópia.
  const copiar = async (txt, msg) => {
    try { await navigator.clipboard.writeText(txt); toast(msg); }
    catch (e) { toast("Não foi possível copiar. Selecione o valor na tela e use Ctrl+C."); }
  };

  const salvar = (nome) => {
    const id = Math.max(1, ...rows.map((r) => r.id)) + 2;
    const s = seg(40);
    setRows((rs) => [...rs, { id, name:nome, user:"Renata", criado:new Date().toLocaleDateString("pt-BR"), tokens:0, resto:0, acessos:[] }]);
    setCriado({ id, name:nome, secret:s });
    toast("API client criado.");
  };

  if (cenario === "sem-permissao") return (
    <div className="cnx-vazio" data-contract="sem-permissao">
      {A.Vazio
        ? <A.Vazio variant="no-perm" title="Você não tem acesso às credenciais de API" description="Só superadmin vê, emite e revoga credencial de app externo."/>
        : <div className="mod-empty"><b>Você não tem acesso às credenciais de API</b></div>}
    </div>
  );

  return (
    <>
      {A.Nota && demo && (
        <div data-contract="aviso-demo"><A.Nota tone="warn" title="Desligado na demonstração">
          Este ambiente é de demonstração: nenhuma credencial é listada e nada pode ser emitido. É a mesma recusa do servidor quando <span className="mono">APP_ENV=demo</span> — segredo de OAuth nunca sai numa base pública.
        </A.Nota></div>
      )}

      {A.Nota && !demo && (
        <div data-contract="aviso-permissao"><A.Nota tone="info" title="Só superadmin emite credencial de API">
          Emitir e revogar acesso de app externo não se delega.
        </A.Nota></div>
      )}

      {A.Kpis && (<div data-contract="kpis">
        <A.Kpis>
          <A.Kpi l="Clients ativos" v={semLeitura ? "—" : rows.length} sub="somente deste negócio"/>
          <A.Kpi l="Tokens ativos em 24 h" v={semLeitura ? "—" : tokens} sub="emitidos pelo Passport" tone="info"/>
          <A.Kpi l="Endpoints publicados" v={API().TOTAL || 0} sub="prefixo connector/api"/>
          <A.Kpi l="Limite por token" v="120" unit="req/min" sub="throttle da API externa"/>
        </A.Kpis></div>
      )}

      <div className="mod-toolbar" data-contract="toolbar">
        <div className="usr-search">
          <I.search size={15}/>
          <input ref={buscaRef} value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar client por nome ou id…" aria-label="Buscar client"/>
          {q && <button className="mod-search-x" onClick={() => setQ("")} aria-label="Limpar busca">×</button>}
        </div>
        <div className="usr-filters">
          <span className="mod-kbd-hint">{podeCriar && <><kbd>n</kbd> novo client · </>}<kbd>/</kbd> buscar</span>
          <button className="os-btn primary" disabled={!podeCriar} title={demo ? "Desligado na demonstração" : undefined} onClick={() => setNovo(true)}>Criar API client</button>
        </div>
      </div>

      {criado && (
        <div className="cnx-novo" data-contract="credencial-criada">
          <div className="cnx-novo-h"><b>Client “{criado.name}” criado</b>
            <button className="cnx-mini" onClick={() => setCriado(null)}>Fechar</button></div>
          <div className="cnx-novo-g">
            <div><span className="cnx-novo-l">client_id</span><code className="mono">{criado.id}</code>
              <button className="cnx-mini" aria-label="Copiar client_id" title="Copiar client_id" onClick={() => copiar(String(criado.id), "client_id copiado.")}><I.copy size={12}/></button></div>
            <div><span className="cnx-novo-l">client_secret</span><code className="mono">{criado.secret}</code>
              <button className="cnx-mini" aria-label="Copiar client_secret" title="Copiar client_secret" onClick={() => copiar(criado.secret, "Segredo copiado.")}><I.copy size={12}/></button></div>
          </div>
          <p className="cnx-warn-inline">Esta é a única vez que o segredo aparece. Copie e guarde no lugar seguro do app: nenhuma tela mostra esse valor de novo — nem para o administrador. Perdeu, emite outra e exclui esta.</p>
        </div>
      )}

      {naoExcluiu && A.Nota && (
        <div data-contract="falha-excluir"><A.Nota tone="danger" title={`“${naoExcluiu.name}” não foi excluído`}>
          O servidor não confirmou a exclusão. O client continua na lista e quem usa esta credencial segue com acesso.
          <div className="cnx-acts">
            <button className="os-btn" onClick={() => { setExcluir(naoExcluiu); setNaoExcluiu(null); }}>Tentar de novo</button>
            <button className="os-btn ghost" onClick={() => setNaoExcluiu(null)}>Fechar</button>
          </div>
        </A.Nota></div>
      )}

      <div className="os-table-wrap" aria-busy={carregando || undefined}>
        {lista.length > 0 && (
        <table className="os-table cnx-clients" data-contract="clients-table">
          <thead><tr>
            <th className="cnx-th-id">ID</th><th>Nome</th><th>Segredo</th>
            <th className="cnx-th-tk">Tokens 24 h</th><th className="cnx-th-cr">Criado</th><th className="cnx-th-act"><span className="sr-only">Ações</span></th>
          </tr></thead>
          <tbody>
            {lista.map((r) => (
              <tr key={r.id}>
                <td className="mono">{r.id}</td>
                <td><div className="cnx-name">{r.name}</div><div className="mod-meta">por {r.user} · redirecionamento http://localhost</div></td>
                <td><Segredo/></td>
                <td className="tabular">{r.tokens > 0 ? r.tokens : <span className="mod-mig-none">—</span>}</td>
                <td className="tabular">{r.criado}</td>
                <td className="mod-td-act">
                  <Kebab items={[
                    { label: "Ver quem usa", action: () => setQuemUsa(r) },
                    { label: "Copiar client_id", action: () => copiar(String(r.id), "client_id copiado.") },
                    { label: "Emitir credencial nova", action: () => { setNovo(true); toast("Emita a nova, ponha no app e só então exclua a antiga."); } },
                    { sep: true },
                    { label: "Excluir client", danger: true, action: () => setExcluir(r) },
                  ]}/>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        )}
        {lista.length === 0 && (
          <div className="cnx-vazio" data-contract="vazio">
            {carregando ? <Carregando/> : erroLeitura ? (
              A.Vazio
                ? <A.Vazio variant="offline" title="Não foi possível ler as credenciais"
                    description="A lista não respondeu. Nada foi alterado: os apps que já têm acesso continuam entrando."
                    action={<button className="os-btn" onClick={() => toast("No protótipo, troque o estado da tela para ver a lista.")}>Tentar de novo</button>}/>
                : <div className="mod-empty"><b>Não foi possível ler as credenciais</b></div>
            ) : demo ? (
              A.Vazio
                ? <A.Vazio variant="no-perm" title="Credenciais desligadas na demonstração"
                    description="Nesta base pública nenhuma credencial de API é listada nem emitida. Em produção, esta é a tela onde o superadmin cria e revoga o acesso dos apps externos."/>
                : <div className="mod-empty"><b>Credenciais desligadas na demonstração</b></div>
            ) : rows.length === 0 ? (
              A.Vazio
                ? <A.Vazio variant="first" title="Nenhuma credencial emitida ainda"
                    description="Um API client é a credencial que um programa de fora usa pra entrar aqui — o WR Comercial no balcão, o aplicativo do técnico, uma planilha que puxa vendas. Cada um recebe o seu, pra você poder cortar um sem derrubar os outros."
                    action={<button className="os-btn primary" onClick={() => setNovo(true)}>Criar o primeiro API client</button>}/>
                : <div className="mod-empty"><b>Nenhuma credencial emitida ainda</b>
                    <button className="os-btn primary" onClick={() => setNovo(true)}>Criar o primeiro API client</button></div>
            ) : (
              A.Vazio
                ? <A.Vazio variant="no-results" title={`Nenhum client casa com “${q}”`}
                    description="A busca cobre nome e id."
                    action={<button className="os-btn" onClick={() => setQ("")}>Limpar busca</button>}/>
                : <div className="mod-empty"><b>Nenhum client casa com “{q}”.</b>
                    <button className="os-btn" onClick={() => setQ("")}>Limpar busca</button></div>
            )}
          </div>
        )}
      </div>

      <NovoClient open={novo} onClose={() => setNovo(false)} onSalvar={salvar} nomes={rows.map((r) => r.name)}/>

      <QuemUsa client={quemUsa} onClose={() => setQuemUsa(null)}/>

      {A.Confirm && (
        <A.Confirm open={!!excluir} title="Excluir este API client?" cta="Excluir client"
          onClose={() => setExcluir(null)}
          onConfirm={() => { if (cenario === "falha-excluir") { setNaoExcluiu(excluir); return; } setRows((rs) => rs.filter((r) => r.id !== excluir.id)); toast(`Client “${excluir.name}” excluído.`); }}>
          <p className="cnx-note">O client <b>{excluir?.name}</b> sai da lista e ninguém mais consegue pedir token novo com ele.</p>
          <p className="cnx-warn-inline" data-contract="confirm-quem-perde">{excluir?.acessos.length > 0
            ? `Perdem o acesso na hora: ${nomesQuePerdem(excluir.acessos, excluir.resto)}. A exclusão revoga os tokens junto.`
            : "Ninguém deste negócio tem acesso aberto com esta credencial — os tokens que existirem são revogados junto."}</p>
        </A.Confirm>
      )}

    </>
  );
}

// ── Módulo: estado medido; instalar, atualizar e desinstalar moram em /modulos ──
// O GET /connector/install[/update|/uninstall] não executa nada: redireciona para /modulos, onde o
// diálogo mostra o aviso do módulo e a ação roda no POST. Esta aba só leva até lá.
function ModuloView({ cenario }) {
  const A = ADS();
  const instalado = cenario !== "nao-instalado";
  const irParaModulos = () => (window.__go || window.__selectRoute)?.("modulos");
  return (
    <>
      {A.Nota && (
        <A.Nota tone="warn" title="Instalar e atualizar têm um passo extra">
          Depois das migrações o instalador roda <span className="mono">passport:install --force</span>, que regera as chaves de OAuth da plataforma: todo app externo, inclusive o WR Comercial, precisa autenticar de novo. A confirmação é feita na tela Módulos; daqui nada é executado.
        </A.Nota>
      )}
      <div className="cnx-cards">
        <section className="cnx-card" data-contract="modulo-estado">
          <h3>Estado</h3>
          <dl className="cnx-dl">
            <div><dt>Módulo</dt><dd className="mono">Connector · connector</dd></div>
            <div><dt>Versão</dt><dd className="mono">2.0</dd></div>
            <div><dt>Migrações</dt><dd className="mono">2</dd></div>
            <div><dt>Situação</dt><dd><span className={`mod-badge ${instalado ? "active" : "inactive"}`}>{instalado ? "Instalado" : "Não instalado"}</span></dd></div>
            <div><dt>Endpoints</dt><dd className="mono">{API().TOTAL || 0}</dd></div>
            <div><dt>Área</dt><dd>Integrações</dd></div>
          </dl>
          <div className="cnx-acts">
            {instalado
              ? <>
                  <button className="os-btn" onClick={irParaModulos}>Atualizar</button>
                  <button className="os-btn danger" onClick={irParaModulos}>Desinstalar</button>
                </>
              : <button className="os-btn primary" onClick={irParaModulos}>Instalar</button>}
          </div>
          <p className="cnx-note">Os botões abrem a tela Módulos, onde a confirmação acontece.</p>
        </section>
        <section className="cnx-card">
          <h3>Onde o módulo aparece</h3>
          <ul className="cnx-ul">
            <li><b>API clients</b> — a lista desta tela, o único CRUD com interface no módulo.</li>
            <li><b>Documentação</b> — no legado, um link para <span className="mono">/docs</span>; aqui o catálogo é lido do arquivo de rotas.</li>
            <li><b>Pacote de assinatura</b> — <span className="mono">connector_module</span> é item de pacote no superadmin: sem ele, o negócio não vê o menu.</li>
            <li><b>Rotina diária</b> — <span className="mono">connector:health</span> às 06:15, com os três checks da aba Saúde.</li>
            <li><b>Chaves do Passport</b> — regenerar é operação de servidor (<span className="mono">passport:install --force</span>), fora do painel: derruba todo app externo, em todos os negócios.</li>
            <li><b>Segredo não se lê</b> — decisão de [W]: ninguém consulta segredo de client, nem o administrador. Aparece uma vez na criação; perdido, emite-se outro. O valor continua guardado e válido — credencial em campo não para de autenticar.</li>
          </ul>
        </section>
      </div>
    </>
  );
}

// Estados que o protótipo mostra em cada aba (afordância de protótipo, não vai para a tela viva).
const CENARIOS = {
  webhooks: [
    { id:"normal", label:"Com destinos" },
    { id:"vazio", label:"Primeira vez" },
    { id:"demo", label:"Demonstração" },
  ],
  clients: [
    { id:"normal", label:"Com credenciais" },
    { id:"vazio", label:"Primeira vez" },
    { id:"demo", label:"Demonstração" },
    { id:"carregando", label:"Carregando" },
    { id:"erro", label:"Erro de leitura" },
    { id:"sem-permissao", label:"Sem permissão" },
    { id:"falha-excluir", label:"Falha ao excluir" },
  ],
  saude: [
    { id:"normal", label:"Não medido" },
    { id:"alerta", label:"Com alerta" },
    { id:"sem-execucao", label:"Sem execução" },
  ],
  modulo: [
    { id:"normal", label:"Instalado" },
    { id:"nao-instalado", label:"Não instalado" },
  ],
};

// O escopo muda por aba: a lista de clients é do negócio; saúde e instalação valem para a plataforma.
const ESCOPO = { clients: "este negócio", webhooks: "este negócio", saude: "todos os negócios", modulo: "todos os negócios" };

function ConnectorPage({ view = "clients" }) {
  const [aba, setAba] = useState(view);
  const [cenarios, setCenarios] = useState({});
  const cenario = cenarios[aba] || "normal";
  useEffect(() => setAba(view), [view]);
  const [toast, setToast] = useState(null);
  useEffect(() => {
    if (!toast) return;
    const t = setTimeout(() => setToast(null), 2600);
    return () => clearTimeout(t);
  }, [toast]);
  const A = API();
  const { PageHeader } = ds();
  const ROTA = { clients: "connector", webhooks: "conn-webhooks", docs: "conn-docs", saude: "conn-saude", modulo: "conn-modulo" };
  const sub = `${A.TOTAL || 0} endpoints · OAuth do Passport · 120 req/min por token`;
  const acoes = <>
    {CENARIOS[aba] && (
      <label className="cnx-estado">Estado da tela
        <select value={cenario} onChange={(e) => { const c = e.target.value; setCenarios((s) => ({ ...s, [aba]: c })); }}>
          {CENARIOS[aba].map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
        </select>
      </label>
    )}
    <span className="mod-scope">superadmin{ESCOPO[aba] ? ` · ${ESCOPO[aba]}` : ""}</span>
  </>;

  return (
    <div className="os-page cnx-page" data-screen-label={`Conector · ${VIEWS.find((v) => v.id === aba)?.label || aba}`}>
      <div data-contract="page-header">
        {PageHeader
          ? <div className="oi-ph" style={{ padding: "0 24px" }}><PageHeader title="Conector (API)" subtitle={sub} actions={acoes} /></div>
          : <header className="os-page-h"><div className="os-page-h-l"><h1>Conector (API)</h1><p className="tabular">{sub}</p></div><div className="os-page-h-r">{acoes}</div></header>}
      </div>

      <window.CliTabs className="cnx-tabs" dataContract="tabs" ariaLabel="Telas do conector" pad={24}
        active={aba} onChange={(k) => { setAba(k); if (ROTA[k] && ROTA[k] !== ROTA[view]) (window.__go || window.__selectRoute)?.(ROTA[k]); }}
        tabs={VIEWS.map((v) => ({ key: v.id, label: v.label }))} />

      <div className="cnx-body">
        {aba === "clients" && <ClientsView key={cenario} toast={setToast} cenario={cenario}/>}
        {aba === "webhooks" && window.ConnectorWebhooks && <window.ConnectorWebhooks.View key={cenario} toast={setToast} cenario={cenario}/>}
        {aba === "docs" && A.DocsView && <A.DocsView/>}
        {aba === "saude" && A.SaudeView && <A.SaudeView cenario={cenario}/>}
        {aba === "modulo" && <ModuloView cenario={cenario}/>}
      </div>

      <div role="status" aria-live="polite">{toast && <div className="mod-toast">{toast}</div>}</div>
    </div>
  );
}

window.ConnectorPage = ConnectorPage;
})();
