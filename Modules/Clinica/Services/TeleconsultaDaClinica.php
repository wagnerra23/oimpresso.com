<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Clinica\Entities\Consulta;

/**
 * Consulta por vídeo: a clínica informa o endereço da sala (o serviço de vídeo que ela já usa) e o
 * paciente só chega à sala depois de aceitar o termo. Aceite e entrada ficam na consulta.
 */
final class TeleconsultaDaClinica
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly AgendaDaClinica $agenda) {}

    /** @return array{link: string, mensagem: string} */
    public function preparar(int $businessId, int $userId, int $consultaId, string $salaUrl): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'teleconsulta');
        $c = Consulta::query()->where('business_id', $businessId)->findOrFail($consultaId);
        if ($c->situacao !== Consulta::MARCADA) {
            throw new DomainException('Só dá para abrir vídeo de uma consulta marcada.');
        }
        if (! preg_match('#^https://[^\s/]+\.[^\s]+$#', $salaUrl) || mb_strlen($salaUrl) > 255) {
            throw new DomainException('Informe o endereço da sala de vídeo, começando com https://.');
        }
        $token = Str::random(40);
        // Gerar de novo troca o link e a sala. O termo já aceito e a entrada são registro do atendimento: ficam.
        DB::table('clinica_teleconsultas')->updateOrInsert(['business_id' => $businessId, 'consulta_id' => $consultaId],
            fn (bool $existe) => ['sala_url' => $salaUrl, 'token_hash' => hash('sha256', $token), 'updated_at' => now()] + ($existe ? [] : ['created_at' => now()]));
        $this->agenda->registrar($c, 'video', $userId);
        $link = route('clinica.video', $token);

        return ['link' => $link, 'mensagem' => 'Sua consulta por vídeo é em '.$c->inicio->format('d/m').' às '.$c->inicio->format('H:i').'. Entre por aqui na hora: '.$link];
    }

    /** @return list<array{id: int, inicio: string, profissional: ?string, termo_versao: ?string, termo_aceito_em: ?string, entrou_em: ?string}> as consultas por vídeo, para o prontuário */
    public function doPaciente(int $businessId, int $contactId): array
    {
        return DB::table('clinica_teleconsultas as t')->join('clinica_consultas as c', 'c.id', '=', 't.consulta_id')->leftJoin('users as u', 'u.id', '=', 'c.profissional_user_id')
            ->where('t.business_id', $businessId)->where('c.contact_id', $contactId)->whereNotNull('t.termo_aceito_em')->orderByDesc('c.inicio')->limit(100)
            ->get(['t.id', 'c.inicio', 'u.first_name', 'u.last_name', 't.termo_versao', 't.termo_aceito_em', 't.entrou_em'])
            ->map(fn ($t) => ['id' => (int) $t->id, 'inicio' => (string) $t->inicio, 'profissional' => $t->first_name !== null ? trim($t->first_name.' '.$t->last_name) : null,
                'termo_versao' => $t->termo_versao, 'termo_aceito_em' => $t->termo_aceito_em, 'entrou_em' => $t->entrou_em])->all();
    }

    /** Vale de 30 minutos antes até 2 horas depois do fim da consulta. */
    public function sala(string $token): ?object
    {
        $t = DB::table('clinica_teleconsultas as t')->join('clinica_consultas as c', 'c.id', '=', 't.consulta_id')->join('business as b', 'b.id', '=', 't.business_id')
            ->where('t.token_hash', hash('sha256', $token))->first(['t.*', 'c.inicio', 'c.duracao_min', 'c.situacao', 'b.name as clinica']);
        if ($t === null || $t->situacao !== Consulta::MARCADA || ! $this->funcoes->ligada((int) $t->business_id, 'clinica', 'teleconsulta')) {
            return null;
        }
        $ini = \Illuminate\Support\Carbon::parse($t->inicio);
        $t->abre = now()->between($ini->copy()->subMinutes(30), $ini->copy()->addMinutes((int) $t->duracao_min + 120));

        return $t;
    }

    /** Aceita o termo e devolve o endereço da sala. Sem aceite, a sala não aparece. */
    public function entrar(string $token, bool $aceito): string
    {
        $t = $this->sala($token) ?? throw new DomainException('Este link não vale mais. Peça um novo para a clínica.');
        if (! $t->abre) {
            throw new DomainException('A sala abre 30 minutos antes da consulta.');
        }
        if ($t->termo_aceito_em === null && ! $aceito) {
            throw new DomainException('Para entrar, aceite o termo de atendimento por vídeo.');
        }
        DB::table('clinica_teleconsultas')->where('id', $t->id)->update(['termo_aceito_em' => $t->termo_aceito_em ?? now(), 'termo_versao' => $t->termo_versao ?? config('clinica.teleconsulta_termo.versao'),
            'entrou_em' => $t->entrou_em ?? now(), 'updated_at' => now()]);

        return (string) $t->sala_url;
    }
}
