---
id: resources-js-pages-cliente-map-charter
page: /contacts/map
component: resources/js/Pages/Cliente/Map.tsx
related_prototype: prototipo-ui/cowork/Wagner/cliente-mapa.jsx
related_us: [US-CRM-091]
owner: wagner
status: live
last_validated: "2026-06-24"
parent_module: Cliente
related_adrs: [110, 107, 93, 94, 104, 149]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/clientes-page.jsx"
  blueprint_screenshot_approval: "N/A (divergente)"
  derived_screens: [Map]
  divergence_from_blueprint: "split-screen com mapa lateral, divergente do Index lista"
related_runbook: memory/requisitos/Crm/RUNBOOK-cliente-map.md
related_visual_comparison: memory/requisitos/Crm/cliente-map-visual-comparison.md
---

# Page Charter — /contacts/map (LIVE)

> **Status:** live — reconciliado de draft em 2026-06-24: Wagner confirmou biz=4 (ROTA LIVRE) em React em produção (flag `MWART_CLIENTE_MAP` ON; fallback Blade no `ContactController`). Rota real é `/contacts/map` (corrigido de `/contacts/contact_map`). Backend canon: `ContactController::contactMap()` linha 1634. **Divergência ADR 0149:** Layout split-pane com lista lateral 1/3 + mapa 2/3. Wagner aprovou divergência pra utility/visualization page.
>
> **2026-10-27 · cutover F5:** o `ContactController` passou a servir só React nesta tela; o fallback Blade citado acima foi apagado (a chave estava ligada para todas as empresas desde 2026-08-26).

## Mission

Visualização geográfica dos clientes com lista lateral pesquisável + mapa embed **OpenStreetMap** (sem chave de API — trocado de Google Maps em 2026-08-26 pela Onda 3 da paridade, ancorado em `prototipo-ui/cowork/Wagner/cliente-mapa.jsx`). Substitui Blade `contact.contact_map.blade.php` mantendo `$contact->position` (campo legacy "lat,lng" string).

## Goals

- Layout split: aside 1-col (lista de clientes pesquisável) + main 2-col (mapa)
- Busca do aside por nome/cidade, feita no servidor; a lista traz 100 e diz quantos ficaram fora (UC-CMAP-03)
- Click no item da lista seleciona e renderiza mapa com iframe OpenStreetMap embed (`bbox` + `marker`), mais link "Abrir no mapa completo"
- Indicador visual MapPin colorido (azul = selecionado, emerald = tem posição, gray = sem posição)
- Display de contatos sem position com badge "Sem posição" + edit suggestion
- Multi-tenant: `business_id` global scope (Contact::where).

## Non-Goals

- ❌ Edição de coordenadas inline (vai pra /contacts/{id}/edit)
- ❌ Geocoding automático CEP → lat,lng (cron separado, scope futuro)
- ❌ Mapa interativo com marcadores múltiplos simultaneous (futuro com Leaflet self-host)
- ❌ Cluster de pins (Leaflet plugin, futuro)
- ❌ Calcular rota multi-stop (Modules/Entregas futuro)

## UX Targets

- p95 first-paint lista < 800ms (com 500 contatos)
- Mapa carrega < 2s (iframe OSM async, `loading="lazy"`)
- Cabe 1280px sem scroll horizontal

## Automation Anti-hooks

- ❌ Não envia lat,lng pra Google Maps Geocoding API (custo $$$, opt-in) — desde 2026-08-26 o embed também não é mais do Google: é OSM, que não pede chave
- ❌ Não modifica position do contact (read-only)
- ❌ Não acessa Contact de outro `business_id`

## Refs

- Backend: `ContactController::contactMap()`
- Pattern divergência: ADR 0149 §"Casos que NÃO se qualificam"
