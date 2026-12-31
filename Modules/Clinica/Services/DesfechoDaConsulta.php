<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;
use Modules\Financeiro\Contracts\CancelaTituloDaOrigem;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * O que acontece quando a consulta termina: atendida ou falta. Cada efeito (conta a receber, repasse,
 * material, guia, pesquisa) só existe com a função dele ligada, e acontece uma vez só por consulta:
 * a consulta fica travada durante a mudança e o dinheiro entra pela porta do Financeiro, que não
 * repete a mesma origem.
 */
final class DesfechoDaConsulta
{
    public const ORIGEM = 'clinica_consulta';

    public function __construct(
        private readonly FuncoesDaEmpresa $funcoes,
        private readonly AgendaDaClinica $agenda,
        private readonly RepassesDaClinica $repasses,
        private readonly MateriaisDaClinica $materiais,
    ) {}

    /** @return array{consulta: Consulta, valor: float, avisos: list<string>} */
    public function atender(User $quem, int $businessId, int $id): array
    {
        return DB::transaction(function () use ($quem, $businessId, $id) {
            $c = $this->abertaParaDesfecho($businessId, $id);
            $guia = $c->convenio_id !== null
                ? DB::table('clinica_guias')->where('business_id', $businessId)->where('consulta_id', $id)->lockForUpdate()->first()
                : null;
            if ($c->convenio_id !== null) {
                $exige = (bool) DB::table('clinica_convenios')->where('business_id', $businessId)->where('id', $c->convenio_id)->value('exige_autorizacao');
                if ($guia === null) {
                    throw new DomainException('Abra a guia do convênio antes de marcar como atendida.');
                }
                if ($exige && $guia->autorizacao === null) {
                    throw new DomainException('Este convênio pede autorização. Informe o número antes de marcar como atendida.');
                }
            }
            $c->update(['situacao' => Consulta::ATENDIDA, 'desfecho_em' => now(), 'desfecho_por' => (int) $quem->id]);
            $this->agenda->registrar($c, 'atendida', (int) $quem->id);

            $valor = $c->convenio_id === null ? $this->valorDoServico($c) : 0.0;
            if ($valor > 0 && $this->funcoes->ligada($businessId, 'clinica', 'financeiro')) {
                $this->cobrar($c, $valor, (int) $quem->id, 'Consulta de '.$c->inicio->format('d/m/Y'));
            } else {
                $valor = 0.0;
            }
            $avisos = $this->funcoes->ligada($businessId, 'clinica', 'materiais') ? $this->materiais->usarNaConsulta($c, (int) $quem->id) : [];

            return ['consulta' => $c, 'valor' => $valor, 'avisos' => $avisos];
        });
    }

    /**
     * Falta. Aviso só vale com a antecedência que a clínica definiu; em cima da hora conta como falta sem
     * aviso. `$horasAntes` é o que o paciente deu; sem ela, um aviso registrado antes da consulta usa a hora de agora.
     *
     * @return array{consulta: Consulta, valor: float}
     */
    public function faltar(User $quem, int $businessId, int $id, bool $avisou = false, ?int $horasAntes = null): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'faltas');

        return DB::transaction(function () use ($quem, $businessId, $id, $avisou, $horasAntes) {
            $c = $this->abertaParaDesfecho($businessId, $id);
            $avisou = $avisou && $this->avisoValeu($c, $horasAntes);
            $c->update(['situacao' => Consulta::FALTOU, 'falta_avisada' => $avisou, 'desfecho_em' => now(), 'desfecho_por' => (int) $quem->id]);
            $this->agenda->registrar($c, 'faltou', (int) $quem->id, $avisou ? 'avisou antes' : 'sem aviso a tempo');

            return ['consulta' => $c, 'valor' => $avisou ? 0.0 : $this->cobrarFalta($c, (int) $quem->id, 'Falta sem aviso em ')];
        });
    }

    /**
     * Cancela a pedido do paciente. Em cima da hora, com a regra de falta ligada, vale o mesmo que faltar sem
     * aviso: conta como falta e cobra o que a clínica definiu. Cancelamento da clínica nunca cobra.
     *
     * @return array{consulta: Consulta, valor: float}
     */
    public function cancelarPeloPaciente(User $quem, int $businessId, int $id, ?string $motivo = null): array
    {
        return DB::transaction(function () use ($quem, $businessId, $id, $motivo) {
            /** @var Consulta $c */
            $c = Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
            if ($c->situacao !== Consulta::MARCADA || ! $this->funcoes->ligada($businessId, 'clinica', 'faltas') || $this->avisoValeu($c, null)) {
                return ['consulta' => $this->agenda->cancelar($businessId, $id, $quem, $motivo), 'valor' => 0.0];
            }
            $c->update(['situacao' => Consulta::FALTOU, 'falta_avisada' => false, 'desfecho_em' => now(), 'desfecho_por' => (int) $quem->id]);
            $this->agenda->registrar($c, 'faltou', (int) $quem->id, trim('cancelou em cima da hora. '.$motivo));

            return ['consulta' => $c, 'valor' => $this->cobrarFalta($c, (int) $quem->id, 'Cancelamento em cima da hora em ')];
        });
    }

    private function avisoValeu(Consulta $c, ?int $horasAntes): bool
    {
        $minimo = (int) $this->funcoes->ajuste((int) $c->business_id, 'clinica', 'faltas', 'horas_aviso');
        if ($horasAntes !== null) {
            return $horasAntes >= $minimo;
        }

        // Depois da hora e sem dizer quando foi, vale a palavra de quem registrou.
        return $c->inicio->isPast() || now()->diffInMinutes($c->inicio) >= $minimo * 60;
    }

    private function cobrarFalta(Consulta $c, int $autorId, string $texto): float
    {
        $biz = (int) $c->business_id;
        $regra = (string) $this->funcoes->ajuste($biz, 'clinica', 'faltas', 'cobrar');
        $centavos = (int) round($this->valorDoServico($c) * 100);
        $valor = match (true) {
            $regra === 'nao' || $c->convenio_id !== null => 0,
            $regra === 'metade' => (int) round($centavos / 2),
            default => $centavos,
        } / 100;
        if ($valor <= 0 || ! $this->funcoes->ligada($biz, 'clinica', 'financeiro')) {
            return 0.0;
        }
        $this->cobrar($c, $valor, $autorId, $texto.$c->inicio->format('d/m/Y'));

        return $valor;
    }

    /** Marcou errado: volta a "marcada". Com dinheiro já recebido ou guia já enviada, não volta. */
    public function desfazer(User $quem, int $businessId, int $id): Consulta
    {
        return DB::transaction(function () use ($quem, $businessId, $id) {
            /** @var Consulta $c */
            $c = Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
            if (! in_array($c->situacao, [Consulta::ATENDIDA, Consulta::FALTOU], true)) {
                return $c;
            }
            if (DB::table('clinica_guias')->where('business_id', $businessId)->where('consulta_id', $id)->whereNotNull('lote_id')->exists()) {
                throw new DomainException('A guia desta consulta já foi para o convênio. O desfecho não volta.');
            }
            if (app()->bound(CancelaTituloDaOrigem::class)
                && app(CancelaTituloDaOrigem::class)->cancelarDaOrigem($businessId, self::ORIGEM, $id, 'desfecho da consulta desfeito', (int) $quem->id) === CancelaTituloDaOrigem::RECEBIDO) {
                throw new DomainException('Esta consulta já foi paga. Estorne o recebimento no Financeiro antes de desfazer.');
            }
            $this->materiais->devolverDaConsulta($c, (int) $quem->id);
            $antes = ['situacao' => $c->situacao];
            $c->update(['situacao' => Consulta::MARCADA, 'falta_avisada' => null, 'desfecho_em' => null, 'desfecho_por' => null]);
            $this->agenda->registrar($c, 'reaberta', (int) $quem->id, null, $antes);

            return $c;
        });
    }

    /**
     * Recebe do paciente. Pagamento parcial vale; o repasse sai sobre o que entrou.
     *
     * @return array{recebido: float, aberto: float, repetido: bool}
     */
    public function receber(User $quem, int $businessId, int $id, string $meio, ?float $valor = null, ?string $chave = null): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'financeiro');
        if (! app()->bound(RecebeTituloDaOrigem::class)) {
            throw new DomainException('O Financeiro não está ativo nesta empresa.');
        }

        return DB::transaction(function () use ($quem, $businessId, $id, $meio, $valor, $chave) {
            /** @var Consulta $c */
            $c = Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
            $r = app(RecebeTituloDaOrigem::class)->receberDaOrigem($businessId, self::ORIGEM, $id, $valor, $meio, (int) $quem->id,
                $chave ?? 'consulta:'.$id, null, null, 'Recebido na agenda da clínica');
            if (! $r['repetido']) {
                $this->repasses->daConsulta($businessId, $id);
                $this->agenda->registrar($c, 'paga', (int) $quem->id);
            }

            return ['recebido' => $r['recebido'], 'aberto' => $r['aberto'], 'repetido' => $r['repetido']];
        });
    }

    /** A cobrança de cada consulta aberta na agenda: segue a permissão da agenda, também para quem só vê parte das contas (US-FIN-102). @param  list<int>  $ids  @return array<int, array{valor: float, aberto: float, status: string}> */
    public function cobrancas(int $businessId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $chaves = array_combine(array_map(fn (int $i) => NovoTituloAReceber::chave(self::ORIGEM, $i), $ids), $ids);

        return DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('origem_chave', array_keys($chaves))
            ->get(['origem_chave', 'valor_total', 'valor_aberto', 'status'])
            ->mapWithKeys(fn ($t) => [$chaves[$t->origem_chave] => ['valor' => (float) $t->valor_total, 'aberto' => (float) $t->valor_aberto, 'status' => (string) $t->status]])->all();
    }

    private function abertaParaDesfecho(int $businessId, int $id): Consulta
    {
        /** @var Consulta $c */
        $c = Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
        if ($c->situacao !== Consulta::MARCADA) {
            throw new DomainException($c->situacao === Consulta::CANCELADA ? 'Esta consulta foi cancelada.' : 'Esta consulta já foi encerrada.');
        }
        if (Carbon::parse($c->inicio)->startOfDay()->isFuture()) {
            throw new DomainException('A consulta ainda não chegou: só dá para encerrar no dia dela em diante.');
        }

        return $c;
    }

    private function valorDoServico(Consulta $c): float
    {
        return $c->servico_id === null ? 0.0 : (float) DB::table('clinica_servicos')->where('business_id', (int) $c->business_id)->where('id', (int) $c->servico_id)->value('valor');
    }

    private function cobrar(Consulta $c, float $valor, int $autorId, string $texto): void
    {
        if (! app()->bound(CriaTituloAReceber::class)) {
            throw new DomainException('O Financeiro não está ativo nesta empresa.');
        }
        $biz = (int) $c->business_id;
        // Desfecho desfeito e refeito: a mesma conta volta a abrir, com o valor de agora.
        if (app(CancelaTituloDaOrigem::class)->reabrirDaOrigem($biz, self::ORIGEM, (int) $c->id, $valor, $autorId)) {
            return;
        }
        app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(
            businessId: $biz, contatoId: (int) $c->contact_id, valor: $valor,
            vencimento: now()->addDays((int) $this->funcoes->ajuste($biz, 'clinica', 'financeiro', 'vencimento_dias')),
            descricao: $texto, origemTipo: self::ORIGEM, origemId: (int) $c->id, criadoPor: $autorId,
            competenciaMes: $c->inicio->format('Y-m'), metadata: ['source' => 'clinica'],
        ));
    }
}
