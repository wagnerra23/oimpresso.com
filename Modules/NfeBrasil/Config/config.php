<?php

return [
    'name' => 'NfeBrasil',
    'module_version' => '0.1.0',

    /**
     * Default ambiente SEFAZ. Tenant configura por business via wizard.
     */
    'ambiente_default' => 'homologacao',

    /**
     * Tabela NCM pública do Siscomex (comunicado Importação 2024/020), para apontar produto com NCM fora dela.
     * `php artisan fiscal:ncm-atualizar` carrega; depois da primeira vez, atualiza sozinha toda segunda.
     */
    'ncm' => [
        'url' => 'https://portalunico.siscomex.gov.br/classif/api/publico/nomenclatura/download/json',
    ],

    /**
     * IBS e CBS "pelo padrão do ano", em fração (0,001 = 0,1%); `ibs` é o total e `ibs_mun` a parte do
     * município. LC 214/2025, transição: 2026 é o ano de teste (IBS 0,1%, todo no estado, e CBS 0,9%);
     * em 2027 e 2028 o IBS é 0,05% do estado e 0,05% do município, e a CBS é a de referência menos 0,1
     * ponto. A de 2027 é 10,5% (Resolução do Senado 61/2026), logo 10,4%, a mesma do comunicado
     * conjunto do CGIBS e da Receita de 23/12/2026. A de 2028 ainda não saiu: `cbs` fica null e o motor
     * recusa com o motivo, em vez de calcular com zero. Cadastrar o ano é um PR de uma linha.
     * `base_cheia` = o ano ainda calcula sobre o valor cheio do item. A conta sem ICMS, PIS e COFINS
     * (LC 214/2025, art. 12, § 2º, V) entra em 01/01/2027; as notas de 2026, só informativas, não mudam.
     */
    'ibs_cbs_por_ano' => [
        2026 => ['ibs' => 0.001, 'ibs_mun' => 0.0, 'cbs' => 0.009, 'base_cheia' => true],
        2027 => ['ibs' => 0.001, 'ibs_mun' => 0.0005, 'cbs' => 0.104],
        2028 => ['ibs' => 0.001, 'ibs_mun' => 0.0005, 'cbs' => null],
    ],

    /**
     * Último dia com PIS e Cofins na nota (comunicado conjunto da RFB e do CGIBS de 23/12/2026: a cobrança da
     * CBS e o fim do PIS e da Cofins ficam para 01/03/2027). Se a decisão mudar, é só esta data: o
     * "desde" do simulador de preço também sai dela.
     */
    'pis_cofins_ate' => '2027-02-28',

    /**
     * Dia em que a SEFAZ passa a exigir o total com IBS e CBS (`vItem` e `vNFTot`): NT 2025.002 v1.61, regras
     * VB01-05 e W60-05. Antes dele os dois campos não saem (NfeService::semTotalDaReforma). Antes de chegar, a
     * venda precisa fechar com esse total: o pagamento menor que ele é recusado (865).
     */
    'vnftot_desde' => ['homologacao' => '2027-03-29', 'producao' => '2027-04-26'],

    /**
     * Quando a nota do Simples passa a levar os campos da NT 2026.005, com a função ligada na empresa: dentro do DAS em
     * 01/03/2027 (Ato Conjunto RFB/CGIBS 7/2026, art. 1º, § 1º) e, para quem optou por pagar por fora, em 01/01/2027.
     */
    'simples_na_reforma' => ['dentro_desde' => '2027-03-01', 'por_fora_desde' => '2027-01-01'],

    /**
     * GNRE: estados que não recebem pelo portal nacional (a guia sai no portal deles) e os que cobram o fundo de
     * pobreza numa guia à parte, em vez de um segundo valor na mesma guia.
     */
    'gnre' => [
        'fora_do_portal' => ['ES', 'RJ', 'SP'],
        'fundo_em_guia_separada' => ['AL', 'BA', 'CE', 'DF', 'GO', 'MA', 'MG', 'MT', 'PB', 'PI', 'RS'],
    ],

    /**
     * Prazo para cancelar, em minutos depois da autorização, que é o que a SEFAZ do estado aceita.
     * NFC-e: 30 minutos (Ajuste SINIEF 19/2016, cláusula 15), e o estado só pode encurtar. NF-e: 24 horas;
     * PR e RS aceitam até 168 horas e SP até 480, com multa depois das 24. A chave é o código IBGE do
     * estado, os dois primeiros dígitos da chave da nota.
     */
    'prazo_cancelamento' => [
        '65' => 30,
        '55' => 24 * 60,
        '55_por_uf' => ['41' => 168 * 60, '43' => 168 * 60, '35' => 480 * 60],
    ],

    /**
     * US-RB-044 — listener EmitirNFeAoReceberPagamento.
     *
     * Quando true, listener tenta autorizar NFe55 via SEFAZ ao receber
     * InvoicePaid de cobrança recorrente. Default false até NfeService
     * estar implementado e validado.
     */
    'auto_emission_on_invoice_paid' => env('NFEBRASIL_AUTO_EMISSION', false),

    /**
     * US-NFE-002 fase 1 — listener EmitirNfceAoFinalizarVenda.
     *
     * Quando true, listener escuta `App\Events\SellCreatedOrModified` e
     * dispara `EmitirNfceJob` pra vendas finalizadas (type='sell' + status='final'
     * + payment_status in paid|partial). Default false até business ter cert A1
     * + ncm_default + (opcional) cliente com tax_number configurados. Fase 2
     * implementa submissão SEFAZ real; fase 1 é wire elétrico + idempotência.
     */
    'auto_emission_on_sell_completed' => env('NFEBRASIL_AUTO_EMISSION_NFCE', false),

    /**
     * Entrada por XML de compra (ADR proposals/2026-10-06-entrada-xml-compra.md, fase 2).
     * Liga o upload do XML do fornecedor. Desligada até a conferência e a compra existirem.
     */
    'entrada_xml_enabled' => env('NFEBRASIL_ENTRADA_XML', false),

    /**
     * Onda 1 do protótipo Devolução V3.2 (RUNBOOK-sell-return-add §6): emitir a NF-e de devolução
     * a partir de uma devolução de venda registrada (POST /fiscal/acoes/venda-devolucao/{id}/nfe).
     * Desligada: mexe em imposto declarado (REGRA MESTRE); o [W] liga depois do smoke em biz=1.
     * Por empresa, como as flags MWART: `NFEBRASIL_DEVOLUCAO_PELA_VENDA_BIZ=1` liga só a empresa 1
     * (lista vazia = todas). Nenhum business_id fica no código (ADR 0093). Regra única em
     * DevolucaoService::ligadaPara.
     */
    'devolucao_pela_venda' => env('NFEBRASIL_DEVOLUCAO_PELA_VENDA', false),
    'devolucao_pela_venda_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('NFEBRASIL_DEVOLUCAO_PELA_VENDA_BIZ', ''))
    ))),

    /**
     * US-NFE-044 fase 2 — listener EnviarDanfePorEmail.
     *
     * Quando true, ao receber NFeAutorizada event o listener envia DANFE PDF
     * + XML autorizado por e-mail pro destinatário (resolve via Invoice→Contact).
     * Default true: emissões automáticas (recorrência) sempre notificam o cliente.
     * Pode desligar via env quando emissão manual UI quiser controle do envio.
     */
    'email_danfe_on_autorizada' => env('NFEBRASIL_EMAIL_DANFE', true),

    /**
     * US-NFE-002 fase 2B: enviar DANFE NFC-e (modelo 65) por e-mail quando NFCeAutorizada.
     *
     * Default false: NFC-e venda balcão B2C frequentemente é "consumidor anônimo"
     * sem email cadastrado — silencioso quando não há email é o comportamento
     * desejado, mas habilitar cega o caso comum só pra notificar minoria.
     * Cliente liga via UI quando quer envio automático (ex: e-commerce que
     * captura email no checkout e quer DANFE como recibo).
     *
     * Resolve email via `transactions.contact_id` → `Contact.email`.
     */
    'email_danfe_nfce_on_autorizada' => env('NFEBRASIL_EMAIL_DANFE_NFCE', false),

    /**
     * Responsável técnico (cstat 972 — obrigatório no XML NF-e/NFC-e 4.00).
     *
     * Convenção oimpresso: WR2 Sistemas (Wagner) é o desenvolvedor do sistema.
     * Pode ser sobrescrito via env NFEBRASIL_RESPTEC_* pra cada deploy/cliente.
     *
     * Se cnpj vazio, tag <infRespTec> NÃO é incluída — útil pra dev/test sem
     * resp tec configurado, mas SEFAZ rejeita (cstat 972) na maioria dos casos.
     */
    'resp_tec' => [
        'cnpj'    => env('NFEBRASIL_RESPTEC_CNPJ', ''),
        'contato' => env('NFEBRASIL_RESPTEC_CONTATO', 'WR2 Sistemas'),
        'email'   => env('NFEBRASIL_RESPTEC_EMAIL', ''),
        'fone'    => env('NFEBRASIL_RESPTEC_FONE', ''),
    ],
];
