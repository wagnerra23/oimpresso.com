<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** Taxa e prazo da operadora por tipo de cartão (US-FIN-101). Usada em "Conferir cartão". */
final class TaxasDoCartao extends Regra
{
    public const TIPOS = ['debito' => 'Débito', 'credito' => 'Crédito'];

    public function chave(): string
    {
        return 'cartao';
    }

    public function campos(int $biz): array
    {
        $hoje = $this->atual($biz);
        $campos = [];
        foreach (self::TIPOS as $t => $nome) {
            $campos[] = ['nome' => "taxa_{$t}", 'rotulo' => "{$nome}: taxa (%)", 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $hoje["taxa_{$t}"] ?? null];
            $campos[] = ['nome' => "dias_{$t}", 'rotulo' => "{$nome}: cai em quantos dias", 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $hoje["dias_{$t}"] ?? ($t === 'debito' ? 1 : 30)];
        }

        return $campos;
    }

    protected function regra(int $biz, array $d): array
    {
        $r = [];
        foreach (array_keys(self::TIPOS) as $t) {
            if (! is_numeric($d["taxa_{$t}"] ?? null) || $d["taxa_{$t}"] < 0 || $d["taxa_{$t}"] >= 30 || ! is_numeric($d["dias_{$t}"] ?? null) || $d["dias_{$t}"] < 0 || $d["dias_{$t}"] > 90) {
                throw new \DomainException('A taxa vai de 0 a 30% e o prazo de 0 a 90 dias.');
            }
            $r["taxa_{$t}"] = round((float) $d["taxa_{$t}"], 4);
            $r["dias_{$t}"] = (int) $d["dias_{$t}"];
        }

        return $r;
    }

    protected function dizer(array $r): array
    {
        return array_map(fn (string $t, string $nome) => [$nome, number_format((float) $r["taxa_{$t}"], 2, ',', '.')."%, cai em {$r["dias_{$t}"]} dia(s)"], array_keys(self::TIPOS), self::TIPOS);
    }
}
