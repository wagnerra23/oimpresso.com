---
date: "2026-12-18"
topic: "Recorrência + NFS-e: as retenções chegam à mensalidade?"
tipo: medicao
modulo: RecurringBilling
related_adrs: []
---

# Recorrência + NFS-e: as retenções chegam à mensalidade?

Chip de medição do lote "cobrar a mensalidade pela Recorrência com NFS-e, como no Asaas" (pedido da
[E]). Só leitura, sobre o `origin/main` em `3c4f717fb4`. O teste
`Modules/Financeiro/Tests/Feature/RetencaoFaturaRecorrenteMedicaoTest.php` prova (a) e (b) e rodou no
CT 100: **3 passed, 17 assertions**, com os três arquivos de serviço iguais ao `main` (hash conferido).
Nenhum valor gravado mudou. Os números abaixo são um exemplo didático (mensalidade de 1.000,00), não
valor de cliente.

## TL;DR

A retenção da NFS-e é decidida por nota e pelo regime da empresa; a fatura recorrente não chegava ao título. [W] aprovou cobrar o líquido e mostrar bruto/retido/líquido no título; implementado no PR #12804.

## Veredito

**As retenções não alcançam a mensalidade hoje, e não existe regra por cliente.** A peça que lança a
retenção no Financeiro só sabe tratar NFS-e de **venda**. A fatura recorrente não é venda, então nunca
passa por ela. Fechar isso **mexe em valor**: o boleto da mensalidade passa a sair pelo líquido.
Por isso parei na fase 1: a tabela antes→depois está abaixo para o [W] decidir.

## (a) Onde a retenção é decidida: por nota, não por cliente

| O quê | Quem decide | Recibo |
|---|---|---|
| PIS/COFINS/CSLL 4,65% | **Quem emite a nota**, marcando `retencao_federal_sujeito`. Sem essa marcação, nada é calculado | `Modules/NFSe/Services/NfseEmissaoService.php:81-88` |
| Tomador PJ | A nota tem `tomador_cnpj` | `NfseEmissaoService.php:87` |
| Regime do prestador | Por **empresa**: `nfe_business_configs.regime`. Simples e MEI não retêm | `Modules/NfeBrasil/Services/RetencoesNfseService.php:113-120` e `:87-93` |
| Dispensa de valor pequeno | Lei 10.833 art. 31 § 3º (até dez reais) | `RetencoesNfseService.php:103-105` |
| ISS retido | **Quem emite a nota**, marcando `iss_retido` | `NfseEmissaoService.php:106`, `Modules/NFSe/DTO/NfseEmissaoPayload.php:89-93` |
| **IRRF 1,5%** | **Não existe.** Está declarado como "fora daqui" | `RetencoesNfseService.php:51-54` |
| INSS 11% | Não existe (mesmo trecho) | `RetencoesNfseService.php:52` |
| Por serviço | Não existe cadastro: "qual item da LC 116 cai na lista não está cadastrado no ERP, então quem chama declara" | `RetencoesNfseService.php:47-49` |
| Por cliente | Existe só `contacts.iss_retido` (1 = retido, 2 = não), herdado do legado. É **só exibido** na venda V3. Ninguém o usa para emitir a nota | `database/migrations/2026_05_27_120000_extend_contacts_bucket_a_legacy_absorption.php:94-96`, `app/Http/Controllers/SellsV3Controller.php:119` |

Cuidado com o nome: `Modules/NFSe/Config/retention.php` (citado no pedido) é **retenção de dados
LGPD** (quanto tempo guardar o XML), não retenção de imposto. Não tem relação com o assunto.

O teste prova a conta por dois caminhos: 1.000,00 dá PIS 6,50 + COFINS 30,00 + CSLL 10,00 = 46,50,
e 1.000,00 × 4,65% = 46,50. Prova também que sem a marcação, com tomador PF ou com prestador no
Simples o total é zero, e que o resultado não tem chave de IR.

## (b) Uma NFS-e de fatura recorrente passa pela retenção? Não, em dois pontos

1. **A nota sai sem retenção.** O único listener de `InvoicePaid` que emite NFS-e hoje, o da
   VivaFibro, manda `'iss_retido' => false` fixo e não manda `retencao_federal_sujeito`
   (`Modules/Associacoes/Listeners/EmitirNfseDaMensalidadeVivaFibro.php:123-134`). O listener
   genérico do Chip 1 ainda não está no `main`, e o RecurringBilling não tem nenhuma chamada à NFS-e
   (`git grep -i nfse Modules/RecurringBilling` só acha o `fiscal_type`/`fiscal_servico` do plano).
2. **Mesmo que a nota venha com retenção, o título não é tocado.** O
   `RetencaoNfseTituloService` acha o título pela **venda**: `vendaDaNota` exige
   `nota.transaction_id` de uma `transactions.type = 'sell'`, e `tituloDaVenda` filtra
   `origem = 'venda'` (`Modules/Financeiro/Services/RetencaoNfseTituloService.php:123-148`). O título
   da fatura tem `origem = 'recurring'` e `origem_id` = id da fatura
   (`Modules/Financeiro/Listeners/BaixarTituloDaFaturaRecorrente.php:56-57`). O teste (b) cria
   esse título, liga a chave `financeiro_iss_retido_ajuste`, autoriza uma nota com 46,50 retidos e
   confere: `simular()` responde `sem_titulo`, nenhuma baixa `retencao` aparece, o aberto segue
   1.000,00 e o bruto/retido/líquido do #12187 mostra 1.000 / 0 / 1.000.

Há também um **problema de ordem**. No Financeiro a retenção entra como **baixa** quando a nota é
autorizada (decisão [W] 2026-10-20, `RetencaoNfseTituloService.php:15-22`): o título fica no bruto e
o cliente paga o líquido depois. Na Recorrência a nota sai **depois** do pagamento (`InvoicePaid`).
Se o boleto foi gerado pelo bruto, o cliente que retém paga menos que o boleto, ou paga o bruto e
recolhe a retenção de novo. Para retenção funcionar na mensalidade, ela tem de ser conhecida **antes
de gerar a cobrança**, e o boleto tem de sair pelo líquido.

## (c) O que falta para a Eliana marcar uma vez no cadastro e valer em toda mensalidade

1. **Cadastro da retenção.** Onde fica a marca "este cliente retém IR 1,5% e PIS/COFINS/CSLL
   4,65%"? Por **contato** (o que a [E] pediu) ou por **assinatura** (o que o Asaas faz, veja (d)).
   É decisão de produto: [W]/[E]. Hoje há só `contacts.iss_retido`, que não chega a nenhuma emissão.
2. **IRRF.** Calcular IR na NFS-e: alíquota 1,5% para serviço profissional, dispensa de DARF de
   valor pequeno, e o campo dele na DPS (`SnNfseAdapter` hoje só manda `vRetCSLL` com a soma federal,
   `Modules/NFSe/Adapters/SnNfseAdapter.php:375-381`). A alíquota e a lista de serviços sujeitos
   devem ser confirmadas com o contador; não invento.
3. **A emissão da mensalidade usar o cadastro.** O listener genérico do Chip 1 precisa passar
   `iss_retido`, `retencao_federal_sujeito` (e o IR, quando existir) lidos do cadastro do item 1, em
   vez de `false` fixo. Isso é arquivo do Chip 1; fica registrado aqui para ele.
4. **A cobrança sair pelo líquido.** Ao gerar a fatura, descontar as retenções do valor do boleto/Pix
   e guardar o bruto (como o `updatePayment` do Asaas). **Mexe em valor**: tabela abaixo.
5. **O título recorrente reconhecer a retenção.** Ou o `RetencaoNfseTituloService` passa a achar o
   título `origem = 'recurring'`, ou a fatura já nasce com bruto/retido/líquido no `TituloDaFatura`.
   Com o item 4, a segunda opção é mais simples: a baixa de retenção nasce com a fatura e a baixa do
   pagamento (`BaixarTituloDaFaturaRecorrente`) fecha o líquido. **Mexe em valor.**
6. **A conta do regime da Eliana.** Se a empresa dela estiver no Simples, PIS/COFINS/CSLL não é
   retido (art. 32, III), e o ERP avisa isso hoje. Conferir `nfe_business_configs.regime` da empresa
   antes de prometer 4,65%.

## (d) Comparação com o Asaas

No Asaas a retenção **não fica no cliente**. Fica na **configuração de nota da assinatura**:
`POST/PUT /v3/subscriptions/{id}/invoiceSettings` com um objeto `taxes` de `retainIss`, `iss`,
`pis`, `cofins`, `csll`, `inss` e `ir` (percentuais). Cada nota da assinatura sai com esses
percentuais. Na nota avulsa existe `updatePayment`: "atualizar o valor da cobrança com os impostos
da nota já descontados". Não confirmei se `updatePayment` também vale no `invoiceSettings` da
assinatura; a doc pesquisada só o mostra nos endpoints de nota.

| | Asaas | oimpresso hoje |
|---|---|---|
| Onde se marca | Por assinatura (`invoiceSettings.taxes`) e por nota | Por nota, na tela de emitir |
| IR | Sim (`ir` %) | Não |
| INSS | Sim | Não |
| PIS/COFINS/CSLL | Percentual livre por campo | 4,65% fixo da lei, se marcado |
| ISS retido | `retainIss` | `iss_retido` |
| Cobrança pelo líquido | `updatePayment` | Não; a retenção vira baixa depois, só em venda |
| Vale na recorrência | Sim | Não (item (b)) |

Fontes: [Emitir notas automaticamente para assinaturas](https://docs.asaas.com/docs/emitir-notas-fiscais-automaticamente-para-assinaturas),
[Criar configuração de notas](https://docs.asaas.com/reference/criar-configuracao-para-emissao-de-notas-fiscais),
[Atualizar nota fiscal (`updatePayment`)](https://docs.asaas.com/reference/atualizar-nota-fiscal). Lidas em 2026-12-18.

## Tabela antes→depois para o [W] decidir (itens 4 e 5)

Exemplo: mensalidade de 1.000,00, tomador PJ, empresa no lucro presumido, cliente marcado com IR
1,5% e PIS/COFINS/CSLL 4,65%.

| | Antes (hoje) | Depois (proposta) |
|---|---|---|
| Valor da fatura (bruto) | 1.000,00 | 1.000,00 |
| Boleto/Pix gerado | 1.000,00 | **938,50** |
| NFS-e: IR retido | — | 15,00 |
| NFS-e: PIS + COFINS + CSLL | 0,00 | 6,50 + 30,00 + 10,00 = 46,50 |
| Título: bruto / retido / líquido | 1.000 / 0 / 1.000 | 1.000 / 61,50 / 938,50 |
| Cliente paga | 1.000,00 (e recolhe a retenção à parte) | 938,50 |

Primeiro caminho: 15,00 + 46,50 = 61,50 retidos; 1.000,00 − 61,50 = 938,50. Segundo caminho:
1.000,00 × (1 − 0,015 − 0,0465) = 1.000,00 × 0,9385 = 938,50.

Alcance: só faturas **novas** de assinaturas que o usuário marcar. Nenhuma fatura ou título já
gravado muda. Mensalidade de cliente que não retém fica igual.

## Fase 2: não aberta

Tudo o que falta mexe em valor (itens 4 e 5), é arquivo do Chip 1 (item 3) ou é decisão de produto
(itens 1, 2 e 6). Não há conserto de retenção que se possa fazer sem isso. O PR deste chip leva só o
teste de medição e este log.

## Atualização, mesmo dia: decisão [W] e implementação dos itens 4 e 5

[W] respondeu "sim para os itens 4 e 5: boleto pelo valor líquido e título com bruto, retido e
líquido". Implementado no mesmo PR:

- **Onde se marca (item 1, escolhido pelo agente):** `rb_subscriptions.metadata.retencoes =
  {ir_percentual: "1.50", pis_cofins_csll: true}`, por assinatura, como o `invoiceSettings` do
  Asaas. Ainda **sem tela**: a marca vai pelo drawer da assinatura num próximo PR.
- **Conta:** `Modules/RecurringBilling/Services/RetencaoDaFatura.php`. O IR é o percentual informado;
  PIS/COFINS/CSLL é a conta do `RetencoesNfseService` (fonte única: dispensa de valor pequeno e
  Simples). Calculada uma vez na geração e congelada em `rb_invoices.metadata.retencao`. A fatura
  segue no **bruto**.
- **Item 4:** boleto (`BoletoDaFatura`), Pix Automático (`CobradorPixAutomatico`) e os três
  conferidores de pagamento (`ProcessAsaasWebhookJob`, `ProcessInterWebhookJob`,
  `MarcarFaturaPagaDaCobranca`) usam bruto − retenção.
- **Item 5:** o `TituloDaFatura` grava `retencao_nfse` pendente no título (a tela A receber já lê
  bruto / retido / líquido dali). O `BaixarTituloDaFaturaRecorrente` lança a baixa
  `meio_pagamento=retencao` (sem caixa) antes da baixa do pagamento.
- **Teste:** `RetencaoDaMensalidadeContratoTest`, com 6 casos: 1.000,00 vira 938,50 por dois caminhos;
  o pagamento de 938,49 não quita e o de 938,50 quita fatura e título (61,50 + 938,50 = 1.000,00);
  entrega repetida não duplica; assinatura sem marca não muda; o tenant 99 no Simples só retém o IR;
  percentual com vírgula não fatura.

**Ainda falta:** a tela para marcar a retenção (item 1), o IR e a retenção dentro da própria NFS-e
(itens 2 e 3; o listener do Chip 1 pode ler `rb_invoices.metadata.retencao`) e a confirmação do
contador sobre alíquota e dispensa do IR.

**CT 100:** o disco do container `oimpresso-staging` está 100% cheio (156 MB livres na medição), e
não coube um `vendor` para o worktree do teste. Os testes rodaram pela lane de CI (MySQL).
