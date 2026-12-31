<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

/** Até onde a loja com certificado próprio já buscou as notas recebidas (R-NFE-053). */
class NfeDfeNsuDaLoja extends NfeDfeNsuState
{
    protected $table = 'nfe_dfe_nsu_lojas';

    protected $fillable = ['business_id', 'location_id', 'last_nsu', 'ultimo_check_em', 'proxima_consulta_em', 'total_xmls_processados', 'ultimo_lote_count'];
}
