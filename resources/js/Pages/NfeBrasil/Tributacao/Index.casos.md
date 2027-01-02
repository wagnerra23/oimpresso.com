---
id: resources-js-pages-nfe-brasil-tributacao-index-casos
casos: Tributação — regras NCM + templates + gate de emissão automática · /nfe-brasil/tributacao
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: esta tela liga a emissão automática de NFe e edita a cascade tributária — o comportamento é durável mesmo se o layout mudar.
owner: wagner
last_run: "2027-01-01"
last_run_ci: "2027-01-02: NCM errado vai para o cadastro, perguntas sem repetição e ICMS-ST lido da nota de compra (UC-NFTR-117 a 119); Pest na lane do PR. Anterior: 2027-01-01: proposta de impostos da IA, aprovada pelo contador (UC-NFTR-111 a 116); Vitest local 16 de 16, Pest na lane do PR. Anterior: 2026-12-31: lista de impostos enviada ao contador pela tela e natureza dos produtos (UC-NFTR-106 a 110).  Anterior: 2026-12-31: naturezas acima do sublimite (UC-NFTR-104 e 105), local. Anterior: 2026-12-24: crédito do Simples, código do MEI e regra da reforma coerente (UC-NFTR-92 a 99). Anterior: 2026-12-24: IBS/CBS de 2027 (UC-NFTR-65 reescrito, 86 a 91 novos); na tela mudou só o rótulo Padrão do ano da nota e a leitura das duas partes do IBS ao importar a nota. Anterior: 2026-12-10: a tela passou a abrir dentro do painel do Fiscal (FxShell: cabeçalho, sub-nav com a aba Tributação e tipografia fx-page), sem a coluna max-w-6xl; nenhum UC cita o cabeçalho, a largura ou a sub-nav, e o conteúdo das seções não mudou. Anterior: 2026-12-07: a mudança da tela que entrou no main em 07/12 (#12031) é a mesma revalidada em 06/12; nada mudou nos casos. Revalidado em 2026-12-06 (UX Fiscal): aplicar template e remover regra passaram do confirm nativo para o diálogo do DS; UC-NFTR-78 reescrito para o diálogo e verde (mutação morde)."
---

> ℹ️ **`last_run` 2026-11-15 → 2026-11-23 (G-6).** O editor da natureza ganhou "Importar nota de referência"
> (UC-NFTR-73 a 77). Re-executado nesta data, local: o Vitest das naturezas (`nfe-naturezas-*` e
> `nfe-natureza-lancamento`, 15 de 15, incluindo os 6 testes novos); os Status dos UCs novos ficam ⬜ até o passo
> Vitest do `ci.yml` dar o veredito.

> ℹ️ **`last_run` 2026-11-13 → 2026-11-15 (G-6).** A tela ganhou a seção Naturezas de operação (PR #10896,
> atrás da flag `useV2NfeNaturezas`) e a onda 4 (PR #10919) só troca dois rótulos de opção do editor ("Da regra do
> NCM"). Re-executado nesta data: o Vitest da seção (UC-NFTR-51/52, `tests/js/nfe-naturezas-lista.test.tsx`, 2 de
> 2). Os UCs de backend (UC-NFTR-44..50, 53..59) têm o veredito da lane `PHP / Pest (NfeBrasil · MySQL)`; os
> Status seguem do manifesto G-7.

> ℹ️ **`last_run` 2026-10-20 → 2026-11-13 (G-6), sem re-execução.** A mudança no `Index.tsx` é o R-NFE-025b
> (PR #10879): a lista passa a mostrar o CST de PIS/COFINS embaixo do percentual, e o payload da listagem leva
> `cst_pis`/`cst_cofins`. Nenhum UC desta tela asserta essas células: o CST é contrato do `RegraForm`
> (UC-NFRF-09). O bump marca o trio reconciliado com a tela nesta data; os Status seguem do manifesto G-7.
>
> ℹ️ **`last_run` 2026-10-14 → 2026-10-20 (G-6), sem re-execução.** A única mudança no `Index.tsx` depois de
> 2026-10-14 é o [#9450](https://github.com/wagnerra23/oimpresso.com/pull/9450) (2026-10-15): a prop
> `produtoInicial` repassada ao simulador, que é o UC-NFTR-29 (escrito no mesmo PR). Conferido no diff do
> commit `f544a6ca3d` restrito ao `Index.tsx`; nenhum outro UC depende dela. O bump marca o trio
> reconciliado com a tela nesta data, não um re-run: os Status seguem vindo do manifesto G-7.

# Casos de Uso & Aceite — Tributação (regras NCM · templates · gate de emissão automática)

> **Âncora:** o módulo NfeBrasil **não tem SDD** (verificado em `origin/main` 2026-07-27 —
> `git ls-tree` não devolve nenhum `SDD-*` sob `memory/requisitos/NfeBrasil/`). A fonte de contrato,
> na ordem canônica de [`how-trabalhar.md`](../../../../../memory/how-trabalhar.md) §"Pedido de tela/feature", é:
>
> 1. [**ADR ARQ-0006**](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md) —
>    cascade em 4 níveis. Esta tela edita os **Níveis 2 e 3** (regra NCM exata × NCM com UF destino "todas")
>    e é a porta do **Nível 4**.
> 2. [**US-NFE-010**](../../../../../memory/requisitos/NfeBrasil/SPEC.md) — DoD "UI fase 2 (CRUD básico)" +
>    "Multi-tenant scope `business_id`" + [**US-NFE-TPL-001**] (templates L1).
> 3. [**Index.charter.md**](Index.charter.md) — **`status: live`, com Non-Goals e Anti-hooks
>    aprovados por [W] em 2026-05-10**. Diferente da tela irmã `ConfigDefault` (cujo charter é `draft`
>    e cujos Non-Goals nunca foram ratificados), aqui os itens ❌ **são lei** e podem virar `[must]`.
>
> Os UCs derivam do **contrato**, nunca da implementação — teste derivado do código é tautológico
> ([`proibicoes.md`](../../../../../memory/proibicoes.md) §5 2026-06-05). O `TributacaoController` e o
> `TributacaoTemplateService` foram lidos só para **confirmar**.
>
> **Por que este arquivo nasce agora:** fecha o trio da tela (charter desde 2026-05-10; `casos.md` +
> teste de contrato faltavam). Tier-0 quente pela sentinela
> [`exposicao-tier0.mjs`](../../../../../scripts/qa/exposicao-tier0.mjs) — `exposure_score 9`,
> categorias `dinheiro,pii,fiscal` — e em **débito**.
>
> **O que esta tela liga.** O switch "Emissão automática" é o **gate per-business** que faz vendas
> finalizadas emitirem NFC-e/NFe **sozinhas**. É o controle de maior consequência do módulo: ligado no
> tenant errado, ele emite documento fiscal em nome de quem não pediu. Daí `UC-NFTR-01` e `UC-NFTR-02`
> serem os primeiros.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | Contrato | Teste | Status |
|----|-------------|------|----------|-------|--------|
| UC-NFTR-01 | Gate de emissão automática é per-business | must `[T0]` `[fiscal]` | ADR 0093 · charter §Goals | `TributacaoIndexContratoTest` | ✅ |
| UC-NFTR-02 | Toggle sem config é recusado e não cria config | must `[fiscal]` | charter §UX Anti-patterns | `TributacaoIndexContratoTest` | ✅ |
| UC-NFTR-03 | Aplicar template substitui a config e **preserva** as regras NCM | must `[fiscal]` | charter §Automation Hooks | `TributacaoIndexContratoTest` | ✅ |
| UC-NFTR-04 | Update/destroy de regra de outro business → 404, e a regra alheia sobrevive | must `[T0]` | ADR 0093 · anti-hook | `TributacaoIndexContratoTest` | ✅ |
| UC-NFTR-05 | Listagem não traz regra de outro tenant (com auth real) | must `[T0]` | ADR 0093 · anti-hook | `TributacaoIndexContratoTest` | ✅ |
| UC-NFTR-06 | Regras ordenadas por NCM → UF origem → UF destino (NULL primeiro) | must | ARQ-0006 §Níveis 2/3 | `TributacaoControllerTest` | ✅ |
| UC-NFTR-14 | A leitura pelo certificado não grava configuração | must `[T0]` `[fiscal]` | charter (sem auto-aplicar) · ADR 0093 | `EmpresaFiscalLookupTest` | ✅ |
| UC-NFTR-15 | Template sugerido casa regime + UF + CNAE | must `[fiscal]` | US-NFE-TPL-001 | `TributacaoTemplateSugestaoTest` | ✅ |
| UC-NFTR-16 | Fontes divergentes não são resolvidas sozinhas | must `[fiscal]` | ADR 0186 · D-SUPORTE | `EmpresaFiscalLookupTest` | ✅ |
| UC-NFTR-17 | Aplicar template exige NCM padrão válido, usa o NCM que a tela manda e registra quem aplicou | must `[fiscal]` | auditoria 2026-05 bug #3 · US-NFE-062 | `TributacaoTemplateAplicarTest` | ✅ |
| UC-NFTR-18 | Sem regime escolhido ou sem NCM válido, a tela não avança e não aplica | must `[fiscal]` | UC-NFTR-14..17 · charter (confirmação explícita) | e2e `nfe-tributacao-onboarding.spec.ts` | 🧪 |
| UC-NFTR-08 | O simulador devolve o mesmo cálculo da emissão e não grava nada | must `[fiscal]` | D-SIM · US-NFE-010 "Preview de cálculo" · `NfeService::montarItensNfe` | `TributacaoSimuladorTest` | ✅ |
| UC-NFTR-09 | Simular produto de outra empresa é 404, e sem permissão é 403 | must `[T0]` | ADR 0093 · `nfe.tributacao.manage` | `TributacaoSimuladorTest` | ✅ |
| UC-NFTR-10 | Sugestão da Jana nunca altera regra nem produto sozinha | must `[T0]` `[fiscal]` | D-IA · ADR 0141 · Fiscal/SPEC (rejeição é determinística) | `SugestaoFiscalTest` | ✅ |
| UC-NFTR-11 | A Jana só lê o produto da própria empresa, sem preço, cliente ou CNPJ | must `[T0]` | ADR 0093 · ADR 0141 | `ProdutoFiscalToolTest` | ✅ |
| UC-NFTR-12 | Aceitar ou descartar sugestão de outra empresa é 404 | must `[T0]` | ADR 0093 | `SugestaoFiscalTest` | ✅ |
| UC-NFTR-13 | Jana fora do ar não afeta emissão nem cadastro | must `[fiscal]` | D-IA (IA nunca é caminho crítico) | `SugestaoFiscalTest` | ✅ |
| UC-NFTR-19 | Aceite é por versão e exige permissão própria (o dono não aceita pelo contador) | must `[T0]` `[fiscal]` | D-CONTADOR · D-SUPORTE · `RevisaoContadorService::podeAceitar` | `AceiteContadorTest` | ✅ |
| UC-NFTR-20 | Pedir ajuste exige comentário e fica registrado | must `[fiscal]` | D-CONTADOR | `AceiteContadorTest` | ✅ |
| UC-NFTR-21 | Falta de aceite não bloqueia emissão | must `[fiscal]` | D-SUPORTE (bloqueio vira chamado) | `AceiteContadorTest` | ✅ |
| UC-NFTR-22 | Link de revisão só abre com o código do e-mail, expira e serve a um business | must `[T0]` | D-CONTADOR (caminho 1) · US-NFE-009 (14 dias) · ADR 0093 | `RevisaoContadorLinkTest` | ✅ |
| UC-NFTR-23 | A revisão pelo link mostra só regras fiscais, com de → para, e baixa o CSV do Import | must `[T0]` | D-CONTADOR · LGPD minimização · `ImportRegrasCsvService::COLUNAS_OBRIGATORIAS` | `RevisaoContadorLinkTest` | ✅ |
| UC-NFTR-24 | A saúde fiscal lista o que vai virar rejeição e o item some ao corrigir | must `[fiscal]` | D-SUPORTE · US-NFE-010 "Filtro Suspeitas" · auditoria 2026-05 bug #3 | `SaudeFiscalTest` | ✅ |
| UC-NFTR-25 | "Pronto pra emitir" = nenhuma pendência bloqueante | should `[fiscal]` | D-SUPORTE · UC-TRB-16 | `SaudeFiscalTest` | ✅ |
| UC-NFTR-30 | Natureza a decidir não barra a nota e aparece na saúde fiscal (UC-FLX-31) | must `[fiscal]` | R-NFE-034 · D-NATUREZA · US-NFE-068 | `NaturezaFiscalTest` | ✅ |
| UC-NFTR-31 | Item que o contador decidiu como serviço não sai em NF-e/NFC-e (UC-FLX-31) | must `[fiscal]` | R-NFE-034 · Súmula 156 STJ · US-NFE-069 (parcial) | `NaturezaFiscalTest` | ✅ |
| UC-NFTR-32 | A natureza do produto se decide com fonte, por quem gere a tributação da empresa, e só de produto da própria empresa; o contador aprova (UC-FLX-31) | must `[T0]` `[fiscal]` | R-NFE-034 · D-NATUREZA · ADR 0093 | `NaturezaFiscalTest` | ✅ |
| UC-NFTR-83 | Ligar/desligar a emissão automática grava quem fez, o tenant e o valor | must `[fiscal]` | US-NFE-062 · charter §Goals (AuditLog) | `TributacaoAuditLogContratoTest` | 🧪 |
| UC-NFTR-84 | `regras` e `templates` chegam deferidas; `config` vem no render inicial | must | charter §Constraints (p95 first-paint) · Wave 25 D3 | `TributacaoIndexContratoTest` | 🧪 |
| UC-NFTR-85 | Percentual digitado com ponto vale o mesmo que com vírgula | must `[V0]` | achado de 2026-12-24 (nota de telas) | `nfe-naturezas-editor.test.tsx` | 🧪 |
| UC-NFTR-86 | Com redução, a nota leva a alíquota cheia e a redução no grupo próprio | must `[fiscal]` | NT 2025.002 gRed | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-87 | Imunidade e isenção vão só com o código, sem base nem valor | must `[fiscal]` | rejeição 1021 | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-88 | Só o padrão de um ano acompanha o ano da nota; alíquota própria fica, e ano sem CBS recusa | must `[fiscal]` | rejeições 1026, 1036 e 1037 | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-89 | A base tira só o que a nota destaca | must `[fiscal]` | LC 214/2025 art. 12, § 2º, V | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-90 | A devolução repete da origem as duas partes do IBS, a alíquota cheia e a redução | must `[fiscal]` | US-FISCAL-021 | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-91 | Em 2027 a nota leva a CBS do ano e o IBS dividido entre estado e município, sobre a base sem ICMS, PIS e COFINS | must `[fiscal]` | LC 214/2025 arts. 12, 344 e 347 · NT 2025.002 grupo UB | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-92 | O MEI sai com o código de regime 4 | must `[fiscal]` | NT 2024.001 | `SimplesEReformaNaRegraTest` | 🧪 |
| UC-NFTR-93 | cClassTrib de outro CST é erro na conferência da natureza | must `[fiscal]` | NT 2025.002 | `SimplesEReformaNaRegraTest` | 🧪 |
| UC-NFTR-94 | A saúde fiscal aponta a regra sem o código do IBS e da CBS, só no regime normal | must `[fiscal]` | NT 2025.002 · ADR 0442 | `SimplesEReformaNaRegraTest` | 🧪 |
| UC-NFTR-95 | A saúde fiscal avisa a NFS-e sem a classificação da reforma | must `[fiscal]` | Ato Conjunto RFB/CGIBS 4 e 7/2026 | `SimplesEReformaNaRegraTest` | 🧪 |
| UC-NFTR-96 | No CSOSN 101 a nota leva o percentual e o valor do crédito do Simples; sem percentual, recusa com o caminho | must `[fiscal]` | LC 123/2006 art. 23 | `SimplesEReformaNaRegraTest` | 🧪 |
| UC-NFTR-97 | A saúde fiscal aponta produto com NCM que saiu da tabela oficial, e o que vai sair em 60 dias | must `[T0]` `[fiscal]` | Siscomex, comunicado Importação 2024/020 | `NcmOficialTest` | 🧪 |
| UC-NFTR-98 | O simulador diz o preço de 2027 para sobrar o mesmo e quanto sobra no mesmo preço | must `[fiscal]` | LC 214/2025, arts. 12 e 343 a 348 | `PrecoNaReformaTest` | 🧪 |
| UC-NFTR-99 | PIS e Cofins saem na nota até 28/02/2027 e zeram em 01/03/2027 | must `[fiscal]` | comunicado RFB e CGIBS de 23/12/2026 | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-100 | Até a SEFAZ exigir, a CBS e o IBS destacados não entram no total, no pagamento nem nas parcelas | must `[fiscal]` | comunicado RFB e CGIBS de 23/12/2026 · NT 2025.002 v1.61 | `IbsCbsDaNota2027Test` | 🧪 |
| UC-NFTR-101 | Simples em 2027: as duas funções esperam a biblioteca nova da NF-e, e a nota sai como sempre | must `[fiscal]` | Ato Conjunto RFB/CGIBS 7/2026 · NT 2026.005 | `SimplesNaReformaTest` | 🧪 |
| UC-NFTR-102 | Simples em 2027: a parte do IBS e da CBS no DAS sai pela faixa, e sem receita não inventa percentual | must `[fiscal]` | LC 214/2025, art. 517 | `SimplesNaReformaTest` | 🧪 |
| UC-NFTR-103 | Cada mudança de regra aponta os produtos que ela pega, na data que a emissão obedece | must `[fiscal]` | `nfebrasil.pis_cofins_ate` · `nfebrasil.vnftot_desde` · tabela NCM do Siscomex | `MudancasDeRegraTest` | 🧪 |
| UC-NFTR-104 | Acima do sublimite a natureza mostra o CST que vai na nota; a que ninguém conferiu não emite | must `[fiscal]` | LC 123/2006, art. 20 · R-NFE-049 | `NaturezaAcimaDoSublimiteTest` · `nfe-naturezas-editor` · `nfe-naturezas-lista` | 🧪 |
| UC-NFTR-105 | Com lojas em regimes diferentes, a natureza mostra os códigos de todos, e os avisos seguem o regime da nota | must `[fiscal]` | R-NFE-049 · R-NFE-053 | `NaturezaAcimaDoSublimiteTest` · `nfe-naturezas-editor` | 🧪 |
| UC-NFTR-106 | A empresa manda a lista de impostos ao contador dela, pela tela, e copia o link | must `[T0]` `[fiscal]` | [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador" | `EnvioAoContadorTest` · `tributacao-contador-e-natureza` | 🧪 |
| UC-NFTR-107 | A empresa vê a situação de cada envio e manda de novo | must  | [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador" | `EnvioAoContadorTest` · `tributacao-contador-e-natureza` | 🧪 |
| UC-NFTR-108 | O ajuste pedido chega à nossa equipe, e a empresa vê que chegou | must  | [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador" | `EnvioAoContadorTest` | 🧪 |
| UC-NFTR-109 | Só quem gere a tributação envia, e cada empresa só vê o que é dela | must `[T0]` | ADR 0093 | `EnvioAoContadorTest` | 🧪 |
| UC-NFTR-110 | A empresa diz o que é mercadoria e o que é serviço, com a fonte pronta | must `[T0]` `[fiscal]` | R-NFE-034 | `EnvioAoContadorTest` · `tributacao-contador-e-natureza` | 🧪 |

> **Recibo:** ver §Recibo de execução no rodapé — status é o **veredito** da corrida, não leitura de código.

---

## UC-NFTR-01 · Gate de emissão automática é per-business · `must` `[T0]` `[fiscal]`

- **Persona:** Wagner habilitando emissão automática no próprio tenant depois de validar o smoke fiscal
  em homologação. Nenhum outro tenant pode ser arrastado junto: emitir NFe em nome de terceiro é dano
  fiscal, não bug de UI.
- **Aceite:** Dado config de biz=1 e config de biz=2, ambas com `auto_emission_enabled = false` · Quando
  biz=1 faz `POST /nfe-brasil/tributacao/auto-emission/toggle` com `enabled=true` · Então biz=1 fica
  `true` **e biz=2 continua `false`**. E o inverso (desligar) também não atravessa.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-01 · toggle de emissão automática não atravessa para outro business`.
- **Contrato:** charter §Goals — *"Switch 'Emissão automática NFC-e' — gate per-business (ADR 0093 Tier 0)"*
  + charter §Automation Anti-hooks *"❌ Não acessa regras de outro `business_id`"* +
  [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** o toggle resolve o tenant por `session('business.id')` e faz
  `$config->update(...)`. Um refactor que troque o `first()` escopado por um `NfeBusinessConfig::first()`
  (ou que confie só no global scope sem usuário autenticado — o `ScopeByBusiness` faz early-return em
  `! auth()->check()`) liga a emissão automática do **vizinho** sem nenhum sintoma visível. O teste usa
  auth real, então exercita o scope global **e** o filtro manual juntos.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-07 · Ligar o toggle é CONFIGURAR, nunca EMITIR · `must` `[T0]` `[fiscal]`

- **Regra de domínio ([W] 2026-07-28, textual):** *"As notas não podem sair automáticas em
  todos os clientes. Não é assim que funciona. O cliente escolhe se quer emitir ou não. E
  **tem configuração por empresa** se isso é automático."*
- **Persona:** a empresa decide, no seu próprio tenant, que quer NFC-e automática depois de
  validar o smoke fiscal. Nada é emitido nesse instante — a escolha fica gravada em
  `nfe_business_configs.auto_emission_enabled` e só passa a valer **quando houver venda
  finalizada**, via `EmitirNfceAoFinalizarVenda` → `EmitirNfceJob`.
- **Aceite:** Dado config do business com `auto_emission_enabled = false` · Quando faz
  `POST /nfe-brasil/tributacao/auto-emission/toggle` com `enabled=true` · Então a flag fica
  `true` (**pré-condição anti-vácuo**: prova que a operação aconteceu) **e nenhum**
  `EmitirNfceJob`/`EmitirNFSeJob` é despachado.
- **Por que este caso existe:** o charter já declarava a regra em §Automation Anti-hooks
  (*"Não dispara Job de emissão quando toggleAutoEmission=true"*) e prometia que *"cada item
  vira Pest GUARD test"* — mas **não havia guard**. Regra escrita e indefesa: um agente
  futuro lendo só o controller poderia "otimizar" emitindo no toggle, e nada quebraria.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-07 · ligar a emissão automática grava a escolha da empresa e NÃO despacha emissão`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("existe teste que cita o UC — veredito é da lane (CT 100/CI, ADR 0062).").

## UC-NFTR-02 · Toggle sem config é recusado e não cria config · `must` `[fiscal]`

- **Persona:** Larissa recém-configurada, ainda sem tributação default. Ligar a emissão automática antes
  de existir Nível 4 faria o motor cair em `TributacaoNaoConfiguradaException` na hora da venda — erro no
  balcão, com cliente na frente.
- **Aceite:** Dado **nenhuma** config para o business · Quando faço `POST …/auto-emission/toggle` com
  `enabled=true` · Então volto com **flash de erro** (mensagem manda aplicar um template antes) e
  **nenhuma** row de `nfe_business_configs` é criada — o toggle não pode "criar config no caminho".
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-02 · toggle sem config existente é recusado e não cria config`.
- **Contrato:** charter §UX Anti-patterns — *"❌ Toggle auto-emission antes de existir config (canon =
  mostra erro flash + redireciona)"* + [ARQ-0006](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md)
  §Decisão, ramo *"❌ ERROR — exige tenant cadastrar default mínimo"*.
- **Regressão que defende:** a guarda é um `if (! $config) return redirect()->with('error', …)`. Trocar
  o `first()` por `firstOrCreate()` — refactor de aparência inocente, e o tipo de coisa que "conserta" um
  null-check — criaria uma config **vazia** e ligaria a emissão automática em cima dela. A asserção
  cobre os dois lados: a recusa **e** a ausência da row.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-03 · Aplicar template substitui a config e **preserva** as regras NCM · `must` `[fiscal]`

- **Persona:** gráfica que já refinou 3 regras NCM específicas e resolve aplicar um template setorial
  pra corrigir o Nível 4. As regras que ela cadastrou à mão (Níveis 2/3) não podem ser varridas junto.
- **Aceite:** Dado 2 regras NCM do business e uma config existente · Quando aplico um template
  (`POST …/templates/{slug}/aplicar`) · Então a config passa a refletir o template **e** as 2 regras NCM
  continuam lá, intactas. Re-aplicar o mesmo template é **idempotente no sentido semântico** — regime e
  `tributacao_default` inalterados, sem row duplicada. (A comparação é sobre o JSON **decodificado**, não
  sobre a string: a coluna é `json` e o MySQL normaliza a ordem das chaves, então comparar bytes mediria
  o formato de armazenamento em vez do contrato.)
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-03 · aplicar template substitui a config e preserva as regras NCM`.
- **Contrato:** charter §Automation Hooks — *"`aplicarTemplate` (cria/substitui config default; **regras
  NCM permanecem**)"* + charter §Goals *"Confirmação destrutiva ao aplicar template se já existe config"*.
- **Regressão que defende:** "aplicar template" é a única ação **destrutiva por design** da tela (troca o
  regime + a tributação default inteira). A fronteira do estrago — parar em `nfe_business_configs` e não
  encostar em `nfe_fiscal_rules` — hoje é só uma escolha do service, sem teste. O passo de idempotência
  vem junto porque é o que impede o "aplicar de novo" de virar um segundo write silencioso.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-04 · Update/destroy de regra de outro business → 404, e a regra alheia sobrevive · `must` `[T0]`

- **Persona:** qualquer tenant. Uma regra NCM define a carga tributária de um produto — apagar ou editar
  a do vizinho corrompe a nota dele silenciosamente, e só aparece numa autuação.
- **Aceite:** Dado uma regra pertencente a biz=2 · Quando biz=1 faz `PUT /…/regras/{id}` ou
  `DELETE /…/regras/{id}` · Então **404** em ambos, **e** a regra de biz=2 continua no banco com os
  mesmos valores (não basta o 404: o que importa é que nada foi escrito antes dele). Controle positivo:
  as mesmas rotas funcionam na regra do próprio business — e "removida" significa `deleted_at` preenchido
  (`NfeFiscalRule` usa `SoftDeletes`; regra fiscal não some do histórico), não linha ausente.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-04 · update e destroy de regra de outro business dão 404 e não tocam a regra alheia`.
- **Contrato:** [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) +
  charter §Automation Anti-hooks *"❌ Não acessa regras de outro `business_id`"* + US-NFE-010 DoD
  *"Multi-tenant isolation (business A não vê regras de B)"*.
- **Regressão que defende:** o `TributacaoControllerTest` existente cobre o 404 do **`edit`** — e só dele.
  `update` e `destroy` (os dois que **escrevem**) estão descobertos, que é exatamente a metade que causa
  dano. Este UC fecha o par escrita/remoção e afirma a sobrevivência do dado, não só o status HTTP.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-05 · Listagem não traz regra de outro tenant (com auth real) · `must` `[T0]`

- **Persona:** qualquer tenant abrindo `/nfe-brasil/tributacao`. Ver a tabela de NCM/alíquotas do vizinho
  é vazamento de dado comercial, além de fiscal.
- **Aceite:** Dado 1 regra de biz=1 e 1 regra de biz=2 · Quando biz=1 abre a tela e o payload de `regras`
  é resolvido · Então vem **exatamente** a regra de biz=1 (controle positivo) e **nenhuma** de biz=2.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-05 · listagem traz a regra do próprio business e nenhuma do vizinho`.
- **Contrato:** idem UC-NFTR-04.
- **Regressão que defende:** o `TributacaoControllerTest` já tem um caso de isolamento, mas ele instancia
  o controller **sem usuário autenticado** — e o `ScopeByBusiness` faz early-return em
  `! auth()->check()`. Ou seja: lá o global scope **no-opa**, e o que passa verde é só o `where` manual do
  controller. É a mesma causa que derrubou `NfeBrasilMultiTenantIsolationTest` e `Wave25NfeSaturationTest`
  em 2026-06-24 (documentada na allowlist de `nfebrasil-pest.yml`). Este UC roda **com `actingAs` e as duas
  chaves de sessão** (`business.id`, lida pelo controller, e `user.business_id`, lida pelo scope), então as
  **duas** camadas valem. Traz controle positivo, pra o verde não vir de a lista estar vazia por ausência
  de dado.
- **Nota de método:** o caso chama o controller e resolve a closure de `Inertia::defer`, em vez de bater na
  rota. Não é preguiça: arrancar prop deferida por partial reload exigiria casar `X-Inertia-Version`
  (mismatch → 409), e essa fragilidade não tem relação com o que o caso mede. O que ativa o global scope é a
  **autenticação**, não o transporte HTTP — e ela está presente.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-06 · Regras ordenadas por NCM → UF origem → UF destino (NULL primeiro) · `must`

- **Persona:** Contador conferindo a cascade. A ordem **é** a semântica: dentro do mesmo NCM, a regra mais
  específica (Nível 2, com UF destino) e a genérica (Nível 3, UF destino "todas") precisam aparecer numa
  ordem estável, senão a leitura da precedência fica ambígua.
- **Aceite:** Dadas 3 regras (NCM `22021000` genérica; NCM `49019900` genérica; NCM `49019900` para `RJ`)
  · Quando a listagem é montada · Então a ordem é `22021000` → `49019900`(UF destino NULL) →
  `49019900`(RJ).
- **Teste:** [`TributacaoControllerTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoControllerTest.php)
  — `UC-NFTR-06 · regras retornam ordenadas por NCM, UF origem, UF destino (NULL primeiro)`.
- **Contrato:** [ARQ-0006](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md)
  §Decisão — Níveis 2 e 3 + charter §Goals *"Listagem regras NCM ordenadas por NCM → uf_origem →
  uf_destino (NULL last via `IS NULL DESC`)"*.
- **Onde é provado — e o limite honesto:** este é o **único** UC desta tela cujo teste **não** está na
  lane MySQL. Ele vive no `TributacaoControllerTest`, que roda na lane sqlite (`modules-pest.yml`, que
  executa `Modules/NfeBrasil/Tests` inteiro). Para *ordenação* isso é prova legítima — `ORDER BY` +
  `IS NULL DESC` são portáveis e não dependem do schema real. Não subi esse arquivo para a allowlist
  MySQL porque não consegui provar que ele passa lá (ver §Recibo), e ratchet sem prova é o anti-padrão
  que a própria allowlist proíbe.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFTR-14 · A leitura pelo certificado não grava configuração · `must` `[T0]` `[fiscal]`

- **Persona:** empresa nova que acabou de enviar o certificado.
- **Aceite:** Dado um business com certificado válido · Quando chamo `GET /nfe-brasil/tributacao/empresa-fiscal` ·
  Então recebo os campos com fonte e **nenhuma** linha muda em `nfe_business_configs`, `nfe_fiscal_rules` e
  `business`. Controle positivo: a leitura de outro business não retorna dados deste, e vice-versa.
- **Teste:** [`EmpresaFiscalLookupTest`](../../../../../Modules/NfeBrasil/Tests/Feature/EmpresaFiscalLookupTest.php) — `UC-NFTR-14 · leitura pelo certificado não grava`.
- **Contrato:** charter (sem auto-aplicar template sem clique) · ADR 0093.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("escrito no backend pela thread 21 (#8829); o UC entra aqui na thread 22.").

## UC-NFTR-15 · Template sugerido casa regime + UF + CNAE · `must` `[fiscal]`

- **Persona:** gráfica no Simples em SP.
- **Aceite:** Dado regime Simples, UF SP e CNAE 1813-0/01 · Quando peço sugestão · Então o 1º template casa os
  três e cada um vem com os valores que aplicaria. Controle positivo: trocar o regime para presumido muda o 1º.
- **Teste:** [`TributacaoTemplateSugestaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoTemplateSugestaoTest.php) — `UC-NFTR-15 · sugestão por regime, UF e CNAE`.
- **Contrato:** US-NFE-TPL-001.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪.

## UC-NFTR-16 · Fontes divergentes não são resolvidas sozinhas · `must` `[fiscal]`

- **Persona:** empresa cuja BrasilAPI diz Simples e a SEFAZ diz outro regime.
- **Aceite:** Dado fontes que discordam do regime · Quando leio · Então o campo volta `divergente` com as opções
  e **sem** valor. Controle positivo: com as fontes concordando, o regime volta preenchido.
- **Teste:** [`EmpresaFiscalLookupTest`](../../../../../Modules/NfeBrasil/Tests/Feature/EmpresaFiscalLookupTest.php) — `UC-NFTR-16 · divergência não é resolvida sozinha`.
- **Contrato:** ADR 0186 (autoridade por campo) · D-SUPORTE.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪.

## UC-NFTR-17 · Aplicar template exige NCM padrão válido e registra quem aplicou · `must` `[fiscal]`

- **Persona:** qualquer empresa aplicando template.
- **Aceite:** Dado `ncm_default` vazio ou `00000000` · Quando aplico · Então 422 e a config não muda. Com NCM
  válido · Então aplica, preserva as regras NCM (UC-NFTR-03) e grava `activity` `template.aplicado` com o autor.
  O NCM que a tela manda no corpo é o que vale (antes da thread 22 a rota o ignorava). Controle positivo:
  re-aplicar o mesmo template continua idempotente.
- **Teste:** [`TributacaoTemplateAplicarTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoTemplateAplicarTest.php) — `UC-NFTR-17 · aplicar exige NCM padrão e loga` e
  `UC-NFTR-17 · a rota aplica o NCM padrão que a tela manda`.
- **Contrato:** auditoria 2026-05 bug #3 · US-NFE-062.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 2 testes. Até 2026-11-24 dizia 🧪.

## UC-NFTR-18 · Sem regime escolhido ou sem NCM válido, a tela não avança e não aplica · `must` `[fiscal]`

- **Persona:** Larissa configurando sozinha.
- **Aceite:** Dado regime divergente não escolhido · Então "Continuar" fica desabilitado no passo 2 · Dado NCM
  vazio, incompleto ou `00000000` · Então desabilitado no passo 3 · Quando completo · Então o passo 4 mostra
  regime, template e NCM, e só ali existe "Aplicar template". Controle positivo: fechar o drawer não grava nada.
- **Teste:** e2e [`nfe-tributacao-onboarding.spec.ts`](../../../../../e2e/nfe-tributacao-onboarding.spec.ts) — `UC-NFTR-18 · onboarding não avança sem regime e NCM`.
  A leitura da empresa é mockada no spec (SEFAZ/BrasilAPI ficam com o UC-NFTR-14/16); o POST de aplicar só é contado.
- **Contrato:** UC-NFTR-14..17 · charter (confirmação explícita) · alvo de forma `TrOnboarding` em
  `prototipo-ui/cowork/Wagner/fiscal-tributacao.jsx` (D-ANCORA).
- **Regressão que defende:** tela que "ajuda" pulando a decisão.
- **Status: 🧪** — veredito da lane `e2e-gate.yml`.

## UC-NFTR-08 · O simulador devolve o mesmo cálculo da emissão e não grava nada · `must` `[fiscal]`

- **Persona:** Eliana conferindo um imposto antes de vender.
- **Aceite:** Dado um produto com NCM, uma regra para ele e a UF de destino · Quando simulo
  (`GET /nfe-brasil/tributacao/simular`) · Então CFOP, nível N1–N4 e valores são **idênticos** ao item que
  a emissão monta para o mesmo contexto (`NfeService::montarItensNfe`, com a UF de origem que o próprio
  `NfeService` resolve), batem com a conta à mão, e nenhuma tabela fiscal ganha ou perde linha.
  Controle positivo: mudar a UF de destino para a da regra N2 muda o nível usado e o valor.
- **Teste:** [`TributacaoSimuladorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoSimuladorTest.php)
  — `UC-NFTR-08 · simulador = emissão e zero escrita`.
- **Contrato:** D-SIM ([W] 2026-10-06) · US-NFE-010 "Preview de cálculo" · charter §Non-Goals (exceção D-SIM).
- **Regressão que defende:** um simulador com cálculo próprio que diverge da nota.
- **Fora daqui:** operação, destinatário e regime não entram — a emissão ainda não os passa ao motor;
  mostrá-los faria a prévia divergir da nota.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-09 · Simular produto de outra empresa é 404, e sem permissão é 403 · `must` `[T0]`

- **Persona:** qualquer tenant.
- **Aceite:** Dado `product_id` de outra empresa · Quando simulo · Então 404 e nada do produto volta
  (nem nome, nem NCM). Sem `nfe.tributacao.manage` · Então 403. Controle positivo: o produto da própria
  empresa simula.
- **Teste:** [`TributacaoSimuladorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoSimuladorTest.php)
  — `UC-NFTR-09 · simulador isolado por tenant e por permissão`.
- **Contrato:** ADR 0093 · `SimularTributacaoRequest::authorize`.
- **Regressão que defende:** endpoint read-only vazando cadastro alheio.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-10 · Sugestão da Jana nunca altera regra nem produto sozinha · `must` `[T0]` `[fiscal]`

- **Persona:** qualquer usuário com a Jana ligada.
- **Aceite:** Dado sugestões geradas · Então `products` e `nfe_fiscal_rules` ficam intactos, e só viram
  sugestão as que apontam para algo da empresa com tipo, risco e NCM válidos (a alíquota que a Jana
  mandar junto é descartada — a IA nunca sugere alíquota). Aceitar **sem** `nfe.tributacao.manage` → 403;
  risco alto sem `confirmou_leitura` → 422; aceitar certo → versão nova da regra pelo caminho normal +
  `activity` com o autor. Controle positivo: descartar não muda o produto e também gera `activity`.
- **Teste:** [`SugestaoFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SugestaoFiscalTest.php) — `UC-NFTR-10 · sugestão nunca aplica sozinha`.
- **Contrato:** D-IA ([W] 2026-10-06) · ADR 0141 · Fiscal/SPEC (rejeição é receita determinística por cStat).
- **Regressão que defende:** IA mudando a tributação sem dono.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-11 · A Jana só lê o produto da própria empresa, sem preço, cliente ou CNPJ · `must` `[T0]`

- **Persona:** —
- **Aceite:** Dado a tool fiscal da Jana · Quando monta o contexto · Então só há id, nome, descrição,
  unidade, categoria, NCM e regras do **business do construtor**; nenhum campo de preço, custo, cliente
  ou CNPJ. Controle positivo: a tool da outra empresa vê o produto dela.
- **Teste:** [`ProdutoFiscalToolTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ProdutoFiscalToolTest.php)
  — `UC-NFTR-11 · tool fiscal só lê o próprio tenant e sem PII`.
- **Contrato:** ADR 0093 · ADR 0141 (`business_id` pelo construtor).
- **Regressão que defende:** vazamento entre empresas via prompt.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-12 · Aceitar ou descartar sugestão de outra empresa é 404 · `must` `[T0]`

- **Persona:** qualquer tenant.
- **Aceite:** Dado sugestão da empresa A · Quando B aceita ou descarta · Então 404 e nada muda em A.
  Controle positivo: A aceita a própria e o NCM do produto muda.
- **Teste:** [`SugestaoFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SugestaoFiscalTest.php) — `UC-NFTR-12 · sugestão isolada por tenant`.
- **Contrato:** ADR 0093.
- **Regressão que defende:** aceite cruzado mudando cadastro de outra empresa.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-13 · Jana fora do ar não afeta emissão nem cadastro · `must` `[fiscal]`

- **Persona:** dia em que o provedor de IA cai.
- **Aceite:** Dado a Jana indisponível · Quando peço sugestões · Então a resposta diz
  "Sugestões indisponíveis agora." e nada é gravado; salvar regra e calcular imposto funcionam igual.
  Controle positivo: com a Jana de volta, as sugestões reaparecem.
- **Teste:** [`SugestaoFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SugestaoFiscalTest.php) — `UC-NFTR-13 · IA indisponível não bloqueia fiscal`.
- **Contrato:** D-IA (IA é sugestão, nunca caminho crítico).
- **Regressão que defende:** emissão travada porque a IA não respondeu.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-19 · Aceite é por versão e exige permissão própria · `must` `[T0]` `[fiscal]`

- **Persona:** contador com usuário (o link sem conta é a thread 15b).
- **Aceite:** Dado uma regra criada · Então nasce uma revisão `pendente` com o de → para, o autor e a
  origem (manual · csv · jana). Quando o **dono da empresa** (papel `Admin#`) ou quem só tem
  `nfe.tributacao.manage` aceita → 403. Com `nfe.tributacao.aceitar` → grava quem, e-mail, quando e IP,
  e `activity("aceite.registrado")`. Quando a regra aceita é editada · Então a versão nova nasce pendente
  com o de → para e a antiga mantém o aceite. Controle positivo: o lote do Import CSV entra com origem "csv".
- **Teste:** [`AceiteContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/AceiteContadorTest.php) — `UC-NFTR-19 · aceite por versão, permissão própria`.
- **Contrato:** D-CONTADOR · D-SUPORTE. A permissão é checada direto no Spatie (`hasPermissionTo`): o
  `Gate::before` libera o `Admin#` em qualquer `can()`.
- **Regressão que defende:** dono "aceitando" pelo contador; aceite antigo valendo para regra que mudou.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-20 · Pedir ajuste exige comentário e fica registrado · `must` `[fiscal]`

- **Persona:** contador que discorda.
- **Aceite:** Dado item pendente · Quando peço ajuste sem comentário (ou só espaços) → 422. Com comentário →
  "ajuste pedido", o texto aparece na lista da empresa e `activity("aceite.ajuste_pedido")`. Controle
  positivo: depois da correção (versão nova), o item volta pendente.
- **Teste:** [`AceiteContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/AceiteContadorTest.php) — `UC-NFTR-20 · pedir ajuste com comentário`.
- **Contrato:** D-CONTADOR.
- **Regressão que defende:** discordância do contador que se perde no e-mail.
- **Fora daqui:** mostrar o pedido na Saúde fiscal é a thread 14.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-21 · Falta de aceite não bloqueia emissão · `must` `[fiscal]`

- **Persona:** Larissa vendendo com regra ainda não revisada.
- **Aceite:** Dado regra vigente sem aceite · Então o motor calcula normalmente (item de 1.000,00 a 12% → ICMS
  120,00) e a lista de revisões conta a regra em `sem_aceite`. Controle positivo: aceita, `sem_aceite` cai 1
  e o cálculo segue igual.
- **Teste:** [`AceiteContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/AceiteContadorTest.php) — `UC-NFTR-21 · sem aceite emite normal`.
- **Contrato:** D-SUPORTE (bloqueio vira chamado).
- **Regressão que defende:** um gate de aceite parando o balcão.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-22 · Link de revisão só abre com o código do e-mail, expira e serve a um business · `must` `[T0]`

- **Persona:** contador sem conta — e quem recebeu o link encaminhado.
- **Aceite:** Dado a empresa (`nfe.tributacao.manage`) envia o link · Então ele vai ao e-mail do contador,
  assinado, válido por 14 dias e preso ao business. Quando abro · Então só a tela do código, e um código de
  6 dígitos vai ao mesmo e-mail (15 min). Sem o código, o CSV e o aceite dão 403. Código errado 5× → link
  bloqueado (403, nem o código certo abre). Assinatura alterada, business trocado na URL ou mais de 14 dias
  → 403. O código serve uma vez: outra sessão com o mesmo código → recusado; código com mais de 15 min →
  recusado. Liberado, a lista mostra só o business do link; revisão de outro business pelo link → 404, e a
  sessão liberada para um link não serve para outro. Controle positivo: o aceite pelo link grava nome,
  e-mail e CRC do contador do link, sem usuário.
- **Teste:** [`RevisaoContadorLinkTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RevisaoContadorLinkTest.php) — `UC-NFTR-22 · link assinado + código, 14 dias, um business`.
- **Contrato:** D-CONTADOR caminho 1 · US-NFE-009 (link de 14 dias) · ADR 0093.
- **Regressão que defende:** link encaminhado aceitando em nome do contador; link que abre outra empresa.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-23 · A revisão pelo link mostra só regras fiscais, com de → para, e baixa o CSV do Import · `must` `[T0]`

- **Persona:** contador revisando pelo link.
- **Aceite:** Dado versões pendentes · Então cada item mostra NCM/UF ou o nome do produto, se é mercadoria ou serviço, o código do serviço,
  o campo que mudou (de → para), autor, data e origem. Toda consulta das rotas do link fica em regra fiscal, revisão, a proposta da IA enviada a ele (UC-NFTR-112), o próprio link e o nome do
  autor e da empresa — nenhuma lê cliente, venda, preço, custo ou nota. "Baixar regras (CSV)" sai com as 10 colunas do
  Import, só do business do link. Pedir ajuste sem comentário → 422; com comentário → "ajuste pedido".
  Controle positivo: o CSV baixado passa pelo `parse` do Import sem erro.
- **Teste:** [`RevisaoContadorLinkTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RevisaoContadorLinkTest.php) — `UC-NFTR-23 · só regras fiscais, com de → para e CSV do Import`.
- **Contrato:** D-CONTADOR (caminhos 1 e 3) · LGPD minimização · `ImportRegrasCsvService::COLUNAS_OBRIGATORIAS`.
- **Regressão que defende:** página do contador vazando dado de negócio; planilha que não volta pelo Import.
- **Fora daqui:** o cadastro do contador em `/fiscal/config` e o papel "Contador" são a thread 15c.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-24 · A saúde fiscal lista o que vai virar rejeição e o item some ao corrigir · `must` `[fiscal]`

- **Persona:** Larissa / Eliana abrindo a Tributação.
- **Aceite:** Para cada tipo — NCM padrão da empresa ausente ou `00000000` (bloqueante) · certificado
  ausente ou vencido (bloqueante) · certificado a ≤ 30 dias (aviso, com os dias) · produto ativo sem NCM
  válido · produto que já saiu em nota com o NCM padrão (`metadata.itens_ncm_padrao`) e continua sem NCM:
  Dado a fixture que
  provoca · Então aparece com a rota que resolve · Quando corrijo · Então some. Nada de outro business
  aparece, e avaliar não escreve. Controle positivo: NCM padrão válido e certificado longe de vencer não
  geram item.
- **Teste:** [`SaudeFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SaudeFiscalTest.php) — `UC-NFTR-24 · pendência aparece e some ao corrigir` e `UC-NFTR-24 · a tela recebe cada pendência com o link que resolve`.
- **Tela:** card `data-contract="saude-fiscal"` no topo da Index (`_components/SaudeFiscal.tsx`, prop deferida
  `saude`), forma da aba "Saúde fiscal" do `fiscal-tributacao.jsx`. Severidade e contagem vêm do servidor.
- **Contrato:** D-SUPORTE · US-NFE-010 "Filtro Suspeitas" · auditoria 2026-05 bug #3 · `SaudeFiscalService`.
- **Regressão que defende:** o usuário só descobre o problema na rejeição da SEFAZ.
- **Fora daqui:** regra sem cClassTrib (Reforma ligada), versão sem aceite do contador, cliente e emitente sem
  código IBGE, serviço sem código municipal e rejeição cadastral recente ainda não entram.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 2 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-25 · "Pronto pra emitir" = nenhuma pendência bloqueante · `should` `[fiscal]`

- **Persona:** empresa nova configurando.
- **Aceite:** Dado NCM padrão inválido e certificado vencido · Então "não pronto" com 2 bloqueantes ·
  Quando resolvo as duas · Então "pronto". Pendência só de aviso não bloqueia. Controle positivo: empresa
  configurada (NCM válido + certificado) nasce pronta mesmo com produto sem NCM.
- **Teste:** [`SaudeFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SaudeFiscalTest.php) — `UC-NFTR-25 · pronto pra emitir`.
- **Contrato:** UC-TRB-16 · D-SUPORTE · templates L1 (US-NFE-TPL-001).
- **Regressão que defende:** a primeira nota ser o teste da configuração.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-26 · Fechamento do mês: notas fecham e rejeitada pendente vira ação · `must` `[fiscal]`

- **Persona:** contador abrindo o link de revisão (UC-NFTR-22), com o fechamento ligado.
- **Aceite:** Dado o mês com 398 autorizadas, 9 canceladas, 1 denegada e 4 rejeitadas · Então "notas
  fecham" mostra 412 e "rejeitadas pendentes" mostra 4 com a ação "Resolver ou inutilizar a numeração",
  sem bloquear nada (D-REJEITADA). Nota ainda sem resposta da SEFAZ deixa "notas fecham" pendente. Só
  conta notas do business do link. Controle positivo: mês sem rejeitada mostra ok.
- **Teste:** [`FechamentoContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/FechamentoContadorTest.php) — `UC-NFTR-26 · R-FISC-040 · …` (4 casos).
- **Tela:** seção `data-contract="fechamento-contador"` na página do link (`contador/revisao.blade.php`),
  atrás de `NFEBRASIL_FECHAMENTO_CONTADOR` (desligada). Forma da aba "Contador" do `fiscal-tributacao.jsx`.
- **Contrato:** playbook Fiscal thread 28 (R-FISC-040) · D-FECHAMENTO · D-REJEITADA · `FechamentoContadorService`.
- **Regressão que defende:** contador fechando com nota rejeitada esquecida.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 4 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-27 · Sublimite avisa a 90% e a segregação separa a ST · `must` `[fiscal]`

- **Persona:** contador conferindo o PGDAS-D.
- **Aceite:** Dado receita de 12 meses de R$ 3,48 mi · Então "atenção" com 96,7% do sublimite de
  R$ 3,6 mi (LC 123/2006 art. 13-A); exatamente 90% já é atenção, acima do sublimite é pendente. Dado
  item com CSOSN 500 · Então ele sai na linha "Revenda com ST já retida" (art. 18 §4º-A, I), separado da
  revenda e da produção própria (CFOP x101), e a soma das linhas é comparada com a receita do mês no
  Financeiro. Nota autorizada sem XML deixa a segregação em atenção. Controle positivo: receita 1 centavo
  abaixo de 90% mostra ok.
- **Teste:** [`FechamentoContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/FechamentoContadorTest.php) — `UC-NFTR-27 · R-FISC-041 · …` (4 casos).
- **Contrato:** playbook Fiscal thread 28 (R-FISC-041) · LC 123/2006 arts. 13-A e 18 §4º/§4º-A.
- **Regressão que defende:** ICMS pago duas vezes no DAS; estouro de sublimite descoberto tarde.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 4 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-28 · Entrada de outra UF pede classificação para DIFAL · `should` `[fiscal]` · **parcial**

- **Persona:** contador conferindo as compras do mês.
- **Aceite (parcial):** Dado entrada recebida pelo DF-e de outra UF · Então "DIFAL de compra" pede
  classificar (revenda × uso, consumo ou ativo). Só entrada da mesma UF mostra ok. Sem entrada nenhuma no
  mês não mostra ok: avisa conferir se a consulta à SEFAZ está ativa.
- **O que falta para R-FISC-042 inteiro:** o ERP não registra a destinação da entrada, então não separa
  "MG para ativo" de "PR para revenda". Depende da ADR de entrada por XML (thread 11, `proposto`).
- **Teste:** [`FechamentoContadorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/FechamentoContadorTest.php) — `UC-NFTR-28 · R-FISC-042 (parcial) · …`.
- **Contrato:** playbook Fiscal thread 28 (R-FISC-042) · LC 87/1996 · LC 190/2022 · D-ENTRADA.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-29 · Vindo do painel de produto, o simulador abre com o produto escolhido · `could` `[T0]`

- **Persona:** quem está na lista de produtos, na aba Fiscal do painel, e quer ver como a nota daquele
  produto vai sair.
- **Aceite:** Dado o link "Abrir no módulo Fiscal" do painel de produto (`/nfe-brasil/tributacao?produto={id}#simulador`)
  · Então o simulador já abre com aquele produto escolhido; falta só o valor e a UF de destino.
  Produto de outra empresa, id inválido ou sem o parâmetro: a tela abre como sempre, sem produto e sem erro.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php) — `UC-NFTR-29 · …` (controle positivo com o produto da própria empresa; o do vizinho volta `null`).
- **Contrato:** protótipo do Produto (`prototipo-ui/cowork/Felipe/produto-blade.jsx`, aba `fiscal` do
  `DetalheDrawer`: botão "Abrir no módulo Fiscal", destino `fiscal-modulo` com o produto) + UC-PIDX-25 do
  [`Produto/Index.casos.md`](../../Produto/Index.casos.md). O simulador é o mesmo do UC-NFTR-08: nada é
  gravado, e o valor não é preenchido de antemão (quem simula digita).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-22 a partir do JUnit), 1 teste. Até 2026-11-24 esta linha dizia ⬜ "nasce neste PR", texto do PR que criou o caso (#9450).

---

## Natureza fiscal do item decide a nota (R-NFE-034 · UC-FLX-31)

> **Âncora:** [R-NFE-034](../../../../../memory/requisitos/NfeBrasil/SPEC.md) (*"Natureza decidida pelo
> contador vale para o produto"*) e US-NFE-068 (`done`), com a decisão D-NATUREZA de [W] em 2026-10-06
> (*"o contador, por produto, com fonte registrada; enquanto pendente, emite pelo padrão da UF. A Jana
> nunca decide."*). É o UC-FLX-31 do catálogo de fluxos (*"Serviço gráfico sob encomenda → NFS-e ·
> revenda → NF-e · instalação → NFS-e"*), estado **parcial**: o resto é a
> [US-NFE-069](../../../../../memory/requisitos/NfeBrasil/SPEC.md) (`todo`, bloqueada pela NFS-e real
> da US-NFE-060). Código conferido, não usado como fonte: `NaturezaFiscalService` (`marcarPendente`,
> `decidir`) e `NfeService::recusarItensDeServico`.
>
> **Por que mora nesta tela:** a pendência aparece no card de saúde fiscal desta tela (UC-NFTR-24) e a
> decisão exige a mesma permissão dela (`nfe.tributacao.manage`). A tela de decisão ainda não existe
> (R-NFE-034 *"Fora deste item"*): os casos abaixo provam o serviço e a trava da emissão, não um botão.

## UC-NFTR-30 · Natureza a decidir não barra a nota e aparece na saúde fiscal · `must` `[fiscal]`

- **Persona:** Eliana (contadora) / Larissa abrindo a Tributação.
- **Aceite:** **Dado** um banner personalizado marcado como natureza pendente **Quando** a venda com ele
  vai para a NF-e **Então** a nota segue pelo padrão da UF (não é recusada) e a saúde fiscal mostra
  "natureza a decidir" com o id do banner, como **aviso** (não bloqueante). Controle positivo: depois que
  o contador decide, marcar o banner como pendente de novo não desfaz a decisão e ele sai da fila.
- **Teste:** [`NaturezaFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaFiscalTest.php) — `UC-NFTR-30 · UC-NFTR-31 · R-NFE-034 · natureza decidida pelo contador vale para o produto`.
- **Contrato:** R-NFE-034 · D-NATUREZA · `SaudeFiscalService` (`natureza_a_decidir`).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-31 · Item que o contador decidiu como serviço não sai em NF-e/NFC-e · `must` `[fiscal]`

- **Persona:** faturista emitindo a nota da venda.
- **Aceite:** **Dado** o contador decidiu o banner como "serviço 24.01" com a fonte "Súmula 156 do STJ"
  **Quando** a venda com o banner vai para a NF-e/NFC-e **Então** a nota **inteira** é recusada dizendo
  "emita NFS-e" — não sai sem o item, porque o total da nota é o total da venda. A decisão fica gravada
  com autor, data, fonte e o item da LC 116 (`24.01`). Controle positivo: o mesmo banner decidido como
  **mercadoria** (fonte "SEFAZ-SP Consulta 10406/2016") emite normalmente, e o código de serviço `24.01`
  enviado junto é descartado.
- **Teste:** [`NaturezaFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaFiscalTest.php) — os 2 casos (`UC-NFTR-30 · UC-NFTR-31 · …` e `UC-NFTR-31 · UC-NFTR-32 · …`).
- **Contrato:** R-NFE-034 · Súmula 156 do STJ · REGRA MESTRE de valor (a nota não sai com total
  diferente da venda).
- **Fora daqui:** dividir a venda em NF-e + NFS-e é a US-NFE-069 (backlog abaixo).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 2 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-32 · A natureza do produto se decide com fonte, por quem gere a tributação da empresa, e só de produto da própria empresa; o contador aprova · `must` `[T0]` `[fiscal]`

- **Persona:** qualquer fluxo que tente gravar a natureza — inclusive a Jana.
- **Aceite:** **Quando** quem decide não tem `nfe.tributacao.manage`, ou tem a permissão mas é de outra
  empresa **Então** recusa ("Só o contador"). Fonte em branco, serviço sem item da LC 116 no formato
  `00.00` ou natureza que não seja mercadoria/serviço também recusam — e nada é gravado. Produto de outra
  empresa não recebe decisão nem pendência ("não encontrado nesta empresa").
- **Teste:** [`NaturezaFiscalTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaFiscalTest.php) — `UC-NFTR-31 · UC-NFTR-32 · R-NFE-034 · só o contador decide: …` (tenant fictício 98 e cliente 99, ADR 0358).
- **Contrato:** D-NATUREZA (a Jana só marca pendente) · ADR 0093.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## CST/CFOP incoerente: avisa, não bloqueia (Sabor Brasil, 2026-11-04)

> Pedido [F] 2026-11-04: *"Não vamos passar por cima de nenhuma regra fiscal. O Ricardo vai poder
> emitir com CST e CFOP que está emitindo (ele sabe que não é recomendável, mas faz para não perder o
> cliente), mas o sistema vai avisar que está errado."* Nada aqui recusa: a regra salva e a nota sai.
> Combinações pelo Ajuste SINIEF 07/2005 (CFOP), tabela B (CST/CSOSN) e Convênio ICMS 142/2018 (CEST).

## UC-NFTR-40 · Combinação incoerente de CFOP, CST/CSOSN e regime gera aviso · `must` `[fiscal]`

- **Aceite:** **Dado** CFOP 5401 com CST 60, ou 5405 com CST 10, ou 5102 com CSOSN 500, ou Regime
  Normal com CSOSN, ou item com ST sem CEST, ou empresa marcada como substituta saindo com 5405/500
  **Quando** a combinação é avaliada **Então** volta um aviso que diz o esperado; 5401+CST 10,
  5401+CSOSN 201, 5405+CSOSN 500 e 5102+CSOSN 102 não avisam.
- **Teste:** [`CoerenciaFiscalAvisoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/CoerenciaFiscalAvisoTest.php) — `UC-NFTR-40 …`.
- **Contrato:** `CoerenciaFiscalDoItem::avisos`. Ao salvar regra ou configuração padrão o aviso vai no
  `flash.info` (toast) e a gravação acontece igual.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-41 · A nota guarda o aviso por item · `must` `[fiscal]`

- **Aceite:** **Dado** a empresa do Simples marcada como substituta, um item com 5405/CSOSN 500 sem CEST e
  outro com 5401/CSOSN 201 com CEST **Quando** a nota é montada **Então** `metadata.avisos_fiscais` tem
  só o primeiro item, com 2 avisos (substituta + CEST); a nota não é recusada.
- **Teste:** [`CoerenciaFiscalAvisoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/CoerenciaFiscalAvisoTest.php) — `UC-NFTR-41 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-42 · CEST de produto de outra empresa não é lido · `must` `[T0]`

- **Aceite:** **Dado** um item cujo produto é de outra empresa **Quando** os avisos são calculados **Então**
  o CEST dele não é lido e o item conta como sem CEST.
- **Teste:** [`CoerenciaFiscalAvisoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/CoerenciaFiscalAvisoTest.php) — `UC-NFTR-42 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-43 · A Saúde fiscal lista os produtos que saíram com aviso · `should` `[fiscal]`

- **Aceite:** **Dado** uma nota dos últimos 30 dias com aviso no item do produto P **Quando** a Saúde fiscal é
  avaliada **Então** aparece "Produtos que saíram em nota com CST/CFOP incoerente" com P, como aviso
  (não bloqueante).
- **Teste:** [`CoerenciaFiscalAvisoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/CoerenciaFiscalAvisoTest.php) — `UC-NFTR-43 …`.
- **Contrato:** `SaudeFiscalService` (`emitido_com_cst_cfop_incoerente`).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-44 · A conferência da natureza repete a do protótipo aprovado · `must` `[fiscal]`

- **Aceite:** **Dado** a natureza vazia do protótipo (`vazia()`) com CFOP 5102/6102 **Quando** conferida **Então**
  não há erro; **e** devolução sem nota referenciada, CFOP de saída com 1º dígito trocado de destino, 5405/6404
  sem CST 60 (ou CSOSN 500) e nome igual a outra ativa são **erro**, com o texto da tela.
- **Teste:** [`ConferenciaNaturezaServiceTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ConferenciaNaturezaServiceTest.php) — `UC-NFTR-44 …`.
- **Contrato:** `ConferenciaNaturezaService::conferir` (porte de `validar()` de `prototipo-ui/cowork/Felipe/Configuracao de Tributos.html`). ⚠️ Regras sem revisão fiscal (RUNBOOK-tributacao §Naturezas).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 3 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-45 · Com a flag desligada a seção de naturezas não existe · `must` `[T0]`

- **Aceite:** **Dado** `useV2NfeNaturezas` desligada para a empresa **Quando** listo ou salvo natureza **Então** 404 e nada é gravado.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-45 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-46 · Salvar natureza grava a forma da tela; erro de conferência não grava · `must` `[fiscal]`

- **Aceite:** **Dado** uma devolução sem nota referenciada **Quando** salvo **Então** 422 com os alertas e nada
  gravado; **Dado** uma natureza sem erro chamada "Bonificacao" **Quando** salvo **Então** 201, `slug`
  `tela-bonificacao` (nunca o `bonificacao` que a emissão procura), `regra_geral` nula e os tributos em `config_tela`.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-46 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-47 · Natureza que o cálculo já usa não é editada pela tela antes da onda 4 · `must` `[fiscal]`

- **Aceite:** **Dado** uma operação com `regra_geral` (vinda do CSV) **Quando** tento editá-la pela tela **Então** 409 e a linha fica idêntica.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-47 …`.
- **Contrato:** `NfeOperacaoFiscal::editavelPelaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-48 · Natureza de outra empresa não aparece nem é editada · `must` `[T0]`

- **Aceite:** **Dado** uma natureza da empresa 99 **Quando** a empresa 98 lista ou edita **Então** ela não aparece e a edição dá 404.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-48 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-49 · A tela confere a natureza no servidor, sem gravar · `must` `[fiscal]`

- **Aceite:** **Dado** uma devolução sem nota referenciada **Quando** a tela pede a conferência **Então** recebe os
  alertas e nada é gravado; com a flag desligada, 404.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-49 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-50 · A página só mostra a seção de naturezas com a flag ligada · `must` `[T0]`

- **Aceite:** **Dado** `useV2NfeNaturezas` desligada **Quando** abro `/nfe-brasil/tributacao` **Então** `naturezasLiberado`
  é `false`; ligada, `true`.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-50 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-51 · A lista mostra a situação, e a natureza do cálculo abre só para leitura · `must`

- **Aceite:** **Dado** a Venda padrão, uma natureza com 1 pendência e uma inativa **Quando** a seção abre **Então**
  aparecem "Usada no cálculo" e "1 pendência", a inativa só no filtro Inativas, e a Venda abre "Só leitura", sem salvar.
- **Teste:** [`nfe-naturezas-lista.test.tsx`](../../../../../tests/js/nfe-naturezas-lista.test.tsx) — `UC-NFTR-51 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml`.

## UC-NFTR-52 · O salvar trava enquanto a conferência do servidor apontar erro · `must` `[fiscal]`

- **Aceite:** **Dado** a conferência devolvendo 1 erro **Quando** edito a natureza **Então** o botão diz "1 erro para
  salvar" e fica desabilitado, e a conferência foi pedida ao servidor.
- **Teste:** [`nfe-naturezas-lista.test.tsx`](../../../../../tests/js/nfe-naturezas-lista.test.tsx) — `UC-NFTR-52 …` (mutação: sem a trava, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml`.

## UC-NFTR-53 · O motor calcula pela natureza da tela: ICMS pela UF, PIS/COFINS do regime, IBS/CBS do ano · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza da tela (Presumido, ICMS pela UF, interna de SC 17%) **Quando** calculo um item de 1.000,00 de SC para SC em 2026 **Então** CFOP 5102, ICMS 170,00, PIS 6,50, COFINS 30,00, IBS 1,00, CBS 9,00.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-53 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-54 · Fora do estado: 12% da tabela, 4% para importado (Resolução SF 13/2012) · `must` `[fiscal]`

- **Aceite:** **Dado** a mesma natureza e a interestadual SC→PR de 12% **Quando** o produto é nacional (origem 0) ou importado sem similar (6) **Então** ICMS 120,00; importado (1) ou nacional com conteúdo importado acima de 40% (3) **Então** 40,00; dentro do estado o importado segue com a interna.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-54 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-55 · Alíquota fixa, redução de base e CST sem ICMS próprio · `must` `[fiscal]`

- **Aceite:** **Dado** ICMS fixo de 18% **Então** 180,00; CST 20 com 40% de redução **Então** base 600,00 e ICMS 102,00; CST 41 **Então** ICMS 0.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-55 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-56 · IPI e MVA "da regra do NCM"; PIS/COFINS do Lucro Real · `must` `[fiscal]`

- **Aceite:** **Dado** a regra por NCM com IPI 5% e MVA 40% e a empresa no Lucro Real **Então** IPI 50,00, PIS 16,50, COFINS 76,00 e a MVA da ST é a da regra.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-56 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-57 · Sem fonte do número, o motor recusa com o motivo · `must` `[fiscal]`

- **Aceite:** **Dado** interna da UF não cadastrada, IPI "da regra do NCM" sem regra, IBS/CBS pelo padrão num ano sem padrão, ou ICMS "da nota de origem" fora da devolução **Então** a nota é recusada com o motivo; nunca sai com zero.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-57 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-58 · Operação com regra geral segue a regra geral · `must` `[fiscal]`

- **Aceite:** **Dado** uma operação com `regra_geral` (vinda do CSV) e também `config_tela` **Então** vale a regra geral, como antes da onda 4.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-58 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-59 · A natureza da tela não cai na venda padrão · `must` `[fiscal]`

- **Aceite:** **Dado** `calcularNaOperacao` com uma natureza da tela **Então** vale o cálculo da natureza (ICMS 120,00, não os 170,00 da venda), e a recusa sobe em vez de virar cálculo de venda.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-59 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-60 · A emissão aceita só natureza da tela, ativa, de saída e normal · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza da tela de saída normal **Então** a NF-e de venda aceita; **Dado** natureza de outra empresa, NFC-e, venda de bonificação, natureza sem configuração da tela, inativa, de entrada, de finalidade não normal ou que pede nota referenciada **Então** a emissão recusa com o motivo.
- **Teste:** [`NaturezaLancamentoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaLancamentoTest.php) — `UC-NFTR-60 …`.
- **Contrato:** `NfeService::naturezaDoLancamento`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-61 · A natureza escolhida chega ao cálculo só com a flag ligada · `must` `[T0]`

- **Aceite:** **Dado** `useV2NfeNaturezas` desligada **Quando** a emissão recebe `operacao_id` **Então** o campo é ignorado; ligada, a natureza chega ao `NfeService`; a recusa da natureza volta como 422 `natureza_invalida`.
- **Teste:** [`NaturezaLancamentoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaLancamentoTest.php) — `UC-NFTR-61 …`.
- **Contrato:** `NfeEmissaoController::emitir`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-62 · A lista do lançamento traz só as naturezas que a emissão aceita · `must` `[T0]`

- **Aceite:** **Dado** naturezas inativa, de entrada, de devolução, sem configuração da tela e de outra empresa **Quando** listo as naturezas do lançamento **Então** só aparece a que a emissão aceita; flag desligada, 404.
- **Teste:** [`NaturezaLancamentoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaLancamentoTest.php) — `UC-NFTR-62 …`.
- **Contrato:** `NaturezaOperacaoController::paraLancamento`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-63 · Sem a flag, o painel fiscal da venda segue como antes · `must` `[fiscal]`

- **Aceite:** **Dado** a lista de naturezas do lançamento respondendo 404 (flag desligada) **Quando** abro o painel fiscal da venda e emito a NF-e **Então** o seletor de natureza não aparece e o POST sai só com `{ modelo: '55' }`.
- **Teste:** [`nfe-natureza-lancamento.test.tsx`](../../../../../tests/js/nfe-natureza-lancamento.test.tsx) — `UC-NFTR-63 …`.
- **Contrato:** `Sells/_components/FiscalSection` + `NaturezaLancamentoSelect`.
- **Status: 🧪** — veredito do job `Frontend / Vite build` (passo de Vitest).

## UC-NFTR-64 · A natureza escolhida vai só no POST da NF-e · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza disponível para o lançamento **Quando** escolho a natureza e emito a NF-e e depois a NFC-e **Então** a NF-e sai com `operacao_id` da natureza e a NFC-e sai sem ele.
- **Teste:** [`nfe-natureza-lancamento.test.tsx`](../../../../../tests/js/nfe-natureza-lancamento.test.tsx) — `UC-NFTR-64 …`.
- **Contrato:** `Sells/_components/FiscalSection` + `VdNfeEmitModal` (mesmo seletor no passo 3).
- **Status: 🧪** — veredito do job `Frontend / Vite build` (passo de Vitest).

## UC-NFTR-65 · IBS/CBS "pelo padrão do ano" vêm da configuração: 2027 calcula e 2028 recusa até a CBS ter alíquota · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza com IBS/CBS pelo padrão do ano **Quando** a nota é de 2027 **Então** calcula IBS 0,05% do estado e 0,05% do município e CBS 10,4%, sobre a base sem ICMS, PIS e COFINS; **Quando** é de 2028 **Então** recusa citando a resolução do Senado; **Dado** um ano fora da tabela **Então** recusa dizendo que o ano não tem padrão; alíquota fixa igual ao padrão de 2026 acompanha o ano; 2026 segue 0,1% e 0,9% sobre a base cheia.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-65 …`.
- **Contrato:** `config('nfebrasil.ibs_cbs_por_ano')` + `IbsCbsDoItem::doAno` (LC 214/2025, transição).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-66 · O IPI da natureza vai ao XML e soma no total da nota · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza com IPI ligado e CST tributado (50) **Quando** a NF-e é montada **Então** o item leva o grupo IPI com cEnq, base, alíquota e valor, e o IPI entra no vIPI e no vNF (1.000 + 100 = 1.100); **Dado** CST não tributado (53) **Então** o grupo sai sem valor (IPINT); **Dado** CST isento (52) **Então** o motor não calcula IPI mesmo com alíquota na regra do NCM; **Dado** item que não é de natureza da tela **Então** nenhum grupo IPI e vIPI 0,00, como antes.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) e [`IpiNaturezaXmlTest`](../../../../../Modules/NfeBrasil/Tests/Feature/IpiNaturezaXmlTest.php) — `UC-NFTR-66 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela` (CST e cEnq do IPI) + `NfeService::montarItensNfe`/`adicionarItem` (grupo IPI, vIPI, vNF).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 4 testes. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-67 · "Tirar o ICMS da base" do PIS/COFINS vale no cálculo e no XML · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza com "tirar o ICMS da base" ligado no PIS e na COFINS **Quando** a nota tem ICMS próprio de 120 sobre 1.000 **Então** a base do PIS/COFINS é 880 (PIS 5,72 e COFINS 26,40 no Presumido) e o XML leva essa base; **Dado** a opção desligada **Então** a base é o valor cheio (6,50 e 30,00); **Dado** CST sem ICMS próprio **Então** não há o que tirar.
- **Teste:** [`NaturezaTelaMotorTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php) — `UC-NFTR-67 …`.
- **Contrato:** `MotorTributarioService::aplicarNaturezaTela` (`base_pis`/`base_cofins`) + `NfeService::montarItensNfe` (vBC do PIS/COFINS).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-68 · A lista de naturezas traz o resumo da própria empresa · `must` `[T0]`

- **Aceite:** **Dado** a flag ligada para a empresa da sessão **Quando** a seção pede a lista **Então** vem junto o
  resumo dela (nome, UF de origem pela mesma regra da emissão e IBS/CBS do ano da configuração), nunca o de outra empresa.
- **Teste:** [`NaturezaOperacaoTelaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NaturezaOperacaoTelaTest.php) — `UC-NFTR-68 …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFTR-69 · A lista segue a forma do protótipo: resumo, abas com contagem e coluna Tributos · `must`

- **Aceite:** **Dado** a seção aberta **Quando** a lista carrega **Então** aparece o título "Tributação padrão", a faixa
  com empresa, regime, origem e IBS/CBS do ano, as abas com a contagem de cada filtro e a coluna Tributos com as
  etiquetas da natureza (ICMS, ST, IPI, PIS/COFINS, IBS/CBS). Natureza sem os tributos da tela (a Venda padrão) não
  ganha etiqueta inventada. Fonte de forma: `prototipo-ui/cowork/Felipe/Configuracao de Tributos.html`, `renderLista()`.
- **Teste:** [`nfe-naturezas-lista.test.tsx`](../../../../../tests/js/nfe-naturezas-lista.test.tsx) — `UC-NFTR-69 …` (mutação: sem a contagem nas abas, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml`.

## UC-NFTR-70 · "Como fica no lançamento" mostra o que a natureza põe na nota, por destino · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza criada pela tela **Quando** escolho o destino do cliente **Então** a prévia mostra o
  CFOP do destino com o nome, o CST/CSOSN e de onde vem cada alíquota (interna da UF, interestadual, DAS no Simples,
  PIS/COFINS do regime pelas alíquotas do motor, IBS/CBS do ano da configuração), sem nenhum valor; sem CFOP para o
  destino, avisa em vez de inventar. A Venda padrão e as do CSV ficam de fora da prévia. **Dado** que só elas estão
  ativas **Então** o vazio diz que já são usadas pelo cálculo da nota e não são montadas nesta tela, em vez de "Cadastre
  uma natureza ativa" (há uma ativa na tabela); "Cadastre uma natureza ativa…" fica só para quando nenhuma está ativa.
  Fonte de forma: `prototipo-ui/cowork/Felipe/Configuracao de Tributos.html`, `lancamento(N, d)`.
- **Teste:** [`nfe-naturezas-lancamento.test.tsx`](../../../../../tests/js/nfe-naturezas-lancamento.test.tsx) — `UC-NFTR-70 …` (mutação: PIS do Presumido 0,7% reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento"). Até 2026-11-25 o arquivo não estava em nenhum passo do `ci.yml`.

## UC-NFTR-71 · O editor da natureza segue o protótipo: 7 passos com estado, navegação, revisão e lateral · `must`

- **Aceite:** **Dado** uma natureza aberta no editor **Quando** a conferência do servidor aponta erro num passo **Então**
  a barra mostra os 7 passos (Natureza · CFOP · ICMS · IPI · PIS e COFINS · IBS e CBS · Revisão) com o estado de cada um
  e "1 pendência" no passo do erro; "Próximo" avança; a Revisão mostra a prévia do lançamento e a conferência com atalho
  para o passo do erro; a lateral "No lançamento" acompanha a natureza e o salvar fica travado com o aviso
  "N pendências nos passos marcados em vermelho". Fonte de forma: `prototipo-ui/cowork/Felipe/Configuracao de
  Tributos.html`, `renderEditor()` e `renderAside()`.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-71 …` (mutação: sem a contagem de pendências na barra, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento"). Até 2026-11-25 o arquivo não estava em nenhum passo do `ci.yml`.

## UC-NFTR-72 · Duplicar abre uma cópia não salva, e salvar a cópia cria uma natureza nova · `must`

- **Aceite:** **Dado** uma natureza salva **Quando** clico em Duplicar **Então** o editor abre "<nome> (cópia)" como
  natureza nova, ainda não salva; "Criar natureza" grava por `POST /naturezas`, sem id, e a original fica como estava.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-72 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento"). Até 2026-11-25 o arquivo não estava em nenhum passo do `ci.yml`.

## Importar nota de referência (protótipo `lerXml()` · `passoNat()` · `painelImport()`)

> Fonte: `prototipo-ui/cowork/Felipe/Configuracao de Tributos.html`, aprovado por [W] em 2026-11-13 (RUNBOOK-tributacao
> §Naturezas). O XML é lido **no navegador**, como no protótipo: o arquivo traz nome e documento do destinatário, e não há
> motivo para mandá-lo ao servidor — a natureza preenchida segue pela mesma conferência do servidor antes de salvar.

## UC-NFTR-73 · A nota de referência preenche os passos pelo 1º item e diz o que fez em cada campo · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza nova e o XML de uma NF-e de venda (`tpNF` 1, `finNFe` 1, CFOP 5102, `ICMS00` a 17%,
  PIS e COFINS iguais ao padrão do Lucro Presumido, sem IPI) **Quando** importo o arquivo **Então** o nome vem do `natOp`,
  o tipo fica Saída e a finalidade Normal; o CFOP dentro do estado fica 5102 e o de outro estado 6102, deduzido e marcado
  para conferir; o ICMS fica "pela UF"; PIS e COFINS ficam no padrão do regime; o passo IPI fica desligado; e cada campo
  aparece como Copiado, Ajustado ou Não encontrado. Item com CFOP ou CST diferente do 1º vira aviso.
- **Teste:** [`nfe-naturezas-importar-xml.test.tsx`](../../../../../tests/js/nfe-naturezas-importar-xml.test.tsx) — `UC-NFTR-73 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar nota de referência na natureza nova"). Até 2026-11-23 o arquivo não estava em nenhum passo do `ci.yml`, então o teste só tinha rodado na máquina de quem o escreveu.

## UC-NFTR-74 · Arquivo que não é o XML de uma NF-e é recusado e a natureza fica como estava · `must`

- **Aceite:** **Dado** um arquivo que não é XML (o PDF do DANFE, por exemplo) ou um XML sem `ide` e `det` **Quando** importo
  **Então** a tela diz o motivo e nenhum campo da natureza muda.
- **Teste:** [`nfe-naturezas-importar-xml.test.tsx`](../../../../../tests/js/nfe-naturezas-importar-xml.test.tsx) — `UC-NFTR-74 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar nota de referência na natureza nova"). Até 2026-11-23 o arquivo não estava em nenhum passo do `ci.yml`, então o teste só tinha rodado na máquina de quem o escreveu.

## UC-NFTR-75 · Devolução escolhida antes mantém a finalidade e converte o CFOP da nota original · `must` `[fiscal]`

- **Aceite:** **Dado** uma natureza nova de saída com finalidade 4 · Devolução e o XML da compra original (`tpNF` 0, CFOP
  1102) **Quando** importo **Então** a finalidade e o tipo continuam os escolhidos, o CFOP vira 5202 e as alíquotas de ICMS
  e PIS/COFINS ficam "da nota de origem"; **Dado** uma devolução de entrada e a venda original (CFOP 5102) **Então** 1202.
  _O protótipo só convertia a entrada; a saída (devolução de compra) ficava com o CFOP de entrada da nota lida, que a
  conferência recusa. A conversão vale para os dois sentidos._
- **Teste:** [`nfe-naturezas-importar-xml.test.tsx`](../../../../../tests/js/nfe-naturezas-importar-xml.test.tsx) — `UC-NFTR-75 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar nota de referência na natureza nova"). Até 2026-11-23 o arquivo não estava em nenhum passo do `ci.yml`, então o teste só tinha rodado na máquina de quem o escreveu.

## UC-NFTR-76 · O XML importado não sai do navegador · `must` `[T0]`

- **Aceite:** **Dado** o XML de uma nota com o nome do destinatário **Quando** importo e a tela confere a natureza **Então**
  nenhuma requisição leva o XML nem o nome do destinatário — o servidor recebe só a natureza; e nenhum valor da nota
  (`vProd`, `vBC`, `vICMS`, totais) é guardado nela. Contrato: LGPD art. 6º III (minimização).
- **Teste:** [`nfe-naturezas-importar-xml.test.tsx`](../../../../../tests/js/nfe-naturezas-importar-xml.test.tsx) — `UC-NFTR-76 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar nota de referência na natureza nova"). Até 2026-11-23 o arquivo não estava em nenhum passo do `ci.yml`, então o teste só tinha rodado na máquina de quem o escreveu.

## UC-NFTR-77 · "Iniciar em branco ou importar" só aparece em natureza nova · `must`

- **Aceite:** **Dado** uma natureza nova **Então** o passo 1 pergunta "Como você quer preencher os tributos?" com
  "Iniciar em branco" (vai ao passo CFOP) e "Importar nota de referência"; depois de importar, os passos preenchidos e ainda
  não abertos mostram "do XML, revisar". **Dado** uma natureza já salva **Então** a pergunta não aparece.
- **Teste:** [`nfe-naturezas-importar-xml.test.tsx`](../../../../../tests/js/nfe-naturezas-importar-xml.test.tsx) — `UC-NFTR-77 …`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar nota de referência na natureza nova"). Até 2026-11-23 o arquivo não estava em nenhum passo do `ci.yml`, então o teste só tinha rodado na máquina de quem o escreveu.

## UC-NFTR-78 · Aplicar modelo pede confirmação antes de mexer na configuração · `must` `[fiscal]`

- **Persona:** quem já tem a tributação configurada e clica num modelo por engano.
- **Aceite:** **Dado** uma empresa com configuração e regras NCM **Quando** clico em "Aplicar template" e cancelo
  a confirmação **Então** nada é enviado ao servidor. **Quando** confirmo **Então** o aviso disse que a configuração
  atual será SUBSTITUÍDA e que as regras NCM existentes (com a contagem) permanecem, e o pedido vai para a rota do
  modelo escolhido. **Dado** uma empresa sem configuração **Então** o aviso fala em criar a configuração inicial,
  sem "SUBSTITUIR".
- **Teste:** [`nfe-tributacao-template-confirmacao.test.tsx`](../../../../../tests/js/nfe-tributacao-template-confirmacao.test.tsx)
  — os três `UC-NFTR-78 …`. Controle por mutação em 2026-11-24: tirando o `return` do `if (!confirm(aviso))`, o
  caso do cancelamento cai (o pedido sai sem o OK).
- **Contrato:** charter §Goals (*"Confirmação destrutiva ao aplicar template se já existe config"*). O que o
  servidor faz ao aplicar é o UC-NFTR-03.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Tributação — aplicar modelo pede confirmação").

## UC-NFTR-79 · Natureza nova trava os passos e o salvar até escolher como preencher · `must`

- **Aceite:** **Dado** uma natureza nova sem escolha **Então** o aviso "Dê um nome à natureza." da conferência já aparece
  no passo 1; os passos 2 a 7 e "Próximo: CFOP" ficam travados; a lateral diz "Escolha começar em branco ou importar uma
  nota." e "Criar natureza" fica travado. **Quando** escolho "Importar nota de referência" **Então** o botão vira
  "Revisar passo a passo" e só destrava depois de ler o XML; ele leva ao passo CFOP. Fonte:
  `prototipo-ui/cowork/Felipe/Configuracao de Tributos.html`, `travado()`, `podeProx` e `renderAside()`.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-79 …` (mutação: `travado` sempre falso, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento").

## UC-NFTR-80 · Sem ICMS próprio, o passo ICMS não mostra "Entra na base do ICMS" · `must`

- **Aceite:** **Dado** uma natureza cujo CST/CSOSN não tem ICMS próprio (CSOSN 102 do Simples, CST 40, 41, 60…) **Quando**
  abro o passo ICMS **Então** o grupo "Entra na base do ICMS" não aparece; **Dado** CST 00 no Presumido **Então** aparece.
  Só esconde os campos: o que está gravado na natureza não muda. Fonte: protótipo, `painel('icms')` com `semIcmsProprio()`.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-80 …` (mutação: grupo sempre visível, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento").

## UC-NFTR-81 · A Revisão tem o salvar também no rodapé do passo · `must`

- **Aceite:** **Dado** o passo 7 · Revisão **Então** o rodapé do passo tem "Criar natureza" (nova) ou "Salvar natureza"
  (salva), com a mesma trava do salvar da lateral, no lugar do "Próximo". Fonte: protótipo, `renderEditor()`, `nav`.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-81 …` (mutação: sem o botão no rodapé, reprova).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento").

## UC-NFTR-82 · Até 1080px a lateral "No lançamento" fica abaixo do passo · `should`

- **Aceite:** **Dado** a tela com 1080px ou menos (1024px, por exemplo) **Então** a lateral "No lançamento" vai para baixo
  do passo, em uma coluna; acima de 1080px fica ao lado, com 336px. Fonte: protótipo, `@media (max-width: 1080px)`.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-82 …`.
  Limite: o jsdom não faz layout, então o teste confere a regra de colunas da grade (`min-[1081px]:…`), não a posição
  medida. A regra foi compilada com o Tailwind do projeto em 2026-11-25: `grid-cols-1` na base e
  `minmax(0,1fr) 336px` só em `width >= 1081px`.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Naturezas — editor e prévia do lançamento").

## UC-NFTR-85 · Percentual da natureza digitado com ponto vale o mesmo que com vírgula · `must` `[V0]`

- **Aceite:** **Dado** o passo ICMS com alíquota fixa **Quando** a pessoa digita `18.5` ou `18,5` **Então** a natureza guarda 18,5.
  Antes, `18.5` virava 185: a tela apagava o ponto como se fosse milhar.
- **Teste:** [`nfe-naturezas-editor.test.tsx`](../../../../../tests/js/nfe-naturezas-editor.test.tsx) — `UC-NFTR-85 …`.
- **Status: 🧪**

## UC-NFTR-91 · Em 2027 a nota leva a CBS do ano e o IBS dividido, sobre a base certa · `must` `[fiscal]`

- **Aceite:** **Dado** a regra de um item de 1.000,00 com ICMS 17%, PIS 0,65% e COFINS 3% **Quando** a nota é de 2027 **Então** a base é 793,50, o IBS sai 0,40 do estado e 0,40 do município, a CBS 82,52, e o XML passa no esquema oficial; em 2026 segue base 1.000,00, IBS 1,00 e CBS 9,00.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-91 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-86 · Com redução, a nota leva a alíquota cheia e a redução no grupo próprio · `must` `[fiscal]`

- **Aceite:** **Dado** CST 200 com 60% de redução **Então** pIBSUF, pIBSMun e pCBS levam a alíquota cheia, o gRed leva 60% e a alíquota efetiva, e o valor sai pela efetiva.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-86 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-87 · Imunidade e isenção vão só com o código · `must` `[fiscal]`

- **Aceite:** **Dado** CST 400 ou 410 **Então** o item leva CST e cClassTrib, sem base, alíquota nem valor.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-87 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-88 · Só o padrão de um ano acompanha o ano da nota · `must` `[fiscal]`

- **Aceite:** **Dado** 0,1% e 0,9% digitados em 2026 **Quando** a nota é de 2027 **Então** sai o padrão de 2027; alíquota que não é padrão de ano nenhum fica como digitada; 2028 recusa por falta da CBS.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-88 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-89 · A base tira só o que a nota destaca · `must` `[fiscal]`

- **Aceite:** **Dado** venda a não contribuinte de outro estado **Então** saem ICMS, DIFAL, FCP, PIS e COFINS; **Dado** CST 40 e PIS/COFINS 06 **Então** a base é o valor do item.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-89 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-90 · A devolução repete as duas partes do IBS e a redução · `must` `[fiscal]`

- **Aceite:** **Dado** a nota de origem com redução **Quando** devolvo metade **Então** os valores vão pela metade e as alíquotas não mudam.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-90 …`.
- **Contrato:** `IbsCbsDoItem` + `config('nfebrasil.ibs_cbs_por_ano')`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-96 · Crédito do Simples na nota (CSOSN 101) · `must` `[fiscal]`

- **Aceite:** **Dado** percentual de 2,56 na empresa **Quando** a venda de 1.000,00 com 100,00 de desconto sai com CSOSN 101 **Então** a nota leva 2,56% e crédito de 23,04, válida no esquema oficial; com CSOSN 102 não leva; com 101 e sem percentual, a emissão é recusada e a mensagem diz onde preencher.
- **Teste:** [`SimplesEReformaNaRegraTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php) — `UC-NFTR-96 …`.
- **Contrato:** LC 123/2006, art. 23, §§ 1º e 2º · `MotorTributarioService::comCreditoDoSimples`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-97 · NCM que saiu da tabela oficial · `must` `[T0]` `[fiscal]`

- **Aceite:** **Dado** a tabela do Siscomex carregada (`php artisan fiscal:ncm-atualizar`) **Quando** um produto ativo tem NCM fora dela ou com data para sair em até 60 dias **Então** a saúde fiscal mostra quantos e quais, só da empresa, sem bloquear a emissão nem trocar o NCM. Sem tabela carregada, nada aparece; arquivo cortado ou site fora do ar mantém a anterior.
- **Teste:** [`NcmOficialTest`](../../../../../Modules/NfeBrasil/Tests/Feature/NcmOficialTest.php) — `UC-NFTR-97 …`.
- **Contrato:** `NcmOficial` · a busca semanal só começa depois da primeira carga, feita à mão.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-98 · O preço do item em 2027 · `must` `[fiscal]`

- **Aceite:** **Dado** um item do regime normal com ICMS, PIS e Cofins **Quando** se simula **Então** mostra por quanto vender para sobrar o mesmo depois do imposto, quanto sobra se o cliente pagar o mesmo e a margem pelo custo do cadastro; com redução ou isenção usa a alíquota do item; no Simples e no MEI diz que não muda. Nenhum preço é gravado.
- **Teste:** [`PrecoNaReformaTest`](../../../../../Modules/NfeBrasil/Tests/Feature/PrecoNaReformaTest.php) — `UC-NFTR-98 …`, com a conta à mão ao lado.
- **Contrato:** `PrecoNaReforma` · `ibs_cbs_por_ano`. O crédito de CBS da compra não entra na conta, e a tela diz isso.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-99 · PIS e Cofins param na data certa · `must` `[fiscal]`

- **Aceite:** **Dado** a regra com PIS e Cofins **Então** a nota de 28/02/2027 leva os dois e a de 01/03/2027 sai com CST 08 e zero, e a base do IBS e da CBS deixa de descontar os dois; a regra gravada não muda.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-99 …`.
- **Contrato:** `nfebrasil.pis_cofins_ate`. O código 08 é a escolha até a SEFAZ publicar outra forma.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-100 · A CBS e o IBS destacados não entram no total enquanto a SEFAZ não exige · `must` `[fiscal]`

- **Aceite:** **Dado** a nota de 01/01 a 25/04/2027 **Então** a CBS e o IBS aparecem no grupo próprio, o total da nota, o pagamento e as parcelas ficam no valor da venda, a nota sai sem `vItem` e `vNFTot`, e a venda e o Financeiro não mudam.
- **Teste:** [`IbsCbsDaNota2027Test`](../../../../../Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php) — `UC-NFTR-100 …` (3).
- **Contrato:** comunicado da RFB e do CGIBS de 23/12/2026 (destaque de teste, sem cobrança até 28/02) · NT 2025.002 v1.61: W16-10 (o `vNF` não soma IBS nem CBS), W60-05 e VB01-05 (`vNFTot` e `vItem` exigidos em 29/03/2027 na homologação e 26/04/2027 na produção) e YA03-10 (pagamento menor que o `vNFTot` informado: 865 na NFC-e) · `nfebrasil.vnftot_desde`.
- **Falta antes de 26/04/2027:** a venda fechar com o total que inclui CBS e IBS.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-92 · O MEI sai com o código de regime dele · `must` `[fiscal]`

- **Aceite:** **Dado** o regime MEI na Tributação **Então** a nota leva CRT 4; no Simples segue o 1. O local com regime próprio continua mandando.
- **Teste:** [`SimplesEReformaNaRegraTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php) — `UC-NFTR-92 …`.
- **Contrato:** NT 2024.001 · `NfeService::crtDaNota`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-93 · cClassTrib e CST do IBS e da CBS combinam · `must` `[fiscal]`

- **Aceite:** **Dado** o CST 000 com um cClassTrib que começa com 200 **Então** a conferência da natureza dá erro.
- **Teste:** [`SimplesEReformaNaRegraTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php) — `UC-NFTR-93 …`.
- **Contrato:** NT 2025.002 (os três primeiros dígitos do cClassTrib são o CST) · a mesma regra vale na regra por NCM (UC-NFRF-14).
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-94 · A saúde fiscal aponta a regra sem código da reforma · `must` `[fiscal]`

- **Aceite:** **Dado** regime normal e uma regra vigente sem cClassTrib **Então** aparece o aviso, sem travar a emissão; versão antiga da regra não conta, e no Simples o aviso não existe.
- **Teste:** [`SimplesEReformaNaRegraTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php) — `UC-NFTR-94 …`.
- **Contrato:** `SaudeFiscalService::regrasSemIbsCbs`.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-95 · A saúde fiscal avisa a NFS-e sem a classificação da reforma · `must` `[fiscal]`

- **Aceite:** **Dado** empresa do Simples com NFS-e configurada e sem CST, cClassTrib ou cIndOp **Então** aparece o aviso com a data de 2027; preenchido some; o MEI não recebe.
- **Teste:** [`SimplesEReformaNaRegraTest`](../../../../../Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php) — `UC-NFTR-95 …`.
- **Contrato:** `SaudeFiscalService::nfseSemIbsCbs` · a nota segue o UC-NFSEM-11.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-83 · Ligar/desligar a emissão automática grava quem fez · `must` `[fiscal]`

- **Persona:** quem responde depois por uma nota que saiu (ou não saiu) sozinha. Ligar a emissão
  automática muda o comportamento fiscal da empresa; sem registro, não há como saber quem ligou e quando.
- **Aceite:** **Dado** uma empresa com config **Quando** um usuário com `nfe.tributacao.manage` liga e
  depois desliga o toggle **Então** `activity_log` ganha duas linhas `nfe.tributacao` /
  `auto_emission.toggled`, com o usuário como autor, a config como objeto e `business_id` + `enabled`
  (`true`, depois `false`) nas properties.
- **Teste:** [`TributacaoAuditLogContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoAuditLogContratoTest.php)
  — `UC-NFTR-83 · o toggle de emissão automática grava activity com autor, business_id e o valor`.
- **Contrato:** [US-NFE-062](../../../../../memory/requisitos/NfeBrasil/SPEC.md) (aceite: *"Toda mensagem
  inclui `business_id` em properties"* e *"Pest test valida que `activity_log` recebe entry após mutation"*)
  + charter §Goals (AuditLog em `toggleAutoEmission`, log-name `auto_emission.toggled`).
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-84 · `regras` e `templates` chegam deferidas; `config` vem no render inicial · `must`

- **Persona:** quem abre a tela de tributação com muitas regras. A lista e os templates são as partes
  caras; o primeiro desenho da tela não espera por elas.
- **Aceite:** **Dado** uma empresa com config e uma regra **Quando** abro `/nfe-brasil/tributacao`
  **Então** o primeiro pedido traz `config` e não traz `regras` nem `templates`; o partial reload das props
  deferidas (o que o `<Deferred>` faz) traz as duas, com a regra da empresa e a lista de templates.
- **Teste:** [`TributacaoIndexContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php)
  — `UC-NFTR-84 · regras e templates são deferidas e chegam no partial reload; config é eager`.
- **Contrato:** charter §Constraints (*p95 first-paint < 1500ms*) + Wave 25 D3 (`Inertia::defer` em
  `regras`/`templates`, `<Deferred data="regras|templates">` na tela).
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFTR-101 · Simples em 2027: as duas funções esperam a biblioteca nova da NF-e, e a nota sai como sempre must `[fiscal]`

**Dado** a biblioteca da NF-e sem o leiaute da NT 2026.005 **Então** `simples_2027` e `simples_por_fora` não aparecem, não ligam
e não mudam a nota. A nota com os campos novos vai num PR à parte, com a biblioteca nova, antes de 01/03/2027.

- **Contrato:** Ato Conjunto RFB/CGIBS 7/2026 · NT 2026.005
- **Teste:** `SimplesNaReformaTest` — `UC-NFTR-101 · …`.
- **Status:** 🧪

## UC-NFTR-102 · Simples em 2027: a parte do IBS e da CBS no DAS sai pela faixa, e sem receita não inventa percentual must `[fiscal]`

**Dado** a receita dos 12 meses informada **Então** o percentual é a alíquota efetiva vezes a parte da faixa; acima do sublimite, nenhum.

- **Contrato:** LC 123/2006 com a LC 214/2025, art. 517
- **Teste:** `SimplesNaReformaTest` — `UC-NFTR-102 · …`.
- **Status:** 🧪

## UC-NFTR-103 · Cada mudança de regra aponta os produtos que ela pega, na data que a emissão obedece must `[fiscal]`

**Dado** a data configurada **Então** o aviso muda junto com ela, só com 60 dias de antecedência.

- **Contrato:** `nfebrasil.pis_cofins_ate` · `nfebrasil.vnftot_desde` · tabela NCM do Siscomex
- **Teste:** `MudancasDeRegraTest` — `UC-NFTR-103 · …`.
- **Status:** 🧪

## UC-NFTR-104 · Acima do sublimite a natureza mostra o CST que vai na nota must `[fiscal]`

**Dado** uma natureza salva no Simples, com CSOSN 400 à vista **Quando** a empresa passa do sublimite **Então** a lista mostra a pendência e a
nota por ela é recusada, dizendo para conferir o CST. **Quando** a pessoa escolhe o CST 50 e salva **Então** 1.000,00 sai com CST 50, PIS 49 e
COFINS 49, sem valor. Com o CST 00 a 12%, sai ICMS 120,00 e o PIS e a COFINS continuam no DAS.

- **Contrato:** LC 123/2006, art. 20 · R-NFE-049
- **Teste:** `NaturezaAcimaDoSublimiteTest` · `nfe-naturezas-editor.test.tsx` · `nfe-naturezas-lista.test.tsx`
- **Status:** 🧪

## UC-NFTR-105 · Lojas em regimes diferentes must `[fiscal]`

**Dado** uma empresa do Simples com uma loja em CRT 2 **Então** o editor mostra o CSOSN e o CST, a nota da empresa sai com o CSOSN e a da loja com
o CST conferido. **E** quem cadastra CST em CRT 2 não recebe aviso para usar CSOSN.

- **Contrato:** R-NFE-049 · R-NFE-053
- **Teste:** `NaturezaAcimaDoSublimiteTest` · `nfe-naturezas-editor.test.tsx`
- **Status:** 🧪

## UC-NFTR-106 · A empresa manda a lista de impostos ao contador dela, pela tela must `[T0]` `[fiscal]`

- **Dado** impostos cadastrados, na Tributação ou em Fiscal › Configuração, com o contador cadastrado
- **Quando** toco em Enviar para o contador aprovar
- **Então** o e-mail dele já vem preenchido, a lista inteira vai (inclusive a regra cadastrada antes de a lista existir e a natureza dos produtos), e posso copiar o link, que sozinho não abre nada (UC-NFTR-22). Sem nada cadastrado, a tela diz o que fazer; e-mail que não saiu não vira envio
- **Por quê:** [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador"
- **Teste:** `EnvioAoContadorTest` · `tests/js/tributacao-contador-e-natureza.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-NFTR-107 · A empresa vê a situação de cada envio e manda de novo must

- **Dado** um envio feito
- **Quando** volto à tela
- **Então** leio enviado, aberto, aprovado, ajuste pedido, corrigido, vencido ou bloqueado, com o que fazer em cada um; mandar de novo é um toque. Não há botão de aprovar: o aceite é só do contador (UC-NFTR-19)
- **Por quê:** [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador"
- **Teste:** `EnvioAoContadorTest` · `tributacao-contador-e-natureza`
- **Status:** 🧪 local, 2026-12-31

## UC-NFTR-108 · O ajuste pedido chega à nossa equipe, e a empresa vê que chegou must

- **Dado** o contador pede ajuste, pelo link ou logado
- **Quando** o pedido é gravado
- **Então** abre um chamado com o item e o que ele escreveu, em nome de quem mandou a lista, que acompanha em Meus chamados. Corrigida a regra, a situação vira corrigido e a versão nova entra no próximo envio; a regra que saiu de vigor sai da lista. O chamado sai pela fila: a página do contador continua só em regra e revisão (UC-NFTR-23)
- **Por quê:** [W] 2026-12-31: "Isso deve ser feito pelo próprio cliente e é manda para seu contador"
- **Teste:** `EnvioAoContadorTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFTR-109 · Só quem gere a tributação envia, e cada empresa só vê o que é dela must `[T0]`

- **Dado** duas empresas e um usuário sem `nfe.tributacao.manage`
- **Quando** ele abre ou envia
- **Então** recebe 403, e o quadro não aparece para ele; ninguém vê envio de outra empresa
- **Por quê:** ADR 0093
- **Teste:** `EnvioAoContadorTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFTR-110 · A empresa diz o que é mercadoria e o que é serviço, com a fonte pronta must `[T0]` `[fiscal]`

- **Dado** os produtos da empresa
- **Quando** busco, marco vários e escolho mercadoria ou o serviço pelo nome
- **Então** a escolha é gravada com a fonte escrita pela nossa equipe e entra na lista que o contador aprova; trocar de ideia deixa na lista só o que vale. Produto de outra empresa derruba o lote inteiro. Quem pode e o que é obrigatório continuam os do UC-NFTR-32
- **Por quê:** sem isso não se sabe se a venda sai em NF-e ou em NFS-e. [W] 2026-12-31: "Mais nois já vamos deixar tudo pronto. E dar a lista pro contador acessar e aprovar"
- **Teste:** `EnvioAoContadorTest` · `tributacao-contador-e-natureza`
- **Status:** 🧪 local, 2026-12-31

## UC-NFTR-111 · A IA propõe os impostos dos produtos, e nada muda até o contador aprovar must `[T0]` `[fiscal]`

- **Dado** produtos ativos com NCM, empresa com Jana Pro e a Configuração padrão preenchida
- **Quando** clico em "Configurar com a IA"
- **Então** até 20 NCMs por vez ganham proposta (CFOP, ICMS, PIS, Cofins, IPI, IBS e CBS), com o que muda em relação a hoje; a regra e a nota continuam iguais. A IA só classifica: a alíquota vem da regra de hoje, da tabela do estado, da configuração ou do regime
- **Por quê:** [W] 2027-01-01: "deveria ter um botão para configurar os impostos pela ia PRO, e ser conferido pela contador"
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-112 · O aceite do contador grava a regra, uma vez só must `[T0]` `[fiscal]`

- **Dado** uma proposta na lista do contador
- **Quando** ele aceita, inclusive com clique duplo
- **Então** a regra passa a valer com uma versão só; se a regra do NCM mudou depois da proposta, o aceite é recusado e nada é gravado; pedir ajuste não grava regra e vira chamado
- **Por quê:** proposta aprovada sobre regra que já mudou apagaria a correção de alguém
- **Teste:** `PropostaDeImpostosTest`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-113 · A proposta cobre todas as notas que o sistema tira must `[T0]` `[fiscal]`

- **Dado** uma proposta aberta
- **Quando** eu ou o contador olhamos
- **Então** a venda aparece por tipo de cliente e por alíquota interestadual, calculada pelo código da emissão; devolução, entrada, bonificação, remessas e retornos, importação e as demais operações aparecem com a origem do imposto. Depois do aceite, a venda para outro estado troca CFOP e ICMS (R-NFE-054); regra que não veio da proposta sai como sempre saiu
- **Por quê:** [W] 2027-01-01: "considerar todos os casos que o sistema tira nota de entrada devolução para os clientes da pessoa e tipo de vendas"
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-114 · Na dúvida, a IA pergunta must `[T0]` `[fiscal]`

- **Dado** um NCM em que falta a MVA, a alíquota interna ou a certeza do ICMS-ST
- **Quando** a proposta é montada
- **Então** vira pergunta, sem regra, e o contador só pode responder; resposta da IA fora das opções, alíquota inventada e NCM que não foi perguntado são descartados
- **Por quê:** número fiscal sem fonte não entra em nota
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-115 · Pedir à IA é do Jana Pro e de quem gere a tributação must `[T0]`

- **Dado** empresa sem o plano, usuário sem `nfe.tributacao.manage` ou limite de IA atingido
- **Quando** o pedido chega à rota
- **Então** é recusado na rota (403 ou 429) e a IA não é chamada; sem o plano, a tela mostra onde conhecer
- **Por quê:** o botão escondido não basta
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-116 · A empresa tira uma linha da proposta, e cada empresa só alcança a sua must `[T0]`

- **Dado** uma proposta aberta
- **Quando** tiro a linha
- **Então** ela sai também da lista do contador, e o NCM só volta quando não houver outro para olhar; a vizinha recebe 404; a fila antiga de sugestões não aceita a proposta
- **Por quê:** ADR 0093
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-117 · NCM errado volta para a empresa, e não vai ao contador must

- **Dado** um NCM que não vale na tabela oficial, ou que a IA diz não servir para o produto
- **Quando** abro "Impostos pela IA"
- **Então** ele aparece em "Corrija no cadastro", com o link do produto, fora da lista do contador; o que está fora da tabela oficial nem vai para a IA; ao trocar o NCM, a proposta antiga sai da lista; se digo "O NCM está certo", a dúvida vai ao contador no pedido seguinte
- **Por quê:** o primeiro lote da WR2 mandou 9 de 20 NCMs inválidos como pergunta ao contador ([W] 2027-01-02)
- **Teste:** `PropostaDeImpostosTest` · `tributacao-impostos-pela-ia`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-118 · Produto não identificado não recebe imposto, e a pergunta não se repete must

- **Dado** um produto que a IA não consegue identificar, ou uma dúvida de ICMS-ST que ela já escreveu
- **Quando** peço a proposta
- **Então** o item não identificado é só uma pergunta, sem imposto proposto; e cada assunto (ICMS-ST, PIS e Cofins, reforma) é perguntado uma vez
- **Por quê:** a IA propôs imposto para um óleo que ela mesma disse não identificar ([W] 2027-01-02)
- **Teste:** `PropostaDeImpostosTest`
- **Status:** ⬜ aguarda a lane MySQL do PR

## UC-NFTR-119 · A nota de compra responde se o ICMS-ST já veio retido must `[T0]` `[VALOR]`

- **Dado** notas de fornecedor dos últimos 12 meses com o NCM
- **Quando** a IA fica em dúvida sobre o ICMS-ST
- **Então** o CST ou CSOSN dessas notas responde e o motivo diz quantas notas; se elas discordam entre si ou da IA, vira pergunta; não contam nota cancelada, desconhecida, remessa, de outra empresa, nem a de outro estado sem ST cobrado; quem fabrica continua com a pergunta
- **Por quê:** a resposta já está na nota que a empresa recebeu ([W] 2027-01-02)
- **Teste:** `PropostaDeImpostosTest`
- **Status:** ⬜ aguarda a lane MySQL do PR

## Backlog — sem UC até ganhar teste

> Prosa honesta, sem gate. Vira UC quando ganhar teste que o cite (G-2).

- `[BACKLOG]` **Venda com mercadoria e serviço sai em duas notas: NF-e com as mercadorias, NFS-e com os
  serviços, e a soma das duas fecha o total da venda** (US-NFE-069 · UC-FLX-31). Hoje a NF-e recusa a
  venda inteira (UC-NFTR-31); a divisão não existe.
- `[BACKLOG]` **A NFS-e usa o `codigo_servico` gravado na natureza do produto; o padrão da empresa só vale
  para produto sem natureza decidida** (US-NFE-069). Hoje a NFS-e não lê a natureza.
- `[BACKLOG]` **Item de instalação sai na NFS-e, mesmo numa OS com material** (US-NFE-069 · UC-FLX-27).
- `[BACKLOG]` **Produto com natureza pendente bloqueia o faturamento dividido com mensagem que manda o
  contador decidir** (US-NFE-069). Hoje pendente emite pelo padrão da UF (UC-NFTR-30), que é a regra da
  NF-e sozinha; o bloqueio vale para a divisão.
  - **Errata 2026-11-26 (os quatro itens acima, da US-NFE-069):** feitos no
    [#9727](https://github.com/wagnerra23/oimpresso.com/pull/9727) (mergeado em 2026-10-21), fora desta tela.
    O `SeparacaoNotasDaVenda` (`Modules/NfeBrasil/Services/`) divide a venda em parte mercadoria e parte
    serviço, com as duas somando o `final_total` centavo a centavo; a NF-e emite a parte mercadoria com
    `separada = true` (`NfeService`, docblock "Venda separada") e a NFS-e a parte serviço
    (`NfseController::emitirParaTransaction`). A natureza e o `codigo_servico` vêm de
    `nfe_naturezas_produto`, e a NFS-e manda o código gravado como `lc116`; item de serviço (a instalação
    do caso de teste) vai para a NFS-e mesmo com mercadoria na venda. Natureza pendente fica listada em
    `pendentes`, e as duas emissões recusam com 422 "o contador decide antes de faturar". Os casos são
    UC-FNFSE-06 a 09 em `Fiscal/Nfse.casos.md`, com o `SeparacaoNotasDaVendaContratoTest`. Sem
    `separada`, a NF-e segue recusando item de serviço (UC-NFTR-31).
- `[BACKLOG]` **"Perguntar à Jana" responde com fonte e não altera nada** (playbook Fiscal thread 10, UC-NFTR-10b provisório). Não entrou no PR da 10: é chat livre, e a thread entregou só as sugestões estruturadas. Vira UC com o teste `JanaFiscalPerguntaTest`.

- ~~`[BACKLOG]` `regras` e `templates` são deferidos~~ — virou **UC-NFTR-84** (2026-11-26).
- ~~`[BACKLOG]` AuditLog nas mutações de regra~~ — virou **UC-NFTR-83** (toggle) e, na tela de regra,
  **UC-NFRF-13** (`store`/`update`/`destroy`), os dois em `TributacaoAuditLogContratoTest` (2026-11-26).

---

## Recibo de execução

| Quando | Onde | Resultado |
|---|---|---|
| _pendente_ | lane `PHP / Pest (NfeBrasil · MySQL)` — UC-NFTR-01..05 | a preencher com o run id |
| 2026-10-07 | CT 100 `oimpresso-staging`, worktree isolado do branch da thread 22 (`3055c7e57`, já com o `main`) · `TributacaoIndexContrato` + `TributacaoController` + `EmpresaFiscalLookup` + `TributacaoTemplateSugestao` + `TributacaoTemplateAplicar` | **19 passed · 135 assertions** — UC-NFTR-01..07 e 14..17 verdes. Revalidação que sustenta o `last_run` depois da mudança no `Index.tsx` (drawer da thread 22). UC-NFTR-18 é e2e: veredito da lane `e2e-gate.yml`. |
| _pendente_ | lane `modules-pest` (sqlite) — UC-NFTR-06 | a preencher com o run id |

> ⚠️ **Não foi possível pré-provar no CT 100.** O container `oimpresso-staging` **não tem as tabelas do
> NfeBrasil** (`nfe_business_configs` / `nfe_fiscal_rules` / `nfe_emissoes` ausentes — medido via
> `Schema::hasTable` em 2026-07-27): a suite SKIPa inteira lá. A lane de CI é o único lugar que a executa.
> Ao ler o resultado, conferir a **contagem de testes passados** no JUnit, não só o check verde — suite
> que SKIPa também fica verde (gate mudo, `proibicoes.md` §5 2026-07-27).
>
> **Errata 2026-11-26:** a ausência das tabelas é a medição de 2026-07-27 e foi superada. O CT 100 já
> executou a suíte desta tela em 2026-10-07 (linha do recibo acima: 19 passed, 135 assertions) e, em
> 2026-11-24, a do `RegraForm` (UC-NFRF-01..08 e 11 verdes, nota de `last_run` do `RegraForm.casos.md`;
> lá só o UC-NFRF-09 pulou, por faltar a migração `cst_pis` no container). A regra de conferir a contagem
> de testes passados, e não só o check verde, continua valendo.
>
> Os `Status: 🧪` só sobem pra ✅ quando o manifesto do G-7 (`scripts/casos-test-results.json`) for
> regravado a partir do JUnit — ✅ é afirmação que exige prova.
>
> Em 2026-11-24 os 55 UC desta tela com veredito `pass` no manifesto (gerado em 2026-11-23) subiram
> para ✅, cada um com a origem da prova na própria linha de Status. Continuam 🧪 os 9 sem entrada no
> manifesto (UC-NFTR-18, e2e, e os que ainda não aparecem nele).

## Pedidos de clientes

> Pedidos de clientes registrados com `node scripts/casos-backlog/novo.mjs`. Cada um aparece na
> página "Casos de uso por tela"; quando ganhar teste, vira caso de uso com id e a linha `Pedido de origem`.

- `[BACKLOG]` **Operação que diverge da regra padrão do NCM avisa e pode ser marcada como exceção do cliente** `[T0]` — Dado
  o NCM 07032090 com a regra padrão 5102 + CSOSN 400 e uma operação própria que o manda sair como 5102 + CSOSN
  101, Quando a regra da operação é salva, Então ela grava e avisa que diverge da regra padrão do mesmo NCM,
  dizendo qual é a padrão; E a operação pode ser marcada "exceção do cliente, não aprovada pelo contador", com
  quem marcou e quando; E a nota emitida por ela guarda o aviso por item (UC-NFTR-41), aparece na Saúde fiscal
  (UC-NFTR-43) e no fechamento do mês (UC-NFTR-26). No Delphi, dois tipos de venda criados para clientes
  específicos mandam o alho com CSOSN 101 e 102 no lugar do 400 (estudo 06-sabor-brasil/04-casos-de-uso.md
  §3). Pedido de Sabor Brasil. Falta decisão [W]: qual é a tributação não aprovada: o tempero como
  substituído, o tipo 16, o tipo 18 ou mais de um (pergunta 1 do estudo, para o Ricardo); a [E] olha o desenho
  da marca antes de construir.
  - Pedido: P-258
  - Âncora: UC-NFTR-40 · UC-NFTR-41 · UC-NFTR-43 · UC-NFTR-26
  - Fazer: Estender CoerenciaFiscalDoItem para receber a regra padrão do NCM (sem verificador paralelo), avisar no mesmo ponto do TributacaoController, gravar a marca de exceção com autor e data, e fazer o fechamento do mês ler o aviso. Testes: operação 101 para NCM cuja padrão é 400 avisa; operação igual à padrão não avisa; a marca grava autor e data; tenant 98 × outra empresa.
  - Hoje: miss | Não existe | Emitir assim é possível (regra própria por operação, UC-FNFE-59/60), mas nada compara com a regra padrão do NCM e 5102 + CSOSN 101 ou 102 não avisa (UC-NFTR-40)
  - Clientes: Sabor Brasil
  - Etiquetas: fiscal, miss
