<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Suprimentos\Painel\Listas;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Até quando o estoque da empresa está fechado (US-ESTOQUE-080). São duas datas: a da plataforma (`periodo_fechado_ate`) e a
 * que a própria empresa fecha na tela, com a regra `fechar_o_mes`. Vale a maior. A empresa só reabre a dela, então nunca
 * afrouxa a da plataforma. Cada fechamento ou reabertura é uma linha nova em `estoque_fechamentos`; vale a última.
 */
final class FechamentoMensal
{
    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** AAAAMMDD, ou nulo se nada está fechado. */
    public function vigente(int $empresa): ?int
    {
        $datas = array_filter([$this->daPlataforma($empresa), $this->daEmpresa($empresa)]);

        return $datas === [] ? null : max($datas);
    }

    public function daPlataforma(int $empresa): ?int
    {
        $ate = $this->regras->valor($empresa, 'periodo_fechado_ate');

        return is_int($ate) ? $ate : null;
    }

    public function daEmpresa(int $empresa): ?int
    {
        return $this->regras->ligada($empresa, 'fechar_o_mes') ? $this->ultima($empresa) : null;
    }

    /** O último dia do mês (AAAA-MM), em AAAAMMDD. */
    public static function fim(string $mes): int
    {
        return (int) self::ultimoDia($mes)->format('Ymd');
    }

    /** @param list<string> $pendencias o que a pessoa viu e aceitou deixar para trás */
    public function fechar(int $empresa, string $mes, int $usuario, array $pendencias = []): void
    {
        $fim = self::ultimoDia($mes);
        if ($fim->gte(now()->startOfDay())) {
            throw new DomainException('Este mês ainda não terminou. Só dá para fechar depois do último dia.');
        }
        DB::transaction(function () use ($empresa, $mes, $usuario, $pendencias, $fim): void {
            $this->travar($empresa);
            if (($this->vigente($empresa) ?? 0) >= self::fim($mes)) {
                throw new DomainException('Este mês já está fechado.');
            }
            $this->anotar($empresa, 'fechou', $mes, $fim->toDateString(), $usuario, null, $pendencias);
        });
    }

    /** O mês e os seguintes voltam a aceitar lançamento; os anteriores seguem fechados. */
    public function reabrir(int $empresa, string $mes, int $usuario, string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            throw new DomainException('Escreva o motivo da reabertura.');
        }
        DB::transaction(function () use ($empresa, $mes, $usuario, $motivo): void {
            $this->travar($empresa);
            if (($this->daPlataforma($empresa) ?? 0) >= self::fim($mes)) {
                throw new DomainException('Este mês foi fechado pela equipe da plataforma. Peça a ela para reabrir.');
            }
            if (($this->daEmpresa($empresa) ?? 0) < self::fim($mes)) {
                throw new DomainException('Este mês já está aberto.');
            }
            $this->anotar($empresa, 'reabriu', $mes, self::ultimoDia($mes)->startOfMonth()->subDay()->toDateString(), $usuario, $motivo);
        });
    }

    /** Do mais antigo ao mais novo, com o nome de quem fez. @return Collection<int, \stdClass> */
    public function historico(int $empresa): Collection
    {
        return DB::table('estoque_fechamentos as f')->leftJoin('users as u', 'u.id', '=', 'f.created_by')->where('f.business_id', $empresa)->orderBy('f.id')
            ->selectRaw('f.*, '.Listas::pessoa('u').' as quem')->get();
    }

    public static function numero(?string $data): int
    {
        return $data === null ? 0 : (int) str_replace('-', '', substr($data, 0, 10));
    }

    private static function ultimoDia(string $mes): Carbon
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) !== 1) {
            throw new DomainException('O mês não existe.');
        }

        return Carbon::parse($mes.'-01')->endOfMonth()->startOfDay();
    }

    private function ultima(int $empresa): ?int
    {
        return self::numero(DB::table('estoque_fechamentos')->where('business_id', $empresa)->orderByDesc('id')->value('ate')) ?: null;
    }

    /** Duas pessoas ao mesmo tempo: a segunda espera e já lê o que a primeira gravou. */
    private function travar(int $empresa): void
    {
        DB::table('business')->where('id', $empresa)->lockForUpdate()->value('id');
    }

    /** @param list<string> $pendencias */
    private function anotar(int $empresa, string $acao, string $mes, string $ate, int $usuario, ?string $motivo, array $pendencias = []): void
    {
        DB::table('estoque_fechamentos')->insert(['business_id' => $empresa, 'acao' => $acao, 'mes' => $mes, 'ate' => $ate, 'motivo' => $motivo,
            'pendencias' => $pendencias === [] ? null : json_encode($pendencias, JSON_UNESCAPED_UNICODE), 'created_by' => $usuario, 'created_at' => now()]);
    }
}
