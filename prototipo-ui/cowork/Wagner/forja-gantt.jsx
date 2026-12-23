// forja-gantt.jsx — Equipe · Planejamento: o que tem prazo, por módulo, com a linha do hoje.
// Computador: arraste a barra ou use as setas do teclado. Celular: lista por prazo; o prazo muda na gaveta.
const { useState: useStateG, useEffect: useEffectG, useRef: useRefG } = React;
const FJ_G_DIAS = 22, FJ_G_INI = -7, FJ_DIA = 86400000;
const fjHoje = () => { const d = new Date(); d.setHours(0, 0, 0, 0); return d; };
const FJ_G_BASE = {}; // situação em que a tarefa entrou: mudar a situação não mexe no prazo
function fjGanttRange(i, shift) {
  const base = FJ_G_BASE[i.id] || (FJ_G_BASE[i.id] = i.exec || "backlog");
  const j = String(i.id).split("").reduce((a, c) => a + c.charCodeAt(0), 0) % 3;
  const [s, e] = { done: [-7 + j, -2], doing: [-3 - j, 2 + j], review: [-4, -1 + j], blocked: [-2, 4 + j], todo: [1 + j, 5 + j] }[base] || [5 + j, 9 + j];
  const fim = e + (i.prazoDias || 0) + (shift || 0);
  return { s: Math.min(s, fim - 1), e: fim };
}
const fjPrazo = (i, shift) => { const d = fjHoje(); d.setDate(d.getDate() + fjGanttRange(i, shift).e); return d; };
const fjDiaMes = (d) => String(d.getDate()).padStart(2, "0") + "/" + String(d.getMonth() + 1).padStart(2, "0");
const fjPlanejavel = (i) => ["todo", "doing", "review", "blocked"].includes(i.exec);

function FjGanttView({ issues, onOpen, onPrazo, podeMudar }) {
  const [drag, setDrag] = useStateG(null);
  const moveu = useRefG(false);
  const lista = issues.filter(fjPlanejavel);
  const dias = Array.from({ length: FJ_G_DIAS }, (_, k) => { const d = fjHoje(); d.setDate(d.getDate() + FJ_G_INI + k); return { k, d, fds: d.getDay() % 6 === 0 }; });
  const fim = (i) => fjGanttRange(i).e;
  const porModulo = {};
  lista.forEach(i => (porModulo[i.modulo] = porModulo[i.modulo] || []).push(i));
  const grupos = Object.entries(porModulo).map(([m, l]) => [m, [...l].sort((a, b) => fim(a) - fim(b))]).sort((a, b) => fim(a[1][0]) - fim(b[1][0]));
  const faixas = [["Prazo vencido", i => fim(i) < 0], ["Nos próximos 7 dias", i => fim(i) >= 0 && fim(i) <= 7], ["Depois", i => fim(i) > 7]].map(([t, f]) => [t, lista.filter(f).sort((a, b) => fim(a) - fim(b))]).filter(([, l]) => l.length);
  const pct = (v) => (v - FJ_G_INI) / FJ_G_DIAS * 100;
  const vencidas = lista.filter(i => fim(i) < 0).length;
  useEffectG(() => {
    if (!drag) return;
    const passo = (e) => Math.round((e.clientX - drag.x0) / drag.px);
    const mv = (e) => { const d = passo(e); if (d) moveu.current = true; setDrag(g => g && g.d !== d ? { ...g, d } : g); };
    const up = (e) => { const d = passo(e); setDrag(null); if (d) onPrazo(drag.i, d); };
    window.addEventListener("pointermove", mv); window.addEventListener("pointerup", up);
    return () => { window.removeEventListener("pointermove", mv); window.removeEventListener("pointerup", up); };
  }, [drag && drag.i.id, onPrazo]);
  const tecla = (e, i) => { const d = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (d && podeMudar) { e.preventDefault(); e.stopPropagation(); onPrazo(i, d); } };
  if (!lista.length) return <div className="fj-empty"><p>Nenhuma tarefa com prazo neste filtro.</p></div>;
  return (
    <div className="fj-gantt">
      <p className="fj-quadro-ancora">
        {vencidas > 0 && <b className="fj-vencidas">{vencidas} com prazo vencido. </b>}
        <span className="fj-so-pc">{podeMudar ? "Arraste a barra para mudar o prazo ou clique para abrir." : "Clique na barra para abrir."}</span>
        <span className="fj-so-cel">Toque para abrir{podeMudar ? " e mudar o prazo" : ""}.</span>
      </p>
      <div className="fj-so-pc">
        <div className="fj-g-scale"><span className="fj-g-lbl"/><div className="fj-g-days">{dias.map(x => <span key={x.k} className={"fj-g-day" + (x.fds ? " fds" : "") + (x.k === -FJ_G_INI ? " hoje" : "")} title={x.d.toLocaleDateString("pt-BR")}>{x.d.getDate()}</span>)}</div></div>
        <div className="fj-g-body">
          {grupos.map(([mod, l]) => (
            <div key={mod} className="fj-g-grupo">
              <div className="fj-g-row sum"><span className="fj-g-lbl">{mod}<b className="fj-g-n">{l.length}</b></span></div>
              {l.map(i => {
                const d = drag && drag.i.id === i.id ? drag.d : 0;
                const r = fjGanttRange(i, d), ini = Math.max(r.s, FJ_G_INI), ate = Math.min(Math.max(r.e + 1, FJ_G_INI + 1), FJ_G_INI + FJ_G_DIAS), prazo = fjDiaMes(fjPrazo(i, d));
                return (
                  <div key={i.id} className="fj-g-row">
                    <button className="fj-g-lbl" onClick={() => onOpen(i.id)} title={i.titulo}><span className="fj-g-t">{i.titulo}</span></button>
                    <div className="fj-g-track">
                      {dias.filter(x => x.fds).map(x => <span key={x.k} className="fj-g-fds" style={{ left: (x.k / FJ_G_DIAS * 100) + "%", width: (100 / FJ_G_DIAS) + "%" }}/>)}
                      <span className="fj-g-hoje" style={{ left: pct(0) + "%" }}/>
                      <button className={"fj-g-bar" + (r.e < 0 ? " atrasada" : "") + (d ? " dragging" : "")} style={{ left: pct(ini) + "%", width: Math.max(2.2, (ate - ini) / FJ_G_DIAS * 100) + "%" }}
                        aria-label={i.titulo + ", prazo " + prazo + (podeMudar ? ". Setas mudam o prazo" : "")} title={"Prazo " + prazo}
                        onPointerDown={(e) => { if (!podeMudar || e.button) return; e.preventDefault(); e.currentTarget.focus(); moveu.current = false; setDrag({ i, x0: e.clientX, px: e.currentTarget.closest(".fj-g-track").clientWidth / FJ_G_DIAS, d: 0 }); }}
                        onKeyDown={(e) => tecla(e, i)} onClick={() => { if (moveu.current) { moveu.current = false; return; } onOpen(i.id); }}>
                        {i.bloqueado_por.length > 0 && <FjLockIco/>}<span className="fj-g-bar-t">{prazo}</span>
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          ))}
        </div>
      </div>
      <div className="fj-so-cel fj-prazos">
        {faixas.map(([t, l]) => (
          <section key={t}><h3>{t}<span className="fj-group-count">{l.length}</span></h3>
            <ul>{l.map(i => <li key={i.id}><button onClick={() => onOpen(i.id)}><b>{i.titulo}</b><span className={fim(i) < 0 ? "fj-vencidas" : ""}>{fjDiaMes(fjPrazo(i))}</span><small>{i.modulo} · {fjQuem(i)}</small></button></li>)}</ul>
          </section>
        ))}
      </div>
    </div>
  );
}
Object.assign(window, { FjGanttView, fjGanttRange, fjPrazo, fjDiaMes, fjHoje, fjPlanejavel, FJ_G_DIAS, FJ_G_INI });
