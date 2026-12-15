---
date: "2026-12-15"
topic: "Estado da arte — chat no centro, a tela real do módulo ao lado, editada pela pessoa ou pela Jana"
authors: ["C"]
related_adrs: ["0093-multi-tenant-isolation-tier-0", "0501-jana-modulo-nucleo-todo-modulo-se-conecta"]
---

# Chat no centro, a tela ao lado

## Contexto

Perguntas de [W]: *"vai fazer cartões? para cada tela? então sempre vai existir duas tela? e as funções das telas?
usabilidade tudo em dobro? testes?"* e *"planeje melhor, pesquise"*. Diretrizes do mesmo dia:

- *"o sistema vai ter o chat Claude Code como modelo e as telas abrindo na lateral"*
- *"software do futuro vai ser só chat, modulo base e representação ao lado. Hoje ainda vai precisar das telas. mais
  ela vai ter que se adptar para aparecer ao lado do chat, pessoa pede o chat encontra abre e modifica ao lado"*
- *"a pessoa ou o proprio chat"* (quem modifica)
- **Decisão:** *"o formulário preenchido esperando salvar, como o Claude Code"* (§4.3)

Antes de escrever, procurei em `memory/sessions/` por `*ao-lado*`, `*tela-unica*` e `*arte*` e não achei estudo
anterior sobre o tema. Os vizinhos são `2026-08-22-arte-escala-centenas-de-telas.md` e `2026-07-17-arte-artefatos-por-tela.md`.
O plano em andamento é `memory/requisitos/Jana/RUNBOOK-tela-unica.md`, na etapa 4.

Os papéis e os casos de uso ficam com a sessão coordenadora. Este documento não cria nem edita `casos.md`.

**Em uma frase:** a lateral mostra **a própria tela do módulo**, no mesmo endereço e sem o menu em volta. A pessoa edita
ali mesmo. Quando o pedido vem pelo chat, a Jana **preenche o formulário dessa tela**, com o antes→depois à vista, e só
o **Salvar** da pessoa grava, pelo mesmo serviço e com a mesma permissão do módulo. Não há cartão por tela, nem segunda
tela, nem função ou teste em dobro.

---

## 1. Pesquisa: o que os melhores fazem

| Produto | O que aparece ao lado | Resumo ou tela real | Quem muda e como se aceita |
|---|---|---|---|
| **Claude Code desktop** | Painel *Browser* com o app rodando, diff e terminal em painéis que se arrastam ([docs](https://code.claude.com/docs/en/desktop), [preview e review](https://claude.com/blog/preview-review-and-merge-with-claude-code), [redesign abr/2026](https://claude.com/blog/claude-code-desktop-redesign)) | **A tela real**, num navegador embutido; o app não sabe que está num painel | O agente altera, e o **diff fica ao lado** para revisar e aceitar |
| **Cursor 2.x/3.0** | Aba *Browser* que vira divisão; layouts "agent / editor / browser" ([2.3](https://cursor.com/changelog/2-3), [3.0](https://cursor.com/changelog/04-02-26)) | A tela real | Barra de revisão com aceitar/rejeitar por arquivo e por trecho ([review](https://docs.cursor.com/agent/review)). No Cursor 3 a mudança se aplica sozinha, e usuários reclamam ([fórum](https://forum.cursor.com/t/missing-accept-all-files-and-revert-all-files-in-cursor-3-is-hurting-productivity/160141)) |
| **VS Code + Copilot** | Barra lateral com Arquivos, Mudanças e *Browser* integrado ([agents](https://code.visualstudio.com/docs/copilot/agents-app), [browser tools GA](https://github.blog/changelog/2026-07-01-browser-tools-for-github-copilot-in-vs-code-are-generally-available/)) | A tela real | O agente só usa a aba depois que o usuário aprova; Keep/Undo por mudança |
| **Copilot em Dynamics / Power Apps** | No formulário do próprio registro ([form fill](https://learn.microsoft.com/power-apps/user/form-filling-assistance)) | **O formulário real** | A IA **preenche como sugestão destacada**, e nada grava até a pessoa aceitar e salvar. Sugestão ignorada é descartada, campo protegido fica fora, e o admin exclui campos |
| **Notion (side peek + agente)** | A mesma página num painel ao lado da lista ([release](https://www.notion.com/releases/2022-07-20)) | A mesma página, em outra moldura | O agente **sugere edição** no lugar, aceita ou descartada trecho a trecho, e aceitar exige permissão de editar ([suggested edits](https://www.notion.com/help/suggested-edits)) |

Sinais de apoio:

- **Salesforce** declara o resumo uma vez por objeto (*compact layout*) e o reaproveita no topo do registro e no *hover*
  ([Trailhead](https://trailhead.salesforce.com/content/learn/modules/lex_customization/lex_customization_compact_layouts)).
- **HubSpot** tem uma barra de visualização por objeto, mas a do inbox e a do celular são outras e precisam ser mantidas
  à parte ([KB](https://knowledge.hubspot.com/object-settings/customize-record-previews)). Mostra o custo de resumo duplicado.
- **Shopify Sidekick** leva à tela do admin, preenche o formulário ali e usa a tela aberta como contexto
  ([help](https://help.shopify.com/en/manual/ai-powered-tools/sidekick/help-and-guidance)).
- **Inertia Modal** abre qualquer rota num modal ou numa gaveta sem mudar a rota nem o controller
  ([repo](https://github.com/inertiaui/modal)).
- **MCP Apps** (oficial desde jan/2026) mostra a interface do servidor dentro do chat, num iframe isolado
  ([anúncio](https://blog.modelcontextprotocol.io/posts/2026-01-26-mcp-apps/)).

**O padrão:** quem lidera mostra **a tela real em outra moldura** e não um resumo próprio. Quando a IA muda alguma coisa,
**a mudança aparece no lugar, destacada, e a pessoa aceita ou descarta**: diff no Claude Code e no Cursor, campo sugerido
no Dynamics e no Notion. O "aplica sozinho" do Cursor 3 é justamente a parte que gera reclamação.

---

## 2. Comparação com o oimpresso (medido no repo, sem rodar)

- **A lateral hoje é uma ficha só de leitura:** `app/Contracts/Jana/Ficha.php` e **8 resumos** `*AoLado.php`
  (569 linhas: cliente, produto, venda, orçamento e OS da Comunicação Visual, caixa, título e ordem da Produção), mais
  `FichaAoLado.tsx` (175) dentro de `MolduraDoLado.tsx`, com até 3 abas. Isso é uma **segunda descrição** de cada
  registro, e é ela que [W] percebeu ao perguntar se tudo vai ficar em dobro.
- **Moldura trocável já tem base:** de **529** Pages, **352** declaram `X.layout = (page) => <AppShellV2>…` e outras ~70
  montam o `AppShellV2` por dentro. **Não existe** modo sem menu (`embed`, `bare`) no `AppShellV2` nem no `HandleInertiaRequests`.
- **Largura (~576 px = 45% de 1280):** **407** Pages usam `sm:/md:/lg:`, que olham a largura da **janela**, e só **6**
  usam *container query*. Na mesma janela, a tela no painel "acha" que tem 1280 px e não se encolhe. Num **iframe**, a
  janela é o painel, e o `sm/md/lg` existente passa a funcionar.
- **Há muitas telas de registro que já cabem:** existem **147** `<SheetContent>`. Em **86 arquivos** a gaveta já tem até
  ~560 px (`max-w-md/lg/xl`, `w-[420-560px]`). Ex.: `SaleSheet.tsx` (1.090 linhas) busca os próprios dados em
  `/sells/{id}/sheet-data` e abre por `?open=ID` ou pelo evento `oimpresso:open-venda`. As gavetas de registro foram
  desenhadas estreitas, e é delas que a lateral precisa.
  *Isso é medida de código, não de tela renderizada.*
- **Endereços que a ficha abre hoje:** 4 telas de detalhe (`/cliente/{id}`, `/producao/ordens/{id}`,
  `/comunicacao-visual/ordens/{id}`, `/financeiro/fluxo`) e 4 listas com gaveta (`/sells?open=`, `/products?ver=`,
  `/comunicacao-visual?orcamento=`, `/financeiro/unificado?busca=`).
- **A Jana já altera pelo serviço do módulo:** o orçamento pela conversa (`OrcamentoPedidoPeloDono`) monta pelo
  `Modules\ComunicacaoVisual\Services\OrcamentoPelaConversa` e grava pelo `ExecutorDeAcoes` depois do sim no cartão. O
  caminho está certo. **Ponto a conferir:** a permissão ali é "é o dono" (`DonoDaEmpresa`), não o `can()` da pessoa.
  Para a equipe usar, tem de ser a permissão do usuário.
- **Desfazer existe só para mensagem (5 min)**, segundo o RUNBOOK §3.

| Dimensão | Estado da arte | oimpresso hoje | Distância |
|---|---|---|---|
| O que se vê ao lado | Tela real em outra moldura | Resumo da Jana + "Abrir em …", que sai da conversa | média |
| Um código por registro | Sim | Tela do módulo + resumo da Jana | média |
| Pessoa edita ao lado | Sim | Não (só leitura) | média |
| IA altera pelo mesmo caminho | Sim | Sim no orçamento; a permissão é a do dono, não a do usuário | curta |
| Mudança da IA visível no lugar, com aceitar/descartar | Diff ou campo destacado | Só cartão na conversa; a tela não mostra nada | média |
| Moldura sem menu | Notion, Inertia Modal | Base em 352 telas; o modo não existe | curta |
| Caber estreita | O app se ajusta ao painel | 86 gavetas ≤560 px; o `sm/md/lg` funciona com iframe | curta com iframe, longa sem |
| Isolamento de empresa (Tier 0) | — | Servidor confere em toda rota | igual em todas as opções |

---

## 3. Opções avaliadas para mostrar a tela ao lado

| | A. Ficha + link (hoje) | B1. A tela real num iframe, `?lado=1` | B2. Montar a Page dentro do app (estilo Inertia Modal) | C. Resumo declarado pelo módulo | D. A ou C para ler + B para fazer |
|---|---|---|---|---|---|
| Custo por tela | ~60-100 ln PHP + 1 teste | **Zero, se já cabe**; senão ~1-2 h para ajustar a tela, que melhora também no celular | Reescrever o `sm/md/lg` para container query | ~30 ln por tipo | soma |
| Duplica código/função | Sim | **Não** | Não | Só o resumo | Sim |
| Duplica teste | Sim | **Não** | Não | 1 por declaração | Sim |
| Edita ao lado | Não | **Sim** | Sim | Não | Sim |
| Navegar dentro do painel | Não | Sim, por natureza | O `router` é um só e move a janela inteira | Não | Só na gaveta |
| Risco Tier 0 | Baixo | Baixo: mesma rota, sessão e permissão. O painel só aceita caminho interno montado pelo servidor | Baixo | Baixo | Baixo |
| Custo de execução | Leve | Cada aba carrega o app (até 3, com o bundle em cache) | Leve | Leve | Médio |
| Esforço IA-pair (ADR 0106) | Feito | **~1 dia para a moldura** | Semanas | ~1 dia | B + C |

**Escolha: B1.** É o que o Claude Code, o Cursor e o VS Code fazem (o app num navegador embutido) e o que o MCP Apps
padroniza (iframe). As 407 telas com `sm/md/lg` passam a se ajustar sem reescrita, e o `router`, os atalhos e o
`usePage` de cada tela ficam isolados do chat. A **C** fica para o longo prazo (§4.5).

---

## 4. O plano nas 3 camadas: chat · módulo base · representação ao lado

### 4.1 Contrato da "tela que cabe ao lado"

Uma Page está pronta para a lateral quando:

1. **Abre sem menu:** com `?lado=1`, o `AppShellV2` mostra só o conteúdo, e a navegação dentro do iframe continua sem menu.
2. **Cabe a 576 px** sem rolagem horizontal, conferido renderizando, não por leitura.
3. **Abre pelo registro:** existe um endereço por tipo e id (a tela de detalhe, ou a lista com `?lado=1` mostrando só a gaveta).
4. **Avisa ao salvar:** depois de salvar com sucesso, manda `postMessage({tipo, id, mudou: [campos]})` para o chat. Isso
   pode ficar num só lugar: um ouvinte global de sucesso do Inertia no `app.tsx`, que já trata sucesso para todas as páginas.
5. **Recebe proposta:** aceita uma **proposta da Jana**, que vem do servidor por id e não pela URL. A tela abre com os
   campos preenchidos e não salvos, cada um com antes→depois e com **Salvar** e **Descartar** (§4.3).

Os itens 1 e 4 são da infraestrutura, e nenhuma tela precisa mexer neles. Os itens 2 e 5 podem pedir ajuste por tela.
O 5 só é necessário nas telas que a Jana edita.

### 4.2 A moldura lateral da Jana

- `PainelAoLado` ganha a aba "tela": `<iframe src=caminho?lado=1>`, com título, voltar, recarregar, "Abrir em tela cheia"
  e até 3 abas (já existem).
- **Abrir por tipo e id:** o servidor resolve a rota e confere a permissão. A ficha atual já faz isso no `href`, então o
  resolvedor se reaproveita. O painel só aceita prefixos internos, nunca URL escrita pelo modelo.
- **Depois de salvar:** a tela avisa (4.1.4), o painel recarrega e a conversa registra "você salvou X" ou "você descartou".
- **A conversa sabe o que está aberto:** tipo, id e título vão como contexto, como o Sidekick usa a tela aberta.

### 4.3 Quem modifica: decisão de [W] — o formulário preenchido esperando Salvar

**Decisão (2026-12-15):** a mudança que vem do chat **é uma proposta no formulário da própria tela ao lado**. A Jana
preenche, a tela mostra o **antes→depois** de cada campo, e só o **Salvar** da pessoa grava. **Descartar** joga fora. É o
diff do Claude Code e o *form fill* do Dynamics aplicados ao ERP.

**Por quê:**
- **Um só "sim":** quem aprova é o botão Salvar da tela, que já existe, com a validação do módulo. Não há uma segunda
  interface de aprovação para manter por tipo de registro, e isso responde à pergunta de [W] sobre usabilidade em dobro.
- **A regra mestre de valor e estoque fica dentro da tela:** o antes→depois por campo **é** a tabela de impacto. O servidor
  recalcula na hora de salvar e confere o resultado (conta do serviço do módulo × o que a tela mostrou). Isso é a dupla
  conferência, e o humano aprova no Salvar.
- **Mesma regra e mesma permissão:** ao salvar, quem grava é o controller e o serviço da tela, com o `can()` da pessoa e na
  empresa da sessão. A proposta da Jana não tem caminho de gravação próprio, então não existe rota paralela que possa
  vazar dado de outra empresa (Tier 0).
- **O que se vê é o que grava:** a pessoa vê o formulário real, e não um texto que descreve a mudança.

**Regras da proposta:**
- A proposta é **guardada no servidor** (empresa, usuário, tipo, id, campos novos, valores lidos no momento) e aberta por
  id. Ela nunca vai na URL, e não pode haver id de outra empresa ou de outro usuário.
- Se o registro mudou depois que a Jana leu, a tela avisa "mudou desde a proposta" e mostra o valor atual. Ela não grava
  por cima.
- Proposta não salva expira. Descartar ou deixar expirar não muda nada no registro.
- Campo que a pessoa não pode editar não entra na proposta, como o Dynamics faz com o campo protegido.
- Depois de salvar, um **Desfazer** curto (o de 5 min, que hoje só vale para mensagem) volta os campos que a proposta mudou.

**O cartão de decisão de hoje fica para ações sem tela**, que saem para fora ou valem para vários registros: cobrança,
recado ou aviso ao cliente, aprovação de pagamento, envio em lote. Nesses casos não há formulário onde mostrar o
antes→depois, e o cartão já confere o texto exato que o dono viu. **Migra para o formulário** o que é mudança de dados num
registro com tela. O primeiro caso é o **orçamento pela conversa**: hoje é cartão (UC-JUNICA-23) e passa a abrir a tela
do orçamento ao lado, preenchida, esperando Salvar.

### 4.4 O que acontece com as fichas resumo

Os 8 `*AoLado.php` e o `FichaAoLado.tsx` saem depois que os tipos abrirem a tela real na empresa 1 por 7 dias, junto com
os 8 testes de resumo. O resolvedor de rota e permissão de cada uma fica, e vira o "abrir por tipo e id". Enquanto a tela
carrega, a moldura mostra só o esqueleto, e não a ficha.

### 4.5 Longo prazo: a representação gerada a partir do módulo

Quando cada módulo declarar seus campos, ações e permissões num só lugar (a opção C, como o *compact layout* da
Salesforce e o `ModuloConectado` que já existe), a lateral pode desenhar a representação a partir dessa declaração, e a
tela manual vira exceção. Não é para agora: depende de o contrato 4.1 estar estável em dezenas de telas.

---

## 5. Respostas às 4 dúvidas de [W]

1. **Cartões por tela?** Não. A tela abre como ela é, e a aprovação de mudança é o Salvar dela. O cartão continua só para
   ação sem tela (cobrança, recado, pagamento, lote).
2. **Sempre duas telas?** Não. É **uma tela com duas molduras**: com menu ou ao lado. O endereço é o mesmo.
3. **Funções e usabilidade em dobro?** Não. A tela, o Salvar e o serviço são os mesmos. O trabalho real é **caber a
   576 px**, e isso também melhora o celular e o monitor de 1280. A "proposta da Jana" é uma peça só, a mesma em todas as telas.
4. **Testes em dobro?** Não. Cada tela mantém o teste que tem. Entram **um** teste da moldura e **um** da proposta (as duas
   são infraestrutura e valem para todas as telas), mais **um caso "abre ao lado"** em cada tela adaptada. Cada tela que a
   Jana edita ganha **um** caso a mais: a proposta aparece, Descartar não grava e Salvar grava pelo serviço com o `can()`.

---

## 6. Etapas (1 PR cada, com teste, atrás de chave, liga na empresa 1)

1. **Moldura sem menu (`?lado=1`)** + `frame-ancestors 'self'`. Pest: mesma rota com e sem `lado=1` (mesmo status, menu
   ausente) e sem permissão continua 403, no tenant 98.
2. **Aba "tela" no `PainelAoLado`**, abrindo por tipo e id pelo resolvedor do servidor e só com prefixo interno. Vitest:
   caminho externo recusado. Pest: o resolvedor respeita permissão e empresa.
3. **Aviso de salvo:** ouvinte global no `app.tsx` → `postMessage` → recarregar e registrar na conversa.
4. **Telas por uso**, uma por PR, cada uma com o teste dela mais o caso "abre ao lado": venda e orçamento
   (`Sells/Show` + `SaleSheet`; orçamento da CV) → OS (Produção e CV) → cliente (`/cliente/{id}`) → título (gaveta do
   Financeiro unificado) → produto. Medir a 576 px com Chrome MCP antes, e o que não couber ajustar no mesmo PR.
5. **Proposta da Jana (infraestrutura):** tabela de propostas com `business_id` e usuário, resolvida por id, com
   expiração, aviso "mudou desde a proposta" e o componente de antes→depois por campo com Salvar e Descartar. Pest: id de
   outra empresa ou usuário dá 404, e Descartar não grava.
6. **Primeira tela que recebe proposta: o orçamento pela conversa.** Migra do cartão para o formulário ao lado.
   Mexe em valor, então segue a regra mestre: dupla conferência com números e aprovação de [W] antes do merge.
7. **Desfazer depois de salvar uma proposta** (estende o de 5 min).
8. **Aposentar as fichas** depois de 7 dias na empresa 1.

**Comece pela etapa 1. O impacto é alto, o esforço é de ~meio dia com IA-pair, e nada a bloqueia.** Sem a moldura sem
menu, as outras etapas não têm onde apoiar. **O passo de hoje:** PR do `?lado=1` no `AppShellV2` com o Pest das duas molduras na mesma rota.

---

## 7. O que não foi verificado

- `inertiaui.com` estava bloqueado pela rede da sessão. Não confirmei se o Inertia Modal suporta Inertia v3 + React 19.
  Isso só pesa na B2, que foi descartada.
- **Não renderizei nenhuma tela a 576 px.** Os 86/147 de gaveta estreita e os 407 com `sm/md/lg` são medidas de código.
- Não medi o custo de carregar o app em cada aba do iframe, nem o foco e os atalhos de teclado entre o chat e o iframe.
- Não li se `OrcamentoPelaConversa` é o mesmo serviço que o controller da tela de orçamento usa para gravar. É preciso conferir na etapa 6.
- Claude Code e Cursor: o que está aqui veio de documentação, anúncios e fórum. Não abri os apps.
