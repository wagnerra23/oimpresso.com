---
id: requisitos-nfe-brasil-changelog
---

# Changelog — NfeBrasil

Formato: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) + SemVer.

## [Unreleased]

### Impostos pela IA: menos perguntas ao contador — 2027-01-02

- **NCM errado vai para "Corrija no cadastro"**, com o link do produto, e não para o contador (UC-NFTR-117).
- **Produto não identificado** vira só uma pergunta, sem imposto proposto, e a mesma dúvida não é perguntada duas vezes (UC-NFTR-118).
- **ICMS-ST lido da nota de compra** dos últimos 12 meses. Em desacordo, o contador decide (UC-NFTR-119).

### Impostos pela IA, conferidos pelo contador — 2027-01-01

- **Botão "Configurar com a IA"** na Tributação, do Jana Pro. A IA classifica até 20 NCMs por vez e o sistema monta a proposta; a alíquota nunca
  vem da IA. Nada muda na nota até o contador aceitar pela página dele (UC-NFTR-111, 112, 114, 115, 116).
- **Todas as notas à vista.** A venda por tipo de cliente e de estado, calculada pelo código da emissão, e as outras notas com a origem do
  imposto de cada uma (UC-NFTR-113).
- **Venda para outro estado.** Regra que nasce do aceite da proposta troca CFOP e ICMS pelo destino (R-NFE-054). As outras regras não mudam.
- **Aceite e pedido de ajuste do contador** travam a linha: clique duplo decide uma vez só.
- **Limite:** a proposta cobre o estado da empresa. Loja em outro estado segue com regra cadastrada à mão.

### Bairro do cliente tem onde ser escrito — 2027-01-01

- **Campo Bairro.** Em "Novo cliente", "Editar cliente", lead, no cadastro rápido das telas antigas e na planilha de importação (28ª coluna; a
  planilha antiga também entra). A consulta do CNPJ preenche, em vez de colar o bairro na rua. Não é obrigatório para salvar; é para a NF-e
  (UC-CCRE-06, UC-CEDI-09, UC-CIMP-04). O fornecedor criado pela nota de compra também passa a ter o bairro no lugar.
- **Cadastro do Delphi.** Rua, bairro e CEP que a carga gravou em `rua`, `bairro` e `cep` valem na nota, na prévia, na devolução, na fatura, no
  CT-e e no "Pronto para faturar", e aparecem na ficha e na edição, quando a coluna de hoje está vazia. Só leitura (UC-FNFE-154, UC-CEDI-09).
- **Botão no campo.** "Abrir o cadastro do cliente" abre a aba Endereço com o campo que falta em foco (UC-CIDX-57).
- **Estado por extenso.** "Santa Catarina" vai como SC na nota, sem mudar o cadastro; o que não é estado recusa (UC-FNFE-154).

### Emitir sem pedir ajuda — 2026-12-31

- **Recusa explicada.** O que o sistema recusa antes de enviar e o que a SEFAZ devolve saem em português, com o botão que abre a tela que
  resolve. Texto e destino moram num arquivo só, `resources/dados/recusas-da-nota.json`. Erro que ninguém previu vira chamado com um toque
  (UC-VSHOW-45, UC-FNFE-148).
- **Um lote só.** "Emitir notas em lote" manda NF-e, NFS-e ou as duas, conforme os produtos de cada venda (UC-SIDX-42).
- **Contador.** A empresa manda a lista de impostos ao contador dela, copia o link, vê a situação e manda de novo; o ajuste pedido vira
  chamado da nossa equipe (UC-NFTR-106 a 109). A página do contador mostra os campos com nome de gente e a alíquota em porcentagem, e
  deixa de mostrar a regra que saiu de vigor.
- **Mercadoria ou serviço.** Escolha por produto, em lote, com a fonte pronta, na Tributação (UC-NFTR-110).
- **Lojas que emitem.** Cadastro e certificado da loja de CNPJ próprio pela tela (UC-FCFG-39); `nfe:loja-emissora` usa a mesma gravação.
- Migração `2026_12_31_100000_envio_ao_contador`: duas colunas em `nfe_contador_links`; em `nfe_revisoes_contador`, `product_id`, `regra_id`
  opcional e `status` texto. Nada gravado muda.

### O que a prova na tela achou — 2026-12-31

- **Endereço do cliente.** Sem rua, bairro, cidade ou sigla do estado a NF-e é recusada antes do número, com o botão do cadastro; o sistema não
  preenche mais "NAO INFORMADO" e "CENTRO" (UC-FNFE-154). Vale também para a fatura recorrente, a operação de fora e o pedido do marketplace.
- **NFS-e sem certificado** para no toque (UC-NFSEM-21); a recusada diz o que fazer e onde emitir de novo (UC-FNFSE-22).
- **"Abrir a venda"** abre a venda na aba Fiscal da gaveta (UC-VSHOW-47). O ISS aparece em percentual (UC-FNFSE-23).

### Certificado por loja (US-NFE-078, parte) — 2026-12-31

- A loja emissora com CNPJ de outra raiz assina, cancela, corrige, inutiliza, busca as notas recebidas e responde ao fornecedor com o
  certificado dela, no ambiente dela. Sem o certificado, a nota é recusada antes de gastar número (R-NFE-053).
- Comandos: `nfe:loja-emissora` cadastra a loja; `nfe:receber-certificado --loja` recebe o certificado. Os dois só conferem sem `--gravar`.
- Repetir `nfe:loja-emissora` muda só o que foi informado, e trocar o ambiente com nota sem resposta da SEFAZ é recusado. O mesmo vale para
  `rb:configurar-nfse-cobranca`: município, CNAE, NBS e inscrição não informados ficam como estão.
- Muda para quem já tem filial emissora: cancelar e corrigir a nota da filial passa a falar com o CNPJ e o estado dela (falava com os da
  matriz), e o XML do fornecedor emitido para a filial passa a ser aceito. Empresa sem loja emissora não muda.
- Prova: `NfeCertificadoDaLojaTest`.

### A nota enxerga o que foi pago no Financeiro (UC-FNFE-149) — 2026-12-31

- A venda recebida no Financeiro sai na NF-e e na NFC-e com o meio certo, à vista e sem duplicata. Antes saía "A prazo" (tPag 99), com
  duplicata, porque a nota só lia os pagamentos lançados na própria venda. Só o que ainda falta sai a prazo.
- A cobrança paga pelo banco sai como boleto, Pix ou cartão. Antes saía como transferência.
- O desconto dado na baixa e o abatido por devolução saem com o nome deles, e não como dívida.
- Muda para todas as empresas, só nas notas novas. Total, imposto e nota já autorizada não mudam.
- Prova: `VendaNaNotaTest`.

### Empresa acima do sublimite do Simples (CRT 2) — 2026-12-31

- A empresa com CRT 2 e CST cadastrado emite com o CST, a base e o ICMS do regime normal. Antes a nota de venda não montava, e a
  devolução ao fornecedor, a nota sem venda e o rascunho saíam com CSOSN (rejeição 591).
- CRT 1, 3 e 4 não mudam. CRT 2 com só CSOSN cadastrado sai como antes, com o aviso da conferência da Tributação.
- Natureza de operação: em CRT 2 a tela mostra o CST do ICMS e, no PIS e na COFINS, os códigos do Simples, porque só o ICMS e o ISS saem
  do DAS. A natureza salva quando a tela mostrava só o CSOSN é recusada na nota, com o motivo, até alguém conferir o CST e salvar; na
  lista ela aparece com pendência. Com lojas em regimes diferentes, a tela mostra os códigos de cada um.
- A nota sem venda (remessa, consignação, importação), o ST da venda e a nota da cobrança recorrente usam o mesmo regime da nota, e os
  avisos da Tributação deixam de pedir CSOSN a quem está em CRT 2.
- Prova: `NfeSimplesOutroEstadoTest`, `NfeAcimaDoSublimiteTest`, `NaturezaAcimaDoSublimiteTest`, `TransporteEmissaoTest`.

### Do Espírito Santo sai 12%, e a NFS-e do Simples leva IBS e CBS só em março — 2026-12-31

- **ICMS interestadual:** a venda do Espírito Santo para outro estado é 12% para qualquer destino (Lei 7.000/2001 do ES, art. 20, II, "a").
  A tabela trazia 7% em 20 destinos. `php artisan fiscal:icms-do-es` conta as empresas e as notas que saíram assim; `--gravar` acerta
  as linhas que vieram da nossa tabela, depois de perguntar; `--desfazer` volta. Nota autorizada não muda (R-NFE-021).
- **NFS-e do Simples:** a classificação do IBS e da CBS passa a ir na competência 03/2027, e não em 01/2027, em todos os subitens
  (`nfse.ibscbs_simples_desde`; Ato Conjunto RFB/CGIBS 27/2026, que mudou o art. 1º, § 1º, do nº 4). UC-NFSEM-11.
- **Quem optou por pagar o IBS e a CBS por fora do DAS:** função `nfse_por_fora`, desligada; com ela a NFS-e leva a classificação desde 01/01/2027.
- **`fiscal:icms-do-es`:** conta à parte as empresas de fora do ES que compram de lá, porque a mesma linha entra na diferença de ICMS da compra.

### Imposto antigo aposentado — 2026-12-28

- O imposto do UltimatePOS (`tax_rates`) sai do produto, da venda, da compra, da despesa, das configurações e do menu. Só aparece
  em registro que já o tem. A ponte `SyncFiscalRuleToTaxRate` sai. O motor é a única fonte (ADR ARQ-0008, substitui a ARQ-0005).

### Kit na nota: só o kit ou as peças — 2026-12-28

- A empresa escolhe, em Funções da nota, se a venda com kit lista só o kit (padrão, como hoje) ou as peças, com o preço do kit
  repartido entre elas e fechando no centavo. Cada kit pode ter a própria escolha no cadastro. A nota emitida guarda o modo que usou,
  então a devolução e a consulta não mudam quando a opção muda (R-NFE-052). Vale para NF-e, NFC-e, venda separada, ST do caixa,
  devolução e Nota de Crédito.
- Prova: `NfeKitDaVendaTest`, `IcmsStNaVendaContratoTest` (UC-VST-07), `EditarProdutoNadaMudaTest` (UC-PEDIT-44).

### Saldo de estoque no SPED (Bloco K) — 2026-12-28

- **`sped_saldos`**, desligada por empresa: o SPED leva o saldo do último dia do mês (K200), separando o que é da empresa e está com
  outro e o que é de outro e está com ela, e corrige mês já entregue (K280) a partir do arquivo guardado na tela do SPED.
- O inventário de fevereiro (Bloco H) passa a contar a peça em trânsito e a baixada pela etapa da OS depois de 31/12. Antes, o
  saldo de 31/12 saía menor nesses dois casos.
- O Bloco K e o Bloco H contam a transferência que saiu até o último dia e ainda não chegou (decisão [W] 2026-12-28).
- Guardar o arquivo entregue só vale para o mês aberto, e trocar o já guardado pede confirmação.
- Prova: `SpedSaldosTest` (UC-FSPED-28 a 37) e `fiscal-sped-saldos.test.tsx` (30, 31, 36 e 38).

### Kit na nota — 2026-12-28

- A nota da venda com kit listava o kit e os componentes, com os produtos em dobro e o excesso abatido como desconto. Passa a levar
  só o kit, com o mesmo total (R-NFE-051). Vale para NF-e, NFC-e, venda separada em NF-e + NFS-e e o ST do fechamento, que leem as
  mesmas linhas. Nota antiga continua abrindo e devolvendo.
- Prova: `NfeKitDaVendaTest`.

### Certificado vindo do Delphi — 2026-12-28

- `php artisan nfe:receber-certificado {empresa}` recebe pela entrada padrão o A1 que o Delphi guarda e grava no cofre. Sem
  `--gravar`, só confere. Recusa certificado vencido, de outra raiz de CNPJ ou empresa sem CNPJ, e não troca um certificado que
  vence depois. A saída não tem senha nem conteúdo do arquivo.
- Prova: `ReceberCertificadoDoDelphiTest`.

### O que a volta nas telas achou — 2026-12-25

- **Pedido do cliente:** a função levava o número à nota, mas nenhuma tela da venda tinha onde digitar. Nova venda e Editar venda
  ganham o campo, só com a função ligada (UC-FNFE-144).
- **Prévia:** avisa do cliente sem CPF ou CNPJ e do estado escrito por extenso (UC-FNFE-145).
- **Painel e SPED:** o mês fixo em maio de 2026 vira o mês contado; "Entregue" vira "Mês fechado"; saem os textos de
  desenvolvimento das telas do Fiscal, e o aviso de sucesso não aparece mais duas vezes (UC-FNFE-146).
- **NCM padrão** em Fiscal › Configuração mostra o mesmo que a emissão usa.

### Dados da empresa na nota — 2026-12-25

- **Empresa criada só no online** não emitia NF-e nem NFC-e: nenhuma tela gravava CNPJ, razão social, inscrição, endereço e cidade
  do emitente em `business`. Nasce o quadro *Dados da empresa na nota* em Fiscal › Configuração (função `cadastro_emitente`,
  desligada por empresa), com busca pelo CNPJ e pelo CEP. Quem recebe os dados do programa instalado só vê (UC-FCFG-30 a 35).
- Com a função ligada, o código do regime na nota acompanha o regime da Tributação.
- A recusa por falta desses dados diz o que preencher, em vez do nome do campo do leiaute.
- O CNPJ não troca com nenhuma nota que não tenha sido recusada, NFS-e inclusive. O regime normal só desce para Simples quando a
  pessoa troca o regime. Estado da loja por extenso vira a sigla, e estado diferente do CEP é recusado, nunca trocado. CNPJ que está
  em outra empresa do sistema gera aviso.
- Prova: `EmitenteDaEmpresaTest`, `tests/js/fiscal-dados-da-empresa.test.tsx`.

### Venda do Simples e do MEI para outro estado — 2026-12-25

- **NF-e para pessoa física de outro estado:** a empresa do Simples e do MEI não emitia, porque o grupo do DIFAL levava alíquota
  0,00, que o leiaute recusa, ou porque pedia a tabela do estado. Agora a nota sai sem o grupo (R-NFE-048). O estado marcado como
  cobrador do Simples leva o DIFAL com a interestadual do Senado.
- **CFOP da venda para fora:** o 5102 da Configuração padrão sai como 6102 ou 6108 (a SEFAZ recusava com a rejeição 733).
- **Item isento** (CST 40 e 41, CSOSN 103, 300 e 400) para pessoa física de outro estado sai sem o grupo do DIFAL (R-NFE-049).
- **MEI vendendo para fora:** o 5102 sai como 6102 também para pessoa física; o 6108 é recusado (rejeição 337).
- **Nota da cobrança recorrente** para outro estado: usa o CFOP e o DIFAL da venda; antes saía 5102 e era recusada (R-NFE-050).

### Código da cidade na nota — 2026-12-25

- **Código que não é do estado:** sem o código no cadastro do cliente, a nota procurava a cidade pelo nome na tabela `cidades` e
  usava a primeira linha, sem conferir se o código era do estado. A tabela recebe linhas digitadas pelas empresas, e uma delas mandava
  um código que não existe: a SEFAZ recusa. Agora vale a lista oficial (`resources/dados/municipios-ibge.php`), e a tabela só
  quando o código é do estado. Mesma regra na empresa, no cliente, na NFS-e, no MDF-e, no CT-e e no pedido de marketplace.
- Cliente de outro estado com cidade que não é de lá para antes de reservar o número, com o que corrigir. Do mesmo estado, a nota
  sai com a cidade da empresa, como já saía, e a prévia avisa.
- `php artisan fiscal:conferir-cidades` conta as linhas, os cadastros e as notas nessa situação, por empresa. Só lê; com `--gravar`
  mostra, pergunta e corrige as linhas da tabela.
- Prova: `CidadeDaNotaTest` (UC-FNFE-141 a 143).

### Fiscal: SPED das notas, operações de fora e outros sistemas — 2026-12-24

Tudo nasce desligado por empresa, na Configuração do Fiscal. A trava do SPED não mudou.

- **SPED lido das notas** (`sped_das_notas`): cada valor sai do XML autorizado, com as compras recebidas, ST, DIFAL, IPI, a conversão de
  unidade e o inventário de 31/12 em fevereiro. O que é do contador aparece como pendência. A chave `fiscal.sped_liberar_conferido`
  (desligada) libera o mês em que todas as notas batem com o arquivo.
- **SPED Contribuições do Lucro Presumido** (`sped_contribuicoes`): produto, balcão e serviço, com o PIS e a Cofins do mês. O Lucro Real
  fica de fora, porque o crédito é decisão do contador.
- **Simples em 2027** (`simples_2027` e `simples_por_fora`): a conta está pronta, e as funções esperam a versão nova da biblioteca da NF-e.
- **Exportação, importação, Zona Franca e produtor rural** na nota sem venda (`operacoes`).
- **Guia do ICMS de outro estado** (`gnre`), **nota do fornecedor contra o pedido** (`nota_com_pedido`), **aviso de mudança de regra**
  (`mudancas_de_regra`), **notas pela API** (`api_notas`) e **aviso a outro sistema** (`aviso_nota`).
- **MDF-e e CT-e transmitem** (`mdfe`, `cte`): numerados, assinados e conferidos no leiaute oficial, com encerramento, cancelamento, troca de
  motorista, DAMDFE e DACTE. Só na homologação, na série 800, até `fiscal.transporte_producao` ser ligada. Entram `nfephp-org/sped-mdfe` e
  `nfephp-org/sped-cte`, com o commit fixado no `composer.lock` (ADR 0510, emenda da 0444).
- **CT-e do frete contratado** (`cte_do_frete`): chega da SEFAZ com as notas recebidas, dizendo se quem paga é a empresa.
- **Diferença de ICMS na compra de outro estado** (`difal_compra`): a conta da LC 87/1996 para uso próprio e a antecipação do Simples. Só mostra.
- **NFS-e com INSS e imposto de renda retidos** (`nfse_inss_irrf`) e **de obra** (`nfse_obra`): o número no CNO ou o endereço, e o material
  fora da base do ISS em 7.02 e 7.05. Três colunas novas em `nfse_emissoes`; o Financeiro soma o que foi retido.
- **NFS-e de empresa sem regime** diz que falta o regime (dizia que o certificado era inválido), e **filtro repetido na URL** não derruba
  mais as telas do Fiscal.

### Fiscal: prazo, serviço, Simples e impresso — 2026-12-24

- **Prazo de cancelar do estado e do modelo** (`nfebrasil.prazo_cancelamento`): 30 minutos na NFC-e, 24 horas na NF-e, com o prazo
  próprio de PR, RS e SP. Antes a tela mostrava 24 horas e 168 horas para todos.
- **O PDF da NFC-e sai** no cupom de 80 mm: o serviço usava o DANFE da NF-e, que recusa o modelo 65.
- **A consulta da venda acha a NFC-e:** o modelo era comparado como número com uma coluna `enum`, e a tela dizia "não emitida".
- **Crédito do Simples** (CSOSN 101 e 201): percentual na Configuração padrão; com 101 e sem percentual, a nota é recusada com o caminho.
- **MEI sai com CRT 4** (NT 2024.001). **cClassTrib** de outro CST é recusado na regra e na natureza; a saúde fiscal aponta a regra
  do regime normal sem o código da reforma.
- **Selo da SEFAZ no cockpit** com a situação medida do estado. **NFS-e:** cidade do serviço e alíquota do ISS retido do Simples.
- **NFS-e do Simples** leva a classificação do IBS e da CBS pela competência (`nfse.ibscbs_simples`): 01/2027, e 03/2027 em quatro
  subitens. A saúde fiscal avisa quem ainda não tem a classificação.
- **Venda de OS separada em NF-e + NFS-e:** mão de obra e terceiro saem na NFS-e (iam inteiros para a mercadoria) e a peça sem cadastro fica na NF-e.
- **Emitir NF-e em lote** na lista de vendas emite de verdade, uma por vez, com o motivo de cada recusa (a janela sorteava o resultado e não emitia nada).
- **Nota de fornecedor:** a nota completa que chega depois do resumo grava os itens (era descartada) e o cancelamento do fornecedor aparece na linha.
- **Prévia da NF-e na venda** mostra o XML real, montado pela emissão sem gastar número (antes a tela inventava um), e avisa nota repetida e
  preço fora do comum. **Pacote do contador** acha os números pulados e baixa o relatório do mês com o imposto de cada nota.
- **Nota sem venda** (`NotaDeOperacao`, função `operacoes`, desligada): remessa e retorno de conserto, demonstração, feira, industrialização e
  consignação, entrega futura, transferência entre filiais, complemento de preço e de ICMS, e estorno fora do prazo. Só a nota, sem estoque nem financeiro.
- **Notas de teste na SEFAZ** (função `notas_de_teste`, desligada): 16 passos na homologação, com o comando `fiscal:notas-de-teste` e o card na
  Configuração. Série 889, ambiente fixo e conferido na conexão e no XML antes de enviar; não aparecem em lista, total nem SPED.
- **Total com CBS e IBS** (UC-NFTR-100): a biblioteca somava os dois em `vNFTot` e `vItem` desde 01/01/2027, e a SEFAZ recusaria a NFC-e (865). Os campos só saem quando a NT 2025.002 v1.61 exige: 29/03/2027 na homologação, 26/04/2027 na produção (`nfebrasil.vnftot_desde`). Antes disso a venda precisa fechar com esse total.
- **PIS e Cofins até 28/02/2027** (`nfebrasil.pis_cofins_ate`): de 01/03/2027 em diante o que era tributado sai com CST 08, sem valor.
- **Preço de 2027 no simulador**, **notas contra o SPED**, **NCM fora da tabela oficial** (`fiscal:ncm-atualizar`) e **SPED de 2027** (leiaute 021).
- **Correção da recusa pela inscrição do cliente** (`corrigir_recusa`) e **troca de NFS-e** (`substituir_nfse`), as duas desligadas por empresa.
- **Erro de montagem com texto:** a mensagem "Erro ao montar NF-e" saía sempre vazia; agora diz o campo que faltou.
- **Funções da nota**, desligadas por empresa (`FuncoesDoFiscal`, card em `/fiscal/config` e `fiscal:funcoes`): parcelas, observação,
  tributos aproximados, pedido do cliente, autorizados a baixar o XML e aviso da carta de correção.
- Prova: `FuncoesDaNotaTest`, `SimplesEReformaNaRegraTest`, `DanfeNfceEContingenciaTest`, `NfeStatusContratoTest`, `SituacaoDaSefazTest`, `NfseCidadeERetencaoTest`.

### Fiscal pronto para janeiro de 2027 — 2026-12-24

- **IBS e CBS de 2027:** CBS 10,4% (Resolução do Senado 61/2026 menos 0,1 ponto) e IBS 0,05% do estado + 0,05% do município,
  em `nfebrasil.ibs_cbs_por_ano`. A base deixa de incluir ICMS, PIS, COFINS e o DIFAL com FCP (LC 214/2025, art. 12, § 2º, V) a
  partir de 01/01/2027; as notas de 2026 seguem na base cheia (`base_cheia`). Só o regime normal e quem ligou a reforma destacam.
- **Redução no grupo próprio** (`gRed`) com a alíquota cheia no campo principal; CST 400, 410 e 820 vão só com o código.
- **Alíquota de um ano não vai na nota de outro:** regra ou natureza com o padrão de 2026 acompanha o ano da emissão. 2028 recusa
  até a CBS sair. A devolução repete as partes da nota de origem.
- **A nota diz o que a venda sabe** (`DadosDaVendaNaNota`): formas de pagamento com troco e a prazo, CPF na NFC-e, transporte e
  volumes na NF-e, canal e intermediador no pedido de marketplace. Antes saía sempre dinheiro, sem CPF e sem frete.
- Prova: `IbsCbsDaNota2027Test.php` e `VendaNaNotaTest.php`.
- **A nota passa a ser conferida no leiaute em que foi montada** (UC-FNFE-126): a do regime normal, a devolução com o item de
  origem e a nota de crédito eram montadas no PL_010 e conferidas no PL_009, que as recusava antes de chegar à SEFAZ.

### Casos de uso do QA — 2026-12-24

- **NFC-e com sequência própria, atrás de chave desligada** (`NFEBRASIL_NFCE_CONTADOR_PROPRIO`): série e último número em
  `business.numero_serie_nfce`/`ultimo_numero_nfce`. Desligada, nada muda. Antes de ligar, `nfe:acertar-contador-nfce
  --business=ID` mostra o acerto e só grava com `--aplicar`; altera numeração fiscal, então pede o sim de [W].
- **Arquivo da nota com o modelo no nome** (`{modelo}-{serie}-{numero}.xml`); o nome antigo continua sendo lido.
- **Cancelamento:** 155 cancela a nota; 573 (evento duplicado) é decidido pela consulta da chave.
- **Reemissão na mesma venda** depois de cancelar só a nota, pelo botão; `EmitirNovaAposCancelamento` não clona mais a venda.
- **Só venda fechada emite** NF-e, NFC-e ou NFS-e.
- **Devolução e Nota de Crédito:** uma emissão por vez e consulta da tentativa sem resposta antes de sair outra.
- **Inutilização e SPED** com o CNPJ e a UF do emitente (na série de filial, os da filial).
- **NFS-e:** uma por venda pelo botão, competência do mês da venda, e venda com NFS-e emitida não cancela.
- Prova: `Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php`.

### Auditoria NfeBrasil — 2026-11-10 e 2026-11-11

Cinco lotes, cada item com o PR que mudou o código.

- **Lote 0 — arquivos e números:** XML, DANFE e DF-e no disco privado `nfe_fiscal` ([#10692](https://github.com/wagnerra23/oimpresso.com/pull/10692)); XML
  autorizado guardado com o protocolo, `nfeProc` ([#10696](https://github.com/wagnerra23/oimpresso.com/pull/10696)); consulta à SEFAZ antes de liberar número em
  duplicidade, `denegada` mantém o status ([#10698](https://github.com/wagnerra23/oimpresso.com/pull/10698)); inutilização não sobrescreve nota autorizada ou
  cancelada ([#10701](https://github.com/wagnerra23/oimpresso.com/pull/10701)); "Detalhes" da venda abre a nota certa em NF-e e NFC-e ([#10702](https://github.com/wagnerra23/oimpresso.com/pull/10702)).
- **Lote 1 — motor:** toda nota autorizada dispara `NFeAutorizada`/`NFCeAutorizada` ([#10723](https://github.com/wagnerra23/oimpresso.com/pull/10723)); uma
  emissão por venda de cada vez ([#10725](https://github.com/wagnerra23/oimpresso.com/pull/10725)); DF-e espera 1 h depois de 137 e trata o 656 ([#10729](https://github.com/wagnerra23/oimpresso.com/pull/10729));
  CC-e com ambiente, UF e CNPJ do emitente ([#10731](https://github.com/wagnerra23/oimpresso.com/pull/10731)); certificado só de `nfe_certificados`, sem fallback
  legado ([#10733](https://github.com/wagnerra23/oimpresso.com/pull/10733), ADR 0449 **proposta**).
- **Lote 2 — cancelamento:** cancelar a venda cancela a NF-e autorizada ([#10697](https://github.com/wagnerra23/oimpresso.com/pull/10697)).
- **Lote 3 — permissões e pacote:** emitir exige `nfebrasil.emit.manage`, dado a quem já cria venda
  ([#10722](https://github.com/wagnerra23/oimpresso.com/pull/10722)); permissão nas ações fiscais que só exigiam login ([#10728](https://github.com/wagnerra23/oimpresso.com/pull/10728)); `/nfe-brasil/*` com login
  exige o pacote `fiscal_module`, com o link do contador e o DANFE assinado de fora ([#10732](https://github.com/wagnerra23/oimpresso.com/pull/10732)).
- **Lote 4 — testes:** [#10726](https://github.com/wagnerra23/oimpresso.com/pull/10726) · [#10727](https://github.com/wagnerra23/oimpresso.com/pull/10727) · [#10730](https://github.com/wagnerra23/oimpresso.com/pull/10730) · [#10734](https://github.com/wagnerra23/oimpresso.com/pull/10734) (asserts que provam a camada da recusa, isolamento
  98×99 de contadores/envios/cursor NSU, render e axe das telas, 16 arquivos novos na lane MySQL).
- **Lote 5 — documentação:** SPEC, SDD, RUNBOOKs, SCOPE, charter do contador, ADR TECH-0004 (proposta, emenda
  TECH-0002 e UI-0001) e este changelog.

> **Nota de 2026-11-11 sobre os "Planejado" abaixo.** São o plano de abril e ficam como foram escritos. Onde o
> código seguiu outro caminho: a emissão NFC-e sai de um listener de `SellCreatedOrModified`, não de Observer em
> `Transaction`; os pacotes são `nfephp-org/sped-nfe` e `nfephp-org/sped-da`, não `eduardokum/*`; o status chega
> por polling, não por broadcast Echo, e FS-DA não foi feito (ADR TECH-0004, proposta); a tabela
> `nfe_number_sequences` não existe (a numeração usa `lockForUpdate`, TECH-0001); o SPED é do Modules/Fiscal.

### Planejado (Fase 1 — MVP NFC-e Simples Nacional SP)

- Schema base: `nfe_certificados`, `nfe_emissoes`, `nfe_eventos`, `nfe_business_configs`, `nfe_number_sequences`
- Datasets seedados: NCM, CEST, CFOP, CSOSN, CST (datasets públicos)
- Upload + storage criptografado de cert A1 (US-NFE-001, ARQ-0003)
- Configuração inicial business (regime, ambiente, CSC, série)
- Emissão NFC-e via Observer em `Transaction` (US-NFE-002)
- DANFE PDF via `eduardokum/sped-da` (ARQ-0002)
- Status broadcast Echo (UI-0001)
- Permissões Spatie + Multi-tenant isolation tests

### Planejado (Fase 2 — NF-e completa)

- NF-e modelo 55 com Lucro Presumido / Real
- Cálculo ICMS tradicional (CST)
- Vinculação `transaction_id` ↔ `nfe_emissoes`
- Visualização emissões (US-NFE-003)

### Planejado (Fase 3 — Cancelamento + CCe)

- Cancelamento dentro do prazo (US-NFE-004)
- CCe (US-NFE-005)
- Estorno automático Financeiro via evento `NfeCancelada`

### Planejado (Fase 4 — Contingência)

- Health-check SEFAZ por UF (US-NFE-006, TECH-0002)
- Modo EPEC (NF-e/NFC-e) + FS-DA (NF-e mod. 55) + off-line NFC-e (mod. 65)
- Retentativa ordenada FIFO

### Planejado (Fase 5 — Motor Tributário Completo)

- ICMS-ST + MVA + DIFAL + FCP
- IPI / PIS / COFINS por NCM/UF
- Tabela `nfe_fiscal_rules` com schema flexível CBS/IBS (ARQ-0004)
- US-NFE-010 (regras tributárias)

### Planejado (Fase 6 — MDF-e + CT-e)

- Emissão MDF-e (logística)
- Emissão CT-e (transportadora)

### Planejado (Fase 7 — SPED Fiscal/EFD)

- Geração mensal blocos C100/C170/C500 (US-NFE-009)
- Token compartilhável read-only pro contador
- Validação contra layout PVA

### Planejado (Onda futura)

- Manifestação automática de NFes recebidas (US-NFE-008)
- Monitor cStat com sugestão correção (US-NFE-007, UI-0002)
- CBS/IBS preenchimento (quando legislação consolidar)
- HSM externo pra Enterprise (ARQ-0003)

## [0.0.0] - 2026-04-24

### Added

- Spec promovida de `_Ideias/NfeBrasil/` (status `researching`) para `requisitos/NfeBrasil/` (`spec-ready`)
- Estrutura completa: README + SPEC + ARCHITECTURE + GLOSSARY + 9 ADRs (arq/0001-0004 + tech/0001-0003 + ui/0001-0002)
- Frase de posicionamento e revenue model definido: Starter R$ [redacted Tier 0] / Pro R$ [redacted Tier 0] / Enterprise R$ [redacted Tier 0] (subscription puro, sem take rate)
- Origem rastreada: conversa Claude mobile (`_Ideias/NfeBrasil/evidencias/conversa-claude-2026-04-mobile.md`)

---

## Implementação (histórico movido de `Modules/NfeBrasil/CHANGELOG.md`)

> Movido em 2026-08-10. Os dois changelogs registravam eventos DIFERENTES — acima as
> decisões/requisitos, aqui o que foi de fato mergeado. Medido antes de fundir:
> sobreposição de datas era 0-2 (máx. 2, em ComVis e KB), logo nenhum lado era cópia do
> outro e escolher um deles perderia registro. Conteúdo preservado na íntegra.

# CHANGELOG — Modules/NfeBrasil

Mudanças observáveis na capacidade fiscal NFe/NFC-e/NFSe. Append-only por release/wave.

## Wave 27 POLISH — 2026-05-17 (saturation 72-88 → ≥90)

### D9 — Spans canon SEFAZ +3 (era 5 em W18, agora ≥ 8)
- `DanfeService::renderizar` envolve `OtelHelper::span('nfe.danfe_render', ...)` — attributes business_id + emissao_id + modelo (sem PII). Latência observable do render PDF via sped-da.
- `DanfeService::salvar` envolve `OtelHelper::span('nfe.danfe_salvar', ...)` — extraí lógica pra `salvarInterno` privado preservando behavior; attributes chave_44_present boolean (sem expor chave fiscal real no metric).
- `CertificadoService::validar` envolve `OtelHelper::span('nfe.certificado_validar', ...)` — extraí lógica pra `validarInterno`; attribute pfx_size_bytes (sem senha/cert content).
- Total spans canon `nfe.*` cumulativo agora: 8 (nfe.emitir, nfe.cancelar, nfe.inutilizar, nfe.status_sefaz, nfe.retorno_sefaz, nfe.danfe_render, nfe.danfe_salvar, nfe.certificado_validar).

### D2 Pest novo
- `Tests/Feature/Wave27NfeSaturationTest.php` — 8 cenários reflection + source-grep + Container resolve:
  - DanfeService 2 spans novos confirmados (`nfe.danfe_render` + `nfe.danfe_salvar`)
  - CertificadoService 1 span novo confirmado (`nfe.certificado_validar`)
  - Total spans `nfe.*` cumulativo ≥ 8 (era 5 em W18)
  - 3 Models críticos preservam LogsActivity (NfeEmissao + NfeEvento — W25 reforço D7)
  - CONFAZ SINIEF 07/2005 Art. 14 IRREVOGÁVEL — NfeService source-grep ZERO `forceDelete` em cancelamento
  - 4 Services canon resolvem do container (DI Tier 0 estável)
  - Spans canon mantém prefix `nfe.` (no module leak)
  - NfeEmissao usa SoftDeletes (CONFAZ preservation IRREVOGÁVEL)

### D7 — LogsActivity confirmação (Wave 18+25 + W27 reforço)
- NfeEmissao + NfeEvento traits preservados — W27 Pest valida source-grep `LogsActivity` no Model body
- Append-only contrato mantido: reprocessamento gera novo `NfeEvento`, nunca update

### Tier 0 IRREVOGÁVEIS preservados
- CONFAZ SINIEF 07/2005 Art. 14 — `forceDelete` proibido em cancelamento fiscal (Pest enforce via source-grep)
- ADR 0093 multi-tenant — NfeEmissao/NfeEvento/NfeInutilizacao com global scope preservado
- NFe cancelada mantém status `cancelada` + permanece no banco (nunca hard-delete)

## Wave 25 — 2026-05-16 (saturation 72→≥85)

### D2 — Multi-tenant Tier 0 cross-tenant deep
- Novo Pest `Tests/Feature/Wave25NfeSaturationTest.php` — 14 cenários (12 MySQL-skipped sem DB válido, contract tests rodam):
  - `NfeInutilizacao::count()` cross-tenant: session biz=99 só vê 1 range (biz=1 tem 2, blindados).
  - `quantidadeNumeros()` computa range inclusivo (991000..991009 = 10 numeros).
  - Numeração inutilizada por (business_id) — mesmo range repete entre tenants (sem conflito).
- Pattern reusa `NfeBrasilMultiTenantIsolationTest.php` (Wave 13) + `NfeEventoMultiTenantIsolationTest.php` (Wave 18) — cobertura ampliada agora pra NfeInutilizacao.

### D6 — CONFAZ SINIEF 07/2005 Art. 14 (preservation IRREVOGÁVEL)
- `NfeEmissao` usa `SoftDeletes` (preserva histórico — nunca hard-delete).
- `isCancelavel()` respeita prazos canônicos: 24h NFC-e (modelo 65) / 168h NFe (modelo 55).
- Status terminal `cancelada` NÃO pode ser re-cancelada (idempotência fiscal).
- **`NfeService` source-grep confirma ZERO chamadas `forceDelete()`** em código de cancelamento — preservação contratual blindada por Pest.

### D7 — LogsActivity confirmação (Wave 17/18 já implementado)
- Teste prova 3 Models críticos preservam trait: `NfeEmissao` (logName=`nfe_emissao`), `NfeEvento` (logName=`nfe_evento`), `NfeInutilizacao` (logName=`nfe_inutilizacao`).

### D3 — Inertia::defer perf
- `TributacaoController::index` refatorado: `regras` (query DB com map N items) + `templates` (Service call) movidos pra `Inertia::defer(fn () => ...)`. `config` permanece eager (single-row leve). Skill `inertia-defer-default` (Tier B). Pattern D-14 validado (300ms → 50ms switch página).

## Wave 18 — 2026-05-16 (governance saturation)

### D7 — LGPD audit trail
- `Models/NfeEvento` agora usa `Spatie\Activitylog\Traits\LogsActivity` (accountability LGPD Art. 37)
- Loga apenas `tipo` / `status` / `cstat_evento` / `emissao_id` — sem `payload_json` completo (XML body fica em `arquivos` table)
- PII fiscal preservada por exceção CONFAZ SINIEF 07/2005 Art. 14 (documento fiscal imutável)
- Log scoped a `'nfe_evento'`

### D1/D2 — Multi-tenant Tier 0 (ADR 0093)
- Novo Pest `NfeEventoMultiTenantIsolationTest.php` — 5 testes:
  - Contrato `business_id` NOT NULL
  - biz=99 NÃO vaza pra session biz=1 (scope herdado de `HasBusinessScope`)
  - biz=1 visível pra session biz=1
  - `UPDATED_AT = null` confirmado (append-only CONFAZ)
  - `count()` cross-tenant: session biz=99 só conta eventos do biz=99
- Cobertura cross-tenant explícita pra eventos de cancelamento (110111) + CCe (110110)

### D7 — Retention
- `Config/retention.php` confirmado (Wave 17): 3650d (10y) pra `nfe_emissoes`/`nfe_eventos`/`nfe_inutilizacoes`/`nfse_emissoes` — alinhado CONFAZ + CTN + Lei 8.137/90 (prescrição até 12y)
- `strategy=anonymize` é NO-OP em colunas fiscais imutáveis (PiiRedactor atua apenas em campos acessórios)

### Mantido
- `NFe cancelada NUNCA forceDelete` (CONFAZ SINIEF 07/2005 Art. 14) — IRREVOGÁVEL
- Append-only contrato: reprocessamento gera novo `NfeEvento`, nunca update
