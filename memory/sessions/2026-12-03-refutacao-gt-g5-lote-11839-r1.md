---
date: "2026-12-03"
topic: "Refutação GT-G5 r1 do lote do PR #11839 (VivaFibro C1 — vender sozinho) — 91 itens, 1 erro, 1,1%, 0 PII; aprovado com 1 correção feita no PR"
authors: ["C"]
prs: [11839]
outcomes:
  - "91 itens verificados (100% das linhas adicionadas com afirmação checável nos 15 arquivos de memory/requisitos)"
  - "1 erro confirmado (parcial): Associacoes/SPEC.md US-ASSOC-033 dizia só leitura = 403 com aviso; visita Inertia recebe redirect back 303 com aviso no flash"
  - "PII: 0 hits (CPF, CNPJ, telefone, e-mail, nome de cliente/paciente) nas linhas +/- do diff"
---

# Refutação GT-G5 · lote PR #11839 · rodada r1

## TL;DR

Veredito **aprovado** pela regra (1 erro em 91 itens = 1,1% < 2%; PII 0). O único erro é parcial e foi corrigido no próprio PR: US-ASSOC-033 agora diz "403 com aviso; em visita Inertia, volta à tela com o aviso".

## Cabeçalho

| campo | valor |
|---|---|
| gerador | claude-opus-5-5 (commits 6cfa30ba99 e 2b9fdfee29) |
| refutador | claude-fable-5-2, subagente em sessão fresca, sem contexto do gerador, só leitura |
| base / head | origin/main ce2c8ea1de · HEAD 2b9fdfee29 (branch claude/vivafibro-c1-venda) |
| escopo | 15 arquivos de `git diff origin/main...HEAD -- memory/requisitos` (+200/-16) |
| tipo / amostra | prosa · 100% das linhas com afirmação checável; sem sorteio (amostra integral) |
| fonte de verdade | código da branch e origin/main (git show/grep/ls-tree) e `gh run list`, não o texto do PR |

## Refutado (1)

1. `Associacoes/SPEC.md` US-ASSOC-033: "(403 com aviso)". `app/Http/Middleware/SomenteLeituraSemAssinatura.php` devolve 403 só para requisição não-Inertia; visita Inertia recebe `redirect()->back(303)` com o aviso no flash. Confirmado pelo teste `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php:586` (403 JSON) e `:589` (`assertRedirect('/associacoes')` + `status.msg`). Corrigido no PR.

## Confirmados (amostra)

- Os 9 paths de "Implementado em/Testado em" existem na branch (CadastroVivaFibro.php, CobrancaVivaFibro.php, Listeners/EmitirNfseDaMensalidadeVivaFibro.php, SomenteLeituraSemAssinatura.php, CadastroVivaFibro.tsx, VivaFibroVendaContratoTest.php, DadoClinicoCifradoContratoTest.php, AcessoDaPlataformaContratoTest.php, e2e/vivafibro-cadastro.spec.ts).
- `vivafibro:ciclo` 02:30: `Modules/Associacoes/Console/VivaFibroCicloCommand.php:20` + `Providers/AssociacoesServiceProvider.php:41` (`dailyAt('02:30')`, só env live); `CobrancaVivaFibro::virarCiclo` em `Services/CobrancaVivaFibro.php:232`.
- Rotas `/cadastro/vivafibro` (`routes/web.php:583/586`), `juridico.autorizacoes.revogar` (`Modules/Juridico/Routes/web.php:58-62`), `/sign-in-as-user/{id}` (`routes/web.php:650`), `/suporte/log` (`routes/web.php:1486-1493`).
- Superadmin C1-10: `ManageUserController::signInAsUser` registra impersonação só para outra empresa; `SupportAuditService::ACTION_ACESSOU_COMO`.
- Cifra por módulo nos 8 BRIEFINGs bate com `app/Support/Clinico/CamposCifrados.php` e com os casts dos Models; `clinico:cifrar-legado {--aplicar}` em `app/Console/Commands/Clinico/CifrarLegadoCommand.php:24`.
- Preços só em `config/vivafibro.php`; grep dos valores fora do config = 0 hits.
- SUPERFICIE: contagens conferem com `git ls-tree` (Controllers 23, Services 35, Listeners 1, Console 7, Migrations 15, Tests/Feature 21).
- RUNBOOK backup: `app/Console/Kernel.php:38-39`, `config/backup.php`, `APP_PREVIOUS_KEYS` em `config/app.php:139-145`, `CifradoEmRepouso::abrir/pareceCifrado`.
- AUDITORIA: correção "§5, DR-05" confere (linha 202).
- RUNBOOK smoke: `smoke.mjs:60/69`, `UsuarioTesteCommand.php:26/35`, 14 rotas com `clientes` em `routes.json`; estatística 173/22/5 de 200 reproduzida via `gh run list`.
- C1-01..C1-12 aparecem em nomes de teste.

## Não verificável por código (fora da contagem)

- Que as 173 falhas do smoke foram todas no login (contagens conferidas, logs não lidos).
- Itens de infraestrutura de [W] (Vaultwarden, CT 100); o RUNBOOK declara `validado_ponta_a_ponta: false`.

## Observações (fora da contagem)

- RUNBOOK backup §3 usa `unzip -p` sem senha; `config/backup.php:148` aceita `BACKUP_ARCHIVE_PASSWORD`. Se estiver setada em produção, o passo 2 falha.
- SCOPE/BRIEFING citam `vivafibro:ciclo (02:30)` sem dizer que só agenda em env `live`.

## PII

Scan nas linhas +/- do diff: CPF 0, 11 dígitos crus 0, CNPJ 0, 14 dígitos crus 0, e-mail 0, telefone 0. Nomes: só o owner do repo, a empresa vendedora e o usuário de teste `smoke.ci`.