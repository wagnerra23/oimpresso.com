<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Painel;

use App\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Um controle de compra, estoque ou fabricação na tela /suprimentos (US-ESTOQUE-012). Cada um tem a própria regra por
 * empresa, que nasce desligada, e diz o que mostra (`colunas`, `linhas`, `numeros`) e o que faz (`campos`, `gravar`,
 * `acoes`, `agir`). O controller confere empresa, filial, permissão e tipo de cada campo antes de chamar.
 *
 * Tipos de coluna: texto, qtd, dinheiro, custo (só com `view_purchase_price`), pct, data, selo ([texto, tom]),
 * conversa ([celular, texto]: abre o WhatsApp com o texto pronto, e quem envia é a pessoa), abrir ([rótulo, endereço]: outra tela).
 * Tipos de campo: texto, area, numero, dinheiro, data, hora, escolha, produto, fornecedor, cliente, local, sim, itens.
 */
abstract class Assunto
{
    abstract public function regra(): string;

    /** A regra da empresa está ligada? Só muda em quem depende de outra configuração. @param array<string, mixed> $ligadas */
    public function ligado(int $empresa, array $ligadas): bool
    {
        return (bool) ($ligadas[$this->regra()] ?? null) || ($ligadas[$this->regra()] ?? null) === 0;
    }

    abstract public function titulo(): string;

    /** Uma frase dizendo para que serve. */
    abstract public function explica(): string;

    /** @return array<string, array{0: string, 1: string}> chave => [rótulo, tipo] */
    abstract public function colunas(): array;

    /** As colunas desta empresa; só muda em quem mostra mais com outra regra ligada. @return array<string, array{0: string, 1: string}> */
    public function colunasDaEmpresa(Contexto $c): array
    {
        return $this->colunas();
    }

    /** @return iterable<array<string, mixed>> cada linha com `id`; `acoes` diz quais valem para ela e `valores` o que já vem preenchido */
    abstract public function linhas(Contexto $c): iterable;

    /** @return list<array{rotulo: string, valor: mixed, tipo: string, nota?: string}> */
    public function numeros(Contexto $c): array
    {
        return [];
    }

    /** Datas que escolhem o que a lista mostra; o valor escolhido chega em `Contexto::$filtros`. @return array<string, array{rotulo: string, inicial: string}> */
    public function filtros(): array
    {
        return [];
    }

    public function permissaoDeVer(): string
    {
        return 'purchase.view';
    }

    /** Só muda em quem aceita mais de uma permissão. */
    public function podeVer(User $u): bool
    {
        return $u->can($this->permissaoDeVer());
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.update';
    }

    /** Só muda em quem aceita mais de uma permissão. */
    public function podeVer(User $quem): bool
    {
        return $quem->can($this->permissaoDeVer());
    }

    public function podeMudar(User $quem): bool
    {
        return $quem->can($this->permissaoDeMudar());
    }

    /** Formulário de registro novo; vazio = não se cria por aqui. @return array<string, array<string, mixed>> */
    public function campos(Contexto $c): array
    {
        return [];
    }

    public function botao(): string
    {
        return 'Novo';
    }

    /** @return array<string, array{rotulo: string, campos?: array<string, array<string, mixed>>, confirma?: string}> */
    public function acoes(Contexto $c): array
    {
        return [];
    }

    /** @param array<string, mixed> $d já conferido */
    public function gravar(Contexto $c, array $d): string
    {
        throw new DomainException('Nada para gravar aqui.');
    }

    /** @param array<string, mixed> $d já conferido */
    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        throw new DomainException('Ação desconhecida.');
    }

    /** O registro desta empresa, travado para mudar; de outra empresa é como se não existisse. */
    protected function registro(string $tabela, Contexto $c, string $id): \stdClass
    {
        $r = DB::table($tabela)->where('business_id', $c->empresa)->where('id', (int) $id)->lockForUpdate()->first();

        return $r ?? $this->recusar('Este registro não existe mais. Atualize a tela.');
    }

    protected function recusar(string $mensagem): never
    {
        throw new DomainException($mensagem);
    }
}
