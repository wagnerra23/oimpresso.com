---
id: pages-psicologia-index-casos
casos: Psicologia · /psicologia
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do psicólogo da linha de cuidado + critério de aceite verificável (Dado/Quando/Então)
por_que: registro psicológico sem CRP não vale como documento; lista com trecho do registro é vazamento do sigilo; outra empresa abrindo o módulo é vazamento Tier 0.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar PsicologiaProntuarioContratoTest."
related_us: [US-PSI-001]
---

# Casos de Uso & Aceite — Psicologia (`/psicologia`)

> **Âncora:** ADR 0461 D4 e SPEC US-PSI-001. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-PSI-00 | sem perfil CRP a tela pede o perfil; CRP validado; sem pacote ou permissão, 403; pacote desligado por padrão | must | `PsicologiaProntuarioContratoTest` |
| UC-PSI-01 | a lista traz só os casos em que é psicólogo da equipe, sem conteúdo do registro | must | `PsicologiaProntuarioContratoTest` |

---

## UC-PSI-00 · Perfil CRP antes de tudo · `must`
- **Aceite:** Dado um usuário com `psicologia.access` sem perfil · Quando abre `/psicologia` · Então vê só o formulário do perfil e nenhum caso. CRP fora do formato região/número é recusado; `12/34567` com UF `sc` grava `CRP 12/34567 · SC`. Usuário sem a permissão e usuário da 99 (sem o pacote) recebem 403. O pacote `psicologia_module` nasce desligado.
- **Teste:** `PsicologiaProntuarioContratoTest` — `UC-PSI-00`.
- **Status: 🧪**

## UC-PSI-01 · Lista dos casos sem conteúdo · `must`
- **Aceite:** Dado o psicólogo na equipe de um plano e um registro dele · Quando abre `/psicologia` · Então a lista tem esse caso com vínculo "equipe" e 1 registro, e a resposta não contém o texto do registro. O plano de outro paciente, em que ele não está na equipe, responde 404.
- **Teste:** `PsicologiaProntuarioContratoTest` — `UC-PSI-01`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Escalas PHQ-9, GAD-7 e catastrofização da dor com gráfico; item 9 do PHQ-9 alerta só o psicólogo (US-PSI-004).
- **[BACKLOG]** Documentos da Res. CFP 06/2019 com ICP-Brasil (US-PSI-005).

## Trilha do tempo
- 2026-12-01 · [CC] tela nasce do PT-01 com a US-PSI-001 (lote 3 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.