<?php

return [
    'name' => 'NFSe',
    'module_version' => '0.1.0',

    /**
     * Ambiente SN-NFSe: homologacao | producao
     * Sobrescrito por NFSE_AMBIENTE no .env
     */
    'ambiente' => env('NFSE_AMBIENTE', 'homologacao'),

    /**
     * Caminho do certificado A1 (.pfx) — relativo a storage_path()
     * Ex.: storage/certs/oimpresso.pfx
     */
    'cert_path' => env('NFSE_CERT_PATH', ''),

    /**
     * Senha do certificado A1
     */
    'cert_senha' => env('NFSE_CERT_SENHA', ''),

    /**
     * Endpoints do Sistema Nacional NFSe
     * Ref: https://www.gov.br/nfse (documentação técnica)
     */
    'endpoints' => [
        // Base da API do Emissor Público Nacional; o adapter acrescenta /nfse (R-NFSE-005).
        'homologacao' => 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional',
        'producao'    => 'https://sefin.nfse.gov.br/SefinNacional',
    ],

    /**
     * Algoritmo da assinatura XMLDSig da DPS: 'sha256' (padrão) ou 'sha1'. O XSD
     * oficial não restringe; se a 1ª emissão em homologação mostrar que a Sefin só
     * aceita SHA-1, troque o valor aqui (R-NFSE-005). Sem env(): o Larastan proíbe
     * env() fora de config/ e a ADR 0409 não deixa crescer o baseline.
     */
    'assinatura_algoritmo' => 'sha256',

    /**
     * Código IBGE do município padrão (Tubarão-SC = 4218707)
     */
    'municipio_ibge_default' => env('NFSE_MUNICIPIO_IBGE', '4218707'),

    /**
     * Base do intervalo entre as retentativas de timeout no NfseEmissaoService
     * (base, 2×base, 4×base segundos). Os testes usam 0.
     */
    'backoff_base_segundos' => 1,

    /**
     * US-FIN-091 CU-BJ-04 — manda ao tomador, por e-mail, o PDF da NFS-e autorizada, o XML e os
     * boletos em aberto anexados (job `EnviarNfseAoTomadorJob`). Nasce DESLIGADO: ligar em
     * produção é decisão [W]. Ligado, vai sempre, mesmo para quem recusou avisos (D5).
     */
    'email_ao_tomador' => (bool) env('NFSE_EMAIL_AO_TOMADOR', false),

    /*
     * IBS e CBS na NFS-e de ME e EPP do Simples, pela competência da nota: Ato Conjunto RFB/CGIBS nº 4/2026,
     * art. 1º, § 1º, na redação do nº 7/2026. Os quatro subitens e as plataformas digitais ficam para março.
     */
    'ibscbs_simples' => [
        'desde' => '2027-01-01',
        'depois' => '2027-03-01',
        'subitens_depois' => ['1.03', '1.05', '1.09', '16.01'],
    ],
];
