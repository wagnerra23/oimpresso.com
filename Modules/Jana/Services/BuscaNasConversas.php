<?php

declare(strict_types=1);

namespace Modules\Jana\Services;

use Illuminate\Support\Facades\DB;

/**
 * "Procurar conversas" da tela única (RUNBOOK-tela-unica, etapa 4 · UC-JUNICA-21).
 *
 * Procura no título e no que a pessoa e a Jana escreveram. Só conversas da própria pessoa,
 * na própria empresa: o filtro vai explícito na consulta, não depende da sessão.
 * Mensagens de sistema ficam de fora: não são parte da conversa que a pessoa vê.
 */
final class BuscaNasConversas
{
    public const MINIMO = 2;

    public const MAXIMO = 80;

    public const LIMITE = 20;

    /** @return list<array{id: string, titulo: ?string, trecho: ?string}> */
    public function procurar(int $businessId, int $userId, string $termo): array
    {
        $termo = trim(preg_replace('/\s+/u', ' ', $termo) ?? '');
        if ($businessId <= 0 || $userId <= 0 || mb_strlen($termo) < self::MINIMO) {
            return [];
        }
        $termo = mb_substr($termo, 0, self::MAXIMO);
        $padrao = '%'.addcslashes($termo, '%_\\').'%';

        $daPessoa = DB::table('jana_conversas')
            ->where('business_id', $businessId)
            ->where('user_id', $userId);

        $porTitulo = (clone $daPessoa)->where('titulo', 'like', $padrao)->pluck('id')->all();

        // A mensagem mais recente que casa, por conversa: é dela que sai o trecho.
        $mensagens = DB::table('jana_mensagens as m')
            ->join('jana_conversas as c', 'c.id', '=', 'm.conversa_id')
            ->where('c.business_id', $businessId)
            ->where('c.user_id', $userId)
            ->whereIn('m.role', ['user', 'assistant'])
            ->where('m.content', 'like', $padrao)
            ->orderByDesc('m.id')
            ->limit(500)
            ->get(['m.conversa_id', 'm.content', 'm.id']);

        $trechos = [];
        $ordem = [];
        foreach ($mensagens as $m) {
            $id = (int) $m->conversa_id;
            // a lista vem da mais recente: fica só a primeira mensagem de cada conversa
            if (array_key_exists($id, $trechos)) {
                continue;
            }
            $trechos[$id] = self::trecho((string) $m->content, $termo);
            $ordem[$id] = (int) $m->id;
        }

        $ids = array_values(array_unique(array_merge(array_keys($trechos), array_map('intval', $porTitulo))));
        if ($ids === []) {
            return [];
        }

        $conversas = (clone $daPessoa)->whereIn('id', $ids)->get(['id', 'titulo', 'iniciada_em'])->keyBy('id');

        // Quem falou disso por último vem primeiro; só o título, pela data da conversa.
        usort($ids, static fn (int $a, int $b) => [$ordem[$b] ?? 0, (string) ($conversas[$b]->iniciada_em ?? ''), $b]
            <=> [$ordem[$a] ?? 0, (string) ($conversas[$a]->iniciada_em ?? ''), $a]);

        $saida = [];
        foreach (array_slice($ids, 0, self::LIMITE) as $id) {
            if (! isset($conversas[$id])) {
                continue;
            }
            $saida[] = ['id' => (string) $id, 'titulo' => $conversas[$id]->titulo, 'trecho' => $trechos[$id] ?? null];
        }

        return $saida;
    }

    /** Uma linha em volta do que foi procurado, para a pessoa reconhecer a conversa. */
    public static function trecho(string $texto, string $termo, int $volta = 50): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', strip_tags($texto)) ?? '');
        $pos = mb_stripos($texto, $termo);
        if ($pos === false) {
            return mb_strlen($texto) > 2 * $volta ? rtrim(mb_substr($texto, 0, 2 * $volta)).'…' : $texto;
        }
        $ini = max(0, $pos - $volta);
        $fim = min(mb_strlen($texto), $pos + mb_strlen($termo) + $volta);

        return ($ini > 0 ? '…' : '').trim(mb_substr($texto, $ini, $fim - $ini)).($fim < mb_strlen($texto) ? '…' : '');
    }
}
