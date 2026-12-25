---
id: resources-js-pages-ponto-aprovacoes-index-casos
casos: Fila de aprovação de intercorrências · /ponto/aprovacoes
irmaos: Index.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F5 + §6.2 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é onde a ausência vira (ou não) abono — a decisão daqui altera apuração e banco de horas.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Fila de aprovação de intercorrências

> **Âncora:** `CU-PONTO-06`, `CU-PONTO-07` e `CU-PONTO-12` do
> [SDD §6.2/§6.5](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md), cruzados com
> **US-PONTO-003** (estados canon + trilha de aprovação) e a Blade legada `aprovacoes/index.blade.php`.
> Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: reprova visível,
> **não bloqueia merge**.
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-PAPR-01 | Rejeitar exige motivo registrado | must | `CU-PONTO-06` + US-PONTO-003 | `JornadaWorkflowContratoTest` | ✅ verde na lane |
| UC-PAPR-02 | Aprovação em lote não decide fora do meu empregador | must `[T0]` | `CU-PONTO-07` + ADR 0093 | `JornadaWorkflowContratoTest` | ✅ verde na lane |
| UC-PAPR-03 | A fila abre no que está pendente | should | `CU-PONTO-06` + charter | `JornadaWorkflowContratoTest` | ✅ verde na lane |
| UC-PAPR-04 | Urgente sobe na fila | should | `CU-PONTO-06` + F5 | `JornadaWorkflowContratoTest` | ✅ verde na lane |
| UC-PAPR-05 | Aprovação em lote confirma no diálogo do DS antes de enviar | must | `CU-PONTO-07` + ata Ponto 2026-09-14 (R3) | `ponto-aprovacoes-lote-dialogo.test.tsx` | 🧪 teste cita o UC, sem veredito |
| UC-PAPR-06 | Fila do REP-P mostra só marcação do celular fora da área, do meu empregador | must `[T0]` | thread 06 §C + ADR 0383 (geofence sinaliza) | `RepPFilaGestorContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-PAPR-07 | Validar registra na trilha e não toca a marcação | must | thread 30 PR 3 + [W] 2026-09-29 | `RepPFilaGestorContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-PAPR-08 | Recusar grava anulação nova; a original fica, e não se decide duas vezes | must | D3 da ata 2026-09-14 + Portaria 671/2021 | `RepPFilaGestorContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-PAPR-09 | Decidir (recusar, validar, aprovar, rejeitar, lote) exige `ponto.aprovacoes.manage` | must | [W] 2026-09-29 + [W] 2026-12-22 | `RepPFilaGestorContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-PAPR-10 | Rejeitar recusa motivo curto e intercorrência que não está pendente | must | `CU-PONTO-06` + auditoria 2026-12-22 | `JornadaWorkflowContratoTest` | 🧪 teste cita o UC, sem veredito |

**[BACKLOG]:**

- `[BACKLOG]` Decidir uma intercorrência já decidida (aprovar duas vezes, ou aprovar a rejeitada) é
  recusado — o `IntercorrenciaService` é quem guarda a máquina de estados; sem 2ª âncora escrita, fica
  backlog até alguém medir o serviço.
- `[BACKLOG]` A decisão aplica o efeito na apuração/banco de horas conforme `impacta_apuracao` e
  `descontar_banco_horas` — é `[V0]` e exige dupla confirmação antes de virar UC com teste.

---

## UC-PAPR-01 · Rejeitar exige motivo registrado · `must`

- **Persona:** gestor decidindo o atestado da equipe. Rejeição sem justificativa é passivo trabalhista —
  em reclamatória, "por que negou?" é a primeira pergunta.
- **Aceite:** Dado uma intercorrência pendente · Quando tento rejeitá-la **sem informar motivo** · Então
  a rejeição é **recusada** (erro de validação) e a intercorrência **continua pendente**.
- **Teste:** `Modules/Ponto/Tests/Feature/JornadaWorkflowContratoTest.php` — `UC-PAPR-01`.
- **Contrato:** `CU-PONTO-06` (SDD §6.2) · US-PONTO-003 (aceitação: *"`solicitante_id`, `aprovador_id`,
  `aprovado_em`, `motivo_rejeicao`"*) · `AprovacaoController@rejeitar`
  (`'motivo' => 'required|string|max:500'`).
- **Regressão que defende:** tornar o motivo opcional "pra agilizar" apaga a trilha exatamente no caso em
  que ela é necessária. A validação é a única coisa que hoje garante o registro.
- **Status: 🧪 sem veredito.**

---

## UC-PAPR-02 · Aprovação em lote não decide fora do meu empregador · `must` `[T0]`

- **Persona:** plataforma multi-tenant. O lote recebe uma **lista de ids** vinda do cliente — é o vetor
  mais fácil de forjar de todo o módulo.
- **Aceite:** Dado que envio para aprovação em lote uma lista contendo o id de uma intercorrência de
  **outro** business · Quando o lote é processado · Então essa intercorrência **permanece intacta** (não
  aprovada, sem aprovador registrado).
- **Teste:** `JornadaWorkflowContratoTest.php` — `UC-PAPR-02`.
- **Contrato:** `CU-PONTO-07` (SDD §6.5) · US-PONTO-007 ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** medido no fonte — `AprovacaoController@{aprovar,rejeitar}` usam
  `Intercorrencia::findOrFail($id)` **sem** `where('business_id')`. Funciona **hoje** porque a entity tem
  `HasBusinessScope`, mas é **defesa única**: o dia em que o trait sair (refactor, model novo, cópia do
  padrão), os 3 handlers passam a decidir intercorrência alheia — e nada avisa. Este UC é o alarme
  (SDD §9 D-5).
- **Nota de teste:** biz=1 vs business fictício — **nunca biz=4** ([ADR 0101]).
- **Status: 🧪 sem veredito.**

---

## UC-PAPR-03 · A fila abre no que está pendente · `should`

- **Persona:** gestor que abre a tela para trabalhar, não para navegar. A fila é uma caixa de entrada:
  o default tem que ser "o que falta decidir".
- **Aceite:** Dado que abro `/ponto/aprovacoes` sem escolher filtro · Então a fila vem filtrada pelas
  intercorrências **pendentes**, e o painel informa **quantas** existem em cada estado do ciclo.
- **Teste:** `JornadaWorkflowContratoTest.php` — `UC-PAPR-03`.
- **Contrato:** `CU-PONTO-06` · `AprovacaoController@index` (default `ESTADO_PENDENTE`) ·
  US-PONTO-003 (6 estados canon) · charter §Mission.
- **Regressão que defende:** trocar o default para "todas" enterra o pendente no meio do histórico —
  a fila deixa de ser fila. E perder os contadores por estado tira a única visão de backlog do gestor.
- **Status: 🧪 sem veredito.**

---

## UC-PAPR-04 · Urgente sobe na fila · `should`

- **Persona:** gestor com 40 itens pendentes. Um atestado urgente precisa aparecer antes do pedido de
  folga de mês que vem — senão a priorização vira sorte.
- **Aceite:** Dado intercorrências pendentes com prioridades diferentes · Quando abro a fila · Então as
  **urgentes vêm antes** das normais, e dentro de cada grupo as mais recentes primeiro.
- **Teste:** `JornadaWorkflowContratoTest.php` — `UC-PAPR-04`.
- **Contrato:** `CU-PONTO-06` · SDD §5.3 F5 (`orderByRaw("FIELD(prioridade,'URGENTE','NORMAL')")` +
  `orderByDesc('created_at')`).
- **Regressão que defende:** a ordenação por prioridade é feita com expressão SQL específica de MySQL.
  Qualquer refactor de portabilidade (ou troca por `orderBy('prioridade')`, que ordenaria **alfabeticamente**
  — `NORMAL` antes de `URGENTE`) inverte a fila silenciosamente.
- **Status: 🧪 sem veredito.**

---

## UC-PAPR-05 · Aprovação em lote confirma no diálogo do DS antes de enviar · `must`

- **Persona:** gestor de RH limpando a fila de pendentes. Aprovar em lote decide várias jornadas de
  uma vez; a pergunta precisa dizer quantas, e o envio não pode sair duas vezes.
- **Aceite:** Dadas duas intercorrências pendentes selecionadas · Quando clico em "Aprovar
  selecionadas" · Então abre o diálogo do DS com a contagem ("2 intercorrências selecionadas") e o
  botão **"Aprovar 2"**, e nada foi enviado ainda. Quando confirmo · Então sai **um**
  `POST /ponto/aprovacoes/lote` com exatamente os ids selecionados, e enquanto a resposta não chega o
  botão fica desabilitado ("Aprovando…") e o diálogo segue aberto. Quando cancelo · Então nada é
  enviado. Em nenhum momento o `confirm` nativo é usado.
- **Teste:** [`tests/js/ponto-aprovacoes-lote-dialogo.test.tsx`](../../../../../tests/js/ponto-aprovacoes-lote-dialogo.test.tsx) — `UC-PAPR-05`.
- **Contrato:** `CU-PONTO-07` (aprovação em lote) + a
  [ata 2026-09-14](../../../../../prototipo-ui/cowork/Wagner/cowork-inbox/ponto/playbook/ATA-DECISOES-2026-09-14.md)
  (R3: resposta técnica é "faça" — o diálogo do DS no lugar do nativo, como já era no aprovar
  individual desta tela).
- **Regressão que defende:** com o `confirm` original de volta, os 4 casos reprovam. O isolamento do
  lote no servidor segue sendo o `UC-PAPR-02`. Rejeição em lote **não** entra aqui: é decisão
  pendente do [W], fora da ata.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-PAPR-06 · Fila do REP-P mostra só marcação do celular fora da área, do meu empregador · `must` `[T0]`

- **Persona:** gestor de RH revisando o que o geofence sinalizou. ([W] 2026-09-29: *"seção nova em Aprovações"*.)
- **Aceite:** Dado geofence configurado e marcações REP-P de hoje — uma fora da área e uma dentro, no
  meu empregador, e uma fora da área no empregador 99 · Quando abro Aprovações · Então a seção
  "Marcações mobile a validar" traz **só** a minha fora da área, como `PENDENTE`.
- **Teste:** `Modules/Ponto/Tests/Feature/RepPFilaGestorContratoTest.php` — `UC-PAPR-06`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

## UC-PAPR-07 · Validar registra na trilha e não toca a marcação · `must`

- **Aceite:** Quando valido · Então há registro `ponto.repp`/`validada` na trilha com o id da marcação e
  o meu empregador, a linha de `ponto_marcacoes` é idêntica à de antes, e ela passa a `VALIDADA` na fila.
- **Teste:** `RepPFilaGestorContratoTest` — `UC-PAPR-07`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

## UC-PAPR-08 · Recusar grava anulação nova; a original fica, e não se decide duas vezes · `must`

- **Aceite:** Quando recuso · Então nasce marcação `ORIGEM_ANULACAO` apontando a original (D3), a original
  segue idêntica, e ela aparece `RECUSADA`. Quando tento validar ou recusar de novo · Então 422 e nada é gravado.
- **Teste:** `RepPFilaGestorContratoTest` — `UC-PAPR-08`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

## UC-PAPR-09 · Decidir (recusar, validar, aprovar, rejeitar, lote) exige `ponto.aprovacoes.manage` · `must`

- **Contrato:** [W] 2026-09-29 — *"recusar exige ponto.aprovacoes.manage"* (recusar grava anulação, ato com efeito jurídico).
  Ampliado por [W] em 2026-12-22 (auditoria do Ponto, lote 1.1): *"Sim, exigir"* — toda decisão da tela exige a permissão.
  Até essa data o aceite dizia "validar segue funcionando" sem a permissão; fica registrado como o fato de 2026-09-29.
- **Aceite:** Dado gestor só com `ponto.access` · Quando abro Aprovações · Então `pode_recusar_mobile` é falso
  (a tela não mostra Recusar), `POST …/recusar` → **403** sem anulação gravada, e `POST …/validar` → **403** com a
  marcação ainda pendente. Aprovar, rejeitar e aprovar em lote também → **403**. Controle: com a permissão, validar passa.
- **Teste:** `RepPFilaGestorContratoTest` — `UC-PAPR-09` (recusar e validar) · `PermissoesRotasContratoTest` (as 4 decisões).
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

## UC-PAPR-10 · Rejeitar recusa motivo curto e intercorrência que não está pendente · `must`

- **Contrato:** `CU-PONTO-06` + auditoria do Ponto 2026-12-22 (lote 1.3). O front já exigia 5 caracteres
  no motivo (`Index.tsx`), mas o servidor aceitava qualquer texto e rejeitava intercorrência em qualquer estado.
- **Aceite:** Dado uma intercorrência pendente · Quando rejeito com motivo de menos de 5 caracteres · Então
  o servidor recusa e o estado fica pendente. Dado uma intercorrência já aprovada · Quando rejeito · Então
  **422**, e ela segue aprovada. Controle: pendente com motivo válido vira rejeitada.
- **Teste:** `JornadaWorkflowContratoTest` — `UC-PAPR-10`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — erro de carga da fila com "Tentar de novo". Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.
