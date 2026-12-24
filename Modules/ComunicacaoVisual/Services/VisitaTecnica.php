<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Visita;
use Modules\ComunicacaoVisual\Entities\VisitaMedida;

/**
 * Visita técnica (US-COMVIS-062): marcar, remarcar, registrar que o cliente não estava, responder o roteiro, medir e
 * concluir. O técnico não fica em dois lugares: a janela da visita conflita com outra visita e com instalação dele.
 *
 *  agendada → feita | ausente | cancelada · ausente → agendada (remarcar)
 *
 * Medida nunca é apagada nem sobrescrita: corrigir grava outra linha e a antiga aponta para ela, com quem mediu e quando.
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`; visita, cliente, técnico e orçamento de outra empresa = não encontrado.
 */
final class VisitaTecnica
{
    /**
     * @param  array{contato_id?: ?int, orcamento_id?: ?int, tipo: string, tecnico_id: int, endereco?: ?string, contato_local?: ?string, telefone_local?: ?string, taxa?: string|int|float|null}  $d
     *
     * @throws \DomainException|ModelNotFoundException
     */
    public function agendar(int $businessId, array $d, CarbonInterface $inicio, CarbonInterface $fim, ?int $userId): Visita
    {
        if (! isset(RoteiroDaVisita::TIPOS[$d['tipo']])) {
            throw new \DomainException('Escolha o tipo da visita.');
        }
        $this->janelaValida($inicio, $fim);
        $orc = null;
        if (! empty($d['orcamento_id'])) {
            $orc = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $d['orcamento_id'])->whereNull('deleted_at')->first(['id', 'contato_id'])
                ?? throw (new ModelNotFoundException)->setModel(Visita::class, [(int) $d['orcamento_id']]);
        }
        $contatoId = (int) ($d['contato_id'] ?? $orc?->contato_id ?? 0) ?: null;
        $contato = $contatoId === null ? null : (DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->whereNull('deleted_at')
            ->first(['address_line_1', 'numero', 'address_line_2', 'neighborhood', 'city', 'state', 'name', 'mobile']) ?? throw (new ModelNotFoundException)->setModel(Visita::class, [$contatoId]));
        $texto = fn (string $c, ?string $doCadastro, int $max) => trim((string) ($d[$c] ?? '')) !== '' ? mb_substr(trim((string) $d[$c]), 0, $max) : $doCadastro;
        $doCadastro = $contato === null ? null : (implode(', ', array_filter([$contato->address_line_1, $contato->numero, $contato->address_line_2, $contato->neighborhood, $contato->city, $contato->state])) ?: null);
        $endereco = $texto('endereco', $doCadastro === null ? null : mb_substr($doCadastro, 0, 255), 255);
        if ($endereco === null) {
            throw new \DomainException('Diga o endereço da visita: o cliente não tem endereço no cadastro.');
        }

        return DB::transaction(function () use ($businessId, $d, $inicio, $fim, $userId, $orc, $contatoId, $contato, $endereco, $texto) {
            $this->exigirTecnicoLivre($businessId, (int) $d['tecnico_id'], $inicio, $fim);

            return Visita::create(['business_id' => $businessId, 'contato_id' => $contatoId, 'orcamento_id' => $orc?->id, 'tipo' => $d['tipo'],
                'tecnico_id' => (int) $d['tecnico_id'], 'inicio' => $inicio, 'fim' => $fim, 'endereco' => $endereco, 'status' => 'agendada',
                'contato_local' => $texto('contato_local', $contato?->name, 120), 'telefone_local' => $texto('telefone_local', $contato?->mobile ?: null, 30),
                'taxa' => max(0, round((float) ($d['taxa'] ?? 0), 2)), 'user_id' => $userId]);
        });
    }

    public function remarcar(int $businessId, int $id, CarbonInterface $inicio, CarbonInterface $fim, string $motivo, ?int $userId): Visita
    {
        $this->janelaValida($inicio, $fim);

        return DB::transaction(function () use ($businessId, $id, $inicio, $fim, $motivo, $userId) {
            $v = $this->travar($businessId, $id, ['agendada', 'ausente'], 'remarcada');
            $this->exigirTecnicoLivre($businessId, (int) $v->tecnico_id, $inicio, $fim, (int) $v->id);
            $this->anotar($v, 'remarcada', $motivo, $userId, ['de' => $v->inicio->toIso8601String(), 'para' => $inicio->toIso8601String()]);
            $v->fill(['inicio' => $inicio, 'fim' => $fim, 'status' => 'agendada'])->save();

            return $v;
        });
    }

    /** O técnico foi e o cliente não estava. A visita fica esperando nova data. */
    public function clienteAusente(int $businessId, int $id, string $motivo, ?int $userId): Visita
    {
        return DB::transaction(function () use ($businessId, $id, $motivo, $userId) {
            $v = $this->travar($businessId, $id, ['agendada'], 'marcada como cliente ausente');
            if ($v->inicio->isFuture()) {
                throw new \DomainException('A visita ainda não chegou na hora: remarque ou cancele.');
            }
            $this->anotar($v, 'ausente', $motivo, $userId);
            $v->fill(['status' => 'ausente'])->save();

            return $v;
        });
    }

    public function cancelar(int $businessId, int $id, string $motivo, ?int $userId): Visita
    {
        return DB::transaction(function () use ($businessId, $id, $motivo, $userId) {
            $v = $this->travar($businessId, $id, ['agendada', 'ausente'], 'cancelada');
            $this->anotar($v, 'cancelada', $motivo, $userId);
            $v->fill(['status' => 'cancelada'])->save();

            return $v;
        });
    }

    /** @param array<string, mixed> $respostas */
    public function responder(int $businessId, int $id, array $respostas): Visita
    {
        return DB::transaction(function () use ($businessId, $id, $respostas) {
            $v = $this->travar($businessId, $id, ['agendada'], 'alterada');
            $v->fill(['respostas_json' => array_filter(array_merge($v->respostas_json ?? [], RoteiroDaVisita::limpar($v->tipo, $respostas)), fn ($r) => $r !== null)])->save();

            return $v;
        });
    }

    /**
     * Grava uma medida. Com `$corrige`, a antiga sai da conta e fica no histórico.
     *
     * @param  array{descricao?: string, largura_m: string|int|float, altura_m: string|int|float, quantidade?: int, material_id?: ?int, orcamento_item_id?: ?int, observacoes?: ?string}  $d
     */
    public function medir(int $businessId, int $visitaId, array $d, ?int $corrige, ?int $userId): VisitaMedida
    {
        return DB::transaction(function () use ($businessId, $visitaId, $d, $corrige, $userId) {
            $v = $this->travar($businessId, $visitaId, ['agendada', 'feita'], 'medida');
            $antiga = null;
            if ($corrige !== null) {
                $antiga = VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->whereKey($corrige)->lockForUpdate()->first()
                    ?? throw (new ModelNotFoundException)->setModel(VisitaMedida::class, [$corrige]);
                if ($antiga->substituida_por !== null) {
                    throw new \DomainException('Esta medida já foi corrigida: corrija a mais nova.');
                }
            }
            $l = round((float) $d['largura_m'], 3);
            $a = round((float) $d['altura_m'], 3);
            $q = (int) ($d['quantidade'] ?? $antiga->quantidade ?? 1);
            if ($l <= 0 || $a <= 0 || $q < 1 || $l >= 1000 || $a >= 1000) {
                throw new \DomainException('Confira a medida: largura e altura em metros, maiores que zero, e ao menos uma peça.');
            }
            $material = $d['material_id'] ?? $antiga?->material_id;
            $item = $d['orcamento_item_id'] ?? $antiga?->orcamento_item_id;
            if ($material !== null) {
                DB::table('comvis_materiais')->where('business_id', $businessId)->where('id', $material)->whereNull('deleted_at')->exists()
                    || throw (new ModelNotFoundException)->setModel(VisitaMedida::class, [(int) $material]);
            }
            if ($item !== null) {
                $v->orcamento_id !== null && DB::table('comvis_orcamento_itens')->where('business_id', $businessId)->where('orcamento_id', $v->orcamento_id)->where('id', $item)->exists()
                    || throw (new ModelNotFoundException)->setModel(VisitaMedida::class, [(int) $item]);
                $repetida = VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->whereNull('substituida_por')
                    ->where('orcamento_item_id', $item)->when($antiga, fn ($x) => $x->where('id', '!=', $antiga->id))->exists();
                if ($repetida) {
                    throw new \DomainException('Esta peça já foi medida nesta visita: corrija a medida dela.');
                }
            }
            $descricao = trim((string) ($d['descricao'] ?? '')) ?: (string) $antiga?->descricao;
            if ($descricao === '') {
                throw new \DomainException('Diga qual peça foi medida.');
            }
            $nova = VisitaMedida::create(['business_id' => $businessId, 'visita_id' => $v->id, 'orcamento_item_id' => $item, 'material_id' => $material,
                'descricao' => mb_substr($descricao, 0, 255), 'largura_m' => $l, 'altura_m' => $a, 'quantidade' => $q,
                'observacoes' => ($d['observacoes'] ?? null) !== null ? mb_substr(trim((string) $d['observacoes']), 0, 500) : $antiga?->observacoes, 'user_id' => $userId]);
            $antiga?->forceFill(['substituida_por' => $nova->id])->save();

            return $nova;
        });
    }

    /** Conclui com ao menos uma medida e o roteiro todo respondido; diz o que falta. */
    public function concluir(int $businessId, int $id, ?string $relatorio): Visita
    {
        return DB::transaction(function () use ($businessId, $id, $relatorio) {
            $v = $this->travar($businessId, $id, ['agendada'], 'concluída');
            $falta = RoteiroDaVisita::faltam($v->tipo, $v->respostas_json ?? []);
            if (! VisitaMedida::query()->where('comvis_visita_medidas.business_id', $businessId)->where('visita_id', $v->id)->exists()) {
                array_unshift($falta, 'ao menos uma medida');
            }
            if ($falta !== []) {
                throw new \DomainException('Para concluir a visita falta: '.implode('; ', $falta).'.');
            }
            $texto = trim((string) $relatorio);
            $v->fill(['status' => 'feita', 'feita_em' => now(), 'relatorio' => $texto !== '' ? mb_substr($texto, 0, 5000) : $v->relatorio])->save();

            return $v;
        });
    }

    /** A taxa da visita foi recebida. O dinheiro entra no caixa como hoje; aqui fica só que ela pode ser abatida. */
    public function taxaPaga(int $businessId, int $id): Visita
    {
        return DB::transaction(function () use ($businessId, $id) {
            $v = $this->travar($businessId, $id, ['agendada', 'ausente', 'feita'], 'alterada');
            if ((float) $v->taxa <= 0) {
                throw new \DomainException('Esta visita não tem taxa.');
            }
            $v->taxa_paga_em ??= now();
            $v->save();

            return $v;
        });
    }

    /** @throws ModelNotFoundException */
    public function achar(int $businessId, int $id): Visita
    {
        return Visita::query()->where('comvis_visitas.business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(Visita::class, [$id]);
    }

    /**
     * Quem está em visita nesta janela. A agenda de instalação chama isto para não mandar a mesma pessoa a dois lugares.
     *
     * @param  list<int>  $pessoas
     *
     * @throws \DomainException
     */
    public static function exigirForaDeVisita(int $businessId, array $pessoas, CarbonInterface $inicio, CarbonInterface $fim, ?int $ignorar = null): void
    {
        $v = DB::table('comvis_visitas as v')->join('users as u', 'u.id', '=', 'v.tecnico_id')->where('v.business_id', $businessId)->whereIn('v.tecnico_id', $pessoas)
            ->whereIn('v.status', Visita::OCUPAM)->where('v.inicio', '<', $fim)->where('v.fim', '>', $inicio)
            ->when($ignorar !== null, fn ($q) => $q->where('v.id', '!=', $ignorar))->lockForUpdate()->first(['v.inicio', 'v.fim', 'u.first_name', 'u.last_name']);
        if ($v !== null) {
            throw new \DomainException(sprintf('Sem janela: %s já está em visita técnica, de %s a %s.', trim($v->first_name.' '.$v->last_name),
                Carbon::parse($v->inicio)->format('d/m/Y H:i'), Carbon::parse($v->fim)->format('H:i')));
        }
    }

    private function exigirTecnicoLivre(int $businessId, int $tecnico, CarbonInterface $inicio, CarbonInterface $fim, ?int $ignorar = null): void
    {
        DB::table('users')->where('business_id', $businessId)->where('id', $tecnico)->whereNull('deleted_at')->lockForUpdate()->exists()
            || throw new \DomainException('O técnico tem que ser uma pessoa desta empresa.');
        app(AgendaInstalacao::class)->exigirJanela($businessId, $inicio, $fim, [$tecnico], null, null, $ignorar);
    }

    private function janelaValida(CarbonInterface $inicio, CarbonInterface $fim): void
    {
        if ($fim <= $inicio) {
            throw new \DomainException('O fim da visita tem que ser depois do início.');
        }
        if ($inicio->lt(Carbon::today())) {
            throw new \DomainException('A data da visita já passou. Escolha hoje ou um dia à frente.');
        }
    }

    /** @param list<string> $permitidos */
    private function travar(int $businessId, int $id, array $permitidos, string $acao): Visita
    {
        $v = Visita::query()->where('comvis_visitas.business_id', $businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Visita::class, [$id]);
        if (! in_array($v->status, $permitidos, true)) {
            $nome = ['feita' => 'já foi concluída', 'cancelada' => 'está cancelada', 'ausente' => 'espera nova data', 'agendada' => 'ainda não foi feita'][$v->status] ?? $v->status;
            throw new \DomainException("A visita {$nome} e não pode ser {$acao}.");
        }

        return $v;
    }

    /** @param array<string, mixed> $dados */
    private function anotar(Visita $v, string $o_que, string $motivo, ?int $userId, array $dados = []): void
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \DomainException('Conte o motivo.');
        }
        $v->historico_json = [...($v->historico_json ?? []), ['o_que' => $o_que, 'motivo' => mb_substr($motivo, 0, 500), 'em' => now()->toIso8601String(), 'user_id' => $userId] + $dados];
    }
}
