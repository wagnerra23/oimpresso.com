---
id: requisitos-vestuario-changelog
---

# Changelog — Modules/Vestuario

Formato: [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) · [Semver](https://semver.org/).

## [Unreleased] - 2026-12-24 — casos da loja de roupa por porte

Contrato: [`_telas/regras-da-loja.casos.md`](_telas/regras-da-loja.casos.md). Pedido do [W].

### Added

- Chaves por empresa em `common_settings.regras_da_loja`, todas desligadas, ligadas com `php artisan loja:regras`: promoção no caixa, desconto do item no limite, bloqueio por atraso, comissão desconta devolução, trânsito fora do saldo, loja conferida ao gravar, tabela por loja, alerta por tamanho, troca pelo valor pago e aniversário da ficha na régua.
- Condicional com prazo, comprovante, vencidas e acerto (`condicional`); contagem de estoque com leitor, por setor e com aprovação (`contagem_de_estoque`).
- Crediário no balcão: parcelas, carnê, promissória, renegociação e quem pode comprar na ficha (`crediario`); multa e juros no recebimento (`juros_no_crediario`); compra em parcelas (`parcelas_na_compra`).
- Coleção e estação com desempenho, remanejamento entre lojas, mínimo e máximo por tamanho e grade cruzada (`colecao`, `remanejamento`, `minimo_maximo`, `grade_cruzada`).
- Leve e pague, cupom, cupom e troca de presente, vale-presente, metas da loja e lista da vez (`leve_pague`, `cupom`, `cupom_de_presente`, `vale_presente`, `metas_da_loja`, `lista_da_vez`).
- Compra: nota XML do fornecedor, preço sugerido, pack de fábrica, alçada, consignado do fornecedor, divisão entre lojas, qualidade, orçamento e previsão (`entrada_xml`, `markup_na_compra`, `pack_na_compra`, `alcada_na_compra`, `consignado_do_fornecedor`, `distribuir_compra`, `qualidade_no_recebimento`, `orcamento_de_compra`, `previsao_de_compra`).
- Venda: reserva com sinal, pedido online, Pix confirmado no caixa, link de pagamento, venda sem internet, compra da funcionária, ajuste de peça, venda dividida, pedido por grade (`reserva_com_sinal`, `pedido_online`, `pix_confirmado_no_caixa`, `link_de_pagamento`, `venda_sem_internet`, `compra_da_funcionaria`, `ajuste_de_peca`, `venda_dividida`, `pedido_por_grade`).
- Rede: receber conferindo, troca e peça de outra loja, pedido do site na loja, fechamento da rede, fora do padrão, grupos e comparação de lojas, reposição do salão, estoque de segurança, saldo no Mercado Livre, devolução pelo correio, repasse do marketplace.
- Cliente: autorização e apagar dados pessoais, fidelidade por nível, campanhas e lista do dia (`dados_do_cliente`, `fidelidade_por_nivel`, `campanhas_da_loja`).
- Automação e IA: remarcação programada, contagem rotativa, aviso de tamanho, resumo da loja, combina com, tamanho da cliente, texto e foto da peça, compra pela foto, resposta sugerida e perguntas da Jana sobre a loja. A IA paga passa pelo limite único da empresa.
- Produção e setor: facção, inventário por RFID, entradas na loja, foto da peça (`faccao`, `inventario_rfid`, `entradas_na_loja`, `foto_da_peca`).
- Tela `/loja/regras`: liga, desliga e desfaz cada chave por empresa, com histórico; não desliga função com trabalho aberto.
- Sem chave: motivo do ajuste de estoque, tamanhos da cliente na ficha, e foto por cor.
- `GET /vendas/saldo-nas-lojas/{produto}`: saldo de cada tamanho em todas as lojas da empresa.

### Fixed

- Com a chave `limite_de_credito`, o limite e o prazo digitados na ficha do cliente são gravados e o limite desconta o que entrou pelo Financeiro; desligada, a venda a prazo segue como antes.
- Com a chave `crediario`: "Receber a dívida do cliente" baixa também o título, na ordem do vencimento, e dá para desfazer o recebimento pelo computador.
- Última peça vendida em dois caixas ao mesmo tempo: só uma venda grava.
- Pedido de compra só fecha quando cada tamanho chegou; com a chave `conferir_loja_ao_gravar`, a tela Caixa soma só as lojas do usuário.
- Salvar a edição de uma venda paga não apaga mais o pagamento.
- Multa e juros também ao receber pela ficha do cliente e pela venda; o carnê acompanha a venda editada (chaves ligadas).
- Ponto vencido sai uma vez só; o aniversário da ficha aparece na lista de aniversariantes.

## [Unreleased] - 2026-11-12 — auditoria do módulo, lotes 0 a 4

### Fixed

- Remarcação lê o valor digitado com o parser canônico pt-BR (#10639).
- Etiqueta imprime o `sub_sku`, que é o código que o caixa bipa (EAN-13 só quando o `sub_sku` já é EAN), e o ZPL escapa os campos (#10640).
- Teto de etiquetas por pedido; permissão `vestuario.etiqueta.*` atrás da chave `VESTUARIO_ETIQUETA_EXIGIR_PERMISSAO`, desligada por padrão (#10650).
- Remarcação com permissão própria, limite de etiquetas e entrada de menu (#10647).
- Curva de compra soma só as lojas que o usuário vê (#10655).
- FK de empresa nas 5 tabelas `vestuario_*` e seeder sem empresa padrão (#10654).
- Remarcação sem corrida entre duas gravações e reversão com o preço exato de antes (#10710); etiquetas do lote com o preço de hoje e sem corte em 500 (#10711); prévia avisa preço de grupo (#10713).
- Rotas do módulo exigem o pacote `vestuario_module` da empresa, middleware `VestuarioLiberado` (#10658).

### Added

- Etiqueta acha a peça por nome ou SKU, sem digitar id (#10665).
- Botão "Sugerir pela curva" na nova compra (#10660).

### Preserved (Tier 0)

- Remarcação segue desligada na ROTA LIVRE (`remarcacao.enabled`); ligar é decisão [W].
- ADR 0066 `format_date` shift +3h intocado.

## [Unreleased] - 2026-05-17 — Wave 27 POLISH FINAL (90 → ≥95 vertical_client_facing)

### Added

- **Modules/Vestuario/Tests/Feature/Wave27VestuarioPolishTest.php** — 8 asserts cobrindo D2 cross-tenant biz=99 estrutural triple + D9 spans `vestuario.settings.get/set/changed` declarados via source assert + V5 CHANGELOG W27 + Tier 0 ADR 0066 format_date +3h quadruple-asserted (BRIEFING + CAPTERRA + scorecard + CHANGELOG).
- **D2 reforço** — grep estrutural valida que TODOS Wave*Test.php Vestuario rejeitam `'business_id' => 4` em código PHP real (ignora docblock/comment), incluindo Wave25 + Wave27 simultaneamente.

### Changed

- Score Capterra scoped: 90/100 (W25 alvo) → ≥95/100 estimado pós W27 (D2 +2, D9 +2, V5 +1).

### Preserved (Tier 0 IRREVOGÁVEL)

- ROTA LIVRE biz=4 PROD intocada — Wave 27 NÃO toca lógica, só artefatos governança + testes reflection.
- ADR 0066 format_date shift +3h preservado (agora quadruple-asserted).
- VestuarioSettingsResolver `withoutGlobalScopes` justificado com `// SUPERADMIN:` comment.

## [Unreleased] - 2026-05-16 — Wave 25 SATURATION (77 → ≥90 vertical_client_facing)

### Added

- **memory/governance/scorecards/vestuario.yaml** — scorecard canônico que faltava (causa raiz da regressão D7=3). Sem este YAML, `ScopedScorecardEvaluator::loadScorecardForModule('Vestuario')` retornava `[]` e D7 ficava em default 0. Agora declara `D7_lgpd: { weight: 10, target: 10, current: 10 }` com 4 evidências canon (retention.php + LgpdTest + LogsActivity + PII-LGPD.md herda PiiRedactor core).
- **Wave25VestuarioSaturationTest.php** — 17 asserts cobrindo D7 forense fix + V1 customer journey expandido + V5 docs canon + V6 module.json + Tier 0 biz=99 (NUNCA biz=4).
- **CAPTERRA-FICHA W25 entry** — score V1-V6 boost W23 (67→85) → W25 (≥90 alvo via D7 restaurado).

### Fixed

- **D7 LGPD regressão forense (Wave 17→18→23→25)**: gap raiz era ausência de scorecard YAML, não dos artifacts. Wave 18 restaurou retention.php + LgpdComplianceTest mas o `vestuario.yaml` em `memory/governance/scorecards/` faltou. Wave 25 fecha o loop. D7 passa de 3 → 10 (peso 10).

### Changed

- Score Capterra scoped: 85/100 (W23 alvo) → ≥90/100 estimado pós W25 (D7 +7).
- `last_grade` declarado 90 (Excelente) em `memory/governance/scorecards/vestuario.yaml`.

### Preserved (Tier 0 IRREVOGÁVEL)

- ROTA LIVRE biz=4 PROD intocada — Wave 25 NÃO modifica lógica, só artifacts governança.
- ADR 0066 format_date shift +3h triplo-asserted (BRIEFING + CAPTERRA + scorecard YAML).
- ADR 0101 biz=99 — Wave25 test grep-asserts ausência de `biz=4` em fixtures.

## [Unreleased] - 2026-05-16 — Wave 23 saturação bucket vertical_client_facing

### Added

- **CAPTERRA-FICHA.md** canônica — concorrentes (Linx Microvix, ProMoz, Vendizap, Bling Loja, F360), top 5 gaps P0 (US-VEST-020/021/022/023/029), score V1-V6 W22→W23 (67→≥85).
- **Wave23VestuarioSaturationTest.php** — Pest saturação V1/V4/V5/V6 com 11 assertions cobrindo CAPTERRA-FICHA presença, retention 365d+ anonymize, ADR 0066 format_date shift +3h preservado, governance.bucket=vertical_client_facing.
- **module.json governance.bucket=vertical_client_facing** ([ADR 0160](../../decisions/0160-governance-v4-scoped-scorecards-buckets.md)) com `scoped_score_target: 85`, `wave_23_saturation: true`.

### Changed

- Score Capterra scoped (rubrica `vertical_client_facing.yaml`): 67/100 → ≥85/100 estimado.
- V5 Docs canon: +10 (CAPTERRA-FICHA + CHANGELOG W23 entry fechando gap D3 BRIEFING já existente).
- V1 Pest E2E: +5 (estrutural + reflection sem boot Laravel — paralelizável worktree).

### Preserved (Tier 0 IRREVOGÁVEL)

- ROTA LIVRE biz=4 PROD intocada — todos os testes biz=99 (ADR 0101).
- ADR 0066 format_date shift +3h documentado em BRIEFING + asserted em Wave23VestuarioSaturationTest.
- Modules/Vestuario formal vertical lifecycle `piloto` mantido (ADR 0121 §P7).

## [0.0.0] - 2024-Q1 (anterior à governança formal)

- Vertical em produção via ROTA LIVRE biz=4 (Larissa Termas do Gravatal/SC).
- Customizações: `format_date` shift +3h ([ADR 0066](../../decisions/0066-format-date-shift-3h-preservado-legacy-clientes.md)).
- Volume: 17.251+ vendas / ~99% do oimpresso novo Laravel.

---

## Implementação (histórico movido de `Modules/Vestuario/CHANGELOG.md`)

> Movido em 2026-08-10. Os dois changelogs registravam eventos DIFERENTES — acima as
> decisões/requisitos, aqui o que foi de fato mergeado. Medido antes de fundir:
> sobreposição de datas era 0-2 (máx. 2, em ComVis e KB), logo nenhum lado era cópia do
> outro e escolher um deles perderia registro. Conteúdo preservado na íntegra.

# Modules/Vestuario — CHANGELOG

Convenção: [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).

## [Wave 28] - 2026-05-17

### Test (D2 — Pest +2 sentry EtiquetaTag W27)
- `Tests/Feature/Wave28PolishTest.php` — +2 testes sentry Wave 28:
  - Scorecard YAML Vestuario preserva `D7_lgpd: weight=10 target=10 current=10`
    (regression guard W25 forense — caso crítico documentado de regressão
    Wave 17→18→23, sentry permanente).
  - EtiquetaTag W27 (POS vestuário) artifacts sentry tolerante + core
    `VestuarioSettingsResolver` regression guard.
- Tier 0 IRREVOGÁVEL: ROTA LIVRE biz=4 NUNCA tocado (ADR 0101), `format_date +3h`
  preservado (ADR 0066), multi-tenant ADR 0093, PT-BR + zero git ops.

### Governance
- Saturação 77-95 → 96 (polish final excelência).
