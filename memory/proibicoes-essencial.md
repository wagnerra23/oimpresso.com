<!-- GERADO por scripts/governance/sec5-derive.mjs --write — NÃO EDITE. Fonte: memory/proibicoes.md + memory/licoes-rejeitadas.md (ADR 0492). -->

# Proibições (Tier 0 — sem ADR mãe nova é proibido)

## REGRA ZERO — PROTOCOLO WAGNER SEMPRE (Tier 0 IRREVOGÁVEL)

> ⛔⛔⛔ **Toda sessão Claude no oimpresso DEVE executar automaticamente as 10 regras do [PROTOCOLO-WAGNER-SEMPRE.md](reference/PROTOCOLO-WAGNER-SEMPRE.md) — sem Wagner precisar repedir.** Wagner palavras textuais 2026-05-17, sessão `stupefied-noether-89f83d`: *"não é justo eu sempre ficar pedindo a mesma coisa. mantenha o conhecimento agregado e automatize não me irrite. apreenda. se torne especialista."*
>
> **As 10 regras (R1-R10):**
>
> | # | Regra | Quando dispara |
> |---|---|---|
> | R1 | Smoke real (não narração) | Merge / deploy / "funcionando" |
> | R2 | Cópia literal design aprovado | Wagner aprovou screenshot |
> | R3 | Workflow 3 fases (PRE+DURING+POST) | Edit `Modules/<X>/` |
> | R4 | Multi-tenant Tier 0 IRREVOGÁVEL | Edit Model/Service/Job |
> | R5 | PT-BR + economia crédito | SEMPRE |
> | R6 | biz=4 (cliente piloto) **NUNCA** em teste/smoke — Pest roda no tenant fictício **98** ([ADR 0358](decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)); smoke manual em prod segue biz=1 | Pest + smoke |
> | R7 | Charter + visual-comparison antes Edit Page | `Pages/<Mod>/<Tela>.tsx` |
> | R8 | Branch + worktree disciplina | Worktree filha |
> | R9 | Zero auto-mem privada | Write `~/.claude/projects/*/memory/` |
> | R10 | Aprovação humana antes commit/push/merge | git push / `gh pr merge` (autorização cobre ESCOPO inteiro, não só ação isolada — calibrada com R11) |
> | R11 | **Continuar autonomamente até desfecho dentro do escopo pré-aprovado** | Wagner aprovou caminho ("sim pode" + N passos) — Claude executa do começo ao fim sem pausa interna. Origem 2026-05-17 Wagner *"atualize seu protocolo para ficar esperando eu tive que vir aqui lembrar"*. |
>
> **Skill enforcement:** [`wagner-protocol-enforce`](../.claude/skills/wagner-protocol-enforce/SKILL.md) Tier A always-on carrega no SessionStart de toda sessão.
>
> **Agent companion:** [`wagner-understand`](../.claude/agents/wagner-understand.md) subagente proativo — Claude pai spawn ANTES de executar pedido cru não-trivial. Decodifica pedido em estrutura + cruza com PROTOCOLO + inventaria projeto + lista pegadinhas + plug-points + tasks atômicas.
>
> **Sinal de violação:** Wagner pergunta "o que eu sempre solicito?" — significa Claude esqueceu uma das 10 regras. Catalogar incidente + atualizar protocolo + post-mortem inline.

---

## REGRA PRIMÁRIA — Mexeu, REGISTRA (Tier 0 IRREVOGÁVEL)

> ⛔⛔⛔ **Toda mudança em código de `Module/`, daemon CT 100, schema DB, config infra ou qualquer artefato operacional DEVE ser registrada IMEDIATAMENTE em git + tests + docs canon.** Não existe "ajuste rápido", "fix temporário", "depois eu commito". Drift entre prod e git canônico É O VETOR Nº 1 de incidentes catalogado (maratona WhatsApp 14-15/mai: 5 instâncias de drift custaram ~5h investigação retrospectiva + 12 PRs corretivos).
>
> Wagner palavras textuais 2026-05-15: *"mexeu na merda do módulo registra caralho"*.
>
> **Detalhe completo + 5 vetores catalogados + 7 defesas automáticas + caminhos canônicos por tipo de mudança em [`memory/reference/feedback-modulo-mexeu-registra-sempre.md`](reference/feedback-modulo-mexeu-registra-sempre.md).**
>
> **Caminhos canônicos por tipo de mudança:**
>
> | Você mexeu em... | Caminho obrigatório |
> |---|---|
> | Código Module (PHP/TS/React) | PR no git → CI verde → merge |
> | Comando artisan / cron | PR + entry em `app/Console/Kernel.php` + log estruturado |
> | Schema DB (DDL) | Migration PHP + Pest sobrevive re-run + ADR se decisão arquitetural |
> | INSERT/UPDATE direto no DB (tinker, SQL, phpMyAdmin) | Seeder OR comando artisan idempotente OR backfill job + commit |
> | Arquivo no servidor (SSH Hostinger, CT 100, daemon source) | **PROIBIDO** — via git pull do canônico apenas |
> | Cache `Cache::put`/`Cache::forget` ad-hoc em prod | Observer ou comando artisan registrado, NUNCA tinker direto sem commit |
>
> **Se Wagner aprovar Tier 0 superadmin "ajuste rápido" em emergência:** Claude marca log com `// DRIFT TIER 0 — Wagner aprovou em <data>, follow-up PR <hash>` E spawna PR follow-up imediato.
>
> ### EVOLUÇÃO 2026-05-15 14h — Workflow Tier 0 expandido (3 fases obrigatórias)
>
> Wagner segundo corte explícito (Tier 0 IRREVOGÁVEL):
>
> *"vai mecher no modulo ler brefing e se mexer salva o progresso. (...) porr mexe não registra, altera sem ler as regras do modulo fica sempre errando, caramba se organiza caralho seja responsavel porra. vao entrar os outros no MCP e isso vai ficar uma zona caralho"*
>
> **REGRA "mexeu, registra" sozinha NÃO é suficiente.** Workflow completo:
>
> | Fase | Quando | O que fazer | Sintoma de violação |
> |---|---|---|---|
> | **PRÉ-FLIGHT** | ANTES de qualquer Edit/Write em `Modules/<X>/` | Ler `SPEC.md` + `RUNBOOK*.md` + `CAPTERRA*.md` + ADRs relacionadas + charter da página + skill `como-integrar` se feature parcial | "Vou mexer rápido sem ler" → bug |
> | **DURING** | Mexendo no código | Commit incremental por step lógico; `git push` WIP a cada ~30min; `TodoWrite` mark completed após cada step; **NUNCA** `git checkout` outra branch sem `stash` ou `commit` | "trabalho de 2h perdido" / "esqueci de commitar" |
> | **POST** | Mexeu | PR no git + CI + merge + docs canon (regra original "mexeu, registra") | "depois eu commito" / drift |
>
> **PRÉ-FLIGHT leitura obrigatória por tipo de Edit:**
>
> | Vai editar... | LEIA ANTES |
> |---|---|
> | `Modules/<X>/Http/Controllers/...` | `memory/requisitos/<X>/SPEC.md` (US-XXX-NNN) |
> | `resources/js/Pages/<X>/<Tela>.tsx` | charter `<Tela>.charter.md` + skill `mwart-process` (ADR 0104) |
> | `Modules/<X>/Database/Migrations/...` | ADR 0093 (multi-tenant) + Schema existente |
> | Comando artisan novo | skill `criar-modulo` + Console/Kernel.php pattern |
> | Service/Job que toca prod biz=1 | [ADR 0358](decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) (doutrina de teste — tenant canônico **98**; supersede a `0101-tests`, que fixava biz=1 e foi esquecida fisicamente) + skill `multi-tenant-patterns` |
> | Observer/Event | ADR 0143 FSM (se aplicável) + proibições deste arquivo |
>
> **Por que isso importa MAIS agora (2026-05-15+):**
> 1. **Time MCP entra em breve** (Felipe/Maiara/Eliana/Luiz) — sem workflow estrito, drift escala N× pessoas
> 2. **Maratona WhatsApp 14-15/mai** mostrou que **TODOS** os 5 drifts catalogados vieram de violação de FASE 1 (mexer sem ler) ou FASE 2 (não salvar progresso)
> 3. **MCP server `mcp.oimpresso.com`** vai expor estado vivo pro time — drift = dado errado servido a Felipe/Maiara
>
> **Detalhe completo + 5 vetores catalogados + 7 defesas automáticas + comportamento Claude esperado em [`memory/reference/feedback-modulo-mexeu-registra-sempre.md`](reference/feedback-modulo-mexeu-registra-sempre.md).**

---

## REGRA MESTRE — CÁLCULO DE VALOR ou ESTOQUE (Tier 0 IRREVOGÁVEL)

> ⛔⛔⛔ **TODA alteração que possa mexer em VALOR (preço, total, subtotal, desconto, imposto, frete, `final_total`, `total_before_tax`, pagamento, comissão, parsing/format de número — `num_uf`/`num_f`/`parseDecimalPtBR`) ou em ESTOQUE (quantidade, movimentação, reserva, baixa) exige, ANTES de mergear/deploiar:**
>
> | # | Exigência | Como |
> |---|---|---|
> | **1** | **DUPLA CONFIRMAÇÃO do cálculo** | Provar o resultado por **DOIS caminhos independentes** com NÚMEROS CONCRETOS: ex (a) caso de teste manual ponta-a-ponta + (b) cross-check frontend×backend, OU dry-run + recompute à mão. Nunca confiar num só. |
> | **2** | **APRESENTAR O IMPACTO antes de aplicar** | Mostrar ao Wagner **tabela antes→depois** explícita: quais vendas/valores/estoques mudam e como. Em prod, **dry-run obrigatório** mostrando o delta de cada registro afetado ANTES de qualquer escrita. |
> | **3** | **Aprovação humana explícita** | Só aplicar após Wagner ver o impacto (#2) e confirmar. Pareia com R10. |
>
> **Origem (2026-06-05):** incidente ROTA LIVRE biz=4 — `Util::num_uf` strippava o ponto decimal de total fracionado (desconto %): React mandava `final_total: 204.99605` → `num_uf` interpretava "." como milhar → gravou **R$ [redacted Tier 0]** numa venda de **R$ [redacted Tier 0]**. 16 vendas infladas ~×100k + pagamentos corrompidos antes de detectar. Wagner palavras textuais: *"cada modificação que possa mexer em valor precisa ser confirmada duas vezes para garantir e você precisa apresentar as mudanças que vão ocorrer — regra mestre para qualquer alteração de cálculo que mexa em qualquer valor ou estoque."*
>
> **Lição técnica perene:** separador de milhar tem SEMPRE 3 dígitos; frontend NUNCA manda float locale-ambíguo (`204.99605`) pra parser pt-BR — arredonda a 2 casas no submit. Ver [session 2026-06-05](sessions/2026-06-05-veiculo-na-venda-e-incidente-numuf-valor-inflado.md) + fix #2279.
>
> **Sintoma de violação:** mexer em `TransactionUtil`/`ProductUtil`/`Util::num_uf`/`Sells/Create|Edit.tsx`/`numberPtBR.ts` (ou qualquer cálculo de total/desconto/estoque) e mergear SEM (1) provar com 2 caminhos + (2) apresentar antes→depois. Rule path-scoped [`.claude/rules/calculo-valor-estoque.md`](../.claude/rules/calculo-valor-estoque.md) carrega esta regra ao tocar esses arquivos.

---

## REGRA DE PRECEDÊNCIA — quando os artefatos de uma tela discordam (Tier 0 · Wagner 2026-07-06)

> ⛔ **Autoritativa e única.** Quando `.tsx` (código) · `.charter.md` (lei) · `.casos.md` (contrato UC) · `SPEC.md` (US) **discordam** sobre o comportamento de uma tela, a ordem de precedência é:
>
> **teste verde citando o UC  >  `.casos.md`  >  `.charter.md`  >  `SPEC.md`**
>
> E a regra de ação: **conflito detectado = corrigir o PERDEDOR no MESMO PR** (não deixar os dois divergentes — divergência silenciosa é o vetor).
>
> **Por quê nessa ordem:** o teste verde é o único que *prova* comportamento (não afirma — demonstra); o casos.md é o contrato executável defendido por gate (ADR 0264 G-2/G-7); o charter é a intenção-lei mas pode estar desatualizado ou errado (ver origem abaixo); o SPEC é o registro de escopo, o mais distante do comportamento vivo.
>
> **Eixo FORMA tem cadeia PRÓPRIA (2026-08-28):** esta regra resolve discordância sobre o **comportamento** — e é só sobre isso que ela fala. Quando a discordância é sobre **FORMA** (layout, hierarquia, cor, tipografia, ícone, rótulo, afordância, estado), a cadeia é outra: **protótipo Cowork > teste > casos > charter > SPEC**, por decisão [W] registrada em [ADR UI-0029](requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md) (*"ADRs UI que estiverem divergentes ao protótipo estão erradas"*). Ali o perdedor a corrigir no MESMO PR é o teste/caso/charter que fixou a forma antiga — **reescrito, nunca desabilitado**. O protótipo NÃO entra nos outros eixos: comportamento provado por teste, visibilidade (permissão/pacote/módulo) e dado seguem esta regra aqui, intactos.
>
> **Corolário — o charter pode estar ERRADO e ainda é "lei":** "lei" significa *autoridade de intenção*, não *garantia de correção*. Um anti-hook de charter que contradiz o código correto é instrução ativa pra regressão — corrija o charter, não o código. (CLAUDE.md princípio 3 "Charter > Spec" continua válido — o SPEC é o mais fraco; esta regra só *insere* teste e casos ACIMA do charter, porque provam o que o charter só afirma.)
>
> **Origem (2026-07-06):** adversário de arquitetura (V1) achou `Fiscal/Cockpit.charter.md` com anti-hook *"não cachear KPI por business — cache só agregado"* enquanto o código correto (`CockpitController` + `CockpitCacheTest`) cacheia POR business (`fiscal:cockpit:kpis:biz:{id}`). Obedecer a "lei" criaria **vazamento cross-tenant Tier 0**. As 3 formulações soltas de precedência que existiam (CLAUDE.md "Charter > Spec" · casos.md frontmatter "charter (lei)" · esta seção) ficam reconciliadas por esta regra como fonte única. Ver [session 2026-07-06 adversário](sessions/2026-07-06-adversario-arquitetura-arquivos.md) + [mapa de responsabilidade](sessions/2026-07-06-responsabilidade-arquivos-governanca.md).

---

## Ambiente

- ⛔ **Nunca EXPOR/RODAR `laravel/mcp` ou `laravel/octane` no Hostinger.** Nota de precisão (auditoria 2026-07-09): os pacotes estão no `composer.json` raiz (linhas ~26-27) e o deploy os instala no vendor do Hostinger — isso é inevitável num composer único e NÃO é a violação. A violação é RUNTIME: daemon octane rodando, tool MCP exposta, `Mcp::web()` sem flag. Salvaguarda real = `MCP_TOOLS_EXPOSED=false` no Hostinger + zero daemon (bullet abaixo). Hostinger é shared hosting; daemons lá violam contrato ([ADR 0062](decisions/0062-separacao-runtime-hostinger-ct100.md))
- ⛔ **Nunca expor rota `Mcp::web()` (laravel/mcp) sem condicional `if (config('mcp.tools_exposed'))`.** MCP server tools são exposed APENAS no CT 100 Proxmox (`mcp.oimpresso.com`); Hostinger NÃO suporta MCP (lento + crasheia — Wagner regra 2026-05-07). Schema + service backend (cron `brief:generate` etc) podem ficar em Hostinger, mas tool MCP exposed nunca. Default `MCP_TOOLS_EXPOSED=false`. CT 100 .env tem `MCP_TOOLS_EXPOSED=true`
- ⛔ **Nunca rodar Pest da suite Jana/MCP no Hostinger** — usar CT 100 (via Tailscale). **NÃO na máquina local** (ver regra "Testes/PHPStan SEMPRE no CT 100" no fim desta seção)
- ⛔ **Nunca rodar `composer update` (sem `--lock`) em servidor de produção** sem PR aprovado
- ⛔ **Nunca alterar branch ativa em produção pra "testar"** (Hostinger ou CT 100) — usar worktree e limpar depois
- ⛔ **Nunca editar arquivo direto via SSH** sem commit no git — drift mata governança
- ⛔ **DDL direto em prod** (`ALTER TABLE`, `CREATE/REPLACE PROCEDURE` via SQL prompt ou phpMyAdmin) sem migration — o check `procedure_drift` em `jana:health-check` detecta e alerta; o `ProcedureDriftSnapshotTest` quebra em CI (US-COPI-092, ADR 0094 §5 SoC brutal)
- ⛔ **Nunca rodar daemons no Hostinger** (Reverb, Centrifugo, Horizon, autossh, Meilisearch). Pra daemons → CT 100
- ⛔ **Nunca rodar `git worktree remove` (COM OU SEM `--force`) no Windows com QUALQUER junction — `vendor/` OU `node_modules/` — ainda presente no worktree.** A junction NTFS é seguida pelo delete recursivo → **esvazia o alvo REAL do repo principal** (`vendor/` 318MB → 0B, ou `node_modules/` ~700 pacotes → 0, em segundos). **O `--force` NÃO é a causa** — o `remove` sem flag também segue a junction (incidente 2026-07-14, sessão wizardly-sammet: `git worktree remove` sem `--force` esvaziou o `node_modules` real; recuperado via `npm ci`). Sequência segura obrigatória: (1) **remover a junction primeiro** com método robusto — PowerShell `(Get-Item '<worktree>\<link>').Delete()` **ou** `MSYS_NO_PATHCONV=1 cmd //c "rmdir <worktree>\<link>"`; ⚠️ `Remove-Item <worktree>\vendor -Force` e `rmdir` cru pelo Git Bash **quebram por MSYS path mangling** (o `\` vira `/`, o comando falha silencioso e a junction FICA); (2) **confirmar o alvo intacto** — `ls vendor/laravel/` (ou `ls node_modules/<pkg>`) do repo **PRINCIPAL** deve listar conteúdo; (3) só ENTÃO `git worktree remove <worktree>`. Detalhes + recovery em [`memory/requisitos/Infra/PEGADINHA-junction-vendor-worktree-windows.md`](requisitos/Infra/PEGADINHA-junction-vendor-worktree-windows.md). Caí 2026-05-11 (vendor) + 2026-07-14 (node_modules) — recuperar demora 3-5min (`composer install` / `npm ci`)
- ⛔ **PowerShell 5.1 `Set-Content -Encoding utf8` grava UTF-8 COM BOM** (`EF BB BF` prefix), NÃO UTF-8 puro. PHP não interpreta `<?php` quando há BOM antes → arquivo vira HTML output, namespace declaration falha, prod CRASHA com erro `Namespace declaration statement has to be the very first statement`. Catalogado 2026-05-16: hotfix #984 corrigiu 5 arquivos (CmsController.php + 4 Crm/Entities) quebrando `oimpresso.com` inteiro. **Caminhos seguros pra escrever PHP/JS/MD/TS em PowerShell:** (a) `[System.IO.File]::WriteAllText($path, $content, (New-Object System.Text.UTF8Encoding $false))` — UTF8 sem BOM explícito; (b) PowerShell 7+ `Set-Content -Encoding utf8NoBOM`; (c) **Python via `python -c`** — mais robusto cross-platform (decoda UTF-16/UTF-8-sig/UTF-8 corretamente). NUNCA usar `Set-Content -Encoding utf8` sem o sufixo `NoBOM` em PS 5.1. Validar pós-write: `file <path>` deve dizer "UTF-8 text" sem "with BOM"
- ⛔ **NUNCA re-postar branch protection / `required_status_checks/contexts` com payload JSON inline no shell Windows** (PowerShell 5.1/cmd.exe re-encodam não-ASCII → nomes chegam ao GitHub com double-encoding UTF-8 mojibake). Catalogado 2026-07-02 (~11:22–11:59 UTC): os 23 required contexts de `main` foram re-postados com mojibake (ex: `PHPStan / Larastan Â· ratchet vs baseline`, `ConstituiÃ§Ã£o`) durante restauração de protection pós-rewrite — os 10 contexts com não-ASCII (`·` U+00B7, `ç`, `ã`, `⇔`) nunca eram satisfeitos por check-run nenhum → **TODO merge em main deadlockado** (`mergeStateStatus BLOCKED` com 54/54 checks verdes). **Caminho canônico:** gerar arquivo UTF-8 **sem BOM** com os nomes lidos de [`governance/required-checks-baseline.json`](../governance/required-checks-baseline.json) e passar via `gh api --input <arquivo>` — NUNCA `-f`/`-F`/heredoc inline pelo shell. **Validação pós-PUT obrigatória:** `node scripts/governance/protection-drift.mjs` (compara os nomes string-exata vs baseline e diagnostica par mojibake `missing`↔`extra`) — contagem "23 contexts" via GET NÃO prova nada (o mojibake mantém a contagem). Mesma família: "execSync no Windows=cmd.exe quebra `--jq`", "red-lock por nome torto incl. `·` U+00B7" ([handoff 2026-06-30](handoffs/2026-06-30-1715-tier0-anchor-gates-armados-required.md)) e a lição BOM acima. Receita completa da janela force-push→restauração em [`memory/requisitos/Infra/RUNBOOK-branch-protection.md`](requisitos/Infra/RUNBOOK-branch-protection.md) §Janela de force-push
- ⛔ **Testes (Pest) e análise estática (PHPStan/Larastan) NUNCA rodam na máquina local nem no Hostinger — SEMPRE no CT 100** (container `oimpresso-staging`: tem CPU/RAM + stack completo incl. OTel SDK/larastan `require-dev`). Wagner textual 2026-06-01: *"os testes não devem ser feito local, as maquinas não suportariam faça no ct 100 obrigatoriamente la tem recursos para isso. é o lugar correto anote na memória para não errar denovo"*. **Reincidi no MESMO dia** (tentei PHPStan local, `php` nem está no PATH do bash + junction `vendor` falhou) → Wagner: *"erro denovo coloque nas proibições ou crie um gatilho"*. **Caminho canônico:** `tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging php artisan test --filter=X"` (ou `vendor/bin/phpstan analyse <path> --memory-limit=1G`). CI GitHub Actions continua o gate de merge. ⚠️ **O que o CT 100 É (medido 2026-07-28 — esta redação SUPERSEDE a de 07-27, que errava em duas frentes):** a suíte roda contra o **MySQL** `oimpresso-staging-db`, database `oimpresso_staging` — e **sempre rodou**. O `<env name="DB_CONNECTION" value="sqlite"/>` do [`phpunit.xml:75`](../phpunit.xml) **não** tem `force="true"`, logo **não sobrepõe** a env `DB_CONNECTION=mysql` que já vem do container. Sonda dentro do próprio processo de teste: `driver=mysql name=mysql database=oimpresso_staging env='mysql'`. Corolário: o `-e DB_CONNECTION=mysql` do comando canônico **é no-op** (fica só por clareza). O que faltava nunca foi a conexão — era o **schema**: até 07-27 a database tinha **15 tabelas** e nenhuma `business`, e todo teste do núcleo **pulava com exit 0**. **Provisionado em 2026-07-28** pela receita do CI ([`pest-mysql-setup`](../.github/actions/pest-mysql-setup/action.yml), sem inventar um 3º jeito de semear): baseline [`database/schema/mysql-schema.sql`](../database/schema/mysql-schema.sql) + `migrate` + seed `biz=1`/`biz=2`. Estado: **377 tabelas · 820 migrations · business=2**. Prova: `ImpostosGuardTest` saiu de `4 skipped (0 assertions)` para `4 passed (30 assertions)`. ⚠️ **Duas ressalvas que NÃO caducaram:** **(1) skip continua saindo exit 0** — `"0 failed"` nunca prova execução, leia *assertions* (§5 2026-07-24 · LC-13). **(2) CT 100 ≠ CI, e verde lá NÃO substitui o gate de merge:** cada lane de CI cria DB **fresco**; aqui a database **persiste** entre runs, então teste que assume estado vazio, que depende de ordem, ou que limpa por `delete` se comporta diferente. Primeiro run completo do Financeiro (07-28): **418 passed · 90 failed · 52 skipped (2133 assertions)** — as 90 concentram-se em causas de ambiente, não em 90 regressões: baseline de junho/2026 defasado do código (ex. `transactions.deleted_at` inexistente), `resources/css/cowork-financeiro-bundle.css` ausente no checkout do container, e limpeza por `delete` barrada por regra de domínio (`fin_titulos não permite delete`). O checkout montado no container **fica atrás do `main`** e costuma ter alterações não-commitadas de outra sessão — **não dê `git pull` lá sem combinar**, e lembre que o resultado reflete aquele checkout, não o `main`. E ele **se move**, logo data nenhuma serve como estado: na redação de **2026-07-28** este parágrafo registrava `2026-07-23`; medido de novo em **2026-09-21 12:15Z** estava em `e57b78bf5` (commit de 2026-09-21, branch `main`, **32 commits atrás** de `origin/main`, **5 arquivos sujos** — incl. `.env.bak-*`, `core.1` e um `.php.bak-medicao`). Os dois são fato datado e **nenhum deles é o estado de hoje** — meça antes de usar, nunca cite a data deste parágrafo: `tailscale ssh root@ct100-mcp 'docker exec oimpresso-staging sh -c "cd /var/www/html && echo -n SHA=; git rev-parse --short HEAD; echo -n DATA=; git log -1 --format=%cd --date=short; echo -n BRANCH=; git rev-parse --abbrev-ref HEAD; echo -n ARQUIVOS_SUJOS=; git status --porcelain | wc -l"'` ⚠️ **sem substituição de comando no payload**: dentro do `ssh '… docker exec … sh -c "…"'` ela é expandida pelo shell do **host CT 100**, que não está num repo git — devolve `fatal: not a git repository` e um contador `0` falso, com cara de resultado (é a §5 2026-07-17, vazio de instrumento lido como ausência do fato). **Gatilho ativo (defesa em profundidade):** hook PreToolUse [`.claude/hooks/block-test-fora-ct100.mjs`](../.claude/hooks/block-test-fora-ct100.mjs) (Node cross-plataforma — porte do `.ps1`, roda no Mac/Linux do time MCP; o matcher é do `.claude/settings.json` e não se restateia aqui — LC-10; em 2026-09-15 ele passou a alcançar também o tool `Monitor`, bite-test com payload real: suíte local → exit 2, benigno → exit 0) bloqueia `php artisan test` / `vendor/bin/{pest,phpstan,phpunit}` / `composer {test,pest,phpstan,larastan}` fora do CT 100. Escape valve emergência Wagner: incluir `test-local-override` no comando. Ref [`memory/reference/feedback-testes-no-ct100-nao-local.md`](reference/feedback-testes-no-ct100-nao-local.md) + [ADR 0062](decisions/0062-separacao-runtime-hostinger-ct100.md). ⚠️ **EMENDA 2026-09-18 — a ressalva (2) tem um vetor que ela não previa: a MUTAÇÃO DELIBERADA, e nele o sinal de perigo é o VERDE.** A (2) fala de teste que *sofre* com o estado persistido ("assume estado vazio, depende de ordem, limpa por `delete`"). Este é o inverso: o teste **produz** o estado. Ao bite-testar um guard Tier 0 — removendo o `->where('business_id', ...)` para provar que a defesa morde —, o `store()` **aceitou e PERSISTIU** o registro cross-tenant; o run seguinte caiu com `UniqueConstraintViolation` **já com a produção restaurada**, parecendo defeito do fix. **A intuição joga contra:** muta-se esperando **vermelho**, então o verde lê como "não mordeu / mutação fraca" — quando é o sinal de que **o dado entrou no banco**. Em CI isso é invisível por construção (cada lane cria DB fresco); no CT 100 a database **persiste**, e o lixo aparece **um run depois**, com aparência de outra causa — e o banco é compartilhado, logo a vítima pode ser **outra sessão** (é a [LC-12](LICOES_CODE.md) no eixo *escrever*, depois dos eixos *destruir* e *ler*). **A regra:** mutação que pode ESCREVER só roda no CT 100 dentro de transação revertida, ou contra o tenant fictício **98** ([ADR 0358](decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) com limpeza declarada **antes** de mutar — e, obtido **verde** onde se esperava vermelho, o primeiro ato é conferir se houve escrita (`SELECT` no alvo), nunca reforçar a mutação. Corolário de diagnóstico, porque é o que custa caro: **falha no run N+1 logo após uma rodada de mutação tem a rodada como primeiro suspeito**, não o fix que já foi restaurado.

## Código

- ⛔ **Não modificar tabelas core UltimatePOS** (`users`, `business`, `employees`) sem bridge table
- ⛔ **Não fazer UPDATE/DELETE em `ponto_marcacoes`** — append-only por força de lei (Portaria 671/2021). Use `Marcacao::anular()`
- ⛔ **Não remover triggers MySQL de imutabilidade** sem abrir ADR justificando
- ⛔ **Não criar nova tecnologia/dependência** sem registrar ADR
- ⛔ **Não responder em inglês** — Wagner+Eliana são brasileiros, preferem PT-BR
- ⛔ **Não assumir completude** — Wagner valoriza economia de crédito; confirme escopo com perguntas curtas antes de implementar massivamente
- ⛔ **Não remover shim `App\View\Helpers\Form`** sem antes migrar ~6.4k chamadas Blade `Form::`
- ⛔ **Identificadores MySQL >64 chars** — sempre passar nome explícito em índices compostos
- ⛔ **NUNCA buscar secret (token/API key/password/SSH key/credential) sem consultar `memory/_INDEX-SECRETS.md` PRIMEIRO**. Falha 2026-05-28: agente declarou Tier 0 gap "token Hostinger inacessível" sem ter pesquisado memory canon. O token estava catalogado no canon, mas o agente não consultou. Wagner cobrou: *"tem api da hostinger na memoria"* + *"arrume essa memoria, não esta indexada?"*. (Fonte canônica hoje: CT100 `/root/.hostinger-api-token` + Vault — o legado `memory/claude/` foi purgado na auditoria 2026-06-07.) Skill canon `memory-first-secret-search` Tier A bloqueia. Ordem fixa: (1) Read `_INDEX-SECRETS.md` → (2) follow ponteiro → (3) se 🔴 EXPIRED registra rotação. Pular = violação Tier A.
- ⛔ **NUNCA escalar pro Wagner ação automatizável (hPanel, painéis web, copy-paste secret no chat)** se existe API/CLI documentada. Falha 2026-05-28: agente pediu Wagner criar A record no hPanel quando ADR 0045 já dava receita exata via Hostinger DNS API. Wagner alertou 3× nesta sessão "não pede o que pode fazer". Skill canon `hostinger-dns-autonomy` Tier A lista 6 paths pra buscar token Hostinger antes de "desistir" — se TODOS falharem, registra Tier 0 gap, NÃO escala. Princípio: Wagner NÃO é helpdesk do agente. Ref [PROTOCOLO-WAGNER-SEMPRE](reference/PROTOCOLO-WAGNER-SEMPRE.md) regra 1, skill `publication-policy`, skill `hostinger-dns-autonomy`

## Tier 0 gaps catalogados (precisam ADR estrutural pra unblock)

### 2026-05-28 — Token Hostinger API inacessível ao agente autônomo

**Bloqueador:** ADR 0045 (DNS API canônica) prevê uso programático mas token "Claude da hostinger" só vive encrypted no Vaultwarden `db.sqlite3` (CT 100). 6 paths skill `hostinger-dns-autonomy` testados, TODOS retornaram MISSING:
1. `/root/.hostinger-api-token` CT 100 — vazio (file pronto, Wagner não colou)
2. `~/.hostinger-api-token` Hostinger — não existe
3. ENV `HOSTINGER_API_*` `.env` Hostinger — não set
4. Containers CT 100 com env Hostinger — nenhum
5. `bw` (Bitwarden CLI) — não instalado, sem session
6. ENV CT 100 root sources — não set

**Único arquivo `docker-host/.env` tem `VAULTWARDEN_ADMIN_TOKEN`** mas admin panel não dá acesso a items de outros users (só management). Items encrypted com master pass de cada user.

**Impacto:** agente bloqueia em qualquer ação DNS Hostinger (criar subdomínio, alterar A/CNAME/MX). Cada incident requer Wagner colar token novamente (violação setup único irredutível).

**Soluções estruturais propostas (ADR pendente):**
- **A)** Setup único irredutível: Wagner cola token UMA VEZ em `/root/.hostinger-api-token` CT 100 chmod 600. Skill `hostinger-dns-autonomy` força agente a SEMPRE ler de lá daí em diante. Rotação anual via Wagner re-cola.
- **B)** Vaultwarden API key user-level: Wagner cria service account "claude-agent" + API key + setup `bw` CLI no CT 100 + script `get-secret.sh`. Agente lê qualquer secret via `bw get item <slug>`. Setup 30min uma vez. Bonus: extensível pra outros secrets (Asaas, Sicoob, etc).
- **C)** Migrar pra Hashicorp Vault / Doppler / 1Password Connect — over-engineering pra startup, descartado.

**Recomendação:** B (Vaultwarden API key) — escalável + Wagner setup só 1× pra todos secrets futuros.

**Status (2026-07-12):** Opção B ESCOLHIDA + mecanismo implementado (parte Claude). `bw` CLI instalado no CT 100 (`/usr/bin/bw` v2026.6.0) apontando pra `vault.oimpresso.com`; script canônico `scripts/infra/get-secret.sh` deployado em `/root/bin/get-secret.sh` (smoke: exit 3 = NÃO CONFIGURADO com instrução clara). Skill `hostinger-dns-autonomy` Path 1 + `INFRA-ACESSO-CANON.md` + `_INDEX-SECRETS.md` atualizados. **Falta SÓ Wagner (setup 1×):** criar user `claude-agent` no Vaultwarden admin + gerar API key + colar `BW_CLIENTID`/`BW_CLIENTSECRET`/`BW_PASSWORD` em `/root/.vaultwarden-agent-creds` (chmod 600) + compartilhar itens de segredo. Depois disso o gap fecha (DoD: `get-secret.sh hostinger-api-token` retorna o token).
- ⛔ **Não suba código sem alertar pré-requisitos e riscos**. Histórico de crashes:
  - 2026-04-18: scaffold incompatível
  - 2026-04-19: PHP 8 em servidor PHP 7.1
  - 2026-04-21: módulo desativado após upgrade 6.7
- ⛔ **Não criar `Modules/X/Tests/` sem registrar em `phpunit.xml`** — testes ficam no repo mas CI nunca roda → falsa cobertura

## Design System / Pacote Cowork novo (Tier 0 — sessão 2026-05-18 Wagner)

> Catalogado após 3 tentativas falhas no Financeiro ([PR #1085](https://github.com/wagnerra23/oimpresso.com/pull/1085) → [#1091](https://github.com/wagnerra23/oimpresso.com/pull/1091) → [#1092](https://github.com/wagnerra23/oimpresso.com/pull/1092)) onde cherry-pick incremental de classes deixou drawer/painéis quebrados (cores erradas, abas faltando, textos colados). Wagner palavras textuais 2026-05-18: *"não deu certo, acredito que deva copiar o css na integra do financeiro. depois ver o que precisa fazer para integrar. 3 vez que errou. e deu certo nos outros módulos quando na primeiras vez do modulo copiar tudo. e depois customizar."*

- ⛔ **Cherry-pick incremental** de classes CSS do bundle Cowork pra módulo recém-chegando — banido. PRIMEIRA aplicação = COPIAR `styles.css` INTEIRO do bundle direto pro projeto (`resources/css/cowork-<modulo>-bundle.css`). Customização Inertia/React vem DEPOIS. Cherry-pick gasta 3-5 ondas iterando bugs visuais que Wagner reabre.
- ⛔ **Misturar bundle copy com customização Inertia/React em mesma PR** — separar: 1 PR de bundle copy ("base canônica") + N PRs de customização. Bundle deve passar smoke independente antes de qualquer Edit em `.tsx`.
- ⛔ **Aplicar bundle Cowork SEM scopear** — bundles trazem classes globais (sem `.fin-curadoria` wrapper). Validar que classes não colidem com outros módulos: se colidir, importar bundle com `@scope` ou `@layer` específico do módulo.
- ⛔ **Esquecer de validar com Chrome MCP CSS computed** pós-merge bundle copy — `feedback-brave-mcp-primeiro-sempre.md` aplica em dobro: bundles novos exigem screenshot + smoke antes de declarar pronto.

**Detalhe completo (procedimento canônico 7 passos + quando aplicar + validação histórica + o que falhou no Financeiro)** em [`memory/reference/feedback-cowork-bundle-aplicar-inteiro.md`](reference/feedback-cowork-bundle-aplicar-inteiro.md).

**Validado historicamente (referência):** Vendas (Sells/Index, Sells/Create), Pedidos (POS layout v1), Cockpit (AppShellV2) — todos primeira aplicação foi bundle inteiro.

---

## Memória/governança

- ⛔ **ZERO auto-mem privada legada** ([ADR 0061](decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md) + [ADR 0131](decisions/0131-tiering-memoria-canonico-local-segredo.md)). Hook `block-automem.mjs` (Node cross-plataforma — ex-.ps1) BLOQUEIA `Write/Edit` em `~/.claude/projects/*/memory/*.md`. **Escape valves legítimas (ADR 0131):** (a) `~/.claude/oimpresso-local/**` pra máquina-local pessoal; (b) Vaultwarden pra segredos. Critério: segredo? → Vaultwarden; só seu? → oimpresso-local; time precisa ver? → git canônico
- ⛔ **Não duplicar info entre sistemas.** Git é canônico; MCP é cache governado
- ⛔ **ADRs CANON são append-only — com três exceções, todas por label e por-PR.** Por padrão, NUNCA editar accepted records: criar nova com `supersedes: [N]`. CI `governance-gate.yml` Job 1 (Mecanismo #2 ENFORCEMENT) bloqueia merge de PR que tenha status `M`/`R*` em `memory/decisions/NNNN-*.md` ou `memory/handoffs/*.md`. **As exceções:** `adr-metadata-normalization` libera só frontmatter ([ADR 0257](decisions/0257-adr-status-lifecycle-kind-modelo-canonico.md)) · migração legacy→canônico com corpo intacto (ADR 0297) · **`adr-body-edit-W` libera o CORPO, por autorização [W]** ([ADR 0377](decisions/0377-append-only-adr-excecao-por-label-emenda-0094.md), Constituição v1.3.0). Todas **fail-closed**: label ausente ⇒ bloqueio normal. E todas liberam **mexer**, nunca **falsificar** — ponteiro que apodreceu se atualiza, afirmação sobre o que era verdade numa data se preserva. ⚠️ **Handoffs não têm exceção.** Localmente o hook `block-memory-drift` também barra e **não lê label** (roda antes de existir PR): escape `OIMPRESSO_MEMORY_OVERRIDE=1`, que ele mesmo documenta. CONSTITUTION editada exige label `constitution-amendment` + `audit-*.md` no mesmo PR (§10.4 Cascade Review). Runbook: [RUNBOOK-governance-gate-ci.md](requisitos/Infra/RUNBOOK-governance-gate-ci.md).
- ⛔ **Tasks NÃO em markdown.** Estado vivo via tools MCP (`cycles-active`, `tasks-list`) — CURRENT.md/TASKS.md REMOVIDOS ([ADR 0070](decisions/0070-jira-style-task-management-current-md-removed.md))
- ⛔ **NUNCA pular `brief-fetch` no início de sessão** — Tier A bloqueador via skill `brief-first` (custo trivial ~3k tokens, cache 5min, economiza ~27k tokens de exploração). Sintoma de degradação clássico: Claude começa a trabalhar via `my-work`/`tasks-list`/Read sem ter chamado brief antes → opera com dados parciais → gera plano duplicado. Catalogado sessão 2026-05-13 (Claude gerou plano de paralelização de backlog que duplicava ROADMAP existente porque não tinha brief). Auditável: se hoje você (Claude) não chamou `brief-fetch` antes de outra tool MCP/Read no início, é violação.
- ⛔ **NUNCA criar arquivo em `memory/` sem `Glob`/`Grep` antes** pra checar duplicação. Especialmente: session logs (`memory/sessions/YYYY-MM-DD-*.md`), planos por módulo (`memory/requisitos/<Mod>/*.md`), ADRs (`memory/decisions/*.md`). Se já existe similar, EDITA o existente — não cria novo. Catalogado sessão 2026-05-13.
- ⛔ **Artefato de DESIGN** (`.html`/protótipo/relatório *meta* do Cowork) **segue as mesmas duas regras acima** — não-duplicação (1 tema = 1 doc; edita o existente, nunca `vN.html`) + append-only/trilha-do-tempo (rodapé de evolução + lápide ao arquivar). Versão escopada + exemplos em [`memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md §7.1`](../memory/reference/prototipo-ui/CLAUDE_DESIGN_BRIEFING.md). Origem: Cowork 2026-06-01 (L-21/L-22).
- ⛔ **NUNCA commitar valores BRL** (R$, MRR, totais, valor por mês) em `memory/`, `*.md` canon, PR body, ou commit message. **Só Wagner/Eliana têm acesso a valores via git** — Felipe/Maiara/Luiz veem **escopo, contagens, estrutura** (108 subs, 1311 invoices, etc) mas NÃO valores monetários do que foi migrado. Origem: Wagner regra explícita 2026-06-08 *"maiara felipe e luiz não podem ter acesso a nada de valores no git. pode saber o que migrou mas não saber o conteudo (valores)"*. **Reincidência custou:** sessão 2026-06-08 vazei valores em handoff + session + SPEC + 08-handoff (PRs #2433/#2434). Recuperação: redact forward #2435 + `git filter-repo --replace-text 'R\$\s?\d[\d.,]*' → 'R$ [redacted Tier 0]'` em **5.033 commits** + force-push `main` (allow_force_pushes habilitado temporariamente via gh API + restaurado). Custo defesa: ~30min + branch protection window aberta. **Pattern futuro:** se precisar comunicar valor → mencione "[redacted Tier 0]" ou comunique fora-banda (chat Wagner direto, não git). Para reforço mecânico, considerar hook PreToolUse `block-brl-values-in-memory.ps1` que detecta `R\$\s?\d` em Edit/Write de `memory/**/*.md` e bloqueia.

> **EMENDA 2026-09-18 — o escopo da regra acima ([ADR 0407](decisions/0407-regra-brl-protege-valor-de-cliente-no-canon-nao-numero-em-artefato.md)).**
> O fato de 2026-06-08 fica como está: o eixo é **acesso do time a valor de CLIENTE**, e ele
> vale integralmente em `memory/`, PR body e commit message. O que muda daqui pra frente é o
> alcance da MÁQUINA, que varria o repo inteiro e por isso acusava número que não é dado de
> negócio. [W] 2026-09-18, textual: *"não é só aí que devem ser as exceções, a regra deve ser
> reinterpretada no sistema inteiro"*.
> **Fora do eixo, por construção:** artefato de **design** (`prototipo-ui/` — já isento desde
> 2026-08-21 — e `governance/design/`, que é a medição dele: medir tela de ERP captura dinheiro
> por construção), **vetor de asserção** em teste/fixture, e **string de UI** no código. Para os
> dois últimos a isenção segue **por substring no allowlist**, caso a caso — não por pasta —,
> porque é neles que um valor real pode aterrissar sem parecer. Residual declarado na ADR.

## Comportamento Claude (sessão)

- ⛔ **Após Wagner cortar minha proposta 1x, PARAR e PERGUNTAR** — não re-inflar com "versão refinada". Re-inflar é não-ouvir disfarçado de iteração. Sessão 2026-05-13 teve 3 cortes consecutivos (Wagner cortou skill+subagent → cortou modo brabo → cortou estado-da-arte complexo) antes de Claude obedecer; ROI cortado em cada inflação. Sinal de degradação comportamental — ver `memory/how-trabalhar.md` §"Reconhecer degradação de sessão".
- ⛔ **Não usar tom inflado falso-confiante** — "P0 fatal", "consultor brabo", "auto-derrota" sobre premissas não validadas (taxa de revisão <90d, ROI, etc) é teatro. Wagner detecta. Brevidade + honestidade > drama performado.
- ⛔ **Não devolver ao [W] decisão que é MINHA** — pedido com verbo de ação (*conserte/faça/aplique/iguale*) já traz a autorização do escopo (R11). Escolha de **técnica** (CSS, layout, estrutura, algoritmo) se resolve **medindo e aplicando** — o relatório diz o que escolhi e a que custo, nunca um menu de opções + "aguardo decisão", que entrega **zero** e deixa o defeito em prod. A pergunta que separa: é sobre **o QUE** fazer (dele) ou **o COMO** (meu)? ⚠️ Segue intacto o que é soberania real: **R10** (merge), **valor/estoque** (dupla prova + antes→depois), **copy de contrato**, token/componente novo do DS, e *o quê* construir. [W] 2026-08-24, textual: *"faça ficar igual. não é decisão minha, não me pergunte."* Ver [LC-28](LICOES_CODE.md) + [ADR 0282](decisions/0282-protocolo-v2-colapso-ratificacao.md) §0.1 (o Code GERA, não espera).
- ⛔ **Não esquecer `TodoWrite` em tarefas multi-step ≥3 passos** — sintoma de degradação. Sessão 2026-05-13 sistema lembrou 2x via reminder.
- ⛔ **NÃO sugerir Baileys 6.7.9 ou "esperar Baileys 7.0.0 final"** — Wagner decidiu migração 7.x irreversível (informado 3× em 13/14/15-mai). Próxima ação esperada: EXECUTAR migração (PR, runbook, deploy), nunca re-debater. Issues rc abertas são gerenciadas DURANTE execução, NÃO citadas a priori como bloqueio. Detalhes + histórico das 3 regressões em [memory/reference/feedback-baileys-7x-decisao-irreversivel.md](reference/feedback-baileys-7x-decisao-irreversivel.md). Wagner palavras textuais: *"se reclamar de novo que ele é rc vai ser muito desagradavel."*

## Processo MWART canônico — único caminho ([ADR 0104](decisions/0104-processo-mwart-canonico-unico-caminho.md))

- ⛔ **Caminho alternativo de MWART** — Edit/Write em `resources/js/Pages/<Mod>/<Tela>.tsx` SEM `memory/requisitos/<Mod>/RUNBOOK-<tela-kebab>.md` existir. Hook `block-mwart-violation.mjs` (Node cross-plataforma — ex-.ps1) bloqueia em runtime. ⚠️ **Atualização 2026-06-11 (ADR 0271 onda 2):** o CI `mwart-gate.yml` foi **deletado** (era soft `continue-on-error`, só comentava — teatro). A régua viva de cobertura de tela é o `casos-gate` (required, ADR 0264) + `screen-coverage`. O enforcement de RUNBOOK segue só via hook runtime — e ele **não tem override**. ⚠️ **Corrigido 2026-08-12:** esta linha oferecia um *override de runtime* via comentário em PR (forma exata não reproduzida aqui de propósito — é canon always-on, e instrução falsa copiável é o próprio vetor) — **nunca houve handler** (o hook tem zero `process.env` e só sai por `exit 2`) e não poderia haver: `/mwart-override` é registro **humano** no PR, exceção de **processo** que vira ADR per-tela `lifecycle: historical` (ex. [0112](decisions/0112-mwart-excecao-whatsapp-settings-fix-bugs-2026-05-09.md), [0177](decisions/0177-mwart-excecao-cliente-show-wave-paralela.md)), e nenhum workflow processa `issue_comment`; o hook é **PreToolUse** — dispara antes de existir PR pra comentar. O único caminho é fazer a F1 e criar o RUNBOOK
- ⛔ **F2 BACKEND BASELINE sem Pest 5+ fixtures** do `store()` antes de mexer — gera regressão silenciosa
- ⛔ **F4 QA sem smoke biz=1** — usar biz=4 (cliente) em smoke = grave. Essa metade segue **intacta** e reforçada: a [ADR 0358](decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) põe biz=4 como **proibido sem exceção** em teste, fixture, smoke ou exemplo. ⚠️ Mas **teste automatizado** (Pest/CI/CT 100) **não** roda mais em biz=1 — é o tenant fictício **98** (a 0358 supersede a `0101-tests`, que fixava biz=1 e foi esquecida fisicamente). O biz=1 que a 0358 preserva é o **smoke fiscal manual contra SEFAZ** (§Carve-out); ela **não reexaminou** o smoke de *tela* do F4, então aqui o biz=1 permanece por herança do MWART, não por endosso da 0358 — se isso incomodar, é decisão [W], não conserto silencioso
- ⛔ **F5 CUTOVER sem aviso prévio cliente + canary 7d** — ROTA LIVRE 99% volume, surprise = perda

## Multi-tenant Tier 0 IRREVOGÁVEL ([ADR 0093](decisions/0093-multi-tenant-isolation-tier-0.md))

- ⛔ **`business_id` global scope obrigatório** em toda Eloquent Model que toca dados de negócio
- ⛔ **Não usar `withoutGlobalScopes`** sem comentário `// SUPERADMIN: <razão>`
- ⛔ **Job assíncrono SEMPRE passa `$businessId`** no constructor — `session()` não funciona em fila
- ⛔ **Tabela de negócio nova obrigatoriamente** tem `business_id` indexado + FK
- ⛔ **PII reais (CPF/CNPJ cliente) NUNCA em PR/commit/log** — use `[REDACTED]` ou `PiiRedactor`
- ⛔ **NUNCA hardcode `if ($business_id === N) return` pra esconder/liberar módulo do sidebar.** Habilitar/desabilitar feature por business é SEMPRE via UI canônica (zero deploy code) — pareia conceitualmente com `business_id` global scope, Wagner 2026-05-18: *"Regra basica junto com Business_id acho que não porderia ser diferente"*. **TRÊS CAMADAS INDEPENDENTES** (todas precisam estar OK pra item aparecer no sidebar):
  - **Camada 1 — Módulos nWidart por BUSINESS** (`Modules/X/`): Financeiro/CRM/WooCommerce/Governance/etc. UI: `/superadmin/packages/{id}/edit` → marcar/desmarcar `X_module` no `package_details` + **marcar tb "Atualizar inscrições existentes"** (sem isso só pacote muda, NÃO subscription ativa). Code: `ModuleUtil::hasThePermissionInSubscription($business_id, 'X_module', 'superadmin_package')`. **Quem edita:** Superadmin (Wagner) — vê todos businesses.
  - **Camada 2 — Módulos core UltimatePOS por BUSINESS**: Despesas (`expenses`) / Pedidos (`service_staff`) / Cocina (`kitchen`) / Mesas (`tables`) / Reservas (`booking`) / etc. UI: `/business/settings` → aba "Recursos do negócio" → checkboxes. **Pegadinha:** só user DO PRÓPRIO business edita via essa rota (Wagner@biz=1 NÃO edita biz=4 por aí). Wagner afirma 2026-05-18 que existe **`/superadmin/business/{id}/settings`** (verificar próxima sessão — Claude não localizou rota; doc canon registra como afirmação). Code: `in_array('expenses', session('business.enabled_modules'))`.
  - **Camada 3 — Permissions Spatie por USER/ROLE dentro do business** (granular feature-level): `financeiro.access`, `financeiro.dashboard.view`, `financeiro.contas_receber.baixar`, `governance.dashboard.view`, `crm.access_proposal`, etc. **260+ permissions catalogadas em `/roles/{id}/edit`**. Origem: método `user_permissions()` em cada DataController do módulo. UI: `/roles/{id}/edit` → checkboxes por feature. Code: `auth()->user()->can('X.permission')`. **Quem edita:** admin do business (não superadmin necessariamente). Wagner 2026-05-18: *"tem permisões por modulos"* — verdade confirmada com 260 checkboxes em prod.
  - **Origem da regra:** Wagner IRREVOGÁVEL 2026-05-18 *"Nuca faça isso, habilitar e desabilitar é compra de pacote no modulo superadmin"* após PR #1077 reverter 6 hardcodes errados (#1073/#1074/#1076). Detalhe completo (lista 24+ chaves Camada 1 + 13 keys Camada 2 + 260+ Spatie permissions Camada 3 + checklist Wagner recorrente + pattern criar gate quando módulo não tem) em [`memory/reference/feedback-habilitar-modulo-por-business.md`](reference/feedback-habilitar-modulo-por-business.md). Defesas: Pest global [`tests/Feature/Architecture/NoHardcodeBusinessIdInModulesTest.php`](../tests/Feature/Architecture/NoHardcodeBusinessIdInModulesTest.php) varre 30+ files no CI; [`tests/Feature/Sidebar/Biz4RotaLivreSidebarTest.php`](../tests/Feature/Sidebar/Biz4RotaLivreSidebarTest.php) anti-regressão dos 5 arquivos sessão 2026-05-18.

## FSM Pipeline Canônico ([ADR 0143](decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) — LIVE prod biz=1 desde 2026-05-12)

- ⛔ **UPDATE direto em `current_stage_id`** (Eloquent `$tx->current_stage_id = X; $tx->save()` ou tinker raw) — trait `GuardsFsmTransitions` em Transaction + JobSheet lança `UnauthorizedActionException`. Use `ExecuteStageActionService::execute(subject, action_key, user, payload)` que aciona `FsmAuthorizationFlag::mark()` singleton ([app/Domain/Fsm/Support/FsmAuthorizationFlag.php](../app/Domain/Fsm/Support/FsmAuthorizationFlag.php))
- ⛔ **Property dinâmica em Eloquent Model com nome ≠ coluna real** (`$model->_flag = true`) — Eloquent interpreta como atributo persistível e SQL UPDATE inclui na cláusula SET → "Unknown column" error. Use singleton estático per-request OU registrar `protected $appends` + accessor (lição hotfix #640 — 2026-05-12)
- ⛔ **`static::observe(ObserverClass)` dentro de `bootXxx()` do trait** — Laravel detecta recursão de boot e lança `LogicException: bootIfNotBooted method may not be called`. Use `static::updating(closure)` que é syntactic sugar de `static::registerModelEvent` (lição hotfix #639 — 2026-05-12)
- ⛔ **Mudar `sale_stage_history.action_id` pra NOT NULL** — entrada "Pipeline iniciado" (via `startPipeline` ou `bulk-start-pipeline`) cria audit log SEM action (transição não veio de action cadastrada). Coluna é nullable desde hotfix #643 (2026-05-12)
- ⛔ **Roles Spatie sem suffix `#{biz}` em UltimatePOS** — tabela `roles.business_id` é NOT NULL com FK pra business; criar role global (sem business_id) viola FK. Use `Role::firstOrCreate(['name' => "{$role}#{$bizId}", 'business_id' => $bizId, 'guard_name' => 'web'])` ou auto-detect via `Schema::hasColumn('roles', 'business_id')` (lição hotfix #624 — 2026-05-12)
- ⛔ **Action FSM `is_critical=true` SEM role cadastrada** em `sale_stage_action_roles` — Service lança `UnauthorizedActionException` (fail-secure). Seed sempre cadastra role pra actions de risco (cancelar_venda, voltar_estagio, iniciar_producao)
- ⛔ **NFe cancelada via SEFAZ `forceDelete()` em `nfe_emissoes`** — número permanece usado oficialmente (CONFAZ SINIEF 07/2005 Art. 14). Marca status `cancelada` + permanece no banco. Apenas `rejeitada/erro_envio` viram status `inutilizada` (`denegada` está registrada na SEFAZ e mantém o status, lote 0.3 NfeBrasil 2026-11-10) (preserva registro, NÃO hard delete)
- ⛔ **Refund Asaas POST `/v3/payments/{id}/refund` sem flag `ASAAS_REFUND_ENABLED=true`** — RefundCobrancaAsaasJob respeita config; default false em prod = só loga TODO. Wagner ativa manual no .env após validação homolog
- ⛔ **`Mail::raw` ou Mail dispatch em `NotificarClienteCancelamentoJob` sem checar `Contact::canReceiveEmailNotification()`** — LGPD opt-in. NULL=permite (back-compat); FALSE=bloqueia + log. Mesma regra pra WhatsApp via `canReceiveWhatsappNotification()`

## Claim sem evidência (Tier 0 — 6ª camada Governance, sessão 2026-05-17)

> Catalogado após 3 PRs em cascata em 17/mai/2026 ([#1024](https://github.com/wagnerra23/oimpresso.com/pull/1024) → [#1026](https://github.com/wagnerra23/oimpresso.com/pull/1026) → [#1028](https://github.com/wagnerra23/oimpresso.com/pull/1028)) onde Claude declarou "funcionando" sem `curl -sv` em prod. Pesquisa estado-da-arte 2025-2026 (session log purgado na auditoria de memória 2026-06-07 — o conhecimento sobrevive neste parágrafo) identificou pattern canônico Anthropic Mar 2026 (Default-FAIL + Evidence Opening + Sprint Contract upfront).

- ⛔ **"✅ funcionando"** / **"smoke OK"** / **"deploy ok"** / **"está rodando"** SEM cole literal de `curl -sv URL 2>&1 | grep '^< HTTP'` mostrando status code esperado — banido. Status code de cada hop literal, não consequência observável compatível (ex: `redirects=1, final=/login` não distingue 301 do 302).
- ⛔ **`Request::create()` em Pest** como prova de comportamento prod em middleware que olha `path()` — em prod o Symfony strip `SCRIPT_NAME` (`/public/index.php`), test com `Request::create()` não tem SCRIPT_NAME. Use `getRequestUri()` em código, e teste real via `curl -sv` pós-deploy.
- ⛔ **"Pest verde + smoke local Herd"** declarado como "funciona em prod" — Herd (nginx) ignora `.htaccess`, não reproduz LiteSpeed quirks, OPcache validate_timestamps, LSCache. Sempre validar em `https://oimpresso.com/...` real após deploy SSH.
- ⛔ **PR que modifica runtime crítico SEM seção `## Infra Contract` no body** — `.htaccess`, `app/Http/Middleware/`, `app/Http/Kernel.php`, `routes/`, `app/Providers/*ServiceProvider.php`, `bootstrap/app.php` exigem seção obrigatória com (1) happy path curl + status esperado literal, (2) regression adjacent 2-3 rotas, (3) environment delta explícito. CI workflow `infra-contract-required.yml` bloqueia merge. Template canon: [memory/templates/INFRA-CONTRACT.md](templates/INFRA-CONTRACT.md).
- ⛔ **Hook `block-claim-without-evidence.mjs` PreToolUse Bash matcher** (Node cross-plataforma — ex-.ps1; advisory desde [ADR 0224](decisions/0224-hooks-block-vs-advisory-claude-4.8-aware.md), gate real = CI `infra-contract-required.yml`) — avisa `gh pr create`/`gh pr merge --admin`/`git push` em branch que toca infra crítica sem evidência curl/HTTP em PR body, últimos 5 commits, ou `.claude/run/curl-evidence-*.txt` <30min. Escape valve: `<!-- evidence-override: <razão> -->` em PR body, ou `# evidence-override: <razão>` em commit message, ou `$env:OIMPRESSO_EVIDENCE_OVERRIDE='1'` (Tier 0 Wagner emergência).
- ⛔ **Cobertura de 1 caso só** em validação — sempre incluir 2-3 regression adjacent (rotas similares que NÃO devem mudar) pra detectar regressão.
- ⛔ **APÓS qualquer merge de PR que mexa em UI** (`resources/js/Pages/**/*.tsx` · `resources/js/Components/**/*.tsx` · `resources/css/*.css` · `.blade.php` ou Inertia render) — Claude **OBRIGATORIAMENTE** abre Chrome MCP + screenshot + relata o que viu **ANTES de declarar "pronto"/"deployed"/"funcionando"**. **Sem screenshot post-deploy = não está pronto**. Wagner regra reincidente Tier 0: *"sempre estou tendo que fazer isso, os metodos de memória ainda não estão sendo garantidos"* — após `feedback-brave-mcp-primeiro-sempre.md` (instalado 2026-05-15) ter falhado em prevenir 6+ reincidências. Hook bloqueador: [`.claude/hooks/post-merge-ui-smoke-required.mjs`](../.claude/hooks/post-merge-ui-smoke-required.mjs) (Node cross-plataforma — ex-.ps1) detecta `gh pr merge` em PR que tocou UI files e bloqueia próximas declarações `"pronto|deployed|funcionando|ao vivo|live em prod"` no chat até detectar uso de `mcp__computer-use__screenshot` ou `mcp__Claude_in_Chrome__*` nos últimos 5min. Escape: pra mudança backend-only OR docs, mencionar `<!-- no-ui-smoke: <razão> -->` no PR body. Skill pareada (Tier B): [`smoke-prod-evidence`](../.claude/skills/smoke-prod-evidence/SKILL.md).

Skill pareada (cultural, Tier B auto-trigger): [`.claude/skills/smoke-prod-evidence/SKILL.md`](../.claude/skills/smoke-prod-evidence/SKILL.md).

## Ideias avaliadas e DESCARTADAS — não re-propor (registro de regressões · equiv. §5 do PROCESSO_MEMORIA_CC)

> **Por que existe:** o método de design ([`memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md`](../memory/reference/prototipo-ui/PROCESSO_MEMORIA_CC.md) §5) tem um registro de "tentei, reprovou, não repete". O mundo de **código** não tinha equivalente — então uma sessão futura **re-propõe ideia morta** e regride na prática. Este é o §5 do código (Opção B: sistema separado do design, mesmo princípio). **Antes de propor abordagem técnica, conferir aqui; se bater, eu mesmo barro e cito a entrada.**
>
> Estrutura de cada entrada (igual ao §5): **o que foi tentado · por que caiu · o limite (a variante parecida também é proibida)**. Append-only — nada sai daqui sem ADR explícito.
>
> ## Lápide NOVA não escreve `nº N` (2026-09-15 — forward-only)
> Feche a lápide com **`Ocorrência da **LC-NN**.`** — a **classe**, sem número. Nunca
> `Ocorrência **LC-NN nº 158**`.
>
> **Por quê, medido em 2026-09-15:** o número **restateia o que o ledger sabe melhor**, e o
> ledger passou a derivá-lo ([`LICOES_CODE.md`](LICOES_CODE.md): `base:<N>` + 1 por `- **rec**`,
> [PR #7316](https://github.com/wagnerra23/oimpresso.com/pull/7316)) — é literalmente a lápide
> §5 2026-07-17 (*"doc canônico restatear número que outro sistema sabe melhor"*), **mesma
> família**. Some a isso que ele é **escolhido à mão no instante da escrita**: duas sessões
> registrando no mesmo dia escolhem o mesmo N e só um merge manual separa (aconteceu no ledger
> hoje, 156→157→158). E **nenhuma máquina o lê** — varri os 1506 arquivos versionados de
> `.claude/`, `scripts/`, `memory/decisions/` e `memory/reference/`: **zero** o parseiam,
> **zero** instruem escrevê-lo. Ele nasceu por imitação.
>
> **Como referenciar uma lápide** (a convenção que o §5 já usa e que não colide): **data +
> apelido** — *"§5 2026-07-17, drift-sentinel"*. É o cabeçalho `### <data> — <título>`, estável
> e único; o vínculo lápide↔recibo do ledger já é feito **por data** pelo `--reconcile`, não
> pelo número.
>
> **As lápides antigas ficam como estão** (append-only Tier 0): 17 auto-declarações + 1 citação
> legítima em 2026-09-15. Isto vale para lápide NOVA — não é backfill (§5 2026-07-12).

> ⚠️ **Versão de boot (ADR 0492).** Aqui vai só o título de cada lápide (263).
> O LIMITE de cada uma (a regra que previne) está em [`memory/proibicoes.md`](proibicoes.md) §5,
> e a lápide completa em [`memory/licoes-rejeitadas.md`](licoes-rejeitadas.md).
> **Antes de propor gate, hook, script, lint ou mecanismo novo, procure o tema neste índice
> e leia o limite da lápide que bater.** A rule path-scoped `licoes-rejeitadas.md` repete isso
> ao tocar `scripts/governance/`, `.claude/hooks/` e workflows.

#### Índice das lápides (263)

- 2026-06-05 — Roadmap/plano de evolução PARALELO a canon existente
- 2026-06-05 — Teste que deriva do CÓDIGO (tautológico) em vez do contrato
- 2026-06-09 — Domínio de "locação" na Oficina (alucinação herdada do legado)
- 2026-06-29 — Migrar `<select>`→Radix `<Select>` mapeando opções data-driven SEM filtrar valor vazio
- 2026-06-30 — Guarda de âncora de design por NOME/PASTA (denylist OU allowlist) em vez de proveniência por charter
- 2026-07-01 — Gate de CI "charter foi tocado no diff" (charter-sync-gate) pra forçar sync código↔charter
- 2026-07-01 — Re-promover `foundation-ratchet` a required (roadmap Pfr) DEPOIS da 0314 tê-lo demovido
- 2026-07-09 — Workflow render-diff prod×proto em CI (RE-PROPOSTO e re-morto — a lápide canônica é a ADR 0290)
- 2026-07-09 — Sentinela anti-"hard-fail fantasma" em job advisory (premissa falsa)
- 2026-07-09 — Guard de bundle Cowork exigindo `@scope`/`@layer` (100% falso-positivo)
- 2026-07-09 — Dobrar casos+contrato numa catraca de cobertura nova (duplica o `casos-gate` required)
- 2026-07-09 — Frescor por `verificado_em` vs git-mtime (duplica o `briefing-code-staleness`)
- 2026-07-09 — Chokepoint de guard em comando fantasma (`flag:set`) que o fluxo real não atravessa
- 2026-07-09 — Consolidar os dois §5 (código e design) num ponteiro único
- 2026-07-09 — Claims de superioridade "acima do mercado" REFUTADAS (lápides de humildade — não re-alegar sem re-verificar)
- 2026-07-10 — Grade de réguas por decomposição em slices, sem teste de integração (fabrica "0 acima" falso)
- 2026-07-10 — Remover a redeclaração de tokens de domínio nos bundles `.fin-cowork`/`.sells-cowork` (parece "não-redeclarar", reintroduz bug de PORTAL)
- 2026-07-12 — Normalização MECÂNICA em massa de arquivos LEGADOS de `memory/` (backfill de frontmatter)
- 2026-07-15 — Apresentar ACHADO / causa-raiz / correção a partir de LEITURA de código, sem prova e sem varredura
- 2026-07-16 — Importar solução de OUTRO sistema sem checar se o problema existe no NOSSO (3× na mesma sessão)
- 2026-07-16 — Medir a PROPRIEDADE ERRADA e chamar de "verificado"
- 2026-07-15 — Force-migrar os 2 comboboxes async de `Sells` pro canon `Command` (onda combobox)
- 2026-07-17 — Doc canônico RESTATEAR número que outro sistema sabe melhor (oráculo errado)
- 2026-07-17 — Deduzir QUEM RODA (schedule/fila/cron) parseando código, quando o runtime sabe responder
- 2026-07-17 — Verificar cron/daemon em host gerenciado por `crontab -l` (o binário pode não existir → falso "não tem cron")
- 2026-07-17 — Regravar o baseline do `jana:drift-sentinel` pra "real" (o chip C3) — polir um alarme TAUTOLÓGICO
- 2026-07-16 — Gate/label/comentário AFIRMAR o próprio enforcement em tempo presente ("segue advisory", "não bloqueia")
- 2026-07-16 — Eleger US (SPEC) ou UC (casos.md) como CANAL DE PEDIDO do dono (ponto de entrada pré-código)
- 2026-07-17 — "Razão de fidelidade" (nota única) agregando os vereditos do `style-fingerprint` + baseline por tela
- 2026-07-17 — Alegar que "recusar agregar fidelidade é só nosso" é superioridade (REFUTADO — Chromatic já faz)
- 2026-07-17 — Casar custo→PR por SHA (ou Anthropic Analytics API) pra fechar o "órfão" do `agent-cost-per-pr`
- 2026-07-17 — Promover `component-registry-check` a required (ou re-emendar a 0314 per-gate) sem mordida provada
- 2026-07-19 — EMENDA da lápide 2026-07-10 (falácia de composição): a PERGUNTA de integração virou CARIMBO — braço discriminativo obrigatório
- 2026-07-20 — Aposentar mcp-first-warning / charter-validate / modulo-preflight-warning alegando que a skill homônima (Tier B) "já cobre" o hook
- 2026-07-20 — Auto-feed do ledger de aprendizado: as 6 formas rejeitadas de "ler os últimos erros" (S1-estrita · cadeia/família · watermark · Check-em-memory-health · fontes CI-red/reverts/degradação · big-bang)
- 2026-07-21 — Re-importar o modelo oficial Anthropic (Claude Design canvas no CENTRO do fluxo, alimentado por "briefing compilado") como o fluxo de design do oimpresso
- 2026-07-22 — Responder "quais arquivos/artefatos tem a tela" por Glob/leitura em vez da porta viva derivada
- 2026-07-22 — Mover os 6 dicionários de `memory/dominio/` (SINGULAR) para `memory/dominios/` (plural) — DOIS DONOS, não pasta duplicada
- 2026-07-22 — Blindar candidatos de realocação "por julgamento" sem rodar a máquina + afirmar comportamento de extrator por leitura
- 2026-07-23 — Criar um "mapa/porta única da arquitetura de arquivos" (doc + gerador) — os donos JÁ existem; e o 03-architecture.md é fóssil-armadilha
- 2026-07-24 — Citar data de `git log` como recibo sem conferir se o clone é RASO (e o irmão: teste que passa por NÃO-EXECUÇÃO)
- 2026-07-25 — Índice de "porta viva por PERGUNTA" como acelerador do loop de aprendizado (a porta preexistia e não preveniu)
- 2026-07-25 — Detectar "importou solução externa sem checar a premissa" (LC-09) por vocabulário de sistema externo em doc canon
- 2026-07-26 — Medir REINCIDÊNCIA PÓS-GATE comparando data de ocorrência (prosa do ledger) com nascimento do gate (git)
- 2026-07-26 — Comparar `node --check` de dois arquivos em CONTEXTOS DE RESOLUÇÃO DE MÓDULO diferentes (ESM × CJS) e concluir "o agente quebrou"
- 2026-07-26 — Presence-gate que ENVELHECEU EM PRODUÇÃO: critério de "evidência" por string solta (reincidência LC-11, e a primeira que não morreu na origem)
- 2026-07-26 — Lint que acusa `toHaveKey` em teste de contrato como "assert acoplado à chave" (100% FP medido)
- 2026-07-27 — Decidir "o gap P0 está fechado?" por `existsSync` do artefato — o banner do PRÓPRIO loop IA-OS dizia "LOOP FECHADO" com item aberto
- 2026-07-27 — Grade de máquina com denominador INVENTADO + métrica de outro universo lida como veredito (e a hipótese adversarial que a própria auditoria refutou)
- 2026-07-27 — `git stash pop` (ou qualquer consumo de estado GLOBAL do repo) presumindo que a entry do topo é sua
- 2026-07-27 — Ligar o `jana:retention-purge` (varredura automática que anonimiza PII por TTL) — DESCARTADO por [W]: num ERP não se apaga PII
- 2026-07-27 — EMENDA da lápide 2026-07-12: a classe "tocar legado acorda gate diff-aware" tem 3 EIXOS, não só o SPEC
- 2026-07-28 — Declarar "a máquina NÃO existe" a partir de grep estreito — e a resposta NÃO é índice novo
- 2026-07-30 — EMENDA da lápide 2026-07-28 acima: a RECEITA de varredura nasceu CEGA — `rg` não lê dotfile, e é lá que moram os gates
- 2026-07-28 — Validar um gate rodando UM dos modos que o CI roda, e chamar de verde
- 2026-07-28 — Lint que detecte "mensagem passada como NEEDLE" em `toContain` (o defeito é real; o lint cai na lápide do `toHaveKey`)
- 2026-07-28 — Teste que afirma "registrado" medindo `app(Class::class)` — 2 comandos mortos escondidos por 2,4 meses (3ª instância LC-11 em produção)
- 2026-07-28 — Medir cobertura de um glob de CÓDIGO com o pathspec do git (`*` atravessa `/`, `glob()` do PHP não)
- 2026-07-29 — Âncora "estrutural" que compara LITERAL DE FORMATAÇÃO (e o vão "rodou e falhou" que a escondeu por baixo do watchdog)
- 2026-07-29 — Instrumento AFIRMAR verde quando não conseguiu MEDIR (fail-open que vira frase falsa: "✓ todos os 24 crons com heartbeat < limite" tendo medido zero)
- 2026-07-29 — Ressuscitar `Modules/SRS` (ex-MemCofre, ex-DocVault) ou recriar suas 7 tabelas `docs_*`
- 2026-07-29 — EMENDA da lápide 2026-07-28 ("a máquina NÃO existe" por grep estreito): o eixo **ROTA/ENDPOINT** tem donos próprios — e um deles é o **charter**
- 2026-07-30 — Mecanismo ANUNCIAR uma saída (escape valve/override) que ele não implementa — e o escape anunciado ser, ele mesmo, da família banida
- 2026-07-30 — Deprecar/apagar `Modules/Auditoria` (a trilha por-registro é capacidade de negócio, não sobra de governança)
- 2026-07-31 — `git grep -F` com padrão contendo `\E`: sai rc=128 com ZERO linhas, e o script lê como "sem ocorrências"
- 2026-07-31 — Deprecar/apagar `Modules/Governance` (o inventário foi feito pra viabilizar a deleção e concluiu o contrário — duas vezes)
- 2026-08-01 — EMENDA da lápide 2026-07-31 (`git grep -F` com `\E`): o instrumento que falha nem sempre devolve VAZIO — às vezes devolve um número PLAUSÍVEL
- 2026-08-02 — Reescrever DOCUMENTO por casamento textual sem delimitar o alvo (come informação vizinha)
- 2026-08-02 — Recuar À MÃO num arquivo em vez de virar REGRA do mecanismo (o próximo run repete)
- 2026-08-02 — Registrar a suíte no `phpunit.xml` e achar que o teste passou a rodar (a lane lista ARQUIVO)
- 2026-08-12 — EMENDA da lápide acima: a inclusão tem um GÊMEO SUBTRATIVO — a QUARENTENA, que exclui o arquivo mesmo com registro e trigger certos
- 2026-08-02 — Ampliar o regex de segredo para pegar par `usuário/senha` (MEDIDO: 122 FP) — o eixo certo é o CORPUS, não o detector
- 2026-08-02 — Ressuscitar o `Modules/ADS` (núcleo dual-brain), recriar suas tabelas, ou religar o daemon `ads-brain-a` no CT 100
- 2026-08-02 — Corrigir UMA de N implementações duplicadas: o fix pousou na cópia que o consumidor não usa
- 2026-08-03 — Consertar UM comprimento da família de regex e não medir os IRMÃOS
- 2026-08-03 — Construir máquina PARALELA ao dono DEPOIS de ter lido o dono; e despachar escrita em massa sobre base que envelheceu sozinha
- 2026-08-03 — Colher as guidelines/skills do `laravel/boost` pra fechar a nota baixa de "contexto de framework versionado"
- 2026-08-04 — Placeholder `{{X}}` **sem aspas** em frontmatter YAML (quebra consumidor em fail-open, e a técnica foi vendida como "FP zero")
- 2026-08-04 — Isentar do gate a população que a MÁQUINA SEMPRE PRODUZ (o `shipped-log-gate` nunca teve como reprovar — e a isenção estava INVERTIDA)
- 2026-08-05 — Tratar alerta de ferramenta deduzindo a causa do ARQUIVO SUSPEITO, sem ler o que ela reportou (6 tentativas · e o `.gitleaksignore` era o vazamento)
- 2026-08-05 — Confiar que o merge do git protege frontmatter YAML (dois PRs, sem conflito, chave DUPLICADA em produção)
- 2026-08-06 — Navegação tem CINCO superfícies na Forja: deduzir camada-a-camada em vez de perguntar ao runtime (8 diagnósticos errados)
- 2026-08-07 — Declarar "o protótipo não está no repo" varrendo SÓ o git, com o `DesignSync` à mão (e o hook do incidente gêmeo mudo)
- 2026-08-07 — Validar teste em UMA plataforma e concluir que passa (literal `D:/...` é absoluto no Windows e RELATIVO no POSIX)
- 2026-08-07 — Ler o `routes.php` do módulo e NÃO ler o `SPEC.md` — o plano nasce paralelo à US que já é dona
- 2026-08-07 — Comparar contra o SNAPSHOT CONGELADO do CI (`github.sha`) achando que é o tip vivo — e teste de ancestralidade ASSIMÉTRICO que não sabe dizer "o servidor está à frente"
- 2026-08-08 — Consolidar os jobs advisory de CI em steps de um job compartilhado ("o CI está saturado")
- 2026-08-08 — Promover check a required mexendo no NOME do job ou no gatilho, sem atualizar os PRs já abertos
- 2026-08-08 — Agendar no Kernel comando que spawna `node`, medindo o node numa sessão SSH interativa (o cron do Hostinger não alcança o nvm)
- 2026-08-08 — Diagnosticar "gate insatisfazível" a partir do obstáculo que te barrou, sem medir o gate inteiro (e o buraco real era o OPOSTO)
- 2026-08-08 — O `block-mwart-violation` anuncia um `/mwart-override` que NÃO existe — e a decisão de [W] foi tomada em cima da promessa
- 2026-08-08 — Medidor cujo WALK PULA exatamente o que ele quer contar (`CSSStyleRule.cssRules` é truthy por CSS Nesting)
- 2026-08-08 — EMENDA da lápide acima (node no cron): ela ENSINAVA O PROXY, e o denominador estava errado
- 2026-08-08 — Responder "esta US foi entregue?" com `git log --grep=<US-id>` (o commit de entrega não cita o id) — e rebaixar 7 tasks em cima disso
- 2026-08-08 — Fechar o loop de aprendizado da grade de réguas com CAMPO ou CADÊNCIA nova (4 propostas, 4 recusadas) — o gargalo é fidelidade de ESCRITA, não falta de campo
- 2026-08-09 — Reabrir as ondas 6-12 da Jana, ou reconstruir a "Onda 0" que produz o retrato dos módulos
- 2026-08-10 — Um comentário lido como import virou "não pode ser apagado" em 7 documentos canon (e blindou 633 ln mortas por 3 meses)
- 2026-08-10 — Construir tela derivando do CÓDIGO quando existe FONTE DE DESIGN (e o gerador escrevia `n/a` sozinho)
- 2026-08-10 — Catraca que itera o LADO DO PR: deletar o scorecard é fuga silenciosa (a promessa "robusto contra burla" cobre um vetor só)
- 2026-08-10 — Usar o `chat-jana.jsx` como âncora de design da Jana (é o cockpit do Martinho, com KPI que ninguém usa)
- 2026-08-11 — EMENDA da lápide de 2026-08-10 (`chat-jana.jsx`): a regra `biz=NNN` REVOGADA, e a razão pela qual ela bania o protótipo CERTO
- 2026-08-11 — `DesignSync{list_projects}` como PROVA DE AUSÊNCIA de protótipo (o tool não enxerga projeto regular — e o hook mandava usá-lo assim)
- 2026-08-11 — Exportar protótipo TRANSCREVENDO o conteúdo (e depois medir o charter contra a versão errada)
- 2026-08-11 — Confiar que o espelho Cowork está completo: o manifesto é CEGO pro que nunca desceu (LIVE-ONLY)
- 2026-08-11 — `git fetch --depth` num repo COMPLETO (trunca), e o `|| true` que transformava o erro disso em "0 arquivos" — 4 required saindo verdes sem validar nada
- 2026-08-11 — Comentário de workflow AFIRMANDO "esta lane é ADVISORY, não bloqueia merge" 11 dias depois da lápide que baniu isso (LC-10, e a defesa é cultural POR MEDIÇÃO)
- 2026-08-11 — Instrumento cuja DEPENDÊNCIA não existe: `jq` ausente no Windows faz o silêncio virar "nada a reportar" (e o fallback do próprio jq nunca roda)
- 2026-08-12 — Construir mecanismo sem procurar PRIOR ART EXTERNA (a técnica tinha nome desde 1995 e ferramenta madura no ecossistema)
- 2026-08-12 — Herdar rótulo Tier-0 de uma ABREVIAÇÃO de lápide lida FORA do escopo dela (o componente não reaplica — o parent reaplica)
- 2026-08-12 — Codemod de RENAME assumindo UMA forma de referência (foram 4) — e a medição quebrada que deixou o dano sobreviver
- 2026-08-12 — Script de reescrita em massa passou POR BAIXO do guard que protege exatamente aquela classe de arquivo
- 2026-08-12 — Propor mudança em artefato que a MÁQUINA LÊ sem RODAR a máquina com a mudança aplicada (o `depends_on` que marcaria 18 acoplamentos vivos como "curados")
- 2026-08-13 — `git checkout <ref> -- <path>` sobre working tree sujo: come o não-commitado sem aviso (2× no MESMO dia, a 2ª DEPOIS de eu escrever a lápide da 1ª)
- 2026-08-13 — Cinco sondas responderam a pergunta ERRADA no mesmo dia — e o gatilho comum era a CERTEZA, não a ignorância
- 2026-08-13 — EMENDA da lápide 2026-08-03 (máquina paralela ao dono): quando o dono é uma SESSÃO VIVA, existe saída mecânica — e ela é Tier 1 desde sempre
- 2026-08-13 — EMENDA da lápide 2026-07-29 (fail-open: afirmar verde sem ter medido): o MESMO watchdog errou pro outro lado — mediu, obteve resposta, e a resposta era um RETRATO DE 4 SEMANAS ATRÁS
- 2026-08-13 — PODAR A FONTE DE DESIGN para fazer cumprir um Non-Goal que governa a TELA (e inventar produto no lugar do domínio removido)
- 2026-08-13 — Ler o projeto BAIXADO (`~/Downloads/_cowork-handoff-staging`) como saída pro teto de fidelidade do `get_file` — construí o caminho que [W] já tinha banido, no mesmo repo, com a catraca ligada
- 2026-08-14 — Detector sintático de "modo enforcing declarado sem invocador de máquina" (6 candidatos, 6/6 falso-positivo)
- 2026-08-14 — Selftest verde que exercitava a CÓPIA (`scanForTest`), não o chokepoint — 3 dos 6 gates de design invisíveis pro bite-log por 4 semanas
- 2026-08-14 — Ligar `--enforce` no `ds-mirror-drift` pra destravar a evidência DR-2 dele (proposta minha, reprovada por 3 medições independentes)
- 2026-08-14 — Remendar o espelho de design À MÃO pra escapar do teto de fidelidade do `get_file`
- 2026-08-15 — Explicar um diff de baseline visual por DEDUÇÃO em vez de decodificar os dois lados (5 hipóteses, 5 derrubadas)
- 2026-08-15 — Culpar o PR das fontes (`#5806`) pelo ruído de rasterização
- 2026-08-16 — Restringir a extração de recibo à convenção `§5:` PURA pra zerar os "recibos pendurados" (medido: cega metade dos recibos legítimos)
- 2026-08-17 — Comentário de código que se AUTODEFENDE com medição obsoleta (o remendo à mão do espelho sobreviveu 4 dias por causa dele)
- 2026-08-17 — Tratar PRESENÇA de protótipo no espelho como DEMANDA de tela (3 propostas, 3 evaporaram sob medição)
- 2026-08-18 — Reescrever doc versionado com `io.open(p,'w')`: o encoding falhou DEPOIS do corte e o arquivo ficou VAZIO
- 2026-08-18 — Listar gap protótipo × produção por GREP DE STRING LITERAL, com 3 donos do inventário sem serem abertos
- 2026-08-19 — Escrever arquivo com par de barra invertida por heredoc: o par COLAPSA no transporte e o PHP recebe string aberta
- 2026-08-19 — Painel do protocolo anunciar "sem teto get_file" num caminho cujo INSUMO passa pelo get_file
- 2026-08-20 — Consertar `front_door_coverage` com README, depois de ler o regex de docs CONCORRENTES em vez do predicado da porta
- 2026-08-20 — Afirmar "o PR X não toca este arquivo" contra a MINHA PRÓPRIA consulta, feita na mesma sessão
- 2026-08-20 — Concluir "não há rota fiel de transporte" tendo lido o painel que aponta a rota (e o aviso do FP que matou o gate óbvio)
- 2026-08-20 — Responder "precisa atualizar a branch?" com o `strict` da branch protection — a pergunta tinha OUTRO dono
- 2026-08-20 — Gate que exige `.snap` junto quando o PR toca tela do núcleo (MEDIDO: 78%/92% de disparo; adiado pela FASE, não refutado)
- 2026-08-20 — Sondar o git com a mudança AINDA NÃO COMMITADA (a sonda responde sobre o commitado, não sobre o seu working tree)
- 2026-08-21 — `/tmp` não é o mesmo diretório para o Bash e para o Node no Windows: dois arquivos, mesmo caminho escrito
- 2026-08-21 — A mensagem do `--live-only` dizia "`.md` NÃO desce" 11h depois de o MESMO arquivo passar a descê-los (e o PR que a tornou falsa tinha o arquivo aberto)
- 2026-08-21 — DUAS rotas de baixar o espelho, sem hierarquia no instrumento que a sessão lê — e escolhi a inferior um dia depois da lápide que já tinha corrigido isso
- 2026-08-23 — `git cat-file -e <ref>:<path>` responde "não existe" para todo path que começa com `.` — e o diagnóstico que eu ia registrar ("clone parcial") era FALSO
- 2026-08-23 — Estender o P4 do `block-sonda-que-mente` pra pegar o pattern vindo de VARIÁVEL de shell (MEDIDO: 93,7% de falso-positivo)
- 2026-08-24 — Guard de auto-merge com predicado ABSOLUTO (`fail == 0`) em vez de DELTA — estado herdado o trancou por 9 dias
- 2026-08-24 — Fabricar `ponto_colaborador_config` no tenant REAL dentro do teste, pra destravar 2 skips (o dono é o SEED)
- 2026-08-24 — Fazer o rótulo do KPI caber a 1280 por ESPAÇO HORIZONTAL (5 colunas · fonte menor · tracking menor · ícone na linha do valor) — 4 variantes MEDIDAS e refutadas
- 2026-08-24 — Declarar "a tela nao renderiza" medindo o DOM durante o lazy-load (li 552, o real era 2218)
- 2026-08-24 — Gate visual bloqueando por tela FORA do raio do PR: predicado absoluto + o label que aprova o PR mas não a baseline (2ª instância da classe, 3º mecanismo)
- 2026-08-24 — Congelar num assert a COBERTURA derivada de um registry VIVO (reprovou por GANHO — 3ª ocorrência da classe, 4º mecanismo)
- 2026-08-25 — Consertar o `NÃO MEDIDO` da âncora de bundle passando o staging como `repoRoot` (o buraco só muda de perna)
- 2026-08-25 — Instalar o `ds-anchor-check.mjs` do Cowork COMO VEIO (R1: `default`/`secondary`/`destructive` = pill de estado sólido) — MEDIDO 73,7% de falso-positivo
- 2026-08-25 — EMENDA da lápide acima (`ds-anchor-check`): o corolário do showcase foi CORTADO por [W], e o alcance das regras de paridade estava por medir
- 2026-08-25 — Medir frescor do espelho Cowork contra o `sync/bundle.manifest.json` (ele CONFIRMA um estado que já não existe — verde falso)
- 2026-08-26 — Regravar a baseline para fechar divergência DETERMINÍSTICA sem ter contado TODOS os escritores do fixture (4 rebakes, 9 dias)
- 2026-08-27 — SLA cuja JANELA de tolerância é maior que a taxa de mudança do objeto (verde por construção — e a medição que ele audita não tem quem a dispare)
- 2026-08-28 — Dar por entregue a correção que passa no CI inteiro e é INERTE no runtime
- 2026-08-28 — Preencher `related_prototype` em 34 charters "pra as telas entrarem na onda de design" (a porta que mediu lia METADE da regra)
- 2026-08-29 — Criar branch de `origin/main` FRESCO e depois trazer os arquivos de um WIP VELHO — e explicar o vermelho do gate por DEDUÇÃO
- 2026-09-01 — EMENDA das lápides 2026-07-17 (quem-roda pelo runtime) e 2026-08-17 (comentário que se autodefende): a afirmação de BLOQUEIO em doc canon vira instrução de desistência
- 2026-09-02 — Concluir "render NÃO-determinístico" a partir de "o ratio não muda depois do rebake" (é prova do CONTRÁRIO) — e os 6 rebakes que não tinham como fechar
- 2026-09-03 — EMENDA da lápide de 2026-08-11 (transcrever conteúdo): a proibição era ABSOLUTA e criava um impasse onde a máquina não tem entrada
- 2026-09-03 — EMENDA da lápide 2026-07-28 ("a máquina NÃO existe" por grep estreito): o gap `scripts/**` que ela declara ABERTO foi FECHADO 4 dias depois — e 2 agentes erraram por obedecê-la
- 2026-09-03 — EMENDA da lápide 2026-07-29 (fail-open no eixo 1): o eixo 2 do MESMO arquivo carregava o MESMO colapso, e o conserto de julho não olhou o irmão
- 2026-09-03 — Ordenar commits por RELÓGIO: `git log --since` filtra por AUTHOR date, e num repo com committer date defasado a janela mente
- 2026-09-04 — Prescrever o TOKEN de substituição a partir de fonte LIVE-ONLY inverificável, tendo o literal congelado e o dono in-repo à mão
- 2026-09-04 — Ligar o `ds-guard` §8 em `resources/css/` ("o gate está mudo"): o §8 governa a build de PROTÓTIPO, e o gate reprovaria a cópia de bundle que o Tier 0 MANDA fazer
- 2026-09-04 — Usar run de `workflow_dispatch` como CONTROLE sem conferir que o teste EXECUTOU (o `paths-filter` não morde em dispatch)
- 2026-09-04 — EMENDA da lápide acima (controle de `workflow_dispatch`): o "desfecho correto" que ela registra — *flaky por `->first()` sem `orderBy`* — está REFUTADO por medição
- 2026-09-04 — Prova por ID casado num corpus GLOBAL: dois módulos declaravam `UC-APROV-01..04` e o teste de um creditava o outro (o item cego era `[T0]`)
- 2026-09-05 — Dar ESCOPO DE MÓDULO ao UC-id nas 3 camadas do `casos-gate` (MEDIDO: 100% de falso-positivo; e o "zero de bugs" é DATADO, não estrutural)
- 2026-09-05 — EMENDA da lápide 2026-07-28 (`toContain` message-as-needle): o codemod zerou o CORPUS, não impediu o ARQUIVO NOVO — e o aviso estava no arquivo que eu editava no mesmo PR
- 2026-09-05 — Rodar ferramenta de governança pra ESPIAR um número, sem saber que ela ESCREVE — e o `git add -A` levou o artefato de outro dono junto
- 2026-09-05 — Ler `1 failed` como prova de que o bite-test MORDE, e escrever caso cujo valor esperado COINCIDE com o que o bug produz
- 2026-09-05 — EMENDA da lápide 2026-07-17 (deduzir QUEM RODA pelo código): o runtime tem MAIS DE UM oráculo, e o mais óbvio (`schedule:list`) responde a OUTRA pergunta
- 2026-09-05 — EMENDA da lápide acima (bite-test): um terceiro modo de "não prova" — o assert cujo PREDICADO não separa os dois caminhos do endpoint
- 2026-09-05 — Converter um teste que OUTRA sessão já estava convertendo: a defesa (`whats-active`) existia, estava disponível, e eu não a rodei
- 2026-09-05 — DETECTAR a sessão paralela, AVISAR o dono, e seguir mesmo assim (a forma agravada do sub-caso dono-é-sessão-viva)
- 2026-09-05 — Fechar a cegueira do eixo `a11y` por GUARD QUE LISTA NAMESPACES À MÃO, ou creditando a11y de quem só tem BASELINE DE PIXEL (MEDIDO: 34 de 46 seriam falso-positivo)
- 2026-09-05 — EMENDA da lápide acima (`whats-active` não rodado): eu RODEI a checagem disponível, ela NÃO detectou, e o gatilho certo não é "antes de começar" — é **antes de publicar**
- 2026-09-07 — `str.count(padrao) == N` como asserção de UNICIDADE quando o padrão é SUBSTRING (o YAML de um workflow nasceu inválido, e o assert disse que estava tudo certo)
- 2026-09-08 — Dispensar o escopo multi-tenant do parent no eager-load da fonte da meta (a "armadilha" NÃO existe — li um dos dois escopos irmãos)
- 2026-09-07 — Rodei DOIS consumidores do charter e os dois deram verde — nenhum era um parser YAML (o dois-pontos+espaço no meio do escalar derrubou um required)
- 2026-09-08 — EMENDA das duas lápides de 2026-09-05 (dono-é-sessão-viva): entrei no território alheio pelo ARTEFATO, não pelo módulo — e o recibo do enunciado provava a PREMISSA, não a CONCLUSÃO
- 2026-09-08 — Teste de tela Inertia que monta uma requisicao que o BROWSER NUNCA ENVIA (verde no CI, skeleton eterno em prod) — e a mutacao nao pega, porque muta o CODIGO, nao a SONDA
- 2026-09-08 — Absolver um artefato citando uma atribuição `[W] <data>` que estava na sentença VIZINHA (a frase nasceu falsa, e eu publiquei a absolvição EM CÓDIGO)
- 2026-09-09 — Promover `blueprint_cowork` e `canon_reference` a ÂNCORA de design (as 2 chaves que a cadeia "ignora")
- 2026-09-15 — EMENDA da lápide 2026-08-20 (sondar o git com a mudança não-commitada): o eixo ESPELHADO — reverter o WORKING TREE pra testar a autoria de um valor que vem do GIT
- 2026-09-15 — Watchdog cujo eixo de ENTREGA mede um campo CONGELADO POR DOUTRINA (60d declarados × 15d de toque real) — e a re-cura pelo CT 100 é o modo de falha que o próprio artefato documenta 4×
- 2026-09-15 — EMENDA da lápide 2026-09-07 (LC-22, "rodei dois consumidores e nenhum era estrito"): o backstop LOCAL que deveria ter pegado é um hook `deny`-by-default que **falha aberto em TODA invocação** — as 3 deps dele nunca entraram no `package.json`
- 2026-09-15 — EMENDA da lápide 2026-08-11 (`jq` ausente faz o silêncio virar "nada a reportar"): o VIGIA que eu armei era mudo, e o hook que pega isso não cobre o tool `Monitor`
- 2026-09-15 — EMENDA da lápide 2026-08-07 (snapshot congelado × tip vivo): o eixo **BASE-DE-PR** — `pull_request.base.sha` contra um checkout que é MERGE REF, dentro de um gate **required**
- 2026-09-15 — Concluir que 3 arquivos do cache tinham CONTEÚDO ÚNICO porque o NOME não existia no versionado (eram o mesmo arquivo com quatro nomes)
- 2026-09-15 — `mergeable_state: unknown` lido como "o GitHub está computando" sem olhar o `state` ao lado (2ª VEZ do mesmo sub-caso — a regra já estava escrita no ledger desde 08-11)
- 2026-09-15 — EMENDA da lápide 2026-08-08 (promover required renomeando o job): o par candidato foi ARMADO — 5º eixo do `required-always-run`, FP 0 em 60 commits
- 2026-09-15 — EMENDA da lápide 2026-08-13 (dono do INVENTÁRIO × dono da PROIBIÇÃO): o gatilho da mãe dispara em LER — esta é a 3ª instância da classe, a 2ª contra o MESMO arquivo, e a 1ª em que o ato é POSICIONAR
- 2026-08-31 — Resumir uma ADR pelo PRIMEIRO item que cita o símbolo, quando dois itens vizinhos o tratam com vereditos OPOSTOS (lápide escrita retroativamente em 2026-09-15)
- 2026-09-15 — EMENDA da lápide 2026-07-29 (colapsar "não consegui medir" num estado do objeto): o eixo ESPELHADO — colapsou em ACUSAÇÃO, não em verde; e a MULETA que o escondeu morava no teste que o pegaria
- 2026-09-15 — O derivado fotografou uma SONDA que eu mesmo criei dentro da area que o gerador varre
- 2026-09-16 — Bite-test do consumidor rodado contra OUTRO CHECKOUT do mesmo repo: "a migracao esta errada" era o hook velho do checkout principal
- 2026-09-16 — Gate que verifica a VERACIDADE da claim de história (sha removeu? data bate? “nunca versionado” é verdade?) — MEDIDO: 100% de falso-positivo em 2 dos 3 eixos
- 2026-09-16 — Detectar o token MCP no transcript por `mcp_` + qualquer coisa (MEDIDO: 10.959 hits, ~99,97% de falso-positivo — casa NOME DE TOOL)
- 2026-09-16 — Estender o denominador de tela para incluir `Modules/*/Resources/js/Pages` (MEDIDO: ele JÁ inclui — a ADR nasceu de `grep` na SAÍDA de um relatório que agrupa por NOME)
- 2026-09-16 — Chamar de "alarme que se aprende a ignorar" um advisory VERDADEIRO que eu não tinha lido (e o "4 de 4 PRs" era 7, também não medido)
- 2026-09-16 — EMENDA da lápide 2026-08-25 (um argumento, duas perguntas): consertei o predicado de um instrumento alinhando-o ao dono de OUTRA pergunta — os falso-positivos caíram 327 → 38 e os 38 seguiam FALSOS
- 2026-09-16 — Ler `rc=1` de `node <arquivo-que-não-existe>` como MORDIDA do mutante: a rodada de mutação inteira não provou nada, e os 3 vermelhos eram *file not found*
- 2026-09-17 — EMENDA da lápide 2026-08-14 (`--enforce` no `ds-mirror-drift`): o pré-requisito dela FOI satisfeito, e a decisão [W] segue NÃO LIGAR — por razão nova, estrutural e medida
- 2026-09-17 — Dois oráculos de rede no browser: `read_network_requests` devolveu VAZIO e eu publiquei "nenhuma fonte foi pedida" (a Performance API mostrava as 7)
- 2026-09-17 — O mesmo literal `/tmp/...` resolve para DIRETÓRIOS DIFERENTES no Bash (MSYS) e no Python/Node (Windows) — reincidência da §5 2026-08-21, agora medindo a mordida de um teste
- 2026-09-17 — `gh pr edit --body-file /tmp/<nome-genérico>`: o `gh` leu o arquivo de OUTRA sessão e sobrescreveu o corpo do meu PR — reportando sucesso
- 2026-09-17 — Escrever "não dá para corrigir daqui" sem MEDIR se dava — parei no primeiro candidato e chamei o conjunto de indeterminável
- 2026-09-18 — Alarmar/reprovar o `design-smoke-ci` quando `count=0` (o step summary JÁ diz — e `cancelled` não é `success`)
- 2026-09-18 — Dois smokes de UI passaram medindo BYTECODE DE 10 DIAS ATRÁS (`opcache.validate_timestamps = Off`) — e o cerco de hash não pega isso
- 2026-09-18 — A SONDA DE CONFERÊNCIA era invalidada pela própria remoção que ela deveria conferir (e circulou entre 4 sessões)
- 2026-09-21 — EMENDA da lápide de 2026-09-18 (sonda de conferência auto-invalidada): o **irmão** do mesmo bloco `merge=union` repetiu o vetor em 2d 19h — e o conserto que ela prescreve falhou UMA vez, com o aviso 7 linhas acima da violação
- 2026-09-18 — Rótulo de veredito que INVERTE a direção da contagem ao lado dele (e a tese que eu ia registrar junto caiu na própria medição)
- 2026-09-18 — "Autocorreção" com sonda MAIS FROUXA que a original: ampliei o padrão pra conferir, ele casou pelo OUTRO termo, e eu retratei uma leitura que estava CERTA
- 2026-09-21 — `grep -iF` ABORTA (SIGABRT, rc=134) neste ambiente: saída vazia que parece "não achei", e a causa que me deram estava errada
- 2026-09-21 — RECIBO-INSTÂNCIA da emenda 2026-09-03 ("um dono não é O dono"): 3ª violação da mesma regra — o dono deste eixo estava INDEXADO, e nenhuma das duas sessões o consultou
- 2026-09-21 — EMENDA da lápide 2026-08-19 (par de barra colapsa no transporte): o vetor foi a RESTAURAÇÃO, e o braço PHP do candidato a gate deixou de ser imensurável — está medido e CEGO
- 2026-09-21 — EMENDA da lápide 2026-07-29 (claim de ausência no eixo ROTA): os donos de *"esta rota tem gate?"* não são os que ela lista — e a máquina que já sabia disso estava no repo, com bite-test
- 2026-09-21 — Tirar o `/i` do detector do `rm`, e isentar `docker exec`/`ssh … rm` por PREFIXO — duas propostas minhas ao #7613, ambas refutadas por medição da autora
- 2026-09-21 — REINCIDÊNCIA da LC-24 num 2º instrumento: o auto-canário do `memory-health` decidia com UMA amostra, e o conserto de 2026-08-13 nunca chegou nele
- 2026-09-21 — Inventei a HORA de uma medição DENTRO da nota que existe para marcar medição caduca — e os 3 números verdadeiros ao lado autenticaram o falso
- 2026-09-21 — Disparar a regeneração de baseline do VRT: o mecanismo ainda FUNCIONA, e a prática tinha sido aposentada no mesmo dia (ADR 0409)
- 2026-09-21 — Arbitrary variant (`min-[…]`/`max-[…]`) no `className` de componente cujas variantes usam `sm:`/`lg:` — MEDIDO INERTE duas vezes, com CI verde
- 2026-09-21 — EMENDA da lápide 2026-09-18 (opcache): o eixo **ASSET BUILDADO** — `git rev-parse HEAD` em prod diz o CÓDIGO, não o ARTEFATO servido
- 2026-09-22 — EMENDA da lápide 2026-07-28 (`toContain` message-as-needle): na forma NEGADA o assert não é "fraco", ele está **MORTO** — e 9 dos vivos são Tier 0
- 2026-09-22 — Promover o `brl-scan` a required pela superfície MENSAGEM DE COMMIT (MEDIDO: 100% de FP na janela pós-gate — e a premissa que motivou o pedido estava errada)
- 2026-09-22 — O zero de um medidor tem TRÊS causas, não duas: a terceira é CORPUS ANACRÔNICO, e ela não aparece em nenhuma lápide anterior
- 2026-09-22 — EMENDA da lápide 2026-06-30 (âncora por NOME/PASTA): o mesmo predicado voltou num detector NOVO — e o falso-positivo saiu do CI e virou ORDEM DE DELEÇÃO do dono
- 2026-09-22 — Medi dependência npm por IMPORT ESTÁTICO num teste que resolve por `createRequire` — verde local, vermelho no CI, e a lane declara 4× que não instala nada
- 2026-09-22 — EMENDA da lápide 2026-07-29 (fail-open que vira frase falsa): o dead man's switch dos hooks acusou 52 mortos com um corpus sem trabalho — 3ª vez no MESMO instrumento, cada conserto fechando só o comprimento que doeu
- 2026-09-22 — Propor QUEBRAR um job de CI afirmando que "um step vermelho esconde os outros" sem ler o `if:` dos steps (216 de 220 rodavam com always())
- 2026-09-23 — EMENDA da lápide 2026-07-27 (stash pop por posição): o aviso ARMADO sai em stderr com `exit 0` — fica gravado no transcript e, pelo que o corpus mostra, não chega ao agente
- 2026-09-23 — C1 do `--omission` ("reaparece no `+` não é omissão") nasceu INERTE para a família `function`, e o bite-test dele exercitava outra família
- 2026-09-23 — EMENDA da lápide 2026-08-20 (sondar o git com a mudança não commitada): o eixo HOOK — um PreToolUse decidia pelo índice ANTES do `git add` do próprio comando, e os testes dele nunca usaram a forma real
- 2026-09-24 — EMENDA da lápide 2026-08-05 (merge sem conflito ≠ artefato válido): editei à mão um arquivo do ESPELHO que o playbook manda editar, e o cruzamento com um import travou um required em todos os PRs
- 2026-09-25 — Troquei um token pra passar um gate e não re-medi: `var(--primary)` não existe neste app (o nome é `--color-primary`)
- 2026-09-27 — Uma trava de permissão nova CALOU testes de isolamento de outro arquivo — e dois deles seguiram VERDES por vácuo
- 2026-09-28 — Ressuscitar o contrafactual de corpus (`agent-corpus-counterfactual.mjs` + o scaffold `.claude/governance-eval/corpus-counterfactual/`)
- 2026-09-28 — EMENDA da lápide 2026-08-02 (fix na cópia que o consumidor não usa): a regra "não fatiar tabela markdown com `split('|')` cru" morava num parser só, e o irmão seguiu com o split cru
- 2026-09-28 — EMENDA da lápide 2026-07-30 (`rg` não lê dotfile): a LEI dela, `rg --hidden -g '!.git/**'`, ainda é cega a arquivo de TEXTO com byte NUL — e o único cego era o único consumidor
- 2026-09-29 — Afirmar "este check é required" citando uma NOTA DATADA do baseline, com a lista de contexts e a nota da demoção no MESMO arquivo
- 2026-09-30 — EMENDA do rec 09-16 da LC-19 e da lápide 2026-09-05 (dono-é-sessão-viva): TRÊS sessões re-mediram o mesmo baseline, e a sonda de "PR aberto no arquivo" precisa casar ARQUIVO, não texto
- 2026-09-30 (2ª) — EMENDA da lápide acima (três sessões no mesmo baseline): a sonda por arquivo virou modo do `dup-detector` no mesmo dia, e na mesma sessão o 2º PR duplicado saiu sem rodá-la
- 2026-09-30 — EMENDA da lápide 2026-08-18 (gap protótipo × produção por grep): o vetor LISTA DE MUDANÇAS — promovi para produção só o delta da sessão
- 2026-09-30 — O `--conferir` imprimia "1 verificado(s)" e gravava prova VAZIA para `.md`: editar um recibo já verificado travava o required do espelho sem saída
- 2026-09-30 — Gate de bundle do deploy decidia "a publicação chegou?" por "arquivo de front mudou no diff" — um commit de só-comentário travou a esteira
- 2026-10-01 — EMENDA da lápide 2026-08-13 (retrato atrasado): o `max()` sobre N leituras supunha amostras INDEPENDENTES, e as 3 leituras pela mesma URL saíram velhas e iguais
- 2026-10-01 — A catraca de acoplamento oferecia `not_contains` como saída no eixo TABELA, que não lê `not_contains`
- 2026-10-01 — EMENDA da lápide 2026-09-30 (2ª): o pedido chegou por sessão de coordenação, e a sessão irmã que já tinha o PR aberto não estava na lista de quem eu avisaria
- 2026-10-02 — EMENDA da lápide 2026-08-13 (retrato atrasado): uma leitura minha, à mão, numa janela de deploy, virou comentário de canon e tirou uma defesa do deploy
- 2026-10-02 — Tamanho da CÉLULA lido como tamanho do TEXTO na comparação app × protótipo
- 2026-10-05 — EMENDA das lápides 2026-09-05 (dono-é-sessão-viva) e 2026-09-30 (2ª): a sessão dona tinha o número da thread no título, e eu armei o auto-merge no mesmo comando que abriu o PR
- 2026-10-05 — O skip por fixture ausente escondia um defeito do PRÓPRIO teste: destravado, o UC-SAMA-04 deixou o `main` vermelho
- 2026-10-06 — `test-lane-coverage --pr` lia as lanes da árvore LOCAL: o teste que o próprio PR põe na lane saía SEM-LANE
- 2026-10-06 — `--omission` mandava justificar "no PR/handoff", mas só lê as mensagens de commit da branch e o `--notes`
- 2026-10-06 — `test-lane-coverage --pr` reconhecia o passo do Pest pelo NOME: a lane do Financeiro saía "pulou" com o Pest executado e verde
- 2026-10-13 — EMENDA da lápide 2026-07-27 (`jana:retention-purge`): no Patrimônio a retenção foi REABERTA pelo [W], como anonimização de campo pessoal
- 2026-10-13 — Estado guardado num componente que o `<Deferred>` desmonta: a largura arrastada da coluna sumia ao ordenar, e os testes com `rerender` não viam
- 2026-10-13 — EMENDA da emenda acima (retenção no Patrimônio): a reabertura foi REVOGADA por [W] no mesmo dia, e a ADR 0430 foi recusada
- 2026-10-14 — Cor por classe utilitária numa célula que o bundle da tela pinta fora de `@layer`: o lucro verde nunca apareceu, e o teste checava a classe (4ª vez do mecanismo, a 1ª no ledger)
- 2026-10-19 — EMENDA da lápide 2026-07-10 (redeclaração de token em portal): "re-aplicar o wrapper" faz o seletor casar, mas não entrega token
- 2026-10-28 — Limpeza de teste em `it(...)->afterEach(fn)`: no Pest 4 ela nunca roda, e 237 sites ficaram verdes assim

## Sempre fazer

- ✅ **LIGUE A MÁQUINA — máquina é sempre melhor que fazer na mão** ([W] 2026-07-26, textual: *"isso ligue as maquinas, é sempre melhor que fazer na mão. isso é regra no sistema. deve ser"*). Ordem obrigatória, nesta sequência:
  1. **Antes de fazer qualquer coisa à mão, procure a porta viva** — a resposta já pode ser um comando (`screen:files`, `casos:report`, `dominio:report`, `module-surface`, `cron-watchdog`). Responder por `Glob`/olho quando existe porta é a classe **LC-08**, a que mais reincide neste projeto.
  2. **Máquina que existe e NINGUÉM invoca é bug, não neutralidade.** Trate como defeito a corrigir no mesmo PR. Medido 2026-07-26: **9 de 89** scripts de `scripts/governance/` sem nenhum invocador — e o precedente do `plans-index` (2026-07-24) mostrou o custo: o `--check` existia, mordia, e o índice ficou drifado em +95/−78 linhas *sem nenhum sinal*. Varredura reprodutível: procurar o basename do script em `.github/workflows/`, `package.json`, `.claude/**` e `scripts/**`; zero ocorrência fora do próprio arquivo = órfão.
  3. **Mas nem todo órfão deve ser ligado.** Separe antes: **medidor** (lê e reporta → ligue) · **ferramenta sob demanda** (stamper, supersede, relink → fica órfã por design) · **a que ESCREVE ou DECIDE** (`charter-promote-signal` promove `draft→live`; ligar sozinha é mudar estado sem humano → **não ligue**, é decisão [W]).
  4. **Ligar ≠ criar.** Máquina **nova** exige **FP medido ANTES** de instalar — o §5 tem 4 lápides de guard sintático que reprovava o legítimo (allowlist-de-pasta · `@scope` · vocabulário 130 FP · `toHaveKey` 100% FP no mesmo dia desta regra). Primeiro `--measure` no corpus real, depois decidir.
  5. **Gate mudo é pior que gate ausente** — porque parece cobertura. Se o check depende de um input que pode faltar (ref de git, secret, artefato), garanta o input **ou** faça-o falhar visivelmente; nunca deixe cair em `exit 0` silencioso. Prove com **bite-test** (fixture ruim → exit≠0, boa → 0).
  6. **Nasce advisory e forward-only** ([ADR 0275](decisions/0275-scorecard-sdd-canonico-10-metricas-calendario-promocoes.md)): cobre o que **nasce** no diff, deixa o legado grandfathered (backfill em massa de legado morre no CI — §5 2026-07-12). Promoção a required é flip [W] com mordida provada ([ADR 0336](decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md)).
- ✅ **PT-BR em tudo** — texto, commit, comentário, label. Código em inglês ok; domínio negócio em PT (`Marcacao`, `Intercorrencia`, `BancoHoras`)
- ✅ **Cite a lei quando aplicável** — *Art. 66 CLT*, *Portaria 671/2021 Anexo I*, *LGPD Art. 7º*
- ✅ **Preserve imutabilidade** de marcações e movimentos de banco de horas
- ✅ **Mantenha `business_id` scopado** em todas queries (skill `multi-tenant-patterns` Tier A)
- ✅ **Escreva tests Pest** ao menos pra regras CLT (tolerâncias, intra/interjornada, HE) e isolamento multi-tenant
- ✅ **Antes de criar/mudar módulo, abra `Modules/Jana/`/`Repair/`/`Project/`** e imite. Se quiser divergir — registre ADR
- ✅ **Use stack de middlewares UltimatePOS** pra rotas web: `['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin']`
- ✅ **`Inertia::defer()` DEFAULT em props caras** ([RUNBOOK-inertia-defer-pattern.md](requisitos/_DesignSystem/RUNBOOK-inertia-defer-pattern.md)) — toda prop com `paginate()`, `count()`, `with()` eager-load, aggregated query, Service call DB, subquery scalar, ou HTTP externo **DEVE** ser `Inertia::defer(fn () => $this->buildXxxPayload(...))`. Frontend wrap em `<Deferred data="..." fallback={skeleton}>`. Exceções (sempre eager): filters UI state, IDs/booleanos, config static, tokens curtos (~1ms), props target de partial reload (`thread`/`messages` no Inbox por ex). **Origem da regra:** D-14 incident 2026-05-15 — switch conversa Inbox sentia "carregando página inteira" (~300-800ms) apesar de partial reload existir, porque Controller executava queries todas mesmo com `only:[...]`. Fix: defer pula closures não-solicitadas. Pattern validado: 300ms → 50ms (-83%). Skill `inertia-defer-default` (Tier B) auto-trigger ANTES de Edit em qualquer Controller `Inertia::render(...)`.
- ✅ **`BRIEFING.md` atualizado em todo PR mergeado** que altere capacidades/diferenciais/UX de um módulo — skill `brief-update` (Tier B) auto-ativa ao terminar feature que toque `Modules/<X>/` + `resources/js/Pages/<X>/`. BRIEFING canônico em `memory/requisitos/<Modulo>/BRIEFING.md` mantém estado consolidado da capacidade (1 página executiva, atualizado por PR). Wagner enxerga estado real do módulo sem precisar pedir. Template em [memory/requisitos/_DesignSystem/BRIEFING-TEMPLATE.md](requisitos/_DesignSystem/BRIEFING-TEMPLATE.md). **Origem da regra:** Wagner 2026-05-15: "manter atualizado o briefing acho isso super necessário" + "ja era para ser assim sempre, é chato alterar algo no módulo e ter que avisar para fazer isso".
- ✅ **Verificar `gh pr checks <PR>` VERDE antes de declarar "PR pronto" / "feito" / propor merge** ([ADR 0094](decisions/0094-constituicao-v2-7-camadas-8-principios.md) §Princípio 7 Transparência + §Princípio 8 Confiabilidade com fallback). Workflow operacional pós-`gh pr create`: (1) rodar `gh pr checks <PR>`; (2) se 100% pass → declarar pronto; (3) se algum fail → investigar logs via `gh run view <ID> --log-failed` ANTES de pedir merge ao Wagner. **Anti-padrão catalogado sessão 2026-05-17:** abri PR #1031 + #1037 + declarei "PR aberto, próximo passo merge" sem rodar `gh pr checks`. Wagner descobriu CI vermelho ao tentar mergear (drift Waves 23-28 + falso-positivo PII pré-existentes em main). PR #1038 corrigiu drift; esta regra previne reincidência. Complementa §"Claim sem evidência" — aquela cobre smoke em prod, esta cobre CI antes de propor merge. Skill pareada Tier B auto-trigger: `smoke-prod-evidence` (descrição menciona "PR/commit acaba de ser mergeado e deploy SSH foi feito" — agora extendida pra cobrir pré-merge também).

  > ⚠️ **Emenda 2026-09-08 — o passo (2) "se 100% pass → declarar pronto" NÃO basta mais em PR com 2+ pushes.** Desde o [#6622](https://github.com/wagnerra23/oimpresso.com/pull/6622) (2026-09-03) **69 workflows advisory** rodam em `types: [opened, reopened, ready_for_review]`, sem `synchronize` — decisão medida e correta ([sessão](sessions/2026-09-03-fila-ci-teto-de-concorrencia.md): corta 49% do volume de jobs por push, com 848 runs em fila). Consequência para quem lê o CI: `gh pr checks` reporta o **head SHA**, e a lane que não re-rodou **não fica verde — ela SOME da lista**. O total cai e o `0 fail` vira **ausência de medição**, não aprovação — é o `0 failed` de suíte que não rodou (LC-13), no eixo *check*.
  >
  > **Medido no [#6972](https://github.com/wagnerra23/oimpresso.com/pull/6972) (2026-09-08):** **123** checks distintos no 1º SHA → **82** no head; **41 ausentes**, entre eles o `charter related_us join (advisory)`, que havia acusado **5 blockers** no 1º SHA. Quem corrige um advisory num commit posterior nunca vê o verde; quem **introduz** o problema num commit posterior nunca vê o vermelho.
  >
  > **Antes de declarar pronto em PR com 2+ commits, liste o que sumiu** (testado nos dois sentidos: 41 no #6972 · "nada a comparar" no #6985 de 1 commit):
  >
  > ```bash
  > PR=6972; R=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
  > F=$(gh pr view "$PR" --json commits --jq '.commits[0].oid'); H=$(gh pr view "$PR" --json headRefOid --jq .headRefOid)
  > runs() { gh api --paginate "repos/$R/commits/$1/check-runs?per_page=100" --jq '.check_runs[].name' | sort -u; }
  > [ "$F" = "$H" ] && echo "PR de 1 commit — nada a comparar" || comm -23 <(runs "$F") <(runs "$H")
  > ```
  >
  > O que voltar dali **não rodou no head**. Re-rode o que importa para o seu diff — os 69 têm `workflow_dispatch` (`gh workflow run <lane>.yml --ref <branch>`) — ou diga explicitamente que aquele veredito é do SHA anterior. **`--paginate` não é enfeite:** sem ele o `per_page=100` trunca e a lista de ausentes sai errada (§5 2026-08-13).
  >
  > **Required NÃO está exposto a isso**, e é garantido por máquina: `required-always-run.mjs` reprova required cujo `types:` omita `synchronize` (4º eixo, [#6985](https://github.com/wagnerra23/oimpresso.com/pull/6985)) — medido no mesmo dia, **0 required ausentes** no head do #6972. O buraco é só de advisory, e o conserto é de leitura, não de YAML.
