---
id: requisitos-geral-o-que-faz-hoje
module: _Geral
status: vigente
updated_at: "2026-12-22"
owner: W
---

# O que o oimpresso faz hoje

Lista única para venda, demonstração e plano. Conferida no código do `main` em **2026-12-21**. Divergiu do código, o código vence.

**Estados:** **Usada** = cliente real usou, com medição datada · **Pronta** = tem tela e teste verde; basta liberar o pacote ou cadastrar os dados da empresa · **Desligada** = feita, mas uma chave impede o uso · **Parcial** = falta uma parte sem a qual o cliente não termina o trabalho · **Não existe**.

| # | O que o cliente ganha | Estado | Onde fica | O que liga | Teste que prova | Cuidado ao vender |
|---|---|---|---|---|---|---|
| 1 | **Vender no balcão** e consultar as vendas | **Usada** | `/sells/create`, `/sells` | já vem ligado | `Sells/Create.casos.md` | Quem usa é loja de roupa: venda em 332 de 365 dias (medido em 2026-11-15) |
| 2 | **Estoque e compras:** entrada, ajuste, transferência, histórico | **Usada** | `/purchases`, `/stock-adjustments`, `/stock-transfers` | já vem ligado; painel de compras usa `compras_module` | `tests/Feature/Estoque`, `Modules/Compras/Tests` | A mesma loja fez 21 compras em 30 dias (medido em 2026-12-17). Entrada pelo XML do fornecedor está desligada (`NFEBRASIL_ENTRADA_XML`) |
| 3 | **Orçamento por m²** com mínimo, perda, emenda, acabamento, PDF e link para o cliente aceitar no celular | **Pronta** | `/comunicacao-visual` | pacote `comunicacao_visual_module` | `OrcamentoCalculatorTest`, `OrcamentoAceitePublicoContratoTest` | Sem gráfica usando registrada. Carregue o catálogo de materiais antes da demonstração |
| 4 | **Venda V3:** orçamento e venda com medidas na mesma tela | **Desligada** | `/sells/create-v3` | flag `useV3SellsGravar` | `GraficaVirtualJornadaTest`, `SellsCreateV3GravarContratoTest` | Ligada só na própria WR2 desde 2026-12-17 (`Sells/SPEC.md`); em nenhum cliente. Não ofereça como disponível |
| 5 | **Aprovação de arte** por link, com versões | **Pronta** | ficha da OS em `/producao/ordens/{id}` | pacote `producao_module` | `ProducaoAprovacaoArteContratoTest` | Vale para a OS que nasce da venda, não para a que nasce do orçamento por m². Mandar o link sozinho por WhatsApp está desligado (`PRODUCAO_ARTE_WHATSAPP`) |
| 6 | **OS e produção:** quadro, postos, roteiro, apontamento por QR | **Pronta** | `/producao/quadro`, `/comunicacao-visual/ordens` | pacotes `producao_module` e `comunicacao_visual_module` | `ProducaoQuadroContratoTest`, `OrdensCvContratoTest` | Sem cliente usando registrado. Não mostre a lista geral `/producao/ordens`: está atrás de flag e os 3 testes dela falham no `main` |
| 7 | **Instalação:** agenda por equipe, fotos, assinatura e protocolo em PDF | **Pronta** | `/comunicacao-visual/agenda` | pacote `comunicacao_visual_module` | `InstalacaoAgendaContratoTest`, `InstalacaoComprovanteContratoTest` | A lista de verificação de segurança ainda não tem tela |
| 8 | **Faturar a OS da gráfica** com um clique, sem digitar a venda | **Desligada** | ao concluir a OS | `comunicacao-visual.faturamento.ligado`, vale para todas as empresas | `OsViraVendaContratoTest` | Depende do contador responder como tributar. Saída de hoje: começar pela venda |
| 9 | **NF-e e NFC-e:** emitir, cancelar, corrigir | **Pronta** | `/fiscal`, na venda | pacote `fiscal_module` + certificado A1 | `Modules/NfeBrasil/Tests` | Nenhuma nota autorizada registrada no repositório. Faça uma em homologação com o cliente antes de prometer data |
| 10 | **NFS-e** (nota de serviço, padrão nacional) | **Parcial** | `/nfse/emitir` | configuração em Fiscal + certificado A1 | `Modules/NFSe/Tests` | Testes de envio de 20 e 21/12 recusados e corrigidos; sem autorização registrada. **Não gera o PDF da nota** |
| 11 | **CBS e IBS** na nota | **Desligada** | sai na NF-e | modo da reforma em cada empresa | `SerializacaoIbsCbsTest`, `ReformaSchemaModoTest` | Regime normal já sai com os campos. Simples e MEI: desligado (PR #12652 aberto). Falta cadastrar a alíquota de CBS de 2027 |
| 12 | **Boleto e Pix** pela venda ou pelo título, com baixa automática | **Pronta** | na venda, `/financeiro/cobranca` | credencial do banco de cada empresa | `Modules/PaymentGateway/Tests` | Inter, Asaas, C6, BB, Cora, Sicoob, Sicredi, Pagar.me, e arquivo CNAB para 11 bancos. Em 2026-12-11 não havia cobrança fora da própria WR2 |
| 13 | **Financeiro:** a pagar, a receber, caixa, resultado, conciliação | **Usada** | `/financeiro/unificado` | já vem ligado | `Financeiro/Unificado/Index.casos.md` | Quem usa é uma loja de roupa e a própria WR2 (medição de produção informada em 2026-12-21) |
| 14 | **Cobrança automática:** lembrete antes e depois de vencer, por e-mail e WhatsApp | **Desligada** | Configurações da empresa › Financeiro | a própria empresa liga | `ReguaCobrancaWhatsappContratoTest` | O lembrete ainda não leva o link de pagamento |
| 15 | **Mensalidade:** planos, assinaturas e fatura todo mês no contas a receber | **Pronta** | `/recurring-billing` | pacote `recurringbilling_module` | `FaturaViraTituloContratoTest` | Hoje a fatura nasce sozinha; a cobrança, não (linha 16) |
| 16 | **Cobrar a mensalidade sozinho:** boleto, Pix Automático, cartão e NFS-e | **Desligada** | faturas | `RB_BOLETO_DA_FATURA`, `RB_COBRAR_PIX_AUTOMATICO`, `RB_SALVAR_CARTAO`, `NFSE_FATURA_RECORRENTE_BIZ` | `BoletoDaFaturaContratoTest`, `CobrarPixAutomaticoContratoTest` | Não prometa como automático |
| 17 | **Atendimento no WhatsApp** em caixa única da equipe | **Pronta** | `/atendimento` | conectar o número da empresa | `CaixaUnificadaControllerTest` | A WR2 usa no próprio suporte (187 conversas, 21/09 a 20/12) |
| 18 | **WhatsApp que manda sozinho:** menu, campanha, aviso de venda, nota | **Desligada** | canais do atendimento | `WHATSAPP_BOT_MENU_ENABLED`, `WHATSAPP_BROADCAST_DISPARO_ENABLED`, `WHATSAPP_AVISO_AUTOMATICO_ENABLED`, `WHATSAPP_AVISO_DANFE_ENABLED` | `BotMenuAtendimentoContratoTest`, `BroadcastDisparoContratoTest` | — |
| 19 | **Jana:** pergunta em português sobre vendas, contas e OS | **Pronta** | `/ia/unica` | já vem ligado; extras no pacote Pro | `Jana/TelaUnica.casos.md` | Pouco acesso medido em produção |
| 20 | **Trazer os dados do sistema antigo** (Delphi): clientes, produtos, vendas, financeiro, notas, estoque | **Parcial** | `scripts/legacy-migration/migrar-tudo.py` | rodado pela WR2 | testes Python próprios, fora do CI | Uma empresa cliente já carregada. Materiais e preços por m² não vêm: cadastrar à mão |
| 21 | **Instagram, e-mail e Mercado Livre** no atendimento | **Não existe** | — | — | — | — |
| 22 | **MDF-e e CT-e** (transporte) | **Não existe** | — | — | — | Rascunho em PR aberto, sem transmitir |

## O que o código não mostra (Felipe confirma)

Uso real por empresa · pacotes liberados · valor em produção das chaves acima · validade dos certificados · alguma NF-e ou NFS-e autorizada · algum boleto ou Pix emitido por cliente.
