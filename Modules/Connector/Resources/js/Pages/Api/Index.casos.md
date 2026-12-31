---
id: modules-connector-resources-js-pages-api-index-casos
casos: Connector · API clients · /connector/client
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a tela que emite e corta o acesso dos apps externos (WR Comercial em campo). Segredo vazado na lista ou credencial de outro negócio visível é incidente; credencial instalada que para de autenticar quebra cliente que não pode ser atualizado.
owner: wagner
last_run: "2026-12-31"
revalidacao_2026_12_29: "O botão que confirma a exclusão do client passou a vermelho. Nenhum caso depende da cor."
revalidacao_2026_12_28: "Trocar sem parar passou a perguntar na janela do sistema (UC-CONN-29); o menu de cada linha diz de qual client é. Teste de navegador novo: tests/Browser/Connector/PainelApiBrowserTest.php. Tabelas na forma do protótipo e exclusão recusada dita na tela (UC-CONN-60)."
revalidacao_2026_12_25: "Aba Webhooks na tela: UC-CONN-36 a 38 novos. As outras abas não mudam."
revalidacao_2026_12_23: "Aba Webhooks: UC-CONN-30 a 35 novos. Os casos das outras abas não mudam."
revalidacao_2026_12_22: "Só o cabeçalho mudou: ganhou as abas do item da PLATAFORMA (SuperadminTabs, US-SUPER-013), visíveis só para o superadmin. Nenhum caso muda de veredito."
---

<!-- REVALIDAÇÃO 2026-12-31 (G-6, ADR 0511): a mudança na tela é só o recuo do título e dos blocos, para alinhar com o menu por ramo. Nenhum caso muda. -->

# Casos de Uso & Aceite — Connector · API clients (`/connector/client`)

> **Âncora:** [charter](./Index.charter.md) (regras R1–R12, achados A1–A7, decisões [W] D1–D7 de
> 2026-08-19). Derivados da cópia do Cowork (`cowork-inbox/connector/Index.casos.md`), não do
> `Index.tsx`. Erratas aplicadas na thread 04: a rota da lista é `/connector/client`; UCs em
> `## UC-`. Todos `🧪` até o run MySQL — o teste faz `markTestSkipped` em SQLite.
> Teste: `Modules/Connector/Tests/Feature/ApiClientsPanelTest.php`.
> Revalidado em 2026-10-05: a tela mudou só no espaçamento das células e no recuo da busca
> (#8677); nenhum UC descreve layout, então nenhum caso mudou.

## UC-CONN-01 · A lista é do meu negócio · `must` `[T0]`

**Dado** clients OAuth de dois negócios **Quando** o superadmin abre `/connector/client` **Então**
vê só os clients cujo `user.business_id` é o da sessão, e só `password_client=1`.

Status: 🧪

## UC-CONN-02 · O segredo não é exibível · `must` `[T0]`

**Dado** um client existente **Quando** abro a lista ou o detalhe **Então** nenhum caminho devolve
o segredo — a coluna mostra "guardado · não é exibível" e o payload não tem `secret`. O valor
segue guardado e válido no banco ([W] D6).

Status: 🧪

## UC-CONN-03 · Tokens ativos por client · `should`

**Dado** um client com tokens **Quando** a lista carrega **Então** `active_tokens_24h` conta só os
não revogados, não vencidos e tocados nas últimas 24 h; zero aparece como travessão.

Status: 🧪

## UC-CONN-04 · Nome é obrigatório · `must`

**Dado** o formulário de criação **Quando** o nome está vazio **Então** a recusa é "O nome do
client OAuth é obrigatório." — mesma frase do `StoreOauthClientRequest`. O teto de 191
caracteres segue a mesma regra no servidor.

Status: 🧪

## UC-CONN-07 · A credencial aparece uma vez, pra copiar · `must`

**Dado** que salvo o client **Então** ele nasce com segredo de 40, `redirect=http://localhost`,
`password_client=1`, `personal_access_client=0`, `revoked=false` e `user_id` de quem está logado;
o segredo volta **uma vez**, num bloco copiável que fica até o usuário fechar (não em toast).

Status: 🧪

## UC-CONN-08 · Criar é de superadmin · `must` `[T0]`

**Dado** um usuário sem `superadmin` **Quando** faz POST em `/connector/client` **Então** recebe 403
do `authorize()` do FormRequest.

Status: 🧪

## UC-CONN-09 · Não se delega por permissão · `must`

**Dado** um usuário com `connector.access` e sem `superadmin` **Quando** abre a lista **Então**
recebe 403. Comportamento **vigente**, não mais proibição: a D1 ([W] 2026-08-19) foi revogada
por [W] 2026-10-01 (2ª rodada) — delegar a funcionário do negócio operador é permitido. Se a
delegação vier para este painel, este caso muda no mesmo PR.

Status: 🧪

## UC-CONN-11 · Excluir é do meu negócio · `must` `[T0]`

**Dado** um client de outro negócio **Quando** o superadmin tenta excluí-lo pelo id **Então** nada
é apagado nem revogado.

Status: 🧪

## UC-CONN-12 · Excluir revoga em cadeia · `must`

**Dado** um client com tokens ativos **Quando** é excluído **Então** os access tokens e os refresh
tokens deles ficam revogados na mesma transação, e a confirmação avisa que os acessos caem.

Status: 🧪

## UC-CONN-16 · Demonstração recusa · `must`

**Dado** `APP_ENV=demo` **Quando** abro a tela **Então** nenhum client é listado, o botão de criar
fica indisponível e nenhum segredo vai no payload.

Status: 🧪

## UC-CONN-13 · A tela não regenera chaves · `must`

**Dado** o painel **Então** não há ação de regenerar chaves; `ClientController::regenerate` sai
(thread 05).

Status: 🧪

## UC-CONN-14 · A rota de regenerar deixa de existir · `must`

**Dado** GET ou POST em `/connector/regenerate` **Então** 404 (thread 05).

Status: 🧪

## UC-CONN-15 · O primário do menu não estoura · `must`

**Dado** `/connector/client/create` **Então** nunca 500 (thread 05).

Status: 🧪

## UC-CONN-19 · Catálogo bate com as rotas · `should`

**Dado** as rotas com prefixo `connector/api` **Então** são pelo menos 20, o KPI "Endpoints
publicados" mostra a contagem real, e o catálogo da aba Documentação é esse mesmo conjunto —
toda linha existe nas rotas, nenhuma é escrita à mão (thread 04 PR-b).

Status: 🧪

## UC-CONN-21 · Quem usa a credencial · `should` `[T0]`

**Dado** um client com acessos abertos **Quando** a lista carrega **Então** cada client traz
`tokens` (colaborador, último uso, vencimento) dos tokens não revogados e não vencidos, do uso
mais recente ao mais antigo, até 5, e `tokens_resto` com a contagem dos demais. Só entram
usuários do negócio da sessão: token aberto por usuário de outro negócio com o mesmo client
nunca aparece. "Ver quem usa" abre o drawer; a confirmação de excluir nomeia quem perde o
acesso (thread 07).

Status: 🧪

## UC-CONN-25 · A aba Módulo mostra o estado medido · `should`

**Dado** o painel **Quando** abro a aba Módulo **Então** versão (`config('connector.module_version')`),
número de migrações do módulo e situação de instalação vêm do servidor, não de texto fixo; instalar,
atualizar e desinstalar levam às confirmações do `InstallController` (o GET não executa nada).

Status: 🧪

## UC-CONN-26 · Cada execução do `connector:health` vira uma entrada do histórico · `should`

**Dado** a rotina `connector:health` **Quando** ela roda **Então** grava em
`storage/app/connector/health-history.json` uma entrada com data, os três valores (tokens em 24 h,
licenças em 24 h, rotas), `issues[]` e o desvio do DelphiSync em 24 h (chamadas do `log.delphi` com
corpo × as de formato desconhecido), e poda o que passou de 14 dias. Check que não pôde medir grava
`null`, não zero (thread 08). Teste: `ObservabilityTest.php`.

Status: 🧪

## UC-CONN-27 · A aba Saúde lê o histórico, não executa o comando · `should`

**Dado** o histórico publicado **Quando** abro a aba Saúde **Então** recebo as execuções dos últimos
14 dias (a mais antiga sai), vejo a última execução com os alertas, uma série por check (a última
execução de cada dia) e os desvios do dia; sem execução publicada, um vazio que diz que a rotina não
rodou (thread 08).

Status: 🧪

## UC-CONN-28 · Limitar o que uma credencial pode · `T0`

**Dado** uma credencial **Quando** marco só ler, escolho áreas, redes, ritmo ou validade **Então** a chamada fora disso
recebe a recusa com o motivo (403, 401 ou 429 com `Retry-After`), a mudança fica na auditoria sem o segredo, e credencial
sem regra segue como antes. Credencial de outro negócio responde 404. A do programa instalado nos clientes não recebe
regra nem prazo (422).

Status: 🧪

## UC-CONN-29 · Trocar a credencial sem parar a integração · `should`

**Dado** uma credencial em uso **Quando** escolho "Trocar sem parar" e confirmo na janela do sistema **Então** nasce outra com as mesmas regras e o segredo
aparece uma vez, a antiga segue valendo pelos dias pedidos e depois disso é recusada.

Status: 🧪

## UC-CONN-48 · A venda aberta pela API segue a regra da lista · `must` `[T0]`

**Dado** um usuário com acesso à API **Quando** abre uma ou várias vendas pelo número **Então** vale a mesma
regra da lista: as permissões, as lojas, só as próprias ou as da sua comissão (com as da equipe, quando a pessoa
tem uma), e a situação de pagamento.
Quem registra venda relê a que registrou. Teste: `Modules/Connector/Tests/Feature/VendaPelaApiContratoTest.php`.

Status: 🧪

## UC-CONN-49 · A lista de devoluções segue a regra da tela · `must` `[T0]`

**Dado** devoluções de venda registradas **Quando** a API pede a lista **Então** ela exige a permissão da tela
de devoluções, mostra só as próprias a quem só vê as próprias e responde normalmente quando há devolução.
Teste: `Modules/Connector/Tests/Feature/VendaPelaApiContratoTest.php`.

Status: 🧪

## UC-CONN-30 · Cada destino diz de qual empresa é · `must` `[T0]`

**Dado** destinos de duas empresas **Quando** o superadmin abre a aba Webhooks **Então** vê só os
destinos e avisos da empresa da sessão, com o nome da empresa lido do registro do destino, e nenhum
segredo no payload ([W] 2026-12-23).

Status: 🧪

## UC-CONN-31 · Destino não cai em empresa errada · `must` `[T0]`

**Dado** o formulário aberto na empresa A **Quando** a empresa ativa muda em outra aba e o usuário
cadastra **Então** o servidor recusa e não grava nada. O cadastro aceito grava sempre a empresa da
sessão.

Status: 🧪

## UC-CONN-32 · O segredo do destino aparece uma vez · `must` `[T0]`

**Dado** um cadastro aceito **Quando** o painel recarrega **Então** o segredo de 40 caracteres vem uma
única vez; na visita seguinte e na trilha de auditoria ele não aparece. No banco fica cifrado.

Status: 🧪

## UC-CONN-33 · Só endereço público e sem repetição · `must` `[T0]`

**Dado** um endereço `http`, de rede interna ou já ativo na empresa **Quando** cadastro **Então** a
recusa vem em português no campo e nada é gravado.

Status: 🧪

## UC-CONN-34 · Webhook é de superadmin, fora da demonstração · `must` `[T0]`

**Dado** um usuário sem `superadmin`, ou `APP_ENV=demo` **Quando** tenta ver, cadastrar ou desativar
**Então** não vê destino nem aviso e recebe 403 ao gravar.

Status: 🧪

## UC-CONN-35 · Desativar é da minha empresa e guarda o histórico · `must` `[T0]`

**Dado** um destino **Quando** o desativo **Então** ele fica inativo e os avisos continuam na lista,
com o resultado em palavras (sem texto técnico de erro). Destino de outra empresa não muda.

Status: 🧪

## UC-CONN-36 · Cada destino recebe só o que foi escolhido · `must`

**Dado** o formulário de cadastro **Quando** marco os avisos **Então** o destino guarda só os marcados, a
lista diz quais são e o histórico escreve cada aviso em palavras. Sem nenhum marcado, ou com um que esta
versão não emite, a recusa vem em português e nada é gravado.

Status: 🧪

## UC-CONN-37 · O segredo fica na tela até eu fechar, e não volta · `must` `[T0]`

**Dado** um destino recém-cadastrado **Quando** troco de aba ou desativo outro destino **Então** o segredo
continua à vista; depois de fechado, nem trocar de aba nem voltar pelo histórico do navegador o mostra de
novo. Se a cópia falhar, a tela diz. Teste: `tests/js/connector-webhooks.test.tsx`.

Status: 🧪

## UC-CONN-38 · A aba Webhooks cabe no celular · `should`

**Dado** destinos com endereço comprido **Quando** abro a aba em 390 ou 1280 de largura **Então** a página
não rola para o lado e dá para cadastrar e desativar. Teste: `e2e/connector-webhooks.spec.ts`.

Status: 🧪

## UC-CONN-41 · Limite de chamadas por empresa · `must` `[T0]`

**Dado** o limite por empresa definido nas regras do sistema inteiro e uma empresa com várias integrações **Quando** a soma passa do limite por minuto **Então** ela
recebe 429 com quanto esperar, e as outras empresas seguem normais. O programa de mesa fica de fora.

Status: 🧪

## UC-CONN-42 · Repetir a mesma gravação não duplica · `must`

**Dado** uma gravação com o cabeçalho `Idempotency-Key` **Quando** ela é repetida igual **Então** a
resposta é a da primeira e nada é gravado de novo; com outros dados, 409; se a primeira deu erro, a
chave volta a valer. Se o servidor parou no meio, depois de dez minutos a resposta diz para conferir se o
registro existe antes de mandar com chave nova. Sem o cabeçalho, nada muda.

Status: 🧪

## UC-CONN-43 · Uso de cada credencial · `should`

**Dado** chamadas feitas por uma credencial **Quando** abro a lista **Então** vejo quantas em 30 dias,
quantas com erro e qual foi o último.

Status: 🧪

## UC-CONN-39 · Auditoria da empresa no sistema de segurança dela · `[T0]`

**Dado** um destino de aviso que assina `auditoria.lote` **Quando** há registro novo **Então** ele chega em lotes
de até 200, assinado e sem repetir, só com o da própria empresa **E** vai quem fez, o quê, sobre qual registro e
quais campos, nunca o conteúdo dos campos. Teste: `tests/Feature/Users/GovernancaDeAcessoTest.php`

Status: 🧪

## UC-CONN-40 · Aplicativo antigo pede para atualizar · `should`

**Dado** uma versão mínima definida na plataforma **Quando** um aplicativo mais antigo chama a API **Então** recebe
426 com o aviso **E** sem versão mínima, todos seguem entrando. Teste: `tests/Feature/Users/GovernancaDeAcessoTest.php`

Status: 🧪

## UC-CONN-44 · Contatos e leads pela API pedem a permissão da tela · `must` `[T0]`

**Dado** a regra "Valores só para quem tem a permissão" ligada na empresa **Quando** alguém sem permissão de clientes,
fornecedores ou leads pede esses cadastros pela API **Então** recebe 403 **E** quem só vê os próprios recebe os que
cadastrou e os que foram passados a ele, um lado de cada vez **E** desligada, nada muda.
Teste: `tests/Feature/Users/LojaELeituraContratoTest.php`

Status: 🧪

## UC-CONN-45 · Preço de custo pela API só para quem vê custo · `must` `[T0]`

**Dado** a mesma regra ligada **Quando** quem não vê preço de compra nas telas pede produto pela API **Então** os
campos de custo vêm vazios e o resto vem igual **E** quem vê custo recebe tudo. Teste: `tests/Feature/Users/LojaELeituraContratoTest.php`

Status: 🧪

## UC-CONN-60 · Exclusão recusada fica dita na tela · `should`

**Dado** uma credencial na lista **Quando** confirmo a exclusão e o servidor não a confirma **Então** um aviso na tela diz qual credencial
não foi excluída e que quem a usa segue com acesso, com "Tentar de novo" **E** copiar um valor só diz "copiado" quando o navegador confirma.
Teste: `tests/js/connector-exclusao-recusada.test.tsx`

Status: 🧪

## Backlog (sem teste ainda — não são UC até ganharem um)

- [BACKLOG] Nome repetido avisa e não bloqueia ("depois ninguém sabe qual revogar") — implementado na tela, sem teste.
- [BACKLOG] Confirmação de excluir nomeia o client e diz que os acessos caem — implementada na tela, sem teste.
- [BACKLOG] Primeira vez: estado vazio explica o que é a credencial e oferece "Criar o primeiro API client" — implementado, sem teste.
- [BACKLOG] Perder o segredo tem caminho: kebab oferece "Emitir credencial nova", nunca "revelar" — implementado, sem teste.
- [BACKLOG] Credencial instalada nunca para de autenticar (`POST /oauth/token` com client pré-existente) — há teste sem id de UC.
- [BACKLOG] Aba Módulo avisa do `passport:install --force` antes de instalar/atualizar — implementado na tela, sem teste.
- [BACKLOG] O menu leva à aba Documentação (`/connector/client?aba=docs`) — implementado no `DataController`, sem teste.
- [BACKLOG] Menu depende de instalação ou de `connector_module` no pacote — thread 05.
