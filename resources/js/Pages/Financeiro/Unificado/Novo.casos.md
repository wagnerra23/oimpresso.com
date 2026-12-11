---
id: resources-js-pages-financeiro-unificado-novo-casos
casos: Novo lançamento (stub/picker) · /financeiro/unificado/novo
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-10"
---

# Casos de uso — /financeiro/unificado/novo (stub)

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

**Stub** (tier C): hub de 2 cards que levam à Visão unificada com a gaveta de criar aberta no tipo escolhido (`/financeiro/unificado?novo=receber|pagar`). Não tem formulário.

| UC | Comportamento | Força | Âncora | Teste | Status |
|---|---|---|---|---|---|
| UC-NOV-01 | Os cartões do hub levam a rotas que existem, na criação da Visão unificada | must | QA de tela 2026-12-10 · charter da Unificada v21 | `UnificadoNovoHubContratoTest` | 🧪 |

## UC-NOV-01 · Os cartões do hub levam à criação da Visão unificada `[must]`
**Dado** alguém que chega a `/financeiro/unificado/novo` (pelo "Novo lançamento" de Dashboard, DRE, Fluxo, Impostos, Plano de contas ou Conciliação, ou por URL)
**Quando** escolhe "Conta a receber" ou "Conta a pagar"
**Então** vai para `/financeiro/unificado?novo=receber` ou `?novo=pagar`, uma rota GET que existe, e a Visão unificada abre a gaveta de criar (`TituloCreateSheet`) já no tipo escolhido.
- **Por quê:** até 2026-12-10 os cartões levavam a `/financeiro/contas-receber/novo` e `/financeiro/contas-pagar/novo`, que sumiram quando as telas antigas viraram abas da Unificada (#12185/#12187) — os dois cliques davam 404.
- **Teste:** `Modules/Financeiro/Tests/Feature/UnificadoNovoHubContratoTest.php` — lê os `href` do `Novo.tsx` e pergunta ao roteador real; braço de controle prova que os caminhos antigos não casam (a sonda sabe dizer não). A abertura da gaveta pelo `?novo=` é do `Index.tsx` e não está neste teste.
- **Status: 🧪**

> ⚠️ Conflito de rumo registrado: o **contrato de intenção** da Visão Unificada (`governance/design/contracts/financeiro-unificado.intent.json`, `nao_pode_conter: router.visit('/financeiro/unificado/novo')`) e o charter v21 mandam TODO ponto de entrada abrir o `TituloCreateSheet` — ou seja, **esta tela é rota legada em processo de morte**. Investir contrato aqui é dívida.

## [BACKLOG] A rota legada não é o caminho da criação
Status: ⬜ sem prova — a prova vive do outro lado (auditor de intenção da Unificada), não em teste que cite um UC daqui.
Nenhum ponto de entrada da Visão Unificada (primary, ⌘K, empty state) navega pra esta rota; quem chega por URL direta escolhe receber/pagar e é encaminhado (UC-NOV-01).

## Backlog de casos (sem id)
- **[BACKLOG] Nenhuma mutação nem redirect automático** — a tela espera o clique (Anti-hook declarado).
- **[BACKLOG] Prop `tipos` não usada** — o Controller manda, a tela ignora: **pendência [W]** (remover a prop ou usá-la).

## Decisão pendente [W]
Manter como picker (tier C) **ou** aposentar a rota agora que o sheet inline existe. Recomendação [CC]: aposentar com 301 pra `/financeiro/unificado`.

## Trilha do tempo
- 2026-12-10 · [CC] UC-NOV-01: os dois cartões davam 404 (as rotas `/contas-receber/novo` e `/contas-pagar/novo` saíram com #12185/#12187). Passam a levar à Visão unificada com a gaveta de criar aberta (`?novo=receber|pagar`). Ícones com tom de entrada/saída por token, foco visível no cartão, dica dos atalhos N e P. A decisão de aposentar a rota com 301 segue pendente [W].
- 2026-08-17 · [CC] criado no espelho Cowork, magro de propósito (tela em rota de saída).

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
