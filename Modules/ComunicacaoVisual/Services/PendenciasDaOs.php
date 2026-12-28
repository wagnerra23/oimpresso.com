<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\PendenciaDaOs;

/**
 * O que falta antes de instalar (US-COMVIS-029). Só trava com a função "pendencias" ligada na empresa.
 *
 *  local       parede pronta, ponto de energia, acesso      trava AGENDAR
 *  documento   licença, ART, autorização do shopping         trava AGENDAR; vence: a data tem de cobrir o dia
 *  seguranca   EPI, NR-35, área isolada                      trava a CHEGADA e CONCLUIR a instalação
 *  carga       o que a equipe leva                           trava a CHEGADA e CONCLUIR a instalação
 *
 * Segurança e carga valem por ida: o que uma equipe conferiu não aparece conferido para a outra, e remarcar pede de novo. O que
 * o coordenador marcou na ficha da OS vale para todas as idas.
 *
 * Documento renovado: vale o que cobre o dia. O vencido de mesmo nome sai da conta sozinho, sem precisar ser apagado.
 * Trocar a data ou apagar uma linha deixa quem, quando e o que era em "O que mudou".
 *
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class PendenciasDaOs
{
    public const NOMES = ['local' => 'no local do cliente', 'documento' => 'de documento', 'seguranca' => 'de segurança', 'carga' => 'da lista de carga'];

    /** O que a equipe confere no local, na própria tela da instalação. */
    public const DA_EQUIPE = ['seguranca', 'carga'];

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

    /** O que o orçamento deixou por conta do cliente (ponto de energia, licença) vira linha para conferir antes de agendar. Só com a função ligada. */
    public function doCombinado(int $businessId, int $osId, ?string $porConta, ?int $userId): void
    {
        if (trim((string) $porConta) === '' || ! $this->recursos->ligado($businessId, 'pendencias')) {
            return;
        }
        foreach (array_slice(array_filter(array_map(fn (string $l) => trim($l, " \t-.;"), preg_split('/\R|;/u', (string) $porConta) ?: [])), 0, 20) as $linha) {
            $this->criar($businessId, $osId, 'local', "Por conta do cliente: {$linha}", null, $userId);
        }
    }

    /** @param array<string, mixed> $dados o que mudou no documento (validade, número, responsável, horário permitido); o que não veio fica como está */
    public function resolver(int $businessId, int $id, bool $resolvida, ?int $userId, ?string $validade = null, array $dados = []): PendenciaDaOs
    {
        return DB::transaction(function () use ($businessId, $id, $resolvida, $userId, $validade, $dados) {
            $p = $this->achar($businessId, $id);
            $antes = $p->validade;
            $p->forceFill(($resolvida === ($p->resolvida_em !== null) ? [] : ['resolvida_em' => $resolvida ? now() : null, 'resolvida_por' => $resolvida ? $userId : null])
                + ($p->tipo === 'documento' && ($validade !== null || array_key_exists('validade', $dados)) ? ['validade' => $validade] : []) + ($p->tipo === 'documento' ? self::doDocumento($dados) : []))->save();
            if (! $resolvida && in_array($p->tipo, self::DA_EQUIPE, true)) { // desmarcada na ficha, deixa de valer em todas as idas
                foreach (Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->where('os_id', $p->os_id)->whereNotNull('conferencia_json')->lockForUpdate()->get() as $i) {
                    $i->forceFill(['conferencia_json' => array_diff_key($i->conferencia_json ?? [], [$id => true]) ?: null])->save();
                }
            }
            if ($p->validade?->toDateString() !== $antes?->toDateString()) {
                $this->anotar($p, 'documento_alterado', "{$p->descricao}: ".($antes === null ? 'não tinha validade' : 'valia até '.$antes->format('d/m/Y')).($p->validade === null ? ', agora sem validade' : ', agora vale até '.$p->validade->format('d/m/Y')), $userId);
            }

            return $p;
        });
    }

    /** Linha digitada errada ou que não vale mais. O que ela dizia fica em "O que mudou", com quem tirou. */
    public function apagar(int $businessId, int $id, ?int $userId): void
    {
        DB::transaction(function () use ($businessId, $id, $userId) {
            $p = $this->achar($businessId, $id);
            $this->anotar($p, 'pendencia_apagada', implode(', ', array_filter([$p->descricao.' ('.self::NOMES[$p->tipo].')', $p->numero ? "nº {$p->numero}" : null, $p->validade ? 'valia até '.$p->validade->format('d/m/Y') : null,
                $p->resolvida_em ? 'já resolvida' : 'em aberto'])), $userId);
            $p->delete();
        });
    }

    /** A equipe marca segurança e carga na tela da instalação dela. Local e documento são de quem cuida da OS. */
    public function conferirNaInstalacao(int $businessId, int $instalacaoId, int $id, bool $resolvida, ?int $userId): PendenciaDaOs
    {
        return DB::transaction(function () use ($businessId, $instalacaoId, $id, $resolvida, $userId) {
            $i = Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->whereKey($instalacaoId)->lockForUpdate()->first();
            $p = $this->achar($businessId, $id);
            if ($i === null || (int) $i->os_id !== (int) $p->os_id || ! in_array($p->tipo, self::DA_EQUIPE, true)) {
                throw (new ModelNotFoundException)->setModel(PendenciaDaOs::class, [$id]);
            }
            $i->forceFill(['conferencia_json' => ($resolvida ? [$id => ['em' => now()->toIso8601String(), 'por' => $userId]] : []) + array_diff_key($i->conferencia_json ?? [], [$id => true]) ?: null])->save();

            // Na ficha da OS a linha aparece resolvida enquanto alguma ida a conferiu.
            return $this->resolver($businessId, $id, $resolvida || $this->idasQueConferiram($businessId, (int) $p->os_id)->has($id), $userId);
        });
    }

    /** Remarcada, a equipe confere de novo no dia: o cinto e a carga daquele dia não são os deste. */
    public function novaIda(int $businessId, Instalacao $i): void
    {
        foreach (array_keys($i->conferencia_json ?? []) as $id) {
            if (PendenciaDaOs::query()->where('comvis_os_pendencias.business_id', $businessId)->whereKey($id)->exists()) {
                $this->conferirNaInstalacao($businessId, (int) $i->id, (int) $id, false, null);
            }
        }
        $i->refresh();
    }

    /** @return Collection<int, bool> pendências conferidas em alguma ida da OS */
    private function idasQueConferiram(int $businessId, int $osId): Collection
    {
        return DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->whereNull('deleted_at')->whereNotNull('conferencia_json')->pluck('conferencia_json')
            ->flatMap(fn ($j) => array_keys(json_decode((string) $j, true) ?: []))->mapWithKeys(fn ($id) => [(int) $id => true]);
    }

    /** @return list<array{id: int, tipo: string, descricao: string, resolvida: bool, por: string|null, em: string|null}> como está nesta ida */
    public function daEquipe(int $businessId, int $instalacaoId): array
    {
        $i = ! $this->recursos->ligado($businessId, 'pendencias') ? null : DB::table('cv_instalacoes')->where('business_id', $businessId)->where('id', $instalacaoId)->whereNotNull('os_id')->first(['os_id', 'conferencia_json']);
        if ($i === null) {
            return [];
        }
        $nesta = json_decode((string) $i->conferencia_json, true) ?: [];
        $emAlguma = $this->idasQueConferiram($businessId, (int) $i->os_id);
        $linhas = DB::table('comvis_os_pendencias')->where('business_id', $businessId)->where('os_id', $i->os_id)->whereIn('tipo', self::DA_EQUIPE)->orderBy('id')->get(['id', 'tipo', 'descricao', 'resolvida_em', 'resolvida_por'])
            // Marcada só na ficha da OS vale para todas as idas; marcada numa ida, vale para aquela.
            ->map(fn ($p) => [$p, $nesta[$p->id] ?? ($p->resolvida_em !== null && ! $emAlguma->has((int) $p->id) ? ['em' => $p->resolvida_em, 'por' => $p->resolvida_por] : null)]);
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $linhas->map(fn ($l) => $l[1]['por'] ?? null)->filter()->unique()->all())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $linhas->map(function (array $l) use ($nomes) {
            [$p, $ok] = $l;
            $u = $ok === null ? null : $nomes->get($ok['por']);

            return ['id' => (int) $p->id, 'tipo' => (string) $p->tipo, 'descricao' => (string) $p->descricao, 'resolvida' => $ok !== null,
                'por' => $u === null ? null : (trim($u->first_name.' '.$u->last_name) ?: null), 'em' => $ok === null ? null : Carbon::parse($ok['em'])->toIso8601String()];
        })->all();
    }

    private function achar(int $businessId, int $id): PendenciaDaOs
    {
        return PendenciaDaOs::query()->where('comvis_os_pendencias.business_id', $businessId)->whereKey($id)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(PendenciaDaOs::class, [$id]);
    }

    private function anotar(PendenciaDaOs $p, string $tipo, string $texto, ?int $userId): void
    {
        MudancaDaOs::create(['business_id' => (int) $p->business_id, 'os_id' => (int) $p->os_id, 'tipo' => $tipo, 'motivo' => mb_substr($texto, 0, 500), 'valor_cobrar' => 0,
            'dados_json' => ['pendencia' => $p->only(['id', 'tipo', 'descricao', 'numero', 'responsavel', 'hora_de', 'hora_ate']) + ['validade' => $p->validade?->toDateString()]], 'user_id' => $userId]);
    }

    /**
     * Os documentos que contam no dia: o vencido sai quando há outro de mesmo nome que cobre o dia.
     *
     * @param  Collection<int, \stdClass>  $docs
     * @return Collection<int, \stdClass>
     */
    public static function documentosQueValem(Collection $docs, string $dia): Collection
    {
        $vence = fn (object $d): bool => $d->validade !== null && substr((string) $d->validade, 0, 10) < $dia;
        $cobertos = $docs->reject($vence)->map(fn (object $d) => PlanilhaDaRede::chave((string) $d->descricao))->flip();

        return $docs->reject(fn (object $d) => $vence($d) && $cobertos->has(PlanilhaDaRede::chave((string) $d->descricao)))->values();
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

    /** @param Collection<int, \stdClass> $docs @throws \DomainException o documento só permite outro horário */
    private static function exigirHorario(Collection $docs, CarbonInterface $inicio, CarbonInterface $fim): void
    {
        foreach ($docs->whereNotNull('hora_de') as $doc) {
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
        $todas = DB::table('comvis_os_pendencias')->where('business_id', $businessId)->where('os_id', $osId)->whereIn('tipo', ['local', 'documento'])->orderBy('id')->get(['tipo', 'descricao', 'validade', 'resolvida_em', 'hora_de', 'hora_ate']);
        $docs = self::documentosQueValem($todas->where('tipo', 'documento'), $dia->toDateString());
        self::recusarAbertas($todas->where('tipo', 'local')->concat($docs)->whereNull('resolvida_em'), 'agendar');
        $vencido = $docs->first(fn (object $d) => $d->validade !== null && substr((string) $d->validade, 0, 10) < $dia->toDateString());
        if ($vencido !== null) {
            $em = Carbon::parse($vencido->validade);
            throw new \DomainException("\"{$vencido->descricao}\" ".($em->lt(Carbon::today()) ? 'venceu' : 'vence').' em '.$em->format('d/m/Y').', antes da instalação. Troque a data na OS, em Antes de instalar, ou inclua o documento renovado.');
        }
        if ($fim !== null) {
            self::exigirHorario($docs, $dia, $fim);
        }
    }

    /** @throws \DomainException segurança ou carga sem conferir: a equipe não começa (US-COMVIS-064) */
    public function exigirParaComecar(int $businessId, int $instalacaoId): void
    {
        $this->exigirDaEquipe($businessId, $instalacaoId, 'começar a instalação');
    }

    /** @throws \DomainException segurança ou carga sem conferir */
    public function exigirParaConcluir(int $businessId, int $instalacaoId): void
    {
        $this->exigirDaEquipe($businessId, $instalacaoId, 'concluir a instalação');
    }

    private function exigirDaEquipe(int $businessId, int $instalacaoId, string $acao): void
    {
        self::recusarAbertas(collect($this->daEquipe($businessId, $instalacaoId))->where('resolvida', false)->map(fn (array $p) => (object) $p)->values(), $acao);
    }

    /** @param Collection<int, covariant \stdClass> $aberta */
    private static function recusarAbertas(Collection $aberta, string $acao): void
    {
        if ($aberta->isEmpty()) {
            return;
        }
        throw new \DomainException('Para '.$acao.' falta resolver: '
            .$aberta->map(fn ($p) => $p->descricao.' ('.self::NOMES[$p->tipo].')')->implode(', ').'.');
    }
}
