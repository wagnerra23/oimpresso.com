<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * O que segura a finalização de uma ordem (US-ESTOQUE-012), nas empresas que ligaram: produto com ficha de inspeção só entra
 * no estoque com a última inspeção aprovada, e ordem com parte fora, no terceiro, espera a volta.
 */
final class LiberacaoDaOrdem
{
    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /**
     * @param int|null $ordemId nulo quando a ordem está nascendo já finalizada
     * @param float $continua o que fica em rascunho quando só uma parte termina
     */
    public function exigir(int $empresa, ?int $ordemId, int $variacao, float $continua = 0.0): void
    {
        if ($this->regras->ligada($empresa, 'inspecao_na_fabricacao') && DB::table('mfg_fichas_inspecao')->where('business_id', $empresa)->where('variation_id', $variacao)->exists()) {
            $ultima = $ordemId === null ? null : DB::table('mfg_inspecoes')->where('business_id', $empresa)->where('transaction_id', $ordemId)->orderByDesc('id')->value('aprovada');
            if ($ultima === null) {
                throw new DomainException('Este produto tem ficha de inspeção. Salve a ordem em rascunho e faça a inspeção antes de finalizar.');
            }
            if (! $ultima) {
                throw new DomainException('A última inspeção desta ordem reprovou. Corrija, inspecione de novo e só então finalize.');
            }
        }
        if ($ordemId !== null && $this->regras->ligada($empresa, 'fabricacao_em_terceiro')) {
            $fora = (float) DB::table('mfg_remessas')->where('business_id', $empresa)->where('transaction_id', $ordemId)->sum(DB::raw('quantidade - voltou - perdida'));
            if ($fora > max(0.0, $continua) + 0.00005) {
                throw new DomainException('Ainda há '.rtrim(rtrim(number_format($fora, 4, ',', '.'), '0'), ',').' desta ordem fora, no terceiro. Registre a volta antes de finalizar.');
            }
        }
    }

    /** Por que a ordem não pode ser excluída (US-ESTOQUE-032); nulo quando pode, ou quando a empresa não ligou a regra. */
    public function recusaDeExcluir(int $empresa, int $ordemId): ?string
    {
        if (! $this->regras->ligada($empresa, 'fabricacao_em_terceiro') || ! $this->regras->ligada($empresa, 'perda_no_terceiro')) {
            return null;
        }
        $remessas = fn () => DB::table('mfg_remessas')->where('business_id', $empresa)->where('transaction_id', $ordemId);

        return match (true) {
            $remessas()->whereRaw('quantidade - voltou - perdida > 0')->exists() => 'Há peça desta ordem no terceiro. Registre a volta antes de excluir.',
            $remessas()->whereNotNull('perda_cobrada_em')->whereNull('perda_descobrada_em')->exists() => 'A perda desta ordem foi cobrada do terceiro. Cancele a cobrança antes de excluir.',
            default => null,
        };
    }
}
