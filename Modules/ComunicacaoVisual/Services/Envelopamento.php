<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use App\Support\AssinaturaPng;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\PecaDoCliente;

/**
 * Envelopamento de veículo (US-COMVIS-068), com a função "envelopamento" ligada. O veículo é a peça que o cliente
 * deixou (`comvis_pecas_do_cliente` com placa); aqui entram a vistoria, a vaga, a devolução e o mapa dos painéis.
 *
 *  vistoria    quilometragem, fotos de avaria e assinatura do cliente: sem ela a aplicação não começa
 *  vaga        dois veículos não ficam na mesma vaga no mesmo horário
 *  devolução   o que foi conferido com o cliente e os cuidados passados a ele
 *
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class Envelopamento
{
    /** Etapas do veículo, na ordem. As horas são um começo: cada empresa acerta as dela na tela de Roteiros. */
    public const ETAPAS = [['nome' => 'Limpar', 'horas' => 1.0], ['nome' => 'Desmontar', 'horas' => 1.0], ['nome' => 'Aplicar', 'horas' => 4.0], ['nome' => 'Montar', 'horas' => 1.0], ['nome' => 'Conferir', 'horas' => 0.5]];

    public const CONFERIR = ['sem_bolha' => 'Sem bolhas nem rugas', 'bordas' => 'Bordas e cantos colados', 'limpo' => 'Veículo limpo', 'pertences' => 'Pertences e peças devolvidos'];

    public const CUIDADOS = 'Espere 7 dias para lavar. Use água e sabão neutro, sem lavadora de pressão perto das bordas. Não passe cera nem produto com álcool. Se uma borda soltar, não puxe: volte à loja.';

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly FotosDeCampo $fotos) {}

    /** @param array{km?: ?int, devolver_em?: ?string} $d */
    public function anotar(int $businessId, int $id, array $d): PecaDoCliente
    {
        return $this->mudar($businessId, $id, function (PecaDoCliente $p) use ($d) {
            if (array_key_exists('km', $d)) {
                $p->vistoria_em === null || throw new \DomainException('A vistoria já foi assinada e não muda mais.');
                $p->km = $d['km'];
            }
            if (! empty($d['devolver_em'])) {
                $p->devolver_em = Carbon::parse($d['devolver_em']);
                if ($p->vaga_ate !== null && $p->devolver_em->lt($p->vaga_ate)) {
                    throw new \DomainException('O veículo sai da vaga em '.$p->vaga_ate->format('d/m H:i').', depois da hora de devolver. Acerte uma das duas.');
                }
            }
        });
    }

    /** O cliente assina o estado em que o veículo chegou. Colhida uma vez. */
    public function assinarVistoria(int $businessId, int $id, string $nome, string $png, bool $aceite, ?int $userId): PecaDoCliente
    {
        if (trim($nome) === '') {
            throw new \DomainException('Informe o nome de quem assinou.');
        }
        if (! $aceite) {
            throw new \DomainException('Sem o aceite do cliente para guardar a assinatura, ela não é gravada (LGPD).');
        }
        $bytes = AssinaturaPng::decodificar($png) ?? throw new \DomainException('Assinatura inválida: envie o desenho em PNG de até 200 KB.');

        return $this->mudar($businessId, $id, function (PecaDoCliente $p) use ($businessId, $nome, $bytes, $userId) {
            if ($p->vistoria_em !== null) {
                throw new \DomainException('A vistoria já foi assinada.');
            }
            if ($p->placa !== null && $p->km === null) {
                throw new \DomainException('Anote a quilometragem antes de colher a assinatura.');
            }
            $arq = tempnam(sys_get_temp_dir(), 'cvvist');
            try {
                file_put_contents($arq, $bytes);
                $this->fotos->anexar($businessId, 'peca', (int) $p->id, new UploadedFile($arq, "vistoria-{$p->id}.png", 'image/png', null, true), 'assinatura', $nome, null, $userId);
            } finally {
                @unlink($arq);
            }
            $p->forceFill(['vistoria_por' => mb_substr(trim($nome), 0, 120), 'vistoria_em' => now()]);
        });
    }

    /** Reserva a vaga. Horários encostados passam. */
    public function reservar(int $businessId, int $id, string $vaga, CarbonInterface $de, CarbonInterface $ate): PecaDoCliente
    {
        $vaga = mb_substr(trim($vaga), 0, 40);
        if ($vaga === '') {
            throw new \DomainException('Diga a vaga.');
        }
        if ($ate <= $de) {
            throw new \DomainException('A saída da vaga tem de ser depois da entrada.');
        }

        return $this->mudar($businessId, $id, function (PecaDoCliente $p) use ($businessId, $id, $vaga, $de, $ate) {
            $outra = DB::table('comvis_pecas_do_cliente')->where('business_id', $businessId)->where('id', '!=', $id)->whereNull('devolvida_em')->whereRaw('LOWER(vaga) = ?', [mb_strtolower($vaga)])
                ->where('vaga_de', '<', $ate)->where('vaga_ate', '>', $de)->lockForUpdate()->first(['descricao', 'placa', 'vaga_de', 'vaga_ate']);
            if ($outra !== null) {
                throw new \DomainException(sprintf('%s está ocupada por %s de %s a %s.', $vaga, $outra->placa ?? $outra->descricao, Carbon::parse($outra->vaga_de)->format('d/m H:i'), Carbon::parse($outra->vaga_ate)->format('d/m H:i')));
            }
            $p->forceFill(['vaga' => $vaga, 'vaga_de' => $de, 'vaga_ate' => $ate]);
        });
    }

    /**
     * @param  list<string>  $conferido  chaves de CONFERIR
     * @param  bool  $semVistoria  a pessoa sabe que o cliente não assinou a vistoria e devolve assim mesmo; fica anotado
     */
    public function devolver(int $businessId, int $id, string $aQuem, array $conferido, ?string $cuidados, bool $semVistoria = false): PecaDoCliente
    {
        $falta = array_diff_key(self::CONFERIR, array_flip($conferido));
        if ($falta !== []) {
            throw new \DomainException('Antes de devolver, confira com o cliente: '.mb_strtolower(implode(', ', $falta)).'.');
        }
        if (trim($aQuem) === '') {
            throw new \DomainException('Diga quem levou o veículo.');
        }

        return $this->mudar($businessId, $id, function (PecaDoCliente $p) use ($aQuem, $cuidados, $semVistoria) {
            if ($p->vistoria_em === null && ! $semVistoria) {
                throw new \DomainException('O cliente não assinou a vistoria: sem ela não há como provar um risco antigo. Faça a vistoria ou confirme que vai devolver sem.');
            }
            $p->forceFill(['devolvida_a' => mb_substr(trim($aQuem), 0, 120), 'devolvida_em' => now(),
                'devolucao_json' => ['conferido' => array_keys(self::CONFERIR), 'cuidados' => mb_substr(trim((string) $cuidados) ?: self::CUIDADOS, 0, 1000)] + ($p->vistoria_em === null ? ['sem_vistoria' => true] : [])]);
        });
    }

    /** @throws \DomainException veículo da OS sem vistoria assinada */
    public function exigirVistoria(int $businessId, int $osId): void
    {
        if (! $this->recursos->ligado($businessId, 'envelopamento')) {
            return;
        }
        $sem = DB::table('comvis_pecas_do_cliente')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('placa')->whereNull('devolvida_em')->whereNull('vistoria_em')->value('placa');
        if ($sem !== null) {
            throw new \DomainException("O cliente ainda não assinou a vistoria do veículo {$sem}.");
        }
    }

    /** Veículos na oficina, os atrasados primeiro. @return list<array<string, mixed>> */
    public function naOficina(int $businessId): array
    {
        return DB::table('comvis_pecas_do_cliente as p')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'p.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'p.os_id')->on('o.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->whereNotNull('p.placa')->whereNull('p.devolvida_em')->orderByRaw('p.devolver_em IS NULL')->orderBy('p.devolver_em')->orderBy('p.id')
            ->get(['p.id', 'p.os_id', 'o.numero', 'p.descricao', 'p.placa', 'p.vaga', 'p.vaga_de', 'p.vaga_ate', 'p.devolver_em', 'p.vistoria_em'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'os_id' => (int) $p->os_id, 'os' => $p->numero, 'descricao' => $p->descricao, 'placa' => $p->placa, 'vaga' => $p->vaga,
                'vaga_de' => self::iso($p->vaga_de), 'vaga_ate' => self::iso($p->vaga_ate), 'devolver_em' => self::iso($p->devolver_em), 'vistoriado' => $p->vistoria_em !== null, 'atrasado' => self::atrasado($p->devolver_em)])->all();
    }

    /** Tudo o que já foi feito no veículo. @return list<array<string, mixed>> */
    public function porPlaca(int $businessId, string $placa): array
    {
        $placa = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $placa));
        if (strlen($placa) < 3) {
            return [];
        }
        $l = DB::table('comvis_pecas_do_cliente as p')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'p.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'p.os_id')->on('o.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('p.placa', $placa)->orderByDesc('p.id')->limit(50)->get(['p.os_id', 'o.numero', 'o.status_etapa', 'p.descricao', 'p.km', 'p.estado', 'p.dano', 'p.created_at', 'p.devolvida_em']);
        $itens = DB::table('comvis_os_itens as i')->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereIn('i.os_id', $l->pluck('os_id'))->orderBy('i.ordem')->get(['i.os_id', 'i.descricao', 'm.nome'])->groupBy('os_id');

        return $l->map(fn ($p) => ['os_id' => (int) $p->os_id, 'os' => $p->numero, 'etapa' => $p->status_etapa, 'veiculo' => $p->descricao, 'km' => $p->km === null ? null : (int) $p->km, 'estado' => $p->estado, 'dano' => $p->dano,
            'entrou' => self::iso($p->created_at), 'saiu' => self::iso($p->devolvida_em), 'feito' => ($itens[$p->os_id] ?? collect())->map(fn ($i) => $i->descricao.($i->nome ? " ({$i->nome})" : ''))->values()->all()])->all();
    }

    /** Clientes com veículo registrado. @return list<array{id: int, nome: string, veiculos: int}> */
    public function clientesComVeiculo(int $businessId): array
    {
        return $this->veiculos($businessId)->groupBy('c.id', 'c.name')->orderBy('c.name')->get(['c.id', 'c.name', DB::raw('COUNT(DISTINCT p.placa) as n')])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name, 'veiculos' => (int) $c->n])->all();
    }

    /** A frota de um cliente: cada placa com o serviço mais novo, a data, a situação e as fotos. @return list<array<string, mixed>> */
    public function frota(int $businessId, int $contatoId): array
    {
        $l = $this->veiculos($businessId)->where('c.id', $contatoId)->orderByDesc('p.id')->limit(500)
            ->get(['p.id', 'p.placa', 'p.descricao', 'p.vistoria_em', 'p.vaga_de', 'p.vaga_ate', 'p.devolver_em', 'p.devolvida_em', 'p.created_at', 'o.id as os_id', 'o.numero', 'o.status_etapa'])->groupBy('placa');
        $fotos = $this->fotos->listar($businessId, 'peca', $l->map(fn ($g) => (int) $g->first()->id)->values()->all());

        return $l->map(function ($g) use ($fotos) {
            $p = $g->first();
            $situacao = match (true) {
                $p->devolvida_em !== null => 'devolvido', $p->status_etapa === 'cancelada' => 'cancelado', self::atrasado($p->devolver_em) => 'atrasado', $p->vistoria_em !== null => 'na oficina', $p->vaga_de !== null => 'marcado', default => 'esperando',
            };

            return ['placa' => $p->placa, 'veiculo' => $p->descricao, 'os_id' => (int) $p->os_id, 'os' => $p->numero, 'situacao' => $situacao, 'entra' => self::iso($p->vaga_de ?? $p->created_at), 'devolve' => self::iso($p->devolver_em), 'saiu' => self::iso($p->devolvida_em),
                'servicos' => $g->count(), 'fotos' => array_values(array_filter($fotos, fn ($f) => (int) $f['dono_id'] === (int) $p->id))];
        })->sortBy('placa')->values()->all();
    }

    private function veiculos(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_pecas_do_cliente as p')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'p.os_id', $businessId))->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'p.os_id')->on('o.business_id', '=', 'p.business_id'))->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('p.business_id', $businessId)->whereNotNull('p.placa')->whereNull('o.deleted_at');
    }

    /**
     * Mapa de montagem de uma peça maior que a bobina: painéis em pé, da esquerda para a direita, cada um sobrepondo o
     * anterior. Milímetros inteiros.
     *
     * @return list<array{numero: int, de_m: float, ate_m: float, largura_m: float, altura_m: float, sobrepoe_m: float}>
     */
    public static function paineis(float $largura, float $altura, float $bobina, float $sobreposicao = 0.02): array
    {
        [$l, $b, $s] = array_map(fn (float $v) => (int) round($v * 1000), [$largura, $bobina, $sobreposicao]);
        if ($l <= 0 || $altura <= 0 || $b <= 0 || $s < 0 || $s >= $b) {
            throw new \DomainException('Confira a medida, a largura da bobina e a sobreposição.');
        }
        $mapa = [];
        for ($de = 0, $n = 1; ; $n++) {
            $ate = min($l, $de + $b);
            $mapa[] = ['numero' => $n, 'de_m' => $de / 1000, 'ate_m' => $ate / 1000, 'largura_m' => ($ate - $de) / 1000, 'altura_m' => round($altura, 3), 'sobrepoe_m' => $n === 1 ? 0.0 : $s / 1000];
            if ($ate >= $l) {
                return $mapa;
            }
            $de = $ate - $s;
        }
    }

    public static function atrasado(mixed $devolverEm): bool
    {
        return $devolverEm !== null && Carbon::parse($devolverEm)->isPast();
    }

    private static function iso(mixed $v): ?string
    {
        return $v === null ? null : Carbon::parse($v)->toIso8601String();
    }

    private function mudar(int $businessId, int $id, \Closure $f): PecaDoCliente
    {
        return DB::transaction(function () use ($businessId, $id, $f) {
            $p = PecaDoCliente::query()->where('comvis_pecas_do_cliente.business_id', $businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(PecaDoCliente::class, [$id]);
            if ($p->devolvida_em !== null) {
                throw new \DomainException('Este veículo já foi devolvido.');
            }
            $f($p);
            $p->save();

            return $p;
        });
    }
}
