<?php

declare(strict_types=1);

namespace Modules\Arquivos\Services;

use App\Contact;
use App\Contracts\Privacidade\ApagaDadosDaPessoa;
use App\Contracts\Privacidade\ApagaPessoasDaEmpresa;
use Modules\Arquivos\Entities\Arquivo;

/** Pedido de apagar feito na ficha do cliente: os anexos dela saem da tela agora e do disco no prazo da retenção. */
final class ApagaArquivosDaPessoa implements ApagaDadosDaPessoa, ApagaPessoasDaEmpresa
{
    public function __construct(private readonly ArquivosService $arquivos) {}

    public function apagar(int $businessId, int $contactId, ?string $documento): array
    {
        $dela = Arquivo::query()->where('business_id', $businessId)->where('arquivable_type', Contact::class)->where('arquivable_id', $contactId)->get();
        foreach ($dela as $arquivo) {
            $this->arquivos->softDelete($arquivo, ['motivo' => 'Pedido da pessoa (LGPD)']);
        }

        return ['Arquivos anexados' => $dela->count()];
    }

    /** Foto, laudo, documento e contrato saem; o arquivo de nota fiscal fica, porque a guarda dele é obrigatória. */
    public function apagarDaEmpresa(int $businessId): int
    {
        $n = 0;
        Arquivo::query()->where('business_id', $businessId)->where(fn ($q) => $q->whereNull('arquivable_type')->orWhere('arquivable_type', 'not like', '%Nf%'))
            ->chunkById(200, function ($lote) use (&$n): void {
                foreach ($lote as $arquivo) {
                    $this->arquivos->softDelete($arquivo, ['motivo' => 'Fim da guarda depois do contrato']);
                    $n++;
                }
            });

        return $n;
    }
}
