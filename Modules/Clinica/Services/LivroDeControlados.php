<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Medicamento controlado: entrada, uso no paciente, perda, contagem do armário e correção, com saldo. As
 * colunas seguem a folha do Anexo XVIII da Portaria SVS/MS 344/1998 (data, histórico, entrada, saída, perdas,
 * estoque e observações). É controle interno: não envia ao SNGPC e não substitui o livro aceito pela
 * vigilância local nem o responsável técnico.
 */
final class LivroDeControlados
{
    public const TIPO = 'controlado';

    /** Listas da Portaria 344/1998, como vêm escritas na embalagem ou na bula. */
    public const LISTAS = ['A1', 'A2', 'A3', 'B1', 'B2', 'C1', 'C2', 'C3', 'C5'];

    public function __construct(
        private readonly FuncoesDaEmpresa $funcoes,
        private readonly MateriaisDaClinica $materiais,
        private readonly LancamentosPorLote $lancamentos,
        private readonly PacientesDaClinica $pacientes,
    ) {}

    /** @param  string  $ato  perda (perda, estorno e acerto) ou uso */
    public function pedeSegunda(int $businessId, string $ato): bool
    {
        $regra = (string) $this->funcoes->ajuste($businessId, 'clinica', 'controlados', 'segunda_pessoa');

        return $regra === 'tudo' || ($regra === 'perda' && $ato === 'perda');
    }

    public function entrada(int $businessId, int $userId, int $materialId, string $lote, string $validade, float $quantidade, string $documento, ?string $chave = null): ?int
    {
        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $materialId, $lote, $validade, $quantidade, $documento, $chave) {
            $e = $this->materiais->entrada($businessId, $userId, $materialId, $lote, $validade, $quantidade, self::TIPO);

            return $this->lancamentos->contar($businessId, $userId, $e['lote'], $e['movimento'], LancamentosPorLote::ENTRADA, $quantidade, ['documento' => $documento, 'chave' => $chave]);
        });
    }

    public function usar(int $businessId, int $userId, int $loteId, int $contactId, float $quantidade, string $dose, ?int $segunda = null, ?string $chave = null): ?int
    {
        if (! $this->pacientes->existe($businessId, $contactId)) {
            throw new DomainException('Escolha o paciente.');
        }
        $segunda = $this->lancamentos->conferirTestemunha($businessId, $userId, $segunda, $this->pedeSegunda($businessId, 'uso'));

        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $loteId, $contactId, $quantidade, $dose, $segunda, $chave) {
            $this->lancamentos->liberadoParaUso($businessId, $loteId, self::TIPO, $quantidade, now()->toDateString());

            return $this->lancamentos->lancar($businessId, $userId, $loteId, LancamentosPorLote::USO, -$quantidade, ['contact_id' => $contactId, 'dose' => $dose, 'segunda_pessoa_id' => $segunda, 'chave' => $chave]);
        });
    }

    /** Quebra, perda ou vencimento. Vale também para lote vencido ou bloqueado: é por aqui que ele sai. */
    public function perder(int $businessId, int $userId, int $loteId, float $quantidade, string $motivo, ?int $segunda = null, ?string $chave = null): ?int
    {
        if (mb_strlen(trim($motivo)) < 3) {
            throw new DomainException('Escreva o motivo da perda.');
        }
        $segunda = $this->lancamentos->conferirTestemunha($businessId, $userId, $segunda, $this->pedeSegunda($businessId, 'perda'));

        return $this->lancamentos->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $loteId, $quantidade, $motivo, $segunda, $chave) {
            $this->lancamentos->cabe($this->materiais->travarLote($businessId, $loteId, self::TIPO)['saldo'], $quantidade);

            return $this->lancamentos->lancar($businessId, $userId, $loteId, LancamentosPorLote::PERDA, -$quantidade, ['motivo' => $motivo, 'segunda_pessoa_id' => $segunda, 'chave' => $chave]);
        });
    }

    public function estornar(int $businessId, int $userId, int $id, string $motivo, ?int $segunda = null, ?string $chave = null): ?int
    {
        $segunda = $this->lancamentos->conferirTestemunha($businessId, $userId, $segunda, $this->pedeSegunda($businessId, 'perda'));

        return $this->lancamentos->estornar($businessId, $userId, $id, self::TIPO, $motivo, $segunda, $chave);
    }

    /**
     * Contagem do armário. Diferença não mexe no saldo: abre ocorrência, que fica até alguém explicar.
     *
     * @return array{id: int, diferenca: float}|null null quando é repetição
     */
    public function contar(int $businessId, int $userId, int $loteId, float $contado, ?string $chave = null): ?array
    {
        if ($contado < 0) {
            throw new DomainException('Informe quanto você contou.');
        }
        $diferenca = 0.0;
        $id = $this->lancamentos->umaVez($businessId, 'clinica_contagens', $chave, function () use ($businessId, $userId, $loteId, $contado, $chave, &$diferenca) {
            $saldo = $this->materiais->travarLote($businessId, $loteId, self::TIPO)['saldo'];
            $diferenca = round($contado - $saldo, 3);

            return (int) DB::table('clinica_contagens')->insertGetId(['business_id' => $businessId, 'lote_id' => $loteId, 'contado' => round($contado, 3), 'saldo' => $saldo, 'diferenca' => $diferenca,
                'ultimo_lancamento_id' => $this->ultimoDoLote($businessId, $loteId), 'user_id' => $userId, 'chave' => $chave, 'created_at' => now()]);
        });

        return $id === null ? null : ['id' => $id, 'diferenca' => $diferenca];
    }

    /** Fecha a ocorrência com uma explicação e, se for o caso, acerta o saldo pelo que foi contado. */
    public function explicar(int $businessId, int $userId, int $contagemId, string $explicacao, bool $acertar, ?int $segunda = null): void
    {
        if (mb_strlen(trim($explicacao)) < 5) {
            throw new DomainException('Escreva o que explica a diferença.');
        }
        if ($acertar) {
            $segunda = $this->lancamentos->conferirTestemunha($businessId, $userId, $segunda, $this->pedeSegunda($businessId, 'perda'));
        }
        DB::transaction(function () use ($businessId, $userId, $contagemId, $explicacao, $acertar, $segunda) {
            $c = DB::table('clinica_contagens')->where('business_id', $businessId)->where('id', $contagemId)->first() ?? throw new DomainException('Contagem não encontrada.');
            $l = $this->materiais->travarLote($businessId, (int) $c->lote_id, self::TIPO);
            $diferenca = round((float) $c->diferenca, 3);
            if (abs($diferenca) < 0.0005) {
                throw new DomainException('Esta contagem bateu com o livro.');
            }
            if (DB::table('clinica_contagem_respostas')->where('business_id', $businessId)->where('contagem_id', $contagemId)->lockForUpdate()->exists()) {
                throw new DomainException('Esta diferença já foi explicada.');
            }
            $acerto = null;
            if ($acertar) {
                // Houve lançamento depois da contagem: a diferença daquela hora pode já estar explicada por ele.
                if ($this->ultimoDoLote($businessId, (int) $c->lote_id) !== ($c->ultimo_lancamento_id !== null ? (int) $c->ultimo_lancamento_id : null)) {
                    throw new DomainException('Houve lançamento neste lote depois da contagem. Conte de novo antes de acertar o saldo.');
                }
                if ($l['saldo'] + $diferenca < -0.0005) {
                    throw new DomainException('O acerto deixaria o lote negativo. Conte de novo.');
                }
                $acerto = $this->lancamentos->lancar($businessId, $userId, (int) $c->lote_id, LancamentosPorLote::DIFERENCA, $diferenca, ['motivo' => $explicacao, 'segunda_pessoa_id' => $segunda]);
            }
            DB::table('clinica_contagem_respostas')->insert(['business_id' => $businessId, 'contagem_id' => $contagemId,
                'explicacao' => Crypt::encryptString(trim($explicacao)), 'lancamento_id' => $acerto, 'user_id' => $userId, 'created_at' => now()]);
        });
    }

    /** @return list<array{id: int, em: string, material: string, lote: string, livro: float, contado: float, falta: float, quem: string}> diferenças ainda sem explicação */
    public function ocorrencias(int $businessId): array
    {
        return DB::table('clinica_contagens as c')->join('clinica_material_lotes as l', 'l.id', '=', 'c.lote_id')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('clinica_contagem_respostas as x', 'x.contagem_id', '=', 'c.id')->where('c.business_id', $businessId)->whereNull('x.id')->whereRaw('ABS(c.diferenca) >= 0.0005')->orderBy('c.id')
            ->get(['c.id', 'c.created_at', 'm.nome', 'l.lote', 'c.saldo', 'c.contado', 'c.diferenca', 'u.first_name', 'u.last_name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'em' => (string) $c->created_at, 'material' => (string) $c->nome, 'lote' => (string) $c->lote, 'livro' => (float) $c->saldo, 'contado' => (float) $c->contado, 'falta' => (float) $c->diferenca,
                'quem' => trim($c->first_name.' '.$c->last_name)])->values()->all();
    }

    /** @return list<array{id: int, em: string, material: string, tipo: string, quem: string}> o que espera a confirmação desta pessoa */
    public function esperandoPor(int $businessId, int $userId): array
    {
        return DB::table('clinica_lancamentos as a')->join('clinica_material_lotes as l', 'l.id', '=', 'a.lote_id')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('clinica_lancamento_confirmacoes as k', 'k.lancamento_id', '=', 'a.id')->where('a.business_id', $businessId)->where('a.segunda_pessoa_id', $userId)->whereNull('k.id')->orderBy('a.id')->limit(100)
            ->get(['a.id', 'a.created_at', 'a.tipo', 'a.quantidade', 'm.nome', 'm.medida', 'l.lote', 'u.first_name', 'u.last_name'])
            ->map(fn ($a) => ['id' => (int) $a->id, 'em' => (string) $a->created_at, 'material' => $a->nome.' · lote '.$a->lote, 'tipo' => self::NOMES[$a->tipo].' de '.self::numero(abs((float) $a->quantidade)).' '.$a->medida, 'quem' => trim($a->first_name.' '.$a->last_name)])->values()->all();
    }

    public const NOMES = ['entrada' => 'Entrada', 'uso' => 'Uso', 'perda' => 'Perda', 'diferenca' => 'Acerto da contagem', 'estorno' => 'Estorno'];

    /**
     * As linhas do período, na ordem em que foram gravadas, com o estoque depois de cada uma.
     *
     * @return array{inicial: float, final: float, linhas: list<array{id: int, em: string, tipo: string, historico: string, contact_id: ?int, entrada: ?float, saida: ?float, perda: ?float, estoque: float, lote: string, quem: string, obs: string, estornavel: bool}>}
     */
    public function livro(int $businessId, int $materialId, Carbon $de, Carbon $ate): array
    {
        $base = fn () => DB::table('clinica_lancamentos as a')->join('clinica_material_lotes as l', 'l.id', '=', 'a.lote_id')->where('a.business_id', $businessId)->where('l.material_id', $materialId);
        $estoque = $inicial = round((float) $base()->where('a.created_at', '<', $de->copy()->startOfDay())->sum('a.quantidade'), 3);
        $linhas = [];
        $lidos = $base()->leftJoin('contacts as p', 'p.id', '=', 'a.contact_id')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->leftJoin('users as s', 's.id', '=', 'a.segunda_pessoa_id')
            ->leftJoin('clinica_lancamento_confirmacoes as k', 'k.lancamento_id', '=', 'a.id')->leftJoin('clinica_lancamentos as e', 'e.estorno_de', '=', 'a.id')
            ->whereBetween('a.created_at', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->orderBy('a.id')
            ->get(['a.id', 'a.created_at', 'a.tipo', 'a.quantidade', 'a.contact_id', 'a.dose', 'a.motivo', 'a.documento', 'a.estorno_de', 'l.lote', 'p.name as paciente', 'u.first_name', 'u.last_name', 's.first_name as s_nome', 's.last_name as s_sobrenome', 'k.id as confirmado', 'e.id as estornado']);
        foreach ($lidos as $a) {
            $q = round((float) $a->quantidade, 3);
            $estoque = round($estoque + $q, 3);
            $segunda = $a->s_nome === null ? null : trim($a->s_nome.' '.$a->s_sobrenome).($a->confirmado !== null ? ' confirmou' : ' ainda não confirmou');
            $linhas[] = ['id' => (int) $a->id, 'em' => (string) $a->created_at, 'tipo' => (string) $a->tipo, 'contact_id' => $a->contact_id !== null ? (int) $a->contact_id : null,
                'historico' => match ($a->tipo) {
                    'entrada' => 'Entrada, nota '.$a->documento, 'uso' => 'Uso em '.$a->paciente,
                    'estorno' => 'Estorno do lançamento '.$a->estorno_de, default => self::NOMES[$a->tipo],
                },
                'entrada' => $q > 0 ? $q : null, 'saida' => $q < 0 && $a->tipo !== 'perda' ? -$q : null, 'perda' => $q < 0 && $a->tipo === 'perda' ? -$q : null,
                'estoque' => $estoque, 'lote' => (string) $a->lote, 'quem' => trim($a->first_name.' '.$a->last_name),
                'obs' => implode(' · ', array_filter([$a->dose !== null ? 'dose '.LancamentosPorLote::abrir($a->dose) : null, LancamentosPorLote::abrir($a->motivo), $segunda, $a->estornado !== null ? 'estornado no lançamento '.$a->estornado : null])),
                'estornavel' => $a->estornado === null && ! in_array($a->tipo, [LancamentosPorLote::ESTORNO, LancamentosPorLote::DIFERENCA], true)];
        }

        return ['inicial' => $inicial, 'final' => $estoque, 'linhas' => $linhas];
    }

    public static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, ',', ''), '0'), ',');
    }

    private function ultimoDoLote(int $businessId, int $loteId): ?int
    {
        $id = DB::table('clinica_lancamentos')->where('business_id', $businessId)->where('lote_id', $loteId)->orderByDesc('id')->lockForUpdate()->value('id');

        return $id !== null ? (int) $id : null;
    }
}
