<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Pausa os lembretes de um cliente até uma data (US-FIN-102). Quem confere na régua é `ClientesPausados`. */
final class PausarLembretes extends Rotina
{
    public function chave(): string
    {
        return 'pausar_lembretes';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'clientes', 'rotulo' => 'Clientes', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'both'])],
            ['nome' => 'ate', 'rotulo' => 'Pausar até', 'tipo' => 'data', 'obrigatorio' => true, 'dica' => 'Uma data de hoje para trás retoma os lembretes.'],
            ['nome' => 'motivo', 'rotulo' => 'Motivo', 'tipo' => 'texto', 'obrigatorio' => true]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$clientes, $ate, $motivo] = $this->conta($biz, $d);
        $hoje = DB::table('fin_pausas_regua')->where('business_id', $biz)->pluck('ate', 'cliente_id');

        return $this->quadro(['Cliente', 'Pausado hoje até', 'Fica', 'Motivo'], $clientes->map(fn (object $c): array => [(string) $c->name, isset($hoje[$c->id]) && $hoje[$c->id] >= now()->toDateString() ? self::dia($hoje[$c->id]) : 'Não está',
            $ate->isFuture() || $ate->isToday() ? 'Pausado até '.$ate->format('d/m/Y') : 'Volta a receber', $motivo])->values()->all());
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$clientes, $ate, $motivo] = $this->conta($biz, $d);
        $linhas = [];
        foreach ($clientes as $c) {
            $linhas[] = ['business_id' => $biz, 'cliente_id' => $c->id, 'ate' => $ate->toDateString(), 'motivo' => $motivo, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('fin_pausas_regua')->upsert($linhas, ['business_id', 'cliente_id'], ['ate', 'motivo', 'created_by', 'updated_at']);

        return $clientes->count().' cliente(s): lembretes '.($ate->isFuture() || $ate->isToday() ? 'pausados até ' : 'retomados em ').$ate->format('d/m/Y').'.';
    }

    /** @return array{0: \Illuminate\Support\Collection<int, \stdClass>, 1: \Carbon\CarbonImmutable, 2: string} */
    private function conta(int $biz, array $d): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($d['clientes'] ?? []))));
        $clientes = DB::table('contacts')->where('business_id', $biz)->whereIn('id', $ids)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        $motivo = mb_substr(trim((string) ($d['motivo'] ?? '')), 0, 255);
        if ($ids === [] || $clientes->count() !== count($ids) || $motivo === '') {
            throw new \DomainException('Escolha os clientes da lista e escreva o motivo.');
        }

        return [$clientes, self::data($d, 'ate'), $motivo];
    }
}
