<?php

declare(strict_types=1);

namespace App\Http\Controllers\Suprimentos;

use App\Http\Controllers\Controller;
use App\Services\Estoque\Vez;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Catalogo;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Formulario;
use App\Support\FiliaisDoUsuario;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uma tela para os controles de compra, estoque e fabricação (US-ESTOQUE-012). Sem a regra ligada o endereço não existe;
 * sem a permissão é recusado. Todo campo passa pelo `Formulario`, que confere tipo, empresa e filial.
 */
class PainelController extends Controller
{
    private const NA_TELA = 200;

    public function __construct(private readonly Catalogo $catalogo, private readonly Formulario $formulario, private readonly Vez $vez) {}

    public function show(Request $request, string $grupo, ?string $assunto = null): Response|\Inertia\Response
    {
        [$c, $lista, $chave, $a] = $this->abrir($request, $grupo, $assunto);
        $verCusto = (bool) $c->usuario->can('view_purchase_price');
        // `total` é o total de uma compra: com a regra `custo_so_para_quem_ve`, só para quem o vê.
        $verTotal = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->veTotal($c->empresa, $c->usuario);
        $colunas = array_map(fn ($col) => $col[1] === 'total' ? [$col[0], 'dinheiro'] + $col : $col, array_filter($a->colunasDaEmpresa($c), fn ($col) => match ($col[1]) {
            'custo' => $verCusto, 'total' => $verTotal, default => true,
        }));
        $busca = Str::lower(Str::ascii($c->busca));
        $linhas = collect($a->linhas($c))
            ->when($busca !== '', fn ($x) => $x->filter(fn ($l) => str_contains(
                Str::lower(Str::ascii(implode(' ', array_map(fn ($k) => is_scalar($l[$k] ?? null) ? (string) $l[$k] : '', array_keys($colunas))))), $busca
            )))->values();
        if ($request->boolean('planilha')) {
            return $this->planilha($a->titulo(), $colunas, $linhas->all());
        }
        $mudar = $a->podeMudar($c->usuario);

        return Inertia::render('Suprimentos/Painel', [
            'grupo' => ['chave' => $grupo, 'titulo' => Catalogo::GRUPOS[$grupo][0]],
            'assuntos' => collect($lista)->map(fn (Assunto $x, $k) => ['chave' => $k, 'titulo' => $x->titulo()])->values(),
            'assunto' => ['chave' => $chave, 'titulo' => $a->titulo(), 'explica' => $a->explica(), 'botao' => $a->botao()],
            'busca' => $c->busca,
            'filtros' => collect($a->filtros())->map(fn ($f, $k) => ['chave' => $k, 'rotulo' => $f['rotulo'], 'valor' => $c->filtros[$k]])->values(),
            'colunas' => collect($colunas)->map(fn ($col, $k) => ['chave' => $k, 'rotulo' => $col[0], 'tipo' => $col[1]])->values(),
            'linhas' => $linhas->take(self::NA_TELA)->map(fn ($l) => ['id' => (string) $l['id'], 'celulas' => array_intersect_key($l, $colunas),
                'acoes' => $mudar ? array_values($l['acoes'] ?? []) : [], 'valores' => (object) ($l['valores'] ?? [])])->all(),
            'total' => $linhas->count(),
            'numeros' => array_values(array_filter($a->numeros($c), fn ($n) => $verCusto || $n['tipo'] !== 'custo')),
            'campos' => $mudar ? $this->formulario->paraTela($c, $a->campos($c)) : [],
            'acoes' => (object) ($mudar ? array_map(fn ($x) => ['campos' => $this->formulario->paraTela($c, $x['campos'] ?? [])] + $x, $a->acoes($c)) : []),
        ]);
    }

    public function store(Request $request, string $grupo, string $assunto): JsonResponse
    {
        [$c, , , $a] = $this->abrir($request, $grupo, $assunto, true);

        return $this->fazer($c, $a->campos($c), $request, fn (array $d) => $a->gravar($c, $d));
    }

    public function agir(Request $request, string $grupo, string $assunto, string $id, string $acao): JsonResponse
    {
        [$c, , , $a] = $this->abrir($request, $grupo, $assunto, true);
        $definicao = $a->acoes($c)[$acao] ?? abort(404);

        return $this->fazer($c, $definicao['campos'] ?? [], $request, fn (array $d) => $a->agir($c, $id, $acao, $d));
    }

    /** @return array{0: Contexto, 1: array<string, Assunto>, 2: string, 3: Assunto} */
    private function abrir(Request $request, string $grupo, ?string $assunto, bool $mudar = false): array
    {
        $empresa = (int) $request->session()->get('user.business_id');
        $usuario = $request->user();
        $lista = $this->catalogo->doGrupo($empresa, $grupo, $usuario);
        $chave = $assunto ?? array_key_first($lista);
        abort_if($chave === null || ! isset($lista[$chave]), 404);
        abort_if($mudar && ! $lista[$chave]->podeMudar($usuario), 403);

        $busca = $request->query('busca');

        return [new Contexto($empresa, $usuario, FiliaisDoUsuario::lista($empresa), is_string($busca) ? mb_substr(trim($busca), 0, 100) : '', $this->filtros($request, $lista[$chave])), $lista, $chave, $lista[$chave]];
    }

    /** A data escolhida na tela; a que não existe volta para a inicial. @return array<string, string> */
    private function filtros(Request $request, Assunto $a): array
    {
        $saida = [];
        foreach ($a->filtros() as $chave => $f) {
            $v = $request->query($chave);
            $data = is_string($v) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
            $saida[$chave] = $data !== false && $data->format('Y-m-d') === $v ? $v : $f['inicial'];
        }

        return $saida;
    }

    /**
     * Tudo ou nada; a recusa da regra volta em linguagem de gente. Um de cada vez na empresa: quem confere o que resta (contrato,
     * orçamento, compra a dividir) só lê depois que o anterior gravou.
     *
     * @param array<string, mixed> $campos @param callable(array<string, mixed>): string $trabalho
     */
    private function fazer(Contexto $c, array $campos, Request $request, callable $trabalho): JsonResponse
    {
        $fila = [Vez::suprimentos($c->empresa)];
        if (! $this->vez->pegar($fila)) {
            return response()->json(['message' => 'Outra pessoa está gravando agora. Espere um instante e tente de novo.'], 422);
        }
        try {
            return response()->json(['mensagem' => DB::transaction(fn () => $trabalho($this->formulario->ler($c, $campos, $request->all())))]);
        } catch (DomainException|InvalidArgumentException|\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            $this->vez->soltar($fila);
        }
    }

    /** @param array<string, array{0: string, 1: string}> $colunas @param list<array<string, mixed>> $linhas */
    private function planilha(string $titulo, array $colunas, array $linhas): Response
    {
        $celula = function (mixed $v, string $tipo): string {
            if (is_array($v)) {
                $v = $v[0] ?? '';
            }
            if (is_numeric($v) && in_array($tipo, ['qtd', 'dinheiro', 'custo', 'pct'], true)) {
                return number_format((float) $v, $tipo === 'qtd' ? 4 : 2, ',', '');
            }

            // Texto que começa com sinal de fórmula seria executado pela planilha.
            return preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'".$v : (string) $v;
        };

        return response()->streamDownload(function () use ($colunas, $linhas, $celula): void {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, array_column($colunas, 0), ';', '"', '');
            foreach ($linhas as $l) {
                fputcsv($saida, array_map(fn ($k) => $celula($l[$k] ?? '', $colunas[$k][1]), array_keys($colunas)), ';', '"', '');
            }
            fclose($saida);
        }, Str::slug($titulo).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
