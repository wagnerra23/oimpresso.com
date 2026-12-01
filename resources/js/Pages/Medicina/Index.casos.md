---
id: pages-medicina-index-casos
casos: Medicina · /medicina
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa da clínica + critério de aceite verificável (Dado/Quando/Então)
por_que: paciente de outra empresa na lista é vazamento Tier 0; médico vendo paciente fora da equipe dele é quebra de sigilo; perfil de médico autodeclarado deixaria qualquer usuário escrever no prontuário.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o trio nasce com a suíte de contrato; o veredito entra quando a lane verticais-pest (MySQL) rodar MedicinaIndexTelaContratoTest."
related_us: [US-MED-001, US-MED-005]
---

# Casos de Uso & Aceite — Medicina (`/medicina`)

> **Âncora:** ADR 0461 D1 (módulo por profissão), D4 (sigilo e log) e D5 (paciente e plano pelo Model do dono); SPEC US-MED-001 e US-MED-005. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-MED-00 | chegar pelo menu no grupo SAÚDE; sem permissão, sem o pacote do Medicina ou sem o da Linha de cuidado, sem menu e 403 | must | `MedicinaIndexTelaContratoTest` |
| UC-MED-01 | a lista segue o alcance do LinhaCuidado; a 99 nunca | must | `MedicinaIndexTelaContratoTest` |
| UC-MED-02 | só a gestão cadastra o médico com CRM; usuário da 99 e CRM repetido recusados; desativar não apaga | must | `MedicinaIndexTelaContratoTest` |

---

## UC-MED-00 · Chego na tela pelo menu · `must`
- **Aceite:** Dado usuário com `medicina.access` e a empresa com os pacotes `medicina_module` e `linhacuidado_module` · Quando abre o sistema · Então o item "Medicina" está na sidebar, no grupo `saude`, e leva a `/medicina` (200). Sem a permissão, o item some e a rota responde 403. Sem qualquer um dos dois pacotes, 403.
- **Teste:** `MedicinaIndexTelaContratoTest` — `UC-MED-00`.
- **Status: 🧪**

## UC-MED-01 · Cada um vê o seu alcance · `must`
- **Aceite:** Dado os planos A e B na empresa 98 e um plano na 99, e um médico só na equipe de A · Quando quem tem `linhacuidado.carteira` abre a lista · Então vê A e B e não o da 99. Quando o médico abre · Então vê só A. A 99 vê só o dela.
- **Teste:** `MedicinaIndexTelaContratoTest` — `UC-MED-01`.
- **Status: 🧪**

## UC-MED-02 · Cadastrar o médico com CRM · `must`
- **Persona:** gestão da clínica liberando o prontuário para o reumatologista que entrou na equipe.
- **Aceite:** Dado um usuário ativo da empresa · Quando a gestão cadastra CRM, UF e especialidade · Então o perfil nasce ativo ("CRM 12345/SC"). CRM já usado por outro usuário, usuário da empresa 99, CRM com letra, UF inexistente e especialidade fora da lista são recusados. Desativar mantém o perfil (os registros dele seguem assinados). Cadastrar e desativar ficam no log. Sem `medicina.gerir`, 403 — o médico não se declara sozinho. A 99 não desativa médico da 98 (404).
- **Teste:** `MedicinaIndexTelaContratoTest` — `UC-MED-02`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Filtro "só os meus pacientes" quando a carteira passar de algumas dezenas de planos.
- **[BACKLOG]** Atalho para receita pela Memed na linha do paciente — depende da US-MED-002.

## Trilha do tempo
- 2026-12-01 · [CC] trio criado com a US-MED-001/005 (lote 2 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
