<?php

/*
| Busca global de pessoas (PR U2 · U2-02): uma fonte por espaço (config/espacos.php). Empresa fora
| de espaço não tem a busca de pessoas (o ERP segue com a sua paleta de comandos).
*/
return [
    'fontes' => [
        'associacao' => \Modules\Associacoes\Services\AssociadosNaBusca::class,
        'clinica' => \Modules\Clinica\Services\PacientesNaBusca::class,
    ],
    'limite' => 8,
];
