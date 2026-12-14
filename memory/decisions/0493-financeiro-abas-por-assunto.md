---
slug: 0493-financeiro-abas-por-assunto
number: 493
title: "Financeiro — abas por assunto: Caixa, Financeiro e Banco na sidebar, configuração no botão Configurar (supersede parcial da 0313)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
decided_by: [W]
decided_at: "2026-12-10"
module: financeiro
quarter: 2026-Q4
tags: [ux, navigation, subnav, sidebar, financeiro, prototipo-cowork]
supersedes: []
supersedes_partially: ["0313-financeiro-subnav-unificada-fidelidade-prototipo"]
amends: []
superseded_by: []
related:
  - "0313-financeiro-subnav-unificada-fidelidade-prototipo"
  - "0180-sidebar-v3-5-grupos-ghosts-header"
pii: false
review_triggers:
  - "Quem usa a Conciliação no dia a dia não achar o Banco na sidebar → reavaliar o nome ou a posição"
  - "Contas a Receber redirecionada para a Unificada → tirar a aba da lista do Financeiro"
---

# 0493 — Financeiro: abas por assunto

## Contexto

A [ADR 0313](0313-financeiro-subnav-unificada-fidelidade-prototipo.md) pôs a mesma barra de abas
em toda tela do Financeiro, copiada do protótipo. A barra misturava quatro coisas: operar
(Cobrança), analisar (Fluxo, DRE), o banco (Conciliação) e configurar (Plano de contas). A sidebar
tinha Caixa (que juntava a gaveta do PDV com Extrato, Conciliação e Contas bancárias), Cobrança e
Financeiro. [W] 2026-12-10, textual: *"para mim esta bagunçado"*; escolheu "Reorganizar".

## Decisão

1. **A sidebar diz o assunto.** Grupo FINANÇAS: **Caixa** (a gaveta do PDV, sem abas) ·
   **Financeiro** · **Banco** · Cobrança Recorrente (sem mudança).
2. **A barra mostra as abas do assunto da tela.**
   - Financeiro: Lançamentos · Cobrança · Fluxo de caixa · DRE · Relatórios · Impostos e
     obrigações · Contas a Receber · Despesas (só com a flag) · Contabilidade.
   - Banco: Extrato · Conciliação · Contas bancárias.
3. **Configuração sai das abas** e vai para o botão **Configurar**, à direita da barra do
   Financeiro: Plano de contas · Categorias · Categorias de despesa · Gateway de pagamento · Contador.
4. O servidor (`Modules/Financeiro/Http/Controllers/DataController.php`) continua tirando o que a
   pessoa não abre. A ordem, o rótulo e o ícone das abas ficam em `financeiroMenu.ts`.
5. O protótipo (`prototipo-ui/cowork/Wagner/data.jsx` e `app.jsx`) muda junto: a forma nova é
   decisão de [W], e o protótipo continua sendo a fonte da forma (UI-0029).

## Consequências

- Some a entrada "Cobrança" da sidebar; quem a usava acha Cobrança como aba do Financeiro.
- A barra fica mais curta: a 1280px o Banco cabe inteiro e o Financeiro manda o excedente para o `⋯`.
- O que segue da 0313: uma barra por tela, em linha própria abaixo do título (`FinanceiroAbas`).
