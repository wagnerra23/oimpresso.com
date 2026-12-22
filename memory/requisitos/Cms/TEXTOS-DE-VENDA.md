---
id: requisitos-cms-textos-de-venda
---

# Textos de venda do oimpresso — por tipo de empresa e por porte

> **O que é:** o texto comercial para vender o oimpresso, em três formatos (site, WhatsApp e
> proposta), para cada tipo de empresa que tem módulo próprio e para cada porte.
> Pedido do [W] em 2026-12-11; estrutura aprovada por ele no mesmo dia.
>
> **Onde o texto é usado:** o site lê o texto do banco (`cms_pages`, editado em `/admin/cms/pages`,
> [SiteHome.charter](SiteHome.charter.md) G2). Este arquivo é a fonte versionada: muda aqui primeiro,
> depois cola no CMS. A mensagem de WhatsApp e a proposta são copiadas daqui pelo vendedor.
>
> **No site:** os blocos com promessa provada viram página do CMS (`/c/page/Sistema-para-loja-de-roupa`,
> `/c/page/Sistema-para-comunicação-visual`), criadas pela migration
> `Modules/Cms/Database/Migrations/2026_12_11_180000_cms_paginas_por_ramo_do_texto_de_venda.php`. No site
> a chamada leva à página de contato. Mudou o texto aqui, muda a migration (o teste
> `CmsPaginasRamoMigrationTest` falha se divergirem); página já editada no painel não é sobrescrita.
>
> **O texto que sai no documento da venda do cliente** (orçamento, pedido, recibo) não está aqui:
> está em [FLUXOS-POR-TIPO-E-PORTE §8](../Sells/FLUXOS-POR-TIPO-E-PORTE.md#8-texto-do-documento-ao-cliente).

## 0. Regras para escrever e mudar estes textos

1. **Toda promessa tem fonte.** Cada capacidade citada aponta o BRIEFING, a US ou o PR que a prova.
   Mudou o produto, muda a frase; a capacidade sumiu, a frase sai.
2. **Só se promete o que está ligado.** O que existe no código mas nasce desligado (flag ou setting)
   fica na lista da §5 até ser ligado para clientes. Não vale "em breve".
3. **Sem número inventado.** Nada de "economize 30%", "10x mais rápido", quantidade de clientes ou
   de vendas. Nenhum valor em R$ neste arquivo: preço é conversa, fora do git.
4. **Sem nome de cliente.** Caso real é descrito pelo ramo ("loja de vestuário que vende pelo
   oimpresso há mais de 2 anos"), nunca pelo nome, até o [W] autorizar por escrito cada um.
5. **PT-BR simples.** Frase curta, verbo de ação, palavra do ramo do cliente (OS, m², placa, grade),
   nenhuma palavra técnica nossa (FSM, tenant, Inertia, módulo).
6. **Sem comparar pelo nome.** Não se cita concorrente no texto. A diferença é dita pelo que o
   oimpresso faz, não pelo que o outro não faz.
7. **Promessa só com tarefa medida.** Toda frase que promete capacidade termina com a tarefa de
   usabilidade que a prova, no formato `[T1]` (tarefas em
   [USABILIDADE-POR-TAREFA](../_DesignSystem/USABILIDADE-POR-TAREFA.md), medidas no navegador pelo
   `e2e-gate`). A tarefa precisa ter concluído e ter nota **8,5 ou mais** na última execução da série
   ([`governance/usabilidade-historico.json`](../../../governance/usabilidade-historico.json)).
   Número de cliques escrito na frase não pode ser menor que o medido. Frase sem tarefa, ou com
   tarefa abaixo do piso, vai para a §5. Quem confere é a máquina:
   `node scripts/governance/usabilidade-historico.mjs --promessas memory/requisitos/Cms/TEXTOS-DE-VENDA.md`.
   Conta como promessa: cada linha da tabela da §1, cada item das listas "Capacidades que o texto
   pode citar" e cada parte (separada por ` · `) das linhas "Benefícios". A mensagem de WhatsApp e a
   proposta só usam o que essas linhas já prometem.

**Porte**, igual ao de [FLUXOS-POR-TIPO-E-PORTE §1](../Sells/FLUXOS-POR-TIPO-E-PORTE.md):

| Porte neste texto | Pessoas usando o sistema | Inclui |
|---|---|---|
| **Micro** | 1 a 3 | MEI e o dono que faz quase tudo sozinho |
| **Pequena** | 4 a 10 | funções separadas, mas acumuladas |
| **Média** | 11 a 25 | setores com líder, produção planejada |

A Grande (26+) não tem texto próprio: a venda é consultiva e a proposta é escrita caso a caso.

## 1. Base comum — vale para qualquer tipo

Frases que entram em todos os blocos. Cada bloco da §3 escolhe as que cabem. A nota é a da última
execução da série; ela muda sozinha quando a tarefa é medida de novo, o texto não.

| Frase | Fonte |
|---|---|
| Acha quem está devendo e dá baixa no recebimento em 2 cliques. [T2] | Financeiro/Unificado · UC-F02 |
| Cadastra cliente novo com CPF e o endereço preenchido pelo CEP. [T5] | Cliente/Index (drawer "Novo cliente") |
| Acha uma venda já feita e reimprime o recibo em 3 cliques. [T6] | Sells/Index |
| Orçamento por m²: o preço sai pela medida, com o material e o acabamento do seu catálogo. [T8] | destaque da página inicial |
| Aprovação pelo link: o cliente abre o link no celular e aprova, sem senha. [T7] | destaque da página inicial |
| Ordem de serviço por etapas: da arte à instalação, um clique por etapa. [T11] | destaque da página inicial |
| Agenda de instalação: marque o instalador e abra a instalação pela ordem de serviço. [T12] | destaque da página inicial |
| Venda de balcão: vários itens, desconto e pagamento em dinheiro e cartão na mesma venda. [T1] | destaque da página inicial |
| Compras: lance a compra de material já recebida, com filial e fornecedor. [T13] | destaque da página inicial |
| Contas a receber: veja quem está devendo e dê baixa em 2 cliques. [T2] | destaque da página inicial |
| Jana, sua funcionária virtual: ela traz as decisões do dia; você aprova ou recusa. [T18] | destaque da página inicial |

As outras frases da base (nota fiscal, duas notas, WhatsApp, Jana, dados separados, permissão)
estão na §5 até ganharem tarefa.

## 2. O que muda entre os portes

O mesmo produto é vendido com uma promessa diferente. A regra vem de
[FLUXOS-POR-TIPO-E-PORTE §2](../Sells/FLUXOS-POR-TIPO-E-PORTE.md#2-o-que-muda-com-o-porte-vale-para-todos-os-tipos).

| | Micro | Pequena | Média |
|---|---|---|---|
| **Dor que o texto nomeia** | "faço tudo sozinho e esqueço coisa" | "cada um anota num lugar e o pedido se perde" | "não sei o que está parado nem quanto custou de verdade" |
| **Promessa** | o sistema lembra por você e não te trava | todo mundo vê o mesmo pedido, do orçamento à entrega | cada setor vê sua fila; o dono vê o todo |
| **Tom** | conversa, você, frase curta | conversa, você e sua equipe | objetivo, setores, controle |
| **Aviso ao cliente** | botão que abre o seu WhatsApp com a mensagem pronta | o aviso que o ramo já tem (ver o bloco do ramo) | o mesmo, mais o link para o cliente aprovar, onde o ramo tem |
| **Chamada (CTA)** | "Me chama no WhatsApp" | "Agende uma demonstração de 30 minutos" | "Vamos mapear o seu fluxo" |
| **Tamanho da proposta** | 1 página | 2 páginas | proposta com levantamento do fluxo |

## 3. Blocos por tipo de empresa

Cada bloco tem: **site** (título, subtítulo, 3 benefícios, chamada), **WhatsApp** (até 5 linhas,
primeira mensagem) e **proposta** (problema → como resolve → o que está incluído → próximo passo).
O `[nome]` é do vendedor; nenhum dado de cliente entra no texto.

Hoje só os blocos **Micro** têm promessa medida. Os blocos Pequena e Média, já escritos, esperam na
§5 até existir tarefa para o que eles prometem (equipe, várias lojas, quadro de produção, PCP).

### 3.1 Loja de vestuário e moda

Fonte: [Vestuario/BRIEFING](../Vestuario/BRIEFING.md) (em produção há mais de 2 anos).

**Capacidades que o texto pode citar:**
- venda de balcão com vários itens, desconto no pedido e pagamento misto (dinheiro e cartão), em 7 cliques [T1]
- acha uma venda já feita e reimprime o recibo [T6]
- cadastra cliente com CPF e endereço pelo CEP [T5]
- acha quem está devendo e dá baixa no recebimento [T2]

#### Micro (dona da loja, 1 a 3 pessoas)

**Site**
- **Título:** Sua loja de roupa organizada, do balcão ao financeiro.
- **Subtítulo:** Vende, recebe e acha qualquer venda sem caderno nem planilha.
- **Benefícios:** Venda com desconto e pagamento misto em 7 cliques [T1] · Reimprime o recibo de uma venda antiga na hora [T6] · Vê quem está devendo e dá baixa em 2 cliques [T2]
- **Chamada:** Me chama no WhatsApp.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Fazemos sistema para loja de roupa: venda de balcão com
> desconto e pagamento em dinheiro e cartão juntos, recibo reimpresso na hora e o fiado em dia.
> Já roda numa loja de vestuário há mais de 2 anos. Posso te mostrar em 15 minutos pelo celular?

**Proposta (1 página)**
- **O problema:** a venda é rápida, mas o controle fica para depois — recibo perdido, fiado anotado no caderno.
- **Como resolve:** a venda de balcão aceita desconto e pagamento misto; qualquer venda é achada e reimpressa; o fiado aparece numa lista e baixa com um clique.
- **Incluído:** venda de balcão, cadastro de clientes, contas a receber.
- **Próximo passo:** você faz uma venda de teste com 3 peças suas.

### 3.2 Comunicação visual (lona, adesivo, banner, fachada)

Fonte: [ComunicacaoVisual/BRIEFING](../ComunicacaoVisual/BRIEFING.md) (estado **parcial**, sem
cliente piloto registrado). Por isso o texto **não** diz "já usado por gráficas".

**Capacidades que o texto pode citar:**
- orçamento por m² com o link para o cliente aprovar pelo celular, em 6 cliques [T4]
- cadastra cliente com CPF e endereço pelo CEP [T5]
- acha quem está devendo e dá baixa no recebimento [T2]

#### Micro (balcão, 1 a 3 pessoas) — modelo "Balcão enxuto" da ADR 0435

**Site**
- **Título:** Orçamento de lona e adesivo pelo m², com aprovação do cliente pelo celular.
- **Subtítulo:** O preço sai pela medida e o cliente aprova pelo link, sem você ligar.
- **Benefícios:** Orçamento por m² com link de aprovação em 6 cliques [T4] · Cliente novo cadastrado com o endereço pelo CEP [T5] · Vê quem está devendo e dá baixa em 2 cliques [T2]
- **Chamada:** Me chama no WhatsApp.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Fizemos um orçamento por m² para comunicação visual: o preço
> sai pela medida e o cliente aprova pelo link no celular. Quer que eu faça um orçamento seu de
> exemplo?

**Proposta (1 página)**
- **O problema:** o orçamento é feito na calculadora e o cliente demora a responder.
- **Como resolve:** orçamento por m² com as suas regras de preço e link para o cliente aprovar.
- **Incluído:** orçamento por m² com link de aprovação, cadastro de clientes, contas a receber.
- **Próximo passo:** montamos o seu catálogo de materiais e refazemos 3 orçamentos reais seus.

### 3.3 Oficina mecânica

Fonte: [OficinaAuto/BRIEFING](../OficinaAuto/BRIEFING.md) (piloto em produção, mecânica pesada).

**Bloco suspenso.** A tarefa da oficina (T3 — abrir OS de caminhão, lançar peça e serviço, avançar
etapa) tem nota abaixo do piso de 8,5: a OS não deixa cadastrar o veículo ali mesmo, o valor recusa
vírgula e a etapa só avança voltando ao quadro ([USABILIDADE-POR-TAREFA §5](../_DesignSystem/USABILIDADE-POR-TAREFA.md)).
O texto já escrito para a oficina está na §5 e volta para cá quando a T3 passar do piso.

### 3.4 Jana, a funcionária virtual (vale para os dois ramos)

Fonte: [Jana/BRIEFING](../Jana/BRIEFING.md) e as tarefas T16 (dono no celular) e T18 (dono no computador).
Pedido do [W] em 2026-12-22. "Funcionária virtual" é como ela é apresentada; o texto não diz que ela
substitui pessoa nem que trabalha sem supervisão. Não dizemos quantas empresas usam.

**Capacidades que o texto pode citar:**
- resumo da manhã no celular, com as decisões do dia [T16]
- lembrete de cobrança preparado, que espera o sim do dono [T16]
- desfazer dentro do prazo, logo depois de aprovar [T16]
- recusar uma sugestão dizendo o motivo [T18]

**Site** (página `/c/page/Jana` e seção da página inicial)
- **Título:** A funcionária virtual que traz as decisões do dia para você.
- **Subtítulo:** A Jana olha as contas e deixa o trabalho pronto. Quem decide é você.
- **Benefícios:** Resumo da manhã no celular, com as decisões do dia [T16] · Lembrete de cobrança pronto, esperando o seu sim [T16] · Mudou de ideia? Dá para desfazer [T16] · Você também diz não, com o motivo [T18]
- **Aviso:** O envio de mensagens aos seus clientes começa desligado. Você liga quando quiser.
- **Chamada:** Quero ver a Jana trabalhando.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Nosso sistema vem com a Jana, uma funcionária virtual: de manhã
> ela mostra no celular as decisões do dia e deixa o lembrete de cobrança pronto. Você só diz sim
> ou não. Posso te mostrar em 15 minutos?

## 4. Texto institucional curto (rodapé do site, assinatura de e-mail)

> **oimpresso** — sistema de gestão para pequenas e médias empresas, com módulos próprios para
> loja de roupa, comunicação visual e oficina. Venda, estoque, financeiro e nota fiscal num lugar só.

Fonte: [why-oimpresso](../../why-oimpresso.md) e ADR 0121 (núcleo comum + módulos por ramo).

## 5. Ainda NÃO prometer

Duas razões para estar aqui: a capacidade existe mas está **desligada** para os clientes, ou ela
funciona mas **não tem tarefa medida** (ou a tarefa está abaixo do piso). Quando a razão some, a
frase volta para a §1 ou para o bloco do ramo, com a tarefa.

### 5.1 Sem tarefa medida, ou tarefa abaixo do piso

| Frase pronta (sem a tarefa ainda) | Ramo | O que falta |
|---|---|---|
| Emite NF-e e NFC-e no mesmo sistema da venda, com contingência quando a SEFAZ cai. | todos | tarefa nova |
| Venda com produto e serviço sai em duas notas, NF-e da mercadoria e NFS-e do serviço, num botão. | todos | tarefa nova |
| Atendimento do WhatsApp da empresa numa caixa só, com a equipe respondendo junto. | todos | tarefa nova |
| Pergunte ao sistema "quanto vendi esta semana?" e a assistente Jana responde com os seus números. | todos | tarefa nova |
| Os dados da sua empresa ficam separados dos de qualquer outra; cada pessoa vê o que a função dela permite. | todos | não é tarefa de usabilidade; vira prova por teste de isolamento, não por esta régua |
| Peça com grade de tamanho e cor; estoque por grade e por loja. | vestuário | tarefa nova |
| Etiqueta com tamanho, cor e coleção, com o código que o caixa bipa. | vestuário | tarefa nova (a T1 acha o produto pela busca, não pelo leitor) |
| A troca vira crédito do cliente para a próxima compra. | vestuário | tarefa nova |
| Compra sugerida por tamanho pela curva de venda. | vestuário | tarefa nova |
| Venda por vendedora; várias lojas com estoque de cada uma (blocos Pequena e Média). | vestuário | tarefas de porte Pequena e Média |
| Mínimo por peça, perda, emenda e acabamento calculados no orçamento. | comunicação visual | a T4 registra que o ilhós não é item escolhível: o vendedor calcula à parte |
| Aprovado, vira OS sem redigitar; PDF do orçamento. | comunicação visual | tarefa nova |
| Prazo prometido, quadro de produção, agenda de instalação (blocos Pequena e Média). | comunicação visual | tarefas de porte Pequena e Média |
| A OS da oficina pela placa, vistoria com foto, aprovação do cliente por link com PIN, entrega com foto e assinatura, venda e baixa da peça ao concluir, NF-e das peças e NFS-e da mão de obra, laudo A4. | oficina | T3 abaixo do piso (8,5) |

O texto de site, WhatsApp e proposta dos blocos suspensos está no histórico deste arquivo no git
(primeira versão, PR #12284, antes da regra 7); ele volta junto com a frase.

### 5.2 Existe no código, desligado para clientes

| Capacidade | Ramo | Por que não ainda |
|---|---|---|
| Remarcação de preço por coleção, com prévia e volta atrás | Vestuário | setting `remarcacao.enabled` desligado (US-VEST-032) |
| Lembrete de revisão por km e por data | Oficina | `OFICINA_LEMBRETE_REVISAO_ENABLED` desligado |
| Catálogo de peças compatíveis por veículo | Oficina | `OFICINA_CATALOGO_PECAS_ENABLED` desligado |
| OS concluída vira venda e nota | Comunicação visual | `OsViraVenda` atrás de flag; natureza fiscal com o contador (US-COMVIS-006, 008) |
| Custo orçado × real da OS | Comunicação visual | `COMVIS_POS_CALCULO_ENABLED` desligado, sem tela (US-COMVIS-005) |
| Aprovação de arte pela OS da comunicação visual | Comunicação visual | planejada (US-COMVIS-NEW-004) |
| Campanha, bot com menu e régua de aniversário no WhatsApp | todos | flags desligadas (US-WA-322, 324, 326) |
| Cobrança por WhatsApp com link de pagamento | todos | régua só por e-mail hoje (US-FIN-071/033) |

## 6. Ramos sem texto (falta fonte)

Comércio geral, gráfica offset, assistência técnica e fabricação sob receita aparecem em
[FLUXOS-POR-TIPO-E-PORTE §1](../Sells/FLUXOS-POR-TIPO-E-PORTE.md) mas não têm módulo próprio
nem cliente. Para eles vale só a base comum da §1, sem bloco próprio, até o [W] decidir
vender para esse ramo.

## Histórico

- 2026-12-11 — criado a pedido do [W] (estrutura aprovada no mesmo dia). Padrões adotados sem
  resposta específica dele: MEI conta como Micro; nenhum cliente pelo nome; só os ramos com módulo
  próprio têm bloco.
- 2026-12-11 — cada promessa passa a citar a tarefa de usabilidade que a prova (regra 7). O que não
  tem tarefa, ou tem tarefa abaixo do piso de 8,5 (a T3 da oficina), foi para a §5.
