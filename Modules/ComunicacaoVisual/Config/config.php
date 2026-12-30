<?php

return [
    'name' => 'ComunicacaoVisual',

    /*
     * CNAE principal deste vertical: 1813-0/01 — indústria gráfica rápida e comunicação visual.
     * Concorrentes: Mubisys, Zênite, Calcgraf.
     * Diferencial: cálculo m² + PCP gráfico + apontamento + NFe-de-boleto-pago + IA conversacional.
     */
    'cnae' => '1813-0/01',

    /*
     * Unidade padrão de medida para orçamento (m²).
     * Configurável por business futuramente.
     */
    'unidade_medida_default' => 'm2',

    /*
     * Dias de validade do link do protocolo da instalação que vai ao cliente (UC-PCV-25 · 1d).
     * Passado o prazo o link expira; o protocolo continua na tela da instalação para quem tem login.
     * Valor fixo, sem env(): a regra do Larastan (ratchet do PHPStan) só aceita env() dentro de config/
     * na raiz. Para mudar, edite aqui ou publique o config do módulo.
     */
    'protocolo_link_dias' => 7,

    /*
     * Tamanho de cada arquivo de arte, em MB (UC-CVARQ-08). É o teto que o módulo Arquivos e a mídia da Fisio já usam,
     * abaixo dos 64 MB do public/.user.ini. A tela manda um arquivo por vez. Valor fixo, sem env(): mesma razão acima.
     */
    'arte_max_mb' => 50,

    /*
     * B1 da auditoria de uso (2026-12-06): a OS concluída vira UMA venda do core (Services/OsViraVenda).
     * Nasce DESLIGADA; ligar é decisão do [W] depois de ver a tabela antes→depois (regra mestre de valor).
     * Esta chave vale para o servidor inteiro e segue desligada. Por empresa quem liga é a função `faturar_os`
     * (`comvis_recursos`), que nasce ligada em quem tem o pacote desde 2026-12-30 (US-COMVIS-088, decisão [W]).
     *
     * A venda usa dois produtos que a empresa cadastra no core, achados pelo SKU:
     *  - sku_material: as peças do orçamento (material + acabamentos) e os adicionais → NF-e (ICMS);
     *  - sku_servico:  a instalação → NFS-e (ISS).
     * TODO(contador · US-COMVIS-006): a natureza fiscal desses dois produtos, o item da LC 116, CFOP,
     * CST e alíquota da tabela do CNAE 1813 são do contador (D-NATUREZA, [W] 2026-10-06). Este módulo
     * só marca o produto como `pendente` e nunca decide imposto.
     * Valor fixo, sem env(): mesma razão do `protocolo_link_dias`.
     */
    'faturamento' => [
        'ligado'       => false,
        'sku_material' => 'CV-MATERIAL',
        'sku_servico'  => 'CV-SERVICO',
    ],
];
