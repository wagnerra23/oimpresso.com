<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Lote que não pode ser usado: recolhido (alguém mandou recolher) ou isolado (a geladeira saiu da faixa).
 * São dois bloqueios separados: soltar um não solta o outro. E o caminho do lote até o paciente, para avisar.
 */
final class BloqueioDeLote
{
    public function __construct(private readonly MateriaisDaClinica $materiais) {}

    /** @return array{saldo: float, novo: bool} */
    public function recolher(int $businessId, int $userId, int $loteId, string $motivo): array
    {
        return $this->mudar($businessId, $userId, $loteId, 'recolhido_em', true, 'recolhido', $motivo);
    }

    /** @return array{saldo: float, novo: bool} */
    public function encerrarRecolhimento(int $businessId, int $userId, int $loteId, string $motivo): array
    {
        return $this->mudar($businessId, $userId, $loteId, 'recolhido_em', false, 'recolhimento_encerrado', $motivo);
    }

    /** @return array{saldo: float, novo: bool} */
    public function isolar(int $businessId, int $userId, int $loteId, string $motivo): array
    {
        return $this->mudar($businessId, $userId, $loteId, 'isolado_em', true, 'isolado', $motivo);
    }

    /** @return array{saldo: float, novo: bool} */
    public function liberarTemperatura(int $businessId, int $userId, int $loteId, string $motivo): array
    {
        return $this->mudar($businessId, $userId, $loteId, 'isolado_em', false, 'temperatura_liberada', $motivo);
    }

    /**
     * Sem termo, só os recolhidos. Com termo, qualquer lote que tenha aquele pedaço, sem ligar para espaço, ponto e traço.
     *
     * @return list<array{id: int, material: string, medida: string, lote: string, fabricante: ?string, validade: ?string, saldo: float, recolhido: bool, isolado: bool, pacientes: int}>
     */
    public function buscar(int $businessId, string $termo = '', int $limite = 30): array
    {
        $limpo = (string) preg_replace('/[\s.\-\/]/', '', $termo);
        if ($termo !== '' && $limpo === '') {
            return [];
        }
        $linhas = DB::table('clinica_material_lotes as l')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->leftJoin('clinica_material_movimentos as x', 'x.lote_id', '=', 'l.id')->where('l.business_id', $businessId)
            ->when($limpo === '', fn ($q) => $q->whereNotNull('l.recolhido_em'), fn ($q) => $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(l.lote, ' ', ''), '.', ''), '-', ''), '/', '') LIKE ?", ['%'.addcslashes($limpo, '%_\\').'%']))
            ->groupBy('l.id', 'm.nome', 'm.medida', 'l.lote', 'l.fabricante', 'l.validade', 'l.recolhido_em', 'l.isolado_em')->orderBy('m.nome')->orderBy('l.lote')->limit($limite)
            ->get(['l.id', 'm.nome', 'm.medida', 'l.lote', 'l.fabricante', 'l.validade', 'l.recolhido_em', 'l.isolado_em', DB::raw('COALESCE(SUM(x.quantidade), 0) as saldo')]);
        $pacientes = $this->usos($businessId, $linhas->pluck('id')->map(fn ($i) => (int) $i)->all());

        return $linhas->map(fn ($l) => ['id' => (int) $l->id, 'material' => (string) $l->nome, 'medida' => (string) $l->medida, 'lote' => (string) $l->lote, 'fabricante' => $l->fabricante, 'validade' => $l->validade, 'saldo' => (float) $l->saldo,
            'recolhido' => $l->recolhido_em !== null, 'isolado' => $l->isolado_em !== null, 'pacientes' => count($pacientes[(int) $l->id] ?? [])])->values()->all();
    }

    /** @return array{entrou: float, usado: float, saldo: float, outras: float} entrou − usado − outras saídas = saldo */
    public function conta(int $businessId, int $loteId): array
    {
        $entrou = round((float) DB::table('clinica_material_movimentos')->where('business_id', $businessId)->where('lote_id', $loteId)->whereIn('motivo', ['entrada', 'estorno: entrada'])->sum('quantidade'), 3);
        $saldo = round((float) DB::table('clinica_material_movimentos')->where('business_id', $businessId)->where('lote_id', $loteId)->sum('quantidade'), 3);
        $usado = round(array_sum(array_column($this->usos($businessId, [$loteId])[$loteId] ?? [], 'quantidade')), 3);

        return ['entrou' => $entrou, 'usado' => $usado, 'saldo' => $saldo, 'outras' => round($entrou - $usado - $saldo, 3)];
    }

    /** @return list<array{id: int, nome: string, celular: ?string, vezes: int, quantidade: float, ultima: string, avisado_em: ?string}> quem ainda falta avisar primeiro */
    public function pacientes(int $businessId, int $loteId): array
    {
        $usos = $this->usos($businessId, [$loteId])[$loteId] ?? [];
        $fichas = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', array_keys($usos))->get(['id', 'name', 'mobile'])->keyBy('id');
        $avisos = DB::table('clinica_lote_avisos')->where('business_id', $businessId)->where('lote_id', $loteId)->pluck('created_at', 'contact_id');
        $saida = [];
        foreach ($usos as $contato => $u) {
            $f = $fichas[$contato] ?? null;
            $saida[] = ['id' => $contato, 'nome' => (string) ($f->name ?? 'Ficha não encontrada'), 'celular' => $f?->mobile, 'vezes' => $u['vezes'], 'quantidade' => $u['quantidade'], 'ultima' => $u['ultima'], 'avisado_em' => isset($avisos[$contato]) ? (string) $avisos[$contato] : null];
        }
        usort($saida, fn (array $a, array $b) => [$a['avisado_em'] !== null, $a['nome']] <=> [$b['avisado_em'] !== null, $b['nome']]);

        return $saida;
    }

    /** Anota que o paciente foi avisado. Só quem usou o lote; repetir não grava de novo. */
    public function avisado(int $businessId, int $userId, int $loteId, int $contactId): void
    {
        if (! isset($this->usos($businessId, [$loteId])[$loteId][$contactId])) {
            throw new DomainException('Este paciente não está na lista do lote.');
        }
        DB::table('clinica_lote_avisos')->insertOrIgnore(['business_id' => $businessId, 'lote_id' => $loteId, 'contact_id' => $contactId, 'user_id' => $userId, 'created_at' => now()]);
    }

    /**
     * Consulta reaberta e dose estornada não contam: o material voltou.
     *
     * @param  list<int>  $lotes
     * @return array<int, array<int, array{vezes: int, quantidade: float, ultima: string}>> lote → paciente → uso
     */
    private function usos(int $businessId, array $lotes): array
    {
        if ($lotes === []) {
            return [];
        }
        $consultas = DB::table('clinica_material_movimentos as x')->join('clinica_consultas as c', 'c.id', '=', 'x.consulta_id')->where('x.business_id', $businessId)->where('c.business_id', $businessId)->whereIn('x.lote_id', $lotes)
            ->groupBy('x.lote_id', 'c.id', 'c.contact_id', 'c.inicio')->havingRaw('SUM(x.quantidade) < 0')->get(['x.lote_id', 'c.contact_id', 'c.inicio as em', DB::raw('-SUM(x.quantidade) as q')]);
        $doses = DB::table('clinica_lancamentos as a')->leftJoin('clinica_lancamentos as e', 'e.estorno_de', '=', 'a.id')->where('a.business_id', $businessId)->whereIn('a.lote_id', $lotes)
            ->where('a.tipo', LancamentosPorLote::USO)->whereNotNull('a.contact_id')->whereNull('e.id')->get(['a.lote_id', 'a.contact_id', 'a.quando as em', DB::raw('-a.quantidade as q')]);
        $saida = [];
        foreach ($consultas->concat($doses) as $u) {
            $p = $saida[(int) $u->lote_id][(int) $u->contact_id] ?? ['vezes' => 0, 'quantidade' => 0.0, 'ultima' => ''];
            $saida[(int) $u->lote_id][(int) $u->contact_id] = ['vezes' => $p['vezes'] + 1, 'quantidade' => round($p['quantidade'] + (float) $u->q, 3), 'ultima' => max($p['ultima'], substr((string) $u->em, 0, 10))];
        }

        return $saida;
    }

    /** @return array{saldo: float, novo: bool} `novo` é falso quando o lote já estava assim */
    private function mudar(int $businessId, int $userId, int $loteId, string $coluna, bool $bloquear, string $evento, string $motivo): array
    {
        if (mb_strlen(trim($motivo)) < 3) {
            throw new DomainException('Escreva o motivo.');
        }

        return DB::transaction(function () use ($businessId, $userId, $loteId, $coluna, $bloquear, $evento, $motivo) {
            $l = $this->materiais->travarLote($businessId, $loteId);
            if ($l[$coluna === 'recolhido_em' ? 'recolhido' : 'isolado'] === $bloquear) {
                return ['saldo' => $l['saldo'], 'novo' => false];
            }
            DB::table('clinica_material_lotes')->where('business_id', $businessId)->where('id', $loteId)->update([$coluna => $bloquear ? now() : null, 'updated_at' => now()]);
            DB::table('clinica_lote_eventos')->insert(['business_id' => $businessId, 'lote_id' => $loteId, 'tipo' => $evento, 'motivo' => mb_substr(trim($motivo), 0, 200), 'saldo' => $l['saldo'], 'user_id' => $userId, 'created_at' => now()]);

            return ['saldo' => $l['saldo'], 'novo' => true];
        });
    }
}
