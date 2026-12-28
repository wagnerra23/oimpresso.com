<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;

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
 * O texto é gravado literal (nunca reescrito). Mesmo business + mesma pessoa + mesmo texto = o mesmo
 * chamado, enquanto ele está aberto; de outra pessoa, nasce junto do primeiro e recebe a resposta
 * dele. Depois de fechado, o mesmo texto é um problema que voltou e abre outro.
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

        $vez = 0;
        do {
            $vez++;
            $hash = Sinal::hashDe($businessId, $vez === 1 ? $texto : "{$texto}|{$vez}");
            $existente = $this->existente($businessId, $hash);
        } while ($existente?->status === Sinal::STATUS_FECHADO);

        // O texto já aberto é de outra pessoa: esta também relata, espera o mesmo chamado e recebe a
        // mesma resposta (ela não vê o do colega em "Meus chamados").
        $userId = $dados['user_id'] ?? null;
        $original = null;
        if ($existente !== null && $userId !== null && (int) $existente->user_id !== (int) $userId) {
            $original = $existente;
            $vez = 0;
            do {
                $vez++;
                $hash = Sinal::hashDe($businessId, "{$texto}|pessoa {$userId}|{$vez}");
                $existente = $this->existente($businessId, $hash);
            } while ($existente !== null && (int) $existente->getAttribute('igual_a') !== (int) $original->id);
        }
        if ($existente !== null) {
            return $existente;
        }

        // `forceFill`: `tipo` e `tela` não estão no `$fillable` de Sinal (dívida grandfathered do
        // MultiTenantScopeArchitectureTest). O business vem do argumento, explícito.
        $chamado = (new Sinal())->forceFill([
            'business_id' => $businessId,
            'hash_origem' => $hash,
            'user_id'    => $dados['user_id'] ?? null,
            'autor_nome' => $dados['autor_nome'] ?? null,
            'canal'      => $canal,
            'tipo'       => $tipo,
            'texto'      => $texto,
            'severidade' => $dados['severidade'] ?? null,
            'url_vista'  => self::soCaminho($dados['url_vista'] ?? null),
            'tela'       => $dados['tela'] ?? null,
            'modulo_sugerido' => $dados['modulo'] ?? null,
            'documento'  => $dados['documento'] ?? null,
            'status'     => $original === null ? Sinal::STATUS_PENDENTE : Sinal::STATUS_FECHADO,
        ]);
        if ($original !== null) {
            $chamado->forceFill([
                'igual_a'  => $original->id,
                'resposta' => TriarChamado::RESPOSTA_DO_REPETIDO,
            ]);
        }

        try {
            $original === null ? $chamado->save() : $this->gravarJunto($chamado);
        } catch (UniqueConstraintViolationException $e) {
            // Dois envios do mesmo texto ao mesmo tempo: o outro gravou entre a consulta acima e
            // este INSERT, e o índice `voz_sinais_biz_hash_uq` recusou o segundo. É o mesmo
            // chamado — devolve o que já existe, da MESMA empresa, em vez de erro 500.
            return $this->existente($businessId, $hash) ?? throw $e;
        }

        return $chamado;
    }

    /**
     * Onde a pessoa estava, sem query string nem fragmento.
     *
     * A query de uma lista carrega o que foi digitado na busca (nome, CPF/CNPJ do cliente), e o
     * Referer chega como URL completa. Gravar isso levaria dado pessoal para `voz_sinais` e para a
     * caixa do superadmin. Fica só o caminho — é o que a triagem usa para achar a tela.
     */
    public static function soCaminho(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $caminho = parse_url(trim($url), PHP_URL_PATH);
        if (! is_string($caminho) || $caminho === '') {
            return null;
        }

        return mb_substr($caminho, 0, 500);
    }

    /** O repetido nasce fechado: o chamado e o movimento que diz por quê entram juntos. */
    private function gravarJunto(Sinal $chamado): void
    {
        DB::transaction(function () use ($chamado): void {
            $chamado->save();
            SinalMovimento::create([
                'business_id' => $chamado->business_id,
                'sinal_id'    => $chamado->id,
                'acao'        => SinalMovimento::FECHADO,
                'motivo'      => TriarChamado::MOTIVOS['duplicado'],
            ]);
        });
    }

    /** O chamado deste business com este texto, se já existe. Filtro de business à mão (ver acima). */
    private function existente(int $businessId, string $hash): ?Sinal
    {
        // SUPERADMIN: contrato com business explícito, fora da sessão; filtra por business_id aqui.
        return Sinal::withoutGlobalScope('business_id')
            ->where('business_id', $businessId)
            ->where('hash_origem', $hash)
            ->first();
    }
}
