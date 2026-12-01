---
id: pages-terapiaocupacional-index-casos
casos: Terapia ocupacional · /terapia-ocupacional
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa da terapeuta ocupacional da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: prontuário de TO aparecendo para outra profissão (o fisioterapeuta também é CREFITO) ou para a carteira é quebra de sigilo do conselho; menu sem pacote vende o que a empresa não comprou.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "2026-12-01 — lane verticais-pest (MySQL), run 46760095585: os 5 arquivos de teste do TerapiaOcupacional passaram (a única falha do run é a FisioQuestionarioTest UC-FPS-39, que já falha no main)."
related_us: [US-TO-001]
---

# Casos de Uso & Aceite — Terapia ocupacional (`/terapia-ocupacional`)

> **Âncora:** ADR 0461 D4 (sigilo por profissão) e D5 (paciente comum), ADR 0462 (grupo SAÚDE) e SPEC US-TO-001. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-TO-00 | menu Terapia ocupacional no grupo SAÚDE com pacote e permissão; sem permissão, sem o pacote do TerapiaOcupacional ou sem o do LinhaCuidado → 403 | must | `TerapiaOcupacionalProntuarioContratoTest` |
| UC-TO-01 | a lista traz só os planos em que o usuário é TO; fisioterapeuta e carteira não veem nada; a 99 nunca | must | `TerapiaOcupacionalProntuarioContratoTest` |

---

## UC-TO-00 · Menu e porta do módulo · `must`
- **Aceite:** Dado a empresa com os pacotes `terapiaocupacional_module` e `linhacuidado_module` e o usuário com `terapiaocupacional.access` · Quando a sidebar é montada · Então aparece "Terapia ocupacional" apontando para `/terapia-ocupacional` e a tela abre. Sem a permissão · Então sem menu e 403. Sem o pacote do TerapiaOcupacional, ou sem o do LinhaCuidado · Então 403.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TO-00`.
- **Status: 🧪**

## UC-TO-01 · Só os pacientes em que sou a TO · `must`
- **Aceite:** Dado a TO na equipe do plano A e o fisioterapeuta (CREFITO) nas equipes de A e B · Quando cada um abre `/terapia-ocupacional` · Então a TO vê só o A; o fisioterapeuta e quem tem a carteira do LinhaCuidado não veem nenhum; a TO da 99 vê só o plano da 99.
- **Teste:** `TerapiaOcupacionalProntuarioContratoTest` — `UC-TO-01`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Alerta de pacing (pico seguido de queda) na lista (US-TO-004); termo de telessaúde pendente (US-TO-005).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-TO-001 (lote 8 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.