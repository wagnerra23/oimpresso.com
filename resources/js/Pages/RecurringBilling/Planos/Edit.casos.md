---
id: resources-js-pages-recurring-billing-planos-edit-casos
casos: Editar plano de assinatura · /recurring-billing/planos/{id}/editar
irmaos: Edit.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: mudar o valor do plano muda o que TODAS as assinatura ligadas a ele vão faturar no próximo ciclo.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-11-23 (PR forma do protótipo, auditoria RecurringBilling) — REVALIDACAO ANALITICA, suite NAO executada (Pest só no CT 100). O que a mudanca E: a URL passa a renderizar a lista de planos com o PlanoFormDrawer aberto (o formulario da pagina saiu); o controller manda tambem as props da lista. Os UCs de gravacao, slug e tenant seguem pelos mesmos POST/PUT e pelo mesmo findOrFail escopado; o UC novo desta revisao tem teste em Wave6PlanCrudTest. Status segue do manifesto G-7. ---- REGISTRO ANTERIOR: last_run 2026-09-08. 2026-09-08 (PR tokenizacao da superficie) — REVALIDACAO ANALITICA, suite NAO executada. Por que: Pest so roda no CT 100 (proibicao Tier 0) e o checkout de la nao contem esta mudanca, entao rodar ali produziria recibo de OUTRO codigo. O que a mudanca E: 518 trocas de `className` (cor crua -> token do DS: bg-white->bg-card, text-stone-*->text-foreground/muted-foreground, ring/border-stone-*->ring/border-border). Zero linha de logica, controller, service ou query. MEDIDO, nao lido: (a) grep por `className|bg-white|text-stone|oklch|css|tailwind|style=` nos 14 arquivos de teste citados por estes casos.md devolveu 0 hits em TODOS, com controle positivo (8 a 33 asserts casam por arquivo, logo o grep funciona); (b) as cores de STATUS ficaram INTACTAS — o diff toca emerald/amber/rose em 2 pontos e ambos sao vizinhanca neutra (`border-stone-300`->`border-border` ao lado de um `focus:ring-rose-100` preservado, e o cinza do icone NAO-pinado ao lado de um `fill-amber-500` preservado), o que mantem o UC-RBSUB-07 ("Larissa/Wagner leem a lista por cor") valido; (c) contraste medido no runtime antes/depois: identico (425 passam AA / 27 reprovam / pior 1.00 nos dois estados). Isto NAO substitui execucao: o Status continua vindo do manifesto G-7, que a lane do PR alimenta. ---- REGISTRO ANTERIOR: last_run 2026-07-28."
---

# Casos de Uso & Aceite — Editar plano (`/recurring-billing/planos/{id}/editar`)

> **Âncora:** `CU-RB-01` (cadastrar/manter plano) do
> [SDD §6.1](../../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md).
> Os UC derivam do **contrato**, nunca do `.tsx`.
>
> 🔴 **Esta é a tela mais `[V0]` do módulo, e não parece.** Ela é um CRUD trivial na aparência — mas
> `invoice.valor = plan.valor` (SDD §5.3 F2 passo 4). **Salvar aqui redefine o valor da próxima
> fatura de toda assinatura ligada ao plano**, sem nenhuma confirmação. Qualquer mudança neste fluxo
> cai sob a REGRA MESTRE ([proibicoes](../../../../../memory/proibicoes.md)): dupla confirmação por 2
> caminhos + tabela antes→depois + OK humano.
>
> ⚠️ **Força do veredito:** rodam na **nightly CT100**, **não no PR**, **não bloqueiam merge**.
> Status **🧪, nunca ✅** — não rodei nada.

## Rastreabilidade

| UC | Caso de uso | Prio | CU | Teste | Status |
|----|-------------|------|----|-------|--------|
| UC-RBPNE-01 | Editar valor/ciclo preserva os demais campos | must `[V0]` | `CU-RB-01` 2 | `Wave6PlanCrudTest` | 🧪 |
| UC-RBPNE-02 | Editar plano de outro business é 404 | must `[T0]` | `CU-RB-01` 5 | `Wave6PlanCrudTest` | 🧪 |
| UC-RBPNE-03 | `/planos/{id}/editar` é a lista com o drawer de edição aberto | must | `CU-RB-01` 2 | `Wave6PlanCrudTest` | 🧪 |
| UC-RBPNE-04 | Trocar valor ou ciclo diz quantos contratos muda e só grava com o aceite | must `[V0]` | `CU-RB-01` 2 | `CancelarAssinaturaFaturasContratoTest` | 🧪 |
| UC-RBPNE-05 | Faixa de licença e uso incluído gravam pela tela, com aceite, e não somem | must `[V0]` | US-RB-072 | `CarteiraDeContratosContratoTest` | 🧪 |

---

## UC-RBPNE-01 · Editar valor/ciclo preserva os demais campos · `must` `[V0]`
- **Persona:** Wagner reajusta a mensalidade de R$ 150 pra R$ 165 e muda de mensal pra trimestral.
  O `fiscal_type`, o `trial_days`, a descrição e o `slug` **não podem** se perder no caminho.
- **Aceite:** Dado um plano existente com todos os campos preenchidos · Quando submeto
  `PUT /recurring-billing/planos/{id}` alterando **só** `valor` e `ciclo` · Então os dois mudam e
  **todos os outros campos permanecem exatamente como estavam**.
- **Teste:** [`Wave6PlanCrudTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave6PlanCrudTest.php)
  — `R-RB-WAVE6-2 — update altera valor + ciclo preservando outros campos`.
- **Contrato:** `CU-RB-01` item 2 + `Edit.charter.md` §Goals (form pré-preenchido via prop `plan`).
- **Regressão que defende:** um `update($request->all())` que zere campos ausentes do payload. Como o
  `fiscal_type` decide **se sai NFe**, perdê-lo silenciosamente quebra o diferencial do módulo
  (`CU-RB-09`); e perder o `ciclo` muda **quando** o dinheiro entra.
- **Status: 🧪**

---

## UC-RBPNE-02 · Editar plano de outro business é 404 · `must` `[T0]`
- **Persona:** qualquer tenant. O ID do plano é um inteiro sequencial — adivinhar é trivial.
- **Aceite:** Dado um plano de biz=1 · Quando um usuário biz=99 abre `edit` ou submete `update` com
  aquele ID · Então **404** — nem lê, nem grava.
- **Teste:** [`Wave6PlanCrudTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave6PlanCrudTest.php)
  — `R-RB-WAVE6-5 — cross-tenant edit() biz=99 acessando plano biz=1 dispara 404`.
- **Contrato:** `CU-RB-01` item 5 + `CU-RB-10` +
  [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
  Teste biz=1 vs biz=99, **nunca biz=4** ([ADR 0101](../../../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md)).
- **Regressão que defende:** o pior caso deste módulo — alterar o preço do plano de **outra empresa**
  e mudar o faturamento dela no ciclo seguinte, sem que ninguém veja.
- **Status: 🧪**

---

## UC-RBPNE-03 · `/planos/{id}/editar` é a lista com o drawer de edição aberto · `must`
- **Persona:** Wagner abre um link de edição salvo; espera o plano preenchido, com a lista atrás.
- **Aceite:** Dado um plano do business da sessão · Quando acesso `GET /recurring-billing/planos/{id}/editar`
  · Então a resposta é a **lista de planos** (props `filters`, `plans`, `kpis`) **com o drawer de edição
  aberto** no plano certo (prop `plan` com ciclo, ativo e campos fiscais vindos do banco). O 404 de
  outro business (UC-RBPNE-02) continua antes de qualquer prop da lista.
- **Teste:** [`Wave6PlanCrudTest`](../../../../../Modules/RecurringBilling/Tests/Feature/Wave6PlanCrudTest.php)
  — `UC-RBPNE-03 — /planos/{id}/editar rende a lista com o drawer de edição aberto no plano da sessão`.
- **Contrato:** forma do protótipo `rb-planos` (`ROTAS["rb-planos"].drawers.editar`),
  [ADR UI-0029](../../../../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md).
  **Substitui** a página de edição inteira que esta URL abria até 2026-11-23.
- **Regressão que defende:** o drawer abrir com campos vazios ou de outro plano porque a URL deixou de
  carregar o `plan` junto da lista.
- **Status: 🧪**

## UC-RBPNE-04 · Trocar valor ou ciclo diz quantos contratos muda e só grava com o aceite · `must` `[V0]`

**Dado** um plano com contratos vivos (ativos, em teste, atrasados ou pausados)
**Quando** salvo com valor ou ciclo diferente
**Então** nada é gravado e o drawer diz quantos contratos passam a ser cobrados pelo valor novo na próxima fatura;
só grava depois de marcar "Mudar também quem já é cliente". Nome, descrição e fiscal não pedem aceite. Com
`RB_FATURA_USA_VALOR_DA_ASSINATURA` ligado a fatura já sai pelo valor do contrato, e não há o que confirmar.

- **Teste:** [`CancelarAssinaturaFaturasContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CancelarAssinaturaFaturasContratoTest.php) — `UC-RBPNE-04`.
- **Contrato:** US-RB-070 · REGRA MESTRE (apresentar o impacto antes de aplicar).
- **Status: 🧪**

## UC-RBPNE-05 · Faixa de licença e uso incluído do plano · `must` `[V0]`

**Dado** a função Licenças ligada e contratos vivos no plano
**Quando** gravo faixas de preço por licença
**Então** o drawer diz quantos contratos mudam e só grava com o aceite; salvar depois só o nome não apaga as faixas; uso
incluído sem o preço do excedente é recusado. Sem a função, os campos não aparecem e o plano segue como antes.

- **Teste:** [`CarteiraDeContratosContratoTest`](../../../../../Modules/RecurringBilling/Tests/Feature/CarteiraDeContratosContratoTest.php) — `UC-RBPNE-05`.
- **Contrato:** US-RB-072.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Editar plano **soft-deleted** é impossível (`findOrFail` ignora trashed) — o charter
  declara como anti-pattern; nenhum teste prova.
- **[BACKLOG]** Mudar o `slug` avisa o risco (é parte da URL pública futura) — hoje é só copy do charter.
- **[BACKLOG]** O impacto já aparece antes de gravar (UC-RBPNE-04). Congelar o valor no contrato, para o
  plano novo valer só para cliente novo, segue como escolha por empresa e decisão de [W].

---

## Refs

- Charter (lei): [`Edit.charter.md`](Edit.charter.md)
- SDD (âncora): [`SDD-cobranca-recorrente-v1.0.md`](../../../../../memory/requisitos/RecurringBilling/SDD-cobranca-recorrente-v1.0.md) §6.1 `CU-RB-01` · §5.3 F2
- SPEC (US): US-RB-001
- Símbolos: `PlanController@edit` · `PlanController@update` · `UpdatePlanRequest`
- Irmãos do mesmo CU: [`Index.casos.md`](Index.casos.md) · [`Create.casos.md`](Create.casos.md)
- Gate: `scripts/casos-coverage-guard.mjs` ([ADR 0264](../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md))
