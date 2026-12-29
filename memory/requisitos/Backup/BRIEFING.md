---
id: requisitos-backup-briefing
module: Backup
status: parcial
status_nota: "tela React no ar, Blade removido (Onda 5)"
updated_at: "2026-12-22"
owner: W
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0062-separacao-runtime-hostinger-ct100
---

# BRIEFING — `Backup`

> **Função única:** resumo executivo e índice. Aponta para os donos; não recopia o que eles dizem.
> **Contrato:** `scripts/memory-schemas/briefing.schema.json`.

## O que é

A tela `/backup` do UltimatePOS legado: listar, gerar, baixar e excluir os dumps do banco, sem
abrir terminal. **Não** é um `Modules/<X>` — vive no núcleo (`app/Http/Controllers/BackUpController.php`),
e por isso não tem `SCOPE.md`/`SUPERFICIE.md`/`topicos/`.

## Estado atual

Migração Blade → Inertia em ondas, concluída na tela: `/backup` serve só React desde 2026-12-22.

| Onda | Entrega | Estado |
|---|---|---|
| 0 | decisões de [W] + o que a leitura do `main` mediu | mergeada |
| 1 | segurança do legado: travessia de caminho, `catch` morto, exclusão do último backup, `store()` ausente | mergeada |
| 2 | `backup:run` sai da requisição — job na fila `backups` + worker próprio no `Kernel` | mergeada |
| 3 | render Inertia atrás de flag + trio da tela | mergeada |
| 4-5 | contrato de tela no CI · decommission do Blade | concluída: Blade, flag e env removidos; excluir é `DELETE` e gerar é `POST` (2026-12-22) |

Estado por PR e verdade do momento: `gh pr list --search "backup in:title"`.

## Portas canônicas

- **Receita da tela:** [`RUNBOOK-index.md`](RUNBOOK-index.md) — fluxo, estados, rotas, smoke, diagnóstico
- **Decisões + medições:** [`DECISOES-ONDA-0.md`](DECISOES-ONDA-0.md)
- **Código:** `app/Http/Controllers/BackUpController.php` · `app/Jobs/RunBackupJob.php` ·
  `app/Console/Kernel.php` (worker) · `config/backup.php` · `app/Backup/Cleanup/KeepLatestBackups.php`
- **Testes:** `tests/Feature/Backup/` — rodam no CT 100, nunca local

## Decisões e riscos que exigem atenção

- **O zip é dump do banco INTEIRO**, todos os tenants. Por isso a permissão foi restrita a
  superadmin — decisão [W] registrada em [`DECISOES-ONDA-0.md`](DECISOES-ONDA-0.md), Tier 0
  ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).
- **O disco de backup é o `local`, com raiz em `public_path('uploads')`** — a mesma pasta de
  logos, imagens e documentos de todos os tenants. É o que torna validação de nome de arquivo
  uma questão de isolamento, não de higiene.
- **Sem worker, não há backup.** A fila é `backups`, com cron próprio; a `default` não serve
  (quem a drena está atrás de um gate desligado por padrão). Detalhe no RUNBOOK §3.

## Próxima ação verificável

- **Retenção 7 diários + 4 semanais** — decisão [W] de 2026-08-19 ainda não aplicada; hoje ficam os 5 mais novos.
  Evidência de conclusão: `config('backup.cleanup.strategy')` deixa de ser `KeepLatestBackups`.

## Regra de manutenção

1. Mudou requisito de tela: altere o charter/casos ao lado da Page, não este arquivo.
2. Mudou o fluxo operacional: altere [`RUNBOOK-index.md`](RUNBOOK-index.md).
3. Nova decisão de [W]: acrescente em [`DECISOES-ONDA-0.md`](DECISOES-ONDA-0.md) com a data.
4. Este arquivo só muda quando o **estado das ondas** muda — não recopie o que os donos acima dizem.
