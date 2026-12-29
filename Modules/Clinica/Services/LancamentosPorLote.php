<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use Closure;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * O lançamento de controlado e de vacina: um para cada movimento do lote, com paciente, dose, motivo e quem
 * fez. O banco não deixa mudar nem apagar; erro se corrige com estorno, uma vez só. O saldo continua sendo a
 * soma dos movimentos, e a soma dos lançamentos tem de dar o mesmo número.
 */
final class LancamentosPorLote
{
    public const ENTRADA = 'entrada';

    public const USO = 'uso';

    public const PERDA = 'perda';

    public const DIFERENCA = 'diferenca';

    public const ESTORNO = 'estorno';

    public function __construct(private readonly MateriaisDaClinica $materiais) {}

    /**
     * O mesmo envio grava uma vez só, também quando os dois chegam juntos. `null` quer dizer repetido.
     *
     * @param  Closure(): int  $fn
     */
    public function umaVez(int $businessId, string $tabela, ?string $chave, Closure $fn): ?int
    {
        if ($this->jaGravou($businessId, $tabela, $chave)) {
            return null;
        }
        try {
            return DB::transaction($fn);
        } catch (UniqueConstraintViolationException $e) {
            return $this->jaGravou($businessId, $tabela, $chave) ? null : throw $e;
        }
    }

    /** @phpstan-impure o outro envio pode gravar entre uma leitura e a outra */
    private function jaGravou(int $businessId, string $tabela, ?string $chave): bool
    {
        return $chave !== null && DB::table($tabela)->where('business_id', $businessId)->where('chave', $chave)->exists();
    }

    /** Lote que pode sair para um paciente: dentro da validade no dia do uso, sem bloqueio e com saldo. @return array<string, mixed> o lote travado */
    public function liberadoParaUso(int $businessId, int $loteId, string $tipo, float $quantidade, string $dia): array
    {
        $l = $this->materiais->travarLote($businessId, $loteId, $tipo);
        if ($l['recolhido'] || $l['isolado']) {
            throw new DomainException('Este lote está bloqueado. Não use e fale com o responsável técnico.');
        }
        if ($l['validade'] !== null && $l['validade'] < $dia) {
            throw new DomainException('Este lote está vencido.');
        }
        $this->cabe($l['saldo'], $quantidade);

        return $l;
    }

    public function cabe(float $saldo, float $quantidade): void
    {
        if (round($quantidade, 3) <= 0) {
            throw new DomainException('Informe a quantidade.');
        }
        if ($quantidade > $saldo + 0.0005) {
            throw new DomainException('A quantidade passa do que há no lote.');
        }
    }

    /**
     * Move o lote e grava o lançamento. O lote já está travado e o saldo, conferido.
     *
     * @param  array{contact_id?: ?int, dose?: ?string, motivo?: ?string, documento?: ?string, quando?: ?string, proxima_em?: ?string, segunda_pessoa_id?: ?int, estorno_de?: ?int, chave?: ?string, texto?: string}  $o
     */
    public function lancar(int $businessId, int $userId, int $loteId, string $tipo, float $quantidade, array $o = []): int
    {
        // O movimento leva só a palavra do tipo: motivo escrito pela pessoa fica cifrado no lançamento.
        $movimento = $this->materiais->mover($businessId, $loteId, null, $quantidade, $o['texto'] ?? $tipo, $userId);

        return $this->contar($businessId, $userId, $loteId, $movimento, $tipo, $quantidade, $o);
    }

    /**
     * Só o lançamento, para movimento que já existe (a entrada).
     *
     * @param  array<string, mixed>  $o  as mesmas chaves de `lancar`
     */
    public function contar(int $businessId, int $userId, int $loteId, int $movimentoId, string $tipo, float $quantidade, array $o = []): int
    {
        $limpo = fn (string $k) => isset($o[$k]) && trim((string) $o[$k]) !== '' ? trim((string) $o[$k]) : null;
        $dose = $limpo('dose');
        $motivo = $limpo('motivo');

        return (int) DB::table('clinica_lancamentos')->insertGetId([
            'business_id' => $businessId, 'lote_id' => $loteId, 'movimento_id' => $movimentoId, 'tipo' => $tipo, 'quantidade' => round($quantidade, 3),
            'contact_id' => $o['contact_id'] ?? null,
            'dose' => $dose === null ? null : Crypt::encryptString($dose),
            'motivo' => $motivo === null ? null : Crypt::encryptString($motivo),
            'documento' => $limpo('documento'), 'quando' => $o['quando'] ?? now()->toDateString(), 'proxima_em' => $o['proxima_em'] ?? null,
            'user_id' => $userId, 'segunda_pessoa_id' => $o['segunda_pessoa_id'] ?? null, 'estorno_de' => $o['estorno_de'] ?? null, 'chave' => $o['chave'] ?? null, 'created_at' => now(),
        ]);
    }

    /** Desfaz um lançamento com o movimento contrário. O original fica. */
    public function estornar(int $businessId, int $userId, int $id, string $tipoDoMaterial, string $motivo, ?int $segunda = null, ?string $chave = null): ?int
    {
        if (mb_strlen(trim($motivo)) < 3) {
            throw new DomainException('Escreva o motivo do estorno.');
        }

        return $this->umaVez($businessId, 'clinica_lancamentos', $chave, function () use ($businessId, $userId, $id, $tipoDoMaterial, $motivo, $segunda, $chave) {
            $o = DB::table('clinica_lancamentos')->where('business_id', $businessId)->where('id', $id)->first(['id', 'lote_id', 'tipo', 'quantidade', 'contact_id']) ?? throw new DomainException('Lançamento não encontrado.');
            $l = $this->materiais->travarLote($businessId, (int) $o->lote_id, $tipoDoMaterial);
            if (in_array($o->tipo, [self::ESTORNO, self::DIFERENCA], true)) {
                throw new DomainException($o->tipo === self::ESTORNO ? 'Um estorno não se estorna. Lance de novo o que faltou.' : 'O acerto da contagem se corrige com outra contagem.');
            }
            if (DB::table('clinica_lancamentos')->where('business_id', $businessId)->where('estorno_de', $id)->lockForUpdate()->exists()) {
                throw new DomainException('Este lançamento já foi estornado.');
            }
            $volta = -round((float) $o->quantidade, 3);
            if ($l['saldo'] + $volta < -0.0005) {
                throw new DomainException('Parte desta entrada já saiu do lote. Estorne antes as saídas.');
            }

            return $this->lancar($businessId, $userId, (int) $o->lote_id, self::ESTORNO, $volta, ['contact_id' => $o->contact_id !== null ? (int) $o->contact_id : null, 'motivo' => $motivo,
                'segunda_pessoa_id' => $segunda, 'estorno_de' => $id, 'chave' => $chave, 'texto' => 'estorno: '.$o->tipo]);
        });
    }

    /**
     * A segunda pessoa é outra, da mesma empresa, e também cuida de controlado.
     *
     * @return array<int, string> quem pode ser, sem o autor
     */
    public function testemunhas(int $businessId, int $autorId): array
    {
        $equipe = DB::table('clinica_membros')->where('business_id', $businessId)->where('user_id', '!=', $autorId)->pluck('user_id');

        return User::query()->where('business_id', $businessId)->where('status', 'active')->whereIn('id', $equipe)->orderBy('first_name')->get()
            ->filter(fn (User $u) => $u->can('clinica.controlados'))->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();
    }

    public function conferirTestemunha(int $businessId, int $autorId, ?int $segunda, bool $exige): ?int
    {
        if ($segunda === null) {
            return $exige ? throw new DomainException('Escolha a segunda pessoa que acompanhou.') : null;
        }

        return array_key_exists($segunda, $this->testemunhas($businessId, $autorId)) ? $segunda : throw new DomainException('A segunda pessoa precisa ser outra, da equipe, com acesso aos controlados.');
    }

    /** A segunda pessoa confirma com o próprio login. Repetir não grava de novo. */
    public function confirmar(int $businessId, int $userId, int $id): void
    {
        $quem = DB::table('clinica_lancamentos')->where('business_id', $businessId)->where('id', $id)->value('segunda_pessoa_id');
        if ($quem === null || (int) $quem !== $userId) {
            throw new DomainException('Só a segunda pessoa escolhida confirma este lançamento.');
        }
        DB::table('clinica_lancamento_confirmacoes')->insertOrIgnore(['business_id' => $businessId, 'lancamento_id' => $id, 'user_id' => $userId, 'created_at' => now()]);
    }

    public static function abrir(?string $cifrado): ?string
    {
        return $cifrado === null ? null : Crypt::decryptString($cifrado);
    }
}
