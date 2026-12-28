<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Transporte;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeMdfe;

/**
 * MDF-e e CT-e em rascunho (US-FISCAL-029 fatia 1 · ADR 0444).
 *
 * Lista as NF-e que pedem MDF-e e grava os rascunhos. NÃO transmite: numeração, assinatura e
 * envio à SEFAZ são da fatia de emissão (sped-mdfe / sped-cte), atrás de flag própria.
 *
 * Multi-tenant Tier 0 (ADR 0093): todo método recebe `$businessId` e filtra por ele, além do
 * global scope dos models — funciona também fora de request (fila, comando).
 */
class TransporteRascunhoService
{
    /** Janela das NF-e candidatas ao MDF-e: a carga sai logo depois da nota. */
    public const DIAS_CANDIDATAS = 30;

    /**
     * NF-e (modelo 55) autorizadas nos últimos 30 dias, com destino fora do município de saída e
     * sem MDF-e aberto (rascunho ou autorizado).
     *
     * Cada item: id, numero, serie, cliente, destino ("cidade/UF"), uf_destino e emitido_em.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function notasSemMdfe(int $businessId): Collection
    {
        $presas = DB::table('nfe_mdfe_notas as mn')
            ->join('nfe_mdfes as m', 'm.id', '=', 'mn.mdfe_id')
            ->where('mn.business_id', $businessId)
            ->whereIn('m.status', NfeMdfe::STATUS_ABERTOS)
            ->pluck('mn.nfe_emissao_id');

        // O @var fixa o tipo: Collection não é covariante e o PHPStan recusa o formato inferido
        // do map() contra o @return.
        /** @var Collection<int, array<string, mixed>> $notas */
        $notas = DB::table('nfe_emissoes as e')
            ->join('transactions as t', function ($j) {
                $j->on('t.id', '=', 'e.transaction_id')->on('t.business_id', '=', 'e.business_id');
            })
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->leftJoin('business_locations as l', 'l.id', '=', 't.location_id')
            ->where('e.business_id', $businessId)
            ->where('e.modelo', '55')
            ->where('e.status', 'autorizada')
            ->whereNull('e.deleted_at')
            ->where('e.emitido_em', '>=', now()->subDays(self::DIAS_CANDIDATAS))
            ->whereNotIn('e.id', $presas)
            ->orderByDesc('e.emitido_em')
            ->limit(200)
            ->get([
                'e.id', 'e.numero', 'e.serie', 'e.emitido_em',
                'c.name as cliente', 'c.supplier_business_name as empresa',
                'c.city as cidade_dest', 'c.state as uf_dest',
                'l.city as cidade_orig', 'l.state as uf_orig',
            ])
            ->filter(fn ($n) => $this->foraDoMunicipio($n->cidade_orig, $n->uf_orig, $n->cidade_dest, $n->uf_dest))
            ->map(fn ($n) => [
                'id'         => (int) $n->id,
                'numero'     => (int) $n->numero,
                'serie'      => (string) $n->serie,
                'cliente'    => (string) ($n->empresa ?: $n->cliente ?: '—'),
                'destino'    => trim(($n->cidade_dest ?? '').'/'.($n->uf_dest ?? ''), '/'),
                'uf_destino' => $n->uf_dest ? Str::upper((string) $n->uf_dest) : null,
                'emitido_em' => $n->emitido_em !== null ? (string) $n->emitido_em : null,
            ])
            ->values();

        return $notas;
    }

    /**
     * Sem cidade de destino não dá para afirmar que fica no município: a nota aparece, e quem
     * monta a carga decide. Mesma cidade e mesma UF (sem acento/caixa) fica de fora.
     */
    public function foraDoMunicipio(?string $cidadeOrig, ?string $ufOrig, ?string $cidadeDest, ?string $ufDest): bool
    {
        if (blank($cidadeDest) || blank($cidadeOrig)) {
            return true;
        }
        $norm = fn (?string $s) => Str::lower(Str::ascii(trim((string) $s)));

        return $norm($cidadeOrig) !== $norm($cidadeDest) || $norm($ufOrig) !== $norm($ufDest);
    }

    /**
     * Grava o MDF-e em rascunho com as notas escolhidas. Cada nota precisa estar na lista de
     * `notasSemMdfe` da MESMA empresa — nota de outra empresa ou já presa a outro MDF-e é recusada.
     *
     * @param  array<string, mixed>  $dados  validados pelo controller
     * @param  list<int>  $nfeIds
     */
    public function criarMdfe(int $businessId, array $dados, array $nfeIds, ?int $userId = null): NfeMdfe
    {
        $nfeIds = array_values(array_unique(array_map('intval', $nfeIds)));
        $livres = $this->notasSemMdfe($businessId)->pluck('id')->all();
        $recusadas = array_diff($nfeIds, $livres);
        if ($nfeIds === [] || $recusadas !== []) {
            throw ValidationException::withMessages([
                'nfe_ids' => $nfeIds === []
                    ? 'Escolha ao menos uma NF-e para a carga.'
                    : 'Há nota que não pode entrar neste MDF-e (de outra empresa, fora da janela ou já em outro MDF-e).',
            ]);
        }

        return DB::transaction(function () use ($businessId, $dados, $nfeIds, $userId) {
            $mdfe = NfeMdfe::create([
                'business_id'            => $businessId,
                'serie'                  => '1',
                'status'                 => NfeMdfe::STATUS_RASCUNHO,
                'uf_carregamento'        => Str::upper($dados['uf_carregamento']),
                'municipio_carregamento' => $dados['municipio_carregamento'],
                'ufs_percurso'           => array_values(array_map([Str::class, 'upper'], $dados['ufs_percurso'] ?? [])),
                'uf_descarregamento'     => Str::upper($dados['uf_descarregamento']),
                'placa'                  => Str::upper(str_replace('-', '', $dados['placa'])),
                'tara_kg'                => (int) $dados['tara_kg'],
                'condutor_nome'          => $dados['condutor_nome'],
                'condutor_cpf'           => isset($dados['condutor_cpf']) ? preg_replace('/\D/', '', (string) $dados['condutor_cpf']) : null,
                'peso_bruto_kg'          => $dados['peso_bruto_kg'],
                'tipo_rodado'            => $dados['tipo_rodado'] ?? null,
                'tipo_carroceria'        => $dados['tipo_carroceria'] ?? null,
                'created_by'             => $userId,
            ]);
            $mdfe->notas()->attach(array_fill_keys($nfeIds, ['business_id' => $businessId]));

            return $mdfe;
        });
    }

    /**
     * Grava o CT-e em rascunho. Remetente e destinatário precisam ser contatos da empresa.
     *
     * @param  array<string, mixed>  $dados  validados pelo controller
     */
    public function criarCte(int $businessId, array $dados, ?int $userId = null): NfeCte
    {
        $ids = [(int) $dados['remetente_contact_id'], (int) $dados['destinatario_contact_id']];
        $outros = array_filter([(int) ($dados['expedidor_contact_id'] ?? 0), (int) ($dados['recebedor_contact_id'] ?? 0)]);
        $todos = array_unique([...$ids, ...$outros]);
        $daEmpresa = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $todos)->count();
        if ($daEmpresa !== count($todos)) {
            throw ValidationException::withMessages([
                'remetente_contact_id' => 'Quem envia, quem recebe e os outros participantes precisam ser contatos desta empresa.',
            ]);
        }

        return NfeCte::create([
            'business_id'             => $businessId,
            'serie'                   => '1',
            'status'                  => 'rascunho',
            'tomador'                 => $dados['tomador'],
            'remetente_contact_id'    => $ids[0],
            'destinatario_contact_id' => $ids[1],
            'cfop'                    => $dados['cfop'],
            'municipio_inicio'        => $dados['municipio_inicio'],
            'municipio_fim'           => $dados['municipio_fim'],
            'produto_predominante'    => $dados['produto_predominante'],
            'valor_carga'             => $dados['valor_carga'],
            'chave_nfe_44'            => $dados['chave_nfe_44'] ?? null,
            'expedidor_contact_id'    => ($dados['expedidor_contact_id'] ?? null) ?: null,
            'recebedor_contact_id'    => ($dados['recebedor_contact_id'] ?? null) ?: null,
            'rntrc'                   => $dados['rntrc'] ?? null,
            'peso_kg'                 => $dados['peso_kg'] ?? null,
            'valor_prestacao'         => $dados['valor_prestacao'] ?? null,
            'cst_icms'                => $dados['cst_icms'] ?? null,
            'aliquota_icms'           => $dados['aliquota_icms'] ?? null,
            'created_by'              => $userId,
        ]);
    }
}
