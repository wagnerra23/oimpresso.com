<?php

declare(strict_types=1);

namespace Modules\Associacoes\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Associacoes\Services\CadastroPeloLink;

/**
 * O trabalho do cadastro pelo link, fora da requisição (E1-01/E1-02 · ADR 0478).
 *
 * O POST público só valida e enfileira este job — o mesmo custo para celular novo, ficha que já
 * existe ou associada antiga (o tempo de resposta não diz nada). Aqui acontece o resto: achar a
 * ficha, criar contato/associada, gravar pedido pendente, emitir link/PIN e mandar pelo WhatsApp.
 * Payload cifrado (nome e celular da pessoa). Sem nova tentativa: o limite por número vale.
 */
class ProcessarCadastroPeloLink implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** @param  array<string, bool>  $aceites */
    public function __construct(
        public int $businessId,
        public int $associacaoId,
        public string $nome,
        public string $celular,
        public string $cidade,
        public array $aceites,
        public ?string $ip = null,
    ) {}

    public function handle(CadastroPeloLink $cadastro): void
    {
        $cadastro->processar($this->businessId, $this->associacaoId, $this->nome, $this->celular, $this->cidade, $this->aceites, $this->ip);
    }
}