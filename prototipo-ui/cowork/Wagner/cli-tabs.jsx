// CliTabs — adaptador FINO do TabBar do Design System.
//
// ── 2026-09-01: o adaptador encolheu de 151 pra ~60 linhas ─────────────────────────
// O DS passou a aceitar o contrato NO PRÓPRIO <nav> (`...rest` espalhado na raiz +
// `className`, `ariaLabel`, `pad`, `size`, `off`, `icon`, `inset`). Tudo que este arquivo
// fazia por fora — wrapper `display:contents`, escrita de atributo/estilo por render,
// setAttr/setStyle comparando antes de gravar — virou desnecessário e FOI REMOVIDO.
// Era o pedido registrado como "10ª pendência do DS"; foi atendido no bundle de hoje.
//
// Junto com o wrapper caiu o bloqueio das telas de Produto: o travamento da rota vinha
// de embrulhar num <div> um <nav> que é item direto do grid do page-head
// (produto-catalogo.css `.pd-abas{grid-column:1/-1}`). Sem wrapper, não há o que travar.
//
// O que este arquivo AINDA faz (e por que não é desenho):
//   · `n` → `count` — alias do legado `.cli-moduletopnav-n`
//   · `icon:"nome"` → nó, via window.JcIcon / window.I (o DS espera um nó pronto)
//   · classe legada no nav — contratos de tela, regras de posição (.cb-nav, .vb-nav,
//     .jm-tabs, .fx-page>…) e o @media print casam por ela; foram escritas pro <nav>
//   · pad responsivo — as folhas legadas caíam pra 16px em ≤900px; `pad` é prop, não CSS
//   · `warn`/`off` por aba — estados que o TabBar não tem (pendência 11 do DS)
//   · `itensFull` — itens dividindo a largura em partes iguais. Vinha de `flex:1` na
//     classe dos BOTÕES legados (ex. `.om-mobile-tab`), que o TabBar do DS não emite:
//     medido `flexGrow: 0` e dois botões de 115px+70px numa barra de 664px, com 72% dela
//     vazia. `justifyContent` NÃO resolve — os botões continuariam com largura de
//     conteúdo; é preciso escrever `flex` nos filhos.
//     Eu havia usado a existência dessa regra como ARGUMENTO ("as abas esticam porque
//     `.om-mobile-tab{flex:1}`") sem medir que a classe deixou de ser emitida — terceira
//     vez que deixar de emitir removeu o trabalho ÚTIL da classe legada, e a primeira em
//     que o erro foi de raciocínio, não de execução.
// Quando `warn`/`off` existirem por aba no TabBar, este arquivo morre de vez.
// ── 2026-09-01 (2ª correção): a classe legada NÃO entra mais sozinha ──────────────
// Eu vinha acrescentando `cli-moduletopnav` a todo nav, com o argumento de que as regras
// legadas eram "só de LAYOUT". Medi: NÃO são. Elas se dividem em duas famílias, e o
// TabBar do DS escreve geometria INLINE (inline vence folha):
//   · regras que ADICIONAM (padding, flex-wrap) → vencem em silêncio e QUEBRAM o DS.
//     `flex-wrap:wrap` em .os-tabs/.cb-nav/.cd-subnav/.ptr-subtabs/.arq-tabs fazia a
//     fileira empilhar em 2 linhas onde o DS quer rolar com fade — e o syncOverflow do
//     DS nunca disparava, porque com wrap scrollWidth == clientWidth sempre.
//   · regras que ESCONDEM (display:none) → PERDEM em silêncio. `@media print` que
//     suprimia as abas no papel deixou de valer, e `.om-mobile-tabs{display:none}`
//     (barra exclusiva de mobile) passou a aparecer no desktop.
// Herdei as duas famílias sem auditar nenhuma — supor em vez de medir, de novo.
//
// Agora: o gancho estável é `.ds-tabbar`, a classe do próprio DS (honesto: o nav É um
// TabBar do DS). O @media print mira `.ds-tabbar` com !important, que vence inline.
// `className` do chamador continua passando — mas é responsabilidade de quem passa, e
// esconder virou PROP (`hidden`), não efeito colateral de folha.
(() => {
const { useEffect, useRef, useState } = React;

function resolverIcone(icon) {
  if (!icon) return null;
  if (typeof icon === "string") {
    const JcIcon = window.JcIcon;
    // `s={14}` é obrigatório aqui: o JcIcon não tem width/height próprios e a folha que
    // dimensionava o glyph casava a classe LEGADA da fileira (ex. `.jm-tabs .jm-tab-ic`),
    // que o adaptador deixou de emitir — sem tamanho o ícone sumia da aba (4ª vez que
    // deixar de emitir a classe legada removeu o trabalho útil dela). Tamanho é do nó.
    if (JcIcon) return <JcIcon name={icon} className="cli-tabs-ic" s={14} />;
    const F = (window.I || {})[icon];
    return F ? <F size={14} /> : null;
  }
  if (typeof icon === "function") { const F = icon; return <F size={14} />; }
  return icon;
}

let seq = 0;

// ── `pad` NÃO TEM DEFAULT (2026-09-01) ────────────────────────────────────────────
// Este adaptador escreve `paddingInline` INLINE, e inline vence a folha. Eu vinha
// passando `pad` por hábito (14 / 12 / 0) em vez do padding lateral que cada fileira
// TINHA na folha — e aí toda fileira migrada deslocou horizontalmente em relação ao
// conteúdo da própria tela (Conector, Governança, Manufatura, Boletos: aba em 274,
// título em 284). É exatamente a lição que eu já tinha escrito pro header — "o respiro
// lateral é de quem conhece a página, não do adaptador" — e não apliquei aqui.
// Agora: sem `pad`, NADA é escrito e a classe legada (ou o pai) paga o respiro dela.
// Passar `pad` é declaração explícita, com o valor medido na folha daquela fileira.
function CliTabs({ tabs = [], active, onChange, ariaLabel, painelId, pad = null, fullBleed = false, wrap = false, hidden = false, itensFull = false, size, dataContract, style, className }) {
  const TabBar = (window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {}).TabBar;
  const marca = useRef("clitabs-" + (++seq)).current;
  const [estreito, setEstreito] = useState(() => window.matchMedia("(max-width: 900px)").matches);
  useEffect(() => {
    const mq = window.matchMedia("(max-width: 900px)");
    const onMq = (e) => setEstreito(e.matches);
    mq.addEventListener("change", onMq);
    return () => mq.removeEventListener("change", onMq);
  }, []);
  // `null` = não escrever padding nenhum. O degrau de ≤900px só vale quando há valor.
  const padAtual = pad == null ? null : (estreito && pad >= 24 ? 16 : pad);
  const itens = tabs.filter(Boolean);

  // ── ARIA da fileira: PUXADO da produção (2026-09-04) ─────────────────────────────
  // O `PageHeaderTabs` do main escreve `role="tab"` + `aria-selected` + `tabIndex`
  // (roving) + nav ←/→/Home/End; o `TabBar` do DS escreve só `aria-current="page"` na
  // ativa — medido no Painel da Jana: 0 `role="tab"` dentro do `nav.jm-tabs`, então a
  // fileira não existe como tablist pro leitor de tela. A produção está À FRENTE, e a
  // ancoragem manda corrigir o ALVO aqui, não pedir regressão pro Code.
  // Só ACRESCENTA o que o DS não escreve: `aria-current` dele fica onde está.
  useEffect(() => {
    const nav = document.querySelector('[data-cli-tabs="' + marca + '"]');
    if (!nav) return;
    nav.setAttribute("role", "tablist");
    const btns = itens.map((t, k) => nav.children[k]).filter(Boolean);
    btns.forEach((b, k) => {
      const on = active === itens[k].key;
      b.setAttribute("role", "tab");
      b.setAttribute("aria-selected", on ? "true" : "false");
      b.tabIndex = on ? 0 : -1;
      // `painelId`: a tela tem UM tabpanel com o conteúdo da aba ativa. Cada aba ganha
      // id `<painelId>-tab-<key>` e aponta pra ele (aria-controls); o painel usa
      // aria-labelledby com o id da ativa. Sem `painelId`, nada muda.
      if (painelId) { b.id = painelId + "-tab-" + itens[k].key; b.setAttribute("aria-controls", painelId); }
    });
    if (!btns.length) return;
    const onKey = (e) => {
      const i = btns.indexOf(e.target);
      if (i < 0) return;
      let n = i;
      if (e.key === "ArrowLeft") n = (i - 1 + btns.length) % btns.length;
      else if (e.key === "ArrowRight") n = (i + 1) % btns.length;
      else if (e.key === "Home") n = 0;
      else if (e.key === "End") n = btns.length - 1;
      else return;
      e.preventDefault();
      btns[n].focus();
    };
    nav.addEventListener("keydown", onKey);
    return () => nav.removeEventListener("keydown", onKey);
  });

  // warn/off por aba: o TabBar ainda não tem. Casa por índice — o TabBar renderiza um
  // botão por entrada, na ordem. Sem ref disponível (o DS usa o próprio), o nav é
  // encontrado pela marca única passada via `...rest`.
  useEffect(() => {
    const nav = document.querySelector('[data-cli-tabs="' + marca + '"]');
    if (!nav) return;
    itens.forEach((t, k) => {
      const b = nav.children[k];
      if (!b) return;
      b.style.opacity = t.off ? "0.45" : "";
      if (t.off) b.setAttribute("aria-disabled", "true"); else b.removeAttribute("aria-disabled");
      // NUNCA gravar "" aqui. O TabBar do DS escreve `color` INLINE em cada botão
      // (`--text` na ativa, `--text-dim` nas outras); apagar com string vazia deleta esse
      // valor, e o React não o reescreve — a prop dele não mudou. Resultado medido em
      // 2026-09-01: toda aba não-warn nascia PRETA sobre fundo escuro (contraste 2,26:1),
      // e só voltava ao cinza depois de um hover, porque os handlers do DS regravam a cor.
      // Foi por isso que passou por screenshot: a captura pega o estado pós-hover.
      // Regra: efeito que pisa em estilo de terceiro RESTAURA o valor dele, não limpa.
      // Restaurar o valor do DS significa restaurar o que ele ESCREVE hoje, e o TabBar
      // escreve `color: var(--text)` na ativa (o accent dele vai na borda inferior, no
      // fundo soft e no ícone) — eu vinha regravando `var(--accent)`, o que pintava o
      // rótulo da aba ativa de roxo sobre fundo escuro em vez do claro do DS.
      const corDS = active === t.key ? "var(--text)" : "var(--text-dim)";
      b.style.color = t.warn && active !== t.key ? "var(--warn)" : corDS;
      // `itensFull`: divide a largura em partes iguais. `justifyContent` no nav não serve
      // — tem que ser `flex` nos próprios botões. `minWidth:0` pra o texto poder encolher.
      if (itensFull) {
        b.style.flex = "1 1 0";
        b.style.minWidth = "0";
        b.style.justifyContent = "center";
      }
    });
  });

  if (!TabBar) return null;
  return (
    <TabBar
      data-cli-tabs={marca}
      data-contract={dataContract}
      className={className || undefined}
      ariaLabel={ariaLabel}
      inset={padAtual == null ? undefined : padAtual}
      size={size === "sm" ? "sm" : undefined}
      active={active}
      onChange={onChange}
      tabs={itens.map((t) => ({
        key: t.key,
        label: t.label,
        icon: resolverIcone(t.icon),
        count: t.count != null ? t.count : t.n,
        disabled: t.disabled }))}
      style={{
        background: "var(--bg)",
        flexShrink: 0,
        // SEMPRE explícito: sem isto, `flex-wrap:wrap` de folha legada vazava e anulava
        // o scroll horizontal + máscara de fade do TabBar (medido em Orçamentos:
        // 36px de altura viravam 71px em duas linhas a 220px de largura).
        flexWrap: wrap ? "wrap" : "nowrap",
        ...(wrap ? { rowGap: 4, overflowX: "visible" } : null),
        ...(fullBleed && padAtual != null ? { marginInline: -padAtual } : null),
        ...style,
        // `hidden` por último: é a porta de entrada explícita pro que antes vinha de
        // `display:none` em folha e passou a perder pro inline do DS.
        ...(hidden ? { display: "none" } : null) }} />);
}

window.CliTabs = CliTabs;

// OiRotaTabs — submenu de módulo: uma aba por ROTA (abaixo do PageHeader). Clicar troca a rota
// do shell (window.__go), então barra lateral, URL e aba nunca divergem.
function OiRotaTabs({ tabs, ativo, ariaLabel, pad = 24 }) {
  const ir = (k) => { if (k !== ativo) (window.__go || window.__selectRoute)?.(k); };
  return <CliTabs className="oi-rota-tabs" ariaLabel={ariaLabel} pad={pad} active={ativo} onChange={ir} tabs={tabs} />;
}
window.OiRotaTabs = OiRotaTabs;

// OiPageHead — cabeçalho padrão de módulo: PageHeader do DS (título + subtítulo + ações) com o
// respiro de 24px do shell. Substitui o <header className="os-page-h"> artesanal das telas.
function OiPageHead({ titulo, sub, acoes, pad = 24 }) {
  const PH = (window.OfficeImpressoPontoWR2DesignSystem_019dd0 || {}).PageHeader;
  if (!PH) return <header className="os-page-h"><div className="os-page-h-l"><h1>{titulo}</h1>{sub != null && <p>{sub}</p>}</div>{acoes && <div className="os-page-h-r">{acoes}</div>}</header>;
  return <div className="oi-ph" style={{ padding: "0 " + pad + "px" }}><PH title={titulo} subtitle={sub} actions={acoes} /></div>;
}
window.OiPageHead = OiPageHead;
})();
