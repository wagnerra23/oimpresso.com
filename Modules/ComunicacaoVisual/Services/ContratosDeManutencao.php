<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Rh\CalendarioDaEmpresa;
use App\Support\FeriadosNacionais;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Chamado;
use Modules\ComunicacaoVisual\Entities\ContratoDeManutencao;
use Modules\ComunicacaoVisual\Entities\LinkDoCliente;
use Modules\ComunicacaoVisual\Entities\MedicaoDoContrato;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Contrato de manutenção (US-COMVIS-070): gera a visita de cada período, tem preço por serviço com vigência, e fecha o mês
 * numa medição que o cliente confere antes de faturar. A visita que o contrato gera sem preço na tabela, e o serviço de
 * valor zero, entram como inclusos; a linha marcada como mensal entra uma vez por mês, com ou sem chamado. Reajuste é uma
 * linha nova com a data em que passa a valer.
 *
 * REGRA MESTRE de valor: a medição soma em centavos o preço que valia no dia em que o serviço foi resolvido; o que é
 * garantia não entra. Faturar cria o orçamento pela calculadora e confere que os dois totais batem. Tier 0 (ADR 0093).
 */
final class ContratosDeManutencao
{
    /** A visita aparece na lista com esta antecedência. */
    public const DIAS_ANTES = 7;

    public function __construct(private readonly OrcamentoAvulso $orcamento, private readonly LinksDoCliente $links) {}

    /** @param array<string, mixed> $d */
    public function gravar(int $businessId, ?int $id, array $d, ?int $userId): ContratoDeManutencao
    {
        DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contato_id'])->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(ContratoDeManutencao::class, [(int) $d['contato_id']]);
        $c = $id === null ? new ContratoDeManutencao(['business_id' => $businessId, 'user_id' => $userId]) : $this->achar($businessId, $id);
        $meses = (int) ($d['a_cada_meses'] ?? 0) ?: null;
        $precos = [];
        foreach ($d['precos'] ?? [] as $p) {
            $mensal = (bool) ($p['mensal'] ?? false);
            if (trim((string) $p['servico']) === '' || (float) $p['valor'] < 0 || ($mensal && (float) $p['valor'] <= 0)) {
                throw new \DomainException($mensal ? 'O que é cobrado todo mês precisa de nome e valor.' : 'Cada serviço do contrato precisa de nome e valor. Zero quer dizer incluso.');
            }
            $precos[] = ['servico' => mb_substr(trim((string) $p['servico']), 0, 120), 'valor' => number_format((float) $p['valor'], 2, '.', ''), 'vale_de' => $p['vale_de'] ?? null, 'vale_ate' => $p['vale_ate'] ?? null] + ($mensal ? ['mensal' => true] : []);
        }
        $proxima = $meses === null ? null : ($c->proxima_visita?->toDateString() ?? Carbon::parse($d['inicio'])->toDateString());
        $c->fill(['contato_id' => (int) $d['contato_id'], 'nome' => trim((string) $d['nome']), 'inicio' => $d['inicio'], 'fim' => $d['fim'] ?? null, 'a_cada_meses' => $meses, 'proxima_visita' => $proxima,
            'prazo_horas' => (int) ($d['prazo_horas'] ?? 0) ?: null, 'precos_json' => $precos, 'ativo' => (bool) ($d['ativo'] ?? true)])->save();

        return $c;
    }

    public function vigente(int $businessId, int $contatoId): ?ContratoDeManutencao
    {
        $hoje = Carbon::today()->toDateString();

        return ContratoDeManutencao::query()->where('comvis_contratos.business_id', $businessId)->where('contato_id', $contatoId)->where('ativo', true)->where('inicio', '<=', $hoje)
            ->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $hoje))->orderByDesc('id')->first();
    }

    /** Preço do serviço no dia, pela tabela do contrato; o mais novo vence. */
    public function preco(int $businessId, int $contratoId, string $servico, CarbonInterface $dia): ?string
    {
        $d = $dia->toDateString();
        $serve = array_filter($this->achar($businessId, $contratoId)->precos_json ?? [], fn (array $p) => empty($p['mensal']) && mb_strtolower($p['servico']) === mb_strtolower($servico) && ($p['vale_de'] ?? $d) <= $d && ($p['vale_ate'] ?? $d) >= $d);

        return $serve === [] ? null : end($serve)['valor'];
    }

    /** Abre o chamado da visita de cada período que está para chegar. Rodar de novo não repete. */
    public function gerarVisitas(int $businessId): int
    {
        $feitas = 0;
        $limite = Carbon::today()->addDays(self::DIAS_ANTES);
        foreach (ContratoDeManutencao::query()->where('comvis_contratos.business_id', $businessId)->where('ativo', true)->whereNotNull('a_cada_meses')->where('proxima_visita', '<=', $limite->toDateString())->pluck('id') as $id) {
            $feitas += DB::transaction(function () use ($businessId, $id, $limite) {
                $c = $this->achar($businessId, (int) $id, true);
                $n = 0;
                while ($c->ativo && $c->a_cada_meses !== null && $c->proxima_visita !== null && $c->proxima_visita->lte($limite) && ($c->fim === null || $c->proxima_visita->lte($c->fim))) {
                    $dia = $c->proxima_visita->copy();
                    $c->forceFill(['proxima_visita' => $dia->copy()->addMonthsNoOverflow((int) $c->a_cada_meses)]);
                    if ($dia->lt(Carbon::today()->subMonthsNoOverflow((int) $c->a_cada_meses))) {
                        continue; // contrato antigo cadastrado agora: não cria visita de meses que já passaram
                    }
                    Chamado::create(['business_id' => $businessId, 'contato_id' => $c->contato_id, 'contrato_id' => $c->id, 'origem' => 'contrato', 'situacao' => 'aberto',
                        'descricao' => "Visita do contrato {$c->nome}, ".$dia->format('m/Y'), 'servico' => 'Visita preventiva', 'prazo_em' => self::prazoDaVisita($c, $dia)]);
                    $n++;
                }
                $c->save();

                return $n;
            });
        }

        return $feitas;
    }

    /**
     * O prazo é o dia da visita, ou o próximo dia de trabalho quando ele cai em folga ou feriado do cadastro. Contrato cadastrado depois desse dia não nasce atrasado: a visita do período corrente ganha
     * uma semana a contar de hoje, sem passar da véspera da próxima.
     */
    private static function prazoDaVisita(ContratoDeManutencao $c, Carbon $dia): Carbon
    {
        if ($c->created_at === null || $dia->toDateString() >= $c->created_at->toDateString() || $dia->gte(Carbon::today())) {
            return self::diaDeTrabalho($c, $dia)->endOfDay();
        }
        $vespera = $dia->copy()->addMonthsNoOverflow((int) $c->a_cada_meses)->subDay();

        return Carbon::today()->addDays(self::DIAS_ANTES)->min($vespera)->max(Carbon::today())->endOfDay();
    }

    private static function diaDeTrabalho(ContratoDeManutencao $c, Carbon $dia): Carbon
    {
        $calendario = app()->bound(CalendarioDaEmpresa::class) ? app(CalendarioDaEmpresa::class) : null;
        $folgas = $calendario?->expediente((int) $c->business_id)['folgas'] ?? [];
        $folgas = $folgas === [] || count($folgas) >= 7 ? [0, 6] : $folgas;
        $feriados = $calendario?->diasNaoUteis((int) $c->business_id, null, $dia, $dia->copy()->addDays(20)) ?? [];
        for ($d = $dia->copy(), $n = 0; $n < 20 && (in_array($d->dayOfWeek, $folgas, true) || in_array($d->toDateString(), $feriados, true) || FeriadosNacionais::cai($d)); $n++) {
            $d->addDay();
        }

        return $d;
    }

    /** Os serviços que o contrato vigente de cada cliente tem hoje na tabela, sem valor: a pessoa escolhe em vez de digitar. @return array<int, list<string>> */
    public function servicosPorCliente(int $businessId): array
    {
        $hoje = Carbon::today()->toDateString();

        return ContratoDeManutencao::query()->where('comvis_contratos.business_id', $businessId)->where('ativo', true)->where('inicio', '<=', $hoje)->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $hoje))
            ->orderBy('id')->get()->keyBy('contato_id') // o mais novo vence, como em vigente()
            ->map(fn (ContratoDeManutencao $c) => array_values(array_unique(array_column(array_filter(self::deHoje($c, $hoje), fn (array $p) => empty($p['mensal'])), 'servico'))))->filter()->all();
    }

    /** @return list<array<string, mixed>> linhas da tabela que valem no dia */
    private static function deHoje(ContratoDeManutencao $c, string $dia): array
    {
        return array_values(array_filter($c->precos_json ?? [], fn (array $p) => ($p['vale_de'] ?? $dia) <= $dia && ($p['vale_ate'] ?? $dia) >= $dia));
    }

    /** O que o contrato cobra por mês hoje, somado em centavos; a linha mais nova de cada serviço vence, como na medição. */
    private static function porMes(ContratoDeManutencao $c): string
    {
        $linhas = [];
        foreach (self::deHoje($c, Carbon::today()->toDateString()) as $p) {
            empty($p['mensal']) || $linhas[mb_strtolower($p['servico'])] = ['valor' => $p['valor']];
        }

        return self::somar(array_values($linhas));
    }

    /** Fecha o mês: junta o que é cobrado todo mês e os serviços resolvidos e ainda não medidos. */
    public function medir(int $businessId, int $contratoId, string $mes, ?int $userId): MedicaoDoContrato
    {
        $de = Carbon::createFromFormat('!Y-m', $mes);

        return DB::transaction(function () use ($businessId, $contratoId, $mes, $de, $userId) {
            $c = $this->achar($businessId, $contratoId, true);
            if ($de->gt(Carbon::today())) {
                throw new \DomainException('Este mês ainda não começou.');
            }
            $itens = $this->mensais($businessId, $c, $mes, $de);
            $chamados = Chamado::query()->where('comvis_chamados.business_id', $businessId)->where('contrato_id', $contratoId)->where('situacao', 'resolvido')->where('em_garantia', false)
                ->whereNull('medicao_id')->whereNull('orcamento_id')->where('resolvido_em', '>=', $de)->where('resolvido_em', '<', $de->copy()->addMonth())->orderBy('id')->lockForUpdate()->get();
            if ($chamados->isEmpty() && $itens === []) {
                throw new \DomainException('Nenhum serviço resolvido neste mês para medir.');
            }
            foreach ($chamados as $k) {
                $preco = $k->servico === null ? null : $this->preco($businessId, $contratoId, $k->servico, $k->resolvido_em);
                if ($preco === null && $k->origem === 'contrato') {
                    $preco = '0.00'; // a visita que o contrato gera é parte dele, a não ser que a tabela diga um preço
                }
                if ($preco === null) {
                    throw new \DomainException("O chamado {$k->id} (".($k->servico ?? $k->descricao).') não tem preço na tabela do contrato.');
                }
                $itens[] = ['chamado_id' => (int) $k->id, 'dia' => $k->resolvido_em->toDateString(), 'servico' => $k->servico, 'feito' => $k->solucao, 'valor' => $preco];
            }
            $m = MedicaoDoContrato::create(['business_id' => $businessId, 'contrato_id' => $contratoId, 'mes' => $mes, 'itens_json' => $itens, 'situacao' => 'aberta', 'user_id' => $userId,
                'total' => self::somar($itens)]);
            Chamado::query()->where('comvis_chamados.business_id', $businessId)->whereIn('id', $chamados->pluck('id'))->update(['medicao_id' => $m->id]);

            return $m;
        });
    }

    /**
     * O que a tabela cobra todo mês, ao preço que vale no fim do mês. Cada linha entra uma vez só: a medição contestada não
     * conta, porque ela volta para ser medida de novo.
     *
     * @return list<array{chamado_id: null, dia: string, servico: string, feito: string, valor: string, mensal: true}>
     */
    private function mensais(int $businessId, ContratoDeManutencao $c, string $mes, Carbon $de): array
    {
        $fim = $de->copy()->endOfMonth()->toDateString();
        if ($c->inicio->toDateString() > $fim || ($c->fim !== null && $c->fim->toDateString() < $de->toDateString())) {
            return [];
        }
        $ja = [];
        foreach (MedicaoDoContrato::query()->where('comvis_medicoes.business_id', $businessId)->where('contrato_id', $c->id)->where('mes', $mes)->where('situacao', '!=', 'contestada')->get() as $m) {
            foreach ($m->itens_json ?? [] as $i) {
                if (! empty($i['mensal'])) {
                    $ja[mb_strtolower($i['servico'])] = true;
                }
            }
        }
        $linhas = [];
        foreach ($c->precos_json ?? [] as $p) {
            $chave = mb_strtolower($p['servico']);
            if (! empty($p['mensal']) && ! isset($ja[$chave]) && ($p['vale_de'] ?? $fim) <= $fim && ($p['vale_ate'] ?? $fim) >= $fim) {
                $linhas[$chave] = ['chamado_id' => null, 'dia' => $fim, 'servico' => $p['servico'], 'feito' => 'Cobrança do mês', 'valor' => $p['valor'], 'mensal' => true];
            }
        }

        return array_values($linhas);
    }

    /** O cliente confere pelo link. Contestada, os serviços voltam para corrigir e medir de novo. */
    public function conferir(LinkDoCliente $link, bool $certo, string $nome, ?string $observacao, ?string $ip): void
    {
        DB::transaction(function () use ($link, $certo, $nome, $observacao, $ip) {
            $m = $this->medicao((int) $link->business_id, (int) $link->ref_id, true);
            if ($m->situacao !== 'aberta') {
                throw new \DomainException('Esta lista já foi respondida.');
            }
            if (! $certo && trim((string) $observacao) === '') {
                throw new \DomainException('Conte o que está diferente.');
            }
            $m->forceFill(['situacao' => $certo ? 'conferida' : 'contestada', 'conferido_por' => mb_substr(trim($nome), 0, 120), 'conferido_em' => now(), 'observacao' => trim((string) $observacao) !== '' ? mb_substr(trim((string) $observacao), 0, 500) : null])->save();
            if (! $certo) {
                // SUPERADMIN: withoutGlobalScopes pois a página é pública; o business_id vem do token.
                Chamado::query()->withoutGlobalScopes()->where('business_id', $link->business_id)->where('medicao_id', $m->id)->update(['medicao_id' => null]);
            }
            $this->links->responder($link, $nome, $ip);
        });
    }

    public function faturar(int $businessId, int $medicaoId): Orcamento
    {
        return DB::transaction(function () use ($businessId, $medicaoId) {
            $m = $this->medicao($businessId, $medicaoId, true);
            if ($m->orcamento_id !== null) {
                return Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($m->orcamento_id)->firstOrFail();
            }
            if ($m->situacao !== 'conferida') {
                throw new \DomainException('O cliente ainda não conferiu os serviços do mês.');
            }
            $c = $this->achar($businessId, (int) $m->contrato_id);
            $cobrados = array_values(array_filter($m->itens_json ?? [], fn (array $i) => (float) $i['valor'] > 0));
            if ($cobrados === []) {
                throw new \DomainException('Tudo deste mês está incluso no contrato: não há o que cobrar.');
            }
            $orc = $this->orcamento->criar($businessId, (int) $c->contato_id, array_map(fn ($i) => OrcamentoAvulso::servico($i['servico'].', '.Carbon::parse($i['dia'])->format('d/m'), $i['valor']), $cobrados),
                "Contrato {$c->nome}, serviços de {$m->mes}, conferidos por {$m->conferido_por}.");
            if (number_format((float) $orc->total, 2, '.', '') !== number_format((float) $m->total, 2, '.', '')) {
                throw new \DomainException('O total do orçamento não bateu com o conferido pelo cliente: nada foi gravado.');
            }
            $m->forceFill(['orcamento_id' => $orc->id, 'situacao' => 'faturada'])->save();

            return $orc;
        });
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        $contratos = ContratoDeManutencao::query()->where('comvis_contratos.business_id', $businessId)->orderByDesc('ativo')->orderBy('nome')->get();
        $nomes = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $contratos->pluck('contato_id'))->pluck('name', 'id');
        $chamados = DB::table('comvis_chamados')->where('business_id', $businessId)->whereNotNull('contrato_id')->where('situacao', '!=', 'cancelado')->get(['contrato_id', 'prazo_em', 'resolvido_em'])->groupBy('contrato_id');
        $medicoes = MedicaoDoContrato::query()->where('comvis_medicoes.business_id', $businessId)->orderByDesc('id')->limit(300)->get()->groupBy('contrato_id');

        return $contratos->map(function (ContratoDeManutencao $c) use ($nomes, $chamados, $medicoes) {
            $k = $chamados->get($c->id, collect());

            return ['id' => (int) $c->id, 'contato_id' => (int) $c->contato_id, 'cliente' => $nomes[$c->contato_id] ?? null, 'nome' => $c->nome, 'inicio' => $c->inicio->toDateString(), 'fim' => $c->fim?->toDateString(),
                'a_cada_meses' => $c->a_cada_meses, 'proxima_visita' => $c->proxima_visita?->toDateString(), 'prazo_horas' => $c->prazo_horas, 'precos' => $c->precos_json ?? [], 'por_mes' => self::porMes($c), 'ativo' => $c->ativo,
                'chamados' => $k->count(), 'estourados' => $k->filter(fn ($x) => $x->prazo_em !== null && Carbon::parse($x->prazo_em)->lt($x->resolvido_em === null ? now() : Carbon::parse($x->resolvido_em)))->count(),
                'medicoes' => $medicoes->get($c->id, collect())->map(fn (MedicaoDoContrato $m) => ['id' => (int) $m->id, 'mes' => $m->mes, 'total' => (string) $m->total, 'situacao' => $m->situacao, 'conferido_por' => $m->conferido_por,
                    'observacao' => $m->observacao, 'itens' => $m->itens_json ?? [], 'orcamento_id' => $m->orcamento_id])->values()->all()];
        })->values()->all();
    }

    public function medicao(int $businessId, int $id, bool $travar = false): MedicaoDoContrato
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lida pela página pública; o business_id é sempre filtrado.
        $q = MedicaoDoContrato::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereKey($id);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(MedicaoDoContrato::class, [$id]);
    }

    private function achar(int $businessId, int $id, bool $travar = false): ContratoDeManutencao
    {
        $q = ContratoDeManutencao::query()->where('comvis_contratos.business_id', $businessId)->whereKey($id);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(ContratoDeManutencao::class, [$id]);
    }

    /** @param list<array{valor: string}> $itens */
    private static function somar(array $itens): string
    {
        $c = array_sum(array_map(fn ($i) => (int) round((float) $i['valor'] * 100), $itens));

        return sprintf('%d.%02d', intdiv($c, 100), $c % 100);
    }
}
