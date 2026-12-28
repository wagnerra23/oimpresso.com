<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Coleção e estação da peça (chave `colecao`). Desligada: nada vai para a tela e o que vier no pedido é
 * ignorado, sem apagar o que já estava gravado. Tier 0: as coleções sugeridas são só as da empresa.
 */
final class ColecaoDaPeca
{
    /** Valor gravado => nome na tela. */
    public const ESTACOES = ['verao' => 'Verão', 'inverno' => 'Inverno', 'meia' => 'Meia-estação', 'ano_todo' => 'Ano todo'];

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'colecao');
    }

    /** O que o cadastro mostra. Vazio com a chave desligada: a tela nem recebe a prop. */
    public function paraOCadastro(int $businessId, ?Product $produto = null): array
    {
        if (! $this->ligada($businessId)) {
            return [];
        }

        return ['colecaoDaPeca' => $this->opcoes($businessId) + [
            'colecao' => (string) ($produto?->getAttribute('colecao') ?? ''),
            'estacao' => (string) ($produto?->getAttribute('estacao') ?? ''),
        ]];
    }

    /** @return array{colecoes: list<string>, estacoes: list<array{valor: string, nome: string}>} */
    public function opcoes(int $businessId): array
    {
        return [
            'colecoes' => $this->usadas($businessId),
            'estacoes' => array_map(fn ($v, $n) => ['valor' => $v, 'nome' => $n], array_keys(self::ESTACOES), array_values(self::ESTACOES)),
        ];
    }

    /** @return list<string> coleções já usadas na empresa, a mais nova primeiro */
    public function usadas(int $businessId): array
    {
        return DB::table('products')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereNotNull('colecao')->where('colecao', '<>', '')
            ->groupBy('colecao')->orderByRaw('MAX(id) DESC')->limit(300)->pluck('colecao')->map(fn ($c) => (string) $c)->all();
    }

    public function validar(Request $request, int $businessId): void
    {
        if (! $this->ligada($businessId)) {
            return;
        }
        $request->validate([
            'colecao' => ['nullable', 'string', 'max:60'],
            'estacao' => ['nullable', Rule::in(array_keys(self::ESTACOES))],
        ], ['colecao.max' => 'O nome da coleção pode ter até 60 letras.', 'estacao.in' => 'Escolha a estação na lista.']);
    }

    /** @return array<string, ?string> só o campo que veio no pedido; quem não manda (tela antiga) não apaga */
    public function doPedido(Request $request, int $businessId): array
    {
        if (! $this->ligada($businessId)) {
            return [];
        }
        $campos = [];
        if ($request->has('colecao')) {
            $campos['colecao'] = $this->grafia($businessId, $request->input('colecao'));
        }
        if ($request->has('estacao')) {
            $campos['estacao'] = $request->filled('estacao') ? (string) $request->input('estacao') : null;
        }

        return $campos;
    }

    /** "verao 27" vira "Verão 27" se a empresa já usa assim: a comparação do banco ignora maiúscula e acento. */
    public function grafia(int $businessId, mixed $nome): ?string
    {
        $nome = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $nome)), 0, 60);
        if ($nome === '') {
            return null;
        }
        $usada = DB::table('products')->where('business_id', $businessId)->whereNull('deleted_at')->where('colecao', $nome)->orderBy('id')->value('colecao');

        return $usada === null ? $nome : (string) $usada;
    }

    /** Estação da planilha: aceita o nome da tela ou o valor gravado. Desconhecida: falso. */
    public function estacaoPeloNome(string $texto): string|false|null
    {
        $texto = Str::lower(Str::ascii(trim($texto)));
        if ($texto === '') {
            return null;
        }
        foreach (self::ESTACOES as $valor => $nome) {
            if (in_array($texto, [$valor, Str::lower(Str::ascii($nome))], true)) {
                return $valor;
            }
        }

        return false;
    }
}
