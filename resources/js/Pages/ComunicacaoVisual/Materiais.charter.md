---
page: /comunicacao-visual/materiais
component: resources/js/Pages/ComunicacaoVisual/Materiais.tsx
owner: wagner
status: draft
parent_module: ComunicacaoVisual
related_prototype: n/a (o protótipo da CV (comunicacao-visual-page.jsx, producao-cv-*.jsx) não desenha cadastro de material nem de acabamento; a tela segue o PT-01 Lista)
alcance:
  rota: /comunicacao-visual/materiais
  rota_nome: comunicacao-visual.materiais        # name() da rota — é o que o guard procura
  permission: comvis.material.manage      # declarada em DataController::user_permissions
  menu_hook: Modules/ComunicacaoVisual/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: comunicacao_visual_module              # superadmin_package
tier: B
charter_version: 1
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-materiais.md
related_us: [US-COMVIS-002, US-COMVIS-024, US-COMVIS-032, US-COMVIS-033, US-COMVIS-034]
---

# Page Charter — ComunicacaoVisual/Materiais (DRAFT · PT-01 Lista)

> Nascida do Padrão de Tela **PT-01 Lista** via `criar-tela.mjs` (UI-0013). Golden do arquétipo:
> [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md). Contrato comportamental:
> [`Materiais.casos.md`](Materiais.casos.md) · RUNBOOK: [`RUNBOOK-materiais.md`](../../../../memory/requisitos/ComunicacaoVisual/RUNBOOK-materiais.md).
> Sobe de `draft` → `live` com screenshot aprovado pelo [W].

## Persona-alvo

Gerente e balcão da gráfica de comunicação visual. Monitor 1280px.

## Mission

A gráfica cadastra os materiais (preço de venda e custo por m², mínimo cobrado, perda, largura da bobina e emenda) e os acabamentos (preço e como é cobrado) que a calculadora usa. Sem isso o cliente começa com o seletor vazio (auditoria de uso 2026-12-06, lacuna B2).

## Goals — Features (faz)

- Lista de materiais e de acabamentos da empresa, ativos primeiro (UC-CVMAT-01, UC-CVMAT-04)
- Criar e editar pela gaveta lateral; desativar tira do seletor da calculadora sem apagar (UC-CVMAT-03)
- "Catálogo pronto": materiais, acabamentos e produtos em m² ligados, com os preços conferidos antes de gravar, só na empresa da sessão (UC-CVCAT-02, UC-CVCAT-04)
- Ligar o material ao produto da venda, para a Venda V3 cobrar por este cadastro (UC-CVMAT-06)
- Abas do módulo no topo, a mesma lista do sidebar (UC-CVMENU-01)
- Dizer que o material não controla estoque, ligar o controle e abrir a janela de estoque inicial, com a permissão de produto (UC-CVMAT-07)
- Dizer, junto da chave, o que falta na empresa para a função servir (UC-CVMAT-08)
- Oferecer as regras de preço comuns que faltam, com o valor em branco (UC-CVREG-22)
- PT-BR em todo label/placeholder/mensagem

- Ligar e desligar as funções da gráfica da empresa: todas já vêm ligadas em quem tem o pacote e nunca escolheu, as só de tela e as que agem sozinhas (UC-CVMUD-01, 21, 22 e 27)
- Com "Regras de preço" ligada: cadastrar e desativar regras e modelos de produto, e a chapa, a aplicação e a garantia do material (UC-CVREG-02..13)

## Non-Goals — Features (NÃO faz)

- ❌ Não calcula orçamento nem mexe na conta do m² (OrcamentoCalculator): só grava o preço de catálogo confirmado
- ❌ Não apaga material nem acabamento: o orçamento antigo guarda o preço do dia
- ❌ Não escolhe acabamento: isso é na calculadora (UC-CVACB-01) e no lançamento da Venda V3 (UC-V443)
- ❌ Não importa materiais do Delphi (lacuna I4, decisão [W])

## Alcance

Menu: aba "Materiais e acabamentos" no item Comunicação Visual (`DataController::abas`, ADR 0180), mostrada só a quem passa
na permissão `comvis.material.manage`. Pacote `comunicacao_visual_module` (middleware `ComunicacaoVisualLiberado`).

## UX Targets

- Cabe em 1280px sem scroll horizontal; abaixo de 768px cada linha é um cartão (UC-CVMAT-09)
- Listas deferidas (`Inertia::defer`) com skeleton

## Refs

- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros) · Constituição UI v2: UI-0013
- Auditoria de uso 2026-12-06: `memory/requisitos/ComunicacaoVisual/BRIEFING.md`
