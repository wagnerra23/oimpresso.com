<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Ferramenta cujas linhas podem virar CARTÃO de proposta do motor (cobrar, lembrar, reativar,
 * avisar o cliente da OS atrasada). O trabalhador nunca age: a linha vira um cartão normal, que
 * passa pelo sim do dono, pelos degraus de confiança e pela chave de envio como qualquer outro.
 *
 * O cartão nasce pelo MESMO caminho do motor (a candidata da fonte, ou a cobrança pedida pelo dono),
 * com as mesmas travas (não cobrar, já falei com ele, cartão vivo, OS atrasada).
 */
interface ProponeCartoes
{
    /** cobrar | lembrar | reativar | avisar_os */
    public function acao(): string;

    /**
     * @param  array<string, int|string>  $args  os mesmos argumentos da leitura
     * @param  array<string, mixed>  $extra  campos a mais na explicação do cartão (ex.: `trabalho_id`)
     * @return array{status: string, tarefa: ?Tarefa}  status: criada | proposta | aprovada | parqueada |
     *   sem_linha | nao_cobrar | ja_falei | os_atrasada | sem_cadastro
     */
    public function propor(int $businessId, array $args, string $chave, CarbonImmutable $hoje, array $extra): array;
}
