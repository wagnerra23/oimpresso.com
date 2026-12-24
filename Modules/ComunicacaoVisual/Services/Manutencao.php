<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Chamado;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Depois da entrega (US-COMVIS-047): o chamado nasce com prazo, sabe se a parte está na garantia e termina de um jeito só.
 *
 *  na garantia       a equipe volta como ida "garantia": nada é cobrado e o custo fica na OS original
 *  fora da garantia  vira orçamento, ao preço do contrato quando houver
 *
 * O prazo vem do contrato do cliente ou da regra "prazo_chamado", em horas corridas. Tier 0 (ADR 0093).
 */
final class Manutencao
{
    public function __construct(private readonly GarantiaPorParte $garantia, private readonly ContratosDeManutencao $contratos, private readonly AgendaInstalacao $agenda, private readonly OrcamentoAvulso $orcamento) {}

    /** @param array{os_id?: ?int, ponto_id?: ?int, contato_id?: ?int, descricao: string, servico?: ?string, parte?: ?string, quem?: ?string, telefone?: ?string} $d */
    public function abrir(int $businessId, array $d, string $origem, ?int $userId): Chamado
    {
        if (trim($d['descricao']) === '') {
            throw new \DomainException('Conte o que aconteceu.');
        }
        [$osId, $contatoId, $pontoId] = $this->deQuem($businessId, $d);
        $contrato = $contatoId === null ? null : $this->contratos->vigente($businessId, $contatoId);
        $horas = $contrato->prazo_horas ?? DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('tipo', 'prazo_chamado')->where('ativo', true)->orderByDesc('id')->value('valor');
        $texto = fn (string $c, int $max) => trim((string) ($d[$c] ?? '')) !== '' ? mb_substr(trim((string) $d[$c]), 0, $max) : null;
        $parte = $texto('parte', 30);

        return Chamado::create(['business_id' => $businessId, 'contato_id' => $contatoId, 'os_id' => $osId, 'ponto_id' => $pontoId, 'contrato_id' => $contrato?->id, 'origem' => $origem,
            'descricao' => mb_substr(trim($d['descricao']), 0, 500), 'servico' => $texto('servico', 120), 'parte' => $parte, 'em_garantia' => $parte !== null && $osId !== null && $this->garantia->vale($businessId, $osId, $parte),
            'quem' => $texto('quem', 120), 'telefone' => $texto('telefone', 30), 'prazo_em' => $horas === null ? null : now()->addHours((int) $horas), 'situacao' => 'aberto', 'user_id' => $userId]);
    }

    /** @param list<int> $equipe */
    public function agendar(int $businessId, int $id, CarbonInterface $inicio, CarbonInterface $fim, array $equipe, ?string $veiculo): Chamado
    {
        return DB::transaction(function () use ($businessId, $id, $inicio, $fim, $equipe, $veiculo) {
            $c = $this->aberto($businessId, $id);
            if ($c->instalacao_id !== null) {
                throw new \DomainException('A volta já está marcada: remarque pela agenda.');
            }
            if ($c->os_id === null) {
                throw new \DomainException('Este chamado não tem OS: faça o orçamento primeiro e a visita sai da OS dele.');
            }
            $i = $this->agenda->agendar($businessId, (int) $c->os_id, $inicio, $fim, $equipe, $veiculo, $c->descricao, [], $c->em_garantia ? 'garantia' : 'manutencao');
            $c->forceFill(['instalacao_id' => $i->id, 'situacao' => 'agendado'])->save();

            return $c;
        });
    }

    public function virarOrcamento(int $businessId, int $id, string|int|float|null $valor): Orcamento
    {
        return DB::transaction(function () use ($businessId, $id, $valor) {
            $c = $this->aberto($businessId, $id);
            if ($c->em_garantia) {
                throw new \DomainException('Este serviço está na garantia: não se cobra.');
            }
            if ($c->orcamento_id !== null) {
                return Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($c->orcamento_id)->firstOrFail();
            }
            $preco = $c->contrato_id !== null && $c->servico !== null ? $this->contratos->preco($businessId, (int) $c->contrato_id, $c->servico, Carbon::today()) : null;
            $preco ??= $valor;
            if ((float) $preco <= 0) {
                throw new \DomainException('Informe o valor do serviço.');
            }
            $orc = $this->orcamento->criar($businessId, $c->contato_id, [OrcamentoAvulso::servico('Manutenção: '.($c->servico ?? $c->descricao), $preco)], "Chamado {$c->id}: {$c->descricao}");
            $c->forceFill(['orcamento_id' => $orc->id])->save();

            return $orc;
        });
    }

    public function resolver(int $businessId, int $id, string $solucao): Chamado
    {
        if (trim($solucao) === '') {
            throw new \DomainException('Conte o que foi feito.');
        }

        return DB::transaction(function () use ($businessId, $id, $solucao) {
            $c = $this->aberto($businessId, $id);
            if ($c->instalacao_id !== null && DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $c->instalacao_id)->whereIn('status', ['agendada', 'em_execucao'])->exists()) {
                throw new \DomainException('Conclua a volta na tela da instalação, com as fotos, antes de fechar o chamado.');
            }
            $c->forceFill(['situacao' => 'resolvido', 'solucao' => mb_substr(trim($solucao), 0, 500), 'resolvido_em' => now()])->save();

            return $c;
        });
    }

    public function cancelar(int $businessId, int $id, string $motivo): Chamado
    {
        $c = $this->aberto($businessId, $id);
        if (trim($motivo) === '') {
            throw new \DomainException('Conte o motivo.');
        }
        $c->forceFill(['situacao' => 'cancelado', 'solucao' => mb_substr(trim($motivo), 0, 500), 'resolvido_em' => now()])->save();

        return $c;
    }

    /** Abertos primeiro, pelo prazo; depois os fechados mais novos. @return list<array<string, mixed>> */
    public function listar(int $businessId, bool $fechados = false): array
    {
        $linhas = DB::table('comvis_chamados as k')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'k.contato_id')->on('c.business_id', '=', 'k.business_id'))
            ->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'k.os_id')->on('o.business_id', '=', 'k.business_id'))
            ->leftJoin('comvis_pontos as p', fn ($j) => $j->on('p.id', '=', 'k.ponto_id')->on('p.business_id', '=', 'k.business_id'))
            ->leftJoin('comvis_contratos as t', fn ($j) => $j->on('t.id', '=', 'k.contrato_id')->on('t.business_id', '=', 'k.business_id'))
            ->leftJoin('cv_instalacoes as i', fn ($j) => $j->on('i.id', '=', 'k.instalacao_id')->on('i.business_id', '=', 'k.business_id'))
            ->where('k.business_id', $businessId)->whereIn('k.situacao', $fechados ? ['resolvido', 'cancelado'] : ['aberto', 'agendado'])
            ->when($fechados, fn ($q) => $q->orderByDesc('k.resolvido_em'), fn ($q) => $q->orderByRaw('k.prazo_em is null')->orderBy('k.prazo_em'))->orderBy('k.id')->limit(200)
            ->get(['k.*', 'c.name as cliente', 'o.numero as os', 'p.descricao as ponto', 't.nome as contrato', 'i.data_agendada', 'i.status as volta']);

        return $linhas->map(fn ($k) => ['id' => (int) $k->id, 'cliente' => $k->cliente, 'os_id' => $k->os_id === null ? null : (int) $k->os_id, 'os' => $k->os, 'ponto' => $k->ponto, 'contrato' => $k->contrato, 'origem' => $k->origem,
            'descricao' => $k->descricao, 'servico' => $k->servico, 'parte' => $k->parte, 'em_garantia' => (bool) $k->em_garantia, 'quem' => $k->quem, 'telefone' => $k->telefone, 'situacao' => $k->situacao,
            'prazo_em' => self::iso($k->prazo_em), 'estourou' => $k->prazo_em !== null && Carbon::parse($k->prazo_em)->lt($k->resolvido_em === null ? now() : Carbon::parse($k->resolvido_em)),
            'volta_em' => self::iso($k->data_agendada), 'volta' => $k->volta, 'instalacao_id' => $k->instalacao_id === null ? null : (int) $k->instalacao_id, 'orcamento_id' => $k->orcamento_id === null ? null : (int) $k->orcamento_id,
            'solucao' => $k->solucao, 'aberto_em' => self::iso($k->created_at), 'resolvido_em' => self::iso($k->resolvido_em)])->all();
    }

    /** @return array{0: int|null, 1: int|null, 2: int|null} OS, cliente e ponto, todos desta empresa */
    private function deQuem(int $businessId, array $d): array
    {
        [$osId, $contatoId, $pontoId] = [(int) ($d['os_id'] ?? 0) ?: null, (int) ($d['contato_id'] ?? 0) ?: null, (int) ($d['ponto_id'] ?? 0) ?: null];
        $achar = fn (string $tabela, int $id, array $colunas) => DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first($colunas) ?? throw (new ModelNotFoundException)->setModel(Chamado::class, [$id]);
        if ($pontoId !== null) {
            $p = $achar('comvis_pontos', $pontoId, ['local_id', 'os_id']);
            $osId ??= $p->os_id === null ? null : (int) $p->os_id;
            $contatoId = (int) $achar('comvis_locais', (int) $p->local_id, ['contato_id'])->contato_id;
        }
        if ($osId !== null) {
            $orc = $achar('comvis_os', $osId, ['orcamento_id'])->orcamento_id;
            $contatoId ??= $orc === null ? null : ((int) $achar('comvis_orcamentos', (int) $orc, ['contato_id'])->contato_id ?: null);
        }
        if ($contatoId !== null) {
            $achar('contacts', $contatoId, ['id']);
        }
        if ($osId === null && $contatoId === null) {
            throw new \DomainException('Escolha o cliente ou a OS do chamado.');
        }

        return [$osId, $contatoId, $pontoId];
    }

    private function aberto(int $businessId, int $id): Chamado
    {
        $c = Chamado::query()->where('comvis_chamados.business_id', $businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Chamado::class, [$id]);
        if (! in_array($c->situacao, ['aberto', 'agendado'], true)) {
            throw new \DomainException('Este chamado já está '.$c->situacao.'.');
        }

        return $c;
    }

    private static function iso(?string $v): ?string
    {
        return $v === null ? null : Carbon::parse($v)->toIso8601String();
    }
}
