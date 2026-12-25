<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Business;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Bloqueio;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Support\DocumentoDoCliente;

/**
 * US-RB-072 — quem atrasa a mensalidade além do prazo tem o sistema bloqueado, e volta sozinho quando paga.
 *
 * Só a empresa que cobra as mensalidades do sistema (`officeimpresso.mensalidade_business_id`) bloqueia alguém: as
 * outras empresas do oimpresso não alcançam a licença de ninguém. O cliente é achado pelo CNPJ; sem CNPJ, ou com mais
 * de uma empresa no mesmo, ninguém é bloqueado e o caso vai para a lista. A própria empresa que cobra nunca é bloqueada.
 *
 * Só desfaz bloqueio que ele mesmo fez (`rb_bloqueios`): o que alguém bloqueou à mão continua bloqueado.
 */
final class BloqueioPorAtraso
{
    public function __construct(private readonly FuncoesDaMensalidade $funcoes) {}

    public function vale(int $businessId): bool
    {
        return $businessId > 0 && $businessId === (int) config('officeimpresso.mensalidade_business_id', 0) && $this->funcoes->ligada($businessId, 'bloqueio');
    }

    /**
     * Quem está atrasado, há quantos dias, e o que aconteceria hoje. Não muda nada.
     *
     * @return list<array{contato: int, cliente: string, dias: int, empresa: int|null, situacao: string, bloqueia_em: string|null}>
     *         situacao: bloqueado | vai_bloquear | confianca | bloqueado_a_mao | sem_empresa
     */
    public function lista(int $businessId, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $prazo = (int) $this->funcoes->parametro($businessId, 'dias_para_bloquear');
        $atrasos = $this->vencidas($businessId, $hoje->toDateString())->selectRaw(self::USUARIO.' as usuario, MIN(vencimento) as desde')
            ->groupBy(DB::raw(self::USUARIO))->pluck('desde', 'usuario');
        $abertos = Bloqueio::query()->where('business_id', $businessId)->whereNull('liberado_em')->get()->keyBy('contact_id');
        $confianca = Bloqueio::query()->where('business_id', $businessId)->whereDate('confianca_ate', '>=', $hoje->toDateString())->get()->keyBy('contact_id');
        $saida = [];
        foreach ($atrasos as $contato => $desde) {
            $dias = (int) Carbon::parse($desde)->startOfDay()->diffInDays($hoje);
            $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $contato)->selectRaw('name, supplier_business_name, '.DocumentoDoCliente::sql().' as documento')->first();
            $empresas = $this->empresasDoCnpj((string) ($c->documento ?? ''));
            $empresa = count($empresas) === 1 && $empresas[0] !== $businessId ? $empresas[0] : null;
            $jaBloqueada = $empresa !== null && (bool) DB::table('business')->where('id', $empresa)->value('officeimpresso_bloqueado');
            $saida[] = ['contato' => (int) $contato, 'cliente' => trim((string) (($c->supplier_business_name ?? '') ?: ($c->name ?? ''))), 'dias' => $dias, 'empresa' => $empresa,
                'situacao' => match (true) {
                    $empresa === null => 'sem_empresa',
                    isset($abertos[$contato]) => 'bloqueado',
                    $jaBloqueada => 'bloqueado_a_mao',
                    isset($confianca[$contato]) => 'confianca',
                    default => 'vai_bloquear',
                },
                'bloqueia_em' => $empresa === null || $jaBloqueada ? null
                    : (isset($confianca[$contato]) ? $confianca[$contato]->confianca_ate->copy()->addDay()->toDateString() : Carbon::parse($desde)->addDays($prazo + 1)->toDateString())];
        }

        return $saida;
    }

    /** @return array{bloqueados: int, liberados: int} */
    public function rodar(int $businessId, ?Carbon $hoje = null): array
    {
        $r = ['bloqueados' => 0, 'liberados' => 0];
        if (! $this->vale($businessId)) {
            return $r;
        }
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $prazo = (int) $this->funcoes->parametro($businessId, 'dias_para_bloquear');
        foreach ($this->lista($businessId, $hoje) as $l) {
            if ($l['situacao'] !== 'vai_bloquear' || $l['dias'] <= $prazo) {
                continue;
            }
            DB::transaction(function () use ($businessId, $l, &$r): void {
                $empresa = Business::query()->lockForUpdate()->find($l['empresa']);
                if ($empresa === null || (bool) $empresa->officeimpresso_bloqueado) {
                    return;
                }
                $empresa->officeimpresso_bloqueado = true;
                $empresa->save();
                Bloqueio::create(['business_id' => $businessId, 'empresa_id' => $l['empresa'], 'contact_id' => $l['contato'], 'dias_de_atraso' => $l['dias'], 'bloqueado_em' => now()]);
                $r['bloqueados']++;
            });
        }
        foreach (Bloqueio::query()->where('business_id', $businessId)->whereNull('liberado_em')->pluck('contact_id') as $contato) {
            $r['liberados'] += $this->liberarSePagou($businessId, (int) $contato, $hoje) ? 1 : 0;
        }

        return $r;
    }

    /** Pagou o que passava do prazo: desbloqueia na hora. Fatura vencida há menos que o prazo não segura ninguém. */
    public function liberarSePagou(int $businessId, int $contato, ?Carbon $hoje = null): bool
    {
        $limite = ($hoje ?? Carbon::today())->copy()->subDays((int) $this->funcoes->parametro($businessId, 'dias_para_bloquear'))->toDateString();
        $deve = $this->vencidas($businessId, $limite)->whereRaw(self::USUARIO.' = ?', [$contato])->exists();

        return ! $deve && $this->liberar($businessId, $contato, 'pagamento');
    }

    /** Desbloqueio de confiança: volta a usar por alguns dias; sem pagar até lá, bloqueia de novo. Uma vez por atraso. */
    public function confiar(int $businessId, int $contato, string $por, ?Carbon $hoje = null): string
    {
        if (! $this->vale($businessId)) {
            throw new DomainException('Função desligada nesta empresa: bloqueio por atraso.');
        }
        $aberto = Bloqueio::query()->where('business_id', $businessId)->where('contact_id', $contato)->whereNull('liberado_em')->first();
        if ($aberto === null) {
            throw new DomainException('Este cliente não está bloqueado por atraso.');
        }
        $desde = $this->vencidas($businessId, Carbon::today()->toDateString())->whereRaw(self::USUARIO.' = ?', [$contato])->min('vencimento');
        if ($desde !== null && Bloqueio::query()->where('business_id', $businessId)->where('contact_id', $contato)->whereNotNull('confianca_ate')
            ->where('confianca_ate', '>=', $desde)->exists()) {
            throw new DomainException('Este cliente já teve o desbloqueio de confiança neste atraso.');
        }
        $ate = ($hoje ?? Carbon::today())->copy()->addDays((int) $this->funcoes->parametro($businessId, 'dias_de_confianca'))->toDateString();
        $aberto->update(['confianca_ate' => $ate]);
        $this->liberar($businessId, $contato, $por);

        return $ate;
    }

    /** Bloqueado por engano: volta agora e não bloqueia de novo por 30 dias, tempo de acertar a fatura. */
    public function desfazerEngano(int $businessId, int $contato, string $por, ?Carbon $hoje = null): string
    {
        if (! $this->vale($businessId)) {
            throw new DomainException('Função desligada nesta empresa: bloqueio por atraso.');
        }

        return DB::transaction(function () use ($businessId, $contato, $por, $hoje): string {
            $b = Bloqueio::query()->where('business_id', $businessId)->where('contact_id', $contato)->whereNull('liberado_em')->lockForUpdate()->first()
                ?? throw new DomainException('Este cliente não está bloqueado por atraso.');
            $ate = ($hoje ?? Carbon::today())->copy()->addDays(30)->toDateString();
            $b->update(['confianca_ate' => $ate]);
            $this->liberar($businessId, $contato, mb_substr("engano: {$por}", 0, 60));

            return $ate;
        });
    }

    /** Quem usa o sistema: o cliente do contrato, mesmo quando quem paga a fatura é outro CNPJ. */
    private const USUARIO = 'COALESCE((SELECT s.contact_id FROM rb_subscriptions s WHERE s.id = rb_invoices.subscription_id AND s.business_id = rb_invoices.business_id), rb_invoices.contact_id)';

    private function vencidas(int $businessId, string $antesDe): \Illuminate\Database\Eloquent\Builder
    {
        return Invoice::query()->where('rb_invoices.business_id', $businessId)->foraDeAcordo()->whereIn('status', ['open', 'overdue'])->whereDate('vencimento', '<', $antesDe);
    }

    private function liberar(int $businessId, int $contato, string $por): bool
    {
        return DB::transaction(function () use ($businessId, $contato, $por): bool {
            $b = Bloqueio::query()->where('business_id', $businessId)->where('contact_id', $contato)->whereNull('liberado_em')->lockForUpdate()->first();
            if ($b === null) {
                return false;
            }
            $empresa = Business::query()->lockForUpdate()->find($b->empresa_id);
            if ($empresa !== null) {
                $empresa->officeimpresso_bloqueado = false;
                $empresa->save();
            }
            $b->update(['liberado_em' => now(), 'liberado_por' => $por]);

            return true;
        });
    }

    /** @return list<int> */
    private function empresasDoCnpj(string $cnpj): array
    {
        $n = preg_replace('/\D+/', '', $cnpj) ?? '';
        if (strlen($n) < 11) {
            return [];
        }

        return DB::table('business')->whereNotNull('cnpj')->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', ''), ' ', '') = ?", [$n])
            ->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
