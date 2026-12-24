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

    /** @var array<string, array{grupo: string, nome: string, efeito: string}> */
    public const CATALOGO = [
        // Regras: mudam o que hoje é aceito.
        'so_dono_decide' => ['grupo' => 'regra', 'nome' => 'Só você libera o que espera decisão', 'efeito' => 'Outra pessoa da equipe não aprova nem recusa a tarefa que espera você.'],
        'telas_so_equipe' => ['grupo' => 'regra', 'nome' => 'Telas técnicas só para a equipe', 'efeito' => 'O mapa de ferramentas e as conversas do Claude deixam de abrir para usuário de empresa cliente.'],
        'subtarefas_primeiro' => ['grupo' => 'regra', 'nome' => 'Subtarefas antes da principal', 'efeito' => 'A tarefa principal só termina quando as subtarefas terminam.'],
        'um_ciclo_ativo' => ['grupo' => 'regra', 'nome' => 'Um ciclo ativo por projeto', 'efeito' => 'Para abrir outro, é preciso fechar o atual.'],
    ];

    public static function ligado(string $recurso, ?int $empresa = null): bool
    {
        $valor = self::todos()[$recurso] ?? false;

        return is_array($valor)
            ? $empresa !== null && in_array($empresa, $valor, true)
            : $valor === true;
    }

    /**
     * Estado gravado: `true` ligado para todos, lista de empresas, ou ausente = desligado.
     *
     * @return array<string, true|list<int>>
     */
    public static function todos(): array
    {
        try {
            $cru = json_decode((string) DB::table('system')->where('key', self::CHAVE)->value('value'), true);
        } catch (Throwable) {
            return []; // banco sem a tabela (instalação, teste de unidade): tudo desligado
        }

        return array_intersect_key(is_array($cru) ? $cru : [], self::CATALOGO);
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
}
