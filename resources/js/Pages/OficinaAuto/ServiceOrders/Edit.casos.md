---
id: resources-js-pages-oficina-auto-service-orders-edit-casos
casos: Editar OS · /oficina-auto/ordens-servico/{id}/edit
irmaos: Edit.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "0 UC executado — UC-OED-06/07/08 nascem neste PR; veredito pendente da lane PHP / Pest (OficinaAuto · MySQL)"
related_us: [US-OFICINA-001]
related_cu: [CU-OFI-05, CU-OFI-06, CU-OFI-15]
---

# Casos de Uso & Aceite — Editar OS (Edit)

> **Contrato 🧪 (régua por tela · Onda 0b/ADR 0320).** Cada UC cita um teste que já existe (G-2).
> **Status 🧪** (em prova) porque o teste é Pest e ainda não está no manifesto de vereditos — subir
> pra ✅ exige um run coletado no CT100. Mesmo estado do golden `Sells/Create`.
>
> **Status:** ✅ passa (manifesto) · 🧪 em prova (teste cita o UC, sem veredito) · ⬜ não verificado · ❌ quebrou.

---

## UC-OED-01 · Editar e salvar retorna pro Show
- **Persona:** atendente.
- **Aceite:** Dado uma OS existente · Quando edita campos básicos (veículo, datas, notes) e salva · Então persiste e volta pro Show.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderCrudTest.php`
- **Status: 🧪**

## UC-OED-02 · Adicionar/editar item recalcula o Total OS
- **Persona:** atendente — **Tier-0 valor**.
- **Aceite:** Dado a section inline "Itens da OS" · Quando adiciona/edita um item · Então o Total OS é recalculado server-side (Observer, ADR 0192), não no client.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemTest.php`
- **Status: 🧪**

## UC-OED-03 · Adicionar peça baixa estoque
- **Persona:** atendente — **Tier-0 estoque**.
- **Aceite (corrigido 2026-07-27):** Dado um item do tipo peça com `product_id` de produto com controle de estoque · **Quando a OS é CONCLUÍDA** · Então o estoque é baixado (peça×qty) pelo caminho auditável do núcleo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemStockBaixaTest.php`
- **Status: 🧪**

> ⚠️ **Correção factual (2026-07-27 · chip SDD).** Este UC dizia *"Quando é **adicionado** · Então o
> estoque é baixado"*. **O código nunca fez isso** — `ServiceOrderItemService::baixarEstoqueConclusao`
> roda **na conclusão** da OS, e o teste aqui citado prova exatamente a versão corrigida
> (*"…baixa estoque pela quantidade **ao concluir OS**"*). Corrigido o **artefato**, não o código
> (precedência: teste verde > casos · [proibicoes](../../../../memory/proibicoes.md) §Precedência).
> Nenhuma mudança de comportamento — piloto LIVE.

## UC-OED-05 · vehicle_id de outro business rejeitado (Tier 0)
- **Persona:** invariante de segurança.
- **Aceite:** Dado um vehicle do business B · Quando um usuário do business A tenta vincular na edição · Então rejeitado server-side (ADR 0093).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderVehicleTenantContratoTest.php`
- **Status: 🧪**

## UC-OED-06 · Concluir a mesma OS duas vezes não baixa estoque em dobro `[V0]`
- **Persona:** invariante de estoque (REGRA MESTRE valor/estoque).
- **Aceite:** Dado uma OS já concluída cujas peças já baixaram · Quando a conclusão é reprocessada · Então o saldo **não** é decrementado de novo (idempotência).
- **Regressão que defende:** estoque negativo por reprocessamento — dano direto em dado de produção do piloto.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemStockBaixaTest.php`
- **Status: 🧪**

## UC-OED-07 · Mão-de-obra não mexe em estoque `[V0]`
- **Persona:** invariante de estoque.
- **Aceite:** Dado um item sem produto de catálogo (mão-de-obra ou serviço de terceiro) · Quando a OS é concluída · Então **nenhum** saldo de estoque é alterado por ele.
- **Regressão que defende:** hora trabalhada virar baixa de peça e furar o inventário.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemStockBaixaTest.php`
- **Status: 🧪**

## UC-OED-08 · Peça de catálogo de outro negócio é recusada no item `[T0]`
- **Persona:** invariante multi-tenant ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Aceite:** Dado um produto do negócio B · Quando é lançado como peça numa OS do negócio A · Então o item **não é persistido**.
- **Regressão que defende:** baixar estoque do catálogo de outro cliente do ERP — vazamento com consequência financeira.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemStockBaixaTest.php`
- **Status: 🧪**

## UC-OED-09 · Editar o item não troca a peça por produto de outro negócio `[T0]`
- **Persona:** invariante multi-tenant ([ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Aceite:** Dado um item de peça numa OS do negócio A · Quando a edição troca o produto por um do negócio B · Então a edição é recusada no campo do produto e o item continua com o produto original.
- **Regressão que defende:** o item da OS passar a apontar pro catálogo de outro cliente do ERP pela edição (o lançamento já era barrado no UC-OED-08).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemProductTenantContratoTest.php`
- **Status: 🧪**

## UC-OED-10 · O vínculo com a venda não muda pela edição `[T0]`
- **Persona:** invariante de integridade da venda derivada ([ADR 0192](../../../../memory/decisions/0192-auto-faturar-os-venda-jobsheet-observer.md)).
- **Aceite:** Dado uma OS com ou sem venda vinculada · Quando a edição envia `transaction_id` de outra empresa, ou vazio · Então o resto do formulário é gravado e o vínculo fica como estava.
- **Regressão que defende:** a OS apontar pra venda de outra empresa (a coluna não tem FK), o faturamento automático da conclusão ser pulado, ou um formulário aberto antes da conclusão apagar o vínculo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderTransactionIdFormContratoTest.php`
- **Status: 🧪**

## UC-OED-11 · Excluir item pede confirmação no diálogo do DS
- **Persona:** atendente/mecânico corrigindo o orçamento.
- **Aceite:** Dado um item na OS · Quando clica em excluir · Então abre o diálogo "Excluir item da OS?" com o nome do item, e nada é apagado até "Excluir item"; "Voltar" desiste sem chamada ao servidor.
- **Regressão que defende:** o `window.confirm()` nativo (fora do tema, sem dizer o que some) ou um clique só apagar o item.
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OED-12 · Sair com alteração não salva pede confirmação
- **Persona:** atendente que fecha o drawer no meio da edição.
- **Aceite:** Dado o formulário alterado e não salvo · Quando fecha o drawer ou clica Cancelar · Então aparece "Sair sem salvar?" e nada navega até confirmar.
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OED-13 · Valor e quantidade do item em pt-BR chegam ao servidor idênticos `[V0]`
- **Persona:** atendente lançando ou corrigindo peça/mão de obra.
- **Aceite:** Dado o drawer de item · Quando digita "850,00", "1.234,56" ou "0,1" no valor e "1,5" na quantidade · Então o servidor recebe 850, 1234.56, 0.1 e 1.5 (valor arredondado a 2 casas, quantidade a 3). Dado um item vindo do servidor com `valor_unitario` "850.50" e `quantidade` "1.000" · Quando salva sem mexer · Então volta 850.5 e 1 — não 85050 e 1000.
- **Regressão que defende:** o campo `type=number` recusava a vírgula decimal (o valor ficava vazio), e o parser antigo tirava todos os pontos do decimal que o servidor devolve — editar um item sem tocar no preço o gravava ×100.
- **Teste:** `tests/js/oficina-item-valor-ptbr.test.tsx` (dois caminhos: payload do formulário e `parseDecimalPtBR` + conta no teste)
- **Status: 🧪**

---

## Rastreabilidade (âncora no SDD §6 · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md))

| UC | Peso | Âncora (CU/US) |
|---|---|---|
| UC-OED-01 | must | CU-OFI-04 · US-OFICINA-001 |
| UC-OED-02 | must `[V0]` | CU-OFI-05 · US-OFICINA-001 |
| UC-OED-03 | must `[V0]` | CU-OFI-06 · US-OFICINA-001 |
| UC-OED-05 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OED-06 | must `[V0]` | CU-OFI-06 · US-OFICINA-001 |
| UC-OED-07 | must `[V0]` | CU-OFI-06 · US-OFICINA-001 |
| UC-OED-08 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OED-09 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OED-10 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OED-11 | should | CU-OFI-05 · US-OFICINA-001 |
| UC-OED-12 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OED-13 | must `[V0]` | CU-OFI-05 · US-OFICINA-001 |

> O **quarto id desta série** (entre `UC-OED-03` e `UC-OED-05`) está **reservado**: foi proposto
> e nunca ratificado, e id proposto não se reusa. Ele **não é escrito por extenso aqui de
> propósito** — a porta `requisitos-status.mjs` extrai UC do corpo inteiro do arquivo, então
> soletrá-lo o transformaria num UC **declarado e órfão** (exatamente a dívida que este doc evita).
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (OficinaAuto · MySQL)`, criada em 2026-07-27 —
> **ADVISORY**: reprova fica visível e **não bloqueia merge** (não está em
> `governance/required-checks-baseline.json`).

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] Excluir item com rollback optimistic em erro HTTP** — coberto por `ServiceOrderItemHttpIntegrationTest`; contratar como UC quando a asserção do rollback citar o id.

## Como rodar a suíte
- **Pest (CT 100):** `docker exec oimpresso-staging php artisan test --filter=ServiceOrderItem` (Tier 0: CT 100, nunca local).
- **Cadência:** rodar ao fim de toda mexida na tela. ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-07-03 · [CC] contrato inicial (4 UCs 🧪) a partir do charter + Pest existente (régua por tela Onda 0b). UC sobe pra ✅ quando um run CT100 alimentar o manifesto.
