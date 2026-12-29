---
id: resources-js-pages-financeiro-extrato-index-casos
casos: Extrato bancário · /financeiro/extrato/{contaId}
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-29"
---

# Casos de uso — /financeiro/extrato/{contaId}

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Tela `live`, read-only, extrato sincronizado por cron (Inter PJ Open Finance · US-RB-046).

> ⚠️ **Âncora podre:** o charter cita 8 `it()` de `FinanceiroExtratoCharterTest`, arquivo que **não existe** em `Modules/Financeiro/Tests/` (medido 2026-08-17). Provas reais: `ExtratoControllerTest`, `ExtratoNavRedirectTest`, `BackfillExtratoOfxTest`.

## UC-EXT-01 — Ver saldo e lançamentos de uma conta
Status: 🧪 (`ExtratoControllerTest`)
Quando abre `/financeiro/extrato/{id}` · Então vê banco + conta no header, 4 KPIs (saldo atual, crédito e débito do período, contagem) e a lista com data, valor, C/D, descrição e contraparte.

## UC-EXT-02 — Saldo sem sync mostra "—", nunca R$ 0,00
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CasosDeUsoSemProvaContratoTest.php` — o saldo chega vazio · `tests/js/financeiro-casos-de-uso-sem-prova.test.tsx` — "—" com "Sem sync"; zero que veio do banco segue zero)
Dado `saldo_atualizado_em` nulo · Então a tela mostra "—" e o aviso "Sem sync" (nunca zero, que engana).

## UC-EXT-03 — Filtro de período é manual e preserva a posição
Status: 🧪 (`tests/js/financeiro-casos-de-uso-sem-prova.test.tsx` — nenhuma busca ao mudar as datas; uma ao aplicar, com `preserveScroll`/`preserveState`)
Mudar as datas não recarrega nada até o clique em Aplicar.

## UC-EXT-04 — Navegação legada cai no lugar certo
Status: 🧪 (`ExtratoNavRedirectTest`)
Rotas antigas de extrato redirecionam pra a tela canônica sem 404.

## UC-EXT-05 — Backfill de OFX é idempotente
Status: 🧪 (`BackfillExtratoOfxTest`)
Reimportar o mesmo OFX não duplica lançamento (`external_id` único).

## UC-EXT-06 — Tier 0: conta de outro tenant é 404
Status: 🧪 (`ExtratoControllerTest` — valida `business_id` do `contaId`)
`{contaId}` de outro business não vaza dado ([ADR 0093]).

## UC-EXT-07 · OFX de banco sem API entra no extrato da conta com o sinal certo
- **Persona:** financeiro de uma empresa com conta no Bradesco, Caixa, BB, C6 ou Cora (bancos sem integração de extrato; medido em produção em 2026-10-27).
- **Aceite:** Dado o OFX exportado do internet banking (SGML ou XML, vírgula ou ponto decimal) · Quando é importado na conta · Então cada transação vira lançamento do extrato com valor positivo e tipo C/D pelo sinal do `TRNAMT`, e a Conciliação lê o mesmo valor com sinal; reimportar o arquivo não duplica. Dado uma conta do business 99 · Quando o 98 tenta importar nela · Então nada é gravado. Com `FINANCEIRO_EXTRATO_OFX_CONTA` desligada, o comando não grava.
- **Teste:** `Modules/Financeiro/Tests/Feature/ExtratoOfxContaContratoTest.php` — `UC-EXT-07 · OFX entra no extrato da conta com o sinal certo, lido igual pela Conciliação, sem duplicar` · `UC-EXT-07 · Tier 0: conta de outro business não recebe o OFX` · `UC-EXT-07 · comando com a flag desligada não grava; ligada, grava e o --dry só conta`.
- **Regressão que defende:** SPEC US-FIN-084 (sinal do extrato é valor exibido e conciliado — regra mestre de valor) e ADR 0093 (conta de outro business).
- **Status: ⬜** — o teste roda na lane `PHP / Pest (Financeiro · MySQL)`, que ainda não executou neste PR.

## UC-EXT-08 · O sync do Inter grava pelo mesmo caminho do OFX
- **Persona:** financeiro com conta Inter sincronizada pelo cron das 07:00 (US-RB-046).
- **Aceite:** Dado uma linha de extrato vinda da API do banco · Quando é gravada · Então fica com valor positivo e tipo C/D, `business_id` da própria conta, `origem=api` e `external_id=api:<id>` (formato da ADR 0236), e a Conciliação lê o débito como negativo.
- **Teste:** `Modules/Financeiro/Tests/Feature/ExtratoOfxContaContratoTest.php` — `UC-EXT-08 · linha de API grava pelo mesmo caminho: positivo + C/D, business da conta, external_id api:`.
- **Regressão que defende:** SPEC US-FIN-084 (gravação comum a todos os drivers) e ADR 0236 (chave unificada do extrato).
- **Status: ⬜** — o teste roda na lane `PHP / Pest (Financeiro · MySQL)`, que ainda não executou neste PR.

## UC-EXT-09 · Atalhos de período, período inválido e carga sem falso vazio
- **Âncora:** charter §Goals (filtro de período) + gap Speed-to-task do scorecard ("Eliana digita datas manualmente").
- **Aceite:** Dado o extrato de uma conta · Quando clica em Hoje / 7 dias / 30 dias / Este mês / Mês passado · Então o período é montado em data local e aplicado com um clique (a mudança do campo de data segue manual, anti-hook do charter). Com "De" depois de "Até" o Aplicar fica desligado e a tela diz o motivo. Enquanto os lançamentos adiados não chegam, aparece esqueleto — nunca "Nenhum lançamento".
- **Teste:** `tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` (4 casos `UC-EXT-09 · …`, eixo cliente — por isso 🧪).
- **Status: 🧪**

## UC-EXT-10 · Ordenar a lista por Data ou Valor
- **Âncora:** charter §Goals (lista do período) + gap Discoverability do scorecard ("colunas sem ordenação").
- **Aceite:** Dado o extrato carregado · Quando clica no cabeçalho Data ou Valor · Então a lista reordena na hora (padrão = mais recente primeiro, igual ao servidor), o cabeçalho anuncia `aria-sort`, débito ordena como negativo e nenhum número exibido muda.
- **Teste:** `tests/js/financeiro-ux-caixa-extrato-categorias.test.tsx` (2 casos `UC-EXT-10 · …`; mutação que tira o sinal do débito derruba os dois — eixo cliente, por isso 🧪).
- **Status: 🧪**

## Backlog de casos (sem id)
- **[BACKLOG] Nenhum side-effect no render** — não chama gateway, não dispara sync, não muta saldo (cron é o gatilho).
- **[BACKLOG] Guard do defer** — o hotfix #3605 (tela branca por defer sem guard) merece uma prova, não só um smoke.

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork; achada a âncora podre do charter.
- 2026-10-27 · [CC] UC-EXT-07/08 — OFX por conta na tabela canônica e gravação comum a todos os drivers (US-FIN-084).
- 2026-12-06 · [CC] UC-EXT-09 — atalhos de período, aviso de período invertido, esqueleto durante a carga adiada, busca na lista, legenda e rótulos ligados aos campos. UC-EXT-10 — ordenação por Data/Valor no cabeçalho.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.
- 2026-12-29 · [L+C] revalidado (bump `last_run`): a mudança de 2026-12-28 na tela é só o nome do banco no subtítulo, com o menu por ramo. UC-EXT-02 e UC-EXT-03 saem do backlog com teste.

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
