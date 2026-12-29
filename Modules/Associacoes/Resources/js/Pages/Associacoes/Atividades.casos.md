---
id: modules-associacoes-pages-associacoes-atividades-casos
casos: Associações · Atividades · /associacoes/atividades
irmaos: Atividades.charter.md (lei) · Atividades.tsx (tela)
tecnica: Caso de uso = narrativa de quem registra as atividades + critério de aceite verificável (Dado/Quando/Então)
por_que: atividade sem lista não entra na prestação de contas; atividade de outra empresa ou projeto alheio no relatório é vazamento e erro de prestação.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o trio nasce com a US-ASSOC-035. O veredito entra quando a lane MySQL rodar AssociacoesAtividadesContratoTest."
related_us: [US-ASSOC-035, US-ASSOC-011, US-ASSOC-012]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-ASSOCA-10; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Associações · Atividades (`/associacoes/atividades`)

> **Âncora:** US-ASSOC-035 (SPEC) e canvas AssocAtividades / AssocRelatorioAtividades. ADR 0470 D0 (cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCA-00 | a lista do ano abre sem id, com resumo, sem-lista e por projeto | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-01 | registrar grava na associação da empresa; tipo fora da lista e associadas > presentes são recusados | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-02 | lista de presença vira documento `lista_presenca`; trocar tira a anterior | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-03 | relatório do ano em PDF A4; guardar vira `relatorio_anual` em Documentos | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-04 | a 99 não vê, não edita nem anexa na atividade da 98 `[T0]` | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-05 | projeto ligado só da Captação da mesma empresa `[T0]` | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-06 | gravar exige `associacoes.editar` | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-07 | nada de saúde nem nome de associada nas props | must | `AssociacoesAtividadesContratoTest` |
| UC-ASSOCA-08 | presença pelo celular: só o número muda, sem nome `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-ASSOCA-09 | relatório do mês sem digitação; presença ligada à meta do plano de trabalho | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-ASSOCA-11 | presença que não gravou avisa | must | `tests/js/associacoes-falhas-visiveis.test.tsx` |

---

## UC-ASSOCA-00 · Ver as atividades do ano · `must`
- **Aceite:** Dado atividades da associação em dois anos · Quando abre `/associacoes/atividades?ano=AAAA` · Então vê só as do ano, com o resumo (atividades, participações, sem lista) e o agrupamento por projeto, sem escolher associação.
- **Status: 🧪**

## UC-ASSOCA-01 · Registrar a atividade · `must`
- **Aceite:** Dado a diretoria com `associacoes.editar` · Quando registra data, nome, tipo e presentes · Então a atividade nasce na associação da empresa da sessão, mesmo que o pedido traga outro `business_id`; tipo fora da lista ou associadas presentes acima do total → 422.
- **Status: 🧪**

## UC-ASSOCA-02 · Anexar a lista de presença · `must`
- **Aceite:** Dado uma atividade sem lista · Quando anexa o PDF assinado · Então ele vira documento `lista_presenca` da associação e a atividade aponta para ele; anexar de novo tira a anterior dos documentos com motivo (documento não se apaga).
- **Status: 🧪**

## UC-ASSOCA-03 · Relatório de atividades em PDF · `must`
- **Aceite:** Dado atividades no ano · Quando pede o relatório · Então recebe PDF A4 (`application/pdf`); ao guardar, ele vira documento `relatorio_anual` "Relatório de atividades AAAA", e guardar de novo tira o anterior do mesmo ano.
- **Status: 🧪**

## UC-ASSOCA-04 · Isolamento entre empresas `[T0]` · `must`
- **Aceite:** Dado uma atividade da 98 · Quando a 99 tenta editar ou anexar · Então 404, nada muda; a lista da 99 não mostra a da 98.
- **Status: 🧪**

## UC-ASSOCA-05 · Projeto só da mesma empresa `[T0]` · `must`
- **Aceite:** Dado um projeto da Captação da 99 · Quando a 98 tenta ligar a atividade a ele · Então 422 e a atividade não grava.
- **Status: 🧪**

## UC-ASSOCA-06 · Permissão de edição · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Então vê a lista, mas registrar, editar, anexar e guardar o relatório respondem 403.
- **Status: 🧪**

## UC-ASSOCA-07 · Sem dado de saúde · `must`
- **Aceite:** Dado a lista do ano · Então nenhuma atividade traz CID, laudo ou nome de associada: presença é número.
- **Status: 🧪**

## UC-ASSOCA-08 · Presença pelo celular, só como número `[T0]` · `must`
- **Aceite:** Dado um encontro da associação · Quando a pessoa da associação toca "+" ou "−" na linha da atividade, pelo celular · Então o número de presentes da atividade sobe ou desce um, sem nome de ninguém; nunca fica abaixo de zero nem abaixo das associadas presentes já informadas. Sem `associacoes.editar` → 403; atividade de outra empresa → 404 e nada muda.
- **US:** US-ASSOC-012.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCA-08`.
- **Status: 🧪**

## UC-ASSOCA-09 · Relatório do mês sem digitação, ligado à meta · `must`
- **Aceite:** Dado as atividades do mês, cada uma podendo apontar o projeto da Captação e o item do plano de trabalho (a meta) · Quando a associação abre "Relatório do mês" · Então recebe o PDF A4 montado só do que foi lançado, com as presenças agrupadas por projeto e item do plano; item do plano sem projeto é recusado com recado; mês inválido → 422. O plano é da Captação: aqui fica só o número do item, e o projeto é lido pelo contrato (ADR 0485 D5).
- **US:** US-ASSOC-011 · US-ASSOC-012.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCA-09`.
- **Status: 🧪**

## UC-ASSOCA-10 · Depois das 21h, a atividade e o relatório do mês usam o dia de hoje `[must]`
- **Persona:** quem registra a atividade à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando registro a atividade · Então ela é enviada com 20/12 · Dado o último dia do mês às 22h · Então o "Relatório do mês" ainda abre o mês corrente.
- **Teste:** `tests/js/associacoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-ASSOCA-10` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-ASSOCA-11 · presença que não gravou avisa · `must`
- **Aceite:** Dado um encontro com 7 presenças · Quando o "+" falha (sem rede ou recusa) · Então a linha diz "Não gravou. Toque de novo." e o número continua 7.
- **Prioridade:** must · **US:** US-ASSOC-012
- **Teste:** `tests/js/associacoes-falhas-visiveis.test.tsx` — `UC-ASSOCA-11`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(presença pelo celular e relatório do mês saíram do backlog em 2026-12-04: UC-ASSOCA-08 e UC-ASSOCA-09.)_

## Histórico

- 2026-12-25 · Só textos: a tela diz "associado" em toda parte, como o menu, e "1 realizada" no singular. Testes PHP do módulo e de tela (vitest) rodados neste dia; os de navegador não foram rodados. Nenhum UC muda.
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": UC-ASSOCA-11 novo; bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-04 · [CC] onda D: presença pelo celular (UC-ASSOCA-08) e relatório do mês com a meta do plano de trabalho (UC-ASSOCA-09).
