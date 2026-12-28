<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/**
 * Função `frota`: km e horas de uso que vêm de fora da oficina, colados da planilha da frota ou mandados pelo sistema
 * dela (rastreador incluído) no endereço assinado. Alimentam o plano de manutenção sem esperar o carro voltar.
 */
final class LeiturasDaFrota
{
    public const MAXIMO = 500;

    public function __construct(private readonly FichaDaOs $ficha) {}

    /**
     * Linha: placa; data; km; horas. A data pode vir em branco (hoje) e as horas são opcionais.
     *
     * @return list<array{placa:string,data:?string,km:?string,horas:?string}>
     */
    public function daPlanilha(string $texto): array
    {
        $linhas = array_values(array_filter(array_map('trim', (array) preg_split('/\R/', $texto)), fn (string $l) => $l !== ''));
        if ($linhas !== [] && preg_match('/^placa\b/i', $linhas[0])) {
            array_shift($linhas);
        }

        return array_map(function (string $l): array {
            [$placa, $data, $km, $horas] = array_map('trim', array_pad((array) preg_split('/[;\t]/', $l), 4, ''));

            return ['placa' => $placa, 'data' => $data ?: null, 'km' => $km ?: null, 'horas' => $horas ?: null];
        }, $linhas);
    }

    /**
     * Grava o que serve e devolve o que ficou de fora, linha a linha.
     *
     * @param  list<array{placa:string,data?:?string,km?:int|string|null,horas?:int|float|string|null}>  $leituras
     * @return array{lidas:int,recusadas:list<string>}
     */
    public function receber(int $businessId, int $contactId, array $leituras): array
    {
        if ($leituras === [] || count($leituras) > self::MAXIMO) {
            throw new RegraDaOficina('Mande de 1 a '.self::MAXIMO.' linhas por vez.');
        }
        if (app(FrotaDaOficina::class)->contrato($businessId, $contactId) === null) {
            throw new RegraDaOficina('Este cliente não tem contrato de frota ativo.');
        }

        return DB::transaction(function () use ($businessId, $contactId, $leituras): array {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id'); // dois envios ao mesmo tempo não gravam a mesma leitura duas vezes
            $carros = DB::table('vehicles')->where('business_id', $businessId)->where('contact_id', $contactId)->whereNull('deleted_at')->get(['id', 'plate'])
                ->mapWithKeys(fn (object $v) => [self::chave((string) $v->plate) => (int) $v->id]);
            $antes = $this->porCarro($businessId, $carros->values()->all());
            $lidas = 0;
            $recusadas = [];
            foreach ($leituras as $n => $l) {
                $carro = $carros[self::chave((string) $l['placa'])] ?? null;
                $data = self::data($l['data'] ?? null);
                $km = self::numero($l['km'] ?? null);
                $horas = self::numero($l['horas'] ?? null);
                $motivo = match (true) {
                    $carro === null => 'a placa não é deste cliente',
                    $data === null => 'data que não existe ou ainda não chegou',
                    $km === false || $horas === false => 'km ou horas não é número',
                    $km === null && $horas === null => 'sem km e sem horas',
                    $km !== null && $this->foraDeOrdem($antes[$carro] ?? [], $data, 'km', $km), $horas !== null && $this->foraDeOrdem($antes[$carro] ?? [], $data, 'horas', $horas) => 'não combina com uma leitura já registrada',
                    default => null,
                };
                if ($motivo !== null) {
                    $recusadas[] = 'Linha '.($n + 1).': '.$motivo;

                    continue;
                }
                $nova = ['data' => $data, 'km' => $km === null ? null : (int) $km, 'horas' => $horas];
                if (! in_array($nova, $antes[$carro] ?? [], true)) { // o mesmo arquivo mandado de novo não repete nada
                    $this->ficha->evento($businessId, 'leitura', $nova, null, $carro);
                    $antes[$carro][] = $nova;
                }
                $lidas++;
            }

            return ['lidas' => $lidas, 'recusadas' => $recusadas];
        });
    }

    /**
     * @param  list<int>  $veiculos
     * @return array<int,list<array{data:string,km:?int,horas:?float}>>
     */
    public function porCarro(int $businessId, array $veiculos): array
    {
        return DB::table('oficina_os_eventos')->where('business_id', $businessId)->where('tipo', 'leitura')->whereIn('vehicle_id', $veiculos)->orderBy('id')->get(['vehicle_id', 'dados'])
            ->groupBy('vehicle_id')->map(fn (Collection $g): array => $g->map(function (object $e): array {
                $d = (array) json_decode((string) $e->dados, true);

                return ['data' => (string) $d['data'], 'km' => $d['km'] === null ? null : (int) $d['km'], 'horas' => $d['horas'] === null ? null : (float) $d['horas']];
            })->all())->all();
    }

    /** Leitura antiga não pode ser maior que uma nova, nem a nova menor que a antiga. */
    private function foraDeOrdem(array $antes, string $data, string $campo, float $valor): bool
    {
        foreach ($antes as $a) {
            if ($a[$campo] !== null && ($a['data'] < $data && $a[$campo] > $valor || $a['data'] > $data && $a[$campo] < $valor)) {
                return true;
            }
        }

        return false;
    }

    private static function chave(string $placa): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($placa));
    }

    private static function data(?string $data): ?string
    {
        if ($data === null || trim($data) === '') {
            return now()->toDateString();
        }
        foreach (['d/m/Y', 'Y-m-d'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, substr(trim($data), 0, 10));
            if ($d !== false && $d->format($formato) === substr(trim($data), 0, 10)) {
                return Carbon::parse($d->format('Y-m-d'))->gt(now()) ? null : $d->format('Y-m-d');
            }
        }

        return null;
    }

    /** "84.200", "84200" e "1.250,5" são números; texto não é. */
    private static function numero(int|float|string|null $v): float|false|null
    {
        if ($v === null || is_int($v) || is_float($v)) {
            return $v === null ? null : ($v >= 0 && $v < 10_000_000 ? (float) $v : false);
        }
        $v = trim($v);
        if (str_contains($v, ',') || preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        }

        return is_numeric($v) && (float) $v >= 0 && (float) $v < 10_000_000 ? (float) $v : false;
    }
}
