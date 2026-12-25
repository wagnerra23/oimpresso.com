<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;

/** Voluntário com termo de adesão (Lei 9.608/1998, art. 2º), horas e certificado que se confere pelo código. */
final class VoluntariosDaAssociacao
{
    /** @return array{id: int, link: string} */
    public function cadastrar(Associacao $a, int $autorId, string $nome, string $atividade): array
    {
        if (mb_strlen(trim($nome)) < 3 || mb_strlen(trim($atividade)) < 3) {
            throw new DomainException('Informe o nome e o que a pessoa vai fazer: a lei pede os dois no termo.');
        }
        $token = Str::random(40);
        $id = (int) DB::table('assoc_voluntarios')->insertGetId(['business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->id, 'nome' => trim($nome), 'atividade' => trim($atividade), 'token_hash' => hash('sha256', $token),
            'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'link' => route('associacoes.termo', $token)];
    }

    public function doTermo(string $token): ?object
    {
        return DB::table('assoc_voluntarios as v')->join('assoc_associacoes as a', 'a.id', '=', 'v.associacao_id')->where('v.token_hash', hash('sha256', $token))->whereNull('v.termo_aceito_em')->first(['v.*', 'a.nome as associacao', 'a.cnpj']);
    }

    public function aceitar(string $token): void
    {
        $v = $this->doTermo($token) ?? throw new DomainException('Este link não vale mais.');
        DB::table('assoc_voluntarios')->where('id', $v->id)->whereNull('termo_aceito_em')->update(['termo_versao' => config('associacoes.termo_voluntario.versao'), 'termo_aceito_em' => now(), 'token_hash' => null, 'updated_at' => now()]);
        Trilha::registrar((int) $v->business_id, (int) $v->associacao_id, 'voluntario', (int) $v->id, 'aceitou_termo');
    }

    public function lancarHoras(int $businessId, int $id, int $autorId, Carbon $dia, float $horas, string $oQue): void
    {
        $v = DB::table('assoc_voluntarios')->where('business_id', $businessId)->where('id', $id)->first() ?? throw new DomainException('Voluntário não encontrado.');
        if ($v->termo_aceito_em === null) {
            throw new DomainException('O termo ainda não foi aceito. Sem ele não se lançam horas.');
        }
        if ($horas <= 0 || $horas > 24 || $dia->isFuture() || trim($oQue) === '') {
            throw new DomainException('Informe o dia (até hoje), as horas (até 24) e o que foi feito.');
        }
        $doDia = (float) DB::table('assoc_voluntario_horas')->where('voluntario_id', $id)->where('dia', $dia->toDateString())->where('o_que', '!=', trim($oQue))->sum('horas');
        if ($doDia + $horas > 24) {
            throw new DomainException('As horas deste dia passam de 24.');
        }
        DB::table('assoc_voluntario_horas')->updateOrInsert(['voluntario_id' => $id, 'dia' => $dia->toDateString(), 'o_que' => mb_substr(trim($oQue), 0, 191)], ['business_id' => $businessId, 'horas' => round($horas, 2), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{codigo: string, texto: string} */
    public function certificar(int $businessId, int $id, int $autorId, Carbon $de, Carbon $ate): array
    {
        $v = DB::table('assoc_voluntarios as v')->join('assoc_associacoes as a', 'a.id', '=', 'v.associacao_id')->where('v.business_id', $businessId)->where('v.id', $id)->first(['v.nome', 'v.atividade', 'a.nome as associacao', 'a.cnpj']) ?? throw new DomainException('Voluntário não encontrado.');
        $h = (float) DB::table('assoc_voluntario_horas')->where('voluntario_id', $id)->whereBetween('dia', [$de->toDateString(), $ate->toDateString()])->sum('horas');
        if ($h <= 0) {
            throw new DomainException('Não há horas lançadas neste período.');
        }
        $ja = DB::table('assoc_certificados')->where('voluntario_id', $id)->where('de', $de->toDateString())->where('ate', $ate->toDateString())->where('horas', $h)->value('codigo');
        $codigo = $ja ?? Str::upper(Str::random(12));
        if ($ja === null) {
            DB::table('assoc_certificados')->insert(['business_id' => $businessId, 'voluntario_id' => $id, 'codigo' => $codigo, 'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'horas' => $h, 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['codigo' => $codigo, 'texto' => 'A '.$v->associacao.($v->cnpj ? ', CNPJ '.$v->cnpj : '').', certifica que '.$v->nome.' foi voluntário(a) em "'.$v->atividade.'" de '.$de->format('d/m/Y').' a '.$ate->format('d/m/Y').', com '.rtrim(rtrim(number_format($h, 2, ',', '.'), '0'), ',')." horas.\nConfira em ".route('associacoes.certificado', $codigo)];
    }

    /** Conferência pública: responde só o que está no certificado. */
    public function conferir(string $codigo): ?object
    {
        return DB::table('assoc_certificados as c')->join('assoc_voluntarios as v', 'v.id', '=', 'c.voluntario_id')->join('assoc_associacoes as a', 'a.id', '=', 'v.associacao_id')->where('c.codigo', $codigo)->first(['v.nome', 'v.atividade', 'c.de', 'c.ate', 'c.horas', 'a.nome as associacao']);
    }
}
