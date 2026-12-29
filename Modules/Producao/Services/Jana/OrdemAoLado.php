<?php

declare(strict_types=1);

namespace Modules\Producao\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Services\Jana\RascunhosAoLado;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Exceptions\ApontamentoRecusado;
use Modules\Producao\Services\FichaDaOrdem;

/** A OS por item (`pcp_ordens`) ao lado da conversa da Jana, com os portões de `/producao/ordens/{id}`. */
final class OrdemAoLado implements FichaAoLado
{
    public function __construct(private readonly FichaDaOrdem $fichas, private readonly ModuleUtil $modulos) {}

    public function tipo(): string
    {
        return 'op';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        $pacote = $usuario->can('superadmin') || $this->modulos->hasThePermissionInSubscription($businessId, 'producao_module');
        if (! $pacote || ! $usuario->can('producao.access')) {
            return null;
        }
        try {
            ['os' => $os, 'etapas' => $etapas] = $this->fichas->montar($businessId, $id);
        } catch (ApontamentoRecusado $e) {
            if ($e->codigo === ApontamentoRecusado::NAO_ENCONTRADO) {
                return null;
            }
            throw $e;
        }

        // A mesma "etapa atual" da gaveta da venda: a iniciada ou, sem nenhuma, a próxima pendente.
        $etapas = collect($etapas);
        $atual = $etapas->firstWhere('status', 'iniciada') ?? $etapas->firstWhere('status', 'pendente');
        // UC-JUNICA-36: com o material que a Jana preencheu para esta pessoa, a baixa é no Apontamento.
        // Sem a tabela dos rascunhos (base que não rodou a migração da Jana), a ficha segue a de sempre.
        $material = $usuario instanceof User && Schema::hasTable('jana_rascunhos')
            && app(RascunhosAoLado::class)->aberto($businessId, (int) $usuario->id, 'op', $id) !== null;

        return new Ficha(
            caminho: 'Produção › Quadro',
            titulo: $os['numero'],
            campos: Ficha::campos([
                ['cliente', 'Cliente', (string) $os['cliente']],
                ['item', 'Item', (string) $os['produto']],
                ['prazo', 'Prazo', $os['prazo'] !== null ? Carbon::parse($os['prazo'])->format('d/m/Y') : ''],
                ['situacao', 'Situação', (string) $os['situacao_nome']],
                ['etapa', 'Etapa', (string) ($atual['nome'] ?? '')],
                ['venda', 'Venda', (string) $os['venda']],
            ]),
            href: $material ? '/producao/apontamento' : "/producao/ordens/{$id}",
            rotuloDoLink: $material ? 'Baixar no apontamento' : 'Abrir na Produção',
        );
    }
}
