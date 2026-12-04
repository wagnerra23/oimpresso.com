---
id: modules-associacoes-pages-associacoes-atividades-casos
casos: Associações · Atividades · /associacoes/atividades
irmaos: Atividades.charter.md (lei) · Atividades.tsx (tela)
tecnica: Caso de uso = narrativa de quem registra as atividades + critério de aceite verificável (Dado/Quando/Então)
por_que: atividade sem lista não entra na prestação de contas; atividade de outra empresa ou projeto alheio no relatório é vazamento e erro de prestação.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — o trio nasce com a US-ASSOC-035. O veredito entra quando a lane MySQL rodar AssociacoesAtividadesContratoTest."
related_us: [US-ASSOC-035]
---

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

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Dado um encontro da associação · Quando a pessoa da associação marca a presença pelo celular · Então a presença fica ligada à atividade, só como número (US-ASSOC-012).
- **[BACKLOG]** Dado as presenças do mês · Então o relatório do mês sai sem digitação, e a presença fica ligada à meta do plano de trabalho da parceria (US-ASSOC-011, US-ASSOC-012).

## Histórico

- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
