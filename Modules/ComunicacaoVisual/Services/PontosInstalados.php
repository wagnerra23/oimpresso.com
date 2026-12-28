<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Entities\LocalDoCliente;
use Modules\ComunicacaoVisual\Entities\PontoInstalado;

/**
 * Cada placa com número, lugar na planta, conferência e histórico (US-COMVIS-075). A etiqueta com QR abre a ficha sem
 * login e o pedido de manutenção; ela mostra só o que está na placa, nunca preço nem dado do cliente.
 *
 * As alturas da conferência são as usuais das normas de acessibilidade e de rota de fuga e servem de aviso: quem assina o
 * projeto é o responsável técnico. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class PontosInstalados
{
    /** tipo => [nome na tela, pede braile, altura mínima em cm, altura máxima em cm] */
    public const TIPOS = [
        'fachada' => ['Fachada', false, null, null], 'totem' => ['Totem', false, null, null], 'direcional' => ['Placa direcional', false, null, null],
        'porta' => ['Identificação de porta', true, 120, 160], 'sanitario' => ['Sanitário', true, 120, 160], 'rota_de_fuga' => ['Rota de fuga', false, 180, null], 'outro' => ['Outra', false, null, null],
    ];

    /** A troca é sugerida com esta antecedência. */
    public const DIAS_PARA_TROCAR = 60;

    /** @param array<string, mixed> $d */
    public function gravarLocal(int $businessId, ?int $id, array $d, ?int $userId): LocalDoCliente
    {
        DB::table('contacts')->where('business_id', $businessId)->where('id', $d['contato_id'])->whereNull('deleted_at')->exists() || throw (new ModelNotFoundException)->setModel(LocalDoCliente::class, [(int) $d['contato_id']]);
        $l = $id === null ? new LocalDoCliente(['business_id' => $businessId, 'user_id' => $userId]) : $this->local($businessId, $id);
        $l->fill($d)->save();

        return $l;
    }

    /** @param array<string, mixed> $d */
    public function gravar(int $businessId, int $localId, ?int $id, array $d, ?int $userId): PontoInstalado
    {
        $this->local($businessId, $localId);
        if (! empty($d['os_id'])) {
            DB::table('comvis_os')->where('business_id', $businessId)->where('id', $d['os_id'])->exists() || throw (new ModelNotFoundException)->setModel(PontoInstalado::class, [(int) $d['os_id']]);
        }

        return DB::transaction(function () use ($businessId, $localId, $id, $d, $userId) {
            $p = $id === null
                ? new PontoInstalado(['business_id' => $businessId, 'local_id' => $localId, 'user_id' => $userId, 'codigo_qr' => Str::lower(Str::random(16)), 'situacao' => 'previsto',
                    'numero' => 1 + (int) PontoInstalado::query()->where('comvis_pontos.business_id', $businessId)->where('local_id', $localId)->lockForUpdate()->max('numero')])
                : $this->ponto($businessId, $id);
            $mudouOTexto = $id !== null && $p->situacao === 'aprovado' && (($d['texto'] ?? $p->texto) !== $p->texto || ($d['tipo'] ?? $p->tipo) !== $p->tipo);
            $p->fill($d);
            if ($mudouOTexto) {
                $p->situacao = 'previsto'; // o aprovado era outro texto
            }
            if ($p->instalado_em !== null) {
                $p->situacao = 'instalado';
            }
            $p->save();

            return $p;
        });
    }

    /** Aprova a lista de placas do local. Recusa enquanto a conferência aponta falha. @return int quantas */
    public function aprovarLista(int $businessId, int $localId, string $quem): int
    {
        if (trim($quem) === '') {
            throw new \DomainException('Diga quem aprovou a lista.');
        }
        $pontos = PontoInstalado::query()->where('comvis_pontos.business_id', $businessId)->where('local_id', $this->local($businessId, $localId)->id)->where('situacao', 'previsto')->get();
        foreach ($pontos as $p) {
            if (($f = self::falhas($p)) !== []) {
                throw new \DomainException("Ponto {$p->numero}: ".implode(' ', $f));
            }
        }
        foreach ($pontos as $p) {
            $p->fill(['situacao' => 'aprovado', 'conferencia_json' => ['aprovado_por' => mb_substr(trim($quem), 0, 120), 'aprovado_em' => now()->toIso8601String()] + ($p->conferencia_json ?? [])])->save();
        }

        return $pontos->count();
    }

    /** O que falta conferir nesta placa. @return list<string> */
    public static function falhas(PontoInstalado $p): array
    {
        [, $braile, $min, $max] = self::TIPOS[$p->tipo] ?? self::TIPOS['outro'];
        $c = $p->conferencia_json ?? [];
        $altura = isset($c['altura_cm']) ? (float) $c['altura_cm'] : null;
        $f = [];
        if (trim((string) $p->texto) === '' && $p->tipo !== 'fachada') {
            $f[] = 'Falta o texto da placa.';
        }
        if ($braile && empty($c['braile'])) {
            $f[] = 'Falta braile e relevo.';
        }
        if ($min !== null && ($altura === null || $altura < $min || ($max !== null && $altura > $max))) {
            $f[] = $max === null ? "A altura do chão deve ser de {$min} cm ou mais." : "A altura do chão deve ficar entre {$min} e {$max} cm.";
        }
        if ($p->tipo === 'rota_de_fuga' && empty($c['fotoluminescente'])) {
            $f[] = 'A placa de rota de fuga precisa ser fotoluminescente.';
        }

        return $f;
    }

    /** @return array{local: array<string, mixed>, planta: array<string, mixed>|null, pontos: list<array<string, mixed>>} */
    public function doLocal(int $businessId, int $localId): array
    {
        $l = $this->local($businessId, $localId);
        $pontos = PontoInstalado::query()->where('comvis_pontos.business_id', $businessId)->where('local_id', $localId)->orderBy('numero')->get();
        $chamados = DB::table('comvis_chamados')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'os_id', $businessId))->where('business_id', $businessId)->whereIn('ponto_id', $pontos->pluck('id'))->where('situacao', '!=', 'cancelado')->orderByDesc('id')->get(['id', 'ponto_id', 'descricao', 'solucao', 'situacao', 'created_at', 'resolvido_em'])->groupBy('ponto_id');
        $os = DB::table('comvis_os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))->where('business_id', $businessId)->whereIn('id', $pontos->pluck('os_id')->filter())->pluck('numero', 'id');
        $fotos = app(FotosDeCampo::class);
        $daPlaca = collect($fotos->listar($businessId, 'ponto', $pontos->pluck('id')->map(fn ($i) => (int) $i)->all()))->groupBy('dono_id');
        $planta = collect($fotos->listar($businessId, 'local', [$localId]))->where('momento', 'planta')->last();

        return ['local' => $l->only(['id', 'contato_id', 'codigo', 'nome', 'endereco', 'cidade', 'uf', 'regiao', 'responsavel', 'telefone']), 'planta' => $planta, 'pontos' => $pontos->map(function (PontoInstalado $p) use ($chamados, $os, $daPlaca) {
            $k = $chamados->get($p->id, collect());
            $troca = self::trocarEm($p);

            return ['id' => (int) $p->id, 'numero' => $p->numero, 'tipo' => $p->tipo, 'descricao' => $p->descricao, 'texto' => $p->texto, 'material' => $p->material, 'instalado_em' => $p->instalado_em?->toDateString(), 'vida_util_meses' => $p->vida_util_meses,
                'x' => $p->planta_x === null ? null : (float) $p->planta_x, 'y' => $p->planta_y === null ? null : (float) $p->planta_y, 'conferencia' => $p->conferencia_json ?? [], 'falhas' => self::falhas($p), 'situacao' => $p->situacao, 'os_id' => $p->os_id, 'os' => $os[$p->os_id] ?? null,
                'trocar_em' => $troca?->toDateString(), 'trocar' => $troca !== null && $troca->lte(Carbon::today()->addDays(self::DIAS_PARA_TROCAR)), 'quebras' => $k->where('created_at', '>=', now()->subYear())->count(), 'fotos' => $daPlaca->get($p->id, collect())->values()->all(),
                'historico' => $k->map(fn ($x) => ['quando' => Carbon::parse($x->created_at)->toDateString(), 'o_que' => $x->descricao, 'solucao' => $x->solucao, 'chamado_id' => (int) $x->id, 'situacao' => (string) $x->situacao])->values()->all()];
        })->all()];
    }

    /** Locais, com o que vence e o que quebra sempre (3 ou mais chamados em 12 meses). @return list<array<string, mixed>> */
    public function listar(int $businessId): array
    {
        $locais = DB::table('comvis_locais as l')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'l.contato_id')->on('c.business_id', '=', 'l.business_id'))->where('l.business_id', $businessId)->orderBy('c.name')->orderBy('l.nome')->limit(1000)->get(['l.id', 'l.nome', 'l.codigo', 'l.cidade', 'c.name as cliente']);
        $pontos = PontoInstalado::query()->where('comvis_pontos.business_id', $businessId)->where('situacao', '!=', 'retirado')->get()->groupBy('local_id');
        $quebras = DB::table('comvis_chamados')->where('business_id', $businessId)->whereNotNull('ponto_id')->where('situacao', '!=', 'cancelado')->where('created_at', '>=', now()->subYear())->groupBy('ponto_id')->havingRaw('count(*) >= 3')->pluck(DB::raw('count(*) as n'), 'ponto_id');

        return $locais->map(function ($l) use ($pontos, $quebras) {
            $p = $pontos->get($l->id, collect());

            return ['id' => (int) $l->id, 'nome' => $l->nome, 'codigo' => $l->codigo, 'cidade' => $l->cidade, 'cliente' => $l->cliente, 'pontos' => $p->count(),
                'trocar' => $p->filter(fn ($x) => self::trocarEm($x)?->lte(Carbon::today()->addDays(self::DIAS_PARA_TROCAR)) ?? false)->count(), 'quebram_sempre' => $p->filter(fn ($x) => isset($quebras[$x->id]))->count()];
        })->all();
    }

    /** O que a etiqueta mostra a quem lê o QR. Nulo = código que não existe. @return array{empresa: string, numero: int, descricao: string, local: string, instalado_em: string|null}|null */
    public function daEtiqueta(string $codigo): ?array
    {
        $p = $this->doCodigo($codigo);

        return $p === null ? null : ['empresa' => LinksDoCliente::empresa((int) $p->business_id), 'numero' => $p->numero, 'descricao' => $p->descricao, 'local' => (string) DB::table('comvis_locais')->where('business_id', $p->business_id)->where('id', $p->local_id)->value('nome'), 'instalado_em' => $p->instalado_em?->toDateString()];
    }

    public function doCodigo(string $codigo): ?PontoInstalado
    {
        // SUPERADMIN: withoutGlobalScopes pois a página é pública e a empresa vem do código da etiqueta.
        $p = PontoInstalado::query()->withoutGlobalScopes()->where('codigo_qr', $codigo)->first();

        return $p !== null && app(RecursosDaGrafica::class)->ligado((int) $p->business_id, 'pontos_instalados') ? $p : null;
    }

    public function local(int $businessId, int $id): LocalDoCliente
    {
        return LocalDoCliente::query()->where('comvis_locais.business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(LocalDoCliente::class, [$id]);
    }

    public function ponto(int $businessId, int $id): PontoInstalado
    {
        return PontoInstalado::query()->where('comvis_pontos.business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(PontoInstalado::class, [$id]);
    }

    private static function trocarEm(PontoInstalado $p): ?Carbon
    {
        return $p->instalado_em === null || $p->vida_util_meses === null || $p->situacao === 'retirado' ? null : $p->instalado_em->copy()->addMonthsNoOverflow($p->vida_util_meses);
    }
}
