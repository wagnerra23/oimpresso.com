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

    /** @param array{numero?: ?string, responsavel?: ?string, hora_de?: ?string, hora_ate?: ?string} $dados do documento */
    public function criar(int $businessId, int $osId, string $tipo, string $descricao, ?string $validade, ?int $userId, array $dados = []): PendenciaDaOs
    {
        if (! in_array($tipo, PendenciaDaOs::TIPOS, true) || trim($descricao) === '') {
            throw new \DomainException('Diga o tipo e o que falta.');
        }
        Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->exists()
            || throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);

        return PendenciaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => $tipo,
            'descricao' => mb_substr(trim($descricao), 0, 255), 'validade' => $tipo === 'documento' ? $validade : null, 'user_id' => $userId] + ($tipo === 'documento' ? self::doDocumento($dados) : []));
    }

    /** @param array<string, ?string> $dados o que mudou no documento (número, responsável, horário permitido) */
    public function resolver(int $businessId, int $id, bool $resolvida, ?int $userId, ?string $validade = null, array $dados = []): PendenciaDaOs
    {
        $p = PendenciaDaOs::query()->where('comvis_os_pendencias.business_id', $businessId)->whereKey($id)->first()
            ?? throw (new ModelNotFoundException)->setModel(PendenciaDaOs::class, [$id]);
        $p->forceFill(['resolvida_em' => $resolvida ? now() : null, 'resolvida_por' => $resolvida ? $userId : null]
            + ($validade !== null && $p->tipo === 'documento' ? ['validade' => $validade] : []) + ($p->tipo === 'documento' ? self::doDocumento($dados) : []))->save();

        return $p;
    }

    /**
     * Horário do documento: os dois ou nenhum. "22:00 às 06:00" atravessa a noite.
     *
     * @param array<string, ?string> $d
     * @return array<string, ?string>
     */
    private static function doDocumento(array $d): array
    {
        $d = array_map(fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v), array_intersect_key($d, array_flip(['numero', 'responsavel', 'hora_de', 'hora_ate'])));
        if ((($d['hora_de'] ?? null) === null) !== (($d['hora_ate'] ?? null) === null) || (($d['hora_de'] ?? null) !== null && $d['hora_de'] === $d['hora_ate'])) {
            throw new \DomainException('Informe o começo e o fim do horário permitido.');
        }

        return $d;
    }

    /** @throws \DomainException o documento só permite outro horário */
    private function exigirHorario(int $businessId, int $osId, CarbonInterface $inicio, CarbonInterface $fim): void
    {
        foreach (DB::table('comvis_os_pendencias')->where('business_id', $businessId)->where('os_id', $osId)->where('tipo', 'documento')->whereNotNull('hora_de')->orderBy('id')->get(['descricao', 'hora_de', 'hora_ate']) as $doc) {
            $abre = Carbon::parse($inicio->toDateString().' '.$doc->hora_de);
            $abre = $abre->gt($inicio) ? $abre->subDay() : $abre;
            $fecha = Carbon::parse($abre->toDateString().' '.$doc->hora_ate);
            if ($fim->gt($fecha->lte($abre) ? $fecha->addDay() : $fecha)) {
                throw new \DomainException("\"{$doc->descricao}\" só permite trabalhar das {$doc->hora_de} às {$doc->hora_ate}.");
            }
        }
    }

    /** @throws \DomainException pendência do local ou de documento em aberto, documento vencido no dia ou fora do horário permitido */
    public function exigirParaAgendar(int $businessId, int $osId, CarbonInterface $dia, ?CarbonInterface $fim = null): void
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
        if ($fim !== null) {
            $this->exigirHorario($businessId, $osId, $dia, $fim);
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
