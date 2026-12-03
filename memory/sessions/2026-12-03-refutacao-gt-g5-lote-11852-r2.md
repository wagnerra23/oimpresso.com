---
date: "2026-12-03"
topic: "Refutação adversarial GT-G5 rodada r2 do lote do PR #11852 (PR E1 VivaFibro): 6 de 17 arquivos, 79 itens, 2 refutados no Fisio/SPEC.md, taxa 2,53%, reprovado"
authors: ["C"]
prs: [11852]
outcomes:
  - "Amostra de 6 dos 17 arquivos de prosa (35,29%), seed 28dd225d; 79 itens verificados contra o código do HEAD, 77 confirmados"
  - "2 refutados, os dois em memory/requisitos/Fisio/SPEC.md: US-FISIO-100 sob o título do lote 6 da ADR 0461 (linha 687) e UC-FCF-08 atribuído a remarcar (linha 699); error_rate 2,53%"
  - "Scan PII nas 6312 linhas acrescentadas do PR: 0 hits reais (8 hits brutos, todos telefone de fixture); controles positivos 7/7"
---

# Refutação GT-G5 · lote do PR #11852 · rodada r2

## TL;DR

Lote **reprovado**: 2 erros em 79 itens (2,53%, o limite é abaixo de 2%). Os dois estão em `memory/requisitos/Fisio/SPEC.md`. O resto da amostra bate com o código: caminhos, classes, rotas, testes, UCs e a ADR 0478. PII: 0 hits reais.

## Cabeçalho

- **PR:** #11852 (`claude/vivafibro-e1-encantar`, PR E1 VivaFibro)
- **HEAD:** `28dd225d6619c0a97f9184e509a360f89128985f`
- **Base:** `origin/main` = `770cdcb4241db3464bf246b76d7c75cc6f868609` (merge-base `bedbfbe96c698b4750d97c28beb58a096aac019d`)
- **Sessão:** fresca. Não abri a evidência da rodada r1 nem outro arquivo `memory/sessions/*refutacao*`; não recebi contexto do gerador.
- **Refutador:** Fable 5.2 (`claude-fable-5-2`, Anthropic). O modelo do gerador não me foi informado.
- **Protocolo:** `memory/requisitos/Governance/PROTOCOLO-REFUTADOR-BACKFILL.md` §1 a §6, tipo `prosa`.

## Checklist do §3

- [x] Sessão fresca (sem nenhum contexto do gerador)
- [ ] Modelo de tier superior ao gerador: o refutador é `fable`; o gerador não foi informado a esta sessão, quem grava o ledger confere
- [x] Amostra: 6 de 17 arquivos de prosa (35,29%, mínimo 30%), seed declarada
- [x] Cada item verificado contra o código real, não contra o texto do PR. O código do E1 só existe no HEAD do PR, então a conferência foi no worktree do HEAD; o que já estava em `origin/main` foi conferido lá (`DossieController`, `AvisaClienteWhatsapp`, `CobrancaVivaFibro`, colisão de UC)
- [x] Cada REFUTADO com caminho, linha e porquê
- [x] Scan PII no diff inteiro, com controle positivo 7/7 e controle negativo 0
- [x] `error_rate_pct` calculado: 2,53 (não passa)
- [ ] Entry no ledger: não escrita por esta sessão (instrução da rodada)

## Amostra

- **Lote:** `git diff --name-only origin/main...HEAD -- memory/requisitos` devolve 25 arquivos; saem 8 gerados por script (5 `SUPERFICIE.md`, 2 `_STATUS-GENERATED.md`, `_BACKLOG-GENERATED.md`). Ficam 17.
- **Seed:** `28dd225d` (8 primeiros caracteres do HEAD).
- **Método:** `sha256("28dd225d:<caminho>")` em UTF-8, ordem crescente do hex, os 6 primeiros (ceil de 30% de 17).

| # | sha256 (início) | Arquivo |
|---|---|---|
| 1 | 177ec0c76a69eefc | memory/requisitos/Fisio/BRIEFING.md |
| 2 | 1cb1e8d91d40e8b9 | memory/requisitos/NucleoPaciente/SCOPE.md |
| 3 | 4f2d4c6ed430dd8d | memory/requisitos/LinhaCuidado/SCOPE.md |
| 4 | 620257c64d4b76cc | memory/requisitos/Fisio/SPEC.md |
| 5 | 63ced550a0f329fc | memory/requisitos/Associacoes/BRIEFING.md |
| 6 | 68ac1ec0f1f0fb7f | memory/requisitos/Associacoes/SPEC.md |

Fora da amostra (11): NucleoPaciente/BRIEFING, ServicoSocial/BRIEFING, Fisio/SCOPE, Associacoes/SCOPE, Captacao/SCOPE, Jana/ARCHITECTURE, Captacao/SPEC, ServicoSocial/SCOPE, Captacao/BRIEFING, NucleoPaciente/SPEC, ServicoSocial/SPEC.

## Itens

Contagem: 13 + 3 + 3 + 36 + 1 + 23 = 79. O parágrafo do `Associacoes/BRIEFING.md` é idêntico byte a byte ao do `Fisio/BRIEFING.md`; contei como 1 item para não inflar o denominador.

### 1. Fisio/BRIEFING.md (13 itens, 13 confirmados)

| # | Afirmação (linha 72 a 74) | Veredito | Evidência |
|---|---|---|---|
| 1 | Atualização 2026-12-03, PR E1, ADR 0478 | CONFIRMADO | `memory/decisions/0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada.md`, `status: aceito`, `decided_at: 2026-12-03` |
| 2 | cadastro em 30 s pelo QR da associação | CONFIRMADO | `Modules/Associacoes/Services/CadastroPeloLink.php:90`; `e2e/vivafibro-e1-encantar.spec.ts:48` exige 30 s ou menos |
| 3 | escalas no app antes da consulta | CONFIRMADO | `Modules/Fisio/Services/Jornada/EscalasPreConsulta.php:71`; a resposta entra pelo link assinado (`Fisio/Public/Escalas`), canal `link` |
| 4 | rascunho da Jana marcado até revisão e assinatura | CONFIRMADO | `Modules/ServicoSocial/Services/RascunhoDaJana.php:102` (`em_revisao`) e `:131` (`aguardaRevisao`) |
| 5 | laudo conjunto com estado por seção | CONFIRMADO | `Modules/ServicoSocial/Services/EstadoDoLaudo.php:21-46` |
| 6 | aviso "seu laudo ficou pronto" | CONFIRMADO | `Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php:25` |
| 7 | agenda em 3 toques | CONFIRMADO | `Modules/Fisio/Services/Agenda/AgendaEmTresToques.php:45`; rota `agenda/proximos` em `Modules/Fisio/Routes/web.php:324` |
| 8 | remarcar de um toque | CONFIRMADO | `AgendaEmTresToques.php:83-97` (link assinado por opção); rota em `Modules/Fisio/Routes/web.php:343` |
| 9 | rubrica de tecnologia do edital pela tabela aprovada | CONFIRMADO | `Modules/Captacao/Services/RubricaDeTecnologia.php:34`; `PrecosDaVivaFibro.php:14-35` |
| 10 | prontuário FHIR/PDF que vai e volta | CONFIRMADO | rotas `prontuario/{id}/exportar.json`, `.pdf`, `importar` em `Modules/Fisio/Routes/web.php:389-393`; teste `FisioJornadaE1ContratoTest.php:240` e `:265` |
| 11 | contrato `EtapaDoLaudo` | CONFIRMADO | `app/Contracts/Saude/EtapaDoLaudo.php:22`; consumido com `app()->bound` em `Modules/Fisio/Listeners/AvancarJornadaDaConsulta.php:33` |
| 12 | contrato `AvisaClienteWhatsapp` | CONFIRMADO | `app/Contracts/Atendimento/AvisaClienteWhatsapp.php` (já em `origin/main`); `AvisarLaudoPronto.php:37` |
| 13 | contrato `TabelaDePrecosAprovada` | CONFIRMADO | `Modules/Captacao/Contracts/TabelaDePrecosAprovada.php:15`; bind em `CaptacaoServiceProvider.php:26` |

### 2. NucleoPaciente/SCOPE.md (3 itens, 3 confirmados)

| # | Afirmação (linha 51 a 54) | Veredito | Evidência |
|---|---|---|---|
| 1 | seção "E1 · Encantar e vender (ADR 0478 · PR E1)" | CONFIRMADO | ADR 0478 decisão 7 cita `ProntuarioPortatil (NucleoPaciente)` |
| 2 | Dentro: a US do PR E1 deste módulo no SPEC, prontuário FHIR/PDF com autoria e assinatura | CONFIRMADO | `memory/requisitos/NucleoPaciente/SPEC.md:241` (US-NP-012); `Modules/NucleoPaciente/Support/ProntuarioPortatil.php`, `Contracts/FonteDeAutoria.php`, `Entities/Importacao.php` existem; `FisioJornadaE1ContratoTest.php:252` e `:288` |
| 3 | Fora: preço digitado, IA que conclua ou assine, dado real em teste e tela | CONFIRMADO | ADR 0478 decisões 1 e 6; fixtures fictícias nos testes lidos |

### 3. LinhaCuidado/SCOPE.md (3 itens, 3 confirmados)

| # | Afirmação (linha 6) | Veredito | Evidência |
|---|---|---|---|
| 1 | `DossieController` existe no módulo | CONFIRMADO | `Modules/LinhaCuidado/Http/Controllers/DossieController.php` (HEAD e `origin/main`) |
| 2 | rota `/linha-cuidado/pacientes/{id}` | CONFIRMADO | `Modules/LinhaCuidado/Routes/web.php:33` (prefixo) e `:52` |
| 3 | ADR 0471 cobre o Dossiê nessa rota | CONFIRMADO | `memory/decisions/0471-dossie-do-paciente-no-linhacuidado-emenda-0466.md:44` |

### 4. Fisio/SPEC.md (36 itens, 34 confirmados, 2 refutados)

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | frontmatter `last_updated: "2026-12-03"` (linha 5) | CONFIRMADO | data do PR e da ADR 0478 |
| 2 | `related_adrs` ganha `0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada` (linha 18) | CONFIRMADO | o arquivo da ADR existe com esse slug |
| 3 | id `US-FISIO-100`, título e P0 (linha 687) | CONFIRMADO | id não existia em `origin/main`; `priority: p0` na linha de meta |
| 4 | a US está na seção certa | **REFUTADO** | ver Refutados R1 |
| 5 a 15 | 11 caminhos de "Implementado em" (linha 689) | CONFIRMADO (11) | todos rastreados no HEAD: `EscalasPreConsulta.php`, `JornadaDoPaciente.php`, `AgendaEmTresToques.php`, `AvancarJornadaDaConsulta.php`, os 4 controllers, `Public/Escalas.tsx`, `Preparo.tsx`, `Prontuario/Portabilidade.tsx`; cada controller de tela renderiza a página citada (`Inertia::render` nas linhas 39, 42 e 48) |
| 16 | "Testado em" `FisioJornadaE1ContratoTest.php` (linha 691) | CONFIRMADO | existe; `@covers-us US-FISIO-100` na linha 4 |
| 17 | o teste cita UC-FES-01..03 | CONFIRMADO | nomes dos testes nas linhas 79 e 103 |
| 18 | o teste cita UC-FPR-01..04 | CONFIRMADO | linhas 115 e 200 |
| 19 | o teste cita UC-FPP-71 | CONFIRMADO | linha 141 |
| 20 | o teste cita UC-FCF-07..08 | CONFIRMADO | linha 169 |
| 21 | o teste cita UC-FPO-01..05 | CONFIRMADO | linhas 240 e 265 |
| 22 | `e2e/vivafibro-e1-encantar.spec.ts` (E1-06) | CONFIRMADO | linha 55; `@covers-us US-FISIO-100` na linha 5 |
| 23 | meta: `status: done`, fase Encantar e vender, ADR 0478 | CONFIRMADO | código e testes presentes; ADR 0478 decisões 2, 3 e 7 |
| 24 | o paciente responde dor, cansaço e função no celular antes da consulta | CONFIRMADO | `EscalasPreConsulta.php:52` e `:85`; `EscalaPreConsulta::ESCALAS` = dor, fadiga, funcao (teste linha 85) |
| 25 | a profissional vê o que mudou | CONFIRMADO | `EscalasPreConsulta::resumo` linhas 109-153; tela `Fisio/Preparo` |
| 26 | agendar em 3 toques, remarcar em 1 | CONFIRMADO | `AgendaEmTresToques.php:24` e `:83`; teste linhas 159 e 185 |
| 27 | consulta realizada entra na linha do tempo e avança a etapa do laudo | CONFIRMADO | `AgendaService.php:123`; listener `AvancarJornadaDaConsulta.php:29-35`; registro em `FisioServiceProvider.php:36` |
| 28 | prontuário sai e entra em FHIR e PDF com autoria e assinatura | CONFIRMADO | teste linhas 248-253 (Provenance e assinatura) e 284-294 |
| 29 | DoD E1-03: `Fisio/Public/Escalas` (UC-FES-01..03) e `Fisio/Preparo` (UC-FPR-01..02) | CONFIRMADO | `Escalas.casos.md:23-25`; `Preparo.casos.md:23-24` |
| 30 | DoD E1-06: "Mais cedo, com qualquer pessoa da equipe" no app (UC-FPP-71) | CONFIRMADO | `Fisio/Public/_components/Agendar.tsx:103`; `Portal.casos.md:431` |
| 31 | DoD E1-06: remarcar de um toque na confirmação (UC-FCF-07..08) | **REFUTADO** | ver Refutados R2 |
| 32 | DoD E1-06: WhatsApp com driver falso nos testes | CONFIRMADO | `Bus::fake([SendWhatsappMessageJob::class])` na linha 170 |
| 33 | DoD E1-06: E2E com cronômetro | CONFIRMADO | `e2e/vivafibro-e1-encantar.spec.ts:57` e `:70-73` |
| 34 | DoD E1-07: `AgendaService::mudarStatus('realizado')` dispara `ConsultaRealizada`, linha do tempo e `EtapaDoLaudo` (UC-FPR-03..04) | CONFIRMADO | `AgendaService.php:94` e `:121-124`; `Preparo.casos.md:25-26`. A assinatura real é `mudarStatus(Appointment $a, string $novo, ...)`; a forma curta é a mesma da ADR |
| 35 | DoD E1-09: `Fisio/Prontuario/Portabilidade` (UC-FPO-01..05) | CONFIRMADO | `ProntuarioPortatilController.php:48`; `Portabilidade.casos.md:23-27` |
| 36 | autorização `rascunho_ia`, opcional e desligada, em Configurações do app | CONFIRMADO | `Modules/Fisio/Config/config.php:92-94`; `Fisio/Public/_components/Configuracoes.tsx:29` |

### 5. Associacoes/BRIEFING.md (1 item, 1 confirmado)

| # | Afirmação (linha 77 a 79) | Veredito | Evidência |
|---|---|---|---|
| 1 | parágrafo "Atualização 2026-12-03 · PR E1 (ADR 0478)" | CONFIRMADO | linhas acrescentadas idênticas às do `Fisio/BRIEFING.md` (comparação do diff); as 13 afirmações estão na tabela 1 |

### 6. Associacoes/SPEC.md (23 itens, 23 confirmados)

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | `version: "2.7"` (linha 5) | CONFIRMADO | bate com a entrada v2.7 do Histórico |
| 2 | `related_adrs` ganha a 0478 (linha 15) | CONFIRMADO | slug existe |
| 3 | id `US-ASSOC-028`, título e P0 (linha 356) | CONFIRMADO | o id estava livre em `origin/main` (o SPEC pulava de 027 para 029) |
| 4 | a US está na seção certa | CONFIRMADO | dentro de `## User stories` (linha 23), antes de `## Histórico` (linha 371) |
| 5 a 10 | 6 caminhos de "Implementado em" | CONFIRMADO (6) | `CadastroPeloLink.php`, `app/Services/Pessoa/FichaUnica.php`, `EtapaDoLaudoDaAssociada.php`, `CadastroPeloLinkController.php`, `Public/Cadastro.tsx`, `CadastroPeloLink.tsx` rastreados no HEAD |
| 11 | "Testado em" `CadastroPeloLinkE1ContratoTest.php` | CONFIRMADO | existe; `@covers-us US-ASSOC-028` na linha 4 |
| 12 | o teste cita UC-ACAD-01..06 | CONFIRMADO | linhas 61, 73, 95, 106, 147 e 159 |
| 13 | o teste cita UC-ACQ-01..02 | CONFIRMADO | linha 126 |
| 14 | o teste cita UC-FPR-04 | CONFIRMADO | linha 183; `Preparo.casos.md:26` lista este teste |
| 15 | `e2e/vivafibro-e1-encantar.spec.ts` (E1-01) | CONFIRMADO | linha 31; `@covers-us US-ASSOC-028` na linha 4 |
| 16 | meta: `status: done`, ADR 0478 | CONFIRMADO | ADR 0478 decisões 3 e 5 |
| 17 | a pessoa vira associada em até 30 s, com os aceites | CONFIRMADO | `CadastroPeloLink.php:102` e `:121-129`; E2E linha 48 |
| 18 | o dado entra uma vez; associação, clínica e direitos leem a mesma ficha | CONFIRMADO | a ficha é o `contacts` (`FichaUnica.php:13-15`); teste linhas 167-180 |
| 19 | DoD E1-01: `Associacoes/Public/Cadastro` (UC-ACAD-01..04) e cartaz `Associacoes/CadastroPeloLink` (UC-ACQ-01..02) | CONFIRMADO | `CadastroPeloLinkController.php:39` e `:79`; rotas em `Modules/Associacoes/Routes/web.php:241-255` |
| 20 | DoD E1-01: E2E no celular com cronômetro de 30 s | CONFIRMADO | `devices['iPhone 12']` linha 21; linhas 33 e 46-48 |
| 21 | DoD E1-02: `FichaUnica` (UC-ACAD-05..06), uma pessoa uma ficha, só campo vazio é completado | CONFIRMADO | `FichaUnica.php:83` e `:95-106`; `CadastroPeloLink.php:108-118` |
| 22 | DoD E1-07: `EtapaDoLaudoDaAssociada` implementa `App\Contracts\Saude\EtapaDoLaudo`, pedido só avança | CONFIRMADO | `EtapaDoLaudoDaAssociada.php:21` e `:50`; bind em `AssociacoesServiceProvider.php:44` |
| 23 | Histórico v2.7 (linha 392) | CONFIRMADO | resume os itens 17 a 22 |

## Refutados

### R1 · `memory/requisitos/Fisio/SPEC.md` linha 687 · US-FISIO-100 na seção errada

- **O que o lote diz:** a US-FISIO-100 (PR E1, `fase: Encantar e vender · ADR 0478`) foi acrescentada no fim do arquivo, sem título de seção próprio.
- **Por que está errado:** o último `##` antes dela é o da linha 607, `## User Stories — linha de cuidado da fibromialgia (ADR 0461, lote 6)`. As histórias dessa seção trazem `lote: 6 · ADR 0461` (por exemplo US-FISIO-083 na linha 664 e US-FISIO-084 na linha 678). A US-FISIO-100 não é do lote 6 nem foi decidida pela ADR 0461. Quem lê pelo título da seção atribui a história à decisão errada. No mesmo lote, o `ServicoSocial/SPEC.md` fez o certo: abriu `## 1b. User stories — E1 · Encantar e vender (ADR 0478)` (linha 123) para a US-SS-010.
- **Correção:** inserir antes da linha 687 um título próprio, por exemplo `## User Stories — E1 · Encantar e vender (ADR 0478)`.

### R2 · `memory/requisitos/Fisio/SPEC.md` linha 699 · UC-FCF-08 não é remarcar

- **O que o lote diz:** `remarcar de um toque na confirmação (UC-FCF-07..08)`.
- **Por que está errado:** só o UC-FCF-07 defende o remarcar (`Modules/Fisio/Resources/js/Pages/Fisio/Public/Confirmacao.casos.md:29` e `:81`). O UC-FCF-08 é o convite "Como você está?" antes da sessão, peso `should` (`Confirmacao.casos.md:30` e `:88-93`): é o convite para as escalas do E1-03, e no teste é a asserção `props['escalas']` (`FisioJornadaE1ContratoTest.php:183`), não a de remarcar.
- **Correção:** na linha 699 escrever `remarcar de um toque na confirmação (UC-FCF-07)` e levar o UC-FCF-08 para o item E1-03 da linha 698, por exemplo `convite "Como você está?" na confirmação (UC-FCF-08)`.

## Fora da conta, visto de passagem

1. **Ids de UC repetidos no Fisio.** `UC-FES-01..03` já existiam em `origin/main` em `Fisio/Pesquisa/Index.casos.md:23-25` (área do estudo, `FisioEstudoTest`) e o PR reusa os mesmos ids em `Fisio/Public/Escalas.casos.md:23-25`. O mesmo com `UC-FPR-01..04`: `Fisio/Protocolos/Index.casos.md:23-26` (`FisioProtocolosTelaTest`, em `origin/main`) e `Fisio/Preparo.casos.md:23-26` (novo). As citações do SPEC batem com os casos e os testes novos, por isso contei como confirmadas, mas o id sozinho passou a apontar para dois casos de uso diferentes. O defeito está nos `.casos.md`, fora de `memory/requisitos`. Recomendo trocar o prefixo dos dois arquivos novos antes do merge e atualizar o SPEC junto.
2. **`NucleoPaciente/SCOPE.md`:** a lista `contains` do frontmatter não ganhou `ProntuarioPortatil`, `FonteDeAutoria` nem `Importacao (np_importacoes)`; o E1 só aparece na seção de prosa do fim. É omissão, não afirmação falsa.
3. **`Fisio/SPEC.md`:** `version` segue `"1.0"` com história nova, e o arquivo não tem seção de histórico. O `Associacoes/SPEC.md` subiu a versão e registrou a entrada.
4. **"Escalas no app":** hoje a resposta entra só pelo link assinado da confirmação (`EscalasPreConsultaController.php:62`, canal `link`); o canal `portal` existe no serviço mas nenhuma rota do portal o usa. O texto segue o vocabulário da ADR 0478, por isso confirmei.

## Scan PII

- **Alvo:** todas as linhas acrescentadas do PR (`git diff -U0 origin/main...HEAD`), 6312 linhas em 128 arquivos.
- **Padrões:** CPF formatado, 11 dígitos crus, CNPJ formatado, 14 dígitos crus, telefone formatado com DDD, telefone com `+55`, e-mail.
- **Controles positivos sintéticos:** 7/7 bateram. Controle negativo (nome de migration e sha): 0.
- **Hits brutos:** 8. CPF formatado 0, CNPJ 0, e-mail 0.
  - 5 de telefone formatado: `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.tsx:141` e `Modules/Associacoes/Services/CadastroPeloLink.php:100` (exemplo de preenchimento na mensagem ao usuário); `Modules/Associacoes/Tests/Feature/CadastroPeloLinkE1ContratoTest.php:46` e `:161`; `e2e/vivafibro-e1-encantar.spec.ts:37`.
  - 3 de 11 dígitos crus: `CadastroPeloLinkE1ContratoTest.php:152` e `:164`; `database/seeders/VisregEncantarE1Seeder.php:70`. Os três são celular com DDD escrito sem máscara e nenhum passa no dígito verificador de CPF.
- **Leitura:** os 8 são números de fixture, com sufixo sequencial ou repetido, em teste, seeder de E2E e texto de exemplo, junto de nomes marcados como fictícios. Nenhum está em `memory/requisitos`. Não há nome de cliente, CPF, CNPJ nem e-mail de pessoa.
- **Limite do scan:** não tenho a lista de nomes de cliente do CRM; os nomes de pessoa vistos nas linhas lidas trazem a marca "Fictícia" ou "Fixture".
- **pii_hits reais:** 0.

## Veredito

**Reprovado.** `error_rate_pct` = 2 / 79 × 100 = 2,53, acima do limite de 2. PII 0.

Pelo §2.6 o lote volta ao gerador e a próxima rodada reverifica o lote todo. As duas correções são de uma linha cada, no mesmo arquivo. Se só uma delas for aceita como erro, a taxa cai para 1,27 e o lote passaria; registrei as duas porque em ambas o texto leva o leitor ao lugar errado (decisão errada em R1, caso de uso errado em R2).

```json
{
  "pr": 11852,
  "rodada": "r2",
  "data": "2026-12-03",
  "tipo": "prosa",
  "head": "28dd225d6619c0a97f9184e509a360f89128985f",
  "base": "origin/main@770cdcb4241db3464bf246b76d7c75cc6f868609",
  "refutador": "fable-5.2 (claude-fable-5-2, Anthropic)",
  "sessao_fresca": true,
  "seed": "28dd225d",
  "arquivos_lote": 17,
  "arquivos_amostrados": 6,
  "amostra_pct": 35.29,
  "itens_verificados": 79,
  "erros_confirmados": 2,
  "error_rate_pct": 2.53,
  "pii_scan": true,
  "pii_controles_positivos": "7/7",
  "pii_hits": 0,
  "refutados": [
    {"arquivo": "memory/requisitos/Fisio/SPEC.md", "linha": 687, "item": "US-FISIO-100 sob a seção do lote 6 da ADR 0461", "evidencia": "título da seção na linha 607; ServicoSocial/SPEC.md:123 abriu seção E1 própria"},
    {"arquivo": "memory/requisitos/Fisio/SPEC.md", "linha": 699, "item": "UC-FCF-08 atribuído a remarcar de um toque", "evidencia": "Confirmacao.casos.md:30 e :88-93 definem UC-FCF-08 como o convite das escalas"}
  ],
  "veredito": "reprovado"
}
```
