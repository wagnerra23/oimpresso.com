<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Ai\Agents\RascunhoDaSecaoAgent;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\RascunhoIa;
use Modules\ServicoSocial\Entities\Secao;

/**
 * O laudo que se monta sozinho (E1-04 · ADR 0478): a Jana escreve o rascunho de uma seção com o
 * que já foi registrado; o profissional da seção usa, revisa e assina.
 *
 * Regras que os testes E1-04 provam:
 *  - só o profissional daquela seção pede o rascunho, e só com a seção aberta;
 *  - LGPD: só com a autorização `rascunho_ia` do paciente (Fisio, opcional, começa desligada) e só
 *    com provedor da lista dos que não treinam com o conteúdo. Sem isso, nada é mandado à IA;
 *  - o que vai para a IA é só o que a seção já mostra (resumo do módulo dono), as escalas que o
 *    paciente autorizou e os títulos da linha do tempo — nunca nome, CPF ou contato;
 *  - o texto da IA é limpo ({@see LinguagemDoRascunho}): nunca "diagnóstico", nunca "cura";
 *  - texto da IA usado na seção fica marcado (`em_revisao`) e a seção NÃO assina até o
 *    profissional dizer "Revisei" — o {@see LaudoConjunto::assinarSecao()} confere;
 *  - descartar um rascunho em revisão tira o texto da IA da seção (volta o do profissional, ou vazio);
 *  - a IA nunca assina: assinar continua sendo o ICP-Brasil do profissional.
 */
final class RascunhoDaJana
{
    public const FINALIDADE = 'rascunho_ia';

    public function __construct(
        private readonly LaudoConjunto $laudos,
        private readonly FontesDaSecao $fontes,
        private readonly Auditar $auditar,
    ) {}

    /** O paciente autorizou o rascunho com IA? (Fisio é o dono do consentimento; sem ele, não.) */
    public function autorizado(int $businessId, int $pacienteId): bool
    {
        $paciente = $this->paciente($businessId, $pacienteId);
        if ($paciente === null || ! class_exists(\Modules\Fisio\Services\Consentimentos::class)) {
            return false;
        }

        return app(\Modules\Fisio\Services\Consentimentos::class)->vigente($paciente, self::FINALIDADE);
    }

    public function provedorPermitido(): bool
    {
        $provedor = (new RascunhoDaSecaoAgent)->provider() ?? (string) config('ai.default');

        return in_array($provedor, (array) config('servicosocial.jana.provedores_sem_treino', []), true);
    }

    public function gerar(Plano $plano, Laudo $laudo, Secao $secao, Authenticatable $user): RascunhoIa
    {
        abort_if($this->laudos->membroDaSecao($plano, $secao, $user) === null, 403, 'Só o profissional desta seção pede o rascunho.');
        if ($secao->assinada()) {
            throw ValidationException::withMessages(['jana' => 'Esta seção já foi assinada.']);
        }
        if (! $this->autorizado((int) $laudo->business_id, (int) $laudo->paciente_id)) {
            throw ValidationException::withMessages(['jana' => 'O paciente não autorizou o rascunho com IA. Escreva a seção ou peça a autorização no app dele.']);
        }
        if (! $this->provedorPermitido()) {
            throw ValidationException::withMessages(['jana' => 'A IA configurada não está na lista das que não usam o conteúdo para treino.']);
        }
        [$dados, $fontes] = $this->dados($secao, (int) $laudo->business_id, (int) $laudo->paciente_id);
        $rotulo = (string) (Secao::config($secao->profissao)['rotulo'] ?? $secao->profissao);

        $agente = new RascunhoDaSecaoAgent;
        $resposta = $agente->prompt(RascunhoDaSecaoAgent::montarPrompt($rotulo, $dados));
        $texto = LinguagemDoRascunho::limpar((string) ($resposta['texto'] ?? ''));
        // Rede de segurança: se depois de limpar ainda sobrou termo proibido, o rascunho não é gravado.
        if (LinguagemDoRascunho::termoProibido($texto) !== null) {
            throw ValidationException::withMessages(['jana' => 'A Jana escreveu algo que o laudo não pode dizer (diagnóstico ou cura). Peça de novo ou escreva a seção.']);
        }
        if ($texto === '') {
            throw ValidationException::withMessages(['jana' => 'A Jana não conseguiu escrever agora. Tente de novo ou escreva a seção.']);
        }

        return DB::transaction(function () use ($plano, $laudo, $secao, $user, $texto, $fontes, $agente) {
            $this->naoValem($secao, ['pendente']);
            $r = RascunhoIa::query()->create([
                'business_id' => (int) $laudo->business_id, 'laudo_id' => (int) $laudo->id, 'secao_id' => (int) $secao->id,
                'texto' => $texto, 'fontes' => $fontes, 'modelo' => $agente->model(), 'situacao' => 'pendente',
                'gerado_por' => (int) $user->getAuthIdentifier(),
            ]);
            $this->auditar->registrar((int) $plano->business_id, $user, 'rascunho_ia_gerado', (int) $plano->id, 'secao', (int) $secao->id, ['rascunho' => (int) $r->id]);

            return $r;
        });
    }

    /** Leva o texto da IA para a seção. A seção fica marcada até "Revisei". */
    public function usar(Plano $plano, Laudo $laudo, Secao $secao, RascunhoIa $r, Authenticatable $user): Secao
    {
        $this->exigirDaSecao($secao, $r, ['pendente']);

        return DB::transaction(function () use ($plano, $laudo, $secao, $r, $user) {
            // O texto do profissional que volta se o rascunho for descartado. Se a seção já tinha
            // outro rascunho em revisão, o texto dela é da IA: herda o "anterior" daquele.
            $emRevisao = RascunhoIa::query()->where('business_id', $secao->business_id)->where('secao_id', $secao->id)
                ->where('situacao', 'em_revisao')->latest('id')->first();
            $anterior = $emRevisao !== null ? $emRevisao->texto_anterior : $secao->texto;
            $this->naoValem($secao, ['em_revisao']);
            $s = $this->laudos->salvarSecao($plano, $laudo, $secao, $user, $r->texto);
            $r->forceFill(['situacao' => 'em_revisao', 'texto_anterior' => $anterior])->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'rascunho_ia_usado', (int) $plano->id, 'secao', (int) $secao->id, ['rascunho' => (int) $r->id]);

            return $s;
        });
    }

    /** O profissional leu e concorda com o texto que está na seção: libera a assinatura. */
    public function revisei(Plano $plano, Secao $secao, RascunhoIa $r, Authenticatable $user): RascunhoIa
    {
        abort_if($this->laudos->membroDaSecao($plano, $secao, $user) === null, 403, 'Só o profissional desta seção revisa.');
        $this->exigirDaSecao($secao, $r, ['em_revisao']);
        $r->forceFill(['situacao' => 'revisado', 'revisado_por' => (int) $user->getAuthIdentifier(), 'revisado_em' => now()])->save();
        $this->auditar->registrar((int) $plano->business_id, $user, 'rascunho_ia_revisado', (int) $plano->id, 'secao', (int) $secao->id, ['rascunho' => (int) $r->id]);

        return $r;
    }

    /**
     * Descarta o rascunho. Se ele já estava na seção (`em_revisao`), o texto da IA sai dela na mesma
     * transação: a seção volta ao texto do profissional de antes de usar (`texto_anterior`), ou fica
     * vazia. Assim descartar nunca fura o "Revisei": nada da IA fica na seção sem revisão.
     */
    public function descartar(Plano $plano, Secao $secao, RascunhoIa $r, Authenticatable $user): RascunhoIa
    {
        abort_if($this->laudos->membroDaSecao($plano, $secao, $user) === null, 403, 'Só o profissional desta seção descarta.');
        $this->exigirDaSecao($secao, $r, ['pendente', 'em_revisao']);

        return DB::transaction(function () use ($plano, $secao, $r, $user) {
            $retirado = $r->situacao === 'em_revisao';
            if ($retirado) {
                $secao->forceFill([
                    'texto' => (string) ($r->texto_anterior ?? ''),
                    'editado_por' => (int) $user->getAuthIdentifier(),
                    'editado_em' => now(),
                ])->save();
            }
            $r->forceFill(['situacao' => 'descartado'])->save();
            $this->auditar->registrar((int) $plano->business_id, $user, 'rascunho_ia_descartado', (int) $plano->id, 'secao', (int) $secao->id, ['rascunho' => (int) $r->id, 'texto_da_ia_retirado' => $retirado]);

            return $r;
        });
    }

    /** A seção usou texto da IA que ainda não foi revisado? Então não assina. */
    public static function aguardaRevisao(Secao $secao): bool
    {
        return RascunhoIa::query()->where('business_id', $secao->business_id)->where('secao_id', $secao->id)->where('situacao', 'em_revisao')->exists();
    }

    /**
     * O rascunho que vale de cada seção do laudo (o último não descartado), para a tela.
     *
     * @return array<int, array{id: int, situacao: string, texto: string, fontes: list<string>, gerado_em: ?string, revisado_em: ?string}>
     */
    public function daTela(Laudo $laudo): array
    {
        $out = [];
        $linhas = RascunhoIa::query()->where('business_id', $laudo->business_id)->where('laudo_id', $laudo->id)
            ->where('situacao', '!=', 'descartado')->orderBy('id')->get();
        foreach ($linhas as $r) {
            $out[(int) $r->secao_id] = ['id' => (int) $r->id, 'situacao' => $r->situacao, 'texto' => $r->texto, 'fontes' => $r->fontes,
                'gerado_em' => $r->created_at?->toIso8601String(), 'revisado_em' => $r->revisado_em?->toIso8601String()];
        }

        return $out;
    }

    /**
     * O que a IA lê: o resumo do módulo dono da seção, as escalas (se o paciente autorizou o app) e
     * os títulos da linha do tempo. Nenhum identificador da pessoa.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function dados(Secao $secao, int $biz, int $pacienteId): array
    {
        $dados = [];
        $fontes = [];
        $resumo = $secao->dados_modulo ?? $this->fontes->resumo($secao->profissao, $biz, $pacienteId);
        if (is_array($resumo) && $resumo !== []) {
            $dados['registro_do_modulo'] = ['titulo' => $resumo['titulo'] ?? null, 'itens' => $resumo['itens'] ?? []];
            $fontes[] = 'Resumo do módulo da seção';
        }
        $paciente = $this->paciente($biz, $pacienteId);
        if ($paciente !== null && class_exists(\Modules\Fisio\Services\Jornada\EscalasPreConsulta::class)) {
            $escalas = app(\Modules\Fisio\Services\Jornada\EscalasPreConsulta::class)->resumo($paciente);
            if ($escalas['autorizado'] && $escalas['atual'] !== null) {
                $dados['escalas_antes_da_consulta'] = ['atual' => $escalas['atual'], 'anterior' => $escalas['anterior'], 'diferencas' => $escalas['diferencas']];
                $fontes[] = 'Escalas respondidas pelo paciente no app';
            }
            $linha = app(\Modules\Fisio\Services\Jornada\JornadaDoPaciente::class)->linhaDoTempo($biz, $pacienteId, 15);
            if ($linha !== []) {
                $dados['linha_do_tempo'] = array_map(static fn (array $e) => ['evento' => $e['titulo'], 'quando' => substr($e['quando'], 0, 10)], $linha);
                $fontes[] = 'Linha do tempo (consultas e etapas)';
            }
        }
        if ($dados === []) {
            throw ValidationException::withMessages(['jana' => 'Ainda não há registro suficiente para um rascunho. Escreva a seção.']);
        }

        return [$dados, $fontes];
    }

    private function paciente(int $biz, int $pacienteId): ?\Modules\Fisio\Entities\Patient
    {
        if (! class_exists(\Modules\Fisio\Entities\Patient::class)) {
            return null;
        }

        // SUPERADMIN: paciente da linha de cuidado, na empresa do laudo (explícita).
        return \Modules\Fisio\Entities\Patient::withoutGlobalScopes()->where('business_id', $biz)->whereKey($pacienteId)->whereNull('blocked_at')->first();
    }

    /** @param list<string> $situacoes */
    private function exigirDaSecao(Secao $secao, RascunhoIa $r, array $situacoes): void
    {
        abort_unless((int) $r->secao_id === (int) $secao->id && (int) $r->business_id === (int) $secao->business_id, 404);
        if ($secao->assinada()) {
            throw ValidationException::withMessages(['jana' => 'Esta seção já foi assinada.']);
        }
        if (! in_array($r->situacao, $situacoes, true)) {
            throw ValidationException::withMessages(['jana' => 'Este rascunho já foi decidido.']);
        }
    }

    /** Rascunhos antigos da seção nestas situações deixam de valer (só o último conta). @param list<string> $situacoes */
    private function naoValem(Secao $secao, array $situacoes): void
    {
        RascunhoIa::query()->where('business_id', $secao->business_id)->where('secao_id', $secao->id)->whereIn('situacao', $situacoes)
            ->get()->each(fn (RascunhoIa $r) => $r->forceFill(['situacao' => 'descartado'])->save());
    }
}
