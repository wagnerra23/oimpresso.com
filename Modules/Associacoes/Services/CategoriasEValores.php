<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;

/**
 * Quanto cada associado paga: o valor da categoria dele (ou o da associação), menos o desconto social
 * que ainda vale. Isento paga zero e não recebe cobrança.
 */
final class CategoriasEValores
{
    public function valorDe(Associada $a, Associacao $associacao, ?CarbonInterface $dia = null): float
    {
        $cat = $a->categoria_id !== null ? DB::table('assoc_categorias')->where('business_id', (int) $a->business_id)->where('id', (int) $a->categoria_id)->first() : null;
        if ($cat !== null && $cat->isenta) {
            return 0.0;
        }
        $centavos = (int) round(((float) ($cat->valor ?? $associacao->mensalidade_valor ?? 0)) * 100);
        $dia = ($dia ?? Carbon::today())->toDateString();
        if ($a->desconto_pct !== null && ($a->desconto_ate === null || substr((string) $a->desconto_ate, 0, 10) >= $dia)) {
            // Conta em inteiros: porcentagem com 2 casas sobre centavos, meio centavo para cima.
            $centavos -= intdiv($centavos * (int) round(((float) $a->desconto_pct) * 100) + 5000, 10000);
        }

        return max(0, $centavos) / 100;
    }

    /** @param  array{nome: string, valor?: float|null, isenta?: bool, vota?: bool}  $d */
    public function salvar(Associacao $associacao, array $d, ?int $id = null): int
    {
        $nome = trim($d['nome']);
        if ($nome === '' || (isset($d['valor']) && $d['valor'] < 0)) {
            throw new DomainException('Informe o nome da categoria e um valor que não seja negativo.');
        }
        $biz = (int) $associacao->business_id;
        if (DB::table('assoc_categorias')->where('business_id', $biz)->where('associacao_id', $associacao->id)->where('nome', $nome)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw new DomainException('Já existe uma categoria com este nome.');
        }
        $dados = ['nome' => $nome, 'valor' => $d['valor'] ?? null, 'isenta' => (bool) ($d['isenta'] ?? false), 'vota' => (bool) ($d['vota'] ?? true), 'updated_at' => now()];
        if ($id === null) {
            $id = (int) DB::table('assoc_categorias')->insertGetId($dados + ['business_id' => $biz, 'associacao_id' => (int) $associacao->id, 'created_at' => now()]);
            Trilha::registrar($biz, (int) $associacao->id, 'categoria', $id, 'criou', null, $dados);

            return $id;
        }
        $antes = DB::table('assoc_categorias')->where('business_id', $biz)->where('associacao_id', $associacao->id)->where('id', $id)->first(['nome', 'valor', 'isenta', 'vota']) ?? throw new DomainException('Categoria não encontrada.');
        DB::table('assoc_categorias')->where('id', $id)->update($dados);
        Trilha::registrar($biz, (int) $associacao->id, 'categoria', $id, 'mudou', (array) $antes, $dados);

        return $id;
    }

    /** Troca a categoria e o desconto. Vale para a próxima cobrança; o que já foi lançado não muda. */
    public function definir(Associada $a, ?int $categoriaId, ?float $desconto, ?string $ate, ?string $motivo): void
    {
        if ($categoriaId !== null && ! DB::table('assoc_categorias')->where('business_id', (int) $a->business_id)->where('associacao_id', (int) $a->associacao_id)->where('id', $categoriaId)->where('ativa', true)->exists()) {
            throw new DomainException('Escolha uma categoria desta associação.');
        }
        if ($desconto !== null && ($desconto < 0 || $desconto > 100)) {
            throw new DomainException('O desconto vai de 0 a 100 por cento.');
        }
        if ($desconto !== null && $desconto > 0 && trim((string) $motivo) === '') {
            throw new DomainException('Informe o motivo do desconto.');
        }
        $a->forceFill(['categoria_id' => $categoriaId, 'desconto_pct' => $desconto ?: null, 'desconto_ate' => $desconto ? $ate : null, 'desconto_motivo' => $desconto ? mb_substr((string) $motivo, 0, 160) : null])->save();
        app(MensalidadesDaAssociada::class)->ajustar($a);
    }

    /** Pode votar: associado ativo, em categoria que vota, e em dia se a regra pedir. */
    public static function aptos(int $businessId, int $associacaoId, ?CarbonInterface $em = null)
    {
        $dia = ($em ?? Carbon::now())->toDateString();

        // SUPERADMIN: empresa explícita; roda também na página de voto, sem sessão.
        return Associada::withoutGlobalScopes()->where('assoc_associadas.business_id', $businessId)->where('assoc_associadas.associacao_id', $associacaoId)
            ->whereDate('entrou_em', '<=', $dia)->where(fn ($q) => $q->where('assoc_associadas.situacao', 'ativa')->orWhere(fn ($w) => $w->where('assoc_associadas.situacao', 'desligada')->whereDate('desligada_em', '>', $dia)))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('assoc_categorias as c')->whereColumn('c.id', 'assoc_associadas.categoria_id')->where('c.vota', false));
    }
}
