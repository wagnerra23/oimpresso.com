---
date: "2026-12-20"
topic: "Suporte WhatsApp dos clientes Delphi/WR2 nos últimos 90 dias, para planejar a migração ao oimpresso"
authors: ["W", "C"]
outcomes:
  - "187 conversas do canal Suporte (business 1, canal 11) entre 21/09 e 20/12/2026; 165 são de cliente e 22 ficam de fora"
  - "NF-e segue como o maior tema (38% das conversas de cliente), igual a maio; bug depois de atualização caiu de 17% para 8%"
  - "Instalação e servidor somam 15% das conversas e somem quando o cliente passa para o sistema web"
  - "Só 49 conversas foram ligadas ao cadastro do Delphi (38 clientes), porque o canal não grava o cliente da conversa"
---

# Suporte WhatsApp dos clientes Delphi — 90 dias (21/09 a 20/12/2026)

Leitura feita só com consultas: nada foi gravado no banco nem enviado a cliente. Telefones, CPF/CNPJ,
e-mails, senhas, códigos e links foram tirados do texto antes da análise. Os clientes aparecem como
C01, C02…, numerados pelo volume de mensagens. A tabela que liga o rótulo à empresa ficou fora do repositório.

## Resumo

1. O canal de suporte hoje é o **canal 11 ("Suporte")**. O canal 10 da análise de maio foi apagado de `channels`, mas as 338 conversas dele (todas de 15/05) continuam no banco.
2. No período houve **187 conversas e 17.042 mensagens** (10.348 recebidas, nenhuma nota interna). Delas, **165 são de cliente** (162 de cliente do sistema e 3 de contador pedindo XML) e **22 ficam de fora**: 12 sem assunto claro, 5 internas do time, 4 spam e 1 pessoal.
3. Os temas mudaram pouco desde maio. **NF-e responde por 38%** das conversas de cliente e 34% das mensagens. Bug depois de atualização caiu de 17% para 8%, e boleto de 10% para 7%. O acesso remoto (AnyDesk) apareceu em **59%** das conversas.
4. A primeira resposta sai rápido (mediana de 3,5 min; 75% em até 13 min), mas o assunto leva em mediana **72 h** para fechar. Pela própria conversa, 61% foram resolvidas, 18% em parte e 21% ficaram sem desfecho visível.
5. Para migrar, as maiores exigências são **NF-e completa** (devolução, estorno, CFOP, numeração, XML para o contador) e **relatórios** prontos. Instalação e servidor (15%) somem com o sistema web.

## Como o cliente foi identificado

`customer_memory.external_sources` está vazio nas 344 linhas do business 1, e `conversations.contact_id`
está vazio nas 187 conversas. Por isso o cliente de cada conversa foi procurado de dois jeitos:

| Caminho | Conversas |
|---|---:|
| Telefone da conversa igual a um telefone do cadastro de pessoas do Delphi da WR2 (DDD + 8 últimos dígitos) | 22 |
| Nome da empresa com contrato citado na conversa (nomes comuns, que aparecem em mais de 4 conversas, foram descartados) | 27 |
| Sem identificação | 138 |

Ficaram **49 conversas de 38 clientes**, 42 delas com contrato de mensalidade ativo. As outras 116
conversas de cliente vêm de telefones que não estão no cadastro, quase sempre de funcionários do cliente.
**Ligar a conversa ao cliente é o primeiro requisito**: sem isso não há ranking confiável por cliente
nem histórico do cliente no atendimento.

## Temas (165 conversas de cliente)

| Módulo | Conversas | % | Mensagens | O que aparece | O que o oimpresso precisa ter antes de migrar o cliente |
|---|---:|---:|---:|---|---|
| NF-e | 62 | 38% | 5.787 | nota recusada ou não autorizada; devolução e estorno; CFOP e ICMS; numeração e duplicidade; certificado digital; envio mensal de XML e relatório ao contador; SPED | devolução e estorno guiados, correção de CFOP/ICMS, inutilização de numeração, aviso de certificado vencendo, exportação mensal de XML para o contador |
| Instalação/servidor | 25 | 15% | 1.596 | sistema não abre; troca de servidor ou de máquina; atualização em cada máquina | some no web; exige login por usuário, permissões e desempenho bom pela internet |
| Relatórios | 17 | 10% | 1.615 | faturamento de 12 meses, curva ABC, contas pagas e recebidas, devedores, DRE, exportar para Excel | esses relatórios prontos e exportáveis |
| Outro | 17 | 10% | 1.429 | layout de tela, impressão, SPED pedido à parte, quantidade de acessos | — |
| Cadastro | 16 | 10% | 1.542 | busca de CNPJ falhando (erro 502); usuários e permissões; conversão de unidade; tributação do produto que não salva | consulta de CNPJ estável, gestão de usuários pelo próprio cliente, unidade de compra × venda |
| Financeiro/boleto | 12 | 7% | 1.976 | boleto não registrado na remessa; conciliação bancária; Pix e boleto no banco; caixa | boleto registrado pela API do banco, conciliação por extrato, abertura de caixa |
| Orçamento | 8 | 5% | 1.669 | impressão do orçamento (imagem do layout, data de entrega, ordem dos itens); pedido sumindo pelo filtro de data | modelo de impressão editável com imagem; filtros que não escondem pedido |
| NFS-e | 3 | 2% | 418 | emissão passou para o portal nacional; nota cancelada | NFS-e pelo padrão nacional |
| NFC-e, estoque, PDV | 5 | 3% | 878 | cupom não autorizado; estoque em consulta online; desconto travando impressão | — |

Por tipo: erro 55 · dúvida 44 · configuração 34 · fiscal 17 · melhoria 11 · cobrança 4.

## Comparação com maio (15/05, canal 10)

| Sinal | Maio (amostra de 30 mensagens) | Dez (165 conversas classificadas) |
|---|---|---|
| NF-e / SEFAZ | 30–40% (27% na amostra) | 38% |
| Bug depois de atualização | 17% | 8% (14 conversas) |
| Boleto / retorno bancário | 10% | 7% |
| AnyDesk | forma dominante de atender | 59% das conversas |
| Novo agora | — | instalação/servidor 15%; relatórios 10%; cadastro 10% |

Maio contou mensagens de uma amostra, e dezembro conta conversas classificadas uma a uma. A comparação vale para a ordem dos temas, não para o número exato.

## Clientes identificados (38 clientes, 44 conversas)

Volume baixo por cliente: 33 dos 38 abriram uma conversa só nos 90 dias. Os que mais pesaram:

| Cliente | Conversas | Mensagens | Módulos | Já tem empresa no oimpresso |
|---|---:|---:|---|---|
| C01 | 1 | 571 | cadastro | não |
| C02 | 1 | 468 | NF-e | sim |
| C03 | 1 | 379 | orçamento | sim |
| C04 | 1 | 369 | outro (fiscal) | não |
| C05 | 3 | 271 | relatórios, boleto | não |
| C07 | 1 | 230 | instalação | não |
| C09 | 2 | 195 | NF-e | sim |
| C11 | 2 | 182 | cadastro, NF-e | não |
| C12 | 2 | 181 | instalação, cobrança | não |

Cerca de 100 clientes pagaram mensalidade por mês no período. Só 38 foram identificados chamando. Os outros
ou não chamaram, ou chamaram de um telefone fora do cadastro.

## Ordem sugerida de migração

1. **Clientes com empresa já criada no oimpresso e chamado só de orçamento, cadastro ou relatório**: C03, C24, C32, C39, além de C34 (que já opera no oimpresso).
2. **Clientes sem chamado identificado no período, com mensalidade ativa**: são o maior grupo e devem ir antes dos que dependem de NF-e. A lista sai do cadastro do Delphi, cruzando pagantes com quem não aparece nas conversas.
3. **Clientes cujo problema é instalação ou servidor** (C07, C13, C16, C20, C26): a migração resolve o chamado em vez de criar outro.
4. **Clientes de NF-e pesada** (C02, C09, C10, C11, C14, C17, C18, C25): só depois que devolução, estorno, numeração e XML ao contador estiverem conferidos no oimpresso.
5. **Clientes de boleto e conciliação** (C05): só depois do boleto registrado pela API e da conciliação por extrato.

## Limites

- A classificação foi feita por leitura das mensagens (já sem dados pessoais) em quatro lotes, todos com a mesma régua. Conversas longas foram resumidas nas 40 mensagens que mais dizem.
- "Resolveu" e os tempos são o que a conversa mostra. Ligação telefônica e AnyDesk não deixam rastro no canal.
- Mensagens de mídia sem transcrição não entraram no texto.
