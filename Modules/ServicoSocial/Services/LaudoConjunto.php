<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\ServicoSocial\Entities\Assinatura;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Events\LaudoConjuntoConcluido;

/**
 * Laudo biopsicossocial conjunto em seções (US-SS-003 · Res. CFESS 557/2009).
 *
 *  - uma seção por profissão; só quem tem aquele papel na equipe do plano escreve e assina a sua,
 *    e a seção fica travada para os demais (e para todos depois de assinada);
 *  - a seção do módulo que já existe traz o resumo lido do Model do dono ({@see FontesDaSecao});
 *  - a conclusão conjunta só abre com todas as seções assinadas e só fecha com a assinatura de
 *    todas as profissões do laudo. Depois da 1ª assinatura, o texto da conclusão não muda;
 *  - o laudo é subsídio técnico; nunca certifica a deficiência.
 */
class LaudoConjunto
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly FontesDaSecao $fontes,
        private readonly AssinaturaIcpBrasil $icp,
        private readonly Auditar $auditar,
    ) {}

    /** Profissões do laudo: as obrigatórias + as escolhidas, na ordem da config. @param list<string> $escolhidas @return list<string> */
    public function profissoes(array $escolhidas): array
    {
        return array_values(array_filter(Secao::profissoes(), static fn (string $p) => (bool) (Secao::config($p)['obrigatoria'] ?? false) || in_array($p, $escolhidas, true)));
    }

    /** @param list<string> $escolhidas */
    public function criar(Plano $plano, Authenticatable $user, array $escolhidas): Laudo
    {
        $aberto = Laudo::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->whereNull('concluido_em')->exists();
        if ($aberto) {
            throw ValidationException::withMessages(['plano_id' => 'Este plano já tem um laudo conjunto em andamento.']);
        }

        return DB::transaction(function () use ($plano, $user, $escolhidas) {
            $laudo = Laudo::query()->create([
                'business_id' => $plano->business_id,
                'fhir_id' => (string) Str::uuid(),
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'created_by' => (int) $user->getAuthIdentifier(),
            ]);
            foreach ($this->profissoes($escolhidas) as $p) {
                Secao::query()->create(['business_id' => $plano->business_id, 'laudo_id' => $laudo->id, 'profissao' => $p]);
            }
            $this->auditar->registrar((int) $plano->business_id, $user, 'laudo_criado', (int) $plano->id, 'laudo', (int) $laudo->id);

            return $laudo;
        });
    }

    /** Membro da equipe que responde pela seção, se o usuário tem aquele papel no plano. */
    public function membroDaSecao(Plano $plano, Secao $secao, Authenticatable $user): ?Membro
    {
        $papel = (string) (Secao::config($secao->profissao)['papel'] ?? $secao->profissao);

        return $this->acesso->membroComPapel($plano, $user, $papel);
    }

    public function salvarSecao(Plano $plano, Laudo $laudo, Secao $secao, Authenticatable $user, string $texto): Secao
    {
        abort_if($this->membroDaSecao($plano, $secao, $user) === null, 403, 'Só o profissional desta seção a escreve.');
        $this->exigirConselhoConferido($plano, $secao, $user);
        if ($secao->assinada()) {
            throw ValidationException::withMessages(['texto' => 'Esta seção já foi assinada e não muda mais.']);
        }
        $secao->fill([
            'texto' => $texto,
            'dados_modulo' => $this->fontes->resumo($secao->profissao, (int) $plano->business_id, (int) $laudo->paciente_id),
            'editado_por' => (int) $user->getAuthIdentifier(),
            'editado_em' => now(),
        ])->save();
        $this->auditar->registrar((int) $plano->business_id, $user, 'secao_salva', (int) $plano->id, 'secao', (int) $secao->id, ['profissao' => $secao->profissao]);

        return $secao;
    }

    /** Seção do laudo só é escrita e assinada com o registro do conselho do papel conferido (ADR 0472). */
    private function exigirConselhoConferido(Plano $plano, Secao $secao, Authenticatable $user): void
    {
        $papel = (string) (Secao::config($secao->profissao)['papel'] ?? $secao->profissao);
        abort_unless(
            app(ConferenciaDoConselho::class)->podeEscreverNoPapel($user, $papel, (int) $plano->business_id),
            403,
            'Seu registro no conselho desta profissão não está conferido: você lê o laudo, mas não escreve nem assina.',
        );
    }

    /** O documento exato que o profissional assina: texto da seção, dados do módulo e o registro dele. */
    public function documentoDaSecao(Laudo $laudo, Secao $secao, Membro $membro): string
    {
        return $this->json([
            'documento' => 'laudo_biopsicossocial_conjunto.secao',
            'laudo' => $laudo->fhir_id,
            'profissao' => $secao->profissao,
            'titulo' => (string) (Secao::config($secao->profissao)['rotulo'] ?? $secao->profissao),
            'profissional' => ['conselho' => $membro->conselho, 'registro' => $membro->registro, 'uf' => $membro->uf],
            'texto' => (string) $secao->texto,
            'dados_modulo' => $secao->dados_modulo,
            'aviso' => (string) config('servicosocial.aviso_subsidio'),
        ]);
    }

    public function assinarSecao(Plano $plano, Laudo $laudo, Secao $secao, Authenticatable $user, string $cms): Secao
    {
        $membro = $this->membroDaSecao($plano, $secao, $user);
        abort_if($membro === null, 403, 'Só o profissional desta seção a assina.');
        $this->exigirConselhoConferido($plano, $secao, $user);
        if ($secao->assinada()) {
            throw ValidationException::withMessages(['assinatura' => 'Esta seção já foi assinada.']);
        }
        if (trim((string) $secao->texto) === '') {
            throw ValidationException::withMessages(['assinatura' => 'Escreva a seção antes de assinar.']);
        }
        // E1-04 (ADR 0478): texto da Jana na seção só assina depois do "Revisei" do profissional.
        if (RascunhoDaJana::aguardaRevisao($secao)) {
            throw ValidationException::withMessages(['assinatura' => 'A seção tem texto da Jana ainda não revisado. Leia, ajuste e marque "Revisei" antes de assinar.']);
        }
        $documento = $this->documentoDaSecao($laudo, $secao, $membro);
        $cert = $this->conferir($plano, $user, 'secao', (int) $secao->id, $documento, $cms);
        $profissional = ['conselho' => (string) $membro->conselho, 'registro' => $membro->registro, 'uf' => $membro->uf];

        return DB::transaction(function () use ($plano, $secao, $user, $profissional, $documento, $cms, $cert) {
            $assinatura = $this->icp->registrar((int) $plano->business_id, 'secao', (int) $secao->id, $secao->profissao, $user, $profissional, $documento, $cms, $cert);
            $secao->fill(['assinatura_id' => $assinatura->id, 'documento_hash' => $assinatura->documento_hash, 'assinada_em' => now()])->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'secao_assinada', (int) $plano->id, 'secao', (int) $secao->id, ['profissao' => $secao->profissao]);

            return $secao;
        });
    }

    /**
     * Profissão do laudo pela qual o usuário responde (papel ativo na equipe), ou null.
     *
     * @param  list<string>  $excluir  profissões já resolvidas
     */
    public function profissaoDoUsuario(Plano $plano, Laudo $laudo, Authenticatable $user, array $excluir = []): ?string
    {
        foreach ($laudo->secoes as $secao) {
            if (! in_array($secao->profissao, $excluir, true) && $this->membroDaSecao($plano, $secao, $user) !== null) {
                return $secao->profissao;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $respostas */
    public function salvarConclusao(Plano $plano, Laudo $laudo, Authenticatable $user, array $respostas, string $texto): Laudo
    {
        $laudo->loadMissing('secoes');
        $minha = $this->profissaoDoUsuario($plano, $laudo, $user);
        abort_if($minha === null, 403, 'Só a equipe do laudo escreve a conclusão.');
        /** @var Secao $secaoMinha */
        $secaoMinha = $laudo->secoes->firstWhere('profissao', $minha);
        $this->exigirConselhoConferido($plano, $secaoMinha, $user);
        if ($laudo->situacao() === 'em_secoes') {
            throw ValidationException::withMessages(['conclusao' => 'A conclusão conjunta abre quando todas as seções estiverem assinadas.']);
        }
        if ($laudo->conclusao_travada_em !== null) {
            throw ValidationException::withMessages(['conclusao' => 'A conclusão já tem assinatura e não muda mais.']);
        }
        $limpas = [];
        foreach (array_keys((array) config('servicosocial.conclusao_perguntas', [])) as $k) {
            if (array_key_exists($k, $respostas) && $respostas[$k] !== null && $respostas[$k] !== '') {
                $limpas[$k] = filter_var($respostas[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }
        $laudo->fill(['conclusao_respostas' => $limpas, 'conclusao_texto' => $texto])->save();
        $this->auditar->registrar((int) $plano->business_id, $user, 'conclusao_salva', (int) $plano->id, 'laudo', (int) $laudo->id);

        return $laudo;
    }

    /** O documento exato da conclusão conjunta: respostas, texto e o hash de cada seção assinada. */
    public function documentoDaConclusao(Laudo $laudo): string
    {
        $laudo->loadMissing('secoes');
        $perguntas = (array) config('servicosocial.conclusao_perguntas', []);

        return $this->json([
            'documento' => 'laudo_biopsicossocial_conjunto.conclusao',
            'laudo' => $laudo->fhir_id,
            'respostas' => collect($perguntas)->map(fn ($texto, $k) => ['pergunta' => $texto, 'resposta' => $laudo->conclusao_respostas[$k] ?? null])->values()->all(),
            'texto' => (string) $laudo->conclusao_texto,
            'secoes' => $laudo->secoes->mapWithKeys(fn (Secao $s) => [$s->profissao => $s->documento_hash])->all(),
            'aviso' => (string) config('servicosocial.aviso_subsidio'),
        ]);
    }

    /** Profissões que já assinaram a conclusão. @return list<string> */
    public function assinaramConclusao(Laudo $laudo): array
    {
        return Assinatura::query()->where('business_id', $laudo->business_id)->where('alvo', 'conclusao')->where('alvo_id', $laudo->id)
            ->pluck('profissao')->filter()->map(fn ($p) => (string) $p)->values()->all();
    }

    public function conclusaoCompleta(Laudo $laudo): bool
    {
        $perguntas = array_keys((array) config('servicosocial.conclusao_perguntas', []));
        $respostas = (array) ($laudo->conclusao_respostas ?? []);

        return trim((string) $laudo->conclusao_texto) !== '' && array_diff($perguntas, array_keys($respostas)) === [];
    }

    public function assinarConclusao(Plano $plano, Laudo $laudo, Authenticatable $user, string $cms): Laudo
    {
        $laudo->loadMissing('secoes');
        $ja = $this->assinaramConclusao($laudo);
        $profissao = $this->profissaoDoUsuario($plano, $laudo, $user, $ja);
        if ($profissao === null) {
            abort_if($this->profissaoDoUsuario($plano, $laudo, $user) === null, 403, 'Só a equipe do laudo assina a conclusão.');
            throw ValidationException::withMessages(['assinatura' => 'A sua profissão já assinou a conclusão.']);
        }
        if ($laudo->situacao() !== 'em_conclusao' || ! $this->conclusaoCompleta($laudo)) {
            throw ValidationException::withMessages(['assinatura' => 'Responda às perguntas e escreva a conclusão antes de assinar; todas as seções precisam estar assinadas.']);
        }
        /** @var Secao $secao */
        $secao = $laudo->secoes->firstWhere('profissao', $profissao);
        $this->exigirConselhoConferido($plano, $secao, $user);
        $membro = $this->membroDaSecao($plano, $secao, $user);
        $documento = $this->documentoDaConclusao($laudo);
        $cert = $this->conferir($plano, $user, 'conclusao', (int) $laudo->id, $documento, $cms);
        $profissional = ['conselho' => (string) $membro?->conselho, 'registro' => $membro?->registro, 'uf' => $membro?->uf];

        return DB::transaction(function () use ($plano, $laudo, $user, $profissao, $profissional, $documento, $cms, $cert, $ja) {
            $this->icp->registrar((int) $plano->business_id, 'conclusao', (int) $laudo->id, $profissao, $user, $profissional, $documento, $cms, $cert);
            $faltam = array_diff($laudo->secoes->pluck('profissao')->all(), [...$ja, $profissao]);
            $laudo->fill([
                'conclusao_travada_em' => $laudo->conclusao_travada_em ?? now(),
                'concluido_em' => $faltam === [] ? now() : null,
            ])->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'conclusao_assinada', (int) $plano->id, 'laudo', (int) $laudo->id, ['profissao' => $profissao, 'faltam' => array_values($faltam)]);
            if ($faltam === []) {
                // E1-05 (ADR 0478): a última assinatura avisa o paciente "seu laudo ficou pronto" (depois do commit).
                DB::afterCommit(static fn () => event(new LaudoConjuntoConcluido((int) $laudo->business_id, (int) $laudo->id)));
            }

            return $laudo;
        });
    }

    /**
     * Confere a assinatura; a recusa fica na auditoria (fora da transação, para não se perder).
     *
     * @return array{titular: string, emissor: string, serial: string, sha256: string, validade: \Illuminate\Support\Carbon, cadeia_verificada: bool}
     */
    private function conferir(Plano $plano, Authenticatable $user, string $alvo, int $alvoId, string $documento, string $cms): array
    {
        try {
            return $this->icp->verificar($documento, $cms);
        } catch (ValidationException $e) {
            $this->auditar->registrar((int) $plano->business_id, $user, 'assinatura_recusada', (int) $plano->id, $alvo, $alvoId, ['motivo' => $e->errors()['assinatura'][0] ?? null]);

            throw $e;
        }
    }

    /** @param array<string, mixed> $dados */
    private function json(array $dados): string
    {
        return (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
