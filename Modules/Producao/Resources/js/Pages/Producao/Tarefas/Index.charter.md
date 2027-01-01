---
id: modules-producao-pages-producao-tarefas-index-charter
page: /producao/tarefas
component: Modules/Producao/Resources/js/Pages/Producao/Tarefas/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/producao-cv-page.jsx
related_us: [US-PCP-037]
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Producao
related_adrs: [93, 358, 431]
alcance:
  rota: /producao/tarefas
  rota_nome: producao.tarefas.index
  permission: producao.access
  menu_hook: Modules/Producao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: producao_module
tier: B
charter_version: 1
---

# Page Charter — /producao/tarefas (DRAFT · o que não é etapa de máquina)

> Pedido de [W] em 2026-12-31: "Pode programar a aba Tarefas em um PR próprio". Casos: [`Index.casos.md`](Index.casos.md).
> Âncora visual: a aba Tarefas do protótipo da Produção (UC-PCV-57, 60 e 61, PR #13841). Non-Goals e Anti-hooks além dos
> abaixo são de [W].

## Mission

Mostrar o que a equipe tem a fazer fora das máquinas, com ou sem OS, e deixar cada um concluir, combinar e assumir dali mesmo.

## Goals — Features (faz)

- Lista por prazo (Atrasadas, Para hoje, Próximas, Sem prazo) ou por OS, com quantas foram concluídas e o prazo da OS — UC-PCTAR-01.
- Avisa a tarefa que vence depois do prazo da OS — UC-PCTAR-01.
- Cria tarefa solta ou de uma OS — UC-PCTAR-02.
- Conclui na lista, com "Desfazer" — UC-PCTAR-03.
- Abre a tarefa ao lado: situação, motivo da parada e comentários — UC-PCTAR-04.
- Prazo, prioridade e quem faz gravam sozinhos — UC-PCTAR-05.
- Quem opera vê as dele e as sem responsável, e assume com "Eu faço" — UC-PCTAR-06.

## Non-Goals — Features (NÃO faz, nesta entrega)

- ❌ Mudar título ou descrição, anexar arquivo e apagar: continua na tela de tarefas do Essentials.
- ❌ Mudar a situação ou o prazo da OS.
- ❌ Mostrar as tarefas na semana da aba Pessoas ou na Ficha da OS.
- ❌ Mostrar a tarefa pessoal de um colega que não é de nenhuma OS.

## Automation Anti-hooks

- ❌ A Produção nunca grava em `essentials_to_dos` direto: só pelo contrato `App\Contracts\Tarefas\TarefasDaProducao`.
- ❌ Cada mudança grava só o campo dela; nunca reenvia a tarefa inteira.
- ❌ OS que a pessoa não pode ver não mostra número nem cliente.

## Refs

- ADR 0431 · ADR 0093 · UI-0013 · `Modules/Essentials/Services/TarefasNaProducao.php`
