---
title: "RUNBOOK — Backup diário e teste de restauração (banco + chave de cifra)"
owner: W
status: rascunho
# last_validated = data da revisão do texto (o schema exige data). NUNCA validado ponta a ponta:
# a tabela de testes do §3 está pendente até o 1º teste de restauração depois do merge do C1.
last_validated: "2026-12-03"
validado_ponta_a_ponta: false
related_adrs: [0476-vivafibro-cobranca-teste-gratis-e-somente-leitura, 0473-campos-clinicos-cifrados-em-repouso]
---

# RUNBOOK — Backup diário e teste de restauração

> **Nunca validado ponta a ponta.** O procedimento está documentado; o 1º teste de restauração
> (tabela do §3) ainda não rodou. Até lá, não afirme "restauração testada".

> Nasce no PR C1 (comercialização VivaFibro): a associação só confia o dado de saúde à plataforma se
> o backup for diário **e** a restauração for testada. Fatos medidos do backup estão em
> [`AUDITORIA-OPS-DR-2026-07.md` §2](AUDITORIA-OPS-DR-2026-07.md); este RUNBOOK é a receita.

## 1. O que roda todo dia (código, `app/Console/Kernel.php`)

- `backup:clean` 01:00 e `backup:run` 01:30 (spatie/laravel-backup, `config/backup.php`):
  zip com o dump do banco + os anexos (uploads, disks `arquivos`, `vault`, `nfe_fiscal` e `public`) no
  disk `BACKUP_DISK`. Ficam de fora, de propósito, o `.env` e os certificados A1 (`nfe_certs`): segredo
  mora no Vaultwarden.
- `backup:monitor` avisa por e-mail (`BACKUP_NOTIFICATION_MAIL_TO`) quando o backup envelhece.

## 2. O que mudou com a ADR 0473 (cifra do texto clínico)

O texto clínico agora está cifrado com a **APP_KEY**. Backup do banco **sem** a APP_KEY não
devolve o prontuário. Regras:

1. A APP_KEY de produção precisa estar guardada no Vaultwarden (fora do servidor). O zip do backup **não leva o `.env`** (tirado do `config/backup.php`): a restauração usa a APP_KEY do Vaultwarden (passo 4) e o `.env` do ambiente de destino, nunca um `.env` vindo do zip. Se ainda não houver item para ela, criar é o 1º passo pós-merge ([W]).
2. Trocar a APP_KEY exige `APP_PREVIOUS_KEYS=<chave antiga>` no `.env` antes; sem isso o histórico
   não abre (o cast lança erro em vez de mostrar lixo).
3. O teste de restauração abaixo **decifra de fato** um campo cifrado com a chave guardada
   (`CifradoEmRepouso::abrir`, passo 4) e imprime só "chave abre", "CHAVE NAO ABRE" ou
   "sem linha cifrada" — nunca o conteúdo. `clinico:cifrar-legado` (sem `--aplicar`) só **conta**
   o legado em texto puro; ele não prova que a chave abre.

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
# 4) a chave de PRODUÇÃO abre o texto cifrado. Cole a APP_KEY do Vaultwarden sem eco (não fica no
#    histórico nem em arquivo); ela entra só neste processo. O `config:clear` é obrigatório: com o
#    config em cache o tinker usaria a APP_KEY do staging e o teste não provaria nada.
#    Decifra a linha cifrada mais recente do primeiro campo do catálogo que tiver linha cifrada (a chave
#    é a mesma para todos) e imprime SÓ o veredito:
read -rs -p 'APP_KEY de produção (Vaultwarden): ' APP_KEY_PROD; echo
docker exec -i -e DB_DATABASE=dr_restore_teste -e APP_KEY="$APP_KEY_PROD" oimpresso-staging \
  sh -c 'php artisan config:clear >/dev/null; php artisan tinker' <<'PHP'
(function () {
    foreach (App\Support\Clinico\CamposCifrados::MAPA as $m) {
        foreach ($m['campos'] as $campo) {
            $valores = DB::table($m['tabela'])->whereNotNull($campo)->orderByDesc('id')->limit(50)->pluck($campo);
            foreach ($valores as $v) {
                if (App\Casts\CifradoEmRepouso::pareceCifrado((string) $v)) {
                    echo App\Casts\CifradoEmRepouso::abrir((string) $v) !== null ? "chave abre\n" : "CHAVE NAO ABRE\n";
                    return;
                }
            }
        }
    }
    echo "sem linha cifrada\n";
})();
PHP
#    → "chave abre" = ok · "CHAVE NAO ABRE" = APP_KEY errada (parar e achar a chave certa)
#    · "sem linha cifrada" = nada gravado depois da ADR 0473 ainda (registrar assim).
# 4b) só contagem do legado em texto puro (sem --aplicar não grava nada):
docker exec oimpresso-staging sh -c 'DB_DATABASE=dr_restore_teste php artisan clinico:cifrar-legado'
# 5) limpar (e devolver o cache de config do staging com a chave dele)
unset APP_KEY_PROD
docker exec oimpresso-staging php artisan config:cache >/dev/null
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
- O drill de 2026-07 restaurou o clone anonimizado, não o zip de produção (DR-05).
- O Vaultwarden (onde mora a APP_KEY) ainda não tem backup próprio: [AUDITORIA-OPS-DR-2026-07](AUDITORIA-OPS-DR-2026-07.md) DR-04, P0 aberto.
- Zips diários faltando: medido em [RUNBOOK-deploy-producao](RUNBOOK-deploy-producao.md) §7-D (5 dos últimos 10 dias sem zip).
- `backup:run` sai com erro toda noite por causa do e-mail de aviso (SMTP 535), com o zip pronto: [RUNBOOK-data-readiness-uniafibro](RUNBOOK-data-readiness-uniafibro.md) — o backup se confere pelo arquivo, não pelo exit.
