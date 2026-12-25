<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** Para quem vai uma parte de cada cobrança do Asaas (US-FIN-102). O pedido é montado em `DivisaoDoRecebimento`. */
final class DividirRecebimento extends Regra
{
    public function chave(): string
    {
        return 'dividir_recebimento';
    }

    public function campos(int $biz): array
    {
        $r = $this->atual($biz);

        return [['nome' => 'parceiro', 'rotulo' => 'Nome do parceiro', 'tipo' => 'texto', 'obrigatorio' => true, 'padrao' => $r['parceiro'] ?? null],
            ['nome' => 'carteira', 'rotulo' => 'Carteira dele no Asaas', 'tipo' => 'texto', 'obrigatorio' => true, 'padrao' => $r['carteira'] ?? null, 'dica' => 'O código da carteira, que o parceiro copia da conta dele.'],
            ['nome' => 'percentual', 'rotulo' => 'Parte dele (%)', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $r['percentual'] ?? null]];
    }

    protected function regra(int $biz, array $d): array
    {
        $r = ['parceiro' => mb_substr(trim((string) ($d['parceiro'] ?? '')), 0, 120), 'carteira' => trim((string) ($d['carteira'] ?? '')), 'percentual' => round((float) ($d['percentual'] ?? 0), 2)];
        if ($r['parceiro'] === '' || ! preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $r['carteira']) || $r['percentual'] <= 0 || $r['percentual'] >= 100) {
            throw new \DomainException('Preencha o nome, o código completo da carteira e um percentual entre 0 e 100.');
        }

        return $r;
    }

    protected function dizer(array $r): array
    {
        return [['Parceiro', $r['parceiro']], ['Carteira', $r['carteira']], ['Parte dele em cada cobrança nova', number_format((float) $r['percentual'], 2, ',', '.').'%']];
    }
}
