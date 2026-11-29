---
id: modules-fisio-pages-fisio-public-envio-historico-casos
casos: Fisio · Enviar meu histórico · /fisio/p/{token}/envio
irmaos: EnvioHistorico.charter.md (lei) · EnvioHistorico.tsx (tela) · Modules/Fisio/Http/Controllers/PortalEnvioController.php
tecnica: Caso de uso = narrativa do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: o histórico só sai de uma empresa por ordem do titular, para o destino que provou existir com o convite (ADR 0459 D2/D3/D5). A ordem tem de ficar como prova e não pode mandar dado para empresa errada.
owner: wagner
last_run: "2026-11-29"
last_run_ci: "_pendente_ — NpConsentimentosTest entra na lane Verticais (MySQL) neste PR."
related_us: [US-NP-005]
---

# Casos de Uso & Aceite — Fisio · Enviar meu histórico (`/fisio/p/{token}/envio`)

> **Âncora:** ADR 0459 D2 (`np_consentimentos`), D3 (destino só do convite), D5 (o que o paciente escolhe) e D10 PR 5. Os UCs não derivam do `.tsx`.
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

## Fora do contrato por enquanto

- Texto de revogação e de guarda antes de confirmar (US-NP-006).
- Revogar pelo portal e ver quem recebeu (US-NP-009).
- Tipos `Condition` e `DocumentReference` (entram com os adaptadores da US-NP-010).
