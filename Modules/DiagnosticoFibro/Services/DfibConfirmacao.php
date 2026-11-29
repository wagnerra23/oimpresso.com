<?php

namespace Modules\DiagnosticoFibro\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\DiagnosticoFibro\Core\CalculoAcr2016;
use Modules\DiagnosticoFibro\Core\EntradaInvalida;
use Modules\DiagnosticoFibro\Core\ResultadoAcr2016;
use Modules\DiagnosticoFibro\Core\VersaoNucleo;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\Registro;

/**
 * Adaptador do núcleo (ADR 0458 D3 · US-DFIB-008/010/013): o ÚNICO código que chama `Core/`
 * (o DfibFronteiraNucleoTest reprova qualquer outro). O núcleo
 * só recebe itens que o médico confirmou um a um (D2); a conclusão só existe como registro, com a
 * decisão do médico, os diferenciais considerados e o rastro do uso (D8).
 */
class DfibConfirmacao
{
    public const DECISOES = ['concorda', 'discorda'];

    /** Quantos itens o núcleo recebe. Reexportado para quem está fora da fronteira (US-DFIB-008). */
    public const ITENS = CalculoAcr2016::ITENS;

    /** Versão do núcleo lida pela tela, pela config e pelo registro (US-DFIB-006/008). */
    public const VERSAO_NUCLEO = VersaoNucleo::VERSAO;

    /** Conclusões aceitas para cada diferencial da lista (US-DFIB-011). */
    public const CONCLUSOES_DIFERENCIAL = ['excluido', 'nao_excluido'];

    /** Tamanho máximo do campo livre "outros diferenciais" (US-DFIB-011). */
    public const OUTROS_MAX = 2000;

    public function __construct(private readonly CalculoAcr2016 $calculo) {}

    /**
     * Item → valor confirmado. Um item sem confirmação recusa tudo, dizendo qual falta.
     *
     * @return array<int, mixed>
     */
    public function confirmados(array $itens): array
    {
        $valores = [];
        for ($n = 1; $n <= CalculoAcr2016::ITENS; $n++) {
            $item = $itens[$n] ?? $itens[(string) $n] ?? null;
            if (! is_array($item) || ! filter_var($item['confirmado'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages(['itens' => "Falta confirmar o item {$n}."]);
            }
            $valores[$n] = $item['valor'] ?? null;
        }

        return $valores;
    }

    public function conferir(array $itens): ResultadoAcr2016
    {
        return $this->calcular($this->confirmados($itens));
    }

    /** @param  array<int, mixed>  $valores */
    private function calcular(array $valores): ResultadoAcr2016
    {
        try {
            return $this->calculo->calcular($valores);
        } catch (EntradaInvalida $e) {
            throw ValidationException::withMessages([$e->campo => $e->getMessage()]);
        }
    }

    /** @param  array<string, mixed>  $dados  itens, diferenciais, outros, decisao, motivo */
    public function registrar(Avaliacao $avaliacao, array $dados, int $userId, string $modo): Registro
    {
        $confirmados = $this->confirmados((array) ($dados['itens'] ?? []));
        $resultado = $this->calcular($confirmados);
        $decisao = (string) ($dados['decisao'] ?? '');
        $motivo = trim((string) ($dados['motivo'] ?? ''));
        $erros = array_filter([
            'decisao' => in_array($decisao, self::DECISOES, true) ? null : 'Diga se concorda ou discorda da verificação do critério.',
            'motivo' => $decisao === 'discorda' && $motivo === '' ? 'Ao discordar, o motivo é obrigatório.' : null,
            'registro' => $avaliacao->registro()->exists() ? 'Esta avaliação já tem registro; abra uma nova.' : null,
        ]);
        $diferenciais = $this->diferenciais((array) ($dados['diferenciais'] ?? []), $erros);
        $outros = trim((string) ($dados['outros'] ?? ''));
        if (mb_strlen($outros) > self::OUTROS_MAX) {
            $erros['outros'] = 'Outros diferenciais: no máximo '.self::OUTROS_MAX.' caracteres.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        $paciente = (array) $avaliacao->itens_paciente;
        $itens = [];
        foreach ($confirmados as $n => $v) {
            $p = $paciente[$n] ?? $paciente[(string) $n] ?? null;
            $itens[] = ['n' => $n, 'paciente' => $p, 'confirmado' => (int) $v, 'corrigido' => $p === null || (int) $p !== (int) $v];
        }

        return Registro::withoutGlobalScopes()->create([ // SUPERADMIN: business_id vem da avaliação já escopada.
            'business_id' => $avaliacao->business_id, 'avaliacao_id' => $avaliacao->id, 'user_id' => $userId,
            'modo' => $modo, 'versao_nucleo' => $resultado->versao, 'commit_sha' => $this->commit(),
            'entrada_hash' => hash('sha256', (string) json_encode(array_values(array_map('intval', $confirmados)))),
            'itens' => $itens, 'saida_nucleo' => $resultado->paraArray(),
            // US-DFIB-011: conclusão por diferencial + o rótulo da lista vigente (a leitura não depende do config de hoje).
            'diferenciais' => [
                'considerados' => $diferenciais,
                'rotulos' => array_intersect_key((array) config('diagnosticofibro.diferenciais'), $diferenciais),
                'outros' => $outros === '' ? null : $outros,
            ],
            'decisao' => $decisao, 'motivo' => $motivo === '' ? null : $motivo,
        ]);
    }

    /**
     * Todo diferencial da lista precisa de conclusão (D2 · US-DFIB-011); chave fora da lista não entra.
     *
     * @return array<string, string>
     */
    private function diferenciais(array $marcados, array &$erros): array
    {
        $saida = [];
        foreach (array_keys((array) config('diagnosticofibro.diferenciais')) as $chave) {
            $c = $marcados[$chave] ?? null;
            if (! in_array($c, self::CONCLUSOES_DIFERENCIAL, true)) {
                $erros['diferenciais'] = 'Registre a conclusão de cada diagnóstico diferencial antes de concluir.';

                continue;
            }
            $saida[$chave] = $c;
        }

        return $saida;
    }

    /**
     * Tecnovigilância (D8): usos e discordâncias por versão do núcleo, de todas as empresas, sem
     * dado do paciente.
     *
     * @return list<array{versao_nucleo: string, usos: int, discordancias: int}>
     */
    public function discordanciasPorVersao(): array
    {
        return DB::table('dfib_registros')
            ->selectRaw("versao_nucleo, COUNT(*) AS usos, SUM(decisao = 'discorda') AS discordancias")
            ->groupBy('versao_nucleo')->orderBy('versao_nucleo')->get()
            ->map(fn ($l) => ['versao_nucleo' => $l->versao_nucleo, 'usos' => (int) $l->usos, 'discordancias' => (int) $l->discordancias])
            ->all();
    }

    /** Commit em execução: config `diagnosticofibro.commit_sha` ou `.git/HEAD`. Null quando não dá para saber. */
    public function commit(): ?string
    {
        $env = (string) config('diagnosticofibro.commit_sha');
        if (preg_match('/^[0-9a-f]{40}$/', $env)) {
            return $env;
        }
        $git = base_path('.git');
        if (is_file($git) && preg_match('/^gitdir:\s*(.+)$/m', (string) file_get_contents($git), $m)) {
            $git = trim($m[1]);
        }
        $head = is_file("{$git}/HEAD") ? trim((string) file_get_contents("{$git}/HEAD")) : '';
        if (str_starts_with($head, 'ref: ')) {
            $ref = trim(substr($head, 5));
            $common = is_file("{$git}/commondir") ? $git.'/'.trim((string) file_get_contents("{$git}/commondir")) : $git;
            $head = trim((string) @file_get_contents(is_file("{$git}/{$ref}") ? "{$git}/{$ref}" : "{$common}/{$ref}"));
        }

        return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : null;
    }
}
