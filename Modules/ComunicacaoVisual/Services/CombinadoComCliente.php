<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * O que fica combinado com cada cliente (US-COMVIS-043): quem pode aprovar o orçamento, os padrões de cor com a prova
 * física aprovada, e a multa de contrato por atraso.
 *
 * Quem aprova: com pessoas cadastradas, a página do cliente pede o nome e só aceita o de uma delas (sem acento e sem
 * diferença de maiúscula). Sem ninguém cadastrado, aceita como sempre.
 * Multa: % do valor da OS por dia de atraso, até o teto, pela regra "multa_atraso" do cliente. Só mostra; quem
 * acerta é a gráfica. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class CombinadoComCliente
{
    public const TABELAS = ['autorizados' => 'comvis_autorizados', 'padroes' => 'comvis_padroes_cor'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** @param array<string, mixed> $dados */
    public function guardar(int $businessId, string $qual, ?int $id, array $dados): int
    {
        $tabela = self::TABELAS[$qual] ?? throw new \DomainException('Cadastro desconhecido.');
        DB::table('contacts')->where('business_id', $businessId)->where('id', $dados['contato_id'])->whereNull('deleted_at')->exists()
            || throw (new ModelNotFoundException)->setModel(\App\Contact::class, [$dados['contato_id']]);
        if ($id === null) {
            return (int) DB::table($tabela)->insertGetId($dados + ['business_id' => $businessId, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->exists() || throw (new ModelNotFoundException)->setModel(\App\Contact::class, [$id]);
        DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->update($dados + ['updated_at' => now()]);

        return $id;
    }

    public function pedeNome(int $businessId, ?int $contatoId): bool
    {
        return $contatoId !== null && $this->recursos->ligado($businessId, 'combinado_cliente') && $this->autorizados($businessId, $contatoId) !== [];
    }

    /** @throws \DomainException quem está decidindo não é uma das pessoas autorizadas */
    public function conferirQuemAprova(int $businessId, ?int $contatoId, ?string $nome): void
    {
        if (! $this->pedeNome($businessId, $contatoId)) {
            return;
        }
        $igual = fn (string $n) => Str::of($n)->ascii()->lower()->squish()->toString();
        if (! in_array($igual((string) $nome), array_map($igual, $this->autorizados($businessId, (int) $contatoId)), true)) {
            throw new \DomainException('Só uma pessoa autorizada pela sua empresa pode aprovar. Escreva o seu nome completo ou fale com a gráfica.');
        }
    }

    /** @return list<array<string, mixed>> padrões de cor do cliente, com aviso de prova vencida ou que falta */
    public function padroes(int $businessId, ?int $contatoId): array
    {
        return $contatoId === null ? [] : DB::table('comvis_padroes_cor')->where('business_id', $businessId)->where('contato_id', $contatoId)->where('ativo', true)->orderBy('nome')->get()
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->nome, 'referencia' => (string) $p->referencia, 'prova_aprovada_por' => $p->prova_aprovada_por,
                'vale_ate' => $p->vale_ate, 'situacao' => $p->prova_aprovada_em === null ? 'sem_prova' : ($p->vale_ate !== null && $p->vale_ate < Carbon::today()->toDateString() ? 'vencida' : 'ok')])->all();
    }

    /** @return array{dias: int, valor: float, teto: bool}|null */
    public function multa(int $businessId, int $osId): ?array
    {
        $os = DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('o.id', $osId)->whereNotNull('o.data_prazo')->where('o.status_etapa', '!=', 'cancelada')->first(['o.data_prazo', 'o.data_conclusao', 'o.valor_total', 'q.contato_id']);
        $r = $os?->contato_id === null ? null : DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('ativo', true)->where('tipo', 'multa_atraso')->where('contato_id', $os->contato_id)
            ->where(fn ($q) => $q->whereNull('vale_de')->orWhere('vale_de', '<=', $os->data_prazo))->where(fn ($q) => $q->whereNull('vale_ate')->orWhere('vale_ate', '>=', $os->data_prazo))->orderByDesc('id')->first();
        if ($r === null) {
            return null;
        }
        $fim = $os->data_conclusao !== null ? Carbon::parse($os->data_conclusao)->startOfDay() : Carbon::today();
        $dias = (int) Carbon::parse($os->data_prazo)->startOfDay()->diffInDays($fim);
        if ($dias <= 0) {
            return null;
        }
        $pct = $dias * (float) $r->valor;
        $teto = (float) $r->a_partir_de > 0 && $pct > (float) $r->a_partir_de;

        return ['dias' => $dias, 'valor' => round((float) $os->valor_total * ($teto ? (float) $r->a_partir_de : $pct) / 100, 2, PHP_ROUND_HALF_UP), 'teto' => $teto];
    }

    /** @return list<string> */
    private function autorizados(int $businessId, int $contatoId): array
    {
        return DB::table('comvis_autorizados')->where('business_id', $businessId)->where('contato_id', $contatoId)->where('ativo', true)->orderBy('nome')->pluck('nome')->all();
    }
}
