---
id: resources-js-pages-backup-index-casos
casos: Backup do sistema · /backup
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + criterio de aceite verificavel (Dado/Quando/Entao)
por_que: comportamento e duravel — "nao da para excluir o unico backup" e "download so aceita .zip da pasta" valem em qualquer refactor
owner: wagner
autor: "[C] 2026-08-20"
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Backup do sistema

> Derivados do [RUNBOOK-index.md](../../../../memory/requisitos/Backup/RUNBOOK-index.md) e das
> [decisões da Onda 0](../../../../memory/requisitos/Backup/DECISOES-ONDA-0.md) — não do `.tsx`.
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
>
> ⚠️ **Correção de fato herdada do protótipo:** a pasta de backup **não** é `storage/app/UltimatePOS/`.
> O disco `local` tem raiz em `public_path('uploads')` (`config/filesystems.php`), então os zips ficam em
> `public/uploads/UltimatePOS/` — a mesma pasta de logos, imagens e documentos de **todos os tenants**.
> É exatamente por isso que a validação de nome de arquivo é Tier 0, e não higiene.

---

## UC-BKP-01 · Saber em um olhar se existe backup de hoje
- **Persona:** [W] vai aplicar uma atualização e precisa ter certeza de que dá para voltar atrás.
- **Aceite:** Dado que existem backups no disco · Quando faço `GET /backup` · Então a tela lista do mais
  novo para o mais velho e o KPI "Último backup" mostra hora + idade relativa.
  O zip é "Agendado" se **começou** (hora no nome do arquivo) até 15 minutos depois do horário agendado.
  Enquanto lê o disco, a tela não afirma que falta backup; sem nenhum backup e com o agendamento parado, mostra os dois avisos.
- **Regressão que defende:** pedido manual às 01:50 aparecer como "Agendado" e esconder um agendamento parado.
  Correção de 2026-12-22: o agendado leva ~5 minutos; o "04:33" registrado antes era o horário UTC do arquivo. Também: lista ordenada ao contrário mostraria o backup mais VELHO como "o último".
- **Teste:** `tests/Feature/Backup/BackupInertiaTest.php` — ordem, filtro `.zip` e origem derivada do arquivo;
  `tests/js/backup-index-acoes.test.tsx` — carregando, vazio, tamanhos e idades.
- **Status: ⬜** _(teste existe e cita o UC; ainda não rodou — Pest só no CT 100)_

## UC-BKP-02 · Ver que o backup está no mesmo servidor
- **Persona:** [W] acha que está protegido; o destino é o disco local.
- **Aceite:** Dado `BACKUP_DISK=local` · Quando abro `/backup` · Então aparece o alerta
  "Backup no mesmo servidor não é backup" citando `public/uploads/UltimatePOS/`; Dado destino remoto
  · Então o alerta **não** aparece.
- **Teste:** `BackupInertiaTest` (props `destino.remoto`) + `tests/js/backup-index.test.tsx` (o aviso renderizado, com controle negativo).
- **Status: ⬜** _(teste existe e cita o UC; ainda não rodou)_

## UC-BKP-03 · Gerar backup sem travar a tela
- **Persona:** [W] pede um backup antes de mexer no banco.
- **Aceite:** Dado permissão e ambiente não-demo · Quando confirmo "Gerar backup agora" · Então
  `RunBackupJob` é despachado **na fila `backups`** e a resposta volta com aviso de enfileiramento —
  o `backup:run` **não** roda dentro da requisição. Dois cliques seguidos fazem um pedido só.
- **Regressão que defende:** voltar a rodar na requisição traz o 504 em base grande.
- **Teste:** `tests/Feature/Backup/BackupJobTest.php` — *"gerar backup despacha o job"* + *"o job vai para a fila backups"*;
  `tests/js/backup-index-acoes.test.tsx` — cliques e cancelamento.
- **Status: 🧪**

## UC-BKP-04 · O backup despachado tem quem o execute
- **Persona:** ninguém — este caso existe porque a falha é **silenciosa**.
- **Aceite:** Dado o job na fila `backups` · Quando consulto o scheduler · Então existe comando agendado
  drenando essa fila. Sem isso o job encalha na tabela `jobs` e a tela mente dizendo "na fila".
- **Regressão que defende:** despachar para a fila `default`, que só é drenada com
  `queue.backlog_worker_enabled` (desligado por padrão).
- **Teste:** `tests/Feature/Backup/BackupJobTest.php` — *"existe worker agendado drenando a fila backups"*.
- **Status: 🧪**

## UC-BKP-05 · Não conseguir apagar o único backup
- **Persona:** [W] limpando espaço, sem perceber que sobrou um só.
- **Aceite:** Dado exatamente 1 backup no disco · Quando peço excluir · Então a exclusão é **recusada**
  com motivo e o arquivo continua lá; Dado 2 ou mais · Então excluir funciona; Dado 2 e duas abas excluindo
  juntas · Então sobra 1.
- **Regressão que defende:** deixar o disco sem nenhum backup, sem lixeira e sem volta.
- **Teste:** `tests/Feature/Backup/BackupSegurancaTest.php` — *"nao exclui quando e o unico backup do disco"* + *"exclui quando ha mais de um"*.
- **Status: 🧪**

## UC-BKP-06 · Nome de arquivo não sai da pasta de backup (Tier 0)
- **Persona:** atacante autenticado, ou engano com nome colado.
- **Aceite:** Dado um nome fora do padrão (`../vizinho.png`, `x.php`, `sub/a.zip`) · Quando peço download
  ou exclusão · Então **404**, nada é lido e nada é apagado — inclusive arquivo **de outro tenant** na
  raiz do disco.
- **Regressão que defende:** o legado concatenava sem validar; como a raiz do disco é `public/uploads`,
  um `..` alcançava — e o delete **apagava** — arquivo de qualquer outro tenant.
- **Nota de precisão:** o `.env` do projeto nunca foi alcançável (Flysystem lança `PathTraversalDetected`
  ao escapar a raiz). O dano real era dentro de `public/uploads`.
- **Teste:** `tests/Feature/Backup/BackupSegurancaTest.php` — dataset *"nomes recusados"* × download/delete.
- **Status: 🧪**

## UC-BKP-07 · Sem permissão, a tela não existe
- **Persona:** operador de balcão que não deve ver dump do banco.
- **Aceite:** Dado usuário sem a permissão · Quando acesso qualquer das 4 rotas · Então **403** — inclusive o
  administrador da empresa (`Admin#{empresa}`).
- **Teste:** `tests/Feature/Backup/BackupSegurancaTest.php` — *"as quatro rotas devolvem 403 sem a permissao backup"*.
- **Status: 🧪**

## UC-BKP-08 · A tela declara que o zip é do banco inteiro
- **Persona:** quem for baixar precisa saber o que está levando embora.
- **Aceite:** Dado qualquer estado · Quando abro `/backup` · Então a tela diz, em texto visível, que o
  arquivo contém os dados de **todos os negócios** — não só do tenant atual.
- **Por que:** decisão [W] de 2026-08-19 restringiu o acesso a superadmin **e** mandou a tela declarar
  o escopo em vez de deixá-lo implícito.
- **Teste:** `tests/js/backup-index.test.tsx` — o texto precisa estar RENDERIZADO, não só nas props.
- **Status: ⬜** _(teste existe e cita o UC; ainda não rodou)_

## UC-BKP-09 · Falha na geração vira aviso, não 500
- **Persona:** [W] com disco cheio.
- **Aceite:** Dado que a geração falha · Quando peço um backup · Então volto para a tela com aviso
  legível e `status.success = 0` — nunca uma tela de erro 500. Dado que falha **na fila** · Então a tela mostra
  "O último backup pedido falhou" até existir um backup mais novo.
- **Regressão que defende:** o legado usava `catch (Exception)` sem barra dentro do namespace: o catch
  nunca casava e a falha estourava. E o `backup:run` devolve código diferente de zero em vez de exceção: o job
  registrava "concluido" num backup que falhou.
- **Teste:** `BackupInertiaTest` (demo), `BackupJobTest` (falha na fila) e `tests/js/backup-index-acoes.test.tsx` (aviso).
- **Status: ⬜** _(teste existe e cita o UC; ainda não rodou)_

## UC-BKP-10 · Em demo, nada dispara
- **Persona:** ambiente de demonstração público.
- **Aceite:** Dado `APP_ENV=demo` · Quando peço gerar, baixar ou excluir · Então a ação é bloqueada com
  motivo visível e **nenhum job é despachado**.
- **Teste:** `tests/Feature/Backup/BackupJobTest.php` — *"em demo nao despacha job nenhum"*;
  `tests/Feature/Backup/BackupSegurancaTest.php` — *"em demo o download e bloqueado sem 500"*.
- **Status: 🧪**

## UC-BKP-11 · A lista de backups tem nome acessível
- **Persona:** quem opera a tela por leitor de tela. A lista de backups é a única tabela desta
  página, mas quem navega por tabela (NVDA `T`, lista de tabelas do JAWS, rotor do VoiceOver)
  recebe o anúncio pelo NOME — sem nome, ouve só "tabela, N linhas".
- **Aceite:** Dado que existe ao menos um backup no disco · Quando a tela renderiza · Então a
  `<table>` tem nome acessível **"Backups no disco"**, invisível na tela (não muda o layout).
- **Por que:** o `shared/DataTable` renderizava `<table>` sem `<caption>` e sem `aria-label` —
  defeito do primitivo, herdado por esta tela. Corrigido com a prop `caption` obrigatória
  (técnica WCAG H39). A copy sai do próprio empty-state da tela ("Nenhum backup no disco.").
- **⚠️ Nenhum gate automático pega esta classe:** MEDIDO em 2026-09-04 (axe-core 4.12.1, jsdom,
  5 arranjos) que o **axe não tem regra** exigindo nome acessível em tabela — 0 violações em
  qualquer impacto, com e sem `caption`. Subir o piso do axe não pegaria. Por isso o aceite é
  o nome **computado**, não uma varredura de a11y.
- **Teste:** `tests/js/backup-index.test.tsx` — *"UC-BKP-11 · a lista de backups tem nome
  acessível…"*, via `getByRole('table', { name })` na página inteira renderizada. O id está no
  TÍTULO (não só em docblock), para o UC ser alcançável pelo manifesto do G-7.
- **Status: ⬜** _(teste existe e cita o UC no título; aguarda o manifesto do `casos-results-publish`)_

## UC-BKP-12 · /backup abre a tela nova, com as abas do Superadmin
- **Persona:** [W] clica em Backup no menu. Até 2026-12-22 caía na tela antiga, com a React pronta e desligada.
- **Aceite:** Dado um usuário com a permissão `backup` · Quando abro `/backup` · Então recebo `Backup/Index`,
  sem flag e sem `?classico=1`; e, para o superadmin, as abas do módulo aparecem com **Backup** marcada.
- **Teste:** `BackupInertiaTest` (rota) + `tests/js/backup-index.test.tsx` (abas).
- **Status: 🧪**

## UC-BKP-13 · Um link não apaga nem gera backup
- **Persona:** [W] logado abre uma página de fora que aponta para o endereço de exclusão.
- **Aceite:** Dado um superadmin logado · Quando abre por link (`GET`) os endereços de excluir ou de gerar · Então nada
  acontece. Excluir é só `DELETE` e gerar é só `POST`, os dois com o token da sessão.
- **Regressão que defende:** até 2026-12-22, `GET /backup/{arquivo}/delete` apagava e `GET /backup/create` gerava.
- **Teste:** `tests/Feature/Backup/BackupSegurancaTest.php` — *"abrir um link nao apaga nem gera backup"*.
- **Status: 🧪**

---

## UC-BKP-14 · Voltar só uma empresa ao que era na cópia (Tier 0)

- **Aceite:** Dado a cópia restaurada num banco separado · Quando rodo `empresa:voltar 98 --conexao=ensaio` · Então
  vejo por tabela o que sumiu, mudou e nasceu depois, e nada é gravado · E com `--gravar` volta o que sumiu, com
  `--exato` também o que mudou · E nenhuma outra empresa muda, e fica na auditoria.
- **Status: 🧪** `tests/Feature/Users/PlataformaDeOperacaoTest.php`

## UC-BKP-15 · Cópia para teste sem dado pessoal

- **Aceite:** Dado a cópia restaurada num banco separado · Quando rodo `copia:sem-dado-pessoal` · Então nome, documento,
  contato e texto livre viram dado inventado, e credencial, conversa, registro e dado de saúde somem · E coluna que ninguém classificou sai trocada também, e a que não aceita repetição recebe um código, sem parar no meio · E nome de quem
  estava no cadastro, documento, com ou sem pontuação, telefone, com ou sem parênteses, ou e-mail que sobrar reprova a cópia, com a coluna · E o banco em uso é recusado.
- **Status: 🧪** `tests/Feature/Users/PlataformaDeOperacaoTest.php`

## UC-BKP-16 · Saber que a cópia saiu do servidor hoje

- **Persona:** [W] quer dormir tranquilo: se o servidor queimar, a cópia de ontem está em outro lugar.
- **Aceite:** Dado que outro servidor levou a cópia nas últimas 26 horas · Quando abro `/backup` · Então vejo o arquivo e
  a hora, sem o alerta de "mesmo servidor" · E se ele não veio, o alerta volta com a data da última e a equipe da
  plataforma recebe um aviso no sino, uma vez por dia · E no primeiro dia, sem nada anotado, a conta só começa.
- **Regressão que defende:** quem busca a cópia parar, e com ele o único aviso.
- **Status: 🧪** `tests/Feature/Backup/CopiaDeForaTest.php`, `tests/js/backup-index.test.tsx` e `scripts/infra/backup-externo.test.sh`

## Rastreabilidade

| UC | Defendido por | Onda |
|---|---|---|
| 03, 04, 10 | `BackupJobTest` | 2 |
| 05, 06, 07, 10, 13 | `BackupSegurancaTest` | 1 |
| 01, 09 | `BackupInertiaTest` | 3 |
| 02, 08 | `BackupInertiaTest` + `tests/js/backup-index.test.tsx` | 3 |
| 11 | `tests/js/backup-index.test.tsx` (id no título) | 4 |
| 12 | `BackupInertiaTest` + `tests/js/backup-index.test.tsx` | 5 |
| 16 | `CopiaDeForaTest` + `tests/js/backup-index.test.tsx` | - |

Os testes rodam no CT 100, nunca local ([ADR 0062](../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

## Revalidação — 2026-09-04 (PR #6767)

A tela mudou (`Index.tsx` ganhou a prop `caption` do `shared/DataTable`) e ganhou o
[UC-BKP-11](#uc-bkp-11--a-lista-de-backups-tem-nome-acessível).

**O que foi revalidado:** `tests/js/backup-index.test.tsx` — 4 testes verdes, cobrindo
UC-BKP-02, UC-BKP-08 e o novo UC-BKP-11. Bite-test feito: trocar a `caption` no `.tsx`
derruba o teste (1 failed); restaurar volta a 4 passed.

**⚠️ O que este `last_run` NÃO cobre, e é preciso dizer:** os UCs desta tela provados por
Pest (01, 03, 04, 05, 06, 07, 09, 10 — `BackupInertiaTest`, `BackupJobTest`,
`BackupSegurancaTest`) **não têm lane de CI**. Medido em 2026-09-04 com as duas pernas da
regra de claim-negativa (§5 2026-07-28): varredura no repo inteiro com `rg --hidden` → zero
hits em `.github/workflows/`; e o dono do inventário (`scripts/governance/gates-registry.json`,
134 workflows) não registra nenhuma lane da Backup — com controle positivo (`arquivos-pest`
aparece). Toda invocação de `vendor/bin/pest` no CI é path-específica; nenhuma varre
`tests/Feature` amplamente. É exatamente o que o cabeçalho do `acessos-pest.yml:6-18` alerta:
*"sem lane, um teste nesses diretórios nasce MUDO"*.

Esses UCs não foram revalidados aqui **porque não há onde rodá-los em PR** — e a mudança
desta tela é provadamente inerte a eles (`BackupInertiaTest` não lê arquivo-fonte nenhum).
Criar a lane é trabalho próprio, fora do intent deste PR.

## Revalidação — 2026-12-23 (PR #13280)

O `AppShellV2` saiu do `return` e foi para `BackupIndex.layout`, por cima da mudança do #13236.
**O que foi revalidado:** `tests/js/backup-index.test.tsx` e `tests/js/backup-index-acoes.test.tsx`,
verdes com as duas mudanças juntas. Os UCs provados por Pest não foram rodados aqui; o PR não altera PHP do Backup.
