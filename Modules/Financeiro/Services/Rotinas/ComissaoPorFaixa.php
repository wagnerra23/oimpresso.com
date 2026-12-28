<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

/** Percentual do vendedor conforme o recebido no mês, e a parte do gerente (US-FIN-102). Usado em "Comissão do mês". */
final class ComissaoPorFaixa extends Regra
{
    public function chave(): string
    {
        return 'comissao_por_faixa';
    }

    public function campos(int $biz): array
    {
        $r = $this->atual($biz);
        $pessoas = \Illuminate\Support\Facades\DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name'])->map(fn ($u) => ['id' => (int) $u->id, 'texto' => (string) $u->first_name])->all();

        return [
            ['nome' => 'ate1', 'rotulo' => 'Primeira faixa: recebido até', 'tipo' => 'valor', 'obrigatorio' => true, 'padrao' => $r['ate1'] ?? null],
            ['nome' => 'pct1', 'rotulo' => 'Comissão na primeira faixa (%)', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $r['pct1'] ?? null],
            ['nome' => 'ate2', 'rotulo' => 'Segunda faixa: recebido até', 'tipo' => 'valor', 'obrigatorio' => true, 'padrao' => $r['ate2'] ?? null],
            ['nome' => 'pct2', 'rotulo' => 'Comissão na segunda faixa (%)', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $r['pct2'] ?? null],
            ['nome' => 'pct3', 'rotulo' => 'Comissão acima disso (%)', 'tipo' => 'numero', 'obrigatorio' => true, 'padrao' => $r['pct3'] ?? null, 'dica' => 'A faixa alcançada vale para tudo o que a pessoa recebeu no mês.'],
            ['nome' => 'gerente', 'rotulo' => 'Gerente', 'tipo' => 'escolha', 'opcoes' => $pessoas, 'padrao' => $r['gerente'] ?? null],
            ['nome' => 'pct_gerente', 'rotulo' => 'Parte do gerente sobre o total da equipe (%)', 'tipo' => 'numero', 'padrao' => $r['pct_gerente'] ?? 0],
            ['nome' => 'parceiro', 'rotulo' => 'Parceiro que indica', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDeContatos($biz, ['supplier', 'both', 'customer']), 'padrao' => $r['parceiro'] ?? null],
            ['nome' => 'pct_parceiro', 'rotulo' => 'Parte do parceiro sobre o recebido dos clientes dele (%)', 'tipo' => 'numero', 'padrao' => $r['pct_parceiro'] ?? 0],
            ['nome' => 'clientes', 'rotulo' => 'Clientes que ele indicou', 'tipo' => 'varios', 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'both']), 'padrao' => $r['clientes'] ?? []],
        ];
    }

    /** @param array<string, mixed> $r a regra guardada */
    public static function percentual(array $r, int $baseEmCentavos): float
    {
        return (float) match (true) {
            $baseEmCentavos <= self::centavos($r['ate1']) => $r['pct1'],
            $baseEmCentavos <= self::centavos($r['ate2']) => $r['pct2'],
            default => $r['pct3'],
        };
    }

    protected function regra(int $biz, array $d): array
    {
        $r = ['ate1' => self::centavos($d['ate1'] ?? 0) / 100, 'ate2' => self::centavos($d['ate2'] ?? 0) / 100];
        foreach (['pct1', 'pct2', 'pct3', 'pct_gerente', 'pct_parceiro'] as $p) {
            $r[$p] = round((float) ($d[$p] ?? 0), 4);
            if ($r[$p] < 0 || $r[$p] > 100) {
                throw new \DomainException('Os percentuais vão de 0 a 100.');
            }
        }
        if ($r['ate1'] <= 0 || $r['ate2'] <= $r['ate1']) {
            throw new \DomainException('A segunda faixa precisa ser maior que a primeira.');
        }
        $r['gerente'] = (int) ($d['gerente'] ?? 0) ?: null;
        if ($r['gerente'] !== null && ! \Illuminate\Support\Facades\DB::table('users')->where('business_id', $biz)->where('id', $r['gerente'])->whereNull('deleted_at')->exists()) {
            throw new \DomainException('Escolha o gerente da lista.');
        }
        $r['parceiro'] = (int) ($d['parceiro'] ?? 0) ?: null;
        $r['clientes'] = [];
        if ($r['parceiro'] !== null) {
            $this->contatoDaEmpresa($biz, $r['parceiro']);
            $r['clientes'] = array_values(array_unique(array_map(fn ($id) => (int) $this->contatoDaEmpresa($biz, $id)->id, (array) ($d['clientes'] ?? []))));
            if ($r['clientes'] === [] || $r['pct_parceiro'] <= 0) {
                throw new \DomainException('Diga o percentual do parceiro e escolha os clientes que ele indicou.');
            }
        }

        return $r;
    }

    protected function dizer(array $r): array
    {
        $pct = fn (float $v): string => number_format($v, 2, ',', '.').'%';

        return [['Até '.self::reais(self::centavos($r['ate1'])), $pct((float) $r['pct1'])], ['Até '.self::reais(self::centavos($r['ate2'])), $pct((float) $r['pct2'])], ['Acima disso', $pct((float) $r['pct3'])],
            ['Gerente', $r['gerente'] ? $pct((float) $r['pct_gerente']).' sobre a equipe' : 'Sem gerente'],
            ['Parceiro', $r['parceiro'] ? $pct((float) $r['pct_parceiro']).' sobre '.count($r['clientes']).' cliente(s)' : 'Sem parceiro']];
    }
}
