<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\PendenciaDaOs;

/**
 * O que falta antes de instalar (US-COMVIS-029). Só trava com a função "pendencias" ligada na empresa.
 *
 *  local       parede pronta, ponto de energia, acesso      trava AGENDAR
 *  documento   licença, ART, autorização do shopping         trava AGENDAR; vence: a data tem de cobrir o dia
 *  seguranca   EPI, NR-35, área isolada                      trava CONCLUIR a instalação
 *  carga       o que a equipe leva                           trava CONCLUIR a instalação
 *
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class PendenciasDaOs
{
    public const NOMES = ['local' => 'no local do cliente', 'documento' => 'de documento', 'seguranca' => 'de segurança', 'carga' => 'da lista de carga'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    public function criar(int $businessId, int $osId, string $tipo, string $descricao, ?string $validade, ?int $userId): PendenciaDaOs
    {
        if (! in_array($tipo, PendenciaDaOs::TIPOS, true) || trim($descricao) === '') {
            throw new \DomainException('Diga o tipo e o que falta.');
        }
        Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->exists()
            || throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);

        return PendenciaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => $tipo,
            'descricao' => mb_substr(trim($descricao), 0, 255), 'validade' => $tipo === 'documento' ? $validade : null, 'user_id' => $userId]);
    }

    public function resolver(int $businessId, int $id, bool $resolvida, ?int $userId, ?string $validade = null): PendenciaDaOs
    {
        $p = PendenciaDaOs::query()->where('comvis_os_pendencias.business_id', $businessId)->whereKey($id)->first()
            ?? throw (new ModelNotFoundException)->setModel(PendenciaDaOs::class, [$id]);
        $p->forceFill(['resolvida_em' => $resolvida ? now() : null, 'resolvida_por' => $resolvida ? $userId : null]
            + ($validade !== null && $p->tipo === 'documento' ? ['validade' => $validade] : []))->save();

        return $p;
    }

    /** @throws \DomainException pendência do local ou de documento em aberto, ou documento vencido no dia */
    public function exigirParaAgendar(int $businessId, int $osId, CarbonInterface $dia): void
    {
        if (! $this->recursos->ligado($businessId, 'pendencias')) {
            return;
        }
        $this->exigir($businessId, $osId, ['local', 'documento'], 'agendar');
        $vencido = DB::table('comvis_os_pendencias')->where('business_id', $businessId)->where('os_id', $osId)->where('tipo', 'documento')
            ->whereNotNull('validade')->where('validade', '<', $dia->toDateString())->orderBy('id')->first(['descricao', 'validade']);
        if ($vencido !== null) {
            throw new \DomainException("\"{$vencido->descricao}\" vence em ".Carbon::parse($vencido->validade)->format('d/m/Y').', antes da instalação.');
        }
    }

    /** @throws \DomainException segurança ou carga sem conferir: a equipe não começa (US-COMVIS-064) */
    public function exigirParaComecar(int $businessId, int $osId): void
    {
        if ($this->recursos->ligado($businessId, 'pendencias')) {
            $this->exigir($businessId, $osId, ['seguranca', 'carga'], 'começar a instalação');
        }
    }

    /** @throws \DomainException segurança ou carga sem conferir */
    public function exigirParaConcluir(int $businessId, int $osId): void
    {
        if ($this->recursos->ligado($businessId, 'pendencias')) {
            $this->exigir($businessId, $osId, ['seguranca', 'carga'], 'concluir a instalação');
        }
    }

    /** @param list<string> $tipos */
    private function exigir(int $businessId, int $osId, array $tipos, string $acao): void
    {
        $aberta = DB::table('comvis_os_pendencias')->where('business_id', $businessId)->where('os_id', $osId)
            ->whereIn('tipo', $tipos)->whereNull('resolvida_em')->orderBy('id')->get(['tipo', 'descricao']);
        if ($aberta->isEmpty()) {
            return;
        }
        throw new \DomainException('Para '.$acao.' falta resolver: '
            .$aberta->map(fn ($p) => $p->descricao.' ('.self::NOMES[$p->tipo].')')->implode(', ').'.');
    }
}
