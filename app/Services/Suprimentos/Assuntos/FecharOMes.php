<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\FechamentoMensal;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\PendenciasDoMes;
use App\User;
use Illuminate\Support\Carbon;

/** A própria empresa fecha o mês do estoque, vendo antes o que falta, e reabre com motivo (US-ESTOQUE-080). */
final class FecharOMes extends Assunto
{
    private const MESES = 13;

    public function __construct(private readonly FechamentoMensal $fechamento, private readonly PendenciasDoMes $pendencias) {}

    public function regra(): string
    {
        return 'fechar_o_mes';
    }

    public function titulo(): string
    {
        return 'Fechar o mês';
    }

    public function explica(): string
    {
        return 'Depois de fechado, nada que mexe no estoque com data daquele mês é lançado, mudado nem excluído.';
    }

    public function podeVer(User $quem): bool
    {
        return $quem->can('estoque.fechar_mes') || $quem->can('estoque.reabrir_mes');
    }

    /** Aqui basta uma das duas; cada ação confere a sua. */
    public function podeMudar(User $quem): bool
    {
        return $this->podeVer($quem);
    }

    public function colunas(): array
    {
        return ['mes' => ['Mês', 'texto'], 'situacao' => ['Situação', 'selo'], 'pendente' => ['Ainda pendente', 'texto'], 'historico' => ['Quem fechou e reabriu', 'texto']];
    }

    public function numeros(Contexto $c): array
    {
        if ($c->filiais !== null) {
            return [];
        }
        $ate = $this->fechamento->vigente($c->empresa);
        $plataforma = $this->fechamento->daPlataforma($c->empresa);

        return [['rotulo' => 'Fechado até', 'valor' => $ate === null ? 'Nada fechado' : $this->data($ate), 'tipo' => 'texto']
            + ($plataforma === null ? [] : ['nota' => 'A equipe da plataforma fechou até '.$this->data($plataforma).'; só ela reabre essa parte.'])];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'fechar' => ['rotulo' => 'Fechar o mês', 'confirma' => 'Os meses anteriores fecham junto. Pagar e receber continuam. Para corrigir depois, lance com a data de hoje.', 'campos' => [
                'pendencias' => ['rotulo' => 'O que ainda está pendente', 'tipo' => 'itens', 'fixo' => true, 'livre' => true, 'campos' => ['item' => ['rotulo' => 'Pendência', 'tipo' => 'texto', 'fixo' => true, 'livre' => true]]],
                'ciente' => ['rotulo' => 'Fechar mesmo com pendência', 'tipo' => 'sim'],
            ]],
            'reabrir' => ['rotulo' => 'Reabrir', 'confirma' => 'Este mês e os seguintes voltam a aceitar lançamento. Fica registrado quem reabriu, quando e por quê.', 'campos' => ['motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']]],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        // O fechamento é da empresa inteira: quem só vê uma filial não tem como conferir.
        if ($c->filiais !== null) {
            return [];
        }
        $vigente = $this->fechamento->vigente($c->empresa) ?? 0;
        $plataforma = $this->fechamento->daPlataforma($c->empresa) ?? 0;
        $meses = $this->meses();
        $abertos = array_values(array_filter($meses, fn (string $m) => $vigente < FechamentoMensal::fim($m)));
        $pendentes = $this->pendencias->dos($c->empresa, $abertos, $c->usuario->can('view_purchase_price'));
        [$historico, $deixado] = $this->historico($c->empresa, $meses);
        [$fecha, $reabre] = [$c->usuario->can('estoque.fechar_mes'), $c->usuario->can('estoque.reabrir_mes')];

        return array_map(function (string $m) use ($vigente, $plataforma, $pendentes, $historico, $deixado, $fecha, $reabre): array {
            $fim = FechamentoMensal::fim($m);
            $aberto = $vigente < $fim;
            $falta = $aberto ? ($pendentes[$m] ?? []) : ($deixado[$m] ?? []);

            return ['id' => $m, 'mes' => $this->nome($m), 'pendente' => $falta === [] ? 'nada' : implode('; ', $falta), 'historico' => $historico[$m] === [] ? 'nada registrado' : implode(' · ', $historico[$m]),
                'situacao' => match (true) {
                    ! $aberto && $plataforma >= $fim => ['Fechado pela plataforma', 'success'],
                    ! $aberto => ['Fechado', 'success'],
                    $vigente > intdiv($fim, 100) * 100 => ['Fechado até '.$this->data($vigente), 'warning'],
                    default => ['Aberto', 'neutral'],
                },
                'acoes' => $aberto ? ($fecha ? ['fechar'] : []) : ($reabre && $plataforma < $fim ? ['reabrir'] : []),
                'valores' => $aberto ? ['fechar' => ['pendencias' => array_map(fn (string $f) => ['item' => $f], $falta === [] ? ['Nada pendente neste mês.'] : $falta)]] : []];
        }, $meses);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        abort_unless($c->usuario->can($acao === 'fechar' ? 'estoque.fechar_mes' : 'estoque.reabrir_mes'), 403);
        $c->filiais === null || $this->recusar('Só quem vê todas as filiais fecha ou reabre o mês.');
        FechamentoMensal::fim($id); // recusa mês que não existe
        if ($id < min($this->meses())) {
            $this->recusar('Este mês é antigo demais para mudar por aqui.');
        }
        if ($acao === 'reabrir') {
            $this->fechamento->reabrir($c->empresa, $id, (int) $c->usuario->id, (string) $d['motivo']);

            return $this->nome($id).' reaberto.';
        }
        $falta = in_array($id, $this->meses(), true) ? $this->pendencias->dos($c->empresa, [$id], $c->usuario->can('view_purchase_price'))[$id] : [];
        $vistas = array_column($d['pendencias'] ?? [], 'item');
        if (($this->fechamento->vigente($c->empresa) ?? 0) < FechamentoMensal::fim($id) && $falta !== []) {
            if (array_diff($falta, $vistas) !== []) {
                $this->recusar('O que está pendente mudou: '.implode('; ', $falta).'. Atualize a tela e confira.');
            }
            $d['ciente'] || $this->recusar('Este mês ainda tem pendência. Resolva, ou marque que quer fechar mesmo assim.');
        }
        $this->fechamento->fechar($c->empresa, $id, (int) $c->usuario->id, $falta);

        return $this->nome($id).' fechado.';
    }

    /** Os que já terminaram, do mais novo ao mais antigo. @return list<string> */
    private function meses(): array
    {
        return array_map(fn (int $n) => now()->startOfMonth()->subMonths($n)->format('Y-m'), range(1, self::MESES));
    }

    /**
     * O que aconteceu com cada mês, mesmo quando ele fechou ou reabriu junto com outro, e o que ficou pendente ao fechar.
     *
     * @param  list<string>  $meses
     * @return array{0: array<string, list<string>>, 1: array<string, list<string>>}
     */
    private function historico(int $empresa, array $meses): array
    {
        [$frases, $deixado, $antes] = [array_fill_keys($meses, []), [], 0];
        foreach ($this->fechamento->historico($empresa) as $f) {
            $depois = FechamentoMensal::numero($f->ate);
            $frase = Carbon::parse($f->created_at)->format('d/m/Y H:i').' '.($f->quem ?: 'usuário '.$f->created_by).' '.$f->acao.($f->motivo === null ? '' : ': '.$f->motivo);
            foreach ($meses as $m) {
                $fim = FechamentoMensal::fim($m);
                if ($m === $f->mes || ($antes >= $fim) !== ($depois >= $fim)) {
                    $frases[$m][] = $frase;
                }
            }
            if ($f->acao === 'fechou') {
                $deixado[(string) $f->mes] = array_values((array) json_decode((string) $f->pendencias, true));
            }
            $antes = $depois;
        }

        return [$frases, $deixado];
    }

    private function nome(string $mes): string
    {
        return substr($mes, 5).'/'.substr($mes, 0, 4);
    }

    private function data(int $ymd): string
    {
        return substr((string) $ymd, 6, 2).'/'.substr((string) $ymd, 4, 2).'/'.substr((string) $ymd, 0, 4);
    }
}
