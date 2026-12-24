---
id: resources-js-pages-oficina-auto-gestao-charter
page: /oficina-auto/gestao
component: resources/js/Pages/OficinaAuto/Gestao.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-gestao.md
related_prototype: n/a (sem protótipo; segue a forma das outras abas da Oficina)
related_us: [US-OFICINA-050]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 1
---

# Charter — Oficina Auto · Gestão da oficina

> **v1 · 2026-12-24.** Pedido do Wagner: casos de uso de oficina pequena, média e grande.

## Mission
Mostrar num lugar só o que pede atenção na oficina e onde se muda como ela trabalha.

## Goals
- **Hoje**: fila da recepção, relatos de motorista, prontos que ninguém retirou, encomenda atrasada, serviço acima do tempo e revisão vencida.
- **Peças, Equipe, Frota, Serviços prontos, Números e Ajustes**, cada uma só com a função dela ligada.
- **Uma ação por linha**, no lugar onde a pessoa já está olhando.

## Non-Goals
<<<<<<< HEAD
- NÃO liga nem desliga função: isso é `php artisan oficinaauto:recursos` (RUNBOOK-recursos-por-empresa).
=======
- NÃO liga nem desliga função: isso é da plataforma, em `/oficina-auto/funcoes` (RUNBOOK-funcoes).
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
- NÃO paga comissão nem emite nota: a conta é para conferência.

## UX targets
- A 1280 px as tabelas cabem sem rolagem da página. No celular, a tabela rola dentro da caixa dela.

## Automation hooks
- Cada parte lê a sua rota JSON só quando a aba abre, e relê depois de cada ação.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca mostrar a aba na empresa sem função ligada (a rota responde 404).
- Nunca mostrar valor a quem não tem `oficinaauto.valores.view` quando a função `equipe` está ligada.
