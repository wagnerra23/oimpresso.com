<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\NegativarNoAsaasJob;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Pede ao Asaas a negativação da cobrança vencida (US-FIN-107), só da conta que outra pessoa aprovou em Protesto e que passou do
 * prazo dado ao cliente. O pedido é sempre de uma pessoa; a retirada, quando a conta é paga por outro caminho, sai sozinha.
 */
final class Negativar extends Rotina
{
    /** Situações de `fin_protestos` em que a conta está, ou pode estar, no Asaas. */
    public const NOMES = ['pedindo' => 'Pedindo ao Asaas', 'sem_resposta' => 'Sem resposta do Asaas', 'negativada' => 'Negativada', 'retirando' => 'Retirando'];

    private const ACOES = ['pedir' => 'Pedir a negativação', 'retirar' => 'Retirar a negativação'];

    public function chave(): string
    {
        return 'negativacao';
    }

    public function paraFazer(): array
    {
        return ['financeiro.titulo.aprovar'];
    }

    public function permissoes(): array
    {
        return ['financeiro.titulo.aprovar'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'acao', 'rotulo' => 'O que fazer', 'tipo' => 'escolha', 'obrigatorio' => true, 'padrao' => 'pedir', 'opcoes' => array_map(fn (string $id, string $t) => ['id' => $id, 'texto' => $t], array_keys(self::ACOES), self::ACOES)],
            ['nome' => 'titulos', 'rotulo' => 'Contas aprovadas em Protesto', 'tipo' => 'varios', 'obrigatorio' => true, 'opcoes' => $this->lista($biz)->map(fn (Titulo $t) => ['id' => (int) $t->id,
                'texto' => ($t->cliente_descricao ?: 'Sem nome').' · '.$t->numero.' · '.self::reais(self::centavos($t->valor_aberto)).' · '.self::situacao($t)])->values()->all(),
                'dica' => 'A conta entra aqui depois de separada por uma pessoa e aprovada por outra, em Protesto.'],
        ];
    }

    /** @return Collection<int, Titulo> com `situacao` e `negativar_em`; a que foi paga e segue negativada vem primeiro */
    private function lista(int $biz): Collection
    {
        return $this->daPessoa($biz)->join('fin_protestos as p', fn ($j) => $j->on('p.titulo_id', '=', 'fin_titulos.id')->on('p.business_id', '=', 'fin_titulos.business_id'))
            ->where(fn ($q) => $q->whereIn('p.situacao', array_keys(self::NOMES))->orWhere(fn ($w) => $w->where('p.situacao', 'aprovada')->whereIn('fin_titulos.status', ['aberto', 'parcial'])))
            ->orderByRaw("fin_titulos.status IN ('aberto', 'parcial')")->orderBy('fin_titulos.vencimento')->limit(self::LISTA)
            ->get(['fin_titulos.*', 'p.situacao as protesto', 'p.negativar_em'])->toBase();
    }

    private static function situacao(Titulo $t): string
    {
        $p = (string) $t->getAttribute('protesto');
        if ($p === 'aprovada') {
            return $t->getAttribute('negativar_em') === null ? 'aprovada sem prazo: aprove de novo' : 'aprovada, pode negativar a partir de '.self::dia($t->getAttribute('negativar_em'));
        }

        return mb_strtolower(self::NOMES[$p]).(in_array($t->status, ['aberto', 'parcial'], true) ? '' : ', e já não está em aberto: retire');
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$linhas, $acao] = $this->conta($biz, $d);

        return $this->quadro(['Cliente', 'Conta', 'Venceu em', 'Valor', 'Fica'], array_map(fn (array $l) => [(string) $l['titulo']->cliente_descricao, (string) $l['titulo']->numero, self::dia($l['titulo']->vencimento),
            self::reais(self::centavos($l['titulo']->valor_aberto)), self::NOMES[$acao === 'pedir' ? 'pedindo' : 'retirando']], $linhas), [['Contas', (string) count($linhas)]],
            $acao === 'pedir' ? ['O nome do cliente vai para o cadastro de devedores. Confira antes se ele já pagou por outro caminho.', 'O Asaas confere os dados, avisa o cliente e cobra por pedido.', 'Paga a conta, o sistema pede a retirada sozinho.']
                : ['O pedido vai ao Asaas, que confirma a retirada.']);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$linhas, $acao] = $this->conta($biz, $d);
        foreach ($linhas as $l) {
            self::pedir($biz, (int) $l['titulo']->id, $acao, (int) $quem->id, $l['cobranca']);
        }

        return count($linhas).' conta(s): '.mb_strtolower(self::ACOES[$acao]).'. A resposta do Asaas fica escrita em cada uma.';
    }

    /** Situações em que o nome do cliente está, ou pode estar, no cadastro de devedores. */
    private const PODE_ESTAR = ['negativada', 'sem_resposta'];

    private static function pedir(int $biz, int $titulo, string $acao, int $userId, ?int $cobranca): void
    {
        DB::table('fin_protestos')->where('business_id', $biz)->where('titulo_id', $titulo)
            ->update(['situacao' => $acao === 'pedir' ? 'pedindo' : 'retirando', 'updated_at' => now()] + ($cobranca === null ? [] : ['cobranca_id' => $cobranca]));
        NegativarNoAsaasJob::dispatch($biz, $titulo, $acao, $userId)->afterCommit();
    }

    /**
     * Paga, cancelada ou prorrogada, a conta não pode seguir negativada: a retirada é pedida na hora, por qualquer tela que a
     * tenha mudado. Vale também depois de desligar a função: quem já foi negativado continua precisando sair.
     */
    public static function vigiar(): void
    {
        Titulo::updated(function (Titulo $t): void {
            $fechou = $t->wasChanged('status') && in_array($t->status, ['quitado', 'cancelado'], true);
            $prorrogou = $t->wasChanged('vencimento') && in_array($t->status, ['aberto', 'parcial'], true) && $t->vencimento->gte(now()->startOfDay());
            if ($t->tipo !== 'receber' || ! ($fechou || $prorrogou) || ! app(RecursosDoFinanceiro::class)->jaLigou((int) $t->business_id, 'negativacao')) {
                return;
            }
            // Com trava: o pedido pode estar sendo respondido agora, e vale o que ele acabou de gravar.
            $negativada = DB::table('fin_protestos')->where('business_id', $t->business_id)->where('titulo_id', $t->id)->lockForUpdate()->first();
            if ($prorrogou && in_array($negativada?->situacao, ['separada', 'aprovada'], true)) {
                DB::table('fin_protestos')->where('id', $negativada->id)->update(['situacao' => 'retirada', 'updated_at' => now()]);
                DB::table('fin_titulo_comments')->insert(['business_id' => $t->business_id, 'titulo_id' => $t->id, 'user_id' => (int) (auth()->id() ?: $negativada->separada_por),
                    'body' => 'Protesto: a conta foi prorrogada e saiu da lista. Se atrasar de novo, separe e aprove outra vez.', 'created_at' => now()]);

                return;
            }
            $negativada = in_array($negativada?->situacao, self::PODE_ESTAR, true) ? $negativada : null;
            // Dada como perda, a dívida continua sendo dela.
            $perda = $fechou && $negativada !== null && DB::table('fin_titulo_baixas')->where('business_id', $t->business_id)->where('titulo_id', $t->id)->orderByDesc('id')->value('meio_pagamento') === \Modules\Financeiro\Models\TituloBaixa::MEIO_PERDA;
            if ($negativada !== null && ! $perda) {
                self::pedir((int) $t->business_id, (int) $t->id, 'retirar', (int) (auth()->id() ?: $negativada->decidida_por ?: $negativada->separada_por), null);
            }
        });
    }

    /** @return array{0: list<array{titulo: Titulo, cobranca: ?int}>, 1: 'pedir'|'retirar'} */
    private function conta(int $biz, array $d): array
    {
        $acao = (string) ($d['acao'] ?? '');
        array_key_exists($acao, self::ACOES) || throw new \DomainException('Escolha o que fazer.');
        $ids = array_values(array_unique(array_map('intval', (array) ($d['titulos'] ?? []))));
        $ids !== [] || throw new \DomainException('Escolha ao menos uma conta.');
        DB::table('fin_protestos')->where('business_id', $biz)->whereIn('titulo_id', $ids)->orderBy('titulo_id')->lockForUpdate()->pluck('id');
        $titulos = $this->lista($biz)->whereIn('id', $ids);
        if ($titulos->count() !== count($ids)) {
            throw new \DomainException('Uma das contas escolhidas não está mais na lista. Abra a rotina de novo.');
        }

        return [array_map(fn (Titulo $t) => ['titulo' => $t, 'cobranca' => $acao === 'pedir' ? $this->cobrancaPara($biz, $t) : $this->paraRetirar($t)], $titulos->values()->all()), $acao];
    }

    private function paraRetirar(Titulo $t): null
    {
        return in_array((string) $t->getAttribute('protesto'), self::PODE_ESTAR, true) ? null : throw new \DomainException("A conta {$t->numero} não está negativada.");
    }

    /** A cobrança vencida no Asaas que será negativada. Diz o que falta quando não dá. */
    private function cobrancaPara(int $biz, Titulo $t): int
    {
        $s = (string) $t->getAttribute('protesto');
        $desde = $t->getAttribute('negativar_em');
        $recusa = match (true) {
            ! in_array($t->status, ['aberto', 'parcial'], true) => 'não está mais em aberto.',
            ! in_array($s, ['aprovada', 'sem_resposta'], true) => 'já foi ao Asaas.',
            $t->vencimento->gte(now()->startOfDay()) => 'foi prorrogada para '.self::dia($t->vencimento).' e não está vencida.',
            $desde === null => 'foi aprovada sem prazo. Tire da lista de Protesto e aprove de novo.',
            $desde > now()->toDateString() => 'ainda está no prazo dado ao cliente, até '.self::dia($desde).'.',
            default => null,
        };
        $recusa === null || throw new \DomainException("A conta {$t->numero} {$recusa}");

        $abertas = app(CobrancaAbertaDoTitulo::class);
        $noAsaas = PaymentGatewayCredential::query()->where('business_id', $biz)->where('gateway_key', 'asaas')->where('ativo', true)->pluck('id')->all();
        $c = $abertas->abertas($biz, (int) $t->id)->first(fn (Cobranca $c) => $c->tipo !== 'card' && $c->vencimento->lt(now()->startOfDay()) && in_array($c->payment_gateway_credential_id, $noAsaas, false)
            && $abertas->cobraOValorDe($c, $biz, (int) $t->id));
        if ($c === null) {
            throw new \DomainException("A conta {$t->numero} não tem boleto ou Pix vencido no Asaas, no valor que falta. É essa cobrança que vai para a negativação.");
        }
        if (($falta = self::faltando(self::devedor($biz, (int) $t->cliente_id))) !== []) {
            throw new \DomainException("Complete no cadastro de {$t->cliente_descricao}: ".implode(', ', $falta).'.');
        }

        return (int) $c->getKey();
    }

    /** @return array<string, string> do cadastro do cliente, do jeito que o Asaas pede */
    public static function devedor(int $biz, int $cliente): array
    {
        $c = (array) DB::table('contacts')->where('business_id', $biz)->where('id', $cliente)->first();
        $de = fn (string $col): string => trim((string) ($c[$col] ?? ''));
        $so = fn (string $col): string => (string) preg_replace('/\D/', '', $de($col));

        return ['nome' => $de('supplier_business_name') ?: $de('name'), 'documento' => $so('cpf_cnpj') ?: $so('tax_number'), 'telefone' => $so('mobile') ?: $so('landline'), 'cep' => $so('zip_code'),
            'rua' => $de('address_line_1'), 'numero' => $de('numero'), 'bairro' => $de('neighborhood'), 'complemento' => $de('address_line_2')];
    }

    /** @param array<string, string> $d @return list<string> */
    private static function faltando(array $d): array
    {
        $rotulos = ['nome' => 'nome', 'documento' => 'CPF ou CNPJ', 'telefone' => 'telefone', 'cep' => 'CEP', 'rua' => 'rua', 'numero' => 'número', 'bairro' => 'bairro'];

        return array_values(array_intersect_key($rotulos, array_filter($d, fn (string $v, string $k) => $v === '' || ($k === 'documento' && ! in_array(strlen($v), [11, 14], true)) || ($k === 'cep' && strlen($v) !== 8), ARRAY_FILTER_USE_BOTH)));
    }
}
