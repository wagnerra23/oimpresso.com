---
id: pages-educacaofisica-index-casos
casos: Educação física · /educacao-fisica
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do educador físico da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: acompanhamento de exercício aparecendo para outra profissão ou para a carteira é quebra de sigilo; menu sem pacote vende o que a empresa não comprou.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar EducacaoFisicaAcompanhamentoContratoTest."
related_us: [US-EF-001, US-EF-002, US-EF-003]
---

# Casos de Uso & Aceite — Educação física (`/educacao-fisica`)

> **Âncora:** ADR 0461 D4 (sigilo por profissão) e D5 (paciente comum), ADR 0462 (grupo SAÚDE) e SPEC US-EF-001. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-EF-00 | menu Educação física no grupo SAÚDE com pacote e permissão; sem permissão, sem o pacote do módulo ou sem o do LinhaCuidado → 403 | must | `EducacaoFisicaAcompanhamentoContratoTest` |
| UC-EF-01 | a lista traz só os planos em que o usuário é educador físico ou fisioterapeuta (pilates); nutricionista e carteira não veem nada; a 99 nunca | must | `EducacaoFisicaAcompanhamentoContratoTest` |

---

## UC-EF-00 · Menu e porta do módulo · `must`
- **Aceite:** Dado a empresa com os pacotes `educacaofisica_module` e `linhacuidado_module` e o usuário com `educacaofisica.access` · Quando a sidebar é montada · Então aparece "Educação física" apontando para `/educacao-fisica` e a tela abre. Sem a permissão · Então sem menu e 403. Sem o pacote do módulo, ou sem o do LinhaCuidado · Então 403.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EF-00`.
- **Status: 🧪**

## UC-EF-01 · Só os pacientes em que eu prescrevo o exercício · `must`
- **Aceite:** Dado o educador físico e a fisioterapeuta na equipe do plano A e o nutricionista nas equipes de A e B · Quando cada um abre `/educacao-fisica` · Então o educador físico e a fisioterapeuta veem só o A; o nutricionista e quem tem a carteira do LinhaCuidado não veem nenhum; o educador físico da 99 vê só o plano da 99.
- **Teste:** `EducacaoFisicaAcompanhamentoContratoTest` — `UC-EF-01`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Turma e próxima aula de cada paciente na lista (US-EF-005).
- **[BACKLOG]** Aviso de reavaliação vencida (6 a 12 semanas) na lista (US-EF-004).

## Trilha do tempo
- 2026-12-01 · [CC] criado com a US-EF-001/002/003 (lote 7 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
