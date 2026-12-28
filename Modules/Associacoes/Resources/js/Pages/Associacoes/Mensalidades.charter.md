---
id: modules-associacoes-pages-associacoes-mensalidades-charter
page: /associacoes/mensalidades
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.tsx
owner: wagner
related_us: [US-ASSOC-024, US-ASSOC-032]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadro AssocMensalidades e CelularMensalidades — fora do prototipo-ui)"
related_adrs: [93, 358, 451, 469, 470]
alcance:
  rota: /associacoes/mensalidades
  rota_nome: associacoes.mensalidades
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/mensalidades (DRAFT · mensalidades)

> Nasce na ADR 0470 (canvas aprovado). Cada associação é uma empresa (D0). Casos: [`Mensalidades.casos.md`](Mensalidades.casos.md).

## Mission

Saber quem está em dia e quem deve, e agir em lote, lendo e escrevendo no Financeiro da associação — sem livro-caixa à parte.

## Goals — Features (faz)

- KPIs do mês (previsto, recebido, em aberto, sem mensalidade) que filtram a lista; busca e mês — UC-ASSOCM-00.
- Gerar as mensalidades do mês para as ativas — UC-ASSOCM-01.
- Lote: marcar como pago (baixa no Financeiro), suspender (pausa na Cobrança Recorrente), 2ª via (aviso: canal não ligado) e exportar CSV — UC-ASSOCM-02..05.
- Só a empresa da sessão; gravar exige `associacoes.editar` — UC-ASSOCM-06.
- "Marcar como pago" abre um diálogo com a forma de pagamento e baixa só o que venceu e a mensalidade deste mês. A do mês que vem só entra por "Receber adiantado", com o título exato; o segundo clique não acha mais nada — UC-ASSOCM-02 e UC-ASSOCV-07.
- "Marcar como pago" baixa na "Conta que recebe" da regra da mensalidade (Painel) — UC-ASSOCM-07.
- Vazios (canvas AssocVazios): sem conta bancária no Financeiro, sem associada ativa e busca sem resultado, cada um com o próximo passo — UC-ASSOCM-08.
- No celular (390px) a grade vira cartões.

## Non-Goals — Features (NÃO faz)

- ❌ Envio da 2ª via e dos lembretes (canal ainda não ligado).
- ❌ Razão financeiro próprio: tudo é título do Financeiro.

## UX Targets

- Cabe em 1280px sem scroll horizontal; abas do módulo pelo `AssociacaoHeader` (ghosts do DataController); breadcrumb Associação › tela. Só tokens do Design System.

## Refs

- ADR 0470 · ADR 0469 · ADR 0451