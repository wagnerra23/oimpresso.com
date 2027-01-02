---
id: requisitos-sells-briefing
module: Sells
status: producao
updated_at: "2027-01-02"
distilled_at: "2026-09-06"
distilled_by: jana:distill-module-truth
---

# BRIEFING — Sells (verdade destilada)

## Estado atual
Sells é feature CORE do UltimatePOS (não existe um módulo `Sells` sob `Modules/`): telas em `resources/js/Pages/Sells/` (Index, Create, Drafts, Quotations, Subscriptions, entre outras — inventário vivo é o diretório), lógica em `SellController`, `SellPosController` e `SellsV3Controller`. A tela de venda V2 (Inertia/React) está LIVE para biz=4 (ROTA LIVRE, maior parte do volume) desde 2026-05-27 (evidência tripla: guard biz=4 removido, flag default `true`, bugs da Larissa corrigidos em 27/05); o relógio humano segue aberto (canary 7d / monitor 30d, `SPEC.md` §US-SELL-001), com a remoção da Blade em US-SELL-009 `_pendente_`. Model `app/Transaction.php` (`type='sell'`), pipeline `app/Domain/Fsm/`; SDD `SDD-tela-venda-v1.0.md` (ADR 0351, #4868). A restrição de negócio de [L] é literal: a tela do Guilherme e da Larissa não pode ser alterada — como a flag é default `true` no fallback offline-safe do `FeatureFlagService` (o valor vivo está no GrowthBook self-hosted, não consultado), editar `Create.tsx` e deployar atinge a ROTA LIVRE direto — por isso existe a preview `/sells/create-v3` (desde 2026-08-07), paralela à ativa `/pos/create`, sem cutover previsto (contrato em `CreateV3.charter.md` + `CreateV3.casos.md` + `RUNBOOK-create-v3.md`). Capacidade e design são eixos não somáveis; Sells não tem module-grade canônico (`governance/module-grades-baseline.json` marca `deprecated_pending_decision` — decisão [W] pendente: criar wrapper ou deprecar a entrada). Contagem viva: `node scripts/governance/requisitos-status.mjs Sells`.

## Capacidades
- Venda V2 em produção; a V3 (`/sells/create-v3`) grava pelo mesmo `POST /pos` da venda atual quando a flag `useV3SellsGravar` está ligada para a empresa, e sem a flag só mostra; `/sells/{id}/edit-v3` reabre orçamento e grava sem flag. Ela calcula no front o lançamento de item — área, quantidade faturada, unitário líquido, total, parcelas e tributação/DIFAL (conflito registrado no charter, decisão de [L]) — e tem drawer de item com abas (#6360).
- Lista de rascunhos (`Drafts`): coluna Valor e menu Ações com Imprimir e Excluir; o Excluir pede confirmação e exige `draft.delete`, que agora vale só para rascunho comum da própria empresa (P-076, UC-DRAFT-06/07). A ROTA LIVRE usa o rascunho como venda condicional.
- Drawer `SaleSheet` no desenho do protótipo (2026-12-15, UC-SIDX-16/17): cabeçalho com nº, cliente e total; painel Etapa com processo, trilha e ações executáveis por estágio com RBAC (ADR 0143); abas Itens (cartões, lápis que abre o Editar, comentário por item), Fiscal, Pagamento, Timeline (linha do tempo do protótipo) e ✦ IA.
- Integração veículo/Oficina, ligada só quando `OficinaAuto` está instalado.
- Emissão fiscal NFe/NFS-e individual e em lote a partir da lista de vendas.
- Número de série no item: fica na observação do item e volta na edição; com a regra `numero_de_serie` ligada, liga a peça de Números de série, recusa a que já foi vendida, avisa do número não registrado e pede o número na venda nova do produto que já tem peça registrada. Na venda com nota ou de acerto o campo fica fechado, com a regra ligada ou não (US-ESTOQUE-018, UC-SEDIT-42 a 50).
- Edição recusada mantém o que a pessoa digitou (UC-SEDIT-49).
- Devolução de venda (`/vendas/devolucoes`, telas em `resources/js/Pages/SellReturn/Ocorrencias/`; [RUNBOOK](RUNBOOK-devolucoes-ocorrencias.md) · [casos de uso](CASOS-USO-DEVOLUCAO.md)): com a venda escolhida, **devolve o valor pago**, já com o desconto da venda. A tela avisa que houve desconto e mostra os dois valores (pago e preço das peças). Devolver mais que o valor pago exige um motivo, que fica gravado e aparece na gaveta com quem registrou (UC-DVREG-29, UC-DVOC-40).
- Busca de produto (UC-V459): o operador escolhe em quais campos ela procura (nome, SKU, EAN, lote e os quatro campos personalizados, com o nome que a empresa deu). Vale na Venda V3 e nas outras telas de venda; a escolha fica no navegador.
- Peça reservada (US-SELL-088): no PDV, na edição clássica e na Venda V3, a peça com reserva de outra venda ou OS na filial mostra "7 disponíveis, 3 reservadas" e avisa quando a venda passa. O padrão deixa vender; a empresa que desliga "Vender peça reservada" tem a recusa no servidor, na venda nova, na edição e no orçamento que vira venda. Fora: app, API do Connector e o aviso na tela `Sells/Edit` (o servidor recusa do mesmo jeito).
- Dois caixas no mesmo instante (US-SELL-089): a venda, a edição que finaliza, o orçamento convertido, o app e a API travam o contador e o saldo antes de ler, então o segundo espera a vez e as duas gravam. O mesmo orçamento convertido por duas pessoas juntas vira uma venda só, e a segunda é avisada (UC-VNUM-04). A lane `simultaneas-mariadb-pest` prova no banco da produção.
- Cobrança e pagamento: chip/drawer de cobrança, linha de pagamento e diálogo rápido.
- Caixa do dia por origem (`Caixa/Index`), painel de IA da venda (`SaleAiPanel`) e impressão (orçamento A4, recibo 80mm, PDF, modo apresentação).
- Guards Tier 0 de valor após o incidente `num_uf` (2026-06-05, `final_total` inflado em biz=4; fix #2279): `IncidentValorInfladoNumUfTest`, `NumUfHeuristicPtBRTest`, `NumericInputPtBR`, `SellsFinalTotalAuditCommand` e a rule `calculo-valor-estoque`.

- Frente de caixa (US-SELL-090, [RUNBOOK](RUNBOOK-frente-de-caixa.md)): com a regra da loja ligada, "Nova venda" abre a tela de balcão, com fotos, leitor, cor e tamanho num toque, preço do cliente, recebimento na mesma tela, venda suspensa, troca que vira crédito e caixa do dia. Grava pelo mesmo `POST /pos`. Desligada, a empresa segue na venda completa.

## Gaps
- US-SELL-040 (P0): os guards do `num_uf` pegam a classe do incidente, mas não há teste HTTP provando que `final_total` grava certo de ponta a ponta.
- US-SELL-009: remover a Blade legacy da venda — só após cutover na ROTA LIVRE + 30 dias de monitor (relógio humano).
- Reverter/estornar um cancelamento: plausível, sem rota nem US achadas — não medido.
- Erratas que não voltam como gap: o dashboard `/relatorios/vendas-origem` é fantasma; ADR 0192 não é gap.
- Devolução, em aberto (decisão [W] pendente): troca sem achar a venda não tem fluxo próprio; a API do Connector, a tela antiga de devolução e a troca pela Venda V3 ainda não pedem o motivo de devolver mais que o valor pago.
- US-SELL-075 (maquininha/TEF): a camada independente da adquirente existe (`Modules/PaymentGateway/Services/Tef/`, driver `simulador`, flag `SELLS_TEF_ENABLED` desligada). **Decisão [W] pendente: qual integrador.** Pesquisa de 2026-10-27: o caixa é web, então TEF clássico (SiTef, PayGo) exige um agente instalado no PC da loja; terminal em nuvem (Mercado Pago Point pela API Orders, Stone Connect) funciona direto do navegador e tem sandbox. Recomendação técnica: terminal em nuvem, começando pela adquirente que a loja já usa. Envolve contrato e credencial da empresa, por isso é do [W].

## Última mudança
2027-01-02: frente de caixa em `/pos/create`, atrás da regra da loja `frente_de_caixa`, desligada por padrão (US-SELL-090). Antes:
2026-12-30: duas pessoas gravando no mesmo instante não perdem a venda nem convertem o mesmo orçamento duas vezes (US-SELL-089, #13662). Antes:
2026-12-28: a venda mostra a peça reservada para outra venda ou OS e avisa; a empresa pode escolher recusar (US-SELL-088). Antes:
2026-12-23: devolução com desconto na venda devolve o valor pago e pede motivo para devolver mais (#13327). Antes:
2026-12-15: gaveta da venda refeita no desenho do protótipo (cabeçalho, painel Etapa, abas, linha do tempo), sem mudar valores nem ações. Antes:
2026-11-10: excluir rascunho pela lista + coluna Valor (P-076, aprovado por [M]). Antes:
Contrato de comportamento do editor (#6455, 2026-08-31) e as abas do drawer de item (#6360, 2026-08-27); depois, a Fronteira da preview (#6484, 2026-09-03) e o design-sync (#6892, 2026-09-06).

## Proveniência (destilado de)

- audit `requisitos/Sells/AUDIT-cockpit-runbook-Create-2026-05-15.md` — AUDIT-cockpit-runbook-Create-2026-05-15.md
- audit `requisitos/Sells/CAPTERRA-DESIGN-FICHA.md` — CAPTERRA-DESIGN-FICHA.md
- audit `requisitos/Sells/CAPTERRA-FICHA.md` — CAPTERRA-FICHA.md
- session `sessions/2026-08-14-censo-redacao-brl-em-codigo.md` (2026-08-14) — 2026-08-14-censo-redacao-brl-em-codigo.md
- handoff `handoffs/2026-08-11-1514-venda-v3-densidade-e-a-utilitaria-que-nao-mordia.md` (2026-08-11) — 2026-08-11-1514-venda-v3-densidade-e-a-utilitaria-que-nao-mordia.md
