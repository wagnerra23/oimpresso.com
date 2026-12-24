<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-RB-072 — as funções do contrato da mensalidade, ligadas por empresa em `business.common_settings['rb_funcoes']`.
 *
 * Todas nascem desligadas: sem ligar, a empresa segue com a mensalidade de sempre. Ligar é decisão do dono, pelo
 * comando `rb:funcoes`, que mostra antes o que cada uma muda. Tier 0: lê e grava só a empresa recebida.
 */
final class FuncoesDaMensalidade
{
    public const CHAVE = 'rb_funcoes';

    /** função => o que muda para quem liga */
    public const CATALOGO = [
        'valor_do_contrato' => 'A fatura sai pelo valor e ciclo do contrato: mudar o preço do plano não muda quem já é cliente.',
        'teste_gratis' => 'O contrato de plano com dias grátis nasce em teste e passa a cobrar sozinho quando o teste acaba.',
        'itens' => 'Implantação, módulo extra, desconto e crédito entram na próxima fatura.',
        'proporcional' => 'Trocar plano, valor ou licenças no meio do ciclo cobra ou credita só os dias que faltam.',
        'licencas' => 'A mensalidade é o número de licenças vezes o preço da faixa.',
        'reajuste' => 'Reajuste pelo índice de cada contrato, com teto e prévia. Dá para desfazer até sair a próxima fatura.',
        'vigencia' => 'Contrato com fim renova sozinho ou para de cobrar na data.',
        'bloqueio' => 'Quem atrasa mais que o prazo tem o Office Impresso bloqueado, e volta quando paga.',
        'acordo' => 'Faturas vencidas viram um acordo parcelado.',
        'encargos' => 'Multa e juros do atraso, no acordo e na próxima fatura.',
        'portal' => 'O cliente abre um link com contrato, faturas e segunda via, e troca a forma de pagamento.',
        'adiar_fatura' => 'Mudar o vencimento de uma fatura em aberto, sem mudar o dia do contrato.',
        'fatura_unica' => 'Contratos do mesmo cliente com o mesmo vencimento saem numa fatura só.',
        'cupom' => 'Cupom de desconto com prazo e limite de uso.',
        'ia' => 'A IA explica quem pode sair e reescreve a mensagem pronta, dentro do limite de IA da empresa. Nada é enviado.',
        'foto_do_mes' => 'No primeiro dia do mês, guarda como a carteira fechou, para comparar os meses.',
        'segunda_aprovacao' => 'Desconto acima do limite espera a aprovação de outra pessoa.',
    ];

    public const PADROES = [
        'dias_para_bloquear' => 15,
        'dias_de_confianca' => 3,
        'multa_percentual' => 2.0,
        'juros_ao_mes' => 1.0,
        'dias_para_quebrar_acordo' => 5,
        'desconto_sem_aprovacao' => 10.0,
        'avisar_dias_antes' => 30,
    ];

    public function ligada(int $businessId, string $funcao): bool
    {
        self::conferir($funcao);

        return $businessId > 0 && (bool) ($this->ler($businessId)['ligadas'][$funcao] ?? false);
    }

    /** A fatura sai pelo valor do contrato, e não pelo do plano: contrato novo, empresa que ligou, ou a chave geral. */
    public function cobraPeloContrato(Subscription $s): bool
    {
        return (bool) $s->getAttribute('preco_proprio') || (bool) config('fiscal.fatura_usa_valor_da_assinatura', false)
            || $this->ligada((int) $s->business_id, 'valor_do_contrato');
    }

    /** @return array<string, bool> */
    public function todas(int $businessId): array
    {
        $ligadas = $this->ler($businessId)['ligadas'] ?? [];

        return array_map(fn (string $f) => (bool) ($ligadas[$f] ?? false), array_combine(array_keys(self::CATALOGO), array_keys(self::CATALOGO)));
    }

    public function parametro(int $businessId, string $nome): float
    {
        if (! array_key_exists($nome, self::PADROES)) {
            throw new InvalidArgumentException("Parâmetro desconhecido: {$nome}");
        }
        $v = $this->ler($businessId)['parametros'][$nome] ?? null;

        return is_numeric($v) && (float) $v >= 0 ? (float) $v : (float) self::PADROES[$nome];
    }

    /**
     * @param  array<string, bool>  $funcoes
     * @param  array<string, float|int>  $parametros
     */
    public function definir(int $businessId, array $funcoes, array $parametros = []): void
    {
        array_map(self::conferir(...), array_keys($funcoes));
        if (array_diff_key($parametros, self::PADROES) !== []) {
            throw new InvalidArgumentException('Parâmetro desconhecido: '.implode(', ', array_keys(array_diff_key($parametros, self::PADROES))));
        }
        DB::transaction(function () use ($businessId, $funcoes, $parametros): void {
            $bruto = DB::table('business')->where('id', $businessId)->lockForUpdate()->value('common_settings');
            $tudo = is_string($bruto) ? (array) json_decode($bruto, true) : [];
            $atual = (array) ($tudo[self::CHAVE] ?? []);
            $tudo[self::CHAVE] = [
                'ligadas' => array_map('boolval', $funcoes) + (array) ($atual['ligadas'] ?? []),
                'parametros' => $parametros + (array) ($atual['parametros'] ?? []),
            ];
            DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($tudo)]);
        });
    }

    /** @return list<int> as empresas com alguma função ligada: a rotina diária só passa por elas. */
    public function empresasComFuncao(): array
    {
        if (! self::esquemaPronto()) {
            return [];
        }

        // SUPERADMIN: o agendamento percorre as empresas; cada uma é tratada só com o business_id dela.
        return DB::table('business')->where('common_settings', 'like', '%"'.self::CHAVE.'"%')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => in_array(true, $this->todas($id), true))->values()->all();
    }

    /** @return array{ligadas?: array<string, mixed>, parametros?: array<string, mixed>} */
    private function ler(int $businessId): array
    {
        if (! self::esquemaPronto()) {
            return [];
        }
        $bruto = DB::table('business')->where('id', $businessId)->value('common_settings');
        $tudo = is_string($bruto) ? json_decode($bruto, true) : null;

        return is_array($tudo) && is_array($tudo[self::CHAVE] ?? null) ? $tudo[self::CHAVE] : [];
    }

    /** Sem a migration do contrato (publicação em andamento, teste com esquema reduzido) nenhuma função existe. */
    public static function esquemaPronto(): bool
    {
        static $pronto = [];
        $base = DB::connection()->getDriverName().':'.DB::connection()->getDatabaseName();

        // Só guarda o "sim": o "não" muda assim que a migration roda.
        return ($pronto[$base] ?? false) || ($pronto[$base] = Schema::hasTable('rb_lancamentos'));
    }

    private static function conferir(string $funcao): void
    {
        if (! array_key_exists($funcao, self::CATALOGO)) {
            throw new InvalidArgumentException("Função desconhecida: {$funcao}");
        }
    }
}
