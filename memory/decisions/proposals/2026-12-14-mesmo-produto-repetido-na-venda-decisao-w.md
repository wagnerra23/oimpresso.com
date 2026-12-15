---
title: "Migração do Delphi: o mesmo produto repetido na venda e o item de produto que não existe mais"
status: aceito
decidido: "2026-12-15 — [W] respondeu 1A e 2A (confirmado por [M] na conversa)"
date: "2026-12-14"
owners: [W]
proposed_by: Claude Code, a pedido de [M]
parent_module: Sells
related_adrs: [203, 448]
---

# O mesmo produto duas vezes na venda, e o item sem produto

> **Decidido em 2026-12-15: 1A e 2A.** O [W] respondeu "sim" às duas recomendações, e a [M] confirmou
> que a resposta é dele. O mesmo produto pode repetir na venda, com uma trava que barra só item do Delphi
> importado em dobro. O item cujo produto não existe mais fica numa tabela de histórico só de texto.
> O PR do banco troca a trava, corrige a reserva de estoque e cria a tabela. O PR do importador vem depois.

São duas decisões. Na proposta, nada foi alterado no sistema: aquele PR trazia só um teste e este documento.

| | Pergunta | Recomendação |
|---|---|---|
| **1** | A venda pode ter o mesmo produto em mais de uma linha? | **Sim.** Trocar a trava atual por uma que barra só item importado em dobro |
| **2** | Onde guardar o item cujo produto não existe mais? | **Numa tabela de histórico só de texto**, fora dos itens normais |

---

## Decisão 1: o mesmo produto em duas medidas

### A situação

O banco tem uma trava que não deixa o mesmo produto aparecer duas vezes na mesma venda. Em gráfica isso
é comum.

**Exemplo fictício.** O cliente pede a mesma Lona 440g em dois tamanhos:

| Item | Peças | Medida | Área |
|---|---:|---|---:|
| Lona 440g | 2 | 1,20 × 0,80 m | 1,92 m² |
| Lona 440g | 1 | 3,00 × 1,00 m | 3,00 m² |

A tela de Venda V3 monta as duas linhas.

**O teste** tenta gravar essa venda e espera que ela seja **recusada inteira**, com a mensagem genérica de
erro. Se a checagem `Pest (Sells · MySQL)` passar, é isso que acontece hoje. O resultado medido fica na
descrição do PR.

### O que isso causa

- **Na migração:** no backup do piloto, 215 de 2.357 vendas desde 2026-09-01 têm produto repetido. O
  importador pula a linha repetida e segue. Ficariam de fora **20.112 de 125.966 itens**, sem erro. O número
  de pulados só aparece no arquivo de auditoria, não no relatório final.
- **No dia a dia:** confirmada a recusa, quem vende na tela nova também não consegue gravar, nem como orçamento.

### Por que a trava existe

Ela nasceu na migração do primeiro cliente do Delphi
([ADR 0203](../0203-legacy-migration-pipeline-firebird-oimpresso-w29.md)), para o importador poder rodar de
novo sem duplicar item. Não é regra de venda. A própria ADR avisa que, se um dia fosse preciso repetir o
produto, a trava teria de sair.

### O que depende dela

| Onde | Hoje | Sem a trava |
|---|---|---|
| Importador de itens de venda | Usa a trava para pular repetido | Precisa reconhecer o item pelo código do Delphi |
| **Reserva de estoque do pedido** | Reserva uma vez por produto | **Reservaria só a primeira medida.** Precisa ser corrigida no mesmo PR |
| Duas gravações da mesma venda ao mesmo tempo | A trava barra a segunda | Poderia duplicar a linha. Precisa de teste |
| OS de Comunicação Visual que vira venda | Soma as peças numa linha só | Continua igual |
| Material usado na Produção | Abre uma baixa por apontamento | Continua igual |
| Transferência de estoque | A tela já impede repetir | Continua igual |
| Nota fiscal, devolução, medidas e OS por item | Usam o número da linha, não o produto | Pela leitura do código, aceitam repetição. Falta testar |

### Opções

| | O que muda | A favor | Contra |
|---|---|---|---|
| **A. Trocar a trava** (recomendada) | O produto pode repetir. A nova trava barra só o mesmo item do Delphi importado duas vezes | Guarda cada medida e mantém a proteção do importador | Exige corrigir a reserva de estoque |
| **B. Manter e somar** | 1,92 + 3,00 viram uma linha de 4,92 m² | Não mexe no banco | Perde as medidas. Com preços diferentes, vira preço médio. A OS sai errada |
| **C. Criar uma variação por medida** | "Lona 440g 1,20 × 0,80" vira um cadastro | Não mexe no banco | Enche o cadastro e divide o estoque da mesma lona |
| **D. Deixar como está** | Nada | Nenhum trabalho | Os 20.112 itens ficam de fora |

### Riscos da opção A

- **Estoque:** a reserva tem de somar as linhas do mesmo produto. Vai com teste e com o antes e depois.
- **Volta difícil:** depois que existir venda com produto repetido, a trava antiga não pode ser recriada
  sem juntar linhas.
- **Vale para todas as empresas**, não só gráficas. As vendas que já existem não mudam.
- **Relatórios:** os que contam linhas passam a contar duas. Os que somam quantidade continuam certos.
  Serão conferidos no PR do banco.

### Plano depois do "sim"

1. **PR do banco:** troca a trava, corrige a reserva de estoque e muda o teste deste PR para esperar a
   venda gravada com as duas linhas.
2. **PR do importador:** reconhece cada item pelo código do Delphi, não pula repetido em silêncio e leva
   as medidas de `VENDA_PRODUTO` (`LARG`, `COMP`, `QTDADEPECA`) para `sell_line_producao`. Hoje ele apaga e
   recria os itens a cada rodada, o que soltaria as medidas da linha. Isso também muda.

A ordem importa: o importador só vai depois do banco.

---

## Decisão 2: item cujo produto não existe mais

### A situação

A regra 5, [já aprovada](2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md), diz: sem troca de
código registrada, o item fica **só como texto** e não criamos produto para ele. Só que o banco obriga
todo item de venda e de compra a ter um produto. Hoje os importadores pulam esses itens.

**Tamanho:** 2.406 itens de compra no cliente A e 5.926 itens de venda no cliente C (o registro de trocas
resolve 291 destes).

**Exemplo fictício.** A venda antiga tem "Placa PS 2mm", código `PS2`, que foi apagado do Delphi. Quem abrir
a venda deve ler: *"PS2 · Placa PS 2mm · 3 un · produto não cadastrado"*, sem link.

### Opções

| | Como fica | A favor | Contra |
|---|---|---|---|
| **A. Tabela de histórico só de texto** (recomendada) | O item fica à parte, ligado à venda ou compra, e aparece no detalhe dela | Cumpre a regra 5. Não mexe em estoque, custo nem relatório | Cada tela precisa mostrar essa lista |
| **B. Permitir item sem produto** | O campo produto deixa de ser obrigatório | Tudo na mesma lista | Muitas telas e relatórios procuram o produto de cada item. Umas esconderiam o item, outras dariam erro |
| **C. Um produto genérico "Não cadastrado"** | Todos apontam para ele | Rápido | Vai contra a regra 5 e distorce relatório por produto. Depende da decisão 1, porque ele se repetiria na venda |

### Riscos da opção A

- **Editar a venda antiga:** a tela de edição recalcula o total e só conhece os itens normais. Para não
  arriscar o valor, a venda ou compra com item em texto não deve permitir mudar os itens.
- **Soma dos itens:** o total da venda vem do Delphi e continua certo. Já o relatório por produto soma menos,
  porque o item em texto não entra nele.
- **Devolução e nota nova** não podem sair de um item em texto.

### Plano depois do "sim"

Um PR cria a tabela, separada por empresa, e mostra o item no detalhe da venda e da compra. Depois, os
importadores de venda e de compra passam a gravar nela em vez de pular.

---

## O que não foi verificado

- Se a trava está em produção igual ao retrato do banco que fica no repositório. Nenhuma migration a cria.
- Todos os relatórios e integrações, um por um. A tabela de dependências veio da leitura do código.

## Para responder

Comente no PR, por exemplo: **"1A e 2A"**. Mergear este PR sem comentar guarda o teste e o documento, mas
**não** autoriza trocar a trava.

---

## Pedido de reabertura da decisão 2 (2026-12-15): opção D, cadastro inativo

A [M] pergunta se dá para trocar a tabela de texto por um **cadastro novo e inativo para cada item**.
A decisão 2A continua valendo até o [W] responder. Nada foi alterado no sistema.

**Exemplo fictício.** A compra antiga tem "Placa PS 2mm", código `PS2`, que foi apagado do Delphi. Na
opção D, a migração cria o produto `PS2 · Placa PS 2mm`, já inativo, e o item da compra aponta para ele.

| | A. Tabela de texto (decidida) | D. Cadastro inativo por item |
|---|---|---|
| Regra 5 ("não criamos produto para código antigo") | Cumpre | **Contraria.** A regra 5 também precisaria mudar |
| Onde o item aparece | Lista à parte. Hoje só o detalhe da venda mostra; a compra ainda não | Na lista normal de itens, nas telas que já existem |
| Busca na venda e na compra nova | Não aparece | Não aparece, porque o produto inativo fica fora da busca |
| Estoque e custo | Não mexe | A compra antiga passa a contar entrada e custo para o produto inativo. Precisa de regra para não mexer |
| Relatório por produto | Não entra | Entra, com o nome do produto inativo |
| Cadastro de produtos | Não muda | Cerca de **1.190 cadastros novos** só nas compras do cliente A (um por código apagado). As vendas do cliente C somam outros |
| Item **sem código** (533 nas compras do cliente A) | Fica com a descrição | Precisa de um código inventado. Isso altera dado do cliente |
| Mesmo produto com outro código | Não junta | 801 itens têm a mesma descrição de um produto ativo. Ficam dois cadastros para a mesma coisa |
| Devolução e nota nova de item antigo | Não pode | Ficaria possível, e precisa de trava |

Contagens medidas numa cópia do banco do cliente A em 2026-12-15; a cópia foi apagada.

### Casos de uso da opção D

Exemplos fictícios. Em todos, a compra continua com o total do Delphi.

**D-1. Produto apagado, sem troca registrada.** A compra antiga tem `PS2 · Placa PS 2mm · 3 un`, e o `PS2`
não existe mais no Delphi. A migração cria o produto `PS2 · Placa PS 2mm`, **inativo**, e o item aponta
para ele. Quem abre a compra vê o item na lista normal, com o selo "inativo".

**D-2. O mesmo código apagado em várias compras.** O `PS2` aparece em 40 compras. A migração cria **um**
cadastro só, e as 40 compras apontam para ele.

**D-3. Item digitado sem código.** A compra tem `Diesel comum · 5 L`, sem código. Para criar o cadastro é
preciso um código. **Falta decidir qual**, porque qualquer código seria inventado por nós.

**D-4. Código trocado, com a troca registrada.** O `LN10` virou `LONA10`. Nada muda: o item liga ao
`LONA10` e nenhum cadastro inativo é criado (igual à regra 5 de hoje).

**D-5. Rodar a migração de novo.** O cadastro inativo do `PS2` já existe. A segunda rodada usa o mesmo,
sem criar outro.

**D-6. Produto cadastrado no Delphi depois.** Entre uma rodada e outra, o cliente cadastra de novo o
`PS2` no Delphi. **Falta decidir** se o cadastro inativo vira o produto ativo ou se os dois convivem.

**D-7. Código de outra empresa.** O `PS2` existe em outra empresa do sistema. A migração ignora o de lá e
cria o inativo só na empresa que está sendo migrada.

**D-8. Vender ou comprar o produto inativo.** O `PS2` inativo não aparece na busca da venda nem da compra
nova. Para usar, alguém precisa reativar o cadastro.

**D-9. Estoque.** A compra antiga **não** soma estoque nem muda o custo do produto inativo. O estoque de
todos os produtos parte do saldo atual do Delphi. Isso precisa de uma trava no importador.

Os testes de cada caso acompanham o PR que fizer a troca, se o [W] escolher D.

### Para responder

Comente no PR: **"mantém 2A"** ou **"troca para D"**. Se for D, um PR muda a regra 5, cria os cadastros
inativos e diz o que fazer com o item sem código e com o estoque. Os casos de uso e os testes vêm junto.
