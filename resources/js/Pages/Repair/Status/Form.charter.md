---
id: resources-js-pages-repair-status-form-charter
page: /repair/status/create
component: resources/js/Pages/Repair/Status/Form.tsx
related_prototype: prototipo-ui/cowork/Wagner/repair-status-form.jsx
runbook: memory/requisitos/Repair/RUNBOOK-repair-status.md
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: Repair
related_us: [US-REPA-005]
related_adrs: [93, 104]
tier: A
charter_version: 1
---

# Page Charter — /repair/status/create e /repair/status/{id}/edit

## Mission

Criar e editar um status do reparo: nome, cor, ordem, se conclui a folha, o aviso de WhatsApp
e os modelos de SMS e e-mail que saem quando a OS entra no status. Uma página serve as duas
rotas; `status` nulo é "novo".

## Goals

- Campos e ordem do protótipo `repair-status-form.jsx` (`StatusPagina`): Identificação · Aviso ao cliente · Modelos de mensagem
- Etiquetas clicáveis inserem no campo focado (as mesmas de `RepairUtil::getRepairStatusTemplateTags()`)
- Pré-visualização com OS de exemplo (nunca dado de cliente)
- Editar mostra quantas folhas estão no status agora (prop deferida)
- Salvar: POST `/repair/status` ou PUT `/repair/status/{id}`, volta para a lista com aviso

## Non-Goals

- ❌ Excluir status (folha órfã; ver aviso em Status/Index)
- ❌ Reordenar arrastando (ordem é número)
- ❌ Mensagem de WhatsApp fora de "pronto" e "aguardando peças" (cada número tem só esses dois templates)

## UX Anti-patterns

- ❌ Modal para criar ou editar (charter de Status/Index)
- ❌ Item de Select com valor vazio (Radix; §5 2026-06-29) — "Não avisar" usa sentinela

## Automation Hooks

- `RepairStatusController::create/edit` respondem Inertia só com `X-Inertia`; o modal Blade da configuração legada segue igual
- `store/update` validam nome obrigatório na visita Inertia e redirecionam para `/repair/status`

## Automation Anti-hooks

- ❌ NÃO edita status de outro `business_id` (edit 404, update não acha)
- ❌ NÃO dispara SMS, e-mail nem WhatsApp ao salvar (só configura)

## Métricas vivas (Pest GUARD)

[`Form.casos.md`](Form.casos.md), defendido por
[`RepairStatusContratoTest`](../../../../../Modules/Repair/Tests/Feature/RepairStatusContratoTest.php) (UC-RSTFRM-01/02).
