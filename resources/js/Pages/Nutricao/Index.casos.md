---
id: pages-nutricao-index-casos
casos: Nutrição · /nutricao
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do nutricionista da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: prontuário nutricional aparecendo para outra profissão ou para a carteira é quebra de sigilo do conselho; menu sem pacote vende o que a empresa não comprou.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar NutricaoProntuarioContratoTest."
related_us: [US-NUT-001, US-NUT-005]
---

# Casos de Uso & Aceite — Nutrição (`/nutricao`)

> **Âncora:** ADR 0461 D4 (sigilo por profissão) e D5 (paciente comum), ADR 0462 (grupo SAÚDE) e SPEC US-NUT-001/005. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-NUT-00 | menu Nutrição no grupo SAÚDE com pacote e permissão; sem permissão, sem o pacote do Nutricao ou sem o do LinhaCuidado → 403 | must | `NutricaoProntuarioContratoTest` |
| UC-NUT-01 | a lista traz só os planos em que o usuário é nutricionista; outra profissão e carteira não veem nada; a 99 nunca | must | `NutricaoProntuarioContratoTest` |

---

## UC-NUT-00 · Menu e porta do módulo · `must`
- **Aceite:** Dado a empresa com os pacotes `nutricao_module` e `linhacuidado_module` e o usuário com `nutricao.access` · Quando a sidebar é montada · Então aparece "Nutrição" apontando para `/nutricao` e a tela abre. Sem a permissão · Então sem menu e 403. Sem o pacote do Nutricao, ou sem o do LinhaCuidado · Então 403.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUT-00`.
- **Status: 🧪**

## UC-NUT-01 · Só os pacientes em que sou o nutricionista · `must`
- **Aceite:** Dado o nutricionista na equipe do plano A e a fisioterapeuta nas equipes de A e B · Quando cada um abre `/nutricao` · Então o nutricionista vê só o A; a fisioterapeuta e quem tem a carteira do LinhaCuidado não veem nenhum; o nutricionista da 99 vê só o plano da 99.
- **Teste:** `NutricaoProntuarioContratoTest` — `UC-NUT-01`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Plano alimentar do dia e diário do app cruzado com a dor na lista (US-NUT-003/004).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-NUT-001/005 (lote 4 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.