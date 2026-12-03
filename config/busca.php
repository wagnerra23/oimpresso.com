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
    // Buscas com número (telefone/CPF) por pessoa por minuto, somando a busca global e a lista de
    // pacientes: impede reconstruir um número por tentativas. Busca só por nome não conta.
    'por_minuto_com_numero' => 20,
];
