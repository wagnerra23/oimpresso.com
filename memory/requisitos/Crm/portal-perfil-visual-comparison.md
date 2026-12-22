---
id: requisitos-crm-portal-perfil-visual-comparison
inertia_target: Modules/Crm/Resources/js/Pages/Crm/Portal/Perfil/Index.tsx
date: '2026-12-22'
---

# Visual comparison — Portal do contato — Perfil (`Crm/Portal/Perfil/Index`)

## Medição produção × protótipo — 2026-12-22

- **Âncora:** `ancora.mjs Crm/Portal/Perfil/Index` → `prototipo-ui/cowork/Wagner/crm-portal.jsx`, vista `perfil` (rota `crm-portal-perfil` do `app.jsx`).
- **Veredito: não medido.** Nenhum item foi comparado.

| Item | Veredito | Motivo |
|---|---|---|
| Tela inteira | não medido | A tela é do contato logado no portal (`user_customer`). O tenant 98 do staging não tem nenhum usuário desse tipo, e criar um seria escrita no staging, fora do escopo (só leitura). |
| Estado no produto | — | `useV2CrmPortalPerfil` sem default no `FeatureFlagService`; sem GrowthBook a tela Inertia nem abre. |
| Seleção pelo lote | — | a tela não está no `application-report.json`; o `design-diff-lote` não a seleciona. |

Para medir: um usuário de contato de teste no tenant 98 e a flag ligada no staging (decisão de [F]/[W]).
