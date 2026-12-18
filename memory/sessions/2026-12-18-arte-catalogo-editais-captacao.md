---
date: "2026-12-18"
topic: "Estado da arte: trazer editais de fora para o Captação"
tipo: estado-da-arte
modulo: Captacao
related_adrs: ["0452-captacao-projetos-de-captacao-de-recursos", "0457-plataforma-dor-cronica-associacao-associado-integracoes"]
---

# Estado da arte — trazer editais de fora para o Captação

Pedido do [W] (2026-12-18): saber se dá para colocar no sistema as páginas de editais para ONGs e
OSCs, como as do Alt Editais (`alteditais.com.br/segmentos/ongs-e-oscs`). Pesquisa web e sondas em
APIs públicas. Nenhum código foi alterado.

## TL;DR

- Copiar o Alt Editais não dá: é pago, sem API, e os termos protegem a curadoria.
- As APIs oficiais testadas (Mapa da Cultura, PNCP, Transferegov) devolvem quase só teste, chamada
  pessoal ou compra pública; os fundos de SC só publicam PDF.
- Decisão do [W]: **robô com a Jana** lendo uma lista de páginas oficiais todo dia, com aprovação
  humana antes de publicar no catálogo comum ([ADR 0504](../decisions/0504-captacao-catalogo-comum-de-editais.md)).

## 1. O que o Captação tem hoje

- A tela `/captacao/fontes` ([ADR 0452](../decisions/0452-captacao-projetos-de-captacao-de-recursos.md))
  é um cadastro **manual e por empresa**: `captacao_fontes` guarda tipo, nome, órgão, número do edital,
  `inscricao_ate`, observação e ativa. O prazo que vence em até 15 dias aparece em destaque.
- Faltam campos para um edital vindo de fora: link oficial, área temática, abrangência (UF ou
  município), valor máximo, origem e identificador externo para não duplicar.
- Antes desta sessão não havia pesquisa sobre importar editais. O Prosas só aparece como referência
  numa linha da [ADR 0457](../decisions/0457-plataforma-dor-cronica-associacao-associado-integracoes.md).

## 2. Agregadores (quem já faz isso)

| Agregador | O que é | Como acessar | Dá para integrar? |
|---|---|---|---|
| **Alt Editais** | Empresa privada do Rio de Janeiro. Em 17/12/2026 listava 424 editais abertos (289 no segmento ONGs/OSCs), atualizados a cada 24h, e oferece um assistente de IA (Lupi) que escreve propostas | Plano grátis limitado (10 editais novos a cada 30 dias) e plano pago mensal ou anual | **Não.** Não tem API, exportação nem RSS; só alerta por e-mail. Os termos protegem a "curadoria editorial própria" e não autorizam reutilizar o conteúdo |
| **Prosas** | Plataforma onde órgãos (ex.: Fundação Palmares) e empresas **publicam** editais e recebem inscrições. Mais de 6 mil editais em 5 anos (dado de 2019). O Mapa das OSC (Ipea) aponta para ele | Grátis para a OSC | Nenhuma API pública encontrada. Seria preciso falar com a empresa |
| **Mapa das OSC (Ipea)** | Página de editais em parceria com o Prosas. Os dados abertos são sobre as OSCs, não sobre os editais | Grátis | Não para editais |
| ABCR, Capta, Rede Filantropia, Idealist | Listas e boletins de oportunidades | Grátis, em geral | Conteúdo editorial, sem API |

**As fontes que o Alt Editais diz acompanhar:** Transferegov, PNCP, Diário Oficial da União, BNDES,
Itaú Social, Petrobras, Caixa, Banco do Brasil, Sebrae, CNPq, Finep e Fundação Lemann, além de
secretarias municipais. Ou seja, quase tudo vem de fonte pública ou de site de financiador: o valor
dele é a **curadoria**, não o acesso exclusivo.

## 3. Fontes oficiais testadas em 2026-12-18

| Fonte | Sonda | Serve para |
|---|---|---|
| **Mapa da Cultura (MinC)** `mapa.cultura.gov.br/api/opportunity/find` | **HTTP 200 sem login.** Devolve nome, descrição e início/fim das inscrições | Editais de **cultura**. A lista mistura oportunidades criadas por qualquer agente, então é preciso filtrar as oficiais. Outros estados e municípios usam o mesmo software (Mapas Culturais), com a mesma API |
| **PNCP** `pncp.gov.br/api/consulta/v1/contratacoes/proposta` | **HTTP 200 sem login.** Com o filtro de modalidade testado, deu 500 | É o portal de **compras** da Lei 14.133 (credenciamento, chamamento de compra). Para ONG gera muito ruído e exige filtro por palavra-chave |
| **Transferegov** `api.transferegov.gestao.gov.br` | **HTTP 200** nos módulos `transferenciasespeciais`, `ted` e `fundoafundo`. **404** em `discricionarias` e `convenios` | Serve à tela **Emendas** (acompanhar emenda especial e repasse fundo a fundo). Os **programas abertos para proposta de OSC** (chamamento MROSC) só aparecem na consulta do portal, sem API encontrada. O antigo arquivo `siconv_programa.csv.zip` responde 404 |
| **Santa Catarina** (FEAS, FIA, conselhos, Fapesc, prefeituras) | Sem API | PDFs espalhados em sites de secretarias e conselhos. Só por acompanhamento manual ou leitura de página |

## 4. O que isso quer dizer para o produto

1. **Copiar o Alt Editais não é caminho.** É produto pago, não tem API, e os termos protegem a
   curadoria. Raspar o site exigiria parceria por escrito. O que é possível sem risco: link de
   indicação, ou proposta de parceria com eles ou com o Prosas.
2. **As fontes oficiais existem, mas cobrem pedaços.** Só cultura (Mapa da Cultura) tem API limpa de
   edital. Os chamamentos federais para OSC não têm API. Fundos estaduais e municipais de SC, que são
   o que a Uniafibro e as associações mais usam (ver o [calendário AREFI](2026-11-17-arefi-calendario-captacao-2027.md)),
   não têm nenhuma.
3. **O gargalo é curadoria, não código.** Para o cliente atual, um catálogo alimentado por uma pessoa
   (leitura de fontes + Jana resumindo o PDF do edital) cobre mais do que qualquer integração.

## 5. Proposta (para decisão do [W])

> Formalizada na [ADR 0504](../decisions/0504-captacao-catalogo-comum-de-editais.md) (proposta).
>
> **Atualização no mesmo dia:** medido a fundo, o Mapa da Cultura (79 abertas, 19 edital/concurso,
> a maioria teste) e o PNCP (11.594 abertas, quase tudo credenciamento de compra) não servem para
> importação direta. O [W] escolheu o **robô com a Jana**: lista de páginas oficiais lidas todo dia,
> Jana extraindo os editais e uma pessoa aprovando antes de publicar (ADR 0504 D4).

- **Catálogo comum de editais**, mantido pela plataforma e visível a todas as empresas com o módulo.
  É dado público de referência, sem `business_id`, como catálogo de NCM. Isso exige ADR, porque foge
  da regra de que tabela de negócio tem `business_id` ([ADR 0093](../decisions/0093-multi-tenant-isolation-tier-0.md)).
  A escolha da empresa continua isolada: botão **"Trazer para minhas fontes"** copia o edital para
  `captacao_fontes` dela.
- **Campos novos:** link oficial, área, abrangência (UF e município), valor máximo, origem e id externo.
- **Entrada, em ordem:** (a) cadastro manual pela equipe, com a Jana lendo o PDF e preenchendo os
  campos; (b) importação automática do Mapa da Cultura (federal e mapas estaduais); (c) PNCP com
  filtro por palavra-chave, só se (a) e (b) mostrarem uso.
- **Alerta:** edital novo da área e região da entidade, e prazo perto do fim (o destaque de 15 dias
  já existe na tela Fontes).
- Sempre com o aviso "confira no edital oficial", como fazem o Alt Editais e o Mapa das OSC.

## Fontes

- Alt Editais, lido em 2026-12-18: [segmento ONGs e OSCs](https://alteditais.com.br/segmentos/ongs-e-oscs) · [página inicial](https://alteditais.com.br/) · [planos](https://alteditais.com.br/planos) · [termos de uso](https://alteditais.com.br/termos-de-uso) (versão 2026-05-24)
- [Mapa das OSC — editais](https://mapaosc.ipea.gov.br/editais) · [Perguntas frequentes](https://mapaosc.ipea.gov.br/perguntas-frequentes)
- [Relatório Prosas (2019)](https://mapaosc.ipea.gov.br/arquivos/posts/5601-prosascompac.pdf) · [Palmares: como criar conta na Prosas](https://www.gov.br/palmares/pt-br/acesso-a-informacao/Como_criar_uma_conta_na_Prosas__1_.pdf/@@download/file)
- [Idealist: como encontrar editais](https://www.idealist.org/pt/central-captacao/como-encontrar-editais-para-captar-recursos-em-sua-ong)
- [PNCP — documentação da API de consultas (Swagger)](https://pncp.gov.br/api/consulta/swagger-ui/index.html) · [Manuais do PNCP](https://www.gov.br/pncp/pt-br/central-de-conteudo/manuais) · [PNCP perguntas e respostas](https://www.gov.br/pncp/pt-br/pncp/perguntas-e-respostas)
- [Transferegov — API módulo TED](https://www.gov.br/transferegov/pt-br/ferramentas-gestao/dados-abertos/api-modulo-ted) · [Consultar dados do Transferegov](https://www.gov.br/pt-br/servicos/consultar-dados-da-plataforma-mais-brasil)
- [Mapa da Cultura — cadastrar oportunidade](https://www.gov.br/pt-br/servicos/cadastrar-oportunidade-na-plataforma-mapa-da-cultura)
