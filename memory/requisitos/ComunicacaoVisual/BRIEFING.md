---
id: requisitos-comunicacao-visual-briefing
module: ComunicacaoVisual
status: parcial
updated_at: "2026-12-30"
---

# BRIEFING — ComunicacaoVisual

ERP vertical para gráfica rápida / comunicação visual BR (CNAE 1813-0/01: lona, banner, adesivo, fachada, plotter). **O que roda hoje:** o orçamento por m² com o servidor como fonte de verdade, do cálculo até a OS. A operadora calcula, salva, anexa a arte e manda o link ao cliente; o cliente aceita pelo celular, sem login; a OS nasce com as peças e o total do orçamento e entra no quadro do PCP do `Modules/Producao`; a instalação é agendada com aviso ao cliente por WhatsApp; o pós-cálculo compara orçado com realizado. **Faturamento existe e está desligado:** desde 2026-12-07 (#12020) a OS concluída vira uma venda do core (material em NF-e, instalação em NFS-e) atrás da flag `comunicacao-visual.faturamento.ligado`, que nasce `false`; ligar segue o checklist "Antes de ligar o faturamento para uma gráfica", mais abaixo. O fluxo passo a passo está no [SDD §5.5](SDD-tela-orcamento-m2-v1.0.md).

**Estado:** **parcial** — 7 telas próprias (`Index`, `Materiais`, `Ordens`, `Ordem`, `Agenda`, `Instalacao`, `AceitePublico`), mais a produção no `Modules/Producao`. Nenhum piloto registrado: a previsão de Q3/2026 passou, e a nova data é decisão [W] (ADR 0105).

> 📐 **Contrato desta capacidade:** [`SDD-tela-orcamento-m2-v1.0.md`](SDD-tela-orcamento-m2-v1.0.md) (fluxo em §5.5, CU em §6) +
> os `.casos.md` das 7 telas em `resources/js/Pages/ComunicacaoVisual/`.
> Números (US por estado, casos por veredito, arquivos de teste) não se repetem aqui: `node scripts/governance/requisitos-status.mjs ComunicacaoVisual`, `npm run casos:report` e [`SUPERFICIE.md`](SUPERFICIE.md).

**Capacidades REAIS (existem no código):**
- **Calculadora de orçamento por m²** (`Index.tsx`): catálogo do business no seletor de material (desde 2026-09-24, #7870), mínimo por peça, perda, emenda e acabamentos no cálculo do servidor (#9852, 2026-10-26), salvar e reabrir, anexar arquivo, custo e margem por peça para quem gerencia materiais.
- **Cadastro de materiais e acabamentos por empresa** (US-COMVIS-002, tela `/comunicacao-visual/materiais`, 2026-12-06): preço e custo por m², mínimo por peça, perda, bobina e emenda; acabamento por metro, unidade, m² ou fixo. O "Catálogo pronto" cria de uma vez materiais, acabamentos e os produtos em m² ligados; a gráfica só confere os preços (UC-CVCAT-04).
- **O mesmo cadastro na Venda V3** (US-SELL-087, 2026-12-21): o material ligado a um produto dá o preço da linha, com a conta desta calculadora; o orçamento salvo fica na tela com PDF e WhatsApp do vendedor, e a OS leva medida e acabamentos (UC-V443..V448).
- **Mandar ao cliente** (US-COMVIS-023, #9860): "Link para o cliente" gera o link de aceite (7 dias, uma resposta) e abre o WhatsApp do próprio vendedor, já no número do cliente escolhido no orçamento, com a mensagem pronta. O sistema não envia nada. O PDF do orçamento sai na calculadora e pelo link do cliente (UC-CVPDF-01/02).
- **Aceite pelo link** (`AceitePublico.tsx`): o cliente vê itens e totais gravados, sem custo nem margem, e aceita ou pede ajuste. Aceitar cria a OS; ajuste volta o orçamento a rascunho com o comentário.
- **OS sem redigitar** (US-COMVIS-020): por "Aprovar e criar OS" ou pelo aceite do cliente, `OrcamentoViraOs` cria `comvis_os` com itens, arquivos e o total do orçamento, sem recalcular.
- **OS no quadro do PCP** (US-COMVIS-003, #9885, 2026-10-26): com o roteiro padrão da empresa escolhido no hub, a OS ganha as etapas em `pcp_programacoes` e aparece em `/producao/quadro`. Sem roteiro padrão, ou sem o `Modules/Producao` ligado, nasce fora do quadro. Trocar o roteiro de uma OS à mão ainda não existe.
- **Produção no `Modules/Producao`** (ADR 0431; ADR 0436 ainda `proposto`): quadro, romaneio, simulador de bobina e apontamento por QR tratam `comvis_os`. O operador informa o m² impresso ao concluir a etapa.
- **Agenda da instalação** (US-COMVIS-007, #9721): tela semana × equipe, agendar equipe e veículo na OS com bloqueio de conflito, e aviso ao cliente por WhatsApp ao agendar (#9723, listener no `Modules/Whatsapp`). Desde 2026-11-18/21 existem também a tela do instalador no celular (foto antes/depois, assinatura, concluir), o protocolo em PDF com link público assinado e o envio dele por WhatsApp (#11124 a #11256), e a API dos tipos de instalação com itens de verificação (#11289, sem tela). Faltam arrastar na grade e comissão.
- **Pós-cálculo da OS** (US-COMVIS-005, #9994, 2026-10-28): custo orçado × real e as duas margens, em JSON, para quem vê custo. Atrás de `COMVIS_POS_CALCULO_ENABLED`, desligada por padrão. Sem tela.
- **Apontamento de plotter** (US-COMVIS-004): iniciar/finalizar/cancelar com drift de m², na ficha da OS (`/comunicacao-visual/ordens/{id}`). O pós-cálculo não o usa.
- **Lista e ficha das OS da gráfica** (`/comunicacao-visual/ordens`): quem opera avança a etapa até "Entregue", que grava a data de conclusão (UC-CVOSL-01..05).
- **Orçamento rápido do app das lojas** (`/api/app/orcamentos`): grava pelo mesmo `OrcamentoGravador` da web.
- **Multi-tenant Tier 0**: toda Entity com escopo de `business_id`; os serviços que rodam fora de sessão (link público, app, fila) passam a empresa explícita. Em que lane cada teste roda: `node scripts/governance/test-lane-coverage.mjs`.

**Costuras abertas (decisões do [W], descritas como estão):**
- **Faturamento:** `Services/OsViraVenda` liga a OS concluída a uma venda do core (US-COMVIS-008, #12020). A configuração do servidor segue desligada; desde 2026-12-30 a função `faturar_os` nasce ligada por empresa (US-COMVIS-089), então a OS entregue vira venda em quem tem o pacote e não desligou. A natureza fiscal dos dois produtos (NCM, CFOP, item da LC 116) é do contador e ainda não foi respondida (US-COMVIS-006): a venda nasce com esses campos vazios e nada é emitido por ela.
- **Prazo prometido:** o orçamento grava o prazo de entrega prometido ao cliente e a OS herda; a lista de OS filtra as atrasadas e ordena pelo prazo, e a agenda mostra o prazo (UC-CVPRZ-01..05, 2026-12-07).
- **Funções da gráfica, por empresa** (US-COMVIS-024 e 089, 2026-12-30): as 60 ficam **ligadas** em quem tem o pacote e nunca escolheu, na publicação e na primeira abertura do orçamento ou de Materiais (pedido [W]: "pode ligar tudo que foi feito para comunicação visual" e "pode ligar as 17 também"). Quem já ligou ou desligou fica como está. As duas listas, com o que cada uma muda, estão em `RecursosDaGrafica`: `SO_TELAS` (43, só tela, botão ou aviso interno) e `AGEM_SOZINHAS` (17: preço, custo, estoque, etapa, venda, trava do trabalho e aviso ao cliente). Cada empresa desliga em Materiais, cartão "Funções da gráfica"; a venda da OS e a cobrança por loja, só o administrador. Para todas as empresas de uma vez: `comunicacao-visual:funcoes todas --desligar=<chave>`. A OS entregue antes de a venda ligar na empresa fica como está (UC-CVFEC-09), e os dois produtos da venda nascem na primeira venda (UC-CVFEC-08 e 10).
- **Quando o combinado muda** (US-COMVIS-024 a 031, 2026-12-24, por empresa): remarcar, cancelar e "não deu" na instalação; cancelar a OS com o gasto à vista; mudar o pedido depois do aceite; repetir, aceitar parte e perder orçamento; terceiro, entrega em partes, pendências e aviso de pronto.
- **Regras de preço e dia a dia da OS** (US-COMVIS-032 a 038, 2026-12-24, por empresa): faixa, contrato, urgência, pedido e margem mínimos, chapa inteira, material do cliente, instalação por componente e modelo de fachada; espera do cliente, alteração de arte, retalho, peça do cliente, garantia e conferência da arte.
- **Material sai do estoque** (US-COMVIS-083, por empresa, **ligado** por padrão desde 2026-12-30): o impresso e o perdido ao apontar; na entrega, o que ninguém apontou, pelas chapas ou pela perda que o orçamento contou. Trabalho em andamento segura a entrega, a ficha diz quanto vai sair e por quê, e a sugestão de compra usa a mesma conta (UC-CVBXA-01..11, 2026-12-28).
- **Material guardado para a OS** (US-COMVIS-085, por empresa, **ligado** por padrão desde 2026-12-30, exige a baixa do estoque): aprovar reserva o material no mesmo motor de reservas do núcleo; a ficha e a lista de compras mostram o que falta, outra OS não começa com o que está guardado, e cancelar solta (UC-CVRES-01..07).
- **Metro real da bobina** (US-COMVIS-086, por empresa, **ligado** por padrão desde 2026-12-30, exige a baixa do estoque): o operador confirma os metros, com perda, motivo e sobra; previsto, real e diferença ficam na ficha, e o custo se divide entre as OS do arranjo aceito (UC-CVBOB-01..08).
- **Fachada, visita e equipe de rua** (US-COMVIS-062 a 068, 2026-12-24, por empresa): visita técnica com medidas que vão para o orçamento, o dia do instalador no celular com fila sem internet, serviço a mais com o sim do cliente, preço de letra caixa, luminoso e estrutura, proposta com opções e envelopamento com vistoria.
- **Manutenção, rede de lojas e atenção do dia** (US-COMVIS-069 a 079, 2026-12-24, por empresa): chamado e contrato com garantia por parte, campanha em muitas lojas, placas numeradas com QR, terceirizado com link próprio, o resumo da manhã no sino e leituras com IA dentro do limite da empresa. Rotina `comunicacao-visual:manha` às 6h50.
- **Assistente virtual no WhatsApp** (US-COMVIS-080, 2026-12-24, **desligado** no servidor; na empresa a aba de ajuste e teste já vem ligada): preço pela calculadora, andamento pelo telefone do cadastro, e uma pessoa para o resto. Ver [RUNBOOK-robo](RUNBOOK-robo.md).
- **Gráfica média e grande** (US-COMVIS-039 a 061, 2026-12-24, por empresa): `/comunicacao-visual/painel` com a fila de impressão, urgência, compra somando as OS, rota do dia, números do mês e manutenção da máquina; combinado com o cliente, duas aprovações, dado variável, laudo, link de andamento e venda por entrega; lucro por cliente, vendedor e tipo, meta da equipe, empenho com saldo, limite do cliente, produção em outra unidade e pedido pela internet; automação (ritmo aprendido, avisos do dia, juntar material, preço parecido, texto de retorno) e duas leituras com IA paga, com o limite de IA da empresa.
- **OS canônica:** a etapa (`status_etapa`) avança pela lista e pela ficha da OS (`OrdemController`); qual OS é a canônica (`comvis_os` ou `cv_ordens_producao`, nunca gravada) está aberto.
- **Aviso de instalação:** opt-out por contato (`null` permite); o charter do módulo promete opt-in por OS.
- **Desligar função com algo em aberto** (2026-12-30): serviço no terceiro, peça do cliente e entrega em partes só seguram a OS com a função ligada, e o link do serviço a mais responde 404 com a função desligada. Na atenção do dia é igual: terceiro atrasado, terceiro que ameaça a instalação e a espera pelo terceiro na sugestão de dia pedem `terceiros`; serviço a mais sem resposta pede `equipe_de_rua` e `extras_no_local`. O registro fica e volta a valer ao ligar (UC-CVMUD-24..26, UC-CVRUA-35, UC-CVATE-14..17).

**PLANEJADAS (só SPEC/schema, NÃO construídas):**
- **Entities sem fluxo:** `Substrato`, `InstalacaoCatalogo` e `OrdemProducao` (`cv_ordens_producao`).
- **Aprovação de arte da OS da CV** (US-COMVIS-NEW-004): o link de prova existe no Producao para `pcp_ordens` (UC-FLX-02), não para `comvis_os`.
- Comissão por OS, DAM, CT-e/MDF-e, Jana vertical, loja whitelabel, importador do legado.

**Dependências reais:** UltimatePOS core (auth, `business_id`, permissões `comvis.*`, install 1-click, sidebar); `Modules/Producao` pelos contratos `App\Contracts\Producao\*` (roteiro, custo da hora, custo real); `Modules/Whatsapp` (aviso da instalação); `App\Support\Privacy\PiiRedactor`; `App\Util\OtelHelper`. FSM canon (`app/Domain/Fsm/`) referenciado no schema e num seeder, **não consumido** em runtime.

**SPEC:** [SPEC.md](SPEC.md) · **PII/LGPD:** [PII-LGPD.md](PII-LGPD.md)

## Auditoria de uso (2026-12-06)

**Pergunta do [W]:** o que falta para uma gráfica de comunicação visual (Extreme, Gold, Zoom, Fixar, Mhundo, Produart) usar o oimpresso no dia a dia, de ponta a ponta. Vargas saiu da lista (autopeças, ver [PLANO-MIGRACAO](PLANO-MIGRACAO-6-SAUDAVEIS.md)).

> **Atualização 2026-12-21:** B2, B3, B4 e I1 estão feitos no código, e B1 está construído e desligado. O veredito e as linhas abaixo que não trazem data nova são o retrato de 2026-12-06. Estado por função, em linguagem de venda: [O que o oimpresso faz hoje](../_Geral/O-QUE-FAZ-HOJE.md).

**Veredito em 2026-12-06: ainda não.** O meio da jornada funciona (calcular, mandar o link, o cliente aceitar, a OS nascer, agendar e instalar com comprovante). As duas pontas não: o cliente da gráfica começa sem catálogo e sem tela para criar um, e a OS não vira nota nem cobrança. Também não há como escolher o cliente no orçamento, e sem isso os avisos por WhatsApp não saem.

Medido no código de `origin/main` em 2026-12-06, lendo os arquivos (não houve smoke em produção nesta auditoria).

### Jornada da gráfica, etapa por etapa

| # | Etapa | Estado | Prova |
|---|---|---|---|
| 0 | Ligar o módulo para a empresa | ✅ | Pacote `comunicacao_visual_module` em Superadmin › Pacotes (`DataController::superadmin_package`, default desligado); toda rota do grupo exige o pacote (`Http/Middleware/ComunicacaoVisualLiberado.php`). Seis permissões `comvis.*` no perfil (`DataController::user_permissions`). Para a OS entrar no quadro, o pacote `producao_module` também precisa estar ligado (`Modules/Producao/.../DataController.php:29`), e o Producao não tem piloto. |
| 0b | Menu | ✅ | Orçamento, Ordens, Agenda e Materiais no menu e nas abas (`Http/Controllers/DataController.php`). |
| 1 | Cadastro do cliente | ✅ | O contato do core serve, e a calculadora escolhe o cliente e grava `contato_id` (UC-CVCLI). |
| 2 | Catálogo (materiais, acabamentos, máquinas) | ✅ | Tela `/comunicacao-visual/materiais` desde 2026-12-06 (`CatalogoController`); a empresa recebe os 5 materiais padrão na primeira abertura (UC-CVCAT-01). Desde 2026-12-21 o material se liga ao produto da Venda V3 (UC-CVMAT-06). Máquina/custo da hora vem dos postos do `Modules/Producao`. |
| 3 | Orçamento por m² | 🟡 | Cálculo no servidor com mínimo por peça, perda e emenda (`OrcamentoCalculator.php:19-26`); salvar, reabrir e anexar arte. Desde 2026-12-11 a tela escolhe acabamentos do catálogo por peça e tem instalação e entrega em campos próprios; o servidor calcula e a tela mostra a área cobrada e a emenda (UC-CVACB-01..05). Altura/NR-35 não existe no orçamento; só aparece como tipo em `OrdemProducao.php:141-142`, tabela que nada grava. |
| 4 | Aprovação do cliente | 🟡 | Link de aceite sem login, 7 dias, uma resposta (rotas `orcamento-cv/*`, `AceitePublico.tsx`). O botão abre `wa.me` no número do cliente; sem cliente ou sem celular válido, abre sem número (`resources/js/Lib/whatsapp.ts`). PDF do orçamento existe desde 2026-12-11, na calculadora e pelo link do cliente (UC-CVPDF-01/02). |
| 5 | OS e produção | 🟡 | "Aprovar e criar OS" ou o aceite criam `comvis_os` com itens e arquivos (`Services/OrcamentoViraOs.php`). Com roteiro padrão e o Producao ligado, a OS entra no quadro do PCP. A etapa avança pela lista e pela ficha da OS; o apontamento de plotter fica na ficha. A aprovação de arte por link existe só para a OS do PCP, não para a da CV. |
| 6 | Instalação e agenda | ✅ | Agenda semana × equipe com bloqueio de conflito (`AgendaController`, `Services/AgendaInstalacao.php`); tela do instalador no celular com foto antes/depois, assinatura e concluir; protocolo em PDF com link assinado. Os avisos por WhatsApp ao agendar e ao concluir só saem se o orçamento tiver cliente (`Modules/Whatsapp/Listeners/NotifyInstalacaoCvCustomer.php:23-49`). Tipos de instalação e checklist (EPI, altura) só por API. |
| 7 | Entrega | ✅ | A OS vai até "Entregue" (`status_etapa = concluida`) e grava `data_conclusao` (`OrdemController@avancar`). |
| 8 | Faturamento | 🟡 | `Services/OsViraVenda` cria a venda da OS concluída (material e serviço separados). A configuração do servidor (`comunicacao-visual.faturamento.ligado`) segue `false`; a função `faturar_os` nasce ligada por empresa desde 2026-12-30 (US-COMVIS-089), e os dois produtos da venda nascem na primeira venda. A tabela tributária do CNAE 1813 (US-COMVIS-006) segue sem dado e depende do contador: a venda nasce sem campo fiscal e nada é emitido por ela. Com a função desligada na empresa, a gráfica lança a venda no core para emitir a nota. |
| 9 | Cobrança e financeiro | 🟡 | Vem com a venda da etapa 8. Com a função desligada na empresa, só a venda lançada no core gera conta a receber. |
| 10 | Pós-venda | 🟡 | Pós-cálculo orçado × real existe em JSON, atrás de `COMVIS_POS_CALCULO_ENABLED` (desligada) e sem tela. Comissão (US-COMVIS-011) não existe. |
| 11 | Importação do legado Delphi | 🟡 | `php artisan officeimpresso:import {biz}` lê o Firebird e importa **clientes** (`contacts.legacy_id`). Produtos e vendas saem como `blocked` porque as tabelas do core não têm `legacy_id` (decisão B5 do [W], `OfficeimpressoImporterService.php:88-90`). Materiais e preços do legado para `comvis_materiais`: não existe. |
| 12 | Usabilidade | 🟡 | Notas de tela em 2026-11-11: calculadora 76, Agenda 74, aceite 79 (todas "Advanced", `memory/governance/scorecards/screens/comunicacaovisual-*.yaml`). A tela da instalação (2026-11-18) ainda não tem nota. |
| 13 | Casos de uso e testes | ✅ | 4 telas com charter e `.casos.md` em `resources/js/Pages/ComunicacaoVisual/`; 47 arquivos em `Modules/ComunicacaoVisual/Tests/Feature/` + testes de JS e de browser. Contagem por veredito: `npm run casos:report`. |

### Lacunas, por prioridade

Esforço com o fator IA-pair (ADR 0106), em dias de trabalho. Dono: **A** = agente, **B** = [W], **C** = cliente/terceiro.

**BLOQUEADOR (o primeiro cliente não consegue trabalhar sem):**

| # | Lacuna | Esforço | Dono |
|---|---|---|---|
| B1 | ~~Escolher e construir o faturamento da OS~~ construído em 2026-12-07 (#12020); ligado por empresa por padrão desde 2026-12-30 (US-COMVIS-089). A resposta do contador segue pendente (checklist abaixo) | — | **B** + **C** |
| B2 | ~~Tela de materiais e acabamentos da empresa~~ feita (UC-CVMAT, UC-CVCAT); os 5 materiais padrão entram na primeira abertura do módulo (UC-CVCAT-01) e o "Catálogo pronto" entra por um botão (UC-CVCAT-04) | — | A |
| B3 | ~~Campo de cliente na calculadora e WhatsApp no número dele~~ feito (UC-CVCLI) | — | A |
| B4 | ~~Fechar a OS e lista das OS da CV~~ feito (UC-CVOSL-01..05) | — | A |
| B5 | Certificado A1 do cliente e cadastro na prefeitura para a NFS-e de instalação, no município de cada gráfica | fora do sistema | **C** (com B) |

**IMPORTANTE (dá para começar sem, mas o uso diário cobra):**

| # | Lacuna | Esforço | Dono |
|---|---|---|---|
| I1 | ~~Link para a Agenda no menu e na calculadora~~ feito | — | A |
| I2 | ~~Acabamento, instalação e entrega como linhas no orçamento~~ feito em 2026-12-11 (UC-CVACB-01..05) | 1 | A |
| I3 | ~~PDF do orçamento~~ feito em 2026-12-11 (UC-CVPDF-01/02) | 1 | A |
| I4 | Importar materiais e preços do legado, e produtos/vendas (depende de criar `legacy_id` nas tabelas do core, decisão B5) | decidir 0,5 · 2 | B decide, A constrói |
| I5 | Tela dos tipos de instalação e do checklist (EPI, altura/NR-35) | 1 | A |
| I6 | Tabela tributária do CNAE 1813 (NCM/CFOP/CSOSN) com dados conferidos | 1 + revisão contábil | A, revisão **C** (contador) |
| I7 | Ligar o pacote `producao_module` e definir o roteiro padrão na empresa piloto | configuração | B / C |

**DEPOIS:** pós-cálculo com tela e flag ligada, comissão por OS, aprovação de arte na OS da CV, arrastar na agenda, Jana vertical, loja/whitelabel, CT-e/MDF-e.

### Antes de ligar o faturamento para uma gráfica

> **Desde 2026-12-30** a função `faturar_os` nasce ligada em quem tem o pacote (US-COMVIS-089, pedido [W]). A venda da OS passa a nascer sem os passos 1 a 4 terem sido feitos na empresa: os dois produtos nascem na primeira venda, com NCM e CFOP vazios e natureza `pendente`; sem local de venda com série a venda não nasce e a ficha da OS avisa; nada é emitido por essa venda. A gráfica que lançava a venda à mão precisa parar de lançar ou pedir para desligar a função, senão a mesma OS fica com duas vendas. A lista abaixo segue valendo para o que falta em cada gráfica antes de **emitir nota** da venda da OS, e para ligar a configuração do servidor.

A flag `comunicacao-visual.faturamento.ligado` vale para o sistema inteiro (fica em `Modules/ComunicacaoVisual/Config/config.php`, sem `env()`), então ligar é decisão do [W] e vale para toda empresa que concluir OS. Faça na ordem; não pule o 1.

**1. Levante as respostas (por gráfica, com a fonte de cada uma).** Cliente que vem do Delphi: a resposta é o que ele já emite, lido por `extract-regras-fiscais.py` e `extract-nfse.py`, sem esperar o contador (decisão [W] 2026-12-28). Gráfica nova: o contador responde.
- O trabalho de comunicação visual dessa gráfica sai como **mercadoria (ICMS, NF-e)**, como **serviço (ISS, NFS-e)** ou dividido? As fontes divergem (SEFAZ-SP Consulta 10406/2016 × Súmula 156 do STJ, ver `NaturezaFiscalService`).
- **NCM** e **CFOP** (interno e interestadual) do produto de material.
- **Item da LC 116** do serviço de instalação e, se o município pedir, o código de tributação nacional.
- Regime da gráfica (Simples, Presumido, Real) e CST/CSOSN que valem para ela.
- A prefeitura já tem o cadastro da gráfica para NFS-e, e o certificado A1 está válido?

**2. Rode o comando** na empresa (idempotente, não liga nada e não grava valor):
`php artisan comunicacao-visual:preparar-faturamento {business_id}`
Ele cria os produtos `CV-MATERIAL` e `CV-SERVICO` sem controle de estoque, com NCM e CFOP vazios, e põe os dois na fila do contador com natureza `pendente` (UC-CVFATP-01..03). Se algum produto já existir controlando estoque, o comando sai com erro e não mexe: desligue o controle no cadastro.

**3. Preencha as respostas do contador** no cadastro dos dois produtos (NCM, CFOP) e na tela de naturezas do NfeBrasil (natureza e item da LC 116). Quem decide é o usuário com `nfe.tributacao.manage`.

**4. Confira o que a venda precisa:** um local de venda ativo com série de numeração (o faturamento recusa sem), o consumidor final da empresa (para OS sem cliente) e a série/certificado da NF-e e da NFS-e no NfeBrasil.

**5. Ligue a flag:** `'ligado' => true` em `comunicacao-visual.faturamento` (PR com o antes→depois, regra mestre de valor). Até aqui nenhuma venda nasceu.

**6. Smoke em biz=1** (nunca na gráfica real nem na empresa 4): faça um orçamento com uma peça e instalação, aceite pelo link, leve a OS até "Entregue" e confira, na venda criada:
- o `final_total` igual ao total aceito do orçamento, conferido à mão;
- uma linha do produto de material e uma do produto de serviço, com os valores das parcelas;
- a venda "a receber" e o título no Financeiro;
- concluir de novo não cria segunda venda;
- a separação em NF-e + NFS-e na emissão, sem transmitir, se o certificado for de produção.

Os casos reais CR-EXT-11/12 (`CasosReaisExtremeTest`) fazem a mesma conta no tenant de teste.

### O que o cliente precisa configurar no dia 1

1. Superadmin liga `comunicacao_visual_module` e `producao_module` no pacote da empresa (B).
2. Perfis com as permissões `comvis.*` para balcão, gerente e instalador (C, com ajuda).
3. Materiais com preço/m², mínimo, perda e emenda; acabamentos com preço (C, depende de B2).
4. Postos do PCP com custo da hora e o roteiro padrão (C).
5. Equipe de instalação (usuários) e tipos de instalação com checklist (C).
6. Certificado A1, série da NF-e e cadastro da NFS-e no município (C).
7. Importar os clientes do Delphi com `officeimpresso:import` (A, com o arquivo `.fdb` do cliente).

**Ordem recomendada em 2026-12-06 (B1 a B4 e I1 já construídos):** B1 primeiro, porque decide a forma de B4 e das etapas 8–9; B2 e B3 podem andar em paralelo enquanto você decide. Com B1–B4 e I1 prontos (cerca de 8 a 11 dias de agente), dá para chamar uma das gráficas para um piloto assistido.

---
**Tipo:** BRIEFING destilado (KL-E3). **Estado:** parcial. **Fonte:** código real `Modules/ComunicacaoVisual/` + `resources/js/Pages/ComunicacaoVisual/`, verificado 2026-06-15; redestilações parciais em 2026-07-28 e 2026-10-26; **revisão de 2026-11-11** (auditoria de 2026-11-05, eixo 3) tirou 5 afirmações que já eram falsas: OS fora do quadro do PCP, acabamento à espera do #9852, "2 telas", aceite pelo link como planejado e "telas de PCP" atribuídas à US-COMVIS-005.

> ℹ️ **Por que esta porta segue SEM `distilled_at:`** — decisão técnica, com a fonte medida:
> `measureDistillerFreshness` ([`sdd-scorecard.mjs`](../../../scripts/governance/sdd-scorecard.mjs))
> **não penaliza** porta sem carimbo (só `stamped && stale` conta).
> Carimbar põe o módulo no conjunto *stale-able* de uma métrica **ARMADA** (GT-G3) para sempre:
> qualquer doc do módulo tocado >7 dias depois, por qualquer pessoa, vira `stale +1`. Como este é
> um módulo **em construção sem piloto** (docs mexem em rajada e param), o custo esperado recai
> sobre terceiros e o ganho é nulo. Reavaliar quando houver cutover e cadência de destilação real.
