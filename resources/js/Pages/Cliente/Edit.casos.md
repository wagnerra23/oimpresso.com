---
id: resources-js-pages-cliente-edit-casos
casos: Edição de cliente · /contacts/{id}/edit + autosave inline no drawer
irmaos: Edit.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — abrir/salvar edição e o isolamento por tenant não mudam no refactor.
owner: wagner
last_run: "2027-01-01"
last_run_nota: "2027-01-01: +UC-CEDI-09, o bairro na edição. 2026-12-25: +UC-CEDI-06, salvar sem mexer não grava o padrão da tela. Antes, 2026-10-06 revalidado na thread Crm/09: o Edit.tsx ganhou o modo lead (só com `destino`); o caminho do cliente que estes UC descrevem não mudou. Lane cliente-pest no head do #8755 (run 37451275901): ClienteEditInertiaTest PASS, 267 passed · 1362 assertions. Status seguem 🧪 (manifesto não regravado)."
---

# Casos de Uso & Aceite — Edição de cliente

> Fase 2 (lanes do Cliente). UCs ancorados em feature tests HTTP reais (Pest, CT100): `ClienteEditInertiaTest` (edit/update Inertia + Tier 0) e `ClienteDrawerCadastroAutosaveTest` (PATCH autosave inline do drawer 760). Derivam do SDD [§6.1 CU-CLI-02/03](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> ⚖️ **Onde estes UC rodam, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** os 2 testes rodavam só no nightly do CT 100 e em nenhuma lane de PR — a redação anterior dizia "lane ativa" e era falsa. Onde as linhas abaixo dizem "passa no CI", leia-se **passava no nightly**.
>
> ⚠️ **Contexto Tier 0 do UC-CEDI-03:** o 404 cross-tenant **não** vem de global scope — `app/Contact.php` tem **0** ocorrências de `addGlobalScope` (SDD §5.4.2). Vem do `where('business_id')` manual do controller. O UC defende o **efeito**; o **mecanismo** é decisão aberta (US-CRM-080).
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não regravado) · ⬜ não verificado · ❌ quebrou.

---

## UC-CEDI-01 · Abrir a edição já traz os dados fiscais preenchidos
- **Persona:** Larissa — abre pra corrigir; os campos BR (CPF/CNPJ, IE, nome fantasia) têm que vir preenchidos, não vazios.
- **Aceite:** Dado um cliente existente · Quando faço `GET /contacts/{id}/edit` · Então o payload Inertia `props.contact` traz os campos BR **não-nulos**.
- **Teste:** `tests/Feature/Cliente/ClienteEditInertiaTest.php` — `GET /contacts/{id}/edit Inertia retorna campos BR no props.contact (não-null)`.
- **Regressão que defende:** bug 2026-05-26 — `edit()` omitia os campos BR no payload → Edit.tsx exibia vazio.
- **Status: 🧪** — feature test HTTP passa no CI; ✅ com o manifesto regravado.

---

## UC-CEDI-02 · Salvar a edição atualiza o cadastro e confirma
- **Persona:** Larissa — corrigiu o documento; ao salvar, tem que persistir e dar retorno de sucesso.
- **Aceite:** Dado o form de edição · Quando faço `PUT /contacts/{id}` com um `cpf_cnpj` novo · Então persiste e redireciona com flash de sucesso.
- **Teste:** `tests/Feature/Cliente/ClienteEditInertiaTest.php` — `PUT /contacts/{id} via Inertia atualiza cpf_cnpj e redireciona com flash`.
- **Status: 🧪** — feature test HTTP passa; ✅ com o manifesto regravado.

---

## UC-CEDI-03 · Não dá pra editar cliente de outro tenant (Tier 0)
- **Persona:** operador — só enxerga e edita clientes do próprio negócio (Cliente é PII-heavy, ADR 0093).
- **Aceite:** Dado um cliente de OUTRO `business_id` · Quando tento `GET /contacts/{id}/edit` · Então recebo **404** (o global scope esconde o registro estrangeiro).
- **Teste:** `tests/Feature/Cliente/ClienteEditInertiaTest.php` — `Tier 0 — user de outro business recebe 404 ao tentar GET edit`.
- **Regressão que defende:** vazamento cross-tenant no edit (Tier 0 IRREVOGÁVEL).
- **Status: 🧪** — feature test HTTP passa; ✅ com o manifesto regravado.

---

## UC-CEDI-04 · Autosave inline no drawer valida o documento (mod 11)
- **Persona:** Larissa — edita direto no drawer 760, campo a campo (autosave on blur); documento inválido não pode ser salvo.
- **Aceite:** Dado o drawer aberto · Quando faço `PATCH /cliente/{id}/identificacao` com `tax_number` que falha no mod 11 · Então volta **422**; com CPF/CNPJ válido volta **200** e persiste.
- **Teste:** `tests/Feature/Cliente/ClienteDrawerCadastroAutosaveTest.php` — `PATCH /cliente/{id}/identificacao ... mod 11 invalido retorna 422` + `... CPF valido mod 11 aceito`.
- **Status: 🧪** — feature test HTTP passa; ✅ com o manifesto regravado.

---

## UC-CEDI-05 · A edição abre com o grupo do cliente selecionado
- **Persona:** Larissa — abre a edição em página inteira de um cliente do grupo Atacado e precisa ver o formulário com o grupo preenchido, não uma tela em branco.
- **Aceite:** Dado a lista `customer_groups` como o `ContactController@edit` entrega (com o "Nenhum" de id vazio na frente) e um cliente com `customer_group_id` de um grupo da empresa · Quando a tela desenha o formulário · Então o formulário aparece com esse grupo no campo "Grupo de clientes".
- **Teste:** `tests/js/cliente-form-grupo-nenhum.test.tsx` (Vitest, lane `Frontend / Vite build`) — `UC-CEDI-05 cliente do grupo Atacado: a edição aparece com Atacado no campo`.
- **Regressão que defende:** tela em branco em produção para qualquer empresa (medido em 2026-11-21): o Radix recusa `<SelectItem value="">` e o erro derrubava a página inteira. O `ClienteEditInertiaTest` só confere o nome do componente Inertia e seguia verde.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde da lane `Frontend / Vite build`.

---

## UC-CEDI-06 · Salvar o cadastro sem mexer não responde pelo cliente
- **Persona:** quem corrige o telefone de um cliente antigo, com o cadastro incompleto.
- **Aceite:** Dado um cadastro sem tipo de pessoa, consumidor final nem contribuinte, e marcado para exportação · Quando abre a edição em página inteira e salva sem mexer · Então os três continuam sem resposta e a exportação continua marcada.
- **Teste:** `tests/Feature/Roles/ClienteUpdateSemCelularTest.php` + `tests/js/edicao-nao-inventa-valor.test.tsx` — `UC-CEDI-06`.
- **Regressão que defende:** a tela gravava como resposta o padrão que mostra, e zerava a exportação, que ela não mostra.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

---

## UC-CEDI-07 · Duas pessoas no mesmo cliente · `[T0]`
- **Persona:** Larissa e Maiara — as duas com a ficha do mesmo cliente aberta.
- **Aceite:** Dado que Maiara salvou o telefone novo depois que Larissa abriu a ficha · Quando Larissa salva · Então vê que outra pessoa mudou e decide se grava por cima, sem perder o que digitou · E saldo e pontos, que o sistema refaz, não contam como mudança.
- **Status: 🧪** `tests/Feature/Users/PlataformaDeOperacaoTest.php`

## UC-CEDI-09 · O bairro aparece e se corrige na edição
- **Persona:** quem corrige o cadastro porque a NF-e pediu o bairro.
- **Aceite:** Dado um cliente com o bairro gravado, na coluna nova ou na antiga (`bairro`) · Quando abro a edição · Então ele aparece no campo Bairro · E o que escrevo vale · E salvar sem mexer não copia de uma coluna para a outra · E apagar apaga das duas.
- **Teste:** `tests/Feature/Cliente/BairroDoClienteTest.php` — `UC-CEDI-09`.
- **Cadastro do Delphi:** rua, bairro e CEP das colunas da carga também aparecem, com o número no título do campo; salvar sem mexer não os copia.
- **O que se apaga não volta (também na ficha):** Dado o cadastro do Delphi · Quando apago ou troco rua, número, bairro ou CEP e salvo · Então o valor antigo do mesmo dado deixa de valer, na tela e na nota · E apagada a rua, o número dela sai junto · E trocada a rua, o número, o bairro e o CEP da rua antiga ficam em branco, com aviso em "Editar cliente" · E o que escrevo para a rua nova vale, mesmo igual ao antigo · E o cliente que não veio do Delphi não perde nada.
- **Regressão que defende:** a edição não mostrava nem gravava o bairro.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

---

## UC-CEDI-10 · O estado do cliente é sempre um estado
- **Persona:** quem corrige o cadastro porque a NF-e pediu o estado.
- **Aceite:** Dado a edição em página inteira, a ficha, o endereço de entrega, o lead, a planilha ou o aplicativo · Quando escolho ou mando "Santa Catarina", "santa catarina" ou "sc" · Então grava SC · E o que não é estado é recusado com o motivo, nunca cortado · E EX vale para cliente de fora do Brasil, e no cadastro com outro país o estado é digitado e fica como veio · E quem salva sem mexer no estado antigo, mesmo errado, consegue salvar, e a tela diz que ele não é um estado.
- **Sem tela para corrigir:** a API de outros sistemas e o pedido do WooCommerce gravam a sigla quando reconhecem e guardam inteiro o que não reconhecem.
- **Teste:** `tests/Feature/Cliente/EstadoDoClienteTest.php`, `tests/Feature/Roles/AppPessoaNovaApiContratoTest.php`, `Modules/Crm/Tests/Feature/Vendas/RevisaoDeVendasTest.php` e `tests/js/cliente-estado.test.tsx` — `UC-CEDI-10`.
- **Regressão que defende:** o campo aceitava 2 letras, e "Santa Catarina" era gravado como "Sa".
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

---

## UC-CEDI-08 · Só altera o cadastro quem pode alterar, e só o que ele pode ver · `[T0]`
- **Persona:** vendedor que só vê os próprios clientes.
- **Aceite:** Dado um cliente de outro vendedor · Quando abro `/contacts/{id}/edit` ou salvo pelo número · Então recebo **403** e nada muda · E quem só tem "ver os próprios", sem "alterar", recebe 403 até no próprio cadastro · E quem altera só fornecedor não altera cliente · E quem tem a permissão altera o próprio, o compartilhado com ele e, se vê todos, o de qualquer um · E cadastro de outra empresa dá 404.
- **Teste:** `tests/Feature/Cliente/ClienteEditarPermissaoTest.php`.
- **Regressão que defende:** `edit()` e `update()` aceitavam "ver os próprios" como permissão de gravar e buscavam o contato só pela empresa; o documento saía sem máscara.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] `opening_balance` exibido já descontado do pago** (via `getTotalAmountPaid`) — anchor em teste de payload dedicado.
- **[BACKLOG] Autosave dos outros tabs (contato/endereço/comercial/classificação)** — expandir citando `ClienteDrawerCadastroAutosaveTest` casos restantes.

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CEDI-01 | CU-CLI-02 | — |
| UC-CEDI-02 | CU-CLI-02 | — |
| UC-CEDI-03 | CU-CLI-02 · CU-CLI-11 | — |
| UC-CEDI-04 | CU-CLI-03 | — |
| UC-CEDI-05 | CU-CLI-02 | — |
| UC-CEDI-06 | CU-CLI-02 | — |
| UC-CEDI-08 | CU-CLI-02 | — |
| UC-CEDI-09 | CU-CLI-02 | — |

> Coluna US **vazia de propósito**: nenhuma das 22 US do SPEC declara estes dois testes no seu `**Testado em:**` (a US-CRM-073, a mais próxima, aponta pra `tests/br-inputs.test.tsx`). Declarar vínculo por semelhança de tema tiraria a US do backlog sem prova — é a gamificação que o `citadoComoAncora` foi endurecido pra impedir.

## Como rodar a suíte
1. **Pest:** `docker exec oimpresso-staging php artisan test --filter="ClienteEditInertiaTest|ClienteDrawerCadastroAutosaveTest"` no CT100.
2. **Manifesto:** `npm run casos:results` → 🧪 vira ✅.
3. **Cadência:** rodar ao fim de toda mexida em `Edit.tsx` / `_form/ClienteForm` / `ClienteAutosaveController`.
4. **Vitest (UC-CEDI-05):** `npx vitest run tests/js/cliente-form-grupo-nenhum.test.tsx` — roda no job `Frontend / Vite build`.

## Trilha do tempo
- 2027-01-01 · [W+C] **UC-CEDI-09**: campo Bairro na edição. `last_run` 2026-12-25 → 2027-01-01 (G-6).
- 2026-12-25 · [CC] +UC-CEDI-06: exportação, tipo de pessoa, consumidor final e contribuinte ficam como estavam ao salvar sem mexer. `last_run` 2026-10-06 → 2026-12-25 (G-6).
- 2026-11-21 · [F+C] UC-CEDI-05: a página ficava em branco porque o "Nenhum" do grupo chegava com id vazio ao `<SelectItem>` do Radix. O `_form/ClienteForm` passa a usar só os grupos de verdade (o "Nenhum" é a sentinela dele). Teste Vitest que desenha o formulário; os testes de servidor não pegavam.
- 2026-10-27 · [CC] cutover F5: tela só React, fallback Blade apagado (sessão mig-nucleo-contatos-geral).
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito.** Correções factuais: "lane ativa" era falso (lane criada agora, **advisory**, força declarada) + o 404 do UC-CEDI-03 **não** vem de global scope (`app/Contact.php` tem 0 `addGlobalScope` — medido), vem do `where()` manual. Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) §5.4.2/§6.1 · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-08 · [CC] criado — Fase 2 (lanes Cliente). 4 UCs ancorados em `ClienteEditInertiaTest` (edit/update + Tier 0 404) e `ClienteDrawerCadastroAutosaveTest` (PATCH autosave mod 11). Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2 · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · [ADR 0179](../../../../memory/decisions/0179-cliente-drawer-760px-substitui-show-fullpage.md).
