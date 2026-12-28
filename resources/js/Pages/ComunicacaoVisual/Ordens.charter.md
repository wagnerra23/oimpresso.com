---
page: /comunicacao-visual/ordens
component: resources/js/Pages/ComunicacaoVisual/Ordens.tsx
owner: wagner
status: draft
parent_module: ComunicacaoVisual
related_us: [US-COMVIS-003]
related_prototype: n/a (o protótipo da Produção (producao-cv-page.jsx) desenha o quadro do PCP, que é tela viva do Modules/Producao; a lista das OS da CV segue o PT-01 Lista)
alcance:
  rota: /comunicacao-visual/ordens
  rota_nome: comunicacao-visual.ordens        # name() da rota — é o que o guard procura
  permission: comvis.os.view      # declarada em DataController::user_permissions
  menu_hook: Modules/ComunicacaoVisual/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: comunicacao_visual_module              # superadmin_package
tier: B
charter_version: 1
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-ordens.md
---

# Page Charter — ComunicacaoVisual/Ordens (DRAFT · PT-01 Lista)

> Nascida do Padrão de Tela **PT-01 Lista** via `criar-tela.mjs` (UI-0013). Golden do arquétipo:
> [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md). Contrato comportamental:
> [`Ordens.casos.md`](Ordens.casos.md) · RUNBOOK: [`RUNBOOK-ordens.md`](../../../../memory/requisitos/ComunicacaoVisual/RUNBOOK-ordens.md).
> Sobe de `draft` → `live` com screenshot aprovado pelo [W].

## Persona-alvo

Gerente e balcão da gráfica de comunicação visual. Monitor 1280px.

## Mission

A gráfica vê as OS que nasceram dos orçamentos aprovados e as leva da arte até a entrega. Antes a OS nascia em "arte" e nada a avançava (auditoria de uso 2026-12-06, lacuna B4).

## Goals — Features (faz)

- Lista das OS da empresa: em aberto por padrão, filtro por etapa com contagem, "Todas" (UC-CVOSL-01)
- Botões só para as etapas que o servidor permite: a próxima, ou direto a "Entregue" quando está pronta para entrega (UC-CVOSL-02, UC-CVOSL-03)
- Recusa do servidor aparece na tela (UC-CVOSL-04)
- OS travada (parada, sem arte, sem sinal) leva à ficha em "Resolver", com o motivo (UC-CVFIC-14); entregar com saldo ou pronta com pendência pergunta antes (UC-CVFIC-04, 05)
- No celular cada OS é um cartão (UC-CVFIC-16)
- Quem só vê não tem botão (UC-CVOSL-05)
- O número da OS abre a ficha dela (`/comunicacao-visual/ordens/{id}`, rota `comunicacao-visual.ordem`, [`Ordem.charter.md`](Ordem.charter.md)): peças, arquivos, produção e instalação
- PT-BR em todo label/placeholder/mensagem

- Com a função "entregas" ligada: dias de espera da peça pronta e a prateleira, a mais antiga primeiro (UC-CVMUD-14)
- Com a função "espera_cliente" ligada: há quantos dias a OS está parada pelo cliente (UC-CVDIA-01)

## Non-Goals — Features (NÃO faz)

- ❌ Não volta etapa nem cancela OS
- ❌ Não fatura pela lista: marcar entregue fatura só com a flag `comunicacao-visual.faturamento.ligado` (B1, desligada); a venda gerada aparece na ficha
- ❌ Não substitui o quadro do PCP (Modules/Producao), onde a produção se move por posto
- ❌ Não muda o valor da OS

## Alcance

Menu: aba "Ordens de serviço" no item Comunicação Visual (`DataController::abas`, ADR 0180), mostrada só a quem passa
na permissão `comvis.os.view` ou `comvis.os.update_status`. Pacote `comunicacao_visual_module` (middleware `ComunicacaoVisualLiberado`).

## UX Targets

- Cabe em 1280px sem scroll horizontal
- Listas deferidas (`Inertia::defer`) com skeleton

## Refs

- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros) · Constituição UI v2: UI-0013
- Auditoria de uso 2026-12-06: `memory/requisitos/ComunicacaoVisual/BRIEFING.md`
