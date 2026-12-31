---
id: requisitos-comunicacao-visual-spec
module: ComunicacaoVisual
version: "1.0"
last_updated: "2026-11-10"
status: rascunho
piloto: Gold confirmado vertical comvis (perfil 04-gold-comvis) — Vargas REMOVIDO (autopeças confirmado 2026-05-10 → Modules/OficinaAuto)
piloto_previsao: 2026-Q3
cnae_principal: "1813-0/01"
related_adrs: [0121-oimpresso-modular-especializado-por-vertical, 0143-fsm-pipeline-live-prod-marco-2026-05-12, 0094-constituicao-v2-7-camadas-8-principios, 0093-multi-tenant-isolation-tier-0, 0035-stack-ai-canonica-wagner-2026-04-26, 0119-migration-factory-capacidade-institucional, 0117-multiplos-numeros-whatsapp-por-business, 0136-sells-grade-avancada-modo-toggle, 0105-cliente-como-sinal-guiar-sem-mandar, 0011-alinhamento-padrao-jana, 0024-instalacao-1-clique-modulos]
last_review: 2026-05-12
owner: [W]
---

<!-- schema-allowlist: US sob "## 3. Capacidades core (User Stories)"; heading numerado-com-sufixo do projeto não casa o regex literal do gate estendido (## N. User stories), mas as US-COMVIS-NNN estão todas lá. Heading preservado pra não reestruturar o corpo. -->

# Especificação funcional — Modules/ComunicacaoVisual

> Convenção do ID: `US-COMVIS-NNN` para user stories, `R-COMVIS-NNN` para regras Gherkin.
> O módulo existe em código (`Modules/ComunicacaoVisual/`, inventário em [SUPERFICIE.md](SUPERFICIE.md)). Este SPEC nasceu em 2026-05 como contrato de construção, derivado de [ADR 0121](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) (modular especializado por vertical). O estado de cada US está na linha `**Implementado em:**` dela; o resumo derivado sai de `node scripts/governance/requisitos-status.mjs ComunicacaoVisual`.
> A previsão de piloto (`piloto_previsao: 2026-Q3`) passou sem piloto registrado no git; a nova data é decisão [W].

## 1. Visão

ERP vertical brasileiro pra gráfica rápida e comunicação visual (lona, fachada, plotter, ACM, brindes) que substitui Mubisys/Zênite/Calcgraf — entregando cálculo m² + PCP gráfico + apontamento de máquina + NFe-de-boleto-pago + IA conversacional, sem nenhum dos concorrentes ter os 5 juntos.

## 2. Audiência alvo

### Perfil-alvo: gráfica rápida BR de pequeno-médio porte

| Dimensão | Faixa |
|---|---|
| Funcionários | 3–25 |
| GMV anual | R$ [redacted Tier 0]k – R$ [redacted Tier 0]M |
| Tickets/mês | 80 – 1.500 |
| Máquinas | 1–6 (plotter Roland/Mimaki/Mutoh + impressora UV/HP Latex + acabamento) |
| Estado fiscal | Simples Nacional (maioria) ou Lucro Presumido |
| CNAE principal | **1813-0/01** (impressão de material para uso publicitário) — secundários 1812-1, 7319-0/03, 4761-0/03 |
| Sistema atual | OfficeImpresso Delphi legacy / Mubisys / Calcgraf / planilha+Bling |
| Cliente final | empresas locais (lojas, escritórios), prefeituras, órgãos públicos, condomínios |

### Mecânicas operacionais típicas

1. Cliente chega via WhatsApp/loja com pedido informal ("preciso de um banner 3x1,5m pra sábado")
2. Vendedor calcula em planilha: área × preço × acabamento + instalação + entrega
3. PDF do orçamento volta no WhatsApp; cliente aprova
4. Designer faz arquivo (Corel/Illustrator); valida com cliente (foto/print)
5. Plotter imprime; acabamento (corte, ilhós, costura, aplicação adesivo); embala
6. Cliente busca OU equipe instala (fachada, ACM)
7. Boleto/Pix recebido; NFC-e ou NFSe (instalação=serviço, mídia=produto)

### 6 saudáveis OfficeImpresso candidatos a migrar (piloto)

Vargas, Extreme, Gold, Zoom, Fixar, Mhundo, Produart — todos em produção Delphi legacy WR Sistemas com R$ [redacted Tier 0]k–R$ [redacted Tier 0]M GMV/ano. Migration Factory ([ADR 0119](../../decisions/0119-migration-factory-capacidade-institucional.md)) move cada um.

## 3. Capacidades core (User Stories)

Priorização: **P0** = bloqueia 1ª piloto migrado · **P1** = competitivo vs Mubisys/Zênite · **P2** = diferencial de longo prazo · **P3** = backlog.

### US-COMVIS-001 · Cálculo automático por m² (lona, vinil, banner, fachada) — **P0**

> **Área:** Pricing
> **Rota:** `POST /comvis/orcamento/calcular`
> **Controller/ação:** `OrcamentoController@calcular`
> **Permissão Spatie:** `comvis.orcamento.create`

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php` · `OrcamentoController@calcular` · `Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_10_26_100000_add_minimo_e_acabamentos_ao_orcamento_cv.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMinimoAcabamentoContratoTest.php` · verificado@0bb65dd (2026-07-02) — cálculo base + rota `comvis.api.calcular` vivos; em 2026-10-26 o cálculo ganhou mínimo cobrado por peça (`comvis_materiais.minimo_m2`), acabamentos por item (`cv_acabamentos`, base pelo tipo), perda % e emenda (`perda_pct`, `largura_bobina_m`, `preco_solda_m`), no backend (UC-CVPRC-01..04; `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoPerdaEmendaContratoTest.php`); faltam o cadastro de materiais e acabamentos na tela, a escolha de acabamento na calculadora, preview PDF + envio WhatsApp 1-clique

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoControllerTest.php`

> Contrato: SDD §6 `CU-CV-02`/`CU-CV-03` · `UC-CV-01`/`UC-CV-02`/`UC-CV-03` do `Index.casos.md`. ⚠️ o `OrcamentoControllerTest` **pula inteiro na lane sqlite do PR** — veredito real vem da full-suite noturna (SDD §9 D-7).

**Como** vendedor de gráfica
**Quero** informar largura × altura + material + acabamento + instalação e ver preço calculado
**Para** entregar orçamento ao cliente em <2min sem abrir Excel paralelo

**Definition of Done:**
- [ ] Form: largura (m) + altura (m) + qtd + material + acabamentos[] + instalação? + entrega?
- [ ] Cálculo: `area_m2 = largura × altura`; `subtotal = area_m2 × material.preco_m2 × qtd`; `extras = sum(acabamentos.preco)`; `total = subtotal + extras + instalacao + entrega`
- [ ] Mínimo cobrado configurável (`material.minimo_m2` — ex: 0,5m² mesmo se peça é menor)
- [ ] **Perda % e emenda — decisão [W] 2026-10-26:** a perda % de cada material soma na área cobrada da peça (depois do mínimo: `max(L × A, mínimo) × (1 + perda/100)`). A emenda entra quando a peça passa da largura da bobina: (N − 1) emendas × lado × preço do metro de solda, cadastrado no material (N = tiras do menor lado; cada emenda tem o tamanho do maior lado). Os dois campos são opcionais e orçamento já existente não muda.
- [ ] Preview PDF + envio WhatsApp 1-clique
- [ ] Test Pest: 6+ casos (banner 3x1,5 frontlight, lona 5x2 blackout, vinil adesivo recortado, ACM com instalação, brinde unitário, etc.)
- [ ] Multi-tenant scope `business_id` (skill `multi-tenant-patterns`)

**Concorrência:** Mubisys ✅, Zênite ✅, Calcgraf ✅ (2M orçam/mês), Calcme ✅, Alfa ✅. **oimpresso ✅** (`/comunicacao-visual` e venda V3; em abril/2026 era o gap #1 do comparativo Capterra ([oimpresso_vs_concorrentes_capterra_2026_04_25.md](../../comparativos/oimpresso_vs_concorrentes_capterra_2026_04_25.md))).

---

### US-COMVIS-002 · Cadastro de material com preço por gramatura — **P0**

> **Área:** Catalog
> **Rota:** `GET /comunicacao-visual/materiais` · `POST/PUT /comunicacao-visual/api/materiais` e `/api/acabamentos`
> **Controller/ação:** `CatalogoController`

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Http/Controllers/CatalogoController.php` · `resources/js/Pages/ComunicacaoVisual/Materiais.tsx` · `Modules/ComunicacaoVisual/Entities/Material.php` · `Modules/ComunicacaoVisual/Services/CatalogoInicial.php` · `Modules/ComunicacaoVisual/Services/CatalogoPronto.php` · `Modules/ComunicacaoVisual/Services/Venda/PrecoPorMedidaDaGrafica.php` — a tela existe desde 2026-12-06 e a Venda V3 usa o cadastro desde 2026-12-21 (US-SELL-087); faltam reajuste em lote pela Jana (US-013), importar do XML da NF-e e histórico de preço

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MaterialSeederTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/ContratoTelaOrcamentoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/CatalogoMateriaisContratoTest.php` (UC-CVMAT-01..06, UC-CVCAT-01..04)

> Contrato: SDD §6 `CU-CV-07`/`CU-CV-09` · `UC-CV-04`/`UC-CV-07` do `Index.casos.md`.
> O catálogo chega à calculadora desde 2026-09-24 (#7870) e à Venda V3 desde 2026-12-21 (UC-V443).

**Como** dono/financeiro
**Quero** cadastrar material (lona front-light 440g, blackout 510g, vinil adesivo, calandrado, perfurado, ACM 3mm, telas) com preço/m² e markup
**Para** alimentar US-COMVIS-001 sem hard-code

**DoD:**
- [x] CRUD material: nome, categoria (lona/vinil/ACM/tela/papel), gramatura (g/m²), preco_custo_m2, preco_venda_m2, minimo_m2, fornecedor padrão
- [ ] Bulk update via Jana ("aumenta 5% em todo lona 440g") — atende **dor #3 do top 10** do research
- [ ] Histórico de preço (audit) pra permitir relatório margem
- [ ] Import via XML NFe entrada (TransactionBuilder reuso)
- [x] Multi-tenant `business_id`

---

### US-COMVIS-003 · PCP gráfico — fluxo OS multi-etapa com responsável + prazo + custo — **P0**

> **Área:** Producao
> **Rota:** `GET /comvis/os/{id}` + Kanban
> **Controller/ação:** `OsController`
> **Reusa:** [Modules/Repair](../../../Modules/Repair) Kanban drag-drop (PR #363) — Modules/Repair é shared infrastructure ([ADR 0121 §P8](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md))

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Services/RoteiroPadraoDaOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/RoteiroPadraoController.php` · `Modules/Producao/Services/ProgramacaoDoRoteiro.php` · `app/Contracts/Producao/ProgramacaoDaOs.php` · `Modules/ComunicacaoVisual/Tests/Feature/OsRoteiroPadraoContratoTest.php` — o quadro por etapa é o do `Modules/Producao` (`/producao/quadro`, ADR 0431/0436), que já lê `comvis_os`; desde 2026-10-26 a OS que nasce do orçamento ganha as etapas do roteiro padrão da empresa e aparece nele (UC-CVOS-09/10). O padrão se escolhe no cartão "Roteiro da produção" do hub (`resources/js/Pages/ComunicacaoVisual/_components/RoteiroPadraoCard.tsx`, sobre a API GET/PUT /comunicacao-visual/api/roteiro-padrao). Falta trocar o roteiro de uma OS à mão. `cv_ordens_producao`/`OrdemProducao` segue sem fluxo
**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OsRoteiroPadraoContratoTest.php` (lane `verticais-pest.yml`)

> **Decisão [W] 2026-10-26:** toda OS de comunicação visual nasce com o roteiro padrão da empresa, e o operador pode trocar à mão depois (opção (b) entre: operador escolhe ao aprovar · padrão da empresa · roteiro por material).

> A entrada da OS (orçamento aprovado vira OS com itens, medidas e arquivos — UC-FLX-01) está na US-COMVIS-020. Aqui fica o Kanban de etapas.

**Como** PCP/produção
**Quero** ver Kanban com colunas Design → Prepress → Impressão → Acabamento → Instalação → Entregue
**Para** saber onde cada OS está + prazo + responsável

**DoD:**
- [ ] Etapas configuráveis por business (cada gráfica tem fluxo levemente diferente)
- [ ] Cada etapa: responsável, prazo limite, custo previsto vs realizado
- [ ] Drag-drop card entre colunas (Inertia + dnd-kit, padrão Repair)
- [ ] Notificação Centrifugo quando OS muda de etapa (vendedor sabe sem olhar)
- [ ] Foto/anexo na etapa (designer sobe preview, instalador sobe foto da fachada)
- [ ] Histórico timeline + tempo em cada etapa
- [ ] Reaproveita `os_status_history` table padrão Repair

**Concorrência:** Mubisys ✅ PCP+sectorização, Zênite ✅ tempo real, Calcgraf ✅ industrial, Visua ✅ workflow instalação. **oimpresso 🟡** (Repair genérico existe, falta vocabulário gráfico).

---

### US-COMVIS-004 · Apontamento de máquina (Roland/Mimaki/Mutoh/HP Latex) — **P1**

> **Área:** Producao
> **Rota:** `POST /comvis/apontamento`
> **Controller/ação:** `ApontamentoController`

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Http/Controllers/ApontamentoController.php` · `Modules/ComunicacaoVisual/Services/ApontamentoTracker.php` · verificado@0bb65dd (2026-07-02) — API JSON (iniciar/finalizar/cancelar/em-andamento) viva, com início e fim na ficha da OS (`Ordem.tsx`); falta dashboard máquina (ocupação/m² dia)

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ApontamentoTrackerTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/ApontamentoControllerTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OsFichaContratoTest.php`

> Contrato: SDD §6 `CU-CV-06` · `UC-CV-06` do `Index.casos.md` · `UC-CVOSF-04` do `Ordem.casos.md`.

> **2026-12-14 (onda E, parte 1) — a tela do apontamento existe:** a ficha da OS (`GET /comunicacao-visual/ordens/{id}`,
> `OrdemController::show` + `Services/FichaDaOs`, tela `ComunicacaoVisual/Ordem`) tem o cartão Produção: iniciar
> (peça e máquina opcionais), finalizar com os m² produzidos e cancelar com motivo, pela API acima; um apontamento
> aberto por pessoa, e com ele aberto noutra OS a tela leva até lá. A mesma ficha mostra as peças da OS (medida,
> material, acabamentos com a quantidade, sem preço), os arquivos, as instalações e a venda gerada (UC-CVOSF-01..07).
> O hub deixou de dizer "Apontamentos — em breve". O item de menu passou a aparecer para quem abre ao menos uma aba
> e a levar à primeira delas (UC-CVMENU-02). Ainda falta: consumo de tinta/mídia e o dashboard da máquina.

**Como** operador de plotter
**Quero** registrar início/fim do trabalho + m² impresso + consumo tinta (CMYK ml)
**Para** alimentar pós-cálculo (custo real vs orçado) e relatório produtividade máquina

**DoD:**
- [x] Form mobile-first (operador usa celular ao lado da máquina) — cartão Produção da ficha da OS, 2026-12-14 (UC-CVOSF-04)
- [ ] Campo: maquina_id, os_id, inicio, fim, m2_impresso, consumo_tinta_ml{c,m,y,k}, mídia_consumida_m2 (lona/vinil)
- [ ] Cálculo automático: `tempo_minutos = fim - inicio`; `m2_por_hora = m2 / (tempo/60)`
- [ ] Dashboard máquina: ocupação (%), m²/dia, custo tinta/m², custo mídia/m²
- [ ] Integração futura (P2): leitura direto do plotter via SNMP/SDK (só a Zênite anuncia coleta automática da máquina; o Mubisys anuncia apontamento **manual** pelo celular — corrigido em 2026-09-29, ver [pesquisa de concorrentes](../../research/2026-05-prospeccao/02-concorrentes-zenite-mubisys.md))
- [ ] Multi-tenant + scope por máquina cadastrada no business

**Concorrência:** Zênite ✅ (coleta automática IoT — diferencial alto), Mubisys 🟡 (terminal de apontamento manual: tempo por tarefa, pelo celular), Calcgraf 🟡. **oimpresso 🟡** (apontamento manual na ficha da OS e por QR no Producao; sem coleta automática).

---

### US-COMVIS-005 · Pós-cálculo (orçado vs realizado) — **P1**

> **Área:** Financeiro
> **Rota:** `GET /comvis/os/{id}/pos-calculo`
> **Controller/ação:** `PosCalculoController`

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Services/PosCalculoDaOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/OsPosCalculoController.php` · `Modules/Producao/Services/CustoRealDaOsService.php` · `app/Contracts/Producao/CustoRealDaOs.php` · `config/comunicacao-visual.php` — entregue em 2026-10-28 ([PR #9994](https://github.com/wagnerra23/oimpresso.com/pull/9994)): pós-cálculo da OS da CV em JSON (rota GET comunicacao-visual/api/os/{os}/pos-calculo, flag `COMVIS_POS_CALCULO_ENABLED` desligada, UC-CVPOS-01..05): orçado do item × real (m² impresso nas etapas × custo do m² do dia + horas de máquina e pessoa pelo contrato `App\Contracts\Producao\CustoRealDaOs`). Faltam terceiros, a tela, margem por cliente/produto/mês, alerta Jana e export. Antes, em 2026-10-20: a comparação por OS e por venda existe como leitura JSON no módulo Produção (`Modules/Producao/Services/PrevistoRealizadoDaOrdem.php` · `Modules/Producao/Http/Controllers/PrevistoRealizadoController.php`, rotas GET producao/ordens/{id}/previsto-realizado e producao/vendas/{id}/previsto-realizado, UC-FLX-15). Orçado = custo guardado na linha da venda (US-SELL-067); realizado = `pcp_ordens.custo_real` (US-PCP-021). Faltavam a rota, a tela, margem por cliente/produto/mês, alerta Jana e export; o item do orçamento CV (`custo_previsto` + `custo_maquina_previsto`) ainda não se liga à OS por item

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OsPosCalculoContratoTest.php` (UC-CVPOS-01..05) · `Modules/Producao/Tests/Feature/ProducaoPrevistoRealizadoContratoTest.php` (UC-PCPR-01..05), lane `verticais-pest.yml`.

> owner: wagner · priority: p1 · estimate: 6h · type: story

**Como** dono/gestor
**Quero** ver, ao fechar OS, comparativo: custo orçado vs custo real (mídia consumida + tinta + mão-de-obra etapa + instalação)
**Para** descobrir qual produto/cliente dá margem real e ajustar tabela

**DoD:**
- [ ] Cruza `orcamento.subtotal_custo` (US-COMVIS-001) com soma de `apontamento.custo_real` (US-COMVIS-004) + folha etapa (R$/h × tempo)
- [x] Por OS e por venda: orçado (custo guardado na linha) × realizado (congelado; OS aberta "em andamento" com o parcial), diferença em R$ e %, margem orçada × real sobre o preço da linha — só leitura, só com `producao.desempenho.ver`, outra empresa 404 (UC-PCPR-01..05)
- [ ] Margem % por cliente, por produto, por mês
- [ ] Alerta automático Jana: "OS-1234 fechou com margem -3% (orçado 22%) — quer revisar tabela?"
- [ ] Relatório export Excel/PDF
- [ ] Atende **dor #4 do top 10** (relatório margem por OS)

**Concorrência:** **Calcgraf ✅** (único com pós-cálculo formal). Mubisys/Zênite/Visua ❌. **oimpresso pode entregar via Modules/Financeiro + Jana 3 ângulos** ([ADR 0052](../../decisions/0052-contextonegocio-expor-multiplos-angulos.md)).

---

### US-COMVIS-006 · Tabela tributária CNAE 1813-0/01 (CFOP/CSOSN/NCM padrão) — **P0**

> **Área:** Fiscal
> **Rota:** seed migration + UI configuração
> **Reusa:** [Modules/NfeBrasil](../NfeBrasil/SPEC.md)

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Database/Migrations/2026_05_12_000010_create_cv_substratos_table.php` · verificado@0bb65dd (2026-07-02) — colunas ncm/cfop_padrao/csosn_padrao existem no schema; falta seed tributária CNAE 1813 populada + wizard onboarding Jana

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ContratoTelaOrcamentoTest.php`

> Contrato: SDD §6 `CU-CV-10` · `UC-CV-09` do `Index.casos.md`. Cobre **só o item 1** (o schema carrega os campos fiscais); seed tributária e wizard seguem `[BACKLOG]`.

**Como** dono novo onboarding
**Quero** que materiais cadastrados em US-COMVIS-002 já venham com CFOP/CSOSN/NCM corretos pra impresso publicitário
**Para** emitir NFC-e/NFe sem precisar de contador configurar 80 produtos

**DoD:**
- [ ] Seed `comvis_tributacao_padrao`: NCMs 4911.10 (impressos publicitários), 4911.99, 3919 (vinil adesivo), 7610 (estruturas alumínio/ACM), 9405 (luminoso/letra-caixa)
- [ ] CFOP padrão: 5101/5102 (venda intra), 5933 (serviço gráfico), 5949 (instalação)
- [ ] CSOSN: 102 (Simples sem permissão crédito), 500 (ICMS retido anterior)
- [ ] Wizard onboarding: Jana detecta CNAE 1813-0 e pré-popula tabela
- [ ] Override por material/business_id

**Concorrência:** todos os verticais têm. **oimpresso ✅ NfeBrasil**, falta seed específica.

---

### US-COMVIS-007 · Gestão de fachada/instalação (agenda + equipe + EPI) — **P1**

> **Área:** Servicos
> **Rota:** `GET /comunicacao-visual/api/instalacoes` · `POST /comunicacao-visual/api/os/{os}/instalacao`
> **Controller/ação:** `InstalacaoController@index` · `InstalacaoController@agendar`

**Implementado em:** _parcial_ — agenda de equipe e veículo com bloqueio sem janela (UC-FLX-21): `Modules/ComunicacaoVisual/Services/AgendaInstalacao.php`, `Modules/ComunicacaoVisual/Http/Controllers/InstalacaoController.php`, `Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_300000_add_agenda_to_cv_instalacoes.php`, `Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAgendaContratoTest.php`; tela semana × equipe em `resources/js/Pages/ComunicacaoVisual/Agenda.tsx` + `Modules/ComunicacaoVisual/Http/Controllers/AgendaController.php` (`Modules/ComunicacaoVisual/Tests/Feature/AgendaTelaContratoTest.php`, `tests/js/cv-agenda.test.tsx`); aviso ao cliente em `Modules/ComunicacaoVisual/Events/InstalacaoAgendada.php` + `Modules/Whatsapp/Listeners/NotifyInstalacaoCvCustomer.php` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAvisoClienteContratoTest.php`). comprovante da instalação (UC-PCV-25, 1a: só a API — foto antes, foto depois e assinatura com aceite LGPD, guardados no módulo Arquivos; só conclui com os três): `Modules/ComunicacaoVisual/Services/ComprovanteInstalacao.php`, `Modules/ComunicacaoVisual/Http/Controllers/InstalacaoComprovanteController.php`, `Modules/ComunicacaoVisual/Database/Migrations/2026_11_18_120000_create_cv_instalacao_comprovantes_table.php` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoComprovanteContratoTest.php`); tela do instalador no celular (1b: fotos, assinatura com nome e aceite, concluir só com os três; a Agenda abre a tela): `resources/js/Pages/ComunicacaoVisual/Instalacao.tsx` + `Modules/ComunicacaoVisual/Http/Controllers/InstalacaoCampoController.php` + `resources/js/Components/shared/QuadroAssinatura.tsx` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoTelaContratoTest.php`, `tests/js/cv-instalacao.test.tsx`); protocolo em PDF da instalação concluída (1c): `Modules/ComunicacaoVisual/Services/ProtocoloInstalacao.php` + `Modules/ComunicacaoVisual/Resources/views/pdf/protocolo-instalacao.blade.php` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoProtocoloContratoTest.php`). a tela oferece o PDF depois de concluir ("Baixar protocolo"); link público assinado do protocolo para o cliente, com validade (1d-i): `Modules/ComunicacaoVisual/Http/Controllers/Public/ProtocoloInstalacaoPublicoController.php` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoProtocoloPublicoContratoTest.php`). ao concluir, o link vai ao cliente por WhatsApp com as travas de LGPD, canal e celular (1d-ii): `Modules/ComunicacaoVisual/Events/InstalacaoConcluida.php` + `Modules/Whatsapp/Listeners/NotifyInstalacaoConcluidaCvCustomer.php` (`Modules/ComunicacaoVisual/Tests/Feature/InstalacaoProtocoloAvisoContratoTest.php`). Falta: GPS, arrastar instalação na grade, checklist de ferramentas/EPI, endereço e comissão.

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAgendaContratoTest.php` (lane `verticais-pest.yml`).

**Como** coordenador de instalação
**Quero** agendar equipe (instalador, ajudante, motorista) + ferramentas (escada, andaime, parafusadeira) + EPI + endereço cliente
**Para** não chegar no cliente sem furadeira ou sem 2ª pessoa pra fachada de 6m

**DoD:**
- [x] Agenda equipe (users da empresa) e veículo (placa/apelido) na OS da CV, e lista a agenda de uma janela de até 92 dias — UC-FLX-21 · UC-CVINST-01
- [x] Bloqueia sem janela: sobreposição com instalação agendada/em execução que use alguém da equipe ou o mesmo veículo → 422 dizendo com quem e quando; encostado passa; outra empresa nunca conflita — UC-CVINST-02..06
- [x] Avisa o cliente por WhatsApp ao agendar (OS, dia, hora), só com opt-in LGPD e pelo número de saída da empresa — UC-CVINST-08..10
- [x] Agenda calendário (semanal) em semana × equipe, com a recusa sem janela visível — UC-CVAG-01..04 (`/comunicacao-visual/agenda`)
- [ ] Drag-drop da instalação na grade
- [ ] Checklist ferramentas + EPI (NR-35 trabalho em altura — relevante) — a lista vem do tipo de instalação: o cadastro dos tipos com os itens de verificação e o NR-35 já existe na API (UC-CVTIPO-01..05, `TipoInstalacaoController`); falta a tela do cadastro, escolher o tipo ao agendar, o instalador marcar os itens e os itens no protocolo
- [ ] Endereço integrado Google Maps + foto da fachada (cliente sobe pré-vistoria)
- [ ] Comprovante instalação: foto + assinatura digital + GPS coords (LGPD: consent) — foto antes/depois e assinatura com aceite já gravam e travam o concluir (UC-CVINST-11..14), com tela do instalador e protocolo em PDF; falta GPS
- [ ] Comissão instalador % por m² instalado

**Concorrência:** Visua ✅ (checklist instalação — diferencial vertical real), Zênite/Mubisys 🟡. **oimpresso ❌**.

---

### US-COMVIS-008 · NFSe automática pra serviço de instalação — **P1**

> **Área:** Fiscal
> **Reusa:** [Modules/NFSe](../NFSe/) (já existe — falta o trigger comvis)

**Implementado em:** _pendente_ — `Modules/NFSe` existe (`NfseEmissaoService`, desde 2026-05-01 — scaffold PR #85 + Service no commit `1595cc35d6` US-NFSE-004), mas o trigger instalacao-concluida→NFSe não foi construído no ComVis (a US-COMVIS-007 está parcial: a agenda da instalação existe, o aceite da instalação pelo cliente, que seria o gatilho, não)

**Como** financeiro
**Quero** que ao concluir US-COMVIS-007 (instalação aceita pelo cliente) o sistema emita NFSe automática (CNAE 7319-0/03)
**Para** não esquecer de emitir e dar problema fiscal

**DoD:**
- [ ] Trigger: instalacao.status='concluida' → dispatch job EmitirNfseInstalacao
- [ ] Integração com prefeitura local (cada município tem webservice próprio — começar SP/BH/Joinville/Floripa)
- [ ] Item de serviço LC 116/03 código 14.05 (composição gráfica) ou 32.01 (publicidade)
- [ ] PDF NFSe enviado WhatsApp cliente
- [ ] Multi-tenant + retry

**Concorrência:** Calcme ✅, Mubisys ✅, Zênite 🟡. **oimpresso 🟡** (`Modules/NFSe` existe; o disparo ao concluir a instalação, não).

**Passo 1 (2026-12-06, B1 da auditoria de uso · desenho aprovado pelo [W]):** a OS concluída vira UMA venda do core,
atrás da flag `comunicacao-visual.faturamento.ligado` (desligada): peças e adicionais no produto de material (NF-e),
instalação no produto de serviço (NFS-e), entrega como frete, desconto da venda; valor = `total` do orçamento aceito,
sem recálculo. A separação em NF-e + NFS-e é a do NfeBrasil (`SeparacaoNotasDaVenda`) e o título vem do Financeiro.
Código: `Modules/ComunicacaoVisual/Services/OsViraVenda.php`; contrato UC-CVFAT-01..07. Falta: a emissão automática
(o trigger deste DoD), o item da LC 116 e a natureza fiscal dos produtos (contador, US-COMVIS-006).

---

### US-COMVIS-009 · NFe automática a partir de boleto pago — **P0** (já entregue no núcleo)

> **Área:** Fiscal
> **Reusa:** [Modules/RecurringBilling US-RB-044](../RecurringBilling/SPEC.md) — **JÁ ENTREGUE** ✅

**Implementado em:** _pendente_ — núcleo NFe-de-boleto vive em Modules/RecurringBilling (US-RB-044, fora deste SPEC); adapter ComVis `NfeBoletoPagoComVisAdapter` (roteia NFC-e vs NFSe por OS) não existe no HEAD

**Como** financeiro
**Quero** que boleto/pix recebido (Asaas/Inter/Sicoob) dispare NFC-e automática
**Para** eliminar 2 cliques humanos do fluxo

**DoD:**
- [x] Webhook Asaas/Inter → Listener BoletoPago → Job EmitirNfceJob → NfeBrasil
- [x] Trigger configurável: emitir NFC-e ou NFe (B2B vs B2C)
- [x] Fallback: se SEFAZ down, retry exponencial 24h
- [ ] Adapter ComunicacaoVisual: ao receber pagamento de OS instalação, dispara NFSe (US-COMVIS-008) em vez de NFC-e

**Concorrência:** **NENHUM concorrente vertical entrega.** Diferencial #1 oimpresso.

---

### US-COMVIS-010 · Provador de orçamento online (formulário web público) — **P2**

> **Área:** Comercial
> **Rota:** pública `GET /b/{slug}/orcamento` (sem auth)
> **Controller/ação:** `OrcamentoPublicoController`

**Implementado em:** _pendente_ — form público / OrcamentoPublicoController não construídos

**Como** cliente final navegando
**Quero** preencher formulário no site da gráfica (largura, altura, material, foto inspiração) e receber preço estimado
**Para** decidir antes de ligar

**DoD:**
- [ ] Form público multi-step (mobile-first)
- [ ] Cálculo igual US-COMVIS-001 mas com markup configurável (gráfica pode mostrar +20% pra quem chega pelo site)
- [ ] Captcha + rate-limit (anti-spam)
- [ ] Lead vai pra CRM funil "orçamento web" (US-COMVIS-011)
- [ ] WhatsApp clique-pra-conversar
- [ ] Subdomínio whitelabel: `{slug}.oimpresso.app` ou domínio próprio

**Concorrência:** Calcme ✅ (Chatme), Alfa ✅ (loja virtual), Mubisys 🟡. **oimpresso ❌**.

---

### US-COMVIS-011 · Comissão por OS (vendedor + instalador) — **P1**

> **Área:** Financeiro
> **Reusa:** [Modules/Financeiro](../Financeiro/) HR/folha

**Implementado em:** _pendente_ — cálculo/lançamento de comissão por OS não construído (schema commission_distribution_json previsto em §14, sem Job vivo)

**Como** dono
**Quero** que ao fechar OS, comissão do vendedor (% sobre venda líquida) e do instalador (% sobre instalação) sejam calculadas
**Para** pagar correto na folha sem planilha paralela

**DoD:**
- [ ] Regra config por funcionário: `comissao_venda_pct`, `comissao_instalacao_pct`, `regra` (sobre faturado / sobre recebido)
- [ ] Trigger: pagamento confirmado (US-COMVIS-009) → cria lançamento `comissao_pendente`
- [ ] Relatório mensal por vendedor/instalador
- [ ] Integra folha (provisão DRE)

**Concorrência:** Mubisys ✅, Calcgraf ✅, Zênite ✅. **oimpresso 🟡 (Crm básico, falta automatizar)**.

---

### US-COMVIS-012 · DAM básico — cliente envia arquivo print-ready — **P2**

> **Área:** Producao
> **Rota:** upload S3-compatible (Minio CT 100 ou Wasabi)

**Implementado em:** _pendente_ — DAM/upload chunked print-ready não construído

**Como** cliente
**Quero** subir PDF/AI/PSD print-ready direto no portal sem mandar por WhatsApp 80MB
**Para** designer baixar pronto + manter histórico de versões

**DoD:**
- [ ] Upload chunked (>100MB ok) — biblioteca Uppy
- [ ] Validação: PDF/X-1a, CMYK, sangria 3mm (preflight)
- [ ] Versionamento: cliente sobe v1, v2 — designer escolhe ativa
- [ ] Storage: Minio no CT 100 (não Hostinger)
- [ ] Multi-tenant: arquivos isolados por business_id

**Concorrência:** **Mubisys ✅ MubiDrive (150+ TB — diferencial forte)**. oimpresso ❌ — gap real.

---

### US-COMVIS-013 · Bulk update preço material via Jana — **P2**

> **Área:** IA
> **Reusa:** [Modules/Jana](../../../Modules/Jana) tools

**Implementado em:** _pendente_ — Jana tool `comvis.materiais.bulk_update` não construída

**Como** dono
**Quero** dizer pra Jana "aumenta 5% em todo lona 440g a partir de amanhã"
**Para** repassar reajuste de fornecedor sem editar 40 produtos

**DoD:**
- [ ] Jana tool `comvis.materiais.bulk_update` (PolicyEngine REQUIRE_HUMAN_REVIEW antes de aplicar)
- [ ] Preview: "vou aumentar 5% em 12 materiais — confirme"
- [ ] Aplicação com data efetiva futura
- [ ] Audit log com user, motivo, escopo

**Concorrência:** **NENHUM concorrente entrega** (dor #3 top 10 documentada PrintPlanet).

---

### US-COMVIS-014 · Dashboard "Larissa pergunta no chat às 22h" — **P2**

> **Área:** IA
> **Reusa:** [Modules/Jana](../../../Modules/Jana) ContextSnapshot + 3 ângulos faturamento

**Implementado em:** _pendente_ — contexto vertical comvis pra Jana (faturamento por categoria/margem/OS atrasadas) não construído

**Como** dona-operadora (perfil ROTA LIVRE/Larissa)
**Quero** perguntar "quanto faturei essa semana de banner vs lona", "qual cliente mais lucrou em abril", "quais OS atrasaram entrega" no celular fora-de-hora
**Para** decidir sem abrir 4 telas de relatório

**DoD:**
- [ ] Contexto vertical comvis: faturamento por categoria material, margem por cliente, OS atrasadas no PCP
- [ ] 3 ângulos faturamento (recebido/faturado/orçado) — [ADR 0052](../../decisions/0052-contextonegocio-expor-multiplos-angulos.md)
- [ ] Resposta com query SQL auditável anexa
- [ ] Atende **dor #1 wedge** do research (transparência radical + IA)

**Concorrência:** **NENHUM concorrente vertical entrega.** Calcme tem WhatsApp (canal), oimpresso tem Jana (entendimento).

---

### US-COMVIS-015 · Cadastro de máquina com tinta/CMYK consumption tracking — **P2**

> **Área:** Inventory
> **Rota:** `GET/POST /comvis/maquinas`

**Implementado em:** _pendente_ — CRUD máquina/plotter + tracking CMYK não construído (tabela cv_maquinas prevista opcional §12.1, não migrada)

**Como** PCP
**Quero** cadastrar plotter (modelo Roland VS-540, Mimaki JV-150, HP Latex 365) com cartuchos atuais (ml restante CMYK)
**Para** alertar reposição antes de plotter parar no meio do trabalho

**DoD:**
- [ ] CRUD máquina: modelo, fabricante, tipo (eco-solvente/UV/Latex), cartuchos[]
- [ ] Atualização ml restante via US-COMVIS-004 apontamento
- [ ] Alerta: "Cyan da Roland VS-540 com 15% — reposição"
- [ ] Custo CMYK/m² calculado por máquina

**Concorrência:** Zênite ✅ (coleta máquina), Mubisys 🟡, Calcgraf 🟡. **oimpresso ❌**.

---

### US-COMVIS-016 · CT-e/MDF-e pra entrega — **P3**

> **Área:** Fiscal
> **Reusa:** [Modules/NfeBrasil](../NfeBrasil/SPEC.md) (não tem hoje)

**Implementado em:** _pendente_ — CT-e/MDF-e não construído (P3 backlog)

**Como** financeiro de gráfica que entrega
**Quero** emitir CT-e (transporte) e MDF-e (manifesto) automaticamente quando OS sai pra entrega
**Para** estar legal — Ajustes SINIEF abr/2026 tornaram alguns itens obrigatórios

**DoD:**
- [ ] CT-e modelo 57 + MDF-e modelo 58 via sped-nfe
- [ ] Trigger: OS.status='em_entrega' → emite CT-e
- [ ] Multi-tenant + retry
- [ ] Integração com Modules/NfeBrasil pipeline

**Concorrência:** Calcgraf ✅, Calcme ✅, Bling/Omie ✅. **oimpresso ❌** (gap #3 comparativo Capterra).

---

### US-COMVIS-017 · Importação massiva de clientes/produtos do legacy OfficeImpresso — **P0**

> **Área:** Onboarding
> **Reusa:** [Migration Factory ADR 0119](../../decisions/0119-migration-factory-capacidade-institucional.md)

**Implementado em:** _pendente_ — conector Firebird + mapeamento legacy→comvis não construído no módulo (skill de snapshot é ferramenta externa, não código do módulo)

**Como** dono migrando do OfficeImpresso Delphi
**Quero** trazer clientes (CPF/CNPJ + endereço + histórico OS) + produtos + saldos abertos AR/AP em 1 clique
**Para** não digitar 5.000 cadastros do zero

**DoD:**
- [ ] Conector Firebird .FDB (skill `officeimpresso-financial-snapshot` reuso)
- [ ] Mapeamento: clientes_legacy → contacts; produtos_legacy → comvis_materiais; OS abertas → orcamentos pendentes
- [ ] Anonimização opcional pra demo (PIIs reais [REDACTED])
- [ ] Dry-run report antes de gravar
- [ ] Multi-tenant: importa pra business_id alvo

**Concorrência:** Bling ✅, Omie ✅ (genéricos com importer maduro). Verticais: ❌ todos. **oimpresso 🟡** — base UltimatePOS importer existe.

---

### US-COMVIS-018 · Loja whitelabel pra catálogo público — **P3**

> **Área:** Comercial
> **Rota:** `GET /b/{slug}` página pública

**Implementado em:** _pendente_ — mini-site whitelabel público não construído (P3 backlog)

**Como** dono
**Quero** ter mini-site público com catálogo de produtos (banner, lona, fachada) com preço-base e foto
**Para** atrair lead orgânico SEO sem contratar agência

**DoD:**
- [ ] Tema único whitelabel (cor + logo + endereço configurável)
- [ ] Listagem produtos com SEO meta
- [ ] CTA "fazer orçamento" → US-COMVIS-010
- [ ] Subdomínio próprio ou domínio cliente

**Concorrência:** Alfa ✅, Calcme 🟡. **oimpresso ❌**.

## 4. Concorrentes verticais

### 4.1 Mubisys (Mubi Sistemas) — Barueri/SP — 13 anos

- 14k+ usuários, 1.800+ empresas (claim)
- SaaS cloud puro + apps mobile iOS/Android
- **Diferencial forte:** MubiDrive DAM (150+ TB), 4.9/5 em 300+ reviews próprios
- **Calcanhar documentado:** "sistema engessado sem possibilidade de integração ou consulta de dados" ([Reclame Aqui fev/2023](https://www.reclameaqui.com.br/mubi-sistemas/sistema-engessado-sem-possibilidade-de-integracao-ou-consulta-de-dados-bom_PlMWx0_YDQRfinlQ/))
- Stack PHP tradicional (`?app=` URL)
- Pricing opaco, trial 7 dias

### 4.2 Zênite Sistemas (GE 4.0 / GWorks Enterprise) — BH/MG — 32 anos

- 2.200+ gráficas atendidas (claim)
- **Diferencial forte:** coleta automática de dados de máquinas (IoT), Mapa RKW, Módulo Balcão
- Hybrid web+desktop em migração
- **Calcanhar:** instabilidade fim-de-semana ([Reclame Aqui](https://www.reclameaqui.com.br/zenite-sistemas/zenite-sistemas-uma-pessima-escolha-para-comunicacao-visual_EmZx7mAtts45a2LE/)), sem app mobile, base envelhecida
- Endorsement Singrafs/Assingrafs

### 4.3 Calcgraf — São Paulo/SP — 40 anos

- 1.000+ implantações, 2M orçamentos/mês
- **Diferencial forte:** **pós-cálculo** formal (único do mercado), SPED+CT-e+MDF-e completo, NetCalc gratuito até 3 vendedores
- Mid/large market industrial offset/embalagem
- **Calcanhar:** overengineering pra pequena gráfica rápida, stack legacy 40 anos
- Cases públicos (ADEgraf, Prefeitura BH)

### 4.4 Calcme — Blumenau/SC

- 1.000+ empresas (claim), Calcme3D pra marcenaria
- **Diferencial forte:** Chatme (WhatsApp), Assiname (assinatura digital), Calcpay (cobrança), 3D
- **Calcanhar:** **4 reclamações Reclame Aqui sérias** padrão "trial promete, contrato engessa" ([RA 1](https://www.reclameaqui.com.br/calcme-sistemas/calcme-sistemas-sistema-facil-para-adquirir-mas-que-nao-funciona-e-nada_DIhIlFBd5TvAWnG9/), [RA 2](https://www.reclameaqui.com.br/calcme-sistemas/nao-cumpre-o-que-promete_D48IewhtKuLCApZM/)), importação manual produto, PDV duplica valor, sem reembolso

### 4.5 Alfa Networks — Limeira/SP

- SaaS + trial 7 dias
- **Diferencial:** loja virtual integrada, cashback embutido, CNAB 240 (6 bancos)
- **Calcanhar:** treinamento ineficiente reclamado, sem CRM, sem IA, tempo médio resposta RA 20d 14h

### 4.6 Visua — Joinville/SC — 17 anos

- **Diferencial forte:** FPV (Formação de Preço de Venda), checklist de instalação (real diferencial)
- Hybrid Win7+ desktop + Visua Web parcial
- **Calcanhar:** sem mobile, sem API pública, sem IA — só CRUD bem feito

## 5. Diferenciais oimpresso

| Diferencial | oimpresso | Mubisys | Zênite | Calcgraf | Calcme | Alfa | Visua |
|---|---|---|---|---|---|---|---|
| **Jana IA conversacional + memória persistente** ([ADR 0035](../../decisions/0035-stack-ai-canonica-wagner-2026-04-26.md)) | ✅ em construção | ❌ | ❌ | ❌ | 🟡 (WhatsApp não-IA) | ❌ | ❌ |
| **NFe automática boleto pago** (US-RB-044 entregue) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Multi-tenant Tier 0** ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)) | ✅ | 🟡 | 🟡 | ❌ | ❌ | ❌ | ❌ |
| **Stack moderna** (Laravel 13.6 + Inertia v3 + React 19 + Tailwind 4) | ✅ | ❌ PHP trad | 🟡 migrando | ❌ legacy 40a | 🟡 | 🟡 | ❌ Win7 desktop |
| **MCP server governado** ([ADR 0053](../../decisions/0053-mcp-server-governanca-como-produto.md)) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Constituição v2 + ADRs append-only** ([ADR 0094](../../decisions/0094-constituicao-v2-7-camadas-8-principios.md)) | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Demo honesta (cliente piloto público)** | ✅ ROTA LIVRE | ❌ | ❌ | 🟡 cases | ❌ | ❌ | 🟡 |

**Wedge primário:** *"O ERP de comunicação visual com IA contextual + NFe-de-boleto-pago + transparência radical (cliente piloto telefonável). Os outros têm cálculo m². Só nós fechamos o loop até o boleto pago disparar a nota — e ainda respondemos no chat às 22h."*

## 6. Arquitetura técnica

### 6.1 Estrutura de diretórios

```
Modules/ComunicacaoVisual/   ← a criar
├── Config/
│   ├── config.php
│   └── permissions.php       ← Spatie permissions: comvis.orcamento.{view,create,update}, comvis.os.*, comvis.material.*
├── Database/
│   ├── Migrations/
│   │   ├── create_comvis_materiais_table.php
│   │   ├── create_comvis_orcamentos_table.php
│   │   ├── create_comvis_orcamento_itens_table.php
│   │   ├── create_comvis_os_table.php
│   │   ├── create_comvis_os_etapas_table.php
│   │   ├── create_comvis_apontamentos_table.php
│   │   ├── create_comvis_maquinas_table.php
│   │   ├── create_comvis_instalacoes_table.php
│   │   └── seed_comvis_tributacao_padrao_cnae_1813.php
│   └── Seeders/
├── Entities/                ← Eloquent Models (com BusinessIdScope global)
│   ├── Material.php
│   ├── Orcamento.php
│   ├── OrcamentoItem.php
│   ├── Os.php
│   ├── OsEtapa.php
│   ├── Apontamento.php
│   ├── Maquina.php
│   └── Instalacao.php
├── Http/
│   ├── Controllers/
│   │   ├── DataController.php       ← UltimatePOS hooks: user_permissions, modifyAdminMenu, superadmin_package
│   │   ├── InstallController.php    ← 3 rotas obrigatórias (status, install, uninstall) — RUNBOOK-criar-modulo
│   │   ├── OrcamentoController.php
│   │   ├── OsController.php
│   │   ├── MaterialController.php
│   │   ├── MaquinaController.php
│   │   ├── ApontamentoController.php
│   │   ├── InstalacaoController.php
│   │   ├── PosCalculoController.php
│   │   └── OrcamentoPublicoController.php  ← rota pública, sem auth, com captcha
│   ├── Middleware/
│   └── Requests/
├── Listeners/
│   ├── BoletoPagoEmiteNFCe.php       ← reusa US-RB-044 + decide NFC-e ou NFSe
│   └── OsConcluidaEmiteNFSe.php
├── Jobs/
│   ├── ImportarLegacyOfficeImpresso.php  ← Firebird → MySQL
│   └── BulkUpdateMateriaisJob.php
├── Resources/
│   ├── views/  (mínimo Blade — 99% Inertia)
│   └── lang/
├── Routes/
│   ├── web.php
│   └── api.php
├── Services/
│   ├── OrcamentoCalculator.php       ← cálculo m² + extras
│   ├── PosCalculoService.php
│   ├── ApontamentoService.php
│   └── OnboardingComvisService.php   ← wizard CNAE 1813
├── Tests/
│   ├── Feature/
│   └── Unit/
├── module.json
└── composer.json
```

Frontend Inertia em `resources/js/Pages/ComunicacaoVisual/` seguindo Cockpit Pattern V2 ([ADR 0110](../../decisions/0110-cockpit-pattern-v2-canon-list-detail.md)) com `.charter.md` ao lado de cada Page (S4+).

### 6.2 Extensions UltimatePOS

- **Variation custom fields** em `variations` table: `largura_padrao_m`, `altura_padrao_m`, `gramatura_g_m2`, `categoria_comvis` (lona/vinil/ACM/tela)
- **DataController hooks** registrados em `Modules/ComunicacaoVisual/Http/Controllers/DataController.php`:
  - `user_permissions()` — Spatie roles
  - `modifyAdminMenu()` — sidebar entries
  - `superadmin_package()` — feature flags por business
- **Eloquent global scope** `BusinessIdScope` em todas Models (skill `multi-tenant-patterns` Tier A — [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md))
- **Tabela `business.vertical_id`** apontando pra `verticals.slug='ComunicacaoVisual'` (ADR 0121 §P4)
- **Quadro do PCP do Modules/Producao** pra etapas da OS (US-COMVIS-003, ADR 0431/0436), pelo contrato `App\Contracts\Producao\ProgramacaoDaOs`. Até 2026-10 o plano era reusar o Kanban do Modules/Repair
- **Reuso Modules/NfeBrasil** pra fiscal (US-COMVIS-006/008/009/016)
- **Reuso Modules/Jana** pra IA (US-COMVIS-013/014)
- **Reuso Modules/RecurringBilling** pra trigger boleto pago (US-COMVIS-009)

### 6.3 Schema essencial

```sql
-- comvis_materiais
id, business_id (FK + scope), nome, categoria, gramatura_g_m2,
preco_custo_m2, preco_venda_m2, minimo_m2, fornecedor_id,
ncm, cfop_padrao, csosn_padrao, ativo, created_at, updated_at

-- comvis_orcamentos
id, business_id, contato_id (FK contacts), vendedor_id (FK users),
status (rascunho|enviado|aprovado|reprovado|virou_os),
subtotal, extras, instalacao, entrega, total,
data_validade, observacao, created_at, updated_at

-- comvis_orcamento_itens
id, orcamento_id, material_id, largura_m, altura_m, qtd, area_m2_calc,
preco_m2_aplicado, acabamentos_json, subtotal_item

-- comvis_os
id, business_id, orcamento_id, codigo (sequencial biz),
status_etapa_atual (FK comvis_os_etapas),
data_prazo, data_conclusao, valor_total, valor_recebido

-- comvis_os_etapas
id, os_id, etapa (design|prepress|impressao|acabamento|instalacao|entrega),
responsavel_id, data_inicio, data_fim, custo_previsto, custo_real,
observacao, anexos_json

-- comvis_maquinas
id, business_id, modelo, fabricante, tipo (eco_solvente|uv|latex|sublimacao),
cartuchos_json, custo_tinta_ml_padrao, ativo

-- comvis_apontamentos
id, business_id, maquina_id, os_id, operador_id,
inicio, fim, m2_impresso, consumo_tinta_json, midia_consumida_m2

-- comvis_instalacoes
id, business_id, os_id, equipe_json, data_agenda, data_realizada,
endereco_json, lat_lng, foto_pre, foto_pos, assinatura_cliente,
nfse_id (FK nfe_documents), comissao_calculada
```

Todos com `business_id` indexado + FK + global scope (Tier 0 IRREVOGÁVEL).

## 7. Roadmap 12 meses

> Roteiro escrito em 2026-05. As datas M1-M5 já passaram; o que entrou de fato está na linha `**Implementado em:**` de cada US, não nesta tabela. Repriorizar é decisão [W].

| Mês | Fase | Entregas | Métrica de saída |
|---|---|---|---|
| **M1** (jul/26) | Foundation | Module scaffold + DataController + InstallController + 3 migrations core (materiais, orcamentos, os) + Charter inicial | `php artisan module:install ComunicacaoVisual` funciona em dev |
| **M2** (ago/26) | Pricing core | US-COMVIS-001 + US-COMVIS-002 + US-COMVIS-006 (tributária CNAE) + Pest tests | Vendedor consegue calcular orçamento m² lona/vinil/ACM em <2min |
| **M3** (set/26) | PCP + 1ª piloto | US-COMVIS-003 (Kanban via Repair) + US-COMVIS-017 (importer OfficeImpresso) + 1ª piloto migrada (Vargas/Extreme/Gold a confirmar) | 1 cliente real pagando R$ [redacted Tier 0]-499/m módulo |
| **M4** (out/26) | Producao + Fiscal | US-COMVIS-004 (apontamento) + US-COMVIS-005 (pós-cálculo) + US-COMVIS-009 (NFe-de-boleto adapter) | Pós-cálculo mostra margem real OS na piloto |
| **M5** (nov/26) | Servicos + comissão | US-COMVIS-007 (instalação) + US-COMVIS-008 (NFSe — após Modules/NFSe) + US-COMVIS-011 (comissão) | Fluxo fachada/instalação ponta-a-ponta |
| **M6** (dez/26) | Network effect base | 2ª piloto migrada + dashboard benchmark setor (média margem comvis) + case Vargas público | 2 clientes pagantes; case demonstrável |
| **M7-M9** (jan-mar/27) | IA + Mobile | US-COMVIS-013 (Jana bulk update) + US-COMVIS-014 (Jana 22h) + US-COMVIS-010 (provador online) + US-COMVIS-015 (cartuchos máquina) + responsividade mobile-first | 3 clientes pagantes; Jana respondendo perguntas reais |
| **M10-M12** (abr-jun/27) | Escala | 3ª/4ª piloto + US-COMVIS-016 (CT-e/MDF-e) + US-COMVIS-018 (whitelabel) + US-COMVIS-012 (DAM básico) | **5 clientes pagantes; ARR R$ [redacted Tier 0]-60k; 2 cases públicos** |

## 8. Estratégia de migração — 6 saudáveis OfficeImpresso

Base [Migration Factory ADR 0119](../../decisions/0119-migration-factory-capacidade-institucional.md). Receita por cliente:

| Etapa | Owner | Esforço |
|---|---|---|
| 1. Snapshot financeiro pré-venda (skill `officeimpresso-financial-snapshot`) | Wagner | 2h |
| 2. Apresentação personalizada (mostrando receita real do cliente extraída do .FDB) | Wagner | 1h |
| 3. Aceite + assinatura (Calcme tem Assiname; usar DocuSign ou doc PDF + WhatsApp) | Wagner | 1h |
| 4. Criar `business_id` novo + `vertical_id=ComunicacaoVisual` | Felipe | 1h |
| 5. Importação clientes/produtos/saldos abertos via US-COMVIS-017 (Firebird → MySQL) | Claude IA-pair + Felipe | 8h |
| 6. Onboarding wizard Jana detecta CNAE 1813 + pré-popula tributária | sistema | 0h (auto) |
| 7. Treinamento + go-live (Larissa-style — vídeo curto + WhatsApp suporte) | Maiara | 16h |
| 8. Canary 7d (cliente roda em paralelo OfficeImpresso) | cliente | 7d wallclock |
| 9. Cutover final (desliga OfficeImpresso) + monitor 30d | Felipe | 4h |

**Esforço total por piloto: ~33h time interno + 7d canary + 30d monitor.** Com IA-pair Claude ([ADR 0106](../../decisions/0106-recalibracao-velocidade-fator-10x-ia-pair.md)), etapa 5 (importação) cai de 8h pra 1h após conector reusado.

### Ordem sugerida (priorizar primeiro)

Quando snapshot financeiro de cada um estiver pronto, priorizar quem tem:
1. Maior GMV (mais ARR potencial)
2. Maior dor explícita com Delphi (drives migration urgency)
3. Geografia próxima (suporte presencial possível) — Maiara/Wagner em SC, ROTA LIVRE em SC
4. Já é B2B com NFe (pra logo provar US-COMVIS-009)

## 9. Métricas de sucesso 12m

| Métrica | Baseline (M0) | M6 | M12 | Crítica |
|---|---|---|---|---|
| Clientes pagantes Modules/ComunicacaoVisual | 0 | 2 | **3-5** | <2 = re-avaliar tese |
| ARR módulo (R$/ano) | 0 | R$ [redacted Tier 0]k | **R$ [redacted Tier 0]-60k** | <R$ [redacted Tier 0]k = pivotar |
| US entregues (de 18 totais) | 0 | 11 (P0+P1 core) | **15** | <12 = stack mal calibrado |
| Cases públicos clicáveis | 0 | 1 | **2** | (transparência radical) |
| Pós-cálculo: gráficas com margem real visível | 0 | 1 | 3 | (diferencial vs Mubisys) |
| Bug crítico em produção | n/a | <1/mês | <1/trimestre | (Pest gate ADR 0094) |
| Churn módulo | n/a | 0% | <10%/ano | (review trigger ADR 0121) |

**Meta convergente com [ADR 0022](../../decisions/0022-meta-5mi-ano-financeira.md):** Modules/ComunicacaoVisual contribui R$ [redacted Tier 0]-60k ARR de R$ [redacted Tier 0]M total (1-2% no M12). Multi-vertical é a tese, não vertical único.

## 10. Anti-padrões — o que NÃO fazer

1. ❌ **Copiar feature-set Mubisys e cobrar 30% menos** — Caminho A rejeitado em [comparativo Capterra](../../comparativos/oimpresso_vs_concorrentes_capterra_2026_04_25.md). Sem narrativa, sem diferencial, perde por base instalada.
2. ❌ **Construir SEM cliente piloto pagante real** — viola [ADR 0105](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md). Antes de M3 ter 1ª piloto migrada, não escalar features além de P0.
3. ❌ **Hard-code CNAE 1813 / vocabulário gráfico no núcleo** — quebra [ADR 0121 §P1](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) (núcleo é horizontal). Tudo específico vai em `Modules/ComunicacaoVisual/`.
4. ❌ **Reutilizar Modules/Repair com "vehicle"/"placa"/"box" no UI** — [Modules/Repair §P8](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md) é shared infra; ComVis precisa override de labels (OS, etapa, cliente — não placa/veículo).
5. ❌ **Esquecer `business_id` global scope em qualquer Model nova** — Tier 0 IRREVOGÁVEL ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)). Skill `multi-tenant-patterns` enforce.
6. ❌ **Daemon/job pesado no Hostinger** — [ADR 0062](../../decisions/0062-separacao-runtime-hostinger-ct100.md). Apontamento real-time, importer Firebird, Jana embeddings → CT 100. App web → Hostinger.
7. ❌ **PII real (CPF/CNPJ ROTA LIVRE/Vargas/etc) em PR/commit/log** — skill `commit-discipline` Tier A. `[REDACTED]` ou `PiiRedactor`.
8. ❌ **Vender "concorrente do Mubisys" antes de provar 1 case real** — wedge é "transparência radical com cliente piloto telefonável", não feature-parity.
9. ❌ **Construir DAM/MubiDrive own-built de cara** (US-COMVIS-012 P2) — Mubisys investiu anos. Começar com S3-compatible (Wasabi/Minio CT 100) + Uppy upload chunked; UI básica suficiente.
10. ❌ **Implementar SPED contábil completo** — gap explícito; deixar pra contador externo. Foco em SPED fiscal (já reusa NfeBrasil).
11. ❌ **Cálculo m² em frontend** sem servidor validar — rule R-COMVIS-001: server-side authoritative pra evitar manipulação preço.
12. ❌ **App mobile nativo M1-M6** — adiável 12m se Inertia/React mobile-first (Tailwind 4 responsive) + PWA cobrir o caso de uso "vendedor in-loco".
13. ❌ **Onboarding sem wizard Jana** — gráficas pequenas não pagam consultor implantação. Jana detecta CNAE 1813 e pré-popula. Caso contrário, churn alto.
14. ❌ **Esquecer `php artisan module:install` rotas obrigatórias** — RUNBOOK-criar-modulo §3 rotas Install (status, install, uninstall) senão botão fica sem ação ([ADR 0024](../../decisions/0024-instalacao-1-clique-modulos.md)).
15. ❌ **Migrar 6 pilotos em paralelo** — escala humana 5 pessoas. Migration Factory rolling: 1 piloto por mês, depois 2/mês após M6 (curva aprendizado).

---

## 11. Pipeline FSM canônico Comunicação Visual ([ADR 0143](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md))

> Sessão 2026-05-12 marcou FSM Pipeline canônico LIVE em prod biz=1 (40+ PRs ~10h). ComVis **reusa fundação canon** `sale_processes` + `sale_process_stages` + `ExecuteStageActionService` + `GuardsFsmTransitions` — não duplica fundação. Stages CV-específicos cadastrados PER-business via processo seed "OS Comunicação Visual".
>
> Detalhes arquiteturais em [proposal ADR `comunicacao-visual-modulo-canonico`](../../decisions/proposals/drafts/comunicacao-visual-modulo-canonico.md) §D2.

### 11.1 Stages canônicos CV (13 ativos + 4 laterais + 2 terminais)

```
quote_draft (initial)
  → quote_sent
  → quote_approved
  → arte_em_aprovacao              ← split do "aprovado" pra ciclo designer→cliente
  → arte_aprovada
  → aguardando_maquina             ← OPCIONAL — habilitado per-business (Extreme PCP industrial); off pra Gold comvis sob demanda
  → em_impressao
  → impressao_concluida
  → aguardando_acabamento          ← 1 stage genérico; sub-itens corte/ilhós/costura/perfuração via acabamento_json
  → acabamento_concluido
  → aguardando_instalacao          ← SKIP se instalacao_tipo='cliente_busca' (jump direto pra entregue_completo)
  → em_instalacao
  → instalado_aguardando_aprovacao_final  ← cliente recebe foto pós + assina digital
  → entregue_completo (T)

Laterais (transitam pra estados não-terminais):
  → rejeitar_arte → arte_em_aprovacao (loop volta + side-effect NotificarDesigner)
  → refazer_impressao → em_impressao (side-effect ConsumirEstoqueExtra + AlertaMargemNegativa)
  → reagendar_instalacao → aguardando_instalacao (side-effect AtualizarAgendaEquipe)

Terminais laterais:
  → cancelado (T)            ← qualquer stage não-terminal; side-effect CancelarVendaCascade (libera reserva + cancela NFe se já emitida + estorna boleto)
  → garantia_acionada (T)    ← pós entregue_completo; abre OS filha tipo "garantia"
```

### 11.2 Actions críticas (🔒 — RBAC obrigatório + audit + side-effects)

| Action | Roles permitidas | Side-effects | Anti-hook charter |
|---|---|---|---|
| `enviar_para_aprovacao_arte` | designer, gerente | `NotificarClienteAprovacaoArteJob` (WhatsApp ADR 0117) | Respeita `whatsapp_consent` LGPD |
| `aprovar_arte` 🔒 | sistema (via link público token) ou gerente | freeze arte_url (imutável daqui) | Bloqueia recálculo m² (#2) |
| `iniciar_impressao` 🔒 | operador, gerente | — | NUNCA dispara plotter auto (#1) |
| `concluir_impressao` 🔒 | operador, gerente | `ConsumirEstoque` substrato (m² lona da reservation) | — |
| `concluir_acabamento` 🔒 | operador, gerente | — | — |
| `concluir_instalacao` 🔒 | instalador, gerente | unlock `faturar`; gera assinatura cliente + GPS (LGPD-consent) | NUNCA marca auto "concluído" (#5) |
| `emitir_nfe_e_nfse` 🔒 | gerente, financeiro | dispatch `EmitirNfeJob` + `EmitirNfseJob` PARALELO (ver §13) | NUNCA emite fiscal auto (#3) |
| `cancelar_os` 🔒 | gerente | `CancelarVendaCascade` (libera reserva + cancela docs + estorna boleto) | NUNCA cancela NFe autorizada sem fluxo formal (#9) |
| `aplicar_garantia` 🔒 | gerente | abre OS filha tipo garantia | — |

### 11.3 Override per-business (stages opcionais)

Cada gráfica habilita/desabilita stages via `sale_process_stages.business_id` FK + flag `is_active`:

| Stage | Gold (comvis sob demanda) | Extreme (industrial PCP) | Razão |
|---|:-:|:-:|---|
| `aguardando_maquina` | OFF | **ON** | Gold zero PCP industrial; Extreme 52k linhas centro_trabalho |
| `arte_em_aprovacao` | ON | ON | universal |
| `aguardando_acabamento` | ON | ON | universal |
| `aguardando_instalacao` | ON (50% das OS) | ON (30% das OS) | both atendem fachada |

---

## 12. Schema proposto `Modules/ComunicacaoVisual/Entities`

> Detalhes em [proposal ADR §D1+§schema](../../decisions/proposals/drafts/comunicacao-visual-modulo-canonico.md). Todas tabelas com `business_id` indexado + FK + global scope (Tier 0 [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

### 12.1 Tabelas (6 core + 2 opcionais)

| Tabela | Tipo | Campos críticos | FK chave |
|---|---|---|---|
| `cv_substratos` | catálogo | nome, categoria (lona/vinil/adesivo/acm/tela/mdf/neon/letra_caixa), gramatura_g_m2, preco_custo_m2, preco_venda_m2, minimo_m2, ncm, cfop_padrao, csosn_padrao | business_id, fornecedor_id |
| `cv_acabamentos` | catálogo | nome, tipo ENUM(m_linear/unitario/m2/fixo), preco DECIMAL(8,2) | business_id |
| `cv_instalacoes_catalogo` | catálogo | nome, preco_base, preco_m2, preco_km, exige_nr35, ferramentas_necessarias_json | business_id |
| **`cv_ordens_producao`** | transacional | codigo, contato_id, current_stage_id (FK sale_process_stages), substrato_id, largura_m, altura_m, qtd, area_m2 GENERATED, acabamento_json, instalacao_tipo ENUM, endereco_instalacao_json, equipamentos_necessarios_json, arte_url, arte_aprovada_em, estimated_completion, prazo_prometido (mapeia PROJETO_DT_FIM Delphi — `_LICOES-CRITICAS.md` §3), commission_distribution_json (§14), subtotal, extras, total | business_id, transaction_id (FK opcional pro fiscal), orcamento_id |
| `cv_instalacoes` | execução | equipe_user_ids_json, data_agendada, data_realizada, foto_pre_url, foto_pos_url, assinatura_cliente_url, lat_lng_inicio POINT, lat_lng_fim POINT | business_id, ordem_id, nfse_emissao_id (FK nfe_documents NULLABLE) |
| `cv_orcamentos` | transacional | status (rascunho/enviado/aprovado/reprovado/virou_os), subtotal, extras, instalacao, entrega, total, data_validade, observacao | business_id, contato_id, vendedor_id |

**Opcionais (Extreme/PCP industrial):**

| Tabela | Tipo | Razão | Ativação |
|---|---|---|---|
| `cv_maquinas` | catálogo plotters | Roland/Mimaki/HP Latex + cartuchos CMYK json | per-business flag |
| `cv_apontamentos` | execução | inicio, fim, m2_impresso, consumo_tinta_json | per-business flag |

### 12.2 Decisão "campos em cv_ordens_producao direto vs sub-tabelas"

| Campo | Decisão | Razão |
|---|---|---|
| `acabamento_json` | JSON inline | Catalog estável (5-10 opções); busca analytics secundária via JSON_EXTRACT MySQL 8+ |
| `commission_distribution_json` | JSON inline | Multi-papel flexível; promover pra `cv_commission_lines` quando gráfica >100 OS/m |
| `equipamentos_necessarios_json` | JSON inline | Pequeno (3-8 items), não FK |
| `endereco_instalacao_json` | JSON inline | Snapshot momento agendamento; histórico cliente em `contacts.address` |
| `substrato_id` | FK direta | Reutilização alta + busca por substrato comum |
| `current_stage_id` | FK direta (FSM canon) | Gateway obrigatório `ExecuteStageActionService` |

---

## 13. Vinculação NFe55 + NFSe56 simultânea ([CASO-PRATICO](../Sells/CASO-PRATICO-OS-COMUNICACAO-VISUAL.md))

### 13.1 Caso prático canônico

> Wagner referência sessão 2026-05-10. Banner R$ [redacted Tier 0] (mercadoria — NFe55) + Instalação R$ [redacted Tier 0] (serviço — NFSe56) = 1 OS = 2 documents.

```
cv_ordens_producao.id = 12345
  └── transaction_id = 99999 (cria 1 Transaction Sells)
       ├── transaction_documents poly:
       │     ├── doc_type=nfe55  · doc_id=789 · value=350.00 · status=authorized (banner)
       │     ├── doc_type=nfse56 · doc_id=44  · value=200.00 · status=authorized (instalação LC 17.06)
       │     └── (opcional) doc_type=mdfe58 · doc_id=12 · value=550.00 (transporte >R$ [redacted Tier 0])
       └── total Transaction = R$ [redacted Tier 0] = total documentado ✓
```

### 13.2 Action FSM `emitir_nfe_e_nfse` 🔒 — side-effect dispatch PARALELO

```php
class EmitirNfeENfseSideEffect implements StageActionSideEffect
{
    public function execute(OrdemProducaoCv $os): void
    {
        DB::transaction(function() use ($os) {
            // Item 1: banner = NFe55
            if ($os->valor_substrato > 0) {
                EmitirNfeJob::dispatch(
                    business_id: $os->business_id,
                    ordem_id: $os->id,
                    item: 'substrato',
                    value: $os->valor_substrato,
                    ncm: $os->substrato->ncm,
                    cfop: $os->substrato->cfop_padrao,
                    csosn: $os->substrato->csosn_padrao,
                )->onQueue('fiscal');
            }
            // Item 2: instalação = NFSe56 (modelo nacional NT 2024-001)
            if ($os->valor_instalacao > 0) {
                EmitirNfseJob::dispatch(
                    business_id: $os->business_id,
                    ordem_id: $os->id,
                    value: $os->valor_instalacao,
                    item_lc: '17.06',           // Publicidade
                    iss_municipio: $os->endereco_instalacao->municipio_ibge,
                )->onQueue('fiscal');
            }
        });
    }
}
```

**Falha 1 NÃO bloqueia o outro** — retry exponencial independente 24h.

### 13.3 UI tela `/comvis/ordens/{id}` card "Documentos Fiscais"

```
┌─ Documentos Fiscais (2) ────────────────────────────┐
│ ✅ NFe 55  nº 789      R$ [redacted Tier 0]   Banner          │
│ ✅ NFSe 56 nº 44       R$ [redacted Tier 0]   Instalação      │
│                                                     │
│ Total documentado: R$ [redacted Tier 0] = total OS ✓          │
└─────────────────────────────────────────────────────┘
```

### 13.4 Wedge competitivo

| Concorrente | Comportamento | Problema |
|---|---|---|
| **Mubisys/Zênite/Calcgraf** | 2 vendas SEPARADAS | Cadastro duplo + financeiro duplo + estoque descasado |
| **Bling/Omie horizontal** | Suporte NFSe parcial (emissor municipal direto) | Vai parar com adesão obrigatória NT 2024-001 |
| **oimpresso** | 1 OS → 1 Transaction → 2 documents | Cadastro único, financeiro unificado, FSM canon |

---

## 14. Comissão multi-vendedor/instalador via `commission_distribution_json`

### 14.1 Cenário Gold/Extreme típico

- **Vendedor calcula+aprova:** 5% sobre total OS
- **Designer faz arte:** R$ [redacted Tier 0] fixo por OS
- **Instalador externo:** 30% sobre `valor_instalacao` apenas

### 14.2 Schema JSON `cv_ordens_producao.commission_distribution_json`

```json
[
  {"user_id": 12, "papel": "vendedor",   "tipo": "pct_total",         "valor": 5.0,  "calculado_brl": 27.50},
  {"user_id": 19, "papel": "designer",   "tipo": "fixo",              "valor": 50.0, "calculado_brl": 50.00},
  {"user_id": 7,  "papel": "instalador", "tipo": "pct_instalacao",    "valor": 30.0, "calculado_brl": 60.00}
]
```

Tipos suportados: `pct_total`, `pct_subtotal`, `pct_instalacao`, `pct_acabamento`, `fixo`, `por_m2`.

### 14.3 Trigger comissão

Action FSM `concluir_instalacao` (default) ou `marcar_pago` (override per-business `business.comvis_settings.comissao_sobre = 'recebido'`) dispatcha:

```php
CalcularComissaoOsJob::dispatch(
    business_id: $os->business_id,
    ordem_id: $os->id,
);
```

Job lê `commission_distribution_json`, calcula valores, cria lançamentos `comissao_pendente` em `Modules/Financeiro`. Audit log preservado.

### 14.4 Limitações conhecidas (V1)

- ❌ Sem FK validation no JSON — `user_id` inválido detectado só no Job. Mitigação: Pest test guard.
- ❌ Sem analytics agregadas DB-side ("top vendedores trimestre") — Service lê via JSON_EXTRACT (MySQL 8+ ok). Promover pra `cv_commission_lines` quando gráfica >100 OS/m.

---

## 15. User stories adicionais — US-COMVIS-NEW-NNN

> Complementam as 18 US base (§3). Recalibradas ADR 0106 (fator 10x IA-pair).

### US-COMVIS-NEW-001 · Cadastrar processo FSM "OS Comunicação Visual" per-business — **P0**

> **Owner:** — (aguarda atribuição) · **Estimate:** 4h IA-pair · **Status:** todo · **Blocked_by:** ADR proposal accepted + scaffold módulo (Fase 1)

**Como** dono de gráfica novo onboarding
**Quero** que ao instalar Modules/ComunicacaoVisual no meu business, o processo FSM "OS Comunicação Visual" (13 stages + 6 actions críticas + 10 roles) seja cadastrado automaticamente
**Para** começar a usar o pipeline sem configuração manual

**Acceptance:**
- [ ] Seeder `FsmProcessoOsComvisSeeder` cadastra processo per-business no install do módulo
- [ ] Roles Spatie suffix `#{biz}`: `comvis.designer#{biz}`, `comvis.operador#{biz}`, `comvis.instalador#{biz}`, `comvis.gerente#{biz}`, `comvis.financeiro#{biz}`
- [ ] Stages opcionais (`aguardando_maquina`) cadastrados mas `is_active=false` default (gráfica industrial liga via admin)
- [ ] Pest test: instala módulo em biz=99 (cross-tenant test conforme `feedback_test_biz_99_cross_tenant_convention.md`) → 13 stages + 6 actions cadastrados + roles per-business

### US-COMVIS-NEW-002 · Sub-feature PCP gráfico industrial (Extreme `aguardando_maquina`) — **P1**

> **Owner:** — · **Estimate:** 8h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001 + sinal qualificado Extreme piloto

**Como** PCP de gráfica industrial (Extreme)
**Quero** habilitar stage `aguardando_maquina` no fluxo FSM
**Para** rastrear OS aguardando máquina específica (Roland/Mimaki) ocupada

**Acceptance:**
- [ ] UI admin permite gráfica habilitar/desabilitar stages opcionais via toggle
- [ ] `business.comvis_settings.stages_opcionais_ativos = ['aguardando_maquina']` JSON config
- [ ] Quando ativo: action `iniciar_impressao` exige `maquina_id` no payload; sem máquina disponível → stage `aguardando_maquina`
- [ ] Liberação máquina dispatcha event → tenta avançar stage seguinte automaticamente (com confirmação humana)
- [ ] Pest: smoke biz Extreme piloto end-to-end

### US-COMVIS-NEW-003 · Action FSM `emitir_nfe_e_nfse` paralelo dual-doc — **P0**

> **Owner:** — · **Estimate:** 6h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001 + Modules/NfeBrasil já entregue + US-SELL-014 transaction_documents poly entregue

**Como** financeiro de gráfica
**Quero** que ao concluir instalação + clicar "Emitir fiscal", AMBOS NFe55 (banner) E NFSe56 (instalação) sejam emitidos em paralelo
**Para** não emitir manualmente cada documento + 1 cadastro de OS

**Acceptance:**
- [ ] Action FSM `emitir_nfe_e_nfse` (🔒 gerente+financeiro role) dispatch `EmitirNfeJob` + `EmitirNfseJob` paralelo
- [ ] Falha 1 não bloqueia outro (retry exponencial 24h independente)
- [ ] Card UI "Documentos Fiscais" mostra status independente de cada doc
- [ ] Pest: caso prático banner R$ [redacted Tier 0] + instalação R$ [redacted Tier 0] → 2 documents criados em transaction_documents poly
- [ ] Smoke biz=gold real (após cutover) — emissão real SEFAZ + prefeitura

### US-COMVIS-NEW-004 · Workflow arte aprovação via WhatsApp link token — **P1**

> **Owner:** — · **Estimate:** 8h · **Status:** doing · **Blocked_by:** US-COMVIS-NEW-001 + ADR 0117 multi-números entregue + LGPD consent contacts

**Implementado em:** _pendente_ — parcial (UC-FLX-02, 2026-10-20): na OS por item do PCP (ADR 0436) o operador gera o link da prova (`POST /producao/ordens/{id}/aprovacao-arte`, token aleatório, só o sha256 no banco, 7 dias) e o cliente aprova ou pede alteração em `/arte/{token}` sem login, uso único; aprovar conclui a etapa "Aprovação do cliente" pelo motor (`SituacaoDaOrdem::aoConcluirEtapa`), recusar reabre a arte com o comentário. Serviço `AprovacaoArteService` do Modules/Producao; contrato UC-PCART-01..05 em `Producao/Apontamento/Index.casos.md`. Trava da arte (UC-PCV-11, 2026-10-21): depois de aprovada, trocar o arquivo (`POST /producao/ordens/{id}/arte/trocar`) reabre a aprovação com link novo, e a arte vigente (`GET /producao/ordens/{id}/arte`) segue a última aprovada. Envio pelo WhatsApp (UC-PCART-06, 2026-10-27): ao gerar ou trocar o link, `Modules/Producao/Services/EnvioDaProva.php` manda ao cliente da venda da OS pelo contrato `AvisaClienteWhatsapp` (LGPD e canal conferidos no Modules/Whatsapp), atrás da flag `producao.aprovacao_arte.whatsapp` (desligada); a resposta diz se saiu ou o motivo. Reenviar o link e enviar a nova prova pela fila do Painel (UC-PCART-07, 2026-10-27): `POST /producao/ordens/{id}/aprovacao-arte/reenviar` (`AprovacaoArteService::reenviar`) + botão em `Modules/Producao/Resources/js/Pages/Producao/Painel/_components/AcaoDaProva.tsx`; o link anterior deixa de valer. Falta: e-mail, aviso ao designer na recusa, URL `/b/{slug}/...`

**Como** designer de gráfica
**Quero** enviar arte (preview imagem) pelo WhatsApp pro cliente final, ele clicar link → ver preview → aprovar/rejeitar em 1 clique
**Para** reduzir ciclo aprovação de 2 dias pra 4h

**Acceptance:**
- [ ] Action `enviar_para_aprovacao_arte` dispatcha `NotificarClienteAprovacaoArteJob` (WhatsApp via número arte_id business)
- [ ] Mensagem contém link assinado curta-validade `/b/{slug}/arte-aprovacao/{token}` (7d, Laravel signed URL)
- [ ] Página pública (sem auth) renderiza preview + 2 botões (Aprovar / Solicitar alteração)
- [ ] Aprovar → dispatcha action FSM `aprovar_arte` em nome de `system_user` + log audit
- [ ] Solicitar alteração → action `rejeitar_arte` + campo motivo livre (notifica designer)
- [ ] LGPD: `contact.whatsapp_consent === true` antes de dispatch; fallback email se consent
- [ ] Sem nenhum canal → log warning + UI alerta "Cliente sem canal — contate manualmente"
- [ ] Pest: token expirado → 410; token válido após aprovação → 410 (one-time use)

### US-COMVIS-NEW-005 · Wizard onboarding CNAE 1813 via Jana detecta — **P2**

> **Owner:** — · **Estimate:** 3h · **Status:** todo · **Blocked_by:** Modules/Jana + Modules/NfeBrasil seed tributária

**Como** dono novo onboarding (criando business novo)
**Quero** que Jana detecte CNAE 1813-0/01 no cadastro do business e pré-popule NCMs/CFOPs/CSOSN
**Para** não precisar contador configurar 80 produtos

**Acceptance:**
- [ ] Hook em `BusinessCreated` listener: se `cnae_principal` começa com `1813`, ativa wizard ComVis
- [ ] Wizard cria 12 substratos padrão (lona 440g, lona 510g blackout, vinil adesivo, vinil perfurado, ACM 3mm, tela mesh, etc.) + 6 acabamentos (corte reto, corte vinco, ilhós, costura, perfuração, aplicação adesivo) + 3 instalações (fachada simples, fachada com escadote, fachada com andaime NR-35)
- [ ] Preço sugestão baseado em média mercado SC/SP (configurável)
- [ ] Wagner aprovou cada item via 1 clique
- [ ] Pest: business novo CNAE 1813 → wizard ativado + 21 itens cadastrados

### US-COMVIS-NEW-006 · Mapeamento Delphi `VENDA.SITUACAO` Gold → stage FSM — **P0**

> **Owner:** — · **Estimate:** 6h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001 + US-COMVIS-017 importer

**Como** engenheiro de migração
**Quero** mapear os 7 estados Gold textuais (`VENDA.SITUACAO`) pros stages CV-específicos
**Para** importar 29k vendas EM PRODUÇÃO + 7k FINALIZADA sem perder contexto

**Acceptance:**
- [ ] Map table dry-run: cada distinct value de `Cliente_09FEB1.VENDA.SITUACAO` mapeia pra 1 stage CV
- [ ] Validação Wagner cada mapeamento (manual approval gate)
- [ ] Bridge `cv_ordens_producao_legacy_map` com `business_id` global scope (Pattern 02)
- [ ] Importer preserva `created_at` legacy + adiciona `imported_at`
- [ ] Pest: dry-run em copy local Firebird Gold → 29k+7k stages atribuídos sem erro

### US-COMVIS-NEW-007 · Pós-cálculo ConsumirEstoque + AlertaMargem — **P1**

> **Owner:** — · **Estimate:** 10h · **Status:** todo · **Blocked_by:** US-COMVIS-005 + US-COMVIS-NEW-001 + apontamento US-COMVIS-004

**Como** dono de gráfica
**Quero** que ao concluir impressão, sistema calcule margem real (orçado vs realizado m² consumido + tinta + tempo etapa) e alerte se negativa
**Para** descobrir OS sangrando + ajustar tabela

**Acceptance:**
- [ ] Side-effect `ConsumirEstoque` registra `cv_apontamentos_consumo` snapshot
- [ ] Service `PosCalculoService::calcular($ordem)` retorna DTO com {orçado_brl, realizado_brl, margem_pct}
- [ ] Margem < orçado em >5pp → Event `MargemNegativaDetectada` → notificação passiva no Jana brief
- [ ] Action FSM `concluir_impressao` 🔒 chama `PosCalculoService::calcular`
- [ ] UI tela OS mostra card "Pós-cálculo" com breakdown auditável
- [ ] Pest: caso banner orçado 22% margem, realizado 15% → alerta gerado

### US-COMVIS-NEW-008 · Driver NFSe Floripa SC (ABRASF v2.04 SOAP) — **P1**

> **Owner:** — · **Estimate:** 14h · **Status:** todo · **Blocked_by:** Modules/NfeBrasil NFSe framework (PR #653 ADR 0143) + cert A1 sandbox Floripa + cliente piloto SC

**Como** financeiro de gráfica SC
**Quero** emitir NFSe modelo 56 automática pra Florianópolis
**Para** cumprir LC 116/2003 + adesão NT 2024-001

**Acceptance:**
- [ ] Implementa interface `NfseDriver` em `Modules/NfeBrasil/Services/NfseDrivers/NfseDriverFloripa.php`
- [ ] SOAP request ABRASF v2.04 → endpoint sandbox Floripa
- [ ] Retry exponencial 24h se SEFAZ/prefeitura down
- [ ] Cert A1 lido de **`Modules/NfeBrasil`** — tabela `nfe_certificados` via `CertificadoService`. O local do `.pfx` **não é repetido aqui**: o dono é o disk `nfe_certs` declarado em `config/filesystems.php`, que é quem o `CertificadoService` usa. Antes dizia o módulo `SRS`, que nunca guardou credencial e foi removido (ADR 0357)
- [ ] Pest: mock SOAP success path + 3 error paths (cert vencido, payload inválido, rejeitada)
- [ ] Smoke biz=gold real (se SC) ou biz=99 sandbox

### US-COMVIS-NEW-009 · UI Inertia Cockpit Pattern V2 — **P0**

> **Owner:** — · **Estimate:** 12h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001 + ADR 0110 Cockpit V2 + Repair KanbanBoard extraível

**Como** designer/atendente
**Quero** UI Inertia/React Cockpit Pattern V2 pra orçamento + listagem OS + drawer detail
**Para** consistente com Sells/Repair/Vestuario

**Acceptance:**
- [ ] `/comvis/orcamento/calcular` — form mobile-first + preview tempo real
- [ ] `/comvis/ordens` — Listagem com filtros (stage, cliente, vendedor) + DataTables ou React Table
- [ ] `/comvis/ordens/{id}` — drawer SaleSheet-style com pipeline FSM panel + timeline histórico + documents fiscais card
- [ ] Kanban PCP em `/comvis/pcp` — reusa componente `<KanbanBoard>` extraído pra `Components/shared/`
- [ ] Charter `.charter.md` ao lado de cada Page
- [ ] Tipografia + cores semânticas ADR 0110 (rose/emerald/amber/blue)
- [ ] Mobile-first apontamento (US-COMVIS-004)
- [ ] Pest browser MCP smoke biz=gold

### US-COMVIS-NEW-010 · Charter de cada Page Inertia — **P1** (governance gate)

> **Owner:** — · **Estimate:** 4h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-009

**Como** governance (S4+ charter-first Tier A)
**Quero** charter `.charter.md` ao lado de cada Page Inertia
**Para** garantir mission + non-goals + ux targets explícitos antes de Edit/Write

**Acceptance:**
- [ ] `OrcamentoCalculator.charter.md` ao lado de `OrcamentoCalculator.tsx`
- [ ] `OrdensProducaoIndex.charter.md` ao lado de `OrdensProducaoIndex.tsx`
- [ ] `OrdemProducaoShow.charter.md` (drawer) ao lado
- [ ] `PcpKanban.charter.md` ao lado
- [ ] Cada charter: mission 1 frase + goals 3 itens + non-goals 5+ itens + anti-hooks 5+ itens
- [ ] Validado via skill `charter-write` se disponível

### US-COMVIS-NEW-011 · Permission UI Spatie granular per-action FSM — **P0** (governance)

> **Owner:** — · **Estimate:** 4h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001

**Como** gerente RBAC
**Quero** atribuir roles Spatie (`comvis.designer#{biz}`, etc.) per-user via UI
**Para** controlar quem executa cada action FSM (designer aprova arte, financeiro emite fiscal, instalador conclui instalação)

**Acceptance:**
- [ ] UI admin `/admin/roles` lista roles ComVis per-business
- [ ] Atribuição user → role visível em `/admin/users/{id}/edit`
- [ ] Action FSM sem role compatível → 403 com mensagem clara
- [ ] Pest cross-tenant: user com role `comvis.designer#1` NÃO consegue aprovar arte em biz=2 (403)

### US-COMVIS-NEW-012 · Pest GUARD Tier 0 anti-hooks charter — **P0** (governance)

> **Owner:** — · **Estimate:** 6h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001

**Como** governance Tier 0
**Quero** Pest test guard pra cada anti-hook listado em `ComunicacaoVisual.charter.md` §7
**Para** detectar regressão de Tier 0 imediatamente

**Acceptance:**
- [ ] Test: NUNCA disparar plotter auto (test `iniciar_impressao` sem role → falha)
- [ ] Test: NUNCA recalcular m² pós-NFe (try update `area_m2` com NFe emitida → exception)
- [ ] Test: NUNCA emitir fiscal auto (test `emitir_nfe_e_nfse` sem role gerente → 403)
- [ ] Test: NUNCA cancelar OS com NFe autorizada sem fluxo (test ordem com NFe authorized + `cancelar_os` simples → exige fluxo)
- [ ] Test: NUNCA escrever em outro business_id (test biz=1 user tentando criar ordem biz=2 → 404)
- [ ] Test: NUNCA aplicar reajuste bulk >5% sem confirmação humana (test `bulk_update_substratos` 10% → REQUIRE_HUMAN_REVIEW)

### US-COMVIS-NEW-013 · Comissão multi-papel JSON Job — **P1**

> **Owner:** — · **Estimate:** 5h · **Status:** todo · **Blocked_by:** US-COMVIS-NEW-001 + Modules/Financeiro lançamento comissão

**Como** financeiro
**Quero** que ao concluir instalação (ou marcar pago), comissões dos papéis (vendedor + designer + instalador) sejam calculadas e lançadas
**Para** pagar correto na folha sem planilha paralela

**Acceptance:**
- [ ] `CalcularComissaoOsJob` lê `commission_distribution_json`
- [ ] Cria lançamentos `comissao_pendente` em `Modules/Financeiro` por papel
- [ ] Audit log com user, role, valor calculado, base, fórmula
- [ ] Override per-business: `business.comvis_settings.comissao_sobre = 'faturado'|'recebido'`
- [ ] Pest: caso 3 papéis (vendedor 5% + designer R$ [redacted Tier 0] + instalador 30% instalação) → 3 lançamentos R$ [redacted Tier 0] + R$ [redacted Tier 0] + R$ [redacted Tier 0]

### US-COMVIS-NEW-014 · Snapshot financeiro pré-venda 6 saudáveis batch — **P0** (sales)

> **Owner:** Wagner [W] · **Estimate:** 6h wallclock (1h × 6 clientes via skill) · **Status:** todo · **Blocked_by:** skill `officeimpresso-financial-snapshot` (Tier B Bash)

**Como** vendedor (Wagner)
**Quero** rodar snapshot financeiro nos 5 candidatos (Extreme/Zoom/Fixar/Mhundo/Produart — Vargas removido)
**Para** apresentar receita real do cliente extraída do .FDB na call de venda + decidir ordem prioridade

**Acceptance:**
- [ ] Snapshot batch via skill `officeimpresso-financial-snapshot`
- [ ] Cada cliente: receita 12m, despesa 12m, MRR, ticket médio, top 30 clientes, inadimplência
- [ ] Arquivo em `memory/research/clientes-legacy-officeimpresso/NN-<slug>/03-financeiro-<data>.md`
- [ ] Anonimização sha1 PIIs (LGPD)
- [ ] Wagner valida identidade Gold (registry vs Mubisys post-mortem)

### US-COMVIS-NEW-015 · Componente `<KanbanBoard>` extraído pra Components/shared — **P0** (reuso)

> **Owner:** — · **Estimate:** 6h · **Status:** todo · **Blocked_by:** investigar acoplamento atual Modules/Repair

**Como** dev frontend
**Quero** extrair componente Kanban drag-drop de Modules/Repair pra `Components/shared/KanbanBoard.tsx`
**Para** reuso em CV (US-COMVIS-003 PCP gráfico) sem duplicar código

**Acceptance:**
- [ ] Componente puro `<KanbanBoard items={...} columns={...} onMove={...} renderCard={...} />`
- [ ] Modules/Repair migra import sem regressão
- [ ] Modules/ComunicacaoVisual usa mesmo componente com renderCard CV-específico
- [ ] Pest browser MCP smoke ambos módulos
- [ ] Storybook entry pra componente (opcional)

---

### US-COMVIS-019 · Item do orçamento guarda o custo do material no dia (UC-FLX-33) — **P1**

> owner: wagner · priority: p1 · estimate: 2h · type: story

**Implementado em:** `Modules/ComunicacaoVisual/Services/OrcamentoGravador.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_10_19_210000_add_custo_previsto_to_comvis_orcamento_itens.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_100000_add_custo_maquina_previsto_to_comvis_orcamento_itens.php` · `app/Contracts/Producao/CustoHoraDoPosto.php` · `Modules/Producao/Services/CustoHoraDoPostoService.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCustoPrevistoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCustoMaquinaPrevistoTest.php` (lane `verticais-pest.yml`).

Como quem orça comunicação visual, quero que cada item guarde o custo do material no dia do orçamento, porque o que se negocia não é o que se emprega na produção e o cadastro do material não tem histórico.

- Custo do m² lido de `comvis_materiais.preco_custo_m2` na gravação, filtrado pelo `business_id` explícito.
- Custo do item = área × custo do m², arredondado a 2 casas.
- Custo zero no cadastro conta como não informado.
- Hora de máquina (2026-10-20): o item pode informar `posto_id` (posto do PCP da mesma empresa) e `horas_maquina`. Na gravação, o custo da hora vem de `pcp_postos.custo_hora` pela interface `App\Contracts\Producao\CustoHoraDoPosto` (só posto `tipo_custo = maquina`, custo > 0, `business_id` explícito); custo da máquina = horas × custo da hora, 2 casas. Sem o módulo Producao a interface não está ligada e o item segue sem custo de máquina.
- Tinta e instalação seguem sem custo previsto: não há fonte de custo cadastrada para elas hoje.

**Aceite:**
- [x] Item com material grava `custo_previsto_m2`, `custo_previsto` e `custo_previsto_em`
- [x] Item sem material, material sem custo ou de outra empresa fica sem custo
- [x] Mudar o custo no cadastro depois não altera o orçamento gravado
- [x] Preço, subtotal e total do orçamento não mudam
- [x] Item com posto de máquina e horas grava `custo_hora_previsto` e `custo_maquina_previsto` do dia; posto de pessoa, sem custo ou de outra empresa fica sem custo; mudar o custo da hora depois não altera o orçamento
- [ ] Custo previsto de tinta e de instalação (sem fonte de custo hoje)
- [ ] Ligar o material da CV ao produto do estoque, para usar o custo das compras (US-COM-024)


---

### US-COMVIS-020 · Orçamento aprovado vira OS sem redigitar (UC-FLX-01) — **P0**

> owner: wagner · priority: p0 · estimate: 3h · type: story

**Implementado em:** `Modules/ComunicacaoVisual/Services/OrcamentoViraOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoArquivoController.php` · `Modules/ComunicacaoVisual/Entities/OsItem.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_10_20_200000_create_comvis_os_itens_table.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoViraOsContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoArquivosContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: `UC-CVOS-01..07` do `resources/js/Pages/ComunicacaoVisual/Index.casos.md`. Parte da US-COMVIS-003 (PCP gráfico): esta US entrega a entrada da OS; o Kanban de etapas segue na 003.

Como quem vende comunicação visual, quero que aprovar o orçamento crie a OS com os itens, as medidas e os arquivos dele, para a produção não redigitar nada.

- `POST /comunicacao-visual/api/orcamentos/{id}/aprovar` marca o orçamento `aprovado` e cria a OS (`comvis_os`, etapa `arte`, número `OS-AAAA-NNNNN` por empresa).
- Um item da OS (`comvis_os_itens`) por item do orçamento: descrição, material, largura, altura, quantidade, área e observação.
- Os arquivos anexados ao orçamento (`media` do core) passam a apontar também para a OS, com o mesmo arquivo.
- O valor da OS é o `total` do orçamento; nenhum preço é recalculado e o orçamento não muda de valor.
- Aprovar de novo devolve a mesma OS (200) sem duplicar itens nem arquivos; recusado ou expirado não vira OS (422).
- Permissão `comvis.orcamento.create` (ou superadmin); orçamento de outra empresa responde 404.
- Na venda do core o mesmo caso já existia: `Modules/Producao/Services/CriarOsDaVenda.php` cria a OS por item quando a venda de um modelo entra em "Aprovado" (ADR 0436).

**Aceite:**
- [x] Aprovar cria a OS com os itens e as medidas do orçamento
- [x] O valor da OS é o total do orçamento e o orçamento não muda de valor
- [x] Aprovar de novo não duplica OS, itens nem arquivos
- [x] Os arquivos do orçamento passam para a OS, só os da empresa
- [x] Outra empresa não aprova nem gera OS; recusado não vira OS; sem permissão é recusado
- [x] Botão "Aprovar e criar OS" no rodapé da calculadora, com confirmação; o reaberto mostra o número da OS (UC-CVOS-08)
- [x] Upload de arquivo no orçamento: "Arquivos do orçamento" na calculadora, `POST`/`DELETE …/api/orcamentos/{id}/arquivos`, só antes da OS (UC-CVARQ-01..06)

---

### US-COMVIS-021 · Salvar e reabrir o orçamento na calculadora de m² — **P0**

> owner: wagner · priority: p0 · estimate: 3h · type: story

**Implementado em:** `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php` · `Modules/ComunicacaoVisual/Services/OrcamentoGravador.php` · `Modules/ComunicacaoVisual/Routes/web.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoSalvarReabrirContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: `UC-CVSAL-01..06` do `resources/js/Pages/ComunicacaoVisual/Index.casos.md`. Pré-requisito da US-COMVIS-020 na tela: sem orçamento salvo não há o que aprovar.

Como quem orça no balcão, quero salvar o orçamento que montei e reabri-lo depois, para não refazer a conta quando o cliente volta.

- "Salvar orçamento" no rodapé do total, liberado depois de "Conferir no servidor" (protótipo `comunicacao-visual-page.jsx`). O servidor recalcula tudo de novo.
- A tela passa a ter `?orcamento={id}`; "Orçamentos salvos" lista os 20 mais recentes da empresa (prop deferida) e abre qualquer um.
- Reaberto e alterado, "Salvar alterações" regrava o mesmo número (`PUT`). Aprovado (com OS), recusado ou expirado não regrava (422).
- Instalação e entrega gravadas pelo app das lojas voltam no reaberto e são regravadas iguais (a tela não tem campo para elas).
- `store` e `update` exigem `comvis.orcamento.create`; `index` e `show` aceitam `comvis.orcamento.view`. Até aqui `store` e `show` não checavam permissão nenhuma. Outra empresa: 404.

**Aceite:**
- [x] Salvar grava os valores do servidor
- [x] Reabrir devolve as peças e os ajustes; a lista traz só a empresa
- [x] Regravar mantém o número; aprovado/recusado não regrava
- [x] Sem permissão de criar não salva nem regrava

---

### US-COMVIS-022 · Custo e margem por peça na calculadora de m² (UC-FLX-03) — **P1**

> owner: wagner · priority: p1 · estimate: 3h · type: story

**Implementado em:** `Modules/ComunicacaoVisual/Services/MargemDoOrcamento.php` · `Modules/ComunicacaoVisual/Services/OrcamentoGravador.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMargemContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: `UC-CVMRG-01..06` do `resources/js/Pages/ComunicacaoVisual/Index.casos.md`.

Como quem orça, quero ver quanto cada peça custa e quanto sobra, para não dar desconto que come a margem.

- `POST /comunicacao-visual/api/calcular` devolve `custo`, `margem` e `margem_pct` por item e o bloco `margem` do orçamento, só para quem tem `comvis.material.manage` (ou superadmin). Para os outros a resposta não muda.
- Custo do item = custo do material no dia (área × `preco_custo_m2`) + hora de máquina, pela mesma regra que o orçamento grava (US-COMVIS-019). Material sem custo: item sem margem.
- Margem do orçamento = (subtotal − desconto) − custo das peças, só quando todas as peças têm custo; senão a tela diz quantas têm. Extras, instalação e entrega ficam fora (sem custo cadastrado).
- Preço, subtotal e total não mudam.

**Aceite:**
- [x] Custo e margem por peça e do orçamento, conferidos por dois caminhos
- [x] Preço, subtotal e total iguais com e sem margem
- [x] Peça sem custo fica sem margem; material de outra empresa não entra
- [x] Só quem gerencia materiais vê
- [ ] Alerta de margem abaixo do mínimo ao dar desconto

---

### US-COMVIS-023 · Cliente aceita o orçamento da gráfica pelo link — **P1**

> owner: — · priority: p1 · estimate: 10h · type: story
> blocked_by: —

**Implementado em:** _parcial_ · `Modules/ComunicacaoVisual/Services/AceiteDoOrcamento.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoAceiteController.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_10_26_200000_create_comvis_orcamento_aceites_table.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_11_10_100000_add_retrato_ao_comvis_orcamento_aceites.php` · `Modules/ComunicacaoVisual/Http/Controllers/Public/OrcamentoAceitePublicoController.php` · `resources/js/Pages/ComunicacaoVisual/AceitePublico.tsx` — gerar o link e decidir (aceitar / pedir ajuste) no serviço, a rota autenticada que gera o link, a página pública `/orcamento-cv/{token}` e o botão "Link para o cliente" da calculadora (tela ComunicacaoVisual/Index, servida pela rota do próprio módulo; abre o WhatsApp do vendedor com o link); faltam o envio automático pelo WhatsApp da empresa com opt-in e o PDF

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoAceiteLinkContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoAceitePublicoContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoAceiteRetratoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: `UC-CVACE-01` e `UC-CVACE-02` do `resources/js/Pages/ComunicacaoVisual/Index.casos.md` · `UC-CVACEP-01..06` do `resources/js/Pages/ComunicacaoVisual/AceitePublico.casos.md` · `UC-CVACE-04` · `UC-CVACE-03` (`tests/js/cv-aceite-link.test.tsx`).

Lacuna "orçamento enviado em PDF ou WhatsApp com aceite pelo link" (levantamento 2026-10-25, frente Verticais). Padrão: token aleatório, só o sha256 no banco, validade 7 dias, uso único (como `AprovacaoArteService` do Producao). Combinado com a frente Vendas em 2026-10-26: o link da venda (US-SELL-074) é próprio da venda; se os três links (oficina, CV, venda) convergirem, extrai-se depois.

**Aceite:**

- Operador gera o link de um orçamento salvo (rascunho/enviado, sem OS); gerar de novo invalida o anterior; o orçamento passa a `enviado`.
- Página pública sem login mostra empresa, número, itens (descrição, medidas, qtd, subtotal), totais e validade — nunca custo/margem.
- Cliente aceita → orçamento aprovado e OS criada pelo mesmo `OrcamentoViraOs` (sem recalcular valor: a OS leva o total gravado). Cliente pede ajuste → volta a rascunho com o comentário (obrigatório).
- Link vencido, já usado, de orçamento aprovado/recusado/expirado ou fora da validade não decide nada.
- Tier 0: o token resolve o orçamento e a empresa; tudo depois filtra pelo `business_id` do link.
- Fora: envio pelo sistema (o botão "Link para o cliente" abre o WhatsApp do próprio vendedor com a mensagem pronta) e PDF.

### US-COMVIS-024 · Funções da gráfica ligadas por empresa — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php` · `Modules/ComunicacaoVisual/Http/Controllers/RecursosController.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_12_24_150000_create_comvis_mudancas_do_combinado.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-01, 13, 15.

**Aceite:** Sem linha em `comvis_recursos`, ou com `ligado` = 0, a função está desligada: a rota responde 404 e as telas ficam como antes. Quais ficam ligadas em quem tem o pacote e nunca escolheu: US-COMVIS-089.

### US-COMVIS-025 · Remarcar, cancelar e "não deu para instalar" — **P0**

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MudancaDaInstalacao.php` · `Modules/ComunicacaoVisual/Http/Controllers/InstalacaoMudancaController.php` · `Modules/ComunicacaoVisual/Services/OsViraVenda.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-02..06.

**Aceite:** Motivo e causa obrigatórios, mesma regra de janela da agenda, visita cobrada só por causa do cliente e somada à venda como serviço.

### US-COMVIS-026 · Cancelar a OS com a produção começada — **P0**

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/CancelarOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/OsMudancaController.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-07, 08.

**Aceite:** Mostra o gasto real e a parte feita; quem cancela decide o valor a cobrar; nada é faturado sozinho.

### US-COMVIS-027 · Serviço de terceiro e equipamento alugado na OS — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/ServicoDeTerceiro.php` · `Modules/ComunicacaoVisual/Services/PosCalculoDaOs.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-09, 24.

**Aceite:** Custo no custo real da OS, prazo, defeito com reenvio; serviço fora segura a saída enquanto a função está ligada. Desligada, a OS segue e o registro fica.

### US-COMVIS-028 · Entrega em partes com etiqueta por volume — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/EntregasDaOs.php` · `Modules/ComunicacaoVisual/Resources/views/pdf/etiquetas-volume.blade.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-10, 14, 25.

**Aceite:** Saldo por peça, avaria volta a faltar, etiqueta "1 de 3", prateleira e dias de espera da peça pronta. Com entrega registrada, a OS só conclui sem nada faltando enquanto a função está ligada. Desligada, a OS segue e o que saiu continua registrado.

### US-COMVIS-029 · Pendências antes de instalar — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/PendenciasDaOs.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-11.

**Aceite:** Local e documento (com validade) travam o agendamento; segurança e carga travam a conclusão.

### US-COMVIS-030 · Orçamento que nasce de outro: repetir, mudar, aceitar parte, perder — **P0**

> owner: — · priority: p0 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/VersoesDoOrcamento.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoVersaoController.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVVER-01..05 e UC-CVACEP-09..11.

**Aceite:** Repetir recalcula pela calculadora; mudar e separar copiam os valores gravados e conferem a soma em centavos; a OS só muda com o aceite.

### US-COMVIS-031 · Avisar o cliente que está pronto — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Events/OsPronta.php` · `Modules/Whatsapp/Listeners/NotifyOsProntaCvCustomer.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-12 e 28.

**Aceite:** Evento ao chegar à etapa Entrega, uma vez, só com a função ligada. O aviso sai para o cliente com celular que não recusou WhatsApp (recusa gravada bloqueia; cadastro sem resposta permite), pelo canal de saída padrão da empresa, e passa pela trava geral de envio a cliente (`ENVIO_CLIENTE_TRAVA`, ligada por padrão). Exigir aceite prévio do cliente segue em aberto em [PII-LGPD](PII-LGPD.md). Falha no aviso vira registro no log e não desfaz a etapa.

---

### US-COMVIS-032 · Regras de preço da gráfica — **P0**

> owner: — · priority: p0 · estimate: 12h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RegrasDePreco.php` · `Modules/ComunicacaoVisual/Services/OrcamentoCalculator.php` · `resources/js/Pages/ComunicacaoVisual/_components/RegrasNaCalculadora.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVREG-01..10, 12..14.

**Aceite:** Faixa, contrato, dificuldade, impressão, urgência, preparo, pedido mínimo, margem mínima, chapa inteira, material do cliente e instalação por componente entram na conta do servidor só com a função ligada; desligada, o orçamento é idêntico ao de antes.

---

### US-COMVIS-033 · Modelo de produto composto — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MontagemPorModelo.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVREG-11.

**Aceite:** A medida do trabalho vira as peças do modelo, com o preço da calculadora.

---

### US-COMVIS-034 · Garantia por material — **P2**

> owner: — · priority: p2 · estimate: 2h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MudancasDaFicha.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVDIA-06.

**Aceite:** A OS entregue mostra até quando vale a garantia de cada peça.

---

### US-COMVIS-035 · Esperar o cliente e contar alteração de arte — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/EsperaDoCliente.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVDIA-01..03.

**Aceite:** A OS para e volta com o prazo ajustado; a alteração além do combinado entra na venda.

---

### US-COMVIS-036 · Retalho guardado — **P2**

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RetalhosDaGrafica.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVDIA-04.

**Aceite:** A sobra guardada aparece na OS em que serve e sai uma vez só, sem mexer no estoque.

---

### US-COMVIS-037 · Peça do cliente — **P1**

> owner: — · priority: p1 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/PecasDoCliente.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVDIA-05 e UC-CVMUD-26.

**Aceite:** Estado conferido na entrada, dano registrado, e a OS não conclui sem a devolução enquanto a função está ligada. Desligada, a OS segue e a peça continua registrada.

---

### US-COMVIS-038 · Conferir a arte antes de imprimir — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/ConferenciaDoArquivo.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVDIA-07.

**Aceite:** Resolução para o tamanho da peça, proporção e cor de tela, como aviso.

---

### US-COMVIS-039 · Fila de impressão com urgência e prazo por peça — **P1**

> owner: — · priority: p1 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/FilaDaProducao.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-01..04. Desligada por empresa em `comvis_recursos`.

**Aceite:** A fila sai pelo prazo com a previsão pelo ritmo da gráfica, e passar alguém na frente mostra antes quem atrasa.

---

### US-COMVIS-040 · Refugo, lote e números do mês — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/NumerosDaProducao.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-05..07. Desligada por empresa em `comvis_recursos`.

**Aceite:** Perda com motivo, produção por máquina, pontualidade e lote misturado saem do apontamento; por pessoa só com permissão.

---

### US-COMVIS-041 · Compra somando as OS — **P1**

> owner: — · priority: p1 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MaterialParaComprar.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-08. Desligada por empresa em `comvis_recursos`.

**Aceite:** Quanto comprar de cada material para todas as OS abertas, sem criar pedido nem mexer no estoque.

---

### US-COMVIS-042 · Rota do dia — **P2**

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RotaDoDia.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-09. Desligada por empresa em `comvis_recursos`.

**Aceite:** Instalações e entregas do dia com horário, quem recebe e endereço.

---

### US-COMVIS-043 · Combinado com o cliente — **P1**

> owner: — · priority: p1 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/CombinadoComCliente.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMGR-01..04. Desligada por empresa em `comvis_recursos`.

**Aceite:** Quem aprova, padrão de cor com prova, multa por atraso, entregar a outro e pedido de compra.

---

### US-COMVIS-044 · Duas aprovações no orçamento grande — **P1**

> owner: — · priority: p1 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/DuasAprovacoes.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMGR-05. Desligada por empresa em `comvis_recursos`.

**Aceite:** Acima do valor da empresa, comercial e financeiro aprovam aquele total, pessoas diferentes.

---

### US-COMVIS-045 · Dado variável — **P2**

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/DadoVariavel.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMGR-06. Desligada por empresa em `comvis_recursos`.

**Aceite:** Vazio e repetido são achados antes de imprimir; só os que falharam voltam para reimprimir.

---

### US-COMVIS-046 · Faturar por entrega — **P1**

> owner: — · priority: p1 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/FaturaPorEntrega.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/FaturaPorEntregaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVFPE-01..04. Desligada por empresa em `comvis_recursos`.

**Aceite:** Cada entrega vira uma venda e a final cobra o que falta; a soma é o total do orçamento ao centavo.

---

### US-COMVIS-047 · Manutenção segura a máquina — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/Producao/Services/ParadasDaMaquina.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-10. Desligada por empresa em `comvis_recursos`.

**Aceite:** Com a parada marcada, nenhuma etapa entra naquele horário, e a parada não entra por cima de etapa.

---

### US-COMVIS-048 · Laudo de qualidade — **P2**

> owner: — · priority: p2 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/LaudoDaOs.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMGR-07. Desligada por empresa em `comvis_recursos`.

**Aceite:** Conferência por item, aprovada só com tudo certo, em PDF.

---

### US-COMVIS-049 · Link de andamento — **P1**

> owner: — · priority: p1 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/AndamentoDaOs.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAND-01..02. Desligada por empresa em `comvis_recursos`.

**Aceite:** O cliente vê a etapa e o prazo, sem valor nem dado pessoal.

---

### US-COMVIS-050 · Lucro por cliente, vendedor e tipo de trabalho — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/LucroDaGrafica.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-11. Aparece com o painel ligado.

**Aceite:** Só lê, em centavos; a soma de cada quebra é o lucro do mês; OS com peça sem custo fica fora e é contada. Só para quem vê custo.

---

### US-COMVIS-051 · Meta da equipe e comissão do supervisor — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MetaDaEquipe.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-12. Desligada por empresa em `comvis_recursos`.

**Aceite:** A equipe tem supervisor, vendedores e meta; ao bater, vale o outro percentual. Só mostra a conta, não paga.

---

### US-COMVIS-052 · Empenho do governo com saldo — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/EmpenhoDoGoverno.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-13. Desligada por empresa em `comvis_recursos`.

**Aceite:** O pedido só vira OS dentro do saldo, do preço, da validade e dos materiais do empenho; cancelar devolve o saldo.

---

### US-COMVIS-053 · Pedido pela internet com preço na hora — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/PedidoPelaInternet.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPED-01..03. Desligada por empresa em `comvis_recursos`.

**Aceite:** Preço do servidor, materiais escolhidos pela empresa, entra como rascunho, sem OS, venda nem mensagem; limite por dia e campo-isca.

---

### US-COMVIS-054 · Produzir em outra unidade — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/FilaDaProducao.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-14..15. Desligada por empresa em `comvis_recursos`.

**Aceite:** A OS vai para a fila da unidade que produz e a venda continua na que vendeu. Unidades com o mesmo CNPJ.

---

### US-COMVIS-055 · Limite do cliente no pedido — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/LimiteDoCliente.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPNL-16 e 25. Por empresa em `comvis_recursos`; nasce ligada (US-COMVIS-089).

**Aceite:** Conta vencida ou acima do limite do cadastro não vira OS; pelo link o cliente não lê o que deve. Vencida é a venda cuja data mais o prazo já passou; na venda com parcelas combinadas (`sell_parcelas`, como a venda da OS), só a parcela que já venceu e a entrada que ficou sem pagar. Se o total da venda mudou depois do plano, vale a data mais o prazo.

---

### US-COMVIS-056 · Ritmo da máquina aprendido — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/RitmoDaMaquina.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-01. Desligada por empresa em `comvis_recursos`.

**Aceite:** m² por dia trabalhado dos últimos 30 dias; vale na previsão enquanto ninguém informou outro número; com menos de 5 dias não diz nada.

---

### US-COMVIS-057 · Avisos do dia — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/AvisosDoDia.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-02..03. Desligada por empresa em `comvis_recursos`.

**Aceite:** Atraso, semana cheia, material acabando, gasto acima do previsto, perda fora do normal e OS parada, no painel e uma vez por dia útil no sino da equipe.

---

### US-COMVIS-058 · Juntar o mesmo material — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/MenosTrocas.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-04. Desligada por empresa em `comvis_recursos`.

**Aceite:** Sugere a ordem com menos troca de bobina sem criar atraso; a ordem oficial não muda sozinha.

---

### US-COMVIS-059 · Preço de trabalho parecido e texto de retorno — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/PrecoParecido.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-05..06. Desligada por empresa em `comvis_recursos`.

**Aceite:** O preço do meio dos trabalhos aprovados parecidos aparece ao lado da peça; orçamento parado vem com o texto pronto para copiar. Nada é enviado.

---

### US-COMVIS-060 · IA revisa o texto da arte — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/LeituraComIa.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-07. Desligada por empresa em `comvis_recursos`. IA paga: poucos centavos por leitura, sempre por `LimiteDeIa::usar()`.

**Aceite:** Aponta erro de escrita, telefone ou data; guarda o resultado e não paga de novo pelo mesmo arquivo; respeita o limite de IA da empresa.

---

### US-COMVIS-061 · IA lê o pedido do cliente — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Automacao/LeituraComIa.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVAUT-08. Desligada por empresa em `comvis_recursos`. IA paga: poucos centavos por leitura, sempre por `LimiteDeIa::usar()`.

**Aceite:** Texto, foto ou PDF viram peças na calculadora para a pessoa conferir; não grava, não dá preço e respeita o limite de IA.

---

### US-COMVIS-062 · Visita técnica com roteiro, medidas e fotos — **P1**

> owner: — · priority: p1 · estimate: 14h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/VisitaTecnica.php` · `Modules/ComunicacaoVisual/Services/RoteiroDaVisita.php` · `Modules/ComunicacaoVisual/Services/FotosDeCampo.php` · `resources/js/Pages/ComunicacaoVisual/Visita.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVVIS-01..05, 10..14, 16 e 17.

**Aceite:** O técnico não fica em dois lugares, a visita só conclui completa e a medida corrigida guarda a antiga.

---

### US-COMVIS-063 · As medidas da visita vão para o orçamento — **P1**

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/VisitaViraOrcamento.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVVIS-06..09 e 15.

**Aceite:** Orçamento aberto muda com antes e depois à vista; pedido aceito vira outra versão; a taxa é abatida uma vez.

---

### US-COMVIS-064 · Equipe de rua: o dia, o tempo e o custo — **P1**

> owner: — · priority: p1 · estimate: 20h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/EquipeDeRua.php` · `Modules/ComunicacaoVisual/Services/CustoDeCampo.php` · `Modules/ComunicacaoVisual/Services/MaterialDeCampo.php` · `Modules/ComunicacaoVisual/Services/TreinamentosDaEquipe.php` · `resources/js/Pages/ComunicacaoVisual/Dia.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRUA-01..10, 12..16, 18 e UC-CVAG-07.

**Aceite:** Só instala o que ficou pronto, com segurança conferida; tempo, material e dano entram no custo real; cada um vê o que é dele.

---

### US-COMVIS-065 · Serviço a mais no local com o sim do cliente — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/ExtrasNoLocal.php` · `resources/js/Pages/ComunicacaoVisual/ExtraPublico.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRUA-11, 17 e 35.

**Aceite:** Sem o sim do cliente nada é cobrado; com ele, entra na venda da OS uma vez só. Com a função desligada, o link responde 404 para abrir e para responder, e o que já foi aceito continua na venda.

---

### US-COMVIS-066 · Preço de letra caixa, estrutura, luminoso e veículo — **P0**

> owner: — · priority: p0 · estimate: 12h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RegrasDePreco.php` · `Modules/ComunicacaoVisual/Services/EstruturaEmBarras.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVFAC-01..06 e 09..11.

**Aceite:** Letra por altura, estrutura em barras inteiras, módulos e fonte do luminoso e veículo por parte entram na conta do servidor só com a função ligada.

---

### US-COMVIS-067 · Proposta com opções e o que fica por conta do cliente — **P1**

> owner: — · priority: p1 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/OpcoesDaProposta.php` · `Modules/ComunicacaoVisual/Services/AceiteDoOrcamento.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVFAC-07, 08 e 12.

**Aceite:** Até três opções no mesmo link; aceitar uma encerra as outras.

---

### US-COMVIS-068 · Envelopamento de veículo — **P1**

> owner: — · priority: p1 · estimate: 10h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Envelopamento.php` · `resources/js/Pages/ComunicacaoVisual/_components/Veiculo.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVENV-01..08.

**Aceite:** Vistoria assinada antes de começar, vaga sem choque, devolução conferida, painéis e histórico pela placa.

---

### US-COMVIS-069 · Chamado com prazo e garantia de cada parte — **P1**

> owner: — · priority: p1 · estimate: 8h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Manutencao.php` · `Modules/ComunicacaoVisual/Services/GarantiaPorParte.php` · `resources/js/Pages/ComunicacaoVisual/Manutencao.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMAN-01..04.

**Aceite:** Na garantia a equipe volta sem cobrar e o custo fica no pedido; fora dela vira orçamento.

---

### US-COMVIS-070 · Contrato com visita e serviços do mês — **P2**

> owner: — · priority: p2 · estimate: 10h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/ContratosDeManutencao.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMAN-05..08.

**Aceite:** A visita do período nasce sozinha; o mês só vira fatura depois que o cliente confere; o preço é o do dia do serviço.

---

### US-COMVIS-071 · Portfólio com autorização — **P3**

> owner: — · priority: p3 · estimate: 3h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Portfolio.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMAN-09.

**Aceite:** A foto só aparece depois do sim do cliente.

---

### US-COMVIS-072 · Página de quem está fora da empresa — **P1**

> owner: — · priority: p1 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/LinksDoCliente.php` · `resources/js/Pages/ComunicacaoVisual/LinkPublico.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRED-09 e 10, UC-CVTER-03 e UC-CVPTO-03.

**Aceite:** Um link abre um registro só, sem preço, vence e some quando a função é desligada.

---

### US-COMVIS-073 · Campanha em rede de lojas — **P1**

> owner: — · priority: p1 · estimate: 18h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/CampanhaEmRede.php` · `Modules/ComunicacaoVisual/Services/PlanilhaDaRede.php` · `resources/js/Pages/ComunicacaoVisual/Rede.tsx` · `resources/js/Pages/ComunicacaoVisual/Campanha.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRED-01..07, 12, 14 e 15.

**Aceite:** Planilha com erro por linha, uma OS por loja, piloto e troca de arte; a loja que falha não segura as outras.

---

### US-COMVIS-074 · Ondas, previsão e relatório da campanha — **P2**

> owner: — · priority: p2 · estimate: 6h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/CampanhaEmRede.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRED-08, 11 e 13.

**Aceite:** Sequência por região em dia útil, fim previsto pelo ritmo real, etiquetas e relatório com fotos.

---

### US-COMVIS-075 · Pontos instalados com etiqueta — **P2**

> owner: — · priority: p2 · estimate: 10h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/PontosInstalados.php` · `resources/js/Pages/ComunicacaoVisual/Pontos.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVPTO-01..07.

**Aceite:** Placa numerada na planta, conferida antes de aprovar, com histórico e QR que abre o pedido de manutenção.

---

### US-COMVIS-076 · Terceirizado, obra com várias equipes, frota e quem mudou — **P1**

> owner: — · priority: p1 · estimate: 12h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Terceirizados.php` · `Modules/ComunicacaoVisual/Services/ObraComVariasEquipes.php` · `Modules/ComunicacaoVisual/Services/HistoricoDaOs.php` · `resources/js/Pages/ComunicacaoVisual/Terceirizados.tsx` · `resources/js/Pages/ComunicacaoVisual/Frota.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVTER-01..09, UC-CVATE-08 e 09.

**Aceite:** Documento vencido não escala; ele recebe por serviço; a obra tem um responsável; toda mudança mostra quem fez.

---

### US-COMVIS-077 · Atenção do dia e sugestão de agenda — **P1**

> owner: — · priority: p1 · estimate: 10h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/AtencaoDoDia.php` · `Modules/ComunicacaoVisual/Services/SugestaoDeAgenda.php` · `resources/js/Pages/ComunicacaoVisual/Atencao.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVATE-01..07, 11 e 14..17.

**Aceite:** Só o que está gravado, com o que fazer; o texto do lembrete vem pronto e a pessoa manda. O terceiro (aviso de atraso, ameaça à instalação e espera na sugestão de dia) e o serviço a mais sem resposta só aparecem com a função deles ligada (US-COMVIS-027 e 065). Desligada, o aviso some e o registro fica.

---

### US-COMVIS-078 · Leituras com IA no limite da empresa — **P2**

> owner: — · priority: p2 · estimate: 16h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Ia/IaDaRua.php` · `Modules/ComunicacaoVisual/Services/Ia/ConferenciaDaArte.php` · `Modules/Jana/Ai/Agents/LeitorDaRuaAgent.php` · `resources/js/Pages/ComunicacaoVisual/_components/LeiturasComIa.tsx` · `resources/js/Pages/ComunicacaoVisual/_components/SimularNaFoto.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVIA-01..11 e UC-CVSIM-01.

**Aceite:** Nenhuma leitura grava sozinha; medida estimada não vai para a produção; no limite a IA não é chamada.

---

### US-COMVIS-079 · Perguntas sobre a rua na conversa da Jana — **P2**

> owner: — · priority: p2 · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Jana/RuaNaConversaDaGrafica.php` · `Modules/Jana/Ai/Tools/Rua/RuaNaConversaTool.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVATE-10.

**Aceite:** A Jana responde com os dados da tela e a permissão da pessoa, e não envia nada.

---

### US-COMVIS-080 · Assistente virtual responde preço e andamento no WhatsApp — **P2**

> owner: — · priority: p2 · estimate: 16h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/Robo/AtendenteDaGrafica.php` · `Modules/ComunicacaoVisual/Ai/AtendenteDoClienteAgent.php` · `Modules/ComunicacaoVisual/Http/Controllers/RoboController.php` · `resources/js/Pages/ComunicacaoVisual/Robo.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/RoboDoWhatsappContratoTest.php` · `tests/js/cv-robo.test.tsx` (lane `verticais-pest.yml`).

> Contrato: UC-CVROB-01..12.

**Aceite:** Nasce desligado. Preço só da calculadora, andamento só do telefone do cadastro, o resto vai para uma pessoa; tudo dentro do limite de IA da empresa.

---

### US-COMVIS-081 · Sinal recebido e saldo a cobrar da OS — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/SaldoDaOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/SaldoController.php` · `Modules/ComunicacaoVisual/Services/OsViraVenda.php` · `Modules/Financeiro/Services/RecebidoAntesDaVenda.php` · `resources/js/Pages/ComunicacaoVisual/_components/NaOrdem.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/SaldoDaOsContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/FaturaPorEntregaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVSDO-01..15, UC-CVATE-12.

**Aceite:** A OS mostra total, recebido e quanto falta; com a venda da OS ligada, o sinal aparece no Financeiro no dia em que entrou; o sinal entra na venda uma vez só, repartido quando a OS é cobrada por entrega; cancelar diz quanto devolver; a obra instalada com saldo aparece no dia, com o texto pronto.

---

### US-COMVIS-082 · Arte aprovada e sinal pago antes de produzir — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/LiberacaoDaOs.php` · `Modules/ComunicacaoVisual/Services/EsperaDoCliente.php` · `resources/js/Pages/ComunicacaoVisual/_components/DiaADiaDaOs.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OsDaCalculadoraContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVLIB-01..07.

**Aceite:** A OS da calculadora fica parada até a arte e o sinal; quando chegam, volta sozinha e o prazo anda junto. Desligar a função devolve ao trabalho a OS que estava parada por arte ou sinal na etapa Arte, com o prazo andando os dias parados, mesmo com a espera do cliente ligada; a parada por outro motivo fica.

---

### US-COMVIS-083 · A OS tira do estoque o material que usou — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/BaixaDeMaterial.php` · `app/Services/Estoque/SaidaParaProducao.php` · `Modules/ComunicacaoVisual/Services/LucroDaGrafica.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OsDaCalculadoraContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVBXA-01..11, UC-CVPNL-08, UC-CVPNL-17.

**Aceite:** Impresso e perdido saem pelo custo do lote, uma vez só, e o lucro do mês usa esse custo. O que ninguém apontou sai na entrega pelo consumo do orçamento: chapa inteira ou área com a perda.

---

### US-COMVIS-084 · Venda da OS por empresa, com comissão, parcelas e cancelamento — **P1**

> owner: — · priority: p1 · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/OsViraVenda.php` · `Modules/ComunicacaoVisual/Services/CancelarOs.php` · `Modules/ComunicacaoVisual/Services/SaldoDaOs.php` · `Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/OsDaCalculadoraContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVFEC-01..07.

**Aceite:** Só o administrador liga. A OS entregue vira uma venda que fecha no centavo; a cancelada, só o combinado. Nota e boleto não saem daqui. Desde 2026-12-30 a função nasce ligada em quem tem o pacote (US-COMVIS-089); na tela, ligar e desligar seguem só do administrador.

---

### US-COMVIS-085 · Guardar o material para a OS aprovada — **P1**

> owner: — · priority: p1 · status: done · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/ReservaDeMaterialDaOs.php` · `Modules/ComunicacaoVisual/Http/Controllers/MaterialDaOsController.php` · `resources/js/Pages/ComunicacaoVisual/_components/MaterialDaOs.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ReservaEMetroDaBobinaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVRES-01..07.

**Aceite:** Com 40 m², a OS de 30 guarda 30 e a de 15 vê que faltam 5; o comprador também. A baixa consome a reserva, e cancelar solta uma vez só.

---

### US-COMVIS-086 · Metro real da bobina, dividido entre as OS — **P1**

> owner: — · priority: p1 · status: done · estimate: 5h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/MetroDaBobina.php` · `Modules/ComunicacaoVisual/Services/BaixaDeMaterial.php` · `app/Contracts/Producao/ArranjosDaBobina.php` · `Modules/Producao/Services/ArranjosDaBobinaService.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ReservaEMetroDaBobinaContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVBOB-01..08.

**Aceite:** O operador confirma os metros; o sistema mostra previsto, real e diferença, divide entre as OS do arranjo e leva o custo real para cada uma. O perdido entra com motivo.

---

### US-COMVIS-087 · Duas telas ao mesmo tempo não aceitam errado, não repetem entrega e não cobram em dobro — **P0**

> owner: — · priority: p0 · status: done · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/AceiteDoOrcamento.php` · `Modules/ComunicacaoVisual/Services/EntregasDaOs.php` · `Modules/ComunicacaoVisual/Services/OsViraVenda.php` · `resources/js/Pages/ComunicacaoVisual/_components/MudancasDaOs.tsx`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/FaturaPorEntregaAoMesmoTempoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVACEP-15, UC-CVMUD-19, UC-CVMUD-20 e UC-CVFPE-05.

**Aceite:** O cliente só aceita a opção que está vendo. A mesma entrega enviada de novo vale uma vez. Duas entregas faturadas juntas somam o valor do que saiu. As três funções ficam ligadas em quem nunca escolheu, e cada empresa desliga.

---

### US-COMVIS-088 · Uma empresa não vê nem altera orçamento, OS e produção de outra: os casos de isolamento rodam de verdade

> owner: wagner · priority: p1 · estimate: 4h · status: done · type: story · origin: auditoria-2026-12-30
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Tests/Feature/ComunicacaoVisualTenantIsolationTest.php`, `Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController.php` (`regraMaterial`)

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/ComunicacaoVisualTenantIsolationTest.php`, `Modules/ComunicacaoVisual/Tests/Feature/OrcamentoControllerTest.php`

**Aceite:** (cada item tem um caso no teste)
- [x] A lista e a busca de orçamentos trazem só os da própria empresa.
- [x] A tela Ordens e a agenda de instalação mostram só as da própria empresa.
- [x] A tela Materiais mostra só os materiais e acabamentos da própria empresa.
- [x] Abrir orçamento, OS ou instalação de outra empresa pelo número dá não encontrado.
- [x] Salvar por cima ou aprovar o orçamento de outra empresa não muda nada nele nem cria OS.
- [x] Orçamento novo não aceita cliente de outra empresa, nem busca o preço em material dela.
- [x] Mudar a etapa da OS ou apagar pendência de outra empresa não altera nada nela.
- [x] Mudar o preço de material ou acabamento de outra empresa dá não encontrado, e o preço dela fica.
- [x] A produção de outra empresa não aparece na lista, não termina, não se cancela e não começa daqui.
- [x] Agendar instalação não aceita a OS nem a equipe de outra empresa.
- [x] Calcular, gravar e salvar por cima recusam material de outra empresa mesmo com o preço digitado, e o orçamento gravado fica igual. Era o furo que os casos acharam: o servidor só conferia o dono do material quando ia buscar o preço.
- [x] Orçamento cujo material saiu do cadastro depois continua salvando.

---

### US-COMVIS-089 · Funções da gráfica ligadas em quem tem o pacote — **P1**

> owner: — · priority: p1 · status: done · estimate: 4h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_12_30_100000_ligar_as_funcoes_so_de_tela.php` · `Modules/ComunicacaoVisual/Database/Migrations/2026_12_30_110000_ligar_as_funcoes_que_agem_sozinhas.php` · `Modules/ComunicacaoVisual/Routes/web.php` · `Modules/ComunicacaoVisual/Http/Controllers/CatalogoController.php` · `Modules/ComunicacaoVisual/Services/OsViraVenda.php` · `Modules/ComunicacaoVisual/Http/Controllers/OrdemController.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/FuncoesCommandContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/OsDaCalculadoraContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/PrimeiraVendaDaOsAoMesmoTempoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php` (lane `verticais-pest.yml`).

> Contrato: UC-CVMUD-21, 22, 23, 27 e 28; UC-CVFEC-08, 09 e 10.
> Decisão [W] de 2026-12-30: "pode ligar tudo que foi feito para comunicação visual" e, depois de ler a recomendação de ligar uma a uma por empresa as que agem sozinhas, "pode ligar as 17 também".

**Aceite:** Toda função da gráfica fica ligada em quem tem o pacote e nunca escolheu: na publicação, e na primeira abertura do orçamento ou de Materiais para a empresa que recebe o pacote depois. Vale para as que só acrescentam tela, botão ou aviso interno (`RecursosDaGrafica::SO_TELAS`) e para as que mexem em preço, custo, estoque, etapa ou venda, travam o trabalho ou falam com o cliente (`AGEM_SOZINHAS`, com o que cada uma muda). Quem já ligou ou desligou fica como está, e cada empresa troca em Materiais; a venda da OS e a cobrança por loja, só o administrador. Nada do que já está gravado é recalculado. Os dois produtos da venda da OS nascem na primeira venda da empresa, um par só mesmo com duas vendas no mesmo instante. A OS entregue antes de a venda ligar na empresa fica como está: não vira venda sozinha e a ficha segue mandando lançar. O aviso de pronto que falha não desfaz a etapa gravada. Toda função está em uma das duas listas.

### US-COMVIS-090 · Desligar o aviso de instalação ao cliente — **P1**

> owner: — · priority: p1 · status: done · estimate: 1h · type: story
> blocked_by: —

**Implementado em:** `Modules/ComunicacaoVisual/Services/RecursosDaGrafica.php` (`aviso_instalacao`) · `Modules/ComunicacaoVisual/Database/Migrations/2026_12_31_100000_ligar_o_aviso_da_instalacao.php` · `Modules/Whatsapp/Listeners/NotifyInstalacaoCvCustomer.php` · `Modules/Whatsapp/Listeners/NotifyInstalacaoConcluidaCvCustomer.php`

**Testado em:** `Modules/ComunicacaoVisual/Tests/Feature/FuncoesCommandContratoTest.php` · `Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAvisoClienteContratoTest.php`.

> Contrato: UC-CVMUD-29.

**Aceite:** O WhatsApp da instalação marcada e da concluída saía sozinho, sem como desligar. Agora é uma função da empresa. Nasce ligada em quem tem o pacote, e nada muda para ela; nasce desligada em quem já tinha desligado o aviso de pronto. Desligada, a instalação é gravada igual e o cliente não recebe nada. O comando `comunicacao-visual:funcoes` desliga, mas não liga: ligar é na tela Materiais.

---

## 16. Total US recalibrado (base 18 + novas 15 + 5 de outubro + 66 de dezembro = 104 US)

| Prioridade | US | Total esforço (h IA-pair) |
|---|---|--:|
| **P0** | COMVIS-001, 002, 003, 006, 009, 017 + NEW-001, NEW-003, NEW-006, NEW-009, NEW-011, NEW-012, NEW-014, NEW-015 | ~110h |
| **P1** | COMVIS-004, 005, 007, 008, 011 + NEW-002, NEW-004, NEW-007, NEW-008, NEW-010, NEW-013 | ~95h |
| **P2** | COMVIS-010, 012, 013, 014, 015 + NEW-005 | ~50h |
| **P3** | COMVIS-016, 018 | ~22h |
| **Total** | **33 US estimadas** (das 104) | **~277h IA-pair** |

As 5 US de outubro de 2026 entraram depois desta conta e não têm estimativa aqui: P0 020 e 021; P1 019, 022 e 023. As 66 de dezembro (024 a 089) também não entram na conta. Contagem: `grep -c "^### US-COMVIS-" memory/requisitos/ComunicacaoVisual/SPEC.md`.

Recalibrado ADR 0106 fator 10x — tarefas codáveis. Tarefas humano-limitadas (treinamento, canary, monitor) mantém wallclock (ver ROADMAP.md).

---

## Anexo — links canônicos

- [MATRIZ-ROI.md](MATRIZ-ROI.md) — 24 features × ROI score + esforço + concorrentes
- [ROADMAP.md](ROADMAP.md) — 5 fases com gate de sinal qualificado
- [ComunicacaoVisual.charter.md](ComunicacaoVisual.charter.md) — charter módulo
- [PLANO-MIGRACAO-6-SAUDAVEIS.md](PLANO-MIGRACAO-6-SAUDAVEIS.md) — plano migração (Vargas removido)
- [proposal ADR `comunicacao-visual-modulo-canonico`](../../decisions/proposals/drafts/comunicacao-visual-modulo-canonico.md) — 7 decisões arquiteturais
- [CASO-PRATICO-OS-COMUNICACAO-VISUAL](../Sells/CASO-PRATICO-OS-COMUNICACAO-VISUAL.md) — dual-doc fiscal NFe55 + NFSe56
- [04-gold-comvis/01-perfil.md](../../research/clientes-legacy-officeimpresso/04-gold-comvis/01-perfil.md) — piloto Gold qualificado
- [_ANALISE-CROSS-CLIENTE.md](../../research/clientes-legacy-officeimpresso/_ANALISE-CROSS-CLIENTE.md) — Gold/Extreme padrões cross-cliente
- [_LICOES-CRITICAS.md](../../research/clientes-legacy-officeimpresso/_LICOES-CRITICAS.md) — anti-bugs Delphi→Laravel
- [ADR 0143 FSM Pipeline canônico LIVE](../../decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)
- [ADR 0121 — modular especializado por vertical](../../decisions/0121-oimpresso-modular-especializado-por-vertical.md)
- [Comparativo Capterra/G2 oimpresso vs concorrentes (2026-04-25)](../../comparativos/oimpresso_vs_concorrentes_capterra_2026_04_25.md)
- [Research Zênite + Mubisys (2026-05-09)](../../research/2026-05-prospeccao/02-concorrentes-zenite-mubisys.md)
- [Research Alfa+Visua+Calcgraf+Calcme + reviews setor (2026-05-09)](../../research/2026-05-prospeccao/03-concorrentes-alfa-visua-calcgraf-reviews.md)
- [RUNBOOK criar módulo](../Infra/RUNBOOK-criar-modulo.md)
- [Modules/NfeBrasil SPEC](../NfeBrasil/SPEC.md) (reuso fiscal)
- [Modules/Jana](../../../Modules/Jana) (reuso IA)
- [Modules/Repair](../../../Modules/Repair) (reuso Kanban PCP — shared infra)
