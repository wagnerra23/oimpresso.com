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
    // Buscas com número VÁLIDO por pessoa por minuto — os 4 últimos do celular, o celular completo (10 a
    // 13 dígitos) ou o CPF/CNPJ completo —, somando a busca global e a lista de pacientes. Número de
    // outro tamanho não compara e não conta; busca só por nome não conta.
    'por_minuto_com_numero' => 20,
];
