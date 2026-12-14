---
id: resources-js-pages-ponto-intercorrencias-index-casos
casos: Fila de intercorrências · /ponto/intercorrencias
irmaos: Index.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §5.3 F4 + §6.2/§6.5 (contrato)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é onde o RH acompanha o que ainda não foi decidido — e o que ficou pendente vira falta na folha.
owner: wagner
last_run: "2026-12-14"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Fila de intercorrências

> **Âncora:** `CU-PONTO-05` (§6.2) e `CU-PONTO-12` (§6.5) do
> [SDD](../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) + **US-PONTO-003**.
> Fonte 4 (Delphi) **ausente** — SDD §0.1.
>
> 🔗 **Não duplica as telas irmãs.** `Aprovacoes/Index.casos.md` cobre a **decisão** (aprovar,
> rejeitar com motivo, lote sem atravessar tenant) e `Intercorrencias/Show.casos.md` cobre o
> **detalhe**. Aqui só entra o que é da **fila**.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: fica vermelha
> visível, não bloqueia merge (SDD §8.1).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-INTIDX-01 | A fila traz as intercorrências do meu empregador | must | `CU-PONTO-05` + US-PONTO-003 | `IntercorrenciaContratoTest` | ✅ verde na lane |
| UC-INTIDX-02 | Intercorrência de outro empregador não aparece na fila | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `IntercorrenciaContratoTest` | ✅ verde na lane |
| UC-INTIDX-03 | Filtrar por estado devolve só aquele estado | should | `CU-PONTO-05` (estados canon) | `IntercorrenciaContratoTest` | ✅ verde na lane |
| UC-INTIDX-05 | Busca por código, matrícula ou nome e a ordem valem para todas as páginas, sem atravessar empregador | should `[T0]` | charter §Goals + onda F backend + ADR 0093 | `ListasFiltroServidorContratoTest` + `ponto-onda-f-backend.test.tsx` | 🧪 teste cita o UC, sem veredito |
| UC-INTIDX-04 | A linha da fila só oferece "Ver": não submete nem edita | must | `D-INTERC-ACOES` ([W] 2026-09-14) + charter §Non-Goals | `IntercorrenciaContratoTest` | 🧪 teste cita o UC, sem veredito |

**[BACKLOG]:**

- `[BACKLOG]` Ordem por `data` desc + `created_at` desc e paginação 25/pág — contrato de
  apresentação sem âncora em lei nem US; vira UC quando [W] confirmar que a ordem é parte do
  contrato e não escolha de implementação.
- `[BACKLOG]` **A edição de intercorrência ainda é Blade** (SDD §9 **D-4**): a rota
  `GET /ponto/intercorrencias/{id}/edit` renderiza `pontowr2::intercorrencias.edit` e **não existe
  `Intercorrencias/Edit.tsx`**. Quem clica "editar" num rascunho sai do shell React e cai no
  AdminLTE. Não vira UC desta tela — é a única Blade viva do módulo e fechá-la é trabalho de
  migração (Onda 2 do roadmap), não caso de teste de lista.

---

## UC-INTIDX-01 · A fila traz as intercorrências do meu empregador · `must`

- **Persona:** RH no fechamento do mês, conferindo o que ainda não foi decidido. O que ficar
  pendente vira falta na folha — a fila é o instrumento de não deixar passar.
- **Aceite:** Dada uma intercorrência registrada no meu business · Quando abro
  `/ponto/intercorrencias` · Então ela aparece na fila, com estado e identificação do colaborador.
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` — `UC-INTIDX-01`.
- **Contrato:** `CU-PONTO-05` (SDD §6.2) · US-PONTO-003 · F4 (§5.3).
- **Regressão que defende:** a linha é montada por `transform()` com `optional()` encadeado em
  `colaborador.user`. Um eager-load removido não quebra a query — devolve `nome: '—'` e segue
  verde. O UC observa que a linha chega **com identidade**, não só que a rota responde 200.
- **Status: 🧪 sem veredito.**

---

## UC-INTIDX-02 · Intercorrência de outro empregador não aparece na fila · `must` `[T0]`

- **Persona:** plataforma multi-tenant. A justificativa de uma intercorrência é dado sensível —
  atestado médico, motivo de ausência. Vazamento aqui é LGPD, não bug de UI.
- **Aceite:** Dada uma intercorrência de **outro** business · Quando abro
  `/ponto/intercorrencias` do meu · Então ela **não** aparece.
- **Teste:** `IntercorrenciaContratoTest.php` — `UC-INTIDX-02`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) · US-PONTO-007 ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · LGPD Art. 7º II.
- **Regressão que defende:** aqui a defesa é **dupla** — `where('business_id', …)` explícito **e**
  o global scope. Justamente por ser dupla, remover uma não quebra nada visível. O UC fixa o
  **comportamento**, para que a remoção da última defesa apareça. Complementa o
  `UC-PAPR-02` (lote cross-tenant) pelo lado da leitura.
- **Nota `[V0]` de PII:** o teste compara **ids**, nunca o texto da justificativa — a fixture usa
  texto neutro e o assert não imprime conteúdo de intercorrência.
- **Nota de teste:** biz=1 vs stub biz=99 — **nunca biz=4** ([ADR 0101]).
- **Status: 🧪 sem veredito.**

---

## UC-INTIDX-03 · Filtrar por estado devolve só aquele estado · `should`

- **Persona:** o RH que quer ver **só** o que está `PENDENTE` antes de sentar para decidir.
- **Aceite:** Dadas duas intercorrências em estados diferentes · Quando filtro por um estado ·
  Então a fila traz a daquele estado e **não** traz a do outro.
- **Teste:** `IntercorrenciaContratoTest.php` — `UC-INTIDX-03`.
- **Contrato:** `CU-PONTO-05` (ciclo canônico `RASCUNHO → PENDENTE → APROVADA|REJEITADA →
  APLICADA`, com `CANCELADA` como saída) · US-PONTO-003 · `IntercorrenciaController@index`
  (`when($estado, …)`).
- **Regressão que defende:** o filtro é `when($estado, …)` — se a chave do request mudar de nome,
  o `when` recebe `null`, **não filtra nada** e a tela devolve a lista inteira **sem erro**. O
  operador acha que está vendo só os pendentes e decide sobre uma lista errada. Filtro que
  silenciosamente vira no-op é a classe de defeito que só teste pega.
- **Nota de escrita:** o assert verifica os **dois lados** (o do estado pedido está, o do outro
  não). Só o lado positivo passaria com o filtro desligado.
- **Status: 🧪 sem veredito.**

---

## UC-INTIDX-04 · A linha da fila só oferece "Ver": não submete nem edita · `must`

- **Persona:** o RH que varre a fila no fim do mês. Submeter ou editar dali seria decidir sem ver a
  justificativa, o anexo e o histórico que só o detalhe mostra.
- **Aceite:** Dada a fila de intercorrências · Quando olho a ação de uma linha · Então a única ação
  é "Ver", que leva ao detalhe (`/ponto/intercorrencias/{id}`) · E a lista não chama submeter,
  cancelar, editar nem nenhuma escrita.
- **Teste:** `Modules/Ponto/Tests/Feature/IntercorrenciaContratoTest.php` — `UC-INTIDX-04`.
- **Contrato:** `D-INTERC-ACOES` na
  [ata 2026-09-14](../../../../../prototipo-ui/cowork/Wagner/cowork-inbox/ponto/playbook/ATA-DECISOES-2026-09-14.md)
  (bloco 2, Non-Goal ratificado): *"Submeter sem abrir o detalhe é decisão cega, e o Show já existe
  pra isso."* R1 da mesma ata: Non-Goal ratificado vira Pest GUARD. Charter §Non-Goals
  (*"Não aprova/rejeita/submete a partir da lista"* · *"Não edita intercorrência inline"*).
- **Regressão que defende:** o protótipo já teve `Editar` e `Submeter` na linha (coluna Ação de
  170px, retirados em 2026-09-14). Uma sessão que copie a forma antiga do protótipo recoloca os
  botões, e a tela continua abrindo sem erro. O guard lê o fonte da `Index.tsx` porque o
  comportamento é da tela: o payload do `index()` não carrega ação nenhuma, então um teste HTTP
  passaria com os botões de volta.
- **Limite declarado:** é um guard de texto sobre o `.tsx`. Ele pega as formas que a lista usaria
  (rota `/submeter`, `/cancelar`, `/edit`, e `router.post|put|patch|delete`); uma URL montada por
  concatenação escaparia. As rotas de escrita têm as próprias defesas no servidor.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

## Trilha do tempo
- 2026-08-08 · [CC] revalidado (bump `last_run`): migração do primary "Nova" do shim
  DEPRECATED `PontoPrimaryButton` pro canon `<PageHeaderPrimary>` (ADR 0190). O shim emitia
  `.os-btn primary`, cuja única família de regras no CSS servido é escopada `.sells-cowork` →
  nenhuma casava e o botão rendia nu (medido em prod: padding 0, radius 0, texto em 2 linhas).
  Só o chrome do header mudou — `label` e `onClick` idênticos; nenhum UC descreve o botão e
  nenhum `Status:` foi promovido. O bump afirma "trio reconciliado com a tela nesta data",
  não "testes rodados" (rodam no CT 100).

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — cabeçalho fixo e paginação com aria-current. Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.

---

## UC-INTIDX-05 · Busca por código, matrícula ou nome e a ordem valem para todas as páginas, sem atravessar empregador · `should` `[T0]`

- **Aceite:** Dado intercorrências do meu empregador e de outro · Quando busco (`?q=` — código, matrícula ou nome do colaborador) ou escolho a ordem (`?ordem=` data mais recente · data mais antiga · criadas por último) · Então o servidor devolve só as que casam, em todas as páginas, junto com os filtros de estado e tipo (que passam a aceitar só os valores conhecidos); a busca nunca alcança intercorrência de outro empregador, nem pelo nome do colaborador; a busca aplicada vira chip removível. Sem permissão do Ponto, 403.
- **Teste:** [`ListasFiltroServidorContratoTest.php`](../../../../../Modules/Ponto/Tests/Feature/ListasFiltroServidorContratoTest.php) — `UC-INTIDX-05` · [`tests/js/ponto-onda-f-backend.test.tsx`](../../../../../tests/js/ponto-onda-f-backend.test.tsx) — `UC-INTIDX-05`.
- **Âncora:** charter §Goals + pedido da onda F (#12356) + ADR 0093 (grupo próprio no OR, mesma lição do UC-COLIDX-01).
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · onda F backend (PR claude/onda-f-backend-ponto): busca, filtro e ordem passam ao servidor (todas as páginas, whitelist, paginação com os filtros). Só leitura: nenhuma regra de marcação, banco de horas, apuração, HE, tolerância ou fechamento mudou.
