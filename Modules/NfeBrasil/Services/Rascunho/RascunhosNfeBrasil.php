<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Rascunho;

use App\Contracts\Fiscal\RascunhosDeNota;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeRascunho;
use Modules\NfeBrasil\Support\CnpjDoEmitente;

/**
 * Guarda a nota da loja em rascunho (contrato {@see RascunhosDeNota}). Não transmite: isso é `TransmissaoDoRascunho`, no clique da
 * pessoa. Tier 0 (ADR 0093): empresa explícita em toda consulta.
 */
final class RascunhosNfeBrasil implements RascunhosDeNota
{
    /** Nota que existe ou pode existir na SEFAZ: o rascunho dela não muda nem sai. */
    public const VALENDO = ['pendente', 'enviando', 'erro_envio', 'autorizada', 'contingencia'];

    public function __construct(private readonly MontadorDeRascunho $montador) {}

    public function falta(int $businessId): array
    {
        if (! app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, 'fiscal_module', 'superadmin_package')) {
            return ['O plano da empresa não tem o módulo Fiscal.'];
        }
        $falta = [];
        if (! NfeBusinessConfig::where('business_id', $businessId)->exists()) {
            $falta[] = 'A tributação da empresa ainda não foi configurada (Fiscal › Tributação).';
        }
        if (CnpjDoEmitente::resolver($businessId) === null) {
            $falta[] = 'A empresa está sem CNPJ no cadastro (Fiscal › Certificado).';
        }

        return $falta;
    }

    public function preparar(int $businessId, array $pedido): array
    {
        return DB::transaction(function () use ($businessId, $pedido) {
            $chave = ['business_id' => $businessId, 'origem' => $pedido['origem'], 'origem_id' => $pedido['origem_id']];
            // insertOrIgnore + trava: dois cliques preparam o mesmo rascunho, nunca dois.
            DB::table('nfe_rascunhos')->insertOrIgnore($chave + ['tipo' => $pedido['tipo'], 'titulo' => mb_substr($pedido['titulo'], 0, 120), 'location_id' => $pedido['location_id'],
                'pedido' => json_encode($pedido), 'created_by' => $pedido['user_id'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $r = NfeRascunho::where($chave)->lockForUpdate()->firstOrFail();
            if ($this->notaValendo($r) === null) {
                $r->fill(['tipo' => $pedido['tipo'], 'titulo' => mb_substr($pedido['titulo'], 0, 120), 'location_id' => $pedido['location_id'], 'situacao' => NfeRascunho::RASCUNHO,
                    'pedido' => $pedido, 'nfe_emissao_id' => null]);
                $this->conferir($r);
            }

            return $this->ver($r, $this->notaValendo($r));
        });
    }

    /** Refaz a conta e grava valor, CFOP e o que falta. Devolve a montagem inteira. @return array<string, mixed> */
    public function conferir(NfeRascunho $r): array
    {
        $m = $this->montador->montar($r);
        $r->fill(['valor' => $m['valor'], 'cfop' => $m['cfop'], 'pendencias' => $m['pendencias'], 'avisos' => $m['avisos']])->save();

        return $m;
    }

    public function descartar(int $businessId, string $origem, int $origemId): void
    {
        $r = NfeRascunho::where('business_id', $businessId)->where('origem', $origem)->where('origem_id', $origemId)->first();
        if ($r !== null && $this->notaValendo($r) === null) {
            $r->update(['situacao' => NfeRascunho::DESCARTADO]);
        }
    }

    public function situacoes(int $businessId, string $origem, array $origemIds): array
    {
        $rascunhos = NfeRascunho::where('business_id', $businessId)->where('origem', $origem)->whereIn('origem_id', $origemIds)->get();
        $saida = [];
        foreach ($rascunhos as $r) {
            $saida[(int) $r->origem_id] = $this->ver($r, $this->notaValendo($r));
        }

        return $saida;
    }

    public function itens(int $businessId, string $origem, int $origemId): array
    {
        $r = NfeRascunho::where('business_id', $businessId)->where('origem', $origem)->where('origem_id', $origemId)->first();

        return array_map(fn (array $i) => ['product_id' => (int) $i['product_id'], 'variation_id' => (int) $i['variation_id'], 'quantidade' => (float) $i['quantidade'],
            'valor_unitario' => (float) $i['valor_unitario']], array_values((array) ($r?->pedido['itens'] ?? [])));
    }

    /**
     * A emissão deste rascunho que vale ou pode valer. Procura também pela marca na emissão: se o servidor caiu depois do envio, o
     * rascunho não ficou sabendo da nota.
     */
    public function notaValendo(NfeRascunho $r): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $r->business_id)->whereIn('status', self::VALENDO)
            ->where(fn ($q) => $q->where('metadata->rascunho->id', (int) $r->id)->when($r->nfe_emissao_id !== null, fn ($w) => $w->orWhere('id', $r->nfe_emissao_id)))
            ->orderByDesc('id')->first();
    }

    /** @return array{id: int, situacao: string, numero: ?int, status: ?string, emitida_em: ?string, valor: float, cfop: ?string, pendencias: list<string>, avisos: list<string>} */
    private function ver(NfeRascunho $r, ?NfeEmissao $nota): array
    {
        $vale = $nota !== null;
        // Transmitida, e a nota não vale mais (cancelada ou inutilizada): solta a operação e pode ser preparada de novo.
        $situacao = $vale ? NfeRascunho::EMITIDA : ($r->situacao === NfeRascunho::EMITIDA ? 'cancelada' : $r->situacao);

        return ['id' => (int) $r->id, 'situacao' => $situacao, 'numero' => $vale ? (int) $nota->getAttribute('numero') : null, 'status' => $nota?->status,
            'emitida_em' => $vale ? substr((string) ($nota->getAttribute('emitido_em') ?? $nota->getAttribute('created_at')), 0, 10) : null, 'valor' => (float) $r->valor, 'cfop' => $r->cfop,
            'pendencias' => $vale ? [] : (array) $r->pendencias, 'avisos' => $vale ? [] : (array) $r->avisos];
    }
}
