<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Clinica\Entities\Consulta;

/** Pesquisa depois do atendimento: nota de 0 a 10 e um comentário opcional, uma resposta por consulta. */
final class SatisfacaoDaClinica
{
    public const DIAS_DO_LINK = 15;

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    /** @return array{link: string, mensagem: string} link novo a cada pedido; o anterior deixa de valer */
    public function preparar(int $businessId, int $consultaId): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'satisfacao');
        $c = Consulta::query()->where('business_id', $businessId)->findOrFail($consultaId);
        if ($c->situacao !== Consulta::ATENDIDA) {
            throw new DomainException('A pesquisa é para consulta atendida.');
        }
        $token = Str::random(40);
        $s = DB::table('clinica_satisfacao')->where('business_id', $businessId)->where('consulta_id', $consultaId)->first();
        if ($s?->respondida_em !== null) {
            throw new DomainException('Esta consulta já tem resposta.');
        }
        DB::table('clinica_satisfacao')->updateOrInsert(['business_id' => $businessId, 'consulta_id' => $consultaId], ['token_hash' => hash('sha256', $token), 'created_at' => now(), 'updated_at' => now()]);
        $link = route('clinica.pesquisa', $token);

        return ['link' => $link, 'mensagem' => 'Obrigado pela visita! De 0 a 10, quanto você recomendaria a clínica? Leva menos de um minuto: '.$link];
    }

    public function aberta(string $token): ?object
    {
        $s = DB::table('clinica_satisfacao as s')->join('business as b', 'b.id', '=', 's.business_id')->where('s.token_hash', hash('sha256', $token))->first(['s.*', 'b.name as clinica']);

        return $s !== null && $s->respondida_em === null && Carbon::parse($s->updated_at)->gt(now()->subDays(self::DIAS_DO_LINK)) && $this->funcoes->ligada((int) $s->business_id, 'clinica', 'satisfacao') ? $s : null;
    }

    public function responder(string $token, int $nota, ?string $comentario): void
    {
        $s = $this->aberta($token) ?? throw new DomainException('Este link não vale mais.');
        if ($nota < 0 || $nota > 10) {
            throw new DomainException('Escolha uma nota de 0 a 10.');
        }
        DB::table('clinica_satisfacao')->where('id', $s->id)->whereNull('respondida_em')->update(['nota' => $nota, 'respondida_em' => now(), 'updated_at' => now(),
            'comentario' => $comentario !== null && trim($comentario) !== '' ? Crypt::encryptString(mb_substr(trim($comentario), 0, 1000)) : null]);
    }

    /** NPS = % de 9 e 10 menos % de 0 a 6. @return array{respostas: int, nps: ?int, media: ?float, comentarios: list<array{nota: int, texto: string, quando: string}>} */
    public function resultado(int $businessId, Carbon $de, Carbon $ate): array
    {
        $r = DB::table('clinica_satisfacao')->where('business_id', $businessId)->whereBetween('respondida_em', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->orderByDesc('respondida_em')->get(['nota', 'comentario', 'respondida_em']);
        $n = $r->count();

        return ['respostas' => $n, 'media' => $n > 0 ? round((float) $r->avg('nota'), 1) : null,
            'nps' => $n > 0 ? (int) round(($r->where('nota', '>=', 9)->count() - $r->where('nota', '<=', 6)->count()) * 100 / $n) : null,
            'comentarios' => $r->whereNotNull('comentario')->take(50)->map(fn ($x) => ['nota' => (int) $x->nota, 'texto' => Crypt::decryptString($x->comentario), 'quando' => Carbon::parse($x->respondida_em)->toDateString()])->values()->all()];
    }
}
