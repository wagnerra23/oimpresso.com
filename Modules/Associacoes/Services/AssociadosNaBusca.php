<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Contracts\Busca\FonteDePessoas;
use App\Support\Busca\FiltroDePessoa;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Associacoes\Entities\Associada;

/**
 * Associados na busca global (PR U2 · U2-02): o mesmo portão das telas da associação (pacote +
 * `associacoes.access`) e o mesmo alcance da lista (`restringir`). Leva à ficha única (U1). Só nome e
 * o final do celular ou do CPF — nada de saúde.
 */
final class AssociadosNaBusca implements FonteDePessoas
{
    public function __construct(private readonly AssociacoesAcesso $acesso) {}

    public function buscar(Authenticatable $user, int $businessId, string $busca, int $limite): array
    {
        if (! $this->acesso->liberado($user, $businessId)) {
            return [];
        }
        $q = Associada::query()->where('assoc_associadas.business_id', $businessId)
            ->join('contacts', 'contacts.id', '=', 'assoc_associadas.contact_id')
            ->where('contacts.business_id', $businessId);
        $this->acesso->restringir($q, $user);
        FiltroDePessoa::aplicar($q, $busca);

        return $q->orderBy('contacts.name')->limit($limite)
            ->get(['assoc_associadas.id', 'assoc_associadas.situacao', 'contacts.name', 'contacts.mobile', 'contacts.tax_number'])
            ->map(function ($a) {
                $detalhe = array_filter([
                    ($f = FiltroDePessoa::final((string) $a->getAttribute('mobile'), 4)) !== null ? 'celular final '.$f : null,
                    ($c = FiltroDePessoa::final((string) $a->getAttribute('tax_number'), 2)) !== null ? 'CPF final '.$c : null,
                ]);

                return [
                    'id' => (int) $a->id,
                    'nome' => (string) $a->getAttribute('name'),
                    'detalhe' => ($a->situacao === 'desligada' ? 'Associado desligado' : 'Associado').($detalhe === [] ? '' : ' · '.implode(' · ', $detalhe)),
                    'href' => '/associacoes/associados/'.(int) $a->id,
                ];
            })->values()->all();
    }
}
