<?php

declare(strict_types=1);

namespace App\Support\Desenvolvimento;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * O que está ligado no trabalho da equipe de desenvolvimento (Chamados e Equipe).
 *
 * Tudo nasce DESLIGADO: função nova e regra que muda o dia a dia só valem depois que o superadmin
 * liga em Equipe › Ajustes. A chave é da plataforma, não de uma empresa: a equipe é uma só. As do
 * grupo "cliente" aparecem para quem usa o sistema e aceitam uma lista de empresas, para liberar
 * uma primeiro e as outras depois.
 */
final class RecursosDoDesenvolvimento
{
    private const CHAVE = 'desenvolvimento_recursos';

    private const CHAVE_AJUSTES = 'desenvolvimento_ajustes';

    /** @var array<string, array{grupo: string, nome: string, efeito: string}> */
    public const CATALOGO = [
        // Regras: mudam o que hoje é aceito.
        'so_dono_decide' => ['grupo' => 'regra', 'nome' => 'Só você libera o que espera decisão', 'efeito' => 'Outra pessoa da equipe não aprova nem recusa a tarefa que espera você, e a tarefa nova que ela cria nasce esperando.'],
        'telas_so_equipe' => ['grupo' => 'regra', 'nome' => 'Telas técnicas só para a equipe', 'efeito' => 'O mapa de ferramentas e as conversas do Claude deixam de abrir para usuário de empresa cliente.'],
        'subtarefas_primeiro' => ['grupo' => 'regra', 'nome' => 'Subtarefas antes da principal', 'efeito' => 'A tarefa principal só termina quando as subtarefas terminam.'],
        'um_ciclo_ativo' => ['grupo' => 'regra', 'nome' => 'Um ciclo ativo por projeto', 'efeito' => 'Para abrir outro, é preciso fechar o atual.'],
        'conferencia' => ['grupo' => 'regra', 'nome' => 'Outra pessoa confere antes de terminar', 'efeito' => 'A tarefa só termina com o teste escrito e a conferência de outra pessoa. O código juntado para em conferência.'],
        'limite_andamento' => ['grupo' => 'regra', 'nome' => 'Limite de tarefas em andamento', 'efeito' => 'Quem está no limite termina uma antes de começar outra.'],
        'papeis' => ['grupo' => 'regra', 'nome' => 'Papéis separados', 'efeito' => 'Cada pessoa só faz, decide ou publica conforme o papel dela. Sem papel marcado, só vê.'],
        'duas_aprovacoes' => ['grupo' => 'regra', 'nome' => 'Duas aprovações para mudança sensível', 'efeito' => 'A tarefa marcada como sensível só termina com o sim de duas pessoas.'],
        'senha_recusada' => ['grupo' => 'regra', 'nome' => 'Senha colada é recusada', 'efeito' => 'Tarefa ou comentário com senha, chave ou cartão não é gravado.'],
        'acesso_por_programa' => ['grupo' => 'regra', 'nome' => 'Acesso por programa segue o login', 'efeito' => 'A chave de programa de quem é da equipe do oimpresso só vale enquanto a pessoa pode entrar no sistema (a dos clientes já é assim). Confira antes se algum programa usa a chave de alguém sem login.'],
        // Funções da equipe.
        'tarefa_na_tela' => ['grupo' => 'equipe', 'nome' => 'Criar e mudar tarefa na tela', 'efeito' => 'Nova tarefa, gaveta com situação, prazo, quem faz, comentário e histórico.'],
        'fila_por_resultado' => ['grupo' => 'equipe', 'nome' => 'Fila por resultado', 'efeito' => 'Ordena pelo que ajuda mais clientes com menos trabalho, com a conta à vista.'],
        'defeitos' => ['grupo' => 'equipe', 'nome' => 'Defeitos no ar', 'efeito' => 'Os erros do sistema viram tarefa num clique, com prazo pela gravidade e aviso se voltarem.'],
        'versoes' => ['grupo' => 'equipe', 'nome' => 'Versões', 'efeito' => 'O que saiu em cada versão, o que falta para a próxima e quem está em qual. O chamado passa a terminar, e a responder o cliente, quando a versão sai, e não quando o código é juntado.'],
        'novidades' => ['grupo' => 'equipe', 'nome' => 'Novidades', 'efeito' => 'Escrever o que mudou. O cliente só vê depois do seu sim e com a chave dele ligada.'],
        'horas' => ['grupo' => 'equipe', 'nome' => 'Horas', 'efeito' => 'Horas por tarefa e por cliente, com fechamento do mês.'],
        'ciclos' => ['grupo' => 'equipe', 'nome' => 'Ciclos', 'efeito' => 'Ciclo de trabalho com meta, o que cabe na equipe e o que falta.'],
        'medidas' => ['grupo' => 'equipe', 'nome' => 'Medidas e semana', 'efeito' => 'Tempo até a entrega, versões com problema, tarefa parada e o resumo da semana.'],
        'regras_prontas' => ['grupo' => 'equipe', 'nome' => 'Regras prontas', 'efeito' => 'Quando a tarefa muda, avisa alguém ou muda outra coisa.'],
        'ia' => ['grupo' => 'equipe', 'nome' => 'Sugestões da IA', 'efeito' => 'Sugere título, parte do sistema, prioridade e rascunhos. Gasta do limite de IA da sua empresa.'],
        'apagar_relator' => ['grupo' => 'equipe', 'nome' => 'Apagar os dados de quem relatou', 'efeito' => 'No chamado concluído, a pedido da pessoa: somem nome, telefone, e-mail e documento. O histórico protegido da tarefa guarda o registro antigo, sem acesso pelas telas. Só você vê o botão.'],
        // Aparecem para quem usa o sistema: aceitam lista de empresas.
        'cliente_novidades' => ['grupo' => 'cliente', 'nome' => 'O cliente vê as novidades', 'efeito' => 'Novidades publicadas e avisos de manutenção aparecem dentro do sistema.'],
        'cliente_prazo' => ['grupo' => 'cliente', 'nome' => 'O cliente vê o prazo', 'efeito' => 'Quem pediu vê o prazo prometido em Meus chamados e é avisado se mudar.'],
        'cliente_nota' => ['grupo' => 'cliente', 'nome' => 'O cliente diz se ficou bom', 'efeito' => 'Quem pediu dá uma nota quando o chamado termina.'],
        'cliente_plano' => ['grupo' => 'cliente', 'nome' => 'O cliente vê o plano e apoia', 'efeito' => 'Mostra o que está planejado, só o que você escolheu, e quem quer pode apoiar.'],
    ];

    /** Números que a equipe muda em Ajustes. */
    public const AJUSTES = [
        'limite_por_pessoa' => 3,        // tarefas em andamento por pessoa
        'dias_parada' => 5,              // sem mudança há tantos dias = parada
        'manutencao_pct' => 20,          // parte do ciclo reservada para manutenção
        'peso_contrato' => 0,            // 0 a 10; quanto o valor do contrato pesa na fila
        'horas_gravidade_1' => 240,      // horas úteis para resolver, por gravidade
        'horas_gravidade_2' => 80,
        'horas_gravidade_3' => 24,
        'horas_gravidade_4' => 4,
    ];

    public static function ligado(string $recurso, ?int $empresa = null): bool
    {
        $valor = self::todos()[$recurso] ?? false;

        return is_array($valor)
            ? $empresa !== null && in_array($empresa, $valor, true)
            : $valor === true;
    }

    /** @return array{key: string, label: string, href: string}|null  a aba na Equipe, quando há o que mostrar */
    public static function abaDaEquipe(): ?array
    {
        return self::algumaAba() ? ['key' => 'desenvolvimento', 'label' => 'Desenvolvimento', 'href' => '/forja/desenvolvimento'] : null;
    }

    /** Alguma aba da tela Desenvolvimento está ligada? */
    public static function algumaAba(): bool
    {
        return array_intersect_key(self::todos(), array_flip(['defeitos', 'ciclos', 'versoes', 'novidades', 'horas', 'medidas'])) !== [];
    }

    /** @return list<int>|null  as empresas que têm o recurso; nulo = todas */
    public static function empresas(string $recurso): ?array
    {
        $valor = self::todos()[$recurso] ?? [];

        return $valor === true ? null : $valor;
    }

    /** Ligado para todos ou para pelo menos uma empresa. */
    public static function ligadoEmAlgum(string $recurso): bool
    {
        return ! in_array(self::todos()[$recurso] ?? false, [false, []], true);
    }

    /**
     * Estado gravado: `true` ligado para todos, lista de empresas, ou ausente = desligado.
     *
     * @return array<string, true|list<int>>
     */
    public static function todos(): array
    {
        return array_intersect_key(self::ler(self::CHAVE), self::CATALOGO);
    }

    /** @return array<string, bool>  o que a pessoa desta empresa vê, em uma leitura só */
    public static function doCliente(int $empresa): array
    {
        $todos = self::todos();
        $ve = static fn (string $r): bool => ($todos[$r] ?? false) === true || in_array($empresa, (array) ($todos[$r] ?? []), true);

        return ['novidades' => $ve('cliente_novidades'), 'plano' => $ve('cliente_plano')];
    }

    /** @param  bool|list<int>  $valor */
    public static function gravar(string $recurso, bool|array $valor): void
    {
        $grupo = self::CATALOGO[$recurso]['grupo'] ?? throw new InvalidArgumentException("Recurso desconhecido: {$recurso}");
        if (is_array($valor)) {
            if ($grupo !== 'cliente') {
                throw new InvalidArgumentException('Este recurso é da equipe: liga ou desliga para todos.');
            }
            $valor = array_values(array_unique(array_filter(array_map('intval', $valor), static fn (int $id): bool => $id > 0)));
        }

        DB::transaction(function () use ($recurso, $valor): void {
            DB::table('system')->where('key', self::CHAVE)->lockForUpdate()->get();
            $todos = self::todos();
            unset($todos[$recurso]);
            if ($valor === true || (is_array($valor) && $valor !== [])) {
                $todos[$recurso] = $valor;
            }
            DB::table('system')->updateOrInsert(['key' => self::CHAVE], ['value' => json_encode((object) $todos)]);
        });
    }

    public static function ajuste(string $nome): int
    {
        $padrao = self::AJUSTES[$nome] ?? throw new InvalidArgumentException("Ajuste desconhecido: {$nome}");
        $valor = self::ler(self::CHAVE_AJUSTES)[$nome] ?? null;

        return is_int($valor) ? $valor : $padrao;
    }

    /** @return array<string, int> */
    public static function ajustes(): array
    {
        return array_combine(array_keys(self::AJUSTES), array_map(self::ajuste(...), array_keys(self::AJUSTES)));
    }

    /** @param  array<string, int>  $novos */
    public static function gravarAjustes(array $novos): void
    {
        $novos = array_map(static fn ($v): int => max(0, (int) $v), array_intersect_key($novos, self::AJUSTES));
        DB::table('system')->updateOrInsert(['key' => self::CHAVE_AJUSTES], ['value' => json_encode($novos + self::ajustes())]);
    }

    /** @return array<string, mixed> */
    private static function ler(string $chave): array
    {
        try {
            $cru = json_decode((string) DB::table('system')->where('key', $chave)->value('value'), true);
        } catch (Throwable) {
            return []; // banco sem a tabela (instalação, teste de unidade): tudo desligado
        }

        return is_array($cru) ? $cru : [];
    }
}
