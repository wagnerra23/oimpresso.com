---
id: modules-nucleopaciente-pages-nucleopaciente-recebimentos-index-casos
casos: NucleoPaciente · Caixa de entrada do destino · /nucleo-paciente/recebimentos
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa de quem recebe + critério de aceite verificável (Dado/Quando/Então)
por_que: o histórico só passa a ser registro da clínica de destino depois do aceite (ADR 0459 D2/D6); aceitar o pacote errado ou de outra empresa seria vazamento de dado de saúde.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — o veredito entra quando a lane MySQL rodar NpCaixaEntradaTest."
related_us: [US-NP-008]
---

# Casos de Uso & Aceite — NucleoPaciente · Caixa de entrada (`/nucleo-paciente/recebimentos`)

> **Âncora:** SPEC do NucleoPaciente US-NP-008 e ADR 0459 D2/D9/D10 PR 8. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-NPR-01 | sem login 302, pacote desligado 404, sem permissão 403 | must | `NpCaixaEntradaTest` |
| UC-NPR-02 | lista só pendentes da própria empresa, sem o pacote | must | `NpCaixaEntradaTest` |
| UC-NPR-03 | pacote de outra empresa = 404 para aceitar e recusar | must | `NpCaixaEntradaTest` |
| UC-NPR-04 | paciente local de outra empresa = 404; busca só da própria | must | `NpCaixaEntradaTest` |
| UC-NPR-05 | aceito materializa + `Provenance`, sha256 igual ao do envio | must | `NpCaixaEntradaTest` |
| UC-NPR-06 | recusado não materializa | must | `NpCaixaEntradaTest` |
| UC-NPR-07 | pacote adulterado é recusado com auditoria | must | `NpCaixaEntradaTest` |
| UC-NPR-08 | "Históricos recebidos" no menu da SAÚDE, só com pacote e permissão | must | `NpCaixaEntradaTest` |

---

## UC-NPR-01 · Portão da caixa `[T0]` · `must`
- **Aceite:** Sem login · Quando abre · Então 302 para /login. Sem `np.recebimento.decidir` · 403. Pacote `nucleopaciente_module` desligado · 404, e aceitar também dá 404 sem mudar nada.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-02 · Lista só os pendentes da empresa `[T0]` · `must`
- **Aceite:** Dado um pacote pendente na 99 e outro na 98 · Quando a 99 abre a caixa · Então vê só o seu, com a origem e os tipos, sem o pacote; a 98 vê só o dela.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-03 · Pacote de outra empresa `[T0]` · `must`
- **Aceite:** Quando a 99 tenta aceitar ou recusar o pacote da 98 · Então 404 e o da 98 segue pendente; o da própria 99 é aceito.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-04 · Paciente local da própria empresa `[T0]` · `must`
- **Aceite:** Quando a 99 aceita escolhendo um contato da 98 · Então 404 e nada muda. A busca de paciente devolve só contatos da 99, com id e nome.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-05 · Aceitar materializa · `must`
- **Aceite:** Quando aceita com um paciente da 99 · Então cada recurso do Bundle e um `Provenance` entram em `np_recursos_fhir` com o paciente escolhido, a origem e o sha256 igual ao do envio; aceitar de novo dá 409; o recurso não muda nem se apaga.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-06 · Recusar não materializa · `must`
- **Aceite:** Quando recusa · Então o recebimento fica recusado, `np_recursos_fhir` sem linha e a auditoria registra; aceitar depois dá 409.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**

## UC-NPR-07 · Pacote adulterado `[T0]` · `must`
- **Aceite:** Dado um pacote cujo sha256 não confere com o texto · Quando tenta aceitar · Então é recusado, nada materializa e a auditoria grava `pacote_adulterado`; o pacote íntegro segue aceitável.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**


## UC-NPR-08 · Chego à caixa pelo menu `[T0]` · `must`
- **Aceite:** Dado o pacote `nucleopaciente_module` e `np.recebimento.decidir` · Quando abre o sistema · Então "Históricos recebidos" aparece na SAÚDE e leva a `/nucleo-paciente/recebimentos`. Sem o pacote, ou sem a permissão, o item não aparece.
- **Teste:** `Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php`
- **Status: 🧪**
