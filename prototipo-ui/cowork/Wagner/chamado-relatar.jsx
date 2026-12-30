// chamado-relatar.jsx — o lado de quem usa: relatar de qualquer tela e acompanhar a resposta.
// Botão no pé do menu (todo usuário logado, ADR 0495) · janela com "Novo" e "Meus chamados" · aviso quando chega resposta.
// "Meus chamados" mostra só os que a própria pessoa relatou, sem o andamento interno da equipe.
// Lê e escreve window.CHAMADOS (data.jsx), a mesma lista de Chamados, Equipe e Jana.
(() => {
const { useState, useEffect, useRef } = React;
const C = () => window.CHAMADOS;
const meus = () => C().lista.filter((x) => x.autor === C().EU);
const respostas = () => meus().filter((x) => x.status === "closed" && x.resposta && !x.lida);
const novas = () => meus().filter((x) => x.status !== "closed" && x.aguardando).concat(respostas()); // pergunta da equipe vem antes
const muda = (id, f) => { C().lista = C().lista.map((x) => x.id === id ? { ...x, ...f(x) } : x); };
const TIPOS = [["problema", "Problema", "O que aconteceu?"], ["sugestão", "Sugestão", "O que você gostaria?"], ["elogio", "Elogio", "O que funcionou bem?"]];
const VAZIO = { tipo: "problema", texto: "", sev: "média", doc: "", fotos: [] };
const MAX_FOTOS = 3, MAX_MB = 5;

// Itens do menu com nome de tela: o chamado leva o nome do módulo.
const MODULO = { pcv: "Produção", os: "Produção", estoque: "Estoque", oficinaauto: "Oficina" };
// A tela em que a pessoa está, com o nome que ela lê no menu.
const ondeEstou = (route) => {
  const dono = window.MOCK.MENU.flatMap((e) => e.items || [e]).find((i) => i.id === route || (i.ghosts || []).some((g) => g.id === route));
  const tela = window.MOCK.MENU_FLAT.find((i) => i.id === route);
  return { rota: route, tela: (tela || dono || {}).label || "Esta tela", modulo: MODULO[(dono || {}).id] || (dono || tela || {}).label || "Geral" };
};

function FotosDoChamado({ x }) {
  const [grande, setGrande] = useState(null);
  if (!x.fotos || !x.fotos.length) return null;
  return <div className="rlt-fotos">{x.fotos.map((a, i) => <button key={i} type="button" className={grande === i ? "grande" : ""} aria-pressed={grande === i} title={a.nome} onClick={() => setGrande(grande === i ? null : i)}><img src={a.url} alt={"Foto enviada: " + a.nome} /></button>)}</div>;
}

function BotaoRelatar({ compacto }) {
  const n = novas().length, nome = "Reclamar ou sugerir" + (n ? `, ${n} ${n === 1 ? "novidade" : "novidades"}` : "");
  return (
    <button type="button" className={"sb-item" + (compacto ? " compacto" : "")} aria-label={nome} title={nome} onClick={() => window.dispatchEvent(new CustomEvent("oi:relatar", { detail: n ? "meus" : "novo" }))}>
      <I.chat className="ic" />
      {!compacto && <span className="label">Reclamar ou sugerir</span>}
      {n > 0 && <span className="badge">{n}</span>}
    </button>
  );
}

function RelatarChamado({ route, estado }) {
  const DS = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
  const [aba, setAba] = useState(null); // null = fechado · "novo" · "meus"
  const [f, setF] = useState(VAZIO); // o rascunho fica se a pessoa fechar sem enviar
  const [erro, setErro] = useState(null);
  const [ok, setOk] = useState(null);
  const [voltando, setVoltando] = useState(null); // { id, texto }
  const [, redesenha] = useState(0);
  const [avisados, setAvisados] = useState([]);
  const falhou = useRef(false), antes = useRef(null), caixa = useRef(null);
  const aqui = ondeEstou(route);

  useEffect(() => {
    const abre = (e) => { antes.current = document.activeElement; setErro(null); setOk(null); setVoltando(null); setAba(e.detail); };
    const troca = () => redesenha((n) => n + 1);
    window.addEventListener("oi:relatar", abre); window.addEventListener("oi:chamados", troca);
    return () => { window.removeEventListener("oi:relatar", abre); window.removeEventListener("oi:chamados", troca); };
  }, []);
  // o teclado entra na janela ao abrir e ao trocar de aba; no relato novo, direto no texto
  useEffect(() => { if (aba && !caixa.current.contains(document.activeElement)) caixa.current.focus(); }, [aba]);
  const lerTudo = () => { const r = respostas(); if (r.length) C().lista = C().lista.map((x) => r.includes(x) ? { ...x, lida: true } : x); };
  const fecha = () => { if (aba === "meus") lerTudo(); setAba(null); if (antes.current && antes.current.focus) antes.current.focus(); };
  const tecla = (e) => {
    if (e.key === "Escape") { e.stopPropagation(); fecha(); }
    if (e.key !== "Tab") return;
    const l = [...caixa.current.querySelectorAll("button,textarea,input,select")].filter((x) => !x.disabled && x.tabIndex >= 0);
    const [a, z] = [l[0], l[l.length - 1]];
    if (e.shiftKey && [a, caixa.current].includes(document.activeElement)) { e.preventDefault(); z.focus(); } else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
  };
  // "falha ao salvar" (Tweak): a primeira tentativa falha e nada do que foi escrito se perde
  const naoSalvou = () => { if (estado === "falha ao salvar" && !falhou.current) { falhou.current = true; setErro("Não foi possível enviar. O que você escreveu continua aqui."); return true; } falhou.current = false; return false; };

  const anexar = (arquivos) => {
    const l = [...arquivos], ruim = l.find((a) => a.type.indexOf("image/") !== 0 || a.size > MAX_MB * 1048576);
    if (ruim) { setErro(ruim.type.indexOf("image/") !== 0 ? "Só dá para anexar foto ou imagem da tela." : `A foto passa de ${MAX_MB} MB. Escolha uma menor.`); return; }
    if (f.fotos.length + l.length > MAX_FOTOS) { setErro(`São no máximo ${MAX_FOTOS} fotos.`); return; }
    setErro(null);
    l.forEach((a) => { const r = new FileReader(); r.onload = () => setF((v) => ({ ...v, fotos: [...v.fotos, { nome: a.name || "imagem colada", url: r.result }] })); r.readAsDataURL(a); });
  };
  const responder = (x) => {
    const texto = voltando.texto.trim();
    if (!texto) { setErro("Escreva a resposta."); return; }
    if (naoSalvou()) return;
    muda(x.id, (y) => ({ aguardando: false, respondeu: true, conversa: [...y.conversa, { t: texto }], hist: [{ t: "Quem relatou respondeu", q: y.autor, at: C().AGORA }, ...(y.hist || [])] }));
    setVoltando(null); setErro(null); setOk(`Resposta enviada. O chamado ${x.id} continua com a equipe.`);
  };
  const enviar = (e) => {
    e.preventDefault();
    const texto = f.texto.trim();
    if (texto.length < 5) { setErro("Conte em uma frase o que aconteceu."); return; }
    const igual = meus().find((x) => x.status !== "closed" && x.texto.toLowerCase() === texto.toLowerCase());
    if (igual) { setErro(null); setF(VAZIO); setOk(`Você já tinha enviado esse relato. É o chamado ${igual.id}.`); setAba("meus"); return; }
    if (naoSalvou()) return;
    const id = Math.max(...C().lista.map((x) => x.id)) + 1;
    C().lista = [{ id, ...aqui, vista: "/" + route, at: C().AGORA, empresa: "Oimpresso Matriz", autor: C().EU, tipo: f.tipo, texto, doc: f.doc.trim(), fotos: f.fotos, sev: f.tipo === "problema" ? f.sev : null, status: "pending" }, ...C().lista];
    setF(VAZIO); setErro(null); setOk(`Recebido. É o chamado ${id}. A resposta aparece aqui.`); setAba("meus");
  };
  const aindaNao = (x) => {
    const texto = voltando.texto.trim();
    if (texto.length < 5) { setErro("Conte o que ainda acontece."); return; }
    if (naoSalvou()) return;
    muda(x.id, (y) => ({ status: "pending", us: null, quem: null, espera: false, resposta: null, lida: false, igual: null, juntou: false, volta: texto, hist: [{ t: "Quem relatou disse que ainda não resolveu", q: y.autor, at: C().AGORA }, ...(y.hist || [])] }));
    setVoltando(null); setErro(null); setOk(`O chamado ${x.id} voltou para a equipe.`);
  };

  const selo = (x) => {
    const [tone, label] = x.status !== "closed" && x.aguardando ? ["warning", "Precisamos de uma informação"] : x.status === "pending" ? ["neutral", "Recebido"] : x.status === "triaged" ? ["info", "Estamos resolvendo"] : [["Resolvido", "Respondido", "Era uma dúvida"].includes(x.fim) ? "success" : "neutral", x.fim === "Duplicado" ? "Já estamos cuidando" : x.fim === "Era uma dúvida" ? "Respondido" : x.fim];
    return DS.StatusBadge ? <DS.StatusBadge tone={tone} label={label} /> : <b>{label}</b>;
  };
  const dia = (d) => d.toLocaleDateString("pt-BR");
  const lista = meus(), chegou = novas().filter((x) => !avisados.includes(x.id));
  const jaVi = () => setAvisados((a) => [...a, ...chegou.map((x) => x.id)]);
  const pergunta = TIPOS.find((t) => t[0] === f.tipo)[2];

  return <>
    {aba && <div className="fj-pal-back rlt-back" onClick={fecha}>
      <div className="fj-new rlt-dlg" ref={caixa} tabIndex={-1} role="dialog" aria-modal="true" aria-label="Reclamar ou sugerir" onClick={(e) => e.stopPropagation()} onKeyDown={tecla}>
        <div className="fj-new-head"><b>Reclamar ou sugerir</b><button type="button" className="icon-btn" aria-label="Fechar" onClick={fecha}><I.x size={13} /></button></div>
        <div className="fj-new-body" style={{ paddingBottom: 0 }}>
          <window.CliTabs ariaLabel="Reclamar ou sugerir" active={aba} onChange={(k) => { if (aba === "meus") lerTudo(); setErro(null); setOk(null); setVoltando(null); setAba(k); }}
            tabs={[{ key: "novo", label: "Novo" }, { key: "meus", label: "Meus chamados", count: lista.length }]} />
        </div>
        {aba === "novo"
          ? <form onSubmit={enviar} style={{ display: "contents" }} noValidate>
              <div className="fj-new-body">
                <fieldset className="rlt-tipos"><legend>Tipo</legend>{TIPOS.map(([k, l]) => <label key={k} className="vdc-motivo"><input type="radio" name="rel-tipo" checked={f.tipo === k} onChange={() => setF({ ...f, tipo: k })} /> {l}</label>)}</fieldset>
                <label className="fj-campo"><span>{pergunta}</span><textarea autoFocus rows={4} maxLength={2000} onPaste={(e) => { const a = [...e.clipboardData.files]; if (a.length) { e.preventDefault(); anexar(a); } }} value={f.texto} aria-invalid={!!erro && f.texto.trim().length < 5} onChange={(e) => { if (!falhou.current) setErro(null); setF({ ...f, texto: e.target.value }); }} /></label>
                {f.tipo === "problema" && <fieldset className="rlt-tipos"><legend>Quanto atrapalha?</legend>{[["baixa", "Pouco"], ["média", "Atrapalha"], ["alta", "Não consigo trabalhar"]].map(([k, l]) => <label key={k} className="vdc-motivo"><input type="radio" name="rel-sev" checked={f.sev === k} onChange={() => setF({ ...f, sev: k })} /> {l}</label>)}</fieldset>}
                {f.tipo !== "elogio" && <label className="fj-campo"><span>Pedido, OS ou nota (opcional)</span><input value={f.doc} maxLength={40} onChange={(e) => setF({ ...f, doc: e.target.value })} /></label>}
                <div className="rlt-linha">
                  {f.fotos.map((a, i) => <span key={i} className="rlt-foto"><img src={a.url} alt={a.nome} /><button type="button" className="icon-btn" aria-label={"Tirar a foto " + a.nome} onClick={() => setF({ ...f, fotos: f.fotos.filter((_, j) => j !== i) })}><I.x size={13} /></button></span>)}
                  {f.fotos.length < MAX_FOTOS && <label className="fj-anexo-add rlt-anexar"><input type="file" accept="image/*" multiple onChange={(e) => { anexar(e.target.files); e.target.value = ""; }} /><I.plus size={13} />Anexar foto</label>}
                </div>
              </div>
              <div className="fj-new-foot">
                {erro ? <span className="fj-erro" role="alert">{erro}</span> : <span className="fj-foot-note">Vai junto a tela em que você está: {aqui.tela}.</span>}
                <button type="submit" className="os-btn primary">{falhou.current ? "Tentar de novo" : "Enviar"}</button>
              </div>
            </form>
          : <div className="fj-new-body">
              {ok && <p className="rlt-ok" role="status">{ok}</p>}
              {!lista.length && <p className="rlt-ok">Você ainda não enviou nenhum chamado.</p>}
              <ul className="rlt-meus">{lista.map((x) => (
                <li key={x.id}>
                  <div className="rlt-linha">{selo(x)}{x.status === "closed" && x.resposta && !x.lida && <span className="vdc-mod">Resposta nova</span>}</div>
                  <p>{x.texto}</p>
                  <small>Chamado {x.id} · {x.tela} · {dia(x.at)}</small>
                  <FotosDoChamado x={x} />
                  {!!x.conversa?.length && <div className="vdc-resp">{x.conversa.map((c, i) => <p key={i}><b>{c.eq ? "Equipe" : "Você"}:</b> {c.t}</p>)}</div>}
                  {x.status !== "closed" && x.aguardando && <>
                    <label className="fj-campo"><span>Sua resposta</span><textarea rows={2} maxLength={2000} value={voltando && voltando.id === x.id ? voltando.texto : ""} onChange={(e) => setVoltando({ id: x.id, texto: e.target.value })} /></label>
                    {erro && <span className="fj-erro" role="alert">{erro}</span>}
                    <button className="os-btn primary" onClick={() => { if (voltando && voltando.id === x.id) responder(x); else setErro("Escreva a resposta."); }}>{falhou.current ? "Tentar de novo" : "Responder"}</button>
                  </>}
                  {x.status === "closed" && x.resposta && <div className="vdc-resp"><h3>Resposta</h3><p>{x.resposta}</p></div>}
                  {x.status === "closed" && x.tipo !== "elogio" && !(x.igual && !x.juntou) && (voltando && voltando.id === x.id
                    ? <>
                        <label className="fj-campo"><span>O que ainda acontece?</span><textarea autoFocus rows={2} maxLength={2000} value={voltando.texto} onChange={(e) => setVoltando({ id: x.id, texto: e.target.value })} /></label>
                        {erro && <span className="fj-erro" role="alert">{erro}</span>}
                        <div className="rlt-linha"><button className="os-btn primary" onClick={() => aindaNao(x)}>{falhou.current ? "Tentar de novo" : "Enviar"}</button><button className="os-btn ghost" onClick={() => { setVoltando(null); setErro(null); }}>Cancelar</button></div>
                      </>
                    : <button className="os-btn ghost" onClick={() => { setErro(null); setOk(null); setVoltando({ id: x.id, texto: "" }); }}>Ainda não resolveu</button>)}
                </li>))}</ul>
            </div>}
      </div>
    </div>}
    {/* na Jana a resposta é um assunto da lista, não aviso ([W] 2026-12-30) */}
    {!aba && route !== "jana-unica" && chegou.length > 0 && <div className="vdc-toast fj-aviso rlt-aviso" role="status" data-contract="resposta-nova">
      <span>{chegou[0].aguardando && chegou[0].status !== "closed" ? `A equipe tem uma pergunta sobre o chamado ${chegou[0].id}.` : chegou.length === 1 ? `Seu chamado ${chegou[0].id} foi respondido.` : `${chegou.length} chamados seus foram respondidos.`}</span>
      <button className="os-btn ghost" onClick={() => { jaVi(); window.dispatchEvent(new CustomEvent("oi:relatar", { detail: "meus" })); }}>{chegou[0].aguardando && chegou[0].status !== "closed" ? "Responder" : "Ver resposta"}</button>
      <button className="icon-btn" aria-label="Fechar aviso" onClick={jaVi}><I.x size={13} /></button>
    </div>}
  </>;
}
Object.assign(window, { FotosDoChamado, BotaoRelatar, RelatarChamado });
})();
