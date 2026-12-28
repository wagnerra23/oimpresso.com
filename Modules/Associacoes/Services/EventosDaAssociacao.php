<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;

/** Evento com inscrição pelo link: respeita a vaga, forma fila de espera e chama o primeiro quando alguém sai. */
final class EventosDaAssociacao
{
    /** @param  array{titulo: string, inicio: Carbon, local?: ?string, vagas?: ?int, so_associados: bool}  $d */
    public function criar(Associacao $a, int $autorId, array $d): int
    {
        if ($d['inicio']->isPast() || (isset($d['vagas']) && $d['vagas'] < 1)) {
            throw new DomainException('O evento precisa ser no futuro e ter pelo menos uma vaga.');
        }
        do {
            $codigo = Str::lower(Str::random(12));
        } while (DB::table('assoc_eventos')->where('codigo', $codigo)->exists());

        return (int) DB::table('assoc_eventos')->insertGetId(['business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'titulo' => trim($d['titulo']), 'inicio' => $d['inicio'], 'local' => $d['local'] ?? null, 'vagas' => $d['vagas'] ?? null,
            'so_associados' => $d['so_associados'], 'codigo' => $codigo, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function doCodigo(string $codigo): ?object
    {
        $e = DB::table('assoc_eventos as e')->join('assoc_associacoes as a', 'a.id', '=', 'e.associacao_id')->where('e.codigo', $codigo)->whereNull('e.cancelado_em')->where('e.inicio', '>', now())->first(['e.*', 'a.nome as associacao', 'a.situacao as da']);
        if ($e === null || $e->da === 'desligada' || ! app(\App\Services\Funcoes\FuncoesDaEmpresa::class)->ligada((int) $e->business_id, 'associacoes', 'eventos')) {
            return null;
        }
        $e->ocupadas = DB::table('assoc_evento_inscricoes')->where('evento_id', $e->id)->whereIn('situacao', ['inscrita', 'presente'])->count();

        return $e;
    }

    /**
     * Inscreve pelo link. A mesma pessoa (celular) tem uma inscrição só.
     *
     * @return string inscrita|espera|recebida; "recebida" é a resposta quando o evento é só de associados e o
     *                celular não foi achado: quem tenta números não descobre quem é da associação
     */
    public function inscrever(string $codigo, string $nome, string $celular): string
    {
        $e = $this->doCodigo($codigo) ?? throw new DomainException('As inscrições deste evento estão fechadas.');
        $tel = (string) preg_replace('/\D/', '', $celular);
        $tel = strlen($tel) > 11 && str_starts_with($tel, '55') ? substr($tel, 2) : $tel;
        if (mb_strlen(trim($nome)) < 3 || strlen($tel) < 10 || strlen($tel) > 11) {
            throw new DomainException('Informe o nome e o celular com DDD.');
        }

        return DB::transaction(function () use ($e, $nome, $tel) {
            $ev = DB::table('assoc_eventos')->where('id', $e->id)->lockForUpdate()->first();
            $associada = DB::table('assoc_associadas as a')->join('contacts as c', 'c.id', '=', 'a.contact_id')->where('a.business_id', (int) $ev->business_id)->where('a.associacao_id', (int) $ev->associacao_id)->where('a.situacao', 'ativa')
                ->where('c.mobile', 'like', '%'.substr($tel, -4))->get(['a.id', 'c.mobile'])->first(fn ($x) => substr((string) preg_replace('/\D/', '', (string) $x->mobile), -8) === substr($tel, -8));
            if ($ev->so_associados && $associada === null) {
                return 'recebida';
            }
            $hash = hash_hmac('sha256', $ev->id.':'.substr($tel, 0, 2).substr($tel, -8), (string) config('app.key'));
            $ja = DB::table('assoc_evento_inscricoes')->where('evento_id', $ev->id)->where('pessoa_hash', $hash)->first();
            if ($ja !== null && $ja->situacao !== 'cancelada') {
                return $ev->so_associados ? 'recebida' : (string) $ja->situacao;
            }
            $s = $ev->vagas === null || DB::table('assoc_evento_inscricoes')->where('evento_id', $ev->id)->whereIn('situacao', ['inscrita', 'presente'])->count() < (int) $ev->vagas ? 'inscrita' : 'espera';
            $d = ['nome' => mb_substr(trim($nome), 0, 120), 'celular' => Crypt::encryptString($tel), 'situacao' => $s, 'associada_id' => $associada?->id, 'updated_at' => now()];
            if ($ja !== null) {
                // Quem cancelou e voltou vai para o fim da fila: a ordem é a do novo pedido.
                DB::table('assoc_evento_inscricoes')->where('id', $ja->id)->update($d + ['created_at' => now()]);
            } else {
                DB::table('assoc_evento_inscricoes')->insert($d + ['business_id' => (int) $ev->business_id, 'evento_id' => (int) $ev->id, 'pessoa_hash' => $hash, 'created_at' => now()]);
            }

            return $ev->so_associados ? 'recebida' : $s;
        });
    }

    /** Alguém saiu: a vaga vai para o primeiro da espera. Devolve o nome de quem entrou, para a diretoria avisar. */
    public function cancelarInscricao(int $businessId, int $id): ?string
    {
        return DB::transaction(function () use ($businessId, $id) {
            $i = DB::table('assoc_evento_inscricoes')->where('business_id', $businessId)->where('id', $id)->first() ?? throw new DomainException('Inscrição não encontrada.');
            $ev = DB::table('assoc_eventos')->where('id', $i->evento_id)->lockForUpdate()->first();
            DB::table('assoc_evento_inscricoes')->where('id', $id)->update(['situacao' => 'cancelada', 'updated_at' => now()]);
            if ($i->situacao !== 'inscrita' || Carbon::parse($ev->inicio)->isPast()) {
                return null;
            }
            $prox = DB::table('assoc_evento_inscricoes')->where('evento_id', $ev->id)->where('situacao', 'espera')->orderBy('created_at')->orderBy('id')->first();
            if ($prox === null) {
                return null;
            }
            DB::table('assoc_evento_inscricoes')->where('id', $prox->id)->update(['situacao' => 'inscrita', 'updated_at' => now()]);

            return (string) $prox->nome;
        });
    }

    public function presenca(int $businessId, int $id): void
    {
        DB::table('assoc_evento_inscricoes')->where('business_id', $businessId)->where('id', $id)->whereIn('situacao', ['inscrita', 'espera'])->update(['situacao' => 'presente', 'updated_at' => now()]);
    }
}
