// ponto-fechamento.jsx — Onda 3: o fechamento da competência como FLUXO (não existe no Blade,
// que só tem telas soltas) + painel de conformidade CLT apurado dos próprios dados.
// Regras vindas de Modules/Ponto/Config/config.php: interjornada Art. 66, intrajornada Art. 71
// (60 min acima de 6h; 15 min entre 4h e 6h, §1º), limite de HE Art. 59, hora noturna Art. 73,
// descanso semanal Art. 67, tolerância Art. 58 §1º, sequência de NSR (Portaria 671/2021 Anexo I).
// Expõe window.PontoFechamento = { Fechamento, Conformidade, achados }.
(() => {
const { useState, useMemo, useEffect } = React;
const P = () => window.PONTO;
const U = () => window.PontoUI;

const hm = (s) => { const [h, m] = s.split(":").map(Number); return h * 60 + m; };

// ── Apuração das violações: uma passada pelos dias de quem controla ponto ──
function achados(mes) {
  const D = P();
  const C = D.CONFIG.clt;
  const out = { interjornada: [], intrajornada: [], he: [], noturno: [], dsr: [], nsr: [], impar: [], sem_pis: [] };
  // Minutos entre 22:00 e 05:00 (Art. 73 §2º) num intervalo do mesmo dia ou que vira a meia-noite.
  const noturnos = (ini, fim) => {
    let a = hm(ini), b = hm(fim); if (b < a) b += 24 * 60;
    const faixa = (x, y) => Math.max(0, Math.min(b, y) - Math.max(a, x));
    return faixa(0, 5 * 60) + faixa(22 * 60, 29 * 60) + faixa(46 * 60, 53 * 60);
  };
  D.COLABORADORES.filter((c) => c.controla_ponto && !c.desligamento).forEach((c) => {
    if (!c.pis) out.sem_pis.push({ colab: c, detalhe: "PIS não cadastrado — a linha do AFD é rejeitada na importação" });
    const dias = D.dias(mes, c.id);
    let ultimoNsr = null;
    let seguidos = 0; // dias seguidos com marcação — o 7º sem 24h de descanso viola o Art. 67
    dias.forEach((d, i) => {
      seguidos = d.marcacoes.length ? seguidos + 1 : 0;
      if (seguidos === 7) out.dsr.push({ colab: c, dia: d.dia, valor: "7 dias seguidos", limite: "1 folga de 24h a cada 7 dias", detalhe: "sem descanso semanal desde o dia " + (d.dia - 6) + " — conceder folga ou pagar o dia em dobro (Lei 605/1949)" });
      if (d.folga) return;
      // interjornada: saída do dia anterior → entrada de hoje
      const ant = [...dias.slice(0, i)].reverse().find((x) => !x.folga && x.realizada_saida);
      if (ant && d.realizada_entrada) {
        const gap = 24 * 60 - hm(ant.realizada_saida) + hm(d.realizada_entrada) - (d.dia - ant.dia - 1) * 0;
        const dist = (d.dia - ant.dia - 1) * 24 * 60 + gap;
        if (dist < C.interjornada_minima_horas * 60) out.interjornada.push({ colab: c, dia: d.dia, valor: D.fmtMin(dist), limite: C.interjornada_minima_horas + "h", detalhe: "saiu " + ant.realizada_saida + " dia " + ant.dia + ", entrou " + d.realizada_entrada });
      }
      // intrajornada: 2ª → 3ª marcação. O mínimo depende da jornada (Art. 71): acima de 6h, o da
      // configuração (60 min); acima de 4h e até 6h, 15 min (§1º); até 4h, não há intervalo obrigatório.
      const minimo = d.trabalhado > 360 ? C.intrajornada_minima_minutos : d.trabalhado > 240 ? 15 : 0;
      if (d.marcacoes.length >= 3 && minimo > 0) {
        const almoco = hm(d.marcacoes[2].hora) - hm(d.marcacoes[1].hora);
        if (almoco < minimo) out.intrajornada.push({ colab: c, dia: d.dia, valor: D.fmtMin(almoco), limite: minimo + " min (jornada " + D.fmtMin(d.trabalhado) + ")", detalhe: d.marcacoes[1].hora + " → " + d.marcacoes[2].hora });
      }
      // hora noturna: trabalho entre 22h e 5h sem adicional apurado (Art. 73)
      if (d.realizada_entrada && d.realizada_saida) {
        const n = noturnos(d.realizada_entrada, d.realizada_saida);
        if (n > 0 && !d.adicional_noturno) out.noturno.push({ colab: c, dia: d.dia, valor: D.fmtMin(n) + " noturnos", limite: "adicional " + C.adicional_noturno_percentual + "% e hora de 52'30\"", detalhe: "saída " + d.realizada_saida + " — a apuração não aplicou adicional nem hora reduzida" });
      }
      // limite de HE diária
      const he = d.he_diurna + d.he_noturna;
      if (he > C.limite_he_diaria_horas * 60) out.he.push({ colab: c, dia: d.dia, valor: D.fmtMin(he), limite: C.limite_he_diaria_horas + "h", detalhe: "excedente autorizado? conferir intercorrência do dia" });
      // marcação ímpar (jornada aberta)
      if (d.marcacoes.length % 2 === 1) out.impar.push({ colab: c, dia: d.dia, valor: d.marcacoes.length + " marcações", limite: "par", detalhe: "jornada sem fechamento — apuração fica em DIVERGENCIA" });
      if (d.marcacoes.length === 0 && d.falta > 0) out.impar.push({ colab: c, dia: d.dia, valor: "sem marcação", limite: "par", detalhe: "falta sem intercorrência aplicada" });
      // sequência de NSR
      d.marcacoes.forEach((m) => {
        if (m.origem === "ANULACAO") return;
        if (ultimoNsr != null && m.nsr < ultimoNsr) out.nsr.push({ colab: c, dia: d.dia, valor: "NSR " + m.nsr, limite: "> " + ultimoNsr, detalhe: "NSR fora de ordem no arquivo de origem" });
        ultimoNsr = Math.max(ultimoNsr == null ? m.nsr : ultimoNsr, m.nsr);
      });
    });
  });
  return out;
}

const REGRAS = [
  { id: "impar", icon: "alert", titulo: "Jornada sem fechamento", lei: "marcação ímpar / falta sem justificativa", tom: "warn" },
  { id: "interjornada", icon: "shield", titulo: "Interjornada abaixo do mínimo", lei: "Art. 66 CLT — 11h entre jornadas", tom: "danger" },
  { id: "intrajornada", icon: "clock", titulo: "Intrajornada abaixo do mínimo", lei: "Art. 71 CLT — 60 min acima de 6h; 15 min entre 4h e 6h", tom: "danger" },
  { id: "he", icon: "chart", titulo: "Hora extra acima do limite diário", lei: "Art. 59 CLT — 2h/dia", tom: "warn" },
  { id: "noturno", icon: "clock", titulo: "Trabalho noturno sem adicional", lei: "Art. 73 CLT — 22h às 5h, adicional de 20%", tom: "danger" },
  { id: "dsr", icon: "calendar", titulo: "Sem descanso semanal", lei: "Art. 67 CLT — 24h seguidas a cada 7 dias", tom: "danger" },
  { id: "nsr", icon: "receipt", titulo: "NSR fora de sequência", lei: "Portaria 671/2021 Anexo I", tom: "danger" },
  { id: "sem_pis", icon: "database", titulo: "Colaborador sem PIS", lei: "bloqueia AFD e eSocial S-2230", tom: "warn" },
];

// ═══════════════════════════ CONFORMIDADE ═══════════════════════════
function Conformidade({ mes, onVerColaborador }) {
  const D = P();
  const { Card, Kpi, Tabela, Vazio, Nota, Pill } = U();
  const a = useMemo(() => achados(mes), [mes]);
  const comp = D.comp(mes);
  const [regra, setRegra] = useState(REGRAS.find((r) => a[r.id].length)?.id || "impar");
  const total = REGRAS.reduce((n, r) => n + a[r.id].length, 0);
  const bloqueantes = a.interjornada.length + a.intrajornada.length + a.noturno.length + a.dsr.length + a.nsr.length;
  const sel = REGRAS.find((r) => r.id === regra);

  return (
    <>
      {total === 0
        ? <Nota tom="ok" titulo="Competência limpa">Nenhuma violação apurada nas {REGRAS.length} verificações. O AFD sai fiel e o eSocial não trava.</Nota>
        : <Nota tom={bloqueantes ? "danger" : "warn"} titulo={total + (total === 1 ? " apontamento na competência" : " apontamentos na competência")}>
            {bloqueantes > 0
              ? <>{bloqueantes === 1 ? "Um é de regra dura" : bloqueantes + " são de regra dura"} (interjornada, intrajornada, hora noturna, descanso semanal, NSR) — fechar assim expõe a empresa em fiscalização. O resto é conferência.</>
              : <>Nenhum apontamento de regra dura; o que resta é conferência de jornada aberta e hora extra.</>}
          </Nota>}

      <div className="pt-kpis" data-contract="conformidade-regras">
        {REGRAS.map((r) => (
          <Kpi key={r.id} icon={r.icon} label={r.titulo} valor={a[r.id].length} ln={r.lei}
            tom={a[r.id].length === 0 ? "" : r.tom === "danger" ? "neg" : "warn"}
            onClick={() => setRegra(r.id)} />
        ))}
      </div>

      <Card icon="shield" titulo={sel.titulo} sub={sel.lei + " · " + a[regra].length + (a[regra].length === 1 ? " caso" : " casos")}>
        <Tabela cols={[{ l: "Colaborador" }, { l: "Dia", w: "70px" }, { l: "Apurado" }, { l: "Limite" }, { l: "Detalhe" }, { l: "Ação", num: true, w: "112px" }]}>
          {a[regra].length === 0 && <Vazio icon="check" colSpan={6}>Nenhum caso nesta verificação.</Vazio>}
          {a[regra].map((x, i) => (
            <tr key={i}>
              <td><b>{x.colab.nome}</b><small>{x.colab.matricula} · {x.colab.cargo}</small></td>
              <td className="mono">{x.dia ? String(x.dia).padStart(2, "0") + "/" + String(comp.mesNum).padStart(2, "0") : "—"}</td>
              <td><Pill tom={sel.tom === "danger" ? "danger" : "warn"} mono>{x.valor}</Pill></td>
              <td className="mono">{x.limite || "—"}</td>
              <td><small style={{ color: "var(--text-dim)" }}>{x.detalhe}</small></td>
              <td className="num"><window.PtBtn  onClick={() => onVerColaborador(x.colab.id)}>Ver espelho</window.PtBtn></td>
            </tr>
          ))}
        </Tabela>
      </Card>
    </>
  );
}

// ═══════════════════════════ FECHAMENTO ═══════════════════════════
const PASSOS = [
  { id: "checagem", label: "Pré-checagem" },
  { id: "consolidado", label: "Consolidar apuração" },
  { id: "fechado", label: "Fechar competência" },
  // D4 ([W] 2026-09-14): fora do escopo do fechamento — o arquivo fiscal sai por Relatórios.
  { id: "arquivos", label: "AFD / AEJ — em Relatórios" },
];

// `podeFechar` = permissão `ponto.fechar` (D1 [W] 2026-09-14: permissão própria). Quem não a tem
// vê a pré-checagem e os totais, mas não consolida nem fecha.
function Fechamento({ mes, setMes, avisar, onVerColaborador, onIr, intercorrencias, podeFechar = true }) {
  const D = P();
  const { Card, Kpi, Tabela, Vazio, Nota, Legal, Pill, Ic, Confirmar, useSituacao } = U();
  // A situação vem da fonte única (PONTO.situacao): Espelho, Banco de horas e Intercorrências
  // leem a mesma e travam a edição quando o mês fecha.
  const estado = useSituacao(mes);
  const [excecoes, setExcecoes] = useState(0);
  const [pergunta, setPergunta] = useState(null); // "aceitar" | "fechar" → Modal do DS
  useEffect(() => { setExcecoes(0); setPergunta(null); }, [mes]);
  const mudar = (e, msg, tom) => { D.definirSituacao(mes, e); setPergunta(null); avisar(msg, tom); };

  const comp = D.comp(mes);
  const daComp = (br) => { // "dd/mm/aaaa" ou "dd/mm/aaaa hh:mm" dentro da competência
    const p = (br || "").slice(0, 10).split("/");
    return Number(p[1]) === comp.mesNum && Number(p[2]) === comp.ano;
  };
  const a = useMemo(() => achados(mes), [mes]);
  const lista = intercorrencias || D.INTERCORRENCIAS;
  const pendentes = lista.filter((i) => (i.estado === "PENDENTE" || i.estado === "RASCUNHO") && daComp(i.data));
  const divergentes = D.COLABORADORES.filter((c) => c.controla_ponto && !c.desligamento)
    .map((c) => ({ c, n: D.totaisEspelho(D.dias(mes, c.id)).divergencias })).filter((x) => x.n > 0);
  const importando = D.IMPORTACOES.filter((i) => (i.estado === "PROCESSANDO" || i.estado === "PENDENTE") && daComp(i.created_at));
  const duro = a.interjornada.length + a.intrajornada.length + a.noturno.length + a.dsr.length + a.nsr.length;

  const plural = (n, s, p) => n + " " + (n === 1 ? s : p);
  const bloqueios = [
    { id: "diverg", grave: true, titulo: plural(divergentes.reduce((n, x) => n + x.n, 0), "dia em DIVERGENCIA", "dias em DIVERGENCIA"), sub: plural(divergentes.length, "colaborador", "colaboradores") + " — apuração não consolida com dia divergente", acao: "Ver espelhos", ir: () => onIr("espelho"), n: divergentes.reduce((n, x) => n + x.n, 0) },
    { id: "interc", grave: true, titulo: plural(pendentes.length, "intercorrência em aberto", "intercorrências em aberto"), sub: "rascunho ou pendente — decidir antes de consolidar, senão a correção fica fora do mês", acao: "Abrir fila", ir: () => onIr("aprovacoes"), n: pendentes.length },
    { id: "pis", grave: false, titulo: plural(a.sem_pis.length, "colaborador sem PIS", "colaboradores sem PIS"), sub: "o AFD rejeita a linha e o eSocial S-2230 não sobe", acao: "Configurar", ir: () => onIr("colaboradores"), n: a.sem_pis.length },
    { id: "import", grave: false, titulo: plural(importando.length, "importação em andamento", "importações em andamento"), sub: "esperar o worker terminar para não fechar com marcação faltando", acao: "Ver importações", ir: () => onIr("importacoes"), n: importando.length },
    { id: "clt", grave: true, titulo: plural(duro, "violação de regra dura da CLT", "violações de regra dura da CLT"), sub: "interjornada, intrajornada, hora noturna, descanso semanal e NSR — o painel de conformidade lista caso a caso", acao: "Conformidade", ir: () => onIr("conformidade"), n: duro },
  ];
  const abertos = bloqueios.filter((b) => b.n > 0);
  const graves = abertos.filter((b) => b.grave);
  const idxPasso = PASSOS.findIndex((p) => p.id === (estado === "aberto" ? "checagem" : estado));

  const totalMes = D.COLABORADORES.filter((c) => c.controla_ponto && !c.desligamento)
    .reduce((acc, c) => { const t = D.totaisEspelho(D.dias(mes, c.id)); acc.trab += t.trabalhado; acc.he += t.he_diurna + t.he_noturna; acc.falta += t.falta; acc.bh += t.bh_credito - t.bh_debito; return acc; }, { trab: 0, he: 0, falta: 0, bh: 0 });

  return (
    <>
      <window.PtBarra contrato="fechamento-acoes">
        <window.PtEscolha label={"Competência"} value={mes} onChange={(e) => setMes(e.target.value)}>
            {D.MESES.map((m) => <option key={m.key} value={m.key}>{m.extenso}</option>)}
          </window.PtEscolha>
        <div className="pt-fld"><label>Situação</label>
          <div style={{ paddingTop: 4 }}>
            <Pill tom={estado === "fechado" ? "ok" : estado === "consolidado" ? "info" : "warn"}>
              {estado === "fechado" ? "Fechada" : estado === "consolidado" ? "Consolidada" : "Aberta"}
            </Pill>
          </div></div>
        
        {estado === "aberto" && podeFechar && <>
          {graves.length > 0 &&
            <window.PtBtn  title="Consolida registrando os bloqueios aceitos, com o seu nome e a data (não há assinatura digital — D2 [W] 2026-09-14)"
              onClick={() => setPergunta("aceitar")}>Consolidar aceitando os bloqueios</window.PtBtn>}
          <window.PtBtn primary disabled={graves.length > 0}
            title={graves.length ? "Resolva os bloqueios graves — ou consolide aceitando-os" : "Consolida a apuração do mês"}
            onClick={() => { setExcecoes(0); mudar("consolidado", "Apuração consolidada — dias passam a CONSOLIDADO e o espelho vira base do fechamento.", "ok"); }}>
            <Ic name="check" />Consolidar apuração
          </window.PtBtn>
        </>}
        {estado === "consolidado" && podeFechar && <>
          {/* D1 ([W] 2026-09-14): "Reabrir" NÃO existe na v1 — reabrir competência tem consequência em
              fiscalização. Depois de consolidada, correção entra por anulação com trilha de auditoria. */}
          <window.PtBtn primary onClick={() => setPergunta("fechar")}>
            <Ic name="lock" />Fechar competência
          </window.PtBtn>
        </>}
        {estado === "fechado" &&
          <window.PtBtn  title="O fechamento não gera arquivo fiscal (D4 [W] 2026-09-14) — a geração vive em Relatórios"
            onClick={() => onIr("relatorios")}><Ic name="download" />Ir para Relatórios</window.PtBtn>}
      </window.PtBarra>

      <div className="pt-passos" data-contract="fechamento-passos">
        {PASSOS.map((p, i) => (
          <div key={p.id} className={"pt-passo" + (i < idxPasso ? " ok" : i === idxPasso ? " atual" : "")}>
            <span className="n">{i + 1}</span>
            <div><b>{p.label}</b><small>{i === 0 ? abertos.length + " itens abertos" : i === 1 ? "dias → CONSOLIDADO" : i === 2 ? "trava de edição" : "Portaria 671/2021"}</small></div>
          </div>
        ))}
      </div>

      {!podeFechar && estado !== "fechado" &&
        <Nota tom="info" icon="lock" titulo="Você pode conferir, mas não fechar" contrato="fechamento-sem-permissao">
          Consolidar e fechar a competência exige a permissão <b>Fechar competência</b> (<span className="mono">ponto.fechar</span>), dada em Usuários › Perfis.
          A pré-checagem e os totais abaixo ficam visíveis para você resolver os bloqueios.
        </Nota>}
      {pergunta === "aceitar" &&
        <Confirmar titulo={"Consolidar " + comp.extenso + " aceitando os bloqueios?"} confirmar="Consolidar assim mesmo" onCancelar={() => setPergunta(null)}
          onConfirmar={() => { const n = graves.reduce((s, b) => s + b.n, 0); setExcecoes(n); mudar("consolidado", "Consolidada aceitando " + n + " bloqueios — ficam registrados no fechamento com nome e data.", "warn"); }}>
          Os {graves.reduce((s, b) => s + b.n, 0)} bloqueios ficam registrados no fechamento com o seu nome e a data. <b>Não há assinatura digital</b> (D2): é o caminho para quando o mês precisa fechar e a pendência será tratada depois.
        </Confirmar>}
      {pergunta === "fechar" &&
        <Confirmar titulo={"Fechar " + comp.extenso + "?"} confirmar="Fechar competência" onCancelar={() => setPergunta(null)}
          onConfirmar={() => mudar("fechado", "Competência fechada — banco de horas e intercorrências do mês travados; marcação só por anulação com auditoria.", "ok")}>
          A competência não reabre (D1). Depois disso, banco de horas e intercorrências do mês ficam travados, e a marcação só muda por <b>anulação + marcação nova</b>, que entram como ajuste pós-fechamento com autor e motivo.
        </Confirmar>}
      {estado === "consolidado" && excecoes > 0 &&
        <Nota tom="warn" titulo={excecoes + (excecoes === 1 ? " bloqueio aceito na consolidação" : " bloqueios aceitos na consolidação")}>
          Registrados com o nome de Paulo Mendes e a data 20/08/2026 — <b>sem assinatura digital</b> (D2 [W] 2026-09-14).
          Seguem listados abaixo e precisam ser tratados antes do próximo fechamento.
        </Nota>}
      {estado === "fechado" &&
        <Nota tom="ok" titulo={"Competência " + comp.extenso + " fechada"}>
          Apuração, banco de horas e intercorrências do mês estão travados. Marcação errada se corrige no espelho por <b>anulação + marcação nova</b>, com NSR próprio, autor e motivo: o dia passa a <b>Ajustado</b> e a competência não reabre (D1). A original nunca é editada.
        </Nota>}

      <div className="pt-cols-2">
        <Card contrato="fechamento-pre-checagem" icon="alert" titulo="Pré-checagem do fechamento" sub={abertos.length === 0 ? "nada bloqueia" : abertos.length + " itens abertos"}>
          <Tabela cols={[{ l: "Bloqueio" }, { l: "Grau", w: "92px" }, { l: "Ação", num: true, w: "142px" }]}>
            {abertos.length === 0 && <Vazio icon="check" colSpan={3}>Nada pendente — a competência pode consolidar.</Vazio>}
            {abertos.map((b) => (
              <tr key={b.id}>
                <td><b>{b.titulo}</b><small>{b.sub}</small></td>
                <td><Pill tom={b.grave ? "danger" : "warn"}>{b.grave ? "bloqueia" : "conferir"}</Pill></td>
                <td className="num"><window.PtBtn  onClick={b.ir}>{b.acao}</window.PtBtn></td>
              </tr>
            ))}
          </Tabela>
        </Card>

        <Card contrato="fechamento-totais" icon="chart" titulo="Totais da competência" sub="quem controla ponto">
          <div className="pt-kpis" style={{ gridTemplateColumns: "1fr 1fr" }}>
            <Kpi label="Trabalhado" valor={D.fmtMin(totalMes.trab)} />
            <Kpi label="Hora extra" valor={D.fmtMin(totalMes.he)} tom="acc" />
            <Kpi label="Faltas" valor={D.fmtMin(totalMes.falta)} tom={totalMes.falta ? "neg" : ""} />
            <Kpi label="Banco de horas" valor={D.fmtMin(totalMes.bh)} tom={totalMes.bh >= 0 ? "ok" : "neg"} />
          </div>
          <div style={{ marginTop: 12 }}>
            <Nota tom="info">O fechamento não recalcula nada por conta própria: consolida o que a apuração já produziu. Reapurar é ação explícita no cabeçalho do módulo.</Nota>
          </div>
        </Card>
      </div>

      {divergentes.length > 0 &&
        <Card icon="calendar" titulo="Divergências por colaborador" sub="resolver antes de consolidar">
          <Tabela cols={[{ l: "Colaborador" }, { l: "Escala" }, { l: "Dias em divergência", num: true }, { l: "Ação", num: true, w: "112px" }]}>
            {divergentes.map((x) => (
              <tr key={x.c.id} className="hit" onClick={() => onVerColaborador(x.c.id)}>
                <td><b>{x.c.nome}</b><small>{x.c.matricula} · {x.c.cargo}</small></td>
                <td>{D.escala(x.c.escala_atual_id)?.nome || "—"}</td>
                <td className="num"><span className="pt-warnt">{x.n}</span></td>
                <td className="num" onClick={(e) => e.stopPropagation()}><window.PtBtn  onClick={() => onVerColaborador(x.c.id)}>Ver espelho</window.PtBtn></td>
              </tr>
            ))}
          </Tabela>
        </Card>}
      <Legal>Fechamento não apaga histórico: a competência fechada guarda a apuração como estava, e qualquer correção posterior entra como novo lançamento (Portaria MTP 671/2021).</Legal>
    </>
  );
}

window.PontoFechamento = { Fechamento, Conformidade, achados };
})();
