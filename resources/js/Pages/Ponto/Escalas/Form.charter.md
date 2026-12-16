---
id: resources-js-pages-ponto-escalas-form-charter
page: /ponto/escalas/create
component: resources/js/Pages/Ponto/Escalas/Form.tsx
related_prototype: prototipo-ui/cowork/Wagner/ponto-telas.jsx
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: Ponto
related_us: [US-PONT-005]
related_adrs: [114, 101, 93, 182]
tier: B
charter_version: 1
---

# Page Charter — /ponto/escalas/create (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters. Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> Backend: `Modules/Ponto/Http/Controllers/EscalaController@create`/`@store`/`@edit`/`@update` (rotas `ponto.escalas.create`/`.store`/`.edit`/`.update`, permissão `ponto.access`). Formulário dual create/edit de escala (padrão de jornada).

---

## Mission
O gestor cria ou edita um padrão de jornada (escala): nome, código, tipo (FIXA/FLEXÍVEL/12x36/6x1/5x2), carga diária/semanal em minutos e flag de banco de horas. No modo edição, o gestor cadastra e muda os turnos de cada dia da semana (D-ESC-TURNOS, escopo liberado pelo [W] em 2026-12-15).

---

## Goals — Features (faz)
- Formulário dual: cria (`POST /ponto/escalas`) ou edita (`PUT /ponto/escalas/{id}`), decidido por `escala` presente.
- Campos: nome (obrigatório), código, tipo (enum), carga diária (60–600 min), carga semanal (0–3600 min), permite banco de horas.
- No edit, turnos por dia da semana editáveis: salvar troca o conjunto inteiro (`PUT /ponto/escalas/{id}/turnos`, UC-ESCF-04..06).
- Validação com feedback inline; toast de sucesso/erro.

---

## Non-Goals — Features (NÃO faz)
- ❌ Não aceita dois turnos no mesmo dia da semana (a tabela não tem outra chave de dia). _(O antigo Non-Goal "turnos read-only" saiu por decisão [W] 2026-12-15: "Ponto pode editar sim e turno".)_
- ❌ Não atribui a escala a colaboradores — atribuição é na tela do colaborador.
- ❌ Não cria escala em outro business — `business_id` injetado no store (Tier 0 multi-tenant).
- ❌ Não calcula apuração — só define o padrão de jornada.

---

## UX targets
- p95 < 1500ms (admin) / < 800ms (produção) ; cabe em 1280px (ROTA LIVRE) ; AppShellV2.

---

## Automation hooks (faz)
- `store` injeta `business_id` e redireciona pro edit ("configure os turnos").
- Submit via `useForm.post`/`.put` conforme modo.

---

## Anti-hooks (NÃO faz automaticamente)
- ❌ Não salva sozinho — só no submit explícito.
- ❌ Não gera turnos padrão automaticamente ao criar.
- ❌ Não muta em GET.

---

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot)
- [x] Definir escopo da UI de CRUD de turnos — [W] 2026-12-15; um turno por dia, almoço opcional (US-PONTO-021)
