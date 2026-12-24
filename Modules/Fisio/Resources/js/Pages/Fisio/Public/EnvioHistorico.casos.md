---
id: modules-fisio-pages-fisio-public-envio-historico-casos
casos: Fisio · Enviar meu histórico · /fisio/p/{token}/envio
irmaos: EnvioHistorico.charter.md (lei) · EnvioHistorico.tsx (tela) · Modules/Fisio/Http/Controllers/PortalEnvioController.php
tecnica: Caso de uso = narrativa do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: o histórico só sai de uma empresa por ordem do titular, para o destino que provou existir com o convite (ADR 0459 D2/D3/D5). A ordem tem de ficar como prova e não pode mandar dado para empresa errada.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — NpConsentimentosTest e NpRevogacaoTest rodam na lane Verticais (MySQL)."
related_us: [US-NP-005, US-NP-006, US-NP-009]
---

# Casos de Uso & Aceite — Fisio · Enviar meu histórico (`/fisio/p/{token}/envio`)

> **Âncora:** ADR 0459 D2 (`np_consentimentos`), D3 (destino só do convite), D5 (o que o paciente escolhe), D6 (revogar vale para os próximos envios), D9 (cross-tenant) e D10 PR 5 e PR 9. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FEH-01 | código válido grava na origem, destino do convite, versão do texto, auditoria | must | `NpConsentimentosTest` |
| UC-FEH-02 | código ruim = mesma mensagem, nada gravado | must | `NpConsentimentosTest` |
| UC-FEH-03 | 98 contra 99: cada um a sua ponta | must | `NpConsentimentosTest` |
| UC-FEH-04 | sem PIN 403; pacote desligado ou link ruim 404 | must | `NpConsentimentosTest` |
| UC-FEH-05 | não se apaga; só a revogação, uma vez | must | `NpConsentimentosTest` |
| UC-FEH-06 | quem recebeu: só as autorizações do próprio paciente, com situação no destino | must | `NpRevogacaoTest` |
| UC-FEH-07 | revogar cancela o pendente; aceito e outro paciente intactos | must | `NpRevogacaoTest` |
| UC-FEH-08 | link de outro paciente não revoga | must | `NpRevogacaoTest` |
| UC-FEH-09 | revogar: sem PIN 403; link adulterado ou núcleo desligado 404 | must | `NpRevogacaoTest` |
| UC-FEH-10 | antes de autorizar, o texto diz que revogar vale para os próximos envios e que o aceito fica na guarda do destino; a versão desse texto vai com a autorização | must | `NpTextoRevogacaoTest` |
| UC-FEH-11 | três passos; o resumo aparece antes de "Li e autorizo"; erro volta ao passo do campo | should | `fisio-usabilidade-onda3.test.tsx` |

## UC-FEH-01 · Autorizar com código válido `[T0]` · `must`

- **Dado** o portal aberto com PIN e o código gerado pela clínica 99,
- **Quando** o paciente da 98 marca os tipos, aceita o texto e confirma,
- **Então** `np_consentimentos` da 98 ganha uma linha com o paciente do link, destino 99 (mesmo se o formulário mandar outro id), tipos, versão e `sha256` do texto; `np_auditoria` da 98 grava `consentimento_dado`; o código continua válido para o envio; o `Consent` FHIR sai com `Patient` + tipos e sem chave interna.
- **Status:** 🧪

## UC-FEH-02 · Código ruim · `must`

- **Dado** um código inexistente, vencido, revogado ou gerado pela própria 98,
- **Quando** o paciente confirma,
- **Então** a resposta é 422 com a mesma mensagem nos quatro casos e nada é gravado; com um código válido ao lado, grava.
- **Status:** 🧪

## UC-FEH-03 · Cada empresa a sua ponta `[T0]` · `must`

- **Dado** o paciente da 99 autorizando para a 98,
- **Quando** a linha é gravada,
- **Então** ela fica só na 99, com o paciente da 99; na sessão da 98 ela não aparece.
- **Status:** 🧪

## UC-FEH-04 · Portões · `must`

- **Dado** link sem PIN aceito, link adulterado ou pacote do núcleo desligado,
- **Quando** o paciente abre ou confirma,
- **Então** sem PIN = 403, os outros = 404, nada gravado; com o pacote ligado, abre e grava.
- **Status:** 🧪

## UC-FEH-05 · A autorização é prova · `must`

- **Dado** uma autorização gravada,
- **Quando** alguém tenta apagar, mudar um campo ou desfazer a revogação,
- **Então** o model e o banco recusam; preencher `revoked_at` uma vez é aceito e o `Consent` passa a `inactive`.
- **Status:** 🧪

## UC-FEH-06 · Quem recebeu meus dados `[T0]` · `must`

- **Dado** os pacientes P e Q da 98, cada um com uma autorização para a 99 e o pacote pendente lá,
- **Quando** P abre "Quem recebeu meus dados",
- **Então** vê só a própria autorização, com o nome da 99, os tipos, o período, a data e, por envio, a situação no destino (`pendente`); Q vê só a dele.
- **Status:** 🧪

## UC-FEH-07 · Revogar vale para os próximos envios `[T0]` · `must`

- **Dado** uma autorização contínua de P com um pacote já aceito pela 99 e outro pendente, e um pacote pendente de Q,
- **Quando** P revoga,
- **Então** `revoked_at` é preenchido, só o pacote pendente de P vira `cancelado` na 99, o aceito e o de Q não mudam, a 98 grava `consentimento_revogado` (nada na 99), o próximo envio do contínuo não sai, a 100 segue sem linhas e revogar de novo não grava outra vez. A tela diz, antes do botão, que o que a clínica já aceitou fica com ela.
- **Status:** 🧪

## UC-FEH-08 · Só o dono revoga `[T0]` · `must`

- **Dado** a autorização de P,
- **Quando** o link de Q tenta revogá-la,
- **Então** 404 e nada muda; com o link de P, revoga.
- **Status:** 🧪

## UC-FEH-09 · Portões da revogação · `must`

- **Dado** link sem PIN aceito, link adulterado ou pacote do núcleo desligado,
- **Quando** o paciente revoga,
- **Então** sem PIN = 403, os outros = 404, nada muda; com o pacote ligado, revoga.
- **Status:** 🧪

## UC-FEH-10 · Antes de autorizar, o paciente lê o limite da revogação `[T0]` · `must`

- **Dado** o paciente P da 98 com um código da 99, e uma terceira empresa 100,
- **Quando** P abre "Enviar meu histórico" e autoriza,
- **Então** o texto que a tela mostra antes de "Li e autorizo" diz que revogar vale para os próximos envios e cancela o que ainda não foi aceito, que o já aceito passa a ser registro do destino e segue a guarda dele, e que revogar não apaga a cópia de todo lugar; não cita prazo fixo (ADR 0459 D6); a autorização na 98 grava a versão `np-envio-v2` e o sha256 desse mesmo texto; a 99 e a 100 não ganham consentimento nem auditoria dessa autorização.
- **Status:** 🧪

## UC-FEH-11 · Uma pergunta por vez, com conferência · `should`
- **Aceite:** A autorização vai em três passos: para onde vai, o que enviar, conferir e autorizar. "Continuar" fica desligado com o motivo escrito enquanto falta algo. O último passo mostra código, finalidade, dados, período e validade antes do texto e do aceite. O corpo enviado é o mesmo de antes. Se o servidor recusa um campo, a tela volta ao passo dele com a mensagem, sem perder o resto.
- **Regressão que defende:** paciente autorizar sem ter visto de uma vez o que vai e para quem.
- **Teste:** `tests/js/fisio-usabilidade-onda3.test.tsx`
- **Status: 🧪**

## Fora do contrato por enquanto

- Prazo de guarda por tipo de destino no texto (ADR 0459 D6 "[a conferir]" com a consultoria LGPD). Até lá o texto fala da guarda do destino, sem número.
- Tipos `Condition` e `DocumentReference` (entram com os adaptadores da US-NP-010).

## Trilha do tempo
- 2026-12-24 · usabilidade, onda 3 — formulário em três passos com conferência (UC-FEH-11). UC-FEH-01..10 inalterados: portões, texto da autorização e corpo do pedido são os mesmos.
