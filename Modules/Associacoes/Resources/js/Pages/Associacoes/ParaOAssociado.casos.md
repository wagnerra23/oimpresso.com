---
id: modules-associacoes-pages-associacoes-paraoassociado-casos
casos: Associações · Para o associado · /associacoes/para-o-associado
irmaos: ParaOAssociado.charter.md (lei) · ParaOAssociado.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o que a associação cadastra aqui aparece no celular de pessoas com fibromialgia; parceiro de outra empresa ou nome de quem se inscreveu numa aula é vazamento.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — o trio nasce com a onda D. O veredito entra quando a lane verticais-pest rodar AssociacoesGestaoParceriasExtrasContratoTest."
related_us: [US-ASSOC-044, US-ASSOC-046, US-ASSOC-048]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-PARAAS-12; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Associações · Para o associado (`/associacoes/para-o-associado`)

> **Âncora:** US-ASSOC-044 e US-ASSOC-046 (SPEC), ADR 0483 e ADR 0486. Os UCs não derivam do `.tsx`. O lado do associado está em `Public/Membro.casos.md` (UC-AMB-60..64).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PARAAS-01 | parceiro nasce na associação da sessão; a 99 não vê nem edita `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-PARAAS-02 | aulas só no Premium, até 6, só em número; avaliação guarda só a data | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-PARAAS-03 | gravar exige `associacoes.editar` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |

---

## UC-PARAAS-01 · Cadastrar o parceiro de exame com desconto `[T0]` · `must`
- **Aceite:** Dado quem edita · Quando cadastra parceiro, exame e preço com desconto · Então o parceiro nasce na associação da empresa da sessão, mesmo que o pedido traga outro `business_id`; sem exame → 422. A 99 não vê o parceiro da 98 e editar responde 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAAS-01`.
- **Status: 🧪**

## UC-PARAAS-02 · Aulas em grupo e a avaliação · `must`
- **Aceite:** Dado a associação sem Premium · Quando marca uma aula · Então é recusado com recado. Com Premium · Então a aula nasce com até 6 vagas (7 → 422) e a lista mostra só inscritos por número. Registrar a avaliação de um associado grava só a data e quem registrou; associado de outra empresa → 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAAS-02`.
- **Status: 🧪**

## UC-PARAAS-03 · Permissão de edição · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Então abre a tela, mas cadastrar parceiro, marcar aula e registrar avaliação respondem 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAAS-03`.
- **Status: 🧪**

## UC-PARAAS-04 · Pedidos de voucher para aprovar `[T0]` · `must`
- **Aceite:** Dado um pedido de voucher pendente da 98 · Quando a 99 tenta aprovar · Então 404 e a lista de pendentes da 99 vem vazia. Quando a 98 aprova · Então o voucher fica liberado por 30 dias, com quem decidiu, e conta em "vouchers liberados" do parceiro.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-PARAAS-04`.
- **Status: 🧪**

## UC-PARAAS-05 · Consulta, preço particular e permissão para decidir · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Então aprovar e recusar respondem 403 e o pedido segue pendente. Quem edita cadastra parceiro de consulta com especialidade, preço particular e preço com desconto; tipo fora de exame/consulta → 422.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-PARAAS-05`.
- **Status: 🧪**

## UC-PARAAS-06 · Usados por parceiro `[T0]` · `must`
- **Aceite:** Dado um voucher liberado da 98 · Quando o parceiro marca o uso · Então a lista de parceiros mostra 1 usado e segue mostrando 1 liberado (o usado também foi liberado). A contagem da 99 não inclui os da 98.
- **US:** US-ASSOC-049.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherUsoContratoTest.php` — `UC-PARAAS-06`.
- **Status: 🧪**

## UC-PARAAS-07 · Colar a tabela do parceiro: a prévia · `must`
- **Aceite:** Dado quem edita · Quando cola a tabela do parceiro (procedimento, preço da associação e, opcional, preço particular; tab, ponto e vírgula ou barra) e pede "Ver o que muda" · Então vê cada linha com o preço lido em pt-BR ("1.234,56" = mil duzentos e trinta e quatro e cinquenta e seis; "1.200" = mil e duzentos; "1,234.56" é erro), o que é novo e o que atualiza com o preço de antes → o de depois. Nada é gravado na prévia; cabeçalho na 1ª linha é ignorado.
- **US:** US-ASSOC-050.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacaoTabelaDoParceiroContratoTest.php` — `UC-PARAAS-07`.
- **Status: 🧪**

## UC-PARAAS-08 · Colar a tabela do parceiro: gravar · `must`
- **Aceite:** Dado a prévia sem erro · Quando grava · Então cria os procedimentos novos e atualiza só o preço (e o tipo e a aprovação) dos que já existem no mesmo parceiro, sem duplicar (maiúsculas não importam). Com qualquer linha errada, nada é gravado e a tela mostra a linha.
- **US:** US-ASSOC-050.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacaoTabelaDoParceiroContratoTest.php` — `UC-PARAAS-08`.
- **Status: 🧪**

## UC-PARAAS-09 · Tabela sem atravessar empresa `[T0]` · `must`
- **Aceite:** Dado um parceiro da 98 e outro de mesmo nome colado pela 99 · Então a 99 cria o dela e nunca altera o preço da 98, mesmo mandando a associação da 98 no pedido. Quem só tem `associacoes.access` recebe 403 na prévia e no gravar.
- **US:** US-ASSOC-050.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacaoTabelaDoParceiroContratoTest.php` — `UC-PARAAS-09`.
- **Status: 🧪**

## UC-PARAAS-10 · Lista de parceiros agrupada `[T0]` · `must`
- **Aceite:** Dado vários parceiros da 98 · Quando a associação abre "Descontos com parceiros" · Então vê um bloco por parceiro, com o nome, quantos serviços tem e os serviços dele (os ativos antes, os fora do app no fim do bloco). Parceiro da 99 não aparece.
- **US:** US-ASSOC-051.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoDescontosPorParceiroContratoTest.php` — `UC-PARAAS-10`.
- **Status: 🧪**

## UC-PARAAS-11 · Procurar na lista de parceiros · `must`
- **Aceite:** Dado a lista de descontos com parceiros · Quando a associação digita em "Procurar serviço ou parceiro" · Então vê só os serviços que batem pelo nome, pelo parceiro ou pelo tipo (consulta/exame), com a contagem "N de M serviços". Mesma regra de acento, começo de palavra e siglas do UC-AMB-78.
- **US:** US-ASSOC-051.
- **Teste:** `tests/js/associacoes-busca-descontos.test.ts` — `UC-PARAAS-11`.
- **Status: 🧪**

## UC-PARAAS-12 · Depois das 21h, a avaliação sugere a data de hoje `[must]`
- **Persona:** quem registra a avaliação à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro a avaliação do associado · Então a data sugerida é 20/12.
- **Teste:** `tests/js/associacoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-PARAAS-12` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Coleta em grupo com confirmação de presença pelo associado e lista para o laboratório (UC-AADES-03 do CASOS-APP-ASSOCIADO).
- **[BACKLOG]** Lista de espera da aula cheia (canvas AssocPlano, "Agenda das aulas e dos grupos").

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": prévia da tabela do parceiro avisa quando está sem rede; bloco que não carrega mostra aviso com "Tentar de novo". Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] trio nasce com a onda D (US-ASSOC-044 e US-ASSOC-046).
- 2026-12-08 · [CC] voucher dos parceiros (US-ASSOC-048): UC-PARAAS-04/05.
- 2026-12-08 · [CC] uso do voucher (US-ASSOC-049): UC-PARAAS-06.
- 2026-12-08 · [CC] tabela do parceiro colada (US-ASSOC-050): UC-PARAAS-07..09.
- 2026-12-08 · [CC] descontos agrupados por parceiro (US-ASSOC-051): UC-PARAAS-10.
- 2026-12-10 · [CC] busca na lista de parceiros (US-ASSOC-051): UC-PARAAS-11.
