<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\BusinessLocation;
use App\Notifications\AvisoDaLojaNotification;
use App\User;
use Carbon\CarbonInterface;

/**
 * O aviso da manhã no sino: como foi ontem e quantos tamanhos acabaram. Um por pessoa e por dia, com os números só das
 * lojas dela. Recebe quem pode abrir a tela Resumo da loja. Nunca vai a cliente.
 */
final class AvisosDaLoja
{
    public const PERMISSOES = ['stock_report.view', 'purchase_n_sell_report.view'];

    public function __construct(private readonly RegrasDaLoja $regras, private readonly ResumoDaLoja $resumo, private readonly AvisoDeTamanho $tamanhos) {}

    /** @return int quantas pessoas foram avisadas */
    public function avisar(int $biz, CarbonInterface $hoje): int
    {
        $comResumo = $this->regras->ligada($biz, ResumoDaLoja::REGRA);
        $comTamanho = $this->regras->ligada($biz, AvisoDeTamanho::REGRA);
        if (! $comResumo && ! $comTamanho) {
            return 0;
        }
        $lojas = BusinessLocation::query()->where('business_id', $biz)->where('is_active', 1)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $textos = [];
        $avisadas = 0;
        foreach (User::query()->where('business_id', $biz)->where('status', 'active')->where('user_type', 'user')->where('allow_login', 1)->get() as $pessoa) {
            if (! $pessoa->canAny(self::PERMISSOES)) {
                continue;
            }
            $dela = $pessoa->permitted_locations($biz);
            $dela = $dela === 'all' ? $lojas : array_intersect_key($lojas, array_flip((array) $dela));
            $jaFoi = $pessoa->notifications()->where('type', AvisoDaLojaNotification::class)->where('data->dia', $hoje->toDateString())->exists();
            if ($dela === [] || $jaFoi) {
                continue;
            }
            // Quem tem as mesmas lojas lê o mesmo texto: a conta roda uma vez por conjunto.
            $texto = $textos[implode(',', array_keys($dela))] ??= $this->texto($biz, $dela, $hoje, $comResumo, $comTamanho);
            if ($texto !== '') {
                $pessoa->notify(new AvisoDaLojaNotification($texto, '/loja/resumo', $hoje->toDateString()));
                $avisadas++;
            }
        }

        return $avisadas;
    }

    /** @param  array<int, string>  $lojas */
    private function texto(int $biz, array $lojas, CarbonInterface $hoje, bool $comResumo, bool $comTamanho): string
    {
        $partes = $comResumo ? [$this->resumo->doDia($biz, $lojas, $hoje->copy()->subDay())['frase']] : [];
        if ($comTamanho) {
            $t = $this->tamanhos->montar($biz, $lojas);
            if ($t['acabou'] + $t['acabando'] > 0) {
                $partes[] = "Tamanhos que vendem: {$t['acabou']} acabaram e {$t['acabando']} estão acabando.";
            }
        }

        return implode(' ', $partes);
    }
}
