---
date: "2026-12-03"
topic: "Refutação adversarial GT-G5 rodada r1 do lote do PR #11852 (PR E1 VivaFibro): amostra 6 de 17 arquivos de prosa (35,29%), 52 itens verificados, 2 refutados (3,85%), PII 0 — reprovado"
authors: ["C"]
prs: [11852]
outcomes:
  - "Amostra de 6 dos 17 arquivos de prosa (seed d33445ae): 52 itens verificados contra o código; as 50 afirmações sobre código, rota, tabela, teste, UC e ADR foram confirmadas"
  - "2 refutados, ambos de índice do SPEC: US-NP-012 e US-SS-010 entraram no corpo sem atualizar us_count e us_list do frontmatter (e a US-NP-012 ficou sob a seção Histórico); error_rate 3,85% — lote reprovado"
  - "Scan PII em 6086 linhas adicionadas do PR inteiro: 0 hit real; 8 casamentos brutos, todos telefone de fixture ou placeholder; controles positivos 7/7"
---

# Refutação GT-G5 · lote do PR #11852 · rodada r1

## TL;DR

Lote **reprovado** nesta rodada: 2 erros em 52 itens (3,85%, o corte é < 2%). Os dois erros são do mesmo tipo e de conserto curto: a US nova foi colada no fim do SPEC sem entrar no índice do frontmatter (`us_count`, `us_list`). Tudo o que o lote afirma sobre o código — caminhos, classes, rotas, tabelas, testes, UCs e ADRs — confere. PII: 0.

## Cabeçalho

| Campo | Valor |
|---|---|
| PR | #11852 (`claude/vivafibro-e1-encantar`) |
| HEAD | `d33445aef31de781acdb1246089032ae529ec7c3` |
| Base | `origin/main` = `bedbfbe96c698b4750d97c28beb58a096aac019d` (diff `origin/main...HEAD`) |
| Sessão | fresca, sem contexto do gerador; nenhum `memory/sessions/*refutacao*` foi aberto |
| Refutador | Fable 5.2 (`claude-fable-5-2`), Anthropic |
| Protocolo | `memory/requisitos/Governance/PROTOCOLO-REFUTADOR-BACKFILL.md` §1–§6 · tipo do lote `prosa` |

## Checklist do §3

- [x] Sessão fresca (sem nenhum contexto do gerador)
- [x] Modelo de tier superior ou igual ao teto (fable) — o modelo do gerador não foi informado a esta sessão; quem registra a entry confere
- [x] Amostra: ≥30% prosa — 6 de 17 arquivos (35,29%), seed declarada
- [x] Cada item verificado contra o código real do worktree no HEAD do PR (o código do PR E1 ainda não está em `origin/main`; o que já existe em main foi conferido lá também)
- [x] Cada REFUTADO anotado com evidência (caminho + linha + porquê)
- [x] Scan PII no diff do PR inteiro — hits reais = 0, controles 7/7
- [ ] `error_rate_pct` < 2 — **não**: 3,85
- [ ] Entry no ledger — **não escrita** por instrução de quem chamou esta rodada

## Amostra

- **Seed:** `d33445ae` (8 primeiros caracteres de `git rev-parse HEAD`).
- **Universo:** `git diff --name-only origin/main...HEAD -- memory/requisitos` = 25 arquivos; fora os 8 gerados por script (`SUPERFICIE.md` ×5, `_STATUS-GENERATED.md` ×2 e `_BACKLOG-GENERATED.md`) sobram **17** de prosa.
- **Método:** para cada caminho, `sha256("<seed>:<caminho>")` em hexadecimal; ordem crescente do hash; os 6 primeiros (teto de 30% de 17 = 6).
- **Sorteados (hash, 16 primeiros caracteres):**

| # | Hash | Arquivo | Linhas `+` |
|---|---|---|---:|
| 1 | `0c0b39a1dcf38389` | `memory/requisitos/Jana/ARCHITECTURE.md` | 4 |
| 2 | `1b69ec01cdf7dc6f` | `memory/requisitos/NucleoPaciente/SCOPE.md` | 5 |
| 3 | `36c67f7bdc2a51d2` | `memory/requisitos/NucleoPaciente/SPEC.md` | 14 |
| 4 | `4b510941d1a565f4` | `memory/requisitos/Captacao/SCOPE.md` | 6 |
| 5 | `6857fdd6e6778d26` | `memory/requisitos/LinhaCuidado/SCOPE.md` | 1 |
| 6 | `71eed74dbed773f7` | `memory/requisitos/ServicoSocial/SPEC.md` | 13 |

Não sorteados: `ServicoSocial/BRIEFING`, `Captacao/BRIEFING`, `Associacoes/SPEC`, `Associacoes/BRIEFING`, `NucleoPaciente/BRIEFING`, `Associacoes/SCOPE`, `Fisio/SCOPE`, `Fisio/BRIEFING`, `Captacao/SPEC`, `ServicoSocial/SCOPE`, `Fisio/SPEC`.

## Itens

Totais: **52 verificados · 50 confirmados · 2 refutados**.

### 1. `Jana/ARCHITECTURE.md` — 5 itens, 0 refutados

| Item | Veredito | Evidência |
|---|---|---|
| Diagrama: "23 agentes PHP" | CONFIRMADO | `git ls-files 'Modules/*/Ai/Agents/*Agent.php'` = 23 (eram 22 em `origin/main`) |
| Inventário: 23 agentes com `implements Agent` | CONFIRMADO | os 23 arquivos declaram `implements … Agent`; o novo em `Modules/ServicoSocial/Ai/Agents/RascunhoDaSecaoAgent.php:21` |
| Módulos com agentes: 6 | CONFIRMADO | Crm, Fisio, Forja, Jana, ServicoSocial, Whatsapp |
| Linha `ServicoSocial · 1 · RascunhoDaSecaoAgent` e o link | CONFIRMADO | arquivo existe e é versionado |
| Coerência com o resto da tabela (soma 3+2+1+15+1+1 = 23; "sem referência de produção = 0") | CONFIRMADO | o agente novo é usado fora de `Tests/` em `Modules/ServicoSocial/Services/RascunhoDaJana.php:54` e `:74` |

### 2. `NucleoPaciente/SCOPE.md` — 3 itens, 0 refutados

| Item | Veredito | Evidência |
|---|---|---|
| "E1 · Encantar e vender (ADR 0478 · PR E1)" | CONFIRMADO | `memory/decisions/0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada.md:32` — título "(PR E1 · Encantar e vender)", `number: 478` |
| "a US do PR E1 deste módulo … no SPEC" | CONFIRMADO | `NucleoPaciente/SPEC.md:255` (US-NP-012) |
| "Fora: preço digitado, IA que conclua ou assine, dado real nos testes" | CONFIRMADO | o módulo não tem preço nem agente; `FisioJornadaE1ContratoTest.php:272–273` usa nomes fictícios. Ressalva: a frase "a IA só no rascunho" é texto-padrão do PR e não se aplica a este módulo (não há IA no NucleoPaciente) |

### 3. `NucleoPaciente/SPEC.md` — 14 itens, 1 refutado

| Item | Veredito | Evidência |
|---|---|---|
| US-NP-012 registrada como US do SPEC (número e índice) | **REFUTADO** | ver "Refutados" R1 |
| `Modules/NucleoPaciente/Support/ProntuarioPortatil.php` | CONFIRMADO | existe; `exportar` `:41`, `importar` `:100` |
| `Modules/NucleoPaciente/Contracts/FonteDeAutoria.php` | CONFIRMADO | interface `:14`, método `autoria` `:20` |
| `Modules/NucleoPaciente/Entities/Importacao.php` | CONFIRMADO | `$table = 'np_importacoes'` `:31`; não altera nem apaga `:41–42` |
| `…/Migrations/2026_12_03_100001_create_np_importacoes.php` | CONFIRMADO | cria `np_importacoes` `:18`; gatilhos contra UPDATE/DELETE `:36–40` |
| `Modules/Fisio/Services/Fhir/AutoriaFhir.php` | CONFIRMADO | `implements FonteDeAutoria` `:20` |
| Testado em `Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php` | CONFIRMADO | existe (306 linhas) |
| (UC-FPO-01..05) no teste citado | CONFIRMADO | nomes dos testes em `:240` (UC-FPO-01, 02, 03) e `:265` (UC-FPO-04, 05) |
| Metadados: p0 · done · fase Encantar e vender · ADR 0478 | CONFIRMADO | ADR existe; o código cita "E1-09 · ADR 0478" (`ProntuarioPortatil.php:17`). Ressalva: a seção Decisão da ADR 0478 (itens 1–6) não tem cláusula sobre o prontuário portátil; a ADR só o alcança pela lista E1-01..E1-10 e pelo teste citado em Consequências |
| Título: exportar e importar FHIR e PDF com autoria e assinatura | CONFIRMADO | rotas exercitadas no teste `:246` (`exportar.json`), `:257` (`exportar.pdf`), `:276` (`importar`); PDF em `Modules/Fisio/Http/Controllers/ProntuarioPortatilController.php:77` |
| Objetivo: exporta o bundle com `Provenance` e assinatura por recurso (contrato `FonteDeAutoria`) | CONFIRMADO | `ProntuarioPortatil.php:48–65` — um `Provenance` com `signature` por registro assinado |
| Objetivo: importa FHIR/PDF em `np_importacoes`, guardado como chegou | CONFIRMADO | `ProntuarioPortatil.php:105–128` e `:139–142`; o teste confere o sha256 do que baixa (`:288–289`) |
| DoD: auditoria `importacao` em `np_auditoria`, sem conteúdo clínico | CONFIRMADO | `ProntuarioPortatil.php:129–133` (só formato, sha256 e contagem); evento na lista em `Entities/Auditoria.php:36` |
| DoD: tela `Fisio/Prontuario/Portabilidade` (UC-FPO-01..05) | CONFIRMADO | `Modules/Fisio/Resources/js/Pages/Fisio/Prontuario/Portabilidade.tsx`; `Portabilidade.casos.md:23–27`; render em `ProntuarioPortatilController.php:48` |

### 4. `Captacao/SCOPE.md` — 6 itens, 0 refutados

| Item | Veredito | Evidência |
|---|---|---|
| `RubricaTecnologiaController` no módulo | CONFIRMADO | `Modules/Captacao/Http/Controllers/RubricaTecnologiaController.php:21` |
| Rubrica pela tabela de preços aprovada | CONFIRMADO | `Modules/Captacao/Services/RubricaDeTecnologia.php:50–72` (`TabelaDePrecosAprovada::mensal`) |
| Proposta em PDF | CONFIRMADO | rota `Modules/Captacao/Routes/web.php:95`; DomPDF em `RubricaDeTecnologia.php:99–123` |
| "E1-08 · ADR 0478" | CONFIRMADO | ADR 0478, Decisão item 6; docblock do controller `:18` |
| "a US do PR E1 deste módulo … no SPEC" | CONFIRMADO | US-CAPT-010 em `Captacao/SPEC.md:172` |
| "Fora: preço digitado" | CONFIRMADO | o controller só valida `plano` e `meses` (`:29`, `:42`) |

### 5. `LinhaCuidado/SCOPE.md` — 3 itens, 0 refutados

| Item | Veredito | Evidência |
|---|---|---|
| `DossieController` no LinhaCuidado | CONFIRMADO | `Modules/LinhaCuidado/Http/Controllers/DossieController.php:22` (já existe em `origin/main`) |
| Rota `/linha-cuidado/pacientes/{id}` | CONFIRMADO | `Modules/LinhaCuidado/Routes/web.php:52`, dentro do grupo `prefix('linha-cuidado')` |
| ADR 0471 | CONFIRMADO | `memory/decisions/0471-dossie-do-paciente-no-linhacuidado-emenda-0466.md` — o título traz o mesmo caminho |

### 6. `ServicoSocial/SPEC.md` — 21 itens, 1 refutado

| Item | Veredito | Evidência |
|---|---|---|
| US-SS-010 registrada como US do SPEC (número e índice) | **REFUTADO** | ver "Refutados" R2 |
| `Modules/ServicoSocial/Services/RascunhoDaJana.php` | CONFIRMADO | existe (217 linhas) |
| `Modules/ServicoSocial/Services/LinguagemDoRascunho.php` | CONFIRMADO | existe; `limpar` `:28` |
| `Modules/ServicoSocial/Services/EstadoDoLaudo.php` | CONFIRMADO | existe; `de()` `:34` |
| `Modules/ServicoSocial/Ai/Agents/RascunhoDaSecaoAgent.php` | CONFIRMADO | existe; classe `:21` |
| `Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php` | CONFIRMADO | existe; ligado ao evento em `Providers/ServicoSocialServiceProvider.php:18` |
| `Modules/ServicoSocial/Http/Controllers/RascunhoJanaController.php` | CONFIRMADO | existe; rotas em `Modules/ServicoSocial/Routes/web.php:53–56` |
| `resources/js/Pages/ServicoSocial/_components/RascunhoDaJana.tsx` | CONFIRMADO | existe; importado em `Laudo.tsx:28` |
| `resources/js/Pages/ServicoSocial/_components/EstadoDoLaudoConjunto.tsx` | CONFIRMADO | existe; usado em `Laudo.tsx:226` |
| Testado em `Modules/ServicoSocial/Tests/Feature/LaudoQueSeMontaE1ContratoTest.php` | CONFIRMADO | existe (230 linhas) |
| (UC-SSL-07..11) no teste citado | CONFIRMADO | nomes dos testes em `:93` (07), `:109` (08), `:122` (09), `:160` (10 e 11) |
| Metadados: p0 · done · ADR 0478 | CONFIRMADO | ADR 0478, Decisão itens 1, 2 e 4 |
| Objetivo: a Jana escreve o rascunho da seção com o que já foi registrado | CONFIRMADO | `RascunhoDaJana.php:59–92` e `:160–187` (resumo do módulo, escalas, linha do tempo) |
| Objetivo: o texto fica marcado até o profissional revisar | CONFIRMADO | situação `em_revisao` em `RascunhoDaJana.php:102`; sai em `revisei()` `:110–118` |
| Objetivo: a equipe vê o estado de cada seção | CONFIRMADO | `EstadoDoLaudo.php:38–50` |
| Objetivo: quando a última assina, o paciente recebe "seu laudo ficou pronto" | CONFIRMADO | `LaudoConjunto.php:251` dispara depois do commit; texto em `AvisarLaudoPronto.php:25` |
| DoD E1-04: rascunho só com a autorização `rascunho_ia` | CONFIRMADO | `RascunhoDaJana.php:33` e `:65–67`; finalidade em `Modules/Fisio/Config/config.php:94` |
| DoD E1-04: sem "diagnóstico" nem cura ("escore calculado") | CONFIRMADO | `LinguagemDoRascunho.php:17–23` e `:35` |
| DoD E1-04: seção com texto da Jana não assina antes do "Revisei" | CONFIRMADO | `LaudoConjunto.php:131–132`; botão "Revisei" em `RascunhoDaJana.tsx:61` |
| DoD E1-05: faixa "Onde o laudo está" | CONFIRMADO | `EstadoDoLaudoConjunto.tsx:27` |
| DoD E1-05: aviso único pelo `AvisaClienteWhatsapp` | CONFIRMADO | `AvisarLaudoPronto.php:32`, `:39` e `:45`; `laudo_id` único na migration `2026_12_03_100001_create_ss_rascunhos_ia_e_avisos.php:44`; o teste conta 1 aviso (`:215`) |

## Refutados

### R1 · `memory/requisitos/NucleoPaciente/SPEC.md` — US-NP-012 fora do índice e sob "Histórico"

- **Onde:** linha 255 (`### US-NP-012 …`), contra as linhas 13–25 do frontmatter do mesmo arquivo.
- **Porquê:** o frontmatter (`anchor_format: "v1"`) continua com `us_count: 11` e `us_list` de US-NP-001 a US-NP-011, mas o corpo passou a ter 12 títulos `### US-NP-`. Em `origin/main` os dois batiam (11 e 11); o diff do PR tem um único bloco (`@@ -253 +253,15`) e não toca o frontmatter. Além disso a US foi colada depois da última linha de "## Histórico" (linha 243), fora de "## 1. User stories" (linha 42), e o Histórico não ganhou a linha da US-NP-012. Quem lê o índice conclui que a US não existe.
- **Correção sugerida:** mover o bloco da US-NP-012 para o fim de "## 1. User stories" (depois da US-NP-011, antes de "## 2. Fora desta especificação"); no frontmatter, `us_count: 12` e `- US-NP-012` em `us_list`; acrescentar `0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada` em `related_adrs`; subir `version` e pôr a linha da US-NP-012 no Histórico.

### R2 · `memory/requisitos/ServicoSocial/SPEC.md` — US-SS-010 fora do índice

- **Onde:** linha 170 (`### US-SS-010 …`), contra as linhas 12–22 do frontmatter do mesmo arquivo.
- **Porquê:** o frontmatter continua com `us_count: 9` e `us_list` de US-SS-001 a US-SS-009, mas o corpo passou a ter 10 títulos `### US-SS-`. Em `origin/main` batiam; o PR não toca o frontmatter (`last_updated` segue "2026-12-01", `related_adrs` sem a 0478). A US, marcada P0 e `done`, ficou sob "## 2. User stories — Premium" (linha 121), seção das P2.
- **Correção sugerida:** `us_count: 10` e `- US-SS-010` em `us_list`; `last_updated: "2026-12-03"`, subir `version` e incluir a ADR 0478 em `related_adrs`; mover a US para uma seção própria (por exemplo "## 3. User stories — E1 · Encantar e vender") ou para a do MVP, fora de "Premium".

### Fora da amostra (não contado na taxa)

O mesmo padrão de colar a US no fim do arquivo aparece nos SPECs não sorteados: `Captacao/SPEC.md` (US-CAPT-010 na linha 172, sob "## Referências") e `Associacoes/SPEC.md` (US-ASSOC-028 na linha 388, sob "## Referências"). Esses dois não têm `us_count`. O protocolo §2.6 manda corrigir e reverificar o lote inteiro, não só os dois itens.

## Scan PII

- **Alvo:** todas as linhas `+` de `git diff origin/main...HEAD -U0` — 6086 linhas, 127 arquivos.
- **Padrões:** CPF formatado; 11 dígitos crus; CNPJ formatado; 14 dígitos crus; telefone com DDD; telefone com +55; e-mail.
- **Controles positivos:** 7/7 strings sintéticas casaram (uma por padrão). Controle negativo (texto sem PII): 0.
- **Casamentos brutos:** 8 — 5 em "telefone com DDD" e 3 em "11 dígitos crus". Triagem linha a linha: todos são celular de mentira (finais sequenciais ou `99999-0000`), ao lado de nomes marcados como fictícios ou de fixture: placeholder e mensagem de erro (`Associacoes/Public/Cadastro.tsx:141`, `Associacoes/Services/CadastroPeloLink.php:100`), teste (`CadastroPeloLinkE1ContratoTest.php:46`, `:152`, `:161`, `:164`), seeder de teste visual (`database/seeders/VisregEncantarE1Seeder.php:70`) e E2E (`e2e/vivafibro-e1-encantar.spec.ts:37`).
- **Hits reais:** **0** — nenhum CPF, CNPJ ou e-mail; nenhum casamento em `memory/`. Nomes de pessoa nas linhas adicionadas: só os de fixture ("Fictícia", "Fixture", "E2E").
- **Limite:** não tive lista de clientes do CRM para cruzar nomes; a conferência de nomes foi por leitura das linhas com `name`/`nome`.

## Veredito

**REPROVADO** — `error_rate_pct` = 2 / 52 × 100 = **3,85** (corte: < 2); `pii_hits` = 0.

Os dois erros são de índice do SPEC, não de afirmação falsa sobre o código: as 50 afirmações sobre código foram confirmadas. Corrigidos R1 e R2 (e o padrão nos SPECs fora da amostra), a próxima rodada reverifica o lote todo.

```json
{
  "pr": 11852,
  "rodada": 1,
  "head": "d33445aef31de781acdb1246089032ae529ec7c3",
  "base": "origin/main",
  "tipo": "prosa",
  "refutador": "claude-fable-5-2",
  "sessao_fresca": true,
  "seed": "d33445ae",
  "arquivos_lote": 17,
  "arquivos_amostrados": 6,
  "amostra_pct": 35.29,
  "itens_verificados": 52,
  "erros_confirmados": 2,
  "error_rate_pct": 3.85,
  "pii_scan": true,
  "pii_controles_positivos": "7/7",
  "pii_hits": 0,
  "veredito": "reprovado"
}
```