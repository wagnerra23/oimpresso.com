---
id: resources-js-pages-cliente-create-casos
casos: Cadastro de novo cliente · /contacts/create
irmaos: Create.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — a validação fiscal do cadastro não muda no refactor.
owner: wagner
last_run: "2027-01-01"
last_run_nota: "2027-01-01: +UC-CCRE-06, o campo Bairro. 2026-10-05 revalidado por leitura na thread Crm/06: o Create.tsx ganhou o modo lead (só com `destino`); o caminho do cliente que estes UC descrevem não mudou. O teste deles (StoreContactRequestTest) está na quarentena da lane cliente-pest desde antes — os Status seguem 🧪. 2026-10-06 (thread Crm/09): a seção do lead saiu para `_form/DadosLeadSection.tsx`, sem mudar comportamento; o caminho do cliente segue igual (Wave1CreateInertiaTest PASS no head do #8755, run 37451275901)."
---

# Casos de Uso & Aceite — Cadastro de novo cliente

> Fase 2 (lanes do Cliente). UCs ancorados no `StoreContactRequestTest` (Pest, CT100) — validação fiscal SEFAZ (mod 11) do `StoreContactRequest` wirado em `ContactController@store`. Derivam do SDD [§6.1 CU-CLI-01](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md).
>
> ⚖️ **Onde estes UC rodam, e com que força** (medido 2026-07-27): lane `PHP / Pest (Cliente · MySQL)` — [`cliente-pest.yml`](../../../../.github/workflows/cliente-pest.yml), criada 2026-07-27, **advisory** (não está em [`required-checks-baseline.json`](../../../../governance/required-checks-baseline.json): reprova visível, **não bloqueia merge**). **Antes dela** o teste rodava só no nightly do CT 100 e em nenhuma lane de PR — a redação anterior dizia "lane ativa" e era falsa. Onde as linhas abaixo dizem "passa no CI", leia-se **passava no nightly**.
>
> **Modo lead** (thread Crm/06, 2026-10-05): o `LeadController::create()` renderiza esta tela com
> `destino` + `lead_opcoes`. Os casos desse modo moram em
> [`Crm/Leads/Index.casos.md`](../../../../Modules/Crm/Resources/js/Pages/Crm/Leads/Index.casos.md)
> (UC-CRMLD-08..10). Sem `destino` — o cadastro de cliente — os UC abaixo seguem valendo sem mudança.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e passa (manifesto não regravado) · ⬜ não verificado · ❌ quebrou.

---

## UC-CCRE-01 · Cadastrar com CPF/CNPJ inválido é barrado na cara
- **Persona:** Larissa — digitou o documento errado; o sistema tem que avisar no campo, não gravar lixo fiscal que quebra NFe depois.
- **Aceite:** Dado o formulário de novo cliente · Quando envio um CPF **ou** CNPJ que não passa no dígito verificador (mod 11) · Então volta **422** com erro no campo `cpf_cnpj` e o cadastro **não** é criado.
- **Teste:** `tests/Feature/Cliente/StoreContactRequestTest.php` — `rejeita CPF inválido com 422 e erro em cpf_cnpj` + `rejeita CNPJ inválido com 422 / redirect + erro em cpf_cnpj`.
- **Regressão que defende:** antes do slice, `$request->only([...])` aceitava qualquer string sem checar mod 11 → documento inválido gravado.
- **Status: 🧪** — feature test HTTP passa no CI; ✅ quando `casos:results` regravar o manifesto.

---

## UC-CCRE-02 · Campos fiscais fora do conjunto canônico são rejeitados
- **Persona:** Larissa / fiscal — indicador de IE e regime tributário só aceitam valores válidos (senão a NFe rejeita na SEFAZ).
- **Aceite:** Dado o cadastro · Quando envio `indicador_ie` fora de {1,2,9} **ou** regime fora do conjunto canônico · Então volta **422** com erro no campo correspondente.
- **Teste:** `tests/Feature/Cliente/StoreContactRequestTest.php` — `rejeita indicador_ie fora de 1/2/9` + `rejeita regime fora do conjunto canônico`.
- **Status: 🧪** — feature test HTTP passa; ✅ com o manifesto regravado.

---

## UC-CCRE-03 · Documento válido é aceito sem atrito
- **Persona:** Larissa — documento certo tem que passar limpo, sem falso-positivo de validação.
- **Aceite:** Dado um CPF **ou** CNPJ válido (mod 11 OK) · Quando cadastro · Então **não** há erro no campo `cpf_cnpj` e o cliente é criado.
- **Teste:** `tests/Feature/Cliente/StoreContactRequestTest.php` — `aceita CPF válido sem erro no campo cpf_cnpj` + `aceita CNPJ válido sem erro no campo cpf_cnpj`.
- **Status: 🧪** — feature test HTTP passa; ✅ com o manifesto regravado.

---

## UC-CCRE-04 · Abrir o cadastro de contato serve a tela React
- **Persona:** Larissa — clica em "Novo cliente" e cai no cadastro React, nunca no formulário Blade antigo.
- **Aceite:** Dado qualquer empresa, com a chave `MWART_CLIENTE_CREATE` desligada · Quando faço `GET /contacts/create?type=customer` · Então renderiza Inertia **`Cliente/Create`** com os `types` que o usuário pode cadastrar.
- **Teste:** `tests/Feature/Cliente/ClienteCutoverReactTest.php` (Pest, lane Cliente · MySQL).
- **Regressão que defende:** a volta do ramo Blade, apagado no cutover F5 de 2026-10-27. A view `contact.create` continua existindo porque os modais Blade de POS, Compras e Repair a incluem.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde da lane Cliente.

---

## UC-CCRE-05 · O cadastro abre com o grupo "Nenhum" que vem do servidor
- **Persona:** Larissa — abre o cadastro de cliente em página inteira (por link, ou pelo "Criar novo" do seletor de contato do WhatsApp) e precisa ver o formulário, não uma tela em branco.
- **Aceite:** Dado a lista `customer_groups` como o `ContactController@create` entrega (o `CustomerGroup::forDropdown` põe na frente o "Nenhum" com id vazio) · Quando a tela desenha o formulário · Então o formulário aparece, o campo "Grupo de clientes" lista "— Nenhum —" uma vez só seguido dos grupos da empresa, e empresa sem grupo cadastrado não vê o campo.
- **Teste:** `tests/js/cliente-form-grupo-nenhum.test.tsx` (Vitest, lane `Frontend / Vite build`) — `UC-CCRE-05 o formulário aparece e o grupo lista "Nenhum" uma vez só` + `UC-CCRE-05 empresa sem grupo cadastrado: o formulário aparece e o campo de grupo não`.
- **Regressão que defende:** tela em branco em produção para qualquer empresa (medido em 2026-11-21): o Radix recusa `<SelectItem value="">` e o erro derrubava a página inteira. O `Wave1CreateInertiaTest` só confere o nome do componente Inertia e seguia verde.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde da lane `Frontend / Vite build`.

## UC-CCRE-06 · O bairro tem campo próprio
- **Persona:** quem cadastra o cliente e depois emite a NF-e, que exige o bairro (UC-FNFE-154).
- **Aceite:** Dado o cadastro novo ou a edição em página inteira · Quando consulto o CNPJ · Então o bairro vai para o campo Bairro, e a rua fica só com a rua e o número · E salvo com ou sem o bairro, que não é obrigatório.
- **Teste:** `tests/Feature/Cliente/BairroDoClienteTest.php` + `tests/js/cliente-bairro-e-campo-que-falta.test.tsx` — `UC-CCRE-06`. O formulário de lead é o mesmo: `CrmLeadsContratoTest` confere que ele grava.
- **Regressão que defende:** não havia onde escrever o bairro, e a consulta do CNPJ o colava no fim da rua.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

---

## UC-CCRE-07 · O estado se escolhe na lista
- **Persona:** quem cadastra o cliente e depois emite a NF-e.
- **Aceite:** Dado o cadastro novo · Quando abro o campo UF · Então escolho numa lista com a sigla e o nome, ou "Sem estado" · E o servidor recusa o que não é estado, sem gravar o cliente.
- **Teste:** `tests/Feature/Cliente/EstadoDoClienteTest.php` + `tests/js/cliente-estado.test.tsx` — `UC-CCRE-07`.
- **Regressão que defende:** o campo de 2 letras cortava o nome do estado.
- **Status: ⬜** — teste novo; vira 🧪 com o run verde das lanes.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão.

- **[BACKLOG] Pre-fill via `?prefill_name=`** (vindo do autocomplete em Sells/Create) preenche o nome — exige spec e2e.
- **[BACKLOG] Lookup CNPJ (BrasilAPI) autopreenche razão/fantasia** — anchor em `BrasilApiLookupTest` num passe dedicado.
- **[BACKLOG] Segmented PF/PJ troca os campos exibidos** — render test do `_form/ClienteForm`.

## Rastreabilidade (UC → CU do SDD → US do SPEC)

| UC | CU (SDD §6) | US (SPEC) |
|---|---|---|
| UC-CCRE-01 | CU-CLI-01 | US-CRM-076 |
| UC-CCRE-02 | CU-CLI-01 | US-CRM-076 |
| UC-CCRE-03 | CU-CLI-01 | US-CRM-076 |
| UC-CCRE-04 | CU-CLI-01 | — |
| UC-CCRE-05 | CU-CLI-01 | — |
| UC-CCRE-06 | CU-CLI-01 | — |

> A US é declarada porque o `StoreContactRequestTest` **é** o `**Testado em:**` da US-CRM-076 no SPEC e carrega `// @covers-us US-CRM-076` — não por semelhança de tema. Onde o vínculo não é verificável assim, a coluna fica vazia (US sem UC segue aparecendo como lacuna no `requisitos-status.mjs`, que é o certo).

## Como rodar a suíte
1. **Pest:** `docker exec oimpresso-staging php artisan test --filter=StoreContactRequestTest` no CT100 (nunca local/Hostinger).
2. **Manifesto:** `npm run casos:results` regrava `scripts/casos-test-results.json` → 🧪 vira ✅.
3. **Cadência:** rodar ao fim de toda mexida em `Create.tsx` / `_form/ClienteForm` / `StoreContactRequest`.
4. **Vitest (UC-CCRE-05):** `npx vitest run tests/js/cliente-form-grupo-nenhum.test.tsx` — roda no job `Frontend / Vite build`.

## Trilha do tempo
- 2027-01-01 · [W+C] **UC-CCRE-06**: campo Bairro no cadastro e na edição, preenchido pela consulta do CNPJ. `last_run` 2026-10-06 → 2027-01-01 (G-6).
- 2026-11-21 · [F+C] UC-CCRE-05: a página ficava em branco porque o "Nenhum" do grupo chegava com id vazio ao `<SelectItem>` do Radix. O `_form/ClienteForm` passa a usar só os grupos de verdade (o "Nenhum" é a sentinela dele). Teste Vitest que desenha o formulário; os testes de servidor não pegavam.
- 2026-10-27 · [CC] cutover F5: tela só React, fallback Blade apagado (sessão mig-nucleo-contatos-geral).
- 2026-07-27 · [CC] chip S-Cliente do passo 5 (agent `sdd-from-source`). **Nenhum UC reescrito.** Correção factual: "lane ativa" era falso (0 entradas de Cliente em `ci-sqlite-pest.list`) — lane criada no mesmo PR, **advisory**, força declarada; + ponteiro pro SDD §6.1. Refs: [SDD Cliente](../../../../memory/requisitos/Cliente/SDD-cadastro-cliente-v1.0.md) · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md).
- 2026-07-08 · [CC] criado — Fase 2 (lanes Cliente). 3 UCs ancorados no `StoreContactRequestTest` (validação fiscal mod 11). Refs: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md) G-1/G-2 · US-CRM-076.
