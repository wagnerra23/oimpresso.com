// manufacturing-producao.jsx — Ondas 2/3/4: ordens de produção, relatório,
// configurações e as pontes com Produtos / Compras / Fila.
// Espelha production/index|create|show|report.blade.php e settings/index.blade.php.
// Expõe window.MfgProducaoView, window.MfgProducaoForm, window.MfgRelatorio, window.MfgConfig.
//
// ADERÊNCIA AO DS (onda A; onda B 2026-09-23): Drawer, Button, Input, Select, Textarea,
// Checkbox, Switch, DatePicker, StatusBadge, Progress, Alert, Tooltip, EmptyState, DataGrid
// (ordens e relatório) e Widget (cartões de Configurações) do bundle compilado. Continuam locais
// e declarados no handoff: os campos numéricos com passo (B-04), a trilha (B-07), os chips de
// permissão (B-08), o rodapé de total (C-06) e o quadro de custo (C-07).
//
// Situação da ordem (medido 23/09/2026): o StatusBadge NÃO tem kind "producao" — ausente do
// StatusKind em StatusBadge.d.ts L3-14 (fonte viva) e do _ds_bundle.js (grep "producao" só acha
// a sidebar, L980). A nota anterior daqui citava "bundle L6537-6540" e não se confirma. Por isso
// tone+label, que o d.ts L34-35 prevê para status que o mapa não conhece.
(() => {
const { useState, useMemo } = React;
const I = window.I;
const G = () => window.MFG;
const Campo = (p) => window.MfgCampo(p);
const ds = () => window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {};

// DatePicker do DS fala Date; o estado da tela é ISO "aaaa-mm-dd" (usado nas comparações
// de período). A ponte é local nos dois sentidos: passar a string crua faz o componente
// interpretar meia-noite UTC e exibir o dia anterior em fuso negativo (medido: 2026-08-01
// aparecia como 31/07/2026 em UTC-3).
const toISO = (d) => { if (!d) return ""; const p = (n) => String(n).padStart(2, "0"); return d.getFullYear() + "-" + p(d.getMonth() + 1) + "-" + p(d.getDate()); };
const fromISO = (s) => { if (!s) return null; const [y, m, d] = s.split("-").map(Number); return new Date(y, m - 1, d); };

// ── Lista de ordens de produção ──
// RECEBIDO DO WAGNER (25/09/2026, handoff 41 / #7979 — prototipo-ui/cowork/Wagner/manufacturing-producao.jsx):
// a aba passou a espelhar o produto vivo (Pages/Manufacturing/Index.tsx): 4 KPIs sobre local+período
// ("Finalizadas" liga o MESMO filtro do checkbox), datas vazias = todas, ordem fixa por data desc sem
// ordenação por coluna nem paginação, botão Limpar com filtro ativo, estado vazio do vivo, Situação à
// esquerda e linha que não abre detalhe. Aqui escrito com os componentes do DS desta pasta (ondas A/B):
// KpiCard nos cartões de leitura e KpiCard variant="filter" no que filtra, como na aba Receitas — o
// KpiCard de leitura do DS não desenha ícone, então só "Finalizadas" leva ícone (no do Wagner os 4
// têm). `KpiFilterCard` é alias @deprecated do variant="filter" (KpiFilterCard.d.ts) — saiu daqui em
// 2026-09-29. Cada cartão leva a linha de apoio (description/sub), como os de Receitas: sem ela a
// faixa media 75px aqui e 98px lá, e trocar de aba fazia a faixa pular (medido a 1280px).
function MfgProducaoView({ producoes, recipes, perms, onNew, onOpen }) {
  const { Select, Checkbox, DatePicker, StatusBadge, DataGrid, EmptyState, Tooltip, Button, KpiCard } = ds();
  const { LOCAIS, consumoOP, fmt, num, fmtDate } = G();
  const [local, setLocal] = useState("Todos");
  const [de, setDe] = useState("");
  const [ate, setAte] = useState("");
  const [soFinal, setSoFinal] = useState(false);
  const noIntervalo = (d) => (!de || d >= de) && (!ate || d <= ate);

  const noPeriodo = useMemo(() => producoes.map((op) => ({ op, c: consumoOP(op, recipes) }))
    .filter(({ op }) => (local === "Todos" || op.local === local) && noIntervalo(op.data)), [producoes, recipes, local, de, ate]);
  const linhas = useMemo(() => noPeriodo.filter(({ op }) => !soFinal || op.final)
    .sort((a, b) => (a.op.data < b.op.data ? 1 : a.op.data > b.op.data ? -1 : 0)), [noPeriodo, soFinal]);
  const totalPeriodo = linhas.reduce((s, l) => s + l.c.total, 0);
  const sum = { total: noPeriodo.length, final: noPeriodo.filter((l) => l.op.final).length, valor: noPeriodo.reduce((s, l) => s + l.c.total, 0) };
  sum.pend = sum.total - sum.final;
  const filtrosAtivos = local !== "Todos" || soFinal || !!de || !!ate;
  const limpar = () => { setLocal("Todos"); setDe(""); setAte(""); setSoFinal(false); };
  const COLS = [
    { key: "data", label: "Data", mono: true },
    { key: "ref", label: "Referência", mono: true },
    { key: "local", label: "Local" },
    { key: "produto", label: "Produto" },
    { key: "qtd", label: "Qtd", align: "right", mono: true },
    { key: "total", label: "Custo total", align: "right", mono: true },
    { key: "unit", label: "Custo unit.", align: "right", mono: true },
    { key: "sit", label: "Situação" },
  ];

  return (
    <>
      <div className="mfg-kpis" data-contract="kpis">
        <KpiCard label="Total" value={sum.total}
          description={local !== "Todos" || de || ate ? "no filtro de local e data" : "ordens cadastradas"} />
        <KpiCard variant="filter" label="Finalizadas" value={sum.final} sub="estoque já movimentado"
          icon={<I.check size={17} />} tone="emerald" selected={soFinal} onClick={() => setSoFinal(!soFinal)} />
        <KpiCard label="Pendentes" value={sum.pend} description="rascunhos, sem movimentar estoque" />
        {/* [TELA] QA 2026-09-29: a descrição dizia "custo congelado nas finalizadas", mas a soma inclui
            o rascunho (sum.valor = todas as ordens do período) — igual à tela viva (summary.total_value).
            O número fica; a descrição passa a dizer o que ele soma. */}
        <KpiCard label="Valor total" value={fmt(sum.valor)} description="ordens do período · rascunho a preço de hoje" />
      </div>
      <div className="mfg-filters">
        <div style={{ width: 180 }}>
          <Select label="Local" value={local} onChange={(e) => setLocal(e.target.value)}>
            <option>Todos</option>{LOCAIS.map((l) => <option key={l}>{l}</option>)}
          </Select>
        </div>
        <div style={{ width: 150 }}><DatePicker label="De" value={fromISO(de)} onChange={(d) => setDe(toISO(d))} /></div>
        <div style={{ width: 150 }}><DatePicker label="Até" value={fromISO(ate)} onChange={(d) => setAte(toISO(d))} /></div>
        <div className="mfg-filters-chk"><Checkbox checked={soFinal} onChange={setSoFinal} label="Só finalizadas" /></div>
        {filtrosAtivos && <div className="mfg-filters-chk"><Button variant="ghost" size="sm" onClick={limpar}><I.x size={12} /> Limpar</Button></div>}
        <span className="sp" />
      </div>

      <div className="mfg-tablewrap">
        {linhas.length > 0 && (
          <div className="mfg-grid">
            <DataGrid caption="Ordens de produção" totalLabel="ordens" columns={COLS} pagination={linhas.length > 25} /* UC-OP-25, 2026-12-22: 25 por página */
              onRowClick={(row) => onOpen && onOpen(row.id)}
              rows={linhas.map(({ op, c }) => ({
                id: op.id,
                cells: {
                  data: fmtDate(op.data), ref: op.ref, local: op.local,
                  produto: { primary: c.r ? c.r.name : "—", sub: c.linhas.length + " ingredientes · " + op.por },
                  qtd: num(op.qtd, 2) + " " + (c.r ? c.r.un : ""),
                  total: <>{fmt(c.total)}{c.congelado != null && (
                    <Tooltip content="custo congelado na data da produção"><span className="mfg-u" tabIndex={0}>fix</span></Tooltip>
                  )}</>,
                  unit: fmt(c.unit),
                  sit: <StatusBadge kind="documento" value={op.final ? "finalizada" : "rascunho"} tone={op.final ? "success" : "outline"} label={op.final ? "Finalizada" : "Rascunho"} />,
                },
              }))} />
          </div>
        )}
        {linhas.length === 0 && (
          <EmptyState variant={filtrosAtivos ? "filtered" : "first"} icon={<I.factory size={18} />}
            title={filtrosAtivos ? "Nenhuma produção no filtro" : "Sem produções cadastradas"}
            description={filtrosAtivos ? "Ajuste ou limpe os filtros pra ver mais resultados." : "Crie a primeira ordem de produção pelo botão \"Nova produção\"."}
            action={filtrosAtivos ? <Button size="sm" onClick={limpar}><I.x size={12} /> Limpar filtros</Button> : null} />
        )}
        {linhas.length > 0 && <p className="mfg-foot">{linhas.length} ordens · custo do período <b>{fmt(totalPeriodo)}</b> · ordens finalizadas mostram o custo congelado na data</p>}
      </div>
    </>
  );
}

// ── Nova / editar produção ──
function MfgProducaoForm({ recipes, producoes, settings, perms, editing, onSave, onCancel }) {
  const { Button, Input, Select, Textarea, Checkbox, DatePicker, Alert } = ds();
  const { LOCAIS, consumoOP, bySku, fmt, num } = G();
  const base = editing || {
    id: null, ref: settings.prefix + String(43 + producoes.length).padStart(4, "0"),
    data: "2026-08-20", local: "Matriz", recipe: recipes[0] ? recipes[0].id : null, qtd: 1, final: false, consumo: null, obs: "", por: "Larissa",
  };
  const [op, setOp] = useState(base);
  const set = (p) => setOp((x) => ({ ...x, ...p }));
  const c = useMemo(() => consumoOP(op, recipes), [op, recipes]);
  const falta = c.linhas.filter((l) => l.q > l.est);
  const travado = settings.travarQtd;
  // [TELA] QA 2026-09-29: com quantidade −3 a ordem era finalizada ("estoque movimentado") com
  // total R$ −44,62 — devolveria insumo ao estoque. Quantidade > 0 e consumo ≥ 0 são obrigatórios.
  const erroQtd = !(op.qtd > 0) ? "Precisa ser maior que zero." : null;
  const negativos = c.linhas.filter((l) => !(l.q >= 0));
  const bloqueio = erroQtd ? "a quantidade a produzir precisa ser maior que zero"
    : negativos.length ? "consumo negativo em " + negativos.map((l) => l.n).join(", ") : null;

  const override = (sku, q) => setOp((x) => ({ ...x, consumo: { ...(x.consumo || {}), [sku]: Number(q) } }));

  return (
    <div className="mfg-ed">
      {/* [B-07] trilha local — a volta é por estado, não por rota */}
      <div className="mfg-crumb">
        <button onClick={onCancel}>Ordens de produção</button><span>/</span><b>{editing ? op.ref : "Nova produção"}</b>
        <span className="sp" />
        <span className="mfg-crumb-meta">consumo calculado da receita · proporcional à quantidade</span>
      </div>

      <div className="mfg-ed-cols">
        <div className="mfg-ed-main">
          <div className="mfg-sec"><span>Consumo de ingredientes</span><span className="ln" /></div>
          <div className="mfg-grp">
            <div className="mfg-ing mfg-ing5 mfg-ing-h"><span className="n">Ingrediente</span><span className="m">Consumo</span><span className="m">Custo unit.</span><span className="m">Subtotal</span><span className="m">Estoque</span></div>
            {c.linhas.map((l) => (
              <div className={"mfg-ing mfg-ing5" + (l.q > l.est ? " falta" : "")} key={l.sku}>
                <span className="n">{l.n}<small>{l.sku} · {l.grupo}{l.mult > 1 ? " · " + num(l.qBase, 2) + " " + l.base : ""}</small></span>
                <span className="m">
                  {/* [B-04] passo de milésimo: campo local */}
                  {!travado
                    ? <input className="mfg-inp num" type="number" min="0" step="0.001" value={Number(l.q.toFixed(3))} aria-label={"Consumo de " + l.n} aria-invalid={!(l.q >= 0) || undefined} style={!(l.q >= 0) ? { borderColor: "var(--color-destructive-fg)" } : undefined} onChange={(e) => override(l.sku, e.target.value)} />
                    : <span>{num(l.q, 3)}</span>}
                  <em className="mfg-u">{l.u}</em>
                </span>
                {/* [TELA] QA 2026-09-29: l.c é o preço por unidade BASE (INS-022 = R$ 108 / L), mas a
                    coluna ao lado mostra a sub-unidade ("galão (5 L)") — lia-se R$ 108 por galão.
                    Mesmo padrão do editor de receita: preço + "/ unidade base". */}
                <span className="m">{fmt(l.c)}<em className="mfg-u">/ {l.base}</em></span>
                <span className="m tot">{fmt(l.sub)}</span>
                <span className={"m" + (l.q > l.est ? " bad" : "")}>{num(l.est, 0)} {l.u}</span>
              </div>
            ))}
            {c.linhas.length === 0 && <p className="mfg-pick-empty">Escolha uma receita com ingredientes.</p>}
          </div>
          {falta.length > 0 && (
            <Alert tone="danger" title={"Estoque insuficiente em " + falta.length + " insumo" + (falta.length > 1 ? "s" : "")}
              action={<Button size="sm" onClick={() => window.__go && window.__go("compras")}>Abrir Compras</Button>}>
              Finalizar vai deixar saldo negativo.
            </Alert>
          )}
          <div className="mfg-form">
            <Textarea label="Observação" rows={2} value={op.obs} onChange={(e) => set({ obs: e.target.value })} placeholder="lote, equipamento, quem executou…" />
          </div>
        </div>

        <aside className="mfg-ed-side">
          <div className="mfg-sec"><span>Ordem</span><span className="ln" /></div>
          <div className="mfg-form">
            <Input label="Referência" help={"prefixo " + settings.prefix + " definido em Configurações"}
              value={op.ref} onChange={(e) => set({ ref: e.target.value })} />
            <div className="mfg-row2">
              <DatePicker label="Data" value={fromISO(op.data)} onChange={(d) => set({ data: toISO(d) })} />
              <Select label="Local" value={op.local} onChange={(e) => set({ local: e.target.value })}>
                {LOCAIS.map((l) => <option key={l}>{l}</option>)}
              </Select>
            </div>
            <Select label="Receita" value={op.recipe || ""} onChange={(e) => set({ recipe: Number(e.target.value), consumo: null })}>
              {recipes.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
            </Select>
            <Campo label={"Quantidade a produzir" + (c.r ? " (" + c.r.un + ")" : "")} erro={erroQtd} hint={c.r ? "receita rende " + num(c.r.qtd, 2) + " " + c.r.un + " por lote" : null}>
              <input className="mfg-inp" type="number" min="0" step="0.01" value={op.qtd} onChange={(e) => set({ qtd: Number(e.target.value), consumo: null })} />
            </Campo>
          </div>

          <div className="mfg-sec"><span>Custo</span><span className="ln" /></div>
          <dl className="mfg-tot">
            <dt>Ingredientes (preço de hoje)</dt><dd>{fmt(c.linhas.reduce((s, l) => s + l.sub, 0))}</dd>
            <dt>Custo extra da receita</dt><dd>{fmt(c.extra || 0)}</dd>
            <hr />
            <dt style={{ fontWeight: 600, color: "var(--text)" }}>{c.congelado != null ? "Total hoje" : "Total da ordem"}</dt>
            <dd style={{ fontSize: 15, fontWeight: 600, color: "var(--accent)" }}>{fmt(c.vivo)}</dd>
            <dt>Custo por unidade</dt><dd>{fmt(op.qtd > 0 ? c.vivo / op.qtd : 0)}</dd>
            {c.congelado != null && <><dt>Custo congelado na produção</dt><dd>{fmt(c.congelado)}</dd></>}
          </dl>
          <div className="mfg-switch-host">
            <Checkbox checked={op.final} onChange={(v) => set({ final: v })} label="Finalizar — dá entrada no produto e baixa os ingredientes" />
          </div>
          {op.final && settings.permitirPreco && <Alert tone="info">Ao finalizar, o preço de custo do produto será atualizado ({fmt(c.unit)}) — comportamento ligado em Configurações.</Alert>}
        </aside>
      </div>

      <div className="mfg-ed-f">
        <span className="sp" />
        {bloqueio && (
          <span role="status" style={{ font: "500 12px/1.4 var(--font-sans)", color: "var(--color-destructive-fg)" }}>⚠ Para salvar: {bloqueio}</span>
        )}
        <Button onClick={onCancel}>Cancelar</Button>
        <Button variant="primary" disabled={!perms.criar || c.linhas.length === 0 || !!bloqueio} onClick={() => onSave(op)}>
          {op.final ? "Salvar e finalizar" : "Salvar rascunho"}
        </Button>
      </div>
    </div>
  );
}

// ── Detalhe da ordem (production/show) ──
function MfgProducaoDrawer({ op, recipes, onClose, onEdit }) {
  const { Drawer, DrawerSection, Button } = ds();
  const { consumoOP, fmt, num, fmtDate } = G();
  const c = consumoOP(op, recipes);
  return (
    <Drawer
      open
      onClose={onClose}
      title={op.ref}
      subtitle={fmtDate(op.data) + " · " + op.local + " · " + (c.r ? c.r.name : "—") + " · " + num(op.qtd, 2) + " " + (c.r ? c.r.un : "") + " · por " + op.por}
      width={680}
      footer={<>
        <Button onClick={onClose}>Fechar</Button>
        <Button variant="primary" onClick={onEdit}><I.pencil size={13} /> Editar ordem</Button>
      </>}>
      <DrawerSection title="Ingredientes consumidos">
        <div className="mfg-grp">
          {c.linhas.map((l) => (
            <div className="mfg-ing" key={l.sku}>
              <span className="n">{l.n}<small>{l.sku} · {l.grupo}</small></span>
              <span className="m">{num(l.q, 3)} {l.u}</span>
              <span className="m">{fmt(l.c)}</span>
              <span className="m tot">{fmt(l.sub)}</span>
            </div>
          ))}
        </div>
      </DrawerSection>
      <DrawerSection title="Custo">
        <dl className="mfg-tot">
          <dt>Ingredientes (preço de hoje)</dt><dd>{fmt(c.linhas.reduce((s, l) => s + l.sub, 0))}</dd>
          <dt>Custo extra</dt><dd>{fmt(c.extra || 0)}</dd>
          <hr />
          <dt style={{ fontWeight: 600, color: "var(--text)" }}>{c.congelado != null ? "Total hoje" : "Total"}</dt>
          <dd style={{ fontSize: 15, fontWeight: 600, color: "var(--accent)" }}>{fmt(c.vivo)}</dd>
          <dt>Custo por unidade</dt><dd>{fmt(op.qtd > 0 ? c.vivo / op.qtd : 0)}</dd>
          <dt>Situação</dt><dd>{op.final ? "Finalizada · estoque movimentado" : "Rascunho · sem movimento de estoque"}</dd>
          {c.congelado != null && <><hr /><dt>Custo congelado na produção</dt><dd>{fmt(c.congelado)}</dd><dt>Mesma receita hoje</dt><dd>{fmt(c.vivo)} ({c.vivo > c.congelado ? "+" : ""}{num((c.congelado ? (c.vivo - c.congelado) / c.congelado * 100 : 0), 1)}%)</dd></>}
        </dl>
        {op.obs && <p className="mfg-note">{op.obs}</p>}
        <p className="mfg-note">Acompanhar na operação: <button className="mfg-link" onClick={() => window.__go && window.__go("fila")}>Fila de produção</button> · <button className="mfg-link" onClick={() => window.__go && window.__go("produtos")}>ficha do produto</button>.</p>
      </DrawerSection>
    </Drawer>
  );
}

// ── Relatório de produção (/manufacturing/report) ──
function MfgRelatorio({ producoes, recipes }) {
  const { DatePicker, Checkbox, Progress, EmptyState, Button, DataGrid } = ds();
  const { consumoOP, fmt, num } = G();
  const [de, setDe] = useState("2026-08-01");
  const [ate, setAte] = useState("2026-08-31");
  const [soFinal, setSoFinal] = useState(true);

  const linhas = useMemo(() => {
    const acc = {};
    producoes.filter((op) => op.data >= de && op.data <= ate && (!soFinal || op.final)).forEach((op) => {
      const c = consumoOP(op, recipes);
      if (!c.r) return;
      const k = c.r.id;
      acc[k] = acc[k] || { name: c.r.name, un: c.r.un, ordens: 0, qtd: 0, custo: 0 };
      acc[k].ordens++; acc[k].qtd += op.qtd; acc[k].custo += c.total;
    });
    return Object.values(acc).sort((a, b) => b.custo - a.custo);
  }, [producoes, recipes, de, ate, soFinal]);
  const tot = linhas.reduce((s, l) => s + l.custo, 0);

  return (
    <>
      <div className="mfg-filters">
        <div style={{ width: 150 }}><DatePicker label="De" value={fromISO(de)} onChange={(d) => setDe(toISO(d))} /></div>
        <div style={{ width: 150 }}><DatePicker label="Até" value={fromISO(ate)} onChange={(d) => setAte(toISO(d))} /></div>
        <div className="mfg-filters-chk"><Checkbox checked={soFinal} onChange={setSoFinal} label="Só finalizadas" /></div>
      </div>
      <div className="mfg-tablewrap">
        {linhas.length > 0 && (
          <div className="mfg-grid">
            <DataGrid caption="Relatório de produção" pagination={false}
              columns={[
                { key: "produto", label: "Produto" },
                { key: "ordens", label: "Ordens", align: "right", mono: true },
                { key: "qtd", label: "Quantidade", align: "right", mono: true },
                { key: "custo", label: "Custo total", align: "right", mono: true },
                { key: "medio", label: "Custo médio", align: "right", mono: true },
                { key: "pct", label: "% do período", align: "right" },
              ]}
              rows={linhas.map((l) => ({
                id: l.name,
                cells: {
                  produto: l.name, ordens: l.ordens, qtd: num(l.qtd, 2) + " " + l.un,
                  custo: fmt(l.custo), medio: fmt(l.qtd > 0 ? l.custo / l.qtd : 0),
                  pct: <span className="mfg-pct">
                    <span className="mfg-pct-bar"><Progress variant="bar" value={tot ? l.custo / tot * 100 : 0} max={100} /></span>
                    <span className="mfg-num dim">{num(tot ? l.custo / tot * 100 : 0, 0)}%</span>
                  </span>,
                },
              }))} />
          </div>
        )}
        {linhas.length === 0 && (
          <EmptyState variant="no-results" icon={<I.chart size={18} />}
            title="Sem produção no período"
            description="Ajuste as datas ou inclua os rascunhos."
            action={<Button size="sm" onClick={() => setSoFinal(false)}>Incluir rascunhos</Button>} />
        )}
        {linhas.length > 0 && <p className="mfg-foot">Custo de produção do período <b>{fmt(tot)}</b> · lançado como entrada de estoque no <button className="mfg-link" onClick={() => window.__go && window.__go("financeiro")}>Financeiro</button></p>}
      </div>
    </>
  );
}

// ── Configurações + permissões (settings/index) ──
function MfgConfig({ settings, setSettings, perms, setPerms }) {
  const { Button, Input, Switch, Widget } = ds();
  const { SETTINGS } = G();
  const [s, setS] = useState(settings);
  const dirty = JSON.stringify(s) !== JSON.stringify(settings);
  return (
    <div className="mfg-cfg">
      <Widget title="Configurações do módulo">
        <div className="mfg-form" style={{ maxWidth: 260 }}>
          <Input label="Prefixo da referência" help="usado na numeração das ordens de produção"
            value={s.prefix} onChange={(e) => setS({ ...s, prefix: e.target.value })} />
        </div>
        <div className="mfg-switch-host">
          <Switch checked={s.travarQtd} onChange={(v) => setS({ ...s, travarQtd: v })}
            label="Bloquear edição da quantidade de ingrediente"
            sublabel="quando ligado, a receita manda: nem editor nem ordem de produção permitem ajustar consumo." />
          <Switch checked={s.permitirPreco} onChange={(v) => setS({ ...s, permitirPreco: v })}
            label="Atualizar preço do produto ao finalizar produção"
            sublabel="propaga o custo unitário calculado para a ficha do produto." />
        </div>
        <div className="mfg-ed-f mfg-inline">
          <span className="mfg-crumb-meta">Fabricação v{SETTINGS.versao}</span>
          <span className="sp" />
          <Button variant="primary" disabled={!dirty} onClick={() => setSettings(s)}>Atualizar</Button>
        </div>
      </Widget>

      <Widget title="Permissões (simulação)">
        <p className="mfg-note">Espelha <code>mfg.receita</code> (ver/criar/editar) e <code>mfg.prod</code>. Sem permissão o botão não aparece — nunca aparece desabilitado.</p>
        {/* [B-08] chips locais: o FilterChip do DS é pílula de filtro ativo com ✕, não seletor */}
        <div className="mfg-chips">
          {[["ver", "Ver receita"], ["criar", "Criar"], ["editar", "Editar"], ["prod", "Acessar produção"]].map(([k, l]) => (
            <button key={k} className={"mfg-chip" + (perms[k] ? " act" : "")} aria-pressed={!!perms[k]} onClick={() => setPerms({ ...perms, [k]: !perms[k] })}>{l}</button>
          ))}
        </div>
      </Widget>

      <Widget title="Integrações">
        <ul className="mfg-int">
          <li><b>Produtos</b> — a receita pertence a uma variação; o custo calculado alimenta a composição. <button className="mfg-link" onClick={() => window.__go && window.__go("produtos")}>abrir Produtos</button></li>
          <li><b>Compras</b> — salvar nota de insumo recalcula todas as receitas que usam o item. <button className="mfg-link" onClick={() => window.__go && window.__go("compras")}>abrir Compras</button></li>
          <li><b>Fila de produção / OS</b> — a ordem finalizada entra na fila do chão de fábrica. <button className="mfg-link" onClick={() => window.__go && window.__go("fila")}>abrir Fila</button></li>
        </ul>
      </Widget>
    </div>
  );
}

Object.assign(window, { MfgProducaoView, MfgProducaoForm, MfgProducaoDrawer, MfgRelatorio, MfgConfig });
})();
