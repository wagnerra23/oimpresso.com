---
id: modules-nucleopaciente-pages-nucleopaciente-pacientes-index-casos
casos: NucleoPaciente · Lista de pacientes da SAÚDE · /pacientes
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem atende + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista junta pacientes de todas as profissões; mostrar paciente de outra empresa, ou de plano em que a pessoa não está, seria vazamento de dado de saúde.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — o veredito entra quando a lane Verticais rodar ListaDePacientesContratoTest."
related_us: [US-NP-017]
---

# Casos de Uso & Aceite — NucleoPaciente · Lista de pacientes (`/pacientes`)

> **Âncora:** SPEC do NucleoPaciente US-NP-017 e ADR 0466 item 5 (cadastro único, lista da SAÚDE). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-NPL-00 | o item Pacientes da SAÚDE abre esta lista com a Linha de cuidado ligada | must | `ListaDePacientesContratoTest` |
| UC-NPL-01 | sem login 302; sem pacote ou permissão, 404 | must | `ListaDePacientesContratoTest` |
| UC-NPL-02 | carteira vê a empresa, nunca a outra; linha abre o Dossiê | must | `ListaDePacientesContratoTest` |
| UC-NPL-03 | sem carteira, só pacientes dos planos da equipe | must | `ListaDePacientesContratoTest` |
| UC-NPL-04 | filtro por situação e busca pelo nome | should | `ListaDePacientesContratoTest` |

---

## UC-NPL-00 · Chego pela SAÚDE › Pacientes `[T0]` · `must`
- **Aceite:** Dado a Linha de cuidado ligada e o usuário com `linhacuidado.access` · Quando abre o sistema · Então "Pacientes" leva a `/pacientes`. Sem o pacote da Linha de cuidado, leva à lista do Fisio.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php`
- **Status: 🧪**

## UC-NPL-01 · Portão da lista `[T0]` · `must`
- **Aceite:** Sem login · 302. Sem `linhacuidado.access` · 404. Pacote `linhacuidado_module` desligado na empresa · 404.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php`
- **Status: 🧪**

## UC-NPL-02 · Carteira vê a empresa inteira, só ela `[T0]` · `must`
- **Aceite:** Dado pacientes na 98 e na 99 · Quando o gestor da 98 com a carteira abre · Então vê só os ativos da 98, mais recente primeiro, e cada linha aponta para `/linha-cuidado/pacientes/{id}`; a 99 vê só os dela.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php`
- **Status: 🧪**

## UC-NPL-03 · Sem carteira, só a própria equipe `[T0]` · `must`
- **Aceite:** Dado um profissional na equipe do plano da Ana · Quando abre a lista com "todos" · Então vê só a Ana.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php`
- **Status: 🧪**

## UC-NPL-04 · Situação e busca · `should`
- **Aceite:** "Bloqueados" mostra só o bloqueado; "todos" mostra os três; a busca pelo nome acha só quem casa, e nunca paciente de outra empresa.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/ListaDePacientesContratoTest.php`
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Busca pelo CPF ou pelo celular.

## Trilha do tempo
- 2026-12-04 · [CC] carimbado por criar-tela.mjs e preenchido na US-NP-017. Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0466.
