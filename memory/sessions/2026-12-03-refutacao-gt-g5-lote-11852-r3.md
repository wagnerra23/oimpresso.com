---
date: "2026-12-03"
topic: "Refutação adversarial GT-G5 rodada r3 do lote do PR #11852 (PR E1 VivaFibro): 6 de 17 arquivos de prosa, 84 itens, 1 refutado (1,19%), PII real 0 — aprovado"
authors: ["C"]
prs: [11852]
outcomes:
  - "Amostra determinística 6/17 arquivos (35,29%), seed d45da19c; 84 itens verificados contra o código, 83 confirmados, error_rate 1,19% (< 2)"
  - "1 refutado: Captacao/SPEC.md linha 164 escreve a conta da rubrica como tabela × associados ativos × meses; o código faz mensalidade da faixa × meses"
  - "Scan PII nas 6579 linhas + do PR inteiro: controles 7/7, 8 casamentos brutos, todos celular fictício de teste/placeholder; PII real 0"
---

# Refutação GT-G5 · lote do PR #11852 · rodada r3

## TL;DR

Lote **aprovado**: 84 itens verificados em 6 arquivos, 1 erro confirmado (1,19%), PII real 0. O erro é uma fórmula de preço escrita errada no Objetivo da US-CAPT-010 e vale corrigir mesmo com o lote abaixo do limite, porque é frase sobre dinheiro em SPEC canônico.

## Cabeçalho

- **PR:** #11852 · branch `claude/vivafibro-e1-encantar`
- **HEAD:** `d45da19c2ec10213276fbc93028af77293ad1cad`
- **Base:** `origin/main` = `4a6e153db19cb2080aff343882443a0c093e4507` (merge-base `bedbfbe96c698b4750d97c28beb58a096aac019d`)
- **Sessão:** fresca. Não abri as evidências r1 e r2 deste lote nem nada do gerador.
- **Refutador:** Fable 5.2 (`claude-fable-5-2`)
- **Protocolo:** `memory/requisitos/Governance/PROTOCOLO-REFUTADOR-BACKFILL.md` §1 a §6 · tipo `prosa`

## Checklist do §3

- [x] Sessão fresca (sem nenhum contexto do gerador)
- [x] Modelo de tier superior ao gerador — refutador é `fable` (tier máximo da escala); o modelo do gerador não me foi informado, quem grava o ledger confere o campo `gerador`
- [x] Amostra: ≥30% prosa — 6/17 = 35,29%, seed declarada abaixo
- [x] Cada item verificado contra o código real, não contra o diff. Os arquivos de código citados são novos neste PR, então a conferência foi no HEAD do worktree; ids de US foram conferidos também em `origin/main` (nenhum reuso)
- [x] Cada REFUTADO anotado com caminho + linha + porquê
- [x] Scan PII no diff do PR inteiro, com controle positivo 7/7 — PII real 0
- [x] `error_rate_pct` calculado: 1,19 (< 2)
- [ ] Entry no ledger — não escrita por esta sessão, a pedido de quem chamou

## Amostra

Lote: `git diff --name-only origin/main...HEAD -- memory/requisitos` devolve 25 arquivos; saem os 8 gerados por script (`SUPERFICIE.md` ×5, `_STATUS-GENERATED.md` ×2, `_BACKLOG-GENERATED.md`). Ficam **17**.

Seed `d45da19c` (8 primeiros caracteres do HEAD). Ordem por `sha256("d45da19c:<caminho>")` crescente; os 6 primeiros:

| # | sha256 (início) | Arquivo |
|---|---|---|
| 1 | `002b7001` | `memory/requisitos/Captacao/SPEC.md` |
| 2 | `267c695c` | `memory/requisitos/NucleoPaciente/SCOPE.md` |
| 3 | `29ad5774` | `memory/requisitos/Fisio/BRIEFING.md` |
| 4 | `2f08ac21` | `memory/requisitos/Associacoes/SPEC.md` |
| 5 | `32101bcf` | `memory/requisitos/ServicoSocial/BRIEFING.md` |
| 6 | `48c7559a` | `memory/requisitos/Fisio/SPEC.md` |

Em cada um, 100% das linhas `+` do PR.

## Itens

### 1. `Captacao/SPEC.md` — 15 itens, 1 refutado

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | `version: "1.7"`, `last_updated` 2026-12-03 e linha v1.7 no Histórico | CONFIRMADO | frontmatter e linha 179; a anterior é v1.6 |
| 2 | `related_adrs` ganha 0478 | CONFIRMADO | `memory/decisions/0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada.md` existe; decisão 6 cobre a rubrica |
| 3 | US-CAPT-010 na seção certa, id novo | CONFIRMADO | linha 156, dentro de `## User stories` (20–169); id ausente em `origin/main` |
| 4–8 | 5 caminhos de "Implementado em" | CONFIRMADO | os 5 existem; `Projeto.tsx:27,425` usa o componente; rotas em `Modules/Captacao/Routes/web.php:93-95` |
| 9 | Testado em `RubricaTecnologiaE1ContratoTest.php` (UC-CAPTG-11..13) | CONFIRMADO | `it()` nas linhas 43, 57 e 68 citam os 3 UCs; `Projeto.casos.md:103,110,117` descrevem os mesmos casos |
| 10 | Linha de metadados (done, ADR 0478) | CONFIRMADO | ADR aceita em 2026-12-03 |
| 11 | Rubrica entra no plano de trabalho e a proposta sai em PDF | CONFIRMADO | `RubricaDeTecnologia::incluir()` cria `PlanoItem`; `proposta()` devolve `application/pdf`; teste linha 53 |
| 12 | "o valor sai só da tabela de preços aprovada × associados ativos × meses" | **REFUTADO** | ver Refutados |
| 13 | Contrato `TabelaDePrecosAprovada`, hoje `PrecosDaVivaFibro`; C1 troca para `config('vivafibro.planos')` | CONFIRMADO | bind em `CaptacaoServiceProvider.php:26`; docblock do contrato e `review_triggers` da ADR |
| 14 | Nenhum valor vem do formulário; plano ou duração fora da lista é recusado | CONFIRMADO | controller valida só `plano` e `meses`; `orcar()` recusa plano fora de `planos()` e meses fora de `[6,12,18,24,36]`; teste linhas 57–66 |
| 15 | Histórico: "rubrica pela tabela aprovada e proposta em PDF" | CONFIRMADO | idem 11 e 13 |

### 2. `NucleoPaciente/SCOPE.md` — 5 itens, 0 refutados

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | `ProntuarioPortatil` exporta FHIR/PDF com autoria e assinatura e importa como chegou (US-NP-012 · ADR 0478) | CONFIRMADO | `Modules/NucleoPaciente/Support/ProntuarioPortatil.php` (`exportar()` acrescenta `Provenance`); US-NP-012 em `NucleoPaciente/SPEC.md:241`; decisão 7 da ADR |
| 2 | `FonteDeAutoria` é o contrato de autoria por recurso exportado | CONFIRMADO | `Modules/NucleoPaciente/Contracts/FonteDeAutoria.php`, `autoria()` devolve `alvo` por recurso |
| 3 | `Importacao` / `np_importacoes` guarda o arquivo como chegou | CONFIRMADO | `Entities/Importacao.php` (`$table = 'np_importacoes'`, guarda `sha256`); migration `2026_12_03_100001_create_np_importacoes.php` |
| 4 | Seção E1, "Dentro": o que a US do módulo descreve | CONFIRMADO | US-NP-012 existe e descreve isso |
| 5 | Seção E1, "Fora": preço digitado, IA que conclua ou assine, dado real | CONFIRMADO | decisões 1 e 6 da ADR; testes e E2E usam dados fictícios |

### 3. `Fisio/BRIEFING.md` — 10 itens, 0 refutados

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | Título "PR E1 (ADR 0478)" | CONFIRMADO | ADR 0478, "PR E1 · Encantar e vender" |
| 2 | Cadastro em 30 s pelo QR da associação | CONFIRMADO | `Modules/Associacoes/Services/CadastroPeloLink.php`; QR em `CadastroPeloLink.tsx:60`; E2E mede ≤ 30 s |
| 3 | Escalas no app antes da consulta | CONFIRMADO | `Modules/Fisio/Services/Jornada/EscalasPreConsulta.php`. Ressalva: a resposta entra por link assinado que vai com a confirmação, sem PIN, e não por tela do portal |
| 4 | Rascunho da Jana marcado até revisão e assinatura | CONFIRMADO | `Modules/ServicoSocial/Services/RascunhoDaJana.php:102` (`em_revisao`) e `:131` (`aguardaRevisao`) |
| 5 | Laudo conjunto com estado por seção | CONFIRMADO | `Modules/ServicoSocial/Services/EstadoDoLaudo.php:14-44` |
| 6 | Aviso "seu laudo ficou pronto" | CONFIRMADO | `Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php:25` |
| 7 | Agenda em 3 toques com remarcar de um toque | CONFIRMADO | `Modules/Fisio/Services/Agenda/AgendaEmTresToques.php` (`proximos`, `opcoesDeRemarcar`) |
| 8 | Rubrica de tecnologia do edital pela tabela aprovada | CONFIRMADO | `Modules/Captacao/Services/RubricaDeTecnologia.php` |
| 9 | Prontuário FHIR/PDF que vai e volta | CONFIRMADO | `ProntuarioPortatil` + rotas `Modules/Fisio/Routes/web.php:389-393` |
| 10 | Depende de C1–C4/U1 só por contratos (`EtapaDoLaudo`, `AvisaClienteWhatsapp`, `TabelaDePrecosAprovada`) | CONFIRMADO | `app/Contracts/Saude/EtapaDoLaudo.php`, `app/Contracts/Atendimento/AvisaClienteWhatsapp.php`, `Modules/Captacao/Contracts/TabelaDePrecosAprovada.php`; consumidores conferem `app()->bound()` |

### 4. `Associacoes/SPEC.md` — 18 itens, 0 refutados

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | `version: "2.7"` e linha v2.7 no Histórico | CONFIRMADO | frontmatter e linha 392 |
| 2 | `related_adrs` ganha 0478 | CONFIRMADO | decisões 3 e 5 da ADR cobrem etapa do laudo e ficha única |
| 3 | US-ASSOC-028 na seção certa, id novo | CONFIRMADO | linha 356, dentro de `## User stories` (23–370); id ausente em `origin/main`. Fica depois da 029 no arquivo, só ordem |
| 4–9 | 6 caminhos de "Implementado em" | CONFIRMADO | os 6 existem; rotas em `Modules/Associacoes/Routes/web.php:245-255` |
| 10 | Testado em `CadastroPeloLinkE1ContratoTest.php` (UC-ACAD-01..06, UC-ACQ-01..02, UC-FPRP-04) | CONFIRMADO | `it()` nas linhas 61, 73, 95, 106, 126, 147, 159 e 183 citam os 9 UCs; casos em `Public/Cadastro.casos.md:30-65`, `CadastroPeloLink.casos.md:26-33` e `Fisio/Preparo.casos.md:49` |
| 11 | `e2e/vivafibro-e1-encantar.spec.ts` (E1-01) | CONFIRMADO | linha 31, teste "E1-01 · UC-ACAD-01" |
| 12 | Linha de metadados (P0, done, ADR 0478) | CONFIRMADO | — |
| 13 | QR → associada em até 30 s, com os aceites | CONFIRMADO | docblock de `CadastroPeloLink`; E2E linha 48 exige ≤ 30 s e marca o aceite obrigatório |
| 14 | O dado entra uma vez; associação, clínica e direitos leem a mesma ficha | CONFIRMADO | `app/Services/Pessoa/FichaUnica.php` (ficha = `contacts`); teste linha 159 |
| 15 | DoD E1-01: `Associacoes/Public/Cadastro`, cartaz `Associacoes/CadastroPeloLink`, E2E no celular com cronômetro | CONFIRMADO | `CadastroPeloLinkController.php:39,79`; E2E emula iPhone 12 e anota `cronometro` |
| 16 | DoD E1-02: uma pessoa, uma ficha; só campo vazio é completado | CONFIRMADO | `FichaUnica::completar()` e `contatoPorCelular()` |
| 17 | DoD E1-07: `EtapaDoLaudoDaAssociada` implementa `App\Contracts\Saude\EtapaDoLaudo`; só avança | CONFIRMADO | `implements EtapaDoLaudo`; `avancar()` devolve `false` quando `etapa >= alvo` ou não há pedido |
| 18 | Histórico: cadastro em 30 s, ficha única e etapa do laudo pelo contrato | CONFIRMADO | idem 13, 16 e 17 |

### 5. `ServicoSocial/BRIEFING.md` — 10 itens, 0 refutados

Parágrafo idêntico ao do `Fisio/BRIEFING.md`; os mesmos 10 itens, com a mesma evidência e a mesma ressalva no item 3. Todos CONFIRMADOS.

### 6. `Fisio/SPEC.md` — 26 itens, 0 refutados

| # | Afirmação | Veredito | Evidência |
|---|---|---|---|
| 1 | `version: "1.1"`, `last_updated` 2026-12-03 | CONFIRMADO | frontmatter |
| 2 | `related_adrs` ganha 0478 | CONFIRMADO | decisões 2, 3 e 7 da ADR |
| 3 | Seção nova "E1 · Encantar e vender" com US-FISIO-100, id novo | CONFIRMADO | linhas 687 e 689; maior id anterior é US-FISIO-090; ausente em `origin/main` |
| 4–14 | 11 caminhos de "Implementado em" | CONFIRMADO | os 11 existem; rotas em `Modules/Fisio/Routes/web.php:324,376-377,388-393`; `Inertia::render` de `Fisio/Public/Escalas`, `Fisio/Preparo` e `Fisio/Prontuario/Portabilidade` |
| 15 | Testado em `FisioJornadaE1ContratoTest.php` (UC-FESC-01..03, UC-FPRP-01..04, UC-FPP-71, UC-FCF-07..08, UC-FPO-01..05) | CONFIRMADO | `it()` nas linhas 79, 103, 115, 141, 169, 200, 240 e 265 citam os 15 UCs; todos existem nos `.casos.md` do Fisio com o mesmo assunto |
| 16 | `e2e/vivafibro-e1-encantar.spec.ts` (E1-06) | CONFIRMADO | linha 55, teste "E1-06 · UC-FCF-07" |
| 17 | Linha de metadados (P0, done, ADR 0478) | CONFIRMADO | — |
| 18 | Paciente responde dor, cansaço e função antes da consulta; a profissional vê o que mudou | CONFIRMADO | docblock de `EscalasPreConsulta`; `PreparoDaConsultaController.php:42`; teste linhas 79 e 115 |
| 19 | Agendar em 3 toques, remarcar em 1 | CONFIRMADO | `AgendaEmTresToques`. Ressalva: o "um toque" é o link assinado de cada horário; contando o botão "Preciso remarcar", o E2E registra 2 toques (limite do teste: 3). É o nome que o UC-FCF-07 usa |
| 20 | Consulta realizada entra na linha do tempo e avança a etapa do laudo | CONFIRMADO | `AgendaService.php:123` → `Listeners/AvancarJornadaDaConsulta.php` → `JornadaDoPaciente::registrar()` e `EtapaDoLaudo::consultaRealizada()` |
| 21 | Prontuário sai e entra em FHIR e PDF com autoria e assinatura | CONFIRMADO | rotas `prontuario/{id}/exportar.json`, `exportar.pdf`, `importar`, `importados/{importacao}` |
| 22 | DoD E1-03: `Fisio/Public/Escalas` (UC-FESC-01..03), convite na confirmação (UC-FCF-08), `Fisio/Preparo` (UC-FPRP-01..02) | CONFIRMADO | teste linhas 181–183 confere a prop `escalas` na confirmação; `Confirmacao.casos.md:88` |
| 23 | DoD E1-06: "Mais cedo, com qualquer pessoa da equipe", remarcar de um toque, WhatsApp com driver falso, E2E com cronômetro | CONFIRMADO | texto em `Public/_components/Agendar.tsx:103`; `Bus::fake([SendWhatsappMessageJob::class])` no teste linha 170; E2E anota `cronometro` |
| 24 | DoD E1-07: `AgendaService::mudarStatus('realizado')` → `ConsultaRealizada` → linha do tempo + `EtapaDoLaudo` | CONFIRMADO | `AgendaService.php:94,120-124`; `FisioServiceProvider.php:36` |
| 25 | DoD E1-09: `Fisio/Prontuario/Portabilidade` (UC-FPO-01..05) | CONFIRMADO | `ProntuarioPortatilController.php:48`; `Portabilidade.casos.md:29-57` |
| 26 | Autorização `rascunho_ia` (opcional, desligada) em Configurações do app | CONFIRMADO | `Modules/Fisio/Config/config.php:94`; `Public/_components/Configuracoes.tsx:28-29` |

### Conta

| Arquivo | Itens | Refutados |
|---|---|---|
| `Captacao/SPEC.md` | 15 | 1 |
| `NucleoPaciente/SCOPE.md` | 5 | 0 |
| `Fisio/BRIEFING.md` | 10 | 0 |
| `Associacoes/SPEC.md` | 18 | 0 |
| `ServicoSocial/BRIEFING.md` | 10 | 0 |
| `Fisio/SPEC.md` | 26 | 0 |
| **Total** | **84** | **1** |

`error_rate_pct` = 1 / 84 × 100 = **1,19**.

Os 10 itens do `ServicoSocial/BRIEFING.md` repetem o texto do `Fisio/BRIEFING.md`. Sem eles a conta é 1/74 = 1,35%, ainda abaixo de 2.

## Refutados

### R1 · `memory/requisitos/Captacao/SPEC.md` linha 164

- **Frase:** "o valor sai só da tabela de preços aprovada × associados ativos × meses."
- **Porquê está errada:** o número de associados ativos não multiplica nada; ele só escolhe a faixa da tabela. `RubricaDeTecnologia::orcar()` faz `'total' => round($mensal * $meses, 2)`, com `$mensal = $this->precos->mensal($plano, $ativos)`. Essa chamada vai a `CobrancaVivaFibro::valor()` (`Modules/Associacoes/Services/CobrancaVivaFibro.php`, linhas 51–104), que devolve o preço fixo da faixa (`PRECOS` por plano, `LIMITES = [50, 200, 500]`). O teste do próprio lote confere isso: `RubricaTecnologiaE1ContratoTest.php:45` espera `CobrancaVivaFibro::valor('premium', 0, 'mensal') * 12`, e o UC-CAPTG-11 (`Projeto.casos.md:34`) diz "valor da tabela aprovada × meses".
- **Efeito de ler ao pé da letra:** quem refizer a conta pela frase multiplica a mensalidade pelo número de associados e chega a um valor várias vezes maior que o que o sistema grava no plano de trabalho.
- **Correção sugerida:** "o valor sai só da tabela de preços aprovada: a mensalidade da faixa em que cai o número de associados ativos × meses."

## Scan PII

Alvo: todas as linhas `+` de `git diff -U0 origin/main...HEAD` (PR inteiro, código incluído): **6579 linhas**.

Padrões: CPF formatado, 11 dígitos crus, CNPJ formatado, 14 dígitos crus, telefone com DDD (com e sem máscara), telefone cru com 55, e-mail.

Controles positivos sintéticos: **7/7** casaram (um por padrão).

| Padrão | Casamentos | Onde | Leitura |
|---|---|---|---|
| telefone | 5 | `Associacoes/Public/Cadastro.tsx:141` (placeholder do campo), `Associacoes/Services/CadastroPeloLink.php:100` (exemplo na mensagem de erro), `CadastroPeloLinkE1ContratoTest.php:46,161`, `e2e/vivafibro-e1-encantar.spec.ts:37` | número de exemplo ou de fixture, com final sequencial, ao lado de nome marcado como fictício |
| 11 dígitos crus | 3 | `CadastroPeloLinkE1ContratoTest.php:152,164`, `database/seeders/VisregEncantarE1Seeder.php:70` | os mesmos celulares de fixture sem máscara, no campo `celular`/`mobile`; não são CPF |
| CPF formatado | 0 | — | — |
| CNPJ (formatado e cru) | 0 | — | — |
| e-mail | 0 | — | — |

**PII real: 0.** Os 8 casamentos são dado sintético. Não conferi nomes contra a base do CRM (não tenho a lista); os nomes de pessoa nas linhas `+` que vi são os de fixture, marcados como fictícios.

## Fora da amostra, visto de passagem

- `Modules/Fisio/Resources/js/Pages/Fisio/Public/Portal.casos.md:78` diz que o UC-FPP-71 é coberto também pelo E2E; o E2E só tem E1-01 (UC-ACAD-01) e E1-06 (UC-FCF-07). Não é arquivo do lote e não entrou na conta.

## Veredito

**aprovado** — `itens_verificados` 84 · `erros_confirmados` 1 · `error_rate_pct` 1,19 (< 2) · `pii_hits` 0 · controles 7/7 · `amostra_pct` 35,29.

O R1 fica para o gerador corrigir; não editei o lote nem o ledger.