---
id: requisitos-financeiro-briefing
module: Financeiro
status: producao
updated_at: "2026-12-18"
distilled_at: "2026-09-06"
distilled_by: jana:distill-module-truth
---

# BRIEFING — Financeiro (verdade destilada)

## Estado atual
Visão unificada de Contas a Receber, Contas a Pagar, Fluxo de Caixa, Cobrança (a tela Boletos foi aposentada por [W]; `GET /financeiro/boletos` responde 301 para `/financeiro/cobranca` e só o `POST /boletos/{remessaId}/cancelar` segue vivo), Conciliação OFX e workflow de aprovação, em produção. As telas vivem em `resources/js/Pages/Financeiro/` — a onda #5686 move `.tsx` pro módulo dono (quais já migraram é derivado: `git ls-files 'Modules/**/Resources/js/Pages/**/*.tsx'`) e o Financeiro ainda não migrou, por isso confirme o path antes de editar tela (não há `.tsx` dentro de `Modules/Financeiro/`). Cobertura funcional: `AUDIT-FUNCOES-2026-05-19.md` (snapshot datado, não porta viva — não copie o número). Paridade visual: gate `visual-regression` (baseline `financeiro-unificado`; o título `VISREG-FIN-001` tem 4 escritores com a mesma chave — seeder, closure de `routes/web.php`, `UnificadoController::ensureVisregFlowTitulo` e `FinanceiroFlowBaselineTest` — ver `memory/licoes-rejeitadas.md`). Contrato de tela: `SDD-tela-financeiro-v1.0.md` (ADR 0351, #4867) + contagem viva em `node scripts/governance/requisitos-status.mjs Financeiro` (`_STATUS-GENERATED.md`).

## Capacidades
- Boleto real via Banco Inter (ADR 0170 `paymentgateway-extracao-camada-cobranca`, arquivada — a extração já é fato no código; Inter/C6/Asaas/BcbPix já plugados no PaymentGateway; habilitação por business é decisão [W] — estado de flag em prod não é fato de repo, ver `memory/what-oimpresso.md` §Padrão arquitetural, linha `Modules/PaymentGateway`).
- Conciliação de extrato com match sugerido por score (`ConciliacaoController`, `POST /financeiro/conciliacao/{lineId}/match`). O evento `TituloCriado` tem listener de audit log (`OnTituloCriadoLog`) — log, não conciliação.
- Extrato automático via Pluggy (Open Finance, US-FIN-074): `financeiro:pluggy-sync` grava o extrato das contas com `metadata.pluggy.account_id` em `fin_extrato_lancamentos`, que a Conciliação lê junto com o OFX. **Desligado e fora do caminho:** decisão [W] 2026-10-26 — extrato automático é pelo banco direto (Inter via `SyncBankStatementsJob`), sem agregador; o comando do Pluggy fica como base inerte.
- Extrato dos outros bancos (US-FIN-084): OFX importado direto no extrato da conta (`financeiro:importar-extrato-ofx`, atrás de `FINANCEIRO_EXTRATO_OFX_CONTA`, desligada) grava em `fin_extrato_lancamentos` pelo mesmo `StatementPersister` do sync do Inter, então a Conciliação lê igual. Em 27/10/2026 nenhuma conta de produção tinha credencial de API de banco; as credenciais de BB e Bradesco são do [W].
- Workflow de aprovação com visão AR/AP integrada (`aprovacao_status` em `fin_titulos`).
- Ações em lote na Visão Unificada (`POST /financeiro/unificado/bulk`) com confirmação e audit trail (até 500 títulos por chamada — limite de contrato do endpoint, US-FIN-031/#3905).
- Baixa por perda (decisão [W] 2026-12-18): título a receber que nunca será pago é quitado por baixa `meio_pagamento = perda`, sem conta bancária. Não é dinheiro: fica fora de recebido/pago, fluxo realizado, base do DAS, exportação contábil e dos sinais da Forja (`TituloBaixa::semPerda`, ou `MEIOS_SEM_CAIXA` onde a compensação já ficava fora — a regra da compensação não mudou); entra na DRE como despesa "Perdas com clientes" no mês da baixa. Sem tela de lançamento manual — gravada por script (primeiro uso: títulos antigos da empresa 164).
- Bridge de despesas → títulos (`financeiro:bridge-expense-to-titulos`), corrigida após quebrar em produção (US-FIN-068: filtrava `transactions.deleted_at`, coluna inexistente; o comando não é agendado, então a falha era silenciosa).
- Conferência do dinheiro (`financeiro:conferir-dinheiro`, só leitura): compara baixas, títulos, vendas e caixa por empresa em 11 checagens; com `--avisar` grava um aviso por dia para a equipe interna, sem empresa dona. Roda todo dia às 5h40 e põe um resumo no sino da equipe da plataforma; desliga com `FINANCEIRO_CONFERENCIA_DIARIA_ENABLED=false`.

## Gaps
- Sicoob aguarda credenciais sandbox do cliente.
- Celular: o app `oimpresso-app` lê e baixa lançamentos por `/api/app/financeiro/*`; visão do dia, pedido de aprovação e comprovantes estão no #13334. Instalar a tela web como PWA não foi feito. Régua de cobrança (US-FIN-071/033): e-mail depois do vencimento e, com `dias_antes` configurado, antes dele (desligada por padrão, por business). O WhatsApp e o campo `dias_antes` já estão em Configurações da empresa (US-FIN-033, US-RB-059); falta o link de pagamento no texto do lembrete.
- Importação CSV pendente. O parser de retorno CNAB vive no `PaymentGateway` (`CnabRetornoProcessor` + tela `Settings/PaymentGateways/CnabRetorno`) desde a extração da ADR 0170 — o gap do Financeiro é só o CSV.
- Testes em quarentena (quarentenado não roda na lane e portanto não produz veredito): lista e razões em `.github/financeiro-pest-quarantine.list` (lane `financeiro-pest.yml`, cujo context `PHP / Pest (Financeiro · MySQL)` consta de `governance/required-checks-baseline.json`); a triagem de 2026-08-02/03 (buckets A–E da própria lista) separou teste podre, RefreshDatabase, DB-dependente falhando, skip total e flake por ordem — re-rode a lista, não copie a triagem.
- US-FIN-055 aberta (`total_remaining_amount`). Os demais defeitos vivos saem do bucket C de `.github/financeiro-pest-quarantine.list` — re-rode, não copie; em 2026-08-05 a triagem registrou uma suspeita não fechada em `aprovacao_status` (US-FIN-027/028), e nenhum dono a rastreia hoje.

## Depende do [W] — DDA e pagamento de contas (US-FIN-078/079)
O código nasce atrás de flag desligada; ligar exige, nesta ordem:
- **Fonte do DDA (US-FIN-078).** Em 2026-10-27 nenhuma fonte consultada documenta consulta de DDA na API do Inter (o código só usa cobrança, saldo e extrato). Decidir a fonte: confirmar com o Inter se a conta PJ tem DDA por API, ou contratar provedor de DDA. Até lá `financeiro:dda-sync` sai com erro "nenhuma fonte registrada". Depois: `FINANCEIRO_DDA_ENABLED=true`.
- **Escopos de pagamento no Inter (US-FIN-079).** A integração no Inter Empresas precisa dos escopos de pagamento de boleto, de pagamento Pix e de webhook de banking, além dos de extrato que já usa. A aprovação de cada pagamento no app do Inter (se a conta exigir aprovador) também é do [W].

## Última mudança
**2026-12-22** · Visão Unificada: pagamento sem aprovação fica bloqueado (tela, lote, app, banco e agrupamento), envio repetido de baixa grava uma vez, valor inválido é recusado, recebimento estornado sai do cartão Recebido, mudar o valor derruba a aprovação e quem só vê um tipo não altera o outro (UC-FUNI-22 a 27).

Desde 2026-08-18 o módulo recebeu mudança de segurança Tier 0 (#6335 — superadmin deixa de ver Financeiro/NFSe de todas as empresas, 2026-08-26), fix do `financeiro:install` que gravava fora do gate (#6305), saída de teste da quarentena (#6018) e E2E Browser novos — Conciliação (#6476), Caixa (#6631) e Cobrança (#6632), com fix de `SetSessionData` nas rotas de conciliação (#6629); Plano de Contas (#6457) e Impostos (#6466) ganharam contrato Pest Feature, não Browser. Antes disso, mudanças estruturais sem impacto em capacidade (#5686 telas no módulo dono, #5568 SCOPE fora de `Modules/` por ADR 0375, #5547 fusão dos CHANGELOG).

## Proveniência (destilado de)

- audit `requisitos/Financeiro/AUDIT-FUNCOES-2026-05-19.md` — AUDIT-FUNCOES-2026-05-19.md
- audit `requisitos/Financeiro/CAPTERRA-INVENTARIO.md` — CAPTERRA-INVENTARIO.md
- session `sessions/2026-09-05-arte-folha-encargos-br.md` (2026-09-05) — 2026-09-05-arte-folha-encargos-br.md
- session `sessions/2026-08-20-visreg-narrativa-do-comentario.md` (2026-08-20) — 2026-08-20-visreg-narrativa-do-comentario.md
- session `sessions/2026-08-17-financeiro-prototipo-medido-e-o-boletos-aposentado.md` (2026-08-17) — 2026-08-17-financeiro-prototipo-medido-e-o-boletos-aposentado.md
- session `sessions/2026-08-17-visreg-relogios-divergentes-e-pedidos-cowork.md` (2026-08-17) — 2026-08-17-visreg-relogios-divergentes-e-pedidos-cowork.md
- handoff `handoffs/2026-08-17-1615-financeiro-prototipo-ja-aplicado-boletos-aposentado.md` (2026-08-17) — 2026-08-17-1615-financeiro-prototipo-ja-aplicado-boletos-aposentado.md
- session `sessions/2026-08-14-censo-redacao-brl-em-codigo.md` (2026-08-14) — 2026-08-14-censo-redacao-brl-em-codigo.md
- session `sessions/2026-08-13-espelho-cowork-medir-vs-consertar.md` (2026-08-13) — 2026-08-13-espelho-cowork-medir-vs-consertar.md
- handoff `handoffs/2026-08-12-1617-arquitetura-react-modulos-e-as-3-claims-derrubadas.md` (2026-08-12) — 2026-08-12-1617-arquitetura-react-modulos-e-as-3-claims-derrubadas.md
- handoff `handoffs/2026-08-12-1755-glob-inertia-e-as-duas-camadas-de-mudez.md` (2026-08-12) — 2026-08-12-1755-glob-inertia-e-as-duas-camadas-de-mudez.md
- session `sessions/2026-08-11-contrato-fantasma-e-a-fronteira-de-modulo-morto.md` (2026-08-11) — 2026-08-11-contrato-fantasma-e-a-fronteira-de-modulo-morto.md
- session `sessions/2026-08-08-primary-os-btn-13-telas-e-o-override-fantasma.md` (2026-08-08) — 2026-08-08-primary-os-btn-13-telas-e-o-override-fantasma.md
