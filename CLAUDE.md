# CLAUDE.md — regras de abertura do oimpresso

> Aqui fica só o que vale para **toda** tarefa. O resto abre sozinho pela pasta em que você mexe (`.claude/rules/`) ou pelo índice no fim.
> O texto completo de cada regra está em [`memory/proibicoes.md`](memory/proibicoes.md). Esta página resume, não revoga: em dúvida, vale o texto completo.

ERP brasileiro **multiempresa** (Laravel 13 + PHP 8.4, Inertia v3 + React 19 + Tailwind 4, Pest 4, MySQL, `nwidart/laravel-modules`), construído sobre o UltimatePOS. Um núcleo comum e módulos por ramo em `Modules/`. Dono e aprovação final: **Wagner [W]**. Tudo em **PT-BR**: resposta, commit, comentário, rótulo.

## 1. Sem volta: nunca faça (Tier 0)

**Dado de uma empresa não aparece em outra** ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md))
- Toda Model, query, cache e relatório com dado de negócio filtra por `business_id` (global scope). A chave de cache leva a empresa.
- `withoutGlobalScopes` só com `// SUPERADMIN: <razão>` na linha. Job recebe `$businessId` no construtor: `session()` não existe na fila.
- Tabela de negócio nova tem `business_id` indexado e com FK.
- Nunca `if ($business_id === N)` para mostrar ou esconder função. Liga-se pelo pacote, pela configuração da empresa ou pela permissão.

**Empresa de cliente não é lugar de teste** ([ADR 0358](memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md))
- Teste, fixture, seed e exemplo usam a empresa fictícia **98** (`seededTenant()`); a adversária é a **99**. Nunca `business_id=4` (ROTA LIVRE) nem outra empresa de cliente. A 1 (WR2) só em conferência manual em produção.
- Pest e PHPStan rodam **só no CT 100** (`oimpresso-staging`) ou no CI, nunca na máquina local nem no Hostinger. "0 failed" com tudo pulado não prova nada: leia as *assertions*.

**Dado de cliente não vai para o git.** CPF, CNPJ e **valor em R$** ficam fora de `memory/`, PR, commit e log: use `[REDACTED]` ou `[redacted Tier 0]`.

**Valor e estoque** (preço, total, desconto, imposto, pagamento, comissão, `num_uf`, quantidade, baixa): antes do merge, (1) prove o cálculo por **dois caminhos independentes com números**, (2) mostre ao [W] a tabela **antes → depois**, com dry-run se for produção, (3) espere o sim dele.

**Produção não se mexe à mão.** Nada de editar por SSH, `ALTER TABLE` ou `UPDATE` avulso, trocar branch ou `composer update` no servidor: é migration, comando idempotente ou PR. Hostinger só serve a aplicação web; daemon, Octane e tool MCP ficam no CT 100 ([ADR 0062](memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).

**Registro que a lei ou o histórico protege não se apaga:** `ponto_marcacoes` (use `Marcacao::anular()`), `nfe_emissoes` cancelada, `sale_stage_history`, ADR aceita e handoff. Etapa de venda ou OS muda só pelo `ExecuteStageActionService`, nunca por UPDATE em `current_stage_id`.

**Segredo:** leia `memory/_INDEX-SECRETS.md` antes de procurar token ou senha. Nunca imprima nem grave um segredo.

## 2. Antes de mexer

- **Módulo:** leia `BRIEFING.md`, `SPEC.md` e `RUNBOOK*` em `memory/requisitos/<Mod>/`. **Tela:** leia o `.charter.md` e o `.casos.md` ao lado do `.tsx`; tela sem RUNBOOK não se edita (MWART, [ADR 0104](memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)).
- **Formulário de edição:** ao salvar, preserve todo campo que a tela não mostra. Compare o que o `update()` grava com o que o formulário envia: campo ausente não vira nulo, zero nem padrão. Prove com teste que salva sem alterar nada e confere o registro inteiro.
- **Arquivo gerado** (cabeçalho GERADO, `AUTO:`, `authority: generated`, `_INDEX-*`): não edite à mão. Ache o gerador, mude a fonte e rode `--write`.
- **Artefatos em conflito:** em comportamento, teste verde > `.casos.md` > `.charter.md` > `SPEC.md`; em forma, o protótipo vem primeiro. Corrija o perdedor no mesmo PR.
- **Procure antes de criar:** `Glob`/`Grep` antes de arquivo novo em `memory/`, componente, service ou script. Imite `Modules/Jana`, `Repair` ou `Forja`. Tecnologia nova pede ADR.
- **Ideia de gate, hook, script, workflow ou método novo:** antes, `rg -i "<tema>" memory/proibicoes-essencial.md`. É o índice das ideias já tentadas e descartadas; se bater, leia o limite em `memory/proibicoes.md` §5 e cite a entrada.

## 3. Trabalhando

- Pedido com verbo de ação já autoriza o escopo inteiro: siga até o fim sem parar para perguntar o **como**. Pergunte só o **quê**, em uma linha, quando o pedido for vago. Se o [W] cortar uma proposta, pare e pergunte; não volte com versão refinada.
- **Mexeu, registra:** toda mudança vira PR, com teste e documento, já, não depois. Um PR, uma intenção; commit convencional. Não troque de branch sem commit ou stash.
- **Commit, push e merge** dependem de aprovação humana do escopo. O sim dado ao escopo cobre os passos dele.
- Não peça ao [W] o que uma API, um comando ou um arquivo resolve. Procure o comando pronto antes de fazer à mão (`package.json`, `scripts/governance/`).
- `git worktree remove` no Windows: antes, desfaça a junction de `vendor/` e `node_modules/`, senão o alvo real é esvaziado. Não grave PHP com `Set-Content -Encoding utf8` no PowerShell 5.1 (põe BOM).

## 4. Antes de dizer "pronto"

- **Só afirme que funciona com a prova colada:** `curl -sv` com o status de cada passo, saída do teste com *assertions*, ou foto da tela depois do deploy. Inclua duas rotas vizinhas que não deviam mudar. Sem prova, diga "não verifiquei".
- PR só está pronto com `gh pr checks` verde **no último commit**: check que sumiu da lista não passou, só não rodou.
- PR que toca `.htaccess`, middleware, `routes/`, providers ou `bootstrap/app.php` leva a seção `## Infra Contract`.
- **Tela ou função que grava**, confira com teste: clique duplo e duas telas ao mesmo tempo geram um só registro; outra empresa e usuário sem permissão são recusados **na rota**, não só no botão; a soma das partes fecha no centavo; cancelar desfaz estoque e dinheiro uma vez só; registro antigo com campo vazio abre; com a chave desligada nada muda. Desfaça o conserto e veja o teste ficar vermelho.
- Mudou a capacidade de um módulo: atualize o `BRIEFING.md` dele no mesmo PR.

## 5. Protocolo da sessão

1. `brief-fetch` (o hook de abertura já tenta), depois `my-work`. Tarefa vive no MCP, nunca em markdown. Memória vive no git, nunca em `~/.claude/projects/*/memory/`.
2. Agente desktop, sem terminal interativo: `gh` e `git push` funcionam; senha digitada, `git rebase -i` e `gh auth login` não.
3. Agentes em paralelo: áreas separadas, sem git neles; quem chamou consolida.
4. Ao terminar: skill `encerrar-sessao`.

<!-- AUTO:SKILLS-BEGIN — gerado por scripts/governance/skills-index-generate.mjs (fonte única: frontmatter .claude/skills/*/SKILL.md). NÃO editar à mão; rode --write. -->
**Skills.** Segurança e disciplina: `commit-discipline` · `hostinger-dns-autonomy` · `incident-done-checklist` · `memory-first-secret-search` · `multi-tenant-patterns`. Use cada uma quando o assunto dela aparecer, mesmo que ninguém peça.
Disparam por pasta, intenção ou abertura: `brief-first` · `charter-first` · `constituicao-ui-aware` · `mcp-first` · `mwart-comparative` · `mwart-process` · `preflight-modulo` · `session-start-check`. Todas: [`_SKILLS-INDEX.md`](.claude/skills/_SKILLS-INDEX.md).
<!-- AUTO:SKILLS-END -->

## 6. Quando abrir o resto

Uma seção do `proibicoes.md`: `node scripts/governance/sec5-derive.mjs --secao <nome>`.

| Vai mexer em | Leia | Abre sozinho? |
|---|---|---|
| `Modules/`, `app/`, migrations | seções `registra`, `codigo`, `multi-tenant`, `sempre` | sim |
| Cálculo de valor ou estoque | seção `valor-estoque` | sim |
| Tela, CSS, protótipo | seções `precedencia`, `mwart`, `design-cowork` e [`fonte-de-design.md`](.claude/rules/fonte-de-design.md) | sim |
| Etapas (FSM) de venda e OS | seção `fsm` e [`what-oimpresso.md`](memory/what-oimpresso.md) | sim |
| `memory/`, ADR, skill, regra | seção `memoria` e [`propor-mudanca.md`](.claude/rules/propor-mudanca.md) | sim |
| Servidor, deploy, SSH, Windows, branch protection | seções `ambiente`, `gap-hostinger`; [`how-trabalhar.md`](memory/how-trabalhar.md) §SSH | só scripts de infra e workflows |
| Declarar pronto, smoke, evidência | seção `claim` | só rotas, middleware e telas |
| Protocolo do Wagner (R1 a R11), conduta | seções `regra-zero`, `comportamento` | não |
| Arquitetura, stack, IA, MCP | [`what-oimpresso.md`](memory/what-oimpresso.md), [ADR 0094](memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md) | não |
| Negócio, clientes, verticais | [`why-oimpresso.md`](memory/why-oimpresso.md) | não |
| Quem faz o quê, commits do time | [`regras-time.md`](memory/regras-time.md), [`TEAM.md`](TEAM.md) | não |

Quem não é o [W]: Luiz não mergeia sozinho, Maiara não faz deploy sozinha, Eliana[E] não mexe nos sprints de LGPD da Jana. Eliana(WR2) é cliente, outra pessoa.
