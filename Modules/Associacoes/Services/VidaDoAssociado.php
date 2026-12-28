<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;

/**
 * Entrar de novo, trocar de associação, dependentes e exclusão com defesa e recurso (Código Civil,
 * art. 57: a exclusão só vale com justa causa, em procedimento que assegure defesa e recurso, nos
 * termos do estatuto). Os prazos vêm do estatuto, então a associação os informa.
 */
final class VidaDoAssociado
{
    public function __construct(private readonly MensalidadesDaAssociada $mensalidades) {}

    /** Quem saiu volta no mesmo cadastro. Os meses fora não são cobrados e o histórico continua. */
    public function voltar(Associada $a, ?Carbon $em = null, ?int $associacaoId = null): Associada
    {
        $em = ($em ?? now())->copy()->startOfDay();
        if ($a->situacao !== 'desligada') {
            throw new DomainException('Esta pessoa já é associada.');
        }
        if ($a->desligada_em !== null && $em->lt($a->desligada_em)) {
            throw new DomainException('A volta não pode ser antes da saída, em '.$a->desligada_em->format('d/m/Y').'.');
        }

        return DB::transaction(function () use ($a, $em, $associacaoId) {
            $saida = $a->desligada_em?->toDateString();
            // Cobrança que seguiu durante a saída para aqui: a nova começa quando a diretoria gerar.
            $this->mensalidades->cobrando($a) && $this->mensalidades->encerrar($a, 'Reativada na associação');
            $a->forceFill(['situacao' => 'ativa', 'entrou_em' => $em->toDateString(), 'desligada_em' => null] + ($associacaoId !== null ? ['associacao_id' => $associacaoId] : []))->save();
            Trilha::registrar((int) $a->business_id, (int) $a->associacao_id, 'associado', (int) $a->id, 'voltou', ['saiu_em' => $saida], ['voltou_em' => $em->toDateString()]);

            return $a;
        });
    }

    /** Muda de associação dentro da mesma empresa: a cobrança antiga encerra e a nova se gera lá. */
    public function transferir(Associada $a, Associacao $para): array
    {
        if ((int) $para->business_id !== (int) $a->business_id || (int) $para->id === (int) $a->associacao_id || $para->situacao === 'desligada') {
            throw new DomainException('Escolha outra associação ativa da rede.');
        }
        if ($a->situacao !== 'ativa') {
            throw new DomainException('Só dá para transferir quem está ativo.');
        }

        return DB::transaction(function () use ($a, $para) {
            $de = (int) $a->associacao_id;
            $c = $this->mensalidades->encerrar($a, 'Transferida de associação');
            $a->forceFill(['associacao_id' => (int) $para->id, 'categoria_id' => null, 'desconto_pct' => null, 'desconto_ate' => null, 'desconto_motivo' => null])->save();
            Trilha::registrar((int) $a->business_id, (int) $para->id, 'associado', (int) $a->id, 'transferido', ['associacao_id' => $de], ['associacao_id' => (int) $para->id]);

            return $c;
        });
    }

    public function abrirExclusao(Associada $a, int $autorId, string $motivo, int $diasDefesa): int
    {
        if ($a->situacao !== 'ativa') {
            throw new DomainException('Esta pessoa já não é associada.');
        }
        if (mb_strlen(trim($motivo)) < 10 || $diasDefesa < 1 || $diasDefesa > 90) {
            throw new DomainException('Escreva o motivo e o prazo de defesa que está no estatuto (1 a 90 dias).');
        }

        return DB::transaction(function () use ($a, $autorId, $motivo, $diasDefesa) {
            Associada::query()->whereKey($a->id)->lockForUpdate()->first(['id']);
            if (DB::table('assoc_exclusoes')->where('business_id', (int) $a->business_id)->where('associada_id', $a->id)->whereNull('encerrada_em')->exists()) {
                throw new DomainException('Já existe um processo de exclusão aberto.');
            }
            $id = (int) DB::table('assoc_exclusoes')->insertGetId(['business_id' => (int) $a->business_id, 'associada_id' => $a->id, 'motivo' => Crypt::encryptString(trim($motivo)), 'aberta_em' => now()->toDateString(),
                'defesa_ate' => now()->addDays($diasDefesa)->toDateString(), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
            Trilha::registrar((int) $a->business_id, (int) $a->associacao_id, 'associado', (int) $a->id, 'exclusao_aberta', null, ['processo' => $id]);

            return $id;
        });
    }

    public function registrarDefesa(int $businessId, int $id, string $texto): void
    {
        $this->mudar($businessId, $id, function ($p) use ($texto) {
            if ($p->decisao !== null) {
                throw new DomainException('A diretoria já decidiu. Agora cabe recurso.');
            }

            return ['defesa' => Crypt::encryptString($this->texto($texto, 'a defesa')), 'defesa_em' => now()->toDateString()];
        }, 'defesa');
    }

    /** Decidir antes do fim do prazo só com a defesa entregue. Excluir ainda não desliga: corre o prazo do recurso. */
    public function decidir(int $businessId, int $id, string $decisao, string $texto, int $diasRecurso): void
    {
        $this->mudar($businessId, $id, function ($p) use ($decisao, $texto, $diasRecurso) {
            if ($p->decisao !== null) {
                throw new DomainException('Este processo já foi decidido.');
            }
            if (! in_array($decisao, ['excluir', 'arquivar'], true)) {
                throw new DomainException('Escolha excluir ou arquivar.');
            }
            if ($p->defesa === null && now()->toDateString() <= $p->defesa_ate) {
                throw new DomainException('O prazo de defesa vai até '.Carbon::parse($p->defesa_ate)->format('d/m/Y').'. Espere a defesa ou o fim do prazo.');
            }
            if ($decisao === 'excluir' && ($diasRecurso < 1 || $diasRecurso > 90)) {
                throw new DomainException('Informe o prazo de recurso do estatuto (1 a 90 dias).');
            }

            return ['decisao' => $decisao, 'decisao_texto' => Crypt::encryptString($this->texto($texto, 'o motivo da decisão')), 'decidida_em' => now()->toDateString()]
                + ($decisao === 'excluir' ? ['recurso_ate' => now()->addDays($diasRecurso)->toDateString()] : ['encerrada_em' => now()->toDateString()]);
        }, 'decisao');
    }

    public function registrarRecurso(int $businessId, int $id, string $texto): void
    {
        $this->mudar($businessId, $id, function ($p) use ($texto) {
            if ($p->decisao !== 'excluir' || $p->recurso !== null || now()->toDateString() > $p->recurso_ate) {
                throw new DomainException('Não cabe recurso: ou não houve exclusão, ou o prazo passou, ou já foi apresentado.');
            }

            return ['recurso' => Crypt::encryptString($this->texto($texto, 'o recurso')), 'recurso_em' => now()->toDateString()];
        }, 'recurso');
    }

    /** Fecha o processo: só aqui a pessoa é desligada, depois do recurso julgado ou do prazo sem recurso. */
    public function concluir(int $businessId, int $id, ?string $decisaoDoRecurso = null): string
    {
        return DB::transaction(function () use ($businessId, $id, $decisaoDoRecurso) {
            $p = $this->processo($businessId, $id);
            if ($p->decisao !== 'excluir') {
                throw new DomainException('Não há exclusão decidida para concluir.');
            }
            if ($p->recurso === null && now()->toDateString() <= $p->recurso_ate) {
                throw new DomainException('O prazo de recurso vai até '.Carbon::parse($p->recurso_ate)->format('d/m/Y').'.');
            }
            if ($p->recurso !== null && ! in_array($decisaoDoRecurso, ['manter', 'reformar'], true)) {
                throw new DomainException('Informe o que foi decidido no recurso: manter ou reformar.');
            }
            $reformou = $p->recurso !== null && $decisaoDoRecurso === 'reformar';
            DB::table('assoc_exclusoes')->where('id', $id)->update(['recurso_decisao' => $p->recurso !== null ? $decisaoDoRecurso : null, 'encerrada_em' => now()->toDateString(), 'updated_at' => now()]);
            $a = Associada::query()->where('business_id', $businessId)->findOrFail((int) $p->associada_id);
            if (! $reformou && $a->situacao === 'ativa') {
                $a->forceFill(['situacao' => 'desligada', 'desligada_em' => now()->toDateString()])->save();
                $this->mensalidades->encerrar($a, 'Exclusão da associação');
                app(AparelhosDaAssociada::class)->revogarDaAssociada($businessId, (int) $a->id);
            }
            Trilha::registrar($businessId, (int) $a->associacao_id, 'associado', (int) $a->id, $reformou ? 'exclusao_reformada' : 'excluido', null, ['processo' => $id]);

            return $reformou ? 'A exclusão caiu no recurso. A pessoa continua associada.' : 'Exclusão concluída. A pessoa foi desligada e a cobrança parou.';
        });
    }

    private function mudar(int $businessId, int $id, callable $fn, string $acao): void
    {
        DB::transaction(function () use ($businessId, $id, $fn, $acao) {
            $p = $this->processo($businessId, $id);
            DB::table('assoc_exclusoes')->where('id', $id)->update($fn($p) + ['updated_at' => now()]);
            Trilha::registrar($businessId, null, 'exclusao', $id, $acao);
        });
    }

    private function processo(int $businessId, int $id): object
    {
        $p = DB::table('assoc_exclusoes')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
        if ($p === null || $p->encerrada_em !== null) {
            throw new DomainException('Processo não encontrado ou já encerrado.');
        }

        return $p;
    }

    private function texto(string $t, string $o): string
    {
        if (mb_strlen(trim($t)) < 5) {
            throw new DomainException('Escreva '.$o.'.');
        }

        return trim($t);
    }
}
