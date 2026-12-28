<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Os terminais de autoatendimento (caso G12, chave `autoatendimento`, UC-VLOJ-680): a gerente liga um terminal numa loja,
 * digita nele o código que apareceu uma vez, e revoga quando quiser.
 *
 * O terminal NÃO entra no sistema: não tem usuário nem sessão de pessoa. O aparelho guarda um segredo próprio num cookie que
 * só a rota do autoatendimento recebe, e aqui fica só o resumo dele. Com esse segredo dá para montar uma sacola na loja dele
 * e mais nada. Tier 0: a empresa e a loja saem do cadastro do terminal, nunca do pedido.
 */
final class TerminaisDaLoja
{
    public const CHAVE = 'autoatendimento';

    /** Sem 0/O, 1/I/L: o código é lido em voz alta e digitado à mão. */
    public const LETRAS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const MINUTOS_DO_CODIGO = 15;

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** @param array{nome: string, conferir_a_cada: int, minutos: int, sacola_variation_id: ?int} $d @return array{id: int, codigo: string} */
    public function criar(int $biz, int $loja, array $d, int $userId): array
    {
        $this->conferirSacola($biz, $loja, $d['sacola_variation_id']);
        $id = (int) DB::table('loja_terminais')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()] + $this->campos($d));

        return ['id' => $id, 'codigo' => $this->novoCodigo($biz, $id)];
    }

    /** @param array{nome: string, conferir_a_cada: int, minutos: int, sacola_variation_id: ?int} $d */
    public function mudar(int $biz, int $id, array $d): void
    {
        $t = $this->terminal($biz, $id);
        $this->conferirSacola($biz, (int) $t->location_id, $d['sacola_variation_id']);
        // Mudou a amostra: começa outro bloco, senão o sorteio do antigo poderia nunca chegar.
        $bloco = (int) $t->conferir_a_cada === $d['conferir_a_cada'] ? [] : ['no_bloco' => 0, 'sorteado' => 0];
        DB::table('loja_terminais')->where('id', $id)->update($this->campos($d) + $bloco + ['updated_at' => now()]);
    }

    /** Código novo para ligar (ou religar) o aparelho. O aparelho de antes para de funcionar só quando o novo entra. */
    public function novoCodigo(int $biz, int $id): string
    {
        $this->terminal($biz, $id);
        $codigo = self::sortear(8);
        DB::table('loja_terminais')->where('id', $id)->update(['ativacao_hash' => hash('sha256', $codigo), 'ativacao_ate' => now()->addMinutes(self::MINUTOS_DO_CODIGO), 'revogado_em' => null, 'updated_at' => now()]);

        return $codigo;
    }

    public function revogar(int $biz, int $id): void
    {
        $this->terminal($biz, $id);
        DB::transaction(function () use ($id) {
            $t = DB::table('loja_terminais')->where('id', $id)->lockForUpdate()->first(['pedido_id']);
            // A sacola que ainda não virou pedido some; o pedido fechado segue esperando no caixa.
            DB::table('loja_auto_pedidos')->where('id', $t->pedido_id)->where('situacao', 'montando')->update(['situacao' => 'abandonado', 'updated_at' => now()]);
            DB::table('loja_terminais')->where('id', $id)->update(['revogado_em' => now(), 'token_hash' => null, 'ativacao_hash' => null, 'ativacao_ate' => null, 'pedido_id' => null, 'chamou_em' => null, 'updated_at' => now()]);
        });
    }

    /** O aparelho digitou o código: vale uma vez. Devolve o segredo que vai no cookie dele. */
    public function ativar(string $codigo): string
    {
        $codigo = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $codigo));
        $t = DB::table('loja_terminais')->where('ativacao_hash', hash('sha256', $codigo))->where('ativacao_ate', '>=', now())->first(['id', 'business_id']);
        if ($t === null || ! $this->regras->ligada((int) $t->business_id, self::CHAVE)) {
            throw new LojaException('Código errado ou vencido. Peça outro à gerente.');
        }
        $segredo = Str::random(48);
        $usou = DB::table('loja_terminais')->where('id', $t->id)->where('ativacao_hash', hash('sha256', $codigo))
            ->update(['ativacao_hash' => null, 'ativacao_ate' => null, 'token_hash' => hash('sha256', $segredo), 'ligado_em' => now(), 'visto_em' => now(), 'pedido_id' => null, 'updated_at' => now()]);
        if ($usou !== 1) {
            throw new LojaException('Este código já foi usado. Peça outro à gerente.');
        }

        return $t->id.'|'.$segredo;
    }

    /** O terminal dono deste cookie, ou nulo: revogado, segredo errado, chave desligada. */
    public function doCookie(?string $valor): ?object
    {
        [$id, $segredo] = array_pad(explode('|', (string) $valor, 2), 2, '');
        if ($segredo === '' || ! ctype_digit($id)) {
            return null;
        }
        $t = DB::table('loja_terminais as t')->join('business_locations as l', fn ($j) => $j->on('l.id', '=', 't.location_id')->on('l.business_id', '=', 't.business_id'))
            ->join('business as b', 'b.id', '=', 't.business_id')->where('t.id', (int) $id)->whereNull('t.revogado_em')->whereNotNull('t.token_hash')->where('l.is_active', 1)
            ->first(['t.*', 'l.name as loja', 'b.name as empresa', 'b.time_zone']);
        if ($t === null || ! hash_equals((string) $t->token_hash, hash('sha256', $segredo)) || ! $this->regras->ligada((int) $t->business_id, self::CHAVE)) {
            return null;
        }
        if ($t->visto_em === null || $t->visto_em < now()->subMinute()->toDateTimeString()) {
            DB::table('loja_terminais')->where('id', $t->id)->update(['visto_em' => now()]);
        }

        return $t;
    }

    /** @param list<int> $lojas @return list<array<string, mixed>> */
    public function lista(int $biz, array $lojas): array
    {
        return DB::table('loja_terminais as t')->join('business_locations as l', 'l.id', '=', 't.location_id')
            ->leftJoin('variations as v', 'v.id', '=', 't.sacola_variation_id')->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', $biz))
            ->where('t.business_id', $biz)->whereIn('t.location_id', $lojas)->orderBy('l.name')->orderBy('t.nome')
            ->get(['t.*', 'l.name as loja', 'p.name as sacola'])->map(fn (object $t) => [
                'id' => (int) $t->id, 'nome' => (string) $t->nome, 'loja' => (string) $t->loja, 'location_id' => (int) $t->location_id,
                'situacao' => match (true) {
                    $t->revogado_em !== null => 'desligado', $t->token_hash === null => 'esperando', $t->visto_em >= now()->subMinutes(5)->toDateTimeString() => 'no_ar', default => 'sem_sinal'
                },
                'visto_em' => $t->visto_em, 'chamando' => $t->chamou_em !== null, 'conferir_a_cada' => (int) $t->conferir_a_cada, 'minutos' => (int) $t->minutos,
                'sacola_variation_id' => $t->sacola_variation_id === null ? null : (int) $t->sacola_variation_id, 'sacola' => $t->sacola,
            ])->all();
    }

    public function terminal(int $biz, int $id): object
    {
        $t = DB::table('loja_terminais')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($t === null, 404);

        return $t;
    }

    public static function sortear(int $letras): string
    {
        $s = '';
        for ($i = 0; $i < $letras; $i++) {
            $s .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }

        return $s;
    }

    /** @param array{nome: string, conferir_a_cada: int, minutos: int, sacola_variation_id: ?int} $d @return array<string, mixed> */
    private function campos(array $d): array
    {
        return ['nome' => trim($d['nome']), 'conferir_a_cada' => $d['conferir_a_cada'], 'minutos' => $d['minutos'], 'sacola_variation_id' => $d['sacola_variation_id']];
    }

    private function conferirSacola(int $biz, int $loja, ?int $variacao): void
    {
        if ($variacao !== null && ! DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', $loja))
            ->where('p.business_id', $biz)->where('v.id', $variacao)->whereNull('v.deleted_at')->whereNull('p.deleted_at')->whereIn('p.type', ['single', 'variable'])->exists()) {
            throw new LojaException('A sacola precisa ser uma peça cadastrada nesta loja.');
        }
    }
}
