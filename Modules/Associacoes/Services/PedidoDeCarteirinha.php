<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acompanhamento do pedido da carteirinha (US-ASSOC-019 · [W] 2026-12-02).
 *
 * Seis etapas: pedido → documentos → UBS → avaliação → laudo → carteirinha (CIPF/FCEE). A associação
 * marca a etapa e deixa um recado; a associada vê pelo link + PIN. Só a etapa, as datas e o recado
 * ficam aqui: laudo e documentos clínicos nunca (ADR 0463 D3).
 */
class PedidoDeCarteirinha
{
    /** @var array<int, array{titulo: string, dica: string}> */
    public const ETAPAS = [
        1 => ['titulo' => 'Pedido feito', 'dica' => 'A associação registrou o seu pedido.'],
        2 => ['titulo' => 'Documentos entregues', 'dica' => 'Laudo médico com o CID M79.7, documento com foto, CPF e comprovante de residência.'],
        3 => ['titulo' => 'Encaminhada pela UBS', 'dica' => 'Peça na UBS o encaminhamento para a avaliação.'],
        4 => ['titulo' => 'Avaliação biopsicossocial', 'dica' => 'Dois profissionais de áreas diferentes, um deles médico, avaliam você.'],
        5 => ['titulo' => 'Laudo pronto', 'dica' => 'A associação confere o laudo antes de enviar.'],
        6 => ['titulo' => 'Carteirinha emitida', 'dica' => 'A FCEE emite a sua carteirinha (CIPF).'],
    ];

    /** Documentos que a associada leva para o pedido da carteirinha (etapa 2 do PedidoDeCarteirinha). */
    public const DOCUMENTOS_CARTEIRINHA = [
        'laudo' => 'Laudo médico com o CID M79.7',
        'foto' => 'Documento com foto',
        'cpf' => 'CPF',
        'residencia' => 'Comprovante de residência',
    ];

    /** Validade de cada documento da carteirinha (canvas AssocAssociadaDocs · coluna Validade). Texto fixo. */
    public const VALIDADE_CARTEIRINHA = [
        'laudo' => 'A do laudo',
        'foto' => 'Não vence',
        'cpf' => 'Não vence',
        'residencia' => '90 dias da emissão',
    ];

    /**
     * Datas das etapas depois de mudar para $etapa: a etapa nova ganha a data de hoje (se ainda não
     * tinha); as de depois são limpas (voltar uma etapa desfaz as seguintes).
     *
     * @param  array<int|string, string|null>  $datas
     * @return array<int, string|null>
     */
    public static function datas(array $datas, int $etapa, string $hoje): array
    {
        $saida = [];
        foreach (array_keys(self::ETAPAS) as $n) {
            $atual = $datas[$n] ?? $datas[(string) $n] ?? null;
            if ($n < $etapa) {
                $saida[$n] = $atual;
            } elseif ($n === $etapa) {
                $saida[$n] = $atual ?? $hoje;
            } else {
                $saida[$n] = null;
            }
        }

        return $saida;
    }

    public function registrar(int $businessId, int $associadaId, int $etapa, ?string $recado): void
    {
        $atual = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)->first();
        $datas = self::datas($atual ? (array) json_decode((string) $atual->datas, true) : [], $etapa, now()->toDateString());
        DB::table('assoc_carteirinhas')->updateOrInsert(
            ['business_id' => $businessId, 'associada_id' => $associadaId],
            ['etapa' => $etapa, 'datas' => json_encode($datas), 'recado' => $recado, 'updated_at' => now(), 'created_at' => $atual->created_at ?? now()],
        );
    }

    /**
     * Para o portal e para a ficha: null quando não há pedido.
     *
     * @return array{etapa: int, etapas: list<array{n: int, titulo: string, dica: string, data: string|null}>, recado: string|null}|null
     */
    public function daAssociada(int $businessId, int $associadaId): ?array
    {
        if (! Schema::hasTable('assoc_carteirinhas')) {
            return null;
        }
        $l = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)->first();
        if ($l === null) {
            return null;
        }
        $datas = (array) json_decode((string) $l->datas, true);
        $etapas = [];
        foreach (self::ETAPAS as $n => $e) {
            $etapas[] = ['n' => $n, 'titulo' => $e['titulo'], 'dica' => $e['dica'], 'data' => $datas[$n] ?? $datas[(string) $n] ?? null];
        }

        return ['etapa' => (int) $l->etapa, 'etapas' => $etapas, 'recado' => $l->recado];
    }

    /**
     * Etapa de cada associada da lista, numa consulta.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function etapas(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('assoc_carteirinhas')) {
            return [];
        }

        return DB::table('assoc_carteirinhas')->where('business_id', $businessId)->whereIn('associada_id', $ids)
            ->pluck('etapa', 'associada_id')->map(fn ($e) => (int) $e)->all();
    }

    /** Etapa da emissão da carteirinha (a última): só nela se marca o lançamento no Argus. */
    public const ETAPA_EMISSAO = 6;

    /**
     * A pessoa da associação marca que lançou o pedido no Argus (US-ASSOC-010). Sem integração: o
     * sistema só guarda que foi feito, quando e por quem. Só na etapa da emissão; marcar de novo não
     * troca a data da primeira marcação.
     */
    public function marcarArgus(int $businessId, int $associadaId, int $userId): bool
    {
        if (! Schema::hasTable('assoc_carteirinhas') || ! Schema::hasColumn('assoc_carteirinhas', 'argus_lancado_em')) {
            return false;
        }

        return DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)
            ->where('etapa', self::ETAPA_EMISSAO)->whereNull('argus_lancado_em')
            ->update(['argus_lancado_em' => now(), 'argus_lancado_por' => $userId, 'updated_at' => now()]) > 0
            || DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)
                ->where('etapa', self::ETAPA_EMISSAO)->whereNotNull('argus_lancado_em')->exists();
    }

    /**
     * Data do lançamento no Argus de cada associada da lista (Y-m-d), numa consulta.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function argus(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('assoc_carteirinhas') || ! Schema::hasColumn('assoc_carteirinhas', 'argus_lancado_em')) {
            return [];
        }

        return DB::table('assoc_carteirinhas')->where('business_id', $businessId)->whereIn('associada_id', $ids)
            ->whereNotNull('argus_lancado_em')->pluck('argus_lancado_em', 'associada_id')
            ->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    /**
     * Checklist dos documentos da carteirinha pela etapa do pedido: da etapa 2 em diante,
     * entregues; sem pedido ou na etapa 1, faltando.
     *
     * @return list<array{chave: string, titulo: string, entregue: bool, validade: string}>
     */
    public static function documentos(?int $etapa): array
    {
        $entregue = $etapa !== null && $etapa >= 2;
        $out = [];
        foreach (self::DOCUMENTOS_CARTEIRINHA as $chave => $titulo) {
            $out[] = ['chave' => $chave, 'titulo' => $titulo, 'entregue' => $entregue, 'validade' => self::VALIDADE_CARTEIRINHA[$chave]];
        }

        return $out;
    }

    /**
     * "Pedir documentos que faltam" (US-ASSOC-037 · canvas AssocAssociadaDocs): mensagem pronta e
     * link wa.me para a equipe copiar ou abrir. O sistema NÃO envia. Só sai com WhatsApp autorizado
     * pela própria associada e quando falta algum documento; senão, null.
     *
     * @param  list<array{chave: string, titulo: string, entregue: bool}>  $documentos
     * @return array{mensagem: string, link: string}|null
     */
    public static function pedidoDeDocumentos(string $nome, array $documentos, bool $whatsappAutorizado): ?array
    {
        $faltam = array_values(array_map(static fn (array $d) => mb_strtolower($d['titulo']), array_filter($documentos, static fn (array $d) => ! $d['entregue'])));
        if (! $whatsappAutorizado || $faltam === []) {
            return null;
        }
        $primeiro = trim((string) strtok(trim($nome), ' '));
        $lista = count($faltam) === 1 ? $faltam[0] : implode(', ', array_slice($faltam, 0, -1)).' e '.$faltam[count($faltam) - 1];
        $mensagem = sprintf(
            'Olá%s. Para a sua carteirinha %s: %s. Envie a foto ou o PDF pelo portal.',
            $primeiro !== '' ? ', '.$primeiro : '',
            count($faltam) === 1 ? 'falta 1 documento' : 'faltam '.count($faltam).' documentos',
            $lista,
        );

        return ['mensagem' => $mensagem, 'link' => 'https://wa.me/?text='.rawurlencode($mensagem)];
    }
}
