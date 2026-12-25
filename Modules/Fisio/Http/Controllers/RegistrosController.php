<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Fisio\Entities\Patient;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Agenda\AgendaService;
use Modules\Fisio\Services\ConfiguracaoClinica;
use Modules\Fisio\Services\Prontuario\CifDorGeneralizada;

/**
 * Prontuário do paciente (US-FISIO-005; Res. COFFITO 414/2012).
 *
 * Só existe criação. Registro assinado não se edita nem se apaga — não há rota para isso
 * (PUT/DELETE respondem 405) e o banco recusa por trigger. Correção é um `adendo` com
 * `amends_id` para o original, que fica intacto (UC-FPS-04, UC-FPS-05).
 *
 * O carimbo (`signed_by`, `signed_crefito`, `signed_at`) é montado aqui: usuário logado,
 * CREFITO do PERFIL desse usuário (`perfil.crefito`, gravado na primeira configuração) e
 * relógio do servidor. Nada disso vem do corpo: um `crefito` no request é ignorado
 * (UC-FPS-03; auditoria do Fisio d9, 2026-11-05). Sem CREFITO no perfil, não assina. `telemonitoramento` não é criável pela tela: quem gera é o portal.
 *
 * Paciente bloqueado (Lei 13.787/2018: "excluir" é bloquear e o prontuário fica guardado)
 * só recebe adendo — corrigir o que já está assinado continua possível; atendimento novo,
 * não (UC-FPS-17).
 */
class RegistrosController extends Controller
{
    /** Campos mínimos de uma avaliação (Res. COFFITO 414/2012). */
    private const CAMPOS_AVALIACAO = [
        'queixa_principal', 'historia_doenca', 'exame_fisico',
        'diagnostico_cinesiologico', 'objetivos', 'plano_tratamento',
    ];

    public function store(Request $request, int $id): JsonResponse|RedirectResponse
    {
        // Paciente de outra empresa: 404 pelo escopo, antes de validar (UC-FPS-01).
        $paciente = Patient::daSessaoOuFalha($id);
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        // Na associação com linha de cuidado, o CREFITO precisa estar conferido na consulta pública
        // (ADR 0472 · US-LC-017). Clínica sem a linha de cuidado não muda (US-FISIO-005).
        $conselho = app(ConferenciaDoConselho::class);
        if (! $conselho->podeEscreverNaProfissao($request->user(), 'fisio', $biz)) {
            abort(403, $conselho->motivo($request->user(), 'fisio', $biz));
        }

        $dados = $request->validate($this->regras((string) $request->input('kind'), $paciente, $biz), [
            'amends_id.exists' => 'O adendo precisa apontar um registro deste paciente.',
        ]);

        // Avaliação (US-FISIO-081): prognóstico em campo próprio e qualificadores CIF do Brief ICF
        // Core Set de dor generalizada, normalizados aqui (código fora da lista = 422).
        if ($dados['kind'] === Record::KIND_AVALIACAO) {
            [$cif, $errosCif] = CifDorGeneralizada::normalizar($dados['body']['cif'] ?? null);
            if ($errosCif !== []) {
                throw ValidationException::withMessages($errosCif);
            }
            unset($dados['body']['cif']);
            if ($cif !== []) {
                $dados['body']['cif'] = $cif;
                $dados['body']['cif_versao'] = CifDorGeneralizada::VERSAO;
            }
        }

        $crefito = $this->crefitoDoPerfil($biz, (int) $request->user()->id);
        if ($crefito === null) {
            throw ValidationException::withMessages(['crefito' => 'Cadastre seu CREFITO no perfil antes de assinar o prontuário.']);
        }

        if ($paciente->estaBloqueado() && $dados['kind'] !== Record::KIND_ADENDO) {
            throw ValidationException::withMessages(['kind' => 'Paciente bloqueado: o prontuário só aceita adendo de correção.']);
        }

        // A assinatura e a conclusão da sessão valem juntas (UC-FAG-06).
        [$registro, $sessao] = DB::transaction(function () use ($biz, $paciente, $dados, $request, $crefito): array {
            $registro = Record::query()->create([
                'business_id' => $biz,
                'patient_id' => $paciente->id,
                'kind' => $dados['kind'],
                'body' => $dados['body'],
                'amends_id' => $dados['kind'] === Record::KIND_ADENDO ? (int) $dados['amends_id'] : null,
                'signed_by' => $request->user()->id,
                'signed_crefito' => $crefito,
                'signed_at' => now(),
            ]);

            $this->completarFicha($paciente, $registro);

            return [$registro, app(AgendaService::class)->concluirAoAssinar($registro)];
        });

        if ($request->wantsJson()) {
            return response()->json(['id' => $registro->id] + ($sessao ? ['sessao_concluida' => (int) $sessao->id] : []), 201);
        }

        return back()->with('success', match (true) {
            $sessao !== null => "Registro assinado e sessão das {$sessao->starts_at->format('H:i')} concluída.",
            $registro->kind !== Record::KIND_ADENDO && app(AgendaService::class)->sessoesAbertas($biz, (int) $paciente->id, (int) $request->user()->id, now())->isNotEmpty() => 'Registro assinado. Há mais de uma sessão aberta hoje: conclua a certa na agenda.',
            default => 'Registro assinado.',
        });
    }

    /**
     * A avaliação assinada completa a queixa e os objetivos da ficha quando estão vazios (UC-FPS-56).
     * O que o profissional já escreveu na ficha não muda.
     */
    private function completarFicha(Patient $paciente, Record $registro): void
    {
        if ($registro->kind !== Record::KIND_AVALIACAO) {
            return;
        }
        // O corpo aceita o campo em texto (a tela) ou em lista (integração).
        $texto = static fn (string $campo): string => trim(implode("\n", array_filter((array) ($registro->body[$campo] ?? []), 'is_string')));
        $campos = [];
        if (trim((string) $paciente->main_complaint) === '' && $texto('queixa_principal') !== '') {
            $campos['main_complaint'] = Str::limit($texto('queixa_principal'), 1990);
        }
        if (($paciente->goals ?? []) === []) {
            // Mesmos limites da edição do perfil: até 10 objetivos de 255 letras.
            $linhas = array_values(array_filter(array_map('trim', preg_split('/\R/u', $texto('objetivos')) ?: []), static fn (string $l) => $l !== ''));
            $campos += $linhas === [] ? [] : ['goals' => array_map(static fn (string $l) => Str::limit($l, 250), array_slice($linhas, 0, 10))];
        }
        if ($campos !== []) {
            $paciente->update($campos);
        }
    }

    /** Não existe edição nem exclusão de registro: corrige-se por adendo (UC-FPS-04). */
    public function imutavel(): never
    {
        abort(405, 'Registro do prontuário não se altera nem se apaga. Corrija com um adendo.');
    }

    /** CREFITO do profissional logado, do perfil dele na clínica; nulo quando não cadastrado. */
    private function crefitoDoPerfil(int $biz, int $userId): ?string
    {
        return app(ConfiguracaoClinica::class)->crefitoDe($biz, $userId);
    }

    /** @return array<string, mixed> */
    private function regras(string $kind, Patient $paciente, int $biz): array
    {
        $regras = [
            'kind' => ['required', Rule::in([Record::KIND_AVALIACAO, Record::KIND_EVOLUCAO, Record::KIND_ADENDO])],
            'body' => ['required', 'array'],
        ];

        return $regras + match ($kind) {
            Record::KIND_AVALIACAO => array_fill_keys(
                array_map(fn (string $c) => "body.{$c}", self::CAMPOS_AVALIACAO),
                ['required'],
            ) + [
                // Res. 414/2012: diagnóstico E prognóstico fisioterapêuticos (US-FISIO-081).
                'body.prognostico_cinesiologico' => ['nullable', 'string', 'max:5000'],
                'body.cif' => ['nullable', 'array'],
            ],
            Record::KIND_EVOLUCAO => [
                'body.conduta' => ['required', 'string', 'max:5000'],
                'body.resposta_paciente' => ['required', 'string', 'max:5000'],
            ],
            Record::KIND_ADENDO => [
                'amends_id' => [
                    'required', 'integer',
                    Rule::exists('fisio_records', 'id')
                        ->where('business_id', $biz)
                        ->where('patient_id', $paciente->id),
                ],
                'body.texto' => ['required', 'string', 'max:5000'],
            ],
            default => [],
        };
    }
}
