<?php

declare(strict_types=1);

namespace Modules\Captacao\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Events\AporteLancado;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Throwable;

/**
 * US-CAPT-005 · ADR 0452 D7 (onda 5): o aporte em dinheiro vira título a receber no Financeiro,
 * para a conciliação bancária do projeto.
 *
 * Só pela porta pública do dono (`CriaTituloAReceber`, US-FIN-085): o Captação não lê nem escreve
 * tabela do Financeiro. A origem `captacao_aporte:{id}` é a chave de idempotência — o mesmo aporte
 * nunca vira dois títulos. Fica de fora (não faz nada):
 *  - `captacao.titulo_no_financeiro` desligado (default OFF — ligar é decisão [W]);
 *  - natureza diferente de `financeiro` (bens, serviços e horas não entram no caixa);
 *  - aporte retirado da lista, ou Financeiro ausente (porta não registrada).
 *
 * Falha no Financeiro não desfaz o aporte: registra aviso sem dado pessoal nem valor e segue.
 */
final class AporteViraTitulo
{
    public const ORIGEM = 'captacao_aporte';

    public static function habilitado(): bool
    {
        return (bool) config('captacao.titulo_no_financeiro', false) && app()->bound(CriaTituloAReceber::class);
    }

    public function handle(AporteLancado $evento): void
    {
        if (! self::habilitado()) {
            return;
        }

        /** @var ?Aporte $aporte */
        $aporte = Aporte::withoutGlobalScopes() // SUPERADMIN: listener sem sessão; filtro de empresa explícito abaixo.
            ->where('business_id', $evento->businessId)->whereKey($evento->aporteId)->first();
        if ($aporte === null || $aporte->natureza !== 'financeiro' || $aporte->removido_em !== null || (float) $aporte->valor <= 0) {
            return;
        }
        $titulo = (string) Projeto::withoutGlobalScopes() // SUPERADMIN: idem, mesma empresa do aporte.
            ->where('business_id', $evento->businessId)->whereKey((int) $aporte->projeto_id)->value('titulo');

        try {
            app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(
                businessId: $evento->businessId,
                contatoId: $aporte->contact_id !== null ? (int) $aporte->contact_id : null,
                valor: (string) $aporte->valor,
                vencimento: $aporte->recebido_em,
                descricao: trim('Aporte · '.$titulo),
                origemTipo: self::ORIGEM,
                origemId: (int) $aporte->id,
                criadoPor: $evento->autorId,
                competenciaMes: $aporte->recebido_em->format('Y-m'),
                observacoes: 'Aporte do projeto de captação (Captação, US-CAPT-005).',
                metadata: ['source' => 'captacao', 'captacao_projeto_id' => (int) $aporte->projeto_id],
            ));
        } catch (Throwable $e) {
            Log::warning('captacao.aporte_vira_titulo.falhou', ['business_id' => $evento->businessId, 'aporte_id' => $evento->aporteId, 'erro' => $e::class]);
        }
    }
}