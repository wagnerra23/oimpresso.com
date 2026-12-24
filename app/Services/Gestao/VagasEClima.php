<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Vagas com candidatos, e pesquisa de clima anônima.
 *
 * Na pesquisa, quem respondeu e o que foi respondido ficam em tabelas sem ligação e sem hora. O
 * resultado só aparece com `MINIMO_RESPOSTAS` ou mais, para ninguém ser reconhecido.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class VagasEClima
{
    public const ETAPAS = ['novo', 'entrevista', 'proposta', 'contratado', 'recusado'];

    public const MINIMO_RESPOSTAS = 5;

    public function vagas(int $biz): array
    {
        $candidatos = DB::table('gestao_candidatos')->where('business_id', $biz)->orderBy('id')->get()->groupBy('vaga_id');

        return DB::table('gestao_vagas as v')->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'v.setor_id')->where('s.business_id', $biz))
            ->where('v.business_id', $biz)->orderByRaw("v.situacao = 'aberta' DESC")->orderByDesc('v.id')->limit(100)->get(['v.*', 's.name as setor'])
            ->map(fn ($v) => (array) $v + ['candidatos' => $candidatos->get($v->id, collect())->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'etapa' => $c->etapa, 'user_id' => $c->user_id,
                'dados' => $c->dados ? json_decode(Crypt::decryptString($c->dados), true) : []])->all()])->all();
    }

    public function abrir(int $biz, array $d, int $quem): int
    {
        if (! empty($d['setor_id']) && ! DB::table('categories')->where('business_id', $biz)->where('category_type', 'hrm_department')->where('id', $d['setor_id'])->exists()) {
            throw new DomainException('Setor não encontrado.');
        }

        return DB::table('gestao_vagas')->insertGetId(['business_id' => $biz, 'titulo' => $d['titulo'], 'setor_id' => $d['setor_id'] ?? null, 'descricao' => $d['descricao'] ?? null,
            'prazo' => $d['prazo'] ?? null, 'criado_por' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function candidatar(int $biz, int $vagaId, string $nome, array $dados): int
    {
        if (! DB::table('gestao_vagas')->where('business_id', $biz)->where('id', $vagaId)->where('situacao', 'aberta')->exists()) {
            throw new DomainException('Esta vaga não está aberta.');
        }

        return DB::table('gestao_candidatos')->insertGetId(['business_id' => $biz, 'vaga_id' => $vagaId, 'nome' => $nome, 'dados' => Crypt::encryptString(json_encode($dados, JSON_UNESCAPED_UNICODE)), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Contratado preenche a vaga e guarda o cadastro da pessoa que entrou. */
    public function mover(int $biz, int $candidatoId, string $etapa, ?int $userId = null): void
    {
        if (! in_array($etapa, self::ETAPAS, true)) {
            throw new DomainException('Etapa desconhecida.');
        }
        $c = DB::table('gestao_candidatos')->where('business_id', $biz)->where('id', $candidatoId)->first() ?? throw new DomainException('Candidato não encontrado.');
        if ($userId && ! DB::table('users')->where('business_id', $biz)->where('id', $userId)->exists()) {
            throw new DomainException('Pessoa não encontrada nesta empresa.');
        }
        DB::transaction(function () use ($c, $etapa, $userId) {
            DB::table('gestao_candidatos')->where('id', $c->id)->update(['etapa' => $etapa, 'user_id' => $userId, 'updated_at' => now()]);
            if ($etapa === 'contratado') {
                DB::table('gestao_vagas')->where('id', $c->vaga_id)->update(['situacao' => 'preenchida', 'updated_at' => now()]);
            }
        });
    }

    /** @param list<string> $perguntas */
    public function abrirPesquisa(int $biz, string $titulo, array $perguntas, ?string $encerraEm, int $quem): int
    {
        return DB::table('gestao_pesquisas')->insertGetId(['business_id' => $biz, 'titulo' => $titulo, 'perguntas' => json_encode(array_values($perguntas), JSON_UNESCAPED_UNICODE), 'encerra_em' => $encerraEm, 'criado_por' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param list<int> $notas uma nota de 0 a 10 por pergunta */
    public function responder(User $user, int $pesquisaId, array $notas): void
    {
        $biz = (int) $user->business_id;
        $p = DB::table('gestao_pesquisas')->where('business_id', $biz)->where('id', $pesquisaId)->first() ?? throw new DomainException('Pesquisa não encontrada.');
        if ($p->encerra_em && $p->encerra_em < CarbonImmutable::now()->toDateString()) {
            throw new DomainException('Esta pesquisa já terminou.');
        }
        $notas = array_values(array_map('intval', $notas));
        if (count($notas) !== count(json_decode($p->perguntas, true)) || min($notas) < 0 || max($notas) > 10) {
            throw new DomainException('Dê uma nota de 0 a 10 para cada pergunta.');
        }
        DB::transaction(function () use ($biz, $user, $pesquisaId, $notas) {
            // Sem hora: a ordem em que as pessoas responderam não fica guardada.
            if (! DB::table('gestao_pesquisa_participacoes')->insertOrIgnore(['business_id' => $biz, 'pesquisa_id' => $pesquisaId, 'user_id' => $user->id])) {
                throw new DomainException('Você já respondeu esta pesquisa.');
            }
            DB::table('gestao_pesquisa_respostas')->insert(['id' => (string) Str::uuid(), 'business_id' => $biz, 'pesquisa_id' => $pesquisaId, 'respostas' => json_encode($notas)]);
        });
    }

    public function pesquisas(User $user, bool $veResultado): array
    {
        $biz = (int) $user->business_id;
        $minhas = DB::table('gestao_pesquisa_participacoes')->where('business_id', $biz)->where('user_id', $user->id)->pluck('pesquisa_id')->all();
        $respostas = $veResultado ? DB::table('gestao_pesquisa_respostas')->where('business_id', $biz)->get(['pesquisa_id', 'respostas'])->groupBy('pesquisa_id') : collect();

        return DB::table('gestao_pesquisas')->where('business_id', $biz)->orderByDesc('id')->limit(20)->get()->map(function ($p) use ($minhas, $respostas, $veResultado) {
            $perguntas = json_decode($p->perguntas, true);
            $notas = $respostas->get($p->id, collect())->map(fn ($r) => json_decode($r->respostas, true));

            return [
                'id' => (int) $p->id, 'titulo' => $p->titulo, 'perguntas' => $perguntas, 'encerra_em' => $p->encerra_em, 'respondi' => in_array($p->id, $minhas),
                'aberta' => ! $p->encerra_em || $p->encerra_em >= CarbonImmutable::now()->toDateString(),
                'respostas' => $veResultado ? $notas->count() : null,
                'medias' => $veResultado && $notas->count() >= self::MINIMO_RESPOSTAS ? array_map(fn ($i) => round((float) $notas->avg($i), 1), array_keys($perguntas)) : null,
            ];
        })->all();
    }
}
