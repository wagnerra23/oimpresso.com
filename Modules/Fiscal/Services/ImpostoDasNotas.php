<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use App\Contracts\Fiscal\ImpostosDasNotas;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * Imposto do relatório lido das notas (US-REL-002): o que foi para a SEFAZ, nunca uma conta nova. Saída = notas que a
 * empresa emitiu e a SEFAZ autorizou; entrada = nota do fornecedor que virou compra recebida, como no SPED.
 */
final class ImpostoDasNotas implements ImpostosDasNotas
{
    /** Coluna do relatório => campos do total da nota somados nela. */
    private const IMPOSTOS = [
        'icms' => ['vICMS'], 'st' => ['vST', 'vFCPST'], 'difal' => ['vICMSUFDest', 'vFCPUFDest'],
        'ipi' => ['vIPI'], 'pis' => ['vPIS'], 'cofins' => ['vCOFINS'],
    ];

    private const NOMES = ['icms' => 'ICMS', 'st' => 'ICMS-ST', 'difal' => 'Difal', 'ipi' => 'IPI', 'pis' => 'PIS', 'cofins' => 'Cofins'];

    /** @return list<array{id: string, nome: string}> */
    public static function colunas(): array
    {
        return array_map(fn (string $id) => ['id' => $id, 'nome' => self::NOMES[$id]], array_keys(self::IMPOSTOS));
    }

    /**
     * @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros
     * @param  list<int>|null  $locais  as lojas da pessoa; nulo = todas
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function pagina(int $businessId, bool $entrada, array $filtros, ?array $locais, int $porPagina = 25): LengthAwarePaginator
    {
        return $this->consulta($businessId, $entrada, $filtros, $locais)->paginate($porPagina)->withQueryString()
            ->through(fn (Model $n) => $this->linha($n, $entrada));
    }

    /**
     * Todas as linhas, para o arquivo. Lê um XML de cada vez.
     *
     * @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros
     * @param  list<int>|null  $locais
     * @return Collection<int, array<string, mixed>>
     */
    public function todas(int $businessId, bool $entrada, array $filtros, ?array $locais): Collection
    {
        return $this->consulta($businessId, $entrada, $filtros, $locais)->get()->toBase()->map(fn (Model $n) => $this->linha($n, $entrada));
    }

    /** @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros */
    private function consulta(int $businessId, bool $entrada, array $filtros, ?array $locais): Builder
    {
        $periodo = [$filtros['start_date'].' 00:00:00', $filtros['end_date'].' 23:59:59'];
        $transacoes = fn () => DB::table('transactions')->where('business_id', $businessId)->select('id');
        $loja = $filtros['location_id'] === '' ? $locais : [(int) $filtros['location_id']];
        if ($loja !== null && $locais !== null) {
            $loja = array_values(array_intersect($loja, $locais));
        }

        if ($entrada) {
            return NfeDfeRecebido::query()->where('nfe_dfe_recebidos.business_id', $businessId)
                ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'nfe_dfe_recebidos.transaction_id')->on('t.business_id', '=', 'nfe_dfe_recebidos.business_id'))
                ->where('t.type', 'purchase')->where('t.status', 'received')->whereBetween('t.transaction_date', $periodo)
                ->when($loja !== null, fn ($q) => $q->whereIn('t.location_id', $loja))
                ->when($filtros['contact_id'] !== '', fn ($q) => $q->where('t.contact_id', (int) $filtros['contact_id']))
                ->orderBy('t.transaction_date')->orderBy('nfe_dfe_recebidos.id')->select('nfe_dfe_recebidos.*', 't.transaction_date as entrou_em');
        }

        return NfeEmissao::query()->where('nfe_emissoes.business_id', $businessId)->where('nfe_emissoes.status', 'autorizada')->whereIn('nfe_emissoes.modelo', ['55', '65'])
            ->whereBetween('nfe_emissoes.emitido_em', $periodo)
            // A loja da nota só existe nas novas; nas outras, vale a da venda.
            ->when($loja !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('nfe_emissoes.location_id', $loja)
                ->orWhere(fn ($q) => $q->whereNull('nfe_emissoes.location_id')->whereIn('nfe_emissoes.transaction_id', $transacoes()->whereIn('location_id', $loja)))))
            ->when($filtros['contact_id'] !== '', fn ($q) => $q->whereIn('nfe_emissoes.transaction_id', $transacoes()->where('contact_id', (int) $filtros['contact_id'])))
            ->orderByDesc('nfe_emissoes.emitido_em')->orderByDesc('nfe_emissoes.id');
    }

    /** @return array<string, mixed> */
    private function linha(Model $n, bool $entrada): array
    {
        $caminho = (string) $n->getAttribute('xml_path');
        $xml = ArquivoFiscal::ler($caminho);
        if ($xml === null && $entrada && $caminho !== '') {
            $disco = Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
            $xml = $disco->exists($caminho) ? (string) $disco->get($caminho) : null;
        }
        $nota = NotaNoSped::ler($xml, $entrada);
        $aviso = match (true) {
            $nota === null => 'Sem o XML: o imposto desta nota não entra na soma.',
            preg_match('#<tpAmb>2</tpAmb>#', (string) $xml) === 1 => 'Nota de teste: não entra na soma.',
            ! $entrada && $nota->entrada => 'Nota de entrada emitida pela empresa, como devolução de cliente: não entra na soma.',
            default => '',
        };
        $conta = $nota !== null && $aviso === '';

        return [
            'quando' => (string) $n->getAttribute($entrada ? 'entrou_em' : 'emitido_em'),
            'referencia' => $nota !== null ? "{$nota->numero}/{$nota->serie}" : ($entrada ? (string) $n->getAttribute('chave_44') : $n->getAttribute('numero').'/'.$n->getAttribute('serie')),
            'contato' => $nota?->participante['nome'] ?: (string) $n->getAttribute('nome_emitente'),
            'documento' => $nota === null ? '' : ($nota->participante['cnpj'] ?: $nota->participante['cpf']),
            'total' => $conta ? $nota->total['vNF'] / 100 : 0.0,
            'impostos' => array_map(fn (array $campos) => $conta ? array_sum(array_map(fn (string $c) => $nota->total[$c], $campos)) / 100 : 0.0, self::IMPOSTOS),
            'aviso' => $aviso,
        ];
    }
}
