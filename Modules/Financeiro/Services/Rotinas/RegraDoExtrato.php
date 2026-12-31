<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;

/**
 * Linha do extrato que se repete (tarifa, imposto, assinatura) vira lançamento pago e classificado, sozinha (US-FIN-101).
 * Vale para as que já estão esperando e, de hora em hora, para as que chegarem. Desfazer é na Conciliação. A linha que pode
 * ser de uma conta já lançada não entra sozinha: fica na Conciliação para a pessoa ligar uma à outra.
 */
final class RegraDoExtrato extends Rotina
{
    public function chave(): string
    {
        return 'regras_extrato';
    }

    public function paraFazer(): array
    {
        return ['financeiro.conciliacao.manage'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'texto', 'rotulo' => 'Quando o extrato tiver o texto', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'lado', 'rotulo' => 'Tipo da linha', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [['id' => 'pagar', 'texto' => 'Saída do banco'], ['id' => 'receber', 'texto' => 'Entrada no banco']]],
            ['nome' => 'descricao', 'rotulo' => 'Lançar como', 'tipo' => 'texto', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Plano de contas', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$texto, $lado, $descricao] = $this->conta($biz, $d);
        [$linhas, $ficam] = self::separar($biz, $lado, self::linhas($biz, $texto, $lado));

        return $this->quadro(['Dia', 'Texto do extrato', 'Lançar como', 'Valor'], $linhas->map(fn ($l) => [self::dia($l->dia), (string) $l->descricao, $descricao, self::reais(abs(self::centavos($l->valor)))])->all(),
            [['Linhas esperando agora', (string) $linhas->count()], ['Total', self::reais($linhas->sum(fn ($l) => abs(self::centavos($l->valor))))]], 
            ['As próximas linhas com este texto entram sozinhas.', ...($ficam->isEmpty() ? [] : [$ficam->count().' linha(s) ficam na Conciliação: já existe conta do mesmo valor perto da data. Ligue a linha a ela para não contar duas vezes.'])]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$texto, $lado, $descricao, $plano] = $this->conta($biz, $d);
        DB::table('fin_regras_lancamento')->where('business_id', $biz)->where('texto', $texto)->where('lado', $lado)->update(['ativa' => false, 'updated_at' => now()]); // a nova toma o lugar
        DB::table('fin_regras_lancamento')->insert(['business_id' => $biz, 'texto' => $texto, 'lado' => $lado, 'descricao' => $descricao, 'plano_conta_id' => $plano, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Regra guardada. '.self::aplicar($biz).' linha(s) lançada(s) agora.';
    }

    /** Lança as linhas que batem com as regras da empresa. @return int quantas */
    public static function aplicar(int $biz): int
    {
        $feitas = 0;
        foreach (DB::table('fin_regras_lancamento')->where('business_id', $biz)->where('ativa', true)->orderBy('id')->get() as $r) {
            foreach (self::linhas($biz, $r->texto, $r->lado) as $l) { // uma a uma: a que acabou de entrar já está ligada à linha dela
                if (self::separar($biz, $r->lado, collect([$l]))[0]->isEmpty()) {
                    continue;
                }
                app(ConciliacaoComBaixa::class)->lancar($biz, $l->origem, (int) $l->id, $r->descricao, (int) $r->plano_conta_id, null, (int) $r->created_by);
                $feitas++;
            }
        }

        return $feitas;
    }

    /** @param Collection<int, \stdClass> $linhas @return array{0: Collection<int, \stdClass>, 1: Collection<int, \stdClass>} as que entram e as que ficam para a pessoa */
    private static function separar(int $biz, string $lado, Collection $linhas): array
    {
        $conciliacao = app(ConciliacaoComBaixa::class);
        [$ficam, $entram] = $linhas->partition(fn (\stdClass $l) => $conciliacao->jaLancada($biz, $lado, (float) $l->valor, (string) $l->dia, $l->conta === null ? null : (int) $l->conta));

        return [$entram->values(), $ficam->values()];
    }

    /** @return Collection<int, \stdClass> linhas sem dono com o texto, dos dois jeitos de o extrato chegar; as mais novas, porque as que esperam a pessoa não podem tomar a vez delas */
    private static function linhas(int $biz, string $texto, string $lado): Collection
    {
        $parecido = '%'.addcslashes($texto, '%_\\').'%';
        $arquivo = DB::table('fin_bank_statement_lines')->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'pendente')->whereNotNull('conta_bancaria_id')->where('valor', $lado === 'pagar' ? '<' : '>', 0)
            ->where('descricao', 'like', $parecido)->orderByDesc('id')->limit(500)->selectRaw("'ofx' AS origem, id, conta_bancaria_id AS conta, data_movimento AS dia, descricao, valor")->get()->reverse();
        $banco = DB::table('fin_extrato_lancamentos')->where('business_id', $biz)->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'pendente'))->where('tipo', $lado === 'pagar' ? '=' : '!=', 'D')
            ->where('descricao', 'like', $parecido)->orderByDesc('id')->limit(500)->selectRaw("'api' AS origem, id, conta_bancaria_id AS conta, data AS dia, descricao, valor")->get()->reverse();

        // O mesmo extrato pode chegar pelo arquivo e pelo banco: a linha que já entrou por um lado não é lançada de novo pelo outro.
        $jaPeloOutro = [];
        $vistas = [];
        $sozinha = function (\stdClass $l) use ($biz, $parecido, &$jaPeloOutro, &$vistas): bool {
            $valor = number_format(abs((float) $l->valor), 2, '.', '');
            $marca = "{$l->origem}|{$l->conta}|".substr((string) $l->dia, 0, 10)."|{$valor}";
            $jaPeloOutro[$marca] ??= $l->origem === 'ofx'
                ? DB::table('fin_extrato_lancamentos')->where('business_id', $biz)->where('conta_bancaria_id', $l->conta)->where('data', $l->dia)->where('status', 'conciliado')->whereRaw('ABS(valor) = ?', [$valor])->where('descricao', 'like', $parecido)->count()
                : DB::table('fin_bank_statement_lines')->where('business_id', $biz)->where('conta_bancaria_id', $l->conta)->where('data_movimento', $l->dia)->whereNull('deleted_at')->where('status', 'conciliado')->whereRaw('ABS(valor) = ?', [$valor])->where('descricao', 'like', $parecido)->count()
                    + ($vistas["ofx|{$l->conta}|".substr((string) $l->dia, 0, 10)."|{$valor}"] ?? 0);
            $vistas[$marca] = ($vistas[$marca] ?? 0) + 1;

            return $vistas[$marca] > $jaPeloOutro[$marca];
        };

        return $arquivo->concat($banco)->filter($sozinha)->values();
    }

    /** @return array{0: string, 1: string, 2: string, 3: int} */
    private function conta(int $biz, array $d): array
    {
        [$texto, $lado, $descricao] = [mb_substr(trim((string) ($d['texto'] ?? '')), 0, 120), (string) ($d['lado'] ?? ''), mb_substr(trim((string) ($d['descricao'] ?? '')), 0, 120)];
        if (mb_strlen($texto) < 4 || ! in_array($lado, ['pagar', 'receber'], true) || $descricao === '') {
            throw new \DomainException('Use um texto de ao menos quatro letras e preencha os outros campos.');
        }

        return [$texto, $lado, $descricao, $this->planoDaEmpresa($biz, $d['plano'] ?? null) ?? throw new \DomainException('Escolha o plano de contas.')];
    }
}
