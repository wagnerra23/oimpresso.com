---
id: resources-js-pages-nfe-brasil-tributacao-regra-form-casos
casos: Regra tributária por NCM — quem pode mexer, e em que tenant grava · /nfe-brasil/tributacao/regras/{create,edit}
irmaos: RegraForm.charter.md (lei) · SDD-emissao-fiscal-v1.0.md (§5.3 F7 · §5.4.1 · §6.2)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: esta regra decide a alíquota que sai na nota — errar aqui é multa fiscal, não bug de tela.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24: o cClassTrib tem de ser do CST escolhido (UC-NFRF-14); a tela não mudou. Anterior: revalidado em 2026-12-06 (UX Fiscal): resumo de erros no topo com foco no primeiro campo e aria nos campos; dica MVA/FCP; envio e payload iguais; nfe-tributacao-regra-regime.test.tsx verde. Anterior: 0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (NfeBrasil · MySQL)"
---

> ℹ️ **`last_run` 2026-11-13 → 2026-11-23 (G-6).** O `RegraForm.tsx` mudou em 2026-11-15 (#10879,
> R-NFE-025b). A data nova é a do manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23
> a partir do JUnit do CI), que tem `pass` para os 9 UC desta tela — execução posterior à mudança.

> ℹ️ **`last_run` 2026-11-23 → 2026-11-24 (G-6).** O `RegraForm.tsx` mudou em 2026-11-15 (#10879, os
> campos CST PIS/COFINS do UC-NFRF-09). Re-execução em 2026-11-24 no CT 100: UC-NFRF-01..08 e o novo
> UC-NFRF-11 verdes; o UC-NFRF-09 pulou lá (migração `cst_pis` ausente no container) e segue com o
> veredito da lane. Recibo no rodapé.

> ℹ️ **`last_run` 2026-10-07 → 2026-11-13 (G-6), sem re-execução.** A mudança no `RegraForm.tsx` é o
> R-NFE-025b (PR #10879): os campos CST PIS e CST COFINS na seção Alíquotas. Ela é o UC-NFRF-09, escrito
> no mesmo PR com o teste que o cita; nenhum outro UC desta tela depende dos campos novos. O bump marca o
> trio reconciliado com a tela nesta data; os Status seguem do manifesto G-7.

# Casos de Uso & Aceite — Regra tributária por NCM (Níveis 2/3 da cascade)

> **Âncora:** os UC derivam do [**SDD do módulo**](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md)
> §6.2 (`CU-NFE-06`), §5.3 (F6/F7) e §5.4.1, que derivam de
> [**ADR arq/0006**](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md)
> (cascade em 4 níveis — esta tela edita os **Níveis 2 e 3**),
> [**US-NFE-010**](../../../../../memory/requisitos/NfeBrasil/SPEC.md) e do
> [**charter**](RegraForm.charter.md), que declara textualmente *"permissão `nfe.tributacao.manage`
> validada no FormRequest"*. O Controller foi lido só para **confirmar**.
>
> **O que este arquivo NÃO cobre:** a **ordem de precedência** exibida na listagem é `UC-NFTR-06` e
> o isolamento de `update`/`destroy` já é `UC-NFTR-04` (ambos em
> [`Tributacao/Index.casos.md`](Index.casos.md), em `origin/main`). O Nível 4 é `UC-NFCD-*`.
> Não reabertos — dois vereditos para o mesmo comportamento é dívida.
>
> ⚠️ **O charter é `status: draft`** — §Pendências diz *"[ ] Wagner aprova Non-Goals + Anti-hooks"*.
> Logo nenhum `❌` do charter virou `[must]` sozinho aqui: os `[must]` derivam de **ADR/SPEC + o
> texto do charter sobre permissão**, que é afirmação de arquitetura, não Non-Goal.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e o veredito é da lane ·
> ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | Contrato | Teste | Status |
|----|-------------|------|----------|-------|--------|
| UC-NFRF-01 | Criar/editar regra exige a permissão fiscal | must `[T0]` `[V0]` | SDD `CU-NFE-06` · charter §Backend · US-NFE-010 | `TributacaoGatesContratoTest` | ✅ |
| UC-NFRF-02 | A regra nasce no meu tenant, nunca no de quem a rota apontar | must `[T0]` `[V0]` | ADR 0093 · SDD `CU-NFE-11` · charter §Non-Goals | `TributacaoGatesContratoTest` | ✅ |
| UC-NFRF-03 | Abrir a edição de regra alheia é 404 — e não vaza a alíquota dela | must `[T0]` | ADR 0093 · SDD `CU-NFE-11` | `TributacaoGatesContratoTest` | ✅ |
| UC-NFRF-04 | Apagar regra exige a permissão fiscal | must `[T0]` `[V0]` | SDD `CU-NFE-06` · US-NFE-010 · SDD §5.4.1 | `TributacaoGatesContratoTest` | ✅ |
| UC-NFRF-05 | A regra grava e relê os 5 campos de IBS/CBS | must `[fiscal]` | US-FISCAL-021 · migration `2026_05_26_000001` · NT 2025.002 | `RegraTributariaIbsCbsValidacaoTest` | ✅ |
| UC-NFRF-07 | Editar a regra também grava IBS/CBS (não só criar) | must `[fiscal]` | US-FISCAL-021 · `TributacaoController::update` | `RegraTributariaIbsCbsValidacaoTest` | ✅ |
| UC-NFRF-06 | Formato de IBS/CBS inválido é recusado sem gravar | must `[fiscal]` | NT 2025.002 · padrão decimal das alíquotas (UC-NFCD-04) | `RegraTributariaIbsCbsValidacaoTest` | ✅ |
| UC-NFRF-08 | Os campos de IBS/CBS aparecem e salvam pela tela | should `[fiscal]` | US-FISCAL-021 · charter §Goals (alíquota decimal) · UC-NFRF-05 | `RegraTributariaIbsCbsValidacaoTest` · e2e `nfe-tributacao-regra.spec.ts` | ✅ |
| UC-NFRF-09 | A regra grava e reabre o CST de PIS e de COFINS | must `[fiscal]` | SPEC NfeBrasil R-NFE-025b · leiaute NF-e 4.00 grupos Q e S | `RegraTributariaIbsCbsValidacaoTest` | ✅ |
| UC-NFRF-10 | Duas regras com a mesma chave não convivem | must `[fiscal]` | charter §Pendências · ADR arq/0006 · `MotorTributarioService::buscarRegra` | `RegraTributariaUnicidadeTest` | 🧪 |
| UC-NFRF-11 | Abrir a tela de regra (nova ou edição) exige a permissão fiscal | must `[T0]` | charter §Backend · US-NFE-010 · decisão do dono 2026-11-24 | `TributacaoAbrirTelaPermissaoTest` | 🧪 |
| UC-NFRF-13 | Criar, editar e apagar regra gravam quem fez | must `[fiscal]` | US-NFE-062 · charter §Backend (activity) | `TributacaoAuditLogContratoTest` | 🧪 |
| UC-NFRF-14 | cClassTrib de outro CST é recusado com o motivo | must `[fiscal]` | NT 2025.002 | `RegraTributariaIbsCbsValidacaoTest` | 🧪 |
| UC-NFRF-12 | Trocar o regime tira do envio o código do outro regime | must `[fiscal]` | charter §Goals (CSOSN Simples · CST Normal) · `UpsertRegraTributariaRequest` (os dois juntos são recusados) | vitest `nfe-tributacao-regra-regime` | 🧪 |

> **Recibo:** ver §Recibo de execução no rodapé. O UC-NFRF-04 nasceu `❌` (o achado de 2026-07-28)
> e saiu dele em 2026-10-06, com o gate no `destroy` (playbook Fiscal thread 18).

---

## UC-NFRF-01 · Criar/editar regra exige a permissão fiscal · `must` `[T0]` `[V0]`

- **Persona:** um usuário de caixa autenticado no tenant. Ele não deve conseguir alterar a alíquota
  de ICMS que vai sair impressa na próxima nota — essa é decisão do responsável fiscal, e o efeito
  dela é dinheiro recolhido a menor (ou a maior) perante o fisco.
- **Aceite:** Dado um usuário **sem** `nfe.tributacao.manage` · Quando ele tenta criar
  (`POST /regras`) ou editar (`PUT /regras/{id}`) uma regra · Então **403** nos dois, e **nada** é
  escrito em `nfe_fiscal_rules`. Controle positivo no mesmo caso: **com** a permissão, a criação e
  a edição passam e o dado muda — senão o 403 poderia vir do payload, da rota ou do CSRF.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFRF-01 · criar e editar regra exigem nfe.tributacao.manage`.
- **Contrato:** o §Backend do [charter](RegraForm.charter.md) (*"permissão `nfe.tributacao.manage`
  validada no FormRequest"*) + [US-NFE-010](../../../../../memory/requisitos/NfeBrasil/SPEC.md) +
  o docblock de `TributacaoController` — **três** fontes afirmando a mesma permissão.
- **Regressão que defende:** o gate **não está no Controller** — está no `authorize()` do
  `UpsertRegraTributariaRequest`. Isso significa que ele desaparece silenciosamente se alguém
  trocar a type-hint do método por `Request` (para "adicionar um campo sem mexer no FormRequest"),
  que é precisamente o estado em que **três outras mutações do mesmo Controller já estão**
  (`destroy`, `toggleAutoEmission`, `aplicarTemplate` — SDD §5.4.1, varredura contada: `can(`/`abort`
  no arquivo = **0**). Este caso trava as duas que ainda gateiam antes que regridam para a média.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFRF-02 · A regra nasce no meu tenant, nunca no de quem a rota apontar · `must` `[T0]` `[V0]`

- **Persona:** qualquer tenant. Uma regra NCM gravada no business errado muda a tributação de
  **outra empresa** — e o sintoma só aparece na nota emitida por ela, dias depois.
- **Aceite:** Dado que eu envio o formulário com um `business_id` embutido no corpo apontando para
  **outro** business · Quando a regra é criada · Então ela pertence ao **meu** business, e o outro
  **não** ganha regra nenhuma.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFRF-02 · business_id vindo no corpo é ignorado — a regra nasce no tenant da sessão`.
- **Contrato:** [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) +
  charter §Non-Goals (*"❌ Não grava em outro tenant — `store` injeta `business_id` da sessão"*) —
  este item **é** verificável como fato (a afirmação é sobre o mecanismo, não sobre intenção de
  produto) + SDD [`CU-NFE-11`](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md).
- **Regressão que defende:** a proteção é o `array_merge($request->validated(), ['business_id' => $businessId])`
  — o `business_id` da **sessão** sobrescreve o que veio do cliente **porque vem depois no
  merge**. Inverter a ordem dos dois argumentos (refactor visualmente neutro, e o tipo de coisa que
  um formatador ou um "deixa mais legível" faz) transforma um campo controlado pelo cliente na
  fonte do tenant. O `validated()` não protege sozinho: basta alguém adicionar `business_id` às
  regras do FormRequest um dia.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFRF-03 · Abrir a edição de regra alheia é 404 — e não vaza a alíquota dela · `must` `[T0]`

- **Persona:** qualquer tenant trocando o id na URL. O payload da tela de edição carrega NCM, CFOP,
  CST/CSOSN e **as quatro alíquotas** — a estrutura de custo tributário do concorrente.
- **Aceite:** Dada uma regra de outro business · Quando abro `/regras/{id}/edit` · Então **404**, e
  o corpo da resposta **não contém** os valores daquela regra. Controle positivo: na minha regra,
  **200** com os valores.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFRF-03 · edit de regra de outro business dá 404 e não vaza os valores dela`.
- **Contrato:** [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) +
  charter §Non-Goals (*"`edit`/`update` escopam por `business_id` … `firstOrFail` bloqueia acesso a
  regra de outro negócio"*).
- **Regressão que defende:** já existe cobertura do 404 do `edit` em `TributacaoControllerTest` —
  mas ela instancia o Controller **sem usuário autenticado**, e nesse estado o `ScopeByBusiness`
  faz early-return: o que passa verde lá é só o `where` manual. Este caso roda por **HTTP com
  `actingAs`** e semeia as **duas** chaves de sessão do módulo (SDD §5.4.2), então mede as duas
  camadas. E assere o **conteúdo** da resposta, não só o status: um 404 renderizado com o payload
  já montado ainda vazaria.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFRF-04 · Apagar regra exige a permissão fiscal · `must` `[T0]` `[V0]`

- **Persona:** o mesmo usuário de caixa do UC-NFRF-01. Apagar uma regra NCM não deixa buraco
  visível: o item simplesmente **desce para o Nível 4** da cascade e passa a ser emitido com a
  tributação default — nota errada, com aparência de nota certa, até a autuação.
- **Aceite:** Dado um usuário **sem** `nfe.tributacao.manage` · Quando ele faz
  `DELETE /nfe-brasil/tributacao/regras/{id}` · Então **403**, e a regra continua ativa
  (`deleted_at` nulo — `NfeFiscalRule` usa `SoftDeletes`, regra fiscal não some do histórico).
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFRF-04 · apagar regra sem nfe.tributacao.manage deve dar 403`.
- **Contrato:** [US-NFE-010](../../../../../memory/requisitos/NfeBrasil/SPEC.md) (DoD de permissão)
  + o docblock de `TributacaoController` (*"Permissão: `nfe.tributacao.manage`"* — afirmado para a
  classe inteira) + SDD [§5.4.1](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md).
- **Por que nasce ❌ e por que isso é o certo:** medido — `TributacaoController@destroy` recebe
  `Illuminate\Http\Request` (não um FormRequest) e o arquivo tem **0** ocorrências de `can(`/`abort`;
  o grupo de rotas não tem middleware de permissão. Ou seja: **qualquer usuário autenticado do
  tenant apaga uma regra tributária hoje.** O teste é *failing-first* — o `❌` **é o achado**, com o
  vermelho da lane como recibo, e a correção é decisão [W], não conserto silencioso
  ([proibicoes §Precedência](../../../../../memory/proibicoes.md)). O agent não editou Controller.
- **Escopo do achado (contado):** 3 das 5 mutações do Controller estão assim — `destroy`,
  `toggleAutoEmission` e `aplicarTemplate`. Só `destroy` vira UC **aqui**, porque é a única cujo
  contrato o charter **desta tela** sustenta; as outras duas pertencem à `Tributacao/Index`
  (arquivo de outra sessão, não tocado) e estão registradas no SDD §5.4.1 + §9 R1.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("o gate existe desde 2026-10-06: `destroy` recebe `DestroyRegraTributariaRequest`").
  (mesmo `authorize()` do store/update). O teste ganhou controle positivo (com a permissão, a mesma
  rota apaga). O texto *"Por que nasce ❌"* acima é a medição de 2026-07-28 e fica como estava; o
  SDD §5.4.1 recebeu a nota datada no mesmo PR. Vermelho→verde no §Recibo.

---

## UC-NFRF-05 · A regra grava e relê os 5 campos de IBS/CBS · `must` `[fiscal]`

- **Persona:** o contador cadastrando a regra para 2027 (regime normal).
- **Aceite:** Dado um usuário com `nfe.tributacao.manage` · Quando ele cria uma regra com
  `c_class_trib=000001`, `cst_ibs=000`, `cst_cbs=000`, `aliquota_ibs=0.001`, `aliquota_cbs=0.009` ·
  Então a linha em `nfe_fiscal_rules` tem os 5 valores, **lidos do banco**, não da resposta.
  Controle positivo: uma regra **sem** os 5 continua sendo criada, com os códigos nulos e as
  alíquotas no default `0` da migration.
- **Teste:** [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)
  — `UC-NFRF-05 · regra grava e relê c_class_trib, cst_ibs, cst_cbs e alíquotas IBS/CBS`.
- **Contrato:** US-FISCAL-021 · migration `2026_05_26_000001` · `MotorTributarioService::aplicarRegra`
  (já lê os 5).
- **Regressão que defende:** `store`/`update` gravam `$request->validated()` e o FormRequest não
  declarava os 5 campos — eles sumiam em silêncio e o motor lia nulo.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`. Vermelho→verde no §Recibo.").

## UC-NFRF-07 · Editar a regra também grava IBS/CBS (não só criar) · `must` `[fiscal]`

- **Persona:** o contador corrigindo o cClassTrib de uma regra existente.
- **Aceite:** Dado uma regra existente sem IBS/CBS · Quando edito preenchendo os 5 campos · Então o
  `update` persiste os 5 (lidos do banco). Controle positivo: editar só a alíquota de ICMS, sem
  mandar os 5 (era o que o formulário fazia até a thread 05 · UC-NFRF-08), não zera o IBS/CBS já gravado.
- **Teste:** [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)
  — `UC-NFRF-07 · update grava e preserva IBS/CBS`.
- **Contrato:** `TributacaoController::update` (`$regra->update($request->validated())`).
- **Regressão que defende:** o caminho de edição continuar descartando os campos.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`. Vermelho→verde no §Recibo.").

## UC-NFRF-06 · Formato de IBS/CBS inválido é recusado sem gravar · `must` `[fiscal]`

- **Persona:** qualquer usuário fiscal digitando errado.
- **Aceite:** Dado `c_class_trib` com 5 dígitos, **ou** `aliquota_cbs=9`, **ou** `c_class_trib`
  sem `cst_ibs` · Quando salva · Então erro de validação no campo e **nenhuma** linha nova.
  Controle positivo: o mesmo payload corrigido grava.
- **Teste:** [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)
  — `UC-NFRF-06 · formato inválido de IBS/CBS é recusado e não grava`.
- **Contrato:** NT 2025.002 (cClassTrib 6 dígitos, CST 3) · padrão decimal das alíquotas (UC-NFCD-04).
- **Regressão que defende:** alíquota digitada como inteiro ("9") vira 900% de CBS na nota.
- **Fora daqui:** exigir IBS/CBS por regime ou data (CRT 3, Simples em 2027) é `D-OPERACAO`; os
  campos no `RegraForm.tsx` são a thread 05 (UC-NFRF-08).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`. Vermelho→verde no §Recibo.").

## UC-NFRF-08 · Os campos de IBS/CBS aparecem e salvam pela tela · `should` `[fiscal]`

- **Persona:** o contador no navegador.
- **Aceite:** Dado o formulário de regra · Quando preenche a seção "Reforma tributária" (cClassTrib,
  CST IBS, CST CBS, IBS, CBS) e salva · Então o POST leva os 5 campos, e reabrir a edição mostra os
  mesmos valores lidos do banco. Alíquota em **decimal** na tela e no banco (0.009 = 0,9%), como as
  outras alíquotas do form — é o que o charter §Goals fixa. Controle positivo: trocar o regime
  CSOSN → CST → CSOSN não apaga a seção da reforma; uma regra sem IBS/CBS reabre com códigos nulos
  e alíquotas 0.
- **Teste:** dois lados do defeito.
  [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)
  — `UC-NFRF-08 · a edição reabre com os 5 campos de IBS/CBS gravados` (a prop `regra` do `edit()`);
  e2e [`nfe-tributacao-regra.spec.ts`](../../../../../e2e/nfe-tributacao-regra.spec.ts)
  — `UC-NFRF-08 · a seção Reforma tributária vai no corpo do POST` (o POST é interceptado e abortado,
  não grava nada).
- **Contrato:** US-FISCAL-021 · UC-NFRF-05 (o servidor aceita os 5) · charter §Goals.
- **Regressão que defende:** o backend aceita e a tela nunca manda; ou a tela manda, a edição abre
  vazia e o "Atualizar" grava nulo por cima.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("os testes citam o UC; o veredito é das lanes `PHP / Pest (NfeBrasil · MySQL)` e").
  `e2e-gate`.

---

## UC-NFRF-09 · A regra grava e reabre o CST de PIS e de COFINS · `must` `[fiscal]`

- **Persona:** quem cadastra a regra do tempero do Sabor Brasil (PIS/COFINS CST 01, 0,65% e 3%).
- **Aceite:** Dado um usuário com `nfe.tributacao.manage` · Quando ele cria a regra com `cst_pis=01`
  e `cst_cofins=01` · Então a linha em `nfe_fiscal_rules` tem os dois, **lidos do banco**, e a edição
  reabre com eles. CST fora da lista de saída (ex. `03`, `50`) é recusado sem gravar. Controle
  positivo: regra sem CST continua sendo criada, com os dois nulos (a nota sai com 07).
- **Teste:** [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php)
  — `UC-NFRF-09 · regra grava, recusa e reabre o CST de PIS/COFINS`.
- **Contrato:** SPEC NfeBrasil R-NFE-025b · migration `2026_11_13_000001`.
- **Regressão que defende:** o FormRequest não declarar os dois (somem do `validated()`) ou a prop
  da edição não trazê-los (o "Atualizar" grava nulo por cima, a armadilha do UC-NFRF-08).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`.").

## UC-NFRF-10 · Duas regras com a mesma chave não convivem · `must` `[fiscal]`

- **Persona:** o responsável fiscal cadastrando uma regra que já existe (esqueceu, ou veio do CSV).
- **Aceite:** Dada uma regra vigente com NCM, UF origem e UF destino · Quando ele cria outra com a
  mesma chave, ou edita uma regra levando-a para essa chave · Então erro no campo NCM, que manda
  editar a regra existente, e **nada** é gravado. Controles positivos: a mesma chave com outra UF
  de destino grava (é outro nível do cascade); editar a regra sem mudar a chave passa; regra
  apagada ou de outra empresa não bloqueia.
- **Teste:** [`RegraTributariaUnicidadeTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaUnicidadeTest.php)
  — os três `UC-NFRF-10 · …`.
- **Contrato:** charter §Pendências (*"Confirmar validação de unicidade da chave no FormRequest"*)
  + [ADR arq/0006](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md)
  (uma regra por nível do cascade) + `MotorTributarioService::buscarRegra`, lido para confirmar:
  com duas regras na mesma chave ele pega a de menor `id`, então a que vale dependia da ordem de
  cadastro.
- **Chave exata:** NCM + UF origem + UF destino (nulo = todas as UFs), no mesmo regime (`crt`) e na
  mesma operação (`operacao_id`), entre as regras vigentes (`valida_ate` nulo ou a partir de hoje)
  e não apagadas. Regime e operação diferentes não competem: o motor já desempata os dois. Na
  edição, a própria regra não conta, e a chave de regime e operação é a dela.
- **Fora daqui:** a importação por CSV já atualiza a regra existente pela mesma chave
  (`ImportRegrasCsvService`); o teste que reimporta e confere a contagem é o UC-NFIM-08 do
  [`ImportCsv.casos.md`](ImportCsv.casos.md).
  Regras duplicadas que já existam no banco não são corrigidas aqui; editar uma delas sem mudar a
  chave passa a mostrar o erro, e a saída é apagar a sobra.
- **Status: 🧪** — o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`.

## UC-NFRF-11 · Abrir a tela de regra (nova ou edição) exige a permissão fiscal · `must` `[T0]`

- **Persona:** o vendedor do tenant, sem `nfe.tributacao.manage`, que clica em "Nova regra" na tela
  de Tributação.
- **Aceite:** Dado um usuário sem `nfe.tributacao.manage` (com outra permissão fiscal,
  `nfebrasil.consult.view`) · Quando ele abre `/nfe-brasil/tributacao/regras/create` ou a edição de
  uma regra que **existe** no tenant dele · Então recebe 403 nas duas, e não o formulário. Controle
  positivo: com a permissão, as mesmas URLs abrem o `RegraForm` (vazio no create; com a regra no
  edit). A regra existir no tenant é o que separa este 403 do 404 do `UC-NFRF-03`.
- **Teste:** [`TributacaoAbrirTelaPermissaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoAbrirTelaPermissaoTest.php)
  — `UC-NFRF-11 · abrir nova regra e edição pede nfe.tributacao.manage`.
- **Contrato:** charter §Backend (permissão para `create|store|edit|update`) · US-NFE-010 · decisão
  do dono em 2026-11-24 (pendência 4 da Tributação: gatear o GET).
- **Regressão que defende:** a tela de escrita fiscal abrir para quem não pode salvar — o usuário
  preenche a regra inteira e só descobre no 403 do salvar.
- **Status: 🧪** — o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`.
- **Antes (fato até 2026-11-24):** os dois GETs renderizavam sem checar permissão; ficou no backlog
  como decisão até o dono pedir o gate.

## UC-NFRF-12 · Trocar o regime tira do envio o código do outro regime · `must` `[fiscal]`

- **Persona:** o contador que abre "Nova regra" (o form nasce em Simples, CSOSN 102) e troca para
  Normal, ou que edita uma regra de regime Normal e a passa para Simples.
- **Aceite:** Dado o formulário com um regime escolhido · Quando troco o regime, preencho o código do
  regime novo e salvo · Então o envio leva só o código do regime novo; o do outro vai vazio. Controle:
  sem trocar o regime, a edição envia o CST que a regra tinha e o CSOSN vazio.
- **Teste:** [`nfe-tributacao-regra-regime.test.tsx`](../../../../../tests/js/nfe-tributacao-regra-regime.test.tsx)
  — os três `UC-NFRF-12 · …`, com o `useForm` real do `@inertiajs/react` 3.0.3 do lockfile e só o
  `router.post`/`router.put` interceptados.
- **Contrato:** charter §Goals (CSOSN para Simples, CST para Normal). O servidor recusa os dois juntos
  (`UpsertRegraTributariaRequest::withValidator`, lido para confirmar), então o defeito não grava dado
  errado: ele recusa o primeiro salvar.
- **Achado (2026-11-25):** o primeiro envio depois de trocar o regime leva **os dois** códigos (nova
  regra: CST 000 + CSOSN 102; edição: CSOSN 102 + CST 000). O `submit` limpa o campo com `setData` e
  chama o `post`/`put` na mesma função; no 3.0.3 o `setData` só chega ao que o `post` lê depois do
  próximo render. O servidor responde "CSOSN e CST não podem ser preenchidos juntos" no campo `csosn`,
  que no modo CST a tela não mostra (só o aviso "Verifique os campos destacados"); o segundo clique sai
  limpo.
- **Conserto (2026-11-25, decisão [W]):** o `submit` passa a limpar o campo por `form.transform(...)`,
  que vale para o próprio envio. Os dois casos de troca agora exigem o código do outro regime vazio já
  no 1º envio.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml`. Nasceu ❌ em 2026-11-25 (o teste provava a falha) e saiu dele no mesmo dia com o conserto.

## UC-NFRF-13 · Criar, editar e apagar regra gravam quem fez · `must` `[fiscal]`

- **Persona:** o contador que precisa explicar por que uma nota saiu com aquela alíquota. A regra pode
  ter mudado; o histórico diz quem mudou e quando.
- **Aceite:** **Dado** um usuário com `nfe.tributacao.manage` **Quando** cria, edita e apaga uma regra
  **Então** `activity_log` ganha uma linha `nfe.tributacao` para cada ação (`regra.created`,
  `regra.updated`, `regra.deleted`), com o usuário como autor e `business_id` nas properties; a criação
  leva também NCM e UFs, a edição aponta a regra (ou a versão nova dela, R-NFE-019) e a remoção aponta a
  regra apagada. Controle: apagar regra de outra empresa é 404 e não grava linha.
- **Teste:** [`TributacaoAuditLogContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoAuditLogContratoTest.php)
  — `UC-NFRF-13 · criar, editar e apagar regra gravam activity com autor e business_id` e
  `UC-NFRF-13 · apagar regra de outro business é 404 e não grava log`.
- **Contrato:** [US-NFE-062](../../../../../memory/requisitos/NfeBrasil/SPEC.md) (aceite: *"Toda mensagem
  inclui `business_id` em properties"* e *"Pest test valida que `activity_log` recebe entry após mutation"*)
  + charter desta tela (*"`store`/`update` gravam `activity('nfe.tributacao')` com business_id + NCM/UF"*).
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

---

## Backlog — sem UC até ganhar teste ou contrato

- ~~`[BACKLOG]` AuditLog~~ — virou **UC-NFRF-13** (2026-11-26).

---

## UC-NFRF-14 · O cClassTrib tem de ser do CST escolhido · `must` `[fiscal]`

- **Aceite:** **Dado** CST 000 e cClassTrib 200032 **Quando** salvo a regra **Então** volta o erro no campo e nada é gravado.
- **Teste:** [`RegraTributariaIbsCbsValidacaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php) — `UC-NFRF-14 …`.
- **Contrato:** NT 2025.002: os três primeiros dígitos do cClassTrib são o CST.
- **Status: 🧪** — veredito da lane `PHP / Pest (NfeBrasil · MySQL)`.

## Recibo de execução

| Quando | Onde | Resultado |
|---|---|---|
| _pendente_ | lane `PHP / Pest (NfeBrasil · MySQL)` — **required, `enforce_admins`** | a preencher com o run id |
| 2026-11-25 | local, `npx vitest run tests/js/nfe-tributacao-regra-regime.test.tsx` com o `@inertiajs/react` 3.0.3 do lockfile | **`RegraForm.tsx` do `main`:** antes dos asserts de achado, os casos com o contrato falhavam (*"expected '102' to be ''"* e *"expected '000' to be ''"*); com os asserts de achado, 3 passed. **Com `form.transform(...)` no lugar dos dois `setData` (mutação, revertida):** 2 failed · 1 passed, nas linhas de achado. |
| 2026-11-24 | CT 100 `oimpresso-staging` (checkout `56f45a3c52`), só as 3 rotas GET trocadas no `web.php` do container e devolvidas depois (sha256 conferido) · usuários novos do tenant 98 | **sem o gate (rotas do container):** 2 failed · 5 assertions (*"Expected 403 but received 200"* nas duas telas). **Com o gate:** `TributacaoAbrirTelaPermissaoTest` 2 passed; junto com `TributacaoGatesContratoTest` e `RegraTributariaIbsCbsValidacaoTest`: 14 passed · 1 skipped (UC-NFRF-09, migração `cst_pis` ausente no container) · 134 assertions. |
| 2026-11-24 | CT 100 `oimpresso-staging`, worktree isolado `87cda4e0f` com `vendor/composer` próprio · `RegraTributariaUnicidadeTest` + `RegraTributariaIbsCbsValidacaoTest` + `AceiteContadorTest` + `TributacaoGatesContratoTest` | **branch:** UC-NFRF-10 3 passed; UC-NFRF-01..08 e UC-NFTR-19..21 verdes. **Mesmo teste com o `UpsertRegraTributariaRequest` do `main`:** os 2 casos de recusa do UC-NFRF-10 falham (*"Session is missing expected key [errors]"*). O UC-NFRF-09 pula: o banco do staging não tem `cst_pis`. |
| 2026-10-07 | CT 100 `oimpresso-staging`, worktree isolado `c59f6107a` (thread 05, após `<Grid>` na seção Reforma e `edit()` sem guarda de nulo) · `RegraTributariaIbsCbsValidacaoTest` | **4 passed · 54 assertions** (UC-NFRF-05/06/07/08). PHPStan no `TributacaoController`: sem erros. |
| 2026-10-07 | CT 100 `oimpresso-staging`, worktree isolado `c565e22bb` (thread 05) · `RegraTributariaIbsCbsValidacaoTest` | **branch:** 4 passed · 54 assertions. **Mesmo teste com o `TributacaoController` do `main`:** UC-NFRF-08 1 failed (*"two arrays are identical"* — a prop `regra` não traz os 5). `TributacaoControllerTest` 7 passed. `TributacaoGatesContratoTest` 3 failed **iguais com o controller do `main`** (UC-NFRF-01/04 · UC-NFIM-03: o `Admin#1` do staging, abaixo). |
| 2026-10-07 | CT 100 `oimpresso-staging`, worktree isolado do branch da thread 04 · `RegraTributariaIbsCbsValidacaoTest` | **branch:** 3 passed · 30 assertions. **Mesmo teste com o `UpsertRegraTributariaRequest` do `main`:** 3 failed (UC-NFRF-05/07: arrays diferentes — os 5 campos voltam nulos; UC-NFRF-06: *"Session is missing expected key [errors]"*). |
| 2026-10-06 | CT 100 `oimpresso-staging`, worktree isolado do branch `0e263d01b` · `--filter="UC-NFRF\|UC-NFTR-04"` | **controller do `main`:** 4 passed · 1 failed (UC-NFRF-04: *"Expected 403 but received 302"*) · 30 assertions. **Branch:** 5 passed · 33 assertions. Só o UC-NFRF-04 muda de estado. |

> ⚠️ **Este arquivo de teste NÃO foi adicionado à allowlist da lane** — e aqui a razão é dupla:
> (1) a allowlist é **catraca por prova verde** e esta corrida não roda teste
> ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md));
> (2) o `UC-NFRF-04` nasce **vermelho por desenho** — adicioná-lo a uma lane required com
> `enforce_admins` **bloquearia o merge de todos** até o gate do Controller existir. O ratchet-up
> está proposto no [SDD §8.3](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md),
> condicionado à correção.
>
> ⚠️ **No staging do CT 100 o usuário semeado do biz=1 tem o papel `Admin#1`** — e o `Gate::before`
> libera qualquer permissão de business para ele, então o `revokePermissionTo` do fixture *"sem
> permissão"* não tira nada: UC-NFRF-01 e UC-NFRF-04 caem vermelhos por isso, com ou sem gate. A
> rodada de 2026-10-06 tirou o papel do usuário 1 só durante os testes e o devolveu em seguida
> (`Admin#1,Admin#2` conferido depois). No CI o seed (`pest-mysql-setup`) cria o usuário sem papel,
> então lá o fixture vale como está.
>
> ⚠️ **Conferir a contagem de testes passados no JUnit, não só o check verde** — a suíte SKIPa em
> SQLite e o `oimpresso-staging` do CT 100 não tem as tabelas do NfeBrasil.
