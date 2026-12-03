---
date: "2026-12-02"
topic: "Refutação GT-G5 r1 do lote do PR #11824 (Associações sem papel de rede, mensalidade, assembleias, Captação MROSC, Fisio UC-FER-22..25) — 173 itens, 3 erros, 1,73%, 0 PII; aprovado com 3 correções a fazer no PR"
authors: ["C"]
prs: [11824]
outcomes:
  - "173 itens verificados (amostra 100% das linhas alteradas dos 13 arquivos): 54 âncoras de caminho, 17 faixas de UC/teste, 8 IDs de ADR/US, 14 rotas, 66 afirmações de comportamento, 8 de integridade de formato, 6 SUPERFICIE gerados"
  - "3 erros confirmados: frontmatter YAML inválido em Associacoes/SCOPE.md:25 e Captacao/SCOPE.md:19 (item com 3 espaços); histórico da Associacoes/SPEC.md:288 com versão v1.3 repetida e fora de ordem"
  - "PII: 0 hits (CPF, CNPJ, telefone, e-mail, nome de paciente/cliente) nas 11.621 linhas adicionadas do diff inteiro; controle positivo 7/7"
related_adrs:
  - "0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464"
  - "0470-gestao-da-rede-financeiro-unico-mrosc-assembleias-projetos"
---

# Refutação GT-G5 · lote PR #11824 · rodada r1

## TL;DR

Veredito **aprovado** pela regra (3 erros em 173 itens = 1,73% < 2%; PII 0). Os 3 erros são de forma, não de fato: nenhuma afirmação sobre o código foi refutada. Os 3 precisam ser corrigidos no PR antes do merge (dois deles quebram o parse YAML estrito do SCOPE.md).

## Cabeçalho

| campo | valor |
|---|---|
| gerador | claude-opus-5-5, sessão session_01LzSPYmaa69KQBVj4o1bzct e subagente |
| refutador | claude-fable, subagente em sessão fresca, sem contexto do gerador; não abriu nenhuma evidência de refutação deste lote |
| base / head | origin/main 7344c0337a · HEAD ed419200ba (branch claude/lote-unico-associacao) |
| escopo | 13 arquivos de `git diff --name-only origin/main...HEAD -- memory/requisitos` |
| tipo / amostra | prosa · 100% dos arquivos e das linhas adicionadas (254 linhas); seed ed419200 (sem sorteio, amostra integral) |
| fonte de verdade | código do worktree em HEAD (rotas, controllers, serviços, migrations, testes, ADRs), não o texto do PR |

## Checklist do protocolo

- [x] Sessão fresca
- [x] Refutador de tier superior ao gerador (fable > opus)
- [x] Amostra 100% (prosa exige >= 30%)
- [x] Cada item conferido contra o código
- [x] Cada erro com arquivo:linha e evidência
- [x] Scan PII no diff inteiro, com controle positivo
- [x] error_rate calculado: 3/173 = 1,73%

## Erros confirmados (3)

1. `memory/requisitos/Associacoes/SCOPE.md:25` — o item `"MensalidadesController + GestaoDaAssociacaoController + Lembrete/ConfirmacaoAssembleia ..."` de `contains` começa com 3 espaços; os vizinhos usam 2. O frontmatter deixa de ser YAML válido: `js-yaml` devolve `bad indentation of a sequence entry (24:4)`. Em origin/main o mesmo arquivo parseia (17 itens). O parser caseiro do `catalog-graph.mjs` tolera (o componente está no `catalog.json`), mas `DriftAlertService` e `DetectDriftCommand` usam `Yaml::parse` do Symfony sobre este frontmatter. **Correção:** tirar 1 espaço.
2. `memory/requisitos/Captacao/SCOPE.md:19` — mesmo defeito no item `"DeclaracaoArt39 ..."`: `bad indentation of a sequence entry (18:4)`; em origin/main parseia (12 itens). **Correção:** tirar 1 espaço.
3. `memory/requisitos/Associacoes/SPEC.md:288` — linha nova do Histórico: `2026-12-02 · v1.3 — ADR 0470: US-ASSOC-024 e 025`. A v1.3 já existe (linha 289, 2026-12-01, lote A2), a linha ficou entre a v1.2 e a v1.3 e a versão do frontmatter é 2.0 (lote T2). A ADR 0470 D6 diz que veio depois da 0469, então a entrada é posterior à v2.0. **Correção:** mover para o fim como v2.1 e subir `version` para "2.1" (ou juntar na linha da v2.0).

O Symfony Yaml não foi executado (o worktree não tem `vendor/`); a quebra foi provada com o `js-yaml` do próprio repo.

## Itens verificados e veredito

### A. Âncoras de caminho (54 · 54 confirmadas)

Os 53 caminhos em crase das linhas adicionadas (Implementado em / Testado em / contains) existem em HEAD, e o link da ADR 0469 resolve. Inclui os 8 controllers, 6 serviços, 5 entidades, 4 migrations, 9 testes PHP e as telas `.tsx` citadas nas US-ASSOC-024/025/026 e US-CAPT-009. Os 58 links de código dos SUPERFICIE também resolvem, mas não entram na conta (são cobertos pelo item G).

### B. Faixas de UC e testes (17 · 17 confirmadas)

| afirmação | evidência |
|---|---|
| AssociacoesEmpresasContratoTest = UC-ASSOCE-00..07 | 8 IDs no teste e no Empresas.casos.md |
| AgregadoDaPlataformaContratoTest = UC-PAINEL-06..09 | 4 IDs no teste e no Painel.casos.md |
| AssociacoesPortalMembroContratoTest (UC-AMB-04/05) | IDs presentes |
| AssociacoesAcessoContratoTest cobre a US-ASSOC-026 | teste `US-ASSOC-026 · a permissão não existe mais`, linha 96 |
| AssociacoesMensalidadeContratoTest = UC-ASSOCI-11..18 | 8 IDs |
| AssociacoesGestaoTelasContratoTest = UC-ASSOCM-00..06, UC-ASSOCL-00..02, UC-ASSOCD-00..04, UC-ASSOCG-09..10 | 4 faixas exatas |
| AssociacoesAssembleiasContratoTest = UC-ASSOCG-00..08 | 9 IDs |
| Associadas.casos.md (UC-ASSOCI-00..08) | IDs presentes |
| CaptacaoGestaoProjetoContratoTest = UC-CAPTP-10..11, UC-CAPTF-06, UC-CAPTG-00..10 | 3 faixas exatas |
| UC-FER-22 em TranscricaoNormalizacaoTest, FisioTranscricaoDocumentoTest e teste JS | 3 arquivos citam |
| UC-FER-23 em TranscricaoNormalizacaoTest e FisioTranscricaoDocumentoTest | citam |
| UC-FER-24 no teste JS | cita |
| UC-FER-25 em FisioTranscricaoDocumentoTest e no teste JS | citam |

### C. IDs de ADR e US (8 · 8 confirmados)

ADR 0469 e ADR 0470 existem; 0470 tem D0, D1a (opção (a)) e D6; 0469 tem D1 a D7. US-ASSOC-024, 025, 026 e US-CAPT-009 são novas e únicas (não existem em origin/main).

### D. Rotas (14 · 14 confirmadas)

`/associacoes` (PainelController::index), `/associacoes/plataforma`, `/associacoes/empresas`, `/associacoes/assembleias` (indexDaEmpresa, sem id), `/associacoes/mensalidades`, `mensalidades/lote`, `mensalidades/exportar` (CSV), `mensalidades/lembretes`, `/associacoes/documentos`, `{id}/mensalidade-regra`, portal `assembleias/{assembleia}/confirmar`, `/captacao/projetos/{id}`, `projetos/{id}/etapas/ordem` e `.../concluir`, `projetos/{id}/declaracao-art39.pdf`.

### E. Comportamento (66 · 66 confirmados)

Associações, lote T2 (22): `associacoes.rede` só sobra em comentário e há teste que proíbe; `aderir`/`gerarCodigo` e a rota não existem; `visivel_rede` saiu da config e o aceite antigo fica na tabela (teste do portal); `plataforma()` faz `abort_unless(vePlataforma, 403)`; `vePlataforma` = superadmin fora da empresa de associação; tela de empresas também 403; `index()` redireciona o superadmin; `AgregadoDaPlataforma::TABELAS` = assoc_associacoes, assoc_associadas, lc_planos; nenhuma coluna de nome de pessoa na saída; módulos pela assinatura (ModuleUtil); plano associacao/premium (`DossieController::PLANOS`); `suporte_plataforma` gravado por `AcessoDaPlataforma::marcar` nos registros de LinhaCuidado, Medicina e Psicologia; sidebar key `rede` com label ASSOCIAÇÃO; `associacoes:demo-rede` cria plataforma + 2 associações e recusa em produção; `kpis` com planos, premium e pendências; `porAssociacao` delega ao agregado e sai na prop `associadasPorAssociacao`; regra de alcance do `AssociacoesAcesso` como descrita; `Inertia::defer`; `associacoes.prazo_ata_diretoria_dias`; só `VinculoDaAssociacao` grava `empresa_id`; lane `verticais-pest` cobre `Modules/Associacoes/**`.

Mensalidade e assembleias (21): plano "Mensalidade <associação>"; porta `CriaTituloAReceber`; origem `recurring:<fatura>`; lança com a flag `recurringbilling.titulo_no_financeiro` desligada; valor e dia na ficha; "marcar como pago" baixa no Financeiro; "suspender" pausa a assinatura; lembretes só gravam config (`envio_ligado => false`, a tela avisa); sem link PIX (TODO no portal); página da associada com abas; tabelas assoc_assembleias, assoc_assembleia_presencas, assoc_assembleia_confirmacoes e assoc_lembretes; tipos ordinária/extraordinária; realizada/cancelada; ata DomPDF guardada como `ata_assembleia`; quórum presentes/ativas e sugestão metade + 1; lista da empresa sem id; nome reservado só na empresa legada; "Vou participar" no portal; deliberações por item; módulos RecurringBilling e Financeiro existem.

Captação (10): `chamamento_mrosc` em `Projeto::TIPOS` e `Fonte::TIPOS`; instrumento `required_if` com 3 valores; `numero_termo`; tabelas captacao_projeto_etapas e captacao_projeto_exigencias; responsável é contato; documento da exigência no Arquivos (`arquivo_id`); `DIAS_URGENTE = 7`; lista com progresso e próximo prazo; `DeclaracaoArt39` em DomPDF citando a Lei 13.019/2014; `CaptacaoHeader` em Fontes, Emendas, Aportes e Prestação.

Fisio (13): `TranscricaoDocumentos::VAZIOS`; medicamento com nome vazio sai da lista; `semNulo.ts` na tela; `data()` aceita AAAA-MM-DD, dd/mm/aaaa, com hora e com " - hh:mm:ss", e `checkdate` devolve null para dia inexistente; instruções do agente citam Emissão, Data, cabeçalho, assinatura e rodapé; dose e frequência definidas com exemplo; "N receitas para conferir" ou "documentos"; "Conferir a primeira"; "Conferir transcrição da receita" com miniatura e "Abrir em outra aba"; uma aberta por vez (teste JS); menu com "Encerrar hoje" e "Tirar da lista…"; origem "Conferido" ou "Lançado pela clínica/paciente (não conferido)"; `conferido` booleano junto de `conferido_por`.

### F. Integridade de formato (8 · 5 confirmados, 3 refutados)

Frontmatter YAML dos 7 arquivos escritos à mão: 5 parseiam; os 2 SCOPE.md não (erros 1 e 2). Coerência versão × Histórico da Associacoes/SPEC.md: refutada (erro 3). Todos os 13 arquivos em UTF-8 sem BOM e LF.

### G. SUPERFICIE gerados (6 · 6 confirmados)

`node scripts/governance/module-surface.mjs --all --check` saiu com rc 0: Associacoes, Captacao, Fisio, LinhaCuidado, VozDoCliente e _Geral sem drift.

## PII

Scan nas 11.621 linhas adicionadas de `git diff -U0 origin/main...HEAD` (diff inteiro, não só os 13 arquivos). Padrões: CPF formatado e 11 dígitos crus, CNPJ formatado e 14 dígitos crus, telefone, +55, e-mail, CEP, RG. Controle positivo 7/7.

- 3 casamentos de "11 dígitos crus" em `AgregadoDaPlataformaContratoTest.php`: celulares sintéticos de fixture (dígitos em pares repetidos), não são dado real. Não contam.
- 1 casamento de e-mail em `docker/ci-runner-leve/README.md`: nome de unidade systemd. Não conta.
- Nomes próprios em strings de teste, comandos, casos e ADRs: só fixtures genéricas ("Associada Agregado Um", "Presidente Fixture", "Paciente Teste Demo"). Nenhum nome de paciente, associada ou cliente.
- CNPJ: nenhum valor adicionado.

**Hits: 0.**

Critério registrado: conta dado de pessoa (CPF, telefone, e-mail pessoal, nome de paciente/associada/cliente). Não conta CNPJ ou nome de entidade pública registrada, fixture sintética, nem a sigla ou o primeiro nome de membro do time no campo `owner` e em citação de decisão. Sobre este último ponto há divergência com a r1 do PR #11692, que contou `owner` com o primeiro nome do dono como PII. Aqui não contei: o mesmo valor aparece 978 vezes em origin/main (requisitos, charters e casos), é o identificador público do mantenedor do repositório e o §3 do protocolo lista CPF, CNPJ, cliente do CRM, telefone e e-mail de cliente. Se [W] quiser manter o critério da r1 do #11692, são 17 linhas adicionadas neste PR (1 dentro do lote: `Associacoes/SPEC.md:104`; 12 de `owner` em charters e casos novos; 1 de texto em charter do LinhaCuidado; 2 na ADR 0470; 1 na URL do repo) e o veredito vira reprovado.

## Observações não contadas como erro

- `Captacao/SPEC.md`: a US-CAPT-009 entrou como done sem subir a versão (segue 1.5) nem linha no Histórico; todas as entregas anteriores subiram. Omissão, não afirmação falsa. Se contasse, a taxa seria 4/173 = 2,31%.
- US-ASSOC-024, US-ASSOC-025 e US-CAPT-009 estão `status: done` sem `done_at`; as US done anteriores da Associacoes/SPEC.md e a US-ASSOC-026 têm.
- `Paciente.charter.md` e `Assembleias.casos.md` (fora dos 13 arquivos) ainda citam o aceite `visivel_rede` como se abrisse o nome; o código não usa mais.
- BRIEFING cita "(16h53)" e o Fisio cita "usabilidade 5,5": falas do dono, não verificáveis no código.

## Veredito

**aprovado** — 3 erros em 173 itens (1,73% < 2%), PII 0. Corrigir os 3 erros no PR antes do merge.

```json
{
  "pr": 11824,
  "lote_id": "gt-g5-lote-11824",
  "rodada": "r1",
  "head": "ed419200ba",
  "itens_verificados": 173,
  "erros_confirmados": 3,
  "error_rate_pct": 1.73,
  "pii_hits": 0,
  "controle_positivo_pii": "7/7",
  "module_surface_check_rc": 0,
  "veredito": "aprovado"
}
```
