<?php

return [
    'name' => 'NfeBrasil',
    'module_version' => '0.1.0',

    /**
     * Default ambiente SEFAZ. Tenant configura por business via wizard.
     */
    'ambiente_default' => 'homologacao',

    /**
     * IBS e CBS "pelo padrão do ano" das naturezas da tela (RUNBOOK-tributacao §Naturezas).
     * Frações (0,001 = 0,1%). LC 214/2025, transição: 2026 é o ano de teste (IBS 0,1% e CBS 0,9%);
     * em 2027 e 2028 o IBS fica em 0,05% estadual + 0,05% municipal e a CBS é a alíquota de
     * referência menos 0,1 ponto. A referência da CBS sai por resolução do Senado (prazo 15/12/2026,
     * a partir do cálculo do TCU): enquanto ela não estiver aqui, `cbs` fica null e o motor recusa a
     * natureza com o motivo, em vez de calcular com zero. Cadastrar o ano é um PR de uma linha.
     */
    'ibs_cbs_por_ano' => [
        2026 => ['ibs' => 0.001, 'cbs' => 0.009],
        2027 => ['ibs' => 0.001, 'cbs' => null],
        2028 => ['ibs' => 0.001, 'cbs' => null],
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
     * Onda 2 Devolução V3.2 · devolução de venda feita com NFC-e (modelo 65): a NF-e 55 de entrada
     * referencia a NFC-e. Desligada por padrão, mesmo com a de cima ligada: em SC, quem é credenciado
     * na NFC-e emite essa nota pelo PAF-NFC-e (RICMS/SC Anexo 11, art. 94, §8º). O [W] liga depois
     * de confirmar que o oimpresso é o PAF credenciado do cliente e de testar em homologação.
     */
    'devolucao_nfce' => env('NFEBRASIL_DEVOLUCAO_NFCE', false),

    /**
     * Onda 2 · onde a NF-e de devolução referencia a nota de origem. `item` (padrão): grupo
     * det/DFeReferenciado em cada item (NT 2025.002-RTC VC02-14; em produção desde 16/11/2026, a SEFAZ
     * rejeita com 321 "[nItem:N]" a devolução só com a referência no cabeçalho). `cabecalho`: o
     * NFref/refNFe de antes. Nunca os dois (rejeição 1010).
     */
    'devolucao_referencia' => env('NFEBRASIL_DEVOLUCAO_REFERENCIA', 'item'),

    /**
     * Onda 2 · PIS/COFINS da NF-e de devolução (CST de ENTRADA). `credito` (padrão): item que pagou
     * PIS/COFINS na venda volta com CST 50 e a fração da base, da alíquota e do valor; o resto, CST
     * 98 zerado. `sem_credito`: tudo CST 98 zerado (empresa no regime cumulativo, que só exclui a
     * devolução da receita). [VAR] validar com o contador antes de ligar a emissão.
     */
    'devolucao_pis_cofins' => env('NFEBRASIL_DEVOLUCAO_PIS_COFINS', 'credito'),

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
