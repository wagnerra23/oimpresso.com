---
module: Producao
purpose: "Camada única de PCP: apontamento de produção por operação, pessoa e tempo, postos com capacidade e custo-hora por empresa, programação e gargalo. Nasceu em 2026-10-15 como esqueleto (ADR 0431); o fundo veio na thread 02 e os cadastros na 03."
migracao_ui: "concluido — telas internas em Inertia; 2 Blade de propósito, fora da migração: a página pública /arte/{token} (sem login; mantida por decisão [W] 2026-10-21) e o PDF da etiqueta da OS"
contains:
  - "DataController — 3 hooks UltimatePOS (pacote superadmin, permissões; sem item de sidebar enquanto não houver tela)"
  - "InstallController — instalação 1-clique (ADR 0024)"
  - "OrdensController + OrdensDeServico — lista geral de Ordens de Serviço em /producao/ordens, só leitura, sobre as 4 fontes de OS (service_orders, repair_job_sheets, comvis_os, pcp_ordens), cada uma atrás do gate do módulo dono; flag useV2OrdensServico (UC-PCOS-01..05, decisão [W] 2026-12-21)"
  - "OrdemDaTarefaService — implementa app/Contracts/Producao/OrdemDaTarefa.php (US-ESS-024): diz quais OS das 4 fontes a pessoa pode ligar a uma tarefa do Essentials, com o gate da lista geral; só leitura, sem valor"
  - "RoteirosController — roteiros por família, até 2 trilhas com junção nomeada (UC-PCV-13, thread 03), e os produtos ligados ao roteiro (US-PCP-026, UC-FLX-07)"
  - "PostosController — postos, máquinas e veículos, com os motivos de pausa e de refugo do posto (UC-PCV-33, E03)"
  - "PostoOperadoresController + OperadoresDoPosto — operadores de cada posto em pcp_posto_operadores (US-PCP-030 · UC-FLX-08): posto com cadastro só aceita um deles como responsável no Liberar e para começar a etapa; posto sem cadastro segue como antes"
  - "FerramentasController — ferramentas com código QR (E03)"
  - "ColaboradorCustoController — custo-hora da pessoa, só com producao.desempenho.ver (E03)"
  - "ApontamentoController — celular do operador (PWA, thread 04): /producao/apontamento, escritas em JSON para a fila offline; a regra mora no ApontamentoOperadorService"
  - "ConsumoMaterialService — material apontado na etapa da OS por item (US-PCP-021 · UC-FLX-37): baixa o estoque do local da venda por uma production_sell por apontamento, custo do lote que saiu, em pcp_consumos; o CustoRealService soma no congelado"
  - "RefugoService — refugo com motivo na etapa da OS por item (US-PCP-027 · UC-FLX-16): quantidade e motivo de refugo do posto em pcp_refugos, material reposto pelo ConsumoMaterialService e, com o papel de qualidade, a OS para Retrabalho pelo SituacaoDaOrdem::reprovar"
  - "ReservaDeInsumoDaOs — reserva o insumo na venda, baixa real na produção (US-PCP-031 · UC-FLX-14): a OS do item sob encomenda reserva o insumo da receita (contrato Fabricacao/InsumosDaReceita do núcleo) em stock_reservations; o apontamento abate, a OS encerrada e a venda cancelada liberam; chave producao_reserva_insumo em common_settings, desligada por padrão"
  - "LoteRastreioController + RastreioDoRolo — rastreio do rolo: em que OS cada fração do lote foi usada e o saldo, JSON só com purchase.view (US-COM-025 · UC-FLX-18); a baixa da OS aceita o rolo escolhido (lote_id)"
  - "OrdemCustoController + PrevisaoCustoDaOrdem — custo da OS aberta: abertura × hoje dos insumos apontados e a previsão pela regra ops da compra (congela | vivo), JSON só com producao.desempenho.ver (US-PCP-022 · UC-FLX-36)"
  - "RelatorioLucroPorOsController + LucroPorOs — relatório Lucro por OS do grupo Gráfica (US-REL-003 · SDD-relatorios-grafica-v1.0): /producao/relatorios/lucro-por-os, Inertia Producao/LucroPorOs/Index, uma linha por OS com receita, material, máquina, pessoa, instalação (horas em posto do setor Instalação, CustoRealService::instalacaoDaOs), custo, lucro e margem; reusa PrevistoRealizadoDaOrdem e CustoRealService; só leitura, pacote + producao.desempenho.ver"
  - "PrevistoRealizadoController + PrevistoRealizadoDaOrdem — previsto × realizado por OS e por venda: custo guardado na linha da venda × custo real congelado, diferença e margem, JSON só com producao.desempenho.ver (US-COMVIS-005 · UC-FLX-15)"
  - "AlocacaoController + AlocacaoDaEtapa — alocador decide quem e quando começa cada etapa pendente (US-PCP-029 · UC-FLX-10): troca responsável e início previsto em pcp_programacoes com histórico em pcp_eventos, e a fila do posto pela ordem do início; JSON só com producao.etapa.mover"
  - "Services/ParadasDaMaquina (contrato app/Contracts/Producao/ParadaDeMaquina) — manutenção marcada segura a máquina: alocar, reprogramar e o roteiro respeitam a parada; quem marca é o painel da gráfica (US-COMVIS-047 · UC-CVPNL-10)"
  - "PrazoDaVendaController + PrazoPelaFila — prazo de entrega da venda/orçamento pela fila dos postos (Σ programações abertas + etapas do roteiro ÷ horas por dia, em dias úteis pelo CalendarioDeProducao: turno da produção, senão expediente do RH; folgas do expediente e feriados do RH da empresa e da loja, pelo contrato CalendarioDaEmpresa do Rh), JSON só leitura com sell.view ou producao.access (US-PCP-028 · UC-FLX-06)"
  - "PrometerPrazoDaVenda — na aprovação (CriarOsDaVendaJob), grava a estimativa em transactions.due_date só quando a venda não tem data e copia a data para pcp_ordens.prazo_prometido (US-PCP-028 · UC-FLX-06)"
  - "HorasDosPostosService — implementa app/Contracts/Producao/HorasDosPostos.php: horas fechadas por posto no mês e troca do custo-hora, para o custeio RKW do Financeiro (US-FIN-070)"
  - "AproveitamentoMidiaController + AproveitamentoDeMidia — simulador de aproveitamento de mídia na bobina (US-PCP-024 · UC-FLX-13): pcp_bobinas (largura útil, margem, giro por mídia), arranjo em faixas com metros, perda e o uma a uma; aceitar grava pcp_arranjos + pcp_arranjo_os (consumo previsto por OS, rateio pela área) e gera o romaneio de cada OS; simular com producao.access, aceitar com o papel producao.liberar, JSON"
  - "Services/ArranjosDaBobinaService (contrato App/Contracts/Producao/ArranjosDaBobina: o arranjo aceito e os metros de cada OS, só leitura — US-COMVIS-086 · UC-CVBOB-02)"
  - "QuadroController + QuadroDaProducao — quadro da produção /producao/quadro (thread 06 · UC-PCV-05): uma OS por cartão na coluna do setor ou da máquina da etapa atual; recebe o Alocar (UC-FLX-10) e o Simular bobina em lote (UC-FLX-13); abre filtrado pela URL (?so=atrasadas|arte, ?agrupar=maquina) e guarda o filtro inteiro na URL (UC-PCV-06, regra em Pages/Producao/_lib/filtro.ts); Inertia com props deferidas, producao.access"
  - "ColunaDoQuadro — o PCP move a OS de coluna à mão no quadro (thread 06 · UC-PCV-07): grava o setor escolhido em pcp_quadro_colunas e o evento os_movida_quadro em pcp_eventos; não muda etapa, apontamento nem situação; a coluna manual some quando a OS tem etapa iniciada ou concluída depois do movimento; POST /producao/quadro/mover, JSON, producao.etapa.mover"
  - "PainelController + PainelDaProducao + ArteDasOrdens — painel da produção /producao/painel (thread 06 · UC-PCV-01..04, 29 · US-PCP-017): indicadores contados pelos cartões do Quadro, alertas com ação, fila de aprovação de arte (pedido mais recente de pcp_aprovacoes_arte), carga das máquinas hoje e eventos de pcp_eventos; só leitura, producao.access; é o destino do item Produção no menu"
  - "LinhaController + LinhaDaProducao — linha do tempo por máquina /producao/linha (thread 07 · UC-PCV-08, 09, 30 · US-PCP-015): blocos do dia com carga contra a capacidade do posto, travas de arte e de Aguardando material, estouro do turno e da entrega prometida, próximo dia útil pelo CalendarioDeProducao e uma sugestão de gargalo; reprogramar é AlocacaoController::reprogramar (PUT etapas/{id}/reprogramar, producao.etapa.mover); Inertia com props deferidas, producao.access"
  - "PessoasController + SemanaDaProducao + DistribuicaoDaSemana + DistribuirSemana — aba Pessoas /producao/pessoas (US-PCP-036 · UC-PCPES-01..06): a semana de cada um, horário e setor em pcp_pessoas, e Distribuir a semana (prévia sem gravar, confirmação com trava, desfazer por lote em pcp_eventos); lê instalações e visitas da Comunicação Visual e a ausência do RH pelo contrato LicencasDaEquipe"
  - "TarefasController — aba Tarefas /producao/tarefas (US-PCP-037 · UC-PCTAR-01..08): o que não é etapa de máquina, com ou sem OS; a tarefa é a do Essentials, lida e mudada só pelo contrato app/Contracts/Tarefas/TarefasDaProducao; producao.access, e cada mudança com a permissão dela"
  - "RomaneioController + RomaneioDeImpressao — romaneio de impressão peça a peça da OS de comunicação visual (US-PCP-023 · UC-FLX-12): pcp_romaneios + pcp_romaneio_linhas, cópia imutável dos itens do orçamento por versão; gerar com o papel producao.liberar, ler com producao.access, JSON"
  - "OrdemMaterialController + FaltaDeMaterialDaOs — OS liberada sem material fica em Aguardando material (US-PCP-032 · D3): falta por insumo da receita (necessário × disponível no local menos reservas de outras OS) e compras a caminho, conferir volta para Na fila; chave producao_aguarda_material da empresa, desligada por padrão; ler com producao.access, conferir com o papel producao.liberar, JSON"
  - "OrdemSituacaoController — ações de tela da OS por item em JSON: Liberar, Refazer e Cancelar item (POST ordens/{id}/liberar|refazer|cancelar); pacote + producao.access na rota, papel do motor FSM (producao.liberar · vendas.gerente) na ação; a Ficha da OS chama"
  - "PropsDaFicha + FichaDaOrdem — Ficha da OS por item no painel lateral do Quadro e da Linha do tempo (?os={id}, decisão [W] no #10850, lote 3): situação, etapas com previsto × apontado e as ações do OrdemSituacaoController; só leitura, pacote + producao.access, OS de outra empresa = 404."
  - "OrdemFichaController — leva /producao/ordens/{id} ao Quadro com a Ficha da OS aberta (UC-PCOSF-10)"
  - "OsDaVendaController + CriarOsDaVenda + MedidasDoItemDaVenda — \"1 OS por produto\" da venda vira OS do PCP (US-SELL-082 · UC-PCROT-10..12): POST /producao/vendas/{id}/criar-os cria uma pcp_ordens por item com o roteiro do produto ou o padrão da empresa (pcp_roteiros.padrao, RoteirosController::padrao) e as medidas do item (sell_line_producao), idempotente; pacote Producao (sem flag desde 2026-12-13), senão caminho=oficina; sell.update, direct_sell.update ou producao.access; JSON"
  - "FecharTurnoCommand — producao:fechar-turno a cada 15 min, fecha o cronômetro esquecido no fim do turno ou na saída do ponto"
  - "Api/AppApontamentoController — apontamento do app das lojas com token (/api/app/producao/*, P8 tela 02, inclui motivos-pausa), sobre o ApontamentoOperadorService"
  - "EtiquetaOsController — PDF A4 da OS com o QR da etiqueta (E05 modelo a4_os; PR 07 propostas-app)"
  - "AprovacaoArteController + AprovacaoArteService — cliente aprova a arte por link (US-COMVIS-NEW-004 · UC-FLX-02): o operador gera o link da prova da OS por item (token, só o sha256 em pcp_aprovacoes_arte, 7 dias, uso único); a página pública /arte/{token} (Blade, sem login, throttle) aprova — conclui a etapa pelo motor — ou recusa com comentário, reabrindo a arte; trava da arte aprovada (UC-PCV-11): trocar o arquivo reabre a aprovação com link novo e a arte vigente segue a última aprovada (ordens/{id}/arte/trocar, ordens/{id}/arte)"
  - "ProducaoDaVendaService — implementa app/Contracts/Producao/ProducaoDaVenda.php (US-SELL-083 · UC-SH-01..05): o painel da produção na gaveta da venda, só leitura — OS da venda e placar pelo OsDaVenda, Entregue travado pela própria guarda OsDaVenda::guardar, prova mais recente de pcp_aprovacoes_arte com a ação do botão (o link é gerado pelo AprovacaoArteController) e material somado de pcp_consumos, sem custo"
  - "Sells/ProducaoDaVendaController (app/Http/Controllers/Sells — núcleo, frente F3 do núcleo da gráfica V3): GET /sells/{id}/producao e /sells/{id}/cartoes-do-gerente, leitura com a permissão de ver a venda; lê a Produção pelo contrato ProducaoDaVenda e o motor da Forja pelo contrato Motor/CartoesDoTrabalho"
  - "Ordem (pcp_ordens) — OS por item que nasce do pedido nos modelos de fluxo; situação no motor FSM pelo ProcessoDaOrdem (ADR 0436)"
  - "SinalDaOrdem — regra 'produção só libera com o sinal pago' (US-PCP-025 · UC-FLX-28): o Liberar recusa abaixo do % mínimo da empresa e o pagamento gravado na venda libera a OS sozinho (liberar_pelo_sinal); só LÊ valor"
  - "CartoesDaOsController — cartões do gerente (motor da Forja) na Ficha da OS, pelo contrato CartoesDoTrabalho (UC-PCOSF-11 · UC-MOTOR-307)"
not_contains:
  - "Rótulo e ordem das etapas da OS da CV → Modules/ComunicacaoVisual (a lista geral de Ordens de Serviço lê `OrdemController::rotulo` e `Os::ETAPAS` do dono, não copia)"
  - "Presença e saída do ponto (o apontamento só LÊ, D-PONTO) → Modules/Ponto"
  - "Parcelas de sinal e saldo do orçamento e o pagamento vindo do retorno do banco → Vendas/Financeiro e PaymentGateway (a Produção só lê o pago da venda)"
excludes:
  - "Dono da OS de Repair, ComunicacaoVisual e OficinaAuto: continua nesses módulos (D-RELACAO, ADR 0431); a OS por item do pedido é da Produção desde a ADR 0436"
  - "Receita e lista de materiais: Manufacturing segue fonte de material"
  - "Encaixe de mídia por algoritmo (versão 2)"
  - "Análise de gargalo por IA (depois da regra simples da V1)"
depends_on: []
owner: wagner
status: em construção
url_prefixes:
  - /producao/* (install 1-clique, os cadastros da thread 03: roteiros, postos, ferramentas, custo-hora, e o PDF da OS com QR em os/{id}/etiqueta, o romaneio de impressão em os/{id}/romaneio e romaneios/{id}, a alocação etapas/{id}/alocacao e a fila postos/{id}/fila, a bobina da mídia em bobinas/{mídia} e o aproveitamento em aproveitamento e aproveitamento/simular, o quadro em quadro, o painel em painel, a linha do tempo em linha e o reprogramar em etapas/{id}/reprogramar — Routes/web.php)
  - /producao/apontamento/* (celular do operador, thread 04)
  - /arte/{token} (página pública da prova para o cliente aprovar, sem login — UC-FLX-02)
  - /producao/lotes/{id}/rastreio (rastreio do rolo, US-COM-025)
---

# Modules/Producao

## Por que existe

O PCP ficou como feature-wish na [ADR 0152](../../decisions/0152-modules-pcp-feature-wish.md)
por falta de piloto. Em 2026-10-15 [W] autorizou a construção e escolheu o nome
([ADR 0431](../../decisions/0431-pcp-sai-do-desejo-modules-producao.md)).

## Fronteira

Produção registra **quem fez qual etapa, em que posto, quando e por quanto tempo**, e usa isso
para programar e medir. Não é dona da OS: Comunicação Visual, Repair e OficinaAuto continuam
criando e fechando a OS; a Produção lê as etapas delas e grava os apontamentos.

## Fronteira com o Manufacturing (medida em 2026-11-05)

Fato medido em `origin/main` `7d997591d7`, com o comando ao lado de cada linha. **Não decide a
unificação**: ela é decisão [W] em aberto (B10 da auditoria de 2026-11-05). O que já foi decidido
fica citado como decisão, e o que o código faz fica separado dela.

| Conceito | Manufacturing | Producao | Como medir |
|---|---|---|---|
| Ordem | `transactions.type = production_purchase`: ordem **sem venda**, criada e editada em Blade (`production/create`, `edit`, `show`), lista em Inertia (`Manufacturing/Index`) | `pcp_ordens`: uma OS **por item da venda**, só a partir de venda de modelo de fluxo (`CriarOsDaVenda`, ADR 0436). Nenhuma ordem sem venda | `git grep -c production_purchase -- Modules/Manufacturing/Http/Controllers/ProductionController.php` → 29 · `git grep -n "view('manufacturing::production" -- Modules/Manufacturing/Http/Controllers/ProductionController.php` |
| Composição | `mfg_recipes` + `mfg_recipe_ingredients` (editor da Fabricação) | lê a receita do Manufacturing pelo contrato do núcleo `app/Contracts/Fabricacao/InsumosDaReceita.php`, implementado em `Modules/Manufacturing/Services/InsumosDaReceitaService.php` (reserva da US-PCP-031 e falta da US-PCP-032) | `grep -n "mfg_recipes" Modules/Manufacturing/Services/InsumosDaReceitaService.php` |
| Composição (núcleo) | — | — | `product_bom` (`app/Domain/Inventory/Models/ProductBom.php`) é lida pelo `BomResolver` no FSM da venda (`app/Domain/Fsm/SideEffects/ReservarEstoque.php`): `git grep -ln product_bom -- app/Domain` |
| Consumo | a ordem `production_purchase` baixa os ingredientes da receita | cada apontamento de material é uma `production_sell` (ref `OS-<id>`), custo do lote que saiu (US-PCP-021) | `grep -n "production_sell" Modules/Producao/Services/ConsumoMaterialService.php` |
| Desperdício | `waste_percent` da receita e `mfg_waste_percent` da linha, somados na ordem | `pcp_refugos` com motivo do posto (US-PCP-027) | `git grep -n waste_percent -- Modules/Manufacturing/Http/Controllers/ProductionController.php` |
| Custo | `ManufacturingUtil::getRecipeTotal` (`Modules/Manufacturing/Utils/ManufacturingUtil.php:233`) | `CustoRealService` (horas apontadas + custo do lote) | — |
| Custo único | — | — | `app/Domain/Producao/CustoDoFabricado.php` atrás de `custo_fabricado.unificado` (`config/custo_fabricado.php`, padrão `false`); nenhum código chama a classe: `git grep -ln CustoDoFabricado -- Modules app` devolve só o próprio arquivo (US-PCP-034) |

**O que já foi decidido e ainda não está no código:**

- **D2** da [proposta Fabricação × Produção](../../decisions/proposals/2026-10-09-fabricacao-vs-producao-decisao-w.md) (aceita por [W] em 2026-10-13): a fonte única da composição é `product_bom`, e `mfg_recipes` passa a ler dela. Hoje há duas fontes consumindo estoque (`mfg_recipes` pelo `InsumosDaReceita` e `product_bom` pelo FSM da venda), e a ADR da Fabricação que a proposta autoriza (§4 e §6) não foi escrita. Por isso o `excludes` acima ("Manufacturing segue fonte de material") descreve o código de hoje, não a decisão.
- **§7 da mesma proposta** (respostas de 2026-10-23): desperdício só na Produção, e a ordem para estoque, sem venda, é criada na Produção. Nenhum dos dois tem código: a ordem sem venda segue sendo a `production_purchase` da Fabricação, e o `waste_percent` segue gravado e somado por ela.

O que a auditoria vê como sobreposição: duas ordens sem ligação entre si, duas fontes de composição, desperdício em dois lugares e dois cálculos de custo. Juntar ou não é a B10.

## Referências

- [SPEC](SPEC.md) · [ROADMAP](ROADMAP.md) · [proposta aceita](ADR-PROPOSAL.md)
- [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
