<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\NomesDaListaUnificada;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * UC-FUNI-46: mudar o vencimento de uma conta recebida (ou paga) em parte muda o prazo do que falta, e não o mês do que já
 * entrou. O título guarda, para cada baixa que já tinha, o vencimento que valia. A baixa não muda: ela é append-only.
 */
final class MesDoRecebido
{
    /** `metadata` do título: [id da baixa => vencimento que valia quando ela entrou]. */
    private const CHAVE = 'recebido_vencia';

    public static function vigiar(): void
    {
        Titulo::updating(function (Titulo $t): void {
            $original = (array) json_decode((string) $t->getRawOriginal('metadata'), true);
            $guardado = (array) ($original[self::CHAVE] ?? []);
            $vencia = $guardado;
            // Conta que está e continua encerrada não tem o que falta: segue inteira o vencimento, como sempre.
            $encerrada = in_array($t->getRawOriginal('status'), ['quitado', 'cancelado'], true) && in_array($t->status, ['quitado', 'cancelado'], true);
            // O plano de parcelas nascendo põe o primeiro prazo da conta: ninguém mudou prazo nenhum.
            $planoNascendo = isset(($t->metadata ?? [])[TituloAutoService::VENCIMENTO_DO_PLANO]) && ! isset($original[TituloAutoService::VENCIMENTO_DO_PLANO]);
            if ($t->isDirty('vencimento') && ! $encerrada && ! $planoNascendo && $t->getRawOriginal('vencimento') !== null) {
                $data = substr((string) $t->getRawOriginal('vencimento'), 0, 10);
                TituloBaixa::semEstornadas(TituloBaixa::withoutGlobalScope(BusinessScopeImpl::class))
                    ->where('business_id', $t->business_id)->where('titulo_id', $t->id)->pluck('id')
                    ->each(function ($id) use (&$vencia, $data): void {
                        $vencia[(int) $id] ??= $data;
                    });
            }
            // Quem regrava a conta a partir da origem monta o metadata do zero: o que estava guardado volta.
            if ($vencia !== [] && (array) (($t->metadata ?? [])[self::CHAVE] ?? []) !== $vencia) {
                $t->setAttribute('metadata', array_replace((array) ($t->metadata ?? []), [self::CHAVE => $vencia]));
            }
        });
    }

    /** @return array<int, string> baixa => vencimento em que ela conta; quase sempre vazio */
    public static function mudaram(int $businessId): array
    {
        // A procura por texto vem antes de propósito: quase nenhuma conta tem a chave, e abrir o JSON de todas custa cinco vezes mais.
        return Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
            ->whereRaw("INSTR(metadata, BINARY '".self::CHAVE."') > 0")->whereNotNull('metadata->'.self::CHAVE)->pluck('metadata')
            ->reduce(fn (array $tudo, $meta) => $tudo + (array) ($meta[self::CHAVE] ?? []), []);
    }

    /**
     * Baixas do período pelo vencimento: o do título, menos nas que guardaram o seu.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<TituloBaixa>  $baixas
     * @param  array<int, string>  $mudaram
     * @param  \Closure  $doTitulo  recebe a consulta do título e põe o filtro de vencimento
     * @param  \Closure|null  $sempre  o que vale para o título de toda baixa (tipo, situação, alcance). Vai na mesma
     *   subconsulta do vencimento: separado, o banco lê todas as baixas da empresa em vez de usar o índice.
     */
    public static function filtrar($baixas, array $mudaram, string $de, string $ate, \Closure $doTitulo, ?\Closure $sempre = null): void
    {
        $sempre ??= fn ($t) => $t;
        if ($mudaram === []) {
            $baixas->whereHas('titulo', function ($t) use ($sempre, $doTitulo): void {
                $sempre($t);
                $doTitulo($t);
            });

            return;
        }
        $dentro = array_keys(array_filter($mudaram, fn (string $dia) => $dia >= $de && $dia <= $ate));
        // Primeiro só as contas que podem entrar (vencem no período ou têm baixa guardada nele); depois, baixa por baixa.
        $contas = $dentro === [] ? [] : TituloBaixa::whereIn('id', $dentro)->distinct()->pluck('titulo_id')->all();
        $baixas->whereHas('titulo', function ($t) use ($sempre, $doTitulo, $contas): void {
            $sempre($t);
            $t->where(fn ($w) => $w->where(fn ($p) => $doTitulo($p))->orWhereIn('fin_titulos.id', $contas));
        });
        $baixas->where(fn ($q) => $q
            ->where(fn ($a) => $a->whereNotIn('fin_titulo_baixas.id', array_keys($mudaram))->whereHas('titulo', $doTitulo))
            ->orWhereIn('fin_titulo_baixas.id', $dentro));
    }

    /**
     * De onde vem a parte recebida no período que não está na lista dele: as contas que agora vencem fora do período.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Titulo>  $titulos  os que a pessoa alcança
     * @param  array<int, string>  $mudaram
     * @return array{valor: float, qtd: int, contas: list<array{id: int, nome: string, vencimento: string, valor: float}>}|null
     */
    public static function deFora(int $businessId, $titulos, string $tipo, array $mudaram, string $de, string $ate): ?array
    {
        $dentro = array_keys(array_filter($mudaram, fn (string $dia) => $dia >= $de && $dia <= $ate));
        if ($dentro === []) {
            return null;
        }
        $baixas = TituloBaixa::semEstornadas(TituloBaixa::where('business_id', $businessId))->whereIn('fin_titulo_baixas.id', $dentro);
        $porConta = SoDinheiro::recebidas($baixas, $businessId)->groupBy('titulo_id')
            ->selectRaw('titulo_id, SUM(valor_baixa + juros + multa - desconto) AS v')->pluck('v', 'titulo_id');
        $contas = (clone $titulos)->whereIn('id', $porConta->keys())->where('tipo', $tipo)->where('status', '!=', 'cancelado')
            ->whereNotBetween('vencimento', [$de, $ate])->orderBy('vencimento')->orderBy('id')->get();
        if ($contas->isEmpty()) {
            return null;
        }
        $nomes = app(NomesDaListaUnificada::class);
        $referencias = $nomes->dosTitulos($businessId, $contas);
        $pessoas = $nomes->pessoas($businessId, $contas);

        return [
            'valor' => round((float) $contas->sum(fn (Titulo $t) => (float) $porConta[$t->id]), 2),
            'qtd' => $contas->count(),
            'contas' => $contas->take(3)->map(fn (Titulo $t) => ['id' => (int) $t->id,
                'nome' => $pessoas[(int) $t->id] ?? strtr((string) ($t->cliente_descricao ?: $t->numero), $referencias[(int) $t->id] ?? []),
                'vencimento' => $t->vencimento->toDateString(), 'valor' => round((float) $porConta[$t->id], 2)])->values()->all(),
        ];
    }
}
