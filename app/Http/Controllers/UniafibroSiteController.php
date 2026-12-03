<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\VivaFibro\Planos;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página inicial da Uniafibro (União das Associações de Fibromiálgicos de Santa Catarina), servida em
 * https://uniafibro.com.br pelo mesmo app do oimpresso.com.
 *
 * Entrega um HTML estático (resources/uniafibro/home.html): não lê banco, sessão nem tenant, e
 * não carrega JavaScript.
 *
 * Não é página Inertia de propósito: o AppServiceProvider fixa a raiz das URLs em
 * config('app.url') (oimpresso.com), então os scripts Vite de uma página Inertia viriam de outra
 * origem e o navegador os bloquearia por CORS (o mesmo motivo do 301 de www.oimpresso.com no
 * .htaccess). Também não é Blade, para não somar rota nova na catraca da migração Blade→React
 * (ADR 0277): o conteúdo é estático.
 *
 * O comercial (resources/vivafibro/home.html) não tem preço escrito: os marcadores {{vf:<plano>:<faixa>}}
 * e {{vf:faixa:<i>}} são trocados aqui pelos valores de App\Services\VivaFibro\Planos, que lê só
 * config/vivafibro.php (C1-04 · ADR 0476 D2).
 *
 * Ver memory/requisitos/Site/RUNBOOK-uniafibro.md.
 */
class UniafibroSiteController extends Controller
{
    public function home(): Response
    {
        // Dois sites: o comercial (vivafibro.com.br) tem a sua página; o institucional, a da rede.
        if (! \App\Support\Uniafibro\Marca::viva()) {
            return response()->file(resource_path('uniafibro/home.html'), [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }

        return response(self::comPrecos((string) file_get_contents(resource_path('vivafibro/home.html'))), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * Troca {{vf:<plano>:<faixa>}} pelo preço mensal, {{vf:faixa:<i>}} pelo limite da faixa,
     * {{vf:trial_dias}} pelos dias do teste grátis, {{vf:meses_anual}} pelos meses pagos no anual e
     * {{vf:faixa_ultima}} pelo limite da última faixa (acima dele, sob consulta).
     */
    public static function comPrecos(string $html): string
    {
        $faixas = Planos::faixas();
        $html = strtr($html, [
            '{{vf:trial_dias}}' => (string) (int) config('vivafibro.trial_dias'),
            '{{vf:meses_anual}}' => (string) Planos::meses('anual'),
            '{{vf:faixa_ultima}}' => (string) (int) (end($faixas) ?: 0),
        ]);

        return (string) preg_replace_callback('/\{\{vf:([a-z_]+):(\d+)\}\}/', function (array $m) use ($faixas): string {
            $i = (int) $m[2];
            if ($m[1] === 'faixa') {
                if (! array_key_exists($i, $faixas)) {
                    throw new InvalidArgumentException("Faixa {$i} fora de config/vivafibro.php");
                }

                return (string) $faixas[$i];
            }

            return number_format(Planos::mensal($m[1], $i), 0, ',', '.');
        }, $html);
    }
}
