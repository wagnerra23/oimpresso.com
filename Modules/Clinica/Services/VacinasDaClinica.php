<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vacina: a dose sai do lote e fica no nome do paciente; a geladeira tem temperatura mínima e máxima anotada
 * todo dia. Fora da faixa, as doses dela ficam isoladas até o responsável decidir. É controle interno: não
 * envia ao sistema do Ministério da Saúde, não emite cartão e não substitui o responsável técnico.
 */
final class VacinasDaClinica
{
    public const TIPO = 'vacina';

    /** Até quantos dias atrás dá para anotar uma leitura, e quantos dias a pendência olha. */
    public const DIAS = 14;

    public function __construct(
        private readonly MateriaisDaClinica $materiais,
        private readonly LancamentosPorLote $lancamentos,
        private readonly BloqueioDeLote $bloqueio,
        private readonly PacientesDaClinica $pacientes,
    ) {}

    public function entrada(int $businessId, int $userId, int $materialId, int $geladeiraId, string $lote, string $fabricante, string $validade, float $quantidade, string $documento, ?string $chave = null): ?int
    {
        if (! DB::table('clinica_geladeiras')->where('business_id', $businessId)->where('id', $geladeiraId)->where('ativa', true)->exists()) {
            throw new DomainException('Escolha a geladeira.');
        }
        if (abs($quantidade - round($quantidade)) > 0.0005) {
            throw new DomainException('Informe a quantidade em doses inteiras.');
        }

        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $materialId, $geladeiraId, $lote, $fabricante, $validade, $quantidade, $documento, $chave) {
            $e = $this->materiais->entrada($businessId, $userId, $materialId, $lote, $validade, $quantidade, self::TIPO, ['fabricante' => trim($fabricante), 'geladeira_id' => $geladeiraId]);

            return $this->lancamentos->contar($businessId, $userId, $e['lote'], $e['movimento'], LancamentosPorLote::ENTRADA, $quantidade, ['documento' => $documento, 'chave' => $chave]);
        });
    }

    /** Uma dose, um paciente. A mesma vacina no mesmo dia para a mesma pessoa é recusada, também vinda de outra tela. */
    public function aplicar(int $businessId, int $userId, int $loteId, int $contactId, string $dose, Carbon $quando, ?Carbon $proxima = null, ?string $chave = null): ?int
    {
        $dia = $quando->toDateString();
        if (! $this->pacientes->existe($businessId, $contactId)) {
            throw new DomainException('Escolha o paciente.');
        }
        if ($dia > now()->toDateString()) {
            throw new DomainException('O dia da aplicação não pode ser no futuro.');
        }
        if ($proxima !== null && $proxima->toDateString() <= $dia) {
            throw new DomainException('A próxima dose precisa ser depois desta.');
        }

        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $loteId, $contactId, $dose, $dia, $proxima, $chave) {
            $l = $this->lancamentos->liberadoParaUso($businessId, $loteId, self::TIPO, 1, $dia);
            $repetida = DB::table('clinica_lancamentos as a')->join('clinica_material_lotes as l', 'l.id', '=', 'a.lote_id')->leftJoin('clinica_lancamentos as e', 'e.estorno_de', '=', 'a.id')
                ->where('a.business_id', $businessId)->where('a.contact_id', $contactId)->where('a.tipo', LancamentosPorLote::USO)->where('a.quando', $dia)->where('l.material_id', $l['material_id'])->whereNull('e.id')->lockForUpdate()->exists();
            if ($repetida) {
                throw new DomainException('Este paciente já tem uma dose desta vacina neste dia.');
            }

            return $this->lancamentos->lancar($businessId, $userId, $loteId, LancamentosPorLote::USO, -1, ['contact_id' => $contactId, 'dose' => $dose, 'quando' => $dia, 'proxima_em' => $proxima?->toDateString(), 'chave' => $chave]);
        });
    }

    public function descartar(int $businessId, int $userId, int $loteId, float $quantidade, string $motivo, ?string $chave = null): ?int
    {
        if (mb_strlen(trim($motivo)) < 3) {
            throw new DomainException('Escreva o motivo do descarte.');
        }
        if (abs($quantidade - round($quantidade)) > 0.0005) {
            throw new DomainException('Informe a quantidade em doses inteiras.');
        }

        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $loteId, $quantidade, $motivo, $chave) {
            $this->lancamentos->cabe($this->materiais->travarLote($businessId, $loteId, self::TIPO)['saldo'], $quantidade);

            return $this->lancamentos->lancar($businessId, $userId, $loteId, LancamentosPorLote::PERDA, -$quantidade, ['motivo' => $motivo, 'chave' => $chave]);
        });
    }

    public function geladeira(int $businessId, string $nome, float $min, float $max): int
    {
        if ($min >= $max) {
            throw new DomainException('A temperatura mínima precisa ser menor que a máxima.');
        }

        return (int) DB::table('clinica_geladeiras')->insertGetId(['business_id' => $businessId, 'nome' => trim($nome), 'temp_min' => round($min, 1), 'temp_max' => round($max, 1), 'ativa' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Geladeira sem dose dentro pode sair da lista. As leituras ficam. */
    public function desativar(int $businessId, int $id): void
    {
        DB::transaction(function () use ($businessId, $id) {
            if (array_filter($this->materiais->lotes($businessId, self::TIPO), fn (array $l) => $l['geladeira_id'] === $id) !== []) {
                throw new DomainException('Ainda há doses nesta geladeira.');
            }
            DB::table('clinica_geladeiras')->where('business_id', $businessId)->where('id', $id)->update(['ativa' => false, 'updated_at' => now()]);
        });
    }

    /**
     * Mínima e máxima do dia. Fora da faixa, isola as doses que estão na geladeira.
     *
     * @return array{fora: bool, doses: float}|null null quando é repetição
     */
    public function anotar(int $businessId, int $userId, int $geladeiraId, Carbon $dia, float $minima, float $maxima, ?string $chave = null): ?array
    {
        if ($minima > $maxima) {
            throw new DomainException('A mínima não pode ser maior que a máxima.');
        }
        if ($dia->toDateString() > now()->toDateString() || $dia->toDateString() < now()->subDays(self::DIAS)->toDateString()) {
            throw new DomainException('Anote a leitura de hoje ou de até '.self::DIAS.' dias atrás.');
        }
        $g = DB::table('clinica_geladeiras')->where('business_id', $businessId)->where('id', $geladeiraId)->first() ?? throw new DomainException('Escolha a geladeira.');
        // Em décimos de grau, para não comparar número quebrado.
        $d = fn (float|string $n) => (int) round((float) $n * 10);
        $fora = $d($minima) < $d($g->temp_min) || $d($maxima) > $d($g->temp_max);
        $doses = 0.0;
        $id = $this->lancamentos->umaVez($businessId, 'clinica_geladeira_leituras', $chave, function () use ($businessId, $userId, $geladeiraId, $dia, $minima, $maxima, $fora, $chave, &$doses) {
            $id = (int) DB::table('clinica_geladeira_leituras')->insertGetId(['business_id' => $businessId, 'geladeira_id' => $geladeiraId, 'dia' => $dia->toDateString(), 'minima' => round($minima, 1), 'maxima' => round($maxima, 1),
                'fora' => $fora, 'user_id' => $userId, 'chave' => $chave, 'created_at' => now()]);
            $lotes = $fora ? array_filter($this->materiais->lotes($businessId, self::TIPO), fn (array $l) => $l['geladeira_id'] === $geladeiraId) : [];
            usort($lotes, fn (array $a, array $b) => [$a['material_id'], $a['id']] <=> [$b['material_id'], $b['id']]);
            foreach ($lotes as $l) {
                $doses += $this->bloqueio->isolar($businessId, $userId, $l['id'], 'temperatura de '.self::graus($minima).' a '.self::graus($maxima).' em '.$dia->format('d/m/Y'))['saldo'];
            }

            return $id;
        });

        return $id === null ? null : ['fora' => $fora, 'doses' => $doses];
    }

    /** @return list<array{id: int, nome: string, faixa: string, ultima: ?string, fora: bool, doses: float}> */
    public function geladeiras(int $businessId): array
    {
        $doses = [];
        foreach ($this->materiais->lotes($businessId, self::TIPO) as $l) {
            $doses[(int) $l['geladeira_id']] = ($doses[(int) $l['geladeira_id']] ?? 0) + $l['saldo'];
        }

        return DB::table('clinica_geladeiras')->where('business_id', $businessId)->where('ativa', true)->orderBy('nome')->get()->map(function ($g) use ($doses, $businessId) {
            $u = DB::table('clinica_geladeira_leituras')->where('business_id', $businessId)->where('geladeira_id', $g->id)->orderByDesc('dia')->orderByDesc('id')->first();

            return ['id' => (int) $g->id, 'nome' => (string) $g->nome, 'faixa' => self::graus((float) $g->temp_min).' a '.self::graus((float) $g->temp_max),
                'ultima' => $u === null ? null : Carbon::parse($u->dia)->format('d/m').': '.self::graus((float) $u->minima).' a '.self::graus((float) $u->maxima), 'fora' => $u !== null && (bool) $u->fora, 'doses' => (float) ($doses[(int) $g->id] ?? 0)];
        })->values()->all();
    }

    /** @return list<array{geladeira_id: int, geladeira: string, dia: string}> dias sem leitura, de hoje para trás */
    public function pendencias(int $businessId): array
    {
        $hoje = now()->startOfDay();
        $inicio = $hoje->copy()->subDays(self::DIAS - 1);
        $feitas = DB::table('clinica_geladeira_leituras')->where('business_id', $businessId)->where('dia', '>=', $inicio->toDateString())->get(['geladeira_id', 'dia'])->mapWithKeys(fn ($l) => [$l->geladeira_id.'|'.substr((string) $l->dia, 0, 10) => true])->all();
        $saida = [];
        foreach (DB::table('clinica_geladeiras')->where('business_id', $businessId)->where('ativa', true)->orderBy('nome')->get(['id', 'nome', 'created_at']) as $g) {
            $nasceu = Carbon::parse($g->created_at)->startOfDay()->max($inicio);
            for ($d = $hoje->copy(); $d->gte($nasceu); $d->subDay()) {
                if (! array_key_exists($g->id.'|'.$d->toDateString(), $feitas)) {
                    $saida[] = ['geladeira_id' => (int) $g->id, 'geladeira' => (string) $g->nome, 'dia' => $d->toDateString()];
                }
            }
        }

        return $saida;
    }

    /** @return list<array{id: int, dia: string, geladeira: string, minima: string, maxima: string, fora: bool, quem: string, depois: bool}> */
    public function leituras(int $businessId, int $limite = 30): array
    {
        return DB::table('clinica_geladeira_leituras as t')->join('clinica_geladeiras as g', 'g.id', '=', 't.geladeira_id')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.business_id', $businessId)
            ->orderByDesc('t.dia')->orderByDesc('t.id')->limit($limite)->get(['t.id', 't.dia', 't.minima', 't.maxima', 't.fora', 't.created_at', 'g.nome', 'u.first_name', 'u.last_name'])
            ->map(fn ($t) => ['id' => (int) $t->id, 'dia' => (string) $t->dia, 'geladeira' => (string) $t->nome, 'minima' => self::graus((float) $t->minima), 'maxima' => self::graus((float) $t->maxima), 'fora' => (bool) $t->fora,
                'quem' => trim($t->first_name.' '.$t->last_name), 'depois' => substr((string) $t->created_at, 0, 10) > substr((string) $t->dia, 0, 10)])->values()->all();
    }

    /**
     * As doses aplicadas, da mais nova para a mais antiga. A estornada aparece marcada.
     *
     * @return list<array{id: int, contact_id: int, paciente: string, vacina: string, dose: string, quando: string, lote: string, fabricante: string, proxima: ?string, quem: string, estornada: bool}>
     */
    public function doses(int $businessId, ?int $contactId = null, ?Carbon $de = null, ?Carbon $ate = null, int $limite = 200): array
    {
        return DB::table('clinica_lancamentos as a')->join('clinica_material_lotes as l', 'l.id', '=', 'a.lote_id')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->join('contacts as p', 'p.id', '=', 'a.contact_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')->leftJoin('clinica_lancamentos as e', 'e.estorno_de', '=', 'a.id')->where('a.business_id', $businessId)->where('m.tipo', self::TIPO)->where('a.tipo', LancamentosPorLote::USO)
            ->when($contactId !== null, fn ($q) => $q->where('a.contact_id', $contactId))->when($de !== null && $ate !== null, fn ($q) => $q->whereBetween('a.quando', [$de?->toDateString(), $ate?->toDateString()]))
            ->orderByDesc('a.quando')->orderByDesc('a.id')->limit($limite)
            ->get(['a.id', 'a.contact_id', 'p.name', 'm.nome', 'a.dose', 'a.quando', 'a.proxima_em', 'l.lote', 'l.fabricante', 'u.first_name', 'u.last_name', 'e.id as estornada'])
            ->map(fn ($a) => ['id' => (int) $a->id, 'contact_id' => (int) $a->contact_id, 'paciente' => (string) $a->name, 'vacina' => (string) $a->nome, 'dose' => (string) LancamentosPorLote::abrir($a->dose), 'quando' => (string) $a->quando,
                'lote' => (string) $a->lote, 'fabricante' => (string) $a->fabricante, 'proxima' => $a->proxima_em, 'quem' => trim($a->first_name.' '.$a->last_name), 'estornada' => $a->estornada !== null])->values()->all();
    }

    public static function graus(float $n): string
    {
        return number_format($n, 1, ',', '').' °C';
    }
}
