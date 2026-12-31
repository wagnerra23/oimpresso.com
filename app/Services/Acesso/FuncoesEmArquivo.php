<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Levar as funções e as regras de uma empresa para outra em arquivo. Quem importa é o administrador da
 * empresa que recebe; nada passa de uma empresa a outra sem ele. Loja e tabela de preço são de cada
 * empresa e não vão. Função que já existe com o mesmo nome fica como está.
 */
final class FuncoesEmArquivo
{
    private const FORMATO = 'oimpresso-funcoes-1';

    /** Regras que fazem sentido em outra empresa. Segundo fator por função, horário, rede, suporte, cópia dos dados e as da plataforma ficam. */
    private const REGRAS = ['senha_minimo', 'senha_validade_dias', 'senha_sem_repetir', 'sem_uso_dias', 'conferir_leituras', 'conferir_loja', 'conferir_jana', 'relatorios_so_as_proprias', 'varias_empresas',
        'conferir_funcao_de_terceiros', 'separar_tarefas', 'encerrar_outros_ao_trocar_senha', 'avisar_lugar_novo', 'pedir_senha_de_novo', 'auditar_leitura', 'contar_uso', 'proprio_limite',
        'senha_em_todo_cadastro', 'menu_segue_permissao'];

    public function __construct(private readonly QuemPode $quemPode, private readonly RegrasDaEmpresa $regras, private readonly ConflitosDeFuncao $conflitos) {}

    /** @return array<string, mixed> */
    public function exportar(int $businessId): array
    {
        return ['formato' => self::FORMATO,
            'funcoes' => Role::query()->where('business_id', $businessId)->where('name', '!=', 'Admin#'.$businessId)->with('permissions')->orderBy('name')->get()
                ->map(fn (Role $r) => ['nome' => $this->nome($r->name), 'atendente' => (bool) $r->getAttribute('is_service_staff'),
                    'permissoes' => $r->permissions->pluck('name')->reject(fn ($p) => $this->daEmpresa((string) $p))->sort()->values()->all()])->all(),
            'regras' => array_intersect_key($this->regras->de($businessId), array_flip(self::REGRAS))];
    }

    /**
     * O que aconteceria: função nova, função que já existe, permissão que este sistema não oferece.
     *
     * @param  array<string, mixed>  $arquivo
     * @return array{funcoes: array<int, array{nome: string, situacao: string, permissoes: array<int, string>, atendente: bool, fora: int, junta: array<int, string>}>, regras: array<string, mixed>}|null null: não é um arquivo de funções
     */
    public function previa(int $businessId, array $arquivo): ?array
    {
        if (($arquivo['formato'] ?? null) !== self::FORMATO || ! is_array($arquivo['funcoes'] ?? null) || count($arquivo['funcoes']) > 500) {
            return null;
        }
        $oferecidas = array_keys($this->quemPode->catalogo());
        $tem = Role::query()->where('business_id', $businessId)->pluck('name')->map(fn ($n) => mb_strtolower($this->nome((string) $n)))->all();
        $funcoes = [];
        foreach ($arquivo['funcoes'] as $f) {
            $nome = is_array($f) ? trim(str_replace('#', '', (string) (is_scalar($f['nome'] ?? null) ? $f['nome'] : ''))) : '';
            if ($nome === '' || mb_strlen($nome) > 100 || ! is_array($f['permissoes'] ?? null)) {
                return null;
            }
            $pedidas = array_values(array_unique(array_filter($f['permissoes'], 'is_string')));
            $boas = array_values(array_intersect($pedidas, $oferecidas));
            $funcoes[] = ['nome' => $nome, 'situacao' => match (true) {
                in_array(mb_strtolower($nome), $tem, true) => 'ja_existe',
                $this->conflitos->recusa($businessId, $boas) !== null => 'recusada',
                default => 'nova',
            },
                'permissoes' => $boas, 'atendente' => (bool) ($f['atendente'] ?? false), 'fora' => count($pedidas) - count($boas), 'junta' => $this->conflitos->em($boas)];
            $tem[] = mb_strtolower($nome);
        }

        return ['funcoes' => $funcoes, 'regras' => $this->regrasDo($arquivo)];
    }

    /** @param  array{funcoes: array<int, array{nome: string, situacao: string, permissoes: array<int, string>, atendente: bool, fora: int, junta: array<int, string>}>, regras: array<string, mixed>}  $previa */
    public function importar(int $businessId, array $previa, bool $comRegras): int
    {
        return DB::transaction(function () use ($businessId, $previa, $comRegras): int {
            // A regra de separar tarefas pode vir no próprio arquivo: vale já para as funções dele.
            $separa = $comRegras && ($previa['regras']['separar_tarefas'] ?? false);
            $novas = array_filter($previa['funcoes'], fn ($f) => $f['situacao'] === 'nova' && ! ($separa && $f['junta'] !== []));
            $registro = app(RegistroDeAcesso::class);
            foreach ($novas as $f) {
                /** @var Role $r */
                $r = Role::create(['name' => $f['nome'].'#'.$businessId, 'business_id' => $businessId, 'is_service_staff' => (int) $f['atendente']]);
                foreach ($f['permissoes'] as $p) {
                    Permission::findOrCreate($p, 'web');
                }
                $r->syncPermissions($f['permissoes']);
                $registro->mudou($r, 'funcao_criada', [], $registro->daFuncao($r), $businessId);
            }
            if ($comRegras && $previa['regras'] !== []) {
                $antes = $this->regras->de($businessId);
                $registro->mudou(\App\Business::findOrFail($businessId), 'regra_de_acesso_alterada', $antes, $this->regras->salvar($businessId, $previa['regras']), $businessId);
            }

            return count($novas);
        });
    }

    /** @param  array<string, mixed>  $arquivo @return array<string, mixed> só o que tem o tipo e a faixa certos */
    private function regrasDo(array $arquivo): array
    {
        $faixa = ['senha_minimo' => [TrocaDeSenha::MINIMO, 64], 'senha_validade_dias' => [0, 730], 'senha_sem_repetir' => [0, 12], 'sem_uso_dias' => [0, 180]];
        $boas = [];
        foreach (array_intersect_key((array) ($arquivo['regras'] ?? []), array_flip(self::REGRAS)) as $k => $v) {
            if (isset($faixa[$k]) ? is_int($v) && $v >= $faixa[$k][0] && $v <= $faixa[$k][1] : is_bool($v)) {
                $boas[$k] = $v;
            }
        }

        return $boas;
    }

    private function daEmpresa(string $permissao): bool
    {
        return preg_match('/^(location|selling_price_group)\.\d+$/', $permissao) === 1;
    }

    private function nome(string $n): string
    {
        return (string) preg_replace('/#\d+$/', '', $n);
    }
}
