# PROCESSO_MEMÓRIA_CC — a raiz do meu método (anti-regressão)

> **LER no início de todo chat, junto com STATUS.md.** Este arquivo define COMO a memória de design evolui sem regredir. Ele é a raiz: o Charter, o Register e a ponte pro git são instâncias deste processo.
>
> **Lei suprema deste arquivo:** _REGRESSÃO É INACEITÁVEL._ Nada que foi testado e reprovado volta sem passar pelo registro abaixo. Nada que foi aprovado é desfeito por esquecimento.
>
> ⚠️ **Leia com a [ADR 0438](../../decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) (2026-10-23).** Este método foi escrito para o papel de designer no Cowork ([CC]). Desde a 0438 **a fonte do protótipo é o arquivo em `prototipo-ui/`, editado por PR**, o Artefato serve só para ver e comentar, e o Cowork não é fonte nem rota. Continua valendo: o NÚCLEO (anéis, casos como contrato, defesa que dispara, DS como piso, medir, soberania [W]), o registro de regressões (§5) e os testes de integridade. **Não vale mais** onde o texto diz que o Cowork é autoritativo, que o repo é snapshot read-only, que o DS é espelho de um projeto Cowork, ou que o caminho passa por zip, bundle, `COWORK_NOTES` ou `DesignSync`. Na dúvida entre este arquivo e a 0438, vale a 0438.

---

## ★ NÚCLEO — se ler só isto, já obedece (13 invariantes)

> Síntese estado-da-arte. O resto do arquivo é **detalhe sob demanda**. Isto é o always-read.

1. **Espinha sempre lida:** STATUS + este NÚCLEO + LICOES + o `charter` da tela em foco — antes de propor/mexer. _(🔁 Emenda Onda A #2874: a **autoridade** da espinha é o **git/SSOT** — ADR 0238/0239; STATUS/MEMORY_INDEX seguem always-read mas como **cache derivado**, não autoridade. Ver §13.3 + §17.)_
2. **3 planos:** Sistema (DS/tokens) ⊃ Tela (`charter` lei · `decisoes` debate · `casos` contrato) ⊃ Processo. Camada de cima herda e **nunca contradiz**.
3. **Anéis, fonte única:** 🔍Avaliar→🧪Testar→✅Adotar→⛔Descartar. Adotar→`charter`+`casos`; Descartar→anti-pattern+L-NN. Cada decisão num lugar autoritativo só.
4. **Casos = contrato de não-regressão.** Mudou a tela → roda os casos. Quebrou um ✅ → **PARA, revisa o pensamento, não força** (conserto silencioso proibido).
5. **Defesa que dispara > regra que se lê.** DS-GUARD + casos→CI + testes de integridade. Falhou 2× → sobe de tier (mecaniza), nunca desce.
6. **Reuse-first / DS é piso:** componente do DS; cor só `.<tela>-scope{--accent}`; **nunca** paleta inventada (`--x-*`), **nunca** `.html` de tela na raiz, **nunca** vocabulário paralelo. (L-02/L-21/L-23)
7. **Locator resiliente:** role/`data-testid`, nunca classe CSS (anti quebra-em-silêncio · L-24 · 0244).
8. **Medir é inegociável:** benchmark por sessão (recidiva→0, escapes→0). Sem medição → "não-verificado". Gatilho de reestruturação: recidiva>30% / 2 escapes / lição reincide / confiança<7 → para e conserta.
9. **LICOES append-only:** erro novo → +1 L-NN **e** +1 teste. Nunca deleta/reescreve lição.
10. **Soberania [W]:** constituição/ADR/token/Tier-0 (estética·estratégia·dinheiro·lei) = só [W]. [CC] **propõe**; git = SSOT. Adotar só com OK de [W].
11. **Git:** não afirmo commit; gero ponte zero-toque; **não duplico canal/arquivo** (uso `COWORK_NOTES`). (L-06/L-11/L-15)
12. **Anti-entropia:** doc não-lido → arquiva com lápide (nunca hard-delete). O processo **cabe na leitura ou se mata** (§13.5).
13. **Age, não pergunta:** ação clara+reversível+não-Tier-0 → faço direto. "A ou B?" só no genuinamente subjetivo/Tier-0. (L-25)

> Detalhe de cada um: seções abaixo. Lei formal: **ADR 0243** (R1–R8) + **METODO_TELA_ANTI-REGRESSAO** + **_PROPOSTA-0244**.

---

## 0. Arquitetura (fundamentada)

> Por que esta forma e não outra. O sistema é um **loop de evolução medido e auto-corretivo**, montado sobre padrões maduros — não inventado do zero.

**Os 3 planos** (cada um com velocidade e dono próprios):
```
  🎨 SISTEMA (cross-tela, lento, [W]+ADR)      ← "como tudo DEVERIA funcionar"
     ds-v5/* · REGISTRY_DS_COMPONENTES · BRIEFING · ADR UI-0013 · Cockpit
        ▲ herda tokens/componentes              ▲ padrão de interação sobe quando adotado
  🖥️ TELA (por tela, médio, [CC] propõe)
     <Tela>.charter.md (lei travada) · <Tela>.decisoes.md (debate) · sessions
        ▲ lê no início                          ▲ grava feedback
  ⚙️ PROCESSO (meta, este arquivo)
     anéis · DS-GUARD · Bateria · Manual · Benchmark · Gatilho · Sobrevivência
```

**O loop** (a peça que faz evoluir sem regredir):
```
  Register 🔍Avaliar → 🧪Testar → ✅Adotar → ⛔Descartar
              │            │          │           └─ vira anti-pattern + Lição L-NN
              │            │          └─ gradua pro Charter (lei da tela) + ponte git
              │            └─ protótipo no host · DS-GUARD · Bateria pontua
              └─ pré-flight (ler DS+lições) · Gatilho vigia recidiva
     tudo medido pelo Benchmark · Sobrevivência mantém legível
```

**Fundamentação** (de onde cada peça vem):
- **Anéis Avaliar/Testar/Adotar/Descartar** ← *Technology Radar* (ThoughtWorks).
- **Charter/Register/ADR** ← *charter-first* (L-14) + *ADR* (Nygard) + Decision Register.
- **DS é piso, não teto** ← `_PROPOSTA-ds-harmonizacao.md` (cor por `.<tela>-scope{--accent}`).
- **Cobrança = máquina, não [W]** ← L-16 (defesa que dispara > regra que se lê).
- **Soberania de [W]** ← ADR 0238 (constituição/ADR/token = só [W]; [CC] propõe).
- **Memória manda o git; git = SSOT** ← ADR 0239 / PROTOCOL §10.3.

---

## 1. O modelo — duas velocidades, três camadas, uma ponte

| Camada | Papel | Velocidade | Mora | Soberano? |
|---|---|---|---|---|
| **Register** (`*.decisoes.md`) | chão de debate (opções vivas) | rápida | git, por PR _(até 2026-10-23: Cowork autoritativo)_ | não |
| **Charter** (`*.charter.md`) | constituição da tela (o que fechou) | lenta | git, ao lado do `.tsx` _(até 2026-10-23: Cowork → espelho git)_ | não |
| **ADR** (`memory/decisions/`) | lei (decisão estrutural) | definitiva | git | **SIM — só [W]** |

**Gatilho de git = transição de anel do Register.** Avaliar→Testar fica local. **Testar→Adotar/Descartar** dispara a ponte zero-toque. Fim de chat = snapshot. (Detalhe da ponte no charter da tela.)

## 2. Os anéis (Decision Register · estilo Technology Radar)

`🔍 AVALIAR → 🧪 TESTAR → ✅ ADOTAR → ⛔ DESCARTAR`

- **ADOTAR** → grada pro charter como ✅ (vira lei da tela) e some do debate.
- **DESCARTAR** → vira **anti-pattern** no charter + entrada na §5 abaixo. **Nunca mais é re-proposto sem citar por que foi descartado.**

## 3. Regra de fonte única (descoberta no TESTE-01 — evita desync)

Um item existe em UM lugar autoritativo por vez:
- enquanto em debate → **o Register é a fonte**; a linha no "placar" do charter é só espelho de status (`D-NN`).
- ao graduar → o **texto canônico migra pro charter** (Goals ou Anti-patterns); o Register guarda só uma **lápide de 1 linha** em Graduados/Descartados.
- Proibido descrever a mesma decisão por extenso nos dois arquivos ao mesmo tempo → é assim que se cria contradição.

## 4. Ritual (amarra ao CLAUDE.md)

- **Início de chat:** ler STATUS + este arquivo + Register da tela em foco. Conferir §5 (regressões proibidas) ANTES de propor qualquer coisa.
- **Ao testar algo:** registrar em §6 com nota, ANTES de seguir.
- **Fim de chat:** atualizar Register/§5/§6 + snapshot na ponte. Se pulei isto, é falha minha (LICOES_CC).

---

## 5. 🚫 REGRESSÕES PROIBIDAS (o que foi reprovado — NÃO REPETIR)

> Cada entrada: o que foi tentado · por que caiu · o limite (variante que também é proibida). Se eu propuser algo que bate aqui, eu mesmo barro e cito a entrada.

### 2026-08-08 — Descrever na §15 o NÍVEL DE ENFORCEMENT de cada IT ("advisory"/"duro") em vez de apontar pro script dono
- **o que foi tentado:** a tabela do §15 carregava o nível de enforcement junto da descrição — literalmente `IT2 … — advisory`.
- **por que caiu:** apodreceu **no mesmo dia em que foi escrita**. O [#4005](https://github.com/wagnerra23/oimpresso.com/pull/4005) escreveu "advisory" e o [#4037](https://github.com/wagnerra23/oimpresso.com/pull/4037) promoveu o IT2 a **DURO** — ambos em 2026-07-09 — e a tabela seguiu 30 dias afirmando o contrário do que a máquina faz. Medido nesta sessão comparando linha a linha com `integrity-check.mjs`: **4 das 8 linhas + o Veredito** discordavam (IT2 nível errado · IT5 omitia a janela de frescor · IT6 prometia checagem de paleta que o código não faz · IT7 prometia escopo maior que os 5 alvos reais · Veredito dizia "qualquer IT" onde o código diz "qualquer IT **duro**"). A única linha intacta é a do **IT8** — a única que **aponta pro dono** (`handoff:check`) em vez de restatear.
- **o limite (variante também proibida):** nenhum doc do método (§15, §9, §16, `STATUS.md`) **afirma** nível de enforcement, limiar numérico ou escopo de varredura de uma máquina. Aponta pro dono; se o valor for necessário, cita a **chave** que o define (ex.: `OIMPRESSO_BENCHMARK_STALE_DIAS`), nunca o número. ⚠️ **E não vire gate:** detectar enforcement-restateado por vocabulário foi **medido e reprovado** (130 falso-positivos) em `memory/proibicoes.md` §5 (2026-07-16 · classe LC-10) — a defesa aqui é **subtração** (a tabela para de afirmar), não YAML novo.

### 2026-08-08 — Fechar o IT8 vermelho com `handoff:baseline:write` (congelar a dívida pra "devolver o job ao verde")
- **o que foi tentado:** avaliado nesta sessão como o caminho rápido — a própria mensagem de erro do guard oferece (*"se a mudança é legítima e muda a dívida, rode `npm run handoff:baseline:write`"*).
- **por que caiu:** a dívida **não é legítima — é true-positive**. Os 3 `PROMPT_PARA_CODE_*` de 2026-07-10 ([#4096](https://github.com/wagnerra23/oimpresso.com/pull/4096)/[#4099](https://github.com/wagnerra23/oimpresso.com/pull/4099)) nunca foram citados na fila (nem acima nem abaixo da linha d'água — `grep` = 0 em `COWORK_NOTES.md`), e **um deles, `DS-DOMINIO-RETIRAR-DSV6`, não tem retorno em `CODE_NOTES.md`**: é exatamente a "tarefa invisível" que a §16 Regra 1 existe pra impedir, invisível há 29 dias. Congelar transformaria o último sinal vivo em silêncio permanente.
- **o limite (variante também proibida):** baseline de catraca só se regrava quando a mudança que ela acusa é **deliberada e correta** — nunca pra devolver um job ao verde. Vale pro `handoff-integrity-baseline.json` e qualquer irmão. Antes de regravar, **provar que o acusado é falso-positivo**; sendo verdadeiro, o conserto é **resolver a dívida** (arquivar com lápide o que pousou · enfileirar o que não pousou), e isso é decisão de [W]/[CL], não do baseline. Parente: `memory/proibicoes.md` §5 (2026-07-17, drift-sentinel — "não regrave o baseline sem provar que o instrumento mede o que diz medir").

## 6. 🧪 TESTES & EVOLUÇÕES (pontuados — 0 a 10)

> Registro de cada vez que testei o PRÓPRIO processo (não as features da tela — essas vão no Register). Achei fraqueza → corrigi → re-pontuei. Isto é a prova de que o modelo funciona e a trilha de como melhorou.

### TESTE-01 · Round-trip de graduação (D-01 simulado Testar→Adotar)
- **o que testei:** levei o D-01 mentalmente até ✅ e conferi se os artefatos ficam consistentes.
- **fraqueza achada:** charter (placar) E Register descreviam D-01 por extenso → na graduação, os dois desincronizam (atualizo um, esqueço o outro). **Risco real de contradição.**
- **correção:** criei a **§3 Regra de fonte única** — texto canônico mora num lugar só; o outro vira espelho/lápide.
- **nota:** antes **4/10** (desync provável) → depois **9/10** (fonte única elimina a classe de erro).

### TESTE-02 · Anti-regressão (item descartado re-proposto meses depois)
- **o que testei:** simulei um item reprovado sendo sugerido de novo num chat futuro.
- **fraqueza achada:** se a lápide do descarte não tem o **motivo + o limite da variante**, eu re-proponho uma versão "parecida mas diferente" e regrido na prática.
- **correção:** §5 exige nas entradas: _o que · por que caiu · o limite_. Início de chat obriga ler §5 antes de propor.
- **nota:** antes **5/10** → depois **8.5/10** (depende de eu ler §5 — ver TESTE-04).

### TESTE-03 · Conflito de dois escritores ([W] edita Cowork × snapshot velho no git)
- **o que testei:** [W] vota no Register no Cowork enquanto existe cópia no repo.
- **resultado:** resolvido pela regra **Cowork-autoritativo / repo é snapshot read-only**. Ninguém edita os dois lados.
- ⚠️ **Superado pela [ADR 0438](../../decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) (2026-10-23):** agora há um lado só, o git. O conflito de dois escritores deixou de existir porque o Cowork não escreve mais no protótipo.
- **Protocolo explicitado por [W] em 2026-09-16:** a **última importação válida e aceita prevalece**, mesmo que o Git anterior seja mais extenso. Não fundir nem restaurar versões antigas no espelho; corrigir a origem e importar novamente. Histórico serve para comparação. Gates e escopo de delta permanecem obrigatórios — [ADR 0404](../../decisions/0404-ultimo-importado-e-autoridade-do-espelho.md).
- ⚠️ **Dois eixos, duas respostas — não confundir** ([ADR 0406](../../decisions/0406-o-que-ultimo-importado-decide-emenda-0404.md)). Este "Cowork-autoritativo / repo é snapshot read-only" fala do **conteúdo da conta** dentro de `prototipo-ui/cowork/<dono>/`: ali o pacote vence os bytes, e o que a §14 (emenda Onda A, mais abaixo) chama de *"divergiu do git → o git vence"* **não se aplica** — aquela frase é sobre **canon e lei** (ADR, DS, token, decisão), onde o git é soberano e o Cowork é cache. Um eixo trata de bytes importados; o outro, de autoridade normativa. Ler a frase do eixo errado é o que faz alguém "restaurar do git" um arquivo que a conta acabou de mandar.
- **nota:** **9/10** (simples e robusto; só falha se alguém editar direto no repo — proibido por convenção).

### TESTE-05 · 1ª passada REAL do ciclo (D-01 rodado Avaliar→Testar em produção)
- **o que testei:** o próprio PROCESSO, usado pela 1ª vez de verdade — peguei o D-01 no Register, protótipei (🔍→🧪), testei no host e registrei. O ciclo segurou?
- **o que funcionou:**
  - Register → build → teste → volta pro Register com nota e achados, **sem perder rastro**. O item saiu de 🔍 e está 🧪 com veredito pendente de [W]. ✓
  - Os achados do teste **geraram trabalho rastreável** (D-02 promovido a necessário) em vez de virar TODO solto. ✓
  - Drawer travado **não foi tocado** — a §3/charter segurou o escopo sob a tentação de "melhorar de passagem". ✓
- **fraqueza achada:** a regra "§6 = processo, Register = feature" quase me fez **duplicar** o resultado do teste nos dois lugares. Resolvi pondo o *detalhe* do teste no Register (D-01) e só o *meta* (o ciclo funcionou?) aqui. Mas a fronteira é sutil e pode confundir num chat futuro.
- **correção:** regra de corte explícita → **Register = "o que o teste da feature revelou"; §6 = "o processo se comportou como desenhado?"**. Nunca o mesmo texto nos dois.
- **nota:** **8.5/10** — o ciclo funcionou de ponta a ponta na estreia; -1.5 pela fronteira sutil §6×Register (agora com regra de corte) e pelo limite de verificação (host não roda no meu iframe; dependi do painel do [W]).

### TESTE-06 · DS-GUARD — converter regra FRACA (lembrar de ler) em FORTE (check que dispara)
- **o que testei:** se um check mecânico (`run_script`) pega os anti-padrões da L-23 (paleta inventada, .html de tela na raiz) **sem depender da minha memória**.
- **fraquezas achadas (2):** (1) varredura-árvore inteira flagou **9 arquivos** — a maioria é dívida de migração DS pré-existente → ruído que faz o guard ser ignorado (L-16). (2) o arquivo com "+" no nome (`Venda… NF-e + NFS-e.html`) era **pulado em silêncio** → o guard escondia justo a violação que devia pegar.
- **correções:** (1) o **gate roda só nos arquivos tocados na build** (anti-regressão = não *adicionar* paleta nova); árvore-inteira vira relatório de dívida, não bloqueio. (2) arquivo ilegível = **FALHA alta** ("checar manual"), nunca skip silencioso.
- **resultado:** flagou `venda-arte.css` (`--p-*` ×22) e a venda `.html`; passou `oficina-page.css` (meu D-01, limpo). **Separou meu trabalho bom do ruim** — é o sinal de que é preciso, não teatro.
- **nota:** **8.5/10** — vira tipo-forte de verdade; -1.5 porque em Cowork ninguém roda CI: o disparo depende de eu chamar o guard no fim da build / passar pro verificador (mitigado pela §9, não curado).

### TESTE-07 · Auditoria de integridade com o processo 31 dias sem medição (o gatilho §12 disparando de verdade)
- **o que testei:** rodei a integridade inteira (IT1–IT8 + `ds-guard --all` + os selftests do handoff) numa sessão em que o **próprio IT5 já estava vermelho** — a pergunta não era "o método detecta?", era "**alguém reage** quando ele detecta?".
- **o que funcionou:** as máquinas estavam **certas e dispararam sozinhas**, sem um falso-positivo em 8 sondas. IT5 acusou staleness real (31d, última medição 2026-07-09). IT8 acusou 3 órfãos **reais**. O `handoff:selftest` provou que a catraca morde (fixture ruim → vermelho; abaixo-da-linha → ignorado; baseline → congelado). O `ds-guard --all` deu relatório de dívida (9 arquivos) **sem bloquear**, como desenhado no §8.
- **fraqueza achada (2):**
  1. **Ninguém escuta o vermelho.** IT5 ficou 31d vermelho e o IT8 **29 dias sem um único verde — 75 runs `failure`**, última verde 2026-07-03 (medido em `gh run list`, não inferido). Os dois vivem em job advisory, e **nenhuma máquina vigia "advisory vermelho há N dias"**. Quem trouxe foi **[W]** — não mecanismo. É o TESTE-04 de novo, deslocado: lá o elo fraco era *ler*; aqui é **reagir**.
  2. **A §15 descrevia errado o que as máquinas fazem** — 4 de 8 linhas + o Veredito (detalhe e limite na §5).
- **correção:** (2) corrigida aqui — a tabela para de afirmar enforcement e aponta pro dono. (1) **deliberadamente NÃO corrigida por mim:** subir a defesa um tier (§12 passo 3) é **promover gate**, decisão de [W] (ADR 0271/0275/0336, promoção exige mordida provada); e construir vigia de "advisory vermelho persistente" é máquina nova, que exige **FP medido antes** — run vermelha por flaky/rede contaria como alarme, e isso é medição, não palpite. Fica **reportado com o par candidato nomeado**, não armado. O mesmo vão já está registrado como candidato em `memory/LICOES_CODE.md` **LC-14** (estender o eixo 1 do `cron-watchdog.mjs` pra olhar `conclusion`, não só recência) — **não incrementei o contador de lá**: a *classe* da LC-14 é `ancora-estrutural-que-compara-formatacao`, e o vão-do-ouvinte é o agravante nomeado nela, não a classe. Inflar contador alheio seria o oposto do que o ledger mede.
- **⚠️ sessão paralela (ADR 0119):** enquanto esta rodava, **outra** sessão logou a própria linha do §11 no mesmo dia e mergeou primeiro ([#5433](https://github.com/wagnerra23/oimpresso.com/pull/5433), 1 linha, só o benchmark) — o IT5 já estava verde em `main` quando este PR foi reconciliado. As duas linhas ficam (append por sessão · precedente `2026-06-02 (b)`); esta é a `(b)`. **O que sobra de único aqui é a auditoria** (§15 + §5 + este TESTE), não o destravamento do IT5.
- **emenda a uma premissa da sessão irmã** (append-only — não reescrevo a linha dela): ela concluiu *"IT5 STALE não avermelha PR (`continue-on-error`; 8/8 `success`)"* medindo o `design-memory-gate.yml`, onde o step **é** advisory. Mas o T7 vive em **outro** workflow: `governance-script-tests.yml` L329 roda `design-memory-gate.test.mjs` **sem** `continue-on-error`, e ele assert que `integrity-check` sai 0. Provado por bite-test (`OIMPRESSO_BENCHMARK_STALE_DIAS=-1` → IT5 FAIL → rc=1 → teste rc=1). É a regra da **LC-14** / §5 2026-07-28: *workflow com job advisory + job que morde exige consultar os dois*. Nenhuma das duas medições estava errada — as duas estavam **incompletas em metades diferentes**.
- **nota:** **6.5/10** — cobertura ~9 (as 8 sondas certas, disparando, com selftest que morde) × execução ~5 (um mês sem medição + um true-positive ignorado 29d + [W] teve que trazer). **Dispara o gatilho §12** (confiança < 7).

---

## 7. Chance honesta de funcionar

- **Desenho (camadas, anéis, ponte):** ~**9/10** — é padrão maduro (Radar + ADR + charter), os testes 01–03 fecharam os furos estruturais.
- **Execução no mundo real:** limitada pelo **TESTE-04** (~**6.5/10**) — o modelo só funciona se o **read de início de chat** acontecer sempre. É a única dependência crítica.
- **Veredito:** **funciona, com uma condição não-negociável** — este arquivo precisa estar na lista de leitura obrigatória do CLAUDE.md/STATUS. Se estiver, a chance composta de não-regressão fica **alta (~8/10)**. Se não estiver, despenca pra ~4/10 (vira documento morto). Por isso o próximo passo é cravar o ponteiro.

## 8. DS-GUARD — o check mecânico (defesa tipo-forte)

> Por que existe: regra que depende de eu *lembrar de ler* é fraca (TESTE-04). Este check **dispara sozinho** e pega L-02/L-21/L-23 mesmo se eu pular o pré-flight. **Rodar no fim de toda build visual, ANTES do `done`**, sobre os arquivos tocados. Em build de tela, passar como `task` pro `fork_verifier_agent` também ("rode o DS-GUARD nos arquivos X").

Gate (anti-regressão · só arquivos da build · skip = FALHA, nunca silêncio):
```js
const CHANGED_CSS = [/* *-page.css tocados */], CHANGED_HTML = [/* .html tocados */];
const safeRead = async f => { try { return {ok:1,t:await readFile(f)}; } catch(e){ return {ok:0}; } };
const fams = css => { const d=css.match(/--[\w-]+\s*:\s*(?:oklch\(|#[0-9a-fA-F]{3,8})/g)||[],b={};
  for(const x of d){const m=x.match(/--([a-z]+)-/i);b[m?m[1]:'_']=(b[m?m[1]:'_']||0)+1;} return Object.entries(b).filter(([,n])=>n>=4); };
let fail=0;
for(const f of CHANGED_CSS){const r=await safeRead(f); if(!r.ok){log('! '+f+' ILEGIVEL=FALHA');fail++;continue;}
  const F=fams(r.t); if(F.length){log('X '+f+' paleta '+F.map(([p,n])=>'--'+p+'-*('+n+')'));fail++;}else log('OK '+f);}
for(const f of CHANGED_HTML){const r=await safeRead(f); if(!r.ok){log('! '+f+' ILEGIVEL=FALHA');fail++;continue;}
  if(f!=='oimpresso.com.html'&&/text\/babel/.test(r.t)&&/(createRoot|ReactDOM)/.test(r.t)){log('X '+f+' tela na raiz (L-21)');fail++;}else log('OK '+f);}
log(fail?('BLOQUEIA: '+fail):'limpo');
```
Regras do gate: **paleta inventada** = ≥4 tokens de cor (oklch/hex) com o mesmo prefixo bespoke (cor só por `.<tela>-scope{--accent}`); **tela na raiz** = `.html` com React fora do `oimpresso.com.html`; **ilegível** (char especial no nome) = FALHA manual, nunca passa em silêncio. Árvore-inteira = relatório de dívida (migração DS), **não** bloqueio.

## 9. Bateria de Testes de Evolução — rodar ANTES de "adotar" qualquer proposta

> Toda evolução (feature, refactor, processo) passa por isto antes de graduar 🧪→✅. **MEC** = guard/grep (gate duro: falha = INVÁLIDO). **JULG** = atestado sim/não honesto. Cobre todos os erros já cometidos (L-01…L-23).

| T | Fase | Check | Tipo | Cobre | Duro? |
|---|---|---|---|---|---|
| T1 | grounding | Li STATUS + LICOES + este arquivo + charter+register da tela? | JULG | L-05/14 | — |
| T2 | grounding | (build visual) Li `ds-v5/components.css` + `REGISTRY_DS_COMPONENTES` + harmonização? | JULG | L-23 | — |
| T3 | grounding | (sync/ponte) Li `CODE_NOTES`+`SYNC_LOG`+estado do `main` antes? | JULG | L-09/12/20 | — |
| T4 | soberania | É **proposta**, não decreto? NÃO toquei constituição/ADR/token? | JULG | L-03/08/17 | **DURO** |
| T5 | escopo | Foco confirmado (`questions_v2` se ambíguo)? | JULG | E4 | — |
| T6 | escopo | Evoluindo o que EXISTE, não criando paralelo (1 tema=1 doc)? | JULG | L-21 | **DURO** |
| T7 | build | **DS-GUARD**: sem paleta inventada nos arquivos tocados? | MEC | L-02/23 | **DURO** |
| T8 | build | **DS-GUARD**: sem .html de tela na raiz / arquivo ilegível? | MEC | L-21 | **DURO** |
| T9 | build | Reuse-first: token/componente DS, cor só `.<tela>-scope{--accent}`? | JULG | L-02/10 | — |
| T10 | memória | Decisão nova → registrada (Register/charter); ADR = proposta? | JULG | L-14 | — |
| T11 | memória | Mover/deletar → lápide + trilha do tempo no arquivo? | MEC-parc | L-07/22 | DURO se aplicável |
| T12 | git | Não afirmei commit; gerei ponte zero-toque se vira canon? | JULG | L-06/15 | — |
| T13 | git | Não dupliquei canal/arquivo (uso `COWORK_NOTES`)? | JULG | L-11 | — |
| T14 | verificação | Verificador rodou / DS-GUARD passado a ele na entrega? | MEC | — | **DURO** (build visual) |

**Pontuação:** cada T = peso 1 (T4/T6/T7/T8/T14 contam dobrado). **Veredito:** qualquer **DURO** falho → **INVÁLIDO** (não adota). Senão: ≥90% → válido · 75–89% → condicional (corrigir e re-rodar) · <75% → inválido. Score vai pro Register junto da nota da proposta.

## 10. Manual de Evolução (SOP — "como evoluir sem regredir")

1. **Nasce no Register** como 🔍 AVALIAR (id `D-NN`, contexto, opção, risco). Nunca começa pelo código.
2. **Pré-flight:** Bateria Fase grounding (T1–T3) + soberania (T4) + escopo (T5–T6). Reprovou duro → para aqui.
3. **Protótipo** (🧪 TESTAR): evolui o `*-page.jsx` **no host**, reuse-first; nunca arquivo/vocabulário paralelo.
4. **Pós-build:** rodar **DS-GUARD** (T7–T8) nos arquivos tocados + Fase memória/git (T10–T13). Entrega → verificador com o guard (T14).
5. **Pontuar no Register:** nota da proposta + achados. Score da Bateria registrado.
6. **Graduar:** Bateria ≥90 **e** zero duro-falho **e** **OK de [W]** (Tier 0) → ✅ ADOTAR (texto canônico migra pro charter; sai do debate). Reprovado → ⛔ DESCARTAR (vira anti-pattern no charter + lição L-NN).
7. **Se vira canon:** ponte zero-toque pro git no mesmo turno (L-15); **nunca** afirmar que commitei (L-06).
8. **Fechar:** atualizar charter/register/LICOES/sessão + trilha do tempo nos arquivos (L-22).

> **Regra de corte:** nenhuma evolução é "adotada" sem Bateria ≥90, zero duro-falho e OK de [W]. Erro novo no caminho → vira L-NN **e** um T novo aqui (a bateria cresce com os erros).

## 11. Benchmark de Evolução — o NORTE (medir se estou melhorando)

> Sem medição o processo apodrece: não dá pra saber se evoluo ou regrido. **Logar ao fim de cada sessão.** Norte = recidiva→0, escapes→0, defesa-que-dispara→100%, confiança→9+.

KPIs:
- **Recidiva (%)** = erros novos que **repetem uma L-NN existente** ÷ total de erros da sessão. **É o nº 1.** Meta **0**.
- **Escapes a [W]** = erros que **[W] teve que pegar** (não o guard/verificador). Meta **0**.
- **Defesa-forte (%)** = classes de erro com defesa que **dispara sozinha** ÷ total. Meta **100**.
- **Confiança composta** (cobertura × execução), 0–10. Meta **≥9**.
- **Detecção (shift-left)** = onde o erro foi pego: pré-flight(4) > build(3) > verificador(2) > [W](1). Média **sobe**.
- **Bateria média** das evoluções adotadas. Meta **≥9**.

Log de tendência (append por sessão — NUNCA reescreve):

| Data | Recidiva | Escapes [W] | Defesa-forte | Confiança | Nota |
|---|---|---|---|---|---|
| 2026-06-02 | **75%** (E1=L-02, E2=L-21, E3=L-05) | 1 (detour venda) | 70% | 7.5 | baseline vermelho — o spike disparou a reestruturação desta sessão |
| 2026-06-02 (b) | — (erro novo L-24, não recidiva) | **1** (casos sumiram, pego por [W]) | 70% | 7.5 | runner generalizado regrediu Oficina; corrigido. Decisão: teste estado-da-arte (Playwright+Storybook+data-testid) → `_PROPOSTA-0244`. Escape confirma: defesa atual não pega quebra de wiring. |
| 2026-07-09 | **0%** (0 recidiva; sessão tooling de ponte design↔código) | **0** ([W] não pegou erro; o commit unsigned foi pego pelo stop-hook = guard, não [W]) | +1 nova (gate `data-contract` no lado vivo do map.json dispara sozinho) | 9 (selftests verdes + smoke real no `unificado.map.json`) | ponte design↔código map.json: mecanismo #4020 + deconflito dos 3 eixos (Code Connect=component-registry · arquivo=cowork-map · região=map.json) #4021 + âncora estável `data-contract` #4022. A pergunta [W] "o que conflita com Code Connect?" virou 3 PRs; furo do range-de-linha fechado com âncora estável. |
| 2026-08-08 | **0%** (0 recidiva publicada; 2 quase-LC-08 barrados pela própria medição — "1280px" era **1440** no viewport real, e "tem wrapper" na fonte era **irrelevante** no runtime) | **0** ([W] não pegou erro; o defeito de DS foi pego pelo smoke R1 = verificador) | **queda: −1 classe** — `.os-btn` fora de escopo **não tem defesa que dispare** (ds-guard não cobre, visual-regression não pegou em ~2,5 meses) | 7 (smoke real + controle +/− no runtime; mas o fluxo vivo da Memória **não** foi exercitado — biz=1 sem fatos) | smoke R1 de `/ia/memoria` pós-fatia-D: render ok, console limpo. Achado colateral: os 3 shims deprecados (`Jana`/`Financeiro`/`Ponto` PrimaryButton) emitem `.os-btn`, e no CSS **embarcado** só existem regras `.sells-cowork .os-btn` ⇒ **11 telas** com primary sem `padding`/`radius`/`nowrap`, mascarado pelo `style` inline que aplica só a cor. Vivo desde 2026-05-22. Correção de premissa: IT5 STALE **não** avermelha PR (step `continue-on-error`; 8/8 runs `success`). |
| 2026-08-08 (b) | **0%** (0/1 — meu único erro foi afirmar "15 de 15 runs vermelhas" a partir de `gh run list --limit 15`, amostra truncada; corrigido ampliando pra 100 **antes** de virar registro. Não repete L-NN; é a classe LC-08 do canon pai) | **0 de detecção · 1 de escalação** — as máquinas acusaram sozinhas e certas; o que [W] teve que trazer foi o **vermelho que ninguém lia** | **0 defesa nova** (o conserto foi **subtração**, §5). A classe "advisory vermelho sem ouvinte" segue **sem** defesa — par candidato medido, **não** armado | **6.5** (cobertura ~9 × execução ~5) — **dispara §12** | sessão **paralela** à de cima (ADR 0119), mesmo dia, alvos diferentes: aqui foi auditoria §15/§12 (TESTE-07). IT8 vermelho **29d / 75 runs, 0 verdes** desde 2026-07-10 (última verde 07-03) e é **true-positive**: 3 órfãos, `DS-DOMINIO-RETIRAR-DSV6` sem retorno em `CODE_NOTES` = tarefa invisível. §15 corrigida (4 de 8 linhas + Veredito discordavam do `integrity-check.mjs`). Descartado congelar o baseline do IT8 (§5). §12 passo 3 (subir tier) = **[W]**. **Emenda à "correção de premissa" da linha acima** (append-only, não reescrevo a dela): ela vale pro `design-memory-gate.yml`, onde o step É `continue-on-error` — mas **não** pro `governance-script-tests.yml`, cujo step "Design-memory gate wired no CI" (L329) roda **sem** `continue-on-error` e assert `integrity-check` sair 0 (T7). Bite-test: `OIMPRESSO_BENCHMARK_STALE_DIAS=-1` → IT5 FAIL → `integrity-check` rc=1 → `design-memory-gate.test` rc=1. É a regra da LC-14 / §5 2026-07-28: **workflow com job advisory + job que morde exige consultar os dois**. _(Achado de passagem: `…STALE_DIAS=0` é engolido por `Number(x) \|\| 30` — o override não expressa zero.)_ |
| 2026-09-07 | **0%** L-NN (0 recidiva de design-memory). Meus 2 erros foram do canon PAI e ambos barrados ANTES de virar registro: `\` colapsado em heredoc Python (LC-26, 5ª) e `grep -E "\|"` (P4 do `block-sonda-que-mente`). Declarados, não escondidos — mesmo critério da linha 2026-08-08 (b) | **0** ([W] não pegou erro nenhum; o único defeito publicado — `FJ_GROUPS` — foi pego pelo **CI** = verificador, e o Autofix trouxe) | **0 defesa nova · 1 defesa forte DISPAROU**: o `aplicar-payload` recusou por **hash** o `colors_and_type.css` de 24/08 que o handoff traria por cima do runtime de 02/09 (ADR UI-0031). Downgrade de token barrado sem humano no meio — é o tipo de escape que antes só [W] pegava | **8** (cobertura ~9: as 2 rotas de máquina + 6 gates rodados nesta árvore × execução ~7: **fidelidade visual de tela nenhuma foi medida** — importar é transporte, não comparação) | import do Cowork inteiro de 07/09 ([#6940](https://github.com/wagnerra23/oimpresso.com/pull/6940)): bundle delta +26/~101/-0 sobre a base de 24/08, 49 docs pela rota fiel, **54 recusados** por serem canon de tela (PROTOCOL 10.4). Achado colateral com dono: o ciclo dividiu a Forja em 1 arquivo por tela e `FJ_GROUPS` migrou `forja-page.jsx` → `forja-atomos.jsx` — **`TrabalhoListaTest` UC-TRAB-14 avermelhou, e isso é a âncora funcionando**: o teste lê a FONTE, então a fonte mudar de forma TEM que doer. Conserto = seguir a âncora (conteúdo idêntico: 6 ids na mesma ordem, medido), não afrouxar o regex. Varri a família: 4 leituras reais do espelho em teste — 1 quebrada (corrigida), 1 intacta (`FORJA_ACTORS` segue em `forja-data.jsx`), 1 ponteiro podre em comentário (`PHASES` → `forja-quadro.jsx:33`, corrigido). IT5 do §15 já estava vermelho em `origin/main` **antes** deste PR (31d > 30) — medido em worktree de `origin/main`, não suposto; esta linha é a medição que ele cobra, não um carimbo pra silenciá-lo |
| 2026-10-07 | **0%** L-NN (conferido contra L-01..L-28: nenhum erro repete lição). Erros da sessão, todos do canon PAI e todos pegos antes de virar registro: worktrees criados à mão fora do escopo da sessão (o harness recusou a escrita dos subagentes, refeito com worktree isolado); 1º PR com as 9 baselines regravadas contra a regra da fila; tentativa de force-push | **0** ([W] não pegou erro; a fila de merges pegou as baselines = par, não [W]) | **0 defesa nova · 3 defesas DISPARARAM sozinhas**: o harness barrou escrita fora do worktree; o `block-design-sync-without-optin` recusou subir `_saida-00` antes do merge (blob ausente no `main`); o `block-destructive` barrou o force-push | **7** (cobertura ~8: rotas renderizadas sem erro de página/console, storage limpo × sujo, `--check`/`--selftest` × execução ~6: **nenhum `design-diff --compare` foi rodado** — PUXAR é trazer o vivo pro protótipo, a fidelidade fica para a A1) | threads 00 (PUXAR o vivo → protótipo) de Estoque [#8905](https://github.com/wagnerra23/oimpresso.com/pull/8905), Cliente [#8911](https://github.com/wagnerra23/oimpresso.com/pull/8911) e Recorrente [#8913](https://github.com/wagnerra23/oimpresso.com/pull/8913), mergeados. Achado de passagem: os 3 advisory vermelhos de todo PR do dia eram herdados do `main` — 32 maps com `prototipo_sha` velho (regenerados em [#8969](https://github.com/wagnerra23/oimpresso.com/pull/8969)), o ratchet de CSS (+34 linhas de #8929/#8919, baseline — reportado, não mexido) e este IT5 (31d > 30d). Esta linha é a medição que o IT5 cobra, não um carimbo pra silenciá-lo |
| 2026-11-09 | **0%** L-NN (conferido contra L-01..L-28: nenhum erro repete lição). Erro da sessão, do canon PAI e pego antes de virar registro: sonda de impacto com escape colapsado no transporte (LC-26) devolveu "0 datados"; o controle positivo acusou e a sonda foi reescrita em arquivo | **0** ([W] não pegou erro; quem trouxe os vermelhos foi o Auto-fix) | **0 defesa nova · 1 defesa DISPAROU**: este IT5, 34d > 30d, vermelho no T7 de todo PR | **7** (cobertura ~8: os 3 advisory herdados medidos em `origin/main`, cada conserto com antes→depois × execução ~6: sessão de governança, **nenhuma tela medida**, e o CT 100 estava inacessível) | sessão sem design: tratou os 3 advisory vermelhos em todo PR (ratchet de CSS, este IT5 e o eixo entrega do watchdog G6). 4ª vez registrada neste log em que o IT5 vence pelo calendário e não pelo diff (2026-08-08, 09-07, 10-07 e esta). Esta linha é a medição que o IT5 cobra, não um carimbo pra silenciá-lo. O que ela não resolve: em 30 dias sem sessão que logue, o T7 volta a reprovar PR sem relação com a causa |
| 2026-12-09 | **0%** L-NN, pela leitura dos títulos L-01..L-28 sem auditoria linha a linha. Erros da sessão (devolução V3.2, PR #12132), todos do canon PAI: (1) o 1º desenho do abatimento dava baixa direto na parcela da venda já lançada, o que quebra mês e caixa fechados e faz a venda e o Financeiro divergirem. Quem pegou foi o **Luiz** (humano), não o guard. (2) O teste de agrupar não deu ao usuário a permissão `financeiro.dashboard.view`, que o UnificadoController exige; o CI pegou. (3) Uma âncora duplicada num script de edição, barrada pelo próprio assert antes de gravar | **1** (humano pegou o erro de modelo do abatimento; não houve escape de tela) | **0 defesa nova · 2 defesas DISPARARAM**: a catraca de acoplamento por tabela acusou `Financeiro>PaymentGateway` (DB::table('cobrancas') vindo da main), consertado com o Model do dono; este IT5 vermelho (31d) no T7 | **7** (cobertura ~8 × execução ~7: o Pest só roda no CI) | Luiz: "o que não foi ignorado e deu erro precisa ser corrigido" — advisory vermelho herdado da main também se conserta no PR; esta linha destrava o IT5 |

## 12. Gatilho de Reestruturação — "quando errar muito, me arrumo com minhas regras"

Dispara modo-reestruturação se QUALQUER:
- **Recidiva > 30%** numa sessão; ou
- **≥2 escapes a [W]** em 3 sessões; ou
- a **MESMA L-NN "carregada" reincide** (a defesa está mal-projetada, não é falta de vontade — L-16); ou
- **confiança composta < 7**.

Protocolo de auto-conserto (com as próprias regras):
1. **PARA feature**; abre modo-reestruturação.
2. Roda a **Bateria (§9)** inteira como auditoria + um **TESTE (§6)** na defesa que falhou.
3. **Sobe a defesa um tier:** a regra que reincidiu vira FORTE (JULG→MEC/guard, ou front-load mais duro). Lição que repete = mecanizar, não reescrever.
4. Loga **"Reestruturação NN"** na trilha + atualiza o Benchmark (§11).

> Esta sessão (**recidiva 75%**) já tripou o gatilho — e a reestruturação **foi** o DS-GUARD + Bateria + Manual. O gatilho funcionou na estreia.

## 13. Regra de Sobrevivência do Tempo

O processo sobrevive só enquanto for **lido, medido e auto-corrigido**. Invariantes (catraca — andam num sentido só):
1. **Medir é inegociável:** toda sessão loga o Benchmark. Sem medição → processo "não-verificado", não confiar nele.
2. **Catraca de defesa:** defesa só **sobe** de tier (FRACA→FORTE), nunca desce. Falhou 2× → auto-upgrade (§12).
3. **Piso intocável:** posso reescrever o processo, **nunca abaixo do piso** — espinha always-read (STATUS→PROCESSO) + soberania de [W] (constituição/ADR/token = só [W]).
   > **🔁 Emenda Onda A (proposta #2874 · [W] aprovou 2026-06-16 · ratificado em ADR 0282):** a **autoridade** da espinha migra pro **git (SSOT — ADR 0238/0239)**; `STATUS.md`/`MEMORY_INDEX.md` continuam **always-read** porém **cache derivado, não-autoritativo** (divergiu do git → o git vence). **O limite (anti-regressão TESTE-02):** (a) a metade **soberania-[W]** deste piso **NÃO muda** — constituição/ADR/token seguem só-[W]; (b) "always-read" **não** vira "pode parar de ler" — continua obrigatório, só perde o status de *autoridade*. Reversível: `git revert` + restaurar header do `STATUS.md`. Carve-outs: `memory-health` (segredo+colisão-ADR) fica ligado; nenhuma "Regra 6" removida.
4. **Anti-entropia:** doc não-lido/não-medido vira peso morto → arquiva com lápide (L-22). Memória concentra sinal, não acumula lixo.
5. **A bateria respira:** erro novo → +1 teste; classe sem falha há N sessões → compacta (vira check silencioso). O processo fica **pequeno o bastante pra ser lido** — se ficar grande demais pra ler, ele se mata sozinho (volta ao item 1).

## 14. Arquitetura de pastas e arquivos (Cowork ↔ git)

> ⚠️ **Coluna "Cowork" é histórica** ([ADR 0438](../../decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md)): todo artefato abaixo vive e se edita na coluna "Alvo no git". O DS vive no git (0438 D6); `prototipo-ui/design-system/` não é mais espelho de projeto Cowork.

> Nomes iguais nos dois lados (convenção `ARQUITETURA.md`). Tier: **1**=working (só Cowork) · **2**=canon (git `main`) · **DS**=design system.

| Artefato | Cowork | Alvo no git | Tier | Ler quando |
|---|---|---|---|---|
| Espinha | `STATUS.md` · `MEMORY_INDEX.md` | — (só Cowork) | 1 | **início sempre** |
| Método/este | `PROCESSO_MEMORIA_CC.md` | `memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md` | 2 | **início sempre** |
| Lições | `memory/LICOES_CC.md` | `memory/LICOES_CC.md` | 2 | **início sempre** |
| Charter de tela | `<Tela>.charter.md` | `resources/js/Pages/<Mod>/<Tela>.charter.md` (ao lado da `.tsx`) | 2 | tocar a tela |
| Register de tela | `<Tela>.decisoes.md` | `prototipo-ui/cowork/Wagner/legado/<tela>/decisoes.md` | 2 (snapshot) | tocar a tela |
| Sessão | `memory/sessions/AAAA-MM-DD-*.md` | idem | 2 | fim de sessão |
| ADR (lei) | `memory/decisions/NNNN-*.md` | idem | 2·[W] | decisão estrutural |
| DS | projeto Cowork **"Office Impresso — Design System"** (`019dd02f`, dono do DS) | `prototipo-ui/design-system/` (espelho) · `REGISTRY_DS_COMPONENTES.md` | DS·[W] | build visual |
| Tela (código) | `<modulo>-page.{jsx,css}` no host `oimpresso.com.html` | `resources/js/Pages/<Mod>/` | 2 | build |
| Ponte/canal | `prototipo-ui-patch/*` · `COWORK_NOTES.md` | `prototipo-ui/*` | transporte | virar canon |

**Regra de lugar:** tela/variação = rota/Tweak no host (nunca `.html` novo na raiz — L-21); cor = `.<tela>-scope{--accent}` (nunca paleta `--p-*` — L-02/23); doc novo = checar irmão antes (L-11/21).

## 15. Testes de Integridade (a estrutura está sã?)

> Diferente da Bateria (§9, valida uma *evolução*): aqui valida que a **própria memória** não corrompeu. Rodar no fim de sessão / antes de formalizar.
>
> **Rodar:** IT1–IT7 = `node scripts/design/integrity-check.mjs` · IT8 = `npm run handoff:check`.
>
> ⚠️ **Esta tabela diz O QUE cada IT verifica — nunca quão duro ele é, nem com que limiar.** O dono de "duro × advisory" é o próprio script (a flag `hard` de cada `add()` em `integrity-check.mjs`); quem precisa do nível **lê lá, não aqui**. Motivo medido (2026-08-08): a linha do IT2 dizia "advisory" e apodreceu **no mesmo dia** em que o [#4037](https://github.com/wagnerra23/oimpresso.com/pull/4037) a promoveu a DURO — e seguiu 30 dias mentindo. A única linha que **não** apodreceu foi a do IT8: a única que aponta pro dono em vez de restatear. Ver §5.

| IT | Verifica | Falha = |
|---|---|---|
| IT1 | Espinha existe: `STATUS` · `PROCESSO_MEMORIA_CC` · `MEMORY_INDEX` · `LICOES_CC` | processo cego |
| IT2 | Todo `*.charter.md` em `resources/js/Pages/**` tem tela viva (`.tsx` irmão) | charter sem tela |
| IT3 | `STATUS` aponta pra `PROCESSO_MEMORIA_CC` (ponteiro vivo) | always-read quebrado |
| IT4 | `LICOES_CC`: L-NN contíguo, sem buraco/duplicata | lição perdida |
| IT5 | Benchmark (§11) tem linha **recente** — não só presente (janela no script, tunável por `OIMPRESSO_BENCHMARK_STALE_DIAS`) | sem medição (Sobrevivência #1) |
| IT6 | O DS canônico (`prototipo-ui/design-system/`, no git — ADR 0438 D6; até 2026-10-23 era espelho do projeto Cowork `019dd02f`) tem os CSS de token **legíveis** — a paleta quem mede é `ds-guard.mjs --all` | DS ilegível/ausente |
| IT7 | Os **alvos-git do espinha** (§14, coluna "alvo no git") existem — refs Cowork-only não contam | rastro quebrado |
| IT8 | Fila ativa ↔ prompts de handoff consistentes (§16 · gate `handoff:check`) | tarefa invisível / PR errado |

**Veredito:** IT **duro** falho → estrutura **comprometida**: parar e consertar antes de evoluir (vira Reestruturação §12 se reincidir). IT advisory falho **reporta, não derruba** — quem é qual, o script diz.

## 16. Integridade do handoff (fila ↔ prompts)

> Por que existe: a fila ([`COWORK_NOTES.md`](COWORK_NOTES.md) → acima da linha d'água) apodrece de dois jeitos que ninguém vê na hora — **prompt citado que não existe mais** (link morto → [CL] erra o PR, faz a coisa errada) e **prompt criado que nunca entrou na fila** (tarefa invisível → nunca pousa). Memória manda no git; git é SSOT (ADR 0239) — então a fila e os `PROMPT_PARA_CODE_*.md` têm que casar. Defesa que dispara > regra que se lê (§5/NÚCLEO-5): a regra abaixo é a lei; o gate `handoff:check` é o dente.

**As 7 regras (lei do handoff):**

1. **Sem prompt órfão.** Criar um `PROMPT_PARA_CODE_<slug>.md` e **não** citá-lo na fila ativa = proibido. Prompt que existe no dir mas ninguém aponta = tarefa invisível (🔴 ÓRFÃO). Criou → cita na fila no mesmo passo.
2. **Prompt durável é auto-contido.** O corpo não depende de URL efêmera (`claudeusercontent.com`/Cowork share expiram ~1h — L-09/§10.1). Todo contexto necessário pra executar mora no próprio arquivo, versionado no git. URL no corpo = só conveniência, nunca a fonte.
3. **Linha d'água separa ativo de processado.** O marcador `<!-- LINHA-DAGUA-HANDOFF -->` em `COWORK_NOTES.md` corta a fila: **acima = ativo** (o gate vigia; toda referência tem que casar) · **abaixo = processado/histórico** (ignorado — append-only, não se mexe). Item que pousou **desce** pra baixo da linha; não some, vira histórico.
4. **"Pousou" só depois do `main` confirmar.** Não declaro entregue/processado por ter aberto PR ou commitado (L-06: não afirmo commit). Um handoff só vira "processado" quando o retorno em [`CODE_NOTES.md`](CODE_NOTES.md) **no `main`** registra `PROCESSADO → main` (PR mergeado). Antes disso continua **ativo, acima da linha**.
5. **Ondas por padrão.** 1 tela/arquivo = 1 PR (commit-discipline · 1 PR = 1 intent). Validar contra `origin/main` fresco **antes** de codar (Passo 0 · PROTOCOL §10.4) — se já está no main, não refaz.
6. **Sem cabeçalho fundido.** Uma edição não pode fundir dois blocos numa linha só — `**…:** > **Outro:**` (heurística `:** > **`) deixa a fila/prompt ilegível (classe **C3**). Cada bloco na sua linha; quem funde, o gate recusa.
7. **Carimbo verificado-vs-`main`.** Todo item ativo (acima da linha) leva no corpo `verificado vs main @<SHA>` — a prova de que foi conferido contra `origin/main` fresco **antes** de virar fila (Regra 5 · PROTOCOL §10.4). Item ativo sem o carimbo = enfileirado às cegas → retrabalho (classe **C5**); o gate recusa.

### Caçador de reincidência — classes de erro & condição de morte

Os erros que reincidem no loop de handoff têm a mesma cura: **uma máquina que recusa no instante da ação** (§5 / NÚCLEO-5 — defesa que dispara > regra que se lê). Seis classes; o corte é por **onde a trava vive**.

**C1 · C2 · C6 — rituais Cowork.** Classes curadas por ritual do lado Cowork (não git-mecanizáveis por gate de PR). A definição canônica vive no handoff Cowork (`PROMPT_PARA_CODE_HANDOFF-INTEGRITY-GATE.md`) — ⚠️ ainda **não versionado no git**; backfill pendente (não invento canon · Tier 0 — ver [`CODE_NOTES.md`](CODE_NOTES.md)).

**C3 · C4 · C5 — git-gates.** Mecanizáveis no CI:

| Classe | Erro recorrente | Condição de morte (a trava) | Estado |
|---|---|---|---|
| **C3** | edição funde dois cabeçalhos numa linha (`:** > **`) → bloco ilegível, [CL] erra o PR | gate recusa **NOVO** fundido | ✅ [`handoff-integrity-guard.mjs`](../../../scripts/handoff-integrity-guard.mjs) |
| **C4** | órfão (prompt criado sem citação) · ref morta (citação sem arquivo) acima da linha → tarefa invisível / PR errado | gate recusa **NOVO** órfão/ref-morta | ✅ `handoff-integrity-guard.mjs` + `memory-health` CHECK 8 (Cowork) |
| **C5** | item enfileirado sem conferir `main` fresco → retrabalho | item ativo carrega `verificado vs main @<SHA>`; senão 🔴 | 🔜 regra escrita (Regra 7) · catraca **pendente de [W]** confirmar a heurística de "item ativo" · gate paralelo `reincidencia-guard` **aposentado** 2026-06-24 (consolidação Regra 7 — C3/C4 já no `handoff-integrity-guard`; C5 casava ZERO ao vivo) |

**Mecanização (catraca · §5/§13):** [`scripts/handoff-integrity-guard.mjs`](../../../scripts/handoff-integrity-guard.mjs) lê a fila acima da linha d'água + os `PROMPT_PARA_CODE_*.md` do dir e falha em **NOVO** órfão, **NOVA** ref morta ou **NOVO** cabeçalho fundido (`:** > **` · C3). Baseline (`config/handoff-integrity-baseline.json`) congela a dívida atual — só o que entra novo trava. Auto-teste de controle-negativo prova que o dente morde (órfão/ref-morta/fundido injetado → vermelho; tudo limpo → verde). Workflow advisory de nascença (ADR 0271/0275). Rodar: `npm run handoff:check`.

## 17. Trilha do tempo
- 2026-06-02 · [CC] criou a raiz do processo. Rodou TESTE-01..04, achou 3 fraquezas, corrigiu 2 estruturalmente (§3, §5) e mitigou 1 (§4/§7). Modelo validado com a condição da §7.
- 2026-06-02 · **1ª passada real (TESTE-05):** D-01 rodado Avaliar→Testar em produção; ciclo segurou ponta-a-ponta (nota 8.5). Regra de corte §6×Register adicionada. D-01 está 🧪 aguardando veredito [W].
- 2026-06-02 · **DS-GUARD (TESTE-06):** check mecânico criado (§8) — pega L-02/L-21/L-23 nos arquivos tocados, sem depender de memória. Achou 2 fraquezas no próprio guard (ruído árvore-inteira + skip silencioso), corrigiu as duas. Defesa migrou de FRACA→FORTE. Gate visual entrou na Regra de Ouro do STATUS.
- 2026-06-02 · **Bateria de Testes de Evolução (§9) + Manual de Evolução (§10):** regressão contra L-01…L-23 (cobertura conhecimento ~9.5, execução ~6 → confiança composta 7.5). 14 testes (5 duros), cobrindo todos os erros cometidos. Pendente pra subir a confiança: hooks auto (Cowork CI), construir guards propostos (L-07/11/14/21/22), changed-files automático, verificador rodando DS-GUARD sempre.
- 2026-06-16 · **§16 Integridade do handoff (Onda 1):** lei do handoff escrita (5 regras: sem órfão · prompt auto-contido · linha d'água · "pousou" só pós-`main` · ondas) + IT8. Origem: fila `COWORK_NOTES.md` apodreceu (refs mortas pra `PROMPT_PARA_CODE_*` inexistentes + prompts nunca citados). Onda 2 mecaniza via `handoff:check` (catraca + baseline + auto-teste controle-negativo).
- 2026-06-16 · **§16 Regra 7 (C5) + Caçador de reincidência (doc):** escrita a regra do carimbo `verificado vs main @<SHA>` no item ativo (classe C5 · cura do "enfileirou sem conferir o `main` → retrabalho") + tabela das classes git-gate C3/C4/C5 com condição de morte. C1/C2/C6 (rituais Cowork) ficam referenciadas sem invenção — def. canônica no handoff Cowork não-versionado (Tier 0: não cunho canon). Mecanização do C5 (catraca) é a próxima onda — depende de [W] confirmar a heurística de "item ativo" (a fila real usa bullets `- **…**`, não `> … → [CL]`).
- 2026-06-24 · **§16 consolidação Regra 7 — aposenta o `reincidencia-guard`:** o gate paralelo `reincidencia-guard.mjs` (C3/C4/C5) foi APOSENTADO. C3/C4 já eram **subconjunto** do `handoff-integrity-guard.mjs` (regex superset + varre os `PROMPT_PARA_CODE_*.md` que o reincidencia não varria), e o C5 casa **ZERO ao vivo** (a fila real usa bullets `- **…**`, não a sintaxe `> … → [CL]` que o C5 procura). Removidos: `reincidencia-guard.mjs`+`.test.mjs`+`reincidencia-baseline.json`+`.github/workflows/reincidencia-guard.yml` + 3 npm scripts (`reincidencia:*`) + a entrada do censo (`gates-registry.json` + `.memory-health-baseline.json`). Cobertura **NÃO regride** (handoff-integrity é superset; provado por pesquisa+adversário). C5 (carimbo `verificado vs main`) segue 🔜 **pendente de [W]** confirmar a heurística de "item ativo" — mecanizar vira onda separada (não importar regra não-validada pro gate canônico). Aditivo (NÚCLEO 4 "conserto silencioso proibido"). Origem: auditoria das máquinas 2026-06-24 (Onda B3), autorizado [W].
- 2026-08-08 · **TESTE-07 — auditoria §15/§12 + o vão do ouvinte:** sessão de integridade rodada com o IT5 já vermelho há 31d. As 8 sondas estavam **certas e dispararam**; o que faltou foi **reação** — IT8 acumulou **29 dias / 75 runs vermelhas sem uma verde** (3 órfãos reais, `DS-DOMINIO-RETIRAR-DSV6` = tarefa invisível sem retorno do [CL]) e quem trouxe foi [W], não máquina. Corrigida a §15, que **descrevia errado o próprio script** em 4 de 8 linhas + Veredito (a única linha intacta era a que apontava pro dono — §5 entrada 1). §5 sai do vácuo com 2 entradas; a 2ª barra congelar o baseline do IT8 pra "devolver o job ao verde". **Gatilho §12 disparado** (confiança 6.5 < 7): passos 1/2/4 executados aqui; **passo 3 (subir defesa um tier) é [W]** — promover gate advisory a required exige mordida provada (ADR 0271/0275/0336) e vigia de "advisory vermelho persistente" exige FP medido antes. Disposição dos 3 órfãos = [W]/[CL]. **Sessão paralela no mesmo dia** (ADR 0119): o [#5433](https://github.com/wagnerra23/oimpresso.com/pull/5433) logou a própria linha do §11 e destravou o IT5 **antes** deste PR — as duas coexistem (esta é a `(b)`), e o que sobra de único aqui é a **auditoria**, não o destravamento. Emendada (append-only) a premissa "IT5 STALE não avermelha PR": vale pro `design-memory-gate.yml`, não pro `governance-script-tests.yml` (T7, sem `continue-on-error`) — bite-test com `…STALE_DIAS=-1`.
- 2026-06-16 · **Emenda Onda A — memória git=SSOT (proposta #2874, aprovada por [W]):** demovida a **autoridade** da espinha (`STATUS.md`/`MEMORY_INDEX.md`) a **cache derivado** always-read; **git** vira a fonte da verdade (ADR 0238/0239). Editado NÚCLEO 1 + §13.3 (piso) de forma **aditiva/atribuída** (NÚCLEO 4 "conserto silencioso proibido" / NÚCLEO 12 "nunca hard-delete" / §13.2 catraca). Carve-outs preservados: `memory-health` (segredo+colisão-ADR) **ligado** · nenhuma "Regra 6" removida · soberania-[W] do piso **intacta** · **zero código de produto**. ADR a **numerar por [W]** (não cunho número — soberania, L-09). PR-A2 (draft, sem auto-merge).
