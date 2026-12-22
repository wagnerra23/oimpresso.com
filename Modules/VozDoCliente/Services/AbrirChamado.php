<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use InvalidArgumentException;
use Modules\VozDoCliente\Entities\Sinal;

/**
 * Contrato para abrir chamado no Voz do Cliente — ADR 0495, US-VOZDOCLIENTE-004.
 *
 * É a ÚNICA porta de escrita do chamado (tabela `voz_sinais`). O botão "Reclamar ou sugerir" usa,
 * e os outros módulos (WhatsApp, formulário por link) chamam este serviço em vez de escrever na
 * tabela — o Voz do Cliente não lê tabela de outro módulo e ninguém escreve na dele ([W]
 * 2026-12-11: "não misture os módulos").
 *
 * O `business_id` é EXPLÍCITO, nunca da sessão: quem chama pode estar na sessão de outra empresa
 * (o atendente da WR2 abrindo chamado de um cliente) ou numa fila, sem sessão. Por isso a consulta
 * de dedup sai do global scope e filtra pelo business recebido.
 *
 * O texto é gravado literal (nunca reescrito). Mesmo business + mesmo texto = o mesmo chamado, enquanto
 * ele está aberto; depois de fechado, o mesmo texto é um problema que voltou e abre outro.
 */
final class AbrirChamado
{
    /** Canais que abrem chamado. `sistema` = o botão dentro do login. */
    public const CANAIS = ['sistema', 'whatsapp', 'web_form'];

    public const TIPOS = ['problema', 'sugestao', 'elogio'];

    /**
     * @param  array{user_id?: ?int, autor_nome?: ?string, tipo?: ?string, severidade?: ?int, url_vista?: ?string, tela?: ?string, modulo?: ?string, documento?: ?string}  $dados
     */
    public function abrir(int $businessId, string $canal, string $texto, array $dados = []): Sinal
    {
        if ($businessId <= 0) {
            throw new InvalidArgumentException('Chamado sem empresa não pode ser aberto.');
        }
        if (! in_array($canal, self::CANAIS, true)) {
            throw new InvalidArgumentException("Canal de chamado desconhecido: {$canal}");
        }
        if (trim($texto) === '') {
            throw new InvalidArgumentException('Chamado sem texto não pode ser aberto.');
        }
        $tipo = $dados['tipo'] ?? 'problema';
        if (! in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException("Tipo de chamado desconhecido: {$tipo}");
        }

        $vez = 1;
        do {
            // SUPERADMIN: o contrato recebe o business explícito e pode rodar fora da sessão da empresa
            // dona do chamado (fila, atendente da WR2); o filtro por business_id é feito aqui, à mão.
            $chamado = Sinal::withoutGlobalScope('business_id')->firstOrNew([
                'business_id' => $businessId,
                'hash_origem' => Sinal::hashDe($businessId, $vez === 1 ? $texto : "{$texto}|{$vez}"),
            ]);
            $vez++;
        } while ($chamado->exists && $chamado->status === Sinal::STATUS_FECHADO);

        if (! $chamado->exists) {
            // `forceFill`: `tipo` e `tela` não estão no `$fillable` de Sinal (dívida grandfathered do
            // MultiTenantScopeArchitectureTest). O business vem do argumento, explícito.
            $chamado->forceFill([
                'user_id'    => $dados['user_id'] ?? null,
                'autor_nome' => $dados['autor_nome'] ?? null,
                'canal'      => $canal,
                'tipo'       => $tipo,
                'texto'      => $texto,
                'severidade' => $dados['severidade'] ?? null,
                'url_vista'  => $dados['url_vista'] ?? null,
                'tela'       => $dados['tela'] ?? null,
                'modulo_sugerido' => $dados['modulo'] ?? null,
                'documento'  => $dados['documento'] ?? null,
                'status'     => Sinal::STATUS_PENDENTE,
            ])->save();
        }

        return $chamado;
    }
}
