<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Lgpd;

use App\Contracts\Privacidade\ApagaDadosDaPessoa;
use App\Contracts\Privacidade\ApagaPessoasDaEmpresa;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Pedido de apagar feito na ficha do cliente: leva o CPF ao DsrService, que limpa as conversas e lembranças da Jana. */
final class ApagaDadosNaJana implements ApagaDadosDaPessoa, ApagaPessoasDaEmpresa
{
    public function __construct(private readonly DsrService $dsr) {}

    public function apagar(int $businessId, int $contactId, ?string $documento): array
    {
        if (! in_array(strlen((string) $documento), [11, 14], true)) {
            return ['Conversas com a Jana ('.self::SEM_CPF.')' => 0]; // UC-VLOJ-531: não é o mesmo que não ter nada
        }
        $r = $this->dsr->esquecerTitular((string) $documento, $businessId);
        if ($r->status === 'failed') {
            throw new RuntimeException('Jana: '.$r->errorMessage);
        }

        return ['Conversas com a Jana' => (int) array_sum(array_column($r->refsByEntity, 'rows_matched'))];
    }

    /** Conversa, lembrança, rascunho e resposta guardada: tudo o que a equipe escreveu à Jana pode citar alguém. */
    public function apagarDaEmpresa(int $businessId): int
    {
        $da = fn (string $tabela) => DB::table($tabela)->where('business_id', $businessId);
        $n = DB::table('jana_mensagens')->whereIn('conversa_id', $da('jana_conversas')->select('id'))->delete();
        $da('jana_conversas')->update(['titulo' => null]);
        foreach (['jana_memoria_facts', 'jana_cache_semantico', 'jana_rascunhos'] as $tabela) {
            $n += $da($tabela)->delete();
        }

        return $n;
    }
}
