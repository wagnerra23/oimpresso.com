---
title: "RUNBOOK — Backup diário e teste de restauração (banco + chave de cifra)"
owner: W
status: rascunho
# last_validated = data da revisão do texto (o schema exige data). Banco restaurado e conferido em
# 2026-12-14 (§3); falta provar que a APP_KEY guardada abre o texto cifrado e subir o app na cópia.
last_validated: "2026-12-14"
validado_ponta_a_ponta: false
related_adrs: [0476-vivafibro-cobranca-teste-gratis-e-somente-leitura, 0473-campos-clinicos-cifrados-em-repouso]
---

# RUNBOOK — Backup diário e teste de restauração

> **Validado só em parte.** O banco e os anexos do zip de produção foram restaurados e conferidos em
> 2026-12-14 (tabela do §3). Falta o passo 4 (a APP_KEY guardada abre o texto cifrado) e subir o
> sistema inteiro em cima da cópia. Até lá, não afirme "restauração completa testada".

> Nasce no PR C1 (comercialização VivaFibro): a associação só confia o dado de saúde à plataforma se
> o backup for diário **e** a restauração for testada. Fatos medidos do backup estão em
> [`AUDITORIA-OPS-DR-2026-07.md` §2](AUDITORIA-OPS-DR-2026-07.md); este RUNBOOK é a receita.

## 1. O que roda todo dia (código, `app/Console/Kernel.php`)

- `backup:clean` 01:00 e `backup:run` 01:30 (spatie/laravel-backup, `config/backup.php`):
  zip com o dump do banco + os anexos (uploads, disks `arquivos`, `vault`, `nfe_fiscal`, `public`,
  `whatsapp_midia` e `essentials_privado`) no disk `BACKUP_DISK`. Ficam de fora, de propósito, o `.env`, os
  certificados A1 (`nfe_certs`) e os do banco (`cobranca`): segredo mora no Vaultwarden. Também fica fora
  `copias_da_empresa`, que é cópia temporária. O `BackupSegurancaTest` reprova disco local novo que não esteja na cópia nem
  nessa lista. Os zips de 2026-12-29 até a correção entrar no ar não têm a mídia do Whatsapp.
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
| 2026-12-14 | 1,1 GB (dump de 1,9 GB) | 250 s, sem erro | 702 tabelas e 169 gatilhos, iguais à produção; 683 tabelas com a mesma contagem e 19 com a diferença das 1h30 seguintes; anexos conferem | **não testado** (falta a APP_KEY do Vaultwarden) | [W+C] |

Achado do teste de 2026-12-14: o dump vinha sem as 2 procedures do resumo diário da Jana
(`get_current_brief`, `refresh_brief_inputs_cache`). Corrigido com `--routines` em
`config/database.php`; zip anterior a essa correção restaura sem elas, e o SQL está nas migrations
`2026_05_06_170045`, `2026_05_06_172445` e `2026_05_07_120000`.

**Variante usada nesse teste (mais isolada que o staging):** contêiner `mariadb:11` próprio, com
`--network none --rm` e o banco em memória (`--tmpfs /var/lib/mysql:size=16g`), lendo o dump direto do
zip com o `zipfile` do Python. Nada vai para o disco e some ao parar o contêiner. O CT 100 não tem `unzip`.

## 4. Gaps conhecidos (não resolvidos por este RUNBOOK)

- Cópia única no mesmo disco da Hostinger (SPOF-1 da auditoria): resolvida pelo §5, instalado em
  2026-12-14. Confira pelo `.status.json`, não por esta linha.
- O drill de 2026-07 restaurou o clone anonimizado; o de 2026-12-14 (§3) usou o zip de produção. Falta
  subir o sistema em cima da cópia e medir o tempo total (DR-05).
- O Vaultwarden (onde mora a APP_KEY) ainda não tem backup próprio: [AUDITORIA-OPS-DR-2026-07](AUDITORIA-OPS-DR-2026-07.md) DR-04, P0 aberto.
- Zips diários faltando: medido em [RUNBOOK-deploy-producao](RUNBOOK-deploy-producao.md) §7-D (5 dos últimos 10 dias sem zip).
- `backup:run` sai com erro toda noite por causa do e-mail de aviso (SMTP 535), com o zip pronto: [RUNBOOK-data-readiness-uniafibro](RUNBOOK-data-readiness-uniafibro.md) — o backup se confere pelo arquivo, não pelo exit.

## 5. Cópia diária fora da Hostinger (DR-01)

O CT 100 (servidor da empresa) busca o zip mais novo todo dia às 04:15 e guarda as 7 cópias mais
recentes em `/srv/backup/hostinger` (só root lê). Código: `scripts/infra/backup-externo-ct100.sh`
(quem busca), `scripts/infra/backup-externo-servir.sh` (lado Hostinger, só leitura),
`infra/cron/backup-externo`. Teste: `bash scripts/infra/backup-externo.test.sh`.

Um zip só vira cópia se o sha256 bater com a origem, todos os arquivos abrirem e o dump do banco
chegar ao fim. Se a cópia falhar, ou se o backup de produção não rodou na noite, sai alerta em
`mcp_alertas_eventos` (`drift_backup_externo`).

**Instalar (uma vez, com autorização do [W]: cria uma chave de acesso nova).** Só depois do merge e do
deploy, porque a Hostinger usa o `servir.sh` que chega pelo deploy.

```bash
# 1) CT 100: chave própria, usada só para isto
ssh-keygen -t ed25519 -N '' -C backup-externo@ct100 -f /root/.ssh/backup_externo
# 2) Hostinger: uma linha no ~/.ssh/authorized_keys. O comando forçado impede qualquer outro uso.
restrict,command="bash $HOME/domains/oimpresso.com/public_html/scripts/infra/backup-externo-servir.sh" <conteúdo de backup_externo.pub>
# 3) CT 100: conferir a impressão digital do servidor na primeira conexão; tem de listar os zips
ssh -p 65002 -i /root/.ssh/backup_externo -o IdentitiesOnly=yes u906587222@148.135.133.115 listar
# 4) CT 100: a partir de um checkout do main
install -m 755 scripts/infra/backup-externo-ct100.sh /opt/scripts/
install -m 644 infra/cron/backup-externo /etc/cron.d/backup-externo
# 5) primeira cópia na mão; tem de terminar em "em-dia"
/opt/scripts/backup-externo-ct100.sh; cat /srv/backup/hostinger/.status.json
```

**Desligar:** apagar `/etc/cron.d/backup-externo` e a linha do `authorized_keys`.

**O que isto não cobre:**
- O zip não tem senha. No CT 100 só root lê, mas quem levar o disco lê tudo. `BACKUP_ARCHIVE_PASSWORD`
  no `.env` de produção resolve nos dois lugares; com ele ligado, `conferir_zip` precisa da senha.
- Se o CT 100 parar, ele não avisa. Quem percebe é a produção: `servir.sh` anota em `storage/app/copia-de-fora.txt`
  o último zip levado inteiro, e `php artisan backup:de-fora` (todo dia às 09:05) avisa a equipe no sino quando a
  anotação passa de 26 horas. A tela `/backup` mostra a mesma data. Não precisa instalar nada: vai no deploy.
- Sem a `APP_KEY` guardada fora da Hostinger (§2), o texto clínico cifrado não abre.
- Restauração a partir da cópia: banco e anexos testados em 2026-12-14; o que falta está no §3.
