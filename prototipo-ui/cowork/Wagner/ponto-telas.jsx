// ponto-telas.jsx — telas do módulo Ponto vindas do Blade (Modules/Ponto/Resources/views):
// aprovacoes/index+_tabela · intercorrencias/index+_form+show · banco-horas/index+show ·
// escalas/index+_form · colaboradores/index+edit · importacoes/index+create+show ·
// relatorios/index · configuracoes/index+reps. Mesmos campos, mesmos enums, mesmas regras
// (rascunho edita/submete; aprovada não; ajuste de BH exige observação; config é read-only).
// Expõe window.PontoTelas.
(() => {
const { useState, useMemo, useEffect } = React;
const P = () => window.PONTO;
const U = () => window.PontoUI;

// ═══════════════════════════ 1. APROVAÇÕES ═══════════════════════════
function Aprovacoes({ avisar, onVerIntercorrencia, rows, setRows }) {
  const { Card, Kpi, Tabela, Vazio, PillIntercorrencia, PillPrioridade, Legal, usePagina, Pager, Ic } = U();
  const D = P();
  const M = (window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {}).Modal;
  const [estado, setEstado] = useState("PENDENTE");
  const [tipo, setTipo] = useState("");
  const [prio, setPrio] = useState("");
  const [aprovar, setAprovar] = useState(null);   // Aprovacoes/Index.tsx: AlertDialog antes de aprovar
  const [rejeitar, setRejeitar] = useState(null); // Aprovacoes/Index.tsx: Dialog com motivo 5–500
  const [motivo, setMotivo] = useState("");
  const ORDEM = ["PENDENTE", "APROVADA", "REJEITADA", "APLICADA", "RASCUNHO", "CANCELADA"];
  const TOM = { PENDENTE: "warn", APROVADA: "ok", REJEITADA: "neg", APLICADA: "acc" };
  const ICO = { PENDENTE: "clock", APROVADA: "check", REJEITADA: "alert", APLICADA: "check", RASCUNHO: "list", CANCELADA: "alert" };
  const cont = (e) => rows.filter((r) => r.estado === e).length;
  const filtrando = !!(estado || tipo || prio);
  const limpar = () => { setEstado(""); setTipo(""); setPrio(""); };
  const [marcadas, setMarcadas] = useState([]);
  const [motivoLote, setMotivoLote] = useState("");

  const lista = rows.filter((i) => (!estado || i.estado === estado) && (!tipo || i.tipo === tipo) && (!prio || i.prioridade === prio));
  const pg = usePagina(lista.length, 20); // 20/pág = contrato do charter Aprovacoes/Index (Goals)
  const pagina = pg.fatia(lista);
  const selecionaveis = pagina.filter((i) => i.estado === "PENDENTE").map((i) => i.id);
  const todasMarcadas = selecionaveis.length > 0 && selecionaveis.every((id) => marcadas.includes(id));
  const toggle = (id) => setMarcadas((m) => m.includes(id) ? m.filter((x) => x !== id) : [...m, id]);
  // Aprovar muda a apuração do dia; em competência FECHADA isso reabriria o mês (D1). Rejeitar não
  // muda nada na apuração e segue possível. A correção de mês fechado é anulação no espelho.
  const fechadaEm = (r) => D.situacao(D.mesDaData(r.data)) === "fechado";
  const decidirLote = (ok) => {
    if (!ok && !motivoLote.trim()) { avisar("Rejeição em lote exige um motivo único — ele vai para todos os solicitantes.", "warn"); return; }
    const travadas = ok ? rows.filter((r) => marcadas.includes(r.id) && fechadaEm(r)).map((r) => r.id) : [];
    if (travadas.length) avisar(travadas.length + " de competência fechada ficaram de fora — corrija por anulação no espelho.", "warn");
    setRows((rs) => rs.map((r) => marcadas.includes(r.id) && !travadas.includes(r.id) ? { ...r, estado: ok ? "APROVADA" : "REJEITADA", aprovador: "Paulo Mendes", aprovado_em: "20/08/2026 09:12", motivo_rejeicao: ok ? null : motivoLote.trim() } : r));
    avisar(marcadas.length + (ok ? " intercorrências aprovadas em lote — apuração será reprocessada." : " intercorrências rejeitadas com o mesmo motivo."), ok ? "ok" : "warn");
    setMarcadas([]); setMotivoLote("");
  };
  const confirmarAprovar = () => {
    const a = aprovar;
    setRows((rs) => rs.map((r) => r.id === a.id ? { ...r, estado: "APROVADA", aprovador: "Paulo Mendes", aprovado_em: "20/08/2026 09:12" } : r));
    avisar("Intercorrência " + (a.codigo || "") + " aprovada — a apuração do dia será reprocessada.", "ok");
    setAprovar(null);
  };
  const confirmarRejeitar = () => {
    if (motivo.trim().length < 5) { avisar("O motivo da rejeição precisa de pelo menos 5 caracteres — o solicitante recebe este texto.", "warn"); return; }
    const a = rejeitar;
    setRows((rs) => rs.map((r) => r.id === a.id ? { ...r, estado: "REJEITADA", motivo_rejeicao: motivo.trim(), aprovador: "Paulo Mendes", aprovado_em: "20/08/2026 09:12" } : r));
    avisar("Intercorrência " + (a.codigo || "") + " rejeitada — o solicitante recebe o motivo.", "warn");
    setRejeitar(null); setMotivo("");
  };

  return (
    <>
      <div className="pt-kpis" data-contract="aprovacoes-kpis-estado">
        {ORDEM.map((e) => <Kpi key={e} label={D.ESTADOS_INTERC[e] || e} valor={cont(e)} tom={TOM[e] || ""} icon={ICO[e]} ativo={estado === e} onClick={() => setEstado(estado === e ? "" : e)} />)}
      </div>
      <window.PtBarra>
        <window.PtEscolha label={"Estado"} value={estado} onChange={(e) => setEstado(e.target.value)}>
            <option value="">Todos</option>
            {Object.entries(D.ESTADOS_INTERC).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </window.PtEscolha>
        <window.PtEscolha label={"Tipo"} value={tipo} onChange={(e) => setTipo(e.target.value)}>
            <option value="">Todos</option>
            {Object.entries(D.TIPOS_INTERC).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </window.PtEscolha>
        <window.PtEscolha label={"Prioridade"} value={prio} onChange={(e) => setPrio(e.target.value)}>
            <option value="">Todas</option>
            <option value="URGENTE">Urgente</option>
            <option value="NORMAL">Normal</option>
          </window.PtEscolha>
        {filtrando && <window.PtBtn onClick={limpar}>Limpar</window.PtBtn>}
        
        <span style={{ fontSize: 12, color: "var(--text-dim)" }}>{lista.filter((i) => i.estado === "PENDENTE").length} pendentes no filtro · selecione para decidir em lote</span>
      </window.PtBarra>

      <Card contrato="aprovacoes-fila-de-aprovacoes" icon="check" titulo="Fila de aprovações" sub={"(" + lista.length + (lista.length === 1 ? " item" : " itens") + ")"}>
        <Tabela cols={[{ l: <input type="checkbox" checked={todasMarcadas} disabled={selecionaveis.length === 0} title="Selecionar os pendentes desta página"
            onChange={(e) => setMarcadas(e.target.checked ? [...new Set([...marcadas, ...selecionaveis])] : marcadas.filter((id) => !selecionaveis.includes(id)))} />, w: "34px" },
          { l: "Colaborador" }, { l: "Tipo" }, { l: "Data / intervalo" }, { l: "Estado" }, { l: "Prioridade" }, { l: "Ação", num: true, w: "236px" }]}>
          {lista.length === 0 && (filtrando
            ? <Vazio icon="check" colSpan={7} variante="filtered" titulo="Nenhum resultado" acao={<window.PtBtn onClick={limpar}>Limpar filtros</window.PtBtn>}>Nenhuma intercorrência com esses filtros.</Vazio>
            : <Vazio icon="check" colSpan={7} variante="first" titulo="Caixa vazia">Quando os colaboradores submeterem solicitações, elas aparecem aqui.</Vazio>)}
          {pagina.map((a) => {
            const c = D.colab(a.colaborador_config_id);
            const marc = marcadas.includes(a.id);
            return (
              <tr key={a.id} className={marc ? "marcada" : ""}>
                <td className="sel">
                  <input type="checkbox" checked={marc} disabled={a.estado !== "PENDENTE"} onChange={() => toggle(a.id)}
                    title={a.estado === "PENDENTE" ? "Selecionar" : "Só pendentes entram no lote"} />
                </td>
                <td><b>{c.nome}</b><small>{c.matricula} · {c.cargo}</small></td>
                <td>{D.TIPOS_INTERC[a.tipo]}{a.impacta_apuracao && <small className="pt-warnt">impacta apuração</small>}</td>
                <td><span className="mono">{a.data}</span><small>{a.dia_todo ? "Dia todo" : a.intervalo_inicio ? a.intervalo_inicio + " – " + a.intervalo_fim : "—"}</small></td>
                <td><PillIntercorrencia estado={a.estado} /></td>
                <td><PillPrioridade p={a.prioridade} /></td>
                <td className="num">
                  <span style={{ display: "inline-flex", gap: 6 }}>
                    <window.PtBtn onClick={() => onVerIntercorrencia(a.id)}>Ver</window.PtBtn>
                    {a.estado === "PENDENTE" && <>
                      <window.PtBtn primary disabled={fechadaEm(a)} title={fechadaEm(a) ? "Competência fechada: aprovar mudaria a apuração do mês. Rejeite e corrija por anulação no espelho." : ""} onClick={() => setAprovar(a)}>Aprovar</window.PtBtn>
                      <window.PtBtn danger onClick={() => { setRejeitar(a); setMotivo(""); }}>Rejeitar</window.PtBtn>
                    </>}
                  </span>
                </td>
              </tr>
            );
          })}
        </Tabela>
        <Pager p={pg} rotulo="itens" />
      </Card>
      {marcadas.length > 0 &&
        <div className="pt-bulk">
          <b>{marcadas.length}</b><span className="lbl">{marcadas.length === 1 ? "intercorrência selecionada" : "intercorrências selecionadas"}</span>
          <input className="pt-bulk-motivo" value={motivoLote} onChange={(e) => setMotivoLote(e.target.value)}
            placeholder="Motivo único (obrigatório só para rejeitar)…" />
          <window.PtBtn primary onClick={() => decidirLote(true)}><Ic name="check" />Aprovar {marcadas.length}</window.PtBtn>
          <window.PtBtn danger onClick={() => decidirLote(false)}>Rejeitar {marcadas.length}</window.PtBtn>
          <window.PtBtn  onClick={() => { setMarcadas([]); setMotivoLote(""); }}>Limpar seleção</window.PtBtn>
        </div>}
      {aprovar && M && (() => { const c = D.colab(aprovar.colaborador_config_id); return (
        <M open onClose={() => setAprovar(null)} title="Aprovar intercorrência" width={460}
          footer={<><window.PtBtn onClick={() => setAprovar(null)}>Cancelar</window.PtBtn><window.PtBtn primary onClick={confirmarAprovar}>Aprovar</window.PtBtn></>}>
          Confirma a aprovação de <b>{aprovar.codigo || "rascunho"}</b> de <b>{c.nome}</b>?
          {aprovar.impacta_apuracao && <p className="pt-warnt" style={{ marginTop: 8 }}>Esta intercorrência <b>impacta a apuração</b> — os minutos de trabalho do dia serão ajustados.</p>}
        </M>); })()}
      {rejeitar && M && (() => { const c = D.colab(rejeitar.colaborador_config_id); return (
        <M open onClose={() => { setRejeitar(null); setMotivo(""); }} title="Rejeitar intercorrência" width={480}
          footer={<><window.PtBtn onClick={() => { setRejeitar(null); setMotivo(""); }}>Cancelar</window.PtBtn><window.PtBtn danger onClick={confirmarRejeitar}>Rejeitar</window.PtBtn></>}>
          <p style={{ marginBottom: 10 }}><b>{rejeitar.codigo || "rascunho"}</b> de <b>{c.nome}</b>. Informe o motivo — o colaborador é notificado.</p>
          <window.PtTexto label={"Motivo da rejeição"} req wide maxLength={500} value={motivo} onChange={(e) => setMotivo(e.target.value)}
            placeholder="Ex.: anexo ilegível, pedido duplicado…" help={<>{motivo.length}/500 · mínimo 5 caracteres</>} />
        </M>); })()}
      <Legal />
    </>
  );
}

// ═══════════════════════════ 2. INTERCORRÊNCIAS ═══════════════════════════
function FormIntercorrencia({ registro, onSalvar, onCancelar }) {
  const D = P();
  const { Nota } = U();
  const [f, setF] = useState(() => registro || {
    colaborador_config_id: "", tipo: "", data: "", dia_todo: false, intervalo_inicio: "", intervalo_fim: "",
    justificativa: "", prioridade: "NORMAL", impacta_apuracao: true, descontar_banco_horas: false,
  });
  const set = (k) => (e) => setF((o) => ({ ...o, [k]: e.target.type === "checkbox" ? e.target.checked : e.target.value }));
  const erro = !f.colaborador_config_id ? "Selecione o colaborador."
    : !f.tipo ? "Selecione o tipo da intercorrência."
    : !f.data ? "Informe a data."
    : f.data > "2026-08-20" ? "A data não pode ser futura (hoje é 20/08/2026)."
    : D.situacao(D.mesDaData(f.data)) === "fechado" ? "A competência desta data está fechada. Intercorrência não entra em mês fechado: corrija a marcação por anulação no espelho."
    : (f.justificativa || "").trim().length < 10 ? "A justificativa precisa de no mínimo 10 caracteres."
    : null;
  const elegiveis = D.COLABORADORES.filter((c) => c.controla_ponto && !c.desligamento);
  const saude = f.tipo === "ATESTADO_MEDICO" || f.tipo === "CONSULTA_MEDICA";

  return (
    <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
      <div className="pt-cols">
        <window.PtEscolha label={"Colaborador"} req value={f.colaborador_config_id} onChange={set("colaborador_config_id")}>
            <option value="">Selecione…</option>
            {elegiveis.map((c) => <option key={c.id} value={c.id}>[{c.matricula}] {c.nome}</option>)}
          </window.PtEscolha>
        <window.PtEscolha label={"Tipo"} req value={f.tipo} onChange={set("tipo")}>
            <option value="">Selecione…</option>
            {Object.entries(D.TIPOS_INTERC).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </window.PtEscolha>
      </div>
      <div className="pt-cols">
        <window.PtCampo label={"Data"} req type="date" value={f.data} onChange={set("data")} />
        <window.PtCheck checked={!!f.dia_todo} onChange={set("dia_todo")} label={<>Dia todo</>} />
        <window.PtCampo label={"Início"} type="time" value={f.intervalo_inicio || ""} disabled={f.dia_todo} onChange={set("intervalo_inicio")} />
        <window.PtCampo label={"Fim"} type="time" value={f.intervalo_fim || ""} disabled={f.dia_todo} onChange={set("intervalo_fim")} />
      </div>
      <window.PtTexto label={"Justificativa"} req wide help={<>{(f.justificativa || "").length}/2000 — mínimo 10 caracteres.</>} maxLength={2000} value={f.justificativa} onChange={set("justificativa")}
          placeholder="Descreva o motivo da intercorrência (mín. 10 caracteres)…" />
      <div className="pt-cols">
        <window.PtEscolha label={"Prioridade"} value={f.prioridade} onChange={set("prioridade")}>
            <option value="NORMAL">Normal</option><option value="URGENTE">Urgente</option>
          </window.PtEscolha>
        <window.PtCheck checked={!!f.impacta_apuracao} onChange={set("impacta_apuracao")} label={<>Impacta apuração</>} />
        <window.PtCheck checked={!!f.descontar_banco_horas} onChange={set("descontar_banco_horas")} label={<>Descontar do banco de horas</>} />
        <div className="pt-fld"><label htmlFor="ic-anexo">Anexo (PDF, JPG, PNG — máx 5 MB)</label>
          <input id="ic-anexo" type="file" accept=".pdf,.jpg,.jpeg,.png" aria-describedby={saude ? "ic-anexo-saude" : undefined} />
        </div>
      </div>
      {saude &&
        <div id="ic-anexo-saude"><Nota tom="warn" icon="shield" titulo="Atestado é dado de saúde" contrato="intercorrencia-aviso-dado-saude">
          Atestado e comprovante médico são dado pessoal sensível (LGPD, art. 11). O CID só aparece se o colaborador quiser informá-lo: para abonar o dia bastam a data, os dias de afastamento e o CRM do médico. O anexo fica visível só para quem aprova e para o RH.
        </Nota></div>}
      <Nota tom="info">A intercorrência nasce como <b>rascunho</b>: nada é aplicado na apuração até você submeter e um aprovador decidir. A marcação original nunca é alterada — a correção entra como lançamento novo (append-only).</Nota>
      <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
        <window.PtBtn  onClick={onCancelar}>Cancelar</window.PtBtn>
        <window.PtBtn primary disabled={!!erro} title={erro || ""} onClick={() => onSalvar(f)}>
          {registro ? "Atualizar" : "Salvar rascunho"}
        </window.PtBtn>
      </div>
    </div>
  );
}

// D-PONTO-DETALHE onda 1 ([W] 2026-09-14 · thread 28): as 3 páginas vivas viram ROTA, não drawer/estado.
// Regra: rota do protótipo = "pt-" + caminho real de Modules/Ponto/Http/routes.php com "/" → "-".
//   pt-intercorrencias-<uuid>        → GET /ponto/intercorrencias/{uuid}        (show)
//   pt-intercorrencias-create        → GET /ponto/intercorrencias/create        (create)
//   pt-intercorrencias-<uuid>-edit   → GET /ponto/intercorrencias/{uuid}/edit   (edit — abort_unless RASCUNHO, IntercorrenciaController.php:261)
// Quem decide a rota é o shell (ponto-page.jsx · daRota); aqui só se lê `foco`/`editar` e se pede navegação.
function Intercorrencias({ avisar, foco, editar, onFoco, onNovo, onEditar, rows, setRows }) {
  const D = P();
  const { Card, Tabela, Vazio, PillIntercorrencia, PillPrioridade, Nota, Voltar, usePagina, Pager, Ic } = U();
  const [fEst, setFEst] = useState("");
  const [fTipo, setFTipo] = useState("");
  const filtrando = !!(fEst || fTipo);
  const lista = rows.filter((r) => (!fEst || r.estado === fEst) && (!fTipo || r.tipo === fTipo));
  const pg = usePagina(lista.length, 25); // 25/pág = contrato do charter Intercorrencias/Index (Goals)
  const nova = foco === "create";
  const sel = !nova && foco ? rows.find((r) => r.id === foco) || null : null;
  const editando = editar && sel && sel.estado === "RASCUNHO" ? sel : null;
  const cod = (r) => r.codigo || r.id.slice(0, 8);
  const VoltarBtn = Voltar || (({ onClick, children }) => <window.PtBtn onClick={onClick}>{children}</window.PtBtn>);

  const salvar = (f) => {
    if (editando) {
      setRows((rs) => rs.map((r) => r.id === editando.id ? { ...r, ...f } : r));
      avisar("Rascunho atualizado.", "ok");
      onFoco(editando.id);
    } else {
      const id = "n" + Date.now().toString(16).slice(-7);
      setRows((rs) => [{ ...f, id, codigo: null, estado: "RASCUNHO", colaborador_config_id: Number(f.colaborador_config_id), data: f.data.split("-").reverse().join("/"), anexo_path: null, solicitante: "Paulo Mendes", created_at: "20/08/2026 09:20", aprovador: null, aprovado_em: null, motivo_rejeicao: null }, ...rs]);
      avisar("Rascunho salvo — submeta para entrar na fila de aprovação.", "ok");
      onFoco(id);
    }
  };
  const mudarEstado = (id, estado, msg, tom) => { setRows((rs) => rs.map((r) => r.id === id ? { ...r, estado } : r)); avisar(msg, tom); };

  // ── Create / Edit ──
  if (nova || editando) return (
    <>
      <div className="pt-sub">
        <VoltarBtn onClick={() => editando ? onFoco(editando.id) : onFoco(null)}>{editando ? "Voltar à intercorrência" : "Voltar à lista"}</VoltarBtn>
        <div><h2>{editando ? "Editar rascunho " + cod(editando) : "Nova intercorrência"}</h2><span className="pt-sub-sub">{editando ? D.TIPOS_INTERC[editando.tipo] + " · " + editando.data : "nasce como rascunho — nada entra na apuração até ser aprovada"}</span></div>
      </div>
      <Card contrato="intercorrencias-dados-da-ocorrencia" icon={editando ? "edit" : "plus"} titulo="Dados da ocorrência">
        <FormIntercorrencia registro={editando} onSalvar={salvar} onCancelar={() => editando ? onFoco(editando.id) : onFoco(null)} />
      </Card>
    </>
  );
  if (editar && sel && !editando) return (
    <Nota tom="warn" titulo="Apenas rascunhos podem ser editados.">Esta intercorrência está <b>{D.ESTADOS_INTERC[sel.estado] || sel.estado}</b>. Depois de submetida ela não volta a rascunho. <window.PtBtn onClick={() => onFoco(sel.id)}>Ver intercorrência</window.PtBtn></Nota>
  );
  if (foco && !sel) return (
    <Card icon="alert" titulo="Intercorrência não encontrada">
      <Tabela cols={[{ l: "" }]}><Vazio colSpan={1} variante="no-results" titulo="Nada com esse código" acao={<window.PtBtn onClick={() => onFoco(null)}>Voltar à lista</window.PtBtn>}>O link pode ser de outro negócio ou de um rascunho descartado.</Vazio></Tabela>
    </Card>
  );

  // ── Show ──
  if (sel) {
    const c = D.colab(sel.colaborador_config_id);
    const travada = D.situacao(D.mesDaData(sel.data)) === "fechado";
    const porque = travada ? "Competência fechada — não muda mais. Correção de mês fechado é anulação no espelho." : "";
    return (
      <>
        <div className="pt-sub">
          <VoltarBtn onClick={() => onFoco(null)}>Voltar à lista</VoltarBtn>
          <div><h2 className="mono">{cod(sel)}</h2><span className="pt-sub-sub">{D.TIPOS_INTERC[sel.tipo]} · {sel.data} · {c.nome}</span></div>
          <span className="pt-sp" />
          {sel.estado === "RASCUNHO" && <>
            <window.PtBtn disabled={travada} title={porque} onClick={() => onEditar(sel.id)}>Editar</window.PtBtn>
            <window.PtBtn primary disabled={travada} title={porque} onClick={() => { if (!window.confirm("Submeter esta intercorrência para aprovação?")) return; mudarEstado(sel.id, "PENDENTE", "Submetida — está na fila de aprovações.", "ok"); }}>Submeter para aprovação</window.PtBtn>
          </>}
          {(sel.estado === "RASCUNHO" || sel.estado === "PENDENTE") &&
            <window.PtBtn danger onClick={() => { if (!window.confirm("Cancelar esta intercorrência? A ação não é reversível.")) return; mudarEstado(sel.id, "CANCELADA", "Intercorrência cancelada.", "warn"); }}>Cancelar</window.PtBtn>}
        </div>
        {travada && (sel.estado === "RASCUNHO" || sel.estado === "PENDENTE") &&
          <Nota tom="warn" icon="lock" titulo="Competência fechada">Esta intercorrência é de um mês já fechado e não entra mais na apuração. Cancele-a e, se a marcação estiver errada, corrija no espelho por anulação + marcação nova.</Nota>}
        {window.OiEtapaPainel && <div className="pt-etapa"><window.OiEtapaPainel modo="leitura" proc="ponto" docId={sel.id}
          estado={({ RASCUNHO: "Rascunho", PENDENTE: "Pendente", APROVADA: "Aprovada", APLICADA: "Aplicada", REJEITADA: "Rejeitada", CANCELADA: "Cancelada" })[sel.estado]} /></div>}
        <Card contrato="intercorrencias-show-dados" icon="alert" titulo="Dados da intercorrência">
          <div className="pt-ficha">
            <div>
              <p><b>Colaborador:</b> {c.nome}</p>
              <p><b>Matrícula:</b> {c.matricula}</p>
              <p><b>Tipo:</b> {D.TIPOS_INTERC[sel.tipo]}</p>
              <p><b>Data:</b> {sel.data}</p>
              <p><b>Intervalo:</b> {sel.dia_todo ? "Dia todo" : sel.intervalo_inicio ? sel.intervalo_inicio + " – " + sel.intervalo_fim : "—"}</p>
            </div>
            <div>
              <p><b>Estado:</b> <PillIntercorrencia estado={sel.estado} /></p>
              <p><b>Prioridade:</b> <PillPrioridade p={sel.prioridade} /></p>
              <p><b>Impacta apuração:</b> {sel.impacta_apuracao ? "Sim" : "Não"}</p>
              <p><b>Descontar banco de horas:</b> {sel.descontar_banco_horas ? "Sim" : "Não"}</p>
              <p><b>Anexo:</b> {sel.anexo_path ? sel.anexo_path.split("/").pop() : "—"}</p>
            </div>
          </div>
        </Card>
        <Card contrato="intercorrencias-show-justificativa" icon="doc" titulo="Justificativa">
          <div className="pt-just">{sel.justificativa}</div>
        </Card>
        <Card contrato="intercorrencias-show-rastreio" icon="clock" titulo="Rastreio">
          <div className="pt-ficha">
            <div><p><b>Solicitante:</b> {sel.solicitante}</p><p className="pt-dim">Criada em {sel.created_at}</p></div>
            {sel.aprovador && <div><p><b>Aprovador:</b> {sel.aprovador}</p><p className="pt-dim">Decisão em {sel.aprovado_em}</p></div>}
          </div>
          {sel.motivo_rejeicao && <div style={{ marginTop: 10 }}><Nota tom="danger" titulo="Motivo da rejeição">{sel.motivo_rejeicao}</Nota></div>}
        </Card>
      </>
    );
  }

  // ── Index ──
  return (
    <>
      <window.PtBarra>
        <window.PtEscolha label={"Estado"} value={fEst} onChange={(e) => setFEst(e.target.value)}>
            <option value="">Todos os estados</option>
            {Object.entries(D.ESTADOS_INTERC).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </window.PtEscolha>
        <window.PtEscolha label={"Tipo"} value={fTipo} onChange={(e) => setFTipo(e.target.value)}>
            <option value="">Todos os tipos</option>
            {Object.entries(D.TIPOS_INTERC).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </window.PtEscolha>
        {filtrando && <window.PtBtn onClick={() => { setFEst(""); setFTipo(""); }}>Limpar</window.PtBtn>}
        <span style={{ fontSize: 12, color: "var(--text-dim)" }}>{lista.length} de {rows.length} registros · rascunho edita e submete; aprovada não volta atrás.</span>
        <window.PtBtn primary onClick={onNovo}><Ic name="plus" />Nova intercorrência</window.PtBtn>
      </window.PtBarra>

      <Card contrato="intercorrencias-intercorrencias" icon="alert" titulo="Intercorrências" sub={"(" + lista.length + (lista.length === 1 ? " item" : " itens") + ")"}>
        <Tabela cols={[{ l: "Código", w: "128px" }, { l: "Colaborador" }, { l: "Tipo" }, { l: "Data" }, { l: "Estado" }, { l: "Prioridade" }, { l: "Ação", num: true, w: "88px" }]}>
          {lista.length === 0 && (filtrando
            ? <Vazio colSpan={7} variante="filtered" titulo="Nenhum resultado" acao={<window.PtBtn onClick={() => { setFEst(""); setFTipo(""); }}>Limpar filtros</window.PtBtn>}>Nenhuma intercorrência com esses filtros.</Vazio>
            : <Vazio colSpan={7} variante="first" titulo="Sem intercorrências" acao={<window.PtBtn primary onClick={onNovo}>Criar primeira</window.PtBtn>}>Colaboradores podem submeter pelo app, ou você cria manualmente.</Vazio>)}
          {pg.fatia(lista).map((i) => {
            const c = D.colab(i.colaborador_config_id);
            return (
              <tr key={i.id} className="hit" onClick={() => onFoco(i.id)}>
                <td className="mono">{cod(i)}</td>
                <td><b>{c.nome}</b><small>{c.matricula}</small></td>
                <td>{D.TIPOS_INTERC[i.tipo]}</td>
                <td><span className="mono">{i.data}</span><small>{i.dia_todo ? "Dia todo" : (i.intervalo_inicio || "—") + "–" + (i.intervalo_fim || "—")}</small></td>
                <td><PillIntercorrencia estado={i.estado} /></td>
                <td><PillPrioridade p={i.prioridade} /></td>
                <td className="num" onClick={(e) => e.stopPropagation()}>
                  {/* D-INTERC-ACOES ([W] 2026-09-14): a lista não edita nem submete — isso vive no Show (rota própria). */}
                  <window.PtBtn onClick={() => onFoco(i.id)} aria-label={"Ver " + cod(i)}>Ver</window.PtBtn>
                </td>
              </tr>
            );
          })}
        </Tabela>
        <Pager p={pg} rotulo="itens" />
      </Card>
    </>
  );
}

// ═══════════════════════════ 3. BANCO DE HORAS ═══════════════════════════
// Rota própria (thread 28 onda 5): pt-banco-horas-<colaborador> → GET /ponto/banco-horas/{colaborador}. `sub` vem do shell.
function BancoHoras({ avisar, sub, onSub }) {
  const D = P();
  const { Card, Kpi, Tabela, Vazio, Nota, Legal, Pill, Voltar, Min, usePagina, Pager, Ic } = U();
  const [saldos, setSaldos] = useState(D.BH_SALDOS);
  const [movs, setMovs] = useState(D.BH_MOVIMENTOS);
  const sel = sub && /^\d+$/.test(sub) ? Number(sub) : null;
  const setSel = (v) => onSub(v == null ? null : String(v));
  const [minutos, setMinutos] = useState("");
  const [obs, setObs] = useState("");
  // O ajuste pertence a uma competência; competência fechada não recebe lançamento novo (D1).
  const [refMes, setRefMes] = useState(D.MES);
  const refFechada = U().useSituacao(refMes) === "fechado";
  const pg = usePagina(saldos.length, 30); // 30/pág = contrato do charter BancoHoras/Index (Goals)

  const totais = useMemo(() => ({
    credito: saldos.filter((s) => s.saldo_minutos > 0).reduce((a, s) => a + s.saldo_minutos, 0),
    debito: saldos.filter((s) => s.saldo_minutos < 0).reduce((a, s) => a + s.saldo_minutos, 0),
    comCredito: saldos.filter((s) => s.saldo_minutos > 0).length,
    comDebito: saldos.filter((s) => s.saldo_minutos < 0).length,
  }), [saldos]);

  if (sel && !saldos.some((x) => x.colaborador_config_id === sel)) return <Card icon="alert" titulo="Saldo não encontrado"><Tabela cols={[{ l: "" }]}><Vazio colSpan={1} variante="no-results" titulo="Nada neste endereço" acao={<window.PtBtn onClick={() => setSel(null)}>Voltar à lista</window.PtBtn>}>O link pode ser de outro negócio ou de um registro removido.</Vazio></Tabela></Card>;
  if (sel) {
    const s = saldos.find((x) => x.colaborador_config_id === sel);
    const c = D.colab(sel);
    const lista = movs[sel] || [];
    const tomSaldo = s.saldo_minutos > 0 ? "ok" : s.saldo_minutos < 0 ? "neg" : "";
    const registrar = () => {
      const m = parseInt(minutos, 10);
      if (!m) { avisar("Informe os minutos do ajuste (negativo para débito).", "warn"); return; }
      if (obs.trim().length < 5) { avisar("A observação do ajuste precisa de pelo menos 5 caracteres — ela é auditada.", "warn"); return; }
      if (refFechada) { avisar("Competência fechada não recebe ajuste — lance na próxima competência aberta.", "warn"); return; }
      const rc = D.comp(refMes);
      setMovs((o) => ({ ...o, [sel]: [{ created_at: "20/08/2026 09:24", data_referencia: (refMes === D.MES ? "20" : String(rc.ate)) + "/" + String(rc.mesNum).padStart(2, "0") + "/" + rc.ano, origem: "AJUSTE_MANUAL", minutos: m, observacao: obs.trim() }, ...(o[sel] || [])] }));
      setSaldos((ss) => ss.map((x) => x.colaborador_config_id === sel ? { ...x, saldo_minutos: x.saldo_minutos + m, updated_at: "20/08/2026 09:24" } : x));
      setMinutos(""); setObs("");
      avisar("Ajuste registrado no ledger — lançamento imutável.", "ok");
    };
    return (
      <>
        <div className="pt-sub">
          <Voltar onClick={() => setSel(null)}>Voltar aos saldos</Voltar>
          <div><h2>{c.nome}</h2><span className="pt-sub-sub">{c.matricula} · {c.cargo} · escala {D.escala(c.escala_atual_id)?.nome || "—"}</span></div>
        </div>
        <div className="pt-cols-2">
          <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <div className="pt-kpis">
              <Kpi label="Saldo atual" valor={D.fmtMin(s.saldo_minutos)} tom={tomSaldo} ln={"atualizado " + s.updated_at} />
              <Kpi label="Lançamentos" valor={lista.length} ln="append-only" />
              <Kpi label="Teto do acordo" valor={D.CONFIG.banco_horas.saldo_maximo_horas + "h"} ln={"piso " + D.CONFIG.banco_horas.saldo_minimo_horas + "h"} />
              <Kpi label="Prazo de compensação" valor={D.CONFIG.banco_horas.prazo_compensacao_meses + " meses"} ln="acordo individual" />
            </div>
            <Card contrato="bancohoras-historico-de-movimentos" icon="list" titulo="Histórico de movimentos" sub={"(" + lista.length + " lançamentos)"}>
              <Tabela cols={[{ l: "Data" }, { l: "Referência" }, { l: "Origem" }, { l: "Minutos", num: true }, { l: "Observação" }]}>
                {lista.length === 0 && <Vazio colSpan={5}>Nenhuma movimentação registrada.</Vazio>}
                {lista.map((m, i) => (
                  <tr key={i}>
                    <td className="mono">{m.created_at}</td>
                    <td className="mono">{m.data_referencia || "—"}</td>
                    <td><Pill tom="neutral" mono>{m.origem}</Pill></td>
                    <td className="num"><Min v={m.minutos} sinal /></td>
                    <td><small style={{ color: "var(--text-dim)" }}>{m.observacao}</small></td>
                  </tr>
                ))}
              </Tabela>
            </Card>
          </div>
          <Card contrato="bancohoras-ajuste-manual" icon="settings" titulo="Ajuste manual" sub="— registra lançamento no ledger (imutável)">
            <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
              <window.PtEscolha label={"Competência"} value={refMes} onChange={(e) => setRefMes(e.target.value)}>
                {D.MESES.map((m) => <option key={m.key} value={m.key}>{m.extenso}{D.situacao(m.key) === "fechado" ? " — fechada" : ""}</option>)}
              </window.PtEscolha>
              {refFechada && <Nota tom="warn" icon="lock" titulo="Competência fechada">O saldo deste mês já foi fechado e não recebe ajuste. Lance o ajuste na próxima competência aberta, com a observação explicando a origem.</Nota>}
              <window.PtCampo label={"Minutos"} req help={<>Ex.: 60 (crédito 1h), −30 (débito 30 min).</>} type="number" value={minutos} onChange={(e) => setMinutos(e.target.value)} placeholder="Use negativo para débito" />
              <window.PtTexto label={"Observação"} req maxLength={500} value={obs} onChange={(e) => setObs(e.target.value)} placeholder="Motivo do ajuste (obrigatório)…" />
              <window.PtBtn primary disabled={refFechada} title={refFechada ? "Competência fechada" : ""} onClick={registrar}><Ic name="check" />Registrar ajuste</window.PtBtn>
              <Nota tom="warn">O ajuste não apaga nem edita movimento anterior: entra como lançamento novo com o seu nome. É assim que a auditoria reconstrói o saldo.</Nota>
            </div>
          </Card>
        </div>
        <Legal>Movimentos de banco de horas são append-only e imutáveis (Portaria MTP 671/2021).</Legal>
      </>
    );
  }

  return (
    <>
      <div className="pt-kpis">
        <Kpi label="Crédito total" valor={D.fmtMin(totais.credito)} tom="ok" ln={totais.comCredito + " colaboradores com crédito"} />
        <Kpi label="Débito total" valor={D.fmtMin(totais.debito)} tom="neg" ln={totais.comDebito + " colaboradores com débito"} />
        <Kpi label="Colaboradores no banco" valor={saldos.length} ln="com escala que permite acúmulo" />
        <Kpi label="Multiplicadores" valor={D.CONFIG.banco_horas.multiplicador_credito + "x / " + D.CONFIG.banco_horas.multiplicador_debito + "x"} ln="crédito / débito" />
      </div>
      <Card contrato="bancohoras-saldos-por-colaborador" icon="coins" titulo="Saldos por colaborador" sub={"(" + saldos.length + " registros)"}>
        <Tabela cols={[{ l: "Colaborador" }, { l: "Matrícula" }, { l: "Escala" }, { l: "Saldo", num: true }, { l: "Última movimentação" }, { l: "Ação", num: true, w: "108px" }]}>
          {saldos.length === 0 && <Vazio colSpan={6}>Nenhum saldo registrado ainda.</Vazio>}
          {pg.fatia([...saldos].sort((x, y) => y.saldo_minutos - x.saldo_minutos)).map((s) => {
            const c = D.colab(s.colaborador_config_id);
            return (
              <tr key={s.colaborador_config_id} className="hit" onClick={() => setSel(s.colaborador_config_id)}>
                <td><b>{c.nome}</b><small>{c.cargo}</small></td>
                <td className="mono">{c.matricula}</td>
                <td>{D.escala(c.escala_atual_id)?.nome || <span className="pt-dim">—</span>}</td>
                <td className="num"><b><Min v={s.saldo_minutos} /></b></td>
                <td className="mono">{s.updated_at}</td>
                <td className="num" onClick={(e) => e.stopPropagation()}><window.PtBtn  onClick={() => setSel(s.colaborador_config_id)}>Detalhes</window.PtBtn></td>
              </tr>
            );
          })}
        </Tabela>
        <Pager p={pg} rotulo="saldos" />
      </Card>
      <Legal>Movimentos de banco de horas são append-only e imutáveis (Portaria MTP 671/2021).</Legal>
    </>
  );
}

// ═══════════════════════════ 4. ESCALAS ═══════════════════════════
// Rota própria (thread 28 onda 3): pt-escalas-create → GET /ponto/escalas/create · pt-escalas-<id>-edit → GET /ponto/escalas/{id}/edit (resource sem show).
function Escalas({ avisar, sub, onSub }) {
  const D = P();
  const { Card, Tabela, Vazio, Pill, PillSimNao, Nota, usePagina, Pager, Ic } = U();
  const [rows, setRows] = useState(D.ESCALAS);
  const idEd = sub && /^\d+-edit$/.test(sub) ? sub.split("-")[0] : null;
  const form = sub === "create" ? { escala: null } : idEd ? { escala: rows.find((r) => String(r.id) === idEd) || null } : null;
  const setForm = (v) => onSub(!v ? null : v.escala ? v.escala.id + "-edit" : "create");
  const [remover, setRemover] = useState(null); // escala pendente de confirmação (Modal do DS, não window.confirm)
  const pg = usePagina(rows.length, 20); // 20/pág = contrato do charter Escalas/Index (Goals)

  const salvar = (f) => {
    if (f.id) { setRows((rs) => rs.map((r) => r.id === f.id ? { ...r, ...f } : r)); avisar("Escala atualizada.", "ok"); }
    else { setRows((rs) => [...rs, { ...f, id: Date.now(), turnos: [] }]); avisar("Escala criada — vincule colaboradores na tela de Colaboradores.", "ok"); }
    setForm(null);
  };

  if (idEd && !form.escala) return <Card icon="alert" titulo="Escala não encontrada"><Tabela cols={[{ l: "" }]}><Vazio colSpan={1} variante="no-results" titulo="Nada neste endereço" acao={<window.PtBtn onClick={() => setForm(null)}>Voltar à lista</window.PtBtn>}>O link pode ser de outro negócio ou de um registro removido.</Vazio></Tabela></Card>;
  if (form) return <EscalaForm escala={form.escala} onSalvar={salvar} onCancelar={() => setForm(null)} />;

  return (
    <>
      <window.PtBarra>
        <span style={{ fontSize: 12, color: "var(--text-dim)" }}>Carga diária e semanal em minutos — 480 = 8h, 2.640 = 44h (CLT padrão).</span>
        
        <window.PtBtn primary onClick={() => setForm({ escala: null })}><Ic name="plus" />Nova escala</window.PtBtn>
      </window.PtBarra>
      <Card contrato="escalas-escalas-cadastradas" icon="calendar" titulo="Escalas cadastradas" sub={"(" + rows.length + " no business)"}>
        <Tabela cols={[{ l: "Código", w: "110px" }, { l: "Nome" }, { l: "Tipo" }, { l: "Carga diária", num: true }, { l: "Carga semanal", num: true }, { l: "Turnos", num: true }, { l: "Banco de horas" }, { l: "Ação", num: true, w: "150px" }]}>
          {rows.length === 0 && <Vazio icon="calendar" colSpan={8}>Nenhuma escala cadastrada.</Vazio>}
          {pg.fatia(rows).map((e) => (
            <tr key={e.id}>
              <td className="mono">{e.codigo || "—"}</td>
              <td><b>{e.nome}</b><small>{(e.turnos[0] && e.turnos[0].entrada + "–" + e.turnos[0].saida) || "sem turno configurado"}</small></td>
              <td><Pill tom="info">{D.TIPOS_ESCALA[e.tipo] || e.tipo}</Pill></td>
              <td className="num">{D.fmtMin(e.carga_diaria_minutos)}</td>
              <td className="num">{D.fmtMin(e.carga_semanal_minutos)}</td>
              <td className="num">{e.turnos.length}</td>
              <td><PillSimNao v={e.permite_banco_horas} sim="Permite" /></td>
              <td className="num">
                <span style={{ display: "inline-flex", gap: 6 }}>
                  <window.PtBtn  onClick={() => setForm({ escala: e })}>Editar</window.PtBtn>
                  {/* D-ESC-DESTROY ([W] 2026-09-14): entra na UI, mas INDISPONÍVEL com vínculo —
                      perder referência de escala é perder histórico de jornada, e a CLT cobra. */}
                  {(() => {
                    const n = D.COLABORADORES.filter((c) => c.escala_atual_id === e.id).length;
                    // O motivo é TEXTO NA CÉLULA, não tooltip: botão `disabled` não emite hover nem
                    // recebe foco, então o Tooltip do DS seria inalcançável ([W]: "com o motivo escrito").
                    return n > 0
                      ? <span className="pt-dim" data-testid={"escala-" + e.id + "-remover-bloqueado"}>Em uso por {n} {n === 1 ? "colaborador" : "colaboradores"}</span>
                      : <window.PtBtn danger onClick={() => setRemover(e)}>Remover</window.PtBtn>;
                  })()}
                </span>
              </td>
            </tr>
          ))}
        </Tabela>
        <Pager p={pg} rotulo="escalas" />
      </Card>
      <Nota tom="info">A gestão detalhada de turnos por dia da semana (entrada, saída para almoço, retorno, saída) é leitura aqui e edição em fase posterior — igual ao Blade de origem.</Nota>
      {remover && (() => {
        const ds = window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};
        const M = ds.Modal;
        const confirmar = () => { setRows((rs) => rs.filter((r) => r.id !== remover.id)); avisar("Escala removida.", "warn"); setRemover(null); };
        if (!M) return null;
        // A API do Modal do DS é { open, onClose, title, children, footer, width } — o rodapé vem
        // em `footer`. tone/confirmLabel/onConfirm NÃO existem e eram ignorados em silêncio.
        return <M open onClose={() => setRemover(null)} title={"Remover " + remover.nome + "?"} width={460}
          footer={<>
            <window.PtBtn onClick={() => setRemover(null)}>Cancelar</window.PtBtn>
            <window.PtBtn danger onClick={confirmar}>Remover escala</window.PtBtn>
          </>}>
          A escala sai da lista e o histórico de jornada dos meses fechados deixa de ter referência de padrão. Não há colaborador vinculado a ela agora.
        </M>;
      })()}
    </>
  );
}

function EscalaForm({ escala, onSalvar, onCancelar }) {
  const D = P();
  const { Card, Tabela, Nota, Voltar } = U();
  const [f, setF] = useState(() => escala || { nome: "", codigo: "", tipo: "FIXA", carga_diaria_minutos: 480, carga_semanal_minutos: 2640, permite_banco_horas: true });
  const set = (k) => (e) => setF((o) => ({ ...o, [k]: e.target.type === "checkbox" ? e.target.checked : e.target.type === "number" ? Number(e.target.value) : e.target.value }));
  const erro = !f.nome.trim() ? "O nome da escala é obrigatório."
    : f.carga_diaria_minutos < 60 || f.carga_diaria_minutos > 600 ? "Carga diária deve ficar entre 60 e 600 minutos."
    : f.carga_semanal_minutos < 0 || f.carga_semanal_minutos > 3600 ? "Carga semanal deve ficar entre 0 e 3.600 minutos." : null;
  return (
    <>
      <div className="pt-sub"><Voltar onClick={onCancelar}>Voltar às escalas</Voltar>
        <div><h2>{escala ? "Editar escala" : "Nova escala"}</h2><span className="pt-sub-sub">{escala ? escala.nome : "cadastro de jornada padrão do business"}</span></div></div>
      <Card contrato="escalaform-dados-da-escala" icon="calendar" titulo={escala ? escala.nome : "Dados da escala"}>
        <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
          <div className="pt-cols">
            <window.PtCampo label={"Nome"} req wide maxLength={120} value={f.nome} onChange={set("nome")} />
            <window.PtCampo label={"Código"} maxLength={30} value={f.codigo || ""} onChange={set("codigo")} />
            <window.PtEscolha label={"Tipo"} req value={f.tipo} onChange={set("tipo")}>
                {Object.entries(D.TIPOS_ESCALA).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </window.PtEscolha>
          </div>
          <div className="pt-cols">
            <window.PtCampo label={"Carga diária (minutos)"} req help={<>{D.fmtMin(f.carga_diaria_minutos)} por dia. Entre 60 e 600.</>} type="number" value={f.carga_diaria_minutos} onChange={set("carga_diaria_minutos")} />
            <window.PtCampo label={"Carga semanal (minutos)"} req help={<>{D.fmtMin(f.carga_semanal_minutos)} por semana. 2.640 = 44h (CLT padrão).</>} type="number" value={f.carga_semanal_minutos} onChange={set("carga_semanal_minutos")} />
            <window.PtCheck checked={!!f.permite_banco_horas} onChange={set("permite_banco_horas")} label={<>Permite acúmulo em banco de horas</>} />
          </div>
          {escala && escala.turnos.length > 0 &&
            <div>
              <div style={{ fontSize: 10, textTransform: "uppercase", letterSpacing: ".06em", color: "var(--text-mute)", margin: "4px 0 6px" }}>Turnos configurados</div>
              <Tabela cols={[{ l: "Dia da semana" }, { l: "Entrada" }, { l: "Saída almoço" }, { l: "Retorno almoço" }, { l: "Saída" }]}>
                {escala.turnos.map((t, i) => (
                  <tr key={i}><td>{t.dia_semana}</td><td className="mono">{t.entrada}</td><td className="mono">{t.saida_almoco}</td><td className="mono">{t.retorno_almoco}</td><td className="mono">{t.saida}</td></tr>
                ))}
              </Tabela>
            </div>}
          <Nota tom="info">Interjornada mínima de {D.CONFIG.clt.interjornada_minima_horas}h (Art. 66 CLT) e intrajornada de {D.CONFIG.clt.intrajornada_minima_minutos} min (Art. 71) são validadas na apuração, não aqui.</Nota>
          <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
            <window.PtBtn  onClick={onCancelar}>Cancelar</window.PtBtn>
            <window.PtBtn primary disabled={!!erro} title={erro || ""} onClick={() => onSalvar(f)}>{escala ? "Atualizar" : "Criar escala"}</window.PtBtn>
          </div>
        </div>
      </Card>
    </>
  );
}

// ═══════════════════════════ 5. COLABORADORES ═══════════════════════════
// Rota própria (thread 28 onda 4): pt-colaboradores-<id>-editar → GET /ponto/colaboradores/{id}/editar.
function Colaboradores({ avisar, onVerEspelho, sub, onSub }) {
  const D = P();
  const { Card, Tabela, Vazio, Pill, PillSimNao, Nota, usePagina, Pager, Ic } = U();
  const [rows, setRows] = useState(D.COLABORADORES);
  const [q, setQ] = useState("");
  const edit = sub && /^\d+-editar$/.test(sub) ? Number(sub.split("-")[0]) : null;
  const setEdit = (v) => onSub(v == null ? null : v + "-editar");

  const busca = q.trim().toLowerCase();
  // Mantém só os 3 últimos dígitos visíveis (LGPD — D-COLAB-CPF).
  const mascara = (v) => { const d = String(v || "").replace(/\D/g, ""); return d ? "•".repeat(Math.max(0, d.length - 3)) + d.slice(-3) : "—"; };
  const [escala, setEscala] = useState("");
  const [status, setStatus] = useState("ativos");
  const lista = rows.filter((c) => {
    if (busca && !(c.nome + " " + c.matricula + " " + (c.cpf || "")).toLowerCase().includes(busca)) return false;
    if (escala && String(c.escala_atual_id) !== escala) return false;
    if (status === "ativos" && c.desligamento) return false;
    if (status === "desligados" && !c.desligamento) return false;
    if (status === "ponto" && !c.controla_ponto) return false;
    if (status === "sem-pis" && c.pis) return false;
    return true;
  });
  const pg = usePagina(lista.length, 25); // 25/pág = contrato do charter Colaboradores/Index (Goals)
  const ultimoPonto = (id) => {
    const dias = D.dias(D.MES, id).filter((d) => d.marcacoes.length);
    const d = dias[dias.length - 1];
    if (!d) return null;
    const m = d.marcacoes[d.marcacoes.length - 1];
    return String(d.dia).padStart(2, "0") + "/08 " + m.hora;
  };

  if (edit && !rows.some((x) => x.id === edit)) return <Card icon="alert" titulo="Colaborador não encontrado"><Tabela cols={[{ l: "" }]}><Vazio colSpan={1} variante="no-results" titulo="Nada neste endereço" acao={<window.PtBtn onClick={() => setEdit(null)}>Voltar à lista</window.PtBtn>}>O link pode ser de outro negócio ou de um registro removido.</Vazio></Tabela></Card>;
  if (edit) {
    const c = rows.find((x) => x.id === edit);
    return <ColaboradorForm colaborador={c} onCancelar={() => setEdit(null)}
      onSalvar={(f) => { setRows((rs) => rs.map((r) => r.id === c.id ? { ...r, ...f } : r)); setEdit(null); avisar("Configuração de ponto salva.", "ok"); }} />;
  }

  return (
    <>
      <window.PtBarra>
        <window.PtCampo label={"Buscar"} wide value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome, matrícula ou CPF" />
        {q && <window.PtBtn  onClick={() => setQ("")}>Limpar</window.PtBtn>}
        <window.PtEscolha label={"Escala"} value={escala} onChange={(e) => setEscala(e.target.value)}>
            <option value="">Todas</option>
            {D.ESCALAS.map((e) => <option key={e.id} value={e.id}>{e.nome}</option>)}
          </window.PtEscolha>
        <window.PtEscolha label={"Situação"} value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="ativos">Ativos</option>
            <option value="ponto">Só quem controla ponto</option>
            <option value="sem-pis">Sem PIS cadastrado</option>
            <option value="desligados">Desligados</option>
            <option value="todos">Todos</option>
          </window.PtEscolha>
        
        <span style={{ fontSize: 12, color: "var(--text-dim)" }}>{lista.length} de {rows.length} colaboradores</span>
      </window.PtBarra>
      <Card contrato="colaboradores-colaboradores" icon="database" titulo="Colaboradores" sub={"(" + lista.length + " encontrados)"}>
        <Tabela cols={[{ l: "Matrícula", w: "92px" }, { l: "Nome" }, { l: "CPF / PIS" }, { l: "Escala" }, { l: "Último ponto" }, { l: "Saldo BH", num: true }, { l: "Controla ponto" }, { l: "Banco de horas" }, { l: "Ação", num: true, w: "180px" }]}>
          {lista.length === 0 && (rows.length === 0
            ? <Vazio icon="database" colSpan={9} variante="first" titulo="Nenhum colaborador cadastrado">Cadastre colaboradores no HRM — eles aparecem aqui automaticamente para a configuração de ponto.</Vazio>
            : <Vazio icon="search" colSpan={9} variante="filtered" titulo="Nenhum colaborador encontrado"
                acao={<window.PtBtn onClick={() => { setQ(""); setEscala(""); setStatus("todos"); }}>{busca ? "Limpar busca" : "Limpar filtros"}</window.PtBtn>}>
                {busca ? <>Nenhum resultado para “{q}”. Tente outro termo ou limpe a busca.</> : "Nenhum colaborador com esse filtro."}
              </Vazio>)}
          {pg.fatia(lista).map((c) => {
            const bh = (D.BH_SALDOS.find((s) => s.colaborador_config_id === c.id) || {}).saldo_minutos;
            const up = c.controla_ponto ? ultimoPonto(c.id) : null;
            return (
            <tr key={c.id} className={c.desligamento ? "folga" : ""}>
              <td className="mono">{c.matricula || "—"}</td>
              <td><b>{c.nome}</b><small>{c.email || "sem e-mail"} · {c.cargo}</small></td>
              {/* D-COLAB-CPF ([W] 2026-09-14): lista é tela de varredura — minimização de dado é o default (LGPD).
                  CPF/PIS inteiros só no form de edição. */}
              <td className="mono">{mascara(c.cpf)}<small>{c.pis ? "PIS " + mascara(c.pis) : <span className="pt-warnt">PIS não cadastrado</span>}</small></td>
              <td>{c.escala_atual_id ? <Pill tom="info">{D.escala(c.escala_atual_id).nome}</Pill> : <span className="pt-dim">—</span>}</td>
              <td className="mono">{up || <span className="pt-dim">—</span>}</td>
              <td className="num">{bh == null ? <span className="pt-dim">—</span> : <span className={bh > 0 ? "pt-pos" : bh < 0 ? "pt-neg" : "pt-dim"}>{D.fmtMin(bh)}</span>}</td>
              <td><PillSimNao v={c.controla_ponto} /></td>
              <td><PillSimNao v={c.usa_banco_horas} /></td>
              <td className="num">
                <span style={{ display: "inline-flex", gap: 6 }}>
                  {c.controla_ponto && <window.PtBtn  onClick={() => onVerEspelho(c.id)}>Espelho</window.PtBtn>}
                  <window.PtBtn  onClick={() => setEdit(c.id)}>Configurar</window.PtBtn>
                </span>
              </td>
            </tr>
            );
          })}
        </Tabela>
        <Pager p={pg} rotulo="colaboradores" />
      </Card>
      <Nota tom="info" titulo="Sobre a vinculação">
        Os colaboradores são mantidos pelo módulo <b>Essentials/HRM</b> do UltimatePOS. Aqui você configura só os parâmetros de ponto (matrícula, CPF/PIS, escala, flags). Nome e e-mail se editam na tela de funcionários do HRM.
      </Nota>
    </>
  );
}

function ColaboradorForm({ colaborador, onSalvar, onCancelar }) {
  const D = P();
  const { Card, Nota, Voltar } = U();
  const c = colaborador;
  const [f, setF] = useState({ matricula: c.matricula || "", cpf: c.cpf || "", pis: c.pis || "", escala_atual_id: c.escala_atual_id || "", admissao: c.admissao, desligamento: c.desligamento || "", controla_ponto: c.controla_ponto, usa_banco_horas: c.usa_banco_horas });
  const set = (k) => (e) => setF((o) => ({ ...o, [k]: e.target.type === "checkbox" ? e.target.checked : e.target.value }));
  return (
    <>
      <div className="pt-sub"><Voltar onClick={onCancelar}>Voltar aos colaboradores</Voltar>
        <div><h2>{c.nome}</h2><span className="pt-sub-sub">{c.cargo} · matrícula {c.matricula || "—"}</span></div></div>
      <div className="pt-cols-2">
        <Card contrato="colaboradorform-configuracao-de-ponto" icon="settings" titulo="Configuração de ponto">
          <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
            <div className="pt-cols">
              <window.PtCampo label={"Matrícula"} maxLength={30} value={f.matricula} onChange={set("matricula")} />
              <window.PtCampo label={"CPF"} maxLength={14} placeholder="000.000.000-00" value={f.cpf} onChange={set("cpf")} />
              <window.PtCampo label={"PIS"} help={<>Sem PIS, a marcação do AFD é rejeitada na importação.</>} maxLength={14} value={f.pis} onChange={set("pis")} />
            </div>
            <window.PtEscolha label={"Escala atual"} wide value={f.escala_atual_id} onChange={set("escala_atual_id")}>
                <option value="">— Sem escala vinculada —</option>
                {D.ESCALAS.map((e) => <option key={e.id} value={e.id}>{e.nome} ({D.TIPOS_ESCALA[e.tipo]})</option>)}
              </window.PtEscolha>
            <div className="pt-cols">
              <window.PtCampo label={"Admissão"} req value={f.admissao} onChange={set("admissao")} />
              <window.PtCampo label={"Desligamento"} help={<>Deixar em branco se ativo.</>} value={f.desligamento} onChange={set("desligamento")} placeholder="dd/mm/aaaa" />
            </div>
            <div className="pt-cols">
              <window.PtCheck checked={!!f.controla_ponto} onChange={set("controla_ponto")} label={<><b>Controla ponto</b> — bate ponto e participa da apuração CLT</>} />
              <window.PtCheck checked={!!f.usa_banco_horas} onChange={set("usa_banco_horas")} label={<><b>Usa banco de horas</b> — HE e débitos acumulam no banco. Exige escala com banco de horas ativo</>} />
            </div>
            <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
              <window.PtBtn  onClick={onCancelar}>Cancelar</window.PtBtn>
              <window.PtBtn primary onClick={() => onSalvar(f)}>Salvar configuração</window.PtBtn>
            </div>
          </div>
        </Card>
        <Card contrato="colaboradorform-dados-do-hrm" icon="database" titulo="Dados do HRM">
          <div className="pt-ficha" style={{ gridTemplateColumns: "1fr" }}>
            <div>
              <p><b>Nome:</b> {c.nome}</p>
              <p><b>E-mail:</b> {c.email || "—"}</p>
              <p><b>Cargo:</b> {c.cargo}</p>
              <p><b>ID HRM:</b> <span className="mono">{c.user_id}</span></p>
            </div>
          </div>
          <div style={{ marginTop: 12 }}>
            <Nota tom="info">Estes dados vêm do Essentials/HRM. Para alterar, vá em <b>Funcionários</b> no menu do UltimatePOS.</Nota>
          </div>
        </Card>
      </div>
    </>
  );
}

// ═══════════════════════════ 6. IMPORTAÇÕES ═══════════════════════════
// Rota própria (thread 28 onda 2): pt-importacoes-<id> → GET /ponto/importacoes/{id} · pt-importacoes-novo → GET /ponto/importacoes/novo.
function Importacoes({ avisar, sub, onSub }) {
  const D = P();
  const { Card, Kpi, Tabela, Vazio, Nota, PillImportacao, Pill, Voltar, usePagina, Pager, Ic } = U();
  const [rows, setRows] = useState(D.IMPORTACOES);
  const sel = sub && /^\d+$/.test(sub) ? Number(sub) : null;
  const setSel = (v) => onSub(v == null ? null : String(v));
  const nova = sub === "novo";
  const setNova = (v) => onSub(v ? "novo" : null);
  const [tipo, setTipo] = useState("AFD");
  const pg = usePagina(rows.length, 20); // 20/pág = contrato do charter Importacoes/Index (Goals)
  const fmtBytes = (b) => b < 1024 ? b + " B" : b < 1048576 ? (b / 1024).toFixed(1) + " KB" : (b / 1048576).toFixed(1) + " MB";

  if (sel && !rows.some((r) => r.id === sel)) return <Card icon="alert" titulo="Importação não encontrada"><Tabela cols={[{ l: "" }]}><Vazio colSpan={1} variante="no-results" titulo="Nada neste endereço" acao={<window.PtBtn onClick={() => setSel(null)}>Voltar à lista</window.PtBtn>}>O link pode ser de outro negócio ou de um registro removido.</Vazio></Tabela></Card>;
  if (sel) {
    const imp = rows.find((r) => r.id === sel);
    const pct = imp.linhas_total ? Math.round(imp.linhas_processadas / imp.linhas_total * 100) : 0;
    return (
      <>
        <div className="pt-sub">
          <Voltar onClick={() => setSel(null)}>Voltar às importações</Voltar>
          <div><h2>Importação #{imp.id}</h2><span className="pt-sub-sub">{imp.nome_arquivo}</span></div>
          <span className="pt-sp" />
          <window.PtBtn  onClick={() => avisar("Download do arquivo original — fora deste protótipo.")}><Ic name="download" />Baixar original</window.PtBtn>
        </div>
        <div className="pt-cols-2">
          <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
            <Card contrato="importacoes-dados-do-arquivo" icon="receipt" titulo="Dados do arquivo">
              <div className="pt-ficha">
                <div>
                  <p><b>ID:</b> <span className="mono">#{imp.id}</span></p>
                  <p><b>Nome:</b> {imp.nome_arquivo}</p>
                  <p><b>Tipo:</b> <Pill tom="info" mono>{imp.tipo}</Pill></p>
                  <p><b>Tamanho:</b> {fmtBytes(imp.tamanho_bytes)}</p>
                </div>
                <div>
                  <p><b>Estado:</b> <PillImportacao estado={imp.estado} /></p>
                  <p><b>Usuário:</b> {imp.usuario}</p>
                  <p><b>Importado em:</b> {imp.created_at}</p>
                  <p><b>Iniciado em:</b> {imp.iniciado_em || "—"}</p>
                  <p><b>Concluído em:</b> {imp.concluido_em || "—"}</p>
                </div>
              </div>
              <div style={{ marginTop: 12 }}>
                <div style={{ fontSize: 10, textTransform: "uppercase", letterSpacing: ".06em", color: "var(--text-mute)", marginBottom: 4 }}>Hash SHA-256</div>
                <div className="pt-hash">{imp.hash_arquivo}</div>
              </div>
            </Card>
            {imp.log && <Card contrato="importacoes-diagnostico-do-processamento" icon="list" titulo="Diagnóstico do processamento"><pre className="pt-log">{imp.log}</pre></Card>}
            {imp.erros_amostra.length > 0 &&
              <Card contrato="importacoes-amostra-de-erros" icon="alert" titulo="Amostra de erros" sub={"(" + imp.erros_amostra.length + " primeiros)"}>
                <Tabela cols={[{ l: "Linha", w: "80px" }, { l: "NSR", w: "96px" }, { l: "Tipo", w: "60px" }, { l: "Mensagem" }]}>
                  {imp.erros_amostra.map((e, i) => (
                    <tr key={i}><td className="mono">{e.linha}</td><td className="mono">{e.nsr}</td><td className="mono">{e.tipo}</td><td><small style={{ color: "var(--text-dim)" }}>{e.erro}</small></td></tr>
                  ))}
                </Tabela>
              </Card>}
          </div>
          <Card contrato="importacoes-resumo-do-processamento" icon="chart" titulo="Resumo do processamento">
            <div className="pt-kpis" style={{ gridTemplateColumns: "1fr 1fr" }}>
              <Kpi label="Linhas totais" valor={imp.linhas_total.toLocaleString("pt-BR")} />
              <Kpi label="Processadas" valor={imp.linhas_processadas.toLocaleString("pt-BR")} />
              <Kpi label="Marcações criadas" valor={imp.linhas_sucesso.toLocaleString("pt-BR")} tom="ok" />
              <Kpi label="Erros" valor={imp.linhas_erro} tom={imp.linhas_erro ? "neg" : ""} />
            </div>
            {imp.linhas_total > 0 &&
              <div style={{ marginTop: 12 }}>
                <div className="pt-bar"><i style={{ width: pct + "%" }} /></div>
                <div style={{ fontSize: 11, color: "var(--text-mute)", marginTop: 5, fontFamily: "var(--mono)" }}>{pct}% processado</div>
              </div>}
            <div style={{ marginTop: 12 }}>
              <Nota tom="info">Encoding esperado <b>{D.CONFIG.afd.encoding}</b>, até {D.CONFIG.afd.max_filesize_mb} MB, chunk de {D.CONFIG.afd.chunk_size_linhas.toLocaleString("pt-BR")} linhas.</Nota>
            </div>
          </Card>
        </div>
      </>
    );
  }

  if (nova) return (
    <>
      <div className="pt-sub">
        <Voltar onClick={() => setNova(false)}>Voltar às importações</Voltar>
        <div><h2>Nova importação</h2><span className="pt-sub-sub">duplicado (mesmo hash SHA-256) é rejeitado automaticamente</span></div>
      </div>
      <Card contrato="importacoes-upload-do-arquivo" icon="download" titulo="Upload do arquivo" sub="— Portaria MTP 671/2021">
        <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
          <div className="pt-cols">
            <window.PtEscolha label={"Tipo de arquivo"} req value={tipo} onChange={(e) => setTipo(e.target.value)}>
                <option value="AFD">AFD — Arquivo Fonte de Dados</option>
                <option value="AFDT">AFDT legado — Arquivo Fonte de Dados Tratados (só importação)</option>
              </window.PtEscolha>
            <div className="pt-fld wide"><label htmlFor="im-arq">Arquivo <span className="pt-req">*</span></label>
              <input id="im-arq" type="file" />
              <small>Formato texto conforme layout Portaria 671/2021.</small></div>
          </div>
          <Nota tom="info" titulo="Processamento assíncrono">
            O arquivo entra na fila em <b>ProcessarImportacaoAfdJob</b> e é processado em segundo plano — você acompanha o estado na tela de detalhes.
          </Nota>
          <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
            <window.PtBtn  onClick={() => setNova(false)}>Cancelar</window.PtBtn>
            <window.PtBtn primary onClick={() => {
              const id = Math.max(...rows.map((r) => r.id)) + 1;
              setRows((rs) => [{ id, nome_arquivo: "AFD_12345678000100_20260820.txt", tipo, tamanho_bytes: 1490233, estado: "PENDENTE", usuario: "Paulo Mendes", created_at: "20/08/2026 09:26", iniciado_em: null, concluido_em: null, hash_arquivo: "novo-hash-calculado-no-upload", linhas_total: 0, linhas_processadas: 0, linhas_sucesso: 0, linhas_erro: 0, log: "Enfileirado — aguardando worker.", erros_amostra: [] }, ...rs]);
              setNova(false); avisar("Arquivo enfileirado para processamento.", "ok");
            }}>Enviar para processamento</window.PtBtn>
          </div>
        </div>
      </Card>
    </>
  );

  return (
    <>
      <window.PtBarra>
        <span style={{ fontSize: 12, color: "var(--text-dim)" }}>Arquivos duplicados (mesmo hash SHA-256) são rejeitados automaticamente.</span>
        
        <window.PtBtn primary onClick={() => setNova(true)}><Ic name="download" />Nova importação AFD</window.PtBtn>
      </window.PtBarra>


      <Card contrato="importacoes-historico-de-importacoes" icon="download" titulo="Histórico de importações" sub={"(" + rows.length + " arquivos)"}>
        <Tabela cols={[{ l: "ID", w: "62px" }, { l: "Arquivo" }, { l: "Tipo", w: "70px" }, { l: "Tamanho", num: true }, { l: "Estado" }, { l: "Linhas", num: true }, { l: "Usuário" }, { l: "Importado em" }, { l: "Ação", num: true, w: "94px" }]}>
          {rows.length === 0 && <Vazio colSpan={9}>Nenhuma importação AFD realizada ainda.</Vazio>}
          {pg.fatia(rows).map((imp) => (
            <tr key={imp.id} className="hit" onClick={() => setSel(imp.id)}>
              <td className="mono">#{imp.id}</td>
              <td><b style={{ fontFamily: "var(--mono)", fontSize: 11.5 }}>{imp.nome_arquivo}</b><small>{imp.linhas_erro > 0 ? imp.linhas_erro + " linhas com erro" : "sem erros"}</small></td>
              <td><Pill tom="info" mono>{imp.tipo}</Pill></td>
              <td className="num">{fmtBytes(imp.tamanho_bytes)}</td>
              <td><PillImportacao estado={imp.estado} /></td>
              <td className="num">{imp.linhas_processadas.toLocaleString("pt-BR")}<small>de {imp.linhas_total.toLocaleString("pt-BR")}</small></td>
              <td>{imp.usuario}</td>
              <td className="mono">{imp.created_at}</td>
              <td className="num" onClick={(e) => e.stopPropagation()}><window.PtBtn  onClick={() => setSel(imp.id)}>Ver</window.PtBtn></td>
            </tr>
          ))}
        </Tabela>
        <Pager p={pg} rotulo="arquivos" />
      </Card>
    </>
  );
}

// ═══════════════════════════ 7. RELATÓRIOS ═══════════════════════════
function Relatorios({ avisar }) {
  const D = P();
  const { Card, Nota, Legal, Pill, Tabela, Vazio, Ic } = U();
  const [alvo, setAlvo] = useState(null); // relatório escolhido → wizard de filtros
  const [f, setF] = useState({ mes: D.MES, colaborador: "", formato: "pdf" });
  const set = (k) => (e) => setF((o) => ({ ...o, [k]: e.target.type === "checkbox" ? e.target.checked : e.target.value }));
  const [fila, setFila] = useState([]);

  const gerar = () => {
    const comp = D.comp(f.mes);
    const quem = f.colaborador ? D.colab(Number(f.colaborador)).nome : "todos os colaboradores";
    const legal = !!alvo.legal;
    setFila((q) => [{ id: Date.now(), chave: alvo.chave, titulo: alvo.titulo, comp: comp.extenso, quem, formato: legal ? "txt" : f.formato, estado: alvo.disponivel ? "GERADO" : "NAO_IMPLEMENTADO" }, ...q]);
    avisar(alvo.disponivel
      ? alvo.titulo + " gerado para " + comp.extenso + " (" + quem + ")."
      : alvo.titulo + " ainda não tem geração em ReportService — o pedido fica registrado.", alvo.disponivel ? "ok" : "warn");
    setAlvo(null);
  };

  return (
    <>
      <Nota tom="info" titulo="Relatórios disponíveis">
        Escolha o tipo, confira os filtros (competência, colaborador, formato) e gere. AFD e AEJ saem em texto no leiaute oficial da <b>Portaria MTP 671/2021</b>; espelho e gerenciais saem em PDF/CSV. O AFDT não é mais exportado (substituído pelo AEJ) — a importação de AFDT legado continua em Importações.
      </Nota>

      {alvo &&
        <Card contrato="relatorios-gerar" icon="settings" titulo={"Gerar: " + alvo.titulo} sub={alvo.descricao}>
          <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
            <div className="pt-cols">
              <window.PtEscolha label={"Competência"} req value={f.mes} onChange={set("mes")}>
                  {D.MESES.map((m) => <option key={m.key} value={m.key}>{m.extenso}</option>)}
                </window.PtEscolha>
              <window.PtEscolha label={"Colaborador"} wide value={f.colaborador} onChange={set("colaborador")}>
                  <option value="">Todos que controlam ponto</option>
                  {D.COLABORADORES.filter((c) => c.controla_ponto).map((c) => <option key={c.id} value={c.id}>[{c.matricula}] {c.nome}</option>)}
                </window.PtEscolha>
              <window.PtCampo label={"Formato"} help={<>Arquivo legal: texto {D.CONFIG.afd.encoding}, formato fixo do Anexo I.</>} value="TXT (posicional)" readOnly />
            </div>
            {alvo.legal &&
              <Nota contrato="relatorios-anuladas-fixo" tom="info" titulo="Marcações anuladas entram sempre">
                O {alvo.chave.toUpperCase()} sai com <b>todas</b> as marcações do período, inclusive as anuladas e os registros de anulação — a anulação também é registro e o arquivo legal não admite filtro (Portaria MTP 671/2021). Não há opção para tirá-las.
              </Nota>}
            {alvo.legal &&
              <Nota tom="warn">Só gera com a configuração legal do empregador preenchida; período com dado legal ausente é recusado com a contagem do que falta.</Nota>}
            {!alvo.disponivel &&
              <Nota tom="warn">Este relatório ainda não tem geração implementada — no vivo retorna HTTP 501. O pedido entra na fila abaixo para não sumir.</Nota>}
            <div style={{ display: "flex", gap: 8, justifyContent: "flex-end" }}>
              <window.PtBtn  onClick={() => setAlvo(null)}>Cancelar</window.PtBtn>
              <window.PtBtn primary onClick={gerar}><Ic name="download" />Gerar</window.PtBtn>
            </div>
          </div>
        </Card>}

      <div className="pt-relgrid">
        {D.RELATORIOS.map((r) => (
          <div className="pt-rel" key={r.chave}>
            <span className="pt-rel-ic"><Ic name={r.icone} /></span>
            <div style={{ minWidth: 0 }}>
              <b>{r.titulo}</b>
              <small>{r.descricao}</small>
              <span style={{ display: "inline-flex", gap: 6, alignItems: "center" }}>
                <window.PtBtn primary={r.disponivel} onClick={() => { setAlvo(r); setF((o) => ({ ...o, formato: r.legal ? "txt" : "pdf" })); }}>Gerar</window.PtBtn>
                {!r.disponivel && <Pill tom="warn">em implementação</Pill>}
              </span>
            </div>
          </div>
        ))}
      </div>

      {fila.length > 0 &&
        <Card contrato="relatorios-pedidos-desta-sessao" icon="list" titulo="Pedidos desta sessão" sub={"(" + fila.length + ")"}>
          <Tabela cols={[{ l: "Relatório" }, { l: "Competência" }, { l: "Escopo" }, { l: "Formato", w: "80px" }, { l: "Estado", w: "150px" }]}>
            {fila.map((q) => (
              <tr key={q.id}>
                <td><b>{q.titulo}</b></td>
                <td>{q.comp}</td>
                <td><small style={{ color: "var(--text-dim)" }}>{q.quem}</small></td>
                <td><Pill tom="neutral" mono>{q.formato}</Pill></td>
                <td><Pill tom={q.estado === "GERADO" ? "ok" : "warn"} mono>{q.estado}</Pill></td>
              </tr>
            ))}
          </Tabela>
        </Card>}

      <Legal>Relatórios legais (AFD e AEJ) seguem o leiaute oficial da Portaria MTP 671/2021 e saem a qualquer momento, sem depender do fechamento: o AFD lê <span className="mono">ponto_marcacoes</span> (append-only) e o AEJ lê a apuração (ADR 0420).</Legal>
    </>
  );
}

// ═══════════════════════════ 8. CONFIGURAÇÕES ═══════════════════════════
function Dl({ children }) { return <dl className="pt-dl">{children}</dl>; }
function Li({ t, children, lei }) { return <><dt>{t}</dt><dd>{children}{lei && <span className="lei">{lei}</span>}</dd></>; }

// Rota própria: pt-configuracoes-reps → GET /ponto/configuracoes/reps (página viva que o protótipo abria por estado).
function Configuracoes({ avisar, sub, onSub }) {
  const D = P();
  const { Card, Nota, Tabela, Vazio, Pill, PillSimNao, Voltar, Ic } = U();
  const c = D.CONFIG;
  const tela = sub === "reps" ? "reps" : "config";
  const setTela = (v) => onSub(v === "reps" ? "reps" : null);
  const [reps, setReps] = useState(D.REPS);
  const [f, setF] = useState({ tipo: "REP_P", identificador: "", descricao: "", local: "", cnpj: "" });
  const set = (k) => (e) => setF((o) => ({ ...o, [k]: e.target.value }));

  if (tela === "reps") {
    const erro = f.identificador.length !== 17 ? "O identificador tem exatamente 17 caracteres: CNPJ (14 dígitos) + sequencial do dispositivo (3 dígitos) — Portaria MTP 671/2021 Anexo I."
      : !f.descricao.trim() ? "A descrição é obrigatória." : null;
    return (
      <>
        <div className="pt-sub"><Voltar onClick={() => setTela("config")}>Voltar às configurações</Voltar>
          <div><h2>Dispositivos REP</h2><span className="pt-sub-sub">Registrador Eletrônico de Ponto · {reps.length} cadastrados</span></div></div>
        <div className="pt-cols-2">
          <Card contrato="configuracoes-reps-cadastrados" icon="list" titulo="REPs cadastrados" sub={"(" + reps.length + ")"}>
            <Tabela cols={[{ l: "Tipo", w: "84px" }, { l: "Identificador" }, { l: "Descrição" }, { l: "Local" }, { l: "CNPJ" }]}>
              {reps.length === 0 && <Vazio colSpan={5}>Nenhum REP cadastrado ainda.</Vazio>}
              {reps.map((r) => (
                <tr key={r.id}>
                  <td><Pill tom="info" mono>{r.tipo.replace("_", "-")}</Pill></td>
                  <td className="mono">{r.identificador}</td>
                  <td>{r.descricao}</td>
                  <td><small style={{ color: "var(--text-mute)" }}>{r.local || "—"}</small></td>
                  <td className="mono">{r.cnpj || "—"}</td>
                </tr>
              ))}
            </Tabela>
          </Card>
          <Card contrato="configuracoes-cadastrar-novo-rep" icon="plus" titulo="Cadastrar novo REP">
            <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
              <window.PtEscolha label={"Tipo"} req value={f.tipo} onChange={set("tipo")}>
                  <option value="REP_P">REP-P (Programa/mobile)</option>
                  <option value="REP_C">REP-C (Convencional)</option>
                  <option value="REP_A">REP-A (Alternativo)</option>
                </window.PtEscolha>
              <window.PtCampo label={"Identificador (17 caracteres)"} req help={<>CNPJ (14) + sequencial (3), conforme Portaria MTP 671/2021 Anexo I. {f.identificador.length}/17</>} maxLength={17} value={f.identificador} onChange={set("identificador")} placeholder="12345678000100001" />
              <window.PtCampo label={"Descrição"} req maxLength={120} value={f.descricao} onChange={set("descricao")} />
              <window.PtCampo label={"Local"} maxLength={120} value={f.local} onChange={set("local")} placeholder="Ex.: Recepção matriz" />
              <window.PtCampo label={"CNPJ"} maxLength={14} value={f.cnpj} onChange={set("cnpj")} placeholder="Somente números (14 dígitos)" />
              <window.PtBtn primary disabled={!!erro} title={erro || ""} onClick={() => {
                setReps((rs) => [...rs, { ...f, id: Date.now() }]);
                setF({ tipo: "REP_P", identificador: "", descricao: "", local: "", cnpj: "" });
                avisar("REP cadastrado — as marcações passam a aceitar o identificador.", "ok");
              }}><Ic name="check" />Cadastrar REP</window.PtBtn>
            </div>
          </Card>
        </div>
      </>
    );
  }

  return (
    <>
      <Nota tom="warn" titulo="Somente leitura">
        Estas configurações vêm de <b>config/pontowr2.php</b>, lido pelo controller via <span className="mono">config('pontowr2')</span>. A edição pela UI não está implementada — para alterar, edite o arquivo e rode <span className="mono">php artisan config:clear</span>. Para os dispositivos, use o <window.PtBtn  style={{ padding: "1px 7px", minHeight: 0 }} onClick={() => setTela("reps")}>cadastro de REPs</window.PtBtn>.
      </Nota>
      <div className="pt-cols">
        <Card contrato="configuracoes-regras-clt-reforma-trabalhista" icon="shield" titulo="Regras CLT / Reforma Trabalhista">
          <Dl>
            <Li t="Tolerância por marcação" lei="Art. 58 §1º CLT">{c.clt.tolerancia_minutos_por_marcacao} min</Li>
            <Li t="Tolerância máxima diária" lei="Art. 58 §1º CLT">{c.clt.tolerancia_maxima_diaria_minutos} min</Li>
            <Li t="Interjornada mínima" lei="Art. 66 CLT">{c.clt.interjornada_minima_horas} h</Li>
            <Li t="Intrajornada mínima" lei="Art. 71 CLT">{c.clt.intrajornada_minima_minutos} min</Li>
            <Li t="Hora noturna ficta" lei="Art. 73 §1º">{c.clt.hora_noturna_ficta_segundos} s</Li>
            <Li t="Adicional noturno" lei="Art. 73 CLT">{c.clt.adicional_noturno_percentual}%</Li>
            <Li t="Limite HE diária" lei="Art. 59 CLT">{c.clt.limite_he_diaria_horas} h</Li>
            <Li t="Adicional HE" lei="Art. 7º XVI CF/88">{c.clt.adicional_he_percentual}%</Li>
            <Li t="Adicional DSR" lei="Lei 605/49">{c.clt.adicional_dsr_percentual}%</Li>
          </Dl>
        </Card>
        <Card contrato="configuracoes-banco-de-horas" icon="coins" titulo="Banco de Horas">
          <Dl>
            <Li t="Habilitado"><PillSimNao v={c.banco_horas.habilitado} /></Li>
            <Li t="Prazo de compensação" lei="Reforma Trabalhista — acordo individual">{c.banco_horas.prazo_compensacao_meses} meses</Li>
            <Li t="Saldo máximo">{c.banco_horas.saldo_maximo_horas} h</Li>
            <Li t="Saldo mínimo">{c.banco_horas.saldo_minimo_horas} h</Li>
            <Li t="Multiplicador crédito">{c.banco_horas.multiplicador_credito}x</Li>
            <Li t="Multiplicador débito">{c.banco_horas.multiplicador_debito}x</Li>
            <Li t="Converter HE em BH automaticamente"><PillSimNao v={c.banco_horas.converter_he_em_bh_default} /></Li>
          </Dl>
        </Card>
        <Card contrato="configuracoes-rep-e-imutabilidade-de-marcacoes" icon="clock" titulo="REP e imutabilidade de marcações">
          <Dl>
            <Li t="Tipos de REP permitidos">{c.rep.tipos_permitidos.map((t) => <Pill key={t} tom="info" mono>{t.replace("_", "-")}</Pill>)}</Li>
            <Li t="Verificar sequência NSR">{c.rep.nsr_verificar_sequencia ? "Sim" : "Não"}</Li>
            <Li t="Assinar marcações (ICP-Brasil)">{c.rep.assinar_marcacoes ? "Sim" : "Não"}</Li>
            <Li t="Certificado ICP configurado" lei={c.rep.certificado_icp_path ? null : "setar PONTO_CERT_ICP_PATH no .env"}>
              <Pill tom={c.rep.certificado_icp_path ? "ok" : "warn"}>{c.rep.certificado_icp_path ? "Sim" : "Não"}</Pill></Li>
            <Li t="Janela de correção">{c.marcacao.janela_correcao_minutos} min</Li>
            <Li t="Append-only forçado">{c.marcacao.forcar_append_only ? "Sim" : "Não"}</Li>
            <Li t="Hash"><span className="mono">{c.marcacao.hash_algoritmo}</span></Li>
          </Dl>
          <div style={{ marginTop: 12 }}>
            <window.PtBtn  onClick={() => setTela("reps")}><Ic name="list" />Gerenciar REPs cadastrados</window.PtBtn>
          </div>
        </Card>
        <Card contrato="configuracoes-afd-importacao-esocial" icon="download" titulo="AFD / Importação · eSocial">
          <Dl>
            <Li t="Encoding"><span className="mono">{c.afd.encoding}</span></Li>
            <Li t="Tamanho máximo">{c.afd.max_filesize_mb} MB</Li>
            <Li t="Chunk de processamento">{c.afd.chunk_size_linhas.toLocaleString("pt-BR")} linhas</Li>
            <Li t="Validar hash de registros">{c.afd.validar_hash_registros ? "Sim" : "Não"}</Li>
            <Li t="Ambiente eSocial"><Pill tom={c.esocial.ambiente === "producao" ? "danger" : "warn"} mono>{c.esocial.ambiente}</Pill></Li>
            <Li t="Eventos">{c.esocial.eventos.map((e) => <Pill key={e} tom="neutral" mono>{e}</Pill>)}</Li>
            <Li t="tpAmb">{c.esocial.tp_amb}</Li>
          </Dl>
        </Card>
        <Card contrato="configuracoes-ia-do-ponto" icon="sparkles" titulo="IA do Ponto" sub="— flags do config, nascem desligadas">
          <Dl>
            <Li t="Master switch"><PillSimNao v={c.ai.enabled} sim="Ligado" nao="Desligado" /></Li>
            <Li t="Classificação de intercorrência"><PillSimNao v={c.ai.classificacao_intercorrencia} sim="Ligado" nao="Desligado" /></Li>
            <Li t="Explicação de divergência"><PillSimNao v={c.ai.explicacao_divergencia} sim="Ligado" nao="Desligado" /></Li>
            <Li t="Geração de justificativa"><PillSimNao v={c.ai.geracao_justificativa} sim="Ligado" nao="Desligado" /></Li>
            <Li t="Modelo"><span className="mono">{c.ai.model}</span></Li>
          </Dl>
        </Card>
      </div>
    </>
  );
}

window.PontoTelas = { Aprovacoes, Intercorrencias, BancoHoras, Escalas, Colaboradores, Importacoes, Relatorios, Configuracoes };
})();
