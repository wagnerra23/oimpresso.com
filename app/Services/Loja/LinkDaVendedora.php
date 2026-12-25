<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Link do catálogo de cada vendedora (caso M30, chave `pedido_online`, UC-VLOJ-560 e 561).
 *
 * O endereço leva só um código sorteado (`?v=`), que vai junto na mensagem do pedido. Quando a loja cola a mensagem, o
 * código diz de quem é o pedido, e a venda sai com ela na comissão. Trocar o link apaga o código antigo.
 * O catálogo público nunca recebe nome, número nem código de usuário. Tier 0: a empresa é sempre explícita.
 */
final class LinkDaVendedora
{
    /** Sem 0/O e 1/I: o código pode ser ditado. */
    private const LETRAS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly RegrasDaLoja $regras, private readonly Condicional $equipe) {}

    /**
     * As vendedoras e o código de cada uma (nulo = sem link).
     *
     * @return list<array{id: int, nome: string, codigo: ?string}>
     */
    public function lista(int $biz, ?int $soEsta = null): array
    {
        $codigos = DB::table('loja_links_vendedora')->where('business_id', $biz)->pluck('codigo', 'user_id');
        $saida = [];
        foreach ($this->equipe->vendedoras($biz) as $id => $nome) {
            if ($soEsta === null || (int) $id === $soEsta) {
                $saida[] = ['id' => (int) $id, 'nome' => $nome, 'codigo' => $codigos[$id] ?? null];
            }
        }

        return $saida;
    }

    /** Cria o link, ou troca: o código antigo para de valer. */
    public function gerar(int $biz, int $vendedoraId, int $userId): string
    {
        if (! array_key_exists($vendedoraId, $this->equipe->vendedoras($biz))) {
            throw new LojaException('Vendedora não encontrada.');
        }
        $codigo = '';
        for ($i = 0; $i < 8; $i++) {
            $codigo .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }
        DB::table('loja_links_vendedora')->updateOrInsert(['business_id' => $biz, 'user_id' => $vendedoraId], ['codigo' => $codigo, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return $codigo;
    }

    public function desligar(int $biz, int $vendedoraId): void
    {
        DB::table('loja_links_vendedora')->where('business_id', $biz)->where('user_id', $vendedoraId)->delete();
    }

    /** O código do endereço, se vale nesta empresa; senão nulo, e o catálogo segue sem vendedora. */
    public function valido(int $biz, mixed $codigo): ?string
    {
        return is_string($codigo) && $this->regras->ligada($biz, 'pedido_online') && $this->vendedora($biz, $codigo) !== null ? strtoupper($codigo) : null;
    }

    /** De quem é o pedido, pela linha "Atendimento: CÓDIGO" da mensagem. */
    public function daMensagem(int $biz, string $texto): ?int
    {
        return preg_match('/Atendimento:\s*([A-Z0-9]{8})\b/iu', $texto, $m) === 1 ? $this->vendedora($biz, $m[1]) : null;
    }

    private function vendedora(int $biz, string $codigo): ?int
    {
        $id = preg_match('/^[A-Z0-9]{8}$/i', $codigo) === 1
            ? DB::table('loja_links_vendedora')->where('business_id', $biz)->where('codigo', strtoupper($codigo))->value('user_id') : null;

        // Quem saiu da empresa não recebe pedido novo.
        return $id !== null && array_key_exists((int) $id, $this->equipe->vendedoras($biz)) ? (int) $id : null;
    }
}
