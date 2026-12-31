<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\BaixaManual;

/** Depósito, devolução e reapresentação do cheque. Devolvido, a baixa é estornada e a conta volta a ser devida (US-FIN-100). */
final class ChequeDestino extends Rotina
{
    public function __construct(private readonly BaixaManual $baixa)
    {
    }

    public function chave(): string
    {
        return 'cheques';
    }

    public function paraFazer(): array
    {
        return ['financeiro.contas_receber.baixar'];
    }

    public function nome(): string
    {
        return 'Depositar ou devolver cheque';
    }

    public function campos(int $biz): array
    {
        $situacao = ['em_maos' => 'guardado', 'depositado' => 'depositado', 'devolvido' => 'devolvido'];

        return [
            ['nome' => 'cheque', 'rotulo' => 'Cheque', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => DB::table('fin_cheques')->where('business_id', $biz)->orderBy('bom_para')->limit(300)->get()
                ->map(fn ($c) => ['id' => (int) $c->id, 'texto' => "{$c->banco} {$c->numero} · {$c->emitente} · ".self::reais(self::centavos($c->valor)).' · bom para '.self::dia($c->bom_para)." · {$situacao[$c->situacao]}"])->all()],
            ['nome' => 'acao', 'rotulo' => 'O que aconteceu', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => [['id' => 'depositar', 'texto' => 'Depositei'], ['id' => 'devolver', 'texto' => 'O banco devolveu']]],
            ['nome' => 'data', 'rotulo' => 'Data', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'conta', 'rotulo' => 'Conta do depósito', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'motivo', 'rotulo' => 'Motivo da devolução', 'tipo' => 'texto'],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$c, $deposita, $data] = $this->conta($biz, $d);

        $sobra = $deposita ? $this->sobra($biz, $c) : 0;

        return $this->quadro(['Cheque', 'Valor', 'Data', 'O que muda'], [["{$c->banco} {$c->numero}", self::reais(self::centavos($c->valor)), $data->format('d/m/Y'),
            $deposita ? 'A conta é baixada' : 'A baixa é estornada e a conta volta a ser devida']], [], $sobra > 0 ? [$this->avisoDaSobra($c, $sobra)] : []);
    }

    /** Quanto o cheque tem a mais que o que falta na conta, em centavos. */
    private function sobra(int $biz, object $c): int
    {
        return max(0, self::centavos($c->valor) - self::centavos(DB::table('fin_titulos')->where('business_id', $biz)->where('id', $c->titulo_id)->value('valor_aberto')));
    }

    private function avisoDaSobra(object $c, int $sobra): string
    {
        return 'O cheque é de '.self::reais(self::centavos($c->valor)).', mas na conta só faltam '.self::reais(self::centavos($c->valor) - $sobra).'. Os '.self::reais($sobra).' a mais não entram aqui: devolva ou lance como crédito do cliente.';
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$c, $deposita, $data, $contaId] = $this->conta($biz, $d);
        $sobra = $deposita ? $this->sobra($biz, $c) : 0;
        if ($deposita) {
            $t = Titulo::query()->where('business_id', $biz)->lockForUpdate()->findOrFail((int) $c->titulo_id);
            $feito = $this->baixa->gravar($t, $contaId, (float) $c->valor, 'cheque', $data->toDateString(), (int) $quem->id, '', [], "Cheque {$c->numero}");
            $muda = ['situacao' => 'depositado', 'baixa_id' => $feito['baixa']->id, 'conta_bancaria_id' => $contaId];
        } else {
            $this->baixa->estornar($biz, (int) $c->baixa_id, (int) $quem->id, "Cheque {$c->numero} devolvido");
            $muda = ['situacao' => 'devolvido', 'devolucoes' => (int) $c->devolucoes + 1, 'motivo_devolucao' => mb_substr(trim((string) $d['motivo']), 0, 255)];
        }
        $this->baixa->acertarOrigem($biz, (int) $c->titulo_id);
        DB::table('fin_cheques')->where('business_id', $biz)->where('id', $c->id)->update($muda + ['updated_at' => now()]);

        return "Cheque {$c->numero} ".($deposita ? 'depositado.'.($sobra > 0 ? ' '.$this->avisoDaSobra($c, $sobra) : '') : 'devolvido: a conta voltou a ficar em aberto.');
    }

    /** @return array{0: object, 1: bool, 2: \Carbon\CarbonImmutable, 3: int} */
    private function conta(int $biz, array $d): array
    {
        $c = DB::table('fin_cheques')->where('business_id', $biz)->where('id', (int) ($d['cheque'] ?? 0))->lockForUpdate()->first() ?? throw new \DomainException('Escolha o cheque.');
        $deposita = ($d['acao'] ?? '') === 'depositar';
        $data = self::data($d, 'data');
        match (true) {
            ! in_array($d['acao'] ?? '', ['depositar', 'devolver'], true) => throw new \DomainException('Diga o que aconteceu.'),
            $deposita && $c->situacao === 'depositado' => throw new \DomainException('Este cheque já foi depositado.'),
            ! $deposita && $c->situacao !== 'depositado' => throw new \DomainException('Só cheque depositado pode voltar.'),
            ! $deposita && trim((string) ($d['motivo'] ?? '')) === '' => throw new \DomainException('Escreva o motivo da devolução.'),
            $deposita && $data->toDateString() < (string) $c->bom_para => throw new \DomainException('Este cheque só pode ser depositado a partir de '.self::dia($c->bom_para).'.'),
            default => null,
        };

        return [$c, $deposita, $data, $deposita ? $this->contaDaEmpresa($biz, $d['conta'] ?? 0) : 0];
    }
}
