<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Entrega · `avisar_atraso_os`: pedido de desculpas e nova data ao cliente da OS atrasada.
 *
 * Confere no módulo dono, na própria empresa, que a OS ainda não ficou pronta (`comvis_os` ou
 * `pcp_ordens`); pronta = nada a mandar. A nova data é regra fixa: hoje + N dias úteis
 * (`projectmgmt.motor.avisar_atraso_os_dias_nova_data`, padrão 2), e vai marcada em `campos`
 * como data por regra para o dono conferir antes de aprovar o texto.
 *
 * O cartão também nasce no dia do prazo (`vence hoje`): enquanto o prazo não passou, o texto diz que
 * o pedido vai atrasar, nunca que já atrasou.
 */
final class AvisarAtrasoOsAcao extends AcaoAoCliente
{
    public const ACAO = 'avisar_atraso_os';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $tipo = (string) ($exp['os_tipo'] ?? '');
        $osId = (int) ($exp['os_id'] ?? 0);
        if ($this->pronta($businessId, $tipo, $osId)) {
            return $this->dispensada('dispensada', 'A OS já ficou pronta: não há atraso a avisar.');
        }

        $dias = max(1, (int) config('projectmgmt.motor.avisar_atraso_os_dias_nova_data', 2));
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $nova = self::diasUteis($hoje, $dias);
        $numero = (string) ($exp['numero'] ?? ('OS '.$osId));
        $prazo = (string) ($exp['prazo'] ?? '');

        $clienteId = isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null;
        $contato = $this->contato($businessId, $clienteId);
        $tom = $this->tom($businessId, $clienteId);
        $passou = $prazo === '' || substr($prazo, 0, 10) < $hoje->toDateString();
        $empresa = self::empresa($businessId);
        $mensagem = self::saudacao((string) ($contato['nome'] ?? ''), $tom)
            .($empresa !== '' ? ' Aqui é da '.$empresa.'.' : '')
            ."\n\nPedimos desculpas: o seu pedido (".$numero.') '.($passou ? 'está atrasado.' : 'vai atrasar.')
            .($prazo !== '' ? ' O prazo '.($passou ? 'era ' : 'é ').self::data($prazo).'.' : '')
            ."\nA nova previsão de entrega é ".$nova->format('d/m/Y').'. '.match ($tom) {
                'formal'   => 'Avisaremos assim que estiver pronto.',
                'amigavel' => 'Assim que ficar pronto, a gente avisa por aqui!',
                default    => 'Assim que ficar pronto, avisamos por aqui.',
            };

        return $this->pronto($contato, $mensagem, [
            'os_tipo'          => $tipo,
            'os_id'            => $osId,
            'numero'           => $numero,
            'tom'              => $tom,
            'prazo_original'   => $prazo !== '' ? $prazo : null,
            'nova_data'        => $nova->toDateString(),
            'nova_data_origem' => 'regra: hoje + '.$dias.' dias úteis — confira antes de aprovar',
        ], $t);
    }

    public static function diasUteis(CarbonImmutable $de, int $dias): CarbonImmutable
    {
        $d = $de;
        while ($dias > 0) {
            $d = $d->addDay();
            if (! $d->isWeekend()) {
                $dias--;
            }
        }

        return $d;
    }

    private function pronta(int $businessId, string $tipo, int $osId): bool
    {
        if ($businessId <= 0 || $osId <= 0) {
            return false;
        }
        if ($tipo === 'comvis_os' && Schema::hasTable('comvis_os')) {
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->first(['status_etapa', 'data_conclusao']);

            return $os !== null && ($os->status_etapa === 'concluida' || $os->data_conclusao !== null);
        }
        if ($tipo === 'pcp_ordem' && Schema::hasTable('pcp_ordens')) {
            return DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', $osId)->whereNotNull('pronta_em')->exists();
        }

        return false;
    }
}
