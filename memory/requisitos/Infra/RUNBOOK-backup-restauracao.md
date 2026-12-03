---
title: "RUNBOOK — Backup diário e teste de restauração (banco + chave de cifra)"
owner: W
status: rascunho
last_validated: "2026-12-02"
related_adrs: [0471-vivafibro-cobranca-teste-gratis-e-somente-leitura, 0473-campos-clinicos-cifrados-em-repouso]
---

# RUNBOOK — Backup diário e teste de restauração

> Nasce no PR C1 (comercialização VivaFibro): a associação só confia o dado de saúde à plataforma se
> o backup for diário **e** a restauração for testada. Fatos medidos do backup estão em
> [`AUDITORIA-OPS-DR-2026-07.md` §2](AUDITORIA-OPS-DR-2026-07.md); este RUNBOOK é a receita.

## 1. O que roda todo dia (código, `app/Console/Kernel.php`)

- `backup:clean` 01:00 e `backup:run` 01:30 (spatie/laravel-backup, `config/backup.php`):
  zip com o dump do banco + arquivos do app no disk `BACKUP_DISK`.
- `backup:monitor` avisa por e-mail (`BACKUP_NOTIFICATION_MAIL_TO`) quando o backup envelhece.

## 2. O que mudou com a ADR 0473 (cifra do texto clínico)

O texto clínico agora está cifrado com a **APP_KEY**. Backup do banco **sem** a APP_KEY não
devolve o prontuário. Regras:

1. A APP_KEY de produção precisa estar guardada no Vaultwarden (fora do servidor), **nunca** só dentro do zip do backup. Se ainda não houver item para ela, criar é o 1º passo pós-merge ([W]).
2. Trocar a APP_KEY exige `APP_PREVIOUS_KEYS=<chave antiga>` no `.env` antes; sem isso o histórico
   não abre (o cast lança erro em vez de mostrar lixo).
3. O teste de restauração abaixo confere que um campo cifrado abre com a chave guardada.

## 3. Teste de restauração (mensal, e depois de toda mudança de schema clínico)

Sempre em banco **descartável** no CT 100 (`oimpresso-staging-db`), nunca em produção.

```bash
# 1) pegar o zip mais recente (no host do backup) e copiar para o CT 100 por canal privado
# 2) no CT 100:
unzip -p <backup>.zip 'db-dumps/*.sql' > /tmp/restore.sql
docker exec -i oimpresso-staging-db mariadb -uroot -p"$DBPASS" -e 'CREATE DATABASE dr_restore_teste'
docker exec -i oimpresso-staging-db mariadb -uroot -p"$DBPASS" dr_restore_teste < /tmp/restore.sql
# 3) integridade (só contagens, nunca conteúdo):
docker exec -i oimpresso-staging-db mariadb -uroot -p"$DBPASS" dr_restore_teste \
  -e 'SELECT COUNT(*) FROM business; SELECT COUNT(*) FROM transactions; SELECT COUNT(*) FROM vivafibro_aceites;'
# 4) a chave abre o texto cifrado (com a APP_KEY do Vaultwarden num .env temporário):
docker exec oimpresso-staging sh -c 'DB_DATABASE=dr_restore_teste php artisan clinico:cifrar-legado'
#    → a tabela sai sem erro de "MAC inválido"; "em texto puro" = legado ainda não cifrado.
# 5) limpar
docker exec -i oimpresso-staging-db mariadb -uroot -p"$DBPASS" -e 'DROP DATABASE dr_restore_teste'
rm -f /tmp/restore.sql
```

**Registrar** cada teste aqui, append-only: data · tamanho do zip · tempo de restauração · contagens
batem? · chave abriu? · quem rodou.

| Data | Zip | Restauração | Contagens | Chave abre | Quem |
|---|---|---|---|---|---|
| _pendente — 1º teste depois do merge do C1_ | | | | | |

## 4. Gaps conhecidos (não resolvidos por este RUNBOOK)

- Cópia única no mesmo disco da Hostinger (SPOF-1 da auditoria): cópia fora do servidor é decisão
  de [W] (custo de armazenamento).
- O drill de 2026-07 restaurou o clone anonimizado, não o zip de produção (DR-04).
