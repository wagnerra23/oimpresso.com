<?php

declare(strict_types=1);

/**
 * Config canon Modules/NfeBrasil + Modules/Fiscal (ADR 0186).
 *
 * Centraliza:
 *   - fallback institucional pra chain de certificado SEFAZ
 *   - matriz UFs suportadas pelo SEFAZ ConsultaCadastro
 *   - feature flags por consumidor (drawer 760, NFe emissão, etc)
 *
 * Aplica a:
 *   - Modules/NfeBrasil/Services/CertificadoService::carregarParaSefazComFallback
 *   - Modules/NfeBrasil/Services/SefazConsultaCadastroService
 *   - Modules/Crm/Http/Controllers/ClienteLookupController::cnpjSefaz
 *
 * @see memory/decisions/0186-chain-certificado-sefaz-consulta-cadastro.md
 */

return [
    /*
    |---------------------------------------------------------------------------
    | Fallback institucional pra chain de certificado SEFAZ (ADR 0186 §Decisão)
    |---------------------------------------------------------------------------
    |
    | business_id do oimpresso operacional cujo certificado A1 é usado quando
    | o business consumidor não tem cert próprio nem legado. Padrão biz=1
    | (oimpresso operacional). Cada uso desse fallback gera audit log em
    | `mcp_audit_log` com `event = 'sefaz.cert.fallback_institutional_used'`.
    |
    | Multi-tenant Tier 0 (ADR 0093): `withoutGlobalScope(ScopeByBusiness::class)`
    | autorizado APENAS na query desse fallback (`CertificadoService::carregarParaSefazComFallback`).
    | Pest test garante invariante.
    |
    */
    'fallback_business_id' => env('FISCAL_FALLBACK_BUSINESS_ID', 1),

    'sefaz_consulta_cadastro_enabled' => env('FISCAL_SEFAZ_CONSULTA_CADASTRO_ENABLED', true),

    // Fechamento do mês no link do contador (playbook Fiscal thread 28 · D-FECHAMENTO).
    // Desligado por padrão: a seção só aparece na página do link quando ligada.
    'fechamento_contador_enabled' => env('NFEBRASIL_FECHAMENTO_CONTADOR', false),

    // NFC-e com série e contador próprios (`business.numero_serie_nfce` / `ultimo_numero_nfce`). Desligada, as duas
    // usam a sequência da NF-e, como sempre. Antes de ligar: `nfe:acertar-contador-nfce --business=ID` em cada
    // empresa que emite, com o sim de [W], porque muda a numeração fiscal.
    'nfce_contador_proprio' => (bool) env('NFEBRASIL_NFCE_CONTADOR_PROPRIO', false),

    // US-NFE-073 · envio mensal automático do XML ao contador (dia 5). Desligado por padrão:
    // ligar é decisão do dono (manda e-mail para fora). O comando à mão roda sempre.
    'envio_xml_contador_enabled' => env('NFEBRASIL_ENVIO_XML_CONTADOR', false),

    // Onda 2 Devolução V3.2 (ADR 0465) · NF-e de devolução de venda. Ficam aqui, e não em
    // Modules/NfeBrasil/Config, porque env() só vale em config/ com o cache de config (Larastan).
    /**
     * Onda 2 Devolução V3.2 · devolução de venda feita com NFC-e (modelo 65): a NF-e 55 de entrada
     * referencia a NFC-e. Desligada por padrão, mesmo com `nfebrasil.devolucao_pela_venda` ligada: em SC, quem é credenciado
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
     * Onda 4 Devolução V3.2 · "Abater" com Nota de Crédito (finNFe 5, tpNFCredito 04 · redução de
     * valores, NT 2025.002-RTC v1.52). DESLIGADA: venda com NF-e 55 autorizada não pode abater até o
     * contador e o [W] validarem a nota em homologação (decisão do Luiz em 2026-12-08: a nota sai
     * sem ICMS/PIS/COFINS, com valor + IBS/CBS proporcionais; CFOP espelho da devolução [VAR]).
     * Exige também `nfebrasil.devolucao_pela_venda` ligada para a empresa. Por empresa:
     * `NFEBRASIL_NOTA_CREDITO_BIZ=1` liga só a empresa 1 (lista vazia = todas). Venda sem NF-e 55
     * abate só no financeiro, com a chave ligada ou não.
     */
    'nota_credito' => env('NFEBRASIL_NOTA_CREDITO', false),
    'nota_credito_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('NFEBRASIL_NOTA_CREDITO_BIZ', ''))
    ))),

    /**
     * Onda 6 Devolução V3.2 · NF-e de devolução de COMPRA (saída, finNFe 4, tpNF 1) por ocorrência
     * DC-xxxx, emitida a partir do XML da nota do fornecedor (DevolucaoCompraService). DESLIGADA:
     * mexe em imposto declarado (REGRA MESTRE). O [W] liga depois da homologação de cada caso de
     * compra (UC-01..12, 14 e 19) e da validação do contador ([VAR] PIS/COFINS CST 49, CSOSN 900 no
     * Simples, ST retido por UF). Ligar para todas as empresas é a decisão 8 do roteiro. Por empresa:
     * `NFEBRASIL_DEVOLUCAO_COMPRA_BIZ=1` liga só a empresa 1 (lista vazia = todas). Desligada, a
     * devolução de compra segue como na onda 5 (só lançamentos) e as rotas da NF-e respondem 404.
     */
    'devolucao_compra' => env('NFEBRASIL_DEVOLUCAO_COMPRA', false),
    'devolucao_compra_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('NFEBRASIL_DEVOLUCAO_COMPRA_BIZ', ''))
    ))),

    /**
     * US-RECURRINGBILLING-004 · NFS-e da fatura recorrente paga (listener do Modules/NFSe
     * EmitirNfseDaFaturaRecorrente): empresas em que a fatura paga emite NFS-e conforme a nota da
     * assinatura ou do plano (NotaDaFatura). Lista VAZIA = desligada em TODAS (ao contrário das
     * listas acima, aqui vazio não liga ninguém). Ligar é decisão [W]: emite nota fiscal de verdade
     * no ambiente configurado da empresa. Mora aqui porque o Larastan proíbe env() no config do módulo.
     */
    'nfse_fatura_recorrente_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('NFSE_FATURA_RECORRENTE_BIZ', ''))
    ))),

    /**
     * US-RECURRINGBILLING-003 · boleto automático da mensalidade (`rb:emitir-boletos`): empresas em que
     * a fatura em aberto recebe boleto sem ninguém clicar. Lista VAZIA = desligada em TODAS, e também
     * exige `recurringbilling.boleto_da_fatura`. Ligar é decisão [W]: o banco cobra tarifa por boleto.
     */
    'boleto_fatura_recorrente_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('RB_BOLETO_AUTOMATICO_BIZ', ''))
    ))),

    /*
    |---------------------------------------------------------------------------
    | Matriz UFs suportadas pelo SEFAZ ConsultaCadastro (ADR 0186 §Decisão)
    |---------------------------------------------------------------------------
    |
    | Apenas UFs com web service NFe ConsultaCadastro2 (cConsCad) funcionando
    | em produção. Fonte: comunidade nfephp-org + SAP Community + auditoria
    | 2026-05-23 (sessions/2026-05-23-arte-busca-cliente-cnpj-ie.md).
    |
    | UFs NÃO listadas → frontend mostra badge "SEFAZ-XX indisponível, preencha
    | IE manualmente". Sem hardcoded — config-driven permite ligar UFs novas
    | sem deploy quando SEFAZ publicar.
    |
    | `endpoint`: identifier interno (svrs = Servidor Virtual RS atende várias UFs,
    | ou nome próprio quando UF tem WS independente).
    |
    | `status`:
    |   - production: testado e estável, default ON
    |   - beta: testado parcialmente, considerar disable se problemas reportados
    |   - deprecated: SEFAZ avisou descontinuação, fallback obrigatório
    |
    */
    'sefaz_consulta_cadastro_ufs_supported' => [
        'RS' => ['endpoint' => 'svrs', 'status' => 'production'],
        'SP' => ['endpoint' => 'sp',   'status' => 'production'],
        'PR' => ['endpoint' => 'pr',   'status' => 'production'],
        'MG' => ['endpoint' => 'mg',   'status' => 'production'],
        'BA' => ['endpoint' => 'ba',   'status' => 'production'],
        'SC' => ['endpoint' => 'svrs', 'status' => 'production'],
    ],

    /*
    |---------------------------------------------------------------------------
    | Cache TTL pra SEFAZ ConsultaCadastro (Redis)
    |---------------------------------------------------------------------------
    |
    | Resposta SEFAZ é mais estável que BrasilAPI mas pode mudar quando empresa
    | troca regime/IE. 30 dias é o sweet spot pra Larissa biz=4 ~30 cadastros/dia
    | (rate-limit SEFAZ típico 1-3 req/s por UF).
    |
    | Key: `sefaz_cadastro:{uf}:{cnpj_digits}`.
    | Compartilhado entre businesses (dado público — mesma justificativa BrasilAPI).
    |
    */
    'sefaz_consulta_cadastro_cache_ttl_seconds' => 60 * 60 * 24 * 30, // 30 dias

    /*
    |---------------------------------------------------------------------------
    | Timeout SEFAZ ConsultaCadastro (ADR 0186 §Invariante #11 — hardening 2026-05-23)
    |---------------------------------------------------------------------------
    |
    | Connect timeout em segundos. sped-common adiciona +20s ao soaptimeout pro
    | CURLOPT_TIMEOUT total. Valor 4 = conecta em 4s OU falha + total request 24s.
    |
    | Default sped-common era 20 (conecta 20s + total 40s) — drawer 760 travava
    | em SEFAZ-RS lerda. Frontend complementa com AbortController 8s
    | (IdentificacaoTab.handleCnpjLookup) — cancela ANTES do backend terminar
    | se SEFAZ conectou mas está demorando demais.
    |
    */
    'sefaz_consulta_cadastro_timeout_seconds' => env('FISCAL_SEFAZ_TIMEOUT_S', 4),

    /*
    |---------------------------------------------------------------------------
    | Timeout frontend AbortController (ms) — IdentificacaoTab.handleCnpjLookup
    |---------------------------------------------------------------------------
    |
    | Drawer 760 abort do fetch SEFAZ após N ms. Limite UX — se SEFAZ não
    | responder, drawer mostra badge "demorou demais" + usuário preenche manual.
    |
    | Exposto via Inertia share() pro front consumir.
    |
    */
    'sefaz_consulta_cadastro_frontend_timeout_ms' => env('FISCAL_SEFAZ_FRONTEND_TIMEOUT_MS', 8000),

    /*
    |---------------------------------------------------------------------------
    | Health-check cert (ADR 0186 fase 6 — não obrigatório no PR inicial)
    |---------------------------------------------------------------------------
    |
    | Cron `php artisan fiscal:cert-health-check` alerta business quando cert
    | próximo de vencer. Threshold em dias.
    |
    */
    'cert_health_check_alert_days' => env('FISCAL_CERT_HEALTH_ALERT_DAYS', 30),

    /*
    | Aviso por e-mail ao dono da empresa quando o certificado A1 entra numa faixa de
    | vencimento (30, 15, 7, 1 dia e vencido) — uma vez por faixa. Nasce DESLIGADO: é
    | e-mail saindo do sistema; ligar é decisão [W].
    */
    'cert_aviso_email' => (bool) env('FISCAL_CERT_AVISO_EMAIL', false),

    /*
    |---------------------------------------------------------------------------
    | Feature flag SPED simples_only (Onda ESTABILIZAR 2026-05-25)
    |---------------------------------------------------------------------------
    |
    | Audit sênior 2026-05-25 §"Surpresa estratégica" achou 6 hardcodes Tier-0
    | em SpedIcmsIpiGeneratorService (NCM 00000000, CST 102, CFOP 5102, ALIQ 0,
    | COD_MUN, COD_PART) que funcionam ACIDENTALMENTE pra Simples Nacional sem
    | crédito ICMS. Quebram na primeira venda interestadual contribuinte
    | (CFOP 6102 com ICMS-ST) — multa fiscal pra Larissa biz=4.
    |
    | Enquanto GAP-FISCAL-003 (integrar MotorTributarioService no SPED) não
    | elimina os hardcodes, esta flag bloqueia download SPED em prod default.
    | Override per-business via setting futuro (não nesta wave — Wagner libera
    | manualmente via .env quando Larissa estiver pronta).
    |
    | Hard-fail no SpedController::gerar quando true (HTTP 503 explicativo).
    | Visualização /fiscal/sped (página) continua funcionando — só bloqueia
    | download .txt CONFAZ.
    |
    | Default: true em produção (proteção R1 audit sênior).
    |
    */
    'sped_simples_only_lock' => env('FISCAL_SPED_SIMPLES_ONLY_LOCK', true),

    /*
    | A saída da trava, desligada: com ela, a empresa que ligou o SPED lido das notas (`sped_das_notas`) baixa o mês em
    | que todas as notas batem com o arquivo. A trava acima segue valendo para o gerador antigo. Ligar é decisão de [W],
    | depois de um arquivo aceito no programa da Receita.
    */
    'sped_liberar_conferido' => env('FISCAL_SPED_LIBERAR_CONFERIDO', false),

    /*
    | MDF-e e CT-e com validade fiscal (ADR 0444, item 4). Desligada: mesmo na empresa que emite NF-e em produção, os dois
    | vão para a homologação, numa série só de teste. Ligar é decisão de [W], e antes a empresa que já emitia em outro
    | sistema precisa dizer o último número dela, porque aqui a série 1 começa no 1.
    */
    'transporte_producao' => env('FISCAL_TRANSPORTE_PRODUCAO', false),

    /**
     * `paymentgateway:inter-conferir-boletos` em toda empresa com boleto do Inter em aberto, e não só nas
     * de `boleto_fatura_recorrente_business_ids`. DESLIGADA: consulta o banco e baixa o que ele diz que foi
     * pago. Antes, rode o comando com --business=N --dry-run. Ligar é decisão [W].
     */
    'inter_conferir_todas' => env('PAYMENTGATEWAY_INTER_CONFERIR_TODAS', false),

    /**
     * Boleto do C6 pago no banco vira baixa pela conferência (UC-COB-33 e 35): a rotina
     * `paymentgateway:c6-conferir-boletos` de hora em hora e o botão "Consultar" do detalhe da Cobrança. DESLIGADA:
     * a rotina não roda, e o botão só diz que foi pago. Antes, rode o comando com --business=N --dry-run. Ligar é decisão [W].
     */
    'c6_conferir_boletos' => env('PAYMENTGATEWAY_C6_CONFERIR_BOLETOS', false),

    /**
     * A mensalidade usa o valor e o ciclo editados na assinatura, e não os do plano. DESLIGADA: muda quanto
     * se cobra de quem tem os dois diferentes. Liste antes com `rb:conferir-assinaturas`. Ligar é decisão [W].
     */
    'fatura_usa_valor_da_assinatura' => env('RB_FATURA_USA_VALOR_DA_ASSINATURA', false),
];
