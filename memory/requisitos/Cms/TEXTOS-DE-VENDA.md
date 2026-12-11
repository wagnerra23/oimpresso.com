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

**Porte**, igual ao de [FLUXOS-POR-TIPO-E-PORTE §1](../Sells/FLUXOS-POR-TIPO-E-PORTE.md):

| Porte neste texto | Pessoas usando o sistema | Inclui |
|---|---|---|
| **Micro** | 1 a 3 | MEI e o dono que faz quase tudo sozinho |
| **Pequena** | 4 a 10 | funções separadas, mas acumuladas |
| **Média** | 11 a 25 | setores com líder, produção planejada |

A Grande (26+) não tem texto próprio: a venda é consultiva e a proposta é escrita caso a caso.

## 1. Base comum — vale para qualquer tipo

Frases que entram em todos os blocos. Cada bloco da §3 escolhe as que cabem.

| Frase | Fonte |
|---|---|
| Emite NF-e e NFC-e no mesmo sistema da venda, com contingência quando a SEFAZ cai. | [NfeBrasil/BRIEFING](../NfeBrasil/BRIEFING.md) Capacidades |
| Venda com produto e serviço sai em duas notas, NF-e da mercadoria e NFS-e do serviço, num botão. | US-NFE-069 · UC-FLX-27 |
| Contas a receber e a pagar numa tela só, com boleto bancário e conciliação do extrato. | [Financeiro/BRIEFING](../Financeiro/BRIEFING.md) Capacidades |
| Atendimento do WhatsApp da empresa numa caixa só, com a equipe respondendo junto. | [Whatsapp/BRIEFING](../Whatsapp/BRIEFING.md) Capacidades |
| Pergunte ao sistema "quanto vendi esta semana?" e a assistente Jana responde com os seus números. | [why-oimpresso](../../why-oimpresso.md) §Cliente principal Jana · [Jana/BRIEFING](../Jana/BRIEFING.md) |
| Os dados da sua empresa ficam separados dos de qualquer outra, por regra do sistema. | ADR 0093 |
| Quem é cada pessoa da equipe define o que ela vê e faz (permissão por função). | proibicoes §Multi-tenant, Camada 3 |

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

### 3.1 Loja de vestuário e moda

Fonte: [Vestuario/BRIEFING](../Vestuario/BRIEFING.md) (em produção há mais de 2 anos).

**Capacidades que o texto pode citar:**
- peça com grade de tamanho e cor, venda no balcão com leitor de código de barras (US-VEST-001, 002);
- estoque por grade e por loja (US-VEST-005);
- etiqueta térmica com tamanho, cor e coleção, com o código que o caixa bipa (US-VEST-020, #10640);
- devolução vira crédito do cliente para a próxima compra (US-VEST-021, vale-troca no núcleo);
- sugestão de compra por tamanho pela curva de venda, na nova compra (US-VEST-031, #10660);
- histórico de vendas por cliente, período e vendedor (US-VEST-004).

#### Micro (dona da loja, 1 a 3 pessoas)

**Site**
- **Título:** Sua loja de roupa organizada, do balcão ao estoque.
- **Subtítulo:** Vende, troca e repõe sem caderno nem planilha.
- **Benefícios:** Vende bipando a etiqueta, com tamanho e cor certos · A troca vira crédito do cliente, sem papelzinho · O estoque mostra o que acabou em cada tamanho.
- **Chamada:** Me chama no WhatsApp.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Fazemos sistema para loja de roupa: venda no balcão com
> leitor, grade de tamanho e cor, troca que vira crédito e nota fiscal. Já roda numa loja de
> vestuário há mais de 2 anos. Posso te mostrar em 15 minutos pelo celular?

**Proposta (1 página)**
- **O problema:** a venda é rápida, mas o controle fica para depois — troca anotada em papel, tamanho que acaba sem ninguém ver.
- **Como resolve:** a peça tem grade de tamanho e cor; a venda é bipando a etiqueta; a troca vira crédito do cliente; o estoque mostra o que falta por tamanho.
- **Incluído:** venda no balcão, estoque por grade, etiqueta, troca com crédito, contas a receber e a pagar, nota fiscal.
- **Próximo passo:** cadastramos juntos 10 peças suas e você faz uma venda de teste.

#### Pequena (loja com vendedoras, 4 a 10 pessoas)

**Site**
- **Título:** Cada vendedora vende, você enxerga a loja inteira.
- **Subtítulo:** Venda por vendedora, estoque por grade e compra pela curva do que sai.
- **Benefícios:** Histórico de venda por vendedora e por cliente · Compra sugerida por tamanho, pela curva de venda · Troca com crédito e controle de quem fez.
- **Chamada:** Agende uma demonstração de 30 minutos.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para loja com equipe, o sistema mostra a venda de cada
> vendedora, o estoque por tamanho e sugere a compra pela curva do que mais sai. Topa ver em
> 30 minutos?

**Proposta (2 páginas)** — a da Micro, mais:
- **Equipe:** cada vendedora com acesso próprio e o que ela pode fazer definido por você.
- **Compra:** a nova compra sugere a quantidade por tamanho pela curva de venda.
- **Próximo passo:** demonstração com as suas peças e uma compra de teste pela curva.

#### Média (mais de uma loja, 11 a 25 pessoas)

**Site**
- **Título:** Várias lojas, um estoque que você entende.
- **Subtítulo:** Estoque por loja e por grade, compra pela curva e financeiro junto.
- **Benefícios:** Estoque de cada loja, por tamanho e cor · Curva de compra só das lojas que cada gerente vê · Financeiro e nota fiscal no mesmo sistema da venda.
- **Chamada:** Vamos mapear o seu fluxo.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para rede de lojas de roupa, o estoque fica por loja e por
> grade, a compra sai pela curva de venda e o financeiro está junto. Posso marcar uma conversa
> para entender como vocês trabalham hoje?

**Proposta** — levantamento do fluxo das lojas (quem compra, quem transfere, quem fecha caixa) antes do texto final; base: a da Pequena, mais estoque por loja.

### 3.2 Comunicação visual (lona, adesivo, banner, fachada)

Fonte: [ComunicacaoVisual/BRIEFING](../ComunicacaoVisual/BRIEFING.md) (estado **parcial**, sem
cliente piloto registrado). Por isso o texto **não** diz "já usado por gráficas"; vende o que o
orçamento e a OS fazem hoje.

**Capacidades que o texto pode citar:**
- orçamento por m² com mínimo por peça, perda, emenda e acabamentos calculados (#9852);
- orçamento em PDF para o cliente (#12262);
- "Enviar no WhatsApp": o cliente recebe um link e aprova ou pede ajuste pelo celular (US-COMVIS-023);
- aprovado, vira OS com itens e arquivos, sem redigitar (US-COMVIS-020);
- prazo prometido vai do orçamento para a OS, e a lista mostra as atrasadas (UC-CVPRZ-01..05);
- OS no quadro de produção, com apontamento por QR (US-COMVIS-003, ADR 0431) — exige o módulo Produção ligado;
- agenda da instalação por equipe e veículo, sem conflito, com aviso ao cliente no WhatsApp (US-COMVIS-007, #9723).

#### Micro (balcão, 1 a 3 pessoas) — modelo "Balcão enxuto" da ADR 0435

**Site**
- **Título:** Orçamento de lona e adesivo na hora, certo no m².
- **Subtítulo:** Calcula perda, emenda e acabamento, e o cliente aprova pelo celular.
- **Benefícios:** Preço por m² com mínimo por peça e acabamento · O cliente aprova pelo link, sem você ligar · Aprovou, vira OS sem digitar de novo.
- **Chamada:** Me chama no WhatsApp.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Fizemos um orçamento por m² para comunicação visual: calcula
> perda, emenda e acabamento, manda para o cliente aprovar pelo celular e vira OS sem redigitar.
> Quer que eu faça um orçamento seu de exemplo?

**Proposta (1 página)**
- **O problema:** o orçamento é feito na calculadora, o cliente demora a responder e o pedido é digitado de novo na produção.
- **Como resolve:** orçamento por m² com as suas regras de preço; link para o cliente aprovar; OS criada do orçamento aprovado.
- **Incluído:** orçamento por m², PDF e link de aprovação, OS, contas a receber, nota fiscal.
- **Próximo passo:** montamos o seu catálogo de materiais e refazemos 3 orçamentos reais seus.

#### Pequena (produção por OS e instalação própria, 4 a 10 pessoas) — modelo "Comunicação visual · pequena"

**Site**
- **Título:** Do orçamento à instalação, todo mundo vendo o mesmo pedido.
- **Subtítulo:** OS com prazo, quadro de produção e agenda da equipe de instalação.
- **Benefícios:** Prazo prometido vai do orçamento para a OS · Quadro de produção com as OS de cada etapa · Agenda de instalação por equipe, sem marcar duas obras no mesmo horário.
- **Chamada:** Agende uma demonstração de 30 minutos.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para comunicação visual com produção e instalação: o
> orçamento vira OS com prazo, a OS aparece no quadro da produção e a instalação é agendada por
> equipe, com aviso ao cliente no WhatsApp. Posso te mostrar?

**Proposta (2 páginas)** — a da Micro, mais:
- **Produção:** quadro de OS por etapa e lista das atrasadas pelo prazo prometido.
- **Instalação:** agenda por equipe e veículo, aviso automático ao cliente ao agendar.
- **Próximo passo:** demonstração com uma OS real sua, do orçamento à agenda de instalação.

#### Média (vários setores e turnos, 11 a 25 pessoas) — modelo "Comunicação visual · média com PCP"

**Site**
- **Título:** Cada setor com sua fila, o PCP decidindo o que entra na máquina.
- **Subtítulo:** Quadro de produção, apontamento por QR e agenda de instalação.
- **Benefícios:** OS entra no quadro com o roteiro da empresa · Operador aponta a etapa pelo QR · Instalação com equipe, veículo e aviso ao cliente.
- **Chamada:** Vamos mapear o seu fluxo.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para gráfica de comunicação visual com vários setores: a OS
> nasce do orçamento aprovado, entra no quadro com o roteiro da empresa e o operador aponta pelo
> QR. Posso marcar uma conversa para entender o seu fluxo?

**Proposta** — com levantamento do roteiro de produção (setores, máquinas, instalação) antes do texto final.

### 3.3 Oficina mecânica

Fonte: [OficinaAuto/BRIEFING](../OficinaAuto/BRIEFING.md) (piloto em produção, mecânica pesada).

**Capacidades que o texto pode citar:**
- cadastro do veículo pela placa Mercosul, com consulta da placa (UC-OVE-04);
- OS no quadro, da recepção à entrega;
- vistoria digital com foto por item; o item reprovado vira linha do orçamento (`DviInspectionController@toOrcamento`);
- o cliente aprova a OS por link com PIN (US-OFICINA-014);
- entrega com foto do serviço e, se a oficina quiser, assinatura do cliente (#9660, #9711);
- concluiu o serviço, a venda é criada e a peça sai do estoque (D1, 2026-12-07);
- nota separada: NF-e das peças e NFS-e da mão de obra (US-NFE-069);
- laudo da OS em A4 com fotos.

#### Micro (dono mecânico, 1 a 3 pessoas)

**Site**
- **Título:** A OS da sua oficina organizada, da placa à entrega.
- **Subtítulo:** Fotografa, orça, o cliente aprova pelo link e a nota sai separada.
- **Benefícios:** Cadastra o carro pela placa · O cliente aprova o orçamento pelo celular · Peça e mão de obra em notas separadas, num botão.
- **Chamada:** Me chama no WhatsApp.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Temos sistema para oficina: OS pela placa, foto do problema,
> o cliente aprova pelo link no celular e a nota sai separada, peça e mão de obra. Já roda numa
> oficina de veículos pesados. Posso te mostrar em 15 minutos?

**Proposta (1 página)**
- **O problema:** orçamento por telefone, aprovação "de boca" e peça que sai do estoque sem baixa.
- **Como resolve:** OS com foto; o cliente aprova pelo link com PIN; ao concluir, a venda é criada e a peça baixa do estoque.
- **Incluído:** OS e veículos, aprovação por link, estoque de peças, contas a receber, NF-e e NFS-e.
- **Próximo passo:** abrimos juntos uma OS de um carro que está na sua oficina hoje.

#### Pequena (recepção e mecânicos, 4 a 10 pessoas)

**Site**
- **Título:** Recepção, mecânico e caixa vendo a mesma OS.
- **Subtítulo:** Quadro de OS, vistoria com foto e entrega com prova.
- **Benefícios:** Quadro mostra cada carro na etapa em que está · Vistoria com foto por item vira orçamento · Entrega com foto e assinatura do cliente.
- **Chamada:** Agende uma demonstração de 30 minutos.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para oficina com equipe: quadro de OS, vistoria com foto que
> vira orçamento, aprovação do cliente pelo link e entrega com foto e assinatura. Topa ver em
> 30 minutos?

**Proposta (2 páginas)** — a da Micro, mais:
- **Equipe:** recepção abre e entrega, mecânico faz a vistoria, cada um com seu acesso.
- **Prova da entrega:** foto do serviço obrigatória e assinatura do cliente, se a oficina ligar.
- **Próximo passo:** demonstração com a sua recepção e um mecânico.

#### Média (oficina com setores, 11 a 25 pessoas)

**Site**
- **Título:** Oficina com vários boxes, nenhuma OS esquecida.
- **Subtítulo:** Quadro por etapa, laudo com fotos e financeiro junto.
- **Benefícios:** Cada etapa com a sua fila no quadro · Laudo em A4 com fotos para o cliente · Venda, estoque e notas saem da OS concluída.
- **Chamada:** Vamos mapear o seu fluxo.

**WhatsApp**
> Oi, aqui é [nome], do oimpresso. Para oficina de porte médio: quadro de OS por etapa, laudo com
> fotos, e a OS concluída já gera a venda, a baixa da peça e as notas. Posso marcar uma conversa
> para entender o seu fluxo?

**Proposta** — com levantamento das etapas da oficina antes do texto final.

## 4. Texto institucional curto (rodapé do site, assinatura de e-mail)

> **oimpresso** — sistema de gestão para pequenas e médias empresas, com módulos próprios para
> loja de roupa, comunicação visual e oficina. Venda, estoque, financeiro e nota fiscal num lugar só.

Fonte: [why-oimpresso](../../why-oimpresso.md) e ADR 0121 (núcleo comum + módulos por ramo).

## 5. Ainda NÃO prometer (existe no código, desligado para clientes)

Quando uma destas for ligada, ela sai daqui e entra no bloco do seu ramo, com a fonte.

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
