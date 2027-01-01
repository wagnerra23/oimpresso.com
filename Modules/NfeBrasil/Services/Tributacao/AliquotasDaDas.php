<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\NfeBrasil\Models\NfeAliquotaSimples;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * As alíquotas do Simples por competência, digitadas a partir da DAS (US-PROD-032, item 1). O número da DAS é o que
 * vale; a conta pelo Anexo (ApuracaoDasService) só confere. Nada aqui muda nota, DAS do Financeiro ou preço: quem vai
 * ler é a formação de preço.
 */
final class AliquotasDaDas
{
    /** Nenhuma alíquota efetiva passa da nominal mais alta dos Anexos I a V (LC 123/2006): 33%. Pega o 800 no lugar de 8,00. */
    public const MAXIMO = 33.0;

    /**
     * Dados do quadro na Configuração. Nulo para quem não é do Simples e nunca informou alíquota: MEI paga valor fixo,
     * e Lucro Presumido e Real não têm DAS.
     *
     * @return array{linhas:list<array{competencia:string,mercadoria:?float,servico:?float,por:?string}>,esperada:string,atrasada:bool,conferencia:?array{anexo:string,aliquota:float}}|null
     */
    public function quadro(int $businessId): ?array
    {
        $linhas = $this->consulta($businessId)->orderByDesc('competencia')->get();
        $regime = DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime');
        if ($linhas->isEmpty() && $regime !== 'simples') {
            return null;
        }
        $nomes = User::where('business_id', $businessId)->whereIn('id', $linhas->pluck('informado_por')->filter()->unique())->pluck('first_name', 'id');
        $esperada = self::esperada();

        return [
            'linhas' => $linhas->map(fn (NfeAliquotaSimples $l): array => [
                'competencia' => $l->competencia,
                'mercadoria' => $l->mercadoria === null ? null : (float) $l->mercadoria,
                'servico' => $l->servico === null ? null : (float) $l->servico,
                'por' => $nomes[$l->informado_por] ?? null,
            ])->values()->all(),
            'esperada' => $esperada,
            'atrasada' => $linhas->isNotEmpty() && $linhas->first()->competencia < $esperada,
            'conferencia' => $this->conferencia($businessId, (int) substr($esperada, 0, 4)),
        ];
    }

    /**
     * Grava a competência. Repetir o mesmo número não faz nada (clique duplo); número diferente do que está gravado
     * só entra com `$corrigir`, para uma tela velha não trocar o que outra pessoa informou.
     */
    public function salvar(int $businessId, string $competencia, ?float $mercadoria, ?float $servico, User $autor, bool $corrigir = false): void
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia) !== 1 || $competencia > CarbonImmutable::now()->format('Y-m')) {
            throw new InvalidArgumentException('A competência é o mês da DAS, até o mês atual. Exemplo: 11/2026.');
        }
        if ($mercadoria === null && $servico === null) {
            throw new InvalidArgumentException('Informe a alíquota de mercadoria, a de serviço ou as duas.');
        }
        foreach ([$mercadoria, $servico] as $v) {
            if ($v !== null && ($v <= 0 || $v > self::MAXIMO)) {
                throw new InvalidArgumentException('A alíquota do Simples fica acima de 0 e até 33%. Confira a vírgula.');
            }
        }
        DB::transaction(function () use ($businessId, $competencia, $mercadoria, $servico, $autor, $corrigir) {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id'); // dois cliques entram um de cada vez
            $atual = $this->consulta($businessId)->where('competencia', $competencia)->first();
            $novo = ['mercadoria' => self::gravado($mercadoria), 'servico' => self::gravado($servico)];
            $antes = $atual?->only(['mercadoria', 'servico']);
            if ($antes === $novo) {
                return;
            }
            if ($atual !== null && ! $corrigir) {
                throw new InvalidArgumentException('A competência ' . self::mes($competencia) . ' já está na lista com outro número. Use Corrigir na linha dela.');
            }
            $atual ??= new NfeAliquotaSimples(['business_id' => $businessId, 'competencia' => $competencia]);
            $atual->fill($novo + ['informado_por' => $autor->id])->save();
            activity('fiscal.config')->causedBy($autor)
                ->withProperties(['business_id' => $businessId, 'competencia' => $competencia, 'antes' => $antes, 'depois' => $novo])->log('aliquota_da_das.salva');
        });
    }

    /** A DAS mais nova que já pode ter saído é a do mês passado. */
    public static function esperada(): string
    {
        return CarbonImmutable::now()->startOfMonth()->subMonth()->format('Y-m');
    }

    /** O que daria pelo Anexo e pela receita de 12 meses do contador. Só mercadoria: os anexos daqui são I e II. @return array{anexo:string,aliquota:float}|null */
    private function conferencia(int $businessId, int $ano): ?array
    {
        $a = FuncoesDoFiscal::ajustes($businessId);
        $r = (float) $a['simples_rbt12'] > 0 ? app(ApuracaoDasService::class)->calcular((string) $a['simples_anexo'], (float) $a['simples_rbt12'], 0.0, $ano) : null;

        return ($r['aliquota_efetiva'] ?? null) === null ? null : ['anexo' => (string) $r['anexo'], 'aliquota' => round($r['aliquota_efetiva'] * 100, 4)];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<NfeAliquotaSimples> */
    private function consulta(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return NfeAliquotaSimples::query()->where('business_id', $businessId);
    }

    private static function gravado(?float $v): ?string
    {
        return $v === null ? null : number_format($v, 4, '.', '');
    }

    private static function mes(string $competencia): string
    {
        return substr($competencia, 5) . '/' . substr($competencia, 0, 4);
    }
}
