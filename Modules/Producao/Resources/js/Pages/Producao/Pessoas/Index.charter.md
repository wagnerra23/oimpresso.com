---
id: modules-producao-pages-producao-pessoas-index-charter
page: /producao/pessoas
component: Modules/Producao/Resources/js/Pages/Producao/Pessoas/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/producao-cv-page.jsx
related_us: [US-PCP-036]
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Producao
related_adrs: [93, 358, 431]
alcance:
  rota: /producao/pessoas
  rota_nome: producao.pessoas.index
  permission: producao.access
  menu_hook: Modules/Producao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: producao_module
tier: B
charter_version: 1
---

# Page Charter — /producao/pessoas (DRAFT · a semana de cada um e "Distribuir a semana")

> Pedido de [W] em 2026-12-31: "Pode programar o Distribuir a semana em um PR próprio". Casos: [`Index.casos.md`](Index.casos.md).
> Âncora visual: a aba Pessoas do protótipo da Produção (UC-PCV-55 e UC-PCV-59, PR #13829). Non-Goals e Anti-hooks além dos
> abaixo são de [W].

## Mission

Mostrar ao gestor a semana de cada pessoa e propor quem faz e quando cada etapa que ainda não tem dia, para ele conferir,
ajustar e confirmar de uma vez.

## Goals — Features (faz)

- Uma linha por pessoa e uma coluna por dia, com as etapas programadas, as instalações e visitas, a ausência e as horas livres — UC-PCPES-05.
- "Distribuir a semana": prévia dos próximos 5 dias úteis com pessoa, dia, hora e motivo, e "Ficam sem dia" com a razão — UC-PCPES-01.
- Trocar a pessoa ou tirar uma etapa refaz a prévia; as seguintes da mesma OS são recalculadas — UC-PCPES-02.
- Confirmar grava só o que ainda vale e diz qual etapa outra pessoa programou no meio — UC-PCPES-03.
- "Desfazer" volta cada pessoa e horário ao que eram — UC-PCPES-04.
- Horário e setor de quem não segue o turno da empresa — UC-PCPES-06.
- Quem não tem `producao.etapa.mover` vê só a própria semana, sem botões — UC-PCPES-05.

## Non-Goals — Features (NÃO faz, nesta entrega)

- ❌ Mover o que já tem dia, já começou ou é instalação.
- ❌ Procurar a melhor combinação da semana inteira: a regra é simples e uma OS por vez.
- ❌ Escolher alguém ao acaso: posto sem operador marcado e etapa sem responsável ficam de fora, com o motivo.
- ❌ Medir produtividade da pessoa. As horas são as marcadas, não as trabalhadas (LGPD Art. 7º).
- ❌ Mostrar o motivo da ausência.
- ❌ Tarefas na semana: a aba Tarefas é outra entrega.

## Automation Anti-hooks

- ❌ Nada é gravado antes de "Confirmar".
- ❌ Nunca muda a situação da OS (FSM): só pessoa e horário da etapa.

## Refs

- ADR 0431 · ADR 0093 · UI-0013 · `Modules/Producao/Services/DistribuicaoDaSemana.php`
