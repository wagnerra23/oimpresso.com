<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Campanha;
use Modules\ComunicacaoVisual\Entities\LinkDoCliente;
use Modules\ComunicacaoVisual\Entities\LocalDoCliente;
use Modules\ComunicacaoVisual\Entities\LojaDaCampanha;
use Modules\ComunicacaoVisual\Entities\Visita;
use Modules\ComunicacaoVisual\Entities\VisitaMedida;

/**
 * Uma campanha, muitas lojas (US-COMVIS-073). Cada loja tem os itens e as medidas dela e, ao ser liberada, vira um
 * orçamento aprovado e uma OS só dela: produção, instalação, volumes, notas e fotos seguem o caminho de sempre.
 *
 *  - tudo que age em várias lojas devolve o que foi e o que não foi, com o motivo: uma loja com problema não trava as outras
 *  - com loja piloto, as demais só são liberadas depois de ela ser aprovada
 *  - trocar a arte ou cancelar só pega a loja que ainda não imprimiu (OS na etapa arte, ou sem OS)
 *
 * REGRA MESTRE de valor: o preço sai do OrcamentoCalculator (OrcamentoAvulso). Tier 0 (ADR 0093).
 */
final class CampanhaEmRede
{
    public function __construct(
        private readonly OrcamentoAvulso $orcamento,
        private readonly OrcamentoViraOs $aprovar,
        private readonly CancelarOs $cancelarOs,
        private readonly AgendaInstalacao $agenda,
        private readonly VisitaTecnica $visitas,
        private readonly LinksDoCliente $links,
    ) {}

    /** @param array{contato_id: int, nome: string, prazo?: ?string, modelos?: array<string, list<array<string, mixed>>>|null} $d */
    public function gravar(int $businessId, ?int $id, array $d, ?int $userId): Campanha
    {
        DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contato_id'])->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(Campanha::class, [(int) $d['contato_id']]);
        $modelos = [];
        foreach ($d['modelos'] ?? [] as $nome => $itens) {
            $modelos[mb_substr(trim((string) $nome), 0, 40)] = $this->itens($businessId, $itens);
        }
        $c = $id === null ? new Campanha(['business_id' => $businessId, 'user_id' => $userId]) : $this->achar($businessId, $id);
        $c->fill(['contato_id' => (int) $d['contato_id'], 'nome' => mb_substr(trim($d['nome']), 0, 120), 'prazo' => $d['prazo'] ?? null] + (array_key_exists('modelos', $d) ? ['modelos_json' => $modelos] : []))->save();

        return $c;
    }

    /**
     * Grava as lojas conferidas. Loja que já está na campanha tem os itens trocados enquanto não foi liberada.
     *
     * @param  list<array<string, mixed>>  $lojas  saída de PlanilhaDaRede::conferir
     * @return array{novas: int, mudadas: int, ignoradas: list<string>}
     */
    public function incluirLojas(int $businessId, int $campanhaId, array $lojas, ?int $userId): array
    {
        return DB::transaction(function () use ($businessId, $campanhaId, $lojas, $userId) {
            $c = $this->achar($businessId, $campanhaId, true);
            $r = ['novas' => 0, 'mudadas' => 0, 'ignoradas' => []];
            foreach ($lojas as $l) {
                $itens = $this->itens($businessId, $l['itens'] ?? []);
                $local = LocalDoCliente::query()->where('comvis_locais.business_id', $businessId)->where('contato_id', $c->contato_id)
                    ->when(! empty($l['codigo']), fn ($q) => $q->where('codigo', $l['codigo']), fn ($q) => $q->where('nome', $l['nome']))->first() ?? new LocalDoCliente(['business_id' => $businessId, 'contato_id' => $c->contato_id, 'user_id' => $userId]);
                $local->fill(array_filter(array_intersect_key($l, array_flip(['codigo', 'nome', 'endereco', 'cidade', 'uf', 'regiao', 'modelo', 'responsavel', 'telefone'])), fn ($v) => $v !== null && $v !== ''))->save();
                $loja = LojaDaCampanha::query()->where('comvis_campanha_lojas.business_id', $businessId)->where('campanha_id', $c->id)->where('local_id', $local->id)->first();
                if ($loja === null) {
                    LojaDaCampanha::create(['business_id' => $businessId, 'campanha_id' => $c->id, 'local_id' => $local->id, 'itens_json' => $itens, 'situacao' => 'aberta']);
                    $r['novas']++;
                } elseif ($loja->situacao === 'aberta') {
                    $loja->fill(['itens_json' => $itens])->save();
                    $r['mudadas']++;
                } else {
                    $r['ignoradas'][] = $local->nome;
                }
            }

            return $r;
        });
    }

    /**
     * Uma loja digitada. Sem itens, vale o modelo escolhido; sem os dois, ela entra para medir depois.
     *
     * @param  array<string, mixed>  $d
     * @return array{novas: int, mudadas: int, ignoradas: list<string>}
     */
    public function novaLoja(int $businessId, int $campanhaId, array $d, ?int $userId): array
    {
        return DB::transaction(function () use ($businessId, $campanhaId, $d, $userId) {
            $c = $this->achar($businessId, $campanhaId, true);
            $d = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d);
            $repetida = DB::table('comvis_campanha_lojas as l')->join('comvis_locais as o', fn ($j) => $j->on('o.id', '=', 'l.local_id')->on('o.business_id', '=', 'l.business_id'))->where('l.business_id', $businessId)->where('l.campanha_id', $c->id)
                ->when(! empty($d['codigo']), fn ($q) => $q->where('o.codigo', $d['codigo']), fn ($q) => $q->where('o.nome', $d['nome']))->value('o.nome');
            if ($repetida !== null) {
                throw new \DomainException("A loja {$repetida} já está nesta campanha.");
            }
            if (($d['itens'] ?? []) === [] && ! empty($d['modelo'])) {
                $d['itens'] = ($c->modelos_json ?? [])[$d['modelo']] ?? throw new \DomainException("O modelo \"{$d['modelo']}\" não existe nesta campanha.");
            }

            return $this->incluirLojas($businessId, $campanhaId, [$d], $userId);
        });
    }

    /** @param array{itens?: list<array<string, mixed>>, problema?: ?string, loja_instala?: bool} $d */
    public function mudarLoja(int $businessId, int $lojaId, array $d): LojaDaCampanha
    {
        $l = $this->loja($businessId, $lojaId);
        if (array_key_exists('itens', $d)) {
            if ($l->situacao !== 'aberta') {
                throw new \DomainException('Esta loja já foi liberada: mude pelo pedido da OS dela.');
            }
            $l->itens_json = $this->itens($businessId, $d['itens']);
        }
        if (array_key_exists('problema', $d)) {
            $l->problema = trim((string) $d['problema']) !== '' ? mb_substr(trim((string) $d['problema']), 0, 500) : null;
        }
        if (array_key_exists('loja_instala', $d)) {
            $l->loja_instala = (bool) $d['loja_instala'];
        }
        $l->save();

        return $l;
    }

    /** Os itens que toda loja deste modelo recebe quando a planilha só diz o modelo. @param list<array<string, mixed>> $itens */
    public function modelo(int $businessId, int $campanhaId, string $nome, array $itens): Campanha
    {
        $c = $this->achar($businessId, $campanhaId);
        $c->forceFill(['modelos_json' => [mb_substr(trim($nome), 0, 40) => $this->itens($businessId, $itens)] + ($c->modelos_json ?? [])])->save();

        return $c;
    }

    public function piloto(int $businessId, int $campanhaId, int $lojaId): Campanha
    {
        $c = $this->achar($businessId, $campanhaId);
        $l = $this->loja($businessId, $lojaId);
        if ((int) $l->campanha_id !== (int) $c->id || $l->situacao === 'cancelada') {
            throw new \DomainException('Escolha uma loja desta campanha.');
        }
        $c->forceFill(['piloto_id' => $l->id, 'piloto_aprovado_em' => null, 'piloto_aprovado_por' => null])->save();

        return $c;
    }

    public function aprovarPiloto(int $businessId, int $campanhaId, string $quem): Campanha
    {
        $c = $this->achar($businessId, $campanhaId);
        if ($c->piloto_id === null || $this->loja($businessId, (int) $c->piloto_id)->os_id === null) {
            throw new \DomainException('Libere a loja piloto antes de aprovar.');
        }
        if (trim($quem) === '') {
            throw new \DomainException('Diga quem aprovou a loja piloto.');
        }
        $c->forceFill(['piloto_aprovado_em' => now(), 'piloto_aprovado_por' => mb_substr(trim($quem), 0, 120)])->save();

        return $c;
    }

    /** Cada loja vira orçamento e OS. @param list<int> $lojaIds @return array{feitas: list<int>, recusadas: list<array{id: int, loja: string, motivo: string}>} */
    public function liberar(int $businessId, int $campanhaId, array $lojaIds, ?int $userId): array
    {
        $c = $this->achar($businessId, $campanhaId);

        return $this->emCada($businessId, $c, $lojaIds, function (LojaDaCampanha $l, LocalDoCliente $local) use ($businessId, $c, $userId) {
            if ($l->situacao !== 'aberta') {
                throw new \DomainException('Já foi liberada ou cancelada.');
            }
            if ($c->piloto_id !== null && $c->piloto_aprovado_em === null && (int) $c->piloto_id !== (int) $l->id) {
                throw new \DomainException('Espera a aprovação da loja piloto.');
            }
            if ($l->problema !== null) {
                throw new \DomainException('Tem problema aberto: '.$l->problema);
            }
            if (($l->itens_json ?? []) === []) {
                throw new \DomainException('Está sem item.');
            }
            $itens = array_map(function (array $i) use ($businessId) {
                $preco = DB::table('comvis_materiais')->where('business_id', $businessId)->where('id', $i['material_id'])->whereNull('deleted_at')->value('preco_venda_m2');

                return (float) $preco > 0 ? $i + ['preco_unitario_m2' => (float) $preco, 'preco_automatico' => true] : throw new \DomainException("O material de \"{$i['descricao']}\" está sem preço.");
            }, $l->itens_json);
            $orc = $this->orcamento->criar($businessId, (int) $c->contato_id, $itens, "{$c->nome} · {$local->nome}".($local->codigo ? " ({$local->codigo})" : ''), ['data_prazo' => $l->data_prevista?->toDateString() ?? $c->prazo?->toDateString()]);
            [$os] = $this->aprovar->aprovar($businessId, (int) $orc->id, $userId);
            $l->forceFill(['os_id' => $os->id, 'situacao' => 'liberada', 'arte_versao' => $c->arte_versao])->save();
        });
    }

    /** Arte nova: vale para quem não imprimiu; as outras aparecem na resposta. */
    public function trocarArte(int $businessId, int $campanhaId): array
    {
        return DB::transaction(function () use ($businessId, $campanhaId) {
            $c = $this->achar($businessId, $campanhaId, true);
            $c->forceFill(['arte_versao' => $c->arte_versao + 1])->save();

            return ['versao' => (int) $c->arte_versao] + $this->emCada($businessId, $c, $this->lojas($businessId, $campanhaId)->where('situacao', 'liberada')->pluck('id')->all(), function (LojaDaCampanha $l) use ($businessId, $c) {
                $this->exigirNaoImpressa($businessId, $l);
                $l->forceFill(['arte_versao' => $c->arte_versao])->save();
            });
        });
    }

    /** @param list<int> $lojaIds */
    public function cancelar(int $businessId, int $campanhaId, array $lojaIds, string $motivo, ?int $userId): array
    {
        if (trim($motivo) === '') {
            throw new \DomainException('Conte o motivo.');
        }

        return $this->emCada($businessId, $this->achar($businessId, $campanhaId), $lojaIds, function (LojaDaCampanha $l) use ($businessId, $motivo, $userId) {
            if (in_array($l->situacao, ['cancelada', 'instalada'], true)) {
                throw new \DomainException('Já está '.$l->situacao.'.');
            }
            if ($l->os_id !== null) {
                $this->exigirNaoImpressa($businessId, $l);
                $this->cancelarOs->cancelar($businessId, (int) $l->os_id, $motivo, 'cliente', 0, $userId);
            }
            $l->forceFill(['situacao' => 'cancelada', 'problema' => mb_substr(trim($motivo), 0, 500)])->save();
        });
    }

    /** Marca a visita de medição de cada loja, uma depois da outra, dentro da jornada, com o mesmo roteiro. @param list<int> $lojaIds */
    public function medirLojas(int $businessId, int $campanhaId, array $lojaIds, string $tipo, int $tecnicoId, CarbonInterface $inicio, int $minutos, ?int $userId, ?JornadaDeRua $jornada = null): array
    {
        $c = $this->achar($businessId, $campanhaId);
        $quando = Carbon::instance($inicio->toDateTime());
        $jornada ??= JornadaDeRua::de($quando);

        return $this->emCada($businessId, $c, $lojaIds, function (LojaDaCampanha $l, LocalDoCliente $local) use ($businessId, $c, $tipo, $tecnicoId, &$quando, $minutos, $userId, $jornada) {
            if ($l->visita_id !== null) {
                throw new \DomainException('A visita já está marcada.');
            }
            $endereco = self::endereco($local) ?? throw new \DomainException('Está sem endereço.');
            $de = $jornada->proxima($quando, $minutos);
            $ate = $de->copy()->addMinutes($minutos);
            $v = $this->visitas->agendar($businessId, ['tipo' => $tipo, 'tecnico_id' => $tecnicoId, 'contato_id' => (int) $c->contato_id, 'endereco' => $endereco, 'contato_local' => $local->responsavel ?? $local->nome, 'telefone_local' => $local->telefone], $de, $ate, $userId);
            $l->forceFill(['visita_id' => $v->id])->save();
            $quando = $ate->copy()->addMinutes($jornada->entreLojas);
        });
    }

    /** As medidas da visita entram nos itens da loja: item de mesmo nome muda de medida, medida nova vira item. */
    public function trazerMedidas(int $businessId, int $lojaId): LojaDaCampanha
    {
        $l = $this->loja($businessId, $lojaId);
        if ($l->situacao !== 'aberta') {
            throw new \DomainException('Esta loja já foi liberada.');
        }
        $v = $l->visita_id === null ? null : Visita::query()->where('comvis_visitas.business_id', $businessId)->whereKey($l->visita_id)->first();
        if ($v === null || $v->status !== 'feita') {
            throw new \DomainException('A visita desta loja ainda não foi concluída.');
        }
        $itens = $l->itens_json ?? [];
        foreach (VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->queValem()->orderBy('id')->get() as $m) {
            $medida = ['largura_m' => (float) $m->largura_m, 'altura_m' => (float) $m->altura_m, 'quantidade' => $m->quantidade];
            $k = array_search(PlanilhaDaRede::chave($m->descricao), array_map(fn ($i) => PlanilhaDaRede::chave($i['descricao']), $itens), true);
            if ($k !== false) {
                $itens[$k] = $medida + $itens[$k];
            } elseif ($m->material_id !== null) {
                $itens[] = ['descricao' => $m->descricao, 'material_id' => (int) $m->material_id] + $medida;
            } else {
                throw new \DomainException("A medida \"{$m->descricao}\" não tem item com este nome nem material.");
            }
        }
        $l->fill(['itens_json' => array_values($itens)])->save();

        return $l;
    }

    /** @param list<int> $lojaIds */
    public function onda(int $businessId, int $campanhaId, array $lojaIds, int $onda, ?string $dia): int
    {
        return LojaDaCampanha::query()->where('comvis_campanha_lojas.business_id', $businessId)->where('campanha_id', $this->achar($businessId, $campanhaId)->id)->whereIn('id', $lojaIds)
            ->whereIn('situacao', ['aberta', 'liberada'])->update(['onda' => $onda, 'data_prevista' => $dia, 'updated_at' => now()]);
    }

    /**
     * Sequência por região e cidade, com tantas lojas por dia útil (US-COMVIS-077). Só sugere: gravar é `onda()`.
     *
     * @return list<array{onda: int, dia: string, regiao: string, lojas: list<array{id: int, nome: string, cidade: string|null}>}>
     */
    public function sugerirOndas(int $businessId, int $campanhaId, CarbonInterface $inicio, int $porDia): array
    {
        $porDia = max(1, min(50, $porDia));
        $lojas = $this->lojas($businessId, $campanhaId)->whereIn('situacao', ['aberta', 'liberada'])->whereNull('problema');
        $locais = $this->locais($businessId, $lojas);
        $dia = Carbon::instance($inicio->toDateTime())->startOfDay();
        $plano = [];
        foreach ($lojas->groupBy(fn ($l) => $locais[$l->local_id]->regiao ?? $locais[$l->local_id]->uf ?? 'Sem região')->sortKeys() as $regiao => $grupo) {
            foreach ($grupo->sortBy(fn ($l) => [$locais[$l->local_id]->cidade ?? '', $locais[$l->local_id]->nome])->values()->chunk($porDia) as $lote) {
                while ($dia->isWeekend()) {
                    $dia->addDay();
                }
                $plano[] = ['onda' => count($plano) + 1, 'dia' => $dia->toDateString(), 'regiao' => (string) $regiao, 'lojas' => $lote->map(fn ($l) => ['id' => (int) $l->id, 'nome' => $locais[$l->local_id]->nome, 'cidade' => $locais[$l->local_id]->cidade])->values()->all()];
                $dia->addDay();
            }
        }

        return $plano;
    }

    /** Agenda a instalação de uma onda inteira, uma loja depois da outra, dentro da jornada e com o tempo de ir de uma à outra. @param list<int> $equipe */
    public function agendarOnda(int $businessId, int $campanhaId, int $onda, CarbonInterface $inicio, int $minutos, array $equipe, ?string $veiculo, ?JornadaDeRua $jornada = null, bool $retirar = false): array
    {
        $c = $this->achar($businessId, $campanhaId);
        $quando = Carbon::instance($inicio->toDateTime());
        $jornada ??= JornadaDeRua::de($quando);

        return $this->emCada($businessId, $c, $this->lojas($businessId, $campanhaId)->where('onda', $onda)->whereIn('situacao', $retirar ? ['liberada', 'instalada'] : ['liberada'])->pluck('id')->all(), function (LojaDaCampanha $l, LocalDoCliente $local) use ($businessId, &$quando, $minutos, $equipe, $veiculo, $jornada, $retirar) {
            if ($retirar && ! $this->instalada($businessId, $l)) {
                throw new \DomainException('Ainda não foi instalada: não há o que retirar.');
            }
            if (! $retirar && $l->loja_instala) {
                throw new \DomainException('A própria loja instala.');
            }
            if (DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $l->os_id)->whereNull('deleted_at')->where('ida', $retirar ? '=' : '!=', 'retirada')->where('status', '!=', 'cancelada')->exists()) {
                throw new \DomainException($retirar ? 'A retirada já está marcada.' : 'A instalação já está marcada.');
            }
            $de = $jornada->proxima($quando, $minutos);
            $ate = $de->copy()->addMinutes($minutos);
            $i = $this->agenda->agendar($businessId, (int) $l->os_id, $de, $ate, $equipe, $veiculo, null, [], $retirar ? 'retirada' : 'instalacao');
            $i->forceFill(['endereco_json' => ['texto' => self::endereco($local), 'loja' => $local->nome, 'telefone' => $local->telefone]])->save();
            $quando = $ate->copy()->addMinutes($jornada->entreLojas);
        });
    }

    private function instalada(int $businessId, LojaDaCampanha $l): bool
    {
        return $l->situacao === 'instalada' || DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $l->os_id)->whereNull('deleted_at')->where('ida', '!=', 'retirada')->where('status', 'concluida')->exists();
    }

    /** OS concluídas viram venda, uma por loja. */
    public function faturar(int $businessId, int $campanhaId, array $lojaIds, ?int $userId): array
    {
        return $this->emCada($businessId, $this->achar($businessId, $campanhaId), $lojaIds, function (LojaDaCampanha $l) use ($businessId, $userId) {
            if ($l->os_id === null || DB::table('comvis_os')->where('business_id', $businessId)->where('id', $l->os_id)->value('status_etapa') !== 'concluida') {
                throw new \DomainException('A OS ainda não foi concluída.');
            }
            app(OsViraVenda::class)->faturar($businessId, (int) $l->os_id, $userId);
        });
    }

    /** A própria loja confirma pelo link, já com a foto (FotosDeCampo, dono "loja"). */
    public function confirmarLoja(LinkDoCliente $link, string $nome, ?string $ip): void
    {
        DB::transaction(function () use ($link, $nome, $ip) {
            $biz = (int) $link->business_id;
            $l = $this->loja($biz, (int) $link->ref_id);
            if ($l->situacao !== 'liberada') {
                throw new \DomainException($l->situacao === 'instalada' ? 'Esta loja já confirmou.' : 'O material desta loja ainda não saiu.');
            }
            if (! DB::table('comvis_fotos')->where('business_id', $biz)->where('dono', 'loja')->where('dono_id', $l->id)->exists()) {
                throw new \DomainException('Mande ao menos uma foto do material no lugar.');
            }
            $l->forceFill(['situacao' => 'instalada', 'confirmada_em' => now(), 'confirmada_por' => mb_substr(trim($nome), 0, 120)])->save();
            $this->links->responder($link, $nome, $ip);
        });
    }

    /**
     * Onde está cada loja, sem valor nenhum: serve à tela, ao link do cliente e ao relatório.
     *
     * @return array{id: int, nome: string, cliente: string|null, prazo: string|null, arte_versao: int, piloto_id: int|null, piloto_aprovado_por: string|null, resumo: array<string, int>, previsao: array{termina: string|null, por_dia: float, atrasa: bool}, lojas: list<array<string, mixed>>}
     */
    public function andamento(int $businessId, int $campanhaId): array
    {
        $c = $this->achar($businessId, $campanhaId);
        $lojas = $this->lojas($businessId, $campanhaId);
        $locais = $this->locais($businessId, $lojas);
        $os = DB::table('comvis_os')->where('business_id', $businessId)->whereIn('id', $lojas->pluck('os_id')->filter())->get(['id', 'numero', 'status_etapa'])->keyBy('id');
        $idas = DB::table('cv_instalacoes')->where('business_id', $businessId)->whereIn('os_id', $lojas->pluck('os_id')->filter())->whereNull('deleted_at')->where('status', '!=', 'cancelada')->orderBy('id')->get(['id', 'os_id', 'status', 'ida', 'data_agendada', 'data_realizada']);
        $inst = $idas->where('ida', '!=', 'retirada')->keyBy('os_id');
        $retirada = $idas->where('ida', 'retirada')->keyBy('os_id');
        $visitas = DB::table('comvis_visitas')->where('business_id', $businessId)->whereIn('id', $lojas->pluck('visita_id')->filter())->pluck('status', 'id');
        $fotos = app(FotosDeCampo::class);
        $daLoja = collect($fotos->listar($businessId, 'loja', $lojas->pluck('id')->map(fn ($i) => (int) $i)->all()))->groupBy('dono_id');
        $daEquipe = app(Portfolio::class)->fotos($businessId, $lojas->pluck('os_id')->filter()->all());
        $lista = $lojas->map(function (LojaDaCampanha $l) use ($locais, $os, $inst, $retirada, $visitas, $daLoja, $daEquipe) {
            $o = $os->get($l->os_id);
            $i = $inst->get($l->os_id);
            $r = $retirada->get($l->os_id);
            $feita = $l->situacao === 'instalada' || $i?->status === 'concluida' || $o?->status_etapa === 'concluida';
            $etapa = match (true) {
                $l->situacao === 'cancelada' => 'cancelada', $feita => 'instalada', $l->problema !== null => 'problema',
                $o === null => ($visitas[$l->visita_id] ?? null) === 'feita' ? 'medida' : ($l->visita_id !== null ? 'a_medir' : (($l->itens_json ?? []) === [] ? 'aberta' : 'a_liberar')),
                $o->status_etapa === 'arte' => 'liberada', in_array($o->status_etapa, ['producao', 'finalizando'], true) => 'em_producao', default => 'pronta',
            };

            return ['id' => (int) $l->id, 'codigo' => $locais[$l->local_id]->codigo, 'nome' => $locais[$l->local_id]->nome, 'cidade' => $locais[$l->local_id]->cidade, 'uf' => $locais[$l->local_id]->uf, 'regiao' => $locais[$l->local_id]->regiao,
                'endereco' => self::endereco($locais[$l->local_id]), 'modelo' => $locais[$l->local_id]->modelo, 'itens' => $l->itens_json ?? [], 'onda' => $l->onda, 'dia' => $l->data_prevista?->toDateString(), 'etapa' => $etapa, 'problema' => $l->problema,
                'loja_instala' => $l->loja_instala, 'arte_versao' => $l->arte_versao, 'os_id' => $l->os_id, 'os' => $o?->numero, 'visita_id' => $l->visita_id, 'instala_em' => $i?->data_agendada === null ? null : Carbon::parse($i->data_agendada)->toIso8601String(),
                'instalada_em' => $feita ? ($l->confirmada_em ?? ($i?->data_realizada === null ? null : Carbon::parse($i->data_realizada)))?->toIso8601String() : null, 'retira_em' => $r === null || $r->status === 'concluida' ? null : Carbon::parse($r->data_agendada)->toIso8601String(), 'retirada_em' => $r?->status === 'concluida' ? Carbon::parse($r->data_realizada)->toIso8601String() : null, 'confirmada_por' => $l->confirmada_por, 'ia_parecer' => $l->ia_parecer,
                'fotos' => array_values(array_merge($daLoja->get($l->id, collect())->map(fn ($f) => ['origem' => 'loja', 'id' => $f['id']])->all(), array_map(fn ($f) => ['origem' => 'equipe', 'id' => $f['comprovante_id']], $daEquipe[$l->os_id] ?? [])))];
        })->values();

        return ['id' => (int) $c->id, 'nome' => $c->nome, 'cliente' => DB::table('contacts')->where('business_id', $businessId)->where('id', $c->contato_id)->value('name'), 'prazo' => $c->prazo?->toDateString(), 'arte_versao' => (int) $c->arte_versao,
            'piloto_id' => $c->piloto_id === null ? null : (int) $c->piloto_id, 'piloto_aprovado_por' => $c->piloto_aprovado_por, 'modelos' => $c->modelos_json ?? [], 'resumo' => $lista->countBy('etapa')->all(), 'previsao' => self::previsao($lista, $c->prazo), 'lojas' => $lista->all()];
    }

    /** Pelo ritmo real: lojas instaladas por dia útil desde a primeira, projetado sobre o que falta (US-COMVIS-077). */
    private static function previsao(\Illuminate\Support\Collection $lojas, ?Carbon $prazo): array
    {
        $feitas = $lojas->where('etapa', 'instalada')->whereNotNull('instalada_em');
        $faltam = $lojas->whereNotIn('etapa', ['instalada', 'cancelada'])->count();
        if ($feitas->isEmpty() || $faltam === 0) {
            return ['termina' => $faltam === 0 && $feitas->isNotEmpty() ? substr((string) $feitas->max('instalada_em'), 0, 10) : null, 'por_dia' => 0.0, 'atrasa' => false];
        }
        $dias = 0;
        for ($d = Carbon::parse($feitas->min('instalada_em'))->startOfDay(); $d->lte(Carbon::today()); $d->addDay()) {
            $dias += $d->isWeekend() ? 0 : 1;
        }
        $ritmo = $feitas->count() / max(1, $dias);
        $fim = Carbon::today();
        for ($n = (int) ceil($faltam / $ritmo); $n > 0;) {
            $n -= $fim->addDay()->isWeekend() ? 0 : 1;
        }

        return ['termina' => $fim->toDateString(), 'por_dia' => round($ritmo, 1), 'atrasa' => $prazo !== null && $fim->gt($prazo)];
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        return DB::table('comvis_campanhas as c')->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'c.contato_id')->on('k.business_id', '=', 'c.business_id'))->where('c.business_id', $businessId)->orderByDesc('c.id')->limit(200)
            ->get(['c.id', 'c.nome', 'c.prazo', 'c.situacao', 'k.name as cliente', DB::raw("(select count(*) from comvis_campanha_lojas l where l.business_id = c.business_id and l.campanha_id = c.id and l.situacao <> 'cancelada') as lojas")])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => $c->nome, 'prazo' => $c->prazo, 'situacao' => $c->situacao, 'cliente' => $c->cliente, 'lojas' => (int) $c->lojas])->all();
    }

    public function achar(int $businessId, int $id, bool $travar = false): Campanha
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lida pela página pública; o business_id é sempre filtrado.
        $q = Campanha::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereKey($id);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Campanha::class, [$id]);
    }

    public function loja(int $businessId, int $id): LojaDaCampanha
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lida pela página pública; o business_id é sempre filtrado.
        return LojaDaCampanha::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(LojaDaCampanha::class, [$id]);
    }

    public static function endereco(LocalDoCliente $l): ?string
    {
        return implode(', ', array_filter([$l->endereco, $l->cidade, $l->uf])) ?: null;
    }

    /** @return Collection<int, LojaDaCampanha> */
    private function lojas(int $businessId, int $campanhaId): Collection
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lida pela página pública; o business_id é sempre filtrado.
        return LojaDaCampanha::query()->withoutGlobalScopes()->where('business_id', $businessId)->where('campanha_id', $campanhaId)->orderByRaw('onda is null')->orderBy('onda')->orderBy('id')->get();
    }

    /** @param \Illuminate\Support\Collection<int, LojaDaCampanha> $lojas @return array<int, LocalDoCliente> */
    private function locais(int $businessId, \Illuminate\Support\Collection $lojas): array
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lido pela página pública; o business_id é sempre filtrado.
        return LocalDoCliente::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereIn('id', $lojas->pluck('local_id'))->get()->keyBy('id')->all();
    }

    /** Uma transação por loja: a que recusa diz o motivo e as outras seguem. @param list<int> $ids */
    private function emCada(int $businessId, Campanha $c, array $ids, \Closure $acao): array
    {
        $r = ['feitas' => [], 'recusadas' => []];
        $lojas = $this->lojas($businessId, (int) $c->id)->whereIn('id', $ids);
        $locais = $this->locais($businessId, $lojas);
        foreach ($lojas as $l) {
            try {
                DB::transaction(fn () => $acao($l, $locais[$l->local_id]));
                $r['feitas'][] = (int) $l->id;
            } catch (\DomainException $e) {
                $r['recusadas'][] = ['id' => (int) $l->id, 'loja' => $locais[$l->local_id]->nome, 'motivo' => $e->getMessage()];
            }
        }

        return $r;
    }

    private function exigirNaoImpressa(int $businessId, LojaDaCampanha $l): void
    {
        if ($l->os_id !== null && DB::table('comvis_os')->where('business_id', $businessId)->where('id', $l->os_id)->value('status_etapa') !== 'arte') {
            throw new \DomainException('Já foi para a impressão.');
        }
    }

    /** @param list<array<string, mixed>> $itens @return list<array{descricao: string, material_id: int, largura_m: float, altura_m: float, quantidade: int}> */
    private function itens(int $businessId, array $itens): array
    {
        $daEmpresa = DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('id', array_column($itens, 'material_id'))->pluck('id')->flip();

        return array_map(function (array $i) use ($daEmpresa) {
            if (! $daEmpresa->has((int) ($i['material_id'] ?? 0)) || trim((string) ($i['descricao'] ?? '')) === '' || (float) ($i['largura_m'] ?? 0) <= 0 || (float) ($i['altura_m'] ?? 0) <= 0 || (int) ($i['quantidade'] ?? 0) < 1) {
                throw new \DomainException('Cada item precisa de nome, material do cadastro, medida e quantidade.');
            }

            return ['descricao' => mb_substr(trim((string) $i['descricao']), 0, 200), 'material_id' => (int) $i['material_id'], 'largura_m' => (float) $i['largura_m'], 'altura_m' => (float) $i['altura_m'], 'quantidade' => (int) $i['quantidade']];
        }, $itens);
    }
}
