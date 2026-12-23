// oficina-os-page.jsx — o detalhe da OS, UM componente para os três lugares:
//   Gaveta (clicar no cartão) · tela cheia (rota oficina-os) · painel da Fila.
// Antes havia três detalhes diferentes (gaveta, fila e documento). Dados e ações: window.OficinaPage.partes.
(() => {
const { useState, useEffect, useRef } = React;
const U = () => window.OficinaPage.partes;

function Passos({ stage }) {
  const { STAGES } = U(), i = stage === "entregue" ? STAGES.length : STAGES.findIndex(s => s.id === stage);
  return (
    <ol className="ofd-passos" aria-label="Etapas da OS">
      {STAGES.map((s, k) => <li key={s.id} className={k < i ? "feito" : k === i ? "atual" : ""} aria-current={k === i ? "step" : undefined}><i/><span>{s.curto}</span></li>)}
    </ol>
  );
}

function Proximo({ os, st }) {
  const { ctxDe, portaDe, acoes, aprovacaoDe } = U(), F = window.OficinaForms;
  if (os.stage === "entregue") return <section className="ofd-proximo ok"><h3>Veículo entregue</h3><p>{os.entregueEm}. Esta OS está encerrada.</p></section>;
  const ap = aprovacaoDe(os, st);
  return (
    <F.StageGate os={os} ctx={ctxDe(os, st)} onAdvance={() => acoes.avancar(os)}
      extra={os.stage === "aprovacao" && ap.status === "pending" ? <button type="button" className="os-btn ghost" disabled={!!st.avisados[os.id]} onClick={() => acoes.aprovacao(os, "cobrar")}>{st.avisados[os.id] ? "Link reenviado" : "Reenviar link ao cliente"}</button>
        : os.stage === "pecas" && os.pecas !== "balcao" ? <button type="button" className="os-btn ghost" onClick={() => acoes.pecasChegaram(os)}>As peças chegaram</button>
        : os.stage === "pronto" && !os.paid ? <button type="button" className="os-btn ghost" onClick={() => acoes.receber(os)}>Registrar pagamento</button> : null}/>
  );
}

function Fotos({ os, st }) {
  const { Ico, mudar, acoes, avisar } = U();
  const fotos = st.osPhotos[os.id] || [], campo = useRef(null);
  const [ver, setVer] = useState(null);
  const mexer = (fn) => mudar(s => ({ osPhotos: { ...s.osPhotos, [os.id]: fn(s.osPhotos[os.id] || []) } }));
  const juntar = (arqs) => {
    const imgs = [...arqs].filter(f => (f.type || "").startsWith("image/"));
    if (!imgs.length) return;
    mexer(p => [...p, ...imgs.map((f, k) => ({ id: "f" + Date.now() + k, url: URL.createObjectURL(f), label: f.name.replace(/\.[^.]+$/, ""), status: "done" }))]);
    acoes.registrar(os.id, { what: imgs.length === 1 ? "Foto anexada" : imgs.length + " fotos anexadas" }); avisar("Fotos anexadas à OS #" + os.id);
  };
  const aberta = fotos.find(f => f.id === ver);
  useEffect(() => {
    if (!ver) return;
    const k = (e) => { if (e.key === "Escape") { e.stopPropagation(); setVer(null); } };
    window.addEventListener("keydown", k, true); return () => window.removeEventListener("keydown", k, true);
  }, [ver]);
  return (
    <div className="ofd-fotos" onDragOver={e => e.preventDefault()} onDrop={e => { e.preventDefault(); juntar(e.dataTransfer.files); }}>
      {fotos.map(f => <button key={f.id} type="button" onClick={() => setVer(f.id)}><img src={f.url} alt=""/><span>{f.label}</span></button>)}
      <button type="button" className="mais" onClick={() => campo.current.click()}><Ico.camera size={18}/><span>{fotos.length ? "Adicionar foto" : "Fotografar ou escolher imagem"}</span></button>
      <input ref={campo} type="file" accept="image/*" multiple hidden onChange={e => { juntar(e.target.files); e.target.value = ""; }}/>
      {aberta && <div className="ofd-ver" role="dialog" aria-label={aberta.label} onClick={() => setVer(null)}><figure onClick={e => e.stopPropagation()}><img src={aberta.url} alt={aberta.label}/>
        <figcaption><input value={aberta.label} aria-label="Legenda da foto" onChange={e => mexer(p => p.map(x => x.id === ver ? { ...x, label: e.target.value } : x))}/>
          <button type="button" className="os-btn ghost" onClick={() => { mexer(p => p.filter(x => x.id !== ver)); setVer(null); avisar("Foto removida"); }}>Remover</button>
          <button type="button" className="os-btn ghost" autoFocus onClick={() => setVer(null)}>Fechar</button></figcaption></figure></div>}
    </div>
  );
}

function Cobranca({ os, st }) {
  const { BRL, soma, acoes, aprovacaoDe, avisar } = U();
  const its = st.osItems[os.id] || [], ap = aprovacaoDe(os, st), total = soma(its);
  const pecas = soma(its.filter(i => i.tipo === "peca")), serv = total - pecas;
  const pronta = os.stage === "pronto" || os.stage === "entregue";
  return (
    <>
      <section className="ofd-sec"><h3>Aprovação do cliente</h3>
        {ap.status === "none" && <p className="ofm-mudo">O orçamento ainda não foi enviado.</p>}
        {ap.status === "pending" && <><p>Enviado {ap.sentLabel || ""}. {os.client} ainda não respondeu.</p><div className="ofd-linha"><button type="button" className="os-btn ghost" onClick={() => acoes.aprovacao(os, "sim-approve")}>Registrar aprovação</button><button type="button" className="os-btn ghost" onClick={() => acoes.aprovacao(os, "sim-decline")}>Registrar recusa</button></div></>}
        {ap.status === "approved" && <p className="ofd-pos">Aprovado por {os.client}{ap.decidedLabel ? ", " + ap.decidedLabel : ""}.</p>}
        {ap.status === "declined" && <><p className="ofd-neg">{os.client} recusou o orçamento.</p><button type="button" className="os-btn ghost" onClick={() => acoes.aprovacao(os, "reopen")}>Rever orçamento</button></>}
      </section>
      <section className="ofd-sec"><h3>Pagamento</h3>
        {!pronta ? <p className="ofm-mudo">A cobrança é criada quando o serviço fica pronto.</p> : os.paid ? <p className="ofd-pos">{BRL(total)} recebidos.</p>
          : <><p><b>{BRL(total)}</b> a receber.</p><div className="ofd-linha"><button type="button" className="os-btn ghost" onClick={() => avisar("Link de pagamento enviado a " + os.client)}>Enviar link de pagamento</button><button type="button" className="os-btn ghost" onClick={() => acoes.receber(os)}>Registrar pagamento</button></div></>}
      </section>
      <section className="ofd-sec"><h3>Notas fiscais</h3>
        <dl className="ofd-notas"><div><dt>Peças (NF-e)</dt><dd>{BRL(pecas)}</dd></div><div><dt>Mão de obra (NFS-e)</dt><dd>{BRL(serv)}</dd></div></dl>
        <p className="ofm-mudo">{pronta ? "Emita pela venda desta OS." : "Emitidas pela venda, depois que o serviço fica pronto."}</p>
      </section>
    </>
  );
}

function historico(os, st) {
  const { STAGES, mechOf } = U(), m = (mechOf(os.mech) || {}).nome || "Recepção";
  const i = os.stage === "entregue" ? 6 : STAGES.findIndex(s => s.id === os.stage), l = [{ when: os.aberta, what: "OS aberta", by: "Recepção" }];
  if (i >= 1) l.push({ when: "", what: "Diagnóstico iniciado", by: m });
  if (i >= 2) l.push({ when: os.enviadoEm || "", what: "Orçamento enviado ao cliente", by: m });
  if (i >= 3) l.push({ when: "", what: "Orçamento aprovado", by: os.client });
  if (i >= 4) l.push({ when: "", what: "Serviço iniciado", by: m });
  if (i >= 5) l.push({ when: os.finishedAt || "", what: "Serviço concluído", by: m });
  if (i >= 6) l.push({ when: os.entregueEm || "", what: "Veículo entregue", by: "Recepção" });
  return [...l, ...(st.osLog[os.id] || [])].reverse();
}

function Detalhe({ os, st, modo = "gaveta" }) {
  const { Plate, Etapa, Prazo, Mec, BRL, soma, recursoOf, mudar, acoes, avisar, ir, Ico } = U(), F = window.OficinaForms;
  const [aba, setAba] = useState(modo === "gaveta" ? st.osAba : "servico");
  const itens = st.osItems[os.id] || [], vist = st.osDvi[os.id] || [], fotos = st.osPhotos[os.id] || [];
  const box = recursoOf(os.recurso), total = soma(itens), v = st.veiculos.find(x => x.plate === os.plate);
  const por = (campo, val) => mudar(s => ({ [campo]: { ...s[campo], [os.id]: val }, ...(campo === "osItems" ? { osList: s.osList.map(o => o.id === os.id ? { ...o, value: BRL(soma(val)) } : o) } : {}) }));
  const imprimir = () => window.OficinaPrint && window.OficinaPrint.printOS(os, { items: itens, dvi: vist, fotos });
  const conversa = () => { window.dispatchEvent(new CustomEvent("oimpresso:open-conversa", { detail: { cliente: os.client } })); avisar("Abrindo a conversa com " + os.client); };
  return (
    <div className={"ofd ofd-m-" + modo}>
      <header className="ofd-topo">
        {modo === "pagina" && <button type="button" className="ofm-volta" onClick={() => ir("ofi-ordens")}>Ordens de serviço</button>}
        <div className="ofd-tit">
          <div><div className="ofd-id"><Plate value={os.plate}/><span className="ofm-num">OS #{os.id}</span></div>
            <h2 id="ofd-h">{os.veh}</h2><p>{os.client}</p></div>
          <div className="ofd-tit-acoes">
            {modo !== "pagina" && <button type="button" className="os-btn ghost" onClick={() => acoes.tela(os)}>Tela cheia</button>}
            {modo === "pagina" && <><button type="button" className="os-btn ghost" onClick={conversa}><Ico.msg size={12}/>Conversar</button><button type="button" className="os-btn ghost" onClick={imprimir}><Ico.print size={12}/>Imprimir</button><button type="button" className="os-btn ghost" onClick={() => acoes.editar(os)}>Editar</button></>}
            {modo === "gaveta" && <button type="button" className="ofd-x" onClick={acoes.fechar} aria-label="Fechar"><Ico.x size={16}/></button>}
          </div>
        </div>
        <Passos stage={os.stage}/>
      </header>
      <div className="ofd-corpo">
        <div className="ofd-lado">
          <Proximo os={os} st={st}/>
          <dl className="ofd-fatos">
            <div><dt>Prazo</dt><dd><Prazo os={os}/></dd></div>
            <div><dt>Mecânico</dt><dd><Mec id={os.mech}/></dd></div>
            <div><dt>Box</dt><dd>{box ? box.label : <span className="ofm-mudo">Sem box</span>}</dd></div>
            <div><dt>Total</dt><dd className="ofd-total">{total ? BRL(total) : <span className="ofm-mudo">A orçar</span>}</dd></div>
          </dl>
          {modo === "pagina" && v && <button type="button" className="ofd-veic" onClick={() => acoes.veiculo(v.plate)}><span><b>Ficha do veículo</b><small>{os.km} km{v.prox ? ", revisão em " + v.prox : ""}</small></span><span aria-hidden="true">›</span></button>}
        </div>
        <div className="ofd-centro">
          <window.CliTabs ariaLabel="Partes da OS" size="sm" active={aba} onChange={setAba} tabs={[
            { key: "servico", label: "Serviço" }, { key: "vistoria", label: "Vistoria e fotos", n: vist.length + fotos.length || undefined }, { key: "cobranca", label: modo === "gaveta" ? "Aprovação" : "Aprovação e cobrança" }, { key: "historico", label: "Histórico" }]}/>
          <div className="ofd-painel">
            {aba === "servico" && <>
              <section className="ofd-sec"><h3>O que o cliente relatou</h3><p className="ofd-relato">{os.symptom}</p></section>
              <section className="ofd-sec"><h3>Peças e mão de obra</h3><F.ItemsEditor items={itens} veiculo={os.veh} onChange={x => por("osItems", x)}/></section>
              <section className="ofd-sec"><h3>Mecânicos e horas</h3><F.MecanicosEditor value={st.osMec[os.id] || (os.mech ? [{ id: os.mech, horas: 1 }] : [])} onChange={x => por("osMec", x)}/></section>
            </>}
            {aba === "vistoria" && <>
              <section className="ofd-sec"><h3>Vistoria</h3><F.DviEditor items={vist} semRodape onChange={x => por("osDvi", x)}/></section>
              <section className="ofd-sec"><h3>Fotos</h3><Fotos os={os} st={st}/></section>
            </>}
            {aba === "cobranca" && <Cobranca os={os} st={st}/>}
            {aba === "historico" && <ol className="ofd-hist">{historico(os, st).map((t, i) => <li key={i}><b>{t.what}</b>{t.from && <span>{t.from} para {t.to}</span>}<small>{[t.when, t.by].filter(Boolean).join(" · ")}</small></li>)}</ol>}
          </div>
        </div>
      </div>
      {modo === "gaveta" && <footer className="ofd-pe"><button type="button" className="os-btn ghost" onClick={conversa}><Ico.msg size={12}/>Conversar</button><button type="button" className="os-btn ghost" onClick={imprimir}><Ico.print size={12}/>Imprimir</button><button type="button" className="os-btn ghost" onClick={() => acoes.editar(os)}>Editar</button></footer>}
    </div>
  );
}

function Gaveta({ os, st }) {
  const ref = useRef(null);
  useEffect(() => { const antes = document.activeElement; ref.current && ref.current.focus(); return () => { antes && antes.focus && antes.focus(); }; }, []);
  const prender = (e) => {
    if (e.key !== "Tab") return;
    const f = [...ref.current.querySelectorAll('button:not([disabled]),input:not([hidden]):not([disabled]),select,textarea,[tabindex="0"]')].filter(x => x.offsetParent);
    if (!f.length) return;
    if (e.shiftKey && (document.activeElement === f[0] || document.activeElement === ref.current)) { e.preventDefault(); f[f.length - 1].focus(); }
    else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
  };
  return (
    <div className="ofd-fundo" onClick={() => U().acoes.fechar()}>
      <aside ref={ref} className="ofd-gaveta" role="dialog" aria-modal="true" aria-labelledby="ofd-h" tabIndex={-1} onKeyDown={prender} onClick={e => e.stopPropagation()}>
        <Detalhe key={os.id} os={os} st={st} modo="gaveta"/>
      </aside>
    </div>
  );
}

window.OficinaOS = { Detalhe, Gaveta };
})();
