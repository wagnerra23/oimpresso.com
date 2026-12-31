---
id: modules-connector-resources-js-pages-api-index-charter
page: /connector/client
component: Modules/Connector/Resources/js/Pages/Api/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/connector-page.jsx
owner: wagner
status: live
last_validated: "2026-10-05"
smoke: "2026-10-05 — render prod OK: screenshot em produção a 1280px aprovado por [W], depois do ajuste de espaçamento (#8677)."
parent_module: Connector
related_adrs: [21, 93, 155, 180, 190, 286, 300]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/connector-page.jsx"
  blueprint_screenshot_approval: "Wagner 2026-10-05 — screenshot em produção a 1280px, depois do ajuste de espaçamento (#8677)"
  derived_screens: [Api/Index (clients), Api/Docs, Api/Health, Api/Module]
  divergence_from_blueprint: "nenhuma — PT-01 lista + PT-04 confirmação; sem drawer (o client tem 4 campos)"
related_us: [US-CONN-001, US-CONN-013, US-CONN-021]
---

# Page Charter — /connector/client

> **Status:** live desde 2026-10-05 ([W2] aprovou o screenshot em produção, depois do ajuste de espaçamento do #8677). Até essa data era draft. F1 em `prototipo-ui/cowork/Wagner/connector-page.jsx`. Desde a thread Connector/04 (2026-10-01) `/connector/client` (`ClientController::index`) responde Inertia `Api/Index` — PR-a: lista, criar, excluir; PR-b: abas Documentação, Saúde e Módulo (`?aba=docs|saude|modulo`, componentes em `_components/ConnectorAbas.tsx`). A Blade `connector::clients.index` saiu na thread 06 (2026-10-05), junto com o `ConnectorController` e a rota `GET /connector/api`.
> Errata da cópia do Cowork: a rota da lista é `/connector/client`, não `/connector/api` (esta era `ConnectorController::index`, outra tela, que devolvia uma view inexistente — ver `_saida-01`; removida na thread 06 em 2026-10-05).
> Backend canon: `Modules\Connector\Http\Controllers\ClientController` (`index/store/destroy`; `regenerate` sai na thread 05) + `Http\Requests\StoreOauthClientRequest`.
> Middleware da rota: `web · SetSessionData · auth · language · timezone · AdminSidebarMenu · throttle:60,1`. As rotas de instalação usam `throttle:30,1` e o grupo `authh`.
> Autorização vigente: `auth()->user()->can('superadmin')` inline em `index`, `destroy`, `regenerate` + `authorize()` do FormRequest.

## Mission

Uma tela para **quem entra na empresa por API**: emitir credencial pra um app externo, ver quem está usando, e cortar o acesso quando o app sai de operação — sem abrir tabela do Passport e sem derrubar a integração que está em campo.

## Goals — Features (faz)

- Lista dos clients OAuth do negócio (`password_client=1`), com nome, `client_id`, tokens ativos nas últimas 24 h e quem criou.
- Criar client com **nome obrigatório** (até 191 caracteres) e aviso quando o nome repete um existente.
- Segredo **exibido uma única vez**, na criação ([W] 2026-08-19): a lista mostra selo "guardado · não é exibível" e nenhuma tela ou rota devolve o valor depois — nem para o administrador. O valor **continua guardado e válido**: credencial em campo (Delphi/WR Comercial) não pode parar de autenticar, nunca. Perdeu? emite outra e exclui a antiga.
- Excluir client em confirmação (PT-04) que **diz a consequência**: token já emitido continua valendo até vencer.
- Aba **Webhooks** (US-CONN-021): destinos da empresa ativa, cadastro com a escolha do que avisa, desativar e o histórico dos avisos, com filtro dos não entregues e "Enviar de novo" em cada um (UC-CONN-50). O segredo aparece uma vez, num bloco que fica até fechar. Sem editar e sem rotacionar.
- Aba **Documentação**: catálogo dos endpoints `connector/api/**` lido do arquivo de rotas (método · rota · controller · observação), o caminho do `POST /oauth/token` e as regras transversais (`auth:api`, `throttle:connector`, `log.delphi`, `timezone`).
- Aba **Saúde**: os três checks do `connector:health` com limiar, origem do número e o que significa falhar.
- Aba **Módulo**: estado, versão (`config('connector.module_version')`), migrações, instalar/atualizar/desinstalar declarando o `passport:install --force` pós-migração.

## Non-Goals — Features (NÃO faz)

- ❌ Editor de escopos/permissões por token — Passport aqui é password grant sem scopes.
- ❌ Client de autorização por navegador (`redirect` real, PKCE, `personal_access_client`).
- ❌ Painel de tráfego por endpoint (latência, taxa de erro) — isso é observabilidade, não esta tela.
- ❌ Emitir token pelo painel (o token nasce no app, com usuário e senha do colaborador).
- ❌ Gerar documentação (`scribe:generate` está comentado no controller; o catálogo aqui é leitura de rotas).
- ❌ **Regenerar as chaves do Passport pela tela** ([W] 2026-08-19): é comando de operação no servidor — derruba todo app externo, em todos os negócios.
- ❌ **Rotar/alterar o segredo de um client existente** ([W] 2026-08-19): credencial comprometida é excluída e emitida de novo; o contrato do desktop em campo não se altera.
- ~~❌ Delegar emissão de credencial por permissão ([W] 2026-08-19): fica em `superadmin`.~~ **Revogado por [W] 2026-10-01** (D1, 2ª rodada — `prototipo-ui/cowork/Wagner/cowork-inbox/officeimpresso/playbook/_DECISOES-W-2026-10-01b.md`): *"todos meus funcionários da empresa 1 podem ter acessos, e pode revogar minhas decisões anteriores"*. Delegar a funcionário do negócio operador **deixa de ser non-goal**; a trava é a da operadora (`Modules\Officeimpresso\Services\AcessoOperador`), nunca `business_id` chumbado. Primeira aplicação: o painel `/officeimpresso/client`. Este painel (`/connector/client`) segue `superadmin` no código — o que mudou é que estender a delegação a ele não contradiz mais o charter.
- ❌ **Revelar ou copiar o segredo de um client existente** ([W] 2026-08-19): não existe caminho de leitura na tela nem na API interna; `makeVisible('secret')` sai do controller.
- ❌ **Qualquer mudança que invalide credencial já instalada** ([W] 2026-08-19, restrição dura): rotação forçada, expiração de client, mudança de grant. O Delphi já está nos clientes e não pode ser alterado — autenticação existente não para, nunca.
  - ⚠️ **Errata [W] 2026-10-01:** até 2026-10-01 esta linha listava também *"hash de secret"* como mudança proibida. **Desatualizado** — decisão [W] 2026-10-01, textual: *"sim contrato desatualizado. porque eu descriptografo e gravo a senha nova no php"* (registrada em `prototipo-ui/cowork/Wagner/cowork-inbox/officeimpresso/playbook/_DECISOES-W-2026-10-01b.md`, [#8394](https://github.com/wagnerra23/oimpresso.com/pull/8394)). Segredo gravado com hash **é aceito e não invalida o Delphi**: o Passport 13 grava o hash ao salvar e confere o texto puro enviado pelo desktop no login (ver §Restrição dura).
- ❌ Cadastro de licença/equipamento Delphi — é do módulo Officeimpresso, não do Conector.

## UX targets

- Cabe em 1280px sem scroll horizontal com a sidebar de 256px aberta.
- Segredo nunca aparece sem uma ação do usuário (revelar ou copiar).
- Toda ação destrutiva nomeia o alcance: um client, ou a plataforma inteira.

## Anti-hooks (NÃO faz automaticamente)

- ❌ Não grava em GET (o `regenerate` vigente **é GET** — a tradução vira POST, UC-CONN-14).
- ❌ Não revela segredo no HTML inicial da página.
- ❌ Não regenera chave nenhuma sem confirmação.
- ❌ Não expõe enum/coluna crua (`password_client`, `revoked`, `personal_access_client`) na interface.
- ❌ Não cria client em nome de outro usuário: `user_id` é sempre quem está logado.

## Regras de domínio (12)

| # | Regra | Onde vive |
|---|---|---|
| R1 | A lista mostra só clients do negócio da sessão: `oauth_clients` × `users.business_id` com `password_client=1` | `ClientController::index` |
| R2 | Segredo **nunca** entra na resposta da listagem: a coluna nem é selecionada (thread 03). O valor aparece só no flash `connector_credencial` da criação, num bloco copiável que fica até fechar — não em toast ([W] 2026-08-19). O banco guarda o **hash** do segredo (Passport 13, cast `hashed`); o login confere o texto puro por `Hash::check`. _Errata [W] 2026-10-01: até essa data esta regra dizia "`Passport::hashClientSecrets()` fica desligado — hash invalidaria as credenciais já instaladas no Delphi"; desatualizado (decisão [W] 2026-10-01)._ | `ClientController::index/store` |
| R3 | Criar client exige `name` (string, até 191). Sem nome, 422 | `StoreOauthClientRequest::rules` |
| R4 | Criar é operação de superadmin — o FormRequest recusa antes do controller (403) | `StoreOauthClientRequest::authorize` |
| R5 | O client nasce com `secret` de 40 caracteres, `redirect=http://localhost`, `password_client=1`, `personal_access_client=0`, `revoked=false`; o segredo volta **uma vez** na resposta da criação | `ClientController::store` |
| R6 | Excluir apaga a linha de `oauth_clients` do negócio e, na mesma transação, revoga os `oauth_access_tokens` ativos e os `oauth_refresh_tokens` deles ([W] D2, thread 02) | `ClientController::destroy` |
| R7 | Regenerar chaves da plataforma **não é ação de tela** ([W] 2026-08-19): `regenerate()` e a rota GET saem do módulo | `ClientController::regenerate` (a remover) |
| R8 | Em ambiente demo (`config('app.env') == 'demo'`) a tela mostra recusa e não lista nada | `index` + `Index.tsx` (`is_demo`) |
| R9 | O menu do módulo só aparece se o módulo estiver instalado (superadmin) ou se o pacote da assinatura tiver `connector_module` | `DataController::modifyAdminMenu` |
| R10 | Emitir/excluir credencial é `superadmin` **no código vigente**. A regra [W] 2026-08-19 que tornava isso obrigatório foi **revogada em 2026-10-01** (ver D1): delegar a funcionário do negócio operador é permitido. A permissão `connector.access` saiu do catálogo em 2026-10-01 (#8374) | `ClientController` + `DataController::user_permissions` |
| R11 | Instalar o módulo roda as migrações e depois `passport:install --force` | `InstallController::postMigrationSteps` |
| R12 | A API externa responde sob `auth:api` + `throttle:connector` (120/min por usuário + IP, teto de 600 por usuário; sem login, 120 recusas/min por IP) + `log.delphi`; o contrato de resposta do Delphi é string literal (`S;…`/`N;…`) e não pode mudar | `Routes/api.php` + `LicencaComputadorController` |

## Achados de auditoria (A1–A7 — entram como pedido, não como regra a preservar)

| # | Achado | Prova no código | Risco |
|---|---|---|---|
| A1 | Segredo impresso em texto puro na tabela e `makeVisible('secret')` no controller | `clients/index.blade.php` `{{$client->secret}}` + `ClientController::index` | vazamento por screenshot/ombro/log → [W] mandou fechar o caminho de leitura, sem tocar no valor guardado (D6) |
| A2 | `connector.access` declarada e nunca verificada | `DataController::user_permissions` × `ClientController` | sugere delegação que não é verificada. Em 2026-08-19 o encaminhamento era remover; desde 2026-10-01 (D1 revogada) a saída pode ser **verificá-la**, com a trava do negócio operador |
| A3 | Excluir client não revoga tokens emitidos | `destroy()` sem `oauth_access_tokens` | acesso continua até o token vencer |
| A4 | Botão "regenerate_doc" executa `passport:install --force` | `regenerate()` com `scribe:generate` comentado | derruba toda integração → botão e rota removidos ([W] D4) |
| A5 | Excluir sem confirmação e sem aviso de consequência | `Form::open(... 'method' => 'delete')` direto no botão | perda de acesso por clique errado |
| A6 | `create()`/`show()`/`edit()` devolvem views inexistentes (`connector::create`, `connector::show`, `connector::edit`); o primário do menu aponta `/connector/client/create` | `ClientController` + `DataController` `primary.href` | 500 no caminho principal do menu |
| A7 | As rotas de install/uninstall/update são **GET** (o `regenerate` sai junto) | `Routes/web.php` | ação destrutiva por URL (pré-fetch, histórico, link colado) |

## Dados / props / estado

```
Api/Index (Inertia) — PR-a, thread 04 (2026-10-01)
  clients: Array<{ id: number, name: string, user_name: string,
                   created_at: string|null, active_tokens_24h: number }>   // sem `secret`, nunca
  is_demo: bool                                            // demo => clients = []
  endpoints_count: number                                  // rotas com prefixo connector/api/
  credencial: { id: number, name: string, secret: string } | null   // flash da criação, uma vez
// PR-b (2026-10-01)
  endpoints: Array<{ metodos: string, rota: string, acao: string }>   // lido das rotas connector/api/
  modulo: { instalado: bool, versao: string, migracoes: number }
// Thread 07 (CONN-O7) — por client, acessos abertos de usuários do MESMO negócio (UC-CONN-21)
  clients[].tokens: Array<{ user_name: string, last_used_at: string|null, expires_at: string|null }>  // top 5
  clients[].tokens_resto: number                                          // demais acessos abertos
// Thread 08 (2026-10-05)
  webhooks: { destinos: Array<{ id, empresa, url, avisa: string[], ativo, criado, ultimo_aviso }>, avisos: Array<{ id, quando, aviso, url, situacao, detalhe, tentativas }> }
  webhook_eventos: Array<{ chave, nome, vai }>             // só o que esta versão emite
  webhook_segredo: { empresa, url, segredo } | null        // sai da sessão ao ser mostrado, uma vez
  empresa: { id: number, nome: string }                    // a da sessão
  saude: Array<{ executado_em: string, ok: bool, tokens_active_24h: number|null,
                 licencas_recent_24h: number|null, rotas_registradas: number, issues: string[],
                 delphi: { chamadas_24h: number|null, desvios_24h: number|null, taxa_desvio: number|null } }>
        // histórico do connector:health, 14 dias, de todos os negócios (tela só de superadmin)
```

Estado local da tela: aba (`clients|webhooks|docs|saude|modulo`), busca, segredo revelado por linha, modal de criação, confirmação de exclusão, confirmação de regeneração, painel de credencial recém-criada, aviso fugaz.

## Decisões [W] 2026-08-19 (fecham as pendências)

| # | Decisão | Consequência |
|---|---|---|
| D1 | ~~**Fica em superadmin.** Emitir/excluir credencial de API não se delega.~~ **REVOGADA por [W] 2026-10-01** (2ª rodada, `_DECISOES-W-2026-10-01b.md`): delegação permitida a todo funcionário do negócio operador. | Fato datado preservado: de 2026-08-19 a 2026-10-01 a decisão era superadmin-only. Hoje UC-CONN-09 descreve o comportamento **vigente** (403), não uma proibição; se a delegação vier para este painel, o caso muda no mesmo PR. |
| D2 | **Excluir revoga em cadeia.** | `destroy` revoga os `oauth_access_tokens` do client no mesmo ato, com a contagem na confirmação (UC-CONN-12). |
| D3 | **Sem rotação de segredo.** Não existe e não pode passar a existir. | Nenhum endpoint de rotação; credencial comprometida = excluir + emitir nova. Non-goal registrado. |
| D4 | **Regenerar chaves sai da tela.** | Botão removido do F1; `ClientController::regenerate` e `Route::get('/regenerate')` removidos; a operação vive no servidor. |
| D6 | **Ninguém vê segredo — nem o administrador.** | Fecha o **caminho de leitura**, não o valor: `makeVisible('secret')` removido, nenhuma rota devolve `secret`, a lista mostra selo, o valor aparece só na resposta do POST de criação. Sem migração de coluna. _Errata [W] 2026-10-01: até essa data dizia também "**Sem `hashClientSecrets()`**"; desatualizado — segredo com hash é aceito (decisão [W] 2026-10-01)._ |
| D7 | **Licenças/equipamentos é do Officeimpresso, com permissão de suporte** — assunto diferente da API. | A proposta sai do escopo do Conector: tela no módulo Officeimpresso, permissão própria do suporte (não superadmin). |
| D5 | **`/docs` é substituído** pela aba Documentação (catálogo lido das rotas). | Item de menu removido no `DataController::modifyAdminMenu`. |

### Pendência que restava (fechada em 2026-10-05)

- **[W2]** screenshot da tela Inertia em produção (gate `golden_live`, ADR 0107) → charter vira `status: live`. ✅ Aprovado por [W] em 2026-10-05.

## Restrição dura — o Delphi em campo ([W] 2026-08-19)

O WR Comercial (Delphi) está instalado nos clientes e **não pode ser alterado**. Disso decorre, para qualquer onda deste módulo:

- Credencial já emitida **continua autenticando indefinidamente**. Nada de rotação compulsória, validade de client ou troca de grant.
  - Regra e validade por credencial (UC-CONN-28 e 29, 2026-12-24) são escolha de quem administra, para integrações novas. O servidor recusa aplicá-las na credencial do WR Comercial, e o usuário central dele nunca passa por essa conferência.
  - ⚠️ **Errata [W] 2026-10-01:** até 2026-10-01 esta linha proibia também *"hash de `client_secret`"*. **Desatualizado** (decisão [W] 2026-10-01, *"eu descriptografo e gravo a senha nova no php"*). Hash não invalida o desktop porque o servidor não compara o valor guardado com o enviado — ele confere: o Delphi manda o segredo em texto puro, e o Passport 13 grava o hash ao salvar (`vendor/laravel/passport/src/Client.php:126-134`, `castAttributeAsHashedString`) e valida com `Hash::check` (`vendor/laravel/passport/src/Bridge/ClientRepository.php:35-40`). Prova em teste: `Modules/Officeimpresso/Tests/Feature/OauthClientIdTest.php` — client legado com secret em hash emite token no password grant.
- O contrato de resposta da API não muda (ADR 0021): `S;…` / `N;…`, `VersaoNova;VersaoMinObrigatoria`, JSON do registrar.
- Endurecimento de segurança aqui é **remover caminho de leitura e de escrita indevida** (quem vê, quem apaga, o que é logado) — nunca mexer no que o app em campo envia ou espera.
- Exclusão de client segue permitida e revoga em cadeia (D2): é ação deliberada do administrador sobre um app que saiu de operação, não efeito colateral de migração.

## Testes (mínimos)

Casos: [`Index.casos.md`](./Index.casos.md). Teste: `Modules/Connector/Tests/Feature/ApiClientsPanelTest.php` — casos derivados de UC-CONN-01..16 (ver `Index.casos.md`). Nascem vermelhos em UC-CONN-12 (revogação em cadeia), UC-CONN-14 (rota de regenerar removida) e UC-CONN-15 (rota de criação sem view). UC-CONN-09 descreve o comportamento vigente (403); a ratificação de 2026-08-19 foi revogada em 2026-10-01 (D1).
