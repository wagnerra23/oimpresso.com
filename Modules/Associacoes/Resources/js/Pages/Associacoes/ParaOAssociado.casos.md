---
id: modules-associacoes-pages-associacoes-paraoassociado-casos
casos: Associações · Para o associado · /associacoes/para-o-associado
irmaos: ParaOAssociado.charter.md (lei) · ParaOAssociado.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o que a associação cadastra aqui aparece no celular de pessoas com fibromialgia; parceiro de outra empresa ou nome de quem se inscreveu numa aula é vazamento.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — o trio nasce com a onda D. O veredito entra quando a lane verticais-pest rodar AssociacoesGestaoParceriasExtrasContratoTest."
related_us: [US-ASSOC-044, US-ASSOC-046]
---

# Casos de Uso & Aceite — Associações · Para o associado (`/associacoes/para-o-associado`)

> **Âncora:** US-ASSOC-044 e US-ASSOC-046 (SPEC), ADR 0483 e ADR 0486. Os UCs não derivam do `.tsx`. O lado do associado está em `Public/Membro.casos.md` (UC-AMB-60..64).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PARAASSOC-01 | parceiro nasce na associação da sessão; a 99 não vê nem edita `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-PARAASSOC-02 | aulas só no Premium, até 6, só em número; avaliação guarda só a data | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-PARAASSOC-03 | gravar exige `associacoes.editar` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |

---

## UC-PARAASSOC-01 · Cadastrar o parceiro de exame com desconto `[T0]` · `must`
- **Aceite:** Dado quem edita · Quando cadastra parceiro, exame e preço com desconto · Então o parceiro nasce na associação da empresa da sessão, mesmo que o pedido traga outro `business_id`; sem exame → 422. A 99 não vê o parceiro da 98 e editar responde 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAASSOC-01`.
- **Status: 🧪**

## UC-PARAASSOC-02 · Aulas em grupo e a avaliação · `must`
- **Aceite:** Dado a associação sem Premium · Quando marca uma aula · Então é recusado com recado. Com Premium · Então a aula nasce com até 6 vagas (7 → 422) e a lista mostra só inscritos por número. Registrar a avaliação de um associado grava só a data e quem registrou; associado de outra empresa → 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAASSOC-02`.
- **Status: 🧪**

## UC-PARAASSOC-03 · Permissão de edição · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Então abre a tela, mas cadastrar parceiro, marcar aula e registrar avaliação respondem 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-PARAASSOC-03`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Coleta em grupo com confirmação de presença pelo associado e lista para o laboratório (UC-AADES-03 do CASOS-APP-ASSOCIADO).
- **[BACKLOG]** Lista de espera da aula cheia (canvas AssocPlano, "Agenda das aulas e dos grupos").

## Histórico

- 2026-12-04 · [CC] trio nasce com a onda D (US-ASSOC-044 e US-ASSOC-046).
