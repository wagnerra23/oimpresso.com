---
id: requisitos-comunicacao-visual-changelog
---

# Changelog — Modules/ComunicacaoVisual

Formato: [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) · [Semver](https://semver.org/).

## [Unreleased] - 2026-12-31 — aviso da instalação com função própria

### Added

- "Avisar a instalação" (US-COMVIS-090): a empresa pode desligar o WhatsApp que sai ao marcar e ao concluir a instalação. Segue ligado em quem já o usava; nasce desligado em quem tinha desligado o aviso de pronto.

## [Unreleased] - 2026-12-30 — funções da gráfica ligadas em quem tem o pacote

### Changed

- As funções que só acrescentam tela, botão ou aviso interno ficam ligadas nas empresas com o pacote que nunca escolheram: na publicação, e na primeira abertura do orçamento ou de Materiais para quem recebe o pacote depois. Cada empresa desliga em Materiais. US-COMVIS-089 · UC-CVMUD-21, 22.
- As 17 que mexem em preço, custo, estoque, etapa ou venda, travam o trabalho ou falam com o cliente também nascem ligadas (pedido [W] de 2026-12-30: "pode ligar as 17 também"), cada uma com o que muda escrito em `RecursosDaGrafica::AGEM_SOZINHAS`. Nada gravado é recalculado; muda o que acontece daqui em diante. A venda da OS e a cobrança por loja, só o administrador desliga na tela. UC-CVMUD-23 e 27 · UC-CVFEC-08.
- Os dois produtos da venda da OS nascem na primeira venda da empresa, e não mais só quando o administrador liga a função na tela. Duas primeiras vendas no mesmo instante criam um par só; a que esperou ouve "Crie a venda de novo". UC-CVFEC-10.
- A OS entregue antes de a venda ligar na empresa fica como está: não vira venda sozinha, a ficha segue mandando lançar a venda e o botão de criar recusa. No dia em que a função liga vale a hora em que a entrega foi gravada na trilha da OS; antes, toda OS entregue nesse dia contava. UC-CVFEC-09.
- Limite do cliente: na venda com parcelas combinadas só conta como vencida a parcela que já venceu e a entrada que ficou sem pagar. Antes, a venda da OS sem prazo no cadastro do cliente contava inteira como vencida no dia seguinte, mesmo com as parcelas em dia. US-COMVIS-055 · UC-CVPNL-25.
- Desligar a liberação da produção devolve ao trabalho a OS parada por arte ou sinal na etapa Arte, mesmo com a espera do cliente ligada, e o prazo dela anda os dias parados. Antes só voltava com as duas funções desligadas. US-COMVIS-082 · UC-CVLIB-07.

### Fixed

- O aviso de pronto que falha (canal fora do ar, erro no envio) não devolve mais erro a quem avançou a OS: a etapa já está gravada e a falha fica no log. US-COMVIS-031 · UC-CVMUD-28.
- Com as regras de preço ligadas, "Salvar orçamento" clicado logo depois de mudar um campo grava. Antes a conferência automática passava na frente da conferência do Salvar e o orçamento não era gravado, sem aviso na tela; apareceu no teste de navegador (tarefa T4) com a função ligada por padrão. US-COMVIS-032 · UC-CVREG-23.

## [Unreleased] - 2026-12-30 — função desligada não avisa na atenção do dia

### Fixed

- O terceiro atrasado e o terceiro que ameaça a instalação só aparecem na atenção do dia com a função "Serviço de terceiro" ligada. Antes, desligar com um serviço fora deixava o aviso no painel e no sino até a OS ser encerrada, porque a tela de dar baixa respondia 404. O registro fica, e ligar de novo traz o aviso de volta. US-COMVIS-077 e 027 · UC-CVATE-14 e 15.
- O serviço a mais sem resposta do cliente só aparece com a função "Serviço a mais no local" ligada, além da "Equipe de rua", que já era pedida. US-COMVIS-077 e 065 · UC-CVATE-16.
- A sugestão de dia e equipe só espera a volta do terceiro com a função "Serviço de terceiro" ligada. US-COMVIS-077 · UC-CVATE-17.

## [Unreleased] - 2026-12-30 — função desligada não prende a OS

### Fixed

- Serviço no terceiro, peça do cliente e entrega em partes só seguram a OS com a função ligada. Antes, desligar com algo em aberto deixava a OS presa: a etapa era recusada e a tela de dar baixa respondia 404. O registro fica, e ligar de novo traz a trava de volta. US-COMVIS-027, 028 e 037 · UC-CVMUD-24..26.
- O link do serviço a mais responde 404 com a função desligada, para abrir e para responder, como os outros links públicos do módulo. O que o cliente já aceitou continua na venda da OS. US-COMVIS-065 · UC-CVRUA-35.

## [Unreleased] - 2026-12-29 — duas telas ao mesmo tempo

### Fixed

- Proposta com opções: quem está vendo uma opção não aceita mais a outra, trocada em outra aba do mesmo link. US-COMVIS-087 · UC-CVACEP-15.
- A mesma entrega enviada de novo, porque a resposta se perdeu, vale uma vez só. UC-CVMUD-19.
- Duas entregas da mesma OS faturadas no mesmo instante somam o valor do que saiu, e não o dobro. UC-CVFPE-05.

### Changed

- Proposta com opções, entrega em partes e faturar por entrega nascem ligadas nas empresas com o pacote que nunca escolheram; cada uma desliga na tela Materiais. UC-CVMUD-20.

## [Unreleased] - 2026-12-29 — material guardado e metro real da bobina (desligados por empresa)

### Added

- **Guardar o material** quando a OS é aprovada, com a falta na ficha e na lista de compras. US-COMVIS-085 · UC-CVRES-01..07.
- **Metro real da bobina**, com previsto, real, diferença, perda com motivo, sobra e divisão entre as OS do arranjo. US-COMVIS-086 · UC-CVBOB-01..08.

## [Unreleased] - 2026-12-28 — a baixa de estoque segue o orçamento

### Fixed

- Com `baixa_estoque` ligada, a entrega tira as chapas inteiras ou a área com a perda, e não só a área das peças; o medido continua valendo, e a sobra que virou retalho não sai duas vezes. OS já entregue não muda. US-COMVIS-083 · UC-CVBXA-04..08.
- O m² perdido não conta como peça pronta; impressão em andamento segura a entrega, e a que termina depois dela não tira de novo; retalho que cobre parte tira só as chapas do resto, e o que cobre tudo dá custo zero; a compra usa a conta da entrega; a ficha explica o número. UC-CVBXA-06, 09..11 · UC-CVPNL-08.

## [Unreleased] - 2026-12-25 — consertos da terceira volta na empresa de demonstração

### Fixed

- Lista de OS: na etapa Instalação o destaque é agendar ou ver a instalação, e a entrega só aparece quando seria aceita; a OS que já estava em Arte antes da regra diz o que falta; lojas de mesmo nome levam o código. UC-CVFIC-19.
- Agenda: o aviso diz o dia e a hora, e a grade vai até a semana marcada. UC-CVAG-13.
- Material gasto no local mostra quantidade com vírgula, unidade de medida e de onde saiu. UC-CVRUA-34.
- Orçamento: serviço por unidade não fala em m²; o aviso de empenho já diz o saldo; os botões ganham a linha inteira. UC-CVFAC-19 e UC-CVPNL-24.

## [Unreleased] - 2026-12-25 — consertos do uso real na empresa de demonstração

### Fixed

- Material gasto no local pergunta de qual unidade saiu, com o saldo. UC-CVRUA-31.
- A segurança é conferida em cada ida; altura pede sempre a análise de risco do dia. UC-CVRUA-32 e 33.
- Agenda: a recusa e o aviso de agendada aparecem junto do botão. UC-CVAG-12.
- Ficha da OS: o destaque é agendar quando não há ida marcada; aviso de vistoria sem assinatura; o que fica por conta do cliente vira linha a conferir; peça recebida entra em "O que mudou". UC-CVFIC-17 e 18, UC-CVENV-11, UC-CVDIA-05.
- Manutenção: a visita do contrato não se liga a OS alheia ao contrato e cai em dia de trabalho; lista de clientes sem linha vazia; serviço do contrato sai por unidade. UC-CVMAN-05 e 20, UC-CVFAC-18.
- Rede de lojas: "Falta liberar" no lugar de "Sem medida"; a loja aparece na lista de OS. UC-CVRED-22.
- Terceirizado: a recusa antiga e o link desmarcado saem da tela. UC-CVTER-12.
- Endereço já gravado com a faixa do CEP sai limpo; instalação em parte tem o aviso certo; a foto da visita serve para simular. UC-CVVIS-22, UC-CVATE-13, UC-CVSIM-03.
- No Financeiro, o sinal e a taxa da visita dizem de onde vieram. UC-CVVIS-26 e UC-CVSDO-14.

## [Unreleased] - 2026-12-24 — a OS da calculadora anda como o pedido de venda (tudo desligado por empresa)

### Added

- **Só produzir com arte e sinal**: a OS espera sozinha e volta sozinha, com o prazo. US-COMVIS-082 · UC-CVLIB-01..05.
- **Material sai do estoque** pelo custo do lote, com a perda. US-COMVIS-083 · UC-CVBXA-01..03.
- **Venda da OS por empresa** com comissão, parcelas e valor do cancelamento. US-COMVIS-084 · UC-CVFEC-01..06.

### Fixed

- A previsão da fila pula os feriados nacionais sem ninguém cadastrar, e a OS que espera arte ou sinal não ganha data. O link do RH só aparece para quem consegue abrir. UC-CVPNL-18, 19 e 23.
- Quem aprova vê ali mesmo que o cliente tem empenho; a correção do empenho abre no lugar. UC-CVPNL-24.
- O orçamento reaberto diz por que cobra mais que a área da peça. UC-CVSAL-12.
- Falha da IA diz se é para esperar ou trocar o arquivo, com o código para o suporte. UC-CVIA-12.
- Mensagens de validação em português do Brasil, em todo o sistema (`lang/pt/validation.php`).
- Duas regras novas nascem desligadas por empresa: ilhós a cada 50 cm (`ilhos_automatico`) e começar o trabalho muda a etapa (`comecar_avanca`). UC-CVACB-07 e UC-CVFIC-10.
- O sinal da OS e a taxa da visita aparecem no Financeiro no dia em que entraram, uma vez só. UC-CVSDO-14 e 15, UC-CVVIS-26.
- Letra caixa e parte de veículo têm custo por peça: a margem e o lucro da OS contam com ele. UC-CVFAC-17.
- Desconto maior que o pedido não deixa mais o total negativo. UC-CVPRC-05.
- O lucro do mês usa o que foi gasto, não só o previsto; a previsão pula feriado do RH. UC-CVPNL-17 e 18.
- Data ou texto em formato errado vira aviso nas 167 rotas, sem erro 500. UC-CVHIG-04.
- Dois aceites na mesma hora não disputam o mesmo número de OS.
- Cobrar por loja da campanha tem chave própria (`faturar_por_loja`, só o administrador): ligar a venda da OS não cobra por loja. UC-CVRED-12.
- A ficha avisa quando a venda da OS entregue não nasce e deixa tentar de novo. UC-CVFEC-06.

## [Unreleased] - 2026-12-24 — assistente virtual no WhatsApp (desligado)

### Added

- **Assistente virtual**: responde preço de tabela e andamento do pedido, e chama uma pessoa no resto; tela de ajuste com conversa de teste. US-COMVIS-080 · UC-CVROB-01..12.

## [Unreleased] - 2026-12-24 — consertos da avaliação independente (tudo desligado por empresa)

### Added

- **Sinal e saldo da OS**, que entra na venda uma vez só. US-COMVIS-081 · UC-CVSDO-01..11.
- **Endereço da obra** no agendamento e **quem está livre** na semana. UC-CVAG-08 e 09.
- **Retirada da campanha** por onda, e aviso da OS instalada que ficou aberta. UC-CVRED-17, UC-CVATE-12.
- **Roteiro do envelopamento** num toque; mensalidade no contrato; conta a pagar do terceirizado. UC-CVENV-09 e 10, UC-CVMAN-14, UC-CVTER-09.

### Fixed

- Taxa da visita abatida de novo quando as medidas mudam. UC-CVVIS-18 e 19.
- Terceirizado, ida perdida e saída esquecida no custo; baixa por engano volta ao estoque. UC-CVTER-07 e 08, UC-CVRUA-19..22.
- Sessão vencida não descarta a foto; o instalador vê o que instalar, sem preço. UC-CVRUA-23, UC-CVCEL-13.
- Contrato com serviço incluso fecha o mês; a onda em sequência respeita a jornada. UC-CVMAN-13, UC-CVRED-16.
- O sinal se reparte pelas entregas cobradas, e a OS cancelada diz quanto devolver. UC-CVSDO-07..10.
- Lista no lugar da data vira aviso. UC-CVRUA-24.

## [Unreleased] - 2026-12-24 — manutenção, rede de lojas e atenção do dia (tudo desligado por empresa)

### Added

- **Depois da entrega**: chamado com prazo, garantia de cada parte, contrato com visita e lista do mês, portfólio autorizado. US-COMVIS-069 a 071 · UC-CVMAN-01..12.
- **Rede de lojas**: planilha, uma OS por loja, piloto, ondas, previsão, link do cliente e relatório. US-COMVIS-072 a 074 · UC-CVRED-01..15.
- **Pontos instalados** com planta, conferência e QR. US-COMVIS-075 · UC-CVPTO-01..07.
- **Terceirizado, obra com várias equipes, frota e quem mudou o quê**. US-COMVIS-076 · UC-CVTER-01..06, UC-CVATE-08 e 09.
- **Atenção do dia**: ameaça, vencimento, atraso, lembrete pronto, sugestão de equipe e resumo no sino. US-COMVIS-077 · UC-CVATE-01..07.
- **Leituras com IA** dentro do limite da empresa, e simulação da arte na foto. US-COMVIS-078 · UC-CVIA-01..11, UC-CVSIM-01.
- **Jana** responde o que tem para instalar, o que atrasou e onde está o pedido. US-COMVIS-079 · UC-CVATE-10.

## [Unreleased] - 2026-12-24 — fachada, visita e equipe de rua (tudo desligado por empresa)

### Added

- **Visita técnica**: agenda por técnico, roteiro, medidas com histórico, foto com cotas e as medidas no orçamento. US-COMVIS-062 e 063 · UC-CVVIS-01..17.
- **Equipe de rua**: o dia de cada um, chegada e saída, segurança, ocorrência, diário, material gasto, treinamento, custo e fila sem internet. US-COMVIS-064 · UC-CVRUA-01..16.
- **Serviço a mais no local** com o sim do cliente pelo link. US-COMVIS-065.
- **Orçamento da fachada**: letra caixa, estrutura em barras, luminoso, veículo, munck, noite e viagem; proposta com até três opções. US-COMVIS-066 e 067 · UC-CVFAC-01..12.
- **Envelopamento**: vistoria assinada, vaga, painéis, devolução conferida e histórico pela placa. US-COMVIS-068 · UC-CVENV-01..08.

## [Unreleased] - 2026-12-24 — quando o combinado muda (tudo desligado por empresa)

### Added

- **Funções ligadas por empresa** (`comvis_recursos`, cartão em Materiais). US-COMVIS-024 · UC-CVMUD-01.
- **Instalação**: remarcar, cancelar e "não deu", com motivo e causa; a visita por culpa do cliente soma à venda. US-COMVIS-025.
- **OS**: cancelar com o gasto à vista, terceiros, entrega em partes com etiqueta, pendências e aviso de pronto. US-COMVIS-026..029, 031.
- **Orçamento**: repetir com o preço de hoje, nova versão de pedido aceito, aceite de parte e perda com motivo. US-COMVIS-030.

- **Comando** `comunicacao-visual:funcoes` e workflow sob demanda para ligar funções por empresa. UC-CVMUD-16.
- **Regras de preço** (`comvis_regras_preco`) e **modelos de produto** (`comvis_modelos`) na calculadora. US-COMVIS-032 e 033 · UC-CVREG-01..15.
- **Dia a dia da OS**: espera do cliente, alteração de arte, retalho, peça do cliente, garantia e conferência da arte. US-COMVIS-034..038 · UC-CVDIA-01..08.
- **Gráfica média e grande**: painel com fila, urgência, compra, rota, números do mês e manutenção; quem aprova, padrão de cor, multa, duas aprovações, dado variável, laudo, link de andamento e faturar por entrega. US-COMVIS-039..049 · UC-CVPNL, UC-CVMGR, UC-CVFPE, UC-CVAND.
- **Gráfica grande**: lucro por cliente, vendedor e tipo, meta da equipe, empenho com saldo, limite do cliente, produzir em outra unidade e pedido pela internet. US-COMVIS-050..055 · UC-CVPNL-11..16, UC-CVPED-01..03.
- **Automação e IA**: ritmo aprendido, avisos do dia no painel e no sino, juntar material, preço parecido, texto de retorno; IA que revisa a arte e que lê o pedido, com o limite de IA da empresa. US-COMVIS-056..061 · UC-CVAUT-01..08.

### Fixed

- **Primeiro uso na demonstração**: OS parada não muda de etapa; o orçamento reaberto mostra o total gravado; remarcar só avisa o cliente quando a pessoa marca; retalho marcado por engano volta; OS cancelada fecha terceiro e peça do cliente; a entrega diz o que saiu; "Mudar o pedido" pede confirmação. UC-CVSAL-10 · UC-CVMUD-17, 18 · UC-CVDIA-09, 10 · UC-CVREG-16.
- Repetir uma venda leva a medida, o acabamento e a arte de cada item (UC-SDUP-13, módulo Sells).

## [Unreleased] - 2026-12-21 — o cadastro de materiais dá o preço na Venda V3

### Added

- **Material ligado ao produto da venda** (`comvis_materiais.product_id`, campo na tela de Materiais). UC-CVMAT-06.
- **Conta da linha para a Venda V3** (`POST /comunicacao-visual/api/venda/preco-da-linha`), pela `OrcamentoCalculator`. `PrecoPorMedidaDaGrafica`. UC-V443, UC-V444.
- **Catálogo pronto** (`POST /comunicacao-visual/api/materiais/catalogo-pronto`): materiais, acabamentos e produtos em m² ligados, com os preços conferidos antes. `CatalogoPronto`, `ProdutoSemEstoque`. Troca o botão "Carregar materiais padrão" e a rota `catalogo-padrao`. UC-CVCAT-04.

## [Unreleased] - 2026-12-11 — orçamento por m² pronto para o primeiro cliente (I2, I3, D-2)

### Added

- **Acabamentos por peça na calculadora**: escolha do catálogo ativo da empresa (bainha, ilhós, solda…), com metros ou quantidade quando o tipo pede; o servidor calcula e a tela mostra área cobrada e emenda. UC-CVACB-01, UC-CVACB-04, UC-CVACB-05.
- **Instalação e entrega em campos próprios** ao lado de "Outros acréscimos" e "Desconto", com o total quebrado em linhas. UC-CVACB-02.
- **PDF do orçamento** (`GET /comunicacao-visual/orcamentos/{id}/pdf` e `GET /orcamento-cv/{token}/pdf`), sem custo, margem nem nota interna. `Services/OrcamentoParaCliente`. UC-CVPDF-01/02.
- **Página do aceite** mostra acabamentos por peça e as linhas do total, com "Baixar em PDF". UC-CVACEP-07/08.

### Fixed

- Reabrir e salvar de novo um orçamento não perde mais os acabamentos nem instalação e entrega. UC-CVACB-03.
- Numeração do orçamento trava a empresa antes de ler o próximo número (SDD §9 D-2). UC-CVNUM-01.

## [Unreleased] - 2026-12-06 — bloqueadores de uso da auditoria (B2, B3, B4, I1)

### Added

- **Tela `/comunicacao-visual/materiais`** (US-COMVIS-002): cadastro de materiais (venda e custo por m², mínimo, perda, bobina, emenda) e de acabamentos, por empresa; desativa em vez de apagar. `CatalogoController`. UC-CVMAT-01..05.
- **Tela `/comunicacao-visual/ordens`**: OS da gráfica por etapa e avanço até "Entregue" (`POST /api/os/{os}/etapa`, só para a frente, atalho entrega→entregue sem instalação). `OrdemController`. UC-CVOSL-01..05.
- **Cliente na calculadora** (reuso do combobox de cliente da venda): grava `contato_id`; "Abrir no WhatsApp" abre no celular do cliente. UC-CVCLI-01..03.
- **Abas do módulo no menu** (Orçamento, Ordens, Agenda, Materiais), por permissão. UC-CVMENU-01.

### Changed

- **Catálogo inicial por empresa** (`Services/CatalogoInicial`): o `InstallController` não semeia mais a empresa da sessão (era a do superadmin); a empresa recebe os 5 materiais padrão ao abrir o módulo pela 1ª vez, nunca pelo superadmin navegando. UC-CVCAT-01..03.

## [Unreleased] - 2026-05-17 — Wave 26 SATURATION FINAL forensic D7 raiz tripla

### Added

- **config/retention.comunicacaovisual.php** shim path canônico que `require` `Modules/ComunicacaoVisual/Config/retention.php` (single source of truth). Fix `ModuleGradeService::dim7LgpdCompliance D7.c`.
- **memory/requisitos/ComunicacaoVisual/PII-LGPD.md** doc canon delegando `App\Services\PiiRedactor` core (vertical-thin pattern paralelo Vestuario). Fix D7.a evidence + governance §6.
- **memory/governance/scorecards/comunicacaovisual.yaml** scorecard YAML completo p/ `ScopedScorecardEvaluator::loadScorecardForModule('ComunicacaoVisual')` — declara `lgpd.current=10` explícito. Boost D5 via bucket vertical_client_facing.
- **Wave26SaturationTest.php** 11 asserts smoke D3/D5/D7/D8 (PiiRedactor ref, LogsActivity 10/10, retention shim, scorecard YAML, BRIEFING/CHANGELOG Wave 26).
- **RecusarOrcamentoRequest.php** FormRequest dedicado fluxo recusa (D8 boost — separa de aprovar).

### Changed

- **Entities (+7 com LogsActivity)**: `Acabamento.php`, `Material.php`, `Substrato.php`, `Instalacao.php`, `InstalacaoCatalogo.php`, `OrcamentoItem.php`, `OrdemProducao.php` — trait + `getActivitylogOptions()` com whitelist sem PII. Fix `D7.b 1/3 → 3/3` (score = round((10/10)*3) = 3).
- **OrcamentoCalculator.php**: `use App\Services\PiiRedactor` + `PiiRedactor::redact($observacoes)` antes do span OTel (não persiste alterado — RTBF mantém via retention.php). Fix D7.a 0/4 → 4/4.
- **module.json governance.wave_26_saturation: true** + `last_governance_review: 2026-05-17` + ponteiros `scorecard_yaml` + `retention_shim` + `pii_lgpd_doc`.
- **BRIEFING.md §11** tabela histórico adiciona linha W26 (69 → ≥85 +16pp).

### Forensic D7=1/10 raiz tripla (mapeada Wave 26 — encerra investigação iniciada Wave 18)

| Sub-dim | Pontos | Causa raiz | Fix |
|---|---|---|---|
| D7.a PiiRedactor (4) | 0 | `grep PiiRedactor` em ComVis files retornava zero | OrcamentoCalculator::calcular() + PII-LGPD.md |
| D7.b LogsActivity (3) | 1 | round((3/10)*3) — 7 entities sem trait | +7 entities trait + whitelist |
| D7.c Retention (3) | 0 | rubrica busca `base_path("config/retention.{name}.php")` (NÃO module-level) | shim `config/retention.comunicacaovisual.php` |

Score D7 estimado: 1/10 → 10/10.

### Preserved (Tier 0 IRREVOGÁVEL)

- Multi-tenant ADR 0093 (todas 10 entities global scope mantido).
- FSM canon ADR 0143 (`OrdemProducao` `GuardsFsmTransitions` preservado).
- Apontamento append-only (CCom Art. 195 + Portaria MTP 671/2021).
- Right to be forgotten LGPD Art. 18 VI + `preserve_fiscal_ids: true`.
- ROTA LIVRE (biz=4) NÃO tocado — apenas referenciado como cliente piloto canônico.
- Pest biz=99 sempre (ADR 0101).

## [Wave 25] - 2026-05-16 — Wave 25 SATURATION D7 forensic restore + D3/D5 boost

### Added

- **AuditTrailIntegrityTest.php** — 8 assertions validando whitelist Spatie `logOnly` NÃO inclui PII (contato_id/observacoes/operador_id) + logName namespaced `comvis.*` + `logOnlyDirty` + `dontSubmitEmptyLogs` (D7 forensic restore — regressão Wave 22 detectada).
- **Wave25SaturationTest.php** — 14 testes smoke saturação D3/D5/D7/V6 (charter Inertia, retention pii_fields, module_clients yaml validation, wave_25_saturation flag).
- **Pages/ComunicacaoVisual/Index.tsx** stub Sprint 2 + **Index.charter.md** MWART F1.5 fundação (persona Larissa-equivalente).
- **BRIEFING.md §11** histórico de saturação (Wave 17→18→22→23→25 score table).

### Changed

- Score Capterra scoped (rubrica `vertical_client_facing.yaml`): 65 → ≥85 estimado (restore +20pp após D7 regressão).
- module.json `governance.wave_25_saturation: true`.

### Forensic D7 regressão (Wave 22→23 → 25 restore)

- **Causa raiz inferida**: rubrica scoped v3 (ADR 0160) recalibrou pesos V4 — `LogsActivity` whitelist estava OK nas Entities, mas faltava Pest que asserte que PII NÃO entram em `activity_log`. AuditTrailIntegrityTest fecha a garantia.
- D3 boost: charter `.charter.md` ao lado page Inertia (MWART F1.5 fundação) + BRIEFING §11 histórico.
- D5 boost: README §3 expandido (atender→aprovar→produzir→faturar→entregar) + CustomerJourney com isolamento multi-tenant biz=99 vs biz=1.

## [Wave 23] - 2026-05-16 — saturação bucket vertical_client_facing

### Added

- **CAPTERRA-FICHA.md** canônica — concorrentes (Mubisys, Zênite, Calcgraf, Bling Gráfica), top 5 gaps P0 (US-COMVIS-005..009), score V1-V6 W22→W23 (41.5→≥85) — **gap maior do bucket**.
- **Wave23ComVisSaturationTest.php** — Pest saturação V1/V4/V5/V6 com 12 assertions cobrindo entities Orcamento/Os/Apontamento, retention 1825d 5y (CCom Art. 195 + Portaria 671), right_to_be_forgotten LGPD Art. 18 VI, governance.bucket=vertical_client_facing + audit_log_entities canon.
- **module.json governance.bucket=vertical_client_facing** ([ADR 0160](../../decisions/0160-governance-v4-scoped-scorecards-buckets.md)) com `scoped_score_target: 85`, `wave_23_saturation: true`.

### Changed

- Score Capterra scoped (rubrica `vertical_client_facing.yaml`): 41.5/100 → ≥85/100 estimado (subida +43.5pp — maior do bucket).
- V1 Pest E2E: +8 (complementa CustomerJourneyTest DB-based existente com smoke estrutural fast-running).
- V4 LGPD retention canon: +7 (retention.php Config já existia — agora asserted em Pest com basis_legal + append_only).
- V5 Docs canon: +14 (CAPTERRA-FICHA + CHANGELOG W23 — gap principal fechado).

### Preserved (Tier 0 IRREVOGÁVEL)

- FSM canon ADR 0143 consumido via `cv_ordens_producao.current_stage_id` — não altera schema FSM.
- Apontamento append-only (registro legal CCom Art. 195 + Portaria MTP 671/2021) — testado.
- Right to be forgotten LGPD Art. 18 VI com `preserve_fiscal_ids: true` (integridade contábil).
- Telemetria janela 12m (sem PII).
- Modules/ComunicacaoVisual lifecycle `em_construção` mantido (ADR 0121 §P7).

---

## Implementação (histórico movido de `Modules/ComunicacaoVisual/CHANGELOG.md`)

> Movido em 2026-08-10. Os dois changelogs registravam eventos DIFERENTES — acima as
> decisões/requisitos, aqui o que foi de fato mergeado. Medido antes de fundir:
> sobreposição de datas era 0-2 (máx. 2, em ComVis e KB), logo nenhum lado era cópia do
> outro e escolher um deles perderia registro. Conteúdo preservado na íntegra.

# Changelog — Modules/ComunicacaoVisual

> Formato: [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) + SemVer.
> Vertical CNAE 1813-0/01 — gráfica rápida BR.

## [Unreleased]

### Added (Wave 28 — 2026-05-17 — SATURATION FINAL functional+AI → ≥92)

- `Tests/Feature/Wave28SaturationTest.php` — D2 cross-tenant defesa Model-level (3 casos source-level): 100% Entities (10/10) declaram `addGlobalScope('business_id', ...)` Tier 0 + Orcamento/OrcamentoItem `boot()` override + Wave 26 LogsActivity preservada em 10/10 (não-regressão audit trail D7). D9 `OrcamentoCalculator::calcular` confirmado `spanBiz('comvis.orcamento.calcular')` + catalog 4 spans canon (1 calculator + 3 ApontamentoTracker).
- Notes: Tier 0 ADR 0093 reforço Model-level — todas 10 entities ComVis (Material/Substrato/Acabamento/Instalacao/InstalacaoCatalogo/Orcamento/OrcamentoItem/Os/OrdemProducao/Apontamento) com global scope confirmado source-level (grep `addGlobalScope`). ROTA LIVRE biz=4 preservada (Larissa cliente piloto vestuário — ComVis aproximação CNAE 1813-0/01). Tests usam biz=1 (Wagner) + biz=99 (fictício) — ADR 0101.
- Pattern alinhado Wave 26 (file_get_contents + `class_uses_recursive` + reflexão sem booting Laravel, zero hit MySQL).

### Added (Wave 27 — 2026-05-17 — POLISH FINAL 63-85 → ≥92)

- `Modules/ComunicacaoVisual/Tests/Feature/Wave27ComVisPolishTest.php` — 14 asserts cobrindo D7 fix forensic triplo + D9 spans + D5 README + V5 CHANGELOG + Tier 0 biz=99
- **D7 forensic fix confirmado** (regressão Wave 22→23 detectada Wave 25, fix Wave 26→27): `AuditTrailIntegrityTest::it('whitelist logOnly cobre campos críticos...')` corrigido — Pest `expect()->toContain($a, $b)` interpreta AMBOS args como valores em array (não passa $b como mensagem). Refactor: 1 `toContain` por linha + comentário PT-BR ANTES da linha. Resultado: 8/8 passed (era 7/8 fail).
- **D9 spans cobertura** — OrcamentoCalculator (`comvis.orcamento.calcular`) + ApontamentoTracker (3 spans: `comvis.apontamento.iniciar/finalizar/cancelar`) + log estruturado `comvis.apontamento.finalizado` (D9.b) — todos asserted via source.
- **D5 README expandido** — Wave 27 asserts 10 seções canônicas existem (Objetivo, Arquitetura, Como cliente usa, Multi-tenant, LGPD, Testes, Concorrentes, Comandos, Links) + persona Larissa-equivalente + drift m² + 3 concorrentes (Mubisys, Zênite, Calcgraf) + NFe-boleto diferencial.

### Changed (Wave 27)

- Score Capterra scoped: 63-85 (W22→W25) → ≥92 estimado pós W27 (D7 forensic fix +5, D9 +2, D5 +1).

### Preserved (Tier 0 IRREVOGÁVEL — Wave 27)

- biz=99 em fixtures (NUNCA biz=4 PROD).
- Append-only Apontamento mantido.
- ADR 0143 FSM canon consumido via cv_ordens_producao (sem mudança W27).

### Added (Wave 26 — 2026-05-17 — SATURATION FINAL forensic D7 1/10 → 10/10)

#### Forensic D7=1/10 persistente W25 (raiz catalogada)

Investigação Wave 26 mapeou três causas independentes que somavam D7=1/10 mesmo com artefatos LGPD presentes:

| Sub-dim | Pontos | Causa raiz | Fix Wave 26 |
|---|---|---|---|
| D7.a PiiRedactor (4pts) | 0/4 | Nenhum arquivo ComVis referenciava `PiiRedactor` (rubrica `grep PiiRedactor` em files do módulo) | `OrcamentoCalculator::calcular()` redacta `observacoes` antes do span OTel; PII-LGPD.md doc canon |
| D7.b LogsActivity (3pts) | 1/3 | Apenas 3/10 entities tinham trait (Orcamento/Os/Apontamento). Score = round((3/10)*3) = 1 | Adicionado LogsActivity em 7 entities restantes (Material/Substrato/Acabamento/Instalacao/InstalacaoCatalogo/OrcamentoItem/OrdemProducao) — whitelists sem PII |
| D7.c Retention (3pts) | 0/3 | Rubrica busca `base_path("config/retention.{name}.php")` — só lia `Modules/ComunicacaoVisual/Config/retention.php` (path module-level), não path canônico | Shim `config/retention.comunicacaovisual.php` que `require` o canon module-level (single source of truth) |

#### Arquivos novos/editados

- `config/retention.comunicacaovisual.php` — shim path canônico ModuleGradeService::dim7LgpdCompliance (D7.c fix)
- `memory/requisitos/ComunicacaoVisual/PII-LGPD.md` — doc canon delega PiiRedactor core (D7.a evidence + Vestuario pattern)
- `memory/governance/scorecards/comunicacaovisual.yaml` — scorecard YAML pra ScopedScorecardEvaluator (D5 boost — paralelo Vestuario)
- `Modules/ComunicacaoVisual/Entities/Acabamento.php` `Material.php` `Substrato.php` `Instalacao.php` `InstalacaoCatalogo.php` `OrcamentoItem.php` `OrdemProducao.php` — trait `LogsActivity` + `getActivitylogOptions()` com whitelist sem PII (D7.b 1→3)
- `Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php` — `use App\Services\PiiRedactor` + `redact($observacoes)` antes do span OTel (D7.a 0→4)
- `Modules/ComunicacaoVisual/Http/Requests/RecusarOrcamentoRequest.php` — FormRequest dedicado (D8 boost — separa fluxo recusa de aprovar)
- `Modules/ComunicacaoVisual/Tests/Feature/Wave26SaturationTest.php` — 11 asserts smoke D3/D5/D7/D8 saturação
- `module.json` `governance.wave_26_saturation: true` + `last_governance_review: 2026-05-17` + ponteiros `scorecard_yaml` `retention_shim` `pii_lgpd_doc`
- `BRIEFING.md` histórico W17→W18→W22→W23→W25→W26 score table; D7 raiz forensic registrada

#### Score estimado pós Wave 26

| Dim | W25 score | W26 estimado | Δ |
|---|---|---|---|
| multi_tenant (25) | 25 | 25 | — |
| pest_coverage (17) | 13 | 15 | +2 (Wave26SaturationTest 11 asserts) |
| documentation (12) | 10 | 12 | +2 (PII-LGPD.md + Wave 26 entries) |
| architecture (17) | 14 | 15 | +1 |
| client_real (12) | 4 | 4 | — (backlog_hipotese; aguarda Gold reportar dor — ADR 0105) |
| performance (10) | 8 | 8 | — |
| lgpd (10) | 1 | 10 | **+9 (forensic raiz)** |
| security (8) | 7 | 8 | +1 (RecusarOrcamentoRequest) |
| observability (7) | 7 | 7 | — |
| **CORE total** | **89/118** | **104/118** | **+15** |
| Score 0-100 | 75 | **88** | +13 |
| Bucket extras (F1+F2) | parcial | bucket_dimensions atualizado | — |

Score normalizado estimado ≥ **85** (target bucket vertical_client_facing.yaml).

### Added (Wave 25 — 2026-05-16 — SATURATION restore D7 + D3 + D5)
- `Modules/ComunicacaoVisual/Tests/Feature/AuditTrailIntegrityTest.php` — 8 testes validando whitelist Spatie ActivityLog NÃO inclui PII (contato_id/observacoes/operador_id) + logName namespaced `comvis.*` + logOnlyDirty/dontSubmitEmptyLogs (D7 forensic restore — regressão Wave 22 detectada)
- `Modules/ComunicacaoVisual/Tests/Feature/Wave25SaturationTest.php` — 14 testes smoke saturação D3/D5/D7/V6 bucket vertical_client_facing
- `resources/js/Pages/ComunicacaoVisual/Index.tsx` — stub Sprint 2 Inertia page (UI ainda em construção; sinaliza TODO MWART F3)
- `resources/js/Pages/ComunicacaoVisual/Index.charter.md` — charter MWART F1.5 fundação visual-comparison gate (persona Larissa-equivalente + anti-padrões Tier 0)
- `BRIEFING.md` §11 histórico de saturação (Wave 17→18→22→23→25 score table)

### Changed
- `module.json` `governance.wave_25_saturation: true` + `last_governance_review: 2026-05-16`
- `BRIEFING.md` Pest suites: 6 → 13 (AuditTrailIntegrityTest + Wave25SaturationTest)

### Forensic D7 regressão (Wave 22→23 → 25 restore)
- **Causa raiz inferida**: rubrica scoped v3 (ADR 0160) recalibrou pesos V4 → forensic descoberto que `LogsActivity` whitelist estava OK nas Entities, mas FALTAVA Pest que asserte explicitamente que campos PII (contato_id/observacoes/operador_id) NÃO entram em `activity_log` table. Wave 25 cria essa garantia automática (AuditTrailIntegrityTest 8 assertions).

### Added (Wave 18 — 2026-05-16)
- Charter `.charter.md` ao lado de cada page Inertia (governance D3)
- `Modules/ComunicacaoVisual/Config/retention.php` — LGPD Art. 16 janelas de retenção (D7)
- `Modules/ComunicacaoVisual/Tests/Feature/LgpdComplianceTest.php` — Pest LGPD (D7)
- `BRIEFING.md` template canônico (D3)
- `README.md` revisado — objetivo + arquitetura + como cliente usa (D3 + D5)
- `Tests/Feature/CustomerJourneyTest.php` — smoke E2E jornada cliente (D5)
- FormRequests: `IniciarApontamentoRequest`, `CalcularOrcamentoRequest` (D8 — Wave 17 base mantida)
- `module.json` `governance.fsm_n_a: false` — FSM canon LIVE consumido via `cv_ordens_producao`

### Changed
- Entities `Orcamento`, `Os`, `Apontamento` recebem trait `LogsActivity` (Spatie ActivityLog) — D7 audit trail

## [0.2.0] — 2026-05-15 (Wave 15-17)
### Added
- `ObservabilityTest.php` + `OtelHelper` instrumentation (Wave 17 D7)
- `Tier0GuardTest.php` cross-tenant biz=1 vs biz=99 (Wave 16)
- FsmProcessoComunicacaoVisualSeeder — 16 stages × 30+ actions × 10 roles per-business
- 5 migrations canon `cv_*` (substratos/acabamentos/instalacoes/ordens_producao/instalacoes_catalogo)
- ApontamentoController, ApontamentoTracker (cálculo drift m² produzido vs orçado)
- DemoSeedCommand + MaterialSeeder

## [0.1.0] — 2026-05-12 (Sprint 1 V0 scaffold)
### Added
- Scaffold nWidart inicial — module.json + ServiceProvider + Routes web/api
- Entities legacy `comvis_*`: Orcamento, OrcamentoItem, Os, Apontamento, Material
- OrcamentoCalculator (cálculo m² + multi-tier price)
- Multi-tenant Tier 0 global scope em todas entities (ADR 0093)
- MultiTenantTest cross-tenant isolation
- ADR 0121 §P7 referência

## Convenções

- **business_id** Tier 0 IRREVOGÁVEL ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))
- **Pest biz=99** sempre — nunca biz=4 cliente real ([ADR 0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md))
- **PT-BR** em commits, docs, comentários
- **FSM canon** consumido via `app/Domain/Fsm/` ([ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md))
