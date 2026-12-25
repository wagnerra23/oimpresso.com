<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A OS só vai para a produção com a arte aprovada e o sinal pago (US-COMVIS-082), com a função "liberar_producao" ligada.
 *
 *   arte   alguém registra quem do cliente aprovou; pedido de alteração de arte pede nova aprovação
 *   sinal  % do valor da OS: o do cliente (`contacts.sinal_minimo_pct`), senão o da função. 0 dispensa. Pago = os
 *          recebimentos da OS, então só se exige com a função "saldo_da_os" ligada
 *   prazo  enquanto falta um dos dois a OS fica parada sozinha; quando os dois chegam ela volta e o prazo prometido, o da
 *          OS e o de cada peça, anda os mesmos dias. Ninguém precisa lembrar de parar nem de voltar
 *
 * Vale para a OS na etapa Arte. OS que já estava em produção quando a função foi ligada segue como está.
 * REGRA MESTRE de valor: só compara, em centavos inteiros. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class LiberacaoDaOs
{
    public const RECURSO = 'liberar_producao';

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly EsperaDoCliente $espera) {}

    /** @return array{arte: array{em: string, por: string}|null, sinal: array{pct: float, exigido: string, pago: string}|null, falta: list<string>}|null null = função desligada */
    public function daOs(int $businessId, int $osId): ?array
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO)) {
            return null;
        }
        $os = $this->os($businessId, $osId);
        [$pct, $exigido, $pago] = $this->sinal($businessId, $os);

        return ['arte' => $os->arte_aprovada_em === null ? null : ['em' => $os->arte_aprovada_em->toDateString(), 'por' => (string) $os->arte_aprovada_por],
            'sinal' => $exigido <= 0 ? null : ['pct' => $pct, 'exigido' => self::reais($exigido), 'pago' => self::reais($pago)],
            'falta' => $this->falta($businessId, $os)];
    }

    /** @return list<string> 'arte' e/ou 'sinal'; vazio com a função desligada ou tudo certo */
    public function falta(int $businessId, Os $os): array
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO)) {
            return [];
        }
        [, $exigido, $pago] = $this->sinal($businessId, $os);

        return array_values(array_filter([$os->arte_aprovada_em === null ? 'arte' : null, $pago < $exigido ? 'sinal' : null]));
    }

    /** Por que esta OS não pode ir para a produção agora; null = pode. */
    public function oQueSegura(int $businessId, Os $os): ?string
    {
        $falta = array_map(fn (string $f) => mb_strtolower(EsperaDoCliente::MOTIVOS[$f]), $this->falta($businessId, $os));

        return $falta === [] ? null : "A ".NumeroDaOs::com($os->numero)." ainda não pode ir para a produção: ".implode(' e ', $falta).'.';
    }

    /**
     * Por que a máquina não pode começar esta OS agora; null = pode. Na etapa Arte vale o que falta para produzir; em
     * qualquer etapa, a OS que alguém parou por arte ou sinal espera voltar. A que já produzia antes de ligar segue.
     */
    public function seguraImpressao(int $businessId, Os $os): ?string
    {
        $naArte = $os->status_etapa === 'arte' && $this->recursos->ligado($businessId, self::RECURSO);
        if ($naArte) {
            return $this->oQueSegura($businessId, $os);
        }
        if ($os->parada_desde === null || ! in_array($os->parada_motivo, ['arte', 'sinal'], true) || ! $this->recursos->ligado($businessId, 'espera_cliente')) {
            return null;
        }

        return "A ".NumeroDaOs::com($os->numero)." está parada: ".mb_strtolower(EsperaDoCliente::MOTIVOS[$os->parada_motivo]).'. Toque em "Voltar a produzir" antes de imprimir.';
    }

    public function aprovarArte(int $businessId, int $osId, string $quem, ?int $userId): Os
    {
        $quem = trim($quem);
        if ($quem === '') {
            throw new \DomainException('Diga quem do cliente aprovou a arte.');
        }

        return DB::transaction(function () use ($businessId, $osId, $quem, $userId) {
            $os = $this->naArte($businessId, $osId);
            $os->forceFill(['arte_aprovada_em' => now(), 'arte_aprovada_por' => mb_substr($quem, 0, 120)])->save();
            $this->anotar($os, 'arte_aprovada', "Por {$quem}", $userId);

            return $this->acompanhar($businessId, $osId, $userId);
        });
    }

    /** O cliente mudou de ideia, ou a arte foi trocada: precisa aprovar de novo. */
    public function reabrirArte(int $businessId, int $osId, ?int $userId): Os
    {
        return DB::transaction(function () use ($businessId, $osId, $userId) {
            $os = $this->naArte($businessId, $osId);
            if ($os->arte_aprovada_em === null) {
                throw new \DomainException('A arte desta OS ainda não foi aprovada.');
            }
            $os->forceFill(['arte_aprovada_em' => null, 'arte_aprovada_por' => null])->save();
            $this->anotar($os, 'arte_reaberta', 'A arte precisa de nova aprovação', $userId);

            return $this->acompanhar($businessId, $osId, $userId);
        });
    }

    /**
     * Para ou faz voltar a OS conforme o que falta. Chamado quando ela nasce, quando a arte é aprovada e quando entra ou
     * sai um pagamento. Não mexe na OS que alguém parou por outro motivo.
     */
    public function acompanhar(int $businessId, int $osId, ?int $userId): Os
    {
        $os = $this->os($businessId, $osId);
        if ($os->status_etapa !== 'arte' || ! $this->recursos->ligado($businessId, self::RECURSO)) {
            return $os;
        }
        $falta = $this->falta($businessId, $os);
        if ($falta !== [] && $os->parada_desde === null) {
            return $this->espera->parar($businessId, $osId, $falta[0], $userId);
        }
        if (! in_array($os->parada_motivo, ['arte', 'sinal'], true)) {
            return $os;
        }
        if ($falta === []) {
            return $this->espera->retomar($businessId, $osId, $userId);
        }
        if (! in_array($os->parada_motivo, $falta, true)) { // chegou um dos dois: a espera é a mesma, muda o que falta
            $os->forceFill(['parada_motivo' => $falta[0]])->save();
        }

        return $os;
    }

    /** % que o cliente paga antes de produzir: o do cadastro dele, senão o da função. 0 = sem sinal. É o que o orçamento diz ao cliente. */
    public function pctDoSinal(int $businessId, ?int $contatoId): float
    {
        if (! $this->recursos->ligado($businessId, self::RECURSO) || ! $this->recursos->ligado($businessId, 'saldo_da_os')) {
            return 0.0;
        }
        $doCliente = $contatoId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->value('sinal_minimo_pct');

        return max(0.0, min(100.0, (float) ($doCliente ?? $this->recursos->config($businessId, self::RECURSO)['sinal_pct'] ?? 0)));
    }

    /** @return array{0: float, 1: int, 2: int} percentual, exigido e pago em centavos */
    private function sinal(int $businessId, Os $os): array
    {
        if (! $this->recursos->ligado($businessId, 'saldo_da_os')) {
            return [0.0, 0, 0];
        }
        $contato = $os->orcamento_id === null ? null : DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $os->orcamento_id)->value('contato_id');
        $pct = $this->pctDoSinal($businessId, $contato === null ? null : (int) $contato);
        $valor = (int) round((float) $os->valor_total * 100);
        $pago = (int) round((float) DB::table('comvis_recebimentos')->where('business_id', $businessId)->where('os_id', $os->id)->whereNull('desfeito_em')->sum('valor') * 100);

        return [$pct, (int) round($valor * $pct / 100, 0, PHP_ROUND_HALF_UP), $pago];
    }

    private function naArte(int $businessId, int $osId): Os
    {
        $os = $this->os($businessId, $osId, true);
        if ($os->status_etapa !== 'arte') {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já saiu da etapa Arte.");
        }

        return $os;
    }

    private function os(int $businessId, int $osId, bool $travar = false): Os
    {
        $q = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }

    private function anotar(Os $os, string $tipo, string $motivo, ?int $userId): void
    {
        MudancaDaOs::create(['business_id' => (int) $os->business_id, 'os_id' => (int) $os->id, 'tipo' => $tipo, 'responsavel' => 'cliente', 'motivo' => mb_substr($motivo, 0, 500), 'valor_cobrar' => 0, 'user_id' => $userId]);
    }

    private static function reais(int $c): string
    {
        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
