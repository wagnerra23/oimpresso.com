<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\InstalacaoComprovante;
use Modules\ComunicacaoVisual\Entities\ItemDoPortfolio;
use Modules\ComunicacaoVisual\Entities\LinkDoCliente;

/**
 * A foto do trabalho só entra no portfólio com o sim do cliente pelo link (US-COMVIS-071). Tirar do portfólio é responder
 * não a um pedido novo. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class Portfolio
{
    public function __construct(private readonly LinksDoCliente $links) {}

    /** @return array{id: int, link: string} */
    public function pedir(int $businessId, int $osId, string $titulo, ?int $userId): array
    {
        DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(ItemDoPortfolio::class, [$osId]);
        if (trim($titulo) === '') {
            throw new \DomainException('Dê um nome ao trabalho, sem o nome do cliente se ele não quiser aparecer.');
        }
        if ($this->fotos($businessId, [$osId]) === []) {
            throw new \DomainException('A OS não tem foto da instalação concluída para mostrar.');
        }
        $p = ItemDoPortfolio::query()->where('comvis_portfolio.business_id', $businessId)->where('os_id', $osId)->first() ?? new ItemDoPortfolio(['business_id' => $businessId, 'os_id' => $osId, 'user_id' => $userId]);
        $p->fill(['titulo' => mb_substr(trim($titulo), 0, 120), 'situacao' => 'pedido', 'autorizado_por' => null, 'autorizado_em' => null])->save();

        return ['id' => (int) $p->id, 'link' => $this->links->gerar($businessId, 'portfolio', (int) $p->id, 30, $userId)];
    }

    public function decidir(LinkDoCliente $link, bool $aceita, string $nome, ?string $ip): void
    {
        DB::transaction(function () use ($link, $aceita, $nome, $ip) {
            $p = $this->achar((int) $link->business_id, (int) $link->ref_id);
            if ($p->situacao !== 'pedido') {
                throw new \DomainException('Este pedido já foi respondido.');
            }
            $p->forceFill(['situacao' => $aceita ? 'autorizado' : 'recusado', 'autorizado_por' => mb_substr(trim($nome), 0, 120), 'autorizado_em' => now()])->save();
            $this->links->responder($link, $nome, $ip);
        });
    }

    /** Só o que o cliente autorizou. @return list<array{id: int, titulo: string, autorizado_por: string|null, fotos: list<array{tipo: string, comprovante_id: int}>}> */
    public function autorizados(int $businessId): array
    {
        $itens = ItemDoPortfolio::query()->where('comvis_portfolio.business_id', $businessId)->where('situacao', 'autorizado')->orderByDesc('autorizado_em')->get();
        $fotos = $this->fotos($businessId, $itens->pluck('os_id')->all());

        return $itens->map(fn (ItemDoPortfolio $p) => ['id' => (int) $p->id, 'titulo' => $p->titulo, 'autorizado_por' => $p->autorizado_por, 'fotos' => $fotos[$p->os_id] ?? []])->all();
    }

    public function achar(int $businessId, int $id): ItemDoPortfolio
    {
        // SUPERADMIN: withoutGlobalScopes pois também é lido pela página pública; o business_id é sempre filtrado.
        return ItemDoPortfolio::query()->withoutGlobalScopes()->where('business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(ItemDoPortfolio::class, [$id]);
    }

    /** Antes e depois da última instalação concluída de cada OS. @param list<int> $osIds @return array<int, list<array{tipo: string, comprovante_id: int}>> */
    public function fotos(int $businessId, array $osIds): array
    {
        $saida = [];
        foreach (DB::table('cv_instalacao_comprovantes as c')->join('cv_instalacoes as i', fn ($j) => $j->on('i.id', '=', 'c.instalacao_id')->on('i.business_id', '=', 'c.business_id'))
            ->where('c.business_id', $businessId)->whereIn('i.os_id', $osIds)->where('i.status', 'concluida')->whereNull('i.deleted_at')->whereIn('c.tipo', ['foto_antes', 'foto_depois'])->orderBy('c.id')->get(['c.id', 'c.tipo', 'i.os_id']) as $f) {
            $saida[(int) $f->os_id][$f->tipo] = ['tipo' => $f->tipo, 'comprovante_id' => (int) $f->id];
        }

        return array_map(fn ($f) => array_values(array_filter([$f['foto_antes'] ?? null, $f['foto_depois'] ?? null])), $saida);
    }

    /** @return array{corpo: string, tipo: string, nome: string}|null */
    public function conteudo(int $businessId, int $comprovanteId): ?array
    {
        $arquivo = DB::table('arquivos')->where('business_id', $businessId)->where('arquivable_type', InstalacaoComprovante::class)->where('arquivable_id', $comprovanteId)->whereNull('deleted_at')->max('id');

        return $arquivo === null ? null : app(\App\Contracts\Arquivos\AnexosDoApp::class)->conteudo($businessId, (int) $arquivo);
    }
}
