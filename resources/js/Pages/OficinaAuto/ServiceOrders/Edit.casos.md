---
id: resources-js-pages-oficina-auto-service-orders-edit-casos
casos: Editar OS · /oficina-auto/ordens-servico/{id}/edit
irmaos: Edit.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "UC-OED-22 a 27 nascem com o formulário novo; os de tela rodam no vitest; veredito pendente da lane PHP / Pest (OficinaAuto · MySQL)"
related_us: [US-OFICINA-001, US-OFICINA-003, US-OFICINA-027]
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
- **Aceite:** Dado o grupo "Peças e serviços" · Quando adiciona/edita um item · Então o Total OS é recalculado server-side (Observer, ADR 0192), não no client.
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
- **Persona:** atendente que sai no meio da edição.
- **Aceite:** Dado o formulário alterado e não salvo · Quando clica em Cancelar, numa aba ou no menu · Então aparece "Sair sem salvar?" e nada navega até confirmar.
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx`
- **Status: 🧪**

## UC-OED-13 · Valor e quantidade do item em pt-BR chegam ao servidor idênticos `[V0]`
- **Persona:** atendente lançando ou corrigindo peça/mão de obra.
- **Aceite:** Dado o drawer de item · Quando digita "850,00", "1.234,56" ou "0,1" no valor e "1,5" na quantidade · Então o servidor recebe 850, 1234.56, 0.1 e 1.5 (valor arredondado a 2 casas, quantidade a 3). Dado um item vindo do servidor com `valor_unitario` "850.50" e `quantidade` "1.000" · Quando salva sem mexer · Então volta 850.5 e 1 — não 85050 e 1000.
- **Regressão que defende:** o campo `type=number` recusava a vírgula decimal (o valor ficava vazio), e o parser antigo tirava todos os pontos do decimal que o servidor devolve — editar um item sem tocar no preço o gravava ×100.
- **Teste:** `tests/js/oficina-item-valor-ptbr.test.tsx` (dois caminhos: payload do formulário e `parseDecimalPtBR` + conta no teste)
- **Status: 🧪**

## UC-OED-14 · "Concluir serviço" pelo fluxo gera a venda e baixa o estoque, uma vez `[V0]`
- **Persona:** mecânico/gerente terminando o serviço no quadro.
- **Aceite:** Dado uma OS no fluxo em "Em execução" com peça (2 × 150,00, produto com estoque) e mão de obra (1,5 × 120,00) · Quando executa "Concluir serviço" · Então a OS vai a "Pronto p/ retirar" com status Concluída, nasce **uma** venda de 480,00 (a mesma que o caminho antigo, status gravado direto, gera para a mesma OS) e o estoque da peça cai 2. Regravar o status concluído não cria 2ª venda nem baixa de novo.
- **Regressão que defende:** a OS chegar ao fim do fluxo sem faturar (gap D1), ou faturar duas vezes.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php` (dupla prova: conta à mão × caminho antigo)
- **Status: 🧪**

## UC-OED-15 · "Entregar" uma OS pronta e ainda não faturada fatura na entrega, uma vez `[V0]`
- **Persona:** atendente entregando o veículo.
- **Aceite:** Dado uma OS que chegou a "Pronto p/ retirar" antes de a conclusão passar pelo fluxo (sem venda) · Quando executa "Entregar" · Então nasce uma venda de 480,00, a peça baixa 2 e a OS fica Entregue (status e etapa). Dado uma OS já concluída pelo fluxo · Quando entrega · Então continua com uma venda só e o estoque não baixa de novo.
- **Regressão que defende:** OS em andamento no dia do deploy ficarem sem caminho para faturar.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php`
- **Status: 🧪**

## UC-OED-16 · O select não conclui a OS que está no fluxo `[V0]`
- **Persona:** atendente no formulário de edição.
- **Aceite:** Dado uma OS no fluxo ainda não concluída · Quando salva o Edit com status "Concluída" · Então o servidor recusa no campo status, nada é gravado, não nasce venda e o estoque não muda; a tela nem oferece a opção. Dado uma OS já concluída · Quando salva o resto do formulário · Então grava sem 2ª venda. Dado uma OS **fora** do fluxo (sem etapa) · Então o select segue concluindo e faturando.
- **Regressão que defende:** o select escrever `status = concluida` por fora do fluxo (ADR 0143).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php`
- **Status: 🧪**

## UC-OED-17 · "Concluir serviço" no fluxo legado de manutenção também fatura, uma vez `[V0]`
- **Persona:** mecânico com OS antiga do tipo manutenção.
- **Aceite:** Dado uma OS `manutencao` em "Em serviço" · Quando executa "Concluir serviço" · Então a OS fica Concluída com uma venda de 480,00 e a peça baixa 2.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php`
- **Status: 🧪**

## UC-OED-18 · Concluir exige permissão ou papel; o deploy não muda nenhuma OS `[V0]`
- **Persona:** invariante de RBAC do fluxo + piloto em produção.
- **Aceite:** Dado a ação "Concluir serviço" (crítica, com papel `mecanico#{empresa}` cadastrado) · Quando alguém sem a permissão do módulo e sem o papel executa · Então é recusado e nada é faturado; só com o papel, passa. Quando a migration de dados roda (duas vezes) · Então as ações ganham o side effect e **nenhuma** linha de OS, venda ou estoque muda; side effect já escolhido pela empresa não é sobrescrito.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php`
- **Status: 🧪**

## UC-OED-19 · O cliente entra pela edição, e não muda depois de faturada `[T0]` `[V0]`
- **Persona:** atendente com uma OS que nasceu sem cliente.
- **Aceite:** Dado uma OS ainda sem venda · Quando escolhe o cliente e salva · Então a OS fica com ele e concluir passa a cobrar. Cliente de outra empresa é recusado no campo. Dado uma OS já faturada · Então o campo não aparece e o servidor recusa a troca; o resto do formulário salva.
- **Regressão que defende:** nenhuma tela deixava informar o cliente depois de criar a OS, então ela fechava sem cobrança.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/CobrancaDaOsContratoTest.php` · e2e `tarefas2-servicos.spec.ts` (QA T27)
- **Status: 🧪**

## UC-OED-20 · Fora do fluxo, o select também não conclui OS sem cliente `[V0]`
- **Persona:** atendente com uma OS antiga, sem etapa.
- **Aceite:** Dado uma OS fora do fluxo e sem cliente (nem o veículo tem dono) · Quando escolhe "Concluída" e salva · Então o servidor recusa no campo Situação e nada muda. Quando escolhe o cliente no mesmo formulário · Então conclui e gera a venda para ele.
- **Regressão que defende:** a OS concluía sem venda e o serviço ficava sem cobrança.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/CobrancaDaOsContratoTest.php`
- **Status: 🧪**

## UC-OED-22 · Salvar sem mexer não muda nada na OS
- **Aceite:** Dado uma OS com datas, combustível fora das cinco leituras (60%) e avaria com nome antigo · Quando abre a edição e salva sem mexer · Então o servidor recebe os mesmos instantes, 60 e as mesmas avarias.
- **Regressão que defende:** a tela mostrava as datas em UTC: cada salvamento empurrava entrada, prazo, conclusão e entrega três horas para a frente.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OED-23 · O relato que existe não some; OS sem relato continua editável
- **Aceite:** Dado uma OS que nasceu sem relato (da venda ou do app) · Quando salva · Então salva. Dado uma OS com relato · Quando ele é apagado · Então a tela pede o relato e não envia.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OED-24 · Mecânico e box não se perdem ao salvar
- **Aceite:** Dado uma OS com mecânico e box · Quando salva antes de as listas chegarem · Então os dois seguem no envio · E o box que saiu do cadastro continua escolhido na lista.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OED-25 · Trocar o veículo de OS faturada não mexe no cliente
- **Aceite:** Dado uma OS com venda · Quando troca o veículo e salva · Então o cliente enviado é o mesmo de antes, e o campo Cliente não aparece. Cancelar volta para a OS.
- **Regressão que defende:** OS e cobrança em nomes diferentes (UC-OED-19).
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OED-26 · Mecânico e box pela edição `[T0]`
- **Aceite:** Dado uma OS com mecânico e box · Quando a edição os troca ou limpa · Então grava · E usuário de outra empresa é recusado no campo · E quem salva sem enviar esses campos (app, integração) não os apaga.
- **Regressão que defende:** OS atribuída a gente de outra empresa.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FormularioDaOsTest.php`
- **Status: 🧪**

## UC-OED-27 · O veículo excluído do cadastro continua na OS dele
- **Aceite:** Dado uma OS cujo veículo saiu do cadastro · Quando abre a edição · Então o veículo aparece escolhido · E ele não é oferecido na Nova OS.
- **Regressão que defende:** edição abrir sem veículo e obrigar a trocar.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FormularioDaOsTest.php`
- **Status: 🧪**

## UC-OED-28 · A peça do item vem do estoque `[V0]` `[T0]`
- **Aceite:** Dado uma peça com saldo · Quando a escolho no item · Então nome e preço vêm preenchidos, o saldo aparece na lista e o item guarda o produto · E concluir a OS baixa a quantidade · E a busca só traz peça da própria empresa, sem preço para quem não vê valores.
- **Regressão que defende:** o formulário não ligava a peça ao produto: a OS concluída pela tela não mexia no estoque.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/DaAgendaAoPixTest.php` + `tests/js/oficina-item-valor-ptbr.test.tsx`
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
| UC-OED-14 | must `[V0]` | CU-OFI-06 · US-OFICINA-003 |
| UC-OED-15 | must `[V0]` | CU-OFI-06 · US-OFICINA-003 |
| UC-OED-16 | must `[V0]` | CU-OFI-06 · US-OFICINA-003 |
| UC-OED-17 | must `[V0]` | CU-OFI-06 · US-OFICINA-003 |
| UC-OED-18 | must `[V0]` | CU-OFI-06 · US-OFICINA-003 |
| UC-OED-19 | must `[T0]` `[V0]` | CU-OFI-04 · CU-OFI-16 · US-OFICINA-001 |
| UC-OED-20 | must `[V0]` | CU-OFI-04 · CU-OFI-16 · US-OFICINA-001 |
| UC-OED-22 | must | CU-OFI-04 · US-OFICINA-001 |
| UC-OED-23 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OED-24 | must | CU-OFI-04 · US-OFICINA-027 |
| UC-OED-25 | must | CU-OFI-04 · CU-OFI-16 · US-OFICINA-001 |
| UC-OED-26 | must `[T0]` | CU-OFI-15 · US-OFICINA-027 |
| UC-OED-27 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OED-28 | must `[V0]` `[T0]` | CU-OFI-06 · US-OFICINA-001 |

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
- 2026-12-24 · [W+C] a edição vira página dentro do módulo, o mesmo formulário da Nova OS: UC-OED-22 a 27.
- 2026-12-07 · UC-OED-14..18: a conclusão da OS passa pelo fluxo (gap D1). Lane oficinaauto-pest.
- 2026-12-21 · [W+CC] UC-OED-20: sem cliente não conclui. Decisão do [W].
- 2026-12-21 · [CC] UC-OED-19: cliente na edição, até a OS ser faturada. Pest escrito, ainda sem run.

## UC-OED-21 · Duas pessoas editando a mesma OS (função `controle`) `[V0]`
- **Aceite:** Dado que outra pessoa mudou a OS depois que esta tela abriu · Quando salva · Então o servidor recusa e diz para atualizar · E lançar item nesta mesma tela não conta como outra pessoa.
- **Teste:** `tests/js/oficina-os-excluir-item.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php`
- **Status: 🧪**
