---
id: modules-superadmin-pages-superadmin-dashboard-index-casos
casos: Superadmin · Visão geral · /superadmin
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a única tela do ERP cujas queries são cross-tenant POR DESENHO (ADR 0093 §exceções). Sem casos, a próxima sessão "conserta" isso aplicando escopo de tenant e quebra o produto — ou renderiza número inventado onde não há query.
owner: wagner
last_run: "2026-12-22"
revalidacao_2026_12_22: "A tela ganhou os números do hub /plataforma (UC-PLAHUB-01 a 04 vieram para cá), o título passou de Superadmin para Visão geral e as abas são por área: esta tela é a única da área, então não mostra abas. UC-SADASH-08 mudou de texto; os outros não mudam de veredito."
revalidacao_2026_12_21_abas: "O `.tsx` ganhou as abas do módulo no slot `below` do PageHeader (`SuperadminTabs` → `ModuleTabs`, lista nos `ghosts` do item Super Admin do DataController), no lugar do dropdown `moduleNav` que saiu ([W] 2026-12-21). Mudança só de navegação no cabeçalho; nenhum UC deste arquivo fala dela e nenhum muda de veredito."
revalidacao_2026_12_21: "O `.tsx` mudou só no CABEÇALHO: shared/PageHeader com `moduleNav` vira o canon @/Components/PageHeader (`subtitle`), sem o menu do módulo ao lado do título (pedido [W] 2026-12-21). Nenhum UC deste arquivo fala do cabeçalho; nenhum muda de veredito."
revalidacao_2026_08_21: "O `.tsx` mudou: entrou `moduleNav` (o dropdown do menu do módulo ao lado do título) e a prop do subtítulo foi corrigida de `subtitle` para `description` — a errada era descartada pelo React, então o subtítulo NUNCA renderizou nesta tela. As duas são de CABEÇALHO: nenhum UC deste arquivo fala do header, e nenhum muda de veredito. O que muda é o pixel, e a baseline vem regerada no mesmo PR."
revalidacao_2026_12_22_desenho: "O `.tsx` mudou de DESENHO: os quatro cards viraram uma faixa, o gráfico mostra o mês em português e mês zerado sem barra, e os cadastros ganharam etiqueta e o link Ver todos. Nenhuma prop, query ou cálculo mudou. UC-SADASH-09 e 10 nascem aqui; os outros não mudam de veredito."
last_run_ci: "_pendente_ — o trio nasce nesta onda (SA-O1). O veredito por UC entra no manifesto quando a lane rodar no CI; até lá o Status é 🧪, nunca ✅."
---

> ℹ️ **`last_run` 2026-08-21 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Superadmin · Visão geral (`/superadmin`)

> **Âncora:** UC-SA-001 e UC-SA-016 do F1 do Cowork
> (`cowork-inbox/SUPERADMIN-F1-2026-08-18.md` §2), cruzados com as invariantes do
> [RUNBOOK-dashboard](../../../../../../../memory/requisitos/Superadmin/RUNBOOK-dashboard.md) §5
> e com a exceção de multi-tenant da [ADR 0093](../../../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
> Os UCs derivam do **contrato**, nunca do `Index.tsx` nem do controller — teste derivado do
> código é tautológico (`proibicoes.md` §5).

---

## UC-SADASH-01 · A tela responde em Inertia, não em Blade · `must`

**Dado** que sou superadmin autenticado
**Quando** abro `/superadmin`
**Então** recebo uma resposta Inertia cujo componente é `superadmin/Dashboard/Index`
— não o `view('superadmin::superadmin.index')` do AdminLTE.

Status: 🧪

---

## UC-SADASH-02 · Os KPIs vêm do service, não de query inline · `must`

**Dado** que o `SuperadminDashboardService` é o dono das leituras da home
**Quando** o controller monta a página
**Então** as props `semAssinatura`, `statsPeriodo` e `tendencia` carregam os valores do
service — e o controller **não** refaz a query de negócios-sem-assinatura por conta própria.

> Por quê: até 2026-08-19 o `index()` refazia `Business::leftjoin('subscriptions'...)` inline
> enquanto `countNotSubscribedBusinesses()` já existia. Duas fontes para o mesmo número drifam.

Status: 🧪

---

## UC-SADASH-03 · Admin de negócio não entra · `must` `[T0]`

**Dado** que sou admin de um negócio (sem a permissão `superadmin`)
**Quando** acesso `/superadmin`
**Então** recebo 403 — e o item não aparece na sidebar.

Status: 🧪

---

## UC-SADASH-04 · As queries enxergam TODOS os negócios · `must` `[T0]`

**Dado** que existem negócios de mais de um `business_id`
**Quando** a visão geral conta cadastros e negócios sem assinatura
**Então** o número cobre **todos** os negócios da plataforma, não só o do usuário logado.

> Este caso é o inverso do resto do ERP e existe para **impedir** que alguém "conserte" a
> tela aplicando escopo de tenant. Cross-tenant aqui é intencional (ADR 0093 §exceções
> Superadmin) — é o produto, não um vazamento.

Status: 🧪

---

## UC-SADASH-05 · Nenhum bloco é renderizado com número inventado · `must`

**Dado** que funil trial→pago, churn e receita-por-pacote ainda não têm query
**Quando** a visão geral é montada
**Então** esses blocos **não** chegam nas props — a tela mostra só o que o banco sustenta.

> O protótipo desenha os 9 blocos com mock. Renderizar mock em produção seria fabricar
> número — pior que não mostrar.
>
> **Atualizado na SA-O1b (2026-08-19):** o `mrr` SAIU desta lista — passou a ter query real
> (`calcularMrr`) e agora chega às props legitimamente. O caso encolhe conforme a dívida é
> paga; não é afrouxamento.

Status: 🧪

---

## UC-SADASH-06 · O MRR sai da cobrança recorrente, não do licenciamento legado · `must`

**Dado** que a receita real do oimpresso vive em `rb_subscriptions` × `rb_plans`
(`Modules/RecurringBilling`), e que `packages`/`subscriptions` do UltimatePOS estão zerados
**Quando** o MRR é calculado
**Então** o valor vem do **`SubscriptionRepository::mrrBaselineCached()`** — o dono do cálculo
— e não de uma soma feita aqui.

> **Por que delegar, e não somar:** o repositório respeita duas regras que uma soma crua de
> `rb_plans.valor` erra — o `metadata.valor` da assinatura **sobrepõe** o do plano (é onde mora
> o preço negociado por empresa), e o ciclo normaliza pro mês. Medido em prod 2026-08-19:
> canônico **R$ [redacted Tier 0]** × soma crua **R$ [redacted Tier 0]**, ~4% de diferença por UMA assinatura
> com preço próprio. Um segundo dono do mesmo número seria um segundo número.
>
> **Correção de rumo:** a primeira versão deste UC (mesma data) media `subscriptions` +
> `packages` e dava zero — [W] apontou que os preços eram reais, e a medição achou a fonte
> certa. O caso mudou de sujeito porque o sujeito estava errado.

Status: 🧪

---

## UC-SADASH-07 · A tendência mensal não tem buraco · `must`

**Dado** um mês do intervalo sem nenhuma assinatura criada
**Quando** a série de 12 meses é montada
**Então** esse mês aparece com valor **zero**, não some do eixo.

> O smoke de 19/08 mediu 11 pontos num eixo que se anuncia como 12 meses (faltava Oct-2025).
> Buraco em série temporal engana o olho: o leitor lê "sem queda" onde havia mês zerado.

Status: 🧪

## UC-SADASH-08 · O painel está na navegação do módulo, sem Páginas do site · `should`

**Dado** que sou superadmin autenticado
**Quando** abro qualquer tela do Superadmin
**Então** a navegação do módulo (os itens da PLATAFORMA e as abas da área aberta, lidos dos `ghosts` do item
Super Admin) leva ao painel (`/superadmin`) e às demais telas, e não mostra Páginas do site
(`/superadmin/frontend-pages`), que segue abrindo pelo endereço direto.

> [W] 2026-12-22: Páginas do site saiu do menu. Repetia o CMS e não tinha nenhuma página cadastrada.

> Auditoria do Superadmin (2026-11-05, eixo 5 §5): as duas eram telas do grupo sem item de menu —
> só se chegava digitando a URL. `/all-subscriptions` não entra: é endpoint DataTables, não tela.

Status: 🧪

---

## UC-PLAHUB-01 · A plataforma em números, só para o superadmin · `must` `[T0]`

**Dado** que sou superadmin
**Quando** abro a Visão geral
**Então** vejo empresas por tipo, associados ativos, uso das clínicas e empresas novas por semana, só em
números. `/plataforma` leva a esta tela e `/plataforma/clientes` à lista de Clientes; outro usuário recebe 403.

> [W] 2026-12-22: o hub `/plataforma` se juntou à Visão geral. As telas dele ficaram nas abas de
> Clientes, Associações e clínicas e Manutenção; Suporte abre pela ficha do cliente.

Teste: `UsabilidadeU2ContratoTest (U2-01)` · `e2e/u2/usabilidade-u2.spec.ts (U2-01)`

Status: 🧪

---

## UC-SADASH-09 · A tendência fala português e não finge valor · `must`

**Dado** a série mensal que o servidor manda com o mês em inglês (`Dec-2025`)
**Quando** a Visão geral desenha o gráfico
**Então** cada mês aparece em português, o ano aparece na primeira barra e em janeiro, mês com valor zero
fica no eixo **sem** barra, e a série toda em zero é dita em texto.

> Antes, todo mês zerado ganhava uma barra mínima: a série vazia parecia um valor constante.

Teste: `tests/js/superadmin-visao-geral.test.tsx`

Status: 🧪

---

## UC-PLAHUB-02 · O código dos números só conta · `must` `[T0]`

**Dado** o serviço `PainelDaPlataforma`
**Quando** lido
**Então** não toca coluna de pessoa, contato ou dado clínico (ADR 0469).

Teste: `UsabilidadeU2ContratoTest (U2-01)`

Status: 🧪

---

## UC-PLAHUB-03 · Acessível nos dois temas · `should`

**Dado** a Visão geral, Clientes e Indicações
**Quando** o axe roda no tema claro e no escuro
**Então** não há violação séria.

Teste: `e2e/u2/usabilidade-u2.spec.ts (U2-07)`

Status: 🧪

---

## UC-PLAHUB-04 · A operadora fica fora de todos os números da plataforma · `must`

**Dado** um associado, atendimento, consulta ou convite cadastrado na empresa operadora
**Quando** o superadmin abre a Visão geral
**Então** nenhum número da plataforma o conta, e o dos clientes segue contado.

> Origem: 2026-12-22, [W]: o painel mostrava 0 associações e 1 associado ativo, que era da operadora.

Teste: `UsabilidadeU2ContratoTest (U2-01)`

Status: 🧪

---

## UC-SADASH-10 · Só ganha cor o número que pede ação · `should`

**Dado** a faixa com os quatro números
**Quando** há negócio sem assinatura
**Então** só a nota desse número fica em cor de atenção; com zero, ela volta ao cinza.
Os cadastros recentes mostram a situação em etiqueta e **Ver todos** leva à lista de clientes.

Teste: `tests/js/superadmin-visao-geral.test.tsx`

Status: 🧪

---

## Testes mínimos

- DQE: 1 negócio sem assinatura, 1 com assinatura ativa, 1 negócio em outro `business_id`.
- Borda: período sem nenhum cadastro (KPI zero, não em branco); `end_date` nula.
- Permissão: admin de negócio 403; superadmin 200.
- Plural PT-BR: 1 negócio / 2 negócios · 1 pagante / 2 pagantes.
