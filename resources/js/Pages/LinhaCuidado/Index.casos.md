---
id: pages-linhacuidado-index-casos
casos: Linha de cuidado · /linha-cuidado
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa da clínica + critério de aceite verificável (Dado/Quando/Então)
por_que: plano de outra empresa na lista é vazamento Tier 0; profissional vendo plano de paciente fora da equipe dele é quebra de sigilo; acesso sem log quebra a ADR 0461 D4.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "_pendente_ — o trio nasce com a suíte de contrato; o veredito entra quando a lane verticais-pest (MySQL) rodar LinhaCuidadoPlanosTelaContratoTest."
related_us: [US-LC-001, US-LC-004]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-LC-04; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Linha de cuidado (`/linha-cuidado`)

> **Âncora:** ADR 0461 D2 (núcleo), D3 (CarePlan/CareTeam), D4 (log) e D5 (paciente pelo Model do dono); SPEC US-LC-001 e US-LC-004. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **PR U1 (2026-12-03, UC-PAC-06):** no espaço da associação (`shell.espaco = associacao`) o nome do paciente abre a ficha única do associado (`/associacoes/associados/do-paciente/{id}`); a linha continua abrindo o plano. Fora do espaço nada muda.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-LC-00 | chegar pelo menu; sem permissão ou sem pacote, sem menu e 403 | must | `LinhaCuidadoPlanosTelaContratoTest` |
| UC-LC-01 | carteira vê a empresa; profissional só os planos da equipe dele; a 99 nunca | must | `LinhaCuidadoPlanosTelaContratoTest` |
| UC-LC-02 | criar plano com paciente e cuidador na equipe; paciente da 99 e 2º plano aberto recusados; sem `linhacuidado.editar` 403 | must | `LinhaCuidadoPlanosTelaContratoTest` |
| UC-LC-03 | criar e abrir o plano ficam no log de acesso | must | `LinhaCuidadoPlanosTelaContratoTest` |

---

## UC-LC-00 · Chego na tela pelo menu · `must`
- **Aceite:** Dado usuário com `linhacuidado.access` e a empresa com o pacote `linhacuidado_module` · Quando abre o sistema · Então o item "Linha de cuidado" está na sidebar e leva a `/linha-cuidado` (200). Sem a permissão, o item some e a rota responde 403. Sem o pacote, 403.
- **Teste:** `LinhaCuidadoPlanosTelaContratoTest` — `UC-LC-00`.
- **Status: 🧪**

## UC-LC-01 · Cada um vê o seu alcance · `must`
- **Aceite:** Dado os planos A e B na empresa 98 e um plano na 99, e um fisioterapeuta só na equipe de A · Quando quem tem `linhacuidado.carteira` abre a lista · Então vê A e B e não o da 99. Quando o fisioterapeuta abre · Então vê só A. A 99 nunca vê A.
- **Teste:** `LinhaCuidadoPlanosTelaContratoTest` — `UC-LC-01`.
- **Status: 🧪**

## UC-LC-02 · Criar o plano de cuidado · `must`
- **Persona:** coordenação da clínica abrindo o cuidado multiprofissional de um paciente com fibromialgia.
- **Aceite:** Dado um paciente da empresa · Quando cria o plano com marco basal e cuidador · Então o plano nasce ativo na linha "fibromialgia" da empresa, com paciente e cuidador na equipe. Um 2º plano aberto do mesmo paciente na mesma linha é recusado. Paciente da empresa 99 é recusado. Sem `linhacuidado.editar`, 403.
- **Teste:** `LinhaCuidadoPlanosTelaContratoTest` — `UC-LC-02`.
- **Status: 🧪**

## UC-LC-03 · Todo acesso fica no log · `must`
- **Aceite:** Dado um plano recém-criado · Quando o criador abre o plano · Então `lc_acessos` tem `plano_criado` e `plano_visto`, com o usuário (ADR 0461 D4).
- **Teste:** `LinhaCuidadoPlanosTelaContratoTest` — `UC-LC-03`.
- **Status: 🧪**

## UC-LC-04 · Depois das 21h, o plano novo começa hoje `[must]`
- **Persona:** a coordenação que abre o plano à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro "Novo plano" · Então o marco basal sugerido é 20/12.
- **Teste:** `tests/js/saude-hoje-no-fuso-do-brasil.test.tsx` — `UC-LC-04` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Filtro por situação do plano e por profissional (quando a carteira passar de algumas dezenas de planos).
- **[BACKLOG]** Último FIQR e marco atual na lista — depende da US-LC-003.

## Trilha do tempo
- 2026-12-01 · [CC] carimbado por criar-tela.mjs e preenchido com a US-LC-001/004 (lote 1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
