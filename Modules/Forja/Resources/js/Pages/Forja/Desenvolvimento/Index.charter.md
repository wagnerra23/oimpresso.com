---
page_id: forja-desenvolvimento
page: /forja/desenvolvimento/{aba}
component: Modules/Forja/Resources/js/Pages/Forja/Desenvolvimento/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/forja-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Forja
related_us: [US-FORJA-030]
related_adrs: [70, 93, 253, 368, 388, 507]
tier: B
charter_version: 1
---

# Page Charter — /forja/desenvolvimento

> **Status:** `draft`. Promover para `live` é ato de [W].

## Mission

Dar ao dono de uma empresa de software, em um lugar, o que vem depois do pedido do cliente: os erros
que estão no ar, o ciclo de trabalho, as versões, o que contar ao cliente, as horas e os números. A
Lista da Equipe continua sendo onde se vê o que há para fazer; aqui fica o que ela não responde.

## Regras da tela

- **Nasce desligada.** Cada aba tem uma chave em `App\Support\Desenvolvimento\RecursosDoDesenvolvimento`.
  Com todas desligadas, a aba "Desenvolvimento" não aparece no menu e as rotas respondem 404.
- **Só o dono liga.** `ajustes` e tudo o que está embaixo dele exigem `superadmin`.
- **Papéis.** Com "Papéis separados" ligado, quem não faz, não decide e não publica só vê; o servidor
  recusa, e a tela não mostra o botão.
- **Nada sai para fora.** Novidade, aviso, prazo e nota aparecem dentro do sistema do cliente. Nenhuma
  mensagem, e-mail ou cobrança sai daqui.
- **Publicar para o cliente** é do dono e pergunta antes.
- **Custo da hora e valor do contrato** só o dono lê; o servidor não manda para os outros.

## Contrato de dados

| prop | origem | eager/defer |
|---|---|---|
| `aba` · `abas` · `pode` · `filtros` | `PainelController::index` | eager |
| `dados` | o método da aba no `PainelController` | **defer** |

Toda escrita é JSON por `RespondeNaTela` e volta com a frase pronta; tarefa só muda pelo `TaskCrudService`.

## Multi-tenant

`mcp_tasks` e as tabelas `forja_dev_*` da equipe são da plataforma, como as outras telas da Equipe. As
que guardam dado de cliente (`forja_dev_horas`, `forja_dev_contratos`, `forja_dev_avaliacoes`,
`forja_dev_apoios`, `forja_dev_novidade_leituras`) têm `business_id`, e o lado do cliente
(`LadoDoClienteController`) lê só a empresa da sessão.

## Diferenças do protótipo

O protótipo da Forja não desenhou estas abas. Elas usam os componentes do sistema de design
(`Cartao`, `KpiCard`, `Chart`, `Segmented`) dentro do topo da Equipe. "Nova tarefa" e a gaveta da tarefa,
na Lista, seguem `forja-novo-issue.jsx` e `forja-issue-drawer.jsx`.
