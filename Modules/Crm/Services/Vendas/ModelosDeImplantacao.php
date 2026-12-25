<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Modelo de implantação por ramo (US-CRM-109): fases, tarefas, prazos, de quem é cada uma e o que depende
 * do quê. A empresa pode gravar os seus; sem modelo próprio, vale o que vem com o sistema.
 */
final class ModelosDeImplantacao
{
    public const RAMOS = ['geral' => 'Geral', 'grafica' => 'Gráfica', 'oficina' => 'Oficina', 'loja_de_roupa' => 'Loja de roupa', 'clinica' => 'Clínica'];

    /** [chave, fase, titulo, de_quem, dias úteis, depende_de] */
    private const BASE = [
        ['conversa', 'Preparar', 'Conversa de início: o que foi combinado, quem participa e a data de começar', 'equipe', 1, null],
        ['dados_empresa', 'Preparar', 'Mandar os dados da empresa, o logo e o certificado digital', 'cliente', 2, 'conversa'],
        ['planilhas', 'Preparar', 'Mandar as listas de clientes, produtos e contas em aberto', 'cliente', 3, 'conversa'],
        ['cadastro', 'Configurar', 'Cadastrar a empresa, as pessoas e o que cada uma pode ver', 'equipe', 1, 'dados_empresa'],
        ['fiscal', 'Configurar', 'Configurar a parte fiscal e emitir uma nota de teste', 'equipe', 2, 'cadastro'],
        ['carga', 'Carregar dados', 'Carregar as listas e conferir os totais com o cliente', 'equipe', 2, 'planilhas'],
        ['conferir_carga', 'Carregar dados', 'Conferir os totais e dizer que estão certos', 'cliente', 1, 'carga'],
        ['treino', 'Treinar', 'Treinar cada função no que ela usa todo dia', 'equipe', 3, 'conferir_carga'],
        ['ensaio', 'Treinar', 'Fazer um dia de trabalho de ensaio, do pedido ao recebimento', 'cliente', 1, 'treino'],
        ['comecar', 'Começar', 'Primeiro dia de uso, com alguém da equipe junto', 'equipe', 1, 'ensaio'],
    ];

    /** Só o que muda em cada ramo; entra depois da chave indicada. */
    private const DO_RAMO = [
        'grafica' => [['materiais', 'Configurar', 'Cadastrar materiais, acabamentos e regras de preço', 'equipe', 2, 'cadastro'], ['maquinas', 'Configurar', 'Mandar a lista de máquinas com largura e custo da hora', 'cliente', 2, 'conversa']],
        'oficina' => [['servicos', 'Configurar', 'Cadastrar serviços, tempos e peças mais usadas', 'equipe', 2, 'cadastro'], ['boxes', 'Configurar', 'Definir as etapas da ordem de serviço e os boxes', 'equipe', 1, 'cadastro']],
        'loja_de_roupa' => [['grade', 'Configurar', 'Cadastrar a grade de cor e tamanho e as etiquetas', 'equipe', 2, 'cadastro'], ['caixa', 'Configurar', 'Configurar o caixa, a gaveta e a impressora', 'equipe', 1, 'cadastro']],
        'clinica' => [['agenda', 'Configurar', 'Montar a agenda, os profissionais e os horários', 'equipe', 1, 'cadastro'], ['termos', 'Configurar', 'Mandar os termos e fichas que a clínica usa', 'cliente', 2, 'conversa']],
    ];

    /** @return list<array{id: int|null, nome: string, ramo: string, tarefas: list<array<string, mixed>>}> */
    public function todos(int $businessId): array
    {
        $proprios = DB::table('crm_implantacao_modelos')->where('business_id', $businessId)->where('ativo', true)->orderBy('nome')->get()
            ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'ramo' => (string) $m->ramo, 'tarefas' => (array) json_decode($m->tarefas, true)])->all();
        $doSistema = array_map(fn ($r) => ['id' => null, 'nome' => 'Padrão: '.self::RAMOS[$r], 'ramo' => $r, 'tarefas' => $this->doSistema($r)], array_keys(self::RAMOS));

        return [...$proprios, ...$doSistema];
    }

    /** @return list<array<string, mixed>> o modelo próprio do ramo, ou o do sistema */
    public function tarefas(int $businessId, string $ramo, ?int $modeloId = null): array
    {
        $m = DB::table('crm_implantacao_modelos')->where('business_id', $businessId)->where('ativo', true)
            ->when($modeloId !== null, fn ($q) => $q->where('id', $modeloId), fn ($q) => $q->where('ramo', $ramo))->orderByDesc('id')->first();
        if ($modeloId !== null && $m === null) {
            throw new \DomainException('Este modelo não existe mais.');
        }

        return $m !== null ? (array) json_decode($m->tarefas, true) : $this->doSistema($ramo);
    }

    /** @param list<array<string, mixed>> $tarefas */
    public function salvar(int $businessId, ?int $id, string $nome, string $ramo, array $tarefas): int
    {
        if (trim($nome) === '' || ! isset(self::RAMOS[$ramo])) {
            throw new \DomainException('Dê um nome ao modelo e escolha o ramo.');
        }
        $limpas = self::conferir($tarefas);
        $campos = ['nome' => mb_substr(trim($nome), 0, 120), 'ramo' => $ramo, 'tarefas' => json_encode($limpas, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        if ($id !== null) {
            abort_unless(DB::table('crm_implantacao_modelos')->where('business_id', $businessId)->where('id', $id)->update($campos) > 0, 404);

            return $id;
        }

        return (int) DB::table('crm_implantacao_modelos')->insertGetId($campos + ['business_id' => $businessId, 'created_at' => now()]);
    }

    /**
     * Confere e ordena: toda tarefa depois daquela de que depende. Volta em círculo é recusada.
     *
     * @return list<array{chave: string, fase: string, titulo: string, de_quem: string, dias: int, depende_de: string|null}>
     */
    public static function conferir(array $tarefas): array
    {
        $por = [];
        foreach ($tarefas as $t) {
            $titulo = mb_substr(trim((string) ($t['titulo'] ?? '')), 0, 191);
            if ($titulo === '') {
                throw new \DomainException('Toda tarefa precisa de um título.');
            }
            $chave = mb_substr(Str::slug((string) (($t['chave'] ?? '') ?: $titulo), '_'), 0, 40);
            if (isset($por[$chave])) {
                throw new \DomainException("A tarefa “{$titulo}” está repetida.");
            }
            $por[$chave] = ['chave' => $chave, 'fase' => mb_substr(trim((string) ($t['fase'] ?? '')) ?: 'Tarefas', 0, 60), 'titulo' => $titulo, 'de_quem' => ($t['de_quem'] ?? '') === 'cliente' ? 'cliente' : 'equipe',
                'dias' => max(1, min(120, (int) ($t['dias'] ?? 1))), 'depende_de' => ($t['depende_de'] ?? null) ?: null];
        }
        if ($por === []) {
            throw new \DomainException('O modelo precisa de tarefas.');
        }
        $ordem = [];
        while (count($ordem) < count($por)) {
            $antes = count($ordem);
            foreach ($por as $c => $t) {
                if (isset($ordem[$c])) {
                    continue;
                }
                if ($t['depende_de'] !== null && ! isset($por[$t['depende_de']])) {
                    throw new \DomainException("“{$t['titulo']}” depende de uma tarefa que não existe.");
                }
                if ($t['depende_de'] === null || isset($ordem[$t['depende_de']])) {
                    $ordem[$c] = $t;
                }
            }
            if (count($ordem) === $antes) {
                throw new \DomainException('Há tarefas que dependem umas das outras em círculo.');
            }
        }

        return array_values($ordem);
    }

    /** @return list<array<string, mixed>> */
    private function doSistema(string $ramo): array
    {
        $lista = self::BASE;
        foreach (self::DO_RAMO[$ramo] ?? [] as $extra) {
            $lista[] = $extra;
        }
        $t = array_map(fn ($x) => ['chave' => $x[0], 'fase' => $x[1], 'titulo' => $x[2], 'de_quem' => $x[3], 'dias' => $x[4], 'depende_de' => $x[5]], $lista);
        $fases = ['Preparar', 'Configurar', 'Carregar dados', 'Treinar', 'Começar'];
        usort($t, fn ($a, $b) => array_search($a['fase'], $fases, true) <=> array_search($b['fase'], $fases, true));

        return self::conferir($t);
    }
}
