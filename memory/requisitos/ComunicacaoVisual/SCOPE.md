---
module: ComunicacaoVisual
purpose: "Vertical gráfica rápida BR (CNAE 1813-0/01), em construção sem piloto registrado: orçamento por m2 server-authoritative (salvar, aceite do cliente por link, aprovar), OS que nasce do orçamento e entra no quadro do PCP do Modules/Producao, agenda da instalação com aviso ao cliente, pós-cálculo da OS em JSON e o apontamento de plotter na ficha da OS. Faturamento da OS existe e nasce desligado; FSM própria não existe; o catálogo de materiais e acabamentos existe (CatalogoController)."
migracao_ui: "concluido — 0 Blade servido"
contains:
  - "SaldoController"  # Saldo de material da gráfica (declarado depois do #13388)
  - "AppOrcamentoRapidoController (orçamento rápido do app das lojas, /api/app/orcamentos — PR 16 propostas-app)"
  - "ApontamentoController"
  - "DataController"
  - "Http/Middleware/ComunicacaoVisualLiberado (pacote comunicacao_visual_module nas rotas web e API; a página pública do aceite fica fora — UC-CVPAC-01..03)"
  - "InstallController"
  - "OrcamentoController"
  - "OrcamentoArquivoController (arquivos anexados ao orçamento antes de virar OS — /comunicacao-visual/api/orcamentos/{id}/arquivos, UC-FLX-01)"
  - "OsArquivoController (anexar, trocar e retirar arquivo da OS depois de aprovada — /comunicacao-visual/api/os/{os}/arquivos)"
  - "OrcamentoAceiteController (gera o link de aceite do orçamento — POST /comunicacao-visual/api/orcamentos/{id}/link, US-COMVIS-023 · UC-CVACE-01/02)"
  - "Public/OrcamentoAceitePublicoController — página pública SEM login onde o cliente aceita ou pede ajuste do orçamento (/orcamento-cv/{token}, token sha256 de uso único, throttle 30/1, US-COMVIS-023 · UC-CVACEP-01..04)"
  - "ProtocoloInstalacaoPublicoController (Http/Controllers/Public) — link público SEM login do protocolo da instalação concluída, que vai ao cliente (/instalacao-cv/{biz}/{id}/protocolo, URL assinada com validade de 7 dias, throttle 30/1, US-COMVIS-007 · UC-CVINST-15..16)"
  - "RoteiroPadraoController (roteiro padrão da OS da gráfica — GET/PUT /comunicacao-visual/api/roteiro-padrao, US-COMVIS-003 · UC-CVOS-09..11)"
  - "TipoInstalacaoController (tipos de instalação e os itens de verificação que o instalador marca — GET/POST /comunicacao-visual/api/tipos-instalacao, PUT /{id}, US-COMVIS-007 · UC-CVTIPO-01..05)"
  - "Services/MargemDoOrcamento (custo e margem por peça do orçamento — UC-FLX-03)"
  - "Entities/Substrato (cv_substratos)"
  - "Entities/Acabamento (cv_acabamentos)"
  - "Entities/InstalacaoCatalogo (cv_instalacoes_catalogo)"
  - "Entities/OrdemProducao (cv_ordens_producao + FSM canon ADR 0143)"
  - "Entities/Instalacao (cv_instalacoes)"
  - "InstalacaoController (agenda da instalação por OS — /comunicacao-visual/api/instalacoes, US-COMVIS-007 · UC-FLX-21)"
  - "InstalacaoComprovanteController + ComprovanteInstalacao (comprovante da instalação: foto antes/depois e assinatura com aceite LGPD no módulo Arquivos, concluir só com os três — /comunicacao-visual/api/instalacoes/{id}/comprovante|fotos|assinatura|concluir, US-COMVIS-007 · UC-PCV-25)"
  - "OrdemController (lista das OS da gráfica por etapa e avanço até Entregue — /comunicacao-visual/ordens, POST /comunicacao-visual/api/os/{os}/etapa, UC-CVOSL-01..05)"
  - "CatalogoController + Services/CatalogoInicial + Services/CatalogoPronto (catálogo de materiais e acabamentos da empresa, com o catálogo pronto que já cria os produtos em m² — /comunicacao-visual/materiais, /comunicacao-visual/api/materiais|acabamentos|materiais/catalogo-pronto, US-COMVIS-002 · UC-CVMAT-01..06, UC-CVCAT-01..04)"
  - "PrecoDaLinhaDaVendaController + Services/Venda/PrecoPorMedidaDaGrafica (conta da linha por m² que a Venda V3 pede, pelo contrato App/Contracts/Grafica/PrecoPorMedida — só leitura, US-SELL-087 · UC-V443..445)"
  - "AgendaController (tela da agenda de instalação em semana × equipe — /comunicacao-visual/agenda, US-COMVIS-007 · UC-FLX-21)"
  - "InstalacaoCampoController + ProtocoloInstalacao (tela do instalador no celular: fotos, assinatura e concluir pela API do comprovante, e o protocolo em PDF da instalação concluída — /comunicacao-visual/instalacoes/{id} e /{id}/protocolo, US-COMVIS-007 · UC-PCV-25)"
  - "Services/AgendaInstalacao (agenda equipe e veículo na OS; recusa sem janela — US-COMVIS-007 · UC-FLX-21)"
  - "Entities/OsItem (comvis_os_itens — itens da OS copiados do orçamento, UC-FLX-01)"
  - "Services/OrcamentoViraOs (orçamento aprovado vira OS com itens, medidas e arquivos — US-COMVIS-020 · UC-FLX-01)"
  - "Console/PrepararFaturamentoCommand + Services/ProdutosDoFaturamento (comunicacao-visual:preparar-faturamento {business}: produtos CV-MATERIAL e CV-SERVICO sem estoque, NCM/CFOP vazios e natureza pendente do contador — US-COMVIS-008 · UC-CVFATP-01..03)"
  - "OsPosCalculoController + Services/PosCalculoDaOs (custo orçado × real e margem da OS, flag COMVIS_POS_CALCULO_ENABLED — US-COMVIS-005)"
  - "CartoesDoOrcamentoController — cartões do gerente (motor da Forja) sobre o orçamento salvo e as OS dele, pelo contrato CartoesDoTrabalho (UC-CVGER-01 · UC-MOTOR-300..310)"
  - "RecursosController + Services/RecursosDaGrafica (funções da gráfica ligadas por empresa; todas nascem ligadas em quem tem o pacote e nunca escolheu, as só de tela e as que agem sozinhas — PUT /comunicacao-visual/api/recursos/{recurso}, US-COMVIS-024 e 089 · UC-CVMUD-01, 21..23 e 27)"
  - "Console/FuncoesCommand + .github/workflows/grafica-funcoes.yml (comunicacao-visual:funcoes: mostra, liga e desliga funções por empresa — US-COMVIS-024 · UC-CVMUD-16)"
  - "InstalacaoMudancaController + Services/MudancaDaInstalacao (remarcar, cancelar e não deu para instalar, com motivo e causa — US-COMVIS-025 · UC-CVMUD-02..06)"
  - "OsMudancaController + Services/CancelarOs, ServicoDeTerceiro, EntregasDaOs, PendenciasDaOs, MudancasDaFicha (o que muda na OS depois do aceite — US-COMVIS-026..029 · UC-CVMUD-07..15)"
  - "OrcamentoVersaoController + Services/VersoesDoOrcamento (repetir, mudar depois do aceite, aceitar parte, perder com motivo — US-COMVIS-030 · UC-CVVER-01..05, UC-CVACEP-09..11)"
  - "RegraDePrecoController + Services/RegrasDePreco, MontagemPorModelo (regras de preço e modelos de produto — /comunicacao-visual/api/regras-de-preco e /modelos, US-COMVIS-032 e 033 · UC-CVREG-01..15)"
  - "OsDiaADiaController + Services/EsperaDoCliente, RetalhosDaGrafica, PecasDoCliente, ConferenciaDoArquivo (dia a dia da OS — US-COMVIS-034..038 · UC-CVDIA-01..08)"
  - "MaterialDaOsController + Services/ReservaDeMaterialDaOs, MetroDaBobina (material guardado para a OS e metro real da bobina — /comunicacao-visual/api/os/{os}/reservar-material|passar-a-vez|metro-da-bobina, US-COMVIS-085 e 086 · UC-CVRES-01..07, UC-CVBOB-01..08)"
  - "VisitaController + Services/VisitaTecnica, RoteiroDaVisita, VisitaViraOrcamento, FotosDeCampo (visita técnica — /comunicacao-visual/visitas, US-COMVIS-062 e 063 · UC-CVVIS-01..17)"
  - "EquipeDeRuaController + Services/EquipeDeRua, CustoDeCampo, MaterialDeCampo, TreinamentosDaEquipe, CampoDaInstalacao (o dia e o trabalho no local — /comunicacao-visual/dia, US-COMVIS-064 · UC-CVRUA-01..16)"
  - "ExtraPublicoController (Http/Controllers/Public) + Services/ExtrasNoLocal (serviço a mais aceito pelo cliente — /extra-cv/{token}, US-COMVIS-065 · UC-CVRUA-11, 17 e 35)"
  - "Services/EstruturaEmBarras, OpcoesDaProposta (letra caixa, luminoso, estrutura e opções na proposta — US-COMVIS-066 e 067 · UC-CVFAC-01..12)"
  - "EnvelopamentoController + Services/Envelopamento (vistoria, vaga, painéis e histórico do veículo — US-COMVIS-068 · UC-CVENV-01..08)"
  - "ManutencaoController + Services/Manutencao, GarantiaPorParte, ContratosDeManutencao, Portfolio, OrcamentoAvulso (depois da entrega — /comunicacao-visual/manutencao, US-COMVIS-069 a 071 · UC-CVMAN-01..12)"
  - "SaldoController + Services/SaldoDaOs (sinal, recebimentos, devolução e saldo da OS — /comunicacao-visual/api/os/{os}/saldo, US-COMVIS-081 · UC-CVSDO-01..11)"
  - "RedeController + Services/CampanhaEmRede, PlanilhaDaRede (campanha em rede de lojas — /comunicacao-visual/rede, US-COMVIS-073 e 074 · UC-CVRED-01..15)"
  - "PontoController + Services/PontosInstalados (placas numeradas com QR — /comunicacao-visual/pontos, US-COMVIS-075 · UC-CVPTO-01..07)"
  - "TerceirizadoController + Services/Terceirizados, HistoricoDaOs (instalador terceirizado e quem mudou o quê — /comunicacao-visual/terceirizados, US-COMVIS-076 · UC-CVTER-01..06)"
  - "LinkPublicoController (Http/Controllers/Public) + Services/LinksDoCliente (cliente, loja e terceirizado sem login — /cv/{token} e /ponto-cv/{codigo}, US-COMVIS-072)"
  - "AtencaoController + Services/AtencaoDoDia, SugestaoDeAgenda, ObraComVariasEquipes (a manhã, a sugestão de equipe, a obra e a frota — /comunicacao-visual/atencao e /frota, US-COMVIS-076 e 077 · UC-CVATE-01..17)"
  - "IaDaRuaController + Services/Ia (leituras com IA no limite da empresa, US-COMVIS-078 · UC-CVIA-01..11)"
  - "RoboController + Services/Robo/AtendenteDaGrafica, Ai/AtendenteDoClienteAgent (contrato App/Contracts/Motor/AtendenteDoCliente: o que o assistente virtual responde no WhatsApp — /comunicacao-visual/robo, US-COMVIS-080 · UC-CVROB-01..12)"
  - "Services/Jana/RuaNaConversaDaGrafica (contrato App/Contracts/Motor/RuaNaConversa: perguntas na conversa da Jana, US-COMVIS-079 · UC-CVATE-10)"
  - "Events/OsPronta (aviso de pronto, ouvido pelo Modules/Whatsapp — US-COMVIS-031 · UC-CVMUD-12)"
  - "PainelController + Services/FilaDaProducao, NumerosDaProducao, MaterialParaComprar, RotaDoDia, CombinadoComCliente (painel da gráfica média e grande — /comunicacao-visual/painel, US-COMVIS-039..043 e 047 · UC-CVPNL-01..10)"
  - "OsCombinadoController + Services/DuasAprovacoes, DadoVariavel, LaudoDaOs, FaturaPorEntrega, AndamentoDaOs (US-COMVIS-043..049 · UC-CVMGR-01..07, UC-CVFPE-01..04)"
  - "AndamentoPublicoController (Http/Controllers/Public · andamento para o cliente, sem login — /andamento-cv/{token}, US-COMVIS-049 · UC-CVAND-01..02)"
  - "Services/LucroDaGrafica, MetaDaEquipe, EmpenhoDoGoverno, LimiteDoCliente (blocos do painel e travas do pedido, US-COMVIS-050..052, 054 e 055 · UC-CVPNL-11..16)"
  - "PedidoPublicoController (Http/Controllers/Public) + Services/PedidoPelaInternet (pedido com preço na hora, sem login — /pedido-cv/{codigo}, US-COMVIS-053 · UC-CVPED-01..03)"
  - "SaldoController + Services/SaldoDaOs (sinal e saldo da OS, recebimento e devolução, US-COMVIS-081)"
  - "AutomacaoController + Services/Automacao/{RitmoDaMaquina, AvisosDoDia, MenosTrocas, PrecoParecido, TextoDeRetorno, LeituraComIa} + Ai/{RevisorDeArteAgent, LeitorDePedidoAgent} (automação e IA da gráfica, US-COMVIS-056..061 · UC-CVAUT-01..08)"
  # Mora em `database/seeders/` (convenção do projeto pros seeders de FSM canon), NÃO sob
  # Modules/ComunicacaoVisual/ — o SDD §5.4.5 já registra isso. Path anotado em 2026-08-10
  # porque a ausência sob o módulo já foi lida como "nunca construído": é código real,
  # criado em #676 (2026-05-12) e exercitado por 6 pontos do Tier0GuardTest.
  - "FsmProcessoComunicacaoVisualSeeder (16 stages + 10 roles per-business)"
not_contains:
  - "Kanban shared infra → Modules/Repair (consumido via repair_settings)"
  - "Núcleo transactions/contacts → UltimatePOS core"
  - "NFe backbone → Modules/NfeBrasil (consumido)"
  - "FSM canon (sale_processes/stages/actions) → app/Domain/Fsm/ (shared infra ADR 0143)"
  - "Quadro do PCP, roteiros e apontamento por etapa → Modules/Producao (consumido via App\\Contracts\\Producao, ADR 0431/0436)"
  - "Aviso ao cliente por WhatsApp → Modules/Whatsapp (ouve o evento InstalacaoAgendada)"
  - "Agente de leitura por IA (foto, legenda e edital) → Modules/Jana (Ai/Agents/LeitorDaRuaAgent, usado por Services/Ia/IaDaRua)"
trust_required: L2
owner: wagner
permission_prefix: comvis.*
charter_adr: 0121
related_adrs:
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0105-cliente-como-sinal-guiar-sem-mandar
  - 0093-multi-tenant-isolation-tier-0
url_prefixes:
  - /comunicacao-visual/* (web + api + install)
drift_alerts: []
---

# Modules/ComunicacaoVisual — vertical gráfica rápida BR

> ADR mãe: [0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) §P7
> SPEC: [memory/requisitos/ComunicacaoVisual/SPEC.md](../../requisitos/ComunicacaoVisual/SPEC.md)
> Status: 🟡 em construção · a previsão de piloto em 2026-Q3 passou sem piloto registrado (nova data é decisão [W])
> CNAE: 1813-0/01 · Concorrentes: Mubisys, Zênite, Calcgraf

## Estado Fase 1 V0 scaffold (2026-05-12)

Scaffold nWidart **completo** + 5 migrations canon `cv_*` SPEC §12.1 + 5 Entities com BusinessIdScope + FsmProcessoComunicacaoVisualSeeder (16 stages × 30+ actions × 10 roles per-business).

Coexiste com legacy Sprint 1 (`comvis_*` tables — Material/Orcamento/Os/Apontamento) — Migration Factory US-COMVIS-NEW-014 (Sprint 2+) decide caminho de unificação.

1. **Habilitar piloto Q3/2026** entre 6 saudáveis OfficeImpresso (Gold confirmado vertical comvis; Extreme/Zoom/Fixar/Mhundo/Produart a confirmar — ROADMAP Fase 2)
2. **Consumir FSM canon shared** `app/Domain/Fsm/` (ADR 0143 LIVE prod biz=1 desde 2026-05-12) via `current_stage_id` em `cv_ordens_producao` + trait `GuardsFsmTransitions`
3. **Diferencial vs concorrentes:** cálculo m² + PCP gráfico FSM + dual-doc fiscal NFe55+NFSe56 paralelo + NFe-de-boleto-pago + IA conversacional (5 capacidades juntas, nenhum concorrente tem todas — Mubisys/Zênite/Calcgraf SPEC §4-5)

## User stories

A numeração e o significado das US são os do [SPEC](SPEC.md): US-COMVIS-001 cálculo por m², 002 cadastro de
material, 003 PCP (OS no quadro do Producao), 004 apontamento de máquina, e assim por diante. Até 2026-11-10 esta
seção trazia uma tabela "Sprint 2+" com outra numeração (001 = scaffold, 002 = migration, 003 = telas, 004 = NfeBrasil),
que contradizia o SPEC. O estado de cada US está na linha `**Implementado em:**` dela.

## Não-goals

- ❌ NÃO abrir backlog por hipótese do agente sem sinal de cliente ou métrica [ADR 0105]; pedido do [W] é decisão, não proposta [ADR 0382]
- ❌ NÃO duplicar o quadro, os roteiros nem o apontamento por etapa do Modules/Producao (consome via `App\Contracts\Producao`)
- ❌ NÃO substituir núcleo UltimatePOS
