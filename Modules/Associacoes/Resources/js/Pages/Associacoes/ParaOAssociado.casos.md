---
id: modules-associacoes-pages-associacoes-paraoassociado-casos
casos: Associações · Para o associado · /associacoes/para-o-associado
irmaos: ParaOAssociado.charter.md (lei) · ParaOAssociado.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o que a associação cadastra aqui aparece no celular de pessoas com fibromialgia; parceiro de outra empresa ou nome de quem se inscreveu numa aula é vazamento.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "_pendente_ — o trio nasce com a onda D. O veredito entra quando a lane verticais-pest rodar AssociacoesGestaoParceriasExtrasContratoTest."
related_us: [US-ASSOC-044, US-ASSOC-046, US-ASSOC-048]
---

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

## UC-PARAAS-10 · Lista de parceiros agrupada `[T0]` · `must`
- **Aceite:** Dado vários parceiros da 98 · Quando a associação abre "Descontos com parceiros" · Então vê um bloco por parceiro, com o nome, quantos serviços tem e os serviços dele (os ativos antes, os fora do app no fim do bloco). Parceiro da 99 não aparece.
- **US:** US-ASSOC-051.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoDescontosPorParceiroContratoTest.php` — `UC-PARAAS-10`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Coleta em grupo com confirmação de presença pelo associado e lista para o laboratório (UC-AADES-03 do CASOS-APP-ASSOCIADO).
- **[BACKLOG]** Lista de espera da aula cheia (canvas AssocPlano, "Agenda das aulas e dos grupos").

## Histórico

- 2026-12-04 · [CC] trio nasce com a onda D (US-ASSOC-044 e US-ASSOC-046).
- 2026-12-08 · [CC] voucher dos parceiros (US-ASSOC-048): UC-PARAAS-04/05.
- 2026-12-08 · [CC] descontos agrupados por parceiro (US-ASSOC-051): UC-PARAAS-10.
