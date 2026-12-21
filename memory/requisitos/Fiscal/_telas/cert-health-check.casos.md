---
id: requisitos-fiscal-telas-cert-health-check-casos
casos: Avisar que o certificado A1 está vencendo (fluxo SEM tela React) · comando artisan agendado
irmaos: ../SPEC.md (US-FISCAL-022) · ../../../../resources/js/Pages/Fiscal/Config.casos.md (a tela que MOSTRA a validade)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "2026-12-21 CT 100 MySQL: CertHealthCheckCommandTest + CertHealthCheckLimiarTest + CertHealthCheckAvisoEmailTest, 14 passed (55 assertions)"
related_us: [US-FISCAL-022]
---

# Casos de Uso & Aceite — Health-check do certificado A1

> **2ª casa do contrato** (`memory/requisitos/<Mod>/_telas/`): este fluxo **não tem tela React** —
> é comando artisan agendado. O `casos-coverage-guard` varre só `Pages/**`, então um fluxo sem tela
> não teria onde ancorar contrato; a porta `requisitos-status.mjs` lê esta casa também.
>
> **Por que nasceu em 2026-09-01:** a `US-FISCAL-022` estava `status: todo` no SPEC enquanto o
> comando, o agendamento e **seis** testes já existiam. Corrigido o status, o painel derivado passou
> a cobrar — corretamente — o contrato de uma US entregue. Este arquivo é esse contrato. **Nenhuma
> asserção de teste mudou:** os `it()` só passaram a citar o UC que já defendiam.
>
> **Sem CU no SDD, de propósito:** o §6 do [SDD](../SDD-cockpit-fiscal-v1.0.md) cobre a superfície de
> **tela** do cockpit; o `CU-FISC-06` é a leitura da validade em `/fiscal/config` (contrato de
> `Config.casos.md`), não o alarme assíncrono. Inventar um CU aqui para "fechar bonito" seria
> anti-padrão inventado com cara de canon. A âncora é a US.
>
> ⚖️ **Força do veredito:** lane `Pest Fiscal` — **ADVISORY** (não está em
> `governance/required-checks-baseline.json`): reprova fica visível e **não bloqueia merge**.
> Os casos exigem `nfe_certificados` + `mcp_alertas_eventos` com schema MySQL canon; em SQLite pulam.

## Rastreabilidade

| UC | O que defende | Peso | Âncora (US) | Teste |
|---|---|---|---|---|
| UC-FCERT-01 | o comando existe e é invocável | must | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-02 | cert vencendo em ≤30d vira alerta do business dono | must `[T0]` | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-03 | cert longe do vencimento não vira ruído | must | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-04 | a severidade acompanha a urgência | should | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-05 | rodar todo dia não empilha alerta repetido | must | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-06 | o ensaio não escreve nada | must | US-FISCAL-022 | `CertHealthCheckCommandTest` |
| UC-FCERT-07 | o limiar de dias vem da config, não de um número fixo | must | US-FISCAL-022 | `CertHealthCheckLimiarTest` |

---

## UC-FCERT-01 · O comando existe e é invocável
- **Persona:** [W] / operador conferindo o agendamento.
- **Aceite:** Dado o app carregado · Quando lista os comandos disponíveis · Então
  `fiscal:cert-health-check` aparece.
- **Por que assim:** o teste pergunta ao **runtime** (`Artisan::call('list')`), não ao disco —
  `class_exists` provaria só que o arquivo existe, nunca que o registro pegou.
- **Status: 🧪**

## UC-FCERT-02 · Cert vencendo em ≤30 dias vira alerta do business dono `[T0]`
- **Persona:** contadora que não pode ser pega por certificado vencido no dia da emissão.
- **Aceite:** Dado um certificado A1 que vence em 15 dias · Quando o health-check roda · Então
  nasce um evento `cert_a1_vencimento` **escopado ao business do certificado**, com severidade
  `medium` (faixa 8–30d) e status `aberto`.
- **Regressão que defende:** alerta de um tenant aparecer para outro
  ([ADR 0093](../../../decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Status: 🧪**

## UC-FCERT-03 · Cert longe do vencimento não vira ruído
- **Aceite:** Dado um certificado válido por 200 dias · Quando o health-check roda · Então **nenhum**
  alerta é criado.
- **Por que importa:** alarme que dispara sempre é alarme que se aprende a ignorar — o limiar de 30
  dias é o que separa aviso útil de ruído diário.
- **Status: 🧪**

## UC-FCERT-04 · A severidade acompanha a urgência
- **Aceite:** Dado um certificado **já vencido** · Quando o health-check roda · Então a severidade do
  evento é `critical` — não a mesma de um que vence em 30 dias.
- **Status: 🧪**

## UC-FCERT-05 · Rodar todo dia não empilha alerta repetido
- **Aceite:** Dado o mesmo certificado vencendo · Quando o health-check roda **duas vezes** · Então
  continua existindo **um** evento, deduplicado por
  `chave_idempotencia = cert_a1_vencimento:{business}:{uuid}`.
- **Por que importa:** o comando é agendado diariamente (06:30 BRT); sem dedup, 30 dias de janela
  viram 30 alertas do mesmo certificado.
- **Status: 🧪**

## UC-FCERT-06 · O ensaio não escreve nada
- **Aceite:** Dado qualquer certificado na janela · Quando roda com `--dry-run` · Então o relatório
  sai e **nada** é persistido.
- **Status: 🧪**

## UC-FCERT-07 · O limiar de dias vem da config, não de um número fixo
- **Aceite:** Dado um certificado que vence em 20 dias · Quando o health-check roda com
  `fiscal.cert_health_check_alert_days = 30` · Então ele é alertável · E com o limiar em `10`, o
  mesmo certificado no mesmo dia **não** é. Config vazia ou não numérica cai no padrão de 30.
- **Regressão que defende:** o comando usava 30 fixo e ignorava `FISCAL_CERT_HEALTH_ALERT_DAYS`
  (D13 da auditoria do Fiscal, 2026-11-05) — quem mudava a config não mudava nada.
- **Teste:** `Modules/Fiscal/Tests/Feature/CertHealthCheckLimiarTest.php` — roda na lane sqlite
  (monta a tabela mínima em `:memory:`), sempre em `--dry-run`.
- **Status: 🧪**

---

## UC-FCERT-08 · O dono recebe um e-mail ao entrar em cada faixa de vencimento
- **Aceite:** Dado `fiscal.cert_aviso_email` ligado e um certificado A1 que vence em 7 dias · Quando o
  health-check roda duas vezes · Então sai **um** e-mail, para o dono da empresa do certificado · Quando
  o certificado passa para a faixa de 1 dia · Então sai outro. Faixas: 30, 15, 7, 1 dia e vencido.
  Certificado do business 99 só avisa o dono do 99. Fora das faixas (45 dias), com o aviso desligado
  (padrão) ou em `--dry-run`, nada sai.
- **Regressão que defende:** o alerta só aparecia para quem abria `/fiscal`; ninguém era avisado fora da
  tela. No Delphi o aviso de "prestes a expirar" está comentado (`Controller.Venda.pas`), então é
  capacidade nova — a checagem da migração (2026-12-21) marcou como parcial.
- **Teste:** `Modules/Fiscal/Tests/Feature/CertHealthCheckAvisoEmailTest.php` (lane MySQL
  `nfebrasil-pest.yml`, tenant 98 × 99, `Mail::fake`).
- **Status: 🧪** — CT 100 MySQL 2026-12-21: 6 passed. **Ligar em produção é decisão [W]** (`FISCAL_CERT_AVISO_EMAIL`).

## Backlog de casos (sem id — entram quando um teste de COMPORTAMENTO os cobrir)

- **[BACKLOG · ⬜ sem teste] O agendamento de fato dispara em produção** — hoje o que se prova é a
  presença do `$schedule->command('fiscal:cert-health-check')->dailyAt('06:30')` em
  `app/Console/Kernel.php` — re-localize com
  `git grep -n "fiscal:cert-health-check" app/Console/Kernel.php`, nunca por número de linha.
  Que o cron do Hostinger o executou é pergunta de **runtime**, e a
  resposta honesta vem da consequência (evento com timestamp fresco em `mcp_alertas_eventos`), não
  da leitura do Kernel — [proibicoes §5](../../../proibicoes.md) 2026-07-17.
- **[BACKLOG · ⬜ dívida herdada] Tenant do teste** — os casos ancoram em `CERT_HC_BIZ = 1` citando a
  ADR 0101. A [ADR 0358](../../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
  supersede a 0101 e move o tenant fictício para **98**. Trocar mexe em asserção: é intent próprio.

## Como rodar
```
tailscale ssh root@ct100-mcp "docker exec oimpresso-staging \
  php artisan test Modules/Fiscal/Tests/Feature/CertHealthCheckCommandTest.php"
```
⚠️ Leia **assertions**, não `0 failed`: sem `nfe_certificados`/`mcp_alertas_eventos` MySQL os casos
**pulam**, e skip sai com exit 0 ([proibicoes §5](../../../proibicoes.md) 2026-07-24 · LC-13).

## Trilha do tempo
- 2026-12-21 · [C] `UC-FCERT-08` — aviso por e-mail ao dono por faixa, atrás de `fiscal.cert_aviso_email` (nasce desligado).
- 2026-11-05 · [C] `UC-FCERT-07` — o limiar passa a vir de `fiscal.cert_health_check_alert_days` (D13 da
  auditoria do Fiscal). Teste novo na lane sqlite; os UC-FCERT-01..06 seguem no arquivo MySQL, fora de lane.
- 2026-09-01 · [CC] criado ao corrigir o `status` da `US-FISCAL-022` (`todo` → `done`): o comando, o
  agendamento e os 6 testes já existiam desde a entrega; faltava o contrato. Os `it()` passaram a
  citar o UC que já defendiam — nenhuma asserção mudou.
