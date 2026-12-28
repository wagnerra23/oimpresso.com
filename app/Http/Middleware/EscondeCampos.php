<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\CamposSensiveis;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documento, limite de crédito e salário não saem para a função da qual a empresa os escondeu. Sem a regra, não faz nada.
 * Passa pela resposta pronta, então vale também para a tela que ainda vai ser feita.
 */
final class EscondeCampos
{
    /** Impresso leva o documento inteiro: é o que o papel precisa dizer. */
    private const IMPRESSO = '/print|imprim|invoice|danfe|cupom|recibo|receipt|etiqueta|\bnfe|\bnfce|\bnfse|\bboleto/i';

    private const CADASTROS = ['contacts' => '#^(contacts|cliente|connector/api/contactapi|api/app/(v\d+/)?(clientes|pessoas))/#', 'users' => '#^(users|usuarios)/#'];

    public function __construct(private readonly CamposSensiveis $campos) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Só a rota da API pergunta ao Passport: ele apaga a chave do pedido quando ela é de outro acesso (planilha da gestão, avisos).
        $daApi = $request->bearerToken() && in_array('auth:api', $request->route()?->gatherMiddleware() ?? [], true);
        $pessoa = $request->user() ?? ($daApi ? $request->user('api') : null);
        $empresa = $pessoa instanceof User ? (int) (($request->hasSession() ? $request->session()->get('user.business_id') : null) ?? $pessoa->business_id) : 0;
        $grupos = $pessoa instanceof User ? $this->campos->de($pessoa, $empresa) : [];
        if ($grupos === []) {
            return $next($request);
        }
        $request->attributes->set(CamposSensiveis::REGRA, $grupos);
        if (! $request->isMethodSafe() && ($recusa = $this->conferirEnvio($request, $empresa, $grupos)) !== null) {
            return $recusa;
        }

        $resposta = $next($request);
        try {
            return $this->limpar($request, $resposta, $grupos, CamposSensiveis::documentosDaEmpresa($empresa));
        } catch (\Throwable $e) {
            report($e);

            // Sem conseguir esconder, não mostra.
            return response()->json(['success' => false, 'msg' => 'Não foi possível abrir agora. Tente de novo.'], 500);
        }
    }

    /** @param list<string> $grupos */
    private function conferirEnvio(Request $request, int $empresa, array $grupos): ?Response
    {
        $caminho = (string) $request->route()?->uri();
        foreach (self::CADASTROS as $tabela => $onde) {
            $id = (int) (collect($request->route()?->parameters() ?? [])->first(fn ($v) => is_numeric($v)) ?? 0);
            if ($id > 0 && preg_match($onde, $caminho) === 1) {
                $request->merge($this->campos->semMarca($tabela, $id, $empresa, $request->all(), $grupos));
            }
        }

        return CamposSensiveis::temMarca($request->except(array_keys($request->allFiles())))
            ? response()->json(['success' => false, 'message' => $m = 'Este campo está escondido para a sua função, e não dá para salvar por aqui. Peça a quem vê o campo.', 'msg' => $m], 422) : null;
    }

    /** @param list<string> $grupos @param list<string> $daEmpresa */
    private function limpar(Request $request, Response $resposta, array $grupos, array $daEmpresa): Response
    {
        $tipo = strtolower((string) $resposta->headers->get('Content-Type'));
        $arquivo = (string) $resposta->headers->get('Content-Disposition');
        $impresso = preg_match(self::IMPRESSO, (string) $request->route()?->uri()) === 1;
        $planilha = str_contains($tipo, 'csv') || preg_match('/\.csv\b/i', $arquivo) === 1;

        if ($resposta instanceof StreamedResponse) {
            $feito = $resposta->getCallback();
            if ($planilha && $feito !== null) {
                $resposta->setCallback(function () use ($feito, $grupos, $daEmpresa): void {
                    ob_start();
                    $feito();
                    echo $this->campos->naPlanilha((string) ob_get_clean(), $grupos, $daEmpresa);
                });
            }

            return $resposta;
        }
        $texto = $resposta->getContent();
        if (! is_string($texto) || $texto === '') {
            return $resposta;
        }
        if ($planilha) {
            return $resposta->setContent($this->campos->naPlanilha($texto, $grupos, $daEmpresa));
        }
        if (str_contains($tipo, 'json')) {
            return $impresso ? $resposta : $resposta->setContent($this->noJson($texto, $grupos, $daEmpresa));
        }
        if (! str_contains($tipo, 'html') || $impresso) {
            return $resposta;
        }
        // Primeira abertura de uma tela nova: os dados vão num bloco JSON dentro da página.
        $blocos = [];
        $texto = (string) preg_replace_callback('#(<script data-page="[^"]*" type="application/json">)(.*?)(</script>)#s', function (array $m) use (&$blocos, $grupos, $daEmpresa): string {
            $blocos[] = $m[1].$this->noJson($m[2], $grupos, $daEmpresa).$m[3];

            return '<!--dados-'.(count($blocos) - 1).'-->';
        }, $texto);
        $texto = $this->campos->naPagina($texto, $grupos, $daEmpresa);
        foreach ($blocos as $i => $bloco) {
            $texto = str_replace("<!--dados-{$i}-->", $bloco, $texto);
        }

        return $resposta->setContent($texto);
    }

    /** @param list<string> $grupos @param list<string> $daEmpresa */
    private function noJson(string $texto, array $grupos, array $daEmpresa): string
    {
        $dado = json_decode($texto, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);

        // Sem JSON_UNESCAPED_SLASHES: dentro da página, a barra escapada impede que um texto feche o bloco.
        return json_encode($this->campos->esconder($dado, $grupos, $daEmpresa), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }
}
