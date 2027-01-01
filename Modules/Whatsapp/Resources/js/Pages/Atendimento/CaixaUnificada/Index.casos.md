---
id: modules-whatsapp-resources-js-pages-atendimento-caixa-unificada-index-casos
casos: Caixa Unificada V4 — atendimento omnichannel · /atendimento/caixa-unificada
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do atendente + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela concentra a conversa com o cliente de TODOS os canais — se o isolamento por business ou o ACL canal=fila falhar, um tenant lê a conversa do outro. É o comportamento durável que nenhum refactor pode perder.
owner: wagner
last_run: "2027-01-01"
---

> ⚠️ **2027-01-01 (G-6) — mudou comportamento.** Filtro aplicado fica marcado e soma com o seguinte (UC-CXU-100, novo), e "Mostrar mais"
> chega ao fim da caixa (UC-CXU-101, novo). Executado: vitest local dos dois; o Pest roda no CI. Os outros UCs não foram reexecutados.

> ⚠️ **2026-12-31 (G-6) — mudou comportamento.** Pedido que não traz a conversa nem as mensagens deixa de marcá-la como lida
> (UC-CXU-99, novo). O `.tsx` não mudou. Rodou no CT 100 só o que é Pest em MySQL; os outros UCs não foram reexecutados.

> ⚠️ **2026-12-30 (G-6) — mudou comportamento.** O cabeçalho da Caixa só tem ação desta tela (UC-CXU-96, novo): Painel, Templates e
> Canais saíram, o Guia virou "?", "Canais e contas" virou um ícone e o envio em massa só aparece com o disparo ligado. As Filas
> abrem pela aba Configurar › Filas, endereço `?filas=1` (UC-CXU-97, novo).
> Teste escrito para o CI; os outros UCs não foram reexecutados.

> ⚠️ **2026-12-28, segundo toque (G-6) — mudou comportamento.** Atribuir conversa, "atribuir a mim" e escolher quem recebe ao passar de
> nível (UC-CXU-05, 60) exigem `whatsapp.assign`. Teste escrito para o CI; os outros UCs não foram reexecutados.

> ⚠️ **2026-12-28 (G-6) — o lote da auditoria entrou por cima do atendimento completo.** O caso do botão "Nova conversa", que no lote era
> UC-CXU-30, virou UC-CXU-95 (o 30 já era de outro caso). O aviso da equipe sai no canal da própria pessoa e o pedido de exclusão
> (UC-CXU-62) apaga o arquivo também do disco privado. Os outros UCs não foram reexecutados por causa desta nota.

> ⚠️ **2026-12-25 (G-6) — mudou comportamento.** O que mudava para todas as empresas virou chave: reabrir a conversa e soltar a de quem
> saiu (UC-CXU-31, 86) só na empresa que ligou; menu e pesquisa seguem como estavam no WhatsApp antigo (UC-CXU-36, 40). O assunto do
> e-mail aparece (UC-CXU-94) e telefone sem DDD não vai à IA (UC-CXU-71). Executado: MySQL e vitest locais. Os demais UCs não foram reexecutados.

> ⚠️ **2026-12-24, segundo toque (G-6) — mudou comportamento.** Atendimento completo (US-WA-335): UC-CXU-30, 32, 33, 36 a 50, 53 a 58,
> 60 a 65 e 70 a 84; os do painel (52, 59, 66 a 69) estão em `../Painel/Index.casos.md`. Função nova nasce desligada por empresa.
> Executado: MySQL local `CasosDoAtendimentoTest` e vitest local. Os UCs anteriores não foram reexecutados.

> ⚠️ **2026-12-24 (G-6) — mudou comportamento.** Conversa resolvida ou arquivada reabre quando o cliente volta a escrever
> (UC-CXU-31), o filtro de fila conta a fila inteira e não só a página (UC-CXU-34) e a resposta pronta sai no canal em uso e só
> muda a conversa se saiu (UC-CXU-35). Executado: MySQL local `CasosDoAtendimentoTest` 8 passed. Os UCs anteriores não foram reexecutados.

> ⚠️ **2026-12-22 (G-6) — mudou comportamento.** O botão "Nova conversa" do menu passa a abrir o diálogo (UC-CXU-95, novo).
> Só o UC-CXU-95 foi executado (vitest local). Os UCs anteriores não foram reexecutados.

> ⚠️ **2026-12-24 (G-6) — mudou comportamento.** No cabeçalho, o nome longo é cortado e o código do Delphi fica
> sempre visível (UC-CXU-28). Conferido em produção antes do conserto: 1280 e 1440 mostravam a linha inteira, 1024 cortava o
> código. Os outros UCs não foram reexecutados.

> ⚠️ **2026-12-21 (G-6) — mudou comportamento.** A conversa passa a ser ligada ao cliente pelo telefone
> (UC-CXU-27), o cabeçalho mostra o cliente ou oferece vincular à mão (UC-CXU-28) e o backfill das conversas
> antigas fica num modo do comando (UC-CXU-29). Executados: CT 100 MySQL `ConversaLigadaAoClienteTest` 10 passed
> (tenant 98 × 99) e vitest local 2 passed. Os UCs anteriores não foram reexecutados.

> ⚠️ **2026-12-10, segundo toque (G-6) — mudou comportamento.** A faixa "reconectar" some quando o canal volta (UC-CXU-25, novo)
> e a lista de conversas rola dentro da coluna (UC-CXU-26, novo). Executados: UC-CXU-25 (vitest local 4 passed; CT 100 MySQL 3 passed)
> e a guarda do UC-CXU-26 (vitest local). Os UCs anteriores não foram reexecutados.

> ⚠️ **`last_run` 2026-10-27 → 2026-12-10 (G-6) — mudou comportamento.** A troca de conversa passa a cancelar as recargas
> automáticas em voo e a segurar o polling/Centrifugo até terminar (UC-CXU-24, novo); a conversa clicada fica destacada na hora.
> Só o UC-CXU-24 foi executado (vitest local, 3 passed; os dois mutantes da guarda deixam o teste vermelho).

> ℹ️ **`last_run` 2026-10-26 → 2026-10-27 (G-6).** O toque em `Index.tsx` é o do [#9863](https://github.com/wagnerra23/oimpresso.com/pull/9863)
> ("Salvar e disparar" + cancelar campanha), mergeado com data de commit 2026-10-27 — o comportamento é o do UC-CXU-19, que nasceu
> no mesmo PR. O bump acompanha os UC-CXU-20..23 (US-WA-329), que não tocam a tela: são do recebimento e do envio no servidor.
> **Nenhum UC foi reexecutado**; o bump é o trio reconciliado com a tela nesta data.
> ℹ️ **`last_run` 2026-09-25 → 2026-10-06 (G-6), e o que mudou NÃO foi comportamento.**
> O [#8873](https://github.com/wagnerra23/oimpresso.com/pull/8873) (playbook atendimento, thread 05) só acrescenta **8 atributos
> `data-contract`** (`atend-header` no `Index.tsx`; os outros 7 em `_components/`) para o contrato
> `atendimento-caixa-unificada.contract.json`. Zero handler, zero prop, zero copy, zero classe. Revalidei os UCs contra o diff:
> nenhum afirma atributo de âncora. **Nenhum UC foi reexecutado**; o bump é o trio reconciliado com a tela nesta data.

> ⚠️ **`last_run` 2026-09-24 → 2026-09-25 (G-6) — e DESTA vez mudou comportamento.** Diferente dos bumps
> abaixo, o [#7948](https://github.com/wagnerra23/oimpresso.com/pull/7948) altera o que a tela faz (relato [W] 2026-09-25):
> (1) abrir conversa passa a preservar a query da URL — antes mandava `tab=all` e perdia "Não lidas", fila, 24h, tags e ordem;
> (2) o contador da conversa aberta zera na hora (override local até a próxima lista do servidor);
> (3) as recargas parciais pedem `shell.sidebar_counts`, então o badge "Atendimento" do menu atualiza sem F5.
> **Nenhum UC deste arquivo cobre essas três coisas** — os UCs são do controller e nenhum deles foi reexecutado por isso.
> Elas entram no Backlog abaixo como prosa honesta, sem UC, até ganharem teste que as cite (G-2).

> ℹ️ **`last_run` 2026-09-11 → 2026-09-24 (G-6), e de novo o que mudou NÃO foi comportamento.**
> O toque em `Index.tsx` no [#7910](https://github.com/wagnerra23/oimpresso.com/pull/7910) (PageHeader/06, decisão [W] D-PH-0923) troca a
> **classe do `<h1>Atendimento</h1>`** (`text-[14px]` → `text-[length:var(--fs-7)] tracking-[-0.015em]`) e acrescenta um comentário.
> Mesma copy, mesmo elemento, zero handler, zero prop, zero JSX estrutural. Nenhum UC deste arquivo afirma tamanho
> ou peso do título. **Nenhum UC foi reexecutado**; o bump segue o sentido do #6913/#7224 (trio reconciliado com a tela nesta data).
>
> ℹ️ **`last_run` 2026-08-24 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/Whatsapp/Resources/js/Pages/Atendimento/CaixaUnificada/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Caixa Unificada V4

> US-WA-095 (mãe) · US-WA-069 (ACL canal=fila) · US-WA-301/302/303/304/305/306/307/308
> · ADR 0093 (multi-tenant Tier 0) · ADR 0135 (arquitetura omnichannel)
> · ADR 0267 (filas persistidas) · ADR 0268 (broadcast em fases)
>
> UCs derivados do **charter** (`Index.charter.md` — Goals · Non-Goals · Multi-tenant Tier 0 ·
> Automation Anti-hooks) e das US do `memory/requisitos/Whatsapp/SPEC.md`. **Não derivados do
> `.tsx`** — teste que nasce do código é tautológico (lápide §5 2026-06-05).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não
> regravado) · ⬜ não verificado · ❌ quebrou.
>
> **Onde estes testes rodam.** Toda a suíte é da lane **sqlite** do CI
> (`.github/ci-sqlite-pest.list:110`): o `beforeEach` pula por desenho quando o driver não é
> sqlite (`era-sqlite`, quarentena Onda 2 SDD floor). Medido em 2026-08-24 no CT 100 nas duas
> lanes: em MySQL dá **16 skipped (0 assertions)** — que NÃO é verde, é ausência de medição
> (LC-13) — e em sqlite dá **16 passed (129 assertions)**. O veredito abaixo é o da lane sqlite.
>
> **Por que quase todo UC aqui é Tier 0:** a Caixa lê `conversations`/`messages` de todos os
> canais do business. O isolamento vem do global scope `business_id` (ADR 0093) MAIS o ACL
> canal=fila (US-WA-069) — os dois têm que valer juntos, porque um atendente legítimo do
> business ainda assim não pode ler a fila de um canal que não é dele.

---

## UC-CXU-01 · A caixa abre com as conversas da empresa e a fila já derivada
- **Persona:** atendente do business — abre `/atendimento/caixa-unificada` no começo do turno.
- **Aceite:** Dado um business com canal ativo e conversas · Quando abro a tela · Então o Inertia responde com a lista de conversas do business e cada conversa já vem com a fila derivada (heurística tag→fila), sem eu precisar escolher nada.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-01 · R-WA-CAIXA-UNIF-001 — happy path render com props básicas + queue derivada`. Na tela, com axe: `tests/Browser/Whatsapp/AtendimentoTelasBrowserTest.php` (lane `visual-regression`, advisory).
- **Regressão que defende:** é o **release** do par bite/release desta suíte — sem ele, "403/vazio em tudo" (ex.: derrubar a rota ou o scope) passaria como se fosse segurança. É o caso que continua verde quando os de isolamento falham, provando que eles falham pelo isolamento e não por a tela ter sumido.
- **Status: 🧪** — passa no CT 100 na lane sqlite (16/16, 129 assertions, 2026-08-24); ✅ quando `casos:results` regravar o manifesto.

---

## UC-CXU-02 · A conversa de outro cliente nunca aparece na minha caixa
- **Persona:** atendente do business 1 — outro tenant (business 99) atende os clientes dele na mesma instalação.
- **Aceite:** Dado que existem conversas no business 99 · Quando abro a caixa logado no business 1 · Então nenhuma conversa do 99 aparece na lista, nos contadores ou nos payloads.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-02 · R-WA-CAIXA-UNIF-002 — cross-tenant biz=99 invisível pra biz=1 (Tier 0)`. Na tela, com axe: `tests/Browser/Whatsapp/AtendimentoTelasBrowserTest.php` (lane `visual-regression`, advisory).
- **Regressão que defende:** **Tier 0 IRREVOGÁVEL** (ADR 0093). Uma query desta tela que esqueça o global scope não devolve erro — devolve a conversa do vizinho, com o telefone e o texto do cliente dele. Falha silenciosa e irreversível: o dado já foi lido.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-03 · Atendente sem acesso ao canal não lê a fila daquele canal
- **Persona:** atendente do Suporte — existe também um canal do Financeiro no mesmo business, que não é dele.
- **Aceite:** Dado um atendente SEM `channel_user_access` ativo no canal do Financeiro · Quando abro a caixa · Então as conversas daquele canal não aparecem; e Quando forço `?account_id=` do canal proibido · Então volta **403** (fail-loud, não lista vazia).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-03 · R-WA-CAIXA-UNIF-003 — user sem ACL no canal NÃO vê convs daquele canal`.
- **Regressão que defende:** US-WA-069. O `business_id` sozinho **não** basta: dentro do mesmo tenant, canal é fila e fila tem dono. Sem este caso, "estou logado no business certo" viraria licença pra ler o atendimento de qualquer departamento. O 403 explícito (em vez de lista vazia) é o que impede o vazamento de virar silêncio.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-04 · A lista de quem pode receber a conversa só traz gente da própria empresa
- **Persona:** atendente — vai passar a conversa adiante e abre o seletor de responsável.
- **Aceite:** Dado operadores cadastrados no business 1 e no business 99 · Quando abro o picker de atribuição · Então só aparecem os operadores do business 1 (com grant ativo OU `whatsapp.access`/`whatsapp.send`).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-04 · R-WA-CAIXA-UNIF-004 — availableAssignees só lista operadores do business atual (Tier 0)`.
- **Regressão que defende:** US-WA-302 + Tier 0. Vazar o payload de operadores é vazar o **quadro de pessoal** do vizinho (nome de quem trabalha lá) sem nem precisar abrir uma conversa. É PII de terceiro num payload que parece inofensivo.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-05 · Atribuir e remover responsável funciona — e nunca para alguém de fora
- **Persona:** atendente/supervisor — atribui a conversa a um colega e depois desfaz.
- **Aceite:** Dado uma conversa do meu business · Quando atribuo a um operador do mesmo business · Então a conversa passa a constar como dele e cai na aba "Minhas"; Quando removo · Então volta a ficar sem responsável; e Quando tento atribuir a um usuário de OUTRO business · Então volta **422** e nada muda.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-05 · R-WA-CAIXA-UNIF-005 — assign atribui/remove operador + bloqueia cross-tenant (Tier 0)`.
- **Regressão que defende:** US-WA-302. O par de escrita do UC-CXU-04: cobrir só a **leitura** do picker deixaria aberto o vetor que importa — gravar `assigned_user_id` apontando pra fora do tenant, que amarra um registro de um business a um usuário de outro.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-06 · Só template aprovado da própria empresa aparece pra enviar
- **Persona:** atendente — abre os templates no composer pra responder fora da janela de 24h.
- **Aceite:** Dado templates em vários estados (LOCAL/APPROVED, pendente, rejeitado) no meu business e templates de outro business · Quando abro o seletor · Então só aparecem os prontos (LOCAL/APPROVED) do meu business, filtrados pelo provider do canal da conversa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-06 · R-WA-CAIXA-UNIF-006 — availableTemplates só ready (LOCAL/APPROVED) do business atual (Tier 0)`.
- **Regressão que defende:** US-WA-303 + Tier 0. Template carrega a **copy comercial** do tenant (preço, promoção, tom da marca) — vazar a lista é vazar estratégia. E oferecer template não-aprovado leva o atendente a um envio que a Meta rejeita na hora, com o cliente esperando.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-07 · As filas vêm do banco e são semeadas uma única vez
- **Persona:** [W] — abre a caixa pela primeira vez num business que nunca teve fila configurada.
- **Aceite:** Dado um business sem filas no banco · Quando abro a caixa · Então as filas do `config` são semeadas no banco (uma vez); e Quando abro de novo · Então nada é duplicado e o payload lê do banco, não do config.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-07 · R-WA-CAIXA-UNIF-007 — filas: seed lazy idempotente do config + payload lê DB + Tier 0`.
- **Regressão que defende:** US-WA-301 / ADR 0267. Seed não-idempotente numa rota de **leitura** multiplica filas a cada visita — a tela degrada sozinha, sem ninguém ter editado nada, e a heurística tag→fila passa a apontar pra duplicata.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-08 · Dá pra configurar as filas sem conseguir apagar a fila padrão
- **Persona:** [W] — cria a fila "Orçamento", renomeia outra e tenta apagar a padrão.
- **Aceite:** Dado o painel de filas aberto · Quando crio/edito/apago uma fila do meu business · Então a mudança persiste; e Quando tento apagar a fila **default** · Então a operação é recusada e a fila continua lá.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-08 · R-WA-CAIXA-UNIF-008 — CRUD filas: store/update/destroy + default protegida + Tier 0`.
- **Regressão que defende:** US-WA-301. Apagar a fila default deixa conversa órfã sem destino — e como o `queue_override` guarda **slug** (não FK, de propósito), não há erro de banco pra avisar: a conversa simplesmente some do painel de quem tria.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-09 · Mover a conversa de fila à mão vence a automática — e dá pra voltar atrás
- **Persona:** atendente — a heurística por tag mandou a conversa pra fila errada e ele corrige.
- **Aceite:** Dado uma conversa cuja fila veio da heurística tag→fila · Quando movo pra outra fila · Então o override manual vence a heurística e a conversa mostra "manual"; Quando volto pra automática · Então a heurística passa a valer de novo; e Quando mando um slug que não é fila do business · Então volta **422**.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-09 · R-WA-CAIXA-UNIF-009 — moveQueue: override vence heurística, null volta, slug inválido 422`.
- **Regressão que defende:** US-WA-305. Sem a precedência explícita, re-tagar a conversa desfaria em silêncio a correção feita à mão — o atendente conserta, a máquina desconserta, e ninguém entende por quê. O 422 no slug inválido evita gravar um destino que não existe.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-10 · Começar conversa nova com quem já falou reabre a antiga, não cria outra
- **Persona:** atendente — vai falar com um cliente e não lembra se já existe conversa aberta.
- **Aceite:** Dado um número que nunca conversou · Quando inicio conversa · Então uma nova é criada e abre; Dado um número que **já** conversou · Quando inicio conversa · Então a thread existente **reabre** (nenhuma duplicata); e Quando uso canal inativo ou de outro business · Então volta 403/422.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-10 · R-WA-CAIXA-UNIF-010 — startConversation: cria, reabre (não duplica) + guards canal/phone`.
- **Regressão que defende:** US-WA-307. Thread duplicada parte o histórico do cliente em dois: o atendente responde numa e o cliente respondeu na outra. É o defeito que o cliente sente como "vocês não leram o que eu já falei".
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-11 · O broadcast só conta quem deu opt-in e está dentro da janela
- **Persona:** [W] — prepara um disparo e quer saber, antes, pra quantos ele pode legalmente ir.
- **Aceite:** Dado uma base com contatos com e sem `whatsapp_opt_in_at` · Quando peço o pre-flight do broadcast · Então o total só conta quem tem opt-in, separa quem está fora da janela de 24h (só HSM) e grava um rascunho auditável com o snapshot congelado no servidor.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-11 · R-WA-CAIXA-UNIF-011 — broadcast pre-flight: opt-in LGPD + janela 24h + draft auditável`.
- **Regressão que defende:** US-WA-306 / ADR 0268 + **LGPD**. Contar quem não deu opt-in é a diferença entre uma campanha e um disparo ilegal — e o snapshot congelado é o que permite provar depois **para quem** o envio foi autorizado. O disparo em massa segue Non-Goal desta fase (botão disabled até a fase 2, gate [W]).
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-12 · A IA da thread não gasta token em teste e respeita o ACL do canal
- **Persona:** atendente — pede um resumo da conversa antes de assumir o atendimento.
- **Aceite:** Dado `copiloto.dry_run` ligado · Quando peço resumo/pergunta/sugestão · Então volta uma fixture **sem** chamar o provider (custo zero); e Dado uma conversa de canal a que não tenho acesso · Quando peço a IA · Então volta erro fail-loud, não o conteúdo.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-12 · R-WA-CAIXA-UNIF-012 — inbox AI: dry_run devolve fixture sem LLM + ACL canal fail-loud`.
- **Regressão que defende:** dois riscos num caso só. **Custo:** sem o `dry_run`, cada rodada de CI queimaria token de verdade. **LGPD/Tier 0:** o endpoint de IA lê o transcript inteiro — se ele não repetir o ACL do canal, vira uma porta lateral que devolve, resumida, exatamente a conversa que o UC-CXU-03 bloqueia na porta da frente.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-13 · O canal vivo aparece como ativo, com a contagem real
- **Persona:** atendente — olha os filtros de canal pra achar de onde a conversa veio.
- **Aceite:** Dado o canal WhatsApp ativo (provider `whatsapp_whatsmeow`) com conversas · Quando abro os filtros de canal · Então ele aparece como **ativo** com a contagem real, e filtrar por ele traz as conversas daquele canal (não cai em "em breve").
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-13 · R-WA-CAIXA-UNIF-013 — canal whatsmeow ativo vira chip ativo com count real (PARTE 4)`.
- **Regressão que defende:** regressão **real já ocorrida** (2026-06-16): o payload listava o provider morto `whatsapp_baileys` enquanto o canal vivo era `whatsapp_whatsmeow` — todos os chips caíam em "em breve" e **o canal de onde as conversas realmente chegam ficava escondido**. O helper de teste semeava o type morto e mascarava o bug.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-14 · Saldo e histórico do cliente vêm do ERP — e sem cliente cadastrado não quebra
- **Persona:** atendente — antes de responder, quer saber se aquele cliente tem coisa em aberto.
- **Aceite:** Dado uma conversa vinculada a um Contact do CRM · Quando abro a thread · Então a sidebar mostra o a receber em aberto e o histórico de pedidos/LTV daquele contato, escopados pelo meu business; e Dado uma conversa **sem** Contact vinculado · Quando abro · Então a tela renderiza normalmente com o bloco vazio (sem erro).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-14 · R-WA-CAIXA-UNIF-013 — customerContext agrega Saldo+Histórico do contact (Tier 0) + fallback sem contact`.
- **Regressão que defende:** US-WA-308 + Tier 0. Este payload cruza `transactions` do ERP com a conversa — o eixo mais sensível da tela, porque mostra **dinheiro** ao lado do telefone do cliente. O fallback sem Contact importa porque a maioria das conversas novas chega antes de existir cadastro: sem ele, a thread quebraria justamente no primeiro contato.
- **Nota (dívida preexistente, fora do escopo deste PR):** o id `R-WA-CAIXA-UNIF-013` está **duplicado** no arquivo de teste (linhas 401 e 977) — este UC ancora no da linha 977, o UC-CXU-13 no da linha 401. A citação aqui é pelo **título completo**, que é distinto. Renumerar é conserto próprio.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-15 · "Mídia nas últimas 24h" lê o schema novo, não a tabela legada
- **Persona:** atendente — filtra as conversas que receberam foto ou documento no último dia.
- **Aceite:** Dado conversas com mídia recente gravada no schema omnichannel (`messages`) · Quando aplico o filtro de mídia 24h · Então elas aparecem — mesmo que nada exista na tabela legada `whatsapp_messages`.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-15 · R-WA-CAIXA-UNIF-014 — media_inbound_24h filtra pela relação messages (schema novo), não whatsapp_messages legacy`.
- **Regressão que defende:** ADR 0135 (schema polimórfico, US-WA-056). Durante a coexistência dos dois schemas, um filtro que ainda consulte a tabela legada devolve **lista vazia** em vez de erro — o atendente conclui que não há mídia, quando há. Falha que se disfarça de resposta.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-16 · Quando o canal cai, todo mundo do business vê o aviso
- **Persona:** qualquer atendente com `whatsapp.access` — o WhatsApp da empresa deslogou e ninguém percebeu.
- **Aceite:** Dado um canal com saúde `disconnected`/`banned` · Quando abro a caixa · Então o banner de canal caído aparece pra **qualquer** conta do business (não só admin com grant), com o CTA de reconectar; e Dado que os canais estão saudáveis · Então o banner não aparece; tudo escopado por `business_id`.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-16 · R-WA-CAIXA-UNIF-015 — canal caído entra business-wide (sem grant) + saudável fora + Tier 0`.
- **Regressão que defende:** **incidente real** (US-WA-308/309, 2026-06-18): o canal 11 deslogou às 07:50 sem webhook, `channel_health` continuou `healthy`, a Caixa não avisou e a linha ficou caída ~3h sem ninguém ver. A primeira versão do banner filtrava por ACL de canal — mas um business pode não ter grant nenhum, e aí **ninguém** via o aviso. Direção [W] 2026-06-19: "qualquer conta pode ver". O caso do canal saudável é o controle negativo — sem ele, um banner sempre-ligado passaria como se estivesse funcionando.
- **Status: 🧪** — passa no CT 100 na lane sqlite (2026-08-24); ✅ com o manifesto regravado.

---

## UC-CXU-17 · "Marcar todas como lidas" zera só o que o atendente enxerga
- **Persona:** atendente com `whatsapp.access` e uma pilha de conversas antigas marcadas como não lidas.
- **Aceite:** Dado conversas com não lidas no meu canal, num canal sem acesso meu e em outro business · Quando uso "Marcar todas como lidas" no menu de status · Então só as conversas do canal que eu enxergo zeram o contador; as outras ficam intactas. Não manda recibo de leitura ao WhatsApp (o recibo sai quando a conversa é aberta de fato).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-17 · R-WA-CAIXA-UNIF-016 — marcar todas como lidas zera só o que o usuário enxerga (ACL + Tier 0)`.
- **Regressão que defende:** pedido [W] 2026-09-25 ("tem como marcar todas como lida?", com o menu mostrando ~17 mil não lidas). Os dois controles negativos (canal sem ACL, outro business) impedem que o atalho vire um UPDATE sem escopo.
- **Status: 🧪** — criado 2026-09-25, aguardando o veredito da lane sqlite.

---

## UC-CXU-18 · Abrir a conversa avisa o WhatsApp que as mensagens foram lidas
- **Persona:** cliente do outro lado, que espera ver os ticks azuis quando o atendente lê.
- **Aceite:** Dado uma conversa whatsmeow com mensagens recebidas não lidas · Quando o atendente abre a conversa · Então o contador zera e, depois da resposta, o daemon recebe `POST /chat/markread` com o JID do chat e os ids **só das mensagens recebidas**; e Dado uma conversa sem não lidas · Então nenhum recibo é enviado.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CaixaUnificadaControllerTest.php` — `UC-CXU-18 · R-WA-CAIXA-UNIF-017 — abrir conversa com não lidas manda recibo de leitura ao WhatsApp (só as recebidas)` + `UC-CXU-18 · controle — conversa sem não lidas não manda recibo nenhum`.
- **Regressão que defende:** relato [W] 2026-09-25 "não está marcando as mensagens lidas … marca, mas não na hora": o oimpresso só zerava o contador interno e nunca chamava `/chat/markread` (varredura `git grep markread` = 0), então o "lido" só chegava ao cliente quando alguém abria o WhatsApp no aparelho.
- **Status: 🧪** — criado 2026-09-25, aguardando o veredito da lane sqlite.

---

## UC-CXU-19 · "Salvar e disparar" agenda a campanha só com o disparo ligado, uma por canal
- **Persona:** gestor que quer mandar uma promoção a quem deu opt-in, sem arriscar o número da empresa.
- **Aceite:** Dado o disparo de campanhas desligado · Quando peço "Salvar e disparar" · Então nada é gravado nem agendado (o rascunho continua funcionando); Dado o disparo ligado e uma campanha de texto livre · Então a campanha é gravada e o disparo dela é agendado na fila da própria empresa; Dado template ou um canal que já tem campanha em disparo · Então é recusado; e Quando cancelo uma campanha em disparo · Então ela sai de `dispatching` e os envios agendados não saem — campanha de outra empresa dá 404.
- **Teste:** `Modules/Whatsapp/Tests/Feature/BroadcastDispararEndpointContratoTest.php` — `UC-CXU-19 · US-WA-323 · flag ligada: grava a campanha e agenda o disparo dela, da própria empresa` (+ os 3 casos irmãos do arquivo).
- **Regressão que defende:** US-WA-322/323 (ADR 0268 fase 2, destravada por [W] em 2026-10-26). Uma campanha por vez por canal é o que faz o limite diário anti-ban valer: duas campanhas simultâneas no mesmo número dobrariam o ritmo e arriscariam o banimento.
- **Status: 🧪** — CT 100 MySQL 2026-10-26: 4 passed (11 assertions); sem a trava de uma campanha por canal, 1 failed.

---

## UC-CXU-20 · DM do Instagram, Messenger e e-mail caem na mesma caixa, fila e atendente
- **Persona:** atendente — o cliente escreveu pelo Instagram (ou Messenger, ou e-mail) e não pelo WhatsApp.
- **Aceite:** Dado um canal Instagram, Messenger ou e-mail ativo na empresa · Quando o cliente manda recado · Então ele vira conversa na mesma lista da Caixa (mesma `conversations`), o 2º recado cai na mesma conversa sem tirar o atendente, reentrega não duplica, e o mesmo e-mail em outra empresa fica na conversa daquela empresa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/RecebimentoOmnicanalContratoTest.php` — os 5 casos `UC-CXU-20 · US-WA-329 · …` (lane MySQL `whatsapp-pest.yml`, tenant 98 × 99).
- **Regressão que defende:** criar caixa paralela por canal (ADR 0135 descartou tabelas por canal) e o vazamento de e-mail entre empresas pelo `provider_message_id` único no banco inteiro.
- **Status: ⬜** — CT 100 fora do ar em 2026-10-27; o veredito vem da lane MySQL do CI.

---

## UC-CXU-24 · Trocar de conversa não é desfeito pela atualização automática
- **Persona:** atendente com a fila cheia, clicando de um cliente para o outro.
- **Aceite:** Dado uma atualização automática (polling 5s ou Centrifugo) em voo · Quando clico em outra conversa · Então essa atualização é cancelada, nenhuma nova sai até a conversa clicada abrir, e a tela fica na conversa clicada; Dado que clico numa segunda conversa antes da primeira abrir · Então a atualização automática continua segurada até a segunda abrir.
- **Teste:** `tests/js/caixa-unificada-troca-conversa.test.ts` — `UC-CXU-24 · troca interrompida por outra não libera o polling no meio da segunda` (+ os 2 casos irmãos do arquivo).
- **Regressão que defende:** queixa [W] 2026-12-10 ("fica carregando e atualiza por completo"). Medido em produção (biz=1): clique em t=0, conversa nova aberta em 1296ms e devolvida à anterior em 1374ms, porque o `router.reload` do Inertia 3 é assíncrono e, na mesma página, não é cancelado pela troca.
- **Status: 🧪** — vitest local 2026-12-10: 3 passed; sem o `cancelAll` ou sem a checagem de troca mais recente, 1 failed.

---

## UC-CXU-25 · A faixa "reconectar" some quando o canal volta, sem recarregar a página
- **Persona:** atendente que viu "WhatsApp · Jana está fora do ar" no topo da lista e re-pareou pelo QR.
- **Aceite:** Dado um canal na faixa · Quando o modal Reconectar vê a sessão ativa (o `connect` responde "já pareado" ou o `status` passa a `connected`) · Então o canal sai da faixa na hora, a tela recarrega `unhealthyChannels` e o modal fecha sozinho em 1,5s; Dado QR ainda pendente · Então a faixa continua e nada é recarregado; Dado que o `status` diz `connected` para um canal `active` marcado como caído · Então o canal volta a `healthy` no banco (o de outra empresa dá 404 e não é tocado).
- **Teste:** `tests/js/caixa-unificada-faixa-reconectar.test.tsx` — os 4 casos `UC-CXU-25 · …`; `Modules/Whatsapp/Tests/Feature/ChannelStatusConvergeSaudeContratoTest.php` — os 3 casos `UC-CXU-25 · …` (lane MySQL `whatsapp-pest.yml`, tenant 98 × 99).
- **Regressão que defende:** queixa [W] 2026-12-10 (produção, canal 12): o modal fechou e a faixa fixa ficou. O `connect` respondeu "já pareado" (o banco já dizia `paired`/`healthy` às 15:08) e o modal nunca recarregou a prop; e o `status` só gravava `healthy` em canal que não estava `active`.
- **Status: 🧪** — vitest local 2026-12-10: 4 passed; sem o aviso e a recarga do modal, 1 failed. CT 100 MySQL 2026-12-10: 3 passed (6 assertions); com o controller antigo, 1 failed (`disconnected` em vez de `healthy`).

---

## UC-CXU-26 · A lista de conversas rola dentro da própria coluna
- **Persona:** atendente com mais conversas do que cabem na altura da janela (monitor de 1280px).
- **Aceite:** Dado mais conversas do que cabem · Quando a Caixa abre · Então a coluna de conversas tem a altura da área da Caixa e a lista mostra barra de rolagem; a página não cresce.
- **Teste:** `tests/js/caixa-unificada-faixa-reconectar.test.tsx` — `UC-CXU-26 · a coluna de conversas tem altura própria` (guarda de classe: o jsdom não faz layout). A prova de layout é a medição abaixo.
- **Regressão que defende:** queixa [W] 2026-12-10 ("cadê a barra de rolagem nos contatos"). A coluna é filha de um wrapper `block` do grid, então sem altura própria crescia com o conteúdo e o grid (`overflow:hidden`) cortava, sem barra.
- **Status: 🧪** — medido em produção (biz=1, Chrome, sonda de computed style): sem `h-full` a lista tinha 2878px visíveis de 2878px (sem rolagem); com `h-full` aplicado no navegador, 803 de 2878px e barra de 10px. Medição pós-deploy pendente.

## UC-CXU-27 · A conversa se liga sozinha ao cliente pelo telefone
- **Persona:** atendente da WR2 que recebe mensagem de cliente antigo, importado do Delphi.
- **Aceite:** Dado uma conversa sem cliente cujo telefone (`phone_e164`; no WhatsMeow o `customer_external_id` é o LID) tem o mesmo DDD e os mesmos 8 últimos dígitos de um contato da empresa · Quando chega mensagem nova (não a do histórico reenviado pelo celular) ou a conversa é aberta na Caixa · Então a conversa grava o `contact_id`, e a memória do cliente (`customer_memory`) grava o contato e, se o contato veio do Delphi (`officeimpresso_codigo`), uma entrada `officeimpresso` em `external_sources`. Mesmo final com DDD diferente não liga; contato de outra empresa com o mesmo número não liga; conversa já ligada não é trocada. Empate (dois contatos com a mesma chave) liga o mais recente e registra aviso no log — corrige-se à mão (UC-CXU-28).
- **Teste:** `Modules/Whatsapp/Tests/Feature/ConversaLigadaAoClienteTest.php` — os casos `UC-CXU-27 · …` e `chaveDdd8 …` (lane MySQL `whatsapp-pest.yml`, tenant 98 × 99).
- **Regressão que defende:** em 2026-12-21 as 418 conversas do business 1 estavam sem `contact_id` e nenhuma das 344 memórias tinha `external_sources`: o vínculo antigo procurava pelo LID, que não é telefone, e o job do WhatsMeow nunca o chamava.
- **Status: 🧪** — CT 100 MySQL 2026-12-21: 10 passed no arquivo (inclui UC-CXU-28/29).

## UC-CXU-28 · O cabeçalho mostra o cliente, ou deixa vincular à mão
- **Persona:** atendente que quer saber, sem abrir o Contexto, com qual cliente está falando.
- **Aceite:** Dado uma conversa ligada · Quando a thread abre · Então o cabeçalho mostra "Cliente: Nome · Delphi código" (sem o código quando o contato não veio do Delphi) numa linha própria, abaixo da linha de canal e telefone, em que só o nome é cortado com reticências (o código do Delphi fica sempre visível) e com o nome inteiro no `title`, e o telefone real no lugar do LID; a coluna do nome tem largura mínima de 12rem e o cabeçalho quebra linha, então em 1024px os botões (Contexto, Resolver) descem e o nome continua legível; Dado uma conversa sem cliente · Então aparece "Vincular cliente", que abre o seletor de contatos já com o telefone e grava pelo `PATCH atendimento.inbox.link_contact`, e o vínculo à mão também atualiza a memória do cliente (método `manual`, troca o contato automático).
- **Teste:** `tests/js/caixa-unificada-cliente-no-cabecalho.test.tsx` — os 5 casos `UC-CXU-28 · …` (o 3º trava a linha própria, a largura mínima e o `title`; o 4º, que o código do Delphi não encolhe; o 5º, o cliente sem código); `Modules/Whatsapp/Tests/Feature/ConversaLigadaAoClienteTest.php` — `UC-CXU-28 · o cabeçalho recebe o cliente…` e `UC-CXU-28 · vínculo à mão…`.
- **Regressão que defende:** o cabeçalho só mostrava o LID (um número de 15 dígitos sem sentido para o atendente) e o seletor do Contexto vinha pré-preenchido com ele, por isso nunca achava o contato. E, na mesma linha do telefone, o nome do cliente encolhia a 7px em 1280 (largura da ROTA LIVRE) e a 0 em 1024 — medido em produção em 2026-12-21. Já em linha própria, em 1024 um nome longo ainda escondia o código do Delphi (236px para 319px de texto) — medido em produção em 2026-12-24.
- **Status: 🧪** — vitest local 2026-12-21: 3 passed (o 3º reprova com o cabeçalho anterior); o 4º e o 5º, de 2026-12-24, rodam no CI do PR; CT 100 MySQL 2026-12-21 (no arquivo do UC-CXU-27).

## UC-CXU-29 · As conversas antigas se ligam por um comando, rodado à mão
- **Persona:** [W], depois do merge, ligando as conversas que já existiam.
- **Aceite:** Dado conversas sem cliente · Quando roda `php artisan whatsapp:auto-link-contacts --business=<id> --pelo-telefone --dry-run` · Então mostra quantas ligaria e não grava nada; sem `--dry-run` liga pelo telefone; `--exceto=<ids>` pula as conversas listadas (empates entre empresas diferentes, ligados à mão); rodar de novo não muda nada (só toca conversa sem `contact_id`). O agendamento semanal, que roda sem `--pelo-telefone`, continua no modo antigo e não liga pelo telefone.
- **Teste:** `Modules/Whatsapp/Tests/Feature/ConversaLigadaAoClienteTest.php` — os 2 casos `UC-CXU-29 · …`.
- **Regressão que defende:** backfill em produção só com o sim do [W] (pedido 2026-12-21). Se o modo novo entrasse no agendamento semanal, o backfill rodaria sozinho no domingo.
- **Status: 🧪** — CT 100 MySQL 2026-12-21. **Não rodado em produção.** Estimativa só-leitura de 2026-12-21 no business 1: 39 conversas ligariam (11 delas com empate).

## UC-CXU-31 · Cliente que volta a escrever reabre a conversa
- **Persona:** atendente que resolveu a conversa de manhã; à tarde o cliente escreve que o erro voltou.
- **Aceite:** Dado a função "reabre a conversa" ligada (ou a distribuição) e uma conversa resolvida ou arquivada · Quando o cliente manda mensagem · Então ela volta a `open` e conta como não lida · Sem ligar, a situação não muda · resposta da equipe pelo celular, histórico reenviado e reação ("joinha") não reabrem.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — os casos `UC-CXU-31 · …`.
- **Regressão que defende:** nenhuma entrada de mensagem mexia na situação. A arquivada sumia da lista e do app com o cliente esperando.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-34 · A fila mostra todas as conversas dela
- **Persona:** atendente do fiscal, com muita conversa nova no comercial.
- **Aceite:** Dado mais de 50 conversas novas em outra fila · Quando filtro pela minha fila · Então aparecem as conversas dela e o total é o dela; o filtro em SQL dá o mesmo resultado que a etiqueta de fila mostrada em cada conversa (movida à mão, etiqueta, fila apagada, fila padrão).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — os 2 casos `UC-CXU-34 · …`.
- **Regressão que defende:** o filtro rodava em memória depois de paginar; fila com conversa mais antiga aparecia vazia.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-35 · Resposta pronta sai no canal em uso, e só muda a conversa se saiu
- **Persona:** atendente que fecha a conversa com `/fechar`.
- **Aceite:** Dado uma resposta pronta que resolve a conversa · Quando uso no WhatsMeow · Então o texto sai e a conversa fica resolvida; se o envio falha, a tela avisa, a conversa fica como estava e não conta como respondida.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — os 2 casos `UC-CXU-35 · …`.
- **Regressão que defende:** só o canal anterior (Baileys, ADR 0202) enviava. No WhatsMeow nada saía e a conversa era fechada mesmo assim.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-30 · Conversa comprida abre nas mensagens mais novas
- **Persona:** atendente de cliente antigo.
- **Aceite:** Dado uma conversa com mais de 200 mensagens · Quando abro · Então vejo as últimas, em ordem, e "Mostrar anteriores" traz o resto.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-30 · …`.
- **Regressão que defende:** a tela mostrava as 200 primeiras e a conversa parecia parada.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-32 · Nota interna não conta como resposta ao cliente
- **Persona:** atendente que anota antes de responder.
- **Aceite:** Dado um cliente esperando · Quando deixo uma nota interna · Então o relógio, a última mensagem e a posição na lista não mudam.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-32 · …`.
- **Regressão que defende:** a nota tirava a conversa da espera com o cliente sem resposta.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-33 · Mensagem que não saiu não conta como resposta
- **Persona:** atendente com o canal fora do ar.
- **Aceite:** Dado uma falha de envio · Então a conversa continua esperando resposta.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-33 · …`.
- **Regressão que defende:** falha de envio marcava a conversa como respondida.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-36 · Menu e robô só respondem na empresa que ligou, e no canal antigo seguem como estavam
- **Persona:** dono que ainda não ligou nada.
- **Aceite:** Dado menu e robô configurados · Quando a função está desligada, ou a trava de envio está ligada · Então nada sai · Ligada e com a trava aberta, o menu responde, em qualquer canal · No WhatsApp antigo (Baileys), menu ativo e pesquisa já saíam sem chave e continuam saindo · A nota da pesquisa não recebe menu.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-36 · …`.
- **Regressão que defende:** o conserto do menu não pode fazer nenhuma empresa responder sozinha.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-37 · Contato bloqueado não entra na caixa
- **Persona:** atendente que bloqueou um número de spam.
- **Aceite:** Dado um contato bloqueado · Quando ele escreve pelo WhatsMeow · Então nada chega à caixa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-37 · …`.
- **Regressão que defende:** o bloqueio só valia no canal anterior.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-38 · Sem acesso ao canal, não manda nada por ele · `[T0]`
- **Persona:** atendente que só vê o canal de vendas.
- **Aceite:** Dado um canal que não enxergo · Quando mando arquivo ou resposta pronta · Então recuso.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-38 · …`.
- **Regressão que defende:** só o envio de texto conferia o acesso.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-39 · Na empresa que ligou, só dá para atribuir a quem enxerga o canal
- **Persona:** supervisor que distribui.
- **Aceite:** Dado um colega sem o canal e `so_quem_tem_canal` ligada · Quando atribuo a ele · Então recuso com o motivo · Desligada, atribui como antes.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-39 · …`.
- **Regressão que defende:** a conversa ia para quem não a via e ficava sem dono.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-40 · A pesquisa sai ao resolver e a nota é gravada
- **Persona:** gestor que acompanha a satisfação.
- **Aceite:** Dado a pesquisa ligada · Quando resolvo · Então ela sai pelo canal da conversa e a nota de 1 a 5 ("5", "5 estrelas") é gravada sem reabrir · Mensagem que começa com número e pede algo ("1 atendente por favor", "4 não foi resolvido") não vira nota e volta para a fila · Nota com pedido junto grava a nota e reabre.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-40 · …`.
- **Regressão que defende:** a pesquisa não saía no canal em uso.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-41 · Cada atendimento conta uma vez
- **Persona:** gestor que lê os números.
- **Aceite:** Dado um cliente que volta depois de resolvido · Então abre outro atendimento, com o próprio tempo; o resolvido conta no dia em que foi resolvido.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-41 · …`.
- **Regressão que defende:** a mesma conversa era contada de novo todo dia.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-42 · Foto do cliente chega na hora
- **Persona:** atendente que recebe a foto do erro.
- **Aceite:** Dado um arquivo no WhatsMeow · Quando chega · Então a baixa é pedida na hora.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-42 · …`.
- **Regressão que defende:** só a rotina de hora em hora baixava.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-43 · Conversa começada pela equipe continua a mesma
- **Persona:** vendedor que chama o cliente primeiro.
- **Aceite:** Dado uma conversa aberta pelo telefone · Quando o cliente responde com o identificador do WhatsApp · Então cai na mesma conversa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-43 · …`.
- **Regressão que defende:** nascia uma segunda conversa do mesmo cliente.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-44 · Lembrete aparece na hora marcada
- **Persona:** atendente que prometeu retornar.
- **Aceite:** Dado um lembrete vencido · Então vira aviso no sino, uma vez, e some quando leio.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-44 · …`.
- **Regressão que defende:** saía com até uma hora de atraso e nenhuma tela mostrava.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-45 · Prazo por fila, no horário de trabalho
- **Persona:** supervisor do suporte.
- **Aceite:** Dado a função ligada · Então o prazo corre só no expediente, avisa antes, e ao estourar avisa o supervisor uma vez.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-45 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** o prazo contava noite e feriado, e o aviso repetia.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-46 · Esperando o cliente, o relógio para
- **Persona:** atendente que pediu um dado.
- **Aceite:** Quando marco que espero o cliente · Então o prazo para e esse tempo não entra na conta; a resposta dele, ou voltar a contar à mão, devolve o prazo.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-46 · …`.
- **Regressão que defende:** o tempo do cliente pesava contra a equipe.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-47 · Conversa nova vai para quem pode atender
- **Persona:** atendente presente na fila.
- **Aceite:** Dado a distribuição ligada · Então a conversa vai para quem está na fila, enxerga o canal, está presente e tem vaga · Sem ninguém, espera na fila.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-47 · …`.
- **Regressão que defende:** a fila tinha a opção na tela e nada acontecia.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-48 · Fora do horário, o cliente sabe quando volta
- **Persona:** cliente que escreve à noite.
- **Aceite:** Dado a função ligada · Então ele recebe a hora da volta, uma vez por atendimento.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-48 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-49 · Conversa parada é avisada e só depois encerrada
- **Persona:** supervisor com a caixa cheia.
- **Aceite:** Dado a função ligada · Quando o cliente some · Então recebe um aviso e, sem resposta, a conversa encerra · Se voltou a andar e parou de novo, recebe outro aviso antes.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-49 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-50 · Mensagem agendada sai na hora, uma vez
- **Persona:** vendedor que quer mandar amanhã cedo.
- **Aceite:** Dado a função ligada · Quando agendo · Então sai uma vez só, se a trava de envio deixar, e se não sair eu sou avisado · A que passou da hora não sai atrasada.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-50 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-53 · O que falhou pode ser mandado de novo
- **Persona:** atendente com o canal instável.
- **Aceite:** Dado uma mensagem que não saiu · Então a tela diz e oferece mandar de novo; o segundo toque não duplica.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-53 · …`.
- **Regressão que defende:** a mensagem que falhou aparecia igual às outras.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-54 · Achar a conversa por qualquer palavra
- **Persona:** atendente que lembra do assunto.
- **Aceite:** Quando busco uma palavra de uma mensagem antiga · Então a conversa aparece, e "Mostrar mais" chega às que passam das 50.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-54 · …`.
- **Regressão que defende:** a busca só olhava a última mensagem e a lista parava em 50.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-55 · Quem espera há mais tempo vem primeiro
- **Persona:** atendente que começa o dia.
- **Aceite:** Quando ordeno por espera · Então a mais antiga sem resposta é a primeira.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-55 · …`.
- **Regressão que defende:** não havia essa ordem.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-56 · Encerrar diz o assunto e como resolveu
- **Persona:** supervisor que quer saber do que reclamam.
- **Aceite:** Dado assuntos cadastrados · Quando resolvo · Então escolho o assunto, preencho os campos dele e escrevo a solução · Sem assuntos cadastrados, resolve direto.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-56 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-57 · A conversa vira chamado
- **Persona:** suporte que achou um defeito.
- **Aceite:** Quando abro o chamado pela conversa · Então ele nasce com número e a situação aparece ao lado · O cliente só é avisado do fim se a empresa ligou, e depois que a versão com o conserto foi publicada. Com o mesmo aviso ligado, a pergunta da equipe sai na conversa e a resposta volta para o chamado (UC-VOZ-43).
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-57 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** o atendente copiava o relato para outra tela.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-58 · Quem está em treinamento passa pelo supervisor
- **Persona:** atendente novo.
- **Aceite:** Dado a função ligada · Quando respondo · Então fica à espera do supervisor, em todas as portas de envio.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-58 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-60 · Passar de nível leva o motivo
- **Persona:** atendente que não consegue resolver.
- **Aceite:** Quando passo para o nível 2 · Então o motivo vai junto e só recebe quem enxerga o canal. Escolher quem recebe exige `whatsapp.assign`; sem ela, a conversa fica na fila.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-60 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-61 · Cartão e senha aparecem escondidos
- **Persona:** cliente que mandou o cartão.
- **Aceite:** Dado a função ligada · Então a conversa, a lista, a transcrição e o app mostram cartão e senha mascarados, e número de pedido não.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-61 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-62 · Apagar os dados a pedido da pessoa
- **Persona:** dono que recebeu o pedido.
- **Aceite:** Quando apago · Então some o nome, o telefone, o que ela escreveu, a memória do contato, os telefones extras e o relato no chamado que era só dela, e os números do período ficam.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-62 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-63 · Nada disso funciona na conversa de outra empresa · `[T0]`
- **Persona:** atendente curioso.
- **Aceite:** Dado uma conversa da empresa 99, ou de canal que não enxergo · Quando chamo qualquer ação · Então 404 ou 403.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-63 · …`.
- **Regressão que defende:** isolamento por empresa (ADR 0093).
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-64 · Resposta pronta sai com o nome certo
- **Persona:** cliente que recebe a mensagem.
- **Aceite:** Então a marca vira o nome do cliente e o de quem atende, e nunca sai crua.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-64 · …`.
- **Regressão que defende:** a marca chegava crua ao cliente.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-65 · O colega vê quem está escrevendo
- **Persona:** duas pessoas na mesma conversa.
- **Aceite:** Quando alguém escreve · Então o outro vê o nome · O campo de contato extra recusa senha.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-65 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** dois respondiam a mesma coisa.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-70 · Artigo aprovado na resposta e na página do cliente
- **Persona:** cliente que procura sozinho.
- **Aceite:** Então a equipe acha o artigo aprovado sem sair da resposta · Com a função ligada, o cliente lê só o que foi liberado, só daquela empresa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-70 · …` e `tests/js/caixa-unificada-atendimento-completo.test.tsx`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-71 · IA dentro do limite e só com artigo aprovado
- **Persona:** dono preocupado com o gasto.
- **Aceite:** Dado a função ligada · Então a IA respeita o limite da empresa, não recebe dado pessoal e só usa artigo aprovado.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-71 · …`.
- **Regressão que defende:** a sugestão ignorava o limite.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-72 · Outro sistema sabe que a conversa mudou
- **Persona:** integrador.
- **Aceite:** Quando a conversa nasce, o cliente volta, a situação ou o responsável muda · Então o aviso sai uma vez, sem nome, telefone nem texto.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-72 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-73 · Instagram e e-mail respondem pela caixa
- **Persona:** atendente de loja.
- **Aceite:** Então o Instagram responde dentro de 24 horas e o e-mail volta no mesmo assunto.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-73 · …`.
- **Regressão que defende:** a resposta era aceita e não saía.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-74 · Chamar o colega na nota
- **Persona:** atendente que precisa do fiscal.
- **Aceite:** Quando escrevo @nome na nota interna · Então ele é avisado, se enxerga o canal, e o cliente não recebe nada.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-74 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-75 · Nota baixa avisa na hora
- **Persona:** supervisor.
- **Aceite:** Dado nota até o limite da empresa · Então quem atendeu e o supervisor são avisados · Nota boa não avisa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-75 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-76 · Milhares de conversas não pesam a tela
- **Persona:** empresa com três mil conversas.
- **Aceite:** Dado 3.000 conversas a mais · Então a lista faz as mesmas consultas e traz 50.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-76 · …`.
- **Regressão que defende:** consulta por linha derruba a tela na empresa grande.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-77 · Imprimir a conversa inteira
- **Persona:** atendente que precisa anexar a conversa.
- **Aceite:** Quando imprimo ou guardo em PDF · Então saem todas as mensagens abertas, com telefone, e a que não foi enviada diz isso · A nota interna só entra se eu marcar.
- **Teste:** `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-77 · …`.
- **Regressão que defende:** a impressão saía só com o pedaço que estava à vista na janela.
- **Status: 🧪** — vitest local 2026-12-24.

## UC-CXU-78 · Instagram e Messenger entram na caixa · `[T0]`
- **Persona:** cliente que escreve no Direct.
- **Aceite:** Dado um canal com o segredo e a conta do Meta · Quando chega um evento assinado · Então vira conversa daquela empresa, uma vez · Sem assinatura certa, ou de outra conta, nada é gravado.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-78 · …`.
- **Regressão que defende:** o recebimento existia e nenhum endereço o chamava.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-79 · A fila entrega por carga ou por assunto
- **Persona:** supervisor da fila.
- **Aceite:** Então a conversa vai para quem tem menos abertas, ou para quem conhece a etiqueta dela; sem ninguém que conheça, vai para quem tem menos.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-79 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-80 · Plantão e horário próprio da fila
- **Persona:** empresa com plantão.
- **Aceite:** Então a fila de plantão conta dia e noite, e a que tem horário próprio usa o dela.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-80 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-81 · Quem mudou o quê
- **Persona:** supervisor que confere.
- **Aceite:** Então ao lado da conversa aparecem situação, fila e responsável, com quem mudou.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-81 · …`.
- **Regressão que defende:** ficava gravado e nenhuma tela mostrava.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-82 · Versão do sistema e certificado do cliente · `[T0]`
- **Persona:** suporte da empresa que atende as outras.
- **Aceite:** Então aparecem ao lado da conversa, só para a empresa que dá suporte.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-82 · …`.
- **Regressão que defende:** cruzar cadastro de outra empresa só vale para quem dá suporte (ADR 0305).
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-83 · Conversa resolvida vira rascunho de artigo
- **Persona:** supervisor do conhecimento.
- **Aceite:** Dado a IA ligada · Quando peço · Então nasce um rascunho, que não aparece na busca até ser aprovado.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-83 · …`.
- **Regressão que defende:** função nova.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-84 · O código interno do WhatsApp não aparece nem sai
- **Persona:** atendente de cliente que chegou sem nome.
- **Aceite:** Dado uma conversa sem nome · Então a lista mostra o telefone, ou "Sem nome" · Marca sem valor na resposta avisa e não envia.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-84 · …`.
- **Regressão que defende:** `{{telefone}}` mandava o código interno ao cliente, e a marca sem valor saía crua.
- **Status: 🧪** — MySQL e vitest locais 2026-12-24.

## UC-CXU-85 · Dois trabalhos ao mesmo tempo não repetem nada
- **Persona:** cliente que recebe a mensagem.
- **Aceite:** Dado dois processos ou dois cliques juntos · Então sai um aviso de parada e uma pesquisa, abre um atendimento e o limite de cada pessoa vale.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-85 · …`.
- **Regressão que defende:** aviso, pesquisa e atendimento saíam em dobro, e o limite era passado.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-86 · Cliente que volta não espera por quem não está
- **Persona:** cliente de um atendente que saiu ou está ausente.
- **Aceite:** Dado que o responsável saiu da empresa e a função está ligada · Então a conversa volta para a fila na hora; sem ligar, fica com ele e a equipe é avisada uma vez · Dado que está ausente · Então a fila entrega a outra pessoa, se a empresa ligou, ou a equipe é avisada.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-86 · …`.
- **Regressão que defende:** a conversa reabria com quem não ia responder, e ninguém sabia.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-87 · O segundo telefone liga ao cliente · `[T0]`
- **Persona:** atendente que guardou o outro número do cliente.
- **Aceite:** Quando o cliente escreve do segundo telefone · Então a conversa já vem ligada a ele, só na própria empresa.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-87 · …`.
- **Regressão que defende:** o número guardado não servia para reconhecer quem escreveu.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-88 · Endereço estranho não derruba a tela
- **Persona:** qualquer pessoa com um link torto.
- **Aceite:** Dado `?q[]=x` ou um número enorme no endereço · Então a caixa, a busca e a ajuda abrem, ou dizem que não existe.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-88 · …`.
- **Regressão que defende:** davam erro 500.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-90 · O assistente responde só com artigo liberado
- **Persona:** cliente com uma dúvida comum.
- **Aceite:** Dado a função ligada e o canal marcado · Quando a dúvida está num artigo aprovado com a etiqueta "publico" · Então a resposta diz que é do assistente e de qual artigo saiu · Sem artigo, ou se a IA não sabe · Então chama uma pessoa, com o resumo numa nota interna · Ninguém ligou, nada responde.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-90 · …`.
- **Regressão que defende:** função nova; artigo interno, de outra empresa ou dado pessoal não vai para a IA nem para o cliente.
- **Status: 🧪** — MySQL e vitest locais 2026-12-24.

## UC-CXU-91 · Dois robôs não conversam para sempre
- **Persona:** cliente que também usa resposta automática.
- **Aceite:** Dado dez mensagens automáticas na mesma conversa em uma hora · Então o sistema para de responder sozinho até a hora passar.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-91 · …`.
- **Regressão que defende:** a resposta de um robô chamava a do outro, sem fim.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-93 · O nome de quem respondeu chega ao cliente
- **Persona:** cliente que quer saber com quem fala.
- **Aceite:** Dado a função ligada · Quando a pessoa responde · Então o cliente recebe o nome no começo · Desligada, recebe só o texto.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-93 · …`.
- **Regressão que defende:** o teste olhava só a tela, não o que saía.
- **Status: 🧪** — MySQL local 2026-12-24.

## UC-CXU-94 · O e-mail do cliente vira conversa · `[T0]`
- **Persona:** cliente que prefere e-mail.
- **Aceite:** Dado a função ligada e um canal de e-mail com a chave do serviço · Quando o e-mail chega assinado · Então vira conversa, ligada ao cliente do cadastro da própria empresa, com o assunto à vista e os anexos aceitos, contando uma não lida por e-mail · Dois e-mails juntos de quem nunca escreveu entram na mesma conversa · A assinatura de um pedido não serve para outro texto · A resposta volta no mesmo assunto e na mesma linha do e-mail do cliente · Sem assinatura certa, nada entra · Resposta automática não abre atendimento.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` e `tests/js/caixa-unificada-atendimento-completo.test.tsx` — `UC-CXU-94 · …`.
- **Regressão que defende:** função nova; o e-mail só saía, não chegava.
- **Status: 🧪** — MySQL e vitest locais 2026-12-24. O serviço de e-mail é simulado.

## UC-CXU-95 · O botão "Nova conversa" do menu abre o diálogo de nova conversa
- **Persona:** atendente que está em outra tela e quer falar com um cliente agora.
- **Aceite:** Dado o botão "Nova conversa" do menu Atendimento, que leva a `/atendimento?new=1` · Quando a Caixa abre · Então o diálogo "Nova conversa" já vem aberto; Quando fecho o diálogo · Então o `new` sai da URL (os outros filtros ficam) e recarregar a página não o reabre; Dado a Caixa sem `new=1` · Então o diálogo fica fechado até eu clicar em "+ Nova conversa".
- **Teste:** `tests/js/caixa-unificada-nova-conversa-url.test.tsx` — os 3 casos `UC-CXU-95 · …`.
- **Regressão que defende:** até 2026-12-22 o menu mandava `?new=1` e nenhum código lia o parâmetro: o botão principal do módulo só abria a lista (auditoria Whatsapp, lote 4).
- **Status: 🧪** — vitest local 2026-12-22.

---

## UC-CXU-96 · O cabeçalho da Caixa só tem ação desta tela
- **Persona:** atendente que olha o topo da tela e precisa saber o que cada controle faz.
- **Aceite:** Dado a Caixa aberta, mesmo por quem administra o atendimento · Então nenhum controle do cabeçalho leva a outra tela (Painel, Canais e Modelos são abas do Atendimento), não existe botão de Filas e os controles de primeiro nível são, nessa ordem, "?" (Guia), o ícone "Canais e contas" e "+ Nova conversa"; Quando clico no "?" · Então o Guia abre; Quando clico no ícone de canais · Então a gaveta de canais e contas abre; Dado o disparo de campanha desligado na empresa · Então não existe botão de envio em massa; Dado o disparo ligado · Então o botão aparece como "Envio em massa" e abre a gaveta.
- **Teste:** `tests/js/caixa-unificada-cabecalho-acoes.test.tsx` — os 6 casos `UC-CXU-96 · …`.
- **Regressão que defende:** até 2026-12-30 o cabeçalho tinha seis links de texto iguais com três comportamentos (trocar de página, abrir menu, abrir gaveta) e repetia abas com outro nome ("Templates" × "Modelos", "Canais" duas vezes); o Painel só era alcançado por ali.
- **Status: 🧪** — escrito em 2026-12-30; roda no CI do PR (sem `node_modules` na máquina desta sessão).

## UC-CXU-97 · O Atendimento tem três abas, e a aba Filas abre a gaveta de filas
- **Persona:** quem administra o atendimento e procura onde se configura cada coisa.
- **Aceite:** Dado o menu por ramo ligado e todas as permissões · Então o Atendimento mostra Conversas, Relatórios (Painel, Métricas, Satisfação) e Configurar (Canais, Filas, Modelos da Jana, Modelos do WhatsApp, Macros); Dado o endereço `/atendimento/caixa-unificada?filas=1` · Quando a Caixa abre · Então a gaveta de Filas já vem aberta; Quando fecho a gaveta · Então o `filas` sai da URL (os outros filtros ficam) e montar a tela de novo não a reabre; Dado o menu anterior · Então "Filas" aparece nos atalhos só para quem tem `whatsapp.settings.manage`.
- **Teste:** `tests/js/caixa-unificada-cabecalho-acoes.test.tsx` — os 3 casos `UC-CXU-97 · …`; `tests/Feature/Menu/MenuPorRamoContratoTest.php` — `UC-CXU-97 · o Atendimento tem três abas…`; `Modules/Whatsapp/Tests/Feature/MenuGhostsPermissaoContratoTest.php` — `R-WA-MENU-PERM-02` e `05`.
- **Regressão que defende:** sete abas no mesmo nível misturavam o trabalho do dia (Conversas) com relatório e configuração, e as Filas só existiam atrás de um botão do cabeçalho.
- **Status: 🧪** — escrito em 2026-12-30; roda no CI do PR.

## UC-CXU-99 · A atualização automática só trabalha pelo que pediu, e só quem abre a conversa a marca como lida
- **Persona:** atendente com a conversa aberta o dia inteiro; cliente que vê o tique azul só quando alguém leu.
- **Aceite:** Dado uma conversa aberta · Quando a tela se atualiza sozinha (a cada 5 s) · Então vêm a conversa, as mensagens, a lista e os totais, sem refazer o contexto do cliente, o token de tempo real nem a saúde dos canais; Quando o pedido traz a conversa ou as mensagens (abrir pela URL, trocar, atualizar, salvar) · Então ela fica lida, o WhatsApp é avisado uma vez e a lista do mesmo pedido já sai sem o contador; Quando o pedido é de outra coisa (avisos, presença, lista, saúde do canal), mesmo com `?thread=` no endereço · Então nada é marcado; Conversa de outra empresa · Então vem vazia e continua não lida.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — os 3 casos `UC-CXU-99 · …`.
- **Regressão que defende:** até 2026-12-31 todo pedido com `?thread=` refazia essas consultas, e um pedido só de avisos marcava a conversa como lida e mandava o tique azul.
- **Status: 🧪** — MySQL (CT 100) 2026-12-31.

## UC-CXU-100 · O filtro escolhido fica valendo, e um soma com o outro
- **Persona:** atendente que separa a caixa por status, canal, fila ou tag.
- **Aceite:** Quando escolho um filtro · Então a lista, o botão e a opção marcada mostram o filtro; Quando escolho outro, mesmo antes de a lista chegar · Então os dois valem juntos; Quando a tela se atualiza sozinha · Então o filtro continua; Dado uma conversa aberta · Quando filtro · Então ela segue aberta; Quando peço "Mostrar mais" · Então o filtro continua.
- **Teste:** `tests/js/caixa-unificada-filtros-e-lista.test.tsx` — os casos `UC-CXU-100 · …`; `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-100 · …`.
- **Regressão que defende:** a tela pedia só a lista e os totais, e os filtros ficavam com o valor da abertura. Medido em produção 2027-01-01: "Sem CRM vinculado" e depois "Janela 24h" deixavam só a janela no endereço.
- **Status: 🧪** — vitest local 2027-01-01; o Pest roda no CI do PR.

## UC-CXU-101 · "Mostrar mais" chega à última conversa
- **Persona:** atendente que procura conversa antiga rolando a lista.
- **Aceite:** Dado uma caixa com mais de 500 conversas · Quando peço "Mostrar mais" · Então o que aparece dobra a cada clique, até a última; Dado uma caixa acima de 2.000 · Então, no limite, o botão dá lugar a um aviso para usar a busca ou os filtros.
- **Teste:** `tests/js/caixa-unificada-filtros-e-lista.test.tsx` — os casos `UC-CXU-101 · …`; `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — `UC-CXU-101 · …`.
- **Regressão que defende:** o servidor parava em 500 e o botão continuava lá sem fazer nada (medido em produção 2027-01-01: 500 de 781).
- **Status: 🧪** — vitest local 2027-01-01; o Pest roda no CI do PR.

## UC-CXU-102 · O número do menu é o que a pessoa acha na Caixa
- **Persona:** quem vê "Atendimento 4" no menu e vai procurar as 4.
- **Aceite:** Dado mensagens não lidas em conversa de cliente, no celular do dono (avisos do motor), em canal sem acesso e em outra empresa · Quando o menu conta · Então só entra o que a pessoa enxerga na Caixa, e o número é igual ao da opção "Não lidas", no menu novo e no das telas antigas.
- **Teste:** `Modules/Whatsapp/Tests/Feature/CasosDoAtendimentoTest.php` — os 2 casos `UC-CXU-102 · …`; `SidebarCountsTest.php` — `R-WA-083-001`.
- **Regressão que defende:** o menu somava todas as conversas da empresa. Medido em produção 2027-01-01: menu com 4, Caixa com 0; as 4 eram do celular do dono.
- **Status: 🧪** — escrito em 2027-01-01; roda no CI do PR.

---

## Backlog (prosa honesta — sem UC até ganhar teste que o cite)

O charter descreve estes comportamentos e eles existem na tela, mas **não têm teste** hoje —
então não viram UC (G-2 pune UC órfão, e UC sem prova é afirmação, não contrato):

- [BACKLOG] Real-time: Centrifugo `omnichannel:business:{id}:channel:{canal}` + polling 5s SEMPRE em paralelo, com pausa quando a aba está inativa (US-WA-066 — cliente real cancelou contrato por mensagem perdida).
- [BACKLOG] `preserveScroll` + `preserveState` em todo `router.reload` — sem eles a thread pula quando chega mensagem (US-WA-068).
- [BACKLOG] Switch de conversa recarrega só `thread`+`messages` no `only:[]`, nunca a lista inteira (lição de performance D-14).
- [BACKLOG] Abrir conversa preserva TODOS os filtros da URL atual (aba, canal, conta, fila, 24h, tags, ordem) — regressão real 2026-09-25: `?tab=unread` virava `?tab=all&thread=N`.
- [BACKLOG] O contador da conversa aberta some da lista na hora, sem esperar a próxima atualização; e o badge "Atendimento" do menu lateral acompanha (`shell.sidebar_counts` nas recargas parciais).
- [BACKLOG] Atalhos de teclado J/K (navegar), `/` (buscar), E (resolver), A (aguardando), ⌘⇧N (toggle Resp/Nota) — ignorando quando o foco está em input/textarea.
- [BACKLOG] As 7 abas de status (`all`/`unread`/`assigned`/`bot`/`awaiting_human`/`resolved`/`archived`) filtram por `?tab=` e mapeiam o `?status=` legado.
- [BACKLOG] Canal em homologação (`status != active`) vira preview-only: banner amarelo na thread, chip "em breve" na lista e composer desabilitado em modo cliente (nota interna segue permitida).
- [BACKLOG] Macros `/` com autocomplete inline e variáveis `{{nome}}`/`{{telefone}}`/`{{operador}}` com preview resolvido — nota interna mantém o literal.
- [BACKLOG] SLA pill (75% âmbar, estourado vermelho) só conta quando o cliente falou por último.
- [BACKLOG] Favoritos por usuário em `localStorage`, sem DB (anti-hook do charter) — favoritas ordenam no topo.
- [BACKLOG] Modo apresentação esconde notas internas por padrão.

> Os de frontend (atalhos, abas, preview-only, SLA, favoritos, transcript) pedem **e2e Playwright**,
> não Pest de controller — a lane hoje cobre só o payload do `CaixaUnificadaController`. Os de
> real-time pedem um harness de Centrifugo que não existe no CI.
