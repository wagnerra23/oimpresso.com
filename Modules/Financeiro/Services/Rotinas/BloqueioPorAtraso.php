<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** Dias de atraso que seguram a venda a prazo (US-FIN-101). Quem confere na venda é `App\Services\Sells\ClienteEmAtraso`. */
final class BloqueioPorAtraso extends Regra
{
    public function chave(): string
    {
        return 'bloqueio_atraso';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'dias', 'rotulo' => 'Segurar a partir de quantos dias de atraso', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $this->atual($biz)['dias'] ?? 15,
            'dica' => 'A venda paga na hora continua passando.']];
    }

    protected function regra(int $biz, array $d): array
    {
        $dias = (int) ($d['dias'] ?? 0);

        return $dias >= 1 && $dias <= 365 ? ['dias' => $dias] : throw new \DomainException('Use de 1 a 365 dias.');
    }

    protected function dizer(array $r): array
    {
        return [['Segura a venda a prazo com atraso de', "{$r['dias']} dia(s) ou mais"]];
    }
}
