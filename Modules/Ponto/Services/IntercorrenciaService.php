<?php

namespace Modules\Ponto\Services;

use App\Util\OtelHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Support\Privacy\PiiRedactor;
use Modules\Ponto\Entities\Intercorrencia;

class IntercorrenciaService
{
    public function criar(array $dados, int $solicitanteId): Intercorrencia
    {
        // ADR 0093 (Tier 0) — segunda barreira, além do `Rule::exists` do FormRequest: o
        // Service também é chamado fora da tela, e na fila o global scope não filtra. O
        // colaborador tem de ser do mesmo empregador que a intercorrência (UC-INTCRE-06).
        $colaboradorDoEmpregador = DB::table('ponto_colaborador_config')
            ->where('id', (int) ($dados['colaborador_config_id'] ?? 0))
            ->where('business_id', (int) ($dados['business_id'] ?? 0))
            ->whereNull('deleted_at')
            ->exists();
        if (! $colaboradorDoEmpregador) {
            throw ValidationException::withMessages([
                'colaborador_config_id' => 'Colaborador não encontrado nesta empresa.',
            ]);
        }

        $dados['codigo'] = $this->gerarCodigo($dados['data']);
        $dados['solicitante_id'] = $solicitanteId;
        $dados['estado'] = Intercorrencia::ESTADO_RASCUNHO;

        // D9.a Wave 16 OTel — criação intercorrência (entrada do fluxo de aprovação).
        // PII zero no span: descricao/justificativa (texto livre) NÃO entram; só ids+tipo.
        return OtelHelper::span('ponto.intercorrencia.criar', [
            'module'         => 'Ponto',
            'business_id'    => (int) ($dados['business_id'] ?? 0),
            'employee_id'    => (int) ($dados['colaborador_config_id'] ?? 0),
            'solicitante_id' => (int) $solicitanteId,
            'tipo'           => $dados['tipo'] ?? null,
            'prioridade'     => $dados['prioridade'] ?? null,
        ], function () use ($dados) {
            $i = Intercorrencia::create($dados);

            // D9.b log estruturado para audit trail (cria→submete→aprova→aplica).
            Log::info('ponto.intercorrencia.criada', [
                'business_id'       => $i->business_id,
                'intercorrencia_id' => $i->id,
                'codigo'            => $i->codigo,
                'tipo'              => $i->tipo,
                'solicitante_id'    => $i->solicitante_id,
            ]);

            return $i;
        });
    }

    public function submeter(Intercorrencia $i): void
    {
        abort_unless(
            $i->estado === Intercorrencia::ESTADO_RASCUNHO,
            422,
            'Apenas rascunhos podem ser submetidos.'
        );

        $i->update(['estado' => Intercorrencia::ESTADO_PENDENTE]);
    }

    public function aprovar(Intercorrencia $intercorrencia, int $aprovadorId, ?string $observacao = null): void
    {
        abort_unless(
            $intercorrencia->estado === Intercorrencia::ESTADO_PENDENTE,
            422,
            'Só é possível aprovar intercorrências pendentes.'
        );
        $this->conferirQuemDecide($intercorrencia, $aprovadorId);
        abort_if(
            app(ParametrosDaEmpresa::class)->contaNova((int) $intercorrencia->business_id)
            && FechamentoService::mesFechado((int) $intercorrencia->business_id, $intercorrencia->data),
            422,
            'O mês desta intercorrência já foi fechado: aprovar agora não mudaria a apuração.'
        );

        // D9.a OTel — aprovação intercorrência dispara reapuração (cascade impact).
        // PII: employee_id numérico apenas, sem CPF/PIS.
        OtelHelper::span('ponto.intercorrencia.aprovar', [
            'module'           => 'Ponto',
            'business_id'      => (int) $intercorrencia->business_id,
            'employee_id'      => (int) $intercorrencia->colaborador_config_id,
            'intercorrencia_id' => (string) $intercorrencia->id,
        ], function () use ($intercorrencia, $aprovadorId) {
            DB::transaction(function () use ($intercorrencia, $aprovadorId) {
                $intercorrencia->update([
                    'estado'      => Intercorrencia::ESTADO_APROVADA,
                    'aprovador_id' => $aprovadorId,
                    'aprovado_em' => now(),
                ]);

                // Dispara reapuração do dia afetado.
                // Multi-tenant Tier 0 (ADR 0093): job exige $businessId no constructor
                // pra resolver tenant sem session no queue worker.
                \Modules\Ponto\Jobs\ReapurarDiaJob::dispatch(
                    $intercorrencia->business_id,
                    $intercorrencia->colaborador_config_id,
                    $intercorrencia->data
                );
            });
        });
    }

    /**
     * Empresa que ligou `aprovacao.por_outra_pessoa`: ninguém decide o próprio ajuste de ponto, e
     * decidir pede a permissão de aprovações, não só o acesso ao módulo.
     */
    private function conferirQuemDecide(Intercorrencia $i, int $quem): void
    {
        $biz = (int) $i->business_id;
        if (! app(ParametrosDaEmpresa::class)->valor($biz, 'aprovacao.por_outra_pessoa', false)) {
            return;
        }
        $motivo = self::naoPodeDecidir($biz, (int) $i->colaborador_config_id, $quem);
        abort_if($motivo !== null, 403, (string) $motivo);
    }

    /** Por que esta pessoa não decide o ajuste ou a marcação deste colaborador; null = pode decidir. */
    public static function naoPodeDecidir(int $biz, int $colaboradorId, int $quem): ?string
    {
        $dono = (int) DB::table('ponto_colaborador_config')->where('business_id', $biz)->where('id', $colaboradorId)->value('user_id');
        if ($dono === $quem) {
            return 'Este ajuste é seu. Outra pessoa que aprova o ponto precisa decidir.';
        }

        $u = \App\User::find($quem);
        // Além de quem tem a permissão, o responsável do setor da pessoa, com a Ficha das pessoas ligada.
        $pode = $u !== null && ($u->can('ponto.aprovacoes.manage')
            || (app(\App\Services\Gestao\FuncoesDaGestao::class)->ligada($biz, 'pessoas') && app(\App\Services\Gestao\Equipe::class)->comanda($u, $dono)));

        return $pode ? null : 'Você não tem permissão para decidir ajustes de ponto.';
    }

    public function rejeitar(Intercorrencia $intercorrencia, int $aprovadorId, string $motivo): void
    {
        // Mesma trava do `aprovar`: sem ela, um POST direto rejeitava intercorrência já
        // aprovada ou aplicada e trocava o estado por baixo da apuração (auditoria 2026-12-22).
        abort_unless(
            $intercorrencia->estado === Intercorrencia::ESTADO_PENDENTE,
            422,
            'Só é possível rejeitar intercorrências pendentes.'
        );
        $this->conferirQuemDecide($intercorrencia, $aprovadorId);

        $intercorrencia->update([
            'estado'          => Intercorrencia::ESTADO_REJEITADA,
            'aprovador_id'    => $aprovadorId,
            'aprovado_em'     => now(),
            'motivo_rejeicao' => $motivo,
        ]);

        // Wave 11 D7.a — log auditoria com motivo mascarado. Motivo é texto livre do
        // aprovador (RH) e pode conter PII do colaborador (CPF/CNPJ/PIS/email/tel).
        // O VALOR no DB permanece cru (acesso restrito + finalidade legítima Art. 7º V
        // LGPD — gestão de contrato trabalho); apenas o LOG (que vai pra storage/laravel.log
        // + possível external sink OTel) é redactado.
        Log::info('ponto.intercorrencia.rejeitada', [
            'business_id'      => $intercorrencia->business_id,
            'intercorrencia_id' => $intercorrencia->id,
            'aprovador_id'     => $aprovadorId,
            'motivo_redacted'  => app(PiiRedactor::class)->redact($motivo),
        ]);
    }

    public function aprovarEmLote(array $ids, int $aprovadorId): int
    {
        $count = 0;
        foreach (Intercorrencia::whereIn('id', $ids)->pendentes()->get() as $inc) {
            // Os que a pessoa não pode decidir ficam na fila; o número devolvido conta só os aprovados.
            if (app(ParametrosDaEmpresa::class)->valor((int) $inc->business_id, 'aprovacao.por_outra_pessoa', false)
                && self::naoPodeDecidir((int) $inc->business_id, (int) $inc->colaborador_config_id, $aprovadorId) !== null) {
                continue;
            }
            // Os de mês fechado também: um deles não segura os outros.
            if (app(ParametrosDaEmpresa::class)->contaNova((int) $inc->business_id) && FechamentoService::mesFechado((int) $inc->business_id, $inc->data)) {
                continue;
            }
            $this->aprovar($inc, $aprovadorId);
            $count++;
        }
        return $count;
    }

    public function cancelar(Intercorrencia $intercorrencia, int $usuarioId): void
    {
        abort_unless(
            in_array($intercorrencia->estado, [Intercorrencia::ESTADO_RASCUNHO, Intercorrencia::ESTADO_PENDENTE]),
            422,
            'Não é possível cancelar nesse estado.'
        );

        $intercorrencia->update(['estado' => Intercorrencia::ESTADO_CANCELADA]);
    }

    private function gerarCodigo(string $data): string
    {
        $prefixo = 'INC-' . str_replace('-', '', substr($data, 0, 10));
        $count = Intercorrencia::where('codigo', 'like', "{$prefixo}%")->count() + 1;
        return sprintf('%s-%03d', $prefixo, $count);
    }
}
