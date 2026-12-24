<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;

/**
 * US-RB-072 — a mensagem pronta para o cliente, com os números do contrato. O sistema só prepara: quem lê, ajusta e
 * envia é a pessoa. Nenhum canal de envio é chamado aqui.
 */
final class MensagensDoContrato
{
    public function __construct(private readonly ContratoDaMensalidade $contratos, private readonly ReajusteDosContratos $reajuste, private readonly FaturaEmAberto $faturas) {}

    public function preparar(int $businessId, Subscription $s, string $tipo, ?Carbon $hoje = null): string
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $nome = trim((string) DB::table('contacts')->where('business_id', $businessId)->where('id', $s->contact_id)->value('name'));
        $primeiro = explode(' ', $nome)[0] ?: 'cliente';
        $empresa = (string) DB::table('business')->where('id', $businessId)->value('name');
        $mensal = $this->contratos->mensalidade($s);
        $data = fn (?Carbon $d) => $d?->format('d/m/Y');
        $r = fn (int $c) => ContratoDaMensalidade::reais($c);

        $corpo = match ($tipo) {
            'cobranca' => $this->cobranca($businessId, $s, $hoje),
            'renovacao' => $s->vigencia_fim === null ? throw new DomainException('O contrato não tem data de fim.')
                : "seu contrato vai até {$data($s->vigencia_fim)}".($s->renovacao === 'automatica'
                    ? " e renova sozinho por mais ".($s->vigencia_meses ?? 12)." meses, na mesma mensalidade de {$r($mensal)}. Se quiser mudar algo, é só responder."
                    : ". Quer renovar com a mensalidade de {$r($mensal)}? Respondendo aqui, a gente já deixa pronto."),
            'reajuste' => $this->reajuste($s, $mensal, $data, $r),
            'teste' => $s->trial_ends_at === null ? throw new DomainException('O contrato não está em teste.')
                : "seu teste grátis vai até {$data($s->trial_ends_at)}. Depois disso a mensalidade é de {$r($mensal)}, com a primeira cobrança em {$data($s->next_due_date)}. Precisa de ajuda com alguma coisa antes?",
            'ficar' => 'vi que você pensa em parar. O que aconteceu? Se for preço, uso ou alguma dificuldade no sistema, me conte: quero ver com você o que dá para fazer.',
            default => throw new DomainException('Tipo de mensagem desconhecido.'),
        };

        return "Oi, {$primeiro}! {$empresa} aqui. ".mb_strtoupper(mb_substr($corpo, 0, 1)).mb_substr($corpo, 1);
    }

    private function cobranca(int $businessId, Subscription $s, Carbon $hoje): string
    {
        $vencidas = Invoice::query()->where('business_id', $businessId)->where('subscription_id', $s->id)->whereIn('status', ['open', 'overdue'])
            ->whereDate('vencimento', '<', $hoje->toDateString())->orderBy('vencimento')->get();
        if ($vencidas->isEmpty()) {
            throw new DomainException('Este contrato não tem fatura vencida.');
        }
        $soma = (int) $vencidas->sum(fn (Invoice $f) => FaturaEmAberto::devido($f));
        $encargos = (int) $vencidas->sum(fn (Invoice $f) => $this->faturas->encargos($businessId, $f, $hoje)['total']);

        return ($vencidas->count() === 1
            ? 'a mensalidade que venceu em '.$vencidas->first()->vencimento->format('d/m/Y').', de '.ContratoDaMensalidade::reais($soma).', ainda aparece em aberto.'
            : "{$vencidas->count()} mensalidades aparecem em aberto, a mais antiga de ".$vencidas->first()->vencimento->format('d/m/Y').'. Somam '.ContratoDaMensalidade::reais($soma).'.')
            .($encargos > 0 ? ' Com multa e juros até hoje, '.ContratoDaMensalidade::reais($soma + $encargos).'.' : '')
            .' Se já pagou, me mande o comprovante. Se quiser combinar uma data ou parcelar, é só responder.';
    }

    private function reajuste(Subscription $s, int $mensal, \Closure $data, \Closure $r): string
    {
        $c = $this->reajuste->conta($s);
        if ($c['motivo'] !== null) {
            throw new DomainException('Sem reajuste para avisar: '.$c['motivo'].'.');
        }
        $p = number_format($c['percentual'], 2, ',', '.');
        $por = match (true) {
            $c['percentual'] < $c['do_indice'] => "em {$p}%, o teto combinado",
            $s->reajuste_indice === 'fixo' => "em {$p}%, o percentual combinado",
            default => 'pelo '.($s->reajuste_indice === 'ipca' ? 'IPCA' : 'IGP-M')." dos últimos 12 meses, de {$p}%",
        };

        return "como está no contrato, a mensalidade é reajustada em {$data($s->reajuste_em)} {$por}. Passa de {$r($c['antes'])} para {$r($c['depois'])}. As faturas já emitidas não mudam.";
    }
}
