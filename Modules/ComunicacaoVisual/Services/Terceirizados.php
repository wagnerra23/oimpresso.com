<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use App\Transaction;
use App\Utils\TransactionUtil;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\Parceiro;

/**
 * Instalador terceirizado de outra cidade (US-COMVIS-076): só é escalado com os documentos em dia, abre o serviço dele por
 * um link sem preço, manda fotos e assinatura por ali e recebe por serviço feito. O serviço feito
 * vira conta a pagar no Financeiro quando a pessoa manda (despesa do núcleo), e aí a baixa é por lá; sem mandar, "já
 * paguei" é só o registro. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class Terceirizados
{
    public function __construct(private readonly LinksDoCliente $links, private readonly TransactionUtil $transacoes, private readonly MudancaDaInstalacao $mudanca, private readonly FotosDeCampo $fotos) {}

    /** @param array<string, mixed> $d */
    public function gravar(int $businessId, ?int $id, array $d): Parceiro
    {
        if (! empty($d['contato_id'])) {
            DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contato_id'])->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(Parceiro::class, [(int) $d['contato_id']]);
        }
        $docs = [];
        foreach ($d['documentos'] ?? [] as $x) {
            $docs[mb_substr(trim((string) $x['nome']), 0, 60)] = Carbon::parse($x['validade'])->toDateString();
        }
        $p = $id === null ? new Parceiro(['business_id' => $businessId]) : $this->achar($businessId, $id);
        $p->fill(['documentos_json' => $docs] + array_intersect_key($d, array_flip(['contato_id', 'nome', 'cidade', 'telefone', 'valor_servico', 'ativo'])))->save();

        return $p;
    }

    /** @return array{id: int, link: string} */
    public function escalar(int $businessId, int $osId, int $parceiroId, CarbonInterface $inicio, CarbonInterface $fim, string|int|float|null $valor, ?int $userId): array
    {
        if ($fim <= $inicio || $inicio->lt(Carbon::today())) {
            throw new \DomainException('Confira o dia e a hora: o fim vem depois do início e a data não pode ter passado.');
        }

        return DB::transaction(function () use ($businessId, $osId, $parceiroId, $inicio, $fim, $valor, $userId) {
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->lockForUpdate()->first(['id', 'status_etapa', 'numero']) ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$osId]);
            if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
                throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já foi encerrada.");
            }
            $p = Parceiro::query()->where('comvis_parceiros.business_id', $businessId)->whereKey($parceiroId)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Parceiro::class, [$parceiroId]);
            if (! $p->ativo) {
                throw new \DomainException("{$p->nome} está desativado.");
            }
            app(PendenciasDaOs::class)->exigirParaAgendar($businessId, $osId, $inicio, $fim);
            self::exigirQuePossa($businessId, $p, $inicio, $fim);
            $i = Instalacao::create(['business_id' => $businessId, 'os_id' => $osId, 'equipe_user_ids_json' => [], 'data_agendada' => $inicio, 'data_fim' => $fim, 'status' => 'agendada',
                'parceiro_id' => $p->id, 'parceiro_valor' => round((float) ($valor ?? $p->valor_servico), 2)]);
            AgendaInstalacao::anotarMarcada($i, $p->nome);

            return ['id' => (int) $i->id, 'link' => $this->links->gerar($businessId, 'parceiro', (int) $i->id, max(7, (int) now()->diffInDays($fim, true) + 7), $userId)];
        });
    }

    /** Documento em dia no fim do serviço, e a pessoa livre na janela. @throws \DomainException */
    private static function exigirQuePossa(int $businessId, Parceiro $p, CarbonInterface $inicio, CarbonInterface $fim, ?int $ignorar = null): void
    {
        $dia = Carbon::instance($fim->toDateTime())->toDateString();
        foreach ($p->documentos_json ?? [] as $doc => $validade) {
            if ($validade < $dia) {
                $em = Carbon::parse($validade);
                throw new \DomainException("O documento \"{$doc}\" de {$p->nome} ".($em->lt(Carbon::today()) ? 'venceu' : 'vence').' em '.$em->format('d/m/Y').': renove antes de escalar.');
            }
        }
        if (($p->documentos_json ?? []) === []) {
            throw new \DomainException("{$p->nome} não tem documento cadastrado.");
        }
        if (DB::table('cv_instalacoes')->where('business_id', $businessId)->where('parceiro_id', $p->id)->whereNull('deleted_at')->when($ignorar !== null, fn ($q) => $q->where('id', '!=', $ignorar))
            ->whereIn('status', AgendaInstalacao::OCUPAM)->where('data_agendada', '<', $fim)->where('data_fim', '>', $inicio)->exists()) {
            throw new \DomainException("{$p->nome} já tem outro serviço neste horário.");
        }
    }

    /** Outro dia para o mesmo serviço, com as mesmas conferências de quando foi escalado. O link que ele já tem continua valendo. */
    public function mudarDia(int $businessId, int $instalacaoId, CarbonInterface $inicio, CarbonInterface $fim, string $motivo, ?int $userId): Instalacao
    {
        return DB::transaction(function () use ($businessId, $instalacaoId, $inicio, $fim, $motivo, $userId) {
            $i = $this->instalacao($businessId, $instalacaoId);
            $p = Parceiro::query()->where('comvis_parceiros.business_id', $businessId)->whereKey($i->parceiro_id)->lockForUpdate()->firstOrFail();
            self::exigirQuePossa($businessId, $p, $inicio, $fim, $instalacaoId);
            $i = $this->mudanca->remarcar($businessId, $instalacaoId, $inicio, $fim, $motivo, 'grafica', $userId);
            $this->links->estender($businessId, 'parceiro', $instalacaoId, Carbon::instance($fim->toDateTime())->addDays(7));

            return $i;
        });
    }

    /** Ele não vai mais: a instalação sai da agenda, com o motivo na OS, e o link dele para de abrir. Avisar é da pessoa. */
    public function desmarcar(int $businessId, int $instalacaoId, string $motivo, ?int $userId): Instalacao
    {
        return DB::transaction(function () use ($businessId, $instalacaoId, $motivo, $userId) {
            $this->instalacao($businessId, $instalacaoId);
            $i = $this->mudanca->cancelar($businessId, $instalacaoId, $motivo, 'grafica', $userId);
            $this->links->fechar($businessId, 'parceiro', $instalacaoId);

            return $i;
        });
    }

    /** Serviço sem preço nenhum. @return array<string, mixed> */
    public function servico(int $businessId, int $instalacaoId): array
    {
        $c = app(ComprovanteInstalacao::class);
        $i = $this->instalacao($businessId, $instalacaoId);

        return ['cabecalho' => array_intersect_key($c->cabecalho($businessId, $instalacaoId), array_flip(['os_numero', 'cliente', 'telefone', 'endereco', 'inicio', 'fim', 'status'])), 'observacoes' => $i->observacoes,
            'itens' => DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $i->os_id)->orderBy('ordem')->get(['descricao', 'largura_m', 'altura_m', 'quantidade'])
                ->map(fn ($x) => ['descricao' => $x->descricao, 'largura_m' => (float) $x->largura_m, 'altura_m' => (float) $x->altura_m, 'quantidade' => (int) $x->quantidade])->all(),
            'comprovante' => $c->estado($businessId, $instalacaoId)];
    }

    /** Feitos e ainda não pagos, por terceirizado. @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        $servicos = DB::table('cv_instalacoes as i')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'i.os_id', $businessId))->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'i.parceiro_transacao_id')->on('t.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('i.business_id', $businessId)->whereNotNull('i.parceiro_id')->whereNull('i.deleted_at')->where(fn ($q) => $q->whereNull('t.id')->orWhere('t.payment_status', '!=', 'paid'))
            ->where('i.status', '!=', 'cancelada')->whereNull('i.parceiro_pago_em')->orderBy('i.data_agendada')->get(['i.id', 'i.parceiro_id', 'i.parceiro_valor', 'i.status', 'i.data_agendada', 'i.data_fim', 'i.ida', 'o.numero', 'c.name as cliente', 't.id as despesa_id'])->groupBy('parceiro_id');

        $parceiros = Parceiro::query()->where('comvis_parceiros.business_id', $businessId)->orderByDesc('ativo')->orderBy('nome')->get();
        // O arquivo mais novo de cada documento, achado pelo nome dele.
        $arquivos = collect($this->fotos->listar($businessId, 'parceiro', $parceiros->pluck('id')->map(fn ($i) => (int) $i)->all()))->keyBy(fn ($f) => $f['dono_id'].':'.$f['legenda']);

        return $parceiros->map(function (Parceiro $p) use ($servicos, $arquivos) {
            $s = $servicos->get($p->id, collect());
            $feitos = $s->where('status', 'concluida');
            $centavos = (int) $feitos->sum(fn ($x) => (int) round((float) $x->parceiro_valor * 100));

            return ['id' => (int) $p->id, 'contato_id' => $p->contato_id, 'nome' => $p->nome, 'cidade' => $p->cidade, 'telefone' => $p->telefone, 'valor_servico' => (string) $p->valor_servico, 'ativo' => $p->ativo,
                'documentos' => collect($p->documentos_json ?? [])->map(fn ($v, $n) => ['nome' => (string) $n, 'validade' => $v, 'vencido' => $v < Carbon::today()->toDateString(), 'arquivo' => $arquivos[$p->id.':'.$n]['url'] ?? null])->values()->all(), 'a_pagar' => sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100),
                'servicos' => $s->map(fn ($x) => ['id' => (int) $x->id, 'os' => $x->numero, 'cliente' => $x->cliente, 'dia' => Carbon::parse($x->data_agendada)->toIso8601String(), 'fim' => $x->data_fim === null ? null : Carbon::parse($x->data_fim)->toIso8601String(), 'status' => $x->status, 'valor' => (string) $x->parceiro_valor, 'no_financeiro' => $x->despesa_id !== null])->values()->all()];
        })->all();
    }

    public function pago(int $businessId, int $instalacaoId): Instalacao
    {
        $i = $this->instalacao($businessId, $instalacaoId);
        if ($i->status !== 'concluida' || $i->parceiro_pago_em !== null) {
            throw new \DomainException($i->parceiro_pago_em !== null ? 'Este serviço já está marcado como pago.' : 'O serviço ainda não foi concluído.');
        }
        if ($this->despesa($businessId, $i) !== null) {
            throw new \DomainException('Este serviço está no Financeiro: dê a baixa por lá.');
        }
        $i->forceFill(['parceiro_pago_em' => now()])->save();

        return $i;
    }

    /** O serviço feito vira conta a pagar no Financeiro, uma vez só. Despesa apagada por lá pode ser mandada de novo. */
    public function mandarAoFinanceiro(int $businessId, int $instalacaoId, ?int $localId, int $userId): Transaction
    {
        return DB::transaction(function () use ($businessId, $instalacaoId, $localId, $userId) {
            $i = Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereNotNull('parceiro_id')->whereKey($instalacaoId)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$instalacaoId]);
            if ($i->status !== 'concluida') {
                throw new \DomainException('O serviço ainda não foi concluído.');
            }
            if ($i->parceiro_pago_em !== null) {
                throw new \DomainException('Este serviço já está marcado como pago.');
            }
            if ($this->despesa($businessId, $i) !== null) {
                throw new \DomainException('Este serviço já está no Financeiro.');
            }
            if ((float) $i->parceiro_valor <= 0) {
                throw new \DomainException('Este serviço está sem valor combinado.');
            }
            $locais = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')->pluck('id')->map(fn ($l) => (int) $l)->all();
            $local = $localId ?? $i->filial_id ?? (count($locais) === 1 ? $locais[0] : null);
            if ($local === null || ! in_array((int) $local, $locais, true)) {
                throw new \DomainException('Escolha qual unidade paga este serviço.');
            }
            $p = $this->achar($businessId, (int) $i->parceiro_id);
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $i->os_id)->value('numero');
            $t = $this->transacoes->createExpense(new Request(['transaction_date' => now()->format('Y-m-d H:i:s'), 'location_id' => (int) $local, 'final_total' => (string) $i->parceiro_valor, 'contact_id' => $p->contato_id,
                'additional_notes' => "Instalação da ".NumeroDaOs::com($os)." feita por {$p->nome}"]), $businessId, $userId, false);
            $i->forceFill(['parceiro_transacao_id' => $t->id])->save();

            return $t;
        });
    }

    private function despesa(int $businessId, Instalacao $i): ?Transaction
    {
        return $i->parceiro_transacao_id === null ? null : Transaction::query()->where('business_id', $businessId)->where('type', 'expense')->whereKey($i->parceiro_transacao_id)->first();
    }

    public function instalacao(int $businessId, int $id): Instalacao
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lida pela página pública; o business_id é sempre filtrado.
        return Instalacao::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('business_id', $businessId)->whereNotNull('parceiro_id')->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(Instalacao::class, [$id]);
    }

    private function achar(int $businessId, int $id): Parceiro
    {
        return Parceiro::query()->where('comvis_parceiros.business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(Parceiro::class, [$id]);
    }
}
