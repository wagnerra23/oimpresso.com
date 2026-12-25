<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\PresencaAssembleia;

/**
 * Votação pela internet, de item da pauta ou de eleição com chapas. Cada associado apto recebe um link
 * dele e vota uma vez. No voto secreto, a cédula é gravada sem nome, sem hora e com chave sorteada; na
 * lista de votantes fica só que a pessoa votou. Apurada, a soma das cédulas tem de bater com a lista.
 */
final class VotacaoDaAssociacao
{
    public const BRANCO = 'branco';

    /** @param  array{titulo: string, tipo: string, opcoes: list<string|array{nome: string, integrantes?: string}>, secreta: bool, abre_em: Carbon, fecha_em: Carbon, assembleia_id?: ?int}  $d */
    public function abrir(Associacao $a, int $autorId, array $d): int
    {
        $biz = (int) $a->business_id;
        $op = [];
        foreach ($d['opcoes'] as $i => $o) {
            $nome = trim(is_array($o) ? $o['nome'] : $o);
            if ($nome !== '') {
                $op['o'.($i + 1)] = ['nome' => $nome, 'integrantes' => is_array($o) ? trim((string) ($o['integrantes'] ?? '')) : ''];
            }
        }
        if (count($op) < 1 || count(array_unique(array_map(fn ($o) => mb_strtolower($o['nome']), $op))) !== count($op)) {
            throw new DomainException('Informe as opções, sem repetir.');
        }
        if (! in_array($d['tipo'], ['item', 'eleicao'], true) || $d['fecha_em']->lte($d['abre_em']) || $d['fecha_em']->isPast()) {
            throw new DomainException('Confira o tipo e o período: o fim vem depois do começo.');
        }
        $secreta = $d['secreta'] || $d['tipo'] === 'eleicao';
        $ass = $d['assembleia_id'] ?? null;
        if ($ass !== null && ! Assembleia::query()->where('business_id', $biz)->where('associacao_id', $a->id)->whereKey($ass)->where('situacao', '!=', 'cancelada')->exists()) {
            throw new DomainException('Escolha uma assembleia desta associação.');
        }

        return DB::transaction(function () use ($biz, $a, $autorId, $d, $op, $secreta, $ass) {
            $aptos = CategoriasEValores::aptos($biz, (int) $a->id)->pluck('assoc_associadas.id');
            if ($aptos->isEmpty()) {
                throw new DomainException('Não há associado apto a votar.');
            }
            $id = (int) DB::table('assoc_votacoes')->insertGetId(['business_id' => $biz, 'associacao_id' => (int) $a->id, 'assembleia_id' => $ass, 'titulo' => mb_substr(trim($d['titulo']), 0, 191), 'tipo' => $d['tipo'],
                'opcoes' => json_encode($op, JSON_UNESCAPED_UNICODE), 'secreta' => $secreta, 'abre_em' => $d['abre_em'], 'fecha_em' => $d['fecha_em'], 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($aptos->chunk(500) as $lote) {
                DB::table('assoc_votacao_eleitores')->insert($lote->map(fn ($x) => ['business_id' => $biz, 'votacao_id' => $id, 'associada_id' => (int) $x])->values()->all());
            }
            Trilha::registrar($biz, (int) $a->id, 'votacao', $id, 'abriu', null, ['titulo' => $d['titulo'], 'eleitores' => $aptos->count()], $autorId);

            return $id;
        });
    }

    /** Link de voto de cada eleitor que ainda não votou. Gerar de novo troca o link e o antigo deixa de valer. @return list<array{nome: string, link: string}> */
    public function links(int $businessId, int $id, ?int $eleitorId = null): array
    {
        $v = $this->votacao($businessId, $id);
        if ($v->apurada_em !== null) {
            throw new DomainException('Esta votação já foi apurada.');
        }
        $out = [];
        foreach (DB::table('assoc_votacao_eleitores as e')->join('assoc_associadas as a', 'a.id', '=', 'e.associada_id')->join('contacts as c', 'c.id', '=', 'a.contact_id')->where('e.business_id', $businessId)->where('e.votacao_id', $id)->where('e.votou', false)
            ->when($eleitorId !== null, fn ($q) => $q->where('e.id', $eleitorId))->orderBy('c.name')->get(['e.id', 'c.name']) as $e) {
            $token = Str::random(40);
            DB::table('assoc_votacao_eleitores')->where('id', $e->id)->update(['token_hash' => hash('sha256', $token)]);
            $out[] = ['nome' => (string) $e->name, 'link' => route('associacoes.votar', $token)];
        }

        return $out;
    }

    /** Cédula do link, ou null se não vale mais. */
    public function cedula(string $token): ?object
    {
        $e = DB::table('assoc_votacao_eleitores as e')->join('assoc_votacoes as v', 'v.id', '=', 'e.votacao_id')->join('assoc_associacoes as a', 'a.id', '=', 'v.associacao_id')
            ->where('e.token_hash', hash('sha256', $token))->first(['v.*', 'e.id as eleitor_id', 'e.votou', 'e.associada_id', 'a.nome as associacao']);

        return $e !== null && $e->apurada_em === null ? $e : null;
    }

    /** Vota. Devolve o recibo, que a pessoa confere na lista depois da apuração. */
    public function votar(string $token, string $opcao): string
    {
        $c = $this->cedula($token) ?? throw new DomainException('Este link não vale mais.');

        return DB::transaction(function () use ($c, $opcao) {
            $e = DB::table('assoc_votacao_eleitores')->where('id', $c->eleitor_id)->lockForUpdate()->first();
            if ($e->votou) {
                throw new DomainException('Seu voto já foi registrado.');
            }
            if (now()->lt($c->abre_em) || now()->gt($c->fecha_em) || DB::table('assoc_votacoes')->where('id', $c->id)->value('apurada_em') !== null) {
                throw new DomainException('A votação não está aberta agora.');
            }
            if ($opcao !== self::BRANCO && ! array_key_exists($opcao, json_decode((string) $c->opcoes, true))) {
                throw new DomainException('Escolha uma das opções.');
            }
            $recibo = Str::upper(Str::random(12));
            DB::table('assoc_votos')->insert(['id' => (string) Str::uuid(), 'business_id' => (int) $c->business_id, 'votacao_id' => (int) $c->id, 'opcao' => $opcao, 'recibo' => $recibo,
                'associada_id' => $c->secreta ? null : (int) $e->associada_id]);
            // O link deixa de existir junto com o voto: não sobra caminho do link até a pessoa que votou.
            DB::table('assoc_votacao_eleitores')->where('id', $e->id)->update(['votou' => true, 'token_hash' => null]);
            if ($c->assembleia_id !== null) {
                // Quem vota pela internet conta como presente (ata e quórum).
                $contato = (int) DB::table('assoc_associadas')->where('id', $e->associada_id)->value('contact_id');
                DB::table('assoc_assembleia_presencas')->insertOrIgnore(['business_id' => (int) $c->business_id, 'assembleia_id' => (int) $c->assembleia_id, 'contact_id' => $contato, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $recibo;
        });
    }

    /** @return array{votos: array<string, int>, total: int, aptos: int, vencedora: ?string, empate: bool} */
    public function apurar(int $businessId, int $id, int $autorId): array
    {
        return DB::transaction(function () use ($businessId, $id, $autorId) {
            $v = DB::table('assoc_votacoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Votação não encontrada.');
            if ($v->apurada_em !== null) {
                return json_decode((string) $v->resultado, true);
            }
            $aptos = DB::table('assoc_votacao_eleitores')->where('votacao_id', $id)->count();
            $votaram = DB::table('assoc_votacao_eleitores')->where('votacao_id', $id)->where('votou', true)->count();
            if (now()->lt($v->fecha_em) && $votaram < $aptos) {
                throw new DomainException('A votação ainda está aberta. Só dá para apurar antes do fim se todos já votaram.');
            }
            $votos = array_map(fn () => 0, json_decode((string) $v->opcoes, true)) + [self::BRANCO => 0];
            foreach (DB::table('assoc_votos')->where('votacao_id', $id)->groupBy('opcao')->pluck(DB::raw('COUNT(*)'), 'opcao') as $o => $n) {
                $votos[$o] = (int) $n;
            }
            if (array_sum($votos) !== $votaram) {
                throw new DomainException('As cédulas não batem com a lista de quem votou. A apuração não foi gravada.');
            }
            $validos = array_diff_key($votos, [self::BRANCO => 1]);
            $max = max($validos);
            $venc = array_keys($validos, $max, true);
            $r = ['votos' => $votos, 'total' => $votaram, 'aptos' => $aptos, 'vencedora' => $max > 0 && count($venc) === 1 ? $venc[0] : null, 'empate' => $max > 0 && count($venc) > 1];
            DB::table('assoc_votacoes')->where('id', $id)->update(['apurada_em' => now(), 'resultado' => json_encode($r), 'updated_at' => now()]);
            Trilha::registrar($businessId, (int) $v->associacao_id, 'votacao', $id, 'apurou', null, $r, $autorId);
            if ($v->assembleia_id !== null) {
                $this->levarParaAta($v, $r);
            }

            return $r;
        });
    }

    /** Recibos em ordem alfabética, com a opção: cada pessoa confere o dela sem ninguém saber de quem é. @return list<array{recibo: string, opcao: string}> */
    public function recibos(int $businessId, int $id): array
    {
        $v = $this->votacao($businessId, $id);
        if ($v->apurada_em === null) {
            return [];
        }
        $nomes = json_decode((string) $v->opcoes, true);

        return DB::table('assoc_votos')->where('votacao_id', $id)->orderBy('recibo')->get(['recibo', 'opcao'])->map(fn ($x) => ['recibo' => $x->recibo, 'opcao' => $nomes[$x->opcao]['nome'] ?? 'Em branco'])->all();
    }

    private function votacao(int $businessId, int $id): object
    {
        return DB::table('assoc_votacoes')->where('business_id', $businessId)->where('id', $id)->first() ?? throw new DomainException('Votação não encontrada.');
    }

    /** @param  array{votos: array<string, int>, total: int, aptos: int, vencedora: ?string, empate: bool}  $r */
    private function levarParaAta(object $v, array $r): void
    {
        $as = Assembleia::query()->where('business_id', (int) $v->business_id)->find((int) $v->assembleia_id);
        if ($as === null || $as->situacao === 'cancelada') {
            return;
        }
        $nomes = json_decode((string) $v->opcoes, true);
        $texto = implode('; ', array_map(fn ($o, $n) => ($nomes[$o]['nome'] ?? 'em branco').': '.$n, array_keys($r['votos']), $r['votos']));
        $itens = array_values((array) $as->deliberacoes);
        $itens[] = ['item' => $v->titulo.' (votação pela internet: '.$texto.')', 'favor' => $r['vencedora'] !== null ? $r['votos'][$r['vencedora']] : 0,
            'contra' => $r['total'] - $r['votos'][self::BRANCO] - ($r['vencedora'] !== null ? $r['votos'][$r['vencedora']] : 0), 'abstencao' => $r['votos'][self::BRANCO],
            'resultado' => $r['vencedora'] !== null ? 'aprovado' : ($r['empate'] ? 'empate' : 'sem votos')];
        $as->forceFill(['deliberacoes' => $itens])->save();
    }
}
