<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lista dos selos da auditoria fora do banco, no mesmo lugar dos trechos arquivados e na cópia de segurança. Só cresce, uma
 * linha por acontecimento: selo feito (com quantas linhas ele cobre), selo refeito pelo próprio sistema ao apagar conteúdo a
 * pedido, e volta do banco registrada por quem cuida do servidor. A conferência compara o banco com ela.
 */
final class TestemunhoDoSelo
{
    /** Marca no banco de que a lista já existe: se o arquivo some, a conferência avisa. */
    private const MARCA = 'auditoria_lista_desde';

    /** Acrescenta o selo que ainda não está na lista, também o que ficou de fora por uma linha cortada. Na primeira vez entram os que já existiam. */
    public static function anotar(): void
    {
        $tem = self::estado();
        $novos = DB::table('acesso_selos')->orderBy('id')->get()->reject(fn ($s) => isset($tem['selos'][(int) $s->id]));
        $linhas = $tem['sumiu'] ? [['recomeco' => true, 'quando' => (string) now()]] : [];
        foreach ($novos as $s) {
            $linhas[] = ['id' => (int) $s->id, 'de' => (int) $s->de_id, 'ate' => (int) $s->ate_id, 'linhas' => (int) $s->linhas, 'selo' => SeloDaAuditoria::paraOProximo($s), 'quando' => (string) $s->created_at];
            if (($s->selo_original ?? null) !== null) {
                $linhas[] = ['refeito' => (int) $s->id, 'selo' => (string) $s->selo, 'quando' => (string) $s->refeito_em];
            }
        }
        if (! self::escrever($linhas)) {
            Log::critical('Auditoria: não consegui guardar o selo fora do banco', ['selos' => $novos->pluck('id')->all()]);

            return;
        }
        DB::table('system')->where('key', self::MARCA)->exists() || DB::table('system')->insert(['key' => self::MARCA, 'value' => (string) now()]);
    }

    /** O sistema refez este selo. Sem conseguir anotar, quem chamou desfaz: selo refeito que a lista não conhece acusa. */
    public static function refeito(int $id, string $selo): void
    {
        if (is_file(self::caminho()) && ! self::escrever([['refeito' => $id, 'selo' => $selo, 'quando' => (string) now()]])) {
            throw new \RuntimeException('Não consegui guardar fora do banco o selo refeito.');
        }
    }

    /** O banco voltou de uma cópia, ou o arquivo se perdeu: daqui em diante vale o que os dois ainda têm em comum. Fica registrado. */
    public static function voltou(string $motivo): int
    {
        $tem = self::estado()['selos'];
        $ultimo = 0;
        foreach (DB::table('acesso_selos')->orderBy('id')->cursor() as $s) {
            if (isset($tem[(int) $s->id]) && ! hash_equals($tem[(int) $s->id]['selo'], SeloDaAuditoria::paraOProximo($s))) {
                break;
            }
            $ultimo = (int) $s->id;
        }
        self::anotar();
        self::escrever([['volta' => $ultimo, 'motivo' => mb_substr($motivo, 0, 200), 'quando' => (string) now()]]);
        self::anotar();

        return $ultimo;
    }

    /**
     * @return array{selos: array<int, array{selo: string, de: int, ate: int, linhas: int, quando: string, refeitos: list<string>}>, voltas: list<array{quando: string, motivo: string}>, sumiu: bool, recomecou: string|null}
     */
    public static function estado(): array
    {
        $e = ['selos' => [], 'voltas' => [], 'sumiu' => ! is_file(self::caminho()) && DB::table('system')->where('key', self::MARCA)->exists(), 'recomecou' => null];
        foreach (is_file(self::caminho()) ? file(self::caminho(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] : [] as $l) {
            $s = json_decode($l, true);
            if (! is_array($s)) {
                continue; // linha cortada: `anotar` põe de novo
            }
            $quando = (string) ($s['quando'] ?? '');
            if (isset($s['refeito'], $s['selo'])) {
                isset($e['selos'][(int) $s['refeito']]) && $e['selos'][(int) $s['refeito']]['refeitos'][] = (string) $s['selo'];
            } elseif (isset($s['recomeco'])) {
                $e['recomecou'] = $quando;
            } elseif (isset($s['volta'])) {
                $e['selos'] = array_filter($e['selos'], fn (int $id) => $id <= (int) $s['volta'], ARRAY_FILTER_USE_KEY);
                $e['voltas'][] = ['quando' => $quando, 'motivo' => (string) ($s['motivo'] ?? '')];
                $e['recomecou'] = null;
            } elseif (isset($s['id'], $s['selo'], $s['de'], $s['ate'])) {
                $e['selos'][(int) $s['id']] ??= ['selo' => (string) $s['selo'], 'de' => (int) $s['de'], 'ate' => (int) $s['ate'], 'linhas' => (int) ($s['linhas'] ?? 0), 'quando' => $quando, 'refeitos' => []];
            }
        }

        return $e;
    }

    /** @param  list<array<string, mixed>>  $linhas */
    private static function escrever(array $linhas): bool
    {
        if ($linhas === []) {
            return true;
        }
        $caminho = self::caminho();
        is_dir(dirname($caminho)) || mkdir(dirname($caminho), 0750, true);
        // Linha cortada por falta de espaço não leva a próxima junto: a nova começa em linha própria.
        $texto = (is_file($caminho) && filesize($caminho) > 0 && substr((string) file_get_contents($caminho, false, null, filesize($caminho) - 1), -1) !== "\n" ? "\n" : '')
            .implode("\n", array_map(fn (array $l) => (string) json_encode($l, JSON_UNESCAPED_UNICODE), $linhas))."\n";

        return file_put_contents($caminho, $texto, FILE_APPEND | LOCK_EX) === strlen($texto);
    }

    private static function caminho(): string
    {
        return (string) (config('acesso.testemunho_da_auditoria') ?: storage_path('app/'.ArquivoDaAuditoria::PASTA.'/testemunho.ndjson'));
    }
}
