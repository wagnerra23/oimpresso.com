<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Quem mudou o quê, com o valor de antes e o de depois. O banco não deixa alterar nem apagar. */
final class Trilha
{
    /** Campos que entram na trilha, por tabela. Texto pessoal fica de fora de propósito. */
    private const CAMPOS = [
        'assoc_associadas' => ['associado', ['situacao', 'entrou_em', 'desligada_em', 'associacao_id', 'categoria_id', 'desconto_pct', 'desconto_ate', 'desconto_motivo']],
        'assoc_associacoes' => ['associacao', ['nome', 'cnpj', 'situacao', 'mensalidade_valor', 'mensalidade_dia', 'mensalidade_auto', 'mensalidade_conta_id', 'mandato_ate', 'diretoria']],
        'assoc_documentos' => ['documento', ['tipo', 'validade', 'situacao', 'removido_em', 'removido_motivo', 'substituido_em', 'arquivo_id']],
    ];

    public static function registrar(int $businessId, ?int $associacaoId, string $sujeito, int $sujeitoId, string $acao, ?array $antes = null, ?array $depois = null, ?int $userId = null): void
    {
        DB::table('assoc_trilha')->insert(['business_id' => $businessId, 'associacao_id' => $associacaoId, 'sujeito' => $sujeito, 'sujeito_id' => $sujeitoId, 'acao' => $acao,
            'antes' => $antes !== null ? json_encode($antes, JSON_UNESCAPED_UNICODE) : null, 'depois' => $depois !== null ? json_encode($depois, JSON_UNESCAPED_UNICODE) : null,
            'user_id' => $userId ?? (auth()->id() !== null ? (int) auth()->id() : null), 'created_at' => now()]);
    }

    /** Ligado aos models no provider: criar e mudar viram uma linha cada, só com os campos da lista. */
    public static function doModel(Model $m, string $acao): void
    {
        [$sujeito, $campos] = self::CAMPOS[$m->getTable()] ?? [null, []];
        if ($sujeito === null) {
            return;
        }
        $mudou = $acao === 'criou' ? array_intersect_key($m->getAttributes(), array_flip($campos)) : array_intersect_key($m->getChanges(), array_flip($campos));
        if ($mudou === []) {
            return;
        }
        $antes = $acao === 'criou' ? null : array_intersect_key($m->getPrevious(), $mudou);
        self::registrar((int) $m->getAttribute('business_id'), (int) ($m->getTable() === 'assoc_associacoes' ? $m->getKey() : $m->getAttribute('associacao_id')) ?: null, $sujeito, (int) $m->getKey(), $acao, $antes, $mudou);
    }
}
