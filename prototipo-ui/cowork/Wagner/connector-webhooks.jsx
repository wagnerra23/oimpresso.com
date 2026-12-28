// connector-webhooks.jsx — aba Webhooks do Conector (US-CONN-021, lote 5 da auditoria, 2026-12-22).
// A empresa cadastra um endereço https e o sistema avisa esse endereço quando uma venda é finalizada.
// Backend já no main: WebhookDestino · WebhookEntrega · EnviarWebhookSaidaJob (5 tentativas, HMAC).
// Regras herdadas da aba API clients: só superadmin, segredo aparece uma única vez, sem rotação.
// Classes de connector-page.css; nada de CSS novo. Expõe window.ConnectorWebhooks.View.
(() => {
const { useState } = React;
const I = window.I;
const ds = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
const ADS = () => window.AcessosDS || {};

// o que cada destino pode ser avisado; a tela só oferece o que a versão instalada emite
const EVENTOS = [
  { id:"venda", nome:"Venda finalizada", vai:"Número, data, total e situação do pagamento" },
  { id:"conversa", nome:"Conversa do atendimento mudou", vai:"O que mudou, a situação e o código da conversa" },
];
const nomes = (ids) => EVENTOS.filter((e) => ids.includes(e.id)).map((e) => e.nome).join(", ");

const DESTINOS0 = [
  { id:1, avisa:["venda","conversa"], url:"https://erp.loja.example/avisos/venda", ativo:true, criado:"02/12/2026", ultima:"22/12/2026 09:14" },
  { id:2, avisa:["venda"], url:"https://planilha.contador.example/hook", ativo:true, criado:"10/12/2026", ultima:"22/12/2026 09:14" },
  { id:3, avisa:["venda"], url:"https://antigo.example/webhook", ativo:false, criado:"04/11/2026", ultima:"30/11/2026 17:40" },
];

// situação em palavras; o código HTTP vai no detalhe, para quem dá suporte
const ENTREGAS0 = [
  { id:9, quando:"22/12/2026 09:14", o:"Venda 1042 finalizada", destino:1, sit:"ok", det:"HTTP 200 em 0,3 s", tent:1 },
  { id:8, quando:"22/12/2026 09:14", o:"Venda 1042 finalizada", destino:2, sit:"espera", det:"HTTP 503 · tenta de novo sozinho", tent:2 },
  { id:7, quando:"21/12/2026 18:02", o:"Venda 1041 finalizada", destino:1, sit:"ok", det:"HTTP 200 em 0,4 s", tent:1 },
  { id:6, quando:"21/12/2026 18:02", o:"Venda 1041 finalizada", destino:2, sit:"falhou", det:"Sem resposta do endereço", tent:5 },
];
const SIT = { ok:["Entregue","active"], espera:["Aguardando","inactive"], falhou:["Não entregue","errored"] };

const segredoNovo = () => Array.from({ length: 40 }, () => "abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789"[Math.floor(Math.random() * 56)]).join("");

// As mensagens são as do ValidadorUrlDestino. Aqui só o que dá para ver sem consultar o DNS.
function erroDaUrl(v) {
  let u;
  try { u = new URL(v); } catch (e) { return "Use um endereço completo que comece com https://"; }
  if (u.protocol !== "https:") return "Use um endereço completo que comece com https://";
  if (/^(localhost|127\.|10\.|192\.168\.|169\.254\.|\[)/.test(u.hostname)) return "Esse endereço aponta para uma rede interna.";
  return null;
}

function NovoDestino({ open, onClose, onSalvar, urls }) {
  const { Modal } = ds();
  const [url, setUrl] = useState("");
  const [tentou, setTentou] = useState(false);
  const [avisa, setAvisa] = useState(["venda"]);
  if (!open) return null;
  const v = url.trim();
  const erro = erroDaUrl(v) || (urls.includes(v) ? "Esse endereço já está cadastrado e ativo." : null);
  const semEvento = avisa.length === 0 ? "Escolha pelo menos um aviso." : null;
  const corpo = (
    <div className="cnx-form" data-contract="webhook-form">
      <label className="cnx-lbl" htmlFor="cnx-wh-url">Endereço que recebe o aviso</label>
      <input id="cnx-wh-url" className="dsfa cnx-input" value={url} maxLength={500} autoFocus inputMode="url"
        onChange={(e) => setUrl(e.target.value)} placeholder="https://sistema.exemplo.com.br/avisos"
        aria-invalid={tentou && erro ? "true" : undefined}/>
      {tentou && erro
        ? <p className="cnx-err">{erro}</p>
        : <p className="cnx-help">Quem cuida do outro sistema informa esse endereço. Precisa começar com https:// e estar na internet.</p>}
      <fieldset className="cnx-fixed" style={{ border:0, padding:0 }}>
        <legend className="cnx-lbl">Avisa quando</legend>
        {EVENTOS.map((e) => (
          <label key={e.id} style={{ display:"block" }}>
            <input type="checkbox" checked={avisa.includes(e.id)} onChange={(x) => setAvisa(x.target.checked ? [...avisa, e.id] : avisa.filter((i) => i !== e.id))}/> {e.nome}
            <span className="cnx-help" style={{ display:"block" }}>Vai no aviso: {e.vai}</span>
          </label>))}
      </fieldset>
      {tentou && semEvento && <p className="cnx-err">{semEvento}</p>}
      <p className="cnx-help">Nome, telefone e documento do cliente não vão no aviso.</p>
    </div>
  );
  const foot = (
    <>
      <button className="os-btn ghost" onClick={onClose}>Cancelar</button>
      <button className="os-btn primary" onClick={() => { if (erro || semEvento) { setTentou(true); return; } onSalvar(v, avisa); }}>Cadastrar</button>
    </>
  );
  if (!Modal) return (
    <><div className="os-drawer-back" onClick={onClose}></div>
      <div className="usr-modal"><h2>Cadastrar destino</h2>{corpo}<div className="usr-modal-f">{foot}</div></div></>
  );
  return <Modal open={open} onClose={onClose} title="Cadastrar destino" footer={foot}>{corpo}</Modal>;
}

function View({ toast, cenario }) {
  const A = ADS();
  const [rows, setRows] = useState(DESTINOS0);
  const [novo, setNovo] = useState(false);
  const [desativar, setDesativar] = useState(null);
  const [criado, setCriado] = useState(null);
  const demo = cenario === "demo";
  const [zerado, setZerado] = useState(cenario === "vazio");
  const lista = demo || zerado ? [] : rows;
  const entregas = demo || zerado ? [] : ENTREGAS0;
  const urlDe = (id) => rows.find((r) => r.id === id)?.url;
  const copiar = (t) => { try { navigator.clipboard?.writeText(t); } catch (e) {} toast("Segredo copiado."); };

  const salvar = (url, avisa) => {
    const base = zerado ? [] : rows;
    const id = Math.max(0, ...base.map((r) => r.id)) + 1;
    setRows([{ id, avisa, url, ativo:true, criado:new Date().toLocaleDateString("pt-BR"), ultima:null }, ...base]);
    setZerado(false); setNovo(false); setCriado({ url, segredo: segredoNovo() });
    toast("Destino cadastrado.");
  };
  const botao = <button className="os-btn primary" disabled={demo} onClick={() => setNovo(true)}>Cadastrar destino</button>;

  return (
    <>
      {criado && (
        <div className="cnx-novo" data-contract="webhook-segredo" style={{ marginTop: 16 }}>
          <div className="cnx-novo-h"><b>Destino cadastrado: {criado.url}</b>
            <button className="cnx-mini" onClick={() => setCriado(null)}>Fechar</button></div>
          <div className="cnx-novo-g">
            <div><span className="cnx-novo-l">Segredo</span><code className="mono">{criado.segredo}</code>
              <button className="cnx-mini" aria-label="Copiar segredo" onClick={() => copiar(criado.segredo)}><I.copy size={12}/></button></div>
          </div>
          <p className="cnx-warn-inline">Esta é a única vez que o segredo aparece. Entregue a quem cuida do outro sistema: é com ele que se confere que o aviso veio mesmo daqui. Perdeu? Desative este destino e cadastre outro.</p>
        </div>
      )}

      {lista.length === 0 ? (
        <div className="cnx-vazio" data-contract="webhook-vazio">
          {A.Vazio && (demo
            ? <A.Vazio variant="no-perm" title="Webhooks desligados na demonstração" description="Neste ambiente nenhum destino é listado nem cadastrado."/>
            : <A.Vazio variant="first" title="Nenhum destino cadastrado"
                description="Cadastre o endereço de outro sistema para ele ser avisado assim que algo acontecer aqui, sem ficar consultando a API." action={botao}/>)}
        </div>
      ) : (
        <>
          <section className="cnx-group" data-contract="webhook-destinos">
            <header className="cnx-group-h" style={{ display:"flex", alignItems:"flex-start", justifyContent:"space-between", gap:16 }}>
              <div><h3>Destinos<span className="cnx-group-n mono">{lista.length}</span></h3>
                <p>Outros sistemas que são avisados quando algo acontece aqui.</p></div>
              {botao}
            </header>
            <div className="os-table-wrap" style={{ padding:0 }}>
              <table className="os-table cnx-clients">
                <thead><tr><th>Endereço</th><th>Avisa quando</th><th>Situação</th><th>Último aviso</th><th className="cnx-th-cr">Criado</th><th className="cnx-th-act"></th></tr></thead>
                <tbody>{lista.map((r) => (
                  <tr key={r.id}>
                    <td className="mono" style={{ wordBreak:"break-all" }}>{r.url}</td>
                    <td>{nomes(r.avisa)}</td>
                    <td><span className={`mod-badge ${r.ativo ? "active" : "inactive"}`}>{r.ativo ? "Ativo" : "Desativado"}</span></td>
                    <td className="tabular">{r.ultima || "Nenhum ainda"}</td>
                    <td className="tabular">{r.criado}</td>
                    <td className="mod-td-act">{r.ativo && <window.CliKebab label={`Ações do destino ${r.url}`} items={[
                      { label:"Desativar destino", danger:true, action: () => setDesativar(r) },
                    ]}/>}</td>
                  </tr>))}</tbody>
              </table>
            </div>
          </section>

          <section className="cnx-group" data-contract="webhook-entregas">
            <header className="cnx-group-h"><h3>Últimos avisos</h3>
              <p>Os 20 mais recentes. Quando o outro sistema não responde, o envio é repetido até 5 vezes, em cerca de uma hora e meia.</p></header>
            {entregas.length === 0
              ? <p className="cnx-note">Nenhum aviso enviado ainda. O primeiro sai na próxima vez que algo escolhido acontecer.</p>
              : <div className="os-table-wrap" style={{ padding:0 }}>
                  <table className="os-table cnx-table">
                    <thead><tr><th>Quando</th><th>Aviso</th><th>Destino</th><th>Resultado</th><th>Tentativas</th></tr></thead>
                    <tbody>{entregas.map((e) => (
                      <tr key={e.id}>
                        <td className="tabular">{e.quando}</td>
                        <td>{e.o}</td>
                        <td className="mono" style={{ wordBreak:"break-all" }}>{urlDe(e.destino)}</td>
                        <td><span className={`mod-badge ${SIT[e.sit][1]}`}>{SIT[e.sit][0]}</span><div className="mod-meta">{e.det}</div></td>
                        <td className="tabular">{e.tent} de 5</td>
                      </tr>))}</tbody>
                  </table>
                </div>}
          </section>
        </>
      )}

      {novo && <NovoDestino open onClose={() => setNovo(false)} onSalvar={salvar}
        urls={zerado ? [] : rows.filter((r) => r.ativo).map((r) => r.url)}/>}

      {A.Confirm && (
        <A.Confirm open={!!desativar} title="Desativar este destino?" cta="Desativar destino" onClose={() => setDesativar(null)}
          onConfirm={() => { setRows((rs) => rs.map((r) => r.id === desativar.id ? { ...r, ativo:false } : r)); toast("Destino desativado."); }}>
          <p className="cnx-note"><b>{desativar?.url}</b> deixa de ser avisado, inclusive do que ainda estava na fila de envio.</p>
          <p className="cnx-warn-inline">O histórico fica. Para voltar a avisar, cadastre o endereço de novo; o segredo será outro.</p>
        </A.Confirm>
      )}
    </>
  );
}

window.ConnectorWebhooks = { View };
})();
