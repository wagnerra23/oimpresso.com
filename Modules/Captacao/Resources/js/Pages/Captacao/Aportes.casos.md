---
id: modules-captacao-pages-captacao-aportes-casos
casos: Captação · Aportes · /captacao/aportes
irmaos: Aportes.charter.md (lei) · Aportes.tsx (tela)
tecnica: Caso de uso = narrativa de quem lança + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação precisa saber quanto já entrou em cada projeto contra o aprovado para prestar contas; aporte de uma empresa aparecendo em outra é vazamento Tier 0, e total errado é dinheiro de projeto contado errado.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o trio nasce junto com o código da onda 3. O veredito entra quando a lane verticais-pest (MySQL) rodar CaptacaoAportesContratoTest."
related_us: [US-CAPT-003]
---

# Casos de Uso & Aceite — Captação · Aportes (`/captacao/aportes`)

> **Âncora:** ADR 0452 D1 (acesso), D2 (Tier 0), D4 (dados) e D8 (doador como contato); regra mestre de valor (dupla prova e antes→depois). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CAPTA-00 | item "Aportes" no menu, mesma regra da rota | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-01 | aporte em dinheiro na empresa da sessão, com fonte e doador | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-02 | horas de voluntário com horas e descrição; valor obrigatório para o resto | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-03 | projeto, fonte e doador só da empresa; 99 não vê nem retira aporte da 98 | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-04 | lançar e retirar exigem `captacao.editar` | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-05 | retirar com motivo, sem apagar | must | `CaptacaoAportesContratoTest` |
| UC-CAPTA-06 | total captado contra o aprovado, com dupla prova e antes→depois | must | `CaptacaoAportesContratoTest` |

---

## UC-CAPTA-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** tesoureira da associação abrindo o sistema.
- **Aceite:** Dado usuário com `captacao.access` numa empresa com o pacote `captacao_module` · Quando o menu é montado · Então o dropdown "Captação" tem o item que leva a `/captacao/aportes`. Sem o pacote, o item some e a rota responde 403.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-01 · Lançar um aporte em dinheiro `[T0]` · `must`
- **Persona:** tesoureira registrando a doação de uma empresa parceira.
- **Aceite:** Dado projeto, fonte e doador da empresa da sessão · Quando lança o aporte com valor e data · Então ele grava na empresa da sessão — nunca na vinda do request — e aparece na lista do projeto com o valor como número, a fonte e o doador.
- **Regressão que defende:** aporte gravado em outra empresa; valor saindo como texto de moeda do servidor.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-02 · Natureza do aporte · `must`
- **Persona:** coordenadora registrando o plantão de voluntárias.
- **Aceite:** Dado natureza `horas_voluntarias` · Quando lança sem horas ou sem descrição · Então o servidor recusa nos campos; com horas e descrição, grava mesmo sem valor estimado. Dinheiro, bens e serviços exigem valor maior que zero. Natureza fora da lista e data futura são recusadas.
- **Regressão que defende:** hora de voluntário sem registro do que foi feito; aporte zerado inflando a contagem.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-03 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado projeto, fonte e contato da empresa 99 · Quando a 98 lança um aporte apontando para eles · Então cada campo é recusado (D8). Dado um aporte da 98 · Quando a 99 abre a lista ou tenta retirá-lo · Então ele não aparece, o resumo não mostra o projeto e retirar responde 404 sem mudar nada.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093); doador de outra empresa ligado ao projeto.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-04 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `captacao.access` sem `captacao.editar` · Quando abre a lista, tenta lançar ou retirar · Então vê a lista e as duas ações respondem 403.
- **Regressão que defende:** quem só consulta mexendo no dinheiro do projeto.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-05 · Aporte não se apaga · `must`
- **Persona:** tesoureira que lançou em dobro.
- **Aceite:** Dado um aporte · Quando retira sem motivo · Então é recusado. Com motivo · Então o aporte continua no banco com `removido_em`, motivo e quem retirou, e sai da lista. Retirar de novo não muda data nem motivo; apagar pelo Model lança erro.
- **Regressão que defende:** prestação de contas sem rastro do que entrou e saiu.
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

## UC-CAPTA-06 · Total captado contra o aprovado · `must`
- **Persona:** diretoria conferindo quanto falta para a meta do projeto.
- **Aceite:** Dado um projeto com valor aprovado e aportes de dinheiro, bens e horas (com valor estimado) · Quando abre o resumo · Então o captado é a soma dos valores dos aportes não retirados, igual à soma das linhas da lista (dupla prova); o valor em dinheiro e as horas aparecem à parte; aporte de outro projeto não entra. Antes→depois: lançar soma exatamente o valor lançado e retirar devolve exatamente o valor retirado.
- **Regressão que defende:** total de projeto somando aporte retirado ou de outro projeto (regra mestre de valor).
- **Teste:** `Modules/Captacao/Tests/Feature/CaptacaoAportesContratoTest.php`
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Corrigir aporte lançado (hoje: retirar com motivo e lançar de novo).
- **[BACKLOG]** Emenda paga virar aporte do projeto ligado, sem digitar duas vezes — US-CAPT-007 (planejada).
- **[BACKLOG]** Aporte virar título no Financeiro — US-CAPT-005, atrás de flag (D7).

## Trilha do tempo
- 2026-12-01 · [CC] trio carimbado por `criar-tela.mjs` e preenchido com a onda 3 da ADR 0452 (US-CAPT-003).