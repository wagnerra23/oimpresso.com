---
id: resources-js-pages-settings-payment-gateways-index-casos
casos: Gateways de Pagamento · /settings/payment-gateways
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
---

> ℹ️ **`last_run` 2026-12-22 → 2026-12-23 (G-6): sem mudança na tela.** A entrada do [#13248](https://github.com/wagnerra23/oimpresso.com/pull/13248) no `main` deu data de 23/12 ao `Index.tsx`, com o mesmo conteúdo. Os testes de tela (`tests/js/paymentgateway*`, 35 casos) foram repetidos em 23/12 e passaram; os de servidor e de navegador ficam com o CI.

> ℹ️ **`last_run` 2026-12-16 → 2026-12-22 (G-6): gavetas e janelas passam aos componentes do DS.** No `Index.tsx` muda só o Esc: quem fecha é a camada de cima (UC-PGSET-15). Rotas, dados enviados, permissão e credencial não mudam.

> ℹ️ **`last_run` 2026-11-19 → 2026-12-09 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O redesenho da Cobrança ([#12160](https://github.com/wagnerra23/oimpresso.com/pull/12160)) tirou `Btn`/`KpiCard`/`PageHeader`
> do `_components/atoms` da Cobrança; esta tela importava os três de lá, e eles foram para
> `_components/atoms-settings.tsx` **sem mudança de código**. Só o caminho do import mudou.

> ℹ️ **`last_run` 2026-09-11 → 2026-10-02 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#8505](https://github.com/wagnerra23/oimpresso.com/pull/8505) foram **3 atributos `data-contract`**
> (âncoras do contrato de tela `paymentgateway-gateways.contract.json`) em elementos que já existiam. Zero handler, zero prop,
> zero copy, zero classe (verificado: removido o atributo `data-contract`, as linhas `-` e `+` do
> `git diff origin/main...HEAD -- Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.tsx` ficam idênticas).
> **Nenhum UC desta tela foi reexecutado**; o bump significa *trio reconciliado com a tela nesta data*, igual ao de 2026-09-11 abaixo.
>
> ℹ️ **`last_run` 2026-08-25 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Gateways de Pagamento

> Tela Tier-0 (**segredos/credenciais** + toggle que libera/trava emissão de cobrança). Persona: **Wagner** (superadmin).
> Passo 3 do [template-onda-modulo] (régua por tela) — complementa a [CAPTERRA-FICHA](../../../../../memory/requisitos/PaymentGateway/CAPTERRA-FICHA.md) (nota 67) sem roadmap paralelo.
>
> **Status:** ✅ passa (UC-id citado por teste, no manifesto) · 🧪 comportamento tem teste Feature mas **sem UC-id** (débito de rastreabilidade G-2) · ⬜ não verificado · ❌ quebrou.
>
> ⚠️ **Débito real desta tela = rastreabilidade, não ausência de teste.** O comportamento já é defendido por `PaymentGatewaysControllerTest` + `PaymentGatewaysControllerStoreTest` (Feature/MySQL, verdes no CT100). O que falta é a G-2 ([ADR 0264]): nenhum teste **cita** um `UC-PG-NN`, então nenhum caso está no manifesto. Cada item vira `UC-PG-NN` **no mesmo PR** que adicionar o id ao teste que já existe (edição de 1 linha) — [ADR 0062] CT100.

> ℹ️ **`last_run` 2026-08-12 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.
---

## Casos com id (promovidos do backlog em 2026-09-23)

> **Fonte de cada UC:** charter (§Goals + §Automation Anti-hooks) **cruzado** com o controller real `PaymentGatewaysController@index` (`Inertia::render('Settings/PaymentGateways/Index')` + `defer` de `gateways`/`kpis`) e `@toggle`. Nenhum UC vem do protótipo.
>
> **Prefixo `UC-PGSET-`, não `UC-PG-`:** o `CnabRetorno.casos.md` irmão também anuncia promoção a `UC-PG-NN`; dois donos com o mesmo id fazem a prova de um creditar o outro (§5 2026-09-04). Prefixo por tela evita a colisão.
>
> **Teste:** `tests/Feature/PaymentGateway/PaymentGatewaysSettingsContratoTest.php` — tenant fictício **98**, adversário **99** ([ADR 0358]), nunca biz=4; nenhuma chamada a API de gateway; cada caso negativo tem controle positivo ao lado.
>
> ⚖️ **Onde roda, e com que força.** O contrato roda na lane de PR `paymentgateway-pest.yml` desde 2026-10-28 (o run-set inclui `tests/Feature/PaymentGateway/`). Medido no run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (push em main, 2026-11-16): os 7 `UC-PGSET` com `✓`, suíte `232 passed (740 assertions)`. A lane é **advisory** e roda em PR só no `opened`/`reopened` (sem `synchronize`). O E2E de navegador (`tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php`, com axe CRITICAL) roda no step advisory `E2E de comportamento + axe · PaymentGateway/Index` do `visual-regression.yml`. _Até 2026-11-19 este parágrafo dizia que nenhuma lane de PR executava o arquivo; era verdade em 2026-09-23._

## UC-PGSET-01 · Abrir a tela e ver as credenciais do próprio business
- **Persona:** Wagner (superadmin) — abre `/settings/payment-gateways` para conferir o que está configurado.
- **Aceite:** Dado uma credencial do business da sessão · Quando abro a tela e a lista (prop deferida `gateways`) carrega · Então o componente é `Settings/PaymentGateways/Index` e a credencial aparece com o apelido, o driver e o estado `ativo` dela.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-01 abre a tela e a credencial do PROPRIO business aparece…` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-01`, com axe)
- **Regressão que defende:** lista vazia/quebrada na tela de config (ninguém consegue gerir gateway).
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-02 · `[T0]` Credencial de outro business nunca aparece na lista
- **Persona:** Wagner — vê só as credenciais do próprio business ([ADR 0093]).
- **Aceite:** Dado uma credencial no business 98 e outra no 99 · Quando o 98 carrega a lista · Então a própria aparece (controle positivo) e a alheia não.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-02 [T0] …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-02`, com axe)
- **Regressão que defende:** vazamento cross-tenant de credencial de cobrança.
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-03 · Toggle inverte `ativo` e persiste
- **Persona:** Wagner — confirma o toggle no modal Trust L3 para ligar/desligar um gateway.
- **Aceite:** Dado uma credencial ativa · Quando `POST …/{id}/toggle` · Então a resposta traz `ativo=false` e o banco grava `false`; um segundo toggle volta a `true`.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-03 …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-03`, com axe)
- **Regressão que defende:** toggle que responde mas não persiste (gateway "desligado" que continua emitindo).
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-04 · `[T0]` Toggle cross-tenant devolve 404 e não altera o registro
- **Persona:** Wagner — não consegue ligar/desligar credencial de outro business, nem por id direto.
- **Aceite:** Dado uma credencial ativa do business 99 · Quando o 98 faz `POST …/{id}/toggle` · Então 404 e a credencial alheia continua `ativo=true`.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-04 [T0] …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-04`, com axe)
- **Regressão que defende:** IDOR de escrita em credencial de cobrança de outro tenant.
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-05 · O payload da lista nunca carrega `config_json`
- **Persona:** Wagner — a tela mostra apelido/driver/estado, nunca o segredo do gateway (charter §Anti-hooks).
- **Aceite:** Dado uma credencial com `config_json` contendo um marcador inerte · Quando a lista carrega · Então o apelido está no payload (controle positivo) e o marcador não.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-05 …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-05`, com axe)
- **Regressão que defende:** segredo de gateway (api_key/client_secret) exposto no Inertia payload.
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-06 · KPIs contam só o business da sessão
- **Persona:** Wagner — os cards "ativos / health / total" refletem só o business dele.
- **Aceite:** Dado +1 ativa ok, +1 ativa não-ok, +1 inativa não-ok no 98 (e ruído no 99) · Quando recarrego `kpis` · Então `ativos` sobe 2, `total` sobe 3, `fail` sobe 1 (fail = ativa **e** health ≠ ok).
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-06 …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-06`, com axe)
- **Regressão que defende:** KPI contando outro tenant ou contando inativa como falha.
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16). `cobs_hoje` não é asserido por valor (fica no backlog).

## UC-PGSET-07 · Abrir a tela é read-only
- **Persona:** Wagner — abrir a tela não cria credencial nem dispara cobrança (charter §Anti-hooks).
- **Aceite:** Dado as contagens de `payment_gateway_credentials` e `cobrancas` · Quando renderizo a tela e recarrego `gateways` e `kpis` · Então as duas contagens não mudam.
- **Teste:** `PaymentGatewaysSettingsContratoTest` — `UC-PGSET-07 …` · navegador: `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` (`UC-PGSET-07`, com axe)
- **Regressão que defende:** efeito colateral de escrita no GET.
- **Status: ✅** passa — run [43956364526](https://github.com/wagnerra23/oimpresso.com/actions/runs/43956364526) (lane `paymentgateway-pest.yml`, push em main, 2026-11-16).

## UC-PGSET-08 · `[T0]` Configurar gateway exige `business_settings.access`
- **Persona:** usuário da empresa sem a permissão das Configurações (ex.: só vê o Financeiro) — não pode ver nem mexer em credencial de gateway.
- **Aceite:** Dado um usuário do business 98 sem `business_settings.access` · Quando abro a tela ou chamo store, update, destroy, toggle ou o upload de retorno CNAB · Então recebo 403 e o banco não muda; com a permissão, o mesmo pedido passa.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/Settings/PaymentGatewaysPermissaoContratoTest.php` — `UC-PGSET-08 [T0] …` (6 casos, cada um com controle positivo).
- **Regressão que defende:** qualquer usuário logado trocando `api_key`/`webhook_secret`, apagando credencial ou subindo retorno CNAB que dá baixa em cobrança (auditoria L0, 2026-11-19).
- **Status: 🧪** sem veredito.

## UC-PGSET-09 · Cadastrar o C6 com as credenciais da API
- **Persona:** dono da empresa que recebeu do C6 o acesso de parceiro (client_id, client_secret, certificado e chave) e quer emitir boleto com Pix pelo C6.
- **Aceite:** Dado o wizard Novo gateway com o driver C6 · Quando chego nas credenciais · Então o formulário pede Client ID, Client Secret (campo de senha), certificado .crt, chave .key e chave Pix aleatória opcional, e não pede agência/conta/código do cliente; ao criar, os campos vão em `config_json` e os dois arquivos em `cert_file`/`key_file`.
- **Teste:** `tests/js/paymentgateway-c6-credencial.test.tsx` — `UC-PGSET-09 — credencial do C6` (2 casos; falha com o formulário antigo).
- **Regressão que defende:** voltar a pedir os campos do CNAB para o C6, o que deixa a credencial sem como autenticar na API.
- **Status: 🧪** sem veredito.

---

## UC-PGSET-10 · Cadastrar a Cora pela Integração Direta
- **Persona:** dono da empresa com conta PJ Cora que criou a Integração Direta no app da Cora e baixou o certificado e a chave.
- **Aceite:** Dado o wizard Novo gateway com o driver Cora · Quando chego nas credenciais · Então o formulário pede Client ID, certificado e chave, e **não** pede client secret; ao criar, o client_id vai em `config_json` com `gateway_key=cora` e os dois arquivos em `cert_file`/`key_file`.
- **Teste:** `tests/js/paymentgateway-cora-credencial.test.tsx` — `UC-PGSET-10 — credencial da Cora` (2 casos).
- **Regressão que defende:** a Cora some do wizard, ou o formulário pede um secret que a Cora não fornece e trava o cadastro.
- **Status: 🧪** sem veredito.

---

## UC-PGSET-11 · Cadastrar o Sicredi pela API Cobrança
- **Persona:** dono da empresa associado a uma cooperativa Sicredi que gerou a chave da API no Portal do Desenvolvedor e o código de acesso no Internet Banking.
- **Aceite:** Dado o wizard Novo gateway com o driver Sicredi API · Quando chego nas credenciais · Então o formulário pede X-API-Key e código de acesso (campos de senha), cooperativa, posto e código do beneficiário, e **não** pede certificado nem chave; ao criar, os cinco campos vão em `config_json` com `gateway_key=sicredi_api`, só com dígitos nos três códigos, e nenhum arquivo é enviado.
- **Teste:** `tests/js/paymentgateway-sicredi-credencial.test.tsx` — `UC-PGSET-11 — credencial do Sicredi` (2 casos).
- **Regressão que defende:** o Sicredi some do wizard, ou o formulário pede certificado que a API Cobrança não usa, ou manda cooperativa/posto/beneficiário com máscara que o driver recusa.
- **Status: 🧪** sem veredito.

---

## UC-PGSET-12 · O assistente de gateway não cria credencial incompleta e fala sem jargão
- **Persona:** dono da empresa cadastrando o primeiro gateway, sem saber o que é FK, webhook ou comando de servidor.
- **Aceite:** Dado o assistente Novo gateway · Quando clico em "Configurar" num banco · Então ele abre direto nas credenciais desse banco. Quando falta um campo obrigatório (ou a cooperativa/posto/beneficiário do Sicredi não tem o tamanho certo) · Então "Avançar" fica desabilitado e a tela diz o que falta. Quando chego ao passo 3 sem conta vinculada · Então a tela avisa que o boleto pago não dá baixa nem entra na conciliação e aponta onde cadastrar a conta. Em nenhum passo aparece FK, nome de tabela, "onda futura" ou comando de servidor; no C6, na Cora e no Sicredi o aviso de pagamento é ativado pelo suporte, não colado no painel do banco. Nenhuma tarifa aparece como valor apagado, e cada banco tem selo próprio.
- **Teste:** `tests/js/paymentgateway-wizard-usabilidade.test.tsx` — `UC-PGSET-12 — assistente de gateway completo e sem jargão` (8 casos; com a trava e o aviso antigos, 4 ficam vermelhos).
- **Regressão que defende:** QA de tela em produção 2026-12-16 — avançava com credencial vazia, salvava "sem vínculo" calado, mostrava "Conta destino (FK accounts)" e "R$ [redacted…]" nas tarifas.
- **Status: 🧪** sem veredito.

## UC-PGSET-13 · As ações da linha testam a conexão e levam ao que o gateway precisa
- **Persona:** dono da empresa conferindo se o banco está respondendo, sem abrir cada gateway.
- **Aceite:** Dado um gateway na lista · Quando clico no botão de testar a conexão da linha · Então só aquele gateway é testado (`POST /settings/payment-gateways/{id}/health-check`) e um aviso diz "conexão OK" ou o problema com a mensagem do banco. Quando clico em "Testar todos" · Então o botão mostra "Testando…", os testes ficam travados até voltar a resposta e o aviso resume quantos falharam; falha de rede vira aviso de erro, nunca silêncio. Quando abro "Mais ações" · Então o menu leva às abas Webhook, Health e Histórico do drawer e oferece Ativar/Desativar, que passa pela confirmação antes de mudar.
- **Teste:** `tests/js/paymentgateway-acoes-linha.test.tsx` — `Gateways · ações da linha` (7 casos; sem o onClick do teste, com a aba errada no menu ou sem o ativar/desativar, 2 a 3 ficam vermelhos).
- **Regressão que defende:** scorecard 2026-07-05 (gap Affordance) — os botões de testar e "Mais ações" da linha não tinham handler, e "Testar todos" não mostrava resultado.
- **Status: 🧪** sem veredito.

## UC-PGSET-14 · A tela funciona só com teclado e é lida certo pelo leitor de tela
- **Persona:** operador que navega por teclado ou com leitor de tela.
- **Aceite:** Dado a lista · Então o liga/desliga de cada linha é um `switch` com o nome do gateway ("Inter matriz ativo") e o estado em `aria-checked`, e a coluna dos botões tem cabeçalho "Ações". Quando abro o drawer, o assistente, a confirmação ou os atalhos · Então o foco entra no diálogo, Tab e Shift+Tab ficam dentro dele e, ao fechar, o foco volta ao botão que o abriu. No drawer, as setas, Home e End trocam de aba e o painel diz qual aba o rotula. Em todos esses estados o axe não acusa violação de ARIA ou estrutura (contraste fica fora: jsdom não mede cor).
- **Teste:** `tests/js/paymentgateway-a11y.test.tsx` — `Gateways · acessibilidade` (6 casos; desfazendo o foco, as setas, o switch e o cabeçalho, os 6 ficam vermelhos). O teste de navegador `tests/Browser/PaymentGateway/GatewaysIndexBrowserTest.php` passa a achar o liga/desliga por `role=switch`.
- **Regressão que defende:** scorecard 2026-07-05 (a11y_wcag 76) — `aria-pressed` com rótulo que mudava e não nomeava o gateway, cabeçalho vazio, abas sem painel e diálogos sem foco preso nem devolvido.
- **Status: 🧪** sem veredito.

## UC-PGSET-15 · Gavetas e janelas seguem o tema, cabem no celular e fecham uma por vez
- **Persona:** dono da empresa cadastrando o banco no tema escuro ou pelo celular.
- **Aceite:** Dado o tema claro ou o escuro · Quando abro o gateway, o assistente ou a confirmação · Então fundo, texto e bordas vêm dos tokens do DS (a única cor fixa é o selo do banco, com letra branca). No celular a gaveta ocupa a largura toda e os campos lado a lado empilham. Com a confirmação por cima do gateway, o Esc fecha a confirmação e o gateway continua aberto; o Esc seguinte o fecha, e o foco volta a quem abriu. O texto não cita termo interno ("deprecated", "onda", comando de servidor, nome de tabela).
- **Teste:** `tests/js/paymentgateway-a11y.test.tsx` — `UC-PGSET-15 …` (2 casos) e os 2 de foco do `UC-PGSET-14`.
- **Regressão que defende:** avaliação de gavetas em produção 2026-12-22 — fundo cinza claro no tema escuro, 640px fixos no celular; o Esc com a confirmação aberta fechava o gateway de baixo.
- **Status: 🧪** sem veredito.

## UC-PGSET-16 · A aba Webhook mostra o endereço real do banco, copia e grava o segredo
- **Persona:** dono da empresa ligando o aviso de pagamento do banco.
- **Aceite:** Dado um gateway aberto na aba Webhook · Então o endereço aparece completo, com o número da minha empresa, igual à rota que recebe o aviso daquele banco. Quando clico em "Copiar" · Então o endereço vai para a área de transferência e a tela confirma; se a cópia falhar, a tela avisa. Nos bancos que conferem um segredo digitável (Inter, Pagar.me e Sicoob; no Asaas, o token de autenticação) há um campo que grava pelo "Salvar" sem apagar os outros dados; nos demais o campo não existe. Onde o suporte ativa o aviso (Inter, C6, Cora, Sicredi, BCB Pix) a tela diz isso em vez de mandar colar no banco. Banco sem aviso diz que não envia. `[T0]` O segredo gravado e o `?token=` nunca voltam para a tela, e gravar na credencial de outra empresa devolve 404.
- **Teste:** `tests/js/paymentgateway-webhook.test.tsx` e `tests/Feature/PaymentGateway/PaymentGatewaysWebhookEnderecoTest.php` — casos `UC-PGSET-16 …`.
- **Regressão que defende:** o endereço aparecia com o texto `{businessId}`, "Copiar" não tinha ação e "Rotacionar" só abria um campo que não gravava.
- **Status: 🧪** sem veredito.

## UC-PGSET-17 · Conta do Inter por arquivo pede só a conta e a empresa
- **Aceite:** Dado que a API do Inter não está liberada · Quando cadastro "Inter por arquivo" · Então informo conta, dígito, nome e CNPJ da empresa, sem certificado nem chave, e a conta nasce em produção (o banco não tem sandbox por arquivo).
- **Teste:** `tests/js/paymentgateway-inter-por-arquivo.test.tsx` — `UC-PGSET-17 …`
- **Status: 🧪** sem veredito.

## UC-PGSET-18 · O cadastro aceita o certificado e a chave que o banco manda
- **Persona:** dono da empresa ligando o C6, o Inter ou a Cora pela API.
- **Aceite:** Dado o `.crt` e o `.key` em texto (PEM) que o banco enviou · Quando salvo o gateway ou troco os arquivos · Então a credencial é gravada com os dois. Arquivo com o nome certo e o conteúdo errado é recusado, com a explicação na tela, e nada é criado.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/Settings/PaymentGatewaysPermissaoContratoTest.php` — `UC-PGSET-18 …` (2 casos).
- **Regressão que defende:** QA do C6 em 2026-12-29. A regra adivinhava o tipo pelo conteúdo, via texto puro e recusava certificado de verdade.
- **Status: ⬜** contrato nasce neste PR; veredito pendente da lane.

## UC-PGSET-19 · O cadastro do C6 não trava nem recebe a senha do oimpresso
- **Persona:** dono da empresa ligando o C6.
- **Aceite:** Dado o cadastro do C6 no último passo · Quando o site está em atualização ou a conexão cai · Então o botão volta de "Criando…" para "Criar gateway" e dá para tentar de novo. O Client Secret é marcado como segredo novo, para o navegador não o preencher com a senha do oimpresso.
- **Teste:** `tests/js/paymentgateway-c6-credencial.test.tsx` — `UC-PGSET-19 …`.
- **Regressão que defende:** cadastro da Eliana em 2026-12-29, preso em "Criando…" durante uma publicação.
- **Status: ⬜** contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando um teste citar o UC-id)

> Regra G-2: UC declarado em heading `## UC-*` sem teste que o cite = órfão → quebra `casos-gate`. Mantidos como bullets até o id ser wired no teste correspondente.

- **[BACKLOG · 🧪 tem teste] Lista gateways do business + warn deprecated** — PesaPal aparece com label `warn`. _Coberto por `...ControllerTest::lista gateways + warn deprecated PesaPal` (arquivo órfão de lane, biz=1). Não promovido: o `warn` é copy do controller, sem segunda fonte no charter._
- **[BACKLOG] KPI `cobs_hoje` por valor** — cobranças criadas hoje no business. Precisa fixture de `cobrancas`; não asserido por valor no UC-PGSET-06.
- **[BACKLOG · 🧪 tem teste] Novo gateway (wizard) cria credencial Inter sandbox** — e rejeita duplicata `(business_id, gateway_key, ambiente)`, rejeita conta de outro business (Tier 0), valida enum de `gateway_key`. _Coberto por `PaymentGatewaysControllerStoreTest` (4 casos)._
- **[BACKLOG · ⬜ sem teste] Health check on-demand atualiza `health_status`** — Dado botão "Testar todos" / "Rodar agora" · Quando aciono · Então o endpoint atualiza `health_status`/`latencia`/`last_check` no DB. _Charter prevê Pest GUARD `health-check endpoint atualiza health_status` mas o teste ainda não existe — candidato a UC + Pest._

## Como rodar a suíte
1. **Pest (MySQL real):** lane do PaymentGateway no CT100 ([ADR 0062]) — `PaymentGatewaysControllerTest` + `...StoreTest` já verdes.
2. **Cadência:** rodar ao fim de toda mexida na tela. UC ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-12-29 · [W+C] `UC-PGSET-18`: o envio do certificado e da chave aceita o arquivo em texto que o banco manda.
- 2026-12-24 · [W+C] `UC-PGSET-17`: Inter por arquivo no cadastro.
- 2026-12-22 · [W+C] Aba Webhook: endereço completo vindo do servidor, "Copiar" ligado e segredo gravado pelo Salvar; sai o "Rotacionar". Novo `UC-PGSET-16`.
- 2026-12-22 · [W+C] Gavetas e janelas passam a `Sheet`/`Dialog`/`Input`/`Button`/`Switch`/`Segmented` do DS; o foco volta por `useDevolverFoco` (hook compartilhado, no lugar do `useFocoNoDialogo` desta pasta). Novo `UC-PGSET-15`.
- 2026-12-16 · [W+C] Acessibilidade: liga/desliga vira `switch` com o nome do gateway, cabeçalho "Ações", abas do drawer com setas e painel, e foco preso e devolvido nos 4 diálogos (`useFocoNoDialogo`). Novo `UC-PGSET-14`.
- 2026-12-16 · [W+C] Ações da linha ligadas: testar a conexão de um gateway, "Testar todos" com resultado e "Mais ações" com menu (abas do drawer + ativar/desativar com confirmação). Sai do backlog o item "Ações de linha não-wired". Novo `UC-PGSET-13`.
- 2026-12-16 · [W+C] QA de tela em produção: assistente exige a credencial do banco, avisa conta sem vínculo, abre no banco do card, perde o jargão; tarifas apagadas voltam com fonte oficial (página do banco ou teto no Banco Central, dez/2026); KPI de health mostra traço sem gateway. Novo `UC-PGSET-12`.
- 2026-12-15 · [W+C] Sicredi pela API Cobrança: driver novo no wizard e no painel (x-api-key + código de acesso + cooperativa/posto/beneficiário, sem certificado); novo `UC-PGSET-11` com teste de tela.
- 2026-12-15 · [W+C] Driver C6 pela API oficial (Bolepix v2, mTLS): as credenciais do C6 no wizard e no painel passam a ser client_id/secret + certificado + chave Pix; novo `UC-PGSET-09` com teste de tela.
- 2026-12-15 · [W+C] Cora pela Integração Direta: driver novo no wizard e no painel (client_id + certificado e chave, sem secret); novo `UC-PGSET-10` com teste de tela.
- 2026-11-19 · [CC] Auditoria PaymentGateway lote 4.1: status dos 7 UC de 🧪 para ✅ pelo veredito do run 43956364526 (a lane de PR roda o contrato desde 2026-10-28); E2E de navegador + axe criado para os 7.
- 2026-11-19 · [CC] Auditoria PaymentGateway L0: grupo de rotas `settings.` passa a exigir `can:business_settings.access`; novo `UC-PGSET-08` com teste de 403 + controle positivo por verbo.
- 2026-09-23 · [CL] Prontidão thread 05: 5 bullets do backlog + 2 anti-hooks do charter promovidos a `UC-PGSET-01..07`, citados por `tests/Feature/PaymentGateway/PaymentGatewaysSettingsContratoTest.php` (tenant 98). Health check, ações de linha, wizard e warn PesaPal seguem no backlog.
- 2026-07-03 · [CC] criado no Passo 3 do programa de ondas (régua por tela), complementando a CAPTERRA-FICHA. Débito exposto = **UC-traceability** (0 UC-id apesar de baseline Feature forte); a nota de UX (80 Advanced) coexiste com comportamento tested-mas-não-traçado.

[template-onda-modulo]: ../../../../../memory/requisitos/_Governanca/programa-ondas/template-onda-modulo.md
[ADR 0264]: ../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
[ADR 0062]: ../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md
