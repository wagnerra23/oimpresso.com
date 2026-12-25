<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use Illuminate\Support\Facades\DB;

/** Dias de lembrete por grupo de clientes (US-FIN-105). Quem confere na régua é `ReguaCobrancaJob`; aqui só se guarda a regra. */
final class ReguaPorGrupo extends Regra
{
    public function chave(): string
    {
        return 'regua_por_grupo';
    }

    public function campos(int $biz): array
    {
        $hoje = $this->atual($biz)['grupos'] ?? [];

        return $this->grupos($biz)->map(fn (string $nome, int $id): array => ['nome' => "grupo_{$id}", 'rotulo' => $nome, 'tipo' => 'texto', 'padrao' => isset($hoje[$id]) ? ($hoje[$id] === [] ? '0' : implode(', ', $hoje[$id])) : '',
            'dica' => 'Dias depois do vencimento, como 3, 10. Em branco segue a régua da empresa; 0 não lembra ninguém do grupo.'])->values()->all();
    }

    protected function regra(int $biz, array $d): array
    {
        $grupos = $this->grupos($biz);
        $r = [];
        foreach ($grupos as $id => $nome) {
            $texto = trim((string) ($d["grupo_{$id}"] ?? ''));
            if ($texto === '') {
                continue;
            }
            if (! preg_match('/^\d{1,3}(\s*[,;]\s*\d{1,3})*$/', $texto)) {
                throw new \DomainException("{$nome}: escreva os dias separados por vírgula, como 3, 10.");
            }
            $dias = array_values(array_unique(array_filter(array_map('intval', (array) preg_split('/\D+/', $texto)), fn (int $n) => $n > 0 && $n <= 365)));
            sort($dias);
            $r[$id] = $dias;
        }
        if ($grupos->isEmpty()) {
            throw new \DomainException('Cadastre os grupos em Contatos › Grupos de clientes.');
        }

        return ['grupos' => $r, 'nomes' => $grupos->all()];
    }

    protected function dizer(array $r): array
    {
        return collect($r['nomes'] ?? [])->map(fn (string $nome, int|string $id) => [$nome, ! isset($r['grupos'][$id]) ? 'Régua da empresa' : ($r['grupos'][$id] === [] ? 'Sem lembrete' : implode(', ', $r['grupos'][$id]).' dia(s) depois do vencimento')])->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    private function grupos(int $biz): \Illuminate\Support\Collection
    {
        return DB::table('customer_groups')->where('business_id', $biz)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n);
    }
}
