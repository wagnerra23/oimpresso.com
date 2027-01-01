---
id: requisitos-infra-runbook-screen-smoke-ativacao
title: "Ativar o smoke visual pós-deploy (Playwright + OpenAI, runner GitHub)"
module: Governance
owner: W
status: rascunho
last_validated: "2026-07-08"
preconditions:
  - "Admin no repo GitHub wagnerra23/oimpresso.com (secrets + variable)"
  - "Workflow screen-smoke-after-merge.yml em main (mecanismo Playwright+OpenAI)"
  - "Conta biz=99 FAKE read-only no ERP (pra smoke de telas auth sem vazar PII/BRL)"
steps:
  - "1. Confirmar secret OPENAI_API_KEY (já existe — RAGAS)"
  - "2. (telas auth) gh secret set SMOKE_PROD_USER / SMOKE_PROD_PASS = conta biz=99 FAKE"
  - "3. POR ÚLTIMO: gh variable set SCREEN_SMOKE_ENABLED --body true"
  - "4. Smoke de fumaça via workflow_dispatch + validar review PR"
related_adrs: [0164-screen-review-pdca-tela-smoke-pos-merge, 0269-deploy-automatico-build-no-runner]
---

# RUNBOOK — Ativar o smoke visual pós-deploy (Playwright + OpenAI)

> **Status:** rascunho — pendente Wagner executar/validar. Criado 2026-07-08.
> **Substitui** o `RUNBOOK-screen-smoke-runner-ct100.md` (removido — a abordagem CT 100 + browser MCP foi trocada por Playwright + OpenAI num runner GitHub, sem infra nova; Wagner 2026-07-08 "use o openai").
> **Workflow:** [`.github/workflows/screen-smoke-after-merge.yml`](../../../.github/workflows/screen-smoke-after-merge.yml) · **motor:** [`scripts/screen-smoke/smoke.mjs`](../../../scripts/screen-smoke/smoke.mjs) · **rotas:** [`scripts/screen-smoke/routes.json`](../../../scripts/screen-smoke/routes.json)

---

## 1. O que roda (sem CT 100, sem secret novo além de login)

Num runner **ubuntu do GitHub**, após o `deploy.yml` concluir:
1. **Playwright headless** (já é dep do repo) navega prod, loga por form, screenshota **1440+1280**, coleta **console errors** + os **4 sinais de render** (título, sem erro JS, conteúdo não-vazio, shell montado).
2. **OpenAI vision** (`gpt-4o-mini`, o `OPENAI_API_KEY` que **já existe**) julga se a tela **renderizou ou está QUEBRADA**.
3. Escreve `<Tela>.review.md` (append round N) + smoke-log + screenshots no artifact.
4. Job `persist` abre um **PR `screen-smoke/review-<run>`** — o **merge pelo Wagner = decisão Act** (ADR 0164 §2.4).
5. Se qualquer tela vier **QUEBRADA**, o job fica **vermelho**.

---

## 2. Ativação (3 passos, o switch por último)

```bash
# 1. Confirmar que o OpenAI já está no repo (deve listar OPENAI_API_KEY):
gh secret list --repo wagnerra23/oimpresso.com | grep OPENAI_API_KEY

# 2. (SÓ pra telas auth) credenciais de uma conta biz=99 FAKE read-only — residual #8.
#    Sem isto, o smoke cobre só /login (público). NUNCA usar sua conta (biz=1) nem
#    cliente (biz=4): screenshots com dados reais/valores R$ vazariam no artifact E
#    na OpenAI (auto-mask não cobre razão social nem BRL — Tier 0 2026-06-08).
gh secret set SMOKE_PROD_USER --repo wagnerra23/oimpresso.com   # cole o usuário biz=99
gh secret set SMOKE_PROD_PASS --repo wagnerra23/oimpresso.com   # cole a senha

# 3. POR ÚLTIMO — o switch deliberado que liga o smoke:
gh variable set SCREEN_SMOKE_ENABLED --body true --repo wagnerra23/oimpresso.com

# (opcional) trocar o modelo de vision (default gpt-4o-mini):
# gh variable set SCREEN_SMOKE_MODEL --body gpt-4o --repo wagnerra23/oimpresso.com
```

---

## 3. Smoke de fumaça (validar end-to-end)

```bash
gh workflow run screen-smoke-after-merge.yml -f rota=resources/js/Pages/Sells/Create.tsx --repo wagnerra23/oimpresso.com
gh run watch
```
Esperado: `detect` (should_smoke+infra_ready true) → `smoke` (screenshots + review.md, veredito no step summary) → `persist` abre o PR de review. Validar:
- O PR `screen-smoke/review-<run>` existe com o `review.md` round 1 (`pending-wagner`).
- O artifact `screen-smoke-<run_id>` tem os PNGs **sem PII/BRL** (conferir o escopo biz=99).
- **Act:** editar `decisão: approved` no round e mergear. Um próximo smoke da mesma tela apenda **round 2** (herança append-only).
- O PR do round só **acrescenta** linhas. O smoke testa o commit do deploy, que pode ser mais antigo que o `main`; por isso o `persist` leva só os rounds do próprio run (`acrescentar-revisao.mjs`), nunca o arquivo inteiro. PR de round que apaga linha é defeito: não mergear (caso #13843).

---

## 3b. Tela alterada sem rota em `routes.json` (NÃO MEDIDO)

| Telas alteradas no deploy | O que o smoke abre | Job |
|---|---|---|
| todas com rota | todas, mais as `nav_critical` | conforme o veredito |
| parte com rota, parte sem | as que têm rota, mais as `nav_critical` | **vermelho**: o resumo traz o veredito das medidas e a lista das NÃO MEDIDAS |
| nenhuma com rota | nada | **vermelho**, NÃO MEDIDO |

O vermelho por tela sem rota é proposital (fail-closed do #7648). Até 30/12/2026 uma única tela sem rota impedia abrir também as que tinham. Teste: `node scripts/screen-smoke/smoke-diff-misto.test.mjs`.

**Medição (26 a 30/12/2026, logs do GitHub):** o passo executou 25 vezes. Uma abriu a lista inteira (`routes.json` ou o workflow mudou) e 24 pararam em NÃO MEDIDO. Nessas 24 houve 155 arquivos distintos sem rota: 80 telas e 75 componentes (`_components/`, `_shared/`, `_drawer/` etc.), que não têm URL própria. Em 6 das 24 havia tela com rota que deixou de ser aberta.

**Antes de incluir uma rota, confira duas coisas:**

1. Ela existe em produção: `php artisan route:list --method=GET --json` (só leitura).
2. A conta do smoke consegue abri-la (depende do pacote e da permissão da empresa de teste dela). Rota existir não basta: no run 52805404333, 16 das 42 rotas da lista deram QUEBRADO porque responderam 403 (15) ou 404 (1) a essa conta. Uma rota assim troca um NÃO MEDIDO honesto por uma acusação falsa de tela quebrada.

O job `smoke` tem teto de 20 minutos. As 42 rotas levaram cerca de 8 min 30 s em 30/12/2026.

---

## 4. Desligar / ajustar (sem deploy de código)

- **Pausar:** `gh variable set SCREEN_SMOKE_ENABLED --body false` (ou deletar). Volta a dormente; `detect` emite `::warning::`.
- **Ampliar cobertura:** editar [`scripts/screen-smoke/routes.json`](../../../scripts/screen-smoke/routes.json) (rota + `auth` + `source` do .tsx). É dado, não código.

---

## 4a. O passo "Health gate" falhou

O passo chama [`sonda-producao.sh`](../../../scripts/screen-smoke/sonda-producao.sh). **Falha dele não prova produção fora do ar.**

| O que a sonda viu | Saída | O que fazer |
|---|---|---|
| 200 ou 302 | 0 | nada, o smoke segue |
| 503 | espera até 300 s; se não acabar, 1 | conferir se um deploy deixou o site em manutenção |
| nenhuma resposta HTTP (000) | 2, "NÃO MEDIDO" | refazer os jobs que falharam (`gh run rerun <id> --failed`), para cair em outra máquina |
| outra resposta (403, 500...) | 1 | ler os cabeçalhos no log e conferir se outra máquina recebe 200 |

As saídas 1 e 2 deixam o job vermelho. O refazer entra na fila `screen-smoke` e pode tomar o lugar de um smoke pendente: confira antes se há um mais novo esperando.

**Medição (26 a 30/12/2026, 113 execuções do passo, 20 falhas):**

- **503, 7 falhas. Causa medida:** as 7 caíram inteiras entre o `artisan down` e o `artisan up` de outro deploy (7748, 7756, 7757, 7769, 7770, 7774 e 7784). O passo desistia em 1 minuto. Em 149 deploys, a manutenção teve mediana de 125 s, p90 de 153 s e máximo de 213 s.
- **000, 12 falhas. Medido:** as 72 tentativas esgotaram os 20 s de limite. 11 das 12 máquinas eram da AWS (campo `Cloud` do log), que fez só 24 das 113 execuções; na Azure foi 1 em 89. Em 4 runs (7038, 7046, 7152 e 7181) outra máquina recebeu 200 durante as tentativas, e em 3 (7203, 7211 e 7212) até 1 minuto antes. Nesses casos produção estava no ar.
- **000, não medido:** nos outros 5 runs ninguém sondou produção no mesmo minuto. Também não se sabe em que fase a conexão para (o `-s` escondia o erro) nem quem a descarta: bloqueio de IP pela CDN segue hipótese. No minuto do run 7030, o `envio-teste-numero-do-dono-biz1.yml` (run 117), também na AWS, levou 000 no HTTPS e timeout no SSH.
- **403, 1 falha (7047, AWS). Causa não medida:** a resposta veio em menos de 1 s, sem deploy em curso, e 1 minuto antes outra máquina passou no mesmo run. O log não guardou quem respondeu; agora guarda `server` e `x-hcdn-*`.

Teste: `node scripts/screen-smoke/sonda-producao.test.mjs`.

## 4b. Login do smoke falhando ("login FALHOU (ainda em /login)") — PR C1

Medido em 2026-12-02: das 200 últimas execuções do Screen Smoke After Merge (desde 2026-11-29)
nenhuma passou — 173 falharam (no login, com SMOKE_PROD_USER/PASS configurados), 22 foram
puladas e 5 canceladas. As 14 rotas dos clientes ficaram NÃO EXERCIDAS. O PR C1 fez duas coisas:

1. `smoke.mjs` espera a URL sair de `/login` (o POST é Inertia: 409 + navegação) em vez de
   `networkidle`, e registra o **motivo que a tela mostra** quando o login falha (sem usuário/senha).
2. Comando `php artisan smoke:usuario-teste` — diagnostica (só leitura) e, com `--criar`, cria ou
   redefine o usuário **na empresa de teste** (`TEST_BUSINESS_ID`; recusa empresa real).

**Passo a passo para o [W]** (o agente não tem nem inventa credencial):

```bash
# 1) produção, depois do deploy do C1 — diagnóstico (só lê):
php artisan smoke:usuario-teste --usuario=smoke.ci
# 2) se algum item sair [FALHA] (ou o usuário não existir): cria/redefine e mostra a senha UMA vez
php artisan smoke:usuario-teste --usuario=smoke.ci --criar
# 3) grava no GitHub (cole a senha quando pedir; não passe a senha na linha de comando)
gh secret set SMOKE_PROD_USER --body smoke.ci --repo wagnerra23/oimpresso.com
gh secret set SMOKE_PROD_PASS --repo wagnerra23/oimpresso.com
# 4) prova:
gh workflow run screen-smoke-after-merge.yml -f rota=__CLIENTES__ --repo wagnerra23/oimpresso.com
```

Verde = log com `login OK` e as rotas dos clientes EXERCIDAS. Se ainda falhar, o log agora diz o
motivo da tela (ex.: "empresa inativa", "login não permitido").

## 4c. O passo de bundle passou e o smoke não rodou (NÃO MEDIDO)

O job espera runner de minutos a horas. Quando chega ao passo "Aguardar produção servir o build deste deploy", produção pode já estar num deploy mais novo. A sonda separa os casos:

| O que a sonda viu | Saída | Passo | Smoke |
|---|---|---|---|
| `/login` serve o bundle deste deploy | 0 | verde | roda |
| outro bundle, e um deploy mais novo concluiu com sucesso | 3 | sem vermelho, com aviso | **não roda: NÃO MEDIDO** |
| outro bundle, e nenhum deploy mais novo concluiu com sucesso | 1 | vermelho, "Bundle antigo em produção" | não roda |
| não deu para saber (artefato `vite-build` ausente, produção ou API do GitHub sem resposta, deploy mais novo ainda em andamento no fim das tentativas) | 2 | vermelho, "NÃO MEDIDO" | não roda |

**Job verde com o aviso "Smoke NÃO MEDIDO" não é smoke verde.** O resumo do job diz qual deploy substituiu este e qual bundle estava no ar.

- **Telas dos clientes vivos:** quem mede é o smoke do deploy mais novo, que abre o mesmo conjunto.
- **Smoke visual:** as telas alteradas no deploy substituído ficam sem medição, porque o smoke seguinte cobre só o diff dele. Para medir à mão, o disparo da §3 sem `-f rota=...` abre todas as rotas da lista.

"Deploy mais novo" = run de `deploy.yml` com número maior que o do deploy que disparou o smoke, `completed` e `success`. A pergunta vai ao GitHub por duas vias (listagem do workflow e consulta por commit); o vermelho de "bundle antigo" só sai com as duas completas e sem nenhum deploy mais novo.

A sonda não confere se o bundle no ar é o do deploy mais novo. O deploy completo confere o dele ao publicar (linhas ESPERADO e SERVIDO do log), mas o sync leve termina `success` sem publicar bundle, e a sonda não separa um do outro. Por isso a saída 3 é NÃO MEDIDO, e não "produção está à frente". Se produção estiver mesmo para trás, quem pode acusar é o smoke do último deploy da fila: ele não tem sucessor e cai na saída 1. A sonda também não confere se esse smoke rodou. A fila do workflow (`concurrency: screen-smoke`) troca o run pendente pelo seguinte: de 28 a 30/12, 115 dos 184 runs foram cancelados assim, sem job nenhum. Por isso o resumo diz que a medição fica para o smoke do deploy mais novo, e não que ele mede. A conferência é no run mais recente em que o passo de smoke executou: o run mais recente do workflow pode ser um cancelado sem job ou um pulado (disparado por deploy que não concluiu), e nenhum dos dois mediu.

**Quando a sonda pergunta.** Na primeira resposta que traz outro bundle ela faz a pergunta completa, pelas duas vias, e sai com 3 ali mesmo se um deploy mais novo já concluiu. Se não, segue esperando o bundle deste deploy, e a cada tentativa em que produção serve outro bundle relê a primeira página da listagem do workflow: uma chamada ao GitHub por tentativa, no máximo 18 com as 20 tentativas do passo. Cada releitura pede a listagem com um `per_page` diferente (49, 48, e assim por diante), nunca o 50 da pergunta completa, porque a mesma URL pode devolver o mesmo retrato velho em leituras seguidas (lição de 2026-10-01 em `memory/licoes-rejeitadas.md`). Quando um deploy mais novo aparece concluído com sucesso, sai com 3 nessa tentativa. No fim das tentativas faz a pergunta completa de novo, e só dela saem o vermelho de "bundle antigo" e o NÃO MEDIDO de "deploy mais novo em andamento". Releitura que falha encerra as releituras e deixa a decisão para o fim. Página de manutenção (HTTP 503, sem bundle) não conta como outro bundle: nela a sonda não pergunta nem relê e segue esperando, porque deploys seguidos que não mexem no front têm o mesmo bundle e o deste deploy pode voltar ao ar. Se voltar, o smoke roda.

Por que ela relê (medido em 30/12/2026, run `52823598714`, pelo log do job e pela API): a primeira pergunta, às 19:39:26Z, viu o deploy seguinte em andamento. Ele concluiu às 19:40:37Z, e a sonda, que então só voltava a perguntar no fim, seguiu até a tentativa 20 e saiu com 3 às 19:44:29Z. A tentativa 6, de 19:40:46Z, já era posterior à conclusão. O job levou 5 min 29 s, e roda um smoke por vez (§4d): tempo de sonda é fila parada. A saída antecipada vale pela mesma regra da primeira pergunta e tem o mesmo limite dela, descrito acima: a sonda não confere de quem é o bundle no ar.

Medição que motivou (28 a 30/12/2026): este passo executou 81 vezes em 54 runs e falhou 26 vezes, em 19. Nas 26 o bundle no ar era o de um deploy de número maior (linha ESPERADO do log de cada deploy), e em 25 já havia um concluído com sucesso antes da primeira tentativa. Teste: `node scripts/screen-smoke/aguardar-bundle-live.test.mjs`.

## 4e. SEM-PACOTE e juízo visual NÃO MEDIDO

**A conta do smoke.** Conferido em produção em 2026-12-30, só com leitura: o login do run é o usuário `smoke_bot_99`, com o papel `Admin#225`, na empresa **225 "SMOKE TESTE"**, que é só do smoke e não tem dado de cliente. O "99" do nome não é o número da empresa: em produção não existe empresa 99, e por isso o `smoke:usuario-teste` (§4b) não enxerga essa conta. A licença da 225 tem `arquivos`, `auditoria`, `brief`, `consultaos` e `financeiro`. Desde 2026-12-30 tem também `comunicacao_visual_module`, liberado com o sim do [W] no pacote 618 "SMOKE CI", que só a 225 usa. A primeira abertura da calculadora ou de Materiais grava na 225 o catálogo padrão e liga as funções da gráfica: sem isso, Painel e Rede dão 404. Por isso a calculadora vem antes delas em `routes.json`.

**Compra de teste na 225.** Em 2026-12-31, com o sim do [W], a 225 ganhou o que faltava para lançar uma compra pela nota do fornecedor. Serviu para conferir em produção o conserto do custo no Editar compra (PR 13772):

- **Pacote:** `compras_module` no pacote 618 e na assinatura 181. Sem ele, enviar o XML da nota dá 403.
- **CNPJ fictício:** em Configurações › Impostos, o mesmo de `tests/Feature/Estoque/EditarCompraDaNotaCustoTest.php`. O campo do Fiscal segue com zeros, porque esse módulo não está no pacote. Sem CNPJ, o sistema recusa a nota. Salvar essa tela também preencheu o desconto padrão, as opções do PDV e os rótulos personalizados, que estavam vazios.
- **Dados:** a compra 1234 (id 87708), recebida e em aberto, com a nota, o fornecedor fictício e os produtos "TESTE CUSTO - TINTA COM IPI" e "TESTE CUSTO - BRINDE". O pacote aceita 10 produtos.

Resultado: abrir a compra em Editar e salvar sem mexer manteve o custo da tinta com o IPI (22) e o do brinde (7). Para repetir, entre na 225 pelo "Entrar como" do Superadmin e volte à sua conta no fim: enquanto isso, todas as abas do oimpresso naquele navegador ficam na 225.

O smoke não abre tela de compra, então nada disso é medido por ele. Os dados ficam lá para repetir o teste, e por isso a 225 não é mais uma empresa vazia nas fotos do smoke.

**SEM-PACOTE.** A rota existe e a tela está inteira, mas a empresa do smoke não tem o pacote do módulo e a trava recusa. Em `routes.json` a rota declara a recusa que se espera:

```json
"sem_pacote": { "pacotes": ["medicina_module", "linhacuidado_module"], "http": 403 }
```

| O que a rota respondeu | Veredito |
|---|---|
| exatamente o `http` declarado, no próprio endereço, sem outro erro | SEM-PACOTE: aviso, sem vermelho, sem round de review |
| qualquer outro erro (500, 404 no lugar de 403, erro de JavaScript) | QUEBRADO |
| 200 | mede como as outras e avisa "Declaração sem_pacote vencida" |
| 403 ou 404 em rota **sem** a declaração | QUEBRADO |

SEM-PACOTE é tela **não medida**, não é verde. Para medir, um superadmin libera o pacote para a empresa 225 (decisão do [W]) e o campo sai do `routes.json`. Rota de cliente vivo não pode declarar `sem_pacote`.

As 16 rotas declaradas em 2026-12-30 deram a mesma recusa nas duas vezes em que foram abertas nos runs de 07 a 30/12 (dias 09 e 30): nunca abriram para esta conta, então não houve regressão.

**Lista vazia não é tela quebrada.** A empresa 225 quase não tem cadastro. Em 2026-12-31 (run 53052094341, repetido com o mesmo resultado) o juiz visual reprovou `/sells` por "tabela de vendas vazia", com a página em 200, renderizada e sem erro de console. Agora ele sabe que a empresa é quase vazia e diz a causa. "Quebrado" só por `sem_dados` vira AVISO, visível no log. Qualquer outra causa, ou causa ausente, continua QUEBRADO, assim como HTTP de erro, erro de console e tela que não renderizou. Limite: se uma consulta passar a devolver vazio sem dar erro, o smoke só avisa em amarelo; quem prova o conteúdo da lista são os testes da tela.

**Juízo visual NÃO MEDIDO.** O log traz o código do erro da OpenAI:

| `erro=` | O que é | Quem resolve |
|---|---|---|
| `credit_balance_exhausted`, `insufficient_quota` | conta sem crédito; o smoke para de chamar na primeira recusa | [W], recarga na OpenAI |
| `rate_limit_exceeded` | limite de taxa | o próprio smoke (hoje chama uma tela por vez, sem retry) |

A última resposta boa foi em 2026-12-23 às 18:00:22Z e o primeiro 429 veio 14 segundos depois, no mesmo run. Desde então, nenhuma tela teve juízo. O canário do RAGAS (`jana-ragas-canary.yml`) registra `credit_balance_exhausted` todos os dias no mesmo período.

Teste: `node scripts/screen-smoke/veredito.test.mjs`.

## 4f. Deploy em manutenção com o smoke em andamento

A espera da §4a vale só antes do smoke. Se outro deploy põe produção em manutenção no meio, o `smoke.mjs` espera acabar e reabre a rota. Vale para o login, para as telas e para o modo `__CLIENTES__`.

| O que a rota respondeu | O que acontece |
|---|---|
| manutenção que acaba no teto | a rota é reaberta e medida como as outras |
| manutenção que não acaba no teto | `MANUTENCAO`: NÃO MEDIDO, sem acusar a tela, sem round de review, job **vermelho** |
| tela aberta, mas um recurso dela pegou a manutenção | a rota é medida de novo, uma vez |
| 503 que não é manutenção | QUEBRADO na hora, sem espera |

**Como distinguir.** Manutenção é o 503 com os cabeçalhos `Refresh` e `Retry-After` juntos, que vêm do `artisan down --retry=60 --refresh=15` do `deploy.yml`. Medido em produção em 2026-08-26: `Retry-After: 60` e `Refresh: 15`. A página não serve de prova, porque `abort(503)` da aplicação mostra a mesma `errors/503.blade.php`. O teste reprova se algum `artisan down` do `deploy.yml` perder um dos dois parâmetros.

**Teto: 240 s, do run inteiro.** Cobre a maior manutenção medida (213 s em 149 deploys). Gasto o teto, cada rota seguinte é aberta uma vez, sem espera, e é medida se produção já tiver voltado. As 47 rotas levam cerca de 9 minutos; com o teto inteiro, cerca de 13, dentro dos 20 do job. Se as esperas anteriores ao smoke (§4a e §4c) também chegarem perto do limite, o job pode estourar os 20 minutos: sai cancelado, não verde. Ajuste por `SMOKE_TETO_MANUTENCAO_MS` e `SMOKE_PAUSA_MANUTENCAO_MS`.

**Ao ver `MANUTENCAO`:** confira se o deploy em curso terminou e refaça os jobs que falharam (`gh run rerun <id> --failed`), com o cuidado da fila (§4d).

Medição que motivou (run 52834099837, 30/12/2026): 16 das 47 rotas saíram QUEBRADO com HTTP 503 entre 20:54:31Z e 20:56:15Z, durante a manutenção do deploy 52837102490. As abertas depois responderam 200, fora as recusas de pacote (§4e).

Teste: `node scripts/screen-smoke/manutencao.test.mjs`.

## 4d. A fila: quais deploys ficam sem smoke

Roda um smoke por vez e o GitHub guarda um só pendente; o run novo toma o lugar do pendente, que termina `cancelled` sem job. Para o smoke dos clientes vivos isso é aceitável: ele mede produção como está na hora, e o do deploy mais novo abre as mesmas telas.

Run disparado por deploy cancelado ou com falha fica fora dessa fila, num grupo próprio, e sai pulado. Então só um deploy bom mais novo troca o pendente. Disparo manual entra na mesma fila de propósito (dois smokes juntos levam 429) e também pode trocar o pendente: antes de disparar, veja se há run `pending`.

Medição de 26/12/2026 16:30Z a 30/12/2026 18:07Z, antes da mudança: 206 conclusões de deploy (169 com sucesso, 37 canceladas) e 206 runs do smoke.

| Smoke dos 169 deploys bons | Quantos |
|---|---|
| cancelado sem job | 98 |
| rodou e mediu as telas dos clientes vivos | 37 |
| rodou e não mediu (31 pararam antes de abrir tela, 1 levou 429 em todas) | 32 |
| em aberto na hora da medição | 2 |

- Dos 98 cancelados, 82 foram trocados pelo smoke de outro deploy bom e 16 pelo run de um deploy cancelado. Em 3 dos 16 (runs 7065, 7103 e 7171) nada bom entrou na fila a tempo, e o último deploy bom até ali ficou sem smoke. O deploy bom seguinte concluiu 3 a 7 minutos depois, e a medição seguinte começou 104 a 141 minutos depois.
- Último deploy bom antes de mais de 60 minutos sem deploy bom: 12 casos, 7 medidos. Dos 5 sem medição, 1 foi a fila (run 7082) e 4 foram o passo "Health gate" do job dos clientes, sem resposta de produção (3) ou com HTTP 403 (1).
- Smoke visual das telas alteradas: o passo executou 25 vezes e abriu telas em 1. Nas outras 24 parou em "NAO MEDIDO: arquivo(s) alterado(s) sem rota exata", porque a tela não está em `routes.json`. Isso não depende da fila.

**Como casar smoke e deploy.** O run de `workflow_run` não traz na API o id do deploy, e o `head_sha` é o topo do `main` na hora. O log do passo "Baixar o build deste deploy" traz (`run-id:`), mas run cancelado não tem log. A medição ordenou os deploys por hora de conclusão e os smokes por número: 206 a 206, diferença de 1 a 6 segundos em cada par, e os 64 pares com `run-id` no log conferem todos.

---

## 5. Pegadinhas

- ⛔ **Credencial biz=1/biz=4** em SMOKE_PROD_USER/PASS → vazamento BRL/PII Tier 0 (artifact + OpenAI). Só a empresa de teste do smoke (em produção, a 225; ver §4e).
- 🟠 **tsx→rota não é 1:1** → o smoke cobre um conjunto CURADO (routes.json), priorizando rotas cujo `source` mudou. Expandir routes.json conforme telas críticas.
- 🟢 **#7 race, eixo bundle** (fechado em 2026-09-29, emendado em 2026-12-30): antes do smoke, o passo "Aguardar produção servir o build deste deploy" confere que o `/login` serve o `app-*.js` do build deste deploy ([`aguardar-bundle-live.mjs`](../../../scripts/screen-smoke/aguardar-bundle-live.mjs)). Como ler o resultado: §4c.
- 🟠 **#7 race, eixo PHP** (aberto): bundle no ar não prova que o OPcache recarregou o PHP. O smoke é de render, e render sai do bundle.
- ⚠️ Ao validar de verdade, atualizar `last_validated` + `status: ativo` e registrar o que funcionou.

---

## 6. Cross-refs

- [ADR 0164](../../decisions/0164-screen-review-pdca-tela-smoke-pos-merge.md) — PDCA fase C (§3 browser-MCP-CT100 superseded por este mecanismo; emenda append-only é follow-up)
- [`.github/workflows/screen-smoke-after-merge.yml`](../../../.github/workflows/screen-smoke-after-merge.yml)
- [`scripts/screen-smoke/smoke.mjs`](../../../scripts/screen-smoke/smoke.mjs) · [`routes.json`](../../../scripts/screen-smoke/routes.json) · [`aguardar-bundle-live.mjs`](../../../scripts/screen-smoke/aguardar-bundle-live.mjs)
- [feedback-deploy-smoke-browser-obrigatorio §6](../../reference/feedback-deploy-smoke-browser-obrigatorio.md)
