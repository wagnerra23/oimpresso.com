<?php

declare(strict_types=1);

namespace Modules\Fiscal\Console\Commands;

use Illuminate\Console\Command;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\Fiscal\Services\RoteiroDeTeste;

/** Roda o roteiro de notas de teste de uma empresa na homologação da SEFAZ. Não emite nota de verdade. */
class RoteiroDeTesteCommand extends Command
{
    protected $signature = 'fiscal:notas-de-teste {empresa : id da empresa} {--passo=* : só estes passos}';

    protected $description = 'Roteiro de notas na homologação da SEFAZ, sem valor fiscal';

    public function handle(RoteiroDeTeste $roteiro): int
    {
        $empresa = (int) $this->argument('empresa');
        if (! FuncoesDoFiscal::ligada($empresa, 'notas_de_teste')) {
            $this->error("As notas de teste estão desligadas nesta empresa. Ligue com: php artisan fiscal:funcoes {$empresa} --ligar=notas_de_teste");

            return self::FAILURE;
        }
        session(['user.business_id' => $empresa]); // comando não tem sessão, e o escopo das notas lê dela
        $passos = $this->option('passo') ?: array_keys(RoteiroDeTeste::PASSOS);
        $falhas = 0;
        foreach ($passos as $p) {
            if (! isset(RoteiroDeTeste::PASSOS[$p])) {
                $this->error("Passo desconhecido: {$p}");

                return self::FAILURE;
            }
            $r = $roteiro->rodar($empresa, $p);
            $falhas += $r['ok'] ? 0 : 1;
            $this->line(($r['ok'] ? 'ok    ' : 'falhou') . ' ' . RoteiroDeTeste::PASSOS[$p] . ': ' . trim(($r['nota'] ?? '') . ' ' . $r['resposta']));
            if ($p === 'servico' && ! $r['ok']) {
                $this->error('Sem resposta da SEFAZ, o resto do roteiro não roda.');

                return self::FAILURE;
            }
        }

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
